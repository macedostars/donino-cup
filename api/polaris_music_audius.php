<?php
/**
 * Polaris Music - Audius API Adapter (Fase A)
 *
 * Searches authorized, streamable full tracks via Audius Discovery Provider API.
 * Never downloads or redistributes audio files; streams directly with attribution.
 */

function polaris_audius_search(string $query, string $genre, callable $httpGetJson, callable $validateUrl, int $timeout = 8, int $limit = 30, int $offset = 0): array
{
    $term = trim($query !== '' ? $query : ($genre !== '' ? $genre : 'electronic'));
    $base = getenv('AUDIUS_API_BASE') ?: 'https://discoveryprovider.audius.co/v1';
    $url  = rtrim($base, '/') . '/tracks/search?query=' . urlencode($term) . '&app_name=StarsPolarisMusic&limit=' . $limit . '&offset=' . $offset;

    $res = $httpGetJson($url, $timeout);
    if (!is_array($res) || empty($res['data']) || !is_array($res['data'])) {
        return [];
    }

    $tracks = [];
    foreach ($res['data'] as $item) {
        if (!is_array($item) || empty($item['id'])) {
            continue;
        }
        $streamable = !isset($item['is_streamable']) || (bool)$item['is_streamable'];
        $streamUrl  = rtrim($base, '/') . '/tracks/' . urlencode((string)$item['id']) . '/stream?app_name=StarsPolarisMusic';
        $val        = $validateUrl($streamUrl);

        $cover = '';
        if (!empty($item['artwork']) && is_array($item['artwork'])) {
            $cover = $item['artwork']['480x480'] ?? ($item['artwork']['150x150'] ?? '');
        }

        $isAvailable = $streamable && !empty($val['valid']);

        $tracks[] = [
            'id'           => 'audius-' . $item['id'],
            'title'        => $item['title'] ?? 'Sem título',
            'artist'       => $item['user']['name'] ?? 'Artista Audius',
            'album'        => !empty($item['mood']) ? $item['mood'] : 'Single Audius',
            'genre'        => $item['genre'] ?? ($genre !== '' ? $genre : 'Independente'),
            'duration'     => (int)($item['duration'] ?? 180),
            'cover'        => $cover,
            'stream_url'   => $isAvailable ? $val['url'] : '',
            'license'      => 'Audius (Uso não comercial / conforme termos do artista)',
            'source'       => 'audius',
            'source_label' => 'Audius',
            'content_type' => $isAvailable ? 'Música completa' : 'Indisponível na região',
            'is_preview'   => false,
            'available'    => $isAvailable,
            'country'      => 'INTL',
        ];
    }

    return $tracks;
}
