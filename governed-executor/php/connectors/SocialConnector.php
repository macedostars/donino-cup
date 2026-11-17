<?php
declare(strict_types=1);

require_once __DIR__ . '/../ConnectorInterface.php';

/**
 * SocialConnector — cobre 2 conectores registrados (whatsapp_business e
 * instagram_graph), ambos sobre a Meta Graph API, ambos autenticados por
 * bearer token de sistema. Endpoints reais documentados pela Meta.
 *
 * Credenciais live (env vars):
 *   WHATSAPP_TOKEN, WHATSAPP_PHONE_NUMBER_ID
 *   INSTAGRAM_TOKEN, INSTAGRAM_USER_ID
 */
final class SocialConnector implements ConnectorInterface
{
    private const GRAPH_BASE = 'https://graph.facebook.com/v20.0';

    public function execute(string $action, array $params, string $mode): array
    {
        return match ($action) {
            'send_template_message' => $this->sendWhatsAppTemplate($params, $mode),
            'send_session_message'  => $this->sendWhatsAppSession($params, $mode),
            'read_conversation'     => $this->readWhatsAppConversation($params, $mode),
            'publish_post'          => $this->publishInstagramPost($params, $mode),
            'read_insights'         => $this->readInstagramInsights($params, $mode),
            'reply_comment'         => $this->replyInstagramComment($params, $mode),
            default => throw new \RuntimeException("ação não implementada: $action"),
        };
    }

    // ---- WhatsApp Business Cloud API ----

    private function sanitizeId(mixed $valor, string $campo): string
    {
        $s = trim((string)$valor);
        if (!preg_match('/^[a-zA-Z0-9._-]{1,64}$/', $s)) {
            throw new \InvalidArgumentException("{$campo} inválido");
        }
        return rawurlencode($s);
    }

    private function sendWhatsAppTemplate(array $params, string $mode): array
    {
        $to = $params['to'] ?? throw new \InvalidArgumentException('to obrigatório');
        $template = $params['template_name'] ?? throw new \InvalidArgumentException('template_name obrigatório');

        if ($mode === 'test') {
            return ['simulated' => true, 'to' => $to, 'would_send_template' => $template];
        }
        [$token, $phoneId] = $this->requireWhatsAppCreds();
        return $this->httpPost(self::GRAPH_BASE . '/' . $this->sanitizeId($phoneId, 'WHATSAPP_PHONE_NUMBER_ID') . '/messages', $token, [
            'messaging_product' => 'whatsapp',
            'to' => $to,
            'type' => 'template',
            'template' => ['name' => $template, 'language' => ['code' => 'pt_BR']],
        ]);
    }

    private function sendWhatsAppSession(array $params, string $mode): array
    {
        $to = $params['to'] ?? throw new \InvalidArgumentException('to obrigatório');
        $text = $params['text'] ?? throw new \InvalidArgumentException('text obrigatório');

        if ($mode === 'test') {
            return ['simulated' => true, 'to' => $to, 'would_send_text' => $text];
        }
        [$token, $phoneId] = $this->requireWhatsAppCreds();
        return $this->httpPost(self::GRAPH_BASE . '/' . $this->sanitizeId($phoneId, 'WHATSAPP_PHONE_NUMBER_ID') . '/messages', $token, [
            'messaging_product' => 'whatsapp',
            'to' => $to,
            'type' => 'text',
            'text' => ['body' => $text],
        ]);
    }

    private function readWhatsAppConversation(array $params, string $mode): array
    {
        // Cloud API não expõe histórico de conversa via GET direto — mensagens
        // recebidas chegam via webhook, não por polling. Método incluído aqui
        // como stub explícito, não como funcionalidade real omitida em silêncio.
        return ['note' => 'Cloud API entrega mensagens via webhook, não GET — implemente o receptor de webhook separadamente'];
    }

    // ---- Instagram Graph API ----

    private function publishInstagramPost(array $params, string $mode): array
    {
        $imageUrl = $params['image_url'] ?? throw new \InvalidArgumentException('image_url obrigatório');
        $caption = $params['caption'] ?? '';

        if ($mode === 'test') {
            return ['simulated' => true, 'would_publish_image' => $imageUrl, 'caption' => $caption];
        }
        [$token, $igUserId] = $this->requireInstagramCreds();
        $ig = $this->sanitizeId($igUserId, 'INSTAGRAM_USER_ID');

        // Fluxo real Instagram Graph: 1) cria media container, 2) publica o container.
        $container = $this->httpPost(self::GRAPH_BASE . "/{$ig}/media", $token, [
            'image_url' => $imageUrl,
            'caption'   => $caption,
        ]);
        $creationId = $container['id'] ?? throw new \RuntimeException('falha ao criar media container');

        return $this->httpPost(self::GRAPH_BASE . "/{$ig}/media_publish", $token, [
            'creation_id' => $creationId,
        ]);
    }

    private function readInstagramInsights(array $params, string $mode): array
    {
        if ($mode === 'test') {
            return ['simulated' => true, 'insights' => []];
        }
        [$token, $igUserId] = $this->requireInstagramCreds();
        $metrics = 'impressions,reach,profile_views';
        return $this->httpGet(self::GRAPH_BASE . '/' . $this->sanitizeId($igUserId, 'INSTAGRAM_USER_ID') . "/insights?metric={$metrics}&period=day", $token);
    }

    private function replyInstagramComment(array $params, string $mode): array
    {
        $commentId = $params['comment_id'] ?? throw new \InvalidArgumentException('comment_id obrigatório');
        $message = $params['message'] ?? throw new \InvalidArgumentException('message obrigatório');

        if ($mode === 'test') {
            return ['simulated' => true, 'comment_id' => $commentId, 'would_reply' => $message];
        }
        [$token] = $this->requireInstagramCreds();
        return $this->httpPost(self::GRAPH_BASE . '/' . $this->sanitizeId($commentId, 'comment_id') . '/replies', $token, ['message' => $message]);
    }

    // ---- helpers ----

    private function requireWhatsAppCreds(): array
    {
        $token = getenv('WHATSAPP_TOKEN');
        $phoneId = getenv('WHATSAPP_PHONE_NUMBER_ID') ?: getenv('WHATSAPP_PHONE_ID');
        if (!$token || !$phoneId) {
            throw new \RuntimeException('WHATSAPP_TOKEN/WHATSAPP_PHONE_NUMBER_ID não configurados');
        }
        return [$token, $phoneId];
    }

    private function requireInstagramCreds(): array
    {
        $token = getenv('INSTAGRAM_TOKEN');
        $igUserId = getenv('INSTAGRAM_USER_ID');
        if (!$token || !$igUserId) {
            throw new \RuntimeException('INSTAGRAM_TOKEN/INSTAGRAM_USER_ID não configurados');
        }
        return [$token, $igUserId];
    }

    private function httpGet(string $url, string $token): array
    {
        return $this->httpCall('GET', $url, $token);
    }

    private function httpPost(string $url, string $token, array $body): array
    {
        return $this->httpCall('POST', $url, $token, $body);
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
        if ($body !== null && $method !== 'GET') {
            curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($body));
        }
        $response = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $err = curl_error($ch);
        curl_close($ch);

        if ($response === false) {
            throw new \RuntimeException("erro de rede chamando Meta Graph API: $err");
        }
        $decoded = json_decode($response, true) ?? ['raw' => $response];
        if ($httpCode >= 400) {
            throw new \RuntimeException("Meta Graph API retornou HTTP $httpCode: " . json_encode($decoded));
        }
        return $decoded;
    }
}
