<?php
declare(strict_types=1);

require_once __DIR__ . '/../api/polaris_music_video_indexer.php';

$tmp = sys_get_temp_dir() . '/polaris_order38_9_' . uniqid();
mkdir($tmp, 0777, true);
putenv('YOUTUBE_API_KEY=');

file_put_contents($tmp . '/catalog_index.json', json_encode([
    // Multi-signal Brazilian artist (Wesley Safadão: BRA + Brasileira + 2 albums + PT titles)
    ['title' => 'Camarote (Ao Vivo)', 'artist' => 'Wesley Safadão', 'album' => 'Ao Vivo em Brasília', 'genre' => 'Brasileira', 'country' => 'BRA', 'source' => 'itunes_preview'],
    ['title' => 'Coração Machucado', 'artist' => 'Wesley Safadão', 'album' => 'WS Em Casa', 'genre' => 'Brasileira', 'country' => 'BRA', 'source' => 'itunes_preview'],
    // Single-signal generic store BR artist -> must NOT be confirmed!
    ['title' => 'Dance Track', 'artist' => 'Generic Store Artist', 'album' => 'Single', 'genre' => 'Pop', 'country' => 'BR', 'source' => 'itunes_preview'],
    // Special cases
    ['title' => 'Sneaky', 'artist' => 'Kevin MacLeod', 'album' => 'Royalty', 'genre' => 'Pop', 'country' => 'BR', 'source' => 'archive'],
    ['title' => 'Carefree', 'artist' => 'Kevin MacLeod', 'album' => 'Royalty', 'genre' => 'Soundtrack', 'country' => 'US', 'source' => 'archive'],
    ['title' => 'Track A', 'artist' => 'Marcel coenders', 'album' => '', 'genre' => 'Pop', 'country' => 'BR', 'source' => 'wikimedia'],
    ['title' => 'Track B', 'artist' => 'Marcel coenders', 'album' => '', 'genre' => 'Instrumental', 'country' => 'NL', 'source' => 'wikimedia'],
    ['title' => 'Action', 'artist' => 'Alexi Action', 'album' => 'Stock', 'genre' => 'Electronic', 'country' => 'BR', 'source' => 'wikimedia'],
    // Liniker next in queue
    ['title' => 'Zero', 'artist' => 'Liniker', 'album' => 'Indigo', 'genre' => 'MPB', 'country' => 'BR', 'source' => 'itunes_preview'],
]));

file_put_contents($tmp . '/video_discovery_state.json', json_encode([
    'phase'            => 'brazilian',
    'quota_date'       => polaris_video_quota_date(),
    'quota_used_today' => 8915,
    'br_processed'     => 131,
    'intl_processed'   => 0,
    'intl_locked'      => true,
    'next_artist'      => 'Liniker',
]));
file_put_contents($tmp . '/videos_index.json', json_encode([
    ['video_id' => 'WS1', 'title' => 'Wesley Safadão - Camarote', 'channel' => 'Som Livre', 'artist' => 'Wesley Safadão', 'verification_status' => 'official_confirmed', 'audit_status' => 'approved'],
]));

// 1. Offline multi-signal audit
$a1 = polaris_video_identity_audit($tmp, null, false);
assert($a1['zero_youtube_quota_used'] === true && $a1['quota_used_today'] === 8915, 'Zero YouTube quota');
assert($a1['brazilian_artist_confirmed'] === 1, 'Wesley Safadão confirmed by multi-signal corroboration');
assert($a1['composer_or_producer_count'] === 2, 'Kevin MacLeod & Alexi Action -> composer_or_producer');
assert($a1['needs_manual_review'] === 2, 'Generic Store Artist & Marcel coenders remain in review');
assert($a1['br_processed'] === 131 && $a1['intl_processed'] === 0 && $a1['intl_locked'] === true, 'Counters & lock preserved');
assert($a1['next_artist'] === 'Liniker', 'Next artist Liniker preserved');

// 2. MusicBrainz enrichment corroborates Marcel coenders (NL) and updates previous_class history
$mockMb = function (string $url): array {
    if (stripos($url, 'Marcel') !== false) {
        return ['artists' => [['id' => 'mb-marcel-1', 'name' => 'Marcel coenders', 'country' => 'NL', 'type' => 'Person']]];
    }
    return ['artists' => []];
};
$a2 = polaris_video_identity_audit($tmp, $mockMb, true, 20);
assert($a2['needs_manual_review'] === 1, 'Marcel coenders resolved via MusicBrainz, reducing review queue');
assert($a2['review_reduction_percent'] > 0, 'Review reduction percent positive');
$marcel = array_values(array_filter($a2['special_cases'], fn($x) => $x['name'] === 'Marcel coenders'))[0] ?? null;
assert($marcel && $marcel['identity_class'] === 'international_artist' && $marcel['origin_country'] === 'NL', 'Marcel coenders corroborated as NL');
assert(($marcel['previous_class'] ?? '') === 'needs_manual_review', 'Previous class history recorded');

array_map('unlink', glob($tmp . '/*'));
rmdir($tmp);

echo "Order 38.9 Identity Enrichment & Corroboration Tests OK\n";
