<?php
// api/core/identidade.php — resolve token -> identidade, lendo a MESMA
// fonte de verdade que polaris.php já usa (POLARIS_USERS em config.php,
// admins-extra.json, pre-cadastros.json). Isso NÃO é uma segunda
// autoridade de login nem substitui a checagem de token de cada módulo —
// é leitura, só pra alimentar permissão/auditoria/seletor aqui no Core.
// Cada módulo real que o router encaminha a chamada continua validando o
// próprio token de novo, defesa em profundidade igual ao resto do
// projeto (nenhum módulo confia cegamente no que o router decidiu).

// polaris.php roda em produção dentro de uma pasta 'api/' (ver o
// cabeçalho do próprio arquivo: "__DIR__ aqui = .../starspolaris.com/api",
// 2 níveis acima até a pasta que contém 'polaris-secrets/'). Este arquivo
// vive um nível mais fundo (api/core/), então 3 níveis acima é a
// hipótese principal — confirmada certa pelo dono do cPanel pro deploy
// na raiz. Um deploy em pasta separada (ex.: starspolaris.com/3.0/) soma
// mais 1 nível a essa mesma conta (4 acima), testado logo em seguida.
// Os 2 últimos candidatos (2 e 1 acima) são só rede de segurança pra
// layouts ainda não confirmados — nunca vieram a acontecer até agora.
function polaris_core_secrets_dir() {
    static $dir = null;
    if ($dir !== null) return $dir;
    foreach (['/../../../polaris-secrets', '/../../../../polaris-secrets', '/../../polaris-secrets', '/../polaris-secrets'] as $candidato) {
        $caminho = __DIR__ . $candidato;
        if (is_dir($caminho)) { $dir = $caminho; return $dir; }
    }
    $dir = false;
    return $dir;
}

foreach ([__DIR__ . '/../estado.php', __DIR__ . '/../../estado.php'] as $candEstado) {
    if (file_exists($candEstado)) {
        require_once $candEstado;
        break;
    }
}

function polaris_core_config_carregado() {
    static $ok = null;
    if ($ok !== null) return $ok;
    $dir = polaris_core_secrets_dir();
    if ($dir === false || !file_exists($dir . '/config.php')) { $ok = false; return $ok; }
    require_once($dir . '/config.php');
    if (!defined('POLARIS_SECRETS_DIR')) define('POLARIS_SECRETS_DIR', $dir);
    $ok = true;
    return $ok;
}

function polaris_core_carregar_auth_service() {
    if (class_exists('\\Polaris\\Auth\\AuthService')) return true;
    foreach ([__DIR__ . '/../bootstrap.php', __DIR__ . '/../../bootstrap.php'] as $boot) {
        if (file_exists($boot)) {
            require_once $boot;
            if (class_exists('\\Polaris\\Auth\\AuthService')) return true;
        }
    }
    return false;
}

function polaris_core_ler_admins_extra() {
    $dir = polaris_core_secrets_dir();
    if ($dir === false) return [];
    return polaris_json_ler($dir . '/admins-extra.json');
}

function polaris_core_ler_precadastros() {
    $dir = polaris_core_secrets_dir();
    if ($dir === false) return [];
    return polaris_json_ler($dir . '/pre-cadastros.json');
}

