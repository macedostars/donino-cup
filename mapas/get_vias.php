<?php
declare(strict_types=1);
/**
 * ============================================================================
 * STARS POLARIS 3.0 — PROXY & CACHE GEOGRÁFICO DE RUAS REAIS
 * Arquivo: mapas/get_vias.php (roteado também em /api/mapas/get_vias.php)
 * ============================================================================
 */

foreach ([__DIR__ . '/../bootstrap.php', __DIR__ . '/../../bootstrap.php'] as $_bootMapas) {
    if (is_file($_bootMapas)) {
        require_once $_bootMapas;
        break;
    }
}

header('Content-Type: application/json; charset=utf-8');
header('X-Content-Type-Options: nosniff');
header('Cache-Control: no-store');

// CORS restrito a ALLOWED_ORIGIN (sem wildcard *)
$origemReq = trim((string)($_SERVER['HTTP_ORIGIN'] ?? ''));
$origemPermitida = defined('ALLOWED_ORIGIN') ? rtrim((string)ALLOWED_ORIGIN, '/') : '';
if ($origemReq !== '' && $origemPermitida !== '' && hash_equals($origemPermitida, rtrim($origemReq, '/'))) {
    header('Access-Control-Allow-Origin: ' . $origemPermitida);
    header('Vary: Origin');
    header('Access-Control-Allow-Methods: GET, POST, OPTIONS');
    header('Access-Control-Allow-Headers: Content-Type, Authorization, X-Polaris-Token, X-Requested-With');
    header('Access-Control-Max-Age: 86400');
}

$requestMethod = $_SERVER['REQUEST_METHOD'] ?? 'GET';
if ($requestMethod === 'OPTIONS') {
    http_response_code(204);
    exit;
}

// Exige HTTPS em produção
$viaHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
    || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
$ehDev = function_exists('polaris_ambiente_dev') && polaris_ambiente_dev();
if (!$viaHttps && !$ehDev) {
    http_response_code(403);
    echo json_encode(['status' => 'error', 'message' => 'HTTPS obrigatório.'], JSON_UNESCAPED_UNICODE);
    exit;
}

// Rate-limit e autenticação obrigatória (fail-closed)
$limitador = class_exists('\\Polaris\\Security\\RateLimiter') ? new \Polaris\Security\RateLimiter() : null;
$ipCliente = (string)($_SERVER['REMOTE_ADDR'] ?? '0.0.0.0');
try {
    if ($limitador !== null && $limitador->isIpBlocked($ipCliente)) {
        http_response_code(429);
        echo json_encode(['status' => 'error', 'message' => 'Muitas requisições. Aguarde um momento.'], JSON_UNESCAPED_UNICODE);
        exit;
    }
} catch (\Throwable $e) {
}

$tokenReq = trim((string)($_SERVER['HTTP_X_POLARIS_TOKEN'] ?? ''));
if ($tokenReq === '') {
    $authHdr = (string)($_SERVER['HTTP_AUTHORIZATION'] ?? '');
    if (stripos($authHdr, 'Bearer ') === 0) {
        $tokenReq = trim(substr($authHdr, 7));
    }
}

$usuarioAuth = null;
if ($tokenReq !== '' && class_exists('\\Polaris\\Auth\\AuthService')) {
    try {
        $usuarioAuth = (new \Polaris\Auth\AuthService())->resolveCurrentUser($tokenReq);
    } catch (\Throwable $e) {
        $usuarioAuth = null;
    }
}
if (!is_array($usuarioAuth) || empty($usuarioAuth['slug'])) {
    try {
        if ($limitador !== null) {
            $limitador->recordFailedAttempt($ipCliente);
        }
    } catch (\Throwable $e) {
    }
    http_response_code(401);
    echo json_encode(['status' => 'error', 'message' => 'Acesso não autorizado.'], JSON_UNESCAPED_UNICODE);
    exit;
}

// Diretório de segredos e cache resolvidos dinamicamente
$secretsBase = defined('POLARIS_SECRETS_DIR') ? rtrim((string)POLARIS_SECRETS_DIR, '/\\') : (dirname(__DIR__) . '/polaris-secrets');
if (!is_dir($secretsBase)) {
    @mkdir($secretsBase, 0750, true);
}

