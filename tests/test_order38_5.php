<?php
declare(strict_types=1);

require_once __DIR__ . '/../api/polaris_music_video_indexer.php';

$tmp = sys_get_temp_dir() . '/polaris_order38_5_' . uniqid();
mkdir($tmp, 0777, true);
putenv('YOUTUBE_API_KEY=TEST_KEY');

// Catalog with genuine BR genre artist, iTunes BR storefront international pop artist, and pure international artist
file_put_contents($tmp . '/catalog_index.json', json_encode([
    ['title' => 'New Rules', 'artist' => 'Dua Lipa', 'album' => 'Dua Lipa', 'genre' => 'Pop', 'country' => 'BR'],
    ['title' => 'Baby', 'artist' => 'Gal Costa', 'album' => 'Gal Costa', 'genre' => 'MPB', 'country' => 'BR'],
    ['title' => 'Sosseguei', 'artist' => 'Jorge & Mateus', 'album' => 'Como Sempre', 'genre' => 'Sertanejo', 'country' => 'BR'],
    ['title' => 'Yellow', 'artist' => 'Coldplay', 'album' => 'Parachutes', 'genre' => 'Rock', 'country' => 'GB'],
]));

// Seed legacy state with 1 artist in queries_history and br_processed=0 (simulating Order 38.3 -> 38.4 gap)
file_put_contents($tmp . '/video_discovery_state.json', json_encode([
    'phase'           => 'brazilian',
    'br_processed'    => 0,
    'scanned_artists' => [],
    'queries_history' => [['q' => 'Gal Costa música oficial', 'at' => '2026-12-10T23:00:00-03:00', 'accepted' => 15, 'duplicates' => 0]],
]));
file_put_contents($tmp . '/videos_index.json', json_encode([]));

// 1. Reconcile counters
$rec = polaris_video_reconcile_counters($tmp, false);
assert($rec['ok'] === true, 'Reconcile ok');
assert($rec['stats']['br_processed'] === 1, 'Gal Costa backfilled from queries_history');
assert($rec['stats']['br_remaining'] === 2, '2 BR remaining');
assert($rec['stats']['intl_processed'] === 0, '0 international processed');
assert($rec['stats']['intl_locked'] === true, 'International locked while BR incomplete');
assert($rec['stats']['last_artist_processed'] === 'Gal Costa', 'Last artist processed is Gal Costa');
assert($rec['stats']['next_artist'] === 'Jorge & Mateus', 'BR genre artist Jorge & Mateus prioritized ahead of Dua Lipa');

// 2. Concurrent flock lock test
$lockFp = fopen($tmp . '/video_discovery.lock', 'c+');
flock($lockFp, LOCK_EX | LOCK_NB);
$lockedRes = polaris_video_discover_batch($tmp, fn() => [], 1, 1, 'run');
assert($lockedRes['ok'] === false && str_contains($lockedRes['error'], 'em execução'), 'Concurrent batch blocked by flock');
flock($lockFp, LOCK_UN);
fclose($lockFp);

// 3. Finish BR queue -> international MUST remain locked by default
$mockApi = fn(string $url): array => [
    'items' => [['id' => ['videoId' => 'VID_' . md5($url)], 'snippet' => ['title' => 'Jorge & Mateus Dua Lipa Oficial', 'channelTitle' => 'Oficial']]],
];
$doneBr = polaris_video_discover_batch($tmp, $mockApi, 5, 1, 'run');
assert($doneBr['stats']['br_remaining'] === 0, 'All BR processed');
assert($doneBr['stats']['intl_locked'] === true, 'International still locked without explicit authorization');
assert($doneBr['stats']['status'] === 'br_completed', 'Status is br_completed');
assert($doneBr['stats']['intl_processed'] === 0, 'Coldplay was NOT scanned');

putenv('YOUTUBE_API_KEY=');
array_map('unlink', glob($tmp . '/*'));
rmdir($tmp);

echo "Order 38.5 Reconciliation & National Priority Tests OK\n";
