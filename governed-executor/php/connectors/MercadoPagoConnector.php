<?php
declare(strict_types=1);

require_once __DIR__ . '/../ConnectorInterface.php';

/**
 * MercadoPagoConnector — pagamento real da loja (checkout Mercado Pago PJ).
 * API real: https://api.mercadopago.com (Bearer access_token).
 *
 * Credenciais live (env vars, NUNCA hardcoded):
 *   MERCADOPAGO_ACCESS_TOKEN — access token da conta PJ da Macedo Stars/Stars Polaris.
 */
final class MercadoPagoConnector implements ConnectorInterface
{
    private const BASE_URL = 'https://api.mercadopago.com';

    public function execute(string $action, array $params, string $mode): array
    {
        return match ($action) {
            'consultar_pagamento'  => $this->consultarPagamento($params, $mode),
            'listar_pagamentos'    => $this->listarPagamentos($params, $mode),
            'criar_preferencia'    => $this->criarPreferencia($params, $mode),
            'estornar_pagamento'   => $this->estornarPagamento($params, $mode),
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

    private function consultarPagamento(array $params, string $mode): array
    {
        $paymentId = $params['payment_id'] ?? throw new \InvalidArgumentException('payment_id obrigatório');
        if ($mode === 'test') {
            return ['simulated' => true, 'payment_id' => $paymentId, 'note' => 'modo teste — nenhuma chamada real feita'];
        }
        return $this->httpGet(self::BASE_URL . '/v1/payments/' . $this->sanitizeId($paymentId, 'payment_id'));
    }

    private function listarPagamentos(array $params, string $mode): array
    {
        if ($mode === 'test') {
            return ['simulated' => true, 'pagamentos' => [], 'note' => 'modo teste'];
        }
        $dataInicial = (string)($params['data_inicial'] ?? date('Y-m-d\T00:00:00.000-00:00', strtotime('-7 days')));
        if (!preg_match('/^\d{4}-\d{2}-\d{2}(?:T[0-9:.+-]+)?$/', $dataInicial)) {
            throw new \InvalidArgumentException('data_inicial inválida');
        }
        return $this->httpGet(self::BASE_URL . '/v1/payments/search?begin_date=' . rawurlencode($dataInicial) . '&sort=date_created&criteria=desc');
    }

    // Preferência de pagamento (link de checkout) — risco médio: não move
    // dinheiro por si só, mas cria um link cobrável em nome da loja.
    private function criarPreferencia(array $params, string $mode): array
    {
        $itens = $params['itens'] ?? throw new \InvalidArgumentException('itens obrigatório');
        if ($mode === 'test') {
            return ['simulated' => true, 'would_create_preference_for' => $itens];
        }
        return $this->httpPost(self::BASE_URL . '/checkout/preferences', ['items' => $itens]);
    }

    // Estorno — alto risco: mexe direto no dinheiro que já entrou. Sempre
    // exige aprovação explícita (ver policy_rules), nunca automático.
    private function estornarPagamento(array $params, string $mode): array
    {
        $paymentId = $params['payment_id'] ?? throw new \InvalidArgumentException('payment_id obrigatório');
        $valor = $params['valor'] ?? null; // null = estorno total
        if ($mode === 'test') {
            return ['simulated' => true, 'payment_id' => $paymentId, 'would_refund' => $valor ?? 'total'];
        }
        $body = $valor !== null ? ['amount' => $valor] : [];
        return $this->httpPost(self::BASE_URL . '/v1/payments/' . $this->sanitizeId($paymentId, 'payment_id') . '/refunds', $body);
    }

    private function requireToken(): string
    {
        $token = getenv('MERCADOPAGO_ACCESS_TOKEN');
        if (!$token) {
            throw new \RuntimeException('MERCADOPAGO_ACCESS_TOKEN não configurado — modo live requer credencial real');
        }
        return $token;
    }

    private function httpGet(string $url): array { return $this->httpCall('GET', $url); }
    private function httpPost(string $url, array $body): array { return $this->httpCall('POST', $url, $body); }

    private function httpCall(string $method, string $url, ?array $body = null): array
    {
        $token = $this->requireToken();
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_CUSTOMREQUEST  => $method,
            CURLOPT_HTTPHEADER     => ["Authorization: Bearer {$token}", 'Content-Type: application/json'],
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
            throw new \RuntimeException("erro de rede chamando Mercado Pago: $err");
        }
        $decoded = json_decode($response, true) ?? ['raw' => $response];
        if ($httpCode >= 400) {
            throw new \RuntimeException("Mercado Pago retornou HTTP $httpCode: " . json_encode($decoded));
        }
        return $decoded;
    }
}
