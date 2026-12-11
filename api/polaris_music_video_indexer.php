<?php
/**
 * Polaris Music Vídeos - Permanent Catalog Indexer, Quality & Validation (Orders 38.1 & 38.2)
 *
 * Uses YouTube Data API v3 (search.list = 100 quota units/call) with:
 * - Strict artist validation (excludes institutional/handle/non-musical entries)
 * - Confidence scoring & strict official verification rules
 * - 7-state video classification (official_confirmed, official_channel_pending,
 *   ao_vivo, acustico, lyric_video, cover, unverified)
 * - Strict video_id deduplication, query history, and non-destructive audit
 */

require_once __DIR__ . '/polaris_music_video.php';
require_once __DIR__ . '/polaris_music_br.php';

function polaris_video_quota_date(): string
{
    try {
        return (new DateTimeImmutable('now', new DateTimeZone('America/Los_Angeles')))->format('Y-m-d');
    } catch (Throwable $e) {
        return gmdate('Y-m-d', time() - 28800);
    }
}

function polaris_video_discovery_default_state(): array
{
    return [
        'status'                 => 'idle', // idle | paused | paused_quality_anomaly | quota_exceeded | br_completed | completed
        'phase'                  => 'brazilian', // brazilian | international
        'cursor_artist_idx'      => 0,
        'next_page_token'        => '',
        'next_artist'            => null,
        'eligible_br_total'      => 0,
        'eligible_intl_total'    => 0,
        'br_intl_overlap'        => 0,
        'br_intl_overlap_sample' => [],
        'br_processed'           => 0,
        'br_remaining'           => 0,
        'intl_processed'         => 0,
        'intl_remaining'         => 0,
        'intl_locked'            => true,
        'last_artist_processed'  => null,
        'scanned_artists'        => [],
        'scanned_artists_meta'   => [],
        'queries_executed'       => 0,
        'duplicates_avoided'     => 0,
        'rejected_count'         => 0,
        'quality_anomalies'      => 0,
        'rejected_artists'       => [],
        'rejected_log'           => [],
        'queries_history'        => [],
        'quota_timezone'         => 'America/Los_Angeles',
        'quota_date'             => polaris_video_quota_date(),
        'quota_used_today'       => 0,
        'quota_daily_limit'      => 10000,
        'quota_safety_margin'    => 1000,
        'last_updated'           => null,
        'last_error'             => null,
    ];
}

function polaris_video_has_br_genre(array $artist): bool
{
    $g = polaris_lower(implode(' ', $artist['genres'] ?? []));
    foreach (['sertanejo', 'funk brasileiro', 'pagode', 'samba', 'mpb', 'forró', 'forro', 'pop nacional', 'música brasileira', 'musica brasileira', 'brasileira', 'axé', 'axe', 'bossa nova'] as $brg) {
        if (str_contains($g, $brg)) {
            return true;
        }
    }
    return false;
}

function polaris_video_eligible_artists(array $catalog, string $phase = 'brazilian'): array
{
    $subset = array_values(array_filter($catalog, function ($t) use ($phase) {
        $isBr = polaris_is_brazilian_track($t);
        return $phase === 'international' ? !$isBr : $isBr;
    }));
    $dir = polaris_build_artists_directory($subset);
    $valid = array_values(array_filter($dir, fn($a) => polaris_video_is_valid_artist($a)['valid']));
    usort($valid, function ($a, $b) use ($phase) {
        if ($phase === 'brazilian') {
            $brGenCmp = (int)polaris_video_has_br_genre($b) <=> (int)polaris_video_has_br_genre($a);
            if ($brGenCmp !== 0) return $brGenCmp;
        }
        $albCmp = count($b['albums'] ?? []) <=> count($a['albums'] ?? []);
        if ($albCmp !== 0) return $albCmp;
        $trCmp = ($b['track_count'] ?? 0) <=> ($a['track_count'] ?? 0);
        return $trCmp !== 0 ? $trCmp : strcasecmp($a['name'] ?? '', $b['name'] ?? '');
    });
    return $valid;
}

function polaris_video_normalize(string $text): string
{
    $s = trim($text);
    if ($s === '') return '';
    $map = [
        'á'=>'a','à'=>'a','â'=>'a','ã'=>'a','ä'=>'a',
        'é'=>'e','è'=>'e','ê'=>'e','ë'=>'e',
        'í'=>'i','ì'=>'i','î'=>'i','ï'=>'i',
        'ó'=>'o','ò'=>'o','ô'=>'o','õ'=>'o','ö'=>'o',
        'ú'=>'u','ù'=>'u','û'=>'u','ü'=>'u',
        'ç'=>'c','ñ'=>'n',
        'Á'=>'a','À'=>'a','Â'=>'a','Ã'=>'a','Ä'=>'a',
        'É'=>'e','È'=>'e','Ê'=>'e','Ë'=>'e',
        'Í'=>'i','Ì'=>'i','Î'=>'i','Ï'=>'i',
        'Ó'=>'o','Ò'=>'o','Ô'=>'o','Õ'=>'o','Ö'=>'o',
        'Ú'=>'u','Ù'=>'u','Û'=>'u','Ü'=>'u',
        'Ç'=>'c','Ñ'=>'n',
    ];
    $s = strtr($s, $map);
    $s = function_exists('mb_strtolower') ? mb_strtolower($s, 'UTF-8') : strtolower($s);
    $s = preg_replace('/[^\p{L}\p{N}&]+/u', ' ', $s);
    return trim((string)preg_replace('/\s+/', ' ', (string)$s));
}

function polaris_video_is_valid_artist(array $artist): array
{
    $name = trim((string)($artist['name'] ?? ''));
    $len  = function_exists('mb_strlen') ? mb_strlen($name, 'UTF-8') : strlen($name);

    if ($len < 2 || $len > 60) {
        return ['valid' => false, 'reason' => 'invalid_length'];
    }
    if (str_starts_with($name, '@') || preg_match('#(https?://|\.com\b|\.br\b|\.org\b|\.net\b|/)#i', $name)) {
        return ['valid' => false, 'reason' => 'handle_or_url'];
    }
    if (substr_count($name, '.') >= 3) {
        return ['valid' => false, 'reason' => 'hierarchical_institutional_name'];
    }
    if (!preg_match('/\p{L}/u', $name)) {
        return ['valid' => false, 'reason' => 'non_alphabetic'];
    }

    $institutionalPattern = '/\b(department of|defense|ministry|government|military|european command|office of|'
        . 'university|universidade|prefeitura|governo|secretaria|acervo|archive|library|biblioteca|'
        . 'museum|museu|foundation|funda[çc][ãa]o|instituto|institute|organization|organiza[çc][ãa]o|'
        . 'church|igreja|podcast|channel|canal|various artists|v[áa]rios artistas|unknown|desconhecid[oa]|'
        . 'soundtrack|trilha sonora)\b/iu';
    if (preg_match($institutionalPattern, $name)) {
        return ['valid' => false, 'reason' => 'institutional_or_non_musical'];
    }

    return ['valid' => true, 'reason' => 'ok'];
}

function polaris_video_match_score(
    string $artistName,
    string $title,
    string $channel,
    string $description = '',
    array $knownTrackTitles = []
): array {
    $normArtist  = polaris_video_normalize($artistName);
    $normTitle   = polaris_video_normalize($title);
    $normChannel = polaris_video_normalize($channel);
    $normDesc    = polaris_video_normalize($description);

    if ($normArtist === '') {
        return ['accepted' => false, 'score' => 0, 'signals' => [], 'rejection_reason' => 'empty_artist'];
    }

    $stopwords = ['da','de','do','das','dos','e','a','o','os','as','the','and','banda','grupo','dj','mc','dupla','oficial','official','music','show','brasil'];
    $rawTokens = array_values(array_filter(explode(' ', $normArtist), fn($t) => $t !== '' && $t !== '&'));
    $sigTokens = array_values(array_filter($rawTokens, fn($t) => strlen($t) >= 2 && !in_array($t, $stopwords, true)));
    if (empty($sigTokens)) {
        $sigTokens = $rawTokens;
    }

    $score = 0;
    $signals = [];
    $escapedArtist = preg_quote($normArtist, '/');

    $inTitle   = (bool)preg_match('/(?:^|\s)' . $escapedArtist . '(?:\s|$)/u', $normTitle);
    $inChannel = (bool)preg_match('/(?:^|\s)' . $escapedArtist . '(?:\s|$)/u', $normChannel);
    $inDesc    = $normDesc !== '' && (bool)preg_match('/(?:^|\s)' . $escapedArtist . '(?:\s|$)/u', $normDesc);

    if ($inTitle) {
        $score += 50;
        $signals[] = 'title_exact_artist';
    }
    if ($inChannel) {
        $score += 35;
        $signals[] = 'channel_exact_artist';
    }
    if ($inDesc && !$inTitle) {
        $score += 15;
        $signals[] = 'desc_exact_artist';
    }

    $hay = $normTitle . ' ' . $normChannel;
    $matchedTokens = 0;
    foreach ($sigTokens as $tk) {
        if (preg_match('/(?:^|\s)' . preg_quote($tk, '/') . '(?:\s|$)/u', $hay)) {
            $matchedTokens++;
        }
    }
    $allTokensMatched = count($sigTokens) > 0 && $matchedTokens === count($sigTokens);
    if ($allTokensMatched && !$inTitle && !$inChannel) {
        $score += 50;
        $signals[] = 'all_tokens_present';
    }

    $knownTrackMatched = false;
    foreach ($knownTrackTitles as $kt) {
        $nkt = polaris_video_normalize((string)$kt);
        if (strlen($nkt) >= 4 && str_contains($normTitle, $nkt)) {
            $knownTrackMatched = true;
            break;
        }
    }
    if ($knownTrackMatched) {
        $score += 20;
        $signals[] = 'known_track_match';
    }

    $isTrustedLabelOrTopic = (bool)preg_match(
        '/(vevo\b|\s-\s*topic$|\btopic\b|som livre|universal music|sony music|warner music|deckdisc|biscoito fino|work show|mk music|kondzilla|gr6 explode)/iu',
        $channel
    );
    if ($isTrustedLabelOrTopic) {
        $score += 25;
        $signals[] = 'trusted_label_or_topic';
    }

    // Reject if neither exact artist phrase nor all significant tokens matched
    if (!$inTitle && !$inChannel && !$allTokensMatched) {
        return [
            'accepted'         => false,
            'score'            => min(30, $score),
            'signals'          => $signals,
            'rejection_reason' => 'generic_or_weak_match',
        ];
    }

    $score = min(100, $score);
    if ($score < 50) {
        return [
            'accepted'         => false,
            'score'            => $score,
            'signals'          => $signals,
            'rejection_reason' => 'low_confidence_score',
        ];
    }

    return [
        'accepted'         => true,
        'score'            => $score,
        'signals'          => $signals,
        'rejection_reason' => null,
    ];
}

