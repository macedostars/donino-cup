<?php
/**
 * Polaris Music - Organized Catalog (Artists, Albums/EPs/Singles, Releases, Smart Search)
 *
 * Strictly separates release_date (original), added_at, and updated_at.
 * Never invents release dates, biographies, nationalities, or fake albums.
 */

function polaris_lower(string $s): string
{
    return function_exists('mb_strtolower') ? mb_strtolower($s, 'UTF-8') : strtolower($s);
}

function polaris_infer_release_type(array $t): string
{
    if (!empty($t['release_type'])) {
        return $t['release_type'];
    }
    $cnt = (int)($t['track_count'] ?? 0);
    $alb = strtolower($t['album'] ?? '');
    if ($cnt === 1 || str_contains($alb, 'single')) {
        return 'single';
    }
    if ($cnt >= 2 && $cnt <= 6) {
        return 'ep';
    }
    if ($cnt >= 7) {
        return 'album';
    }
    return 'track';
}

function polaris_filter_releases_by_period(array $tracks, string $period = '90d', string $specificYear = ''): array
{
    $now = time();
    $cutoff = 0;
    if ($period === '7d') {
        $cutoff = $now - 7 * 86400;
    } elseif ($period === '30d') {
        $cutoff = $now - 30 * 86400;
    } elseif ($period === '90d') {
        $cutoff = $now - 90 * 86400;
    } elseif ($period === 'year') {
        $cutoff = strtotime(date('Y') . '-01-01 00:00:00');
    }

    $out = [];
    foreach ($tracks as $t) {
        $rd = trim($t['release_date'] ?? '');
        if ($rd === '') {
            continue; // Never show undated track as recent release
        }
        $ts = strtotime($rd);
        if ($ts === false) {
            continue;
        }
        if ($specificYear !== '' && date('Y', $ts) !== $specificYear) {
            continue;
        }
        if ($cutoff > 0 && $ts < $cutoff) {
            continue;
        }
        $t['_ts'] = $ts;
        $out[] = $t;
    }

    usort($out, fn($a, $b) => $b['_ts'] <=> $a['_ts']);
    foreach ($out as &$item) {
        unset($item['_ts']);
    }
    return $out;
}

function polaris_build_artists_directory(array $tracks, string $q = '', string $letter = ''): array
{
    $artists = [];
    foreach ($tracks as $t) {
        $name = trim($t['artist'] ?? '');
        if ($name === '') {
            continue;
        }
        $key = polaris_lower($name);
        if (!isset($artists[$key])) {
            $artists[$key] = [
                'name'         => $name,
                'cover'        => $t['cover'] ?? '',
                'genres'       => [],
                'track_count'  => 0,
                'albums'       => [],
                'latest_date'  => '',
            ];
        }
        $artists[$key]['track_count']++;
        if ($artists[$key]['cover'] === '' && !empty($t['cover'])) {
            $artists[$key]['cover'] = $t['cover'];
        }
        $g = trim($t['genre'] ?? ($t['category'] ?? ''));
        if ($g !== '' && !in_array($g, $artists[$key]['genres'], true)) {
            $artists[$key]['genres'][] = $g;
        }
        $alb = trim($t['album'] ?? '');
        if ($alb !== '' && !in_array($alb, $artists[$key]['albums'], true)) {
            $artists[$key]['albums'][] = $alb;
        }
        $rd = trim($t['release_date'] ?? '');
        if ($rd !== '' && ($artists[$key]['latest_date'] === '' || $rd > $artists[$key]['latest_date'])) {
            $artists[$key]['latest_date'] = $rd;
        }
    }

    $list = array_values($artists);
    if ($q !== '') {
        $list = array_values(array_filter($list, fn($a) => stripos($a['name'], $q) !== false));
    }
    if ($letter !== '') {
        $ltr = strtoupper($letter);
        $list = array_values(array_filter($list, fn($a) => strtoupper(substr($a['name'], 0, 1)) === $ltr));
    }
    usort($list, fn($a, $b) => strcasecmp($a['name'], $b['name']));
    return $list;
}

