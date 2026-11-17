<?php
declare(strict_types=1);

namespace Polaris\Security;

/**
 * Polaris RBAC (Role-Based Access Control) Engine
 * 
 * Gerencia permissões granulares no ecossistema Polaris com foco específico na
 * governança de exibição do POLARIS GLOBAL MAP (câmeras isométricas, visualização
 * de satélite e rastreamento de localização ao vivo).
 */
class RbacService
{
    /**
     * Mapeamento de Papéis para Permissões Padrão
     */
    private const ROLE_PERMISSIONS = [
        'master_admin' => ['*'],
        'master'       => ['*'],
        'admin'        => ['*'],
        'super_admin'  => ['*'],
        'socio' => [
            'map.view_global',
            'map.view_cameras',
            'map.view_locations',
            'map.update_location',
            'play.stream',
            'play.upload',
            'calls.access',
            'mart.affiliate_access',
            'bank.wallet',
            'osiris.intelligence'
        ],
        'user_premium' => [
            'map.view_global',
            'map.view_cameras',
            'map.update_location',
            'play.stream',
            'calls.access',
            'mart.affiliate_access',
            'bank.wallet',
            'osiris.intelligence'
        ],
        'user_plus' => [
            'map.view_global',
            'map.update_location',
            'play.stream',
            'calls.access',
            'mart.affiliate_access',
            'bank.wallet',
        ],
        'user_pro' => [
            'map.update_location',
            'play.stream',
            'mart.affiliate_access',
            'bank.wallet',
        ],
        'user_free' => [
            'map.update_location',
            'mart.affiliate_access',
            'bank.wallet',
        ],
        'guest' => [
            'mart.affiliate_access',
        ],
    ];

    /**
     * Verifica se o usuário possui a permissão requerida
     */
    public function hasPermission(array $user, string $permission): bool
    {
        // Trava etária (< 18 anos): contas infantis não recebem permissões no RBAC.
        if (!empty($user['crianca'])) {
            return false;
        }

        // Administradores globais têm passe livre absoluto
        if (!empty($user['master_admin']) || !empty($user['admin'])) {
            return true;
        }

        $role = $user['role'] ?? ('user_' . ($user['plano'] ?? 'free'));
        $permissions = self::ROLE_PERMISSIONS[$role] ?? self::ROLE_PERMISSIONS['guest'];

        if (in_array('*', $permissions, true)) {
            return true;
        }

        // Permissão direta pelo papel
        if (in_array($permission, $permissions, true)) {
            return true;
        }

        // Checagem de áreas adicionais liberadas individualmente no cadastro do usuário
        $areas = $user['areas'] ?? [];
        if (is_array($areas)) {
            if (in_array('*', $areas, true)) {
                return true;
            }
            // Mapeia áreas para permissões correspondentes
            if ($permission === 'map.view_global' && (in_array('mapa', $areas, true) || in_array('live-location', $areas, true))) {
                return true;
            }
            if ($permission === 'map.view_locations' && in_array('live-location', $areas, true)) {
                return true;
            }
            if ($permission === 'calls.access' && in_array('chamadas', $areas, true)) {
                return true;
            }
            if ($permission === 'play.stream' && in_array('play', $areas, true)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Valida acesso administrativo (admin ou master_admin, nunca menor de 18 anos)
     */
    public function requireAdmin(array $user, string $errorMessage = 'Acesso restrito a administradores.'): void
    {
        if (!empty($user['crianca']) || (empty($user['admin']) && empty($user['master_admin']))) {
            polaris_json_response([
                'ok' => false,
                'error' => $errorMessage,
                'required_role' => 'admin'
            ], 403);
        }
    }

    /**
     * Valida permissão estrita ou interrompe a execução com HTTP 403
     */
    public function enforce(array $user, string $permission, string $errorMessage = 'Acesso negado: permissão insuficiente.'): void
    {
        if (!$this->hasPermission($user, $permission)) {
            polaris_json_response([
                'ok' => false,
                'error' => $errorMessage,
                'required_permission' => $permission
            ], 403);
        }
    }

    /**
     * Valida acesso de exibição ao POLARIS GLOBAL MAP
     * 
     * Retorna se o usuário pode visualizar o mapa e qual camada de detalhe:
     * - 'full': mapa completo com câmeras e localizações de outros membros (Admin/Sócio)
     * - 'restricted': mapa público/satélite com apenas sua própria localização
     * - 'none': sem acesso ao mapa global
     */
    public function getGlobalMapAccessLevel(array $user): string
    {
        if (!empty($user['crianca'])) {
            return 'none';
        }
        if (!empty($user['master_admin']) || !empty($user['admin']) || $this->hasPermission($user, 'map.view_locations')) {
            return 'full';
        }
        if ($this->hasPermission($user, 'map.view_global')) {
            return 'restricted';
        }
        return 'none';
    }
}
