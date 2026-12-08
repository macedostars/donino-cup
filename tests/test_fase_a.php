<?php
require_once __DIR__ . '/../api/polaris_music_audius.php';

$mockHttp = function (string $url, int $timeout): ?array {
    return [
        'data' => [
            [
                'id' => 'trk1',
                'title' => 'Full Track OK',
                'user' => ['name' => 'Artist A'],
                'genre' => 'Electronic',
                'duration' => 210,
                'is_streamable' => true,
                'artwork' => ['480x480' => 'https://example.com/art.jpg'],
            ],
            [
                'id' => 'trk2',
                'title' => 'Blocked Region',
                'user' => ['name' => 'Artist B'],
                'genre' => 'Pop',
                'duration' => 190,
                'is_streamable' => false,
            ],
        ],
    ];
};

$mockVal = fn(string $u): array => ['valid' => str_starts_with($u, 'https://'), 'url' => $u];

$res = polaris_audius_search('electronic', '', $mockHttp, $mockVal);
assert(count($res) === 2, 'Expected 2 tracks');
assert($res[0]['content_type'] === 'Música completa', 'Track 1 must be Música completa');
assert($res[0]['source_label'] === 'Audius', 'Track 1 source_label must be Audius');
assert($res[1]['content_type'] === 'Indisponível na região', 'Track 2 must be Indisponível na região');
assert($res[1]['available'] === false, 'Track 2 available must be false');

echo "Fase A Audius & Classification Tests OK\n";
