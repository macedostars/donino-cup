<?php
declare(strict_types=1);

namespace Polaris\Auth;

use Polaris\Security\AuditLogger;

/**
 * AuthService — Polaris Central Authentication Service
 *
 * Centraliza o ciclo de vida de identidade:
 *  1. loginByEmail()       → valida credenciais, emite JWT
 *  2. resolveCurrentUser() → resolve o usuário a partir de Bearer/X-Polaris-Token
 *  3. getAllUsers()         → lista consolidada de usuários (POLARIS_USERS + extras)
 *
 * Prioridade de autenticação no loginByEmail:
 *  A. Master Admin (POLARIS_USERS com master_admin:true)  → role 'master_admin'
 *  B. Admin fixo   (POLARIS_USERS com admin:true)         → role 'admin'
 *  C. Admins extras (admins-extra.json)                   → role 'admin' (ou 'master_admin')
 *  D. Pré-cadastros aprovados                             → role 'user_<plano>'
 *
 * Validação de senha:
 *  - password_verify() para senhas armazenadas como bcrypt/argon2 ('senha_hash')
 *  - hash_equals()     para tokens legados usados como senha direta ('token')
 *
 * Em caso de falha, SEMPRE retorna ['ok' => false] — o controller
 * garante HTTP 401 + 'allowed: false' para impedir fallback Free.
 */
class AuthService
{
    private JwtService  $jwtService;
    private AuditLogger $auditLogger;

    public function __construct(?JwtService $jwtService = null, ?AuditLogger $auditLogger = null)
    {
        $this->jwtService  = $jwtService  ?? new JwtService();
        $this->auditLogger = $auditLogger ?? new AuditLogger();
    }

    // ═══════════════════════════════════════════════════════════
    // 1. LOGIN POR E-MAIL + SENHA
    // ═══════════════════════════════════════════════════════════

