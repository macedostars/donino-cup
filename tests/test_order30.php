<?php
require_once __DIR__ . '/../api/polaris_music_br.php';

$sample = [
    ['id' => '1', 'title' => 'Sosseguei', 'artist' => 'Jorge & Mateus', 'album' => 'Como. Sempre Feito. Nunca (Ao Vivo)', 'category' => 'Sertanejo', 'country' => 'BR', 'track_count' => 18, 'release_date' => '2016-02-12'],
    ['id' => '2', 'title' => 'Single BR', 'artist' => 'Anitta', 'album' => 'Envolver - Single', 'category' => 'Pop nacional', 'country' => 'BR', 'track_count' => 1, 'release_date' => '2021-11-11'],
    ['id' => '3', 'title' => 'Intl Track', 'artist' => 'Coldplay', 'album' => 'Parachutes (Deluxe)', 'category' => 'Rock', 'country' => 'GB', 'track_count' => 12, 'release_date' => '2000-07-10'],
];

assert(polaris_is_brazilian_track($sample[0]) === true, 'Sertanejo BR must be true');
assert(polaris_is_brazilian_track($sample[2]) === false, 'Coldplay GB Rock must be false');
assert(polaris_classify_album_edition($sample[0]['album'], 18) === 'live', 'Ao Vivo must be live');
assert(polaris_classify_album_edition($sample[2]['album'], 12) === 'deluxe', 'Deluxe must be deluxe');

$brStats = polaris_br_stats($sample);
assert($brStats['brazilian_artists'] === 2, 'Must have 2 BR artists');
assert($brStats['live_albums'] === 1 && $brStats['singles'] === 1, 'Must have 1 live album and 1 single');

echo "Order 30 Brazilian Discography & Albums Tests OK\n";
