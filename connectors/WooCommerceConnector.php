<?php
declare(strict_types=1);

namespace Polaris\Connectors;

require_once __DIR__ . '/WebhookSecurity.php';

/**
 * Conector Oficial WooCommerce
 * 
 * Preserva integralmente as chamadas aos endpoints REST da loja virtual
 * (produtos, pedidos, relatórios de vendas).
 */
class WooCommerceConnector implements ConnectorInterface
{
    public function getName(): string
    {
        return 'woocommerce';
    }

    public function isConfigured(): bool
    {
        return defined('WOO_URL') && defined('WOO_CONSUMER_KEY') && defined('WOO_CONSUMER_SECRET')
            && trim((string)WOO_URL) !== '' && strpos((string)WOO_URL, 'COLE_') !== 0;
    }

    public function get(string $recurso, array $params = [], string $namespace = 'wc/v3'): array
    {
        if (function_exists('polaris_woo_get')) {
            return polaris_woo_get($recurso, $params, $namespace);
        }

        if (!$this->isConfigured()) {
            return ['ok' => false, 'dados' => null, 'http' => 0, 'erro' => 'WooCommerce não configurado.'];
        }

        $base = rtrim(trim(WOO_URL), '/');
        if ($namespace === 'wc/v3') {
            $params['consumer_key'] = WOO_CONSUMER_KEY;
            $params['consumer_secret'] = WOO_CONSUMER_SECRET;
        }
        $params = array_filter($params, fn($v) => $v !== null && $v !== '');

        $url = $base . '/wp-json/' . $namespace . '/' . ltrim($recurso, '/') . '?' . http_build_query($params);

        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 20,
            CURLOPT_HTTPHEADER => ['Accept: application/json'],
            CURLOPT_USERAGENT => 'Polaris/3.0 (+starspolaris.com)',
        ]);
        $corpo = curl_exec($ch);
        $http = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        $dados = json_decode((string)$corpo, true);
        if ($http < 200 || $http >= 300) {
            return ['ok' => false, 'dados' => null, 'http' => $http, 'erro' => "A loja respondeu {$http}"];
        }

        return ['ok' => true, 'dados' => $dados, 'erro' => null, 'http' => $http];
    }

    public function getProducts(?string $search = null, int $perPage = 10, ?string $status = 'publish'): array
    {
        if (function_exists('polaris_woo_produtos')) {
            return polaris_woo_produtos($search, $perPage, $status);
        }

        $res = $this->get('products', ['search' => $search, 'per_page' => $perPage, 'status' => $status]);
        if (!$res['ok']) return $res;

        $res['dados'] = array_map(fn($p) => [
            'id' => $p['id'] ?? null,
            'nome' => $p['name'] ?? null,
            'sku' => $p['sku'] ?? null,
            'preco' => (float)($p['price'] ?? 0.0),
            'estoque' => $p['stock_status'] ?? null,
            'link' => $p['permalink'] ?? null,
            'imagem' => $p['images'][0]['src'] ?? null,
        ], $res['dados'] ?? []);

        return $res;
    }

    public function testConnection(): array
    {
        $res = $this->get('system_status');
        return ['ok' => $res['ok'], 'status' => $res['ok'] ? 'conectado' : 'falha_conexao'];
    }

    public function handleWebhook(array $payload, array $headers = []): array
    {
        $secret = WebhookSecurity::secretConfigured('WOOCOMMERCE_WEBHOOK_SECRET', 'WOO_WEBHOOK_SECRET');
        $rawBody = WebhookSecurity::rawBody($headers, $payload);
        $sig = WebhookSecurity::header($headers, 'X-WC-Webhook-Signature', 'X-Wc-Webhook-Signature');
        if (!WebhookSecurity::verifyHmacBase64($rawBody, $secret, $sig, 'sha256')) {
            return ['ok' => false, 'verified' => false, 'source' => 'woocommerce', 'is_approved' => false, 'erro' => 'Assinatura WooCommerce (X-WC-Webhook-Signature) ausente ou inválida'];
        }

        // Webhook de pedido criado/pago no WooCommerce
        $status = strtolower((string)($payload['status'] ?? ''));
        $isApproved = in_array($status, ['completed', 'processing'], true);
        $txId = trim((string)($payload['id'] ?? ''));
        if ($txId === '') {
            return ['ok' => false, 'verified' => false, 'source' => 'woocommerce', 'is_approved' => false, 'erro' => 'id do pedido ausente'];
        }

        return [
            'ok' => true,
            'verified' => true,
            'source' => 'woocommerce',
            'is_approved' => $isApproved,
            'transaction_id' => $txId,
            'amount_brl' => (float)($payload['total'] ?? 0.0),
            'buyer_email' => (string)($payload['billing']['email'] ?? ''),
            'buyer_name' => (string)($payload['billing']['first_name'] ?? '') . ' ' . (string)($payload['billing']['last_name'] ?? ''),
            'product_name' => 'Pedido WooCommerce #' . ($payload['number'] ?? ''),
            'affiliate_code' => '',
            'custom_user_ref' => (string)($payload['customer_id'] ?? ''),
            'raw' => $payload
        ];
    }
}
