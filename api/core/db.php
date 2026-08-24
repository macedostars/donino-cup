<?php
// api/core/db.php — conexão PDO do Core (mesmo banco serg6465_Polaris de
// conversas/mensagens/task_tracking, ver schema.sql). Duplica polaris_db()
// de propósito: cada entrypoint deste projeto (polaris.php, conectores.php,
// fases.php...) já resolve sua própria conexão sem importar arquivo de
// outro — mantém esse padrão em vez de criar acoplamento novo entre o
// endpoint legado e o Core.
function polaris_core_db() {
    static $pdo = null;
    if ($pdo === null) {
        $pdo = new PDO(
            'mysql:host=' . DB_HOST . ';dbname=' . DB_NAME . ';charset=utf8mb4',
            DB_USER,
            DB_PASS,
            [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]
        );
    }
    return $pdo;
}
