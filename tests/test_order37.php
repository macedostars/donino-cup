<?php
require_once __DIR__ . '/../api/polaris_music_discovery_2_0.php';

$sample = [
    ['id' => '1', 'title' => 'Musica 1', 'artist' => 'Jorge & Mateus', 'album' => 'Alb 2020', 'category' => 'Sertanejo', 'genre' => 'Sertanejo Universitário', 'country' => 'BR', 'track_count' => 12, 'release_date' => '2020-01-01'],
    ['id' => '2', 'title' => 'Feat Especial (feat. Jorge & Mateus)', 'artist' => 'Marília Mendonça', 'album' => 'Todos os Cantos', 'category' => 'Sertanejo', 'genre' => 'Sertanejo', 'country' => 'BR', 'track_count' => 10, 'release_date' => '2019-05-01'],
    ['id' => '3', 'title' => 'Sem Data', 'artist' => 'Artista Sem Data', 'album' => 'Single', 'category' => 'Pop', 'genre' => 'Pop', 'country' => 'US', 'track_count' => 1, 'release_date' => ''],
];

$prof = polaris_discovery_artist_profile($sample, 'Jorge & Mateus');
assert(count($prof['collaborations']) === 1 && $prof['collaborations'][0]['id'] === '2', 'Must find collaboration');
assert($prof['discography_status'] === 'completa', 'Jorge & Mateus must be completa');

$profInc = polaris_discovery_artist_profile($sample, 'Artista Sem Data');
assert($profInc['discography_status'] === 'incompleta', 'Undated single-only artist must be incompleta');

$ov = polaris_discovery_overview($sample);
assert(count($ov['brazilian_featured_artists']) === 2, 'Must list 2 BR artists');
assert($ov['genres_tree'][0]['category'] === 'Sertanejo', 'Top genre must be Sertanejo');

echo "Order 37 Polaris Discovery 2.0 Tests OK\n";
