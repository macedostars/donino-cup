<?php
declare(strict_types=1);

// ============================================================
// ARQUIVO TEMPORÁRIO DE VALIDAÇÃO — GOVERNED EXECUTOR
// ============================================================
// Isto NÃO é parte do runtime do Governed Executor nem do Polaris.
// É só uma casca fina que abre verify_kill_switch.php pelo navegador,
// porque o hosting não tem SSH pra rodar "php verify_kill_switch.php"
// direto.
//
// ATENÇÃO: este script PRECISA do banco (GE_DB_*) já configurado e das
// 8 migrations SQL já aplicadas — se rodar antes disso, o erro real
// (não escondido) vai aparecer na tela.
//
// DELETE ESTE ARQUIVO DO SERVIDOR ASSIM QUE CONFIRMAR O RESULTADO.
// Ele fica dentro da pasta pública (public_html) só o tempo necessário
// pra rodar esta validação uma vez — não deixe publicado depois.
// ============================================================

$TOKEN_ESPERADO = 'aea4afaf62593e5c97e51c63e32c38eb300f82bc3ecef7d5';

if (!hash_equals($TOKEN_ESPERADO, $_GET['token'] ?? '')) {
    http_response_code(403);
    header('Content-Type: text/plain; charset=utf-8');
    echo "Acesso negado.";
    exit;
}

header('Content-Type: text/plain; charset=utf-8');
echo "=== verify_kill_switch.php — saida real abaixo ===\n\n";

try {
    // governed-executor/ fica FORA da pasta publica, um nivel acima
    // deste arquivo (que esta em public_html/). Ajuste o numero de
    // "../" se voce colocar este arquivo em outra profundidade.
    require __DIR__ . '/../governed-executor/php/tools/verify_kill_switch.php';
} catch (\Throwable $e) {
    echo "\nERRO NAO TRATADO AO RODAR O SCRIPT:\n";
    echo get_class($e) . ": " . $e->getMessage() . "\n";
    echo $e->getTraceAsString() . "\n";
}
