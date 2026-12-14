<?php
declare(strict_types=1);

require_once __DIR__ . '/../api/polaris_music_video.php';

// 1. When YOUTUBE_API_KEY is unset, never return fake/demo videos
putenv('YOUTUBE_API_KEY=');
$mockNull = fn(string $u, int $to): ?array => null;
$resNoKey = polaris_video_search('coldplay', $mockNull);
assert($resNoKey['ok'] === true, 'ok must be true');
assert($resNoKey['key_configured'] === false, 'key_configured must be false when env unset');
assert($resNoKey['videos'] === [], 'must NEVER return fake demo videos when unconfigured');

// 2. When configured, return real classified results from API response
putenv('YOUTUBE_API_KEY=TEST_DUMMY_KEY');
$mockOk = fn(string $u, int $to): array => [
    'items' => [
        ['id' => ['videoId' => 'vid1'], 'snippet' => ['title' => 'Gal Costa - Baby (Official)', 'channelTitle' => 'GalCostaVEVO']],
        ['id' => ['videoId' => 'vid2'], 'snippet' => ['title' => 'Gal Costa - Ao Vivo', 'channelTitle' => 'Canal MPB']],
    ],
];
$resOk = polaris_video_search('Gal Costa', $mockOk);
assert($resOk['ok'] === true && $resOk['key_configured'] === true, 'key_configured true');
assert(count($resOk['videos']) === 2, '2 real videos returned');
assert($resOk['videos'][0]['format_type'] === 'oficial', 'Official format detected');
assert($resOk['videos'][1]['format_type'] === 'ao_vivo', 'Live format detected');
putenv('YOUTUBE_API_KEY=');

echo "Polaris Music Video Tests OK\n";
