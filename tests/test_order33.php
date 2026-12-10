<?php
require_once __DIR__ . '/../api/polaris_music_2_0.php';

$lib = polaris_2_0_normalize_library(['favorites_tracks' => [['id' => '1', 'genre' => 'Sertanejo', 'artist' => 'Jorge & Mateus']]]);
assert(isset($lib['favorites_albums']) && isset($lib['favorites_artists']), 'Library 2.0 keys must exist');

$catalog = [
    ['id' => '1', 'title' => 'Already Heard', 'artist' => 'Jorge & Mateus', 'genre' => 'Sertanejo'],
    ['id' => '2', 'title' => 'New Rec', 'artist' => 'Jorge & Mateus', 'genre' => 'Sertanejo'],
    ['id' => '3', 'title' => 'Other Genre', 'artist' => 'X', 'genre' => 'Metal'],
];
$recs = polaris_2_0_personalized_recommendations($catalog, $lib, 5);
assert(count($recs) === 1 && $recs[0]['id'] === '2', 'Recommendations must match user genre/artist and exclude already played');

echo "Order 33 Polaris Music 2.0 Tests OK\n";
