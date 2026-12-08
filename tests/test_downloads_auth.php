<?php
$base = 'http://127.0.0.1:8095/api/polaris_music.php';

function dl_check(string $base, string $source, string $url): array {
    $ctx = stream_context_create([
        'http' => [
            'method'        => 'POST',
            'header'        => "Content-Type: application/json\r\n",
            'content'       => json_encode(['source' => $source, 'stream_url' => $url]),
            'ignore_errors' => true,
        ],
    ]);
    $raw = @file_get_contents("$base?action=download_authorize", false, $ctx);
    return $raw ? (json_decode($raw, true) ?: []) : [];
}

$indie  = dl_check($base, 'indie', 'https://www.soundhelix.com/examples/mp3/SoundHelix-Song-1.mp3');
$itunes = dl_check($base, 'itunes_preview', 'https://audio-ssl.itunes.apple.com/preview.m4a');
$yt     = dl_check($base, 'youtube', 'https://www.youtube.com/watch?v=jfKfPfyJRdk');
$radio  = dl_check($base, 'radio', 'https://8522.brasilstream.com.br/stream');

assert($indie['allowed'] === true, 'Indie must be allowed');
assert($itunes['allowed'] === false, 'iTunes preview must be blocked');
assert($yt['allowed'] === false, 'YouTube must be blocked');
assert($radio['allowed'] === false, 'Radio must be blocked');

echo "Orders 14-15 Download Authorization Matrix OK\n";
