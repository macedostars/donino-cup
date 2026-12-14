<?php
declare(strict_types=1);

namespace Polaris\Connectors;

require_once __DIR__ . '/WebhookSecurity.php';

/**
 * Conector Meta Social
 * 
 * Preserva as chamadas de envio oficial de WhatsApp Business Cloud API,
 * Instagram Graph API e Facebook Pages, além da verificação de webhooks Meta.
 */
class MetaSocialConnector implements ConnectorInterface
{
    public function getName(): string
    {
        return 'meta_social';
    }

    public function isConfigured(): bool
    {
        return defined('WHATSAPP_TOKEN') && trim((string)WHATSAPP_TOKEN) !== ''
            && strpos((string)WHATSAPP_TOKEN, 'COLE_') !== 0;
    }

    public function sendWhatsApp(string $paraNumero, string $mensagem): array
    {
        if (function_exists('polaris_conector_whatsapp_enviar')) {
            return polaris_conector_whatsapp_enviar($paraNumero, $mensagem);
        }

        $phoneId = WebhookSecurity::secretConfigured('WHATSAPP_PHONE_ID', 'WHATSAPP_PHONE_NUMBER_ID');
        if (!$this->isConfigured() || $phoneId === null) {
            return ['ok' => false, 'erro' => 'WhatsApp Cloud API não configurada (WHATSAPP_TOKEN / WHATSAPP_PHONE_ID).'];
        }

        $url = 'https://graph.facebook.com/v21.0/' . rawurlencode($phoneId) . '/messages';
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POST => true,
            CURLOPT_CONNECTTIMEOUT => 10,
            CURLOPT_TIMEOUT => 20,
            CURLOPT_HTTPHEADER => [
                'Authorization: Bearer ' . WHATSAPP_TOKEN,
                'Content-Type: application/json'
            ],
            CURLOPT_POSTFIELDS => json_encode([
                'messaging_product' => 'whatsapp',
                'to' => $paraNumero,
                'type' => 'text',
                'text' => ['body' => $mensagem]
            ])
        ]);
        $resp = curl_exec($ch);
        $http = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if ($resp === false) {
            return ['ok' => false, 'erro' => 'Falha de rede ao enviar mensagem WhatsApp'];
        }
        return ['ok' => ($http >= 200 && $http < 300), 'resposta' => json_decode((string)$resp, true)];
    }

    public function postInstagram(string $legenda, string $imageUrl): array
    {
        if (function_exists('polaris_conector_instagram_postar')) {
            return polaris_conector_instagram_postar($legenda, $imageUrl);
        }
        return ['ok' => false, 'erro' => 'Função do Instagram não configurada'];
    }

    public function postFacebook(string $mensagem): array
    {
        if (function_exists('polaris_conector_facebook_postar')) {
            return polaris_conector_facebook_postar($mensagem);
        }
        return ['ok' => false, 'erro' => 'Função do Facebook não configurada'];
    }

    public function testConnection(): array
    {
        return ['ok' => $this->isConfigured(), 'status' => $this->isConfigured() ? 'configurado' : 'pendente'];
    }

    public function handleWebhook(array $payload, array $headers = []): array
    {
        // Hub verification (fail-closed)
        if (isset($_GET['hub_mode']) && $_GET['hub_mode'] === 'subscribe') {
            $verifyToken = WebhookSecurity::secretConfigured('WHATSAPP_VERIFY_TOKEN');
            $provided = is_string($_GET['hub_verify_token'] ?? null) ? trim((string)$_GET['hub_verify_token']) : null;
            if ($verifyToken !== null && WebhookSecurity::verifySharedSecret($provided, $verifyToken)) {
                if (!headers_sent()) {
                    header('Content-Type: text/plain; charset=utf-8');
                }
                echo (string)($_GET['hub_challenge'] ?? '');
                exit;
            }
            return ['ok' => false, 'verified' => false, 'source' => 'meta', 'is_approved' => false, 'erro' => 'hub_verify_token ausente ou inválido'];
        }

        $appSecret = WebhookSecurity::secretConfigured('WHATSAPP_APP_SECRET');
        $rawBody = WebhookSecurity::rawBody($headers, $payload);
        $sig = WebhookSecurity::header($headers, 'X-Hub-Signature-256');
        if (!WebhookSecurity::verifyHmacHex($rawBody, $appSecret, $sig, 'sha256', 'sha256=')) {
            return ['ok' => false, 'verified' => false, 'source' => 'meta', 'is_approved' => false, 'erro' => 'X-Hub-Signature-256 Meta ausente ou inválida'];
        }

        return [
            'ok' => true,
            'verified' => true,
            'source' => 'meta',
            'is_approved' => false,
            'raw' => $payload
        ];
    }
}
