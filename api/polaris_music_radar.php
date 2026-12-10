<?php
/**
 * Polaris Music - Radar de Lançamentos & Real Internal Rankings (Order 27)
 *
 * Discovers real dated releases from iTunes & Audius Trending, maintains
 * cron-safe telemetry in radar_state.json, and aggregates real internal
 * playback counts without fabricating popularity.
 */

require_once __DIR__ . '/polaris_music_catalog.php';

function polaris_radar_summary(array $tracks): array
{
    $now = time();
    $todayStr = date('Y-m-d', $now);
    $c7 = $now - 7 * 86400;
    $c30 = $now - 30 * 86400;
    $c90 = $now - 90 * 86400;

    $today = 0; $d7 = 0; $d30 = 0; $d90 = 0; $undated = 0;
    $albums = 0; $singles = 0; $eps = 0;
    $artists = [];

    foreach ($tracks as $t) {
        $rt = polaris_infer_release_type($t);
        if ($rt === 'single') $singles++;
        elseif ($rt === 'ep') $eps++;
        elseif ($rt === 'album') $albums++;

        $art = polaris_lower(trim($t['artist'] ?? ''));
        if ($art !== '') $artists[$art] = true;

        $rd = trim($t['release_date'] ?? '');
        if ($rd === '') {
            $undated++;
            continue;
        }
        $ts = strtotime($rd);
        if ($ts === false) {
            $undated++;
            continue;
        }
        if (date('Y-m-d', $ts) === $todayStr) $today++;
        if ($ts >= $c7) $d7++;
        if ($ts >= $c30) $d30++;
        if ($ts >= $c90) $d90++;
    }

    return [
        'today'                    => $today,
        'last_7_days'              => $d7,
        'last_30_days'             => $d30,
        'last_90_days'             => $d90,
        'undated_count'            => $undated,
        'albums_count'             => $albums,
        'singles_count'            => $singles,
        'eps_count'                => $eps,
        'artists_with_discography' => count($artists),
    ];
}

function polaris_internal_rankings(string $dataDir): array
{
    $trackCounts = [];
    $artistCounts = [];
    $files = @glob($dataDir . '/library_*.json') ?: [];

    foreach ($files as $f) {
        $lib = json_decode((string)@file_get_contents($f), true);
        if (!is_array($lib) || empty($lib['history'])) continue;
        foreach ($lib['history'] as $h) {
            if (($h['type'] ?? '') === 'radio' || empty($h['id'])) continue;
            $id = $h['id'];
            if (!isset($trackCounts[$id])) {
                $trackCounts[$id] = ['item' => $h, 'plays' => 0];
            }
            $trackCounts[$id]['plays']++;
            $art = trim($h['artist'] ?? '');
            if ($art !== '') {
                $artistCounts[$art] = ($artistCounts[$art] ?? 0) + 1;
            }
        }
    }

    uasort($trackCounts, fn($a, $b) => $b['plays'] <=> $a['plays']);
    arsort($artistCounts);

    return [
        'most_played_tracks'  => array_slice(array_values($trackCounts), 0, 12),
        'most_played_artists' => array_slice($artistCounts, 0, 12, true),
        'source_note'         => 'Dados reais agregados exclusivamente do histórico interno do Polaris Music.',
    ];
}

