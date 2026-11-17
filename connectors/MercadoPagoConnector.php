<?php
declare(strict_types=1);

namespace Polaris\Connectors;

require_once __DIR__ . '/WebhookSecurity.php';

/**
 * Conector Oficial MercadoPago
 * 
 * Preserva as chamadas de Checkout Pro, Pix, Cartão Transparente,
 * validação rigorosa de assinatura HMAC e idempotência.
 */
class MercadoPagoConnector implements ConnectorInterface
{
    public function getName(): string
    {
        return 'mercadopago';
    }

    public function isConfigured(): bool
    {
        return defined('MERCADOPAGO_ACCESS_TOKEN') && trim((string)MERCADOPAGO_ACCESS_TOKEN) !== ''
            && strpos((string)MERCADOPAGO_ACCESS_TOKEN, 'COLE_') !== 0;
    }

    public function getApiBase(): string
    {
        return defined('MERCADOPAGO_API_BASE') ? MERCADOPAGO_API_BASE : 'https://api.mercadopago.com';
    }

    public function getEnvironment(): string
    {
        if (function_exists('polaris_mp_ambiente')) {
            return polaris_mp_ambiente();
        }
        if (!$this->isConfigured()) return 'nao_configurado';
        return strpos(MERCADOPAGO_ACCESS_TOKEN, 'TEST-') === 0 ? 'teste' : 'producao';
    }

    public function getPublicHost(): string
    {
        if (function_exists('polaris_mp_host_publico')) {
            return polaris_mp_host_publico();
        }
        if (defined('ALLOWED_ORIGIN') && trim(ALLOWED_ORIGIN) !== '') {
            $host = parse_url(trim(ALLOWED_ORIGIN), PHP_URL_HOST);
            if (is_string($host) && $host !== '') return $host;
        }
        return $_SERVER['HTTP_HOST'] ?? 'starspolaris.com';
    }