// Throttle por usuário (máx 30 consultas Overpass/cache por minuto)
$rateMapasFile = $secretsBase . '/rate-limit-mapas.json';
$rlFp = @fopen($rateMapasFile, 'c+');
if ($rlFp !== false) {
    flock($rlFp, LOCK_EX);
    $rawRl = stream_get_contents($rlFp);
    $rlDados = is_string($rawRl) && $rawRl !== '' ? (json_decode($rawRl, true) ?: []) : [];
    $agoraRl = time();
    $chaveRl = (string)$usuarioAuth['slug'] . '|' . $ipCliente;
    $timestamps = array_values(array_filter(is_array($rlDados[$chaveRl] ?? null) ? $rlDados[$chaveRl] : [], fn($t) => ($agoraRl - (int)$t) < 60));
    if (count($timestamps) >= 30) {
        flock($rlFp, LOCK_UN);
        fclose($rlFp);
        http_response_code(429);
        echo json_encode(['status' => 'error', 'message' => 'Limite de consultas ao mapa excedido.'], JSON_UNESCAPED_UNICODE);
        exit;
    }
    $timestamps[] = $agoraRl;
    $rlDados[$chaveRl] = $timestamps;
    if (count($rlDados) > 500) {
        $rlDados = array_slice($rlDados, -500, null, true);
    }
    ftruncate($rlFp, 0);
    rewind($rlFp);
    fwrite($rlFp, json_encode($rlDados));
    fflush($rlFp);
    flock($rlFp, LOCK_UN);
    fclose($rlFp);
}

// Configurações de Cache
$cacheDir = $secretsBase . '/cache-mapas';
if (!is_dir($cacheDir)) {
    @mkdir($cacheDir, 0750, true);
}
$ttlSegundos = 7 * 86400; // 7 dias

// 1. Extração e Validação Estrita do Bounding Box (bbox)
$minLat = $minLng = $maxLat = $maxLng = null;
$bboxRaw = isset($_GET['bbox']) ? trim((string)$_GET['bbox']) : '';

if ($bboxRaw !== '') {
    $partes = array_map('trim', explode(',', $bboxRaw));
    if (count($partes) !== 4) {
        http_response_code(400);
        echo json_encode(['status' => 'error', 'message' => 'bbox inválido (esperado: minLat,minLng,maxLat,maxLng).'], JSON_UNESCAPED_UNICODE);
        exit;
    }
    $vals = [];
    foreach ($partes as $pt) {
        $f = filter_var($pt, FILTER_VALIDATE_FLOAT);
        if ($f === false || !is_finite((float)$f)) {
            http_response_code(400);
            echo json_encode(['status' => 'error', 'message' => 'Coordenadas do bbox inválidas.'], JSON_UNESCAPED_UNICODE);
            exit;
        }
        $vals[] = (float)$f;
    }
    $minLat = min($vals[0], $vals[2]);
    $maxLat = max($vals[0], $vals[2]);
    $minLng = min($vals[1], $vals[3]);
    $maxLng = max($vals[1], $vals[3]);
} elseif (isset($_GET['lat']) && isset($_GET['lng'])) {
    $lat = filter_var($_GET['lat'], FILTER_VALIDATE_FLOAT);
    $lng = filter_var($_GET['lng'], FILTER_VALIDATE_FLOAT);
    $raioRaw = isset($_GET['raio']) ? filter_var($_GET['raio'], FILTER_VALIDATE_FLOAT) : 650.0;
    if ($lat === false || $lng === false || $raioRaw === false || !is_finite((float)$lat) || !is_finite((float)$lng) || !is_finite((float)$raioRaw)) {
        http_response_code(400);
        echo json_encode(['status' => 'error', 'message' => 'Parâmetros lat/lng/raio inválidos.'], JSON_UNESCAPED_UNICODE);
        exit;
    }
    $lat = (float)$lat;
    $lng = (float)$lng;
    $raio = max(50.0, min(2500.0, (float)$raioRaw));
    $dLat = $raio / 111320.0;
    $dLng = $raio / (111320.0 * max(0.01, cos(deg2rad($lat))));
    $minLat = $lat - $dLat;
    $maxLat = $lat + $dLat;
    $minLng = $lng - $dLng;
    $maxLng = $lng + $dLng;
}

