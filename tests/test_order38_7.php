<?php
declare(strict_types=1);

require_once __DIR__ . '/../api/polaris_music_video_indexer.php';

$tmp = sys_get_temp_dir() . '/polaris_order38_7_' . uniqid();
mkdir($tmp, 0777, true);
putenv('YOUTUBE_API_KEY=TEST_KEY');

file_put_contents($tmp . '/catalog_index.json', json_encode([
    ['title' => 'Meu Abrigo', 'artist' => 'Melim', 'album' => 'Melim', 'genre' => 'Pop nacional', 'country' => 'BR'],
    ['title' => 'Zero', 'artist' => 'Liniker', 'album' => 'Indigo Borboleta Anil', 'genre' => 'MPB', 'country' => 'BR'],
    ['title' => 'Sneaky Snitch', 'artist' => 'Kevin MacLeod', 'album' => 'Royalty Free', 'genre' => 'Pop nacional', 'country' => 'BR'],
    ['title' => 'Carefree', 'artist' => 'Kevin MacLeod', 'album' => 'Royalty Free US', 'genre' => 'Soundtrack', 'country' => 'US'],
    ['title' => 'Infiel', 'artist' => 'Marília Mendonça', 'album' => 'Todos os Cantos', 'genre' => 'Sertanejo', 'country' => 'BR'],
    ['title' => 'Yellow', 'artist' => 'Coldplay', 'album' => 'Parachutes', 'genre' => 'Rock', 'country' => 'GB'],
]));

// Simulate Kevin MacLeod & Melim & Marilia Mendonca scanned from brazilian queue
file_put_contents($tmp . '/video_discovery_state.json', json_encode([
    'phase'            => 'brazilian',
    'quota_timezone'   => 'America/Los_Angeles',
    'quota_date'       => polaris_video_quota_date(),
    'quota_used_today' => 8915,
    'scanned_artists'  => [
        'kevin macleod'    => '2026-12-11T12:10:00-03:00',
        'marilia mendonca' => '2026-12-11T12:11:00-03:00',
        'melim'            => '2026-12-11T12:12:00-03:00',
    ],
    'queries_history' => [
        ['q' => 'Kevin MacLeod música oficial', 'at' => '2026-12-11T12:10:00-03:00'],
        ['q' => 'Marília Mendonça música oficial', 'at' => '2026-12-11T12:11:00-03:00'],
        ['q' => 'Melim música oficial', 'at' => '2026-12-11T12:12:00-03:00'],
    ],
]));
file_put_contents($tmp . '/videos_index.json', json_encode([]));

$rec = polaris_video_reconcile_counters($tmp, false);
assert($rec['ok'] === true, 'Reconcile ok');
assert($rec['stats']['br_processed'] === 3, '3 BR processed (Kevin MacLeod, Marília Mendonça, Melim)');
assert($rec['stats']['intl_processed'] === 0, '0 Intl processed despite Kevin MacLeod overlap!');
assert($rec['stats']['br_intl_overlap'] === 1, '1 overlapping artist (Kevin MacLeod)');
assert(in_array('Kevin MacLeod', $rec['stats']['br_intl_overlap_sample'], true), 'Kevin MacLeod listed in overlap sample');
assert($rec['stats']['br_remaining'] === 1, '1 BR remaining (Liniker)');
assert($rec['stats']['intl_remaining'] === 2, '2 Intl remaining');
assert($rec['stats']['next_artist'] === 'Liniker', 'Next BR artist is Liniker');
assert($rec['stats']['last_artist_processed'] === 'Melim', 'Last processed is Melim');
assert($rec['stats']['intl_locked'] === true, 'International locked');
assert($rec['stats']['quota_timezone'] === 'America/Los_Angeles', 'Uses API Pacific Time quota cycle');

// Accent equivalence check: Marilia Mendonca vs Marília Mendonça
assert(polaris_video_normalize('Marília Mendonça') === polaris_video_normalize('Marilia Mendonca'), 'Accent normalization matches');

// Strict quota refusal when remaining batch quota (85) < 100
$refused = polaris_video_discover_batch($tmp, fn() => [], 1, 1, 'run', [], false, true);
assert($refused['ok'] === false && $refused['actual_quota_cost'] === 0, 'Refuses batch when quota insufficient');

putenv('YOUTUBE_API_KEY=');
array_map('unlink', glob($tmp . '/*'));
rmdir($tmp);

echo "Order 38.7 Queue-Origin Counters, Overlap & PT Quota Tests OK\n";
