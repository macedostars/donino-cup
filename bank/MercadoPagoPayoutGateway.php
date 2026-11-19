<?php
declare(strict_types=1);

namespace Polaris\Bank;

/**
 * Saque Pix pelo Mercado Pago (Payouts: POST /v1/payouts, transação do tipo "pix").
 *
 * O dinheiro sai da conta Mercado Pago da empresa para a chave Pix da pessoa. Fonte do formato:
 * documentação "Payouts" do Mercado Pago (configurar transferências, status e erros, notificações,
 * ir para produção), lida em 19/11/2026.
 *
 * REGRAS QUE ESTA CLASSE NÃO NEGOCIA
 *  - A referência e a chave de idempotência do pedido são DERIVADAS DO SAQUE (id + chave de
 *    idempotência do saque). Reenviar o mesmo saque nunca vira um segundo Pix.
 *  - 'failed' (que estorna o cliente) só quando o Mercado Pago RECUSOU o pedido na primeira tentativa
 *    (400/422: dado inválido, nada foi movido) ou quando a CONSULTA diz que a transação deu erro,
 *    foi rejeitada, cancelada ou devolvida. Timeout, 5xx, 401/403, 429 e qualquer erro numa
 *    retentativa são 'indeterminate': o saque fica em processamento para a conciliação.
 *  - Em produção o corpo vai assinado com Ed25519 (cabeçalho X-signature, Base64). A chave pública
 *    é entregue ao time de integrações do Mercado Pago; a privada fica só no config.php.
 *
 * CONFIG (config.php):
 *   MERCADOPAGO_ACCESS_TOKEN          o mesmo das cobranças (de produção, para dinheiro real)
 *   MERCADOPAGO_PAYOUT_CHAVE_PRIVADA  Ed25519 em Base64 (32 bytes de semente ou 64 da chave secreta)
 *                                     ou em PEM (o arquivo .pem que o openssl gera)
 *   MERCADOPAGO_PAYOUT_TESTE          true = ambiente de teste do Mercado Pago (X-test-token), sem assinatura
 */
final class MercadoPagoPayoutGateway implements PayoutGatewayInterface
{
    /** tipos de chave do ledger -> tipos do Mercado Pago */
    private const TIPOS = ['cpf' => 'CPF', 'cnpj' => 'CNPJ', 'email' => 'EMAIL', 'telefone' => 'PHONE', 'aleatoria' => 'PIX_CODE'];

    /** @var callable(string,string,array,?string):array{0:int,1:string} */
    private $http;

    public function __construct(
        private string $token,
        private string $apiBase = 'https://api.mercadopago.com',
        private ?string $chavePrivada = null,
        private bool $teste = false,
        private ?string $urlNotificacao = null,
        ?callable $http = null
    ) {
        $this->apiBase = rtrim($apiBase, '/');
        $this->http = $http ?? [self::class, 'curl'];
    }

    /** Monta a partir do config.php. null quando não há token do Mercado Pago. */
    public static function fromConfig(?string $urlNotificacao = null): ?self
    {
        $token = defined('MERCADOPAGO_ACCESS_TOKEN') ? trim((string) MERCADOPAGO_ACCESS_TOKEN) : '';
        if ($token === '' || strpos($token, 'COLE_') === 0) {
            return null;
        }
        $chave = defined('MERCADOPAGO_PAYOUT_CHAVE_PRIVADA') ? trim((string) MERCADOPAGO_PAYOUT_CHAVE_PRIVADA) : '';
        if ($chave === '' || strpos($chave, 'COLE_') === 0) {
            $chave = null;
        }
        return new self(
            $token,
            defined('MERCADOPAGO_API_BASE') ? (string) MERCADOPAGO_API_BASE : 'https://api.mercadopago.com',
            $chave,
            defined('MERCADOPAGO_PAYOUT_TESTE') && MERCADOPAGO_PAYOUT_TESTE === true,
            $urlNotificacao
        );
    }

    /** Em produção só envia com a chave de assinatura; no ambiente de teste do Mercado Pago, não precisa. */
    public function isConfigured(): bool
    {
        return $this->token !== '' && ($this->teste || $this->segredo() !== null);
    }

