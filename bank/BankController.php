<?php
declare(strict_types=1);

namespace Polaris\Bank;

use PDO;
use Exception;
use Polaris\Auth\AuthService;
use Polaris\Bank\Crypto\WalletService;
use Polaris\Bank\Crypto\PolarisCoinLedger;
use Polaris\Security\RbacService;
use Polaris\Connectors\MercadoPagoConnector;

/**
 * Controller Financeiro do Polaris Bank (PIX, Carteira Cripto & Liquidação)
 */
class BankController
{
    private WalletService $walletService;
    private PolarisCoinLedger $ledger;
    private AnalyticsService $analyticsService;
    private AuthService $authService;
    private RbacService $rbacService;
    private ?PDO $db;
    private ?LedgerService $moneyLedger = null;
    private ?PayoutGatewayInterface $payout;

    public function __construct(
        ?WalletService $walletService = null,
        ?PolarisCoinLedger $ledger = null,
        ?AnalyticsService $analyticsService = null,
        ?AuthService $authService = null,
        ?RbacService $rbacService = null,
        ?PDO $db = null,
        ?LedgerService $moneyLedger = null,
        ?PayoutGatewayInterface $payout = null
    ) {
        $this->walletService = $walletService ?? new WalletService();
        $this->ledger = $ledger ?? new PolarisCoinLedger();
        $this->analyticsService = $analyticsService ?? new AnalyticsService();
        $this->authService = $authService ?? new AuthService();
        $this->rbacService = $rbacService ?? new RbacService();
        $this->db = $db ?? $this->resolveDb();
        // Dinheiro em BRL só passa pelo ledger. Sem banco de dados: falha fechada (503), sem fallback em arquivo.
        $this->moneyLedger = $moneyLedger ?? ($this->db ? new LedgerService($this->db) : null);
        // Sem provedor injetado, o do config.php é montado só quando um saque precisa dele.
        $this->payout = $payout;
    }

    /** Provedor do saque: Mercado Pago quando configurado; senão o vazio (o saque fica reservado). */
    private function payout(): PayoutGatewayInterface
    {
        if ($this->payout === null) {
            $url = self::carregarConectores() && function_exists('polaris_mp_notification_url') && function_exists('polaris_mp_host_publico')
                ? polaris_mp_notification_url(polaris_mp_host_publico()) . '?polaris_payout=1'
                : null;
            $this->payout = MercadoPagoPayoutGateway::fromConfig($url) ?? new NullPayoutGateway();
        }
        return $this->payout;
    }

    /** As funções do Mercado Pago que já existem (cobrança Pix, URL de notificação). */
    private static function carregarConectores(): bool
    {
        if (function_exists('polaris_mp_criar_cobranca_pix')) {
            return true;
        }
        if (!defined('POLARIS_CONECTORES_SO_FUNCOES')) {
            define('POLARIS_CONECTORES_SO_FUNCOES', true);
        }
        foreach ([__DIR__ . '/../conectores.php', __DIR__ . '/../api/conectores.php'] as $arq) {
            if (is_file($arq)) {
                require_once $arq;
                break;
            }
        }
        return function_exists('polaris_mp_criar_cobranca_pix');
    }

    private function resolveDb(): ?PDO
    {
        if (function_exists('polaris_get_db')) {
            $db = polaris_get_db();
            if ($db !== null) {
                return $db;
            }
        }

        return null;
    }