    /**
     * Autentica o usuário e retorna um JWT com a role correta.
     *
     * @return array{ok: bool, token?: string, user?: array, erro?: string}
     */
    public function loginByEmail(string $email, string $senha): array
    {
        $email = strtolower(trim($email));
        $senha = trim($senha);

        if ($email === '' || $senha === '') {
            return ['ok' => false, 'allowed' => false, 'erro' => 'E-mail e senha são obrigatórios.'];
        }

        // ── 1. Busca no Banco de Dados MySQL (tabela polaris_users) ─
        $dbUser = $this->buscarUsuarioNoBanco($email);
        if ($dbUser !== null) {
            if (!$this->verificarSenha($senha, $dbUser['token'] ?? '', $dbUser)) {
                $this->auditLogger->log('auth-service', 'login_falho_db', "Senha incorreta no banco para {$email}", 'warning');
                return ['ok' => false, 'erro' => 'E-mail ou senha incorretos.'];
            }

            if (($dbUser['status'] ?? 'ativo') !== 'ativo') {
                $this->auditLogger->log(
                    $dbUser['slug'] ?? 'usuario-db',
                    'login_recusado_status',
                    "Acesso inativo/bloqueado no banco para {$email}",
                    'warning'
                );
                return ['ok' => false, 'erro' => 'Seu acesso está inativo ou bloqueado. Contate o administrador.'];
            }

            [$isMaster, $isAdmin, $role] = $this->resolveRoleFlags($dbUser);
            $slug     = $dbUser['slug'] ?? 'usuario';
            $nome     = $dbUser['nome'] ?? 'Usuário Polaris';
            $plano    = $dbUser['plano'] ?? ($isAdmin ? 'premium' : 'free');

            $areas = $dbUser['areas'] ?? null;
            if (is_string($areas)) {
                $areasDec = json_decode($areas, true);
                $areas = is_array($areasDec) ? $areasDec : [$areas];
            }
            if (!is_array($areas)) {
                $areas = $isAdmin ? ['*'] : [];
            }

            // Todo usuário do banco recebe um JWT assinado (identifica só o slug; as permissões
            // são relidas do cadastro a cada requisição). Nunca se gera token previsível nem token master fixo.
            try {
                $classicToken = $this->jwtService->generateToken(['sub' => $slug, 'slug' => $slug]);
            } catch (\Throwable $eTok) {
                return ['ok' => false, 'erro' => 'Sessão indisponível no momento. Tente novamente mais tarde.'];
            }

            $this->auditLogger->log($slug, 'login_sucesso_db', "Usuário autenticado via Banco de Dados: {$email} | role={$role}", 'info');

            return [
                'ok'      => true,
                'allowed' => true,
                'token'   => $classicToken,
                'user'    => $this->aplicarPerfilIdade([
                    'slug'         => $slug,
                    'nome'         => $nome,
                    'email'        => $email,
                    'admin'        => $isAdmin,
                    'master_admin' => $isMaster,
                    'role'         => $role,
                    'plano'        => $plano,
                    'areas'        => $areas,
                ], $dbUser),
            ];
        }

        // ── A/B. Admins fixos em POLARIS_USERS (config.php) ──────
        $polarisUsers = defined('POLARIS_USERS') ? POLARIS_USERS : [];
        foreach ($polarisUsers as $token => $info) {
            $infoEmail = strtolower(trim((string)($info['email'] ?? '')));
            if ($infoEmail === '' || $infoEmail !== $email) {
                continue;
            }

            if (!$this->verificarSenha($senha, (string)$token, $info)) {
                continue;
            }

            [$isMaster, $isAdmin, $role] = $this->resolveRoleFlags($info);
            $slug  = $info['slug'] ?? 'admin';
            $nome  = $info['nome'] ?? 'Administrador';
            $plano = $info['plano'] ?? ($isAdmin ? 'premium' : 'free');
            $areas = $info['areas'] ?? ($isAdmin ? ['*'] : []);

            try {
                $jwt = $this->jwtService->generateToken([
                    'sub'          => $slug,
                    'slug'         => $slug,
                    'nome'         => $nome,
                    'email'        => $email,
                    'admin'        => $isAdmin,
                    'master_admin' => $isMaster,
                    'role'         => $role,
                    'plano'        => $plano,
                    'areas'        => $areas,
                ]);
            } catch (\Throwable $eTok) {
                return ['ok' => false, 'erro' => 'Sessão indisponível no momento. Tente novamente mais tarde.'];
            }

            $this->auditLogger->log($slug, 'login_sucesso_admin', "Admin autenticado: {$email} | role={$role}", 'info');

            return [
                'ok'      => true,
                'allowed' => true,
                'token'   => $jwt,
                'user'    => $this->aplicarPerfilIdade([
                    'slug'         => $slug,
                    'nome'         => $nome,
                    'email'        => $email,
                    'admin'        => $isAdmin,
                    'master_admin' => $isMaster,
                    'role'         => $role,
                    'plano'        => $plano,
                    'areas'        => $areas,
                ], $info),
            ];
        }

        // ── C. Admins extras (admins-extra.json) ──────────────────
        $adminsExtra = $this->lerAdminsExtra();
        foreach ($adminsExtra as $ae) {
            $aeEmail = strtolower(trim((string)($ae['email'] ?? '')));
            if ($aeEmail === '' || $aeEmail !== $email) {
                continue;
            }

            if (($ae['status'] ?? 'ativo') !== 'ativo') {
                continue;
            }

            // A senha é conferida antes de qualquer aviso sobre o cadastro, para não
            // revelar a quem não a conhece que o e-mail pertence a um admin.
            if (!$this->verificarSenha($senha, (string)($ae['token'] ?? ''), $ae)) {
                continue;
            }

            if (!empty($ae['expira_em']) && strtotime((string)$ae['expira_em']) < time()) {
                $this->auditLogger->log($ae['slug'] ?? 'admin-extra', 'login_recusado_expirado', "Token expirado: {$email}", 'warning');
                return ['ok' => false, 'allowed' => false, 'erro' => 'Token expirado. Peça para renovar seu acesso.'];
            }

            [$isMaster, , $role] = $this->resolveRoleFlags($ae, true);
            $slug = $ae['slug'] ?? 'admin-extra';
            $nome = $ae['nome'] ?? 'Administrador';

            $this->auditLogger->log($slug, 'login_sucesso_admin_extra', "Admin extra autenticado: {$email}", 'info');

            return [
                'ok'      => true,
                'allowed' => true,
                'token'   => (string)$ae['token'],
                'user'    => [
                    'slug'         => $slug,
                    'nome'         => $nome,
                    'email'        => $email,
                    'admin'        => true,
                    'master_admin' => $isMaster,
                    'role'         => $role,
                    'plano'        => 'premium',
                    'areas'        => ['*'],
                    'crianca'      => false,
                ],
            ];
        }

        // ── D. Pré-cadastros aprovados ────────────────────────────
        $precadastros = $this->lerPrecadastros();
        foreach ($precadastros as $pc) {
            $pcEmail = strtolower(trim((string)($pc['email'] ?? '')));
            if ($pcEmail === '' || $pcEmail !== $email) {
                continue;
            }

            if (!$this->verificarSenha($senha, (string)($pc['token'] ?? ''), $pc)) {
                continue;
            }

            // Encontrou o e-mail e a senha confere — só agora checa o status
            if (($pc['status'] ?? '') !== 'aprovado') {
                $this->auditLogger->log(
                    $pc['slug'] ?? 'desconhecido',
                    'login_recusado_pendente',
                    "Acesso não aprovado: {$email}",
                    'info'
                );
                return [
                    'ok'      => false,
                    'allowed' => false,
                    'erro'    => 'Seu acesso ainda não foi aprovado. Aguarde até 1 dia útil ou confirme o pagamento.',
                ];
            }

            [$isMaster, $isAdmin, $role] = $this->resolveRoleFlags($pc);
            $slug     = $pc['slug']  ?? 'usuario';
            $nome     = $pc['nome']  ?? 'Usuário Polaris';
            $plano    = $pc['plano'] ?? ($isAdmin ? 'premium' : 'free');
            $areas    = $pc['areas'] ?? ($isAdmin ? ['*'] : []);

            $this->auditLogger->log($slug, 'login_sucesso', "Usuário autenticado: {$email} | role={$role}", 'info');

            return [
                'ok'      => true,
                'allowed' => true,
                'token'   => (string)$pc['token'],
                'user'    => $this->aplicarPerfilIdade([
                    'slug'         => $slug,
                    'nome'         => $nome,
                    'email'        => $email,
                    'admin'        => $isAdmin,
                    'master_admin' => $isMaster,
                    'role'         => $role,
                    'plano'        => $plano,
                    'areas'        => $areas,
                ], $pc),
            ];
        }

        // ── Falha total — e-mail ou senha incorretos ──────────────
        $this->auditLogger->log('auth-service', 'login_falho', "Tentativa falha para: {$email}", 'warning');
        return ['ok' => false, 'erro' => 'E-mail ou senha incorretos.'];
    }

