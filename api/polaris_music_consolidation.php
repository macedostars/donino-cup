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

function polaris_merge_catalog_safe(string $dataDir, string $sourceIndexFile, callable $validateUrl): array
{
    $targetFile = $dataDir . '/catalog_index.json';
    if (!is_file($sourceIndexFile)) {
        return ['ok' => false, 'error' => 'Arquivo de origem da homologação não encontrado: ' . $sourceIndexFile];
    }

    $existing = is_file($targetFile) ? (json_decode((string)@file_get_contents($targetFile), true) ?: []) : [];
    $source   = json_decode((string)@file_get_contents($sourceIndexFile), true) ?: [];

    $backupPath = null;
    if (is_file($targetFile)) {
        $backupPath = $dataDir . '/catalog_index.json.bak.order31.' . date('Ymd_His');
        @copy($targetFile, $backupPath);
    }

    $seen = [];
    foreach ($existing as $i => $tr) {
        $sig = polaris_lower(polaris_norm_whitespace($tr['title'] ?? '') . '|' . polaris_norm_whitespace($tr['artist'] ?? ''));
        if ($sig !== '|') $seen[$sig] = $i;
    }

    $added = 0; $updated = 0; $dups = 0; $rejected = 0;
    foreach ($source as $tr) {
        $title  = trim($tr['title'] ?? '');
        $artist = trim($tr['artist'] ?? '');
        $val    = $validateUrl($tr['stream_url'] ?? '');
        if ($title === '' || $artist === '' || empty($val['valid'])) {
            $rejected++;
            continue;
        }
        $sig = polaris_lower(polaris_norm_whitespace($title) . '|' . polaris_norm_whitespace($artist));
        if (isset($seen[$sig])) {
            $idx = $seen[$sig];
            $changed = false;
            if (empty($existing[$idx]['release_date']) && !empty($tr['release_date'])) {
                $existing[$idx]['release_date'] = $tr['release_date'];
                $changed = true;
            }
            if (empty($existing[$idx]['artist_id']) && !empty($tr['artist_id'])) {
                $existing[$idx]['artist_id'] = $tr['artist_id'];
                $changed = true;
            }
            if ($changed) $updated++;
            else $dups++;
            continue;
        }
        $seen[$sig] = count($existing);
        $existing[] = $tr;
        $added++;
    }

    @file_put_contents($targetFile, json_encode($existing, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));

    return [
        'ok'                   => true,
        'backup_path'          => $backupPath ? basename($backupPath) : null,
        'before_count'         => count($existing) - $added,
        'source_count'         => count($source),
        'migrated_added'       => $added,
        'updated_count'        => $updated,
        'duplicates_discarded' => $dups,
        'rejected_count'       => $rejected,
        'after_count'          => count($existing),
    ];
}

function polaris_reconcile_audit(string $prodIndexFile, string $homologIndexFile): array
{
    if (!is_file($prodIndexFile) || !is_file($homologIndexFile)) {
        return ['ok' => false, 'error' => 'Arquivos de índice não encontrados.'];
    }
    $prod    = json_decode((string)@file_get_contents($prodIndexFile), true) ?: [];
    $homolog = json_decode((string)@file_get_contents($homologIndexFile), true) ?: [];

    $prodBySig = [];
    foreach ($prod as $t) {
        $sig = polaris_lower(polaris_norm_whitespace($t['title'] ?? '') . '|' . polaris_norm_whitespace($t['artist'] ?? ''));
        $prodBySig[$sig] = $t;
    }
    $homBySig = [];
    foreach ($homolog as $t) {
        $sig = polaris_lower(polaris_norm_whitespace($t['title'] ?? '') . '|' . polaris_norm_whitespace($t['artist'] ?? ''));
        $homBySig[$sig] = $t;
    }

    $inHomNotProd = [];
    foreach ($homBySig as $sig => $t) {
        if (!isset($prodBySig[$sig])) {
            $inHomNotProd[] = ['id' => $t['id'] ?? '', 'title' => $t['title'] ?? '', 'artist' => $t['artist'] ?? '', 'album' => $t['album'] ?? '', 'source' => $t['source'] ?? ''];
        }
    }

    $inProdNotHom = [];
    foreach ($prodBySig as $sig => $t) {
        if (!isset($homBySig[$sig])) {
            $inProdNotHom[] = ['id' => $t['id'] ?? '', 'title' => $t['title'] ?? '', 'artist' => $t['artist'] ?? '', 'album' => $t['album'] ?? '', 'source' => $t['source'] ?? ''];
        }
    }

    return [
        'ok'                       => true,
        'prod_count'               => count($prod),
        'homolog_count'            => count($homolog),
        'in_homolog_not_in_prod'   => array_slice($inHomNotProd, 0, 20),
        'in_homolog_not_in_prod_n' => count($inHomNotProd),
        'in_prod_not_in_homolog'   => array_slice($inProdNotHom, 0, 20),
        'in_prod_not_in_homolog_n' => count($inProdNotHom),
    ];
}