    public function handle(string $action, array $params = []): void
    {
        $user = $this->authService->resolveCurrentUser();
        if (!$user) {
            polaris_json_response(['ok' => false, 'error' => 'Autenticação necessária para acessar o Polaris Bank.'], 401);
        }
        if (!empty($user['crianca'])) {
            polaris_json_response(['ok' => false, 'error' => 'Contas para menores de 18 anos não possuem acesso ao Polaris Bank.'], 403);
        }

        $userSlug = $user['slug'];
        $userEmail = $user['email'] ?? 'contatostarspolaris@gmail.com';

        switch ($action) {
            case 'carteira':
            case 'wallet':
                $ledger = $this->requireLedger();
                try {
                    $walletData = $this->getWalletRecord($userSlug, $userEmail);
                    // PLC: a mesma carteira e o mesmo saldo que o `transferir` usa (WalletService + ledger).
                    // Antes, endereço e saldo vinham de polaris_wallets, com outra chave e saldo sempre zero.
                    $plcWallet = $this->walletService->getOrCreateWallet($userSlug);
                    $saldoCents = $ledger->getBalanceCents($userSlug);
                    $history = $ledger->getStatement($userSlug, 50);
                } catch (\Throwable $e) {
                    $this->ledgerFail($e);
                }

                polaris_json_response([
                    'ok' => true,
                    'user_slug' => $userSlug,
                    'email' => $userEmail,
                    'address' => $plcWallet['address'],
                    'balance_brl' => round($saldoCents / 100, 2),
                    'balance_plc' => (float)($plcWallet['balance_plc'] ?? 0),
                    'chave_pix' => $walletData['chave_pix_padrao'] ?? $userEmail,
                    'history' => $history,
                ]);
                break;

            case 'pix_deposito':
            case 'depositar_pix':
                // DESLIGADO por padrão (POLARIS_BANK_PIX_ATIVO). Desde 19/11/2026 é cobrança Pix do Mercado Pago
                // com o dono na referência, creditada só pela confirmação consultada na API (webhook/conciliação).
                // Antes era um BRCode estático para uma chave fixa, sem como saber quem pagou.
                if (!(defined('POLARIS_BANK_PIX_ATIVO') && POLARIS_BANK_PIX_ATIVO === true)) {
                    polaris_json_response(['ok' => false, 'error' => 'Depósito via Pix indisponível no momento.'], 503);
                }
                // Cobrança Pix do Mercado Pago com o dono na referência; quem credita é a confirmação do
                // pagamento (webhook ou conciliação), consultada na API do Mercado Pago. Nada sobe aqui.
                try {
                    $cents = LedgerService::toCents($params['valor'] ?? $params['amount'] ?? '');
                } catch (\Throwable $e) {
                    polaris_json_response(['ok' => false, 'error' => 'Valor inválido.'], 400);
                }
                if ($cents < 100) {
                    polaris_json_response(['ok' => false, 'error' => 'O valor mínimo para depósito via PIX é R$ 1,00.'], 400);
                }
                $teto = defined('MERCADOPAGO_VALOR_MAXIMO_AUTOMATICO') && MERCADOPAGO_VALOR_MAXIMO_AUTOMATICO > 0
                    ? (float) MERCADOPAGO_VALOR_MAXIMO_AUTOMATICO : 500.0;
                if ($cents > (int) round($teto * 100)) {
                    polaris_json_response(['ok' => false, 'error' => 'Depósito acima do limite automático (R$ ' . number_format($teto, 2, ',', '.') . ').'], 400);
                }
                if (!self::carregarConectores() || !function_exists('polaris_conector_configurado')
                    || !polaris_conector_configurado('MERCADOPAGO_ACCESS_TOKEN')) {
                    polaris_json_response(['ok' => false, 'error' => 'Depósito via Pix indisponível: Mercado Pago não configurado.'], 503);
                }
                $ref = DepositoPixMercadoPago::referencia($userSlug);
                $cob = polaris_mp_criar_cobranca_pix($ref, $cents / 100, 'Deposito no Polaris Bank', $userEmail);
                if (empty($cob['ok'])) {
                    polaris_json_response(['ok' => false, 'error' => $cob['erro'] ?? 'Não consegui gerar a cobrança Pix agora.'], 502);
                }
                polaris_json_response([
                    'ok' => true,
                    'tx_id' => (string)($cob['payment_id'] ?? ''),
                    'valor' => round($cents / 100, 2),
                    'pix_copia_cola' => $cob['qr_code_copia_cola'] ?? null,
                    'qr_code_base64' => $cob['qr_code_base64'] ?? null,
                    'expira_em' => $cob['expira_em'] ?? null,
                    'mensagem' => 'Cobrança Pix gerada. O saldo sobe quando o Mercado Pago confirmar o pagamento.'
                ]);
                break;

            case 'pix_saque':
            case 'sacar_pix':
                // TRAVA: saque debita o saldo e fica retido. Desligado por padrão.
                if (!(defined('POLARIS_BANK_DINHEIRO_REAL') && POLARIS_BANK_DINHEIRO_REAL === true)) {
                    polaris_json_response(['ok' => false, 'error' => 'Saque Pix desligado nesta instalação.', 'motivo' => 'bank_desligado'], 503);
                }
                $this->acaoSaque($userSlug, $params);
                break;

            case 'pix_saque_conciliar':
                // Leva os saques em aberto ao fim, perguntando ao provedor. Só admin; também roda pelo
                // cron (ferramentas/conciliar-saques.php) e a cada notificação do Mercado Pago.
                $this->rbacService->requireAdmin($user);
                $ledger = $this->requireLedger();
                try {
                    $resumo = SaquesPix::conciliarTodos($ledger, $this->payout(), (int)($params['limite'] ?? 50));
                } catch (\Throwable $e) {
                    $this->ledgerFail($e);
                }
                polaris_json_response(['ok' => true, 'provedor_configurado' => $this->payout()->isConfigured(), 'resumo' => $resumo]);
                break;

            case 'pix_liquidar':
            case 'liquidar_webhook_sim':
                // Liquidação SIMULADA (teste): credita saldo sem pagamento real. Só o master e
                // só com POLARIS_PERMITIR_SIMULACAO=true no config.php (desligado em produção).
                if (empty($user['master_admin']) || !(defined('POLARIS_PERMITIR_SIMULACAO') && POLARIS_PERMITIR_SIMULACAO === true)) {
                    polaris_json_response(['ok' => false, 'error' => 'Ação não disponível.'], 403);
                }
                $ledger = $this->requireLedger();
                try {
                    $valorCents = min(LedgerService::toCents($params['valor'] ?? 100), 1000000); // teto R$ 10.000,00
                    $txId = trim((string)($params['tx_id'] ?? ''));
                    $txConfirmada = $txId !== '' ? $txId : ('SIM-' . bin2hex(random_bytes(6)));
                    $res = $ledger->creditDeposit($userSlug, $valorCents, 'simulacao', $txConfirmada, ['simulado' => true]);
                } catch (\Throwable $e) {
                    $this->ledgerFail($e);
                }

                polaris_json_response([
                    'ok' => true,
                    'tx_id' => $txConfirmada,
                    'valor_creditado' => round($valorCents / 100, 2),
                    'novo_saldo_brl' => round($res['balance_cents'] / 100, 2),
                    'duplicado' => !empty($res['duplicate']),
                    'mensagem' => 'Crédito de TESTE aplicado (simulação). Não houve pagamento real.'
                ]);
                break;

            case 'mart_comprar':
            case 'comprar_servico':
                // TRAVA: compra no Mart debita o saldo. Mesma flag da compra com saldo (polaris.php).
                if (!(defined('POLARIS_MART_DINHEIRO_REAL') && POLARIS_MART_DINHEIRO_REAL === true)) {
                    polaris_json_response(['ok' => false, 'error' => 'A compra no Mart com saldo está desligada nesta instalação.', 'motivo' => 'mart_desligado'], 503);
                }
                $servicoId = trim((string)($params['servico_id'] ?? ''));
                $servicoNome = trim((string)($params['servico_nome'] ?? 'Serviço Polaris Mart'));
                if ($servicoId === '') {
                    polaris_json_response(['ok' => false, 'error' => 'Identificador e valor do serviço são obrigatórios.'], 400);
                }

                $ledger = $this->requireLedger();
                try {
                    // O preço é o do catálogo, no servidor. Vinha do navegador
                    // (valor_brl): o "Plano Premium Anual" saiu por R$ 0,01 com
                    // recibo ATIVADO e pedido ativo gravado.
                    $itemCatalogo = null;
                    foreach ((new \Polaris\Mart\CatalogService())->getShowcase($userSlug) as $produto) {
                        if (($produto['id'] ?? '') === $servicoId) { $itemCatalogo = $produto; break; }
                    }
                    if ($itemCatalogo === null) {
                        polaris_json_response(['ok' => false, 'error' => 'Serviço fora do catálogo.'], 404);
                    }
                    if (($itemCatalogo['tipo'] ?? '') === 'afiliado') {
                        polaris_json_response(['ok' => false, 'error' => 'Produto de afiliado deve ser adquirido no link do parceiro.'], 400);
                    }
                    $cents = LedgerService::toCents($itemCatalogo['price']);
                    $res = $ledger->chargeUser(
                        $userSlug, $cents,
                        $this->idempotencyKey($userSlug, 'mart|' . $servicoId . '|' . $cents, $params, 10),
                        'compra_mart', "Compra no Polaris Mart: {$servicoNome}",
                        ['servico_id' => $servicoId, 'servico_nome' => $servicoNome]
                    );
                } catch (\Throwable $e) {
                    $this->ledgerFail($e);
                }
                $txId = 'LED-' . $res['journal_id'];

                if (empty($res['duplicate']) && $this->db) {
                    try {
                        $stmt = $this->db->prepare("INSERT INTO polaris_mart_orders (user_slug, servico_id, servico_nome, valor_brl, status, tx_hash) VALUES (?, ?, ?, ?, 'ativo', ?)");
                        $stmt->execute([$userSlug, $servicoId, $servicoNome, number_format($cents / 100, 2, '.', ''), $txId]);
                    } catch (Exception $e) {
                        error_log('[polaris-bank] pedido do Mart não gravado (' . $txId . '): ' . $e->getMessage());
                    }
                }

                $clubFile = __DIR__ . '/../api/club/beneficios.php';
                if (!function_exists('polaris_club_beneficios_de') && file_exists($clubFile)) {
                    require_once $clubFile;
                }
                $userPlan = (string)($user['plano'] ?? 'free');
                $valorUsd = round(($cents / 100) / (defined('COTACAO_USD_BRL') && COTACAO_USD_BRL > 0 ? COTACAO_USD_BRL : 5.10), 4);
                $clubInfo = function_exists('polaris_club_beneficios_de')
                    ? polaris_club_beneficios_de($userPlan)
                    : ['plano' => $userPlan, 'frete_gratis_acima_usd' => null, 'cashback_multiplicador' => 1.0, 'origem' => 'padrao'];
                $freteGratis = function_exists('polaris_club_tem_frete_gratis')
                    ? polaris_club_tem_frete_gratis($userPlan, $valorUsd)
                    : false;
                $cashbackUsd = function_exists('polaris_club_cashback_usd')
                    ? polaris_club_cashback_usd($userPlan, round($valorUsd * 0.01, 4))
                    : 0.0;

                polaris_json_response([
                    'ok' => true,
                    'servico_id' => $servicoId,
                    'servico_nome' => $servicoNome,
                    'valor_debitado' => round($cents / 100, 2),
                    'novo_saldo_brl' => round($res['balance_cents'] / 100, 2),
                    'tx_hash' => $txId,
                    'duplicado' => !empty($res['duplicate']),
                    'frete_gratis' => $freteGratis,
                    'cashback_usd' => $cashbackUsd,
                    'club' => $clubInfo,
                    'recibo' => [
                        'comprador' => $userEmail,
                        'data' => date('d/m/Y H:i:s'),
                        'status' => 'ATIVADO'
                    ],
                    'mensagem' => "Contratação confirmada! R$ " . number_format($cents / 100, 2, ',', '.') . " debitados da sua carteira."
                ]);
                break;

            case 'transferir':
            case 'transfer':
                // TRAVA: transferência movimenta saldo com valor escolhido pelo usuário. Desligada por padrão.
                if (!(defined('POLARIS_BANK_DINHEIRO_REAL') && POLARIS_BANK_DINHEIRO_REAL === true)) {
                    polaris_json_response(['ok' => false, 'error' => 'Transferência desligada nesta instalação.', 'motivo' => 'bank_desligado'], 503);
                }
                $target = trim((string)($params['destinatario'] ?? $params['to'] ?? ''));
                $amount = (float)($params['valor'] ?? $params['amount'] ?? 0.0);

                if ($target === '' || $amount <= 0) {
                    polaris_json_response(['ok' => false, 'error' => 'Destinatário e valor positivo são obrigatórios.'], 400);
                }
                // Conta própria (por slug ou pelo endereço) não é transferência: bloqueado também no servidor.
                $enderecoProprio = (string)($this->walletService->getOrCreateWallet($userSlug)['address'] ?? '');
                if (strcasecmp($target, $userSlug) === 0 || ($enderecoProprio !== '' && strcasecmp($target, $enderecoProprio) === 0)) {
                    polaris_json_response(['ok' => false, 'error' => 'Não é possível transferir PLC para a própria conta.'], 400);
                }

                // Destino por slug precisa ser uma pessoa que existe. Antes,
                // transferir pra um slug qualquer CRIAVA uma carteira (com chave
                // privada) pra ele.
                if (!str_starts_with($target, '0x') && !$this->slugExiste($target)) {
                    polaris_json_response(['ok' => false, 'error' => 'Destinatário não encontrado.'], 404);
                }
                $res = $this->walletService->transfer($userSlug, $target, $amount);
                polaris_json_response($res, !empty($res['ok']) ? 200 : 400);
                break;

            case 'radar_stars_polaris':
            case 'radar_analytics':
            case 'risk_scores':
                $this->rbacService->requireAdmin($user);
                $windowHours = max(1, min(720, (int)($params['window_hours'] ?? 24)));
                $scores = $this->analyticsService->generateRadarRiskScores($windowHours);
                polaris_json_response(['ok' => true, 'radar' => $scores]);
                break;

            case 'painel_roi':
            case 'roi_dashboard':
            case 'faturamento_master':
            case 'analytics_master':
                $this->rbacService->requireAdmin($user);
                $unifiedRoi = $this->analyticsService->getUnifiedRoiDashboard();
                $saldoTotalBrl = null;
                $totalEntradas = 0.0;
                $totalSaidas = 0.0;
                $extratoRecente = [];
                if ($this->moneyLedger !== null) {
                    try {
                        $saldoTotalBrl = round($this->moneyLedger->getBalanceCents($userSlug) / 100, 2);
                        $history = $this->moneyLedger->getStatement($userSlug, 50);
                        foreach ($history as $h) {
                            $cents = (int)($h['amount_cents'] ?? 0);
                            if ($cents > 0) $totalEntradas += ($cents / 100);
                            else $totalSaidas += abs($cents / 100);
                        }
                        $extratoRecente = array_slice($history, 0, 10);
                    } catch (\Throwable $e) {}
                }
                $mpConfigurado = function_exists('polaris_conector_configurado')
                    ? polaris_conector_configurado('MERCADOPAGO_ACCESS_TOKEN')
                    : (defined('MERCADOPAGO_ACCESS_TOKEN') && MERCADOPAGO_ACCESS_TOKEN !== '' && strpos((string)MERCADOPAGO_ACCESS_TOKEN, 'COLE_') !== 0);

                $roiData = [
                    'saldo_atual_brl' => $saldoTotalBrl,
                    'saldo_plc' => (float)($this->walletService->getOrCreateWallet($userSlug)['balance_plc'] ?? 0.0),
                    'total_entradas_brl' => round($totalEntradas, 2),
                    'total_saidas_brl' => round($totalSaidas, 2),
                    'volume_total_operado' => round($totalEntradas + $totalSaidas, 2),
                    'status_gateway' => $mpConfigurado ? 'MERCADOPAGO_CONFIGURADO' : 'NAO_CONFIGURADO',
                    'roi_afiliacao' => $unifiedRoi,
                    'extrato_recente' => $extratoRecente,
                ];

                polaris_json_response(['ok' => true, 'roi_dashboard' => $roiData, 'faturamento' => $roiData]);
                break;

            default:
                polaris_json_response(['ok' => false, 'error' => 'Ação bancária não reconhecida.'], 404);
        }
    }

