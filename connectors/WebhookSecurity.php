<?php
declare(strict_types=1);

namespace Polaris\Connectors;

final class WebhookSecurity
{
    public static function secretConfigured(string ...$names): ?string
    {
        foreach ($names as $name) {
            $val = null;
            if (defined($name)) {
                $val = (string)constant($name);
            } else {
                $env = getenv($name);
                if ($env !== false) {
                    $val = (string)$env;
                } elseif (isset($_ENV[$name])) {
                    $val = (string)$_ENV[$name];
                }
            }
            if ($val === null) {
                continue;
            }
            $trimmed = trim($val);
            if ($trimmed !== '' && strpos($trimmed, 'COLE_') !== 0 && stripos($trimmed, 'TROQUE_') !== 0) {
                return $trimmed;
            }
        }
        return null;
    }

    public static function header(array $headers, string ...$names): ?string
    {
        $normalized = [];
        foreach ($headers as $k => $v) {
            if (is_string($k) && (is_string($v) || is_numeric($v))) {
                $key = strtolower(str_replace('_', '-', $k));
                if (strncmp($key, 'http-', 5) === 0) {
                    $key = substr($key, 5);
                }
                $normalized[$key] = trim((string)$v);
            }
        }
        foreach ($names as $name) {
            $needle = strtolower(str_replace('_', '-', $name));
            if (strncmp($needle, 'http-', 5) === 0) {
                $needle = substr($needle, 5);
            }
            if (isset($normalized[$needle]) && $normalized[$needle] !== '') {
                return $normalized[$needle];
            }
        }
        return null;
    }

    public static function rawBody(array $headers, array $payload = []): string
    {
        $raw = $headers['raw_body'] ?? $headers['RAW_BODY'] ?? $headers['HTTP_RAW_BODY'] ?? null;
        if (is_string($raw) && $raw !== '') {
            return $raw;
        }
        $input = @file_get_contents('php://input');
        if (is_string($input) && $input !== '') {
            return $input;
        }
        $encoded = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        return is_string($encoded) ? $encoded : '';
    }

    public static function verifySharedSecret(?string $provided, ?string $expected): bool
    {
        if ($provided === null || $expected === null || $provided === '' || $expected === '') {
            return false;
        }
        return hash_equals($expected, $provided);
    }

    public static function verifyHmacHex(string $rawBody, ?string $secret, ?string $providedSig, string $algo = 'sha256', string $prefix = ''): bool
    {
        if ($secret === null || $secret === '' || $providedSig === null || $providedSig === '' || $rawBody === '') {
            return false;
        }
        $expected = $prefix . hash_hmac($algo, $rawBody, $secret);
        return hash_equals(strtolower($expected), strtolower($providedSig));
    }

    public static function verifyHmacBase64(string $rawBody, ?string $secret, ?string $providedSig, string $algo = 'sha256'): bool
    {
        if ($secret === null || $secret === '' || $providedSig === null || $providedSig === '' || $rawBody === '') {
            return false;
        }
        $expected = base64_encode(hash_hmac($algo, $rawBody, $secret, true));
        return hash_equals($expected, $providedSig);
    }
}
