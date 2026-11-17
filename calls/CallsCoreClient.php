<?php
declare(strict_types=1);

namespace Polaris\Calls;

use Polaris\Auth\AuthService;
use Polaris\Security\RbacService;
use Polaris\Security\AuditLogger;

/**
 * Cliente Core para Validação das Chamadas NestJS
 * 
 * Fornece a ponte ultraleve de validação de acesso 'chamada_verificar_acesso'
 * para o ecossistema satélite NestJS (Socket.IO + WebRTC).
 */
class CallsCoreClient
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
     * Valida o token e permissão para o microsserviço NestJS (chamada_verificar_acesso)
     */
    public function verifyCallAccess(?string $tokenString = null): array
    {
        $user = $this->authService->resolveCurrentUser($tokenString);

        if (!$user) {
            return [
                'ok' => false,
                'erro' => 'Token de sessão inválido ou expirado.',
                'status_code' => 401
            ];
        }

        if (!empty($user['crianca'])) {
            $this->logger->log($user['slug'], 'chamada_acesso_negado', 'Conta infantil bloqueada para Chamadas');
            return [
                'ok' => false,
                'erro' => 'Chamadas não estão disponíveis para contas infantis.',
                'status_code' => 403
            ];
        }

        // Checa se o usuário é admin ou tem permissão calls.access / área chamadas
        $hasPermission = !empty($user['admin']) || $this->rbacService->hasPermission($user, 'calls.access');

        if (!$hasPermission) {
            $this->logger->log($user['slug'], 'chamada_acesso_negado', 'Sem permissão para a área de chamadas');
            return [
                'ok' => false,
                'erro' => 'Você não tem permissão para usar o recurso de Chamadas.',
                'status_code' => 403
            ];
        }

        return [
            'ok' => true,
            'slug' => $user['slug'],
            'nome' => $user['nome'] ?? $user['slug'],
            'admin' => !empty($user['admin']),
            'bloqueados' => self::blockedSlugsFor((string)$user['slug']),
            'status_code' => 200
        ];
    }

    /**
     * @return string[]
     */
    public static function blockedSlugsFor(string $slug): array
    {
        if ($slug === '' || !function_exists('polaris_get_db')) {
            return [];
        }
        try {
            $pdo = polaris_get_db();
            if (!$pdo) {
                return [];
            }
            $st = $pdo->prepare(
                "SELECT CASE WHEN bloqueador_slug = :s THEN bloqueado_slug ELSE bloqueador_slug END AS outro
                 FROM bloqueios WHERE bloqueador_slug = :s OR bloqueado_slug = :s"
            );
            $st->execute(['s' => $slug]);
            return array_values(array_unique(array_filter(array_map('strval', $st->fetchAll(\PDO::FETCH_COLUMN) ?: []))));
        } catch (\Throwable $e) {
            return [];
        }
    }
}