    // ───────────── Ledger (dinheiro em BRL) ─────────────

    /** A pessoa existe no banco (cadastro novo) ou na lista de acesso clássica (config + pré-cadastro)? */
    private function slugExiste(string $slug): bool
    {
        if ($this->db) {
            $st = $this->db->prepare('SELECT 1 FROM polaris_users WHERE slug = ? LIMIT 1');
            $st->execute([$slug]);
            if ($st->fetchColumn()) {
                return true;
            }
        }
        foreach ($this->authService->getAllUsers() as $u) {
            if (is_array($u) && ($u['slug'] ?? '') === $slug) {
                return true;
            }
        }
        return false;
    }

    private function requireLedger(): LedgerService
    {
        if ($this->moneyLedger === null) {
            polaris_json_response(['ok' => false, 'error' => 'Polaris Bank temporariamente indisponível.'], 503);
        }
        return $this->moneyLedger;
    }

    /** Erro de regra vira 400/409 com a mensagem; qualquer outro erro vira 503 genérico e vai pro log. */
    private function ledgerFail(\Throwable $e): void
    {
        if ($e instanceof LedgerException) {
            polaris_json_response(
                ['ok' => false, 'error' => $e->getMessage(), 'codigo' => $e->reason()],
                $e->reason() === LedgerException::STATE ? 409 : 400
            );
        }
        error_log('[polaris-bank] ' . get_class($e) . ': ' . $e->getMessage());
        polaris_json_response(['ok' => false, 'error' => 'Não foi possível concluir a operação agora. Confira seu extrato antes de tentar de novo.'], 503);
    }

