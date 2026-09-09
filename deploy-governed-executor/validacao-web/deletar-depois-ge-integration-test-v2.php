<?php
declare(strict_types=1);

// ============================================================
// ARQUIVO TEMPORÁRIO DE VALIDAÇÃO — GOVERNED EXECUTOR
// ============================================================
// Isto NÃO é parte do runtime do Governed Executor nem do Polaris.
// É só uma casca fina que abre tests/GatewayIntegrationTest.php pelo
// navegador, porque o hosting não tem SSH pra rodar o teste direto.
//
// VERSÃO 2 — gerada depois da troca do Gateway.php (correção do bug
// 2b: credencial sem checar connector_id). Token NOVO, diferente do
// usado no validador original — não reaproveita o de antes.
//
// Este teste é o único dos 3 originais com fallback: se o banco não
// estiver acessível, ele mesmo avisa "Sem banco disponível... Pulando"
// e termina sem erro — não é engano, é o comportamento real do script.
//
// DELETE ESTE ARQUIVO DO SERVIDOR ASSIM QUE CONFIRMAR O RESULTADO.
// Ele fica dentro da pasta pública (public_html) só o tempo necessário
// pra rodar esta validação uma vez — não deixe publicado depois.
// ============================================================

$TOKEN_ESPERADO = '98d1f310d355cf03de3446fdd3394524de1b6d90a417b5af';

if (!hash_equals($TOKEN_ESPERADO, $_GET['token'] ?? '')) {
    http_response_code(403);
    header('Content-Type: text/plain; charset=utf-8');
    echo "Acesso negado.";
    exit;
}

header('Content-Type: text/plain; charset=utf-8');
echo "=== GatewayIntegrationTest.php (pos-fix Gateway.php) — saida real abaixo ===\n\n";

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
