<?php
// api/core/db.php — conexão PDO do Core (mesmo banco serg6465_Polaris de
// conversas/mensagens/task_tracking, ver schema.sql). Duplica polaris_db()
// de propósito: cada entrypoint deste projeto (polaris.php, conectores.php,
// fases.php...) já resolve sua própria conexão sem importar arquivo de
// outro — mantém esse padrão em vez de criar acoplamento novo entre o
// endpoint legado e o Core.
// Devolve o PDO, ou NULL se o banco não estiver alcançável. Não lança.
//
// Antes lançava, e como nenhum chamador capturava, uma indisponibilidade
// do MySQL virava Error fatal — HTTP 500 com CORPO VAZIO — em toda
// requisição que passasse pelo router, inclusive as que nem precisavam de
// banco. O router chama polaris_core_sincronizar_usuario() antes de
// qualquer outra coisa, então bastava o banco piscar para o sistema
// inteiro ficar mudo, sem uma mensagem que ajudasse a entender.
//
// Cada chamador agora decide o que fazer com o null, e a decisão é
// diferente em cada lugar: escrita de registro segue em frente sem
// gravar, leitura devolve vazio, e PERMISSÃO FECHA (ver permissoes.php).
// Indisponibilidade nunca pode virar autorização.
function polaris_core_db() {
    static $pdo = null;
    static $jaTentou = false;
    if ($jaTentou) return $pdo;
    $jaTentou = true;
    try {
        $pdo = new PDO(
            'mysql:host=' . DB_HOST . ';dbname=' . DB_NAME . ';charset=utf8mb4',
            DB_USER,
            DB_PASS,
            [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]
        );
    } catch (Throwable $e) {
        $pdo = null;
        // error_log() de propósito, não um arquivo nosso: este é o
        // primeiro require do router e aqui ainda não há garantia de que
        // as constantes de caminho existam. Constante indefinida em PHP 8
        // é fatal, e trocar um erro por outro seria pior.
        error_log('polaris_core_db: banco indisponível — ' . $e->getMessage());
    }
    return $pdo;
}

function polaris_core_db_disponivel() {
    return polaris_core_db() !== null;
}