    /**
     * Chave de idempotência: a do cliente (idempotency_key no corpo ou cabeçalho X-Idempotency-Key)
     * ou, para o front antigo, uma derivada da própria operação numa janela de $windowSeconds.
     */
    private function idempotencyKey(string $userSlug, string $fingerprint, array $params, int $windowSeconds): string
    {
        $k = trim((string)($params['idempotency_key'] ?? $params['chave_idempotencia'] ?? ($_SERVER['HTTP_X_IDEMPOTENCY_KEY'] ?? '')));
        if ($k !== '' && strlen($k) <= 100) {
            return 'c:' . $k;
        }
        return 'auto:' . hash('sha256', $userSlug . '|' . $fingerprint . '|' . intdiv(time(), max(1, $windowSeconds)));
    }

    private function acaoSaque(string $userSlug, array $params): void
    {
        $ledger = $this->requireLedger();
        try {
            $cents = LedgerService::toCents($params['valor'] ?? $params['amount'] ?? '');
            $tipo  = (string)($params['tipo_chave'] ?? 'email');
            $chave = trim((string)($params['chave_pix'] ?? $params['chave'] ?? ''));

            $r = $ledger->requestWithdrawal(
                $userSlug, $cents, $tipo, $chave,
                $this->idempotencyKey($userSlug, 'saque|' . $cents . '|' . $tipo . '|' . $chave, $params, 30)
            );
            $wid = (int)$r['withdrawal_id'];
            $status = (string)$r['status'];
            if (empty($r['duplicate'])) {
                $status = $this->dispatchWithdrawal($ledger, $wid, $status);
            }
            $w = $ledger->getWithdrawal($wid);
            $saldoCents = $ledger->getBalanceCents($userSlug);
        } catch (\Throwable $e) {
            $this->ledgerFail($e);
        }

        $msgs = [
            'requested'  => 'Saque registrado e valor reservado. O Pix ainda NÃO foi enviado: será enviado após o processamento.',
            'processing' => 'Saque em processamento. O Pix ainda não foi confirmado.',
            'paid'       => 'Pix enviado com sucesso.',
            'failed'     => 'Saque não concluído. O valor voltou para o seu saldo.',
        ];
        $status = (string)($w['status'] ?? $status);
        polaris_json_response([
            'ok' => $status !== 'failed',
            'tx_id' => 'WD-' . $wid,
            'status' => $status,
            'valor_sacado' => round($cents / 100, 2),
            'novo_saldo_brl' => round($saldoCents / 100, 2),
            'chave_destino' => LedgerService::maskPixKey((string)($w['pix_key'] ?? $chave)),
            'duplicado' => !empty($r['duplicate']),
            'mensagem' => $msgs[$status] ?? $msgs['requested'],
        ]);
    }