    // ═══════════════════════════════════════════════════════════
    // 2. RESOLVE USUÁRIO ATUAL (Bearer / X-Polaris-Token)
    // ═══════════════════════════════════════════════════════════

    public function resolveCurrentUser(?string $tokenString = null): ?array
    {
        $token = $tokenString ?? $this->jwtService->extractTokenFromHeaders();
        if (!$token) {
            return null;
        }

        // 1. JWT (usuários cadastrados no banco). As claims NÃO decidem permissão: o token só
        // identifica o slug, e admin/master/plano/áreas são relidos do cadastro a cada requisição.
        // Assim, revogar ou rebaixar alguém vale na hora, sem esperar o token expirar.
        if (substr_count($token, '.') === 2) {
            $payload = $this->jwtService->validateToken($token);
            if ($payload) {
                $slug = (string)($payload['slug'] ?? $payload['sub'] ?? '');
                $registro = $slug !== '' ? $this->buscarRegistroPorSlug($slug) : null;
                return $registro !== null ? $this->montarUsuario($registro, $token, true) : null;
            }
        }

        // 2. Token legado (POLARIS_USERS / admins extras / pré-cadastros aprovados)
        $todos = $this->getAllUsers();
        if (isset($todos[$token]) && is_array($todos[$token])) {
            return $this->montarUsuario($todos[$token], $token, false);
        }

        return null;
    }

    private function resolveRoleFlags(array $registro, bool $defaultAdmin = false): array
    {
        $roleRaw  = strtolower(trim((string)($registro['role'] ?? '')));
        $isMaster = !empty($registro['master_admin']) || in_array($roleRaw, ['master', 'master_admin'], true);
        $isAdmin  = $defaultAdmin || !empty($registro['admin']) || $isMaster || in_array($roleRaw, ['super_admin', 'admin'], true);
        $plano    = (string)($registro['plano'] ?? ($isAdmin ? 'premium' : 'free'));
        if ($isMaster) {
            $role = 'master_admin';
        } elseif ($isAdmin) {
            $role = 'admin';
        } else {
            $role = $roleRaw !== '' ? $roleRaw : ('user_' . $plano);
        }
        return [$isMaster, $isAdmin, $role];
    }

