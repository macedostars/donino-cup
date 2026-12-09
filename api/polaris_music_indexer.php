<?php
/**
 * Polaris Music - 19-Category Catalog Indexer & Statistics
 *
 * Aggregates real, deduplicated metadata from authorized providers
 * (Audius, Internet Archive CC/PD, iTunes Previews, Indie) without
 * fabricating tracks or storing audio files.
 */

function polaris_all_categories(): array
{
    return [
        'Sertanejo', 'Funk brasileiro', 'Pagode', 'Samba', 'MPB', 'Gospel',
        'Forró', 'Pop nacional', 'Pop internacional', 'Rock', 'Eletrônica',
        'Rap e Hip-Hop', 'Reggae', 'Jazz e Blues', 'Música clássica',
        'Infantil', 'Trilhas sonoras', 'Instrumental', 'Música internacional',
    ];
}

function polaris_catalog_stats(array $tracks): array
{
    $fullPlayback = 0;
    $commercialVerified = 0;
    $previews = 0;
    $unavailable = 0;
    $blocked = 0;
    $byCat = [];
    $bySource = [];

    foreach ($tracks as $t) {
        $ct = $t['content_type'] ?? '';
        $isPrev = !empty($t['is_preview']) || $ct === 'Prévia oficial (30s)';
        $isBlocked = $ct === 'Indisponível na região' || ($t['available'] ?? true) === false;
        $isComm = !empty($t['commercial_verified']);

        if ($isBlocked) {
            $blocked++;
        } elseif ($isPrev) {
            $previews++;
        } else {
            $fullPlayback++;
            if ($isComm) {
                $commercialVerified++;
            }
        }

        $cat = $t['category'] ?? ($t['genre'] ?? 'Outros');
        $byCat[$cat] = ($byCat[$cat] ?? 0) + 1;

        $src = $t['source_label'] ?? ($t['source'] ?? 'outros');
        $bySource[$src] = ($bySource[$src] ?? 0) + 1;
    }

    $total = count($tracks);
    return [
        'total_unique'                     => $total,
        'total_full_playback'              => $fullPlayback,
        'total_commercial_verified'        => $commercialVerified,
        'total_previews'                   => $previews,
        'total_unavailable'                => $unavailable,
        'total_blocked_territory_or_license' => $blocked,
        'by_category'                      => $byCat,
        'by_source'                        => $bySource,
        'target_unique'                    => 100000,
        'target_commercial_verified'       => 50000,
        'meets_launch_target'              => ($total >= 100000 && $commercialVerified >= 50000),
    ];
}

function polaris_catalog_build_batch(
    string $dataDir,
    array $categoriesBatch,
    callable $fetchForCategory
): array {
    $indexFile = $dataDir . '/catalog_index.json';
    $existing  = is_file($indexFile) ? (json_decode((string)@file_get_contents($indexFile), true) ?: []) : [];

    $seen = [];
    $merged = [];
    foreach ($existing as $tr) {
        $sig = mb_strtolower(trim(($tr['title'] ?? '') . '|' . ($tr['artist'] ?? '')));
        if ($sig !== '|' && !isset($seen[$sig])) {
            $seen[$sig] = true;
            $merged[] = $tr;
        }
    }

    foreach ($categoriesBatch as $cat) {
        $batch = $fetchForCategory($cat);
        foreach ($batch as $tr) {
            $sig = mb_strtolower(trim(($tr['title'] ?? '') . '|' . ($tr['artist'] ?? '')));
            if ($sig !== '|' && !isset($seen[$sig])) {
                $seen[$sig] = true;
                $tr['category'] = $cat;
                $merged[] = $tr;
            }
        }
    }

    @file_put_contents($indexFile, json_encode($merged, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    return polaris_catalog_stats($merged);
}
