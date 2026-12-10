<?php
/**
 * Polaris Discovery 2.0 - Collaborations, Subgenres & Incomplete Discography Audit (Order 37)
 *
 * Preserves existing catalog_index.json and rights classifications without
 * inventing biographies, genres, or release dates.
 */

require_once __DIR__ . '/polaris_music_br.php';

function polaris_discovery_artist_profile(array $tracks, string $artistName): array
{
    $base   = polaris_artist_detail($tracks, $artistName);
    $target = polaris_lower(trim($artistName));

    $collabs = [];
    $seenCollab = [];
    foreach ($tracks as $t) {
        $mainArt = polaris_lower(trim($t['artist'] ?? ''));
        if ($mainArt === $target) {
            continue;
        }
        $hay = polaris_lower(($t['title'] ?? '') . ' ' . ($t['artist'] ?? ''));
        if ($target !== '' && str_contains($hay, $target)) {
            $id = $t['id'] ?? md5($hay);
            if (!isset($seenCollab[$id])) {
                $seenCollab[$id] = true;
                $collabs[] = $t;
            }
        }
    }

    // Sort albums & EPs chronologically (newest first, undated last)
    usort($base['albums'], fn($a, $b) => strcmp($b['release_date'] ?? '', $a['release_date'] ?? ''));
    usort($base['eps'], fn($a, $b) => strcmp($b['release_date'] ?? '', $a['release_date'] ?? ''));

    $hasDates = false;
    foreach ($base['tracks'] as $tr) {
        if (!empty($tr['release_date'])) {
            $hasDates = true;
            break;
        }
    }

    $base['collaborations']     = array_slice($collabs, 0, 24);
    $base['discography_status'] = (count($base['albums']) > 0 && $hasDates) ? 'completa' : 'incompleta';
    return $base;
}

function polaris_discovery_genres_tree(array $tracks): array
{
    $tree = [];
    foreach ($tracks as $t) {
        $cat = trim($t['category'] ?? ($t['genre'] ?? 'Outros'));
        $sub = trim($t['genre'] ?? '');
        if ($cat === '') $cat = 'Outros';
        if (!isset($tree[$cat])) {
            $tree[$cat] = ['category' => $cat, 'count' => 0, 'subgenres' => []];
        }
        $tree[$cat]['count']++;
        if ($sub !== '' && polaris_lower($sub) !== polaris_lower($cat)) {
            $tree[$cat]['subgenres'][$sub] = ($tree[$cat]['subgenres'][$sub] ?? 0) + 1;
        }
    }
    uasort($tree, fn($a, $b) => $b['count'] <=> $a['count']);
    foreach ($tree as &$node) {
        arsort($node['subgenres']);
        $node['subgenres'] = array_slice($node['subgenres'], 0, 8, true);
    }
    unset($node);
    return array_values($tree);
}

function polaris_discovery_overview(array $tracks): array
{
    $brTracks  = array_values(array_filter($tracks, fn($t) => polaris_is_brazilian_track($t)));
    $brArtists = polaris_build_artists_directory($brTracks);
    usort($brArtists, fn($a, $b) => $b['track_count'] <=> $a['track_count']);

    $incomplete = 0;
    $allArtists = polaris_build_artists_directory($tracks);
    foreach ($allArtists as $a) {
        if (empty($a['latest_date']) || count($a['albums']) === 0) {
            $incomplete++;
        }
    }

    return [
        'brazilian_featured_artists' => array_slice($brArtists, 0, 12),
        'genres_tree'                => polaris_discovery_genres_tree($tracks),
        'total_artists'              => count($allArtists),
        'incomplete_discographies'   => $incomplete,
    ];
}
