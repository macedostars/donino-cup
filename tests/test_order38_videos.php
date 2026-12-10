<?php
require_once __DIR__ . '/../api/polaris_music_video.php';

// 1. Unconfigured key must return honest key_configured=false and empty videos
putenv('YOUTUBE_API_KEY=');
$unconf = polaris_video_search('Gal Costa', fn($u, $t) => null);
assert($unconf['key_configured'] === false && empty($unconf['videos']), 'Unconfigured key must not return fake videos');

// 2. Format classification
assert(polaris_video_classify_format('Gal Costa - Azul (Ao Vivo)', 'Gal Costa') === 'ao_vivo');
assert(polaris_video_classify_format('Jorge & Mateus - Acústico', 'VEVO') === 'acustico');
assert(polaris_video_classify_format('Coldplay - Yellow (Lyric Video)', 'Coldplay') === 'lyric_video');
assert(polaris_video_classify_format('Coldplay - Yellow (Official Video)', 'Coldplay Official') === 'oficial');

// 3. Mocked YouTube API with deduplication & quota error
putenv('YOUTUBE_API_KEY=TEST_DUMMY_KEY');
$mockOk = fn($u, $t) => [
    'items' => [
        ['id' => ['videoId' => 'v1'], 'snippet' => ['title' => 'Gal Costa - Azul (Official)', 'channelTitle' => 'Gal Costa Oficial', 'thumbnails' => ['high' => ['url' => 'https://i.ytimg.com/vi/v1/hq.jpg']]]],
        ['id' => ['videoId' => 'v1'], 'snippet' => ['title' => 'Gal Costa - Azul (Duplicate)', 'channelTitle' => 'Gal Costa Oficial', 'thumbnails' => ['high' => ['url' => 'https://i.ytimg.com/vi/v1/hq.jpg']]]],
        ['id' => ['videoId' => 'v2'], 'snippet' => ['title' => 'Unrelated Video', 'channelTitle' => 'Random', 'thumbnails' => ['high' => ['url' => 'https://i.ytimg.com/vi/v2/hq.jpg']]]],
    ],
];
$res = polaris_video_for_track('Gal Costa', 'Azul', $mockOk);
assert(count($res['videos']) === 1 && $res['videos'][0]['video_id'] === 'v1', 'Must deduplicate and filter by relevance');

$mockQuota = fn($u, $t) => ['error' => ['errors' => [['reason' => 'quotaExceeded']]]];
$qRes = polaris_video_search('Gal Costa', $mockQuota);
assert($qRes['ok'] === false && str_contains($qRes['error'], 'Cota'), 'Must handle quotaExceeded gracefully');
putenv('YOUTUBE_API_KEY=');

echo "Order 38 Polaris Music Vídeos 2.0 Tests OK\n";
