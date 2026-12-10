<?php
require_once __DIR__ . '/../api/polaris_music_catalog.php';

$sample = [
    ['id' => '1', 'title' => 'Recent Single', 'artist' => 'Artist A', 'album' => 'Recent Single', 'track_count' => 1, 'release_date' => date('Y-m-d', strtotime('-5 days')), 'genre' => 'Pop'],
    ['id' => '2', 'title' => 'Undated Track', 'artist' => 'Artist B', 'album' => 'Unknown', 'release_date' => '', 'genre' => 'Rock'],
    ['id' => '3', 'title' => 'Old Album Track', 'artist' => 'Artist A', 'album' => 'First LP', 'track_count' => 10, 'release_date' => '2020-05-01', 'genre' => 'Pop'],
];

$recent7 = polaris_filter_releases_by_period($sample, '7d');
assert(count($recent7) === 1 && $recent7[0]['id'] === '1', 'Only 7d dated track should appear');

$artists = polaris_build_artists_directory($sample, '', 'A');
assert(count($artists) === 1 && $artists[0]['track_count'] === 2, 'Artist A must have 2 tracks');

$detail = polaris_artist_detail($sample, 'Artist A');
assert(count($detail['singles']) === 1 && count($detail['albums']) === 1, 'Artist A must have 1 single and 1 album');
assert($detail['bio'] === null, 'Bio must not be invented');

$smart = polaris_smart_search($sample, 'Artist A');
assert($smart['total'] === 2 && count($smart['artists']) === 1, 'Smart search must group tracks & artists');

echo "Order 26 Organization, Artists & Releases Tests OK\n";
