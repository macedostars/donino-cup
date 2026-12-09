<?php
/**
 * Polaris Music - Lyrics Adapter (LRCLIB API)
 *
 * Fetches synchronized (LRC) or plain lyrics from lrclib.net without scraping
 * or storing copyrighted lyrics permanently.
 */

function polaris_lyrics_fetch(string $artist, string $title, callable $httpGetJson, int $timeout = 8): array
{
    $artist = trim($artist);
    $title  = trim($title);
    if ($artist === '' || $title === '') {
        return ['ok' => false, 'found' => false, 'message' => 'Artista e título são obrigatórios.'];
    }

    $url = 'https://lrclib.net/api/get?' . http_build_query([
        'artist_name' => $artist,
        'track_name'  => $title,
    ]);

    $res = $httpGetJson($url, $timeout);
    if (!is_array($res) || (empty($res['syncedLyrics']) && empty($res['plainLyrics']))) {
        return [
            'ok'      => true,
            'found'   => false,
            'synced'  => false,
            'message' => 'Letra não disponível para esta faixa.',
        ];
    }

    return [
        'ok'           => true,
        'found'        => true,
        'synced'       => !empty($res['syncedLyrics']),
        'syncedLyrics' => $res['syncedLyrics'] ?? '',
        'plainLyrics'  => $res['plainLyrics'] ?? '',
        'source'       => 'LRCLIB',
    ];
}
