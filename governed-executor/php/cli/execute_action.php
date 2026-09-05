<?php
declare(strict_types=1);

/**
 * execute_action.php — ponto de entrada CLI para o Gateway.
 * Nunca chama conectores diretamente.
 *
 * Uso preferido (STDIN — token/params não ficam visíveis em `ps aux`):
 *   echo '{"token":"...","connector":"...","action":"...","params":{...},"session_id":"..."}' | php execute_action.php
 *
 * Uso legado (argv — SÓ pra teste manual no terminal, nunca chamado
 * assim por código automatizado, porque expõe token via `ps aux`):
 *   php execute_action.php <token> <connector> <action> '<json_params>' <session_id>
 */

require_once __DIR__ . '/../Gateway.php';

if ($argc >= 5) {
    // Modo legado — mantido só pra quem testar digitando na mão no terminal
    [$_, $token, $connector, $action, $jsonParams] = $argv;
    $sessionId = $argv[5] ?? bin2hex(random_bytes(16));
    $params = json_decode($jsonParams, true);
    if ($params === null && $jsonParams !== 'null') {
        fwrite(STDERR, "json_params inválido\n");
        exit(1);
    }
} else {
    // Modo padrão — lê tudo de uma vez do STDIN, como JSON
    $entrada = stream_get_contents(STDIN);
    $dados = json_decode($entrada, true);
    if (!is_array($dados) || !isset($dados['token'], $dados['connector'], $dados['action'])) {
        fwrite(STDERR, "payload inválido no STDIN — esperado JSON com token, connector, action\n");
        exit(1);
    }
    $token = $dados['token'];
    $connector = $dados['connector'];
    $action = $dados['action'];
    $params = $dados['params'] ?? [];
    $sessionId = $dados['session_id'] ?? bin2hex(random_bytes(16));
}

// formata como UUID v4-like (36 chars) pra bater com CHAR(36) do schema
$sessionId = substr($sessionId, 0, 8) . '-' . substr($sessionId, 8, 4) . '-' . substr($sessionId, 12, 4) . '-' . substr($sessionId, 16, 4) . '-' . substr($sessionId, 20, 12);

$result = Gateway::execute($token, $connector, $action, $params ?? [], $sessionId);

echo json_encode($result, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE) . "\n";
exit($result['status'] === 'success' ? 0 : 1);
