<?php
/**
 * Polaris Music - Open Sources Adapters (Wikimedia Commons & ccMixter)
 * Plus strict per-track Creative Commons / Public Domain license classifier.
 *
 * Zero scraping, zero Freesound, zero unauthorized downloads.
 */

function polaris_classify_license(string $licenseUrl, string $shortName = ''): string
{
    $u = strtolower(trim($licenseUrl . ' ' . $shortName));
    if ($u === '') {
        return 'pending_verification';
    }
    if (str_contains($u, 'publicdomain/zero') || str_contains($u, 'cc0') || str_contains($u, 'publicdomain/mark') || str_contains($u, 'no known copyright')) {
        return 'public_domain_verified';
    }
    if (str_contains($u, '-nc') || str_contains($u, 'non-commercial') || str_contains($u, 'noncommercial')) {
        return 'non_commercial';
    }
    if (str_contains($u, 'by-sa')) {
        return 'commercial_sharealike';
    }
    if (str_contains($u, 'licenses/by') || str_contains($u, 'cc-by') || str_contains($u, 'cc by')) {
        return 'commercial_attribution';
    }
    return 'pending_verification';
}

function polaris_wikimedia_search(string $query, callable $httpGetJson, callable $validateUrl, int $timeout = 8, int $limit = 30, int $offset = 0): array
{
    $term = trim($query !== '' ? $query : 'music');
    $url = 'https://commons.wikimedia.org/w/api.php?' . http_build_query([
        'action'       => 'query',
        'generator'    => 'search',
        'gsrnamespace' => 6,
        'gsrsearch'    => 'filetype:audio ' . $term,
        'gsrlimit'     => $limit,
        'gsroffset'    => $offset,
        'prop'         => 'imageinfo',
        'iiprop'       => 'url|extmetadata|mime',
        'format'       => 'json',
    ]);

    $res = $httpGetJson($url, $timeout);
    if (!is_array($res) || empty($res['query']['pages'])) {
        return [];
    }

    $tracks = [];
    foreach ($res['query']['pages'] as $pageId => $page) {
        $ii = $page['imageinfo'][0] ?? null;
        if (!$ii || empty($ii['url'])) {
            continue;
        }
        $mime = strtolower($ii['mime'] ?? '');
        if (!str_contains($mime, 'audio') && !str_contains($mime, 'ogg') && !str_contains($mime, 'mpeg') && !str_contains($mime, 'flac')) {
            continue;
        }
        $val = $validateUrl($ii['url']);
        if (empty($val['valid'])) {
            continue;
        }

        $meta      = $ii['extmetadata'] ?? [];
        $licUrl    = strip_tags($meta['LicenseUrl']['value'] ?? '');
        $licShort  = strip_tags($meta['LicenseShortName']['value'] ?? '');
        $artist    = trim(strip_tags($meta['Artist']['value'] ?? 'Wikimedia Commons'));
        $rawTitle  = preg_replace('/^File:/i', '', $page['title'] ?? ('Audio ' . $pageId));
        $title     = preg_replace('/\.(ogg|oga|mp3|flac|wav)$/i', '', $rawTitle);
        $rights    = polaris_classify_license($licUrl, $licShort);

        $tracks[] = [
            'id'               => 'wiki-' . $pageId,
            'title'            => trim($title),
            'artist'           => $artist !== '' ? mb_substr($artist, 0, 80) : 'Wikimedia Commons',
            'album'            => 'Wikimedia Commons',
            'genre'            => $term,
            'duration'         => 0,
            'cover'            => '',
            'stream_url'       => $val['url'],
            'license'          => $licShort ?: ($licUrl ?: 'Licença Wikimedia'),
            'license_url'      => $licUrl,
            'rights_status'    => $rights,
            'source'           => 'wikimedia',
            'source_label'     => 'Wikimedia Commons',
            'content_type'     => 'Música completa',
            'is_preview'       => false,
            'available'        => $rights !== 'blocked',
            'download_allowed' => false,
            'country'          => 'INTL',
        ];
    }

    return $tracks;
}

