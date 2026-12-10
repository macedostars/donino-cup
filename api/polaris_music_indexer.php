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
    $commercialAttr = 0;
    $commercialSa = 0;
    $nonCommercial = 0;
    $publicDomain = 0;
    $pendingVerif = 0;
    $previews = 0;
    $blockedOrUnavail = 0;
    $byCat = [];
    $bySource = [];

    foreach ($tracks as $t) {
        $ct = $t['content_type'] ?? '';
        $rs = $t['rights_status'] ?? '';
        $isPrev = !empty($t['is_preview']) || $ct === 'Prévia oficial (30s)' || $rs === 'preview_only';
        $isBlocked = $ct === 'Indisponível na região' || ($t['available'] ?? true) === false || $rs === 'blocked' || $rs === 'territory_restricted';

        if ($isBlocked) {
            $blockedOrUnavail++;
        } elseif ($isPrev) {
            $previews++;
        } else {
            $fullPlayback++;
            if ($rs === 'commercial_verified' || !empty($t['commercial_verified'])) {
                $commercialVerified++;
            } elseif ($rs === 'commercial_attribution') {
                $commercialAttr++;
            } elseif ($rs === 'commercial_sharealike') {
                $commercialSa++;
            } elseif ($rs === 'public_domain_verified') {
                $publicDomain++;
            } elseif ($rs === 'non_commercial') {
                $nonCommercial++;
            } else {
                $pendingVerif++;
            }
        }

        $cat = $t['category'] ?? ($t['genre'] ?? 'Outros');
        $byCat[$cat] = ($byCat[$cat] ?? 0) + 1;

        $src = $t['source_label'] ?? ($t['source'] ?? 'outros');
        $bySource[$src] = ($bySource[$src] ?? 0) + 1;
    }

    $total = count($tracks);
    return [
        'total_unique'                   => $total,
        'total_full_playback'            => $fullPlayback,
        'total_commercial_verified'      => $commercialVerified,
        'total_commercial_attribution'   => $commercialAttr,
        'total_commercial_sharealike'    => $commercialSa,
        'total_public_domain_verified'   => $publicDomain,
        'total_non_commercial'           => $nonCommercial,
        'total_pending_verification'     => $pendingVerif,
        'total_previews'                 => $previews,
        'total_unavailable_or_blocked'   => $blockedOrUnavail,
        'by_category'                    => $byCat,
        'by_source'                      => $bySource,
        'target_unique'                  => 100000,
        'target_intermediate'            => 10000,
        'progress_10k_pct'               => round(min(100, ($total / 10000) * 100), 2),
        'progress_100k_pct'              => round(min(100, ($total / 100000) * 100), 2),
        'target_commercial_verified'     => 50000,
        'meets_launch_target'            => ($total >= 100000 && $commercialVerified >= 50000),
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
