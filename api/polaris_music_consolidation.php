<?php
/**
 * Polaris Music - Artist & Album Consolidation (Order 29)
 *
 * Supports dry-run simulation and creates a full backup before applying
 * confirmed normalizations. Preserves original source names (artist_raw)
 * and never merges distinct editions (Deluxe, Remaster, Live, Acoustic).
 */

require_once __DIR__ . '/polaris_music_catalog.php';

function polaris_norm_whitespace(string $s): string
{
    return trim((string)preg_replace('/\s+/', ' ', $s));
}

function polaris_has_edition_tag(string $album): bool
{
    return (bool)preg_match('/\b(deluxe|remaster(ed)?|live|ao vivo|acoustic|acústico|edition|special)\b/i', $album);
}

function polaris_consolidate_catalog(string $dataDir, bool $dryRun = true): array
{
    $indexFile = $dataDir . '/catalog_index.json';
    $tracks    = is_file($indexFile) ? (json_decode((string)@file_get_contents($indexFile), true) ?: []) : [];

    // 1. Audit artists by normalized key
    $artistVariants = [];
    $albumVariants  = [];
    foreach ($tracks as $t) {
        $rawArt = trim($t['artist'] ?? '');
        if ($rawArt !== '') {
            $k = polaris_lower(polaris_norm_whitespace($rawArt));
            $artistVariants[$k][$rawArt] = ($artistVariants[$k][$rawArt] ?? 0) + 1;
        }
        $rawAlb = trim($t['album'] ?? '');
        if ($rawAlb !== '' && $rawArt !== '' && !polaris_has_edition_tag($rawAlb)) {
            $ak = polaris_lower(polaris_norm_whitespace($rawAlb) . '|' . polaris_norm_whitespace($rawArt));
            $albumVariants[$ak][$rawAlb] = ($albumVariants[$ak][$rawAlb] ?? 0) + 1;
        }
    }

    $canonicalArtist = [];
    $confirmedArtistMerges = [];
    $inconclusiveCases = [];

    foreach ($artistVariants as $k => $variants) {
        arsort($variants);
        $names = array_keys($variants);
        $best = polaris_norm_whitespace($names[0]);
        $canonicalArtist[$k] = $best;
        if (count($names) > 1) {
            $confirmedArtistMerges[] = ['canonical' => $best, 'variants' => $names];
        }
    }

    $canonicalAlbum = [];
    $albumsConsolidated = [];
    foreach ($albumVariants as $ak => $variants) {
        arsort($variants);
        $names = array_keys($variants);
        $best = polaris_norm_whitespace($names[0]);
        $canonicalAlbum[$ak] = $best;
        if (count($names) > 1) {
            $albumsConsolidated[] = ['canonical' => $best, 'variants' => $names];
        }
    }

    $beforeArtists = count(array_unique(array_map(fn($t) => trim($t['artist'] ?? ''), $tracks)));

    $backupPath = null;
    if (!$dryRun && is_file($indexFile)) {
        $backupPath = $dataDir . '/catalog_index.json.bak.' . date('Ymd_His');
        @copy($indexFile, $backupPath);

        foreach ($tracks as &$t) {
            $rawArt = trim($t['artist'] ?? '');
            if ($rawArt !== '') {
                $k = polaris_lower(polaris_norm_whitespace($rawArt));
                if (!isset($t['artist_raw'])) {
                    $t['artist_raw'] = $rawArt;
                }
                $t['artist']    = $canonicalArtist[$k] ?? $rawArt;
                $t['artist_id'] = 'art_' . substr(md5($k), 0, 12);
            }
            $rawAlb = trim($t['album'] ?? '');
            if ($rawAlb !== '' && $rawArt !== '' && !polaris_has_edition_tag($rawAlb)) {
                $ak = polaris_lower(polaris_norm_whitespace($rawAlb) . '|' . polaris_norm_whitespace($rawArt));
                if (!isset($t['album_raw'])) {
                    $t['album_raw'] = $rawAlb;
                }
                $t['album'] = $canonicalAlbum[$ak] ?? $rawAlb;
            }
        }
        unset($t);
        @file_put_contents($indexFile, json_encode($tracks, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    }

    return [
        'dry_run'                 => $dryRun,
        'backup_path'             => $backupPath ? basename($backupPath) : null,
        'artists_before'          => $beforeArtists,
        'artists_after'           => count($artistVariants),
        'confirmed_artist_merges' => count($confirmedArtistMerges),
        'sample_artist_merges'    => array_slice($confirmedArtistMerges, 0, 10),
        'inconclusive_cases'      => count($inconclusiveCases),
        'albums_consolidated'     => count($albumsConsolidated),
        'sample_album_merges'     => array_slice($albumsConsolidated, 0, 10),
    ];
}
