<?php
declare(strict_types=1);

namespace Polaris\Security;

/**
 * Polaris Rate Limiter & Brute Force Defense
 * 
 * Protege contra ataques de força bruta no login e abuse de endpoints sensíveis.
 */
class RateLimiter
{
    private string $storageFile;
    private int $maxAttempts;
    private int $blockDuration; // segundos

    public function __construct(int $maxAttempts = 5, int $blockDuration = 900)
    {
        $this->maxAttempts = $maxAttempts;
        $this->blockDuration = $blockDuration;
        $this->storageFile = defined('POLARIS_SECRETS_DIR') 
            ? POLARIS_SECRETS_DIR . '/rate-limiter.json' 
            : __DIR__ . '/../../polaris-secrets/rate-limiter.json';
    }

    /**
     * Rede privada de verdade (RFC 1918: 10/8, 172.16/12, 192.168/16; e fc00::/7).
     * Era str_starts_with('172.'), que isentava TODO 172.* — faixas públicas
     * inclusive, como a 172.64/13 da Cloudflare e a 172.217 do Google: quem
     * chegasse por elas tentava senha sem limite. A faixa certa é a mesma que
     * polaris_ambiente_dev() já usa no bootstrap.
     */
    private static function redePrivada(string $ip): bool
    {
        return filter_var($ip, FILTER_VALIDATE_IP) !== false
            && filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE) === false;
    }

    /**
     * Verifica se o IP está bloqueado
     */
    public function isIpBlocked(string $ip): bool
    {
        // Desativa rate limiting em ambiente local / 127.0.0.1 / localhost / docker
        $serverAddr = $_SERVER['SERVER_ADDR'] ?? '';
        $remoteAddr = $_SERVER['REMOTE_ADDR'] ?? '';
        $serverName = $_SERVER['SERVER_NAME'] ?? '';
        if (
            in_array($ip, ['127.0.0.1', '::1', 'localhost', ''])
            || in_array($remoteAddr, ['127.0.0.1', '::1', 'localhost'])
            || in_array($serverName, ['localhost', '127.0.0.1'])
            || self::redePrivada($ip) || self::redePrivada($remoteAddr)
            || (defined('POLARIS_DISABLE_RATE_LIMIT') && POLARIS_DISABLE_RATE_LIMIT)
        ) {
            return false;
        }

        if (function_exists('polaris_ip_esta_bloqueado') && polaris_ip_esta_bloqueado()) {
            return true;
        }

        $data = $this->readState();
        if (isset($data['blocked'][$ip])) {
            if (time() < $data['blocked'][$ip]) {
                return true;
            }
        }

        return false;
    }

    /**
     * Registra tentativa com falha e bloqueia se atingir o limite
     */
    public function recordFailedAttempt(string $ip): void
    {
        // Não penaliza tentativas em ambiente local / 127.0.0.1
        $remoteAddr = $_SERVER['REMOTE_ADDR'] ?? '';
        if (
            in_array($ip, ['127.0.0.1', '::1', 'localhost', ''])
            || in_array($remoteAddr, ['127.0.0.1', '::1', 'localhost'])
            || (defined('POLARIS_DISABLE_RATE_LIMIT') && POLARIS_DISABLE_RATE_LIMIT)
        ) {
            return;
        }

        if (function_exists('polaris_detectar_ataque_login')) {
            polaris_detectar_ataque_login();
        }

        $this->mutateState(function (array $data) use ($ip) {
            $now = time();
            $attempts = $data['attempts'][$ip] ?? [];
            
            // Remove tentativas mais velhas que 15 min
            $attempts = array_filter($attempts, fn($ts) => ($now - $ts) < $this->blockDuration);
            $attempts[] = $now;
            $data['attempts'][$ip] = $attempts;

            if (count($attempts) >= $this->maxAttempts) {
                $data['blocked'][$ip] = $now + $this->blockDuration;
            }

            return $data;
        });
    }

    /**
     * Limpa tentativas após login bem-sucedido
     */
    public function resetAttempts(string $ip): void
    {
        $this->mutateState(function (array $data) use ($ip) {
            unset($data['attempts'][$ip], $data['blocked'][$ip]);
            return $data;
        });
    }

    private function readState(): array
    {
        if (function_exists('polaris_json_ler')) {
            return polaris_json_ler($this->storageFile);
        }
        if (!file_exists($this->storageFile)) {
            return ['attempts' => [], 'blocked' => []];
        }
        $content = @file_get_contents($this->storageFile);
        return $content ? (json_decode($content, true) ?: []) : ['attempts' => [], 'blocked' => []];
    }

    private function mutateState(callable $modifier): void
    {
        if (function_exists('polaris_json_transacao')) {
            polaris_json_transacao($this->storageFile, function ($state) use ($modifier) {
                $state = is_array($state) ? $state : ['attempts' => [], 'blocked' => []];
                return [$modifier($state), null];
            });
            return;
        }

        $state = $this->readState();
        $newState = $modifier($state);
        @file_put_contents($this->storageFile, json_encode($newState, JSON_PRETTY_PRINT), LOCK_EX);
    }
}