// Devolve ['slug','nome','admin','master_admin','origem'] ou null se o
// token não bater com nada — mesma ordem de prioridade de polaris.php:
// POLARIS_USERS (sócios) > admin extra > pré-cadastro aprovado.
function polaris_core_resolver_usuario($sentToken) {
    if ($sentToken === '' || !polaris_core_config_carregado() || !defined('POLARIS_USERS')) return null;

    foreach (POLARIS_USERS as $tok => $info) {
        if (hash_equals((string)$tok, (string)$sentToken)) {
            return [
                'slug' => $info['slug'] ?? $tok,
                'nome' => $info['nome'] ?? ($info['slug'] ?? $tok),
                'admin' => !empty($info['admin']) || !empty($info['master_admin']),
                'master_admin' => !empty($info['master_admin']),
                'origem' => 'polaris_users',
            ];
        }
    }

    foreach (polaris_core_ler_admins_extra() as $ae) {
        if (($ae['status'] ?? 'ativo') === 'ativo' && hash_equals((string)$ae['token'], (string)$sentToken)) {
            if (!empty($ae['expira_em']) && strtotime($ae['expira_em']) < time()) return null;
            return [
                'slug' => $ae['slug'],
                'nome' => $ae['nome'],
                'admin' => true,
                'master_admin' => !empty($ae['master_admin']),
                'origem' => 'admin_extra',
            ];
        }
    }

    foreach (polaris_core_ler_precadastros() as $pc) {
        if (($pc['status'] ?? '') === 'aprovado' && hash_equals((string)$pc['token'], (string)$sentToken)) {
            $ehCriancaPc = !empty($pc['crianca']);
            if (!$ehCriancaPc && !empty($pc['nascimento']) && is_string($pc['nascimento'])) {
                $dNasc = DateTimeImmutable::createFromFormat('!Y-m-d', trim($pc['nascimento']), new DateTimeZone('America/Sao_Paulo'));
                if ($dNasc) {
                    $hoje = new DateTimeImmutable('today', new DateTimeZone('America/Sao_Paulo'));
                    if ((int)$dNasc->diff($hoje)->y < 18) $ehCriancaPc = true;
                }
            }
            return [
                'slug' => $pc['slug'],
                'nome' => $pc['nome'],
                'admin' => false,
                'master_admin' => false,
                'crianca' => $ehCriancaPc,
                'origem' => 'pre_cadastro',
            ];
        }
    }

    if (substr_count((string)$sentToken, '.') === 2 && polaris_core_carregar_auth_service()) {
        try {
            $uJwt = (new \Polaris\Auth\AuthService())->resolveCurrentUser((string)$sentToken);
        } catch (\Throwable $eJwt) {
            $uJwt = null;
        }
        if (is_array($uJwt) && !empty($uJwt['is_jwt'])) {
            return [
                'slug' => (string)$uJwt['slug'],
                'nome' => (string)($uJwt['nome'] ?? $uJwt['slug']),
                'admin' => !empty($uJwt['admin']),
                'master_admin' => !empty($uJwt['master_admin']),
                'crianca' => !empty($uJwt['crianca']),
                'origem' => 'polaris_users',
            ];
        }
    }

    return null;
}

// Acha o usuário unificado por slug (sem token) — usado quando o admin
// atribui permissão a alguém que ainda não passou pelo router nenhuma vez.
function polaris_core_resolver_usuario_por_slug($slugAlvo) {
    if (!polaris_core_config_carregado() || !defined('POLARIS_USERS')) return null;

    foreach (POLARIS_USERS as $info) {
        if (($info['slug'] ?? null) === $slugAlvo) {
            return [
                'slug' => $slugAlvo,
                'nome' => $info['nome'] ?? $slugAlvo,
                'admin' => !empty($info['admin']) || !empty($info['master_admin']),
                'master_admin' => !empty($info['master_admin']),
                'origem' => 'polaris_users',
            ];
        }
    }
    foreach (polaris_core_ler_admins_extra() as $ae) {
        if (($ae['slug'] ?? null) === $slugAlvo && ($ae['status'] ?? 'ativo') === 'ativo') {
            return [
                'slug' => $slugAlvo,
                'nome' => $ae['nome'],
                'admin' => true,
                'master_admin' => !empty($ae['master_admin']),
                'origem' => 'admin_extra',
            ];
        }
    }
    foreach (polaris_core_ler_precadastros() as $pc) {
        if (($pc['slug'] ?? null) === $slugAlvo && ($pc['status'] ?? '') === 'aprovado') {
            return ['slug' => $slugAlvo, 'nome' => $pc['nome'], 'admin' => false, 'master_admin' => false, 'origem' => 'pre_cadastro'];
        }
    }
    return null;
}

// Upsert em 'usuarios' (tabela espelho — NUNCA guarda token, só identidade
// e papel). Isolamento por usuario_slug preservado: cada linha é uma
// pessoa, igual às tabelas legadas (conversas/mensagens/task_tracking).
// Devolve o id da pessoa no banco, ou NULL se o banco estiver fora. É
// escrituração: sem banco, a requisição segue — quem decide o que fazer
// com o null é o router.
function polaris_core_sincronizar_usuario($infoUsuario) {
    $pdo = polaris_core_db();
    if ($pdo === null) return null;
    $pdo->prepare(
        "INSERT INTO usuarios (usuario_slug, nome, admin, master_admin, origem, ultimo_acesso_em)
         VALUES (:slug, :nome, :admin, :master, :origem, NOW())
         ON DUPLICATE KEY UPDATE nome = VALUES(nome), admin = VALUES(admin),
             master_admin = VALUES(master_admin), origem = VALUES(origem), ultimo_acesso_em = NOW()"
    )->execute([
        'slug' => $infoUsuario['slug'],
        'nome' => $infoUsuario['nome'],
        'admin' => $infoUsuario['admin'] ? 1 : 0,
        'master' => $infoUsuario['master_admin'] ? 1 : 0,
        'origem' => $infoUsuario['origem'],
    ]);
    $stmt = $pdo->prepare('SELECT id FROM usuarios WHERE usuario_slug = :slug');
    $stmt->execute(['slug' => $infoUsuario['slug']]);
    return (int)$stmt->fetchColumn();
}
