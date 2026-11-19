<?php
declare(strict_types=1);

namespace Polaris\Bank;

use PDO;
use PDOException;
use RuntimeException;
use Throwable;

/**
 * Ledger de partidas dobradas do Polaris Bank (BRL, centavos inteiros).
 *
 * Garantias (se o MySQL for InnoDB e a operação passar por aqui):
 *  - Todo lançamento soma zero e é gravado junto com a atualização dos saldos, numa transação só.
 *  - Saldo de cliente nunca fica negativo: a linha da conta é travada (FOR UPDATE) e o UPDATE
 *    ainda exige balance_cents + valor >= 0.
 *  - Mesma chave de idempotência = mesmo resultado, sem lançar duas vezes (UNIQUE no banco).
 *  - Contas travadas sempre em ordem crescente de id; deadlock/lock-wait é repetido até 3 vezes.
 *
 * Não depende de float, JSON em arquivo ou flock. NÃO FOI EXECUTADO por quem escreveu: teste antes.
 *
 * Regra de leitura dentro de transação: o isolamento padrão é REPEATABLE READ, então toda leitura
 * que decide algo usa FOR UPDATE / LOCK IN SHARE MODE (lê o dado mais recente, não o "retrato").
 */
final class LedgerService
{
    public const ACC_PSP                 = 'sys:psp_clearing';
    public const ACC_WITHDRAWALS_PENDING = 'sys:withdrawals_pending';
    public const ACC_REVENUE_MART        = 'sys:revenue_mart';

    public const MIN_WITHDRAWAL_CENTS = 500; // R$ 5,00

    private const DEFAULT_MAX_WITHDRAWAL_CENTS = 100000; // R$ 1.000,00 por saque (lançamento fechado: baixo)
    private const DEFAULT_MAX_DAILY_CENTS      = 200000; // R$ 2.000,00 em 24h por cliente
    private const MAX_AMOUNT_CENTS             = 100000000; // teto de sanidade por operação: R$ 1.000.000,00

    private const PIX_KEY_TYPES = ['cpf', 'cnpj', 'email', 'telefone', 'aleatoria'];

    private PDO $db;

    public function __construct(PDO $db)
    {
        $this->db = $db;
        $this->db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    }

    // ───────────────────────── valores e chaves ─────────────────────────

    /** Converte "10,50", "10.5", 10.5 ou 10 em centavos sem passar por erro de float. */
    public static function toCents($valor): int
    {
        if (is_float($valor)) {
            if (!is_finite($valor)) {
                throw new LedgerException(LedgerException::INVALID, 'Valor inválido.');
            }
            $s = rtrim(rtrim(sprintf('%.8F', $valor), '0'), '.');
        } elseif (is_int($valor)) {
            $s = (string)$valor;
        } elseif (is_string($valor)) {
            $s = trim($valor);
        } else {
            throw new LedgerException(LedgerException::INVALID, 'Valor inválido.');
        }

        $s = str_replace(',', '.', $s);
        if (preg_match('/^(\d{1,9})(?:\.(\d{1,2}))?$/', $s, $m) !== 1) {
            throw new LedgerException(LedgerException::INVALID, 'Valor inválido. Use no máximo 2 casas decimais.');
        }
        $cents = ((int)$m[1]) * 100 + (int)str_pad($m[2] ?? '0', 2, '0');
        if ($cents <= 0 || $cents > self::MAX_AMOUNT_CENTS) {
            throw new LedgerException(LedgerException::INVALID, 'Valor fora do intervalo permitido.');
        }
        return $cents;
    }

