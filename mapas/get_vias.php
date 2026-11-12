<?php
/**
 * ============================================================================
 * STARS POLARIS 3.0 — PROXY & CACHE GEOGRÁFICO DE RUAS REAIS
 * Arquivo: api/mapas/get_vias.php
 * ============================================================================
 * Intercepta chamadas de malha viária do Three.js, faz cache em disco
 * (TTL de 7 dias) em polaris-secrets/cache-mapas/ e faz failover suave
 * para a Malha Sintética Procedural se os satélites externos caírem.
 * ============================================================================
 */

// Tratamento de cabeçalhos e CORS
header('Content-Type: application/json; charset=utf-8');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Authorization, X-Requested-With');
header('Access-Control-Max-Age: 86400');

$requestMethod = $_SERVER['REQUEST_METHOD'] ?? 'GET';

// Resposta imediata para pré-voo OPTIONS
if ($requestMethod === 'OPTIONS') {
    http_response_code(204);
    exit;
}

// Configurações de Cache
$cacheDir = dirname(__DIR__, 2) . '/polaris-secrets/cache-mapas';
if (!is_dir($cacheDir)) {
    @mkdir($cacheDir, 0775, true);
}
$ttlSegundos = 7 * 86400; // 7 dias

// 1. Extração e Normalização do Bounding Box (bbox)
$bbox = isset($_GET['bbox']) ? trim($_GET['bbox']) : '';

// Suporte alternativo: lat, lng e raio (em metros)
if (empty($bbox) && isset($_GET['lat']) && isset($_GET['lng'])) {
    $lat = (float)$_GET['lat'];
    $lng = (float)$_GET['lng'];
    $raio = isset($_GET['raio']) ? (float)$_GET['raio'] : 650;
    $dLat = $raio / 111320;
    $dLng = $raio / (111320 * max(0.0001, cos(deg2rad($lat))));
    $bbox = sprintf('%.6f,%.6f,%.6f,%.6f', $lat - $dLat, $lng - $dLng, $lat + $dLat, $lng + $dLng);
}

// Se não foi fornecido bbox válido
if (empty($bbox)) {
    http_response_code(400);
    echo json_encode([
        'status' => 'error',
        'message' => 'Parâmetro bbox obrigatório (formato: minLat,minLng,maxLat,maxLng)'
    ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    exit;
}

// 2. Chave de Cache baseada no MD5 do bbox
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

// 4. Montagem da Query Overpass QL
$partes = explode(',', $bbox);
if (count($partes) === 4) {
    $minLat = min((float)$partes[0], (float)$partes[2]);
    $maxLat = max((float)$partes[0], (float)$partes[2]);
    $minLng = min((float)$partes[1], (float)$partes[3]);
    $maxLng = max((float)$partes[1], (float)$partes[3]);
    $qlQuery = "[out:json][timeout:12];(way[\"highway\"~\"^(motorway|trunk|primary|secondary|tertiary|residential|unclassified|living_street|service)$\"]({$minLat},{$minLng},{$maxLat},{$maxLng}););out geom;";
} else {
    $qlQuery = "[out:json][timeout:12];(way[\"highway\"]({$bbox}););out geom;";
}

// 5. Lista de Espelhos Públicos para Consulta em Segundo Plano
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
                CURLOPT_SSL_VERIFYPEER => false,
                CURLOPT_SSL_VERIFYHOST => 0,
                CURLOPT_ENCODING => '', // Aceita gzip automático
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
            // Fallback via stream context se cURL não estiver compilado no PHP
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
                    'verify_peer' => false,
                    'verify_peer_name' => false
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
        // Falha no espelho atual, continua para o próximo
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
