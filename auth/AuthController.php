<?php
declare(strict_types=1);

namespace Polaris\Auth;

use Polaris\Security\RateLimiter;

/**
 * AuthController — Polaris Core
 *
 * Ponto de entrada para todas as ações de autenticação.
 * Recebe a chamada do roteador (polaris.php), aplica proteção
 * contra força bruta e delega a lógica ao AuthService.
 *
 * Contrato de resposta de erro:
 *  - HTTP 401 + { ok: false, allowed: false, erro: "..." }
 *    SEMPRE que a autenticação falhar, impedindo o front-end
 *    de aplicar qualquer fallback automático de conta Free.
 */
class AuthController
{
    private AuthService $authService;
    private RateLimiter $rateLimiter;

    public function __construct(?AuthService $authService = null, ?RateLimiter $rateLimiter = null)
    {
        $this->authService = $authService ?? new AuthService();
        $this->rateLimiter = $rateLimiter ?? new RateLimiter();
    }

    /**
     * Ponto de entrada preferido pelo gateway (polaris.php).
     *
     * Retorna o array de resultado sem aplicar headers HTTP,
     * deixando o gateway controlar o envelope de saída e garantir
     * o contrato estrito { ok, allowed, error|token }.
     *
     * @return array{ok: bool, token?: string, user?: array, erro?: string, error?: string}
     */
    public function handleAndReturn(string $action, array $params = []): array
    {
        $ip = $_SERVER['REMOTE_ADDR'] ?? '127.0.0.1';

        // ── Rate-limit / brute-force defense (desativado no localhost) ──
        $isLocalIp = polaris_ambiente_dev();
        if (!$isLocalIp && !defined('POLARIS_DISABLE_RATE_LIMIT') && $this->rateLimiter->isIpBlocked($ip)) {
            return [
                'ok'      => false,
                'allowed' => false,
                'erro'    => 'Acesso temporariamente bloqueado por excesso de tentativas. Aguarde 15 minutos.',
            ];
        }

        switch ($action) {
            case 'login':
            case 'login_por_email':
                return $this->loginResult($params, $ip);

            case 'me':
            case 'verificar_sessao':
                $user = $this->authService->resolveCurrentUser();
                if (!$user) {
                    return ['ok' => false, 'erro' => 'Não autenticado.'];
                }
                return ['ok' => true, 'user' => $user];

            default:
                return [
                    'ok'   => false,
                    'erro' => "Ação de autenticação '{$action}' não encontrada.",
                ];
        }
    }

    /**
     * Versão legada que aplica os headers e termina com exit.
     * Mantida para retrocompatibilidade com chamadores diretos.
     */
    public function handle(string $action, array $params = []): void
    {
        $ip = $_SERVER['REMOTE_ADDR'] ?? '127.0.0.1';

        $isLocalIp = polaris_ambiente_dev();
        if (!$isLocalIp && !defined('POLARIS_DISABLE_RATE_LIMIT') && $this->rateLimiter->isIpBlocked($ip)) {
            polaris_json_response([
                'ok'      => false,
                'allowed' => false,
                'erro'    => 'Acesso temporariamente bloqueado por excesso de tentativas. Aguarde 15 minutos.',
            ], 429);
        }

        switch ($action) {
            case 'login':
            case 'login_por_email':
                $this->handleLogin($params, $ip);
                break;

            case 'me':
            case 'verificar_sessao':
                $this->handleMe();
                break;

            default:
                polaris_json_response([
                    'ok'      => false,
                    'allowed' => false,
                    'erro'    => "Ação de autenticação '{$action}' não encontrada.",
                ], 404);
        }
    }

    // ── PRIVATE: login handler (void, com headers — para handle()) ──

    private function handleLogin(array $params, string $ip): void
    {
        $result = $this->loginResult($params, $ip);

        if (!($result['ok'] ?? false)) {
            polaris_json_response(array_merge(
                ['ok' => false, 'allowed' => false],
                $result
            ), 401);
        }

        polaris_json_response(array_merge(['allowed' => true], $result), 200);
    }

    // ── PRIVATE: login result (array — para handleAndReturn()) ───

    /**
     * Executa a autenticação e retorna um array de resultado puro.
     * Registra tentativas fracassadas no rate-limiter.
     *
     * @return array{ok: bool, token?: string, user?: array, erro?: string}
     */
    private function loginResult(array $params, string $ip): array
    {
        $email = trim((string)($params['email'] ?? ''));
        $senha = trim((string)($params['senha'] ?? ''));

        if ($email === '' || $senha === '') {
            $this->rateLimiter->recordFailedAttempt($ip);
            return ['ok' => false, 'erro' => 'E-mail e senha são obrigatórios.'];
        }

        $result = $this->authService->loginByEmail($email, $senha);

        if (!($result['ok'] ?? false)) {
            $this->rateLimiter->recordFailedAttempt($ip);
            return $result;
        }

        $this->rateLimiter->resetAttempts($ip);
        return $result;
    }

    // ── PRIVATE: session check ────────────────────────────────

    private function handleMe(): void
    {
        $user = $this->authService->resolveCurrentUser();
        if (!$user) {
            polaris_json_response([
                'ok'      => false,
                'allowed' => false,
                'erro'    => 'Não autenticado.',
            ], 401);
        }
        polaris_json_response(['ok' => true, 'allowed' => true, 'user' => $user], 200);
    }
}
