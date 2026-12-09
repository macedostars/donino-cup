<?php
require_once __DIR__ . '/../api/polaris_music_open_sources.php';

$mockHttp = fn(string $u, int $to): ?array => [
    'results' => [
        [
            'id' => 'ov1',
            'title' => 'Open Music Track',
            'creator' => 'Artist CC',
            'source' => 'jamendo',
            'url' => 'https://example.com/track.mp3',
            'license' => 'by',
            'license_version' => '4.0',
            'license_url' => 'https://creativecommons.org/licenses/by/4.0/',
            'duration' => 185000,
        ],
        [
            'id' => 'ov2',
            'title' => 'Sound Effect',
            'creator' => 'FX',
            'source' => 'freesound',
            'url' => 'https://example.com/fx.wav',
            'license' => 'cc0',
            'license_url' => 'https://creativecommons.org/publicdomain/zero/1.0/',
        ],
    ],
];
$mockVal = fn(string $u): array => ['valid' => true, 'url' => $u];

$res = polaris_openverse_search('jazz', $mockHttp, $mockVal);
assert(count($res) === 1, 'Freesound must be excluded');
assert($res[0]['rights_status'] === 'commercial_attribution', 'CC-BY 4.0 must be commercial_attribution');
assert($res[0]['source_label'] === 'Openverse', 'Source label must be Openverse');

echo "Order 24 Openverse & Rights Audit Tests OK\n";
