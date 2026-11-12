<?php
declare(strict_types=1);

namespace Polaris\Connectors;

/**
 * Conector Oficial Monetizze
 * 
 * Preserva polaris_monetizze_vendas() e processa postbacks da Monetizze.
 */
class MonetizzeConnector implements ConnectorInterface
{
    public function getName(): string
    {
        return 'monetizze';
    }

    public function isConfigured(): bool
    {
        return defined('MONETIZZE_TOKEN') && trim((string)MONETIZZE_TOKEN) !== '' && strpos((string)MONETIZZE_TOKEN, 'COLE_') !== 0;
    }

    public function getSales(?string $dataInicio = null, ?string $dataFim = null): array
    {
        if (function_exists('polaris_monetizze_vendas')) {
            return polaris_monetizze_vendas();
        }

        if (!$this->isConfigured()) {
            return ['ok' => false, 'erro' => 'Monetizze não configurada no config.php.'];
        }

        $dataFim = $dataFim ?? date('Y-m-d');
        $dataInicio = $dataInicio ?? date('Y-m-d', strtotime('-30 days'));

        $url = 'https://api.monetizze.com.br/2.1/venda/vendas?' . http_build_query([
            'token' => MONETIZZE_TOKEN,
            'data_inicio' => $dataInicio,
            'data_fim' => $dataFim,
        ]);

        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 20
        ]);
        $resposta = curl_exec($ch);
        $codigoHttp = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if ($codigoHttp !== 200) {
            return ['ok' => false, 'erro' => 'Monetizze recusou a consulta (HTTP ' . $codigoHttp . ')'];
        }

        return ['ok' => true, 'vendas' => json_decode((string)$resposta, true)];
    }

    public function testConnection(): array
    {
        if (!$this->isConfigured()) {
            return ['ok' => false, 'status' => 'nao_configurado'];
        }
        $res = $this->getSales();
        return ['ok' => $res['ok'], 'status' => $res['ok'] ? 'conectado' : 'falha_chave'];
    }

    public function handleWebhook(array $payload, array $headers = []): array
    {
        // Monetizze Postback
        // tipoPostback: 1 = Venda Realizada, 2 = Venda Cancelada, 3 = Venda Devolvida
        $tipoPostback = (int)($payload['tipoPostback'] ?? 0);
        $statusVenda = strtolower((string)($payload['dadosVenda']['status'] ?? $payload['status'] ?? ''));

        $isApproved = ($tipoPostback === 1 || in_array($statusVenda, ['finalizada', 'completa', 'aprovada'], true));

        $venda = $payload['dadosVenda'] ?? $payload;
        $comprador = $payload['dadosComprador'] ?? $venda['comprador'] ?? [];
        $produto = $payload['dadosProduto'] ?? $venda['produto'] ?? [];

        $codigoVenda = (string)($venda['codigoVenda'] ?? $venda['codVenda'] ?? uniqid('monetizze_'));
        $valor = (float)($venda['valor'] ?? $venda['valorTotal'] ?? 0.0);

        return [
            'ok' => true,
            'source' => 'monetizze',
            'is_approved' => $isApproved,
            'transaction_id' => $codigoVenda,
            'amount_brl' => $valor,
            'buyer_email' => (string)($comprador['email'] ?? ''),
            'buyer_name' => (string)($comprador['nome'] ?? ''),
            'product_id' => (string)($produto['codigoProduto'] ?? ''),
            'product_name' => (string)($produto['nomeProduto'] ?? ''),
            'affiliate_code' => (string)($payload['codAfiliado'] ?? ''),
            'custom_user_ref' => (string)($payload['src'] ?? $payload['utm_source'] ?? ''),
            'raw' => $payload
        ];
    }
}
