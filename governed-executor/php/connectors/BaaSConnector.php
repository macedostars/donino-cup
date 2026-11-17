<?php
declare(strict_types=1);

require_once __DIR__ . '/../ConnectorInterface.php';

/**
 * BaaSConnector — MOLDE para o futuro provedor de Banking as a Service
 * (Celcoin, Dock, ou quem for escolhido após as respostas do checklist).
 *
 * ⚠️ ESTE ARQUIVO NÃO FUNCIONA SOZINHO AINDA. Os nomes de endpoint, os
 * campos do corpo da requisição e o formato de autenticação abaixo são
 * um "formato comum" de mercado (padrão usado por Celcoin/Dock/QI Tech
 * em linhas gerais) — não é a API real de nenhum provedor específico.
 * Quando o provedor for escolhido, ajuste:
 *   1. self::BASE_URL
 *   2. o método autenticar() (fluxo OAuth2 client_credentials é o mais
 *      comum, mas confirme com a doc real)
 *   3. os paths de cada chamada (ex: '/pix/payments' pode ser diferente)
 *   4. os nomes dos campos do corpo (ex: 'valor' pode ser 'amount')
 *
 * Credenciais esperadas (env vars, NUNCA hardcoded):
 *   BAAS_BASE_URL      — URL base da API do provedor escolhido
 *   BAAS_CLIENT_ID      — identificador do cliente (OAuth2)
 *   BAAS_CLIENT_SECRET  — segredo do cliente (OAuth2)
 *   BAAS_CONTA_ID       — identificador da conta digital da Macedo Stars no provedor
 *
 * Enquanto qualquer uma dessas variáveis não existir, o conector nunca
 * roda em modo live — cai em exceção clara, nunca finge sucesso.
 */
final class BaaSConnector implements ConnectorInterface
{
    private static ?string $tokenCache = null;
    private static int $tokenExpiraEm = 0;

