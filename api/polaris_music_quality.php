<?php
/**
 * Polaris Music - Catalog Quality Report & Metadata Enrichment (Order 28)
 *
 * Audits dates, duplicates, missing artists, and release-type classifications,
 * and enriches undated tracks in small rate-limited batches without inventing data.
 */

require_once __DIR__ . '/polaris_music_catalog.php';

function polaris_quality_report(string $dataDir, array $tracks): array
{
    $dated = 0; $undated = 0; $missingArtist = 0; $misclassified = 0;
    $artistKeys = []; $albumKeys = [];

    foreach ($tracks as $t) {
        $rd = trim($t['release_date'] ?? '');
        if ($rd !== '' && strtotime($rd) !== false) $dated++;
        else $undated++;

        $art = trim($t['artist'] ?? '');
        if ($art === '' || $art === 'Artista') {
            $missingArtist++;
        } else {
            $ak = polaris_lower($art);
            $artistKeys[$ak] = $artistKeys[$ak] ?? [];
            $artistKeys[$ak][$art] = true;
        }

        $alb = trim($t['album'] ?? '');
        if ($alb !== '' && $art !== '') {
            $alk = polaris_lower($alb . '|' . $art);
            $albumKeys[$alk] = $albumKeys[$alk] ?? [];
            $albumKeys[$alk][$alb] = true;
        }

        $rt = $t['release_type'] ?? '';
        $cnt = (int)($t['track_count'] ?? 0);
        if ($rt === 'album' && $cnt === 1) $misclassified++;
    }

    $dupArtists = count(array_filter($artistKeys, fn($v) => count($v) > 1));
    $dupAlbums  = count(array_filter($albumKeys, fn($v) => count($v) > 1));

    $logFile = $dataDir . '/enrich_log.json';
    $history = is_file($logFile) ? (json_decode((string)@file_get_contents($logFile), true) ?: []) : [];

    return [
        'total_tracks'           => count($tracks),
        'dated_count'            => $dated,
        'undated_count'          => $undated,
        'duplicate_artists'      => $dupArtists,
        'duplicate_albums'       => $dupAlbums,
        'missing_artist_count'   => $missingArtist,
        'empty_albums_count'     => 0,
        'misclassified_releases' => $misclassified,
        'enrichment_history'     => array_slice($history, 0, 10),
    ];
}

function polaris_enrich_batch(string $dataDir, callable $httpGetJson, int $limit = 15): array
{
    $indexFile = $dataDir . '/catalog_index.json';
    $logFile   = $dataDir . '/enrich_log.json';
    $tracks    = is_file($indexFile) ? (json_decode((string)@file_get_contents($indexFile), true) ?: []) : [];
    $before    = polaris_quality_report($dataDir, $tracks);

    $checked = 0; $enriched = 0; $nowIso = date('c');

    foreach ($tracks as &$t) {
        if ($checked >= $limit) break;
        if (trim($t['release_date'] ?? '') !== '' || ($t['source'] ?? '') === 'itunes_preview') continue;
        $title = trim($t['title'] ?? '');
        $artist = trim($t['artist'] ?? '');
        if ($title === '' || $artist === '' || $artist === 'Acervo Aberto') continue;

        $checked++;
        $url = 'https://itunes.apple.com/search?term=' . urlencode($artist . ' ' . $title) . '&media=music&entity=song&limit=3&country=BR';
        $res = $httpGetJson($url, 6);
        if (!is_array($res) || empty($res['results'])) continue;

        foreach ($res['results'] as $cand) {
            $ct = polaris_lower(trim($cand['trackName'] ?? ''));
            $ca = polaris_lower(trim($cand['artistName'] ?? ''));
            if ($ct === polaris_lower($title) && ($ca === polaris_lower($artist) || str_contains($ca, polaris_lower($artist)))) {
                $rd = !empty($cand['releaseDate']) ? substr($cand['releaseDate'], 0, 10) : '';
                if ($rd !== '') {
                    $t['release_date']    = $rd;
                    $t['date_source']     = 'itunes_match';
                    $t['date_confidence'] = 'high';
                    $t['updated_at']      = $nowIso;
                    $cnt = (int)($cand['trackCount'] ?? 0);
                    if ($cnt > 0) {
                        $t['track_count']  = $cnt;
                        $t['release_type'] = $cnt === 1 ? 'single' : ($cnt <= 6 ? 'ep' : 'album');
                    }
                    $enriched++;
                    break;
                }
            }
        }
    }
    unset($t);

    @file_put_contents($indexFile, json_encode($tracks, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    $after = polaris_quality_report($dataDir, $tracks);

    $logs = is_file($logFile) ? (json_decode((string)@file_get_contents($logFile), true) ?: []) : [];
    array_unshift($logs, ['run_at' => $nowIso, 'checked' => $checked, 'enriched' => $enriched]);
    @file_put_contents($logFile, json_encode(array_slice($logs, 0, 20), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));

    return ['checked' => $checked, 'enriched' => $enriched, 'before' => $before, 'after' => $after];
}