function polaris_radar_update(string $dataDir, callable $httpGetJson, callable $validateUrl): array
{
    $indexFile = $dataDir . '/catalog_index.json';
    $stateFile = $dataDir . '/radar_state.json';
    $existing  = is_file($indexFile) ? (json_decode((string)@file_get_contents($indexFile), true) ?: []) : [];

    $seen = [];
    foreach ($existing as $i => $tr) {
        $sig = polaris_lower(trim(($tr['title'] ?? '') . '|' . ($tr['artist'] ?? '')));
        if ($sig !== '|') $seen[$sig] = $i;
    }

    $found = 0; $newAdded = 0; $dups = 0; $errors = [];
    $nowIso = date('c');

    // 1. iTunes Top/Recent Songs (BR)
    $itunesUrl = 'https://itunes.apple.com/search?term=' . urlencode(date('Y')) . '&media=music&entity=song&limit=50&country=BR';
    $iRes = $httpGetJson($itunesUrl, 8);
    if (!is_array($iRes) || empty($iRes['results'])) {
        $errors['itunes'] = 'Sem resposta ou vazio';
    } else {
        foreach ($iRes['results'] as $item) {
            $val = $validateUrl($item['previewUrl'] ?? '');
            if (empty($val['valid'])) continue;
            $found++;
            $title = $item['trackName'] ?? 'Sem título';
            $artist = $item['artistName'] ?? 'Artista';
            $sig = polaris_lower(trim($title . '|' . $artist));
            $rd = !empty($item['releaseDate']) ? substr($item['releaseDate'], 0, 10) : '';
            if (isset($seen[$sig])) {
                $dups++;
                $idx = $seen[$sig];
                if (empty($existing[$idx]['release_date']) && $rd !== '') {
                    $existing[$idx]['release_date'] = $rd;
                    $existing[$idx]['updated_at'] = $nowIso;
                }
                continue;
            }
            $seen[$sig] = count($existing);
            $cnt = (int)($item['trackCount'] ?? 0);
            $existing[] = [
                'id'            => 'itunes-' . ($item['trackId'] ?? uniqid()),
                'title'         => $title,
                'artist'        => $artist,
                'album'         => $item['collectionName'] ?? 'Single',
                'genre'         => $item['primaryGenreName'] ?? 'Pop',
                'duration'      => (int)round(($item['trackTimeMillis'] ?? 30000) / 1000),
                'track_count'   => $cnt,
                'release_date'  => $rd,
                'release_type'  => $cnt === 1 ? 'single' : (($cnt >= 2 && $cnt <= 6) ? 'ep' : 'album'),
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
                'country'       => $item['country'] ?? 'BR',
            ];
            $newAdded++;
        }
    }

    // 2. Audius Trending Weekly
    $aBase = getenv('AUDIUS_API_BASE') ?: 'https://discoveryprovider.audius.co/v1';
    $aUrl  = rtrim($aBase, '/') . '/tracks/trending?time=week&limit=30&app_name=StarsPolarisMusic';
    $aRes  = $httpGetJson($aUrl, 8);
    if (!is_array($aRes) || empty($aRes['data'])) {
        $errors['audius'] = 'Sem resposta ou vazio';
    } else {
        foreach ($aRes['data'] as $item) {
            if (empty($item['id'])) continue;
            $streamable = !isset($item['is_streamable']) || (bool)$item['is_streamable'];
            $sUrl = rtrim($aBase, '/') . '/tracks/' . urlencode((string)$item['id']) . '/stream?app_name=StarsPolarisMusic';
            $val = $validateUrl($sUrl);
            if (!$streamable || empty($val['valid'])) continue;
            $found++;
            $title = $item['title'] ?? 'Sem título';
            $artist = $item['user']['name'] ?? 'Artista Audius';
            $sig = polaris_lower(trim($title . '|' . $artist));
            $rd = !empty($item['release_date']) ? substr($item['release_date'], 0, 10) : '';
            if (isset($seen[$sig])) {
                $dups++;
                continue;
            }
            $seen[$sig] = count($existing);
            $existing[] = [
                'id'            => 'audius-' . $item['id'],
                'title'         => $title,
                'artist'        => $artist,
                'album'         => !empty($item['mood']) ? $item['mood'] : 'Single Audius',
                'genre'         => $item['genre'] ?? 'Eletrônica',
                'duration'      => (int)($item['duration'] ?? 180),
                'release_date'  => $rd,
                'release_type'  => 'single',
                'added_at'      => $nowIso,
                'updated_at'    => $nowIso,
                'cover'         => $item['artwork']['480x480'] ?? ($item['artwork']['150x150'] ?? ''),
                'stream_url'    => $val['url'],
                'license'       => 'Audius (Uso não comercial / conforme termos do artista)',
                'rights_status' => 'non_commercial',
                'source'        => 'audius',
                'source_label'  => 'Audius',
                'content_type'  => 'Música completa',
                'is_preview'    => false,
                'available'     => true,
                'country'       => 'INTL',
            ];
            $newAdded++;
        }
    }

    @file_put_contents($indexFile, json_encode($existing, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    $summary = polaris_radar_summary($existing);
    $state = [
        'last_run'             => $nowIso,
        'next_run'             => date('c', time() + 6 * 3600),
        'frequency'            => 'A cada 6 horas (cron)',
        'found_count'          => $found,
        'new_added'            => $newAdded,
        'duplicates_discarded' => $dups,
        'undated_skipped'      => $summary['undated_count'],
        'errors_by_source'     => $errors,
        'summary'              => $summary,
    ];
    @file_put_contents($stateFile, json_encode($state, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    return $state;
}