    private function aplicarPerfilIdade(array $destino, ?array $origem = null): array
    {
        if (!function_exists('polaris_pi_aplicar_idade')) {
            foreach ([__DIR__ . '/../protecao-infantil.php', __DIR__ . '/../../protecao-infantil.php'] as $_piAuth) {
                if (file_exists($_piAuth)) {
                    require_once $_piAuth;
                    break;
                }
            }
        }
        $base = $origem ?? $destino;
        foreach (['nascimento', 'idade', 'cg_idade_declarada', 'faixa_etaria', 'crianca'] as $campo) {
            if (array_key_exists($campo, $base) && !array_key_exists($campo, $destino)) {
                $destino[$campo] = $base[$campo];
            }
        }
        return function_exists('polaris_pi_aplicar_idade') ? polaris_pi_aplicar_idade($destino) : $destino;
    }

    /**
     * Monta o usuário resolvido a partir do registro ARMAZENADO (nunca de claims do token).
     */
    private function montarUsuario(array $u, string $token, bool $isJwt): array
    {
        [$isMaster, $isAdmin, $role] = $this->resolveRoleFlags($u);
        $plano = (string)($u['plano'] ?? ($isAdmin ? 'premium' : 'free'));

        $areas = $u['areas'] ?? null;
        if (is_string($areas)) {
            $dec = json_decode($areas, true);
            $areas = is_array($dec) ? $dec : [$areas];
        }
        if (!is_array($areas)) {
            $areas = ($isJwt && $isAdmin) ? ['*'] : [];
        }

        $uComIdade = $this->aplicarPerfilIdade($u);

        return [
            'slug'               => $uComIdade['slug']  ?? 'legado',
            'nome'               => $uComIdade['nome']  ?? 'Usuário',
            'email'              => $uComIdade['email'] ?? '',
            'admin'              => $isAdmin,
            'master_admin'       => $isMaster,
            'role'               => $role,
            'plano'              => $plano,
            'areas'              => $areas,
            'token'              => $token,
            'is_jwt'             => $isJwt,
            'nascimento'         => $uComIdade['nascimento'] ?? null,
            'idade'              => $uComIdade['idade'] ?? null,
            'cg_idade_declarada' => $uComIdade['cg_idade_declarada'] ?? null,
            'faixa_etaria'       => $uComIdade['faixa_etaria'] ?? null,
            'crianca'            => !empty($uComIdade['crianca']),
        ];
    }

    /**
     * Busca registro ativo pelo slug: prioriza tabela `polaris_users` no MySQL
     * (falha fechada se inativo/bloqueado lá) e cai em fallback para POLARIS_USERS,
     * admins-extra.json e pre-cadastros.json aprovados quando ausente ou sem banco.
     */
    private function buscarRegistroPorSlug(string $slug): ?array
    {
        if ($slug === '') {
            return null;
        }

        $pdo = $this->getDbConnection();
        if ($pdo !== null) {
            try {
                $stmt = $pdo->prepare('SELECT * FROM `polaris_users` WHERE `slug` = :slug LIMIT 1');
                $stmt->execute([':slug' => $slug]);
                $row = $stmt->fetch();
                if (is_array($row)) {
                    return ($row['status'] ?? 'ativo') === 'ativo' ? $row : null;
                }
            } catch (\Throwable $e) {
                // Banco indisponível na consulta — segue para fallback em arquivo/config.
            }
        }

        $polarisUsers = defined('POLARIS_USERS') ? POLARIS_USERS : [];
        foreach ($polarisUsers as $info) {
            if (is_array($info) && ($info['slug'] ?? '') === $slug) {
                return $info + ['slug' => $slug];
            }
        }

        foreach ($this->lerAdminsExtra() as $ae) {
            if (
                is_array($ae)
                && ($ae['slug'] ?? '') === $slug
                && ($ae['status'] ?? 'ativo') === 'ativo'
                && (empty($ae['expira_em']) || strtotime((string)$ae['expira_em']) >= time())
            ) {
                return $ae + ['admin' => true, 'plano' => 'premium', 'areas' => ['*']];
            }
        }

        foreach ($this->lerPrecadastros() as $pc) {
            if (is_array($pc) && ($pc['slug'] ?? '') === $slug && ($pc['status'] ?? '') === 'aprovado') {
                return $pc;
            }
        }

        return null;
    }

    // ═══════════════════════════════════════════════════════════
    // 3. TODOS OS USUÁRIOS (compatibilidade retroativa)
    // ═══════════════════════════════════════════════════════════

