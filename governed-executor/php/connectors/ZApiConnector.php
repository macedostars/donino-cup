<?php
declare(strict_types=1);

require_once __DIR__ . '/../ConnectorInterface.php';

/**
 * ZApiConnector — atendimento real por WhatsApp (Z-API), já usado no ecossistema
 * pra roteamento de IA. Diferente da API oficial Meta (WhatsApp Business Cloud):
 * Z-API expõe instância própria via URL, token e client-token.
 * API real: https://api.z-api.io/instances/{instance}/token/{token}
 *
 * Credenciais live (env vars, NUNCA hardcoded):
 *   ZAPI_INSTANCE      — ID da instância Z-API
 *   ZAPI_TOKEN         — token da instância
 *   ZAPI_CLIENT_TOKEN  — client-token de segurança (header obrigatório da Z-API)
 */
final class ZApiConnector implements ConnectorInterface
{
    public function execute(string $action, array $params, string $mode): array
    {
        return match ($action) {
            'ler_conversa'            => $this->lerConversa($params, $mode),
            'enviar_mensagem'         => $this->enviarMensagem($params, $mode),
            'enviar_mensagem_template' => $this->enviarMensagemTemplate($params, $mode),
            default => throw new \RuntimeException("ação não implementada: $action"),
        };
    }

    private function lerConversa(array $params, string $mode): array
    {
        $telefone = $params['telefone'] ?? throw new \InvalidArgumentException('telefone obrigatório');
        if ($mode === 'test') {
            return ['simulated' => true, 'telefone' => $telefone, 'note' => 'modo teste — nenhuma chamada real feita'];
        }
        $telLimpo = trim((string)$telefone);
        if (!preg_match('/^[a-zA-Z0-9.+@_-]{6,40}$/', $telLimpo)) {
            throw new \InvalidArgumentException('telefone inválido');
        }
        return $this->httpGet('/chats/' . rawurlencode($telLimpo) . '/messages');
    }

    // Mensagem de sessão (resposta dentro de conversa já aberta pelo cliente)
    // — risco médio: fala em nome da marca, mas dentro de uma conversa existente.
    private function enviarMensagem(array $params, string $mode): array
    {
        $telefone = $params['telefone'] ?? throw new \InvalidArgumentException('telefone obrigatório');
        $mensagem = $params['mensagem'] ?? throw new \InvalidArgumentException('mensagem obrigatória');
        if ($mode === 'test') {
            return ['simulated' => true, 'telefone' => $telefone, 'would_send' => $mensagem];
        }
        return $this->httpPost('/send-text', ['phone' => $telefone, 'message' => $mensagem]);
    }

    // Mensagem-template/proativa (inicia contato, não é resposta) — risco alto:
    // é o tipo de ação que pode virar spam/contato indesejado se sair sem controle.
    private function enviarMensagemTemplate(array $params, string $mode): array
    {
        $telefone = $params['telefone'] ?? throw new \InvalidArgumentException('telefone obrigatório');
        $template = $params['template'] ?? throw new \InvalidArgumentException('template obrigatório');
        if ($mode === 'test') {
            return ['simulated' => true, 'telefone' => $telefone, 'would_send_template' => $template];
        }
        return $this->httpPost('/send-text', ['phone' => $telefone, 'message' => $template]);
    }

    private function baseUrl(): string
    {
        $instance = trim((string)getenv('ZAPI_INSTANCE'));
        $token = trim((string)getenv('ZAPI_TOKEN'));
        if (!$instance || !$token || !preg_match('/^[a-zA-Z0-9._-]{1,120}$/', $instance) || !preg_match('/^[a-zA-Z0-9._-]{1,160}$/', $token)) {
            throw new \RuntimeException('ZAPI_INSTANCE/ZAPI_TOKEN não configurados ou inválidos — modo live requer credencial real');
        }
        return 'https://api.z-api.io/instances/' . rawurlencode($instance) . '/token/' . rawurlencode($token);
    }

    private function clientToken(): string
    {
        $clientToken = getenv('ZAPI_CLIENT_TOKEN');
        if (!$clientToken) {
            throw new \RuntimeException('ZAPI_CLIENT_TOKEN não configurado — modo live requer credencial real');
        }
        return $clientToken;
    }

    private function httpGet(string $path): array { return $this->httpCall('GET', $path); }
    private function httpPost(string $path, array $body): array { return $this->httpCall('POST', $path, $body); }

    private function httpCall(string $method, string $path, ?array $body = null): array
    {
        $url = $this->baseUrl() . $path;
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_CUSTOMREQUEST  => $method,
            CURLOPT_HTTPHEADER     => ['Content-Type: application/json', 'Client-Token: ' . $this->clientToken()],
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
            throw new \RuntimeException("erro de rede chamando Z-API: $err");
        }
        $decoded = json_decode($response, true) ?? ['raw' => $response];
        if ($httpCode >= 400) {
            throw new \RuntimeException("Z-API retornou HTTP $httpCode: " . json_encode($decoded));
        }
        return $decoded;
    }
}