    public function createPreference(string $externalRef, float $amount, string $description, ?array $backUrls = null): array
    {
        if (function_exists('polaris_mp_criar_preferencia')) {
            return polaris_mp_criar_preferencia($externalRef, $amount, $description, $backUrls);
        }

        if (!$this->isConfigured()) {
            return ['ok' => false, 'erro' => 'MercadoPago não configurado no config.php.'];
        }

        $host = $this->getPublicHost();
        $payload = [
            'items' => [
                [
                    'title' => $description,
                    'quantity' => 1,
                    'unit_price' => (float)$amount,
                    'currency_id' => 'BRL'
                ]
            ],
            'external_reference' => $externalRef,
            'notification_url' => 'https://' . $host . '/api/conectores.php',
            'back_urls' => $backUrls ?: [
                'success' => 'https://' . $host . '/',
                'failure' => 'https://' . $host . '/',
                'pending' => 'https://' . $host . '/',
            ],
            'auto_return' => 'approved',
        ];

        $ch = curl_init($this->getApiBase() . '/checkout/preferences');
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POST => true,
            CURLOPT_TIMEOUT => 20,
            CURLOPT_HTTPHEADER => [
                'Content-Type: application/json',
                'Authorization: Bearer ' . MERCADOPAGO_ACCESS_TOKEN
            ],
            CURLOPT_POSTFIELDS => json_encode($payload),
        ]);
        $resp = curl_exec($ch);
        $http = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        $dados = json_decode((string)$resp, true);
        if ($http !== 201 || empty($dados['init_point'])) {
            return ['ok' => false, 'erro' => 'MercadoPago recusou a criação da preferência (HTTP ' . $http . ')', 'detalhe' => $dados];
        }

        $env = $this->getEnvironment();
        $url = ($env === 'teste' && !empty($dados['sandbox_init_point'])) ? $dados['sandbox_init_point'] : $dados['init_point'];

        return [
            'ok' => true,
            'url_pagamento' => $url,
            'init_point' => $dados['init_point'],
            'sandbox_init_point' => $dados['sandbox_init_point'] ?? null,
            'ambiente' => $env,
            'preference_id' => $dados['id'] ?? null,
        ];
    }

    public function verifySignature(?string $xSignature, ?string $xRequestId, ?string $dataId): bool
    {
        if (function_exists('polaris_mp_verificar_assinatura')) {
            return polaris_mp_verificar_assinatura($xSignature, $xRequestId, $dataId);
        }

        $secret = WebhookSecurity::secretConfigured('MERCADOPAGO_WEBHOOK_SECRET');
        if ($secret === null || !$xSignature || !$dataId) {
            return false;
        }

        $parts = [];
        foreach (explode(',', $xSignature) as $part) {
            $kv = explode('=', $part, 2);
            if (count($kv) === 2) {
                $parts[trim($kv[0])] = trim($kv[1]);
            }
        }

        $ts = $parts['ts'] ?? null;
        $v1 = $parts['v1'] ?? null;
        if (!$ts || !$v1 || !ctype_digit((string)$ts) || abs(time() - (int)$ts) > 3600) {
            return false;
        }

        $idNorm = strtolower((string)$dataId);
        $manifest = "id:{$idNorm};request-id:{$xRequestId};ts:{$ts};";
        $calculated = hash_hmac('sha256', $manifest, $secret);
        return hash_equals($calculated, $v1);
    }

    public function getPayment(string $paymentId): ?array
    {
        if (function_exists('polaris_mp_buscar_pagamento')) {
            return polaris_mp_buscar_pagamento($paymentId);
        }

        $ch = curl_init($this->getApiBase() . '/v1/payments/' . urlencode($paymentId));
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 20,
            CURLOPT_HTTPHEADER => ['Authorization: Bearer ' . MERCADOPAGO_ACCESS_TOKEN],
        ]);
        $resp = curl_exec($ch);
        $http = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if ($http !== 200) return null;
        return json_decode((string)$resp, true);
    }

    public function testConnection(): array
    {
        return [
            'ok' => $this->isConfigured(),
            'ambiente' => $this->getEnvironment()
        ];
    }

    public function handleWebhook(array $payload, array $headers = []): array
    {
        $xSignature = WebhookSecurity::header($headers, 'X-Signature');
        $xRequestId = WebhookSecurity::header($headers, 'X-Request-Id');
        $dataId = trim((string)($_GET['data_id'] ?? $_GET['id'] ?? $payload['data']['id'] ?? ''));

        if ($dataId === '' || WebhookSecurity::secretConfigured('MERCADOPAGO_WEBHOOK_SECRET') === null) {
            return ['ok' => false, 'verified' => false, 'source' => 'mercadopago', 'is_approved' => false, 'erro' => 'Segredo webhook Mercado Pago não configurado ou data.id ausente'];
        }
        if (!$this->verifySignature($xSignature, $xRequestId, $dataId)) {
            return ['ok' => false, 'verified' => false, 'source' => 'mercadopago', 'is_approved' => false, 'erro' => 'Assinatura inválida'];
        }

        $pagamento = $this->getPayment($dataId);
        if (!$pagamento) {
            return ['ok' => false, 'verified' => false, 'source' => 'mercadopago', 'is_approved' => false, 'erro' => 'Pagamento não encontrado na API MercadoPago'];
        }

        $status = $pagamento['status'] ?? '';
        $isApproved = ($status === 'approved');
        $externalRef = (string)($pagamento['external_reference'] ?? '');
        $parts = explode(':', $externalRef, 2);

        return [
            'ok' => true,
            'verified' => true,
            'source' => 'mercadopago',
            'is_approved' => $isApproved,
            'transaction_id' => (string)($pagamento['id'] ?? $dataId),
            'amount_brl' => (float)($pagamento['transaction_amount'] ?? 0.0),
            'buyer_email' => (string)($pagamento['payer']['email'] ?? ''),
            'buyer_name' => (string)($pagamento['payer']['first_name'] ?? '') . ' ' . (string)($pagamento['payer']['last_name'] ?? ''),
            'product_name' => (string)($pagamento['description'] ?? 'Assinatura / Recarga Polaris'),
            'affiliate_code' => '',
            'custom_user_ref' => $parts[0] ?? '',
            'plano' => $parts[1] ?? '',
            'raw' => $pagamento
        ];
    }
}
