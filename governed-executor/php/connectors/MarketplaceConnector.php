<?php
declare(strict_types=1);

require_once __DIR__ . '/../ConnectorInterface.php';

/**
 * MarketplaceConnector — Mercado Livre.
 * API real: https://api.mercadolibre.com (OAuth2, access_token via refresh_token).
 *
 * Credenciais live (env vars, NUNCA hardcoded):
 *   ML_ACCESS_TOKEN — token OAuth2 válido (renovado fora deste conector,
 *                     via fluxo de refresh_token do app registrado no ML).
 *
 * Este conector não implementa Shopee/Magalu ainda — a mesma interface serve
 * de molde: duplicar a classe trocando os endpoints reais de cada marketplace.
 */
final class MarketplaceConnector implements ConnectorInterface
{
    private const BASE_URL = 'https://api.mercadolibre.com';

    public function execute(string $action, array $params, string $mode): array
    {
        return match ($action) {
            'list_orders'     => $this->listOrders($params, $mode),
            'get_order'       => $this->getOrder($params, $mode),
            'update_price'    => $this->updatePrice($params, $mode),
            'answer_question' => $this->answerQuestion($params, $mode),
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

    private function listOrders(array $params, string $mode): array
    {
        if ($mode === 'test') {
            return ['simulated' => true, 'orders' => [], 'note' => 'modo teste — nenhuma chamada real feita'];
        }
        $token = $this->requireToken();
        $sellerId = $params['seller_id'] ?? throw new \InvalidArgumentException('seller_id obrigatório');
        return $this->httpGet(self::BASE_URL . '/orders/search?seller=' . $this->sanitizeId($sellerId, 'seller_id'), $token);
    }

    private function getOrder(array $params, string $mode): array
    {
        $orderId = $params['order_id'] ?? throw new \InvalidArgumentException('order_id obrigatório');
        if ($mode === 'test') {
            return ['simulated' => true, 'order_id' => $orderId, 'note' => 'modo teste'];
        }
        $token = $this->requireToken();
        return $this->httpGet(self::BASE_URL . '/orders/' . $this->sanitizeId($orderId, 'order_id'), $token);
    }

    private function updatePrice(array $params, string $mode): array
    {
        $itemId = $params['item_id'] ?? throw new \InvalidArgumentException('item_id obrigatório');
        $newPrice = $params['price'] ?? throw new \InvalidArgumentException('price obrigatório');

        if ($mode === 'test') {
            return ['simulated' => true, 'item_id' => $itemId, 'would_set_price' => $newPrice];
        }
        $token = $this->requireToken();
        return $this->httpPut(self::BASE_URL . '/items/' . $this->sanitizeId($itemId, 'item_id'), $token, ['price' => $newPrice]);
    }

    private function answerQuestion(array $params, string $mode): array
    {
        $questionId = $params['question_id'] ?? throw new \InvalidArgumentException('question_id obrigatório');
        $text = $params['text'] ?? throw new \InvalidArgumentException('text obrigatório');

        if ($mode === 'test') {
            return ['simulated' => true, 'question_id' => $questionId, 'would_answer' => $text];
        }
        $token = $this->requireToken();
        return $this->httpPost(self::BASE_URL . '/answers', $token, ['question_id' => (int)$questionId, 'text' => $text]);
    }

    private function requireToken(): string
    {
        $token = getenv('ML_ACCESS_TOKEN');
        if (!$token) {
            throw new \RuntimeException('ML_ACCESS_TOKEN não configurado — modo live requer credencial real');
        }
        return $token;
    }

    private function httpGet(string $url, string $token): array
    {
        return $this->httpCall('GET', $url, $token);
    }

    private function httpPost(string $url, string $token, array $body): array
    {
        return $this->httpCall('POST', $url, $token, $body);
    }

    private function httpPut(string $url, string $token, array $body): array
    {
        return $this->httpCall('PUT', $url, $token, $body);
    }

    private function httpCall(string $method, string $url, string $token, ?array $body = null): array
    {
        $ch = curl_init($url);
        $headers = ["Authorization: Bearer {$token}", 'Content-Type: application/json'];
        curl_setopt_array($ch, [
            CURLOPT_CUSTOMREQUEST  => $method,
            CURLOPT_HTTPHEADER     => $headers,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT        => 15,
        ]);
        if ($body !== null) {
            curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($body));
        }
        $response = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $err = curl_error($ch);
        curl_close($ch);

        if ($response === false) {
            throw new \RuntimeException("erro de rede chamando Mercado Livre: $err");
        }
        $decoded = json_decode($response, true) ?? ['raw' => $response];
        if ($httpCode >= 400) {
            throw new \RuntimeException("Mercado Livre retornou HTTP $httpCode: " . json_encode($decoded));
        }
        return $decoded;
    }
}