    /** @return array{0:string,1:string} [tipo, chave] normalizados e validados */
    public static function normalizePixKey(string $type, string $key): array
    {
        $type = strtolower(trim($type));
        $aliases = ['celular' => 'telefone', 'phone' => 'telefone', 'evp' => 'aleatoria',
                    'random' => 'aleatoria', 'chave_aleatoria' => 'aleatoria'];
        $type = $aliases[$type] ?? $type;
        $key = trim($key);

        if (!in_array($type, self::PIX_KEY_TYPES, true)) {
            throw new LedgerException(LedgerException::INVALID, 'Tipo de chave Pix inválido.');
        }

        if ($type === 'cpf' || $type === 'cnpj') {
            $key = preg_replace('/\D+/', '', $key) ?? '';
        } elseif ($type === 'telefone') {
            $d = preg_replace('/\D+/', '', $key) ?? '';
            $key = (strlen($d) >= 12 && strncmp($d, '55', 2) === 0) ? '+' . $d : '+55' . $d;
        } else {
            $key = strtolower($key);
        }

        $ok = false;
        if ($type === 'cpf') {
            $ok = preg_match('/^\d{11}$/', $key) === 1;
        } elseif ($type === 'cnpj') {
            $ok = preg_match('/^\d{14}$/', $key) === 1;
        } elseif ($type === 'email') {
            $ok = strlen($key) <= 77 && filter_var($key, FILTER_VALIDATE_EMAIL) !== false;
        } elseif ($type === 'telefone') {
            $ok = preg_match('/^\+55\d{10,11}$/', $key) === 1;
        } elseif ($type === 'aleatoria') {
            $ok = preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/', $key) === 1;
        }
        if (!$ok) {
            throw new LedgerException(LedgerException::INVALID, 'Chave Pix inválida para o tipo informado.');
        }
        return [$type, $key];
    }

    public static function maskPixKey(string $key): string
    {
        $at = strpos($key, '@');
        if ($at !== false && $at > 0) {
            return substr($key, 0, min(2, $at)) . '***' . substr($key, $at);
        }
        return strlen($key) <= 6 ? '***' : substr($key, 0, 3) . '***' . substr($key, -2);
    }

    // ───────────────────────── consultas ─────────────────────────

    public function getBalanceCents(string $userSlug): int
    {
        $st = $this->db->prepare('SELECT balance_cents FROM polaris_accounts WHERE code = ?');
        $st->execute([self::userCode($userSlug)]);
        $v = $st->fetchColumn();
        return $v === false ? 0 : (int)$v;
    }

