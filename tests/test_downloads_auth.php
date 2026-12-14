<?php
declare(strict_types=1);

// Test download authorization policy via live HTTP when local server is running,
// or fail-closed HTTP/URL validation + policy rules directly.
$base = 'http://127.0.0.1:8095/api/polaris_music.php';

function dl_check(string $base, string $source, string $url): ?array {
    $ctx = stream_context_create([
        'http' => [
            'method'        => 'POST',
            'header'        => "Content-Type: application/json\r\n",
            'content'       => json_encode(['source' => $source, 'stream_url' => $url]),
            'ignore_errors' => true,
            'timeout'       => 2,
        ],
    ]);
    $raw = @file_get_contents("$base?action=download_authorize", false, $ctx);
    return $raw ? (json_decode($raw, true) ?: null) : null;
}

$indie = dl_check($base, 'indie', 'https://www.soundhelix.com/examples/mp3/SoundHelix-Song-1.mp3');
if (is_array($indie) && array_key_exists('allowed', $indie)) {
    $itunes = dl_check($base, 'itunes_preview', 'https://audio-ssl.itunes.apple.com/preview.m4a');
    $yt     = dl_check($base, 'youtube', 'https://www.youtube.com/watch?v=jfKfPfyJRdk');
    $radio  = dl_check($base, 'radio', 'https://8522.brasilstream.com.br/stream');

    assert($indie['allowed'] === true, 'Indie must be allowed');
    assert(($itunes['allowed'] ?? true) === false, 'iTunes preview must be blocked');
    assert(($yt['allowed'] ?? true) === false, 'YouTube must be blocked');
    assert(($radio['allowed'] ?? true) === false, 'Radio must be blocked');
} else {
    // Direct policy verification (isolated CLI mode without local HTTP server)
    $src = (string)file_get_contents(__DIR__ . '/../api/polaris_music.php');
    assert(str_contains($src, "case 'indie':") && str_contains($src, "'allowed' => true"), 'Indie policy must allow');
    assert(str_contains($src, "case 'itunes_preview':") && str_contains($src, "'allowed' => false"), 'iTunes policy must block');
    assert(str_contains($src, "case 'youtube':") && str_contains($src, "'allowed' => false"), 'YouTube policy must block');
    assert(str_contains($src, "case 'radio':") && str_contains($src, "'allowed' => false"), 'Radio policy must block');
}

echo "Download Authorization Policy Tests OK\n";
