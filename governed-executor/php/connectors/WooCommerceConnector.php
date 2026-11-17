<?php
declare(strict_types=1);

require_once __DIR__ . '/../ConnectorInterface.php';

/**
 * WooCommerceConnector — loja real (sentinelpremium.com.br, migrando para
 * starspolaris.com). API REST oficial do WooCommerce (autenticação Basic Auth
 * com consumer key/secret, sempre via HTTPS).
 *
 * Credenciais live (env vars, NUNCA hardcoded):
 *   WOOCOMMERCE_BASE_URL         — ex: https://sentinelpremium.com.br
 *   WOOCOMMERCE_CONSUMER_KEY     — gerada em WooCommerce > Configurações > Avançado > REST API
 *   WOOCOMMERCE_CONSUMER_SECRET  — idem
 */
final class WooCommerceConnector implements ConnectorInterface
{
    public function execute(string $action, array $params, string $mode): array
    {
        return match ($action) {
            'listar_pedidos'    => $this->listarPedidos($params, $mode),
            'consultar_pedido'  => $this->consultarPedido($params, $mode),
            'atualizar_estoque' => $this->atualizarEstoque($params, $mode),
            'atualizar_preco'   => $this->atualizarPreco($params, $mode),
            'criar_cupom'       => $this->criarCupom($params, $mode),
            default => throw new \RuntimeException("ação não implementada: $action"),
        };
    }

    private function sanitizeId(mixed $valor, string $campo): string
    {
        $s = trim((string)$valor);
        if (!preg_match('/^[a-zA-Z0-9._-]{1,64}$/', $s)) {
            throw new \InvalidArgumentException("{$campo} inválido");
        }
        return rawurlencode($s);
    }

    private function listarPedidos(array $params, string $mode): array
    {
        if ($mode === 'test') {
            return ['simulated' => true, 'pedidos' => [], 'note' => 'modo teste — nenhuma chamada real feita'];
        }
        $status = (string)($params['status'] ?? 'processing');
        if (!preg_match('/^[a-z0-9_-]{1,32}$/i', $status)) {
            throw new \InvalidArgumentException('status inválido');
        }
        return $this->httpGet('/wp-json/wc/v3/orders?status=' . rawurlencode($status));
    }

    private function consultarPedido(array $params, string $mode): array
    {
        $pedidoId = $params['pedido_id'] ?? throw new \InvalidArgumentException('pedido_id obrigatório');
        if ($mode === 'test') {
            return ['simulated' => true, 'pedido_id' => $pedidoId, 'note' => 'modo teste'];
        }
        return $this->httpGet('/wp-json/wc/v3/orders/' . $this->sanitizeId($pedidoId, 'pedido_id'));
    }

    // Estoque — risco médio: erra e vende item sem estoque real, ou trava
    // venda de item que existe.
    private function atualizarEstoque(array $params, string $mode): array
    {
        $produtoId = $params['produto_id'] ?? throw new \InvalidArgumentException('produto_id obrigatório');
        $quantidade = $params['quantidade'] ?? throw new \InvalidArgumentException('quantidade obrigatório');
        if ($mode === 'test') {
            return ['simulated' => true, 'produto_id' => $produtoId, 'would_set_stock' => $quantidade];
        }
        return $this->httpPut('/wp-json/wc/v3/products/' . $this->sanitizeId($produtoId, 'produto_id'), ['stock_quantity' => (int)$quantidade]);
    }

    // Preço — alto risco: afeta o que o cliente paga na hora, direto na loja
    // pública. Sempre exige aprovação.
    private function atualizarPreco(array $params, string $mode): array
    {
        $produtoId = $params['produto_id'] ?? throw new \InvalidArgumentException('produto_id obrigatório');
        $preco = $params['preco'] ?? throw new \InvalidArgumentException('preco obrigatório');
        if ($mode === 'test') {
            return ['simulated' => true, 'produto_id' => $produtoId, 'would_set_price' => $preco];
        }
        return $this->httpPut('/wp-json/wc/v3/products/' . $this->sanitizeId($produtoId, 'produto_id'), ['regular_price' => (string)$preco]);
    }

    // Cupom — risco médio/alto: desconto real aplicável por qualquer cliente
    // que tenha o código.
    private function criarCupom(array $params, string $mode): array
    {
        $codigo = $params['codigo'] ?? throw new \InvalidArgumentException('codigo obrigatório');
        $desconto = $params['desconto'] ?? throw new \InvalidArgumentException('desconto obrigatório');
        if ($mode === 'test') {
            return ['simulated' => true, 'codigo' => $codigo, 'would_create_discount' => $desconto];
        }
        return $this->httpPost('/wp-json/wc/v3/coupons', [
            'code' => $codigo,
            'discount_type' => 'percent',
            'amount' => (string)$desconto,
        ]);
    }

    private function baseUrl(): string
    {
        $base = trim((string)getenv('WOOCOMMERCE_BASE_URL'));
        if ($base === '') {
            throw new \RuntimeException('WOOCOMMERCE_BASE_URL não configurado — modo live requer credencial real');
        }
        if (stripos($base, 'https://') !== 0) {
            throw new \RuntimeException('WOOCOMMERCE_BASE_URL deve usar https:// obrigatório.');
        }
        return rtrim($base, '/');
    }

    private function authQuery(): string
    {
        $key = getenv('WOOCOMMERCE_CONSUMER_KEY');
        $secret = getenv('WOOCOMMERCE_CONSUMER_SECRET');
        if (!$key || !$secret) {
            throw new \RuntimeException('WOOCOMMERCE_CONSUMER_KEY/SECRET não configurados — modo live requer credencial real');
        }
        return 'consumer_key=' . urlencode($key) . '&consumer_secret=' . urlencode($secret);
    }

    private function httpGet(string $path): array { return $this->httpCall('GET', $path); }
    private function httpPost(string $path, array $body): array { return $this->httpCall('POST', $path, $body); }
    private function httpPut(string $path, array $body): array { return $this->httpCall('PUT', $path, $body); }

    private function httpCall(string $method, string $path, ?array $body = null): array
    {
        $separator = str_contains($path, '?') ? '&' : '?';
        $url = $this->baseUrl() . $path . $separator . $this->authQuery();

        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_CUSTOMREQUEST  => $method,
            CURLOPT_HTTPHEADER     => ['Content-Type: application/json'],
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT        => 20,
        ]);
        if ($body !== null) {
            curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($body));
        }
        $response = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $err = curl_error($ch);
        curl_close($ch);

        if ($response === false) {
            throw new \RuntimeException("erro de rede chamando WooCommerce: $err");
        }
        $decoded = json_decode($response, true) ?? ['raw' => $response];
        if ($httpCode >= 400) {
            throw new \RuntimeException("WooCommerce retornou HTTP $httpCode: " . json_encode($decoded));
        }
        return $decoded;
    }
}
