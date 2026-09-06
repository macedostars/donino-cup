<?php
// api/core/permissoes.php — nível de acesso por (usuario, módulo). Não
// reduz nada que já funciona hoje: admin/master continuam com acesso
// total em todo módulo (é o que eles já têm dentro de polaris.php via
// $ACOES_NIVEL_MINIMO), independente de linha em 'permissoes' — essa
// tabela é o novo controle GRANULAR para usuário comum, módulo a módulo,
// não uma segunda porta que possa ficar mais restritiva pro admin.

const POLARIS_CORE_NIVEIS = ['nenhum', 'leitura', 'execucao', 'admin'];

// Nível efetivo de $usuarioId no módulo $moduloSlug. $isAdmin já resolvido
// pelo caller (polaris_core_resolver_usuario) — evita repetir a mesma
// query de identidade aqui dentro.
function polaris_core_nivel_efetivo($usuarioId, $moduloSlug, $isAdmin) {
    if ($isAdmin) return 'admin';

    // Admin resolve acima sem tocar no banco. Daqui pra baixo precisa, e
    // se o banco estiver fora a resposta é 'nenhum' — FECHA. Cair no
    // padrão do módulo seria devolver acesso a quem um admin talvez tenha
    // revogado de propósito: banco fora não pode virar permissão a mais.
    $pdo = polaris_core_db();
    if ($pdo === null) return 'nenhum';
    $stmt = $pdo->prepare('SELECT nivel FROM permissoes WHERE usuario_id = :uid AND modulo_slug = :mod');
    $stmt->execute(['uid' => $usuarioId, 'mod' => $moduloSlug]);
    $nivel = $stmt->fetchColumn();
    if ($nivel !== false) return $nivel;

    // Sem linha registrada: cai no padrão do módulo. 'ai' já é usado por
    // todo mundo hoje (execucao), os módulos novos ainda não têm ninguém
    // usando (nenhum) até o admin atribuir de propósito.
    return POLARIS_CORE_MODULOS[$moduloSlug]['nivel_padrao_sem_registro'] ?? 'nenhum';
}

// Admin atribui nível pra alguém num módulo. Cria a linha em 'usuarios'
// na hora se a pessoa ainda não tiver passado pelo router nenhuma vez
// (não deveria ficar bloqueado esperando login antigo).
function polaris_core_definir_permissao($slugAlvo, $moduloSlug, $nivel, $definidoPor) {
    if (!polaris_core_modulo_existe($moduloSlug)) return ['ok' => false, 'erro' => 'Módulo desconhecido.'];
    if (!in_array($nivel, POLARIS_CORE_NIVEIS, true)) return ['ok' => false, 'erro' => 'Nível inválido.'];

    $infoAlvo = polaris_core_resolver_usuario_por_slug($slugAlvo);
    if ($infoAlvo === null) return ['ok' => false, 'erro' => 'Usuário não encontrado.'];
    $usuarioId = polaris_core_sincronizar_usuario($infoAlvo);
    if ($usuarioId === null) return ['ok' => false, 'erro' => 'Banco de dados indisponível — permissão não alterada.'];

    polaris_core_db()->prepare(
        'INSERT INTO permissoes (usuario_id, modulo_slug, nivel, definido_por)
         VALUES (:uid, :mod, :nivel, :por)
         ON DUPLICATE KEY UPDATE nivel = VALUES(nivel), definido_por = VALUES(definido_por)'
    )->execute(['uid' => $usuarioId, 'mod' => $moduloSlug, 'nivel' => $nivel, 'por' => $definidoPor]);

    return ['ok' => true, 'usuario_slug' => $slugAlvo, 'modulo' => $moduloSlug, 'nivel' => $nivel];
}

function polaris_core_listar_permissoes($slugFiltro = null) {
    $pdo = polaris_core_db();
    if ($pdo === null) return [];
    $sql = 'SELECT u.usuario_slug, u.nome, p.modulo_slug, p.nivel, p.definido_por, p.atualizado_em
            FROM permissoes p JOIN usuarios u ON u.id = p.usuario_id';
    $params = [];
    if ($slugFiltro !== null) {
        $sql .= ' WHERE u.usuario_slug = :slug';
        $params['slug'] = $slugFiltro;
    }
    $sql .= ' ORDER BY u.usuario_slug, p.modulo_slug';
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    return $stmt->fetchAll();
}
