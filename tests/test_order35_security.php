<?php
$base = 'http://127.0.0.1:8095/api/polaris_music.php';

function req_with_session(string $url, ?string $cookie, ?array $postData = null): array {
    $headers = ["Content-Type: application/json"];
    if ($cookie) $headers[] = "Cookie: $cookie";
    $ctx = stream_context_create([
        'http' => [
            'method'        => $postData !== null ? 'POST' : 'GET',
            'header'        => implode("\r\n", $headers) . "\r\n",
            'content'       => $postData !== null ? json_encode($postData) : null,
            'ignore_errors' => true,
        ],
    ]);
    $raw = @file_get_contents($url, false, $ctx);
    $status = 0;
    $newCookie = $cookie;
    foreach ($http_response_header ?? [] as $h) {
        if (preg_match('#HTTP/\d\.\d\s+(\d+)#', $h, $m)) $status = (int)$m[1];
        if (preg_match('#^Set-Cookie:\s*([^;]+)#i', $h, $m)) $newCookie = $m[1];
    }
    return ['status' => $status, 'cookie' => $newCookie, 'body' => json_decode((string)$raw, true) ?: []];
}

// 1. Account A session
$aInit = req_with_session("$base?action=library_get", null);
$cookieA = $aInit['cookie'];
$uidA = $aInit['body']['session_scope'] ?? '';
assert($aInit['status'] === 200 && $uidA !== '', 'Account A must get session');

req_with_session("$base?action=playlist_save", $cookieA, ['name' => 'Playlist Conta A', 'public' => false, 'tracks' => []]);
req_with_session("$base?action=favorite_toggle", $cookieA, ['type' => 'artist', 'item' => ['id' => 'art-Gal Costa', 'name' => 'Gal Costa']]);
$aAfter = req_with_session("$base?action=library_get", $cookieA);
assert(count($aAfter['body']['library']['playlists']) >= 2, 'Account A playlist must persist');
assert(count($aAfter['body']['library']['favorites_artists']) === 1, 'Account A artist fav must persist');

// 2. Account B session
$bInit = req_with_session("$base?action=library_get", null);
$cookieB = $bInit['cookie'];
$uidB = $bInit['body']['session_scope'] ?? '';
assert($bInit['status'] === 200 && $uidB !== '' && $uidB !== $uidA, 'Account B must get distinct session');

req_with_session("$base?action=playlist_save", $cookieB, ['name' => 'Playlist Conta B', 'public' => false, 'tracks' => []]);
$bAfter = req_with_session("$base?action=library_get", $cookieB);
$bNames = array_map(fn($p) => $p['name'], $bAfter['body']['library']['playlists']);
assert(!in_array('Playlist Conta A', $bNames, true), 'Account B must NOT see Account A playlist');
assert(in_array('Playlist Conta B', $bNames, true), 'Account B must see its own playlist');

// 3. IDOR Attacks: Account A attempting to read or mutate Account B
$idorGet = req_with_session("$base?action=library_get&user_id=" . urlencode($uidB), $cookieA);
assert($idorGet['status'] === 403, 'IDOR library_get must return HTTP 403');

$idorDel = req_with_session("$base?action=playlist_delete", $cookieA, ['user_id' => $uidB, 'id' => 'pl-public-1']);
assert($idorDel['status'] === 403, 'IDOR playlist_delete must return HTTP 403');

$idorFav = req_with_session("$base?action=favorite_toggle", $cookieA, ['user_id' => $uidB, 'type' => 'track', 'item' => ['id' => 'x']]);
assert($idorFav['status'] === 403, 'IDOR favorite_toggle must return HTTP 403');

echo "Order 35 Two-Account Isolation & IDOR Protection Tests OK (uidA=$uidA, uidB=$uidB)\n";