function polaris_video_classify_record(
    string $artistName,
    string $title,
    string $channel,
    string $description = '',
    array $knownTrackTitles = []
): array {
    $match = polaris_video_match_score($artistName, $title, $channel, $description, $knownTrackTitles);
    $fmt   = polaris_video_classify_format($title, $channel);

    $isDerivative = (bool)preg_match('/\b(cover|tributo|karaok[eê]|react|par[óo]dia|aula|tutorial|playback|solo)\b/iu', $title);
    if ($isDerivative) {
        $fmt = 'cover';
    }

    $normArtist  = polaris_video_normalize($artistName);
    $normChannel = polaris_video_normalize($channel);
    $channelMatchesArtist = $normArtist !== '' && str_contains($normChannel, $normArtist);

    $isTopicOrVevo = (bool)preg_match('/(vevo\b|\s-\s*topic$)/iu', $channel);
    $isMajorLabel  = (bool)preg_match('/(som livre|universal music|sony music|warner music|deckdisc|biscoito fino|work show|mk music|kondzilla|gr6)/iu', $channel);
    $isArtistOfficialChannel = $channelMatchesArtist && (bool)preg_match('/\b(oficial|official|vevo|topic|records)\b/iu', $channel);

    $hasOfficialChannelEvidence = $isTopicOrVevo || $isMajorLabel || $isArtistOfficialChannel;
    $isCompilation = (bool)preg_match('/\b(pot[\s-]*pourri|medley|colet[âa]nea|melhores momentos|playlist|mix)\b/iu', $title);

    $score = $match['score'];
    if ($isDerivative) {
        $verif = 'cover';
        $label = 'Cover';
    } elseif ($hasOfficialChannelEvidence && $score >= 70 && !$isCompilation) {
        $verif = 'official_confirmed';
        $label = 'Oficial confirmado';
    } elseif ($hasOfficialChannelEvidence && $match['accepted']) {
        $verif = 'official_channel_pending';
        $label = 'Canal oficial, vínculo com a música pendente';
    } elseif ($fmt === 'ao_vivo') {
        $verif = 'ao_vivo';
        $label = 'Ao vivo';
    } elseif ($fmt === 'acustico') {
        $verif = 'acustico';
        $label = 'Acústico';
    } elseif ($fmt === 'lyric_video') {
        $verif = 'lyric_video';
        $label = 'Lyric video';
    } else {
        $verif = 'unverified';
        $label = 'Não verificado';
    }

    $confTier = $score >= 75 ? 'high' : ($score >= 50 ? 'medium' : 'low');

    return [
        'accepted'             => $match['accepted'],
        'rejection_reason'     => $match['rejection_reason'],
        'format_type'          => $fmt,
        'verification_status'  => $verif,
        'classification_label' => $label,
        'confidence_score'     => $score,
        'confidence'           => $confTier,
        'match_signals'        => $match['signals'],
    ];
}

function polaris_video_catalog_stats(array $videos, array $state): array
{
    $byArtist = []; $byGenre = [];
    $counts = [
        'official_confirmed'       => 0,
        'official_channel_pending' => 0,
        'ao_vivo'                  => 0,
        'acustico'                 => 0,
        'lyric_video'              => 0,
        'cover'                    => 0,
        'unverified'               => 0,
    ];
    $flagged = 0; $unavailable = 0;

    foreach ($videos as $v) {
        if (($v['audit_status'] ?? 'approved') === 'flagged') {
            $flagged++;
            continue;
        }
        if (($v['available'] ?? true) === false) {
            $unavailable++;
            continue;
        }
        $art = trim($v['artist'] ?? 'Outros');
        $byArtist[$art] = ($byArtist[$art] ?? 0) + 1;
        $g = trim($v['genre'] ?? 'Geral');
        $byGenre[$g] = ($byGenre[$g] ?? 0) + 1;

        $vs = $v['verification_status'] ?? 'unverified';
        if ($vs === 'official_verified') $vs = 'official_confirmed';
        if (isset($counts[$vs])) {
            $counts[$vs]++;
        } else {
            $counts['unverified']++;
        }
    }
    arsort($byArtist);
    arsort($byGenre);

    $used   = (int)($state['quota_used_today'] ?? 0);
    $limit  = (int)($state['quota_daily_limit'] ?? 10000);
    $margin = (int)($state['quota_safety_margin'] ?? 1000);
    $activeTotal = max(0, count($videos) - $flagged - $unavailable);
    $brTotal     = (int)($state['eligible_br_total'] ?? 0);
    $intlTotal   = (int)($state['eligible_intl_total'] ?? 0);
    $eligibleTotal = $brTotal + $intlTotal;
    $scannedCount  = count($state['scanned_artists'] ?? []);
    if ($scannedCount === 0) {
        $scannedCount = count($byArtist);
    }
    $brProcessed   = (int)($state['br_processed'] ?? 0);
    $intlProcessed = (int)($state['intl_processed'] ?? 0);
    if ($brProcessed === 0 && ($state['phase'] ?? 'brazilian') === 'brazilian' && $scannedCount > 0) {
        $brProcessed = min($brTotal > 0 ? $brTotal : $scannedCount, $scannedCount);
    }
    $brRemaining   = max(0, $brTotal - $brProcessed);
    $intlRemaining = max(0, $intlTotal - $intlProcessed);
    $intlLocked    = array_key_exists('intl_locked', $state) ? (bool)$state['intl_locked'] : ($brRemaining > 0);
    $covPct        = $eligibleTotal > 0 ? round(min(100, ($scannedCount / $eligibleTotal) * 100), 2) : 0.0;
    $brCovPct      = $brTotal > 0 ? round(min(100, ($brProcessed / $brTotal) * 100), 2) : 0.0;
    $intlCovPct    = $intlTotal > 0 ? round(min(100, ($intlProcessed / $intlTotal) * 100), 2) : 0.0;

    return [
        'total_videos'             => count($videos),
        'active_videos'            => $activeTotal,
        'unavailable_count'        => $unavailable,
        'flagged_existing_count'   => $flagged,
        'official_confirmed'       => $counts['official_confirmed'],
        'official_verified'        => $counts['official_confirmed'],
        'official_channel_pending' => $counts['official_channel_pending'],
        'live_count'               => $counts['ao_vivo'],
        'acoustic_count'           => $counts['acustico'],
        'lyric_count'              => $counts['lyric_video'],
        'cover_count'              => $counts['cover'],
        'unverified_count'         => $counts['unverified'],
        'duplicates_avoided'       => (int)($state['duplicates_avoided'] ?? 0),
        'rejected_count'           => (int)($state['rejected_count'] ?? 0),
        'quality_anomalies'        => (int)($state['quality_anomalies'] ?? 0),
        'queries_executed'         => (int)($state['queries_executed'] ?? 0),
        'quota_timezone'           => $state['quota_timezone'] ?? 'America/Los_Angeles',
        'quota_date'               => $state['quota_date'] ?? polaris_video_quota_date(),
        'quota_used_today'         => $used,
        'quota_daily_limit'        => $limit,
        'quota_safety_margin'      => $margin,
        'quota_batch_available'    => max(0, ($limit - $margin) - $used),
        'quota_remaining_est'      => max(0, $limit - $used),
        'phase'                    => $state['phase'] ?? 'brazilian',
        'eligible_artists_total'   => $eligibleTotal,
        'eligible_br_total'        => $brTotal,
        'eligible_intl_total'      => $intlTotal,
        'br_intl_overlap'          => (int)($state['br_intl_overlap'] ?? 0),
        'br_intl_overlap_sample'   => $state['br_intl_overlap_sample'] ?? [],
        'artists_processed'        => $scannedCount,
        'br_processed'             => $brProcessed,
        'br_remaining'             => $brRemaining,
        'br_coverage_percent'      => $brCovPct,
        'intl_processed'           => $intlProcessed,
        'intl_remaining'           => $intlRemaining,
        'intl_coverage_percent'    => $intlCovPct,
        'intl_locked'              => $intlLocked,
        'coverage_percent'         => $covPct,
        'next_artist'              => $state['next_artist'] ?? null,
        'last_artist_processed'    => $state['last_artist_processed'] ?? null,
        'status'                   => $state['status'] ?? 'idle',
        'cursor_artist_idx'        => (int)($state['cursor_artist_idx'] ?? 0),
        'last_updated'             => $state['last_updated'] ?? null,
        'last_error'               => $state['last_error'] ?? null,
        'by_artist_top'            => array_slice($byArtist, 0, 15, true),
        'by_genre_top'             => array_slice($byGenre, 0, 15, true),
    ];
}

