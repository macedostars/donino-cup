<?php
declare(strict_types=1);

/**
 * Ponto de Entrada Ultraleve para o Gateway NestJS (Socket.IO + WebRTC)
 * 
 * Chamado por polarisAuth.verificarAcesso(token) do calls.gateway.ts
 */
require_once __DIR__ . '/../bootstrap.php';

use Polaris\Calls\CallsCoreClient;

header('Content-Type: application/json; charset=utf-8');
header('X-Content-Type-Options: nosniff');

$token = $_SERVER['HTTP_X_POLARIS_TOKEN'] ?? $_GET['token'] ?? null;

if (!$token && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $raw = file_get_contents('php://input');
    $body = json_decode($raw, true);
    $token = $body['token'] ?? null;
}

$client = new CallsCoreClient();
$result = $client->verifyCallAccess($token ? (string)$token : null);

http_response_code($result['status_code'] ?? 200);
echo json_encode($result, JSON_UNESCAPED_UNICODE);
exit;
