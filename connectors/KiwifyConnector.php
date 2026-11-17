<?php
declare(strict_types=1);

namespace Polaris\Connectors;

require_once __DIR__ . '/WebhookSecurity.php';

/**
 * Conector Oficial Kiwify
 * 
 * Preserva polaris_kiwify_vendas() com OAuth2 client_credentials e processa webhooks da Kiwify.
 */
class KiwifyConnector implements ConnectorInterface
{
    public function getName(): string
    {
        return 'kiwify';
    }

    public function isConfigured(): bool
    {
        return defined('KIWIFY_CLIENT_ID') && defined('KIWIFY_CLIENT_SECRET')
            && trim((string)KIWIFY_CLIENT_ID) !== '' && strpos((string)KIWIFY_CLIENT_ID, 'COLE_') !== 0;
    }

    public function getAccessToken(): ?string
    {
        if (!$this->isConfigured()) {
            return null;
        }

        $chToken = curl_init('https://public-api.kiwify.com/v1/oauth/token');
        curl_setopt_array($chToken, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POST => true,
            CURLOPT_TIMEOUT => 15,
            CURLOPT_HTTPHEADER => ['Content-Type: application/x-www-form-urlencoded'],
            CURLOPT_POSTFIELDS => http_build_query([
                'grant_type' => 'client_credentials',
                'client_id' => KIWIFY_CLIENT_ID,
                'client_secret' => KIWIFY_CLIENT_SECRET,
            ]),
        ]);
        $resp = curl_exec($chToken);
        curl_close($chToken);

        $dados = json_decode((string)$resp, true);
        return $dados['access_token'] ?? null;
    }

    public function getSales(): array
    {
        if (function_exists('polaris_kiwify_vendas')) {
            return polaris_kiwify_vendas();
        }

        $token = $this->getAccessToken();
        if (!$token) {
            return ['ok' => false, 'erro' => 'Kiwify não configurada ou falha ao gerar token OAuth2.'];
        }

        $ch = curl_init('https://public-api.kiwify.com/v1/sales');
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 20,
            CURLOPT_HTTPHEADER => ['Authorization: Bearer ' . $token],
        ]);
        $resposta = curl_exec($ch);
        $codigoHttp = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if ($codigoHttp !== 200) {
            return ['ok' => false, 'erro' => 'Kiwify recusou a consulta (HTTP ' . $codigoHttp . ')'];
        }

        return ['ok' => true, 'vendas' => json_decode((string)$resposta, true)];
    }

    public function testConnection(): array
    {
        $token = $this->getAccessToken();
        return ['ok' => $token !== null, 'status' => $token !== null ? 'conectado' : 'falha_credenciais'];
    }

    public function handleWebhook(array $payload, array $headers = []): array
    {
        $secret = WebhookSecurity::secretConfigured('KIWIFY_WEBHOOK_SECRET', 'KIWIFY_WEBHOOK_TOKEN');
        $rawBody = WebhookSecurity::rawBody($headers, $payload);
        $sig = WebhookSecurity::header($headers, 'X-Kiwify-Signature', 'X-Signature')
            ?? (isset($_GET['signature']) && is_string($_GET['signature']) ? trim($_GET['signature']) : null)
            ?? (isset($payload['signature']) && is_string($payload['signature']) ? trim($payload['signature']) : null);
        $valido = WebhookSecurity::verifyHmacHex($rawBody, $secret, $sig, 'sha1')
            || WebhookSecurity::verifyHmacHex($rawBody, $secret, $sig, 'sha256')
            || WebhookSecurity::verifySharedSecret(WebhookSecurity::header($headers, 'X-Kiwify-Token'), $secret);
        if (!$valido) {
            return ['ok' => false, 'verified' => false, 'source' => 'kiwify', 'is_approved' => false, 'erro' => 'Assinatura/token Kiwify ausente ou inválido'];
        }

        // Kiwify Webhook
        $orderStatus = strtolower((string)($payload['order_status'] ?? ''));
        $isApproved = in_array($orderStatus, ['paid', 'pago', 'aprovado'], true);

        $orderId = trim((string)($payload['order_id'] ?? ''));
        if ($orderId === '') {
            return ['ok' => false, 'verified' => false, 'source' => 'kiwify', 'is_approved' => false, 'erro' => 'order_id ausente'];
        }
        $amountCents = (int)($payload['order_amount'] ?? 0);
        $amountBrl = $amountCents > 0 ? ($amountCents / 100.0) : (float)($payload['amount'] ?? 0.0);

        $customer = $payload['Customer'] ?? $payload['customer'] ?? [];
        $product = $payload['Product'] ?? $payload['product'] ?? [];
        $trackingParameters = $payload['TrackingParameters'] ?? $payload['tracking_parameters'] ?? [];

        return [
            'ok' => true,
            'verified' => true,
            'source' => 'kiwify',
            'is_approved' => $isApproved,
            'transaction_id' => $orderId,
            'amount_brl' => $amountBrl,
            'buyer_email' => (string)($customer['email'] ?? ''),
            'buyer_name' => (string)($customer['full_name'] ?? $customer['name'] ?? ''),
            'product_id' => (string)($product['product_id'] ?? $product['id'] ?? ''),
            'product_name' => (string)($product['product_name'] ?? $product['name'] ?? ''),
            'affiliate_code' => (string)($payload['affiliate_id'] ?? ''),
            'custom_user_ref' => (string)($trackingParameters['src'] ?? $trackingParameters['sck'] ?? ''),
            'raw' => $payload
        ];
    }
}