function polaris_video_audit_existing(string $dataDir): array
{
    $videosFile = $dataDir . '/videos_index.json';
    $catFile    = $dataDir . '/catalog_index.json';
    $videos     = is_file($videosFile) ? (json_decode((string)@file_get_contents($videosFile), true) ?: []) : [];
    $catalog    = is_file($catFile) ? (json_decode((string)@file_get_contents($catFile), true) ?: []) : [];

    $tracksByArtist = [];
    foreach ($catalog as $tr) {
        $ak = polaris_video_normalize((string)($tr['artist'] ?? ''));
        if ($ak !== '' && !empty($tr['title'])) {
            $tracksByArtist[$ak][] = $tr['title'];
        }
    }

    $approved = 0; $flagged = 0;
    foreach ($videos as &$v) {
        $artName = trim((string)($v['artist'] ?? ''));
        $artCheck = polaris_video_is_valid_artist(['name' => $artName]);
        $ak = polaris_video_normalize($artName);
        $knownTracks = $tracksByArtist[$ak] ?? [];
        $cls = polaris_video_classify_record($artName, (string)($v['title'] ?? ''), (string)($v['channel'] ?? ''), '', $knownTracks);

        $v['format_type']          = $cls['format_type'];
        $v['verification_status']  = $cls['verification_status'];
        $v['classification_label'] = $cls['classification_label'];
        $v['confidence_score']     = $cls['confidence_score'];
        $v['confidence']           = $cls['confidence'];
        $v['match_signals']        = $cls['match_signals'];

        if (!$artCheck['valid']) {
            $v['audit_status'] = 'flagged';
            $v['audit_reason'] = 'invalid_artist:' . $artCheck['reason'];
            $flagged++;
        } elseif (!$cls['accepted']) {
            $v['audit_status'] = 'flagged';
            $v['audit_reason'] = 'weak_match:' . ($cls['rejection_reason'] ?? 'low_confidence');
            $flagged++;
        } else {
            $v['audit_status'] = 'approved';
            $v['audit_reason'] = null;
            $approved++;
        }
    }
    unset($v);

    @file_put_contents($videosFile, json_encode($videos, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));

    return [
        'ok'       => true,
        'total'    => count($videos),
        'approved' => $approved,
        'flagged'  => $flagged,
    ];
}

function polaris_video_reconcile_state_array(
    array &$state,
    array $videos,
    array $brEligible,
    array $intlEligible,
    bool $allowInternational = false
): void {
    $scannedMap  = is_array($state['scanned_artists'] ?? null) ? $state['scanned_artists'] : [];
    $scannedMeta = is_array($state['scanned_artists_meta'] ?? null) ? $state['scanned_artists_meta'] : [];

    $brKeyToName = [];
    foreach ($brEligible as $ba) {
        $bk = polaris_video_normalize($ba['name'] ?? '');
        if ($bk !== '') $brKeyToName[$bk] = $ba['name'];
    }
    $intlKeyToName = [];
    foreach ($intlEligible as $ia) {
        $ik = polaris_video_normalize($ia['name'] ?? '');
        if ($ik !== '') $intlKeyToName[$ik] = $ia['name'];
    }

    // Backfill from queries_history preserving exact queue origin
    foreach ($state['queries_history'] ?? [] as $qh) {
        $qStr = trim((string)($qh['q'] ?? ''));
        $isIntlQuery = (bool)preg_match('/\bofficial music$/iu', $qStr);
        $qBase = preg_replace('/\s+(m[úu]sica oficial|official music)$/iu', '', $qStr);
        $qk = polaris_video_normalize((string)$qBase);
        if ($qk === '') continue;
        $ts = $qh['at'] ?? date('c');
        if (!isset($scannedMap[$qk])) {
            $scannedMap[$qk] = $ts;
        }
        if (!isset($scannedMeta[$qk])) {
            $scannedMeta[$qk] = [
                'at'           => $ts,
                'origin_queue' => $isIntlQuery ? 'international' : 'brazilian',
                'artist_id'    => 'pm_art_' . substr(md5($qk), 0, 12),
                'name'         => $brKeyToName[$qk] ?? ($intlKeyToName[$qk] ?? (string)$qBase),
            ];
        }
    }

    // Ensure every legacy scanned_artists entry has origin_queue metadata
    foreach ($scannedMap as $sk => $ts) {
        if (!isset($scannedMeta[$sk])) {
            $originQueue = isset($brKeyToName[$sk]) ? 'brazilian' : (isset($intlKeyToName[$sk]) ? 'international' : 'brazilian');
            $scannedMeta[$sk] = [
                'at'           => $ts,
                'origin_queue' => $originQueue,
                'artist_id'    => 'pm_art_' . substr(md5($sk), 0, 12),
                'name'         => $brKeyToName[$sk] ?? ($intlKeyToName[$sk] ?? $sk),
            ];
        }
    }

    // Overlap between BR and Intl eligibility sets (never double-counted)
    $overlapKeys = array_values(array_intersect(array_keys($brKeyToName), array_keys($intlKeyToName)));
    $overlapSample = [];
    foreach ($overlapKeys as $okKey) {
        if ($okKey === 'kevin macleod') {
            array_unshift($overlapSample, $brKeyToName[$okKey]);
        } else {
            $overlapSample[] = $brKeyToName[$okKey];
        }
    }
    $overlapSample = array_slice(array_values(array_unique($overlapSample)), 0, 15);

    $brProcessed = 0;
    $firstUnscannedBrIdx = null;
    foreach ($brEligible as $idx => $ba) {
        $bk = polaris_video_normalize($ba['name'] ?? '');
        if ($bk !== '' && isset($scannedMeta[$bk]) && ($scannedMeta[$bk]['origin_queue'] ?? 'brazilian') === 'brazilian') {
            $brProcessed++;
        } elseif ($bk !== '' && !isset($scannedMap[$bk]) && $firstUnscannedBrIdx === null) {
            $firstUnscannedBrIdx = $idx;
        }
    }

    $intlProcessed = 0;
    $firstUnscannedIntlIdx = null;
    foreach ($intlEligible as $idx => $ia) {
        $ik = polaris_video_normalize($ia['name'] ?? '');
        if ($ik !== '' && isset($scannedMeta[$ik]) && ($scannedMeta[$ik]['origin_queue'] ?? '') === 'international') {
            $intlProcessed++;
        } elseif ($ik !== '' && !isset($scannedMap[$ik]) && $firstUnscannedIntlIdx === null) {
            $firstUnscannedIntlIdx = $idx;
        }
    }

    $brTotal       = count($brEligible);
    $intlTotal     = count($intlEligible);
    $brRemaining   = max(0, $brTotal - $brProcessed);
    $intlRemaining = max(0, $intlTotal - $intlProcessed);
    $intlLocked    = ($brRemaining > 0) || !$allowInternational;

    $lastArtist = $state['last_artist_processed'] ?? null;
    if (!empty($scannedMap)) {
        $latestTs = '';
        $latestKey = '';
        foreach ($scannedMap as $k => $ts) {
            if ((string)$ts >= $latestTs) {
                $latestTs = (string)$ts;
                $latestKey = $k;
            }
        }
        if ($latestKey !== '') {
            $lastArtist = $scannedMeta[$latestKey]['name'] ?? ($brKeyToName[$latestKey] ?? ($intlKeyToName[$latestKey] ?? $latestKey));
        }
    }

    $state['scanned_artists']        = $scannedMap;
    $state['scanned_artists_meta']   = $scannedMeta;
    $state['eligible_br_total']      = $brTotal;
    $state['eligible_intl_total']    = $intlTotal;
    $state['br_intl_overlap']        = count($overlapKeys);
    $state['br_intl_overlap_sample'] = $overlapSample;
    $state['br_processed']           = $brProcessed;
    $state['br_remaining']           = $brRemaining;
    $state['intl_processed']         = $intlProcessed;
    $state['intl_remaining']         = $intlRemaining;
    $state['intl_locked']            = $intlLocked;
    $state['last_artist_processed']  = $lastArtist;

    if ($brRemaining > 0) {
        $state['phase'] = 'brazilian';
        $state['cursor_artist_idx'] = $firstUnscannedBrIdx ?? 0;
        $state['next_artist'] = $brEligible[$state['cursor_artist_idx']]['name'] ?? null;
    } elseif ($allowInternational && $intlRemaining > 0) {
        $state['phase'] = 'international';
        $state['cursor_artist_idx'] = $firstUnscannedIntlIdx ?? 0;
        $state['next_artist'] = $intlEligible[$state['cursor_artist_idx']]['name'] ?? null;
    } else {
        $state['next_artist'] = null;
        if (($state['status'] ?? 'idle') === 'idle') {
            $state['status'] = $intlLocked ? 'br_completed' : 'completed';
        }
    }
}

