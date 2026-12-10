<?php
require_once __DIR__ . '/../api/polaris_music_consolidation.php';

$tmp = sys_get_temp_dir() . '/polaris_order31_' . uniqid();
mkdir($tmp, 0755, true);

$target = [['id' => 'p1', 'title' => 'Existing', 'artist' => 'Art 1', 'stream_url' => 'https://example.com/1.mp3']];
$source = [
    ['id' => 'p1', 'title' => 'Existing', 'artist' => 'Art 1', 'stream_url' => 'https://example.com/1.mp3', 'artist_id' => 'art_1'],
    ['id' => 'h2', 'title' => 'New Track', 'artist' => 'Gal Costa', 'stream_url' => 'https://example.com/2.mp3'],
    ['id' => 'bad', 'title' => 'Bad', 'artist' => 'X', 'stream_url' => 'javascript:alert(1)'],
];
file_put_contents($tmp . '/catalog_index.json', json_encode($target));
file_put_contents($tmp . '/homolog.json', json_encode($source));

$val = fn(string $u) => ['valid' => str_starts_with($u, 'https://'), 'url' => $u];

$r1 = polaris_merge_catalog_safe($tmp, $tmp . '/homolog.json', $val);
assert($r1['ok'] === true && $r1['backup_path'] !== null, 'Must create backup');
assert($r1['migrated_added'] === 1 && $r1['updated_count'] === 1 && $r1['rejected_count'] === 1, 'First sync counts mismatch');

// Second run must be idempotent
$r2 = polaris_merge_catalog_safe($tmp, $tmp . '/homolog.json', $val);
assert($r2['migrated_added'] === 0 && $r2['duplicates_discarded'] === 2, 'Second sync must be idempotent');

array_map('unlink', glob($tmp . '/*'));
rmdir($tmp);

echo "Order 31 Idempotent Catalog Sync Tests OK\n";
