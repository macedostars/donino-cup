<?php
/**
 * Polaris Music Video - YouTube Data API v3 Adapter (Order 12)
 *
 * Uses YOUTUBE_API_KEY exclusively from server environment variables.
 * Never downloads, extracts, or strips ads/controls from YouTube.
 */

function polaris_video_search(string $query, callable $httpGetJson, int $timeout = 8): array
{
    $apiKey = getenv('YOUTUBE_API_KEY') ?: '';
    $q = trim($query);

    if ($apiKey === '') {
        return [
            'ok'             => true,
            'key_configured' => false,
            'message'        => 'YOUTUBE_API_KEY não configurada no servidor. Exibindo videoclipes oficiais de demonstração.',
            'videos'         => [
                [
                    'video_id'   => 'jfKfPfyJRdk',
                    'title'      => 'lofi hip hop radio - beats to relax/study to',
                    'channel'    => 'Lofi Girl (Oficial)',
                    'thumbnail'  => 'https://i.ytimg.com/vi/jfKfPfyJRdk/hqdefault.jpg',
                    'source'     => 'YouTube Oficial (Embed)',
                    'embeddable' => true,
                ],
                [
                    'video_id'   => '5qap5aO4i9A',
                    'title'      => 'Lofi Hip Hop Beats - Instrumental',
                    'channel'    => 'Lofi Girl (Oficial)',
                    'thumbnail'  => 'https://i.ytimg.com/vi/5qap5aO4i9A/hqdefault.jpg',
                    'source'     => 'YouTube Oficial (Embed)',
                    'embeddable' => true,
                ],
            ],
        ];
    }

    $searchTerm = ($q !== '' ? $q : 'official music video') . ' official music video';
    $url = 'https://www.googleapis.com/youtube/v3/search?' . http_build_query([
        'part'            => 'snippet',
        'type'            => 'video',
        'videoEmbeddable' => 'true',
        'maxResults'      => 12,
        'q'               => $searchTerm,
        'key'             => $apiKey,
    ]);

    $res = $httpGetJson($url, $timeout);
    if (!is_array($res) || empty($res['items'])) {
        return [
            'ok'             => true,
            'key_configured' => true,
            'videos'         => [],
        ];
    }

    $videos = [];
    foreach ($res['items'] as $item) {
        $vid = $item['id']['videoId'] ?? '';
        if ($vid === '') {
            continue;
        }
        $sn = $item['snippet'] ?? [];
        $videos[] = [
            'video_id'   => $vid,
            'title'      => $sn['title'] ?? 'Videoclipe',
            'channel'    => $sn['channelTitle'] ?? 'Canal Oficial',
            'thumbnail'  => $sn['thumbnails']['high']['url'] ?? ($sn['thumbnails']['default']['url'] ?? ''),
            'source'     => 'YouTube Data API v3',
            'embeddable' => true,
        ];
    }

    return [
        'ok'             => true,
        'key_configured' => true,
        'videos'         => $videos,
    ];
}
