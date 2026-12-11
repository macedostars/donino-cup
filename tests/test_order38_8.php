<?php
declare(strict_types=1);

require_once __DIR__ . '/../api/polaris_music_video_indexer.php';

$tmp = sys_get_temp_dir() . '/polaris_order38_8_' . uniqid();
mkdir($tmp, 0777, true);
putenv('YOUTUBE_API_KEY='); // Ensure zero YouTube API dependency

file_put_contents($tmp . '/catalog_index.json', json_encode([
    // Confirmed BR (MPB + 2 albums)
    ['title' => 'Zero (Ao Vivo)', 'artist' => 'Liniker', 'album' => 'Indigo Borboleta', 'genre' => 'MPB', 'country' => 'BR', 'source' => 'itunes_preview'],
    ['title' => 'Coração', 'artist' => 'Liniker', 'album' => 'Caju (Ao Vivo)', 'genre' => 'MPB', 'country' => 'BR', 'source' => 'itunes_preview'],
    // Candidate BR (1 single, no album)
    ['title' => 'Nova Voz', 'artist' => 'Cantor Local', 'album' => '', 'genre' => 'Sertanejo', 'country' => 'BR', 'source' => 'audius'],
    // Storefront BR only without BR genre -> needs_manual_review
    ['title' => 'Pop Song', 'artist' => 'Loja BR Only', 'album' => 'Pop 2024', 'genre' => 'Pop', 'country' => 'BR', 'source' => 'itunes_preview'],
    // Special overlap cases
    ['title' => 'Bach', 'artist' => 'Wikimedia Commons', 'album' => '', 'genre' => 'Pop', 'country' => 'BR', 'source' => 'wikimedia'],
    ['title' => 'Bach US', 'artist' => 'Wikimedia Commons', 'album' => '', 'genre' => 'Classical', 'country' => 'US', 'source' => 'wikimedia'],
    ['title' => 'Phonk', 'artist' => 'Infraction - No Copyright Music', 'album' => 'NCS', 'genre' => 'Pop', 'country' => 'BR', 'source' => 'audius'],
    ['title' => 'Phonk US', 'artist' => 'Infraction - No Copyright Music', 'album' => 'NCS', 'genre' => 'Electronic', 'country' => 'US', 'source' => 'audius'],
    ['title' => 'Sneaky', 'artist' => 'Kevin MacLeod', 'album' => 'Royalty', 'genre' => 'Pop', 'country' => 'BR', 'source' => 'archive'],
    ['title' => 'Carefree', 'artist' => 'Kevin MacLeod', 'album' => 'Royalty', 'genre' => 'Soundtrack', 'country' => 'US', 'source' => 'archive'],
    ['title' => 'Action', 'artist' => 'Alexi Action', 'album' => 'Stock', 'genre' => 'Pop', 'country' => 'BR', 'source' => 'audius'],
    ['title' => 'Action US', 'artist' => 'Alexi Action', 'album' => 'Stock', 'genre' => 'Electronic', 'country' => 'US', 'source' => 'audius'],
    ['title' => 'Track A', 'artist' => 'Marcel coenders', 'album' => '', 'genre' => 'Pop', 'country' => 'BR', 'source' => 'wikimedia'],
    ['title' => 'Track B', 'artist' => 'Marcel coenders', 'album' => '', 'genre' => 'Instrumental', 'country' => 'NL', 'source' => 'wikimedia'],
    // Label
    ['title' => 'Sertanejo Mix', 'artist' => 'Work Show Gravadora', 'album' => 'Mix', 'genre' => 'Sertanejo', 'country' => 'BR', 'source' => 'itunes_preview'],
    // Pure international
    ['title' => 'Yellow', 'artist' => 'Coldplay', 'album' => 'Parachutes', 'genre' => 'Rock', 'country' => 'GB', 'source' => 'itunes_preview'],
]));

file_put_contents($tmp . '/video_discovery_state.json', json_encode([
    'phase'            => 'brazilian',
    'quota_date'       => polaris_video_quota_date(),
    'quota_used_today' => 8915,
    'br_processed'     => 131,
    'intl_processed'   => 0,
    'intl_locked'      => true,
    'next_artist'      => 'Liniker',
    'br_intl_overlap'  => 5,
]));
file_put_contents($tmp . '/videos_index.json', json_encode([
    ['video_id' => 'V1', 'title' => 'Liniker - Zero', 'artist' => 'Liniker', 'audit_status' => 'approved'],
]));

$audit = polaris_video_identity_audit($tmp);
assert($audit['ok'] === true && $audit['zero_youtube_quota_used'] === true, 'Zero YouTube quota used');
assert($audit['brazilian_artist_confirmed'] === 1, 'Liniker confirmed BR');
assert($audit['brazilian_artist_candidate'] === 1, 'Cantor Local candidate BR');
assert($audit['library_or_archive'] === 1, 'Wikimedia Commons -> library_or_archive');
assert($audit['production_channel'] === 1, 'Infraction -> production_channel');
assert($audit['composer_or_producer_count'] === 2, 'Kevin MacLeod & Alexi Action -> composer_or_producer');
assert($audit['label_or_distributor'] === 1, 'Work Show Gravadora -> label_or_distributor');
assert($audit['international_artist'] === 1, 'Coldplay -> international_artist');
assert($audit['needs_manual_review'] === 2, 'Loja BR Only & Marcel coenders -> needs_manual_review');
assert($audit['br_processed'] === 131 && $audit['intl_processed'] === 0 && $audit['intl_locked'] === true, 'Counters & lock preserved');
assert($audit['next_artist'] === 'Liniker' && $audit['quota_used_today'] === 8915, 'Next artist & quota preserved');

// Verify unknown_identity directly
$unk = polaris_video_classify_artist_identity('Unknown Artist', [], true, false);
assert($unk['identity_class'] === 'unknown_identity', 'Unknown Artist -> unknown_identity');

array_map('unlink', glob($tmp . '/*'));
rmdir($tmp);

echo "Order 38.8 Identity Qualification & Zero-Quota Audit Tests OK\n";
