<?php
declare(strict_types=1);

/**
 * STARS POLARIS 3.0 — Ponto de Entrega de Fragmentos HLS com Verificação de Assinatura
 * Arquivo: api/play/hls.php
 */
require_once __DIR__ . '/../bootstrap.php';

use Polaris\Play\StreamController;

// Headers Globais de Streaming e CORS
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, POST, OPTIONS, HEAD');
header('Access-Control-Allow-Headers: Content-Type, X-Polaris-Token, Authorization, Range');
header('Access-Control-Expose-Headers: Content-Length, Content-Range');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(204);
    exit;
}

$videoId   = (string)($_GET['v'] ?? '');
$userSlug  = (string)($_GET['u'] ?? '');
$expires   = (int)($_GET['expires'] ?? 0);
$signature = (string)($_GET['sig'] ?? '');
$file      = (string)($_GET['file'] ?? 'playlist.m3u8');

// Normalização de usuário para transição limpa
if ($userSlug === 'admin-polaris-ecommerce' || empty($userSlug)) {
    $userSlug = 'contatostarspolaris@gmail.com';
}

if (!$videoId || !$userSlug || !$expires || !$signature) {
    http_response_code(400);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['error' => 'Parâmetros de assinatura HLS ausentes.']);
    exit;
}

$stream = new StreamController();
$stream->serveMediaFile($videoId, $file, $userSlug, $expires, $signature);