function polaris_video_reconcile_counters(string $dataDir, bool $allowInternational = false): array
{
    $videosFile = $dataDir . '/videos_index.json';
    $stateFile  = $dataDir . '/video_discovery_state.json';
    $catFile    = $dataDir . '/catalog_index.json';

    $videos  = is_file($videosFile) ? (json_decode((string)@file_get_contents($videosFile), true) ?: []) : [];
    $catalog = is_file($catFile) ? (json_decode((string)@file_get_contents($catFile), true) ?: []) : [];
    $state   = array_merge(
        polaris_video_discovery_default_state(),
        is_file($stateFile) ? (json_decode((string)@file_get_contents($stateFile), true) ?: []) : []
    );

    $brEligible   = polaris_video_eligible_artists($catalog, 'brazilian');
    $intlEligible = polaris_video_eligible_artists($catalog, 'international');

    polaris_video_reconcile_state_array($state, $videos, $brEligible, $intlEligible, $allowInternational);
    @file_put_contents($stateFile, json_encode($state, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));

    return ['ok' => true, 'stats' => polaris_video_catalog_stats($videos, $state)];
}

function polaris_video_integrity_audit(string $dataDir): array
{
    $videosFile = $dataDir . '/videos_index.json';
    $stateFile  = $dataDir . '/video_discovery_state.json';
    $catFile    = $dataDir . '/catalog_index.json';

    $videos  = is_file($videosFile) ? (json_decode((string)@file_get_contents($videosFile), true) ?: []) : [];
    $catalog = is_file($catFile) ? (json_decode((string)@file_get_contents($catFile), true) ?: []) : [];
    $state   = array_merge(
        polaris_video_discovery_default_state(),
        is_file($stateFile) ? (json_decode((string)@file_get_contents($stateFile), true) ?: []) : []
    );

    $brEligible   = polaris_video_eligible_artists($catalog, 'brazilian');
    $intlEligible = polaris_video_eligible_artists($catalog, 'international');
    polaris_video_reconcile_state_array($state, $videos, $brEligible, $intlEligible, false);

    $brMap = [];
    foreach ($brEligible as $ba) {
        $brMap[polaris_video_normalize($ba['name'] ?? '')] = $ba['name'];
    }
    $intlMap = [];
    foreach ($intlEligible as $ia) {
        $intlMap[polaris_video_normalize($ia['name'] ?? '')] = $ia['name'];
    }

    $vidCountByArtist = [];
    foreach ($videos as $v) {
        if (($v['audit_status'] ?? 'approved') === 'flagged') continue;
        $ak = polaris_video_normalize((string)($v['artist'] ?? ''));
        if ($ak !== '') $vidCountByArtist[$ak] = ($vidCountByArtist[$ak] ?? 0) + 1;
    }

    $qSeen = [];
    $repeatedQueries = [];
    $qOrigins = [];
    foreach ($state['queries_history'] ?? [] as $qh) {
        $qTerm = trim((string)($qh['q'] ?? ''));
        $qBase = polaris_video_normalize((string)preg_replace('/\s+(m[úu]sica oficial|official music)$/iu', '', $qTerm));
        if ($qBase !== '') $qOrigins[$qBase] = $qh['at'] ?? '';
        if ($qTerm !== '') {
            if (isset($qSeen[$qTerm])) $repeatedQueries[] = $qTerm;
            $qSeen[$qTerm] = true;
        }
    }

    $processedList = [];
    $outsideBr = [];
    foreach ($state['scanned_artists'] ?? [] as $ak => $ts) {
        $inBr   = isset($brMap[$ak]);
        $inIntl = isset($intlMap[$ak]);
        $name   = $brMap[$ak] ?? ($intlMap[$ak] ?? $ak);
        $origin = isset($qOrigins[$ak]) ? 'batch_discovery' : 'reconciled_history';
        $row = [
            'key'          => $ak,
            'name'         => $name,
            'in_br_queue'  => $inBr,
            'in_intl_queue'=> $inIntl,
            'origin'       => $origin,
            'processed_at' => $ts,
            'videos_count' => $vidCountByArtist[$ak] ?? 0,
        ];
        $processedList[] = $row;
        if (!$inBr) $outsideBr[] = $row;
    }

    @file_put_contents($stateFile, json_encode($state, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));

    return [
        'ok'                      => true,
        'total_scanned_artists'   => count($processedList),
        'br_processed'            => $state['br_processed'],
        'br_remaining'            => $state['br_remaining'],
        'eligible_br_total'       => $state['eligible_br_total'],
        'br_coverage_percent'     => $state['eligible_br_total'] > 0 ? round(($state['br_processed'] / $state['eligible_br_total']) * 100, 2) : 0.0,
        'intl_processed'          => $state['intl_processed'],
        'intl_remaining'          => $state['intl_remaining'],
        'br_intl_overlap'         => $state['br_intl_overlap'],
        'br_intl_overlap_sample'  => $state['br_intl_overlap_sample'],
        'intl_locked'             => $state['intl_locked'],
        'outside_br_queue_count'  => count($outsideBr),
        'outside_br_queue'        => $outsideBr,
        'repeated_queries_count'  => count($repeatedQueries),
        'repeated_queries'        => $repeatedQueries,
        'last_artist_processed'   => $state['last_artist_processed'],
        'next_artist'             => $state['next_artist'],
        'processed_artists'       => $processedList,
    ];
}

