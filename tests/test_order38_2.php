<?php
declare(strict_types=1);

require_once __DIR__ . '/../api/polaris_music_video_indexer.php';

// 1. Artist Validation
$invalidArtists = [
    ['name' => 'Department of Defense. European Command. Office of Military Government for Germa'],
    ['name' => '@muquecasiri'],
    ['name' => 'Various Artists'],
    ['name' => 'Acervo Nacional'],
    ['name' => 'https://example.com/music'],
    ['name' => 'A'],
];
foreach ($invalidArtists as $ia) {
    $res = polaris_video_is_valid_artist($ia);
    assert($res['valid'] === false, 'Expected invalid artist: ' . $ia['name']);
}

$validArtists = ['Gal Costa', 'Alexandre Pires', 'Jorge & Mateus', 'Marília Mendonça', 'Bruno & Marrone', '14 Bis'];
foreach ($validArtists as $va) {
    $res = polaris_video_is_valid_artist(['name' => $va]);
    assert($res['valid'] === true, 'Expected valid artist: ' . $va);
}

// 2. Video Classification (7 states + rejection)
$c1 = polaris_video_classify_record('Gal Costa', 'Gal Costa - Baby', 'Gal Costa - Topic');
assert($c1['accepted'] === true && $c1['verification_status'] === 'official_confirmed', 'Expected official_confirmed');

$c2 = polaris_video_classify_record('Alexandre Pires', 'Alexandre Pires - Pot-Pourri de Pagode', 'Alexandre Pires Oficial');
assert($c2['accepted'] === true && $c2['verification_status'] === 'official_channel_pending', 'Expected official_channel_pending');

$c3 = polaris_video_classify_record('Jorge & Mateus', 'Jorge & Mateus - Sosseguei (Ao Vivo)', 'Sertanejo Brasil');
assert($c3['accepted'] === true && $c3['verification_status'] === 'ao_vivo', 'Expected ao_vivo');

$c4 = polaris_video_classify_record('Marília Mendonça', 'Marília Mendonça - Infiel (Acústico)', 'Fã Clube Sertanejo');
assert($c4['accepted'] === true && $c4['verification_status'] === 'acustico', 'Expected acustico');

$c5 = polaris_video_classify_record('Bruno & Marrone', 'Bruno & Marrone - Dormi na Praça (Lyric Video)', 'Letras Musicais');
assert($c5['accepted'] === true && $c5['verification_status'] === 'lyric_video', 'Expected lyric_video');

$c6 = polaris_video_classify_record('Rhaney Silva', 'JAM BASS AND GUITAR (RHANEY SILVA) EMPINADINHA COVER', 'Rhaney silva');
assert($c6['verification_status'] === 'cover', 'Cover must never be official_confirmed');

$c7 = polaris_video_classify_record('14 Bis', '14 Bis - Planeta Sonho', 'Canal Nostalgia');
assert($c7['accepted'] === true && $c7['verification_status'] === 'unverified', 'Expected unverified');

$c8 = polaris_video_classify_record('Gal Costa', 'Receita de Bolo de Cenoura', 'Culinária Fácil');
assert($c8['accepted'] === false && $c8['rejection_reason'] === 'generic_or_weak_match', 'Unrelated video must be rejected');

// 3. Non-destructive Audit + Batch Discovery + Deduplication
$tmpDir = sys_get_temp_dir() . '/polaris_test_38_2_' . uniqid();
mkdir($tmpDir, 0777, true);
putenv('YOUTUBE_API_KEY=TEST_DUMMY_KEY');

file_put_contents($tmpDir . '/catalog_index.json', json_encode([
    ['title' => 'Baby', 'artist' => 'Gal Costa', 'album' => 'Gal Costa', 'genre' => 'MPB', 'country' => 'BR'],
    ['title' => 'Planeta Sonho', 'artist' => '14 Bis', 'album' => '14 Bis II', 'genre' => 'Rock', 'country' => 'BR'],
]));

// Seed pre-existing records (one institutional, one misclassified cover, one valid)
file_put_contents($tmpDir . '/videos_index.json', json_encode([
    [
        'video_id' => 'INST001',
        'title' => 'Military Report 1948',
        'channel' => 'Archive',
        'artist' => 'Department of Defense. European Command. Office of Military Government for Germa',
        'verification_status' => 'unverified',
    ],
    [
        'video_id' => 'COV001',
        'title' => 'Rhaney Silva - Empinadinha Cover',
        'channel' => 'Rhaney Silva',
        'artist' => 'Rhaney Silva',
        'verification_status' => 'official_verified',
    ],
    [
        'video_id' => 'GAL001',
        'title' => 'Gal Costa - Baby',
        'channel' => 'Gal Costa - Topic',
        'artist' => 'Gal Costa',
        'verification_status' => 'official_verified',
    ],
]));

$audit = polaris_video_audit_existing($tmpDir);
assert($audit['total'] === 3, 'Audit must preserve all 3 records without deleting');
assert($audit['flagged'] === 1, 'Institutional record must be flagged (Rhaney Silva cover is valid artist, reclassified to cover)');
assert($audit['approved'] === 2, 'Two musical records remain approved');

$mockHttp = function (string $url): array {
    return [
        'items' => [
            // Duplicate of GAL001
            ['id' => ['videoId' => 'GAL001'], 'snippet' => ['title' => 'Gal Costa - Baby', 'channelTitle' => 'Gal Costa - Topic']],
            // New valid video
            ['id' => ['videoId' => 'GAL002'], 'snippet' => ['title' => 'Gal Costa - Chuva de Prata (Ao Vivo)', 'channelTitle' => 'Biscoito Fino']],
            // Unrelated video (should be rejected)
            ['id' => ['videoId' => 'BAD001'], 'snippet' => ['title' => 'Tutorial de Violão Básico', 'channelTitle' => 'Aulas Online']],
        ],
    ];
};

$batch = polaris_video_discover_batch($tmpDir, $mockHttp, 1, 1, 'run', ['Gal Costa']);
assert($batch['ok'] === true, 'Batch ok');
assert($batch['videos_added'] === 1, 'Only 1 new valid video added (GAL002)');
assert($batch['stats']['duplicates_avoided'] === 1, '1 duplicate avoided (GAL001)');
assert($batch['stats']['rejected_count'] === 1, '1 unrelated video rejected (BAD001)');
assert($batch['stats']['quota_used_today'] === 100, '100 quota units used');

echo "Order 38.2 Quality & Validation Tests OK\n";