if ($minLat === null || $minLat < -90.0 || $maxLat > 90.0 || $minLng < -180.0 || $maxLng > 180.0
    || ($maxLat - $minLat) <= 0.0 || ($maxLng - $minLng) <= 0.0
    || ($maxLat - $minLat) > 0.12 || ($maxLng - $minLng) > 0.12) {
    http_response_code(400);
    echo json_encode([
        'status' => 'error',
        'message' => 'bbox obrigatório com área máxima permitida de 0.12° (minLat,minLng,maxLat,maxLng).'
    ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    exit;
}

$bbox = sprintf('%.5f,%.5f,%.5f,%.5f', $minLat, $minLng, $maxLat, $maxLng);

// 2. Chave de Cache baseada no MD5 do bbox normalizado
$hashBbox = md5($bbox);
$arquivoCache = $cacheDir . '/overpass_' . $hashBbox . '.json';
$arquivoCacheGz = $cacheDir . '/overpass_' . $hashBbox . '.json.gz';

// 3. Verificação de Cache em Disco (< 7 dias)
if (file_exists($arquivoCacheGz) && (time() - filemtime($arquivoCacheGz) < $ttlSegundos)) {
    $dadosGz = @file_get_contents($arquivoCacheGz);
    if ($dadosGz !== false) {
        $conteudo = @gzdecode($dadosGz);
        if ($conteudo !== false && strlen($conteudo) > 0) {
            header('X-Polaris-Cache: HIT-GZ');
            header('X-Polaris-TTL: ' . ($ttlSegundos - (time() - filemtime($arquivoCacheGz))));
            echo $conteudo;
            exit;
        }
    }
}

if (file_exists($arquivoCache) && (time() - filemtime($arquivoCache) < $ttlSegundos)) {
    $conteudo = @file_get_contents($arquivoCache);
    if ($conteudo !== false && strlen($conteudo) > 0) {
        header('X-Polaris-Cache: HIT');
        header('X-Polaris-TTL: ' . ($ttlSegundos - (time() - filemtime($arquivoCache))));
        echo $conteudo;
        exit;
    }
}

// 4. Montagem segura da Query Overpass QL com floats validados
$qlQuery = sprintf(
    '[out:json][timeout:12];(way["highway"~"^(motorway|trunk|primary|secondary|tertiary|residential|unclassified|living_street|service)$"](%.5f,%.5f,%.5f,%.5f););out geom;',
    $minLat,
    $minLng,
    $maxLat,
    $maxLng
);

// 5. Espelhos Overpass com verificação TLS estrita
$espelhos = [
    'https://overpass-api.de/api/interpreter',
    'https://overpass.kumi.systems/api/interpreter',
    'https://maps.mail.ru/osm/tools/overpass/api/interpreter',
    'https://lz4.overpass-api.de/api/interpreter'
];

$sucesso = false;
$respostaJson = null;

foreach ($espelhos as $endpoint) {
    try {
        if (function_exists('curl_init')) {
            $ch = curl_init();
            curl_setopt_array($ch, [
                CURLOPT_URL => $endpoint,
                CURLOPT_POST => 1,
                CURLOPT_POSTFIELDS => 'data=' . urlencode($qlQuery),
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_TIMEOUT => 5,
                CURLOPT_CONNECTTIMEOUT => 3,
                CURLOPT_USERAGENT => 'Polaris-Spatial-Engine/3.0 (contatostarspolaris@gmail.com; Stars Polaris Ecosystem)',
                CURLOPT_SSL_VERIFYPEER => true,
                CURLOPT_SSL_VERIFYHOST => 2,
                CURLOPT_ENCODING => '',
                CURLOPT_HTTPHEADER => [
                    'Accept: application/json',
                    'Cache-Control: no-cache'
                ]
            ]);

            $resultado = curl_exec($ch);
            $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
            curl_close($ch);

            if ($resultado !== false && $httpCode === 200) {
                $testeDecodificacao = json_decode($resultado, true);
                if (json_last_error() === JSON_ERROR_NONE && isset($testeDecodificacao['elements'])) {
                    $sucesso = true;
                    $respostaJson = $resultado;
                    break;
                }
            }
        } else {
            $context = stream_context_create([
                'http' => [
                    'method' => 'POST',
                    'header' => "Content-Type: application/x-www-form-urlencoded\r\n" .
                                "User-Agent: Polaris-Spatial-Engine/3.0\r\n" .
                                "Accept: application/json\r\n",
                    'content' => 'data=' . urlencode($qlQuery),
                    'timeout' => 5,
                    'ignore_errors' => true
                ],
                'ssl' => [
                    'verify_peer' => true,
                    'verify_peer_name' => true
                ]
            ]);
            $resultado = @file_get_contents($endpoint, false, $context);
            if ($resultado !== false && strlen($resultado) > 0) {
                $testeDecodificacao = json_decode($resultado, true);
                if (json_last_error() === JSON_ERROR_NONE && isset($testeDecodificacao['elements'])) {
                    $sucesso = true;
                    $respostaJson = $resultado;
                    break;
                }
            }
        }
    } catch (\Throwable $e) {
        continue;
    }
}

// 6. Armazenamento em Cache ou Fallback Procedural
if ($sucesso && $respostaJson !== null) {
    // Grava cópia não compactada e cópia compactada em disco
    @file_put_contents($arquivoCache, $respostaJson, LOCK_EX);
    $gz = gzencode($respostaJson, 9);
    if ($gz !== false) {
        @file_put_contents($arquivoCacheGz, $gz, LOCK_EX);
    }

    header('X-Polaris-Cache: MISS');
    echo $respostaJson;
    exit;
}

// 7. Fallback Estável — Retorna estrutura válida para ativação da Malha Procedural
header('X-Polaris-Cache: FALLBACK');
header('X-Polaris-Fallback: procedural');
echo json_encode([
    'elements' => [],
    'status' => 'fallback',
    'cached' => false,
    'message' => 'Satélites Overpass temporariamente indisponíveis. Ativando Malha Sintética Procedural.',
    'bbox' => $bbox
], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
exit;
