<?php
require_once __DIR__ . '/../api/polaris_music_video_indexer.php';

$tmp = sys_get_temp_dir() . '/polaris_order38_1_' . uniqid();
mkdir($tmp, 0755, true);
file_put_contents($tmp . '/catalog_index.json', json_encode([
    ['id' => '1', 'title' => 'T1', 'artist' => 'Gal Costa', 'category' => 'MPB', 'country' => 'BR'],
    ['id' => '2', 'title' => 'T2', 'artist' => 'Jorge & Mateus', 'category' => 'Sertanejo', 'country' => 'BR'],
]));

putenv('YOUTUBE_API_KEY=TEST_KEY');
$mockApi = fn($u, $t) => [
    'nextPageToken' => '',
    'items' => [
        ['id' => ['videoId' => 'yt1'], 'snippet' => ['title' => 'Gal Costa - Azul', 'channelTitle' => 'GalCostaVEVO', 'channelId' => 'ch1', 'publishedAt' => '2020-01-01T00:00:00Z', 'thumbnails' => ['high' => ['url' => 'https://i.ytimg.com/vi/yt1/hq.jpg']]]],
        ['id' => ['videoId' => 'yt1'], 'snippet' => ['title' => 'Gal Costa - Azul Dup', 'channelTitle' => 'Fan Channel', 'channelId' => 'ch2']],
    ],
];

$r1 = polaris_video_discover_batch($tmp, $mockApi, 1, 1, 'run');
assert($r1['ok'] === true && $r1['videos_added'] === 1, 'Must add 1 unique video');
assert($r1['stats']['duplicates_avoided'] === 1, 'Must avoid 1 duplicate');
assert($r1['stats']['official_verified'] === 1, 'VEVO channel must be official_verified');
assert($r1['stats']['quota_used_today'] === 100, '1 search.list call must consume 100 units');

$rPause = polaris_video_discover_batch($tmp, $mockApi, 1, 1, 'pause');
assert($rPause['stats']['status'] === 'paused', 'Pause mode must set status=paused');

putenv('YOUTUBE_API_KEY=');
array_map('unlink', glob($tmp . '/*'));
rmdir($tmp);

echo "Order 38.1 Video Catalog Indexer & Quota Tests OK\n";
