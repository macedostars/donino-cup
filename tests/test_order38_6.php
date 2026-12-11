<?php
declare(strict_types=1);

require_once __DIR__ . '/../api/polaris_music_video_indexer.php';

$tmp = sys_get_temp_dir() . '/polaris_order38_6_' . uniqid();
mkdir($tmp, 0777, true);
putenv('YOUTUBE_API_KEY=TEST_KEY');

file_put_contents($tmp . '/catalog_index.json', json_encode([
    ['title' => 'T1', 'artist' => 'Thiaguinho', 'album' => 'A1', 'genre' => 'Pagode', 'country' => 'BR'],
    ['title' => 'T2', 'artist' => 'Jorge Vercillo', 'album' => 'A2', 'genre' => 'MPB', 'country' => 'BR'],
    ['title' => 'T3', 'artist' => 'Coldplay', 'album' => 'A3', 'genre' => 'Rock', 'country' => 'GB'],
]));

file_put_contents($tmp . '/video_discovery_state.json', json_encode([
    'phase'           => 'brazilian',
    'quota_date'      => date('Y-m-d'),
    'quota_used_today'=> 8500, // only 500 left before 9000 safety cap
    'scanned_artists' => ['thiaguinho' => '2026-12-11T10:00:00-03:00'],
    'queries_history' => [['q' => 'Thiaguinho música oficial', 'at' => '2026-12-11T10:00:00-03:00']],
]));

file_put_contents($tmp . '/videos_index.json', json_encode([
    ['video_id' => 'TH1', 'title' => 'Thiaguinho - T1', 'artist' => 'Thiaguinho', 'audit_status' => 'approved', 'available' => true, 'availability_checked_at' => date('c')],
]));

// 1. Integrity Audit
$audit = polaris_video_integrity_audit($tmp);
assert($audit['ok'] === true && $audit['total_scanned_artists'] === 1, '1 scanned artist');
assert($audit['br_processed'] === 1 && $audit['br_remaining'] === 1, '1 BR processed, 1 BR remaining');
assert($audit['outside_br_queue_count'] === 0 && $audit['repeated_queries_count'] === 0, 'No outside or repeated queries');
assert($audit['next_artist'] === 'Jorge Vercillo', 'Next artist is Jorge Vercillo');
assert($audit['intl_locked'] === true, 'International locked');

// 2. Strict quota pre-flight check (20 artists = 2000 units > 500 available)
$blocked = polaris_video_discover_batch($tmp, fn() => [], 20, 1, 'run', [], false, true);
assert($blocked['ok'] === false && str_contains($blocked['error'], 'insuficiente'), 'Refuses oversized batch when strictQuota=true');
assert($blocked['estimated_quota_cost'] === 2000 && $blocked['actual_quota_cost'] === 0, 'Zero actual cost when refused');

// 3. Safe 1-artist batch with 1 transient HTTP retry
$attempts = 0;
$retryHttp = function () use (&$attempts): ?array {
    $attempts++;
    if ($attempts === 1) return null; // transient failure
    return ['items' => [['id' => ['videoId' => 'JV1'], 'snippet' => ['title' => 'Jorge Vercillo - Ela Une Todas as Coisas', 'channelTitle' => 'Jorge Vercillo Oficial']]]];
};
$okBatch = polaris_video_discover_batch($tmp, $retryHttp, 1, 1, 'run', [], false, true);
assert($okBatch['ok'] === true && $okBatch['videos_added'] === 1, 'Succeeded after 1 transient retry');
assert($okBatch['actual_quota_cost'] === 200, 'Tracked 200 units actual cost for 2 HTTP attempts');

// 4. Availability recheck TTL (TH1 recently checked -> skipped; JV1 unchecked -> checked)
$availHttp = fn(): array => ['items' => [['id' => 'JV1', 'status' => ['embeddable' => true, 'privacyStatus' => 'public']]]];
$av = polaris_video_verify_availability($tmp, $availHttp, 50, 7);
assert($av['checked'] === 1 && $av['skipped_recently_checked'] === 1 && $av['quota_cost'] === 1, 'Skipped recently checked TH1, checked JV1 for 1 unit');

putenv('YOUTUBE_API_KEY=');
array_map('unlink', glob($tmp . '/*'));
rmdir($tmp);

echo "Order 38.6 Integrity, Quota Optimization & Availability Tests OK\n";