    public function execute(string $action, array $params, string $mode): array
    {
        return match ($action) {
            'consultar_saldo'      => $this->consultarSaldo($params, $mode),
            'consultar_extrato'    => $this->consultarExtrato($params, $mode),
            'consultar_transacao'  => $this->consultarTransacao($params, $mode),
            'criar_cobranca_pix'   => $this->criarCobrancaPix($params, $mode),
            'cancelar_cobranca'    => $this->cancelarCobranca($params, $mode),
            'criar_boleto'         => $this->criarBoleto($params, $mode),
            'pagar_pix'            => $this->pagarPix($params, $mode),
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

    private function requireBaseUrl(): string
    {
        $base = trim((string)getenv('BAAS_BASE_URL'));
        if ($base === '' || stripos($base, 'SEU-PROVEDOR-BAAS') !== false) {
            throw new \RuntimeException('BAAS_BASE_URL não configurado — modo live requer URL real');
        }
        if (stripos($base, 'https://') !== 0) {
            throw new \RuntimeException('BAAS_BASE_URL deve usar https:// obrigatório.');
        }
        return rtrim($base, '/');
    }

    // ---- Consultas (baixo risco — só leitura) ----

    private function consultarSaldo(array $params, string $mode): array
    {
        if ($mode === 'test') {
            return ['simulated' => true, 'saldo' => 0, 'note' => 'modo teste — nenhuma chamada real feita'];
        }
        $contaId = $this->sanitizeId($this->requireContaId(), 'BAAS_CONTA_ID');
        return $this->httpGet($this->requireBaseUrl() . "/accounts/{$contaId}/balance");
    }

    private function consultarExtrato(array $params, string $mode): array
    {
        if ($mode === 'test') {
            return ['simulated' => true, 'transacoes' => [], 'note' => 'modo teste'];
        }
        $contaId = $this->sanitizeId($this->requireContaId(), 'BAAS_CONTA_ID');
        $dataInicial = (string)($params['data_inicial'] ?? date('Y-m-d', strtotime('-7 days')));
        $dataFinal = (string)($params['data_final'] ?? date('Y-m-d'));
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $dataInicial) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $dataFinal)) {
            throw new \InvalidArgumentException('data_inicial/data_final inválidas');
        }
        return $this->httpGet($this->requireBaseUrl() . "/accounts/{$contaId}/statement?from=" . rawurlencode($dataInicial) . '&to=' . rawurlencode($dataFinal));
    }

    private function consultarTransacao(array $params, string $mode): array
    {
        $transacaoId = $params['transacao_id'] ?? throw new \InvalidArgumentException('transacao_id obrigatório');
        if ($mode === 'test') {
            return ['simulated' => true, 'transacao_id' => $transacaoId, 'note' => 'modo teste'];
        }
        return $this->httpGet($this->requireBaseUrl() . '/transactions/' . $this->sanitizeId($transacaoId, 'transacao_id'));
    }

    // ---- Recebimento (risco médio — cria cobrança, não move dinheiro por si só) ----

    private function criarCobrancaPix(array $params, string $mode): array
    {
        $valor = $params['valor'] ?? throw new \InvalidArgumentException('valor obrigatório');
        $descricao = $params['descricao'] ?? '';
        if ($mode === 'test') {
            return ['simulated' => true, 'would_create_charge' => ['valor' => $valor, 'descricao' => $descricao]];
        }
        $contaId = $this->requireContaId();
        return $this->httpPost($this->requireBaseUrl() . '/pix/charges', [
            'account_id' => $contaId,
            'amount' => $valor,
            'description' => $descricao,
        ]);
    }

    private function cancelarCobranca(array $params, string $mode): array
    {
        $cobrancaId = $params['cobranca_id'] ?? throw new \InvalidArgumentException('cobranca_id obrigatório');
        if ($mode === 'test') {
            return ['simulated' => true, 'would_cancel' => $cobrancaId];
        }
        return $this->httpPost($this->requireBaseUrl() . '/pix/charges/' . $this->sanitizeId($cobrancaId, 'cobranca_id') . '/cancel', []);
    }

    private function criarBoleto(array $params, string $mode): array
    {
        $valor = $params['valor'] ?? throw new \InvalidArgumentException('valor obrigatório');
        $vencimento = $params['vencimento'] ?? throw new \InvalidArgumentException('vencimento obrigatório (YYYY-MM-DD)');
        $pagador = $params['pagador'] ?? throw new \InvalidArgumentException('dados do pagador obrigatórios');
        if ($mode === 'test') {
            return ['simulated' => true, 'would_create_boleto' => ['valor' => $valor, 'vencimento' => $vencimento]];
        }
        $contaId = $this->requireContaId();
        return $this->httpPost($this->requireBaseUrl() . '/boletos', [
            'account_id' => $contaId,
            'amount' => $valor,
            'due_date' => $vencimento,
            'payer' => $pagador,
        ]);
    }

    // ---- Pagamento de verdade (ALTO risco — tira dinheiro da conta.
    // Sempre exige aprovação explícita via policy_rules, nunca automático,
    // igual ao estornarPagamento do MercadoPagoConnector.) ----

    private function pagarPix(array $params, string $mode): array
    {
        $valor = $params['valor'] ?? throw new \InvalidArgumentException('valor obrigatório');
        $chaveDestino = $params['chave_destino'] ?? throw new \InvalidArgumentException('chave_destino obrigatório');
        $descricao = $params['descricao'] ?? '';
        if ($mode === 'test') {
            return ['simulated' => true, 'would_pay' => ['valor' => $valor, 'chave_destino' => $chaveDestino]];
        }
        $contaId = $this->requireContaId();
        return $this->httpPost($this->requireBaseUrl() . '/pix/payments', [
            'account_id' => $contaId,
            'amount' => $valor,
            'destination_key' => $chaveDestino,
            'description' => $descricao,
        ]);
    }

    // ---- Autenticação e HTTP (padrão OAuth2 client_credentials — o mais
    // comum entre provedores BaaS; confirme com a doc real do escolhido) ----

    private function requireContaId(): string
    {
        $conta = getenv('BAAS_CONTA_ID');
        if (!$conta) {
            throw new \RuntimeException('BAAS_CONTA_ID não configurado — modo live requer credencial real');
        }
        return $conta;
    }

    private function autenticar(): string
    {
        // Cache simples em memória do processo — evita pedir token novo
        // a cada chamada dentro da mesma execução.
        if (self::$tokenCache !== null && time() < self::$tokenExpiraEm) {
            return self::$tokenCache;
        }

        $clientId = getenv('BAAS_CLIENT_ID');
        $clientSecret = getenv('BAAS_CLIENT_SECRET');
        if (!$clientId || !$clientSecret) {
            throw new \RuntimeException('BAAS_CLIENT_ID / BAAS_CLIENT_SECRET não configurados — modo live requer credencial real');
        }

        $baseUrl = $this->requireBaseUrl();
        $ch = curl_init($baseUrl . '/oauth/token'); // Endpoint OAuth2 padrão; ajustar conforme provedor real.
        curl_setopt_array($ch, [
            CURLOPT_POST           => true,
            CURLOPT_POSTFIELDS     => http_build_query([
                'grant_type'    => 'client_credentials',
                'client_id'     => $clientId,
                'client_secret' => $clientSecret,
            ]),
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT        => 15,
        ]);
        $response = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $err = curl_error($ch);
        curl_close($ch);

        if ($response === false) {
            throw new \RuntimeException("erro de rede autenticando no provedor BaaS: $err");
        }
        $decoded = json_decode($response, true) ?? [];
        if ($httpCode >= 400 || empty($decoded['access_token'])) {
            throw new \RuntimeException("falha ao autenticar no provedor BaaS (HTTP $httpCode): " . json_encode($decoded));
        }

        self::$tokenCache = $decoded['access_token'];
        self::$tokenExpiraEm = time() + (int)($decoded['expires_in'] ?? 300) - 30; // 30s de folga
        return self::$tokenCache;
    }

    private function httpGet(string $url): array { return $this->httpCall('GET', $url); }
    private function httpPost(string $url, array $body): array { return $this->httpCall('POST', $url, $body); }

    private function httpCall(string $method, string $url, ?array $body = null): array
    {
        $token = $this->autenticar();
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
            throw new \RuntimeException("erro de rede chamando o provedor BaaS: $err");
        }
        $decoded = json_decode($response, true) ?? ['raw' => $response];
        if ($httpCode >= 400) {
            throw new \RuntimeException("provedor BaaS retornou HTTP $httpCode: " . json_encode($decoded));
        }
        return $decoded;
    }
}
