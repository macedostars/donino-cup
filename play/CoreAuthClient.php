<?php
declare(strict_types=1);

namespace Polaris\Play;

use Polaris\Auth\AuthService;
use Polaris\Security\RbacService;
use Polaris\Security\AuditLogger;

/**
 * Cliente de Autenticação do Polaris Play
 * 
 * Valida o acesso do usuário à plataforma de streaming via 'play_verificar_acesso'.
 */
class CoreAuthClient
{
    private AuthService $authService;
    private RbacService $rbacService;
    private AuditLogger $logger;

    public function __construct(
        ?AuthService $authService = null,
        ?RbacService $rbacService = null,
        ?AuditLogger $logger = null
    ) {
        $this->authService = $authService ?? new AuthService();
        $this->rbacService = $rbacService ?? new RbacService();
        $this->logger = $logger ?? new AuditLogger();
    }

    /**
     * Valida o acesso do usuário para reprodução de vídeo no Play
     */
    public function verifyPlayAccess(?string $tokenString = null): array
    {
        $user = $this->authService->resolveCurrentUser($tokenString);

        if (!$user) {
            return [
                'ok' => false,
                'erro' => 'Sessão inválida ou expirada. Faça login novamente.',
                'status_code' => 401
            ];
        }

        // Permissão de streaming via RBAC
        if (!$this->rbacService->hasPermission($user, 'play.stream')) {
            $this->logger->log($user['slug'], 'play_acesso_recusado', 'Plano não permite streaming HLS', 'warning');
            return [
                'ok' => false,
                'erro' => 'Seu plano atual não inclui acesso aos vídeos do Polaris Play. Faça um upgrade para continuar.',
                'status_code' => 403
            ];
        }

        return [
            'ok' => true,
            'slug' => $user['slug'],
            'email' => $user['email'] ?? 'contatostarspolaris@gmail.com',
            'nome' => $user['nome'],
            'plano' => $user['plano'],
            'status_code' => 200
        ];
    }
}
