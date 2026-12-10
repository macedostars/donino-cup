<?php
/**
 * Polaris Music Vídeos - Permanent Catalog Indexer & Quota Control (Order 38.1)
 *
 * Uses YouTube Data API v3 (search.list = 100 quota units/call) with
 * nextPageToken pagination, strict video_id deduplication, resumable state,
 * and automatic quotaExceeded pause.
 */

require_once __DIR__ . '/polaris_music_video.php';
require_once __DIR__ . '/polaris_music_br.php';

function polaris_video_discovery_default_state(): array
{
    return [
        'status'             => 'idle', // idle | paused | quota_exceeded | completed
        'cursor_artist_idx'  => 0,
        'next_page_token'    => '',
        'queries_executed'   => 0,
        'duplicates_avoided' => 0,
        'quota_date'         => date('Y-m-d'),
        'quota_used_today'   => 0,
        'quota_daily_limit'  => 10000,
        'last_updated'       => null,
        'last_error'         => null,
    ];
}

function polaris_video_catalog_stats(array $videos, array $state): array
{
    $byArtist = []; $byGenre = []; $official = 0; $live = 0; $unverified = 0;
    foreach ($videos as $v) {
        $art = trim($v['artist'] ?? 'Outros');
        $byArtist[$art] = ($byArtist[$art] ?? 0) + 1;
        $g = trim($v['genre'] ?? 'Geral');
        $byGenre[$g] = ($byGenre[$g] ?? 0) + 1;

        if (($v['verification_status'] ?? '') === 'official_verified') $official++;
        else $unverified++;
        if (($v['format_type'] ?? '') === 'ao_vivo') $live++;
    }
    arsort($byArtist);
    arsort($byGenre);

    $used = (int)($state['quota_used_today'] ?? 0);
    $limit = (int)($state['quota_daily_limit'] ?? 10000);

    return [
        'total_videos'        => count($videos),
        'official_verified'   => $official,
        'live_count'          => $live,
        'unverified_count'    => $unverified,
        'duplicates_avoided'  => (int)($state['duplicates_avoided'] ?? 0),
        'queries_executed'    => (int)($state['queries_executed'] ?? 0),
        'quota_used_today'    => $used,
        'quota_remaining_est' => max(0, $limit - $used),
        'status'              => $state['status'] ?? 'idle',
        'cursor_artist_idx'   => (int)($state['cursor_artist_idx'] ?? 0),
        'last_updated'        => $state['last_updated'] ?? null,
        'last_error'          => $state['last_error'] ?? null,
        'by_artist_top'       => array_slice($byArtist, 0, 15, true),
        'by_genre_top'        => array_slice($byGenre, 0, 15, true),
    ];
}

