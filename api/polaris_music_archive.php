<?php
/**
 * Polaris Music - Internet Archive Open Source / Netlabels Audio Adapter
 *
 * Queries archive.org advancedsearch for Creative Commons / Public Domain
 * full-length audio tracks. Streams directly from archive.org CDN without
 * downloading or storing audio files locally.
 */

function polaris_archive_search(string $query, string $genre, callable $httpGetJson, callable $validateUrl, int $timeout = 10, int $rows = 50, int $page = 1): array
{
    $term = trim($query !== '' ? $query : ($genre !== '' ? $genre : 'music'));
    $qStr = 'mediatype:audio AND (collection:opensource_audio OR collection:netlabels) AND format:"VBR MP3" AND (' . $term . ')';

    $url = 'https://archive.org/advancedsearch.php?' . http_build_query([
        'q'      => $qStr,
        'fl[]'   => 'identifier',
        'rows'   => $rows,
        'page'   => $page,
        'output' => 'json',
    ]);
    // Also request title, creator, licenseurl
    $url = 'https://archive.org/advancedsearch.php?q=' . urlencode($qStr)
         . '&fl[]=identifier&fl[]=title&fl[]=creator&fl[]=licenseurl&fl[]=subject'
         . '&rows=' . $rows . '&page=' . $page . '&output=json';

    $res = $httpGetJson($url, $timeout);
    if (!is_array($res) || empty($res['response']['docs'])) {
        return [];
    }

    $tracks = [];
    foreach ($res['response']['docs'] as $doc) {
        $id = $doc['identifier'] ?? '';
        if ($id === '') {
            continue;
        }
        $title = is_array($doc['title'] ?? null) ? ($doc['title'][0] ?? $id) : ($doc['title'] ?? $id);
        $artist = is_array($doc['creator'] ?? null) ? ($doc['creator'][0] ?? 'Acervo Aberto') : ($doc['creator'] ?? 'Acervo Aberto');
        $license = is_array($doc['licenseurl'] ?? null) ? ($doc['licenseurl'][0] ?? 'Creative Commons / Domínio Público') : ($doc['licenseurl'] ?? 'Creative Commons / Domínio Público');

        // Archive.org metadata endpoint resolves exact playable MP3 filename;
        // for fast catalog indexing we use the standard archive.org/download/{id}/{id}_vbr.mp3 or metadata lookup on play.
        $streamUrl = 'https://archive.org/download/' . rawurlencode($id) . '/' . rawurlencode($id) . '_64kb.mp3';
        $val = $validateUrl($streamUrl);
        if (empty($val['valid'])) {
            continue;
        }

        $tracks[] = [
            'id'               => 'archive-' . $id,
            'archive_id'       => $id,
            'title'            => $title,
            'artist'           => $artist,
            'album'            => 'Internet Archive',
            'genre'            => $genre !== '' ? $genre : 'Independente',
            'duration'         => 0,
            'cover'            => 'https://archive.org/services/img/' . rawurlencode($id),
            'stream_url'       => $val['url'],
            'license'          => $license,
            'source'           => 'archive',
            'source_label'     => 'Internet Archive (CC/PD)',
            'content_type'     => 'Música completa',
            'is_preview'       => false,
            'available'        => true,
            'download_allowed' => false,
            'download_reason'  => 'Verifique os termos individuais da licença Creative Commons na origem.',
            'country'          => 'INTL',
        ];
    }

    return $tracks;
}
