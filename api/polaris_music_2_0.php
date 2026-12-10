<?php
/**
 * Polaris Music 2.0 - Personal Library 2.0 & Personalized Recommendations
 *
 * Reuses existing catalog_index.json and per-user library_<userId>.json
 * without breaking backward compatibility or user isolation.
 */

require_once __DIR__ . '/polaris_music_catalog.php';

function polaris_2_0_default_library(): array
{
    return [
        'favorites_tracks'   => [],
        'favorites_stations' => [],
        'favorites_albums'   => [],
        'favorites_artists'  => [],
        'playlists'          => [
            ['id' => 'pl-public-1', 'name' => 'Descobertas Polaris', 'public' => true, 'tracks' => []],
        ],
        'history'            => [],
    ];
}

function polaris_2_0_normalize_library(array $lib): array
{
    $def = polaris_2_0_default_library();
    foreach ($def as $k => $v) {
        if (!isset($lib[$k]) || !is_array($lib[$k])) {
            $lib[$k] = $v;
        }
    }
    return $lib;
}

function polaris_2_0_personalized_recommendations(array $tracks, array $lib, int $limit = 12): array
{
    $genreWeights = [];
    $artistWeights = [];
    $playedIds = [];

    foreach (array_merge($lib['history'] ?? [], $lib['favorites_tracks'] ?? []) as $item) {
        if (!empty($item['id'])) {
            $playedIds[$item['id']] = true;
        }
        $g = polaris_lower(trim($item['genre'] ?? ($item['category'] ?? '')));
        if ($g !== '') {
            $genreWeights[$g] = ($genreWeights[$g] ?? 0) + 1;
        }
        $a = polaris_lower(trim($item['artist'] ?? ''));
        if ($a !== '') {
            $artistWeights[$a] = ($artistWeights[$a] ?? 0) + 1;
        }
    }

    if (empty($genreWeights) && empty($artistWeights)) {
        // No personal history yet -> return empty so UI explains honestly
        return [];
    }

    $scored = [];
    foreach ($tracks as $t) {
        if (isset($playedIds[$t['id'] ?? ''])) {
            continue;
        }
        $g = polaris_lower(trim($t['genre'] ?? ($t['category'] ?? '')));
        $a = polaris_lower(trim($t['artist'] ?? ''));
        $score = ($genreWeights[$g] ?? 0) * 2 + ($artistWeights[$a] ?? 0) * 3;
        if ($score > 0) {
            $t['_score'] = $score;
            $scored[] = $t;
        }
    }

    usort($scored, fn($x, $y) => $y['_score'] <=> $x['_score']);
    $out = array_slice($scored, 0, $limit);
    foreach ($out as &$o) {
        unset($o['_score']);
    }
    return $out;
}