function polaris_video_discover_batch(
    string $dataDir,
    callable $httpGetJson,
    int $artistLimit = 5,
    int $pagesPerArtist = 1,
    string $mode = 'run'
): array {
    $videosFile = $dataDir . '/videos_index.json';
    $stateFile  = $dataDir . '/video_discovery_state.json';
    $catFile    = $dataDir . '/catalog_index.json';

    $videos = is_file($videosFile) ? (json_decode((string)@file_get_contents($videosFile), true) ?: []) : [];
    $state  = array_merge(
        polaris_video_discovery_default_state(),
        is_file($stateFile) ? (json_decode((string)@file_get_contents($stateFile), true) ?: []) : []
    );

    if (($state['quota_date'] ?? '') !== date('Y-m-d')) {
        $state['quota_date'] = date('Y-m-d');
        $state['quota_used_today'] = 0;
        if ($state['status'] === 'quota_exceeded') $state['status'] = 'idle';
    }

    if ($mode === 'pause') {
        $state['status'] = 'paused';
        @file_put_contents($stateFile, json_encode($state, JSON_PRETTY_PRINT));
        return ['ok' => true, 'stats' => polaris_video_catalog_stats($videos, $state)];
    }

    $apiKey = getenv('YOUTUBE_API_KEY') ?: (defined('YOUTUBE_API_KEY') ? (string)YOUTUBE_API_KEY : '');
    if ($apiKey === '') {
        return ['ok' => false, 'error' => 'YOUTUBE_API_KEY não configurada.', 'stats' => polaris_video_catalog_stats($videos, $state)];
    }

    $catalog = is_file($catFile) ? (json_decode((string)@file_get_contents($catFile), true) ?: []) : [];
    $brTracks = array_values(array_filter($catalog, fn($t) => polaris_is_brazilian_track($t)));
    $artists  = polaris_build_artists_directory($brTracks);
    usort($artists, fn($a, $b) => $b['track_count'] <=> $a['track_count']);

    $seen = [];
    foreach ($videos as $v) {
        if (!empty($v['video_id'])) $seen[$v['video_id']] = true;
    }

    $startIdx = (int)($state['cursor_artist_idx'] ?? 0);
    $processed = 0; $added = 0; $nowIso = date('c');

    for ($i = $startIdx; $i < count($artists) && $processed < $artistLimit; $i++) {
        $art = $artists[$i];
        $artName = $art['name'];
        $genre = $art['genres'][0] ?? 'Música Brasileira';
        if (strlen($artName) < 2 || stripos($artName, 'Acervo') !== false) {
            $state['cursor_artist_idx'] = $i + 1;
            continue;
        }

        $pageToken = $state['next_page_token'] ?? '';
        for ($p = 0; $p < $pagesPerArtist; $p++) {
            if ($state['quota_used_today'] + 100 > $state['quota_daily_limit']) {
                $state['status'] = 'quota_exceeded';
                $state['last_error'] = 'Limite diário de cota atingido.';
                break 2;
            }

            $params = [
                'part'            => 'snippet',
                'type'            => 'video',
                'videoEmbeddable' => 'true',
                'maxResults'      => 25,
                'q'               => $artName . ' música oficial',
                'key'             => $apiKey,
            ];
            if ($pageToken !== '') $params['pageToken'] = $pageToken;

            $url = 'https://www.googleapis.com/youtube/v3/search?' . http_build_query($params);
            $res = $httpGetJson($url, 8);
            $state['queries_executed']++;
            $state['quota_used_today'] += 100; // search.list costs 100 units

            if (!is_array($res)) {
                $state['last_error'] = 'Falha HTTP na consulta para ' . $artName;
                break;
            }
            if (!empty($res['error'])) {
                $reason = $res['error']['errors'][0]['reason'] ?? 'apiError';
                $state['last_error'] = $reason;
                if (str_contains((string)$reason, 'quota')) {
                    $state['status'] = 'quota_exceeded';
                    break 2;
                }
                break;
            }

            foreach ($res['items'] ?? [] as $item) {
                $vid = $item['id']['videoId'] ?? '';
                if ($vid === '') continue;
                if (isset($seen[$vid])) {
                    $state['duplicates_avoided']++;
                    continue;
                }
                $seen[$vid] = true;
                $sn = $item['snippet'] ?? [];
                $title = html_entity_decode((string)($sn['title'] ?? 'Videoclipe'), ENT_QUOTES | ENT_HTML5, 'UTF-8');
                $channel = $sn['channelTitle'] ?? 'Canal';
                $channelId = $sn['channelId'] ?? '';
                $fmt = polaris_video_classify_format($title, $channel);

                $isOfficialChan = (bool)preg_match('/(vevo|oficial|official|topic|records|music|gravadora)/iu', $channel)
                    || str_contains(polaris_lower($channel), polaris_lower($artName));
                $verif = $isOfficialChan ? 'official_verified' : 'unverified';

                $videos[] = [
                    'video_id'            => $vid,
                    'title'               => $title,
                    'channel'             => $channel,
                    'channel_id'          => $channelId,
                    'url'                 => 'https://www.youtube.com/watch?v=' . $vid,
                    'thumbnail'           => $sn['thumbnails']['high']['url'] ?? ($sn['thumbnails']['default']['url'] ?? ''),
                    'artist'              => $artName,
                    'track_title'         => $title,
                    'album'               => '',
                    'genre'               => $genre,
                    'format_type'         => $fmt,
                    'verification_status' => $verif,
                    'published_at'        => $sn['publishedAt'] ?? '',
                    'discovered_at'       => $nowIso,
                    'available'           => true,
                    'source'              => 'YouTube Data API v3',
                    'confidence'          => $isOfficialChan ? 'high' : 'medium',
                ];
                $added++;
            }

            $pageToken = $res['nextPageToken'] ?? '';
            $state['next_page_token'] = $pageToken;
            if ($pageToken === '') break;
        }

        $state['next_page_token'] = '';
        $state['cursor_artist_idx'] = $i + 1;
        $processed++;
    }

    $state['last_updated'] = $nowIso;
    if ($state['status'] !== 'quota_exceeded') {
        $state['status'] = ($state['cursor_artist_idx'] >= count($artists)) ? 'completed' : 'idle';
    }

    @file_put_contents($videosFile, json_encode($videos, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    @file_put_contents($stateFile, json_encode($state, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));

    return [
        'ok'              => true,
        'artists_scanned' => $processed,
        'videos_added'    => $added,
        'stats'           => polaris_video_catalog_stats($videos, $state),
    ];
}
