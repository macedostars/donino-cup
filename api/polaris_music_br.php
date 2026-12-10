<?php
/**
 * Polaris Music - Brazilian Artists Discography & Albums Organizer (Order 30)
 *
 * Identifies Brazilian artists from verified catalog metadata (country BR/BRA or
 * Brazilian genres) and enriches real discographies (Albums, Live, Deluxe, EPs, Singles)
 * from iTunes BR without inventing data.
 */

require_once __DIR__ . '/polaris_music_catalog.php';

function polaris_is_brazilian_track(array $t): bool
{
    $c = strtoupper(trim($t['country'] ?? ''));
    if ($c === 'BR' || $c === 'BRA') {
        return true;
    }
    $g = polaris_lower(trim(($t['category'] ?? '') . ' ' . ($t['genre'] ?? '')));
    foreach (['sertanejo', 'funk brasileiro', 'pagode', 'samba', 'mpb', 'forró', 'pop nacional'] as $brg) {
        if (str_contains($g, $brg)) {
            return true;
        }
    }
    return false;
}

function polaris_classify_album_edition(string $albumName, int $trackCount = 0): string
{
    if (preg_match('/\b(deluxe|edi[çc][ãa]o especial|special edition)\b/i', $albumName)) {
        return 'deluxe';
    }
    if (preg_match('/\b(remaster|remastered)\b/i', $albumName)) {
        return 'remaster';
    }
    if (preg_match('/\b(ao vivo|live)\b/i', $albumName)) {
        return 'live';
    }
    if ($trackCount === 1 || str_contains(strtolower($albumName), 'single')) {
        return 'single';
    }
    if ($trackCount >= 2 && $trackCount <= 6) {
        return 'ep';
    }
    return 'album';
}

function polaris_build_albums_directory(array $tracks, string $q = '', string $artist = '', string $year = '', string $type = 'all'): array
{
    $albums = [];
    foreach ($tracks as $t) {
        $alb = trim($t['album'] ?? '');
        $art = trim($t['artist'] ?? '');
        if ($alb === '' || $art === '') continue;

        $k = polaris_lower($alb . '|' . $art);
        $cnt = (int)($t['track_count'] ?? 0);
        $edType = polaris_classify_album_edition($alb, $cnt);
        $rd = trim($t['release_date'] ?? '');
        $yr = $rd !== '' ? substr($rd, 0, 4) : '';

        if (!isset($albums[$k])) {
            $albums[$k] = [
                'name'         => $alb,
                'artist'       => $art,
                'cover'        => $t['cover'] ?? '',
                'genre'        => $t['genre'] ?? ($t['category'] ?? ''),
                'release_date' => $rd,
                'year'         => $yr,
                'edition_type' => $edType,
                'is_brazilian' => polaris_is_brazilian_track($t),
                'tracks'       => [],
            ];
        }
        $albums[$k]['tracks'][] = $t;
    }

    $list = array_values($albums);
    if ($q !== '') {
        $list = array_values(array_filter($list, fn($a) => stripos($a['name'] . ' ' . $a['artist'], $q) !== false));
    }
    if ($artist !== '') {
        $target = polaris_lower(trim($artist));
        $list = array_values(array_filter($list, fn($a) => polaris_lower($a['artist']) === $target));
    }
    if ($year !== '') {
        $list = array_values(array_filter($list, fn($a) => $a['year'] === $year));
    }
    if ($type !== '' && $type !== 'all') {
        $list = array_values(array_filter($list, fn($a) => $a['edition_type'] === $type));
    }

    usort($list, fn($a, $b) => strcmp($b['release_date'] ?? '', $a['release_date'] ?? ''));
    return $list;
}

