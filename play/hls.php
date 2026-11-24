<?php
declare(strict_types=1);

/**
 * STARS POLARIS 3.0 — Ponto de Entrega de Fragmentos HLS com Verificação de Assinatura
 * Arquivo: play/hls.php
 */
require_once __DIR__ . '/../bootstrap.php';

use Polaris\Play\StreamController;

// Headers Globais de Streaming e CORS
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, POST, OPTIONS, HEAD');
header('Access-Control-Allow-Headers: Content-Type, X-Polaris-Token, Authorization, Range');
header('Access-Control-Expose-Headers: Content-Length, Content-Range, Accept-Ranges');

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'OPTIONS') {
    http_response_code(204);
    exit;
}

if (PHP_SAPI !== 'cli' && function_exists('polaris_ambiente_dev') && !polaris_ambiente_dev()) {
    $httpsAtivo = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || ((int)($_SERVER['SERVER_PORT'] ?? 0) === 443)
        || strtolower((string)($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')) === 'https';
    if (!$httpsAtivo) {
        http_response_code(403);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['error' => 'HTTPS obrigatório para entrega de streaming HLS.']);
        exit;
    }
}

$videoId   = trim((string)($_GET['v'] ?? ''));
$userSlug  = trim((string)($_GET['u'] ?? ''));
$expires   = (int)($_GET['expires'] ?? 0);
$signature = trim((string)($_GET['sig'] ?? ''));
$mode      = trim((string)($_GET['m'] ?? ''));
$remoteRef = trim((string)($_GET['r'] ?? ''));
$file      = basename(trim((string)($_GET['file'] ?? 'playlist.m3u8')));

if ($videoId === '' || $userSlug === '' || $expires <= 0 || $signature === '') {
    http_response_code(400);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['error' => 'Parâmetros de assinatura HLS ausentes.']);
    exit;
}

if ($mode !== '' || $remoteRef !== '') {
    try {
        $stream = new StreamController();
        $stream->serveRemoteMedia($videoId, $userSlug, $expires, $signature, $mode !== '' ? $mode : 'pl', $remoteRef);
    } catch (\Throwable $e) {
        http_response_code(500);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['error' => 'Serviço de streaming indisponível.']);
        exit;
    }
    exit;
}

if ($file === '' || !preg_match('/^[a-zA-Z0-9_.-]+\.(m3u8|ts)$/i', $file)) {
    http_response_code(403);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['error' => 'Extensão de mídia não permitida.']);
    exit;
}

try {
    $stream = new StreamController();
    $stream->serveMediaFile($videoId, $file, $userSlug, $expires, $signature);
} catch (\Throwable $e) {
    http_response_code(500);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['error' => 'Serviço de streaming indisponível.']);
    exit;
}