    public function getAllUsers(): array
    {
        if (function_exists('polaris_todos_usuarios')) {
            return polaris_todos_usuarios();
        }

        $lista = defined('POLARIS_USERS') ? POLARIS_USERS : [];

        // Pré-cadastros aprovados
        foreach ($this->lerPrecadastros() as $pc) {
            if (($pc['status'] ?? '') === 'aprovado' && !empty($pc['token'])) {
                $item = [
                    'slug'  => $pc['slug']  ?? '',
                    'nome'  => $pc['nome']  ?? '',
                    'email' => $pc['email'] ?? '',
                    'admin' => false,
                    'plano' => $pc['plano'] ?? 'free',
                    'areas' => $pc['areas'] ?? [],
                ];
                foreach (['nascimento', 'idade', 'cg_idade_declarada', 'faixa_etaria', 'crianca'] as $_ci) {
                    if (isset($pc[$_ci])) { $item[$_ci] = $pc[$_ci]; }
                }
                if (function_exists('polaris_pi_aplicar_idade')) {
                    $item = polaris_pi_aplicar_idade($item);
                }
                $lista[$pc['token']] = $item;
            }
        }

        // Admins extras
        foreach ($this->lerAdminsExtra() as $ae) {
            if (($ae['status'] ?? 'ativo') === 'ativo' && !empty($ae['token'])
                && (empty($ae['expira_em']) || strtotime((string)$ae['expira_em']) >= time())) {
                $lista[$ae['token']] = [
                    'slug'         => $ae['slug']         ?? '',
                    'nome'         => $ae['nome']         ?? '',
                    'email'        => $ae['email']        ?? '',
                    'admin'        => true,
                    'master_admin' => !empty($ae['master_admin']),
                    'plano'        => 'premium',
                    'areas'        => ['*'],
                ];
            }
        }

        return $lista;
    }

    // ═══════════════════════════════════════════════════════════
    // HELPERS PRIVADOS
    // ═══════════════════════════════════════════════════════════

    /**
     * Verifica se $senhaDigitada é válida para o registro $registro.
     *
     * Estratégia em cascata (mais segura → menos segura):
     *  1. bcrypt/argon2 via password_verify() (campo 'senha_hash')
     *  2. hash_equals() contra o token legado (campo 'token')
     */
    private function verificarSenha(string $senhaDigitada, string $tokenLegado, array $registro): bool
    {
        // 1. Hash moderno (bcrypt / argon2)
        if (!empty($registro['senha_hash'])) {
            return password_verify($senhaDigitada, (string)$registro['senha_hash']);
        }

        // 2. Token legado usado como senha direta
        if ($tokenLegado !== '') {
            return hash_equals($tokenLegado, $senhaDigitada);
        }

        return false;
    }

    private function lerPrecadastros(): array
    {
        if (function_exists('polaris_ler_precadastros')) {
            $dados = polaris_ler_precadastros();
            return is_array($dados) ? $dados : [];
        }
        if (defined('POLARIS_SECRETS_DIR')) {
            return $this->lerJsonFile(POLARIS_SECRETS_DIR . '/pre-cadastros.json');
        }
        return [];
    }

    private function lerAdminsExtra(): array
    {
        if (function_exists('polaris_ler_admins_extra')) {
            $dados = polaris_ler_admins_extra();
            return is_array($dados) ? $dados : [];
        }
        if (defined('POLARIS_SECRETS_DIR')) {
            return $this->lerJsonFile(POLARIS_SECRETS_DIR . '/admins-extra.json');
        }
        return [];
    }

    private function lerJsonFile(string $path): array
    {
        if (function_exists('polaris_json_ler')) {
            $dados = polaris_json_ler($path);
            return is_array($dados) ? $dados : [];
        }
        if (!file_exists($path)) {
            return [];
        }
        $conteudo = @file_get_contents($path);
        if (!$conteudo) {
            return [];
        }
        $dados = json_decode($conteudo, true);
        return is_array($dados) ? $dados : [];
    }

    /**
     * Obtém conexão PDO com o banco MySQL usando credenciais do .env ou constantes.
     */
    public function getDbConnection(): ?\PDO
    {
        // Usa a conexão central do bootstrap (somente credenciais configuradas, sem alternativas embutidas).
        return function_exists('polaris_get_db') ? polaris_get_db() : null;
    }

    /**
     * Busca registro de usuário na tabela polaris_users do MySQL.
     */
    private function buscarUsuarioNoBanco(string $email): ?array
    {
        $pdo = $this->getDbConnection();
        if ($pdo === null) {
            return null;
        }

        try {
            $stmt = $pdo->prepare('SELECT * FROM `polaris_users` WHERE LOWER(TRIM(`email`)) = :email LIMIT 1');
            $stmt->execute([':email' => strtolower(trim($email))]);
            $row = $stmt->fetch();
            return is_array($row) ? $row : null;
        } catch (\Throwable $e) {
            return null;
        }
    }
}