    /**
     * Envia o saque ao provedor (fora de qualquer transação). Sem provedor configurado, não faz nada:
     * o saque fica 'requested'. Em timeout/erro nunca estorna (pode ter pago): fica 'processing' para conciliação.
     */
    private function dispatchWithdrawal(LedgerService $ledger, int $id, string $status): string
    {
        return SaquesPix::despachar($ledger, $this->payout(), $id, $status);
    }

    private function getWalletRecord(string $userSlug, string $email): array
    {
        if ($this->db) {
            try {
                $stmt = $this->db->prepare("SELECT * FROM polaris_wallets WHERE user_slug = ? LIMIT 1");
                $stmt->execute([$userSlug]);
                $row = $stmt->fetch();
                if ($row) {
                    return $row;
                }

                // Cria registro se não existir
                $addr = '0x' . substr(hash('sha256', $email . '_polaris_wallet_' . time()), 0, 40);
                // Saldo inicial de uma carteira nova: zero por padrão. Valores de demonstração só
                // com POLARIS_BANK_SALDO_INICIAL_BRL / POLARIS_BANK_SALDO_INICIAL_PLC no config.php.
                $brlIni = defined('POLARIS_BANK_SALDO_INICIAL_BRL') ? (float)POLARIS_BANK_SALDO_INICIAL_BRL : 0.0;
                $plcIni = defined('POLARIS_BANK_SALDO_INICIAL_PLC') ? (float)POLARIS_BANK_SALDO_INICIAL_PLC : 0.0;
                $stmtIns = $this->db->prepare("INSERT INTO polaris_wallets (user_slug, email, address, balance_brl, balance_plc, chave_pix_padrao) VALUES (?, ?, ?, ?, ?, ?)");
                $stmtIns->execute([$userSlug, $email, $addr, $brlIni, $plcIni, $email]);
                return [
                    'user_slug' => $userSlug,
                    'email' => $email,
                    'address' => $addr,
                    'balance_brl' => $brlIni,
                    'balance_plc' => $plcIni,
                    'chave_pix_padrao' => $email
                ];
            } catch (Exception $e) {}
        }

        // Fallback em arquivo JSON
        $walletCrypto = $this->walletService->getOrCreateWallet($userSlug);
        return [
            'user_slug' => $userSlug,
            'email' => $email,
            'address' => $walletCrypto['address'],
            'balance_brl' => defined('POLARIS_BANK_SALDO_INICIAL_BRL') ? (float)POLARIS_BANK_SALDO_INICIAL_BRL : 0.0,
            'balance_plc' => (float)$walletCrypto['balance_plc'],
            'chave_pix_padrao' => $email
        ];
    }