function polaris_artist_detail(array $tracks, string $artistName): array
{
    $target = polaris_lower(trim($artistName));
    $matched = [];
    $genres = [];
    $cover = '';
    $albums = [];
    $eps = [];
    $singles = [];

    foreach ($tracks as $t) {
        if (polaris_lower(trim($t['artist'] ?? '')) !== $target) {
            continue;
        }
        $matched[] = $t;
        if ($cover === '' && !empty($t['cover'])) {
            $cover = $t['cover'];
        }
        $g = trim($t['genre'] ?? ($t['category'] ?? ''));
        if ($g !== '' && !in_array($g, $genres, true)) {
            $genres[] = $g;
        }
        $rt = polaris_infer_release_type($t);
        $alb = trim($t['album'] ?? '');
        if ($rt === 'single') {
            $singles[] = $t;
        } elseif ($rt === 'ep' && $alb !== '') {
            $eps[$alb] = $eps[$alb] ?? ['name' => $alb, 'cover' => $t['cover'] ?? '', 'release_date' => $t['release_date'] ?? '', 'tracks' => []];
            $eps[$alb]['tracks'][] = $t;
        } elseif ($alb !== '') {
            $albums[$alb] = $albums[$alb] ?? ['name' => $alb, 'cover' => $t['cover'] ?? '', 'release_date' => $t['release_date'] ?? '', 'tracks' => []];
            $albums[$alb]['tracks'][] = $t;
        }
    }

    return [
        'name'            => $artistName,
        'cover'           => $cover,
        'genres'          => $genres,
        'bio'             => null, // Never invent biographies
        'country'         => null, // Only shown when confirmed
        'singles'         => $singles,
        'albums'          => array_values($albums),
        'eps'             => array_values($eps),
        'recent_releases' => polaris_filter_releases_by_period($matched, 'year'),
        'tracks'          => $matched,
    ];
}

function polaris_smart_search(array $tracks, string $q, string $sort = 'relevance'): array
{
    $qTrim = trim($q);
    $matched = [];
    foreach ($tracks as $t) {
        if ($qTrim === '') {
            $matched[] = $t;
            continue;
        }
        $hay = ($t['title'] ?? '') . ' ' . ($t['artist'] ?? '') . ' ' . ($t['album'] ?? '') . ' ' . ($t['genre'] ?? '') . ' ' . ($t['category'] ?? '') . ' ' . ($t['release_date'] ?? '');
        if (stripos($hay, $qTrim) !== false) {
            $matched[] = $t;
        }
    }

    if ($sort === 'recent') {
        usort($matched, fn($a, $b) => strcmp($b['release_date'] ?? '', $a['release_date'] ?? ''));
    } elseif ($sort === 'title') {
        usort($matched, fn($a, $b) => strcasecmp($a['title'] ?? '', $b['title'] ?? ''));
    } elseif ($sort === 'artist') {
        usort($matched, fn($a, $b) => strcasecmp($a['artist'] ?? '', $b['artist'] ?? ''));
    }

    $artists = polaris_build_artists_directory($matched, '');
    $albumsMap = [];
    foreach ($matched as $t) {
        $alb = trim($t['album'] ?? '');
        if ($alb === '') continue;
        $k = polaris_lower($alb . '|' . ($t['artist'] ?? ''));
        if (!isset($albumsMap[$k])) {
            $albumsMap[$k] = [
                'name'         => $alb,
                'artist'       => $t['artist'] ?? '',
                'cover'        => $t['cover'] ?? '',
                'release_type' => polaris_infer_release_type($t),
                'release_date' => $t['release_date'] ?? '',
            ];
        }
    }

    return [
        'tracks'   => array_slice($matched, 0, 24),
        'artists'  => array_slice($artists, 0, 12),
        'albums'   => array_slice(array_values($albumsMap), 0, 12),
        'releases' => array_slice(polaris_filter_releases_by_period($matched, 'year'), 0, 12),
        'total'    => count($matched),
    ];
}
