<?php
// api/core/auditoria.php — log_auditoria_core: todo request que passa
// pelo router.php fica registrado (quem, módulo, ação, se exigiu
// confirmação, resultado). Separado de propósito do AUDITORIA_FILE
// (arquivo .json) que polaris.php já mantém — este é o log do próprio
// Core (roteamento/permissão), não duplica nem substitui o log de ações
// administrativas internas do endpoint legado.
function polaris_core_registrar_auditoria($usuarioSlug, $moduloSlug, $acao, $nivelPermissao, $exigiuConfirmacao, $confirmado, $status) {
    polaris_core_db()->prepare(
        'INSERT INTO log_auditoria_core
            (usuario_slug, modulo_slug, acao, nivel_permissao, confirmacao_exigida, confirmado, status, ip)
         VALUES (:slug, :modulo, :acao, :nivel, :exigiu, :confirmado, :status, :ip)'
    )->execute([
        'slug' => $usuarioSlug,
        'modulo' => $moduloSlug,
        'acao' => $acao !== '' ? $acao : '(sem acao)',
        'nivel' => $nivelPermissao,
        'exigiu' => $exigiuConfirmacao ? 1 : 0,
        'confirmado' => $confirmado ? 1 : 0,
        'status' => $status,
        'ip' => $_SERVER['REMOTE_ADDR'] ?? 'desconhecido',
    ]);
}

function polaris_core_listar_auditoria($limite = 100, $slugFiltro = null, $moduloFiltro = null) {
    $pdo = polaris_core_db();
    $sql = 'SELECT * FROM log_auditoria_core WHERE 1=1';
    $params = [];
    if ($slugFiltro !== null) { $sql .= ' AND usuario_slug = :slug'; $params['slug'] = $slugFiltro; }
    if ($moduloFiltro !== null) { $sql .= ' AND modulo_slug = :modulo'; $params['modulo'] = $moduloFiltro; }
    $sql .= ' ORDER BY id DESC LIMIT ' . max(1, min(500, (int)$limite));
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    return $stmt->fetchAll();
}
