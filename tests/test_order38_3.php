<?php
declare(strict_types=1);

require_once __DIR__ . '/../api/polaris_music_video_indexer.php';

$tmp = sys_get_temp_dir() . '/polaris_order38_3_' . uniqid();
mkdir($tmp, 0777, true);
putenv('YOUTUBE_API_KEY=TEST_KEY');

file_put_contents($tmp . '/catalog_index.json', json_encode([
    ['title' => 'Baby', 'artist' => 'Gal Costa', 'album' => 'Gal Costa', 'genre' => 'MPB', 'country' => 'BR'],
    ['title' => 'Azul', 'artist' => 'Gal Costa', 'album' => 'Aquarela do Brasil', 'genre' => 'MPB', 'country' => 'BR'],
    ['title' => 'Sosseguei', 'artist' => 'Jorge & Mateus', 'album' => 'Como Sempre Feito Nunca', 'genre' => 'Sertanejo', 'country' => 'BR'],
    ['title' => 'Report 1', 'artist' => 'Department of Defense. European Command', 'album' => '', 'genre' => 'MPB', 'country' => 'BR'],
    ['title' => 'Yellow', 'artist' => 'Coldplay', 'album' => 'Parachutes', 'genre' => 'Rock', 'country' => 'GB'],
]));

$queries = [];
$mockApi = function (string $url) use (&$queries): array {
    parse_str(parse_url($url, PHP_URL_QUERY) ?? '', $qs);
    $q = $qs['q'] ?? '';
    $queries[] = $q;
    if (stripos($q, 'Gal Costa') !== false) {
        return ['items' => [['id' => ['videoId' => 'GAL_V1'], 'snippet' => ['title' => 'Gal Costa - Baby', 'channelTitle' => 'Gal Costa - Topic']]]];
    }
    if (stripos($q, 'Jorge') !== false) {
        return ['items' => [['id' => ['videoId' => 'JM_V1'], 'snippet' => ['title' => 'Jorge & Mateus - Sosseguei', 'channelTitle' => 'Jorge & Mateus Oficial']]]];
    }
    return ['items' => [['id' => ['videoId' => 'CP_V1'], 'snippet' => ['title' => 'Coldplay - Yellow', 'channelTitle' => 'Coldplay']]]];
};

// Cycle 1: 1 BR artist (Gal Costa, has 2 albums)
$r1 = polaris_video_discover_batch($tmp, $mockApi, 1, 1, 'run');
assert($r1['ok'] === true && $r1['artists_scanned'] === 1, 'Cycle 1 scans 1 artist');
assert($r1['stats']['phase'] === 'brazilian', 'Still in brazilian phase');
assert($r1['stats']['eligible_br_total'] === 2, '2 valid BR artists (institutional excluded)');
assert($r1['stats']['eligible_intl_total'] === 1, '1 valid international artist');
assert($r1['stats']['artists_processed'] === 1, '1 artist processed');
assert($r1['stats']['next_artist'] === 'Jorge & Mateus', 'Next artist in queue is Jorge & Mateus');
assert($r1['stats']['quota_batch_available'] === 8900, 'Safety margin 1000 reserved from 10000');

// Cycle 2: finishes BR (Jorge & Mateus) and transitions to international (Coldplay) when explicitly enabled
$r2 = polaris_video_discover_batch($tmp, $mockApi, 1, 1, 'run', [], true);
assert($r2['ok'] === true && $r2['artists_scanned'] === 1, 'Cycle 2 scans Jorge & Mateus');
assert($r2['stats']['phase'] === 'international', 'Transitions to international after BR finishes');
assert($r2['stats']['next_artist'] === 'Coldplay', 'Next artist is Coldplay');

// Cycle 3: scans Coldplay
$r3 = polaris_video_discover_batch($tmp, $mockApi, 1, 1, 'run', [], true);
assert($r3['ok'] === true && $r3['artists_scanned'] === 1, 'Cycle 3 scans Coldplay');
assert($r3['stats']['coverage_percent'] === 100.0, '100% coverage reached');
assert($r3['stats']['status'] === 'completed', 'Status completed');
assert(count($queries) === 3, 'No duplicate queries executed');

// Safety margin enforcement
$state = json_decode((string)file_get_contents($tmp . '/video_discovery_state.json'), true);
$state['quota_used_today'] = 9000; // hits 10000 - 1000 margin
$state['status'] = 'idle';
$state['phase'] = 'brazilian';
$state['cursor_artist_idx'] = 0;
$state['scanned_artists'] = [];
file_put_contents($tmp . '/video_discovery_state.json', json_encode($state));
$rStop = polaris_video_discover_batch($tmp, $mockApi, 5, 1, 'run');
assert($rStop['stats']['status'] === 'quota_exceeded', 'Must pause at safety margin (9000)');

putenv('YOUTUBE_API_KEY=');
array_map('unlink', glob($tmp . '/*'));
rmdir($tmp);

echo "Order 38.3 Progressive Expansion & Monitoring Tests OK\n";
