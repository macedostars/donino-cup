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

    private function isProductionEnv(): bool
    {
        $envConst = defined('POLARIS_ENV') ? strtolower(trim((string) POLARIS_ENV)) : '';
        $envVar   = strtolower(trim((string) (getenv('POLARIS_ENV') ?: ($_ENV['POLARIS_ENV'] ?? ''))));
        if ($envConst === 'production' || $envVar === 'production') {
            return true;
        }
        $env = $envConst !== '' ? $envConst : ($envVar !== '' ? $envVar : 'production');
        return $env !== 'development';
    }

    /**
     * Em produção (ou detrás de proxy reverso/Docker com IP privado), nunca isenta
     * por REMOTE_ADDR nem por SERVER_NAME === 'localhost'. Bypass só vale com
     * POLARIS_DISABLE_RATE_LIMIT ou em POLARIS_ENV=development vindo de loopback local.
     */
    private function isRateLimitBypassed(string $ip): bool
    {
        if (defined('POLARIS_DISABLE_RATE_LIMIT') && POLARIS_DISABLE_RATE_LIMIT) {
            return true;
        }
        if ($this->isProductionEnv()) {
            return false;
        }
        $remoteAddr = (string) ($_SERVER['REMOTE_ADDR'] ?? '');
        $loopback = ['127.0.0.1', '::1', 'localhost'];
        $ipLoopback = in_array($ip, $loopback, true);
        $remoteLoopback = PHP_SAPI === 'cli' || in_array($remoteAddr, $loopback, true);
        return $ipLoopback && $remoteLoopback;
    }

    private function normalizeIp(string $ip): string
    {
        $clean = trim($ip);
        return $clean !== '' ? $clean : 'unknown';
    }

    /**
     * Verifica se o IP está bloqueado
     */
    public function isIpBlocked(string $ip): bool
    {
        if ($this->isRateLimitBypassed($ip)) {
            return false;
        }

        if (function_exists('polaris_ip_esta_bloqueado') && polaris_ip_esta_bloqueado()) {
            return true;
        }

        $ip = $this->normalizeIp($ip);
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
        if ($this->isRateLimitBypassed($ip)) {
            return;
        }

        if (function_exists('polaris_detectar_ataque_login')) {
            polaris_detectar_ataque_login();
        }

        $ip = $this->normalizeIp($ip);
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
        $ip = $this->normalizeIp($ip);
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
