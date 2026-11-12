<?php
declare(strict_types=1);

namespace Polaris\Auth;

/**
 * Polaris JWT Service
 * 
 * Implementação nativa e leve do padrão JSON Web Token (RFC 7519) com algoritmo HS256.
 * Fornece geração, validação, verificação de expiração e compatibilidade retroativa
 * com tokens legados do cabeçalho X-Polaris-Token.
 */
class JwtService
{
    private string $secret;
    private int $defaultTtl;

    public function __construct(?string $secret = null, int $defaultTtl = 86400)
    {
        $resolvido = ($secret !== null && $secret !== '') ? $secret : '';
        if ($resolvido === '') {
            if (defined('POLARIS_JWT_SECRET') && POLARIS_JWT_SECRET !== '') {
                $resolvido = (string)POLARIS_JWT_SECRET;
            } elseif (defined('POLARIS_ENCRYPTION_KEY') && POLARIS_ENCRYPTION_KEY !== '') {
                // Chave derivada com rótulo próprio: a chave de criptografia não assina token diretamente.
                $resolvido = hash_hmac('sha256', 'polaris-jwt-v1', (string)POLARIS_ENCRYPTION_KEY);
            }
        }
        // Sem segredo configurado o JWT fica desligado: nunca se usa um valor embutido no código.
        $this->secret = $resolvido;
        $this->defaultTtl = $defaultTtl; // 24 horas por padrão
    }

    /**
     * Gera um token JWT assinado (HS256)
     */
    public function generateToken(array $payload, ?int $ttl = null): string
    {
        if ($this->secret === '') {
            throw new \RuntimeException('Segredo do JWT não configurado.');
        }
        $ttl = $ttl ?? $this->defaultTtl;
        $now = time();

        $header = [
            'typ' => 'JWT',
            'alg' => 'HS256'
        ];

        $claims = array_merge([
            'iss' => 'polaris-core',
            'iat' => $now,
            'nbf' => $now,
            'exp' => $now + $ttl,
        ], $payload);

        $base64UrlHeader = $this->base64UrlEncode((string)json_encode($header));
        $base64UrlPayload = $this->base64UrlEncode((string)json_encode($claims));

        $signature = hash_hmac('sha256', $base64UrlHeader . '.' . $base64UrlPayload, $this->secret, true);
        $base64UrlSignature = $this->base64UrlEncode($signature);

        return $base64UrlHeader . '.' . $base64UrlPayload . '.' . $base64UrlSignature;
    }

    /**
     * Valida e decodifica um token JWT. Retorna o array de claims ou null se inválido/expirado.
     */
    public function validateToken(string $token): ?array
    {
        if ($this->secret === '') {
            return null;
        }
        $parts = explode('.', $token);
        if (count($parts) !== 3) {
            return null;
        }

        [$headerB64, $payloadB64, $signatureB64] = $parts;

        $header = json_decode($this->base64UrlDecode($headerB64), true);
        if (!is_array($header) || ($header['alg'] ?? '') !== 'HS256') {
            return null;
        }

        // Verifica assinatura
        $expectedSignature = hash_hmac('sha256', $headerB64 . '.' . $payloadB64, $this->secret, true);
        $providedSignature = $this->base64UrlDecode($signatureB64);

        if (!hash_equals($expectedSignature, $providedSignature)) {
            return null;
        }

        $payload = json_decode($this->base64UrlDecode($payloadB64), true);
        if (!is_array($payload)) {
            return null;
        }

        if (($payload['iss'] ?? '') !== 'polaris-core' || !isset($payload['exp'])) {
            return null; // token sem emissor correto ou sem validade nunca é aceito
        }

        $now = time();
        if (isset($payload['nbf']) && $now < $payload['nbf']) {
            return null; // Not before
        }
        if (isset($payload['exp']) && $now > $payload['exp']) {
            return null; // Expirado
        }

        return $payload;
    }

    /**
     * Extrai o token da requisição atual HTTP (Bearer Authorization ou X-Polaris-Token)
     */
    public function extractTokenFromHeaders(): ?string
    {
        $authHeader = $_SERVER['HTTP_AUTHORIZATION'] ?? $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ?? '';
        if (preg_match('/Bearer\s+(.*)$/i', $authHeader, $matches)) {
            return trim($matches[1]);
        }

        if (!empty($_SERVER['HTTP_X_POLARIS_TOKEN'])) {
            return trim($_SERVER['HTTP_X_POLARIS_TOKEN']);
        }

        return null;
    }

    private function base64UrlEncode(string $data): string
    {
        return rtrim(strtr(base64_encode($data), '+/', '-_'), '=');
    }

    private function base64UrlDecode(string $data): string
    {
        $remainder = strlen($data) % 4;
        if ($remainder) {
            $padlen = 4 - $remainder;
            $data .= str_repeat('=', $padlen);
        }
        return (string)base64_decode(strtr($data, '-_', '+/'));
    }
}