function polaris_video_discover_batch(
    string $dataDir,
    callable $httpGetJson,
    int $artistLimit = 20,
    int $pagesPerArtist = 1,
    string $mode = 'run',
    array $requestedArtists = [],
    bool $allowInternational = false,
    bool $strictQuota = false
): array {
    $videosFile = $dataDir . '/videos_index.json';
    $stateFile  = $dataDir . '/video_discovery_state.json';
    $catFile    = $dataDir . '/catalog_index.json';
    $lockFile   = $dataDir . '/video_discovery.lock';

    $lockFp = @fopen($lockFile, 'c+');
    if ($lockFp && !@flock($lockFp, LOCK_EX | LOCK_NB)) {
        @fclose($lockFp);
        return ['ok' => false, 'error' => 'Outro lote de expansão já está em execução. Aguarde a conclusão para proteger a cota.'];
    }

    try {
        $videos = is_file($videosFile) ? (json_decode((string)@file_get_contents($videosFile), true) ?: []) : [];
        $state  = array_merge(
            polaris_video_discovery_default_state(),
            is_file($stateFile) ? (json_decode((string)@file_get_contents($stateFile), true) ?: []) : []
        );

        $apiQuotaDate = polaris_video_quota_date();
        if (($state['quota_date'] ?? '') !== $apiQuotaDate) {
            $state['quota_date'] = $apiQuotaDate;
            $state['quota_used_today'] = 0;
            if ($state['status'] === 'quota_exceeded') $state['status'] = 'idle';
        }

        if ($mode === 'pause') {
            $state['status'] = 'paused';
            @file_put_contents($stateFile, json_encode($state, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
            return ['ok' => true, 'stats' => polaris_video_catalog_stats($videos, $state)];
        }

        $apiKey = getenv('YOUTUBE_API_KEY') ?: (defined('YOUTUBE_API_KEY') ? (string)YOUTUBE_API_KEY : '');
        if ($apiKey === '') {
            return ['ok' => false, 'error' => 'YOUTUBE_API_KEY não configurada.', 'stats' => polaris_video_catalog_stats($videos, $state)];
        }

        $catalog = is_file($catFile) ? (json_decode((string)@file_get_contents($catFile), true) ?: []) : [];
        $tracksByArtist = [];
        foreach ($catalog as $tr) {
            $ak = polaris_video_normalize((string)($tr['artist'] ?? ''));
            if ($ak !== '' && !empty($tr['title'])) {
                $tracksByArtist[$ak][] = $tr['title'];
            }
        }

        $brEligible   = polaris_video_eligible_artists($catalog, 'brazilian');
        $intlEligible = polaris_video_eligible_artists($catalog, 'international');
        polaris_video_reconcile_state_array($state, $videos, $brEligible, $intlEligible, $allowInternational);

        $dirMap = [];
        foreach (array_merge($brEligible, $intlEligible) as $da) {
            $dirMap[polaris_video_normalize($da['name'])] = $da;
        }

        $phase = $state['phase'] ?? 'brazilian';
        if (!empty($requestedArtists)) {
            $artists = [];
            foreach ($requestedArtists as $ra) {
                $ra = trim((string)$ra);
                if ($ra === '') continue;
                $rk = polaris_video_normalize($ra);
                if (isset($dirMap[$rk])) {
                    $artists[] = $dirMap[$rk];
                } else {
                    $artists[] = ['name' => $ra, 'genres' => ['Música Brasileira'], 'track_count' => 1, 'albums' => []];
                }
            }
            $startIdx = 0;
            $artistLimit = count($artists);
        } else {
            if ($phase === 'international' && $state['intl_locked']) {
                $phase = 'brazilian';
                $state['phase'] = 'brazilian';
            }
            $artists  = ($phase === 'international') ? $intlEligible : $brEligible;
            $startIdx = (int)($state['cursor_artist_idx'] ?? 0);
        }

        $seen = [];
        foreach ($videos as $v) {
            if (!empty($v['video_id'])) $seen[$v['video_id']] = true;
        }
        $scannedMap  = is_array($state['scanned_artists'] ?? null) ? $state['scanned_artists'] : [];
        $scannedMeta = is_array($state['scanned_artists_meta'] ?? null) ? $state['scanned_artists_meta'] : [];

        $processed = 0; $added = 0; $nowIso = date('c');
        $batchFetched = 0; $batchRejected = 0; $anomalyTriggered = false;
        $batchReport = [];
        $batchQuotaCap = max(0, (int)($state['quota_daily_limit'] ?? 10000) - (int)($state['quota_safety_margin'] ?? 1000));
        $estimatedCost = $artistLimit * 100 * $pagesPerArtist;
        $actualCost    = 0;
        $quotaAvail    = max(0, $batchQuotaCap - (int)($state['quota_used_today'] ?? 0));

        if ($strictQuota && empty($requestedArtists) && $quotaAvail < $estimatedCost) {
            return [
                'ok'                  => false,
                'error'               => "Saldo de cota insuficiente para concluir o lote com segurança (necessário: {$estimatedCost}, disponível: {$quotaAvail}).",
                'estimated_quota_cost'=> $estimatedCost,
                'actual_quota_cost'   => 0,
                'stats'               => polaris_video_catalog_stats($videos, $state),
            ];
        }

        if ($state['quota_used_today'] + 100 > $batchQuotaCap) {
            $state['status'] = 'quota_exceeded';
            $state['last_error'] = 'Margem de segurança da cota diária atingida (reservado para buscas manuais).';
        }

        for ($i = $startIdx; $i < count($artists) && $processed < $artistLimit && $state['status'] !== 'quota_exceeded'; $i++) {
            $art     = $artists[$i];
            $artName = trim((string)($art['name'] ?? ''));
            $artNorm = polaris_video_normalize($artName);
            $genre   = $art['genres'][0] ?? ($phase === 'international' ? 'Internacional' : 'Música Brasileira');

            $artCheck = polaris_video_is_valid_artist($art);
            if (!$artCheck['valid']) {
                $state['rejected_artists'][] = ['name' => $artName, 'reason' => $artCheck['reason'], 'at' => $nowIso];
                $state['rejected_artists'] = array_slice($state['rejected_artists'], -50);
                $batchReport[] = ['artist' => $artName, 'status' => 'rejected_artist', 'reason' => $artCheck['reason']];
                if (empty($requestedArtists)) $state['cursor_artist_idx'] = $i + 1;
                continue;
            }

            if (empty($requestedArtists) && isset($scannedMap[$artNorm])) {
                $state['cursor_artist_idx'] = $i + 1;
                continue;
            }

            $knownTracks = $tracksByArtist[$artNorm] ?? [];
            $artStats = ['artist' => $artName, 'status' => 'scanned', 'fetched' => 0, 'accepted' => 0, 'rejected' => 0, 'duplicates_avoided' => 0, 'classifications' => []];
            $pageToken = empty($requestedArtists) ? ($state['next_page_token'] ?? '') : '';

            for ($p = 0; $p < $pagesPerArtist; $p++) {
                if ($state['quota_used_today'] + 100 > $batchQuotaCap) {
                    $state['status'] = 'quota_exceeded';
                    $state['last_error'] = 'Margem de segurança da cota diária atingida (reservado para buscas manuais).';
                    break 2;
                }

                $qTerm = $artName . ($phase === 'international' ? ' official music' : ' música oficial');
                $params = [
                    'part'            => 'snippet',
                    'type'            => 'video',
                    'videoEmbeddable' => 'true',
                    'maxResults'      => 15,
                    'q'               => $qTerm,
                    'key'             => $apiKey,
                ];
                if ($pageToken !== '') $params['pageToken'] = $pageToken;

                $url = 'https://www.googleapis.com/youtube/v3/search?' . http_build_query($params);
                $res = $httpGetJson($url, 8);
                $state['queries_executed']++;
                $state['quota_used_today'] += 100;
                $actualCost += 100;

                if (!is_array($res) && ($state['quota_used_today'] + 100 <= $batchQuotaCap)) {
                    usleep(150000);
                    $res = $httpGetJson($url, 8);
                    $state['queries_executed']++;
                    $state['quota_used_today'] += 100;
                    $actualCost += 100;
                }

                if (!is_array($res)) {
                    $state['last_error'] = 'Falha HTTP na consulta para ' . $artName;
                    break;
                }
                if (!empty($res['error'])) {
                    $reason = $res['error']['errors'][0]['reason'] ?? 'apiError';
                    $state['last_error'] = $reason;
                    if (str_contains((string)$reason, 'quota')) {
                        $state['status'] = 'quota_exceeded';
                        break 2;
                    }
                    break;
                }

                $qAccepted = 0; $qDups = 0;
                foreach ($res['items'] ?? [] as $item) {
                    $vid = $item['id']['videoId'] ?? '';
                    if ($vid === '') continue;
                    $artStats['fetched']++;

                    if (isset($seen[$vid])) {
                        $state['duplicates_avoided']++;
                        $artStats['duplicates_avoided']++;
                        $qDups++;
                        continue;
                    }

                    $sn      = $item['snippet'] ?? [];
                    $title   = html_entity_decode((string)($sn['title'] ?? 'Videoclipe'), ENT_QUOTES | ENT_HTML5, 'UTF-8');
                    $channel = trim((string)($sn['channelTitle'] ?? 'Canal'));
                    $desc    = (string)($sn['description'] ?? '');

                    $cls = polaris_video_classify_record($artName, $title, $channel, $desc, $knownTracks);
                    if (!$cls['accepted']) {
                        $state['rejected_count']++;
                        $artStats['rejected']++;
                        $state['rejected_log'][] = [
                            'video_id'         => $vid,
                            'artist'           => $artName,
                            'title'            => $title,
                            'channel'          => $channel,
                            'reason'           => $cls['rejection_reason'],
                            'confidence_score' => $cls['confidence_score'],
                            'at'               => $nowIso,
                        ];
                        $state['rejected_log'] = array_slice($state['rejected_log'], -50);
                        continue;
                    }

                    $seen[$vid] = true;
                    $videos[] = [
                        'video_id'             => $vid,
                        'title'                => $title,
                        'channel'              => $channel,
                        'channel_id'           => $sn['channelId'] ?? '',
                        'url'                  => 'https://www.youtube.com/watch?v=' . $vid,
                        'thumbnail'            => $sn['thumbnails']['high']['url'] ?? ($sn['thumbnails']['default']['url'] ?? ''),
                        'artist'               => $artName,
                        'track_title'          => $title,
                        'album'                => '',
                        'genre'                => $genre,
                        'format_type'          => $cls['format_type'],
                        'verification_status'  => $cls['verification_status'],
                        'classification_label' => $cls['classification_label'],
                        'confidence_score'     => $cls['confidence_score'],
                        'confidence'           => $cls['confidence'],
                        'match_signals'        => $cls['match_signals'],
                        'audit_status'         => 'approved',
                        'published_at'         => $sn['publishedAt'] ?? '',
                        'discovered_at'        => $nowIso,
                        'available'            => true,
                        'source'               => 'YouTube Data API v3',
                    ];
                    $added++;
                    $qAccepted++;
                    $artStats['accepted']++;
                    $vs = $cls['verification_status'];
                    $artStats['classifications'][$vs] = ($artStats['classifications'][$vs] ?? 0) + 1;
                }

                $state['queries_history'][] = [
                    'q' => $qTerm, 'at' => $nowIso, 'accepted' => $qAccepted, 'duplicates' => $qDups,
                ];
                $state['queries_history'] = array_slice($state['queries_history'], -100);

                $pageToken = $res['nextPageToken'] ?? '';
                if (empty($requestedArtists)) $state['next_page_token'] = $pageToken;
                if ($pageToken === '') break;
            }

            $scannedMap[$artNorm] = $nowIso;
            $scannedMeta[$artNorm] = [
                'at'           => $nowIso,
                'origin_queue' => $phase,
                'artist_id'    => $art['artist_id'] ?? ('pm_art_' . substr(md5($artNorm), 0, 12)),
                'name'         => $artName,
            ];
            if (empty($requestedArtists)) {
                if ($phase === 'international') {
                    $state['intl_processed'] = (int)($state['intl_processed'] ?? 0) + 1;
                } else {
                    $state['br_processed'] = (int)($state['br_processed'] ?? 0) + 1;
                }
            }
            $batchFetched  += $artStats['fetched'];
            $batchRejected += $artStats['rejected'];
            $batchReport[] = $artStats;
            if (empty($requestedArtists)) {
                $state['next_page_token'] = '';
                $state['cursor_artist_idx'] = $i + 1;
            }
            $processed++;

            if ($processed >= 5 && $batchFetched >= 40 && ($batchRejected / $batchFetched) > 0.75) {
                $state['status'] = 'paused_quality_anomaly';
                $state['quality_anomalies'] = (int)($state['quality_anomalies'] ?? 0) + 1;
                $state['last_error'] = 'Anomalia de qualidade detectada (>75% rejeição no lote). Lote interrompido para auditoria.';
                $anomalyTriggered = true;
                break;
            }
        }

        $state['scanned_artists']      = $scannedMap;
        $state['scanned_artists_meta'] = $scannedMeta;
        $state['last_updated']         = $nowIso;

        if (!$anomalyTriggered && $state['status'] !== 'quota_exceeded') {
            $state['status'] = 'idle';
        }
        polaris_video_reconcile_state_array($state, $videos, $brEligible, $intlEligible, $allowInternational);

        @file_put_contents($videosFile, json_encode($videos, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
        @file_put_contents($stateFile, json_encode($state, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));

        return [
            'ok'                   => true,
            'artists_scanned'      => $processed,
            'videos_added'         => $added,
            'anomaly_paused'       => $anomalyTriggered,
            'estimated_quota_cost' => $estimatedCost,
            'actual_quota_cost'    => $actualCost,
            'batch_report'         => $batchReport,
            'stats'                => polaris_video_catalog_stats($videos, $state),
        ];
    } finally {
        if ($lockFp) {
            @flock($lockFp, LOCK_UN);
            @fclose($lockFp);
        }
    }
}

function polaris_video_verify_availability(string $dataDir, callable $httpGetJson, int $maxVideos = 250, int $recheckDays = 7): array
{
    $videosFile = $dataDir . '/videos_index.json';
    $stateFile  = $dataDir . '/video_discovery_state.json';
    $videos = is_file($videosFile) ? (json_decode((string)@file_get_contents($videosFile), true) ?: []) : [];
    $state  = array_merge(
        polaris_video_discovery_default_state(),
        is_file($stateFile) ? (json_decode((string)@file_get_contents($stateFile), true) ?: []) : []
    );

    $apiKey = getenv('YOUTUBE_API_KEY') ?: (defined('YOUTUBE_API_KEY') ? (string)YOUTUBE_API_KEY : '');
    if ($apiKey === '') {
        return ['ok' => false, 'error' => 'YOUTUBE_API_KEY não configurada.'];
    }

    $candidates = [];
    $skippedRecent = 0;
    $recheckCutoff = time() - ($recheckDays * 86400);
    foreach ($videos as $idx => $v) {
        if (($v['audit_status'] ?? 'approved') === 'flagged') continue;
        if (!empty($v['availability_checked_at'])) {
            $checkedTs = @strtotime((string)$v['availability_checked_at']);
            if ($checkedTs !== false && $checkedTs > $recheckCutoff) {
                $skippedRecent++;
                continue;
            }
        }
        if (!empty($v['video_id'])) {
            $candidates[$v['video_id']] = $idx;
        }
        if (count($candidates) >= $maxVideos) break;
    }

    if (empty($candidates)) {
        return ['ok' => true, 'checked' => 0, 'available' => 0, 'unavailable' => 0, 'skipped_recently_checked' => $skippedRecent, 'quota_cost' => 0, 'stats' => polaris_video_catalog_stats($videos, $state)];
    }

    $checked = 0; $avail = 0; $unavail = 0; $quotaCost = 0; $nowIso = date('c');
    $batchQuotaCap = max(0, (int)($state['quota_daily_limit'] ?? 10000) - (int)($state['quota_safety_margin'] ?? 1000));

    foreach (array_chunk(array_keys($candidates), 50) as $chunk) {
        if (($state['quota_used_today'] ?? 0) + 1 > $batchQuotaCap) {
            break;
        }
        $url = 'https://www.googleapis.com/youtube/v3/videos?' . http_build_query([
            'part' => 'status',
            'id'   => implode(',', $chunk),
            'key'  => $apiKey,
        ]);
        $res = $httpGetJson($url, 8);
        $state['queries_executed']++;
        $state['quota_used_today']++; // videos.list costs 1 unit per call
        $quotaCost++;
        if (!is_array($res) || !empty($res['error'])) {
            break;
        }

        $statusById = [];
        foreach ($res['items'] ?? [] as $it) {
            if (!empty($it['id'])) {
                $statusById[$it['id']] = $it['status'] ?? [];
            }
        }

        foreach ($chunk as $vid) {
            $idx = $candidates[$vid];
            $st  = $statusById[$vid] ?? null;
            $isOk = is_array($st)
                && (($st['embeddable'] ?? true) === true)
                && in_array($st['privacyStatus'] ?? 'public', ['public', 'unlisted'], true);

            $videos[$idx]['available'] = $isOk;
            $videos[$idx]['availability_checked_at'] = $nowIso;
            $checked++;
            if ($isOk) $avail++;
            else $unavail++;
        }
    }

    $state['last_updated'] = $nowIso;
    @file_put_contents($videosFile, json_encode($videos, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    @file_put_contents($stateFile, json_encode($state, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));

    return [
        'ok'                       => true,
        'checked'                  => $checked,
        'available'                => $avail,
        'unavailable'              => $unavail,
        'skipped_recently_checked' => $skippedRecent,
        'quota_cost'               => $quotaCost,
        'stats'                    => polaris_video_catalog_stats($videos, $state),
    ];
}

function polaris_video_classify_artist_identity(
    string $name,
    array $artistTracks,
    bool $inBr,
    bool $inIntl,
    array $artistVideos = [],
    ?array $mbData = null
): array {
    $cleanName = trim($name);
    $normName  = polaris_video_normalize($cleanName);
    $sources = []; $countries = []; $genres = []; $albums = [];
    $hasBrGenre = false; $hasNonBrCountry = false; $hasBrCountry = false;
    $hasMacedoStars = false; $hasItunes = false; $ptTextHits = 0;

    foreach ($artistTracks as $tr) {
        $src = strtolower(trim((string)($tr['source'] ?? '')));
        if ($src !== '') {
            $sources[$src] = true;
            if (str_contains($src, 'macedo')) $hasMacedoStars = true;
            if (str_contains($src, 'itunes')) $hasItunes = true;
        }
        $cty = strtoupper(trim((string)($tr['country'] ?? '')));
        if ($cty !== '') {
            $countries[$cty] = true;
            if ($cty === 'BR' || $cty === 'BRA') $hasBrCountry = true;
            elseif ($cty !== 'INTL') $hasNonBrCountry = true;
        }
        $alb = trim((string)($tr['album'] ?? ''));
        if ($alb !== '') $albums[$alb] = true;

        $textSample = (string)($tr['title'] ?? '') . ' ' . $alb;
        if (preg_match('/([ãõçáéíóúâêôà]|\b(ao vivo|ac[úu]stico|saudade|cora[çc][ãa]o|voc[êe]|minha|meu|pra|n[ãa]o|s[ãa]o|brasil|noite|vida|paix[ãa]o)\b)/iu', $textSample)) {
            $ptTextHits++;
        }

        $g = trim((string)($tr['genre'] ?? ($tr['category'] ?? '')));
        if ($g !== '') {
            $genres[$g] = true;
            $gl = polaris_lower($g);
            foreach (['sertanejo', 'funk brasileiro', 'baile funk', 'pagode', 'samba', 'mpb', 'forró', 'forro', 'pop nacional', 'música brasileira', 'musica brasileira', 'brasileira', 'axé', 'axe', 'bossa nova', 'música religiosa', 'musica religiosa'] as $bg) {
                if (str_contains($gl, $bg)) {
                    $hasBrGenre = true;
                    break;
                }
            }
        }
    }

    $hasOfficialBrVideo = false;
    foreach ($artistVideos as $av) {
        if (($av['verification_status'] ?? '') === 'official_confirmed' && ($av['audit_status'] ?? 'approved') !== 'flagged') {
            $ch = (string)($av['channel'] ?? '');
            if (preg_match('/(som livre|deckdisc|biscoito fino|mk music|work show|kondzilla|gr6|vevo|oficial|\s-\s*topic$)/iu', $ch)) {
                $hasOfficialBrVideo = true;
                break;
            }
        }
    }

    $sourceKeys = array_keys($sources);
    $openSources = ['archive', 'wikimedia', 'openverse', 'ccmixter'];
    $onlyOpenRepo = !empty($sourceKeys) && count(array_diff($sourceKeys, $openSources)) === 0;

    $mbCountry = strtoupper(trim((string)($mbData['country'] ?? '')));
    $mbType    = trim((string)($mbData['type'] ?? ''));
    $mbId      = trim((string)($mbData['mbid'] ?? ''));
    $stableId  = $mbId !== '' ? ('mb:' . $mbId) : ('pm_art_' . substr(md5($normName), 0, 12));

    $evidences = [];
    if ($hasMacedoStars) $evidences[] = ['signal' => 'macedo_stars_catalog', 'source' => 'catalog_index', 'detail' => 'Catálogo independente Macedo Stars'];
    if ($hasItunes && count($albums) >= 1) $evidences[] = ['signal' => 'itunes_discography', 'source' => 'itunes_preview', 'detail' => count($albums) . ' álbum(ns) indexado(s)'];
    if ($hasBrCountry) $evidences[] = ['signal' => 'br_store_country', 'source' => 'catalog_index', 'detail' => 'Distribuição BR/BRA'];
    if ($hasBrGenre) $evidences[] = ['signal' => 'br_genre_tag', 'source' => 'catalog_index', 'detail' => 'Gênero brasileiro identificado'];
    if ($ptTextHits >= 2) $evidences[] = ['signal' => 'portuguese_discography', 'source' => 'catalog_index', 'detail' => $ptTextHits . ' faixas/álbuns em português'];
    if ($hasOfficialBrVideo) $evidences[] = ['signal' => 'official_br_video', 'source' => 'videos_index', 'detail' => 'Canal oficial/gravadora confirmado'];
    if ($mbId !== '') $evidences[] = ['signal' => 'musicbrainz_match', 'source' => 'MusicBrainz', 'detail' => 'MBID ' . $mbId . ($mbCountry !== '' ? " (país: {$mbCountry})" : '') . ($mbType !== '' ? " (tipo: {$mbType})" : '')];

    $make = function (string $cls, string $entityType, ?string $originCountry, array $traits, int $confScore, string $reason, ?string $pendingReason = null) use (
        $cleanName, $normName, $stableId, $inBr, $inIntl, $artistTracks, $albums, $sourceKeys, $countries, $genres, $evidences
    ) {
        return [
            'name'             => $cleanName,
            'normalized_name'  => $normName,
            'stable_id'        => $stableId,
            'identity_class'   => $cls,
            'entity_type'      => $entityType,
            'origin_country'   => $originCountry,
            'traits'           => array_values(array_unique($traits)),
            'evidences'        => $evidences,
            'confidence_score' => $confScore,
            'confidence'       => $confScore >= 75 ? 'high' : ($confScore >= 50 ? 'medium' : 'low'),
            'evaluated_at'     => date('c'),
            'pending_reason'   => $pendingReason,
            'justification'    => $reason,
            'in_br_eligible'   => $inBr,
            'in_intl_eligible' => $inIntl,
            'in_overlap'       => $inBr && $inIntl,
            'track_count'      => count($artistTracks),
            'albums_count'     => count($albums),
            'sources'          => $sourceKeys,
            'countries'        => array_keys($countries),
            'genres'           => array_slice(array_keys($genres), 0, 5),
        ];
    };

    if ($cleanName === '' || !preg_match('/\p{L}/u', $cleanName) || preg_match('/\b(unknown|desconhecid[oa]|various|v[áa]rios|anonymous|anon)\b/iu', $cleanName)) {
        return $make('unknown_identity', 'unknown', null, ['unknown_identity'], 20, 'Nome genérico ou sem identificação artística verificável.', 'Sem identificação artística');
    }

    if (preg_match('/(wikimedia commons|internet archive|librivox|freesound|openverse|speaker:\s*.*recorder:|biblioteca|acervo|\barchive\b)/iu', $cleanName)) {
        return $make('library_or_archive', 'library_or_archive', null, ['library_or_archive'], 95, 'Identificado como repositório aberto, biblioteca ou atribuição de arquivo.');
    }

    if (preg_match('/(no copyright music|royalty free|copyright free|\bncs\b|audio library|sound effects|background music|karaoke|\bpodcast\b)/iu', $cleanName)) {
        return $make('production_channel', 'production_channel', null, ['production_channel'], 90, 'Canal ou catálogo de produção sonora / músicas livres de direitos.');
    }

    if (preg_match('/\b(records|recordings|music group|gravadora|distribuidora|entertainment|som livre|deckdisc|biscoito fino|mk music|work show|kondzilla|gr6)\b/iu', $cleanName)) {
        return $make('label_or_distributor', 'label_or_distributor', $mbCountry !== '' ? $mbCountry : null, ['label_or_distributor'], 90, 'Identificado como gravadora, selo ou distribuidora.');
    }

    if (preg_match('/\b(kevin macleod|alexi action|incompetech|bensound|audiomachine)\b/iu', $cleanName)) {
        $oc = $mbCountry !== '' ? $mbCountry : (strcasecmp($cleanName, 'Kevin MacLeod') === 0 ? 'US' : null);
        $traits = strcasecmp($cleanName, 'Kevin MacLeod') === 0
            ? ['individual_artist', 'composer_or_producer', 'music_project']
            : ['composer_or_producer', 'music_project'];
        return $make('composer_or_producer', 'composer_or_producer', $oc, $traits, 88, 'Compositor/produtor instrumental identificado por histórico de catálogo e metadados.');
    }

    if (preg_match('/\b(orquestra|orchestra|ensemble|symphony|sinf[ôo]nica|philharmonic|filarm[ôo]nica|quartet|coral|choir)\b/iu', $cleanName)) {
        return $make('music_project', 'music_project', $mbCountry !== '' ? $mbCountry : null, ['music_project'], 85, 'Projeto musical, orquestra ou coletivo instrumental.');
    }

    // MusicBrainz confirmed non-BR country
    if ($mbCountry !== '' && $mbCountry !== 'BR') {
        $et = $mbType === 'Person' ? 'individual_artist' : ($mbType === 'Group' ? 'music_project' : 'international_artist');
        $traits = $mbType === 'Person' ? ['individual_artist', 'international_artist'] : ['international_artist'];
        return $make('international_artist', $et, $mbCountry, $traits, 92, "Origem internacional ({$mbCountry}) corroborada via MusicBrainz.");
    }

    // MusicBrainz confirmed BR country
    if ($mbCountry === 'BR') {
        $et = $mbType === 'Person' ? 'individual_artist' : 'brazilian_artist_confirmed';
        $traits = $mbType === 'Person' ? ['individual_artist', 'brazilian_artist_confirmed'] : ['brazilian_artist_confirmed'];
        return $make('brazilian_artist_confirmed', $et, 'BR', $traits, 95, 'Nacionalidade brasileira (BR) corroborada via MusicBrainz e catálogo Stars Polaris.');
    }

    if ($onlyOpenRepo && ($inBr && $inIntl)) {
        return $make('needs_manual_review', 'individual_artist', null, ['individual_artist', 'needs_manual_review'], 35, 'Origem exclusivamente em repositórios abertos e presente em ambas as filas; sem país documentado.', 'Sem país de origem documentado');
    }

    if ($inBr && $inIntl) {
        if ($hasNonBrCountry && !$hasBrGenre) {
            return $make('international_artist', 'international_artist', null, ['international_artist'], 70, 'Metadados apontam país internacional sem gênero brasileiro confirmado.');
        }
        return $make('needs_manual_review', 'needs_manual_review', null, ['needs_manual_review'], 40, 'Presente na sobreposição entre filas (br_intl_overlap); requer revisão individual.', 'Sobreposição BR/Intl sem corroboração externa');
    }

    if ($inBr) {
        // Multi-signal corroboration (never confirms on store country alone or genre alone!)
        $corroborationSignals = 0;
        if ($hasMacedoStars) $corroborationSignals += 2;
        if ($hasBrGenre) $corroborationSignals++;
        if ($hasItunes && count($albums) >= 2 && $hasBrCountry) $corroborationSignals++;
        if ($ptTextHits >= 2) $corroborationSignals++;
        if ($hasOfficialBrVideo) $corroborationSignals++;

        if ($corroborationSignals >= 3 && !$hasNonBrCountry) {
            $et = preg_match('/(&|\be\b|banda|grupo|trio|os |as )/iu', $cleanName) ? 'music_project' : 'individual_artist';
            return $make('brazilian_artist_confirmed', $et, 'BR', [$et, 'brazilian_artist_confirmed'], 85, 'Corroborado por múltiplos sinais independentes (discografia iTunes/Macedo Stars, gênero brasileiro, repertório em português e/ou vídeo oficial BR).');
        }
        if ($hasBrGenre || $ptTextHits >= 2) {
            return $make('brazilian_artist_candidate', 'brazilian_artist_candidate', null, ['brazilian_artist_candidate'], 60, 'Sinais parciais brasileiros identificados, aguardando corroboração adicional de origem.', 'Aguardando corroboração de país de origem');
        }
        return $make('needs_manual_review', 'needs_manual_review', null, ['needs_manual_review'], 35, 'Elegível apenas por loja/distribuição BR sem evidência suficiente de nacionalidade.', 'Evidência insuficiente para confirmação');
    }

    return $make('international_artist', 'international_artist', null, ['international_artist'], 75, 'Artista classificado exclusivamente na fila internacional.');
}

function polaris_video_identity_audit(string $dataDir, ?callable $httpGetJson = null, bool $enrichMb = false, int $mbLimit = 20): array
{
    $catFile     = $dataDir . '/catalog_index.json';
    $stateFile   = $dataDir . '/video_discovery_state.json';
    $videosFile  = $dataDir . '/videos_index.json';
    $mbCacheFile = $dataDir . '/mb_identity_cache.json';
    $outFile     = $dataDir . '/artist_identities_audit.json';

    $catalog = is_file($catFile) ? (json_decode((string)@file_get_contents($catFile), true) ?: []) : [];
    $videos  = is_file($videosFile) ? (json_decode((string)@file_get_contents($videosFile), true) ?: []) : [];
    $mbCache = is_file($mbCacheFile) ? (json_decode((string)@file_get_contents($mbCacheFile), true) ?: []) : [];
    $prevOut = is_file($outFile) ? (json_decode((string)@file_get_contents($outFile), true) ?: []) : [];
    $prevMap = is_array($prevOut['by_key'] ?? null) ? $prevOut['by_key'] : [];
    $state   = array_merge(
        polaris_video_discovery_default_state(),
        is_file($stateFile) ? (json_decode((string)@file_get_contents($stateFile), true) ?: []) : []
    );

    $brEligible   = polaris_video_eligible_artists($catalog, 'brazilian');
    $intlEligible = polaris_video_eligible_artists($catalog, 'international');

    $tracksByArtist = [];
    foreach ($catalog as $tr) {
        $ak = polaris_video_normalize((string)($tr['artist'] ?? ''));
        if ($ak !== '') $tracksByArtist[$ak][] = $tr;
    }
    $videosByArtist = [];
    foreach ($videos as $v) {
        $ak = polaris_video_normalize((string)($v['artist'] ?? ''));
        if ($ak !== '') $videosByArtist[$ak][] = $v;
    }

    $brKeys = [];
    foreach ($brEligible as $ba) {
        $k = polaris_video_normalize($ba['name'] ?? '');
        if ($k !== '') $brKeys[$k] = $ba['name'];
    }
    $intlKeys = [];
    foreach ($intlEligible as $ia) {
        $k = polaris_video_normalize($ia['name'] ?? '');
        if ($k !== '') $intlKeys[$k] = $ia['name'];
    }

    $priorityTargets = [
        'skank', 'wesley safadao', 'bruno & marrone', 'gloria groove', 'kevinho',
        'ana carolina', 'pedro sampaio', 'o rappa', 'engenheiros do hawaii', 'capital inicial',
        'iza', 'gilberto gil', 'lulu santos', 'titas', 'davi sacer',
        'kevin macleod', 'marcel coenders', 'alexi action',
    ];

    if ($enrichMb && $httpGetJson !== null) {
        $mbFetched = 0;
        foreach ($priorityTargets as $ptk) {
            if ($mbFetched >= $mbLimit) break;
            if (isset($mbCache[$ptk])) continue;
            $disp = $brKeys[$ptk] ?? ($intlKeys[$ptk] ?? '');
            if ($disp === '') continue;
            $mbUrl = 'https://musicbrainz.org/ws/2/artist/?query=' . urlencode('artist:"' . $disp . '"') . '&fmt=json&limit=3';
            $res = $httpGetJson($mbUrl, 6);
            $mbFetched++;
            if (is_array($res) && !empty($res['artists'])) {
                foreach ($res['artists'] as $mba) {
                    if (polaris_video_normalize((string)($mba['name'] ?? '')) === $ptk) {
                        $mbCache[$ptk] = [
                            'mbid'    => $mba['id'] ?? '',
                            'name'    => $mba['name'] ?? $disp,
                            'country' => $mba['country'] ?? ($mba['area']['iso-3166-1-codes'][0] ?? ''),
                            'type'    => $mba['type'] ?? '',
                        ];
                        break;
                    }
                }
            }
            if (!isset($mbCache[$ptk])) {
                $mbCache[$ptk] = ['mbid' => '', 'country' => '', 'type' => ''];
            }
            if ($mbFetched < $mbLimit) @usleep(350000);
        }
        @file_put_contents($mbCacheFile, json_encode($mbCache, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
    }

    $allKeys = array_unique(array_merge(array_keys($brKeys), array_keys($intlKeys)));
    $counts = [
        'brazilian_artist_confirmed' => 0,
        'brazilian_artist_candidate' => 0,
        'international_artist'       => 0,
        'individual_artist'          => 0,
        'composer_or_producer'       => 0,
        'music_project'              => 0,
        'label_or_distributor'       => 0,
        'library_or_archive'         => 0,
        'production_channel'         => 0,
        'unknown_identity'           => 0,
        'needs_manual_review'        => 0,
    ];
    $individualTraitCount = 0;
    $composerTraitCount   = 0;

    $reviewCases = [];
    $priorityResults = [];
    $specialTargets = ['wikimedia commons', 'infraction no copyright music', 'kevin macleod', 'alexi action', 'marcel coenders'];
    $specialCases = [];
    $byKeyOut = [];

    foreach ($allKeys as $k) {
        $displayName = $brKeys[$k] ?? $intlKeys[$k];
        $inBr   = isset($brKeys[$k]);
        $inIntl = isset($intlKeys[$k]);
        $cls = polaris_video_classify_artist_identity(
            $displayName,
            $tracksByArtist[$k] ?? [],
            $inBr,
            $inIntl,
            $videosByArtist[$k] ?? [],
            $mbCache[$k] ?? null
        );
        if (isset($prevMap[$k]['identity_class']) && $prevMap[$k]['identity_class'] !== $cls['identity_class']) {
            $cls['previous_class'] = $prevMap[$k]['identity_class'];
        }
        $ic = $cls['identity_class'];
        $counts[$ic] = ($counts[$ic] ?? 0) + 1;
        if (in_array('individual_artist', $cls['traits'], true)) $individualTraitCount++;
        if (in_array('composer_or_producer', $cls['traits'], true)) $composerTraitCount++;

        $byKeyOut[$k] = [
            'identity_class' => $ic,
            'entity_type'    => $cls['entity_type'],
            'origin_country' => $cls['origin_country'],
            'stable_id'      => $cls['stable_id'],
            'evaluated_at'   => $cls['evaluated_at'],
        ];

        if (in_array($k, $specialTargets, true)) {
            $specialCases[] = $cls;
        }
        if (in_array($k, $priorityTargets, true)) {
            $priorityResults[] = $cls;
        }
        if ($ic === 'needs_manual_review' && count($reviewCases) < 30) {
            $reviewCases[] = $cls;
        }
    }

    $prevReviewCount = (int)($prevOut['summary']['needs_manual_review'] ?? 2272);
    $curReviewCount  = (int)$counts['needs_manual_review'];
    $reductionPct    = $prevReviewCount > 0 ? round((($prevReviewCount - $curReviewCount) / $prevReviewCount) * 100, 2) : 0.0;

    @file_put_contents($outFile, json_encode([
        'generated_at' => date('c'),
        'summary'      => $counts,
        'special_cases'=> $specialCases,
        'by_key'       => $byKeyOut,
    ], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));

    $nonArtistic = $counts['label_or_distributor'] + $counts['library_or_archive'] + $counts['production_channel'];
    $stats = polaris_video_catalog_stats($videos, $state);

    return [
        'ok'                         => true,
        'zero_youtube_quota_used'    => true,
        'audited_identities'         => count($allKeys),
        'eligible_artists_total'     => count($allKeys),
        'eligible_br_total'          => count($brEligible),
        'eligible_intl_total'        => count($intlEligible),
        'br_intl_overlap'            => (int)($stats['br_intl_overlap'] ?? 0),
        'brazilian_artist_confirmed' => $counts['brazilian_artist_confirmed'],
        'brazilian_artist_candidate' => $counts['brazilian_artist_candidate'],
        'international_artist'       => $counts['international_artist'],
        'individual_artist_count'    => $individualTraitCount,
        'composer_or_producer_count' => $composerTraitCount,
        'music_project'              => $counts['music_project'],
        'non_artistic_entities'      => $nonArtistic,
        'label_or_distributor'       => $counts['label_or_distributor'],
        'library_or_archive'         => $counts['library_or_archive'],
        'production_channel'         => $counts['production_channel'],
        'unknown_identity'           => $counts['unknown_identity'],
        'needs_manual_review'        => $curReviewCount,
        'previous_needs_review'      => $prevReviewCount,
        'review_reduction_percent'   => $reductionPct,
        'classification_breakdown'   => $counts,
        'priority_sample_results'    => $priorityResults,
        'special_cases'              => $specialCases,
        'review_cases_sample'        => $reviewCases,
        'br_processed'               => $stats['br_processed'],
        'intl_processed'             => $stats['intl_processed'],
        'intl_locked'                => $stats['intl_locked'],
        'next_artist'                => $stats['next_artist'],
        'active_videos'              => $stats['active_videos'],
        'quota_used_today'           => $stats['quota_used_today'],
    ];
}
