<?php
declare(strict_types=1);

namespace Polaris\Connectors;

/**
 * Conector OpenWA
 * 
 * Canal automatizado de mensageria da plataforma Polaris (porta 2785).
 * Preserva integralmente polaris_openwa_enviar_mensagem() e polaris_openwa_normalizar_numero().
 */
class OpenWaConnector implements ConnectorInterface
{
    public function getName(): string
    {
        return 'openwa';
    }

    public function isConfigured(): bool
    {
        if (function_exists('polaris_openwa_configurado')) {
            return polaris_openwa_configurado();
        }
        return defined('OPENWA_API_URL') && trim((string)OPENWA_API_URL) !== ''
            && strpos((string)OPENWA_API_URL, 'COLE_') !== 0;
    }

    public function normalizeNumber(string $numero): string
    {
        if (function_exists('polaris_openwa_normalizar_numero')) {
            return polaris_openwa_normalizar_numero($numero);
        }
        // Mesma regra de polaris_telefone_internacional() (openwa.php): sem "+",
        // número com DDD ganha o DDI padrão. "(51) 98765-4321" virava
        // 51987654321@c.us — o WhatsApp lê +51, o Peru.
        $num = trim($numero);
        if (substr($num, -5) === '@c.us') return $num;
        $digitos = preg_replace('/\D/', '', $num);
        if ($digitos === '' || str_starts_with($num, '+')) return $digitos . '@c.us';
        if (str_starts_with($digitos, '00')) return substr($digitos, 2) . '@c.us';
        $digitos = ltrim($digitos, '0');
        $ddi = defined('OPENWA_DDI_PADRAO') ? (string) OPENWA_DDI_PADRAO : '55';
        if (strlen($digitos) === 10 || strlen($digitos) === 11) return $ddi . $digitos . '@c.us';
        return $digitos . '@c.us';
    }

    public function sendMessage(string $paraNumero, string $mensagem): array
    {
        if (function_exists('polaris_openwa_enviar_mensagem')) {
            return polaris_openwa_enviar_mensagem($paraNumero, $mensagem);
        }

        if (!$this->isConfigured()) {
            return ['ok' => false, 'erro' => 'OpenWA não configurado.'];
        }

        $url = rtrim((string)OPENWA_API_URL, '/') . (defined('OPENWA_ENDPOINT_ENVIAR_TEXTO') ? OPENWA_ENDPOINT_ENVIAR_TEXTO : '/sendText');
        $chatId = $this->normalizeNumber($paraNumero);

        $corpo = [
            'chatId' => $chatId,
            'text' => $mensagem,
        ];

        $headers = ['Content-Type: application/json'];
        if (defined('OPENWA_API_KEY') && trim((string)OPENWA_API_KEY) !== '' && strpos((string)OPENWA_API_KEY, 'COLE_') !== 0) {
            $headers[] = (defined('OPENWA_HEADER_API_KEY') ? OPENWA_HEADER_API_KEY : 'X-API-Key') . ': ' . OPENWA_API_KEY;
        }

        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => json_encode($corpo),
            CURLOPT_HTTPHEADER => $headers,
            CURLOPT_TIMEOUT => 10,
        ]);
        $resp = curl_exec($ch);
        $http = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        return ['ok' => ($http >= 200 && $http < 300), 'resposta' => json_decode((string)$resp, true)];
    }

    public function testConnection(): array
    {
        return ['ok' => $this->isConfigured(), 'status' => $this->isConfigured() ? 'conectado' : 'nao_configurado'];
    }

    public function handleWebhook(array $payload, array $headers = []): array
    {
        return ['ok' => true, 'source' => 'openwa', 'raw' => $payload];
    }
}