    /** Extrato no formato que o front já usa (id, tipo, valor, descricao, status, tx_hash, created_at). */
    public function getStatement(string $userSlug, int $limit = 50): array
    {
        $limit = max(1, min(200, $limit));
        $sql = 'SELECT j.id AS journal_id, j.kind, j.description, j.created_at, l.amount_cents, w.status AS wd_status
                  FROM polaris_journal_lines l
                  JOIN polaris_accounts a ON a.id = l.account_id
                  JOIN polaris_journal j  ON j.id = l.journal_id
             LEFT JOIN polaris_withdrawals w ON w.journal_id = j.id
                 WHERE a.code = ?
              ORDER BY l.id DESC LIMIT ' . $limit;
        $st = $this->db->prepare($sql);
        $st->execute([self::userCode($userSlug)]);

        $statusMap = ['requested' => 'pendente', 'processing' => 'processando', 'paid' => 'liquidado', 'failed' => 'falhou'];
        $out = [];
        foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) {
            $out[] = [
                'id'         => (int)$r['journal_id'],
                'tipo'       => (string)$r['kind'],
                'valor'      => round(((int)$r['amount_cents']) / 100, 2),
                'descricao'  => (string)$r['description'],
                'status'     => $r['wd_status'] !== null ? ($statusMap[$r['wd_status']] ?? 'pendente') : 'liquidado',
                'tx_hash'    => 'LED-' . (int)$r['journal_id'],
                'created_at' => (string)$r['created_at'],
            ];
        }
        return $out;
    }

    public function getWithdrawal(int $id): ?array
    {
        $st = $this->db->prepare('SELECT * FROM polaris_withdrawals WHERE id = ?');
        $st->execute([$id]);
        $w = $st->fetch(PDO::FETCH_ASSOC);
        return $w ?: null;
    }

    // ───────────────────────── operações de dinheiro ─────────────────────────

    /** Crédito de depósito confirmado pelo PSP. Idempotente por (provedor, id externo). */
    public function creditDeposit(string $userSlug, int $cents, string $provider, string $externalId, array $meta = []): array
    {
        $this->assertCents($cents);
        $provider = strtolower(preg_replace('/[^a-z0-9_\-]/i', '', $provider) ?? '');
        $externalId = trim($externalId);
        if ($provider === '' || $externalId === '' || strlen($externalId) > 120) {
            throw new LedgerException(LedgerException::INVALID, 'Identificação do pagamento inválida.');
        }

        $userId = $this->ensureUserAccount($userSlug);
        $pspId  = $this->ensureAccount(self::ACC_PSP, 'psp_clearing', null);
        $key    = 'dep:' . $provider . ':' . $externalId;

        $post = $this->transact(function () use ($key, $userId, $pspId, $cents, $provider, $meta) {
            return $this->postInTx(
                $key, 'deposito_pix', [$userId => $cents, $pspId => -$cents],
                'Depósito Pix confirmado', $meta + ['provider' => $provider]
            );
        });

        return $post + ['balance_cents' => $this->getBalanceCents($userSlug)];
    }

    /** Débito de compra (ex.: Polaris Mart). Idempotente por (cliente, chave do cliente). */
    public function chargeUser(string $userSlug, int $cents, string $clientKey, string $kind, string $description, array $meta = []): array
    {
        $this->assertCents($cents);
        if (trim($clientKey) === '') {
            throw new LedgerException(LedgerException::INVALID, 'Chave de idempotência obrigatória.');
        }

        $userId = $this->ensureUserAccount($userSlug);
        $revId  = $this->ensureAccount(self::ACC_REVENUE_MART, 'revenue', null);
        $key    = 'chg:' . $userSlug . ':' . substr(hash('sha256', $clientKey), 0, 40);

        $post = $this->transact(function () use ($key, $kind, $userId, $revId, $cents, $description, $meta) {
            return $this->postInTx($key, $kind, [$userId => -$cents, $revId => $cents], $description, $meta);
        });

        return $post + ['balance_cents' => $this->getBalanceCents($userSlug)];
    }

    /**
     * Pedido de saque: reserva o saldo (cliente -> saques pendentes) e registra o saque como 'requested'.
     * NÃO envia dinheiro: isso é com o PayoutGateway, fora da transação.
     * Toda a verificação (duplicado, limite diário, saldo) roda com a conta do cliente TRAVADA,
     * então dois pedidos simultâneos do mesmo cliente são atendidos um de cada vez.
     */
    public function requestWithdrawal(string $userSlug, int $cents, string $pixKeyType, string $pixKey, string $clientKey): array
    {
        $this->assertCents($cents);
        [$type, $key] = self::normalizePixKey($pixKeyType, $pixKey);

        if ($cents < self::MIN_WITHDRAWAL_CENTS) {
            throw new LedgerException(LedgerException::INVALID, 'O valor mínimo de saque é R$ 5,00.');
        }
        $max = $this->limit('POLARIS_BANK_LIMITE_SAQUE_CENTS', self::DEFAULT_MAX_WITHDRAWAL_CENTS);
        if ($cents > $max) {
            throw new LedgerException(LedgerException::LIMIT, 'Valor acima do limite por saque (R$ ' . number_format($max / 100, 2, ',', '.') . ').');
        }
        $dailyMax = $this->limit('POLARIS_BANK_LIMITE_DIARIO_CENTS', self::DEFAULT_MAX_DAILY_CENTS);
        if (trim($clientKey) === '') {
            throw new LedgerException(LedgerException::INVALID, 'Chave de idempotência obrigatória.');
        }

        $userId    = $this->ensureUserAccount($userSlug);
        $pendingId = $this->ensureAccount(self::ACC_WITHDRAWALS_PENDING, 'withdrawals_pending', null);
        $idemKey   = 'wd:' . $userSlug . ':' . substr(hash('sha256', $clientKey), 0, 40);

        return $this->transact(function () use ($userSlug, $cents, $type, $key, $dailyMax, $userId, $pendingId, $idemKey) {
            // 1) trava as contas (ordem crescente de id) — serializa os saques deste cliente
            $locked = $this->lockAccounts([$userId, $pendingId]);

            // 2) repetição do mesmo pedido? devolve o resultado original, sem lançar de novo
            $st = $this->db->prepare('SELECT id, status, amount_cents, pix_key FROM polaris_withdrawals WHERE idempotency_key = ? FOR UPDATE');
            $st->execute([$idemKey]);
            $ex = $st->fetch(PDO::FETCH_ASSOC);
            if ($ex) {
                if ((int)$ex['amount_cents'] !== $cents || (string)$ex['pix_key'] !== $key) {
                    throw new LedgerException(LedgerException::STATE, 'Esta chave de idempotência já foi usada em outro saque.');
                }
                return [
                    'withdrawal_id' => (int)$ex['id'], 'status' => (string)$ex['status'],
                    'amount_cents' => (int)$ex['amount_cents'], 'duplicate' => true,
                    'balance_cents' => $locked[$userId]['balance'],
                ];
            }

            // 3) limite das últimas 24h (contas travadas: nenhum outro saque deste cliente corre junto)
            $st = $this->db->prepare(
                "SELECT COALESCE(SUM(amount_cents), 0) FROM polaris_withdrawals
                  WHERE user_slug = ? AND status IN ('requested','processing','paid')
                    AND created_at >= (NOW() - INTERVAL 1 DAY)"
            );
            $st->execute([$userSlug]);
            $usado = (int)$st->fetchColumn();
            if ($usado + $cents > $dailyMax) {
                throw new LedgerException(LedgerException::LIMIT, 'Limite diário de saques excedido.');
            }

            // 4) lançamento (checa saldo com a linha travada) + registro do saque
            $post = $this->postInTx(
                $idemKey, 'saque_pix', [$userId => -$cents, $pendingId => $cents],
                'Saque Pix solicitado', ['pix_key_type' => $type, 'pix_key_mask' => self::maskPixKey($key)]
            );
            if ($post['duplicate']) {
                throw new RuntimeException('Estado inconsistente: lançamento de saque já existe sem o saque.');
            }

            $ins = $this->db->prepare(
                "INSERT INTO polaris_withdrawals (user_slug, amount_cents, pix_key, pix_key_type, status, journal_id, idempotency_key)
                 VALUES (?, ?, ?, ?, 'requested', ?, ?)"
            );
            $ins->execute([$userSlug, $cents, $key, $type, $post['journal_id'], $idemKey]);

            return [
                'withdrawal_id' => (int)$this->db->lastInsertId(), 'status' => 'requested',
                'amount_cents' => $cents, 'duplicate' => false,
                'balance_cents' => $locked[$userId]['balance'] - $cents,
            ];
        });
    }

    /** requested -> processing, atômico: só um processo consegue "pegar" o saque para enviar. */
    public function claimWithdrawal(int $id): bool
    {
        $st = $this->db->prepare("UPDATE polaris_withdrawals SET status = 'processing' WHERE id = ? AND status = 'requested'");
        $st->execute([$id]);
        return $st->rowCount() === 1;
    }

    /**
     * Guarda a referência do provedor de um saque aceito e ainda em processamento (só a primeira vez).
     * É por ela que a conciliação pergunta ao provedor se o Pix foi pago.
     */
    public function setWithdrawalPspRef(int $id, string $pspRef): bool
    {
        $st = $this->db->prepare(
            "UPDATE polaris_withdrawals SET psp_ref = ? WHERE id = ? AND status = 'processing' AND (psp_ref IS NULL OR psp_ref = '')"
        );
        $st->execute([$this->cut($pspRef, 120), $id]);
        return $st->rowCount() === 1;
    }

    /** Saques que ainda não chegaram a um fim (para a conciliação com o provedor), mais antigos primeiro. */
    public function listOpenWithdrawals(int $limit = 50): array
    {
        $st = $this->db->prepare(
            "SELECT * FROM polaris_withdrawals WHERE status IN ('requested','processing') ORDER BY id ASC LIMIT " . max(1, min(500, $limit))
        );
        $st->execute();
        return $st->fetchAll(PDO::FETCH_ASSOC);
    }

    /** Baixa do saque pago: saques pendentes -> PSP. Idempotente. */
    public function markWithdrawalPaid(int $id, string $pspRef): array
    {
        $pspId     = $this->ensureAccount(self::ACC_PSP, 'psp_clearing', null);
        $pendingId = $this->ensureAccount(self::ACC_WITHDRAWALS_PENDING, 'withdrawals_pending', null);

        return $this->transact(function () use ($id, $pspRef, $pspId, $pendingId) {
            $w = $this->lockWithdrawal($id);
            if ($w['status'] === 'paid') {
                return ['ok' => true, 'duplicate' => true];
            }
            if (!in_array($w['status'], ['requested', 'processing'], true)) {
                throw new LedgerException(LedgerException::STATE, 'Saque em estado que não permite baixa.');
            }
            $this->postInTx(
                'wd-paid:' . $id, 'saque_pix_pago',
                [$pendingId => -$w['amount_cents'], $pspId => $w['amount_cents']],
                'Saque Pix pago', ['psp_ref' => $pspRef]
            );
            $up = $this->db->prepare("UPDATE polaris_withdrawals SET status = 'paid', psp_ref = ? WHERE id = ?");
            $up->execute([$this->cut($pspRef, 120), $id]);
            return ['ok' => true, 'duplicate' => false];
        });
    }

    /**
     * Recusa DEFINITIVA do provedor: estorna o valor ao cliente. Idempotente.
     * Nunca chamar em timeout/erro de rede (não se sabe se pagou): use 'processing' e concilie.
     */
    public function failWithdrawal(int $id, string $reason): array
    {
        $w0 = $this->getWithdrawal($id);
        if ($w0 === null) {
            throw new LedgerException(LedgerException::STATE, 'Saque não encontrado.');
        }
        $userId    = $this->ensureUserAccount((string)$w0['user_slug']);
        $pendingId = $this->ensureAccount(self::ACC_WITHDRAWALS_PENDING, 'withdrawals_pending', null);

        return $this->transact(function () use ($id, $reason, $userId, $pendingId) {
            $w = $this->lockWithdrawal($id);
            if ($w['status'] === 'failed') {
                return ['ok' => true, 'duplicate' => true];
            }
            if (!in_array($w['status'], ['requested', 'processing'], true)) {
                throw new LedgerException(LedgerException::STATE, 'Saque em estado que não permite estorno.');
            }
            $this->postInTx(
                'wd-rev:' . $id, 'saque_pix_estornado',
                [$pendingId => -$w['amount_cents'], $userId => $w['amount_cents']],
                'Saque Pix estornado', ['motivo' => $this->cut($reason, 200)]
            );
            $up = $this->db->prepare("UPDATE polaris_withdrawals SET status = 'failed', failure_reason = ? WHERE id = ?");
            $up->execute([$this->cut($reason, 255), $id]);
            return ['ok' => true, 'duplicate' => false];
        });
    }

    /** Registro de evento de webhook. false = já recebido antes. (A idempotência real do crédito está em creditDeposit.) */
    public function recordWebhookEvent(string $provider, string $eventId, string $payload): bool
    {
        try {
            $st = $this->db->prepare('INSERT INTO polaris_webhook_events (provider, event_id, payload) VALUES (?, ?, ?)');
            $st->execute([substr($provider, 0, 40), substr($eventId, 0, 160), substr($payload, 0, 200000)]);
            return true;
        } catch (PDOException $e) {
            if ((int)($e->errorInfo[1] ?? 0) === 1062) {
                return false;
            }
            throw $e;
        }
    }

    /** Conciliação interna. 'ok' => true só se tudo bate. Rode todo dia e depois de cada teste. */
    public function reconcile(): array
    {
        $total = (int)$this->db->query('SELECT COALESCE(SUM(amount_cents), 0) FROM polaris_journal_lines')->fetchColumn();
        $unbalanced = $this->db->query(
            'SELECT journal_id, SUM(amount_cents) AS soma FROM polaris_journal_lines GROUP BY journal_id HAVING SUM(amount_cents) <> 0'
        )->fetchAll(PDO::FETCH_ASSOC);
        $drift = $this->db->query(
            'SELECT a.code, a.balance_cents, COALESCE(SUM(l.amount_cents), 0) AS soma
               FROM polaris_accounts a LEFT JOIN polaris_journal_lines l ON l.account_id = a.id
              GROUP BY a.id, a.code, a.balance_cents
             HAVING a.balance_cents <> COALESCE(SUM(l.amount_cents), 0)'
        )->fetchAll(PDO::FETCH_ASSOC);
        $negative = $this->db->query(
            "SELECT code, balance_cents FROM polaris_accounts WHERE kind = 'user' AND balance_cents < 0"
        )->fetchAll(PDO::FETCH_ASSOC);

        return [
            'ok' => $total === 0 && !$unbalanced && !$drift && !$negative,
            'soma_total_cents' => $total,
            'lancamentos_desbalanceados' => $unbalanced,
            'contas_divergentes' => $drift,
            'clientes_negativos' => $negative,
        ];
    }

    // ───────────────────────── internos ─────────────────────────

    private static function userCode(string $userSlug): string
    {
        return 'user:' . $userSlug;
    }

    private function assertCents(int $cents): void
    {
        if ($cents <= 0 || $cents > self::MAX_AMOUNT_CENTS) {
            throw new LedgerException(LedgerException::INVALID, 'Valor fora do intervalo permitido.');
        }
    }

    private function limit(string $constName, int $default): int
    {
        return defined($constName) ? max(0, (int)constant($constName)) : $default;
    }

    private function cut(string $s, int $max): string
    {
        return function_exists('mb_substr') ? mb_substr($s, 0, $max) : substr($s, 0, $max);
    }

    /** Chamar FORA de transação (usa leitura simples; roda em autocommit). */
    private function ensureUserAccount(string $userSlug): int
    {
        $userSlug = trim($userSlug);
        if ($userSlug === '' || strlen($userSlug) > 120) {
            throw new LedgerException(LedgerException::INVALID, 'Cliente inválido.');
        }
        return $this->ensureAccount(self::userCode($userSlug), 'user', $userSlug);
    }

    /** Chamar FORA de transação. */
    private function ensureAccount(string $code, string $kind, ?string $userSlug): int
    {
        if ($this->db->inTransaction()) {
            throw new \LogicException('ensureAccount deve rodar fora de transação.');
        }
        $ins = $this->db->prepare('INSERT IGNORE INTO polaris_accounts (code, kind, user_slug) VALUES (?, ?, ?)');
        $ins->execute([$code, $kind, $userSlug]);
        $sel = $this->db->prepare('SELECT id FROM polaris_accounts WHERE code = ?');
        $sel->execute([$code]);
        $id = $sel->fetchColumn();
        if ($id === false) {
            throw new RuntimeException('Conta do ledger indisponível.');
        }
        return (int)$id;
    }

    /** Executa $fn numa transação; repete se o MySQL abortar por deadlock (1213) ou lock wait (1205). */
    private function transact(callable $fn)
    {
        if ($this->db->inTransaction()) {
            throw new \LogicException('Transação já aberta: operações do ledger não podem ser aninhadas.');
        }
        $attempt = 0;
        while (true) {
            $attempt++;
            try {
                $this->db->beginTransaction();
                $result = $fn();
                $this->db->commit();
                return $result;
            } catch (Throwable $e) {
                if ($this->db->inTransaction()) {
                    try {
                        $this->db->rollBack();
                    } catch (Throwable $ignored) {
                    }
                }
                $retryable = $e instanceof PDOException && in_array((int)($e->errorInfo[1] ?? 0), [1213, 1205], true);
                if ($retryable && $attempt < 3) {
                    usleep(random_int(20000, 90000));
                    continue;
                }
                throw $e;
            }
        }
    }

    /** @return array<int,array{kind:string,balance:int}> contas travadas, indexadas por id */
    private function lockAccounts(array $ids): array
    {
        $ids = array_values(array_unique(array_map('intval', $ids)));
        sort($ids);
        $in = implode(',', array_fill(0, count($ids), '?'));
        $st = $this->db->prepare("SELECT id, kind, balance_cents FROM polaris_accounts WHERE id IN ($in) ORDER BY id FOR UPDATE");
        $st->execute($ids);
        $rows = [];
        foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) {
            $rows[(int)$r['id']] = ['kind' => (string)$r['kind'], 'balance' => (int)$r['balance_cents']];
        }
        if (count($rows) !== count($ids)) {
            throw new RuntimeException('Conta inexistente no ledger.');
        }
        return $rows;
    }

    private function lockWithdrawal(int $id): array
    {
        $st = $this->db->prepare('SELECT id, user_slug, amount_cents, status FROM polaris_withdrawals WHERE id = ? FOR UPDATE');
        $st->execute([$id]);
        $w = $st->fetch(PDO::FETCH_ASSOC);
        if (!$w) {
            throw new LedgerException(LedgerException::STATE, 'Saque não encontrado.');
        }
        $w['id'] = (int)$w['id'];
        $w['amount_cents'] = (int)$w['amount_cents'];
        return $w;
    }

    /**
     * Grava um lançamento DENTRO de uma transação já aberta.
     * $lines: [idDaConta => centavosComSinal]; a soma tem de ser 0.
     * O INSERT do journal vem primeiro de propósito: a chave UNIQUE faz uma repetição simultânea
     * esperar a original terminar e então cair no ramo "duplicate", em vez de falhar por saldo.
     *
     * @return array{journal_id:int, duplicate:bool}
     */
    private function postInTx(string $idemKey, string $kind, array $lines, string $description, array $meta): array
    {
        if ($idemKey === '' || strlen($idemKey) > 200) {
            throw new LedgerException(LedgerException::INVALID, 'Chave de idempotência inválida.');
        }
        $sum = 0;
        foreach ($lines as $amt) {
            if (!is_int($amt) || $amt === 0) {
                throw new LedgerException(LedgerException::INVALID, 'Lançamento inválido.');
            }
            $sum += $amt;
        }
        if (count($lines) < 2 || $sum !== 0) {
            throw new LedgerException(LedgerException::INVALID, 'Lançamento desbalanceado.');
        }

        try {
            $ins = $this->db->prepare('INSERT INTO polaris_journal (idempotency_key, kind, description, meta) VALUES (?, ?, ?, ?)');
            $ins->execute([
                $idemKey, $kind, $this->cut($description, 255),
                $meta ? json_encode($meta, JSON_UNESCAPED_UNICODE) : null,
            ]);
        } catch (PDOException $e) {
            if ((int)($e->errorInfo[1] ?? 0) === 1062) {
                $st = $this->db->prepare('SELECT id FROM polaris_journal WHERE idempotency_key = ? LOCK IN SHARE MODE');
                $st->execute([$idemKey]);
                $existing = $st->fetchColumn();
                if ($existing === false) {
                    throw $e;
                }
                return ['journal_id' => (int)$existing, 'duplicate' => true];
            }
            throw $e;
        }
        $journalId = (int)$this->db->lastInsertId();

        $locked = $this->lockAccounts(array_keys($lines));
        $upd = $this->db->prepare(
            "UPDATE polaris_accounts SET balance_cents = balance_cents + ?
              WHERE id = ? AND (kind <> 'user' OR balance_cents + ? >= 0)"
        );
        $lin = $this->db->prepare('INSERT INTO polaris_journal_lines (journal_id, account_id, amount_cents) VALUES (?, ?, ?)');

        foreach ($lines as $accId => $amt) {
            $accId = (int)$accId;
            if ($locked[$accId]['kind'] === 'user' && $locked[$accId]['balance'] + $amt < 0) {
                throw new LedgerException(LedgerException::INSUFFICIENT_FUNDS, 'Saldo insuficiente.');
            }
            $upd->execute([$amt, $accId, $amt]);
            if ($upd->rowCount() !== 1) {
                throw new LedgerException(LedgerException::INSUFFICIENT_FUNDS, 'Saldo insuficiente.');
            }
            $lin->execute([$journalId, $accId, $amt]);
        }

        return ['journal_id' => $journalId, 'duplicate' => false];
    }
}