function polaris_ccmixter_search(string $query, callable $httpGetJson, callable $validateUrl, int $timeout = 8, int $limit = 30, int $offset = 0): array
{
    $term = trim($query !== '' ? $query : 'electronic');
    $url = 'https://ccmixter.org/api/query?' . http_build_query([
        'tags'   => strtolower(preg_replace('/\s+/', '_', $term)),
        'f'      => 'json',
        'limit'  => $limit,
        'offset' => $offset,
    ]);

    $res = $httpGetJson($url, $timeout);
    if (!is_array($res)) {
        return [];
    }

    $tracks = [];
    foreach ($res as $item) {
        if (!is_array($item) || empty($item['upload_id']) || empty($item['files'][0]['download_url'])) {
            continue;
        }
        $streamUrl = $item['files'][0]['download_url'];
        $val = $validateUrl($streamUrl);
        if (empty($val['valid'])) {
            continue;
        }
        $licUrl = $item['license_url'] ?? '';
        $licName = $item['license_name'] ?? 'Creative Commons';
        $rights = polaris_classify_license($licUrl, $licName);

        $tracks[] = [
            'id'               => 'ccmixter-' . $item['upload_id'],
            'title'            => $item['upload_name'] ?? 'Sem título',
            'artist'           => $item['user_real_name'] ?? ($item['user_name'] ?? 'ccMixter'),
            'album'            => 'ccMixter',
            'genre'            => $term,
            'duration'         => 0,
            'cover'            => '',
            'stream_url'       => $val['url'],
            'license'          => $licName,
            'license_url'      => $licUrl,
            'rights_status'    => $rights,
            'source'           => 'ccmixter',
            'source_label'     => 'ccMixter',
            'content_type'     => 'Música completa',
            'is_preview'       => false,
            'available'        => $rights !== 'blocked',
            'download_allowed' => false,
            'country'          => 'INTL',
        ];
    }

    return $tracks;
}

function polaris_openverse_search(string $query, callable $httpGetJson, callable $validateUrl, int $timeout = 8, int $pageSize = 20, int $page = 1): array
{
    $term = trim($query !== '' ? $query : 'music');
    $url = 'https://api.openverse.org/v1/audio/?' . http_build_query([
        'q'         => $term,
        'category'  => 'music',
        'page_size' => $pageSize,
        'page'      => $page,
        'format'    => 'json',
    ]);

    $res = $httpGetJson($url, $timeout);
    if (!is_array($res) || empty($res['results'])) {
        return [];
    }

    $tracks = [];
    foreach ($res['results'] as $item) {
        if (!is_array($item) || empty($item['id']) || empty($item['url'])) {
            continue;
        }
        // Exclude Freesound sound effects
        $provider = strtolower($item['source'] ?? ($item['provider'] ?? ''));
        if ($provider === 'freesound') {
            continue;
        }
        $val = $validateUrl($item['url']);
        if (empty($val['valid'])) {
            continue;
        }
        $licUrl = $item['license_url'] ?? '';
        $licShort = trim(($item['license'] ?? '') . ' ' . ($item['license_version'] ?? ''));
        $rights = polaris_classify_license($licUrl, $licShort);

        $tracks[] = [
            'id'               => 'openverse-' . $item['id'],
            'title'            => $item['title'] ?? 'Sem título',
            'artist'           => $item['creator'] ?? 'Openverse',
            'album'            => 'Openverse (' . ($item['source'] ?? 'CC') . ')',
            'genre'            => $term,
            'duration'         => (int)round(($item['duration'] ?? 0) / 1000),
            'cover'            => $item['thumbnail'] ?? '',
            'stream_url'       => $val['url'],
            'license'          => $licShort ?: 'Creative Commons',
            'license_url'      => $licUrl,
            'rights_status'    => $rights,
            'source'           => 'openverse',
            'source_label'     => 'Openverse',
            'content_type'     => 'Música completa',
            'is_preview'       => false,
            'available'        => $rights !== 'blocked',
            'download_allowed' => false,
            'country'          => 'INTL',
        ];
    }

    return $tracks;
}
