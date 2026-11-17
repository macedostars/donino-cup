<?php
declare(strict_types=1);

namespace Polaris\Connectors;

require_once __DIR__ . '/WebhookSecurity.php';

/**
 * Conector Oficial Hotmart
 * 
 * Preserva as chamadas originais a polaris_hotmart_token() e polaris_hotmart_vendas(),
 * e adiciona suporte completo a webhooks de vendas aprovadas no modelo de Afiliação Master.
 */
class HotmartConnector implements ConnectorInterface
{
    public function getName(): string
    {
        return 'hotmart';
    }

    public function isConfigured(): bool
    {
        return defined('HOTMART_CLIENT_ID') && defined('HOTMART_CLIENT_SECRET')
            && trim((string)HOTMART_CLIENT_ID) !== '' && strpos((string)HOTMART_CLIENT_ID, 'COLE_') !== 0;
    }

    public function getAccessToken(): ?string
    {
        if (function_exists('polaris_hotmart_token')) {
            return polaris_hotmart_token();
        }

        if (!$this->isConfigured()) {
            return null;
        }

        $url = 'https://api-sec-vlc.hotmart.com/security/oauth/token?grant_type=client_credentials&client_id=' 
            . urlencode(HOTMART_CLIENT_ID) . '&client_secret=' . urlencode(HOTMART_CLIENT_SECRET);
        
        $headers = ['Authorization: Basic ' . (defined('HOTMART_BASIC_TOKEN') ? HOTMART_BASIC_TOKEN : '')];

        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POST => true,
            CURLOPT_HTTPHEADER => $headers,
            CURLOPT_TIMEOUT => 15,
        ]);
        $resp = curl_exec($ch);
        curl_close($ch);

        $dados = json_decode((string)$resp, true);
        return $dados['access_token'] ?? null;
    }

    public function getSalesHistory(string $startDate, string $endDate): array
    {
        if (function_exists('polaris_hotmart_vendas')) {
            return polaris_hotmart_vendas($startDate, $endDate);
        }

        $token = $this->getAccessToken();
        if (!$token) {
            return ['ok' => false, 'erro' => 'Hotmart não configurada ou falha na autenticação OAuth2.'];
        }

        $url = 'https://developers.hotmart.com/payments/api/v1/sales/history?start_date=' 
            . urlencode($startDate) . '&end_date=' . urlencode($endDate);

        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HTTPHEADER => ['Authorization: Bearer ' . $token],
            CURLOPT_TIMEOUT => 20,
        ]);
        $resp = curl_exec($ch);
        curl_close($ch);

        return ['ok' => true, 'vendas' => json_decode((string)$resp, true)];
    }

    public function testConnection(): array
    {
        $token = $this->getAccessToken();
        return [
            'ok' => $token !== null,
            'status' => $token !== null ? 'conectado' : 'credencial_invalida_ou_pendente'
        ];
    }

    public function handleWebhook(array $payload, array $headers = []): array
    {
        $secret = WebhookSecurity::secretConfigured('HOTMART_WEBHOOK_SECRET', 'HOTMART_HOTTOK');
        $provided = WebhookSecurity::header($headers, 'X-Hotmart-Hottok', 'X-HOTMART-HOTTOK')
            ?? (isset($payload['hottok']) && is_string($payload['hottok']) ? trim($payload['hottok']) : null);
        if (!WebhookSecurity::verifySharedSecret($provided, $secret)) {
            return ['ok' => false, 'verified' => false, 'source' => 'hotmart', 'is_approved' => false, 'erro' => 'Hottok Hotmart ausente ou inválido'];
        }

        // Hotmart Webhook v2.0
        $event = $payload['event'] ?? $payload['evento'] ?? '';
        $data = $payload['data'] ?? $payload;

        $isApproved = in_array(strtoupper((string)$event), ['PURCHASE_APPROVED', 'PURCHASE_COMPLETE', 'VENDA_APROVADA'], true);

        $purchase = $data['purchase'] ?? [];
        $buyer = $data['buyer'] ?? [];
        $product = $data['product'] ?? [];
        $affiliate = $data['affiliate'] ?? [];

        $transactionId = trim((string)($purchase['transaction'] ?? $data['transaction'] ?? ''));
        if ($transactionId === '') {
            return ['ok' => false, 'verified' => false, 'source' => 'hotmart', 'is_approved' => false, 'erro' => 'transaction_id ausente'];
        }
        $amount = (float)($purchase['price']['value'] ?? $data['price'] ?? 0.0);
        $buyerEmail = (string)($buyer['email'] ?? $data['buyer_email'] ?? '');
        $affiliateCode = (string)($affiliate['affiliate_code'] ?? $purchase['sckCode'] ?? '');

        return [
            'ok' => true,
            'verified' => true,
            'source' => 'hotmart',
            'is_approved' => $isApproved,
            'transaction_id' => $transactionId,
            'amount_brl' => $amount,
            'buyer_email' => $buyerEmail,
            'buyer_name' => (string)($buyer['name'] ?? ''),
            'product_id' => (string)($product['id'] ?? ''),
            'product_name' => (string)($product['name'] ?? ''),
            'affiliate_code' => $affiliateCode,
            'custom_user_ref' => (string)($purchase['origin']['src'] ?? $purchase['sckCode'] ?? ''),
            'raw' => $payload
        ];
    }
}
