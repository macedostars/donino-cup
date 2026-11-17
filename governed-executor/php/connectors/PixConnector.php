<?php
declare(strict_types=1);

require_once __DIR__ . '/../ConnectorInterface.php';

/**
 * PixConnector — adapter GENÉRICO. Não existe uma "API do PIX" única; cada
 * PSP (Efí, Banco Inter, Asaas, Stone, etc.) expõe endpoints próprios sobre o
 * padrão PIX do Bacen. Este conector segue o formato mais comum do mercado
 * (OAuth2 client_credentials + mTLS, ex. padrão Efí/Gerencianet) como
 * referência. PARA IR AO AR DE VERDADE: troque BASE_URL e o fluxo de auth
 * pelo do seu PSP real e ajuste os payloads conforme a doc dele.
 *
 * Credenciais live (env vars):
 *   PIX_PSP_BASE_URL     — ex. https://pix.api.seu-psp.com.br
 *   PIX_PSP_CLIENT_ID
 *   PIX_PSP_CLIENT_SECRET
 *   PIX_PSP_CERT_PATH    — caminho do certificado mTLS (.pem), exigido por
 *                          praticamente todo PSP de Pix no Brasil
 */
final class PixConnector implements ConnectorInterface
{
    public function execute(string $action, array $params, string $mode): array
    {
        return match ($action) {
            'check_balance'     => $this->checkBalance($mode),
            'get_transaction'   => $this->getTransaction($params, $mode),
            'create_pix_charge' => $this->createCharge($params, $mode),
            'send_pix'          => $this->sendPix($params, $mode),
            default => throw new \RuntimeException("ação não implementada: $action"),
        };
    }

    private function checkBalance(string $mode): array
    {
        if ($mode === 'test') {
            return ['simulated' => true, 'balance_cents' => 0, 'note' => 'modo teste'];
        }
        return $this->httpCall('GET', '/saldo', $this->requireCreds());
    }

    private function getTransaction(array $params, string $mode): array
    {
        $txId = $params['tx_id'] ?? throw new \InvalidArgumentException('tx_id obrigatório');
        if ($mode === 'test') {
            return ['simulated' => true, 'tx_id' => $txId];
        }
        $s = trim((string)$txId);
        if (!preg_match('/^[a-zA-Z0-9._-]{1,64}$/', $s)) {
            throw new \InvalidArgumentException('tx_id inválido');
        }
        return $this->httpCall('GET', '/cob/' . rawurlencode($s), $this->requireCreds());
    }

    private function createCharge(array $params, string $mode): array
    {
        $valueCents = $params['value_cents'] ?? throw new \InvalidArgumentException('value_cents obrigatório');
        $key = $params['pix_key'] ?? throw new \InvalidArgumentException('pix_key obrigatório');

        if ($mode === 'test') {
            return ['simulated' => true, 'would_charge_cents' => $valueCents, 'to_key' => $key];
        }
        return $this->httpCall('POST', '/cob', $this->requireCreds(), [
            'valor' => ['original' => number_format($valueCents / 100, 2, '.', '')],
            'chave' => $key,
        ]);
    }

    /** send_pix é ALTO RISCO e IRREVERSÍVEL — o Gateway já garante aprovação antes de chegar aqui. */
    private function sendPix(array $params, string $mode): array
    {
        $valueCents = $params['value_cents'] ?? throw new \InvalidArgumentException('value_cents obrigatório');
        $destKey = $params['dest_key'] ?? throw new \InvalidArgumentException('dest_key obrigatório');

        if ($mode === 'test') {
            return ['simulated' => true, 'would_send_cents' => $valueCents, 'to_key' => $destKey];
        }

        // Nota de implementação: envio de PIX em produção normalmente exige um
        // segundo fator (assinatura de transação) específico do PSP, além do
        // gate de aprovação deste sistema. Esse segundo fator NÃO está
        // implementado aqui — é responsabilidade do PSP escolhido.
        return $this->httpCall('POST', '/pix', $this->requireCreds(), [
            'valor' => number_format($valueCents / 100, 2, '.', ''),
            'chave_destino' => $destKey,
        ]);
    }

    private function requireCreds(): array
    {
        $base = getenv('PIX_PSP_BASE_URL');
        $clientId = getenv('PIX_PSP_CLIENT_ID');
        $clientSecret = getenv('PIX_PSP_CLIENT_SECRET');
        $certPath = getenv('PIX_PSP_CERT_PATH');

        if (!$base || !$clientId || !$clientSecret || !$certPath) {
            throw new \RuntimeException('credenciais PIX_PSP_* não configuradas — modo live requer PSP real configurado');
        }
        return compact('base', 'clientId', 'clientSecret', 'certPath');
    }

    private function httpCall(string $method, string $path, array $creds, ?array $body = null): array
    {
        $ch = curl_init(rtrim($creds['base'], '/') . $path);
        curl_setopt_array($ch, [
            CURLOPT_CUSTOMREQUEST  => $method,
            CURLOPT_SSLCERT        => $creds['certPath'],
            CURLOPT_HTTPHEADER     => ['Content-Type: application/json'],
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT        => 15,
            CURLOPT_USERPWD        => $creds['clientId'] . ':' . $creds['clientSecret'],
        ]);
        if ($body !== null) {
            curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($body));
        }
        $response = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $err = curl_error($ch);
        curl_close($ch);

        if ($response === false) {
            throw new \RuntimeException("erro de rede chamando PSP Pix: $err");
        }
        $decoded = json_decode($response, true) ?? ['raw' => $response];
        if ($httpCode >= 400) {
            throw new \RuntimeException("PSP Pix retornou HTTP $httpCode: " . json_encode($decoded));
        }
        return $decoded;
    }
}