    private function updateBalance(string $userSlug, float $newBalanceBrl): void
    {
        if ($this->db) {
            try {
                $stmt = $this->db->prepare("UPDATE polaris_wallets SET balance_brl = ? WHERE user_slug = ?");
                $stmt->execute([$newBalanceBrl, $userSlug]);
            } catch (Exception $e) {}
        }
    }

    private function recordTransaction(string $userSlug, string $tipo, float $valor, string $descricao, string $status = 'concluido', ?string $txHash = null, ?array $detalhes = null): void
    {
        if ($this->db) {
            try {
                $stmt = $this->db->prepare("INSERT INTO polaris_wallet_transactions (user_slug, tipo, valor, descricao, status, tx_hash, detalhes) VALUES (?, ?, ?, ?, ?, ?, ?)");
                $stmt->execute([
                    $userSlug,
                    $tipo,
                    $valor,
                    $descricao,
                    $status,
                    $txHash ?: ('TX-' . strtoupper(substr(md5(uniqid()), 0, 8))),
                    $detalhes ? json_encode($detalhes) : null
                ]);
            } catch (Exception $e) {}
        }
    }

    private function getTransactionHistory(string $userSlug): array
    {
        if ($this->db) {
            try {
                $stmt = $this->db->prepare("SELECT id, tipo, valor, descricao, status, tx_hash, created_at FROM polaris_wallet_transactions WHERE user_slug = ? ORDER BY id DESC LIMIT 50");
                $stmt->execute([$userSlug]);
                $rows = $stmt->fetchAll();
                if ($rows) {
                    return $rows;
                }
            } catch (Exception $e) {}
        }

        return []; // sem dados de demonstração: extrato vazio é extrato vazio
    }

