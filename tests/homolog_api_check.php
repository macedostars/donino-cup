<?php
$base = 'http://127.0.0.1:8095/api/polaris_music.php';

function get_json(string $url): array {
    $raw = @file_get_contents($url);
    return $raw ? (json_decode($raw, true) ?: []) : [];
}

function post_json(string $url, array $data): array {
    $ctx = stream_context_create([
        'http' => [
            'method'  => 'POST',
            'header'  => "Content-Type: application/json\r\n",
            'content' => json_encode($data),
        ],
    ]);
    $raw = @file_get_contents($url, false, $ctx);
    return $raw ? (json_decode($raw, true) ?: []) : [];
}

$health = get_json("$base?action=health");
$music  = get_json("$base?action=music_search&q=coldplay");
$radio  = get_json("$base?action=radio_search&category=brasil");
$ssrf1  = get_json("$base?action=validate_stream&url=" . urlencode('http://127.0.0.1/admin'));
$ssrf2  = get_json("$base?action=validate_stream&url=" . urlencode('http://192.168.1.1/stream'));
$ssrf3  = get_json("$base?action=validate_stream&url=" . urlencode('file:///etc/passwd'));
$ssrf4  = get_json("$base?action=validate_stream&url=" . urlencode('javascript:alert(1)'));
$okUrl  = get_json("$base?action=validate_stream&url=" . urlencode('https://www.soundhelix.com/examples/mp3/SoundHelix-Song-1.mp3'));

$favRes = post_json("$base?action=favorite_toggle", [
    'user_id' => 'homolog_user',
    'type'    => 'track',
    'item'    => ['id' => 'indie-polaris-01', 'title' => 'Aurora Boreal (Instrumental)', 'artist' => 'Macedo Stars Studio'],
]);
$libRes = get_json("$base?action=library_get&user_id=homolog_user");

echo json_encode([
    'health_ok'       => !empty($health['ok']),
    'music_count'     => count($music['tracks'] ?? []),
    'music_sample'    => $music['tracks'][0]['title'] ?? null,
    'radio_count'     => count($radio['stations'] ?? []),
    'radio_sample'    => $radio['stations'][0]['name'] ?? null,
    'ssrf_localhost'  => $ssrf1['valid'] ?? null,
    'ssrf_private_ip' => $ssrf2['valid'] ?? null,
    'ssrf_file'       => $ssrf3['valid'] ?? null,
    'ssrf_js'         => $ssrf4['valid'] ?? null,
    'valid_https'     => $okUrl['valid'] ?? null,
    'fav_toggled'     => !empty($favRes['ok']),
    'lib_fav_count'   => count($libRes['library']['favorites_tracks'] ?? []),
], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE) . "\n";
