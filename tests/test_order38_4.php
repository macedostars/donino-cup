<?php
declare(strict_types=1);

require_once __DIR__ . '/../api/polaris_music_video_indexer.php';

$tmp = sys_get_temp_dir() . '/polaris_order38_4_' . uniqid();
mkdir($tmp, 0777, true);
putenv('YOUTUBE_API_KEY=TEST_KEY');

$catalog = [];
foreach (['Gal Costa', 'Djavan', 'Skank', 'Caetano Veloso', 'Marisa Monte', 'Raul Seixas'] as $art) {
    $catalog[] = ['title' => 'Musica', 'artist' => $art, 'album' => 'Album 1', 'genre' => 'MPB', 'country' => 'BR'];
}
$catalog[] = ['title' => 'Yellow', 'artist' => 'Coldplay', 'album' => 'Parachutes', 'genre' => 'Rock', 'country' => 'GB'];
file_put_contents($tmp . '/catalog_index.json', json_encode($catalog));

// 1. Quality anomaly guard (>75% rejection across >=5 artists & >=40 fetched)
$badHttp = function (): array {
    $items = [];
    for ($k = 1; $k <= 10; $k++) {
        $items[] = ['id' => ['videoId' => 'BAD_' . uniqid() . '_' . $k], 'snippet' => ['title' => 'Receita de Bolo ' . $k, 'channelTitle' => 'Culinaria']];
    }
    return ['items' => $items];
};
$rAnom = polaris_video_discover_batch($tmp, $badHttp, 6, 1, 'run');
assert($rAnom['ok'] === true && $rAnom['anomaly_paused'] === true, 'Must pause on quality anomaly');
assert($rAnom['stats']['status'] === 'paused_quality_anomaly', 'Status must be paused_quality_anomaly');
assert($rAnom['stats']['quality_anomalies'] === 1, 'Quality anomaly counter incremented');
assert($rAnom['stats']['br_processed'] === 5, '5 BR artists processed before pause');
assert($rAnom['stats']['br_coverage_percent'] > 0 && $rAnom['stats']['intl_coverage_percent'] === 0.0, 'BR vs Intl coverage tracked separately');

// 2. Availability verification (videos.list = 1 unit/call)
file_put_contents($tmp . '/videos_index.json', json_encode([
    ['video_id' => 'OK_1', 'title' => 'Gal Costa - Baby', 'artist' => 'Gal Costa', 'audit_status' => 'approved', 'available' => true],
    ['video_id' => 'GONE_2', 'title' => 'Gal Costa - Deleted', 'artist' => 'Gal Costa', 'audit_status' => 'approved', 'available' => true],
]));
$availHttp = fn(): array => [
    'items' => [
        ['id' => 'OK_1', 'status' => ['embeddable' => true, 'privacyStatus' => 'public']],
        ['id' => 'GONE_2', 'status' => ['embeddable' => false, 'privacyStatus' => 'public']],
    ],
];
$rAvail = polaris_video_verify_availability($tmp, $availHttp, 50);
assert($rAvail['ok'] === true && $rAvail['checked'] === 2, 'Checked 2 videos');
assert($rAvail['available'] === 1 && $rAvail['unavailable'] === 1, '1 available, 1 unavailable');
assert($rAvail['stats']['unavailable_count'] === 1 && $rAvail['stats']['active_videos'] === 1, 'Unavailable excluded from active_videos');

putenv('YOUTUBE_API_KEY=');
array_map('unlink', glob($tmp . '/*'));
rmdir($tmp);

echo "Order 38.4 Quality Guard & Availability Tests OK\n";
