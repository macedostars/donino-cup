<?php
declare(strict_types=1);

/**
 * Ponto de Entrada Ultraleve para o Gateway NestJS (Socket.IO + WebRTC)
 * 
 * Chamado por polarisAuth.verificarAcesso(token) do calls.gateway.ts
 */
require_once __DIR__ . '/../bootstrap.php';
$piFile = __DIR__ . '/../protecao-infantil.php';
if (is_file($piFile)) {
    require_once $piFile;
}

use Polaris\Calls\CallsCoreClient;

header('Content-Type: application/json; charset=utf-8');
header('X-Content-Type-Options: nosniff');

$isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
    || (strtolower((string)($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')) === 'https');
if (PHP_SAPI !== 'cli' && !polaris_ambiente_dev() && !$isHttps) {
    http_response_code(403);
    echo json_encode(['ok' => false, 'erro' => 'HTTPS obrigatório.'], JSON_UNESCAPED_UNICODE);
    exit;
}

$token = $_SERVER['HTTP_X_POLARIS_TOKEN'] ?? null;
if (!$token) {
    $authHdr = (string)($_SERVER['HTTP_AUTHORIZATION'] ?? '');
    if (stripos($authHdr, 'Bearer ') === 0) {
        $token = trim(substr($authHdr, 7));
    }
}

if (!$token && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $raw = file_get_contents('php://input');
    $body = json_decode((string)$raw, true);
    $token = is_array($body) ? ($body['token'] ?? null) : null;
}

$client = new CallsCoreClient();
$result = $client->verifyCallAccess($token ? (string)$token : null);

http_response_code($result['status_code'] ?? 200);
echo json_encode($result, JSON_UNESCAPED_UNICODE);
exit;
