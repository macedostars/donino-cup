<?php
require_once __DIR__ . '/../api/polaris_music_radar.php';

$sample = [
    ['id' => '1', 'title' => 'Today Single', 'artist' => 'Art1', 'album' => 'Today Single', 'track_count' => 1, 'release_date' => date('Y-m-d')],
    ['id' => '2', 'title' => 'Week Album', 'artist' => 'Art2', 'album' => 'LP 2026', 'track_count' => 10, 'release_date' => date('Y-m-d', strtotime('-3 days'))],
    ['id' => '3', 'title' => 'No Date', 'artist' => 'Art3', 'album' => 'EP', 'track_count' => 4, 'release_date' => ''],
];

$sum = polaris_radar_summary($sample);
assert($sum['today'] === 1, 'today must be 1');
assert($sum['last_7_days'] === 2, 'last_7_days must be 2');
assert($sum['undated_count'] === 1, 'undated_count must be 1');
assert($sum['singles_count'] === 1 && $sum['albums_count'] === 1 && $sum['eps_count'] === 1, 'Release types mismatch');
assert($sum['artists_with_discography'] === 3, 'Artists count must be 3');

echo "Order 27 Radar & Rankings Tests OK\n";
