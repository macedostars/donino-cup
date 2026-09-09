<?php
declare(strict_types=1);

// ============================================================
// ARQUIVO TEMPORÁRIO DE VALIDAÇÃO — GOVERNED EXECUTOR
// ============================================================
// Isto NÃO é parte do runtime do Governed Executor nem do Polaris.
// É só uma casca fina que abre tests/GatewayIntegrationTest.php pelo
// navegador, porque o hosting não tem SSH pra rodar o teste direto.
//
// Este teste é o único dos 3 com fallback: se o banco não estiver
// acessível, ele mesmo avisa "Sem banco disponível... Pulando" e
// termina sem erro — não é engano, é o comportamento real do script
// original (ver comentário dentro dele).
//
// DELETE ESTE ARQUIVO DO SERVIDOR ASSIM QUE CONFIRMAR O RESULTADO.
// Ele fica dentro da pasta pública (public_html) só o tempo necessário
// pra rodar esta validação uma vez — não deixe publicado depois.
// ============================================================

$TOKEN_ESPERADO = '4ee01851ad4236d9a499f8fb52206ea5520eeb66738a503e';

if (!hash_equals($TOKEN_ESPERADO, $_GET['token'] ?? '')) {
    http_response_code(403);
    header('Content-Type: text/plain; charset=utf-8');
    echo "Acesso negado.";
    exit;
}

header('Content-Type: text/plain; charset=utf-8');
echo "=== GatewayIntegrationTest.php — saida real abaixo ===\n\n";

try {
    // governed-executor/ fica FORA da pasta publica, um nivel acima
    // deste arquivo (que esta em public_html/). Ajuste o numero de
    // "../" se voce colocar este arquivo em outra profundidade.
    require __DIR__ . '/../governed-executor/tests/GatewayIntegrationTest.php';
} catch (\Throwable $e) {
    echo "\nERRO NAO TRATADO AO RODAR O SCRIPT:\n";
    echo get_class($e) . ": " . $e->getMessage() . "\n";
    echo $e->getTraceAsString() . "\n";
}
