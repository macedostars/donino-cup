<?php
require_once __DIR__ . '/../api/polaris_music_consolidation.php';

$tmpDir = sys_get_temp_dir() . '/polaris_order29_' . uniqid();
mkdir($tmpDir, 0755, true);
$sample = [
    ['id' => '1', 'title' => 'T1', 'artist' => 'Artist  One', 'album' => 'First LP'],
    ['id' => '2', 'title' => 'T2', 'artist' => 'artist one', 'album' => 'First LP'],
    ['id' => '3', 'title' => 'T3', 'artist' => 'Artist One', 'album' => 'First LP (Deluxe Edition)'],
];
file_put_contents($tmpDir . '/catalog_index.json', json_encode($sample));

$sim = polaris_consolidate_catalog($tmpDir, true);
assert($sim['dry_run'] === true && $sim['confirmed_artist_merges'] === 1, 'Dry run must detect 1 artist merge');
assert($sim['backup_path'] === null, 'Dry run must not create backup');

$applied = polaris_consolidate_catalog($tmpDir, false);
assert($applied['dry_run'] === false && $applied['backup_path'] !== null, 'Apply must create backup');

$after = json_decode(file_get_contents($tmpDir . '/catalog_index.json'), true);
assert($after[0]['artist_id'] === $after[1]['artist_id'], 'Normalized artists must share artist_id');
assert(!empty($after[1]['artist_raw']), 'artist_raw must be preserved');
assert($after[2]['album'] === 'First LP (Deluxe Edition)', 'Deluxe edition must not be merged');

array_map('unlink', glob($tmpDir . '/*'));
rmdir($tmpDir);

echo "Order 29 Artist & Album Consolidation Tests OK\n";
