<?php
declare(strict_types=1);

require_once __DIR__ . '/../ConnectorInterface.php';

/**
 * BlingConnector — ERP/fiscal real da Macedo Stars/Stars Polaris (Bling, plano Cavalo).
 * API real: https://api.bling.com.br/Api/v3 (OAuth2 Bearer token).
 *
 * Credenciais live (env vars, NUNCA hardcoded):
 *   BLING_ACCESS_TOKEN — token OAuth2 válido (o refresh do token é responsabilidade
 *                        de um processo externo a este conector; ver VALIDATION_ROADMAP.md).
 */
final class BlingConnector implements ConnectorInterface
{
    private const BASE_URL = 'https://api.bling.com.br/Api/v3';

    public function execute(string $action, array $params, string $mode): array
    {
        return match ($action) {
            'consultar_pedido'  => $this->consultarPedido($params, $mode),
            'consultar_estoque' => $this->consultarEstoque($params, $mode),
            'listar_nfe'        => $this->listarNfe($params, $mode),
            'emitir_nfe'        => $this->emitirNfe($params, $mode),
            'baixar_pedido'     => $this->baixarPedido($params, $mode),
            'ajustar_estoque'   => $this->ajustarEstoque($params, $mode),
            'cancelar_nfe'      => $this->cancelarNfe($params, $mode),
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

    private function sanitizeDate(mixed $valor, string $campo): string
    {
        $s = trim((string)$valor);
        if (!preg_match('/^\d{4}-\d{2}-\d{2}(?:[T ]\d{2}:\d{2}:\d{2})?$/', $s)) {
            throw new \InvalidArgumentException("{$campo} inválido");
        }
        return rawurlencode($s);
    }

    private function consultarPedido(array $params, string $mode): array
    {
        $pedidoId = $params['pedido_id'] ?? throw new \InvalidArgumentException('pedido_id obrigatório');
        if ($mode === 'test') {
            return ['simulated' => true, 'pedido_id' => $pedidoId, 'note' => 'modo teste — nenhuma chamada real feita'];
        }
        return $this->httpGet(self::BASE_URL . '/pedidos/vendas/' . $this->sanitizeId($pedidoId, 'pedido_id'));
    }

    private function consultarEstoque(array $params, string $mode): array
    {
        $produtoId = $params['produto_id'] ?? throw new \InvalidArgumentException('produto_id obrigatório');
        if ($mode === 'test') {
            return ['simulated' => true, 'produto_id' => $produtoId, 'note' => 'modo teste'];
        }
        return $this->httpGet(self::BASE_URL . '/estoques/saldos?idsProdutos[]=' . $this->sanitizeId($produtoId, 'produto_id'));
    }

    private function listarNfe(array $params, string $mode): array
    {
        if ($mode === 'test') {
            return ['simulated' => true, 'nfes' => [], 'note' => 'modo teste'];
        }
        $dataInicial = $this->sanitizeDate($params['data_inicial'] ?? date('Y-m-d', strtotime('-7 days')), 'data_inicial');
        $dataFinal = $this->sanitizeDate($params['data_final'] ?? date('Y-m-d'), 'data_final');
        return $this->httpGet(self::BASE_URL . "/nfe?dataEmissaoInicial={$dataInicial}&dataEmissaoFinal={$dataFinal}");
    }

    // Ação de alto risco: gera documento fiscal real. Sempre exige aprovação
    // (ver policy_rules) — nunca deve rodar sem uma pessoa confirmando antes.
    private function emitirNfe(array $params, string $mode): array
    {
        $pedidoId = $params['pedido_id'] ?? throw new \InvalidArgumentException('pedido_id obrigatório');
        if ($mode === 'test') {
            return ['simulated' => true, 'pedido_id' => $pedidoId, 'would_emit_nfe' => true];
        }
        return $this->httpPost(self::BASE_URL . '/nfe', ['pedido' => ['id' => (int)$pedidoId]]);
    }

    // Baixa de pedido (marca como faturado/concluído) — risco médio: reversível
    // manualmente no Bling, mas afeta status visível ao cliente.
    private function baixarPedido(array $params, string $mode): array
    {
        $pedidoId = $params['pedido_id'] ?? throw new \InvalidArgumentException('pedido_id obrigatório');
        $situacaoId = $params['situacao_id'] ?? throw new \InvalidArgumentException('situacao_id obrigatório');
        if ($mode === 'test') {
            return ['simulated' => true, 'pedido_id' => $pedidoId, 'would_set_situacao' => $situacaoId];
        }
        $pId = $this->sanitizeId($pedidoId, 'pedido_id');
        $sId = $this->sanitizeId($situacaoId, 'situacao_id');
        return $this->httpPatch(self::BASE_URL . "/pedidos/vendas/{$pId}/situacoes/{$sId}", []);
    }

    // Ajuste manual de estoque — alto risco: pode mascarar divergência real
    // em vez de investigar a causa. Sempre exige aprovação.
    private function ajustarEstoque(array $params, string $mode): array
    {
        $produtoId = $params['produto_id'] ?? throw new \InvalidArgumentException('produto_id obrigatório');
        $quantidade = $params['quantidade'] ?? throw new \InvalidArgumentException('quantidade obrigatório');
        if ($mode === 'test') {
            return ['simulated' => true, 'produto_id' => $produtoId, 'would_adjust_to' => $quantidade];
        }
        return $this->httpPost(self::BASE_URL . '/estoques', [
            'produto' => ['id' => (int)$produtoId],
            'operacao' => 'B',
            'quantidade' => $quantidade,
        ]);
    }

    // Cancelamento de NF-e — alto risco fiscal, sempre bloqueado/aprovação
    // (ver policy_rules: blocked por padrão, liberar caso a caso).
    private function cancelarNfe(array $params, string $mode): array
    {
        $nfeId = $params['nfe_id'] ?? throw new \InvalidArgumentException('nfe_id obrigatório');
        $justificativa = $params['justificativa'] ?? throw new \InvalidArgumentException('justificativa obrigatória (mín. 15 caracteres, exigência da SEFAZ)');
        if ($mode === 'test') {
            return ['simulated' => true, 'nfe_id' => $nfeId, 'would_cancel_with' => $justificativa];
        }
        return $this->httpPost(self::BASE_URL . '/nfe/' . $this->sanitizeId($nfeId, 'nfe_id') . '/cancelar', ['justificativa' => $justificativa]);
    }

    private function requireToken(): string
    {
        $token = getenv('BLING_ACCESS_TOKEN');
        if (!$token) {
            throw new \RuntimeException('BLING_ACCESS_TOKEN não configurado — modo live requer credencial real');
        }
        return $token;
    }

    private function httpGet(string $url): array { return $this->httpCall('GET', $url); }
    private function httpPost(string $url, array $body): array { return $this->httpCall('POST', $url, $body); }
    private function httpPatch(string $url, array $body): array { return $this->httpCall('PATCH', $url, $body); }

    private function httpCall(string $method, string $url, ?array $body = null): array
    {
        $token = $this->requireToken();
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_CUSTOMREQUEST  => $method,
            CURLOPT_HTTPHEADER     => ["Authorization: Bearer {$token}", 'Content-Type: application/json', 'Accept: application/json'],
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
            throw new \RuntimeException("erro de rede chamando Bling: $err");
        }
        $decoded = json_decode($response, true) ?? ['raw' => $response];
        if ($httpCode >= 400) {
            throw new \RuntimeException("Bling retornou HTTP $httpCode: " . json_encode($decoded));
        }
        return $decoded;
    }
}
