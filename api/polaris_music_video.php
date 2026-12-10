<?php
/**
 * Polaris Music Vídeos 2.0 - YouTube Data API v3 Adapter (Order 38)
 *
 * Uses YOUTUBE_API_KEY exclusively from server environment variables.
 * Classifies official, live, acoustic, lyric video, and cover formats;
 * deduplicates results; handles quota/invalid-key errors; and never
 * presents demo videos as real search results.
 */

function polaris_video_classify_format(string $title, string $channel): string
{
    $hay = $title . ' ' . $channel;
    if (preg_match('/\b(ao vivo|live|show|turn[êe])\b/iu', $hay)) {
        return 'ao_vivo';
    }
    if (preg_match('/\b(ac[úu]stico|acoustic|unplugged)\b/iu', $hay)) {
        return 'acustico';
    }
    if (preg_match('/\b(lyric|letra)\b/iu', $hay)) {
        return 'lyric_video';
    }
    if (preg_match('/\b(cover)\b/iu', $hay)) {
        return 'cover';
    }
    if (preg_match('/\b(official|oficial|vevo|topic)\b/iu', $hay)) {
        return 'oficial';
    }
    return 'outros';
}

function polaris_video_search(string $query, callable $httpGetJson, int $timeout = 8, string $formatFilter = 'all'): array
{
    $apiKey = getenv('YOUTUBE_API_KEY') ?: (defined('YOUTUBE_API_KEY') ? (string)YOUTUBE_API_KEY : '');
    $q = trim($query);

    if ($apiKey === '') {
        return [
            'ok'             => true,
            'key_configured' => false,
            'message'        => 'YOUTUBE_API_KEY não configurada no servidor. Configure a variável de ambiente YOUTUBE_API_KEY para habilitar a busca dinâmica de videoclipes.',
            'setup_url'      => 'https://console.cloud.google.com/apis/library/youtube.googleapis.com',
            'videos'         => [],
        ];
    }

    $suffix = match ($formatFilter) {
        'ao_vivo'     => ' ao vivo live',
        'acustico'    => ' acústico acoustic',
        'lyric_video' => ' lyric video',
        default       => ' official music video',
    };
    $searchTerm = ($q !== '' ? $q : 'música brasileira') . $suffix;

    $url = 'https://www.googleapis.com/youtube/v3/search?' . http_build_query([
        'part'            => 'snippet',
        'type'            => 'video',
        'videoEmbeddable' => 'true',
        'maxResults'      => 16,
        'q'               => $searchTerm,
        'key'             => $apiKey,
    ]);

    $res = $httpGetJson($url, $timeout);
    if (!is_array($res)) {
        return [
            'ok'             => false,
            'key_configured' => true,
            'error'          => 'Falha ao consultar a YouTube Data API v3.',
            'videos'         => [],
        ];
    }

    if (!empty($res['error'])) {
        $reason = $res['error']['errors'][0]['reason'] ?? ($res['error']['message'] ?? 'apiError');
        $msg = str_contains((string)$reason, 'quota')
            ? 'Cota diária da YouTube Data API v3 atingida. Tente novamente mais tarde.'
            : 'Erro na YouTube Data API v3 (' . $reason . '). Verifique a chave configurada.';
        return [
            'ok'             => false,
            'key_configured' => true,
            'error'          => $msg,
            'videos'         => [],
        ];
    }

    $seen = [];
    $videos = [];
    foreach ($res['items'] ?? [] as $item) {
        $vid = $item['id']['videoId'] ?? '';
        if ($vid === '' || isset($seen[$vid])) {
            continue;
        }
        $seen[$vid] = true;
        $sn = $item['snippet'] ?? [];
        $title = html_entity_decode((string)($sn['title'] ?? 'Videoclipe'), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $channel = $sn['channelTitle'] ?? 'Canal Oficial';
        $fmt = polaris_video_classify_format($title, $channel);
        $isOfficial = ($fmt === 'oficial') || (bool)preg_match('/(vevo|oficial|official|records|music)/i', $channel);

        if ($formatFilter !== 'all' && $fmt !== $formatFilter) {
            continue;
        }

        $videos[] = [
            'video_id'            => $vid,
            'title'               => $title,
            'channel'             => $channel,
            'is_official_channel' => $isOfficial,
            'format_type'         => $fmt,
            'thumbnail'           => $sn['thumbnails']['high']['url'] ?? ($sn['thumbnails']['default']['url'] ?? ''),
            'source'              => 'YouTube Data API v3',
            'embeddable'          => true,
        ];
    }

    return [
        'ok'             => true,
        'key_configured' => true,
        'videos'         => $videos,
    ];
}

function polaris_video_for_track(string $artist, string $title, callable $httpGetJson, int $timeout = 8): array
{
    $artist = trim($artist);
    $title  = trim($title);
    if ($artist === '' || $title === '') {
        return ['ok' => false, 'error' => 'Artista e título são obrigatórios.', 'videos' => []];
    }
    $res = polaris_video_search($artist . ' ' . $title, $httpGetJson, $timeout, 'all');
    // Require artist/title relevance when results are returned
    if (!empty($res['videos'])) {
        $tLow = strtolower($title);
        $aLow = strtolower($artist);
        $matched = array_values(array_filter($res['videos'], function ($v) use ($tLow, $aLow) {
            $hay = strtolower(($v['title'] ?? '') . ' ' . ($v['channel'] ?? ''));
            return str_contains($hay, $tLow) || str_contains($hay, $aLow);
        }));
        $res['videos'] = $matched;
    }
    return $res;
}
