<?php
declare(strict_types=1);

namespace Polaris\Connectors;

/**
 * Conector Oficial Eduzz
 * 
 * Preserva polaris_eduzz_vendas() e processa webhooks/postbacks da Eduzz.
 */
class EduzzConnector implements ConnectorInterface
{
    public function getName(): string
    {
        return 'eduzz';
    }

    public function isConfigured(): bool
    {
        return defined('EDUZZ_API_KEY') && trim((string)EDUZZ_API_KEY) !== '' && strpos((string)EDUZZ_API_KEY, 'COLE_') !== 0;
    }

    public function getSales(): array
    {
        if (function_exists('polaris_eduzz_vendas')) {
            return polaris_eduzz_vendas();
        }

        if (!$this->isConfigured()) {
            return ['ok' => false, 'erro' => 'Eduzz não configurada no config.php.'];
        }

        $ch = curl_init('https://api2.eduzz.com/sale');
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 20,
            CURLOPT_HTTPHEADER => [
                'Authorization: Bearer ' . EDUZZ_API_KEY,
                'Content-Type: application/json'
            ],
        ]);
        $resposta = curl_exec($ch);
        $codigoHttp = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if ($codigoHttp !== 200) {
            return ['ok' => false, 'erro' => 'Eduzz recusou a consulta (HTTP ' . $codigoHttp . ')'];
        }

        return ['ok' => true, 'vendas' => json_decode((string)$resposta, true)];
    }

    public function testConnection(): array
    {
        if (!$this->isConfigured()) {
            return ['ok' => false, 'status' => 'nao_configurado'];
        }
        $res = $this->getSales();
        return ['ok' => $res['ok'], 'status' => $res['ok'] ? 'conectado' : 'erro_comunicacao'];
    }

    public function handleWebhook(array $payload, array $headers = []): array
    {
        // Postback Eduzz
        // trans_status: 3 = Paga, 4 = Cancelada, 6 = Aguardando Reembolso, 7 = Reembolsada
        $status = (int)($payload['trans_status'] ?? $payload['status'] ?? 0);
        $isApproved = ($status === 3);

        $transactionId = (string)($payload['trans_cod'] ?? $payload['transaction_id'] ?? uniqid('eduzz_'));
        $amount = (float)($payload['trans_value'] ?? $payload['valor'] ?? 0.0);
        $buyerEmail = (string)($payload['cus_email'] ?? $payload['email'] ?? '');
        $buyerName = (string)($payload['cus_name'] ?? $payload['nome'] ?? '');
        $productName = (string)($payload['pro_name'] ?? $payload['produto'] ?? '');
        $affiliateCode = (string)($payload['aff_cod'] ?? '');

        return [
            'ok' => true,
            'source' => 'eduzz',
            'is_approved' => $isApproved,
            'transaction_id' => $transactionId,
            'amount_brl' => $amount,
            'buyer_email' => $buyerEmail,
            'buyer_name' => $buyerName,
            'product_id' => (string)($payload['pro_cod'] ?? ''),
            'product_name' => $productName,
            'affiliate_code' => $affiliateCode,
            'custom_user_ref' => (string)($payload['utm_source'] ?? $payload['tracker'] ?? ''),
            'raw' => $payload
        ];
    }
}