function polaris_br_stats(array $tracks): array
{
    $brTracks = array_values(array_filter($tracks, fn($t) => polaris_is_brazilian_track($t)));
    $brArtists = polaris_build_artists_directory($brTracks);
    $brAlbums  = polaris_build_albums_directory($brTracks);

    $albums = 0; $live = 0; $deluxe = 0; $singles = 0; $eps = 0; $insufficient = 0;
    foreach ($brAlbums as $a) {
        if ($a['edition_type'] === 'live') $live++;
        elseif ($a['edition_type'] === 'deluxe') $deluxe++;
        elseif ($a['edition_type'] === 'single') $singles++;
        elseif ($a['edition_type'] === 'ep') $eps++;
        else $albums++;
        if (empty($a['release_date'])) $insufficient++;
    }

    return [
        'brazilian_artists'       => count($brArtists),
        'organized_discographies' => count(array_filter($brArtists, fn($a) => $a['track_count'] >= 2)),
        'albums'                  => $albums,
        'live_albums'             => $live,
        'deluxe_editions'         => $deluxe,
        'singles'                 => $singles,
        'eps'                     => $eps,
        'tracks_linked'           => count($brTracks),
        'insufficient_metadata'   => $insufficient,
    ];
}

function polaris_br_discography_enrich(string $dataDir, callable $httpGetJson, callable $validateUrl, int $artistLimit = 8): array
{
    $indexFile = $dataDir . '/catalog_index.json';
    $tracks = is_file($indexFile) ? (json_decode((string)@file_get_contents($indexFile), true) ?: []) : [];
    $before = polaris_br_stats($tracks);

    $seen = [];
    foreach ($tracks as $tr) {
        $sig = polaris_lower(trim(($tr['title'] ?? '') . '|' . ($tr['artist'] ?? '')));
        if ($sig !== '|') $seen[$sig] = true;
    }

    $brArtists = polaris_build_artists_directory(array_values(array_filter($tracks, fn($t) => polaris_is_brazilian_track($t))));
    $processed = 0; $added = 0; $nowIso = date('c');

    foreach ($brArtists as $art) {
        if ($processed >= $artistLimit) break;
        if ($art['track_count'] >= 8) continue;
        $processed++;

        $url = 'https://itunes.apple.com/search?term=' . urlencode($art['name']) . '&media=music&entity=song&limit=25&country=BR';
        $res = $httpGetJson($url, 6);
        if (!is_array($res) || empty($res['results'])) continue;

        foreach ($res['results'] as $item) {
            if (polaris_lower(trim($item['artistName'] ?? '')) !== polaris_lower($art['name'])) continue;
            $val = $validateUrl($item['previewUrl'] ?? '');
            if (empty($val['valid'])) continue;

            $title = $item['trackName'] ?? '';
            $sig = polaris_lower(trim($title . '|' . $art['name']));
            if ($title === '' || isset($seen[$sig])) continue;

            $seen[$sig] = true;
            $cnt = (int)($item['trackCount'] ?? 0);
            $alb = $item['collectionName'] ?? 'Single';
            $tracks[] = [
                'id'            => 'itunes-' . ($item['trackId'] ?? uniqid()),
                'title'         => $title,
                'artist'        => $art['name'],
                'album'         => $alb,
                'genre'         => $item['primaryGenreName'] ?? 'Música Brasileira',
                'duration'      => (int)round(($item['trackTimeMillis'] ?? 30000) / 1000),
                'track_count'   => $cnt,
                'track_number'  => (int)($item['trackNumber'] ?? 0),
                'release_date'  => !empty($item['releaseDate']) ? substr($item['releaseDate'], 0, 10) : '',
                'release_type'  => polaris_classify_album_edition($alb, $cnt),
                'added_at'      => $nowIso,
                'updated_at'    => $nowIso,
                'cover'         => str_replace('100x100bb', '400x400bb', $item['artworkUrl100'] ?? ''),
                'stream_url'    => $val['url'],
                'license'       => 'Prévia Oficial Autorizada (iTunes 30s)',
                'rights_status' => 'preview_only',
                'source'        => 'itunes_preview',
                'source_label'  => 'iTunes (Prévia 30s)',
                'content_type'  => 'Prévia oficial (30s)',
                'is_preview'    => true,
                'available'     => true,
                'country'       => 'BR',
            ];
            $added++;
        }
    }

    @file_put_contents($indexFile, json_encode($tracks, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    return ['processed_artists' => $processed, 'tracks_added' => $added, 'before' => $before, 'after' => polaris_br_stats($tracks)];
}