    /** Referência estável do saque: até 50 caracteres, só letras, números e hífen. */
    public static function referencia(array $w): string
    {
        return 'pwd-' . (int) ($w['id'] ?? 0) . '-' . substr(hash('sha256', (string) ($w['idempotency_key'] ?? '')), 0, 12);
    }

    public function send(array $withdrawal): array
    {
        $tipo = self::TIPOS[(string) ($withdrawal['pix_key_type'] ?? '')] ?? null;
        $cents = (int) ($withdrawal['amount_cents'] ?? 0);
        $chave = (string) ($withdrawal['pix_key'] ?? '');
        $retentativa = !empty($withdrawal['_retentativa']);
        if ($tipo === null || $cents < 100 || $chave === '' || (int) ($withdrawal['id'] ?? 0) <= 0) {
            // Dado que nunca saiu daqui: nada foi movido. Numa retentativa, porém, não se arrisca estorno.
            return ['status' => $retentativa ? 'indeterminate' : 'failed', 'message' => 'Saque com dados incompletos para o Pix.'];
        }

        $ref = self::referencia($withdrawal);
        $corpo = [
            'external_reference' => $ref,
            'description' => 'Saque Polaris ' . (int) $withdrawal['id'],
            'transactions' => [[
                'description' => 'Saque Pix ' . (int) $withdrawal['id'],
                'type' => 'pix',
                'pix' => ['type' => $tipo, 'chave' => $chave],
                'amount' => ['currency' => 'BRL', 'value' => round($cents / 100, 2)],
                'external_reference' => $ref,
            ]],
        ];
        if ($this->urlNotificacao) {
            $corpo['config'] = ['notification_url' => $this->urlNotificacao];
        }
        $json = json_encode($corpo, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

        $cab = [
            'Content-Type: application/json',
            'Authorization: Bearer ' . $this->token,
            'X-Idempotency-Key: ' . $ref,
        ];
        if ($this->teste) {
            $cab[] = 'X-test-token: true';
            $cab[] = 'X-enforce-signature: false';
        } else {
            $assinatura = $this->assinar($json);
            if ($assinatura === null) {
                return ['status' => 'indeterminate', 'message' => 'Chave de assinatura do saque ausente ou inválida.'];
            }
            $cab[] = 'X-enforce-signature: true';
            $cab[] = 'X-signature: ' . $assinatura;
        }

        [$codigo, $resposta] = ($this->http)('POST', $this->apiBase . '/v1/payouts', $cab, $json);
        $d = json_decode($resposta, true);
        $d = is_array($d) ? $d : [];

        if ($codigo >= 200 && $codigo < 300) {
            $payoutId = (string) ($d['id'] ?? '');
            $txId = (string) ($d['transactions'][0]['id'] ?? '');
            if ($payoutId === '' || $txId === '') {
                return ['status' => 'indeterminate', 'message' => 'Mercado Pago aceitou sem devolver os identificadores.'];
            }
            return ['status' => 'accepted', 'psp_ref' => $payoutId . '/' . $txId];
        }
        if (($codigo === 400 || $codigo === 422) && !$retentativa && !self::pareceDuplicado($d, $resposta)) {
            return ['status' => 'failed', 'message' => self::mensagem($d, 'O Mercado Pago recusou o saque.')];
        }
        return ['status' => 'indeterminate', 'message' => 'Mercado Pago não confirmou (HTTP ' . $codigo . ').'];
    }

    /**
     * Pergunta ao Mercado Pago como está a transação. Nunca usa o conteúdo de uma notificação.
     * @return array{status:string, detalhe?:string, message?:string}
     *   'paid'    creditado na conta de destino
     *   'failed'  erro, rejeitada, cancelada ou devolvida pelo banco de destino (o dinheiro não ficou lá)
     *   'pending' ainda em andamento
     *   'review'  estado que pede olho humano (devolução parcial)
     *   'unknown' não foi possível consultar
     */
    public function consultar(string $pspRef): array
    {
        $partes = explode('/', $pspRef, 2);
        if (count($partes) !== 2 || $partes[0] === '' || $partes[1] === '') {
            return ['status' => 'unknown', 'message' => 'Referência do Mercado Pago inválida.'];
        }
        $cab = ['Authorization: Bearer ' . $this->token];
        if ($this->teste) {
            $cab[] = 'X-test-token: true';
        }
        [$codigo, $resposta] = ($this->http)('GET', $this->apiBase . '/v1/payouts/' . rawurlencode($partes[0]) . '/transactions/' . rawurlencode($partes[1]), $cab, null);
        $d = json_decode($resposta, true);
        if ($codigo !== 200 || !is_array($d)) {
            return ['status' => 'unknown', 'message' => 'Consulta ao Mercado Pago falhou (HTTP ' . $codigo . ').'];
        }
        return self::interpretar((string) ($d['status'] ?? ''), (string) ($d['status_detail'] ?? ''));
    }

    /** Tabela "status da transação" da documentação de Payouts. */
    public static function interpretar(string $status, string $detalhe): array
    {
        $r = ['detalhe' => trim($status . ' ' . $detalhe)];
        if (($status === 'success' && $detalhe === 'accredited') || ($status === 'processed' && $detalhe === 'approved')) {
            return ['status' => 'paid'] + $r;
        }
        if ($status === 'approved' && $detalhe === 'partially_refunded') {
            return ['status' => 'review', 'message' => 'Devolução parcial pelo banco de destino.'] + $r;
        }
        if (in_array($status, ['error', 'rejected', 'canceled', 'cancelled'], true) || ($status === 'refunded')) {
            return ['status' => 'failed', 'message' => 'Mercado Pago: ' . $r['detalhe']] + $r;
        }
        return ['status' => 'pending'] + $r;
    }

    private static function pareceDuplicado(array $d, string $bruto): bool
    {
        return (bool) preg_match('/duplic|already|idempot|exist/i', json_encode($d) . ' ' . $bruto);
    }

    private static function mensagem(array $d, string $padrao): string
    {
        $m = (string) ($d['message'] ?? $d['error'] ?? '');
        return $m !== '' ? substr('Mercado Pago: ' . $m, 0, 250) : $padrao;
    }

    /** Chave secreta Ed25519 de 64 bytes, ou null. */
    private function segredo(): ?string
    {
        $k = $this->chavePrivada;
        if ($k === null || $k === '' || !function_exists('sodium_crypto_sign_detached')) {
            return null;
        }
        if (strpos($k, '-----BEGIN') !== false) {
            $der = base64_decode((string) preg_replace('/-----[^-]+-----|\s+/', '', $k), true);
            // PKCS#8 de Ed25519: os 32 bytes da semente são o final do DER.
            $k = $der !== false && strlen($der) >= 32 ? base64_encode(substr($der, -32)) : '';
        }
        $bin = base64_decode($k, true);
        if ($bin === false) {
            return null;
        }
        if (strlen($bin) === SODIUM_CRYPTO_SIGN_SEEDBYTES) {
            return sodium_crypto_sign_secretkey(sodium_crypto_sign_seed_keypair($bin));
        }
        return strlen($bin) === SODIUM_CRYPTO_SIGN_SECRETKEYBYTES ? $bin : null;
    }

    private function assinar(string $corpo): ?string
    {
        $s = $this->segredo();
        return $s === null ? null : base64_encode(sodium_crypto_sign_detached($corpo, $s));
    }

    /** @return array{0:int,1:string} */
    public static function curl(string $metodo, string $url, array $cabecalhos, ?string $corpo): array
    {
        $ch = curl_init($url);
        $op = [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 25, CURLOPT_CONNECTTIMEOUT => 10, CURLOPT_HTTPHEADER => $cabecalhos];
        if ($metodo === 'POST') {
            $op[CURLOPT_POST] = true;
            $op[CURLOPT_POSTFIELDS] = (string) $corpo;
        }
        curl_setopt_array($ch, $op);
        $r = curl_exec($ch);
        $codigo = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        return [$r === false ? 0 : $codigo, $r === false ? '' : (string) $r];
    }
}