    /**
     * Gera padrão oficial EMV BRCode PIX (Banco Central do Brasil)
     */
    private function generatePixBrcode(string $chave, string $nome, string $cidade, float $valor, string $txId): string
    {
        $chaveNorm = trim($chave);
        $nomeNorm = substr(preg_replace('/[^A-Z0-9 ]/i', '', strtoupper($nome)), 0, 25);
        $cidadeNorm = substr(preg_replace('/[^A-Z0-9 ]/i', '', strtoupper($cidade)), 0, 15);
        $txIdNorm = substr(preg_replace('/[^A-Z0-9]/i', '', strtoupper($txId)), 0, 25);
        $valorStr = number_format($valor, 2, '.', '');

        // Montagem TLV (Tag-Length-Value)
        $gui = "0014br.gov.bcb.pix";
        $chaveTlv = "01" . sprintf("%02d", strlen($chaveNorm)) . $chaveNorm;
        $merchantAccount = $gui . $chaveTlv;
        $maTlv = "26" . sprintf("%02d", strlen($merchantAccount)) . $merchantAccount;

        $catTlv = "52040000"; // Merchant Category Code
        $currTlv = "5303986";  // Moeda BRL (986)
        $valTlv = "54" . sprintf("%02d", strlen($valorStr)) . $valorStr;
        $couTlv = "5802BR";    // Country Code BR
        $nomTlv = "59" . sprintf("%02d", strlen($nomeNorm)) . $nomeNorm;
        $cidTlv = "60" . sprintf("%02d", strlen($cidadeNorm)) . $cidadeNorm;

        // Additional Data Field Template (TxId)
        $txTlv = "05" . sprintf("%02d", strlen($txIdNorm)) . $txIdNorm;
        $addTlv = "62" . sprintf("%02d", strlen($txTlv)) . $txTlv;

        $payload = "000201" . $maTlv . $catTlv . $currTlv . $valTlv . $couTlv . $nomTlv . $cidTlv . $addTlv . "6304";
        $crc = $this->crc16Ccitt($payload);

        return $payload . $crc;
    }

    private function crc16Ccitt(string $data): string
    {
        $crc = 0xFFFF;
        $len = strlen($data);
        for ($i = 0; $i < $len; $i++) {
            $crc ^= (ord($data[$i]) << 8);
            for ($j = 0; $j < 8; $j++) {
                if ($crc & 0x8000) {
                    $crc = (($crc << 1) ^ 0x1021) & 0xFFFF;
                } else {
                    $crc = ($crc << 1) & 0xFFFF;
                }
            }
        }
        return strtoupper(sprintf('%04x', $crc));
    }
}
