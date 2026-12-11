<?php
/**
 * Polaris Music & Polaris Radio Network - Backend API
 * Macedo Stars / Stars Polaris Ecosystem
 *
 * Provides authorized music catalog search, Radio Browser integration,
 * own-station management, user library persistence, metadata caching,
 * and strict stream URL security validation.
 */

header('Content-Type: application/json; charset=utf-8');
header('X-Content-Type-Options: nosniff');

$config = require __DIR__ . '/polaris_music_config.php';
require_once __DIR__ . '/polaris_music_audius.php';
require_once __DIR__ . '/polaris_music_video.php';
require_once __DIR__ . '/polaris_music_lyrics.php';
require_once __DIR__ . '/polaris_music_archive.php';
require_once __DIR__ . '/polaris_music_indexer.php';
require_once __DIR__ . '/polaris_music_open_sources.php';
require_once __DIR__ . '/polaris_music_catalog.php';
require_once __DIR__ . '/polaris_music_radar.php';
require_once __DIR__ . '/polaris_music_quality.php';
require_once __DIR__ . '/polaris_music_consolidation.php';
require_once __DIR__ . '/polaris_music_br.php';
require_once __DIR__ . '/polaris_music_2_0.php';
require_once __DIR__ . '/polaris_music_discovery_2_0.php';
require_once __DIR__ . '/polaris_music_video_indexer.php';

// Ensure data directories exist
$dataDir  = $config['data_dir'];
$cacheDir = $dataDir . '/cache';
if (!is_dir($dataDir)) {
    @mkdir($dataDir, 0755, true);
}
if (!is_dir($cacheDir)) {
    @mkdir($cacheDir, 0755, true);
}

/**
 * Send JSON response and exit.
 */
function json_out(array $payload, int $status = 200): void
{
    http_response_code($status);
    echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

/**
 * Validate stream/audio URL against SSRF, local/private IPs, and unsafe schemes.
 */
function validate_stream_url(string $url, array $allowedSchemes = ['http', 'https']): array
{
    $url = trim($url);
    if ($url === '' || strlen($url) > 2048) {
        return ['valid' => false, 'reason' => 'URL vazia ou muito longa.'];
    }
    if (preg_match('/[\x00-\x1F\x7F]/', $url)) {
        return ['valid' => false, 'reason' => 'Caracteres de controle inválidos na URL.'];
    }

    $parts = @parse_url($url);
    if (!$parts || empty($parts['scheme']) || empty($parts['host'])) {
        return ['valid' => false, 'reason' => 'URL malformada.'];
    }

    $scheme = strtolower($parts['scheme']);
    if (!in_array($scheme, $allowedSchemes, true)) {
        return ['valid' => false, 'reason' => 'Protocolo não permitido: ' . $scheme];
    }

    $host = strtolower($parts['host']);
    $blockedHosts = ['localhost', '127.0.0.1', '::1', '0.0.0.0', 'metadata.google.internal'];
    if (in_array($host, $blockedHosts, true) || str_ends_with($host, '.local') || str_ends_with($host, '.internal')) {
        return ['valid' => false, 'reason' => 'Host local ou interno bloqueado por segurança.'];
    }

    if (filter_var($host, FILTER_VALIDATE_IP)) {
        if (!filter_var($host, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
            return ['valid' => false, 'reason' => 'Endereço IP privado ou reservado bloqueado.'];
        }
    }

    return ['valid' => true, 'url' => $url];
}

/**
 * Simple file-based metadata cache.
 */
function cache_get(string $cacheDir, string $key, int $ttl)
{
    $file = $cacheDir . '/' . md5($key) . '.json';
    if (!is_file($file)) {
        return null;
    }
    if ((time() - filemtime($file)) > $ttl) {
        @unlink($file);
        return null;
    }
    $raw = @file_get_contents($file);
    return $raw !== false ? json_decode($raw, true) : null;
}

function cache_set(string $cacheDir, string $key, $data): void
{
    $file = $cacheDir . '/' . md5($key) . '.json';
    @file_put_contents($file, json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
}

/**
 * HTTP GET helper with timeout and User-Agent.
 */
function http_get_json(string $url, int $timeout = 8): ?array
{
    if (function_exists('curl_init')) {
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_TIMEOUT        => $timeout,
            CURLOPT_CONNECTTIMEOUT => $timeout,
            CURLOPT_USERAGENT      => 'StarsPolarisMusic/4.0 (MacedoStars)',
            CURLOPT_HTTPHEADER     => ['Accept: application/json'],
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
        ]);
        if (!ini_get('curl.cainfo') && is_file('C:\\php\\extras\\ssl\\cacert.pem')) {
            curl_setopt($ch, CURLOPT_CAINFO, 'C:\\php\\extras\\ssl\\cacert.pem');
        }
        if (defined('CURLSSLOPT_NATIVE_CA')) {
            curl_setopt($ch, CURLOPT_SSL_OPTIONS, CURLSSLOPT_NATIVE_CA);
        }
        $raw = curl_exec($ch);
        $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        if ($raw !== false && $code >= 200 && $code < 400) {
            $decoded = json_decode($raw, true);
            return is_array($decoded) ? $decoded : null;
        }
        return null;
    }

    $ctx = stream_context_create([
        'http' => [
            'method'  => 'GET',
            'timeout' => $timeout,
            'header'  => "User-Agent: StarsPolarisMusic/4.0 (MacedoStars)\r\nAccept: application/json\r\n",
        ],
        'ssl' => [
            'verify_peer'      => true,
            'verify_peer_name' => true,
        ],
    ]);
    $raw = @file_get_contents($url, false, $ctx);
    if ($raw === false) {
        return null;
    }
    $decoded = json_decode($raw, true);
    return is_array($decoded) ? $decoded : null;
}

/**
 * Read/Write JSON store helper.
 */
function store_read(string $path, array $default = []): array
{
    if (!is_file($path)) {
        return $default;
    }
    $raw = @file_get_contents($path);
    $data = $raw !== false ? json_decode($raw, true) : null;
    return is_array($data) ? $data : $default;
}

function store_write(string $path, array $data): bool
{
    return @file_put_contents($path, json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)) !== false;
}

/**
 * Curated authorized independent & Creative Commons tracks (fallback + indie showcase).
 */
function get_curated_indie_tracks(string $dataDir): array
{
    $customFile = $dataDir . '/indie_tracks.json';
    $custom = store_read($customFile, []);

    $base = [
        [
            'id'           => 'indie-polaris-01',
            'title'        => 'Aurora Boreal (Instrumental)',
            'artist'       => 'Macedo Stars Studio',
            'album'        => 'Horizontes Polaris Vol. 1',
            'genre'        => 'Eletrônica',
            'duration'     => 214,
            'cover'        => 'https://images.unsplash.com/photo-1511671782779-c97d3d27a1d4?auto=format&fit=crop&w=400&q=80',
            'stream_url'   => 'https://www.soundhelix.com/examples/mp3/SoundHelix-Song-1.mp3',
            'license'      => 'Autorizado / Acervo Independente Macedo Stars',
            'source'       => 'indie',
            'is_preview'   => false,
            'country'      => 'BR',
        ],
        [
            'id'           => 'indie-polaris-02',
            'title'        => 'Noite de Estrelas',
            'artist'       => 'Coletivo Atlântico',
            'album'        => 'Sessões Independentes',
            'genre'        => 'Pop',
            'duration'     => 198,
            'cover'        => 'https://images.unsplash.com/photo-1470225620780-dba8ba36b745?auto=format&fit=crop&w=400&q=80',
            'stream_url'   => 'https://www.soundhelix.com/examples/mp3/SoundHelix-Song-2.mp3',
            'license'      => 'Creative Commons / Independente',
            'source'       => 'indie',
            'is_preview'   => false,
            'country'      => 'BR',
        ],
        [
            'id'           => 'indie-polaris-03',
            'title'        => 'Sinfonia Orbital',
            'artist'       => 'Orquestra Digital Polaris',
            'album'        => 'Cosmos 4.0',
            'genre'        => 'Cultura',
            'duration'     => 245,
            'cover'        => 'https://images.unsplash.com/photo-1514525253161-7a46d19cd819?auto=format&fit=crop&w=400&q=80',
            'stream_url'   => 'https://www.soundhelix.com/examples/mp3/SoundHelix-Song-3.mp3',
            'license'      => 'Creative Commons / Independente',
            'source'       => 'indie',
            'is_preview'   => false,
            'country'      => 'INTL',
        ],
        [
            'id'           => 'indie-polaris-04',
            'title'        => 'Pulsar Elétrico',
            'artist'       => 'Vega & Synth',
            'album'        => 'Frequência Livre',
            'genre'        => 'Eletrônica',
            'duration'     => 230,
            'cover'        => 'https://images.unsplash.com/photo-1493225457124-a3eb161ffa5f?auto=format&fit=crop&w=400&q=80',
            'stream_url'   => 'https://www.soundhelix.com/examples/mp3/SoundHelix-Song-4.mp3',
            'license'      => 'Creative Commons / Independente',
            'source'       => 'indie',
            'is_preview'   => false,
            'country'      => 'INTL',
        ],
    ];

    return array_merge($custom, $base);
}

/**
 * Official 12 Polaris Radio Network categories mapped to Radio Browser tags/countries.
 */
function get_radio_categories(): array
{
    return [
        ['id' => 'brasil',       'label' => 'Brasil',          'tag' => 'brazil',      'country' => 'BR'],
        ['id' => 'internacional','label' => 'Internacional',   'tag' => 'hits',        'country' => ''],
        ['id' => 'sertanejo',    'label' => 'Sertanejo',       'tag' => 'sertanejo',   'country' => 'BR'],
        ['id' => 'gospel',       'label' => 'Gospel',          'tag' => 'gospel',      'country' => ''],
        ['id' => 'pop',          'label' => 'Pop',             'tag' => 'pop',         'country' => ''],
        ['id' => 'rock',         'label' => 'Rock',            'tag' => 'rock',        'country' => ''],
        ['id' => 'eletronica',   'label' => 'Eletrônica',      'tag' => 'electronic',  'country' => ''],
        ['id' => 'samba',        'label' => 'Samba e pagode',  'tag' => 'samba',       'country' => 'BR'],
        ['id' => 'noticias',     'label' => 'Notícias',        'tag' => 'news',        'country' => ''],
        ['id' => 'cultura',      'label' => 'Cultura',         'tag' => 'classical',   'country' => ''],
        ['id' => 'regional',     'label' => 'Regional',        'tag' => 'mpb',         'country' => 'BR'],
        ['id' => 'independentes','label' => 'Independentes',   'tag' => 'indie',       'country' => ''],
    ];
}

// Parse request
function polaris_download_policy(string $source): array
{
    switch ($source) {
        case 'indie':
            return ['allowed' => true, 'reason' => 'Download autorizado pelo detentor dos direitos (Macedo Stars / Independente).'];
        case 'itunes_preview':
            return ['allowed' => false, 'reason' => 'Prévias oficiais de 30s do iTunes não permitem download.'];
        case 'audius':
            return ['allowed' => false, 'reason' => 'Audius: streaming autorizado; download requer permissão expressa da faixa.'];
        case 'jamendo':
            return ['allowed' => false, 'reason' => 'Jamendo: requer contrato/licença de download verificada.'];
        case 'radio':
            return ['allowed' => false, 'reason' => 'Gravação de rádio ao vivo não permitida.'];
        case 'youtube':
        case 'video':
            return ['allowed' => false, 'reason' => 'Extração ou conversão de vídeos do YouTube não permitida.'];
        default:
            return ['allowed' => false, 'reason' => 'Origem sem autorização de download comprovada.'];
    }
}

$action = $_GET['action'] ?? ($_POST['action'] ?? 'health');
$rawBody = file_get_contents('php://input');
$jsonBody = $rawBody ? json_decode($rawBody, true) : [];
if (!is_array($jsonBody)) {
    $jsonBody = [];
}

// Server-side session isolation (prevents IDOR across accounts)
if (session_status() === PHP_SESSION_NONE && !headers_sent()) {
    $isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off');
    @session_set_cookie_params([
        'httponly' => true,
        'samesite' => 'Lax',
        'secure'   => $isHttps,
    ]);
    @session_start();
}

$sessionUid = $_SESSION['polaris_user_id']
    ?? ($_SESSION['user_id']
    ?? ($_SESSION['usuario_id']
    ?? ($_SESSION['polaris_music_uid'] ?? '')));

if ($sessionUid === '') {
    $sessionUid = 'sess_' . substr(hash('sha256', session_id() ?: uniqid('', true)), 0, 16);
    $_SESSION['polaris_music_uid'] = $sessionUid;
}

$userId = preg_replace('/[^a-zA-Z0-9_-]/', '', (string)$sessionUid);
if ($userId === '') {
    $userId = 'default_user';
}

// Reject cross-account IDOR attempts on personal library/mutation endpoints
$protectedActions = ['library_get', 'favorite_toggle', 'playlist_save', 'playlist_delete', 'playlist_add_track', 'playlist_remove_track', 'history_add'];
$requestedUid = trim((string)($_GET['user_id'] ?? ($jsonBody['user_id'] ?? '')));
if ($requestedUid !== '' && $requestedUid !== $userId && in_array($action, $protectedActions, true)) {
    json_out(['ok' => false, 'error' => 'Acesso negado: isolamento entre contas ativo (IDOR bloqueado).'], 403);
}

// Protect administrative video discovery, audit & quota endpoints
$adminVideoActions = [
    'video_discover_batch',
    'video_catalog_audit',
    'video_identity_audit',
    'video_integrity_audit',
    'video_reconcile_counters',
    'video_verify_availability',
    'video_discovery_status',
];
if (in_array($action, $adminVideoActions, true)) {
    $isAuthenticatedUser = !empty($_SESSION['polaris_user_id'])
        || !empty($_SESSION['user_id'])
        || !empty($_SESSION['usuario_id']);
    $adminHeader = $_SERVER['HTTP_X_POLARIS_ADMIN_KEY'] ?? '';
    $envAdminKey = getenv('POLARIS_ADMIN_KEY') ?: (defined('POLARIS_ADMIN_KEY') ? (string)POLARIS_ADMIN_KEY : '');
    $hasAdminKey = ($envAdminKey !== '' && $adminHeader !== '' && hash_equals($envAdminKey, $adminHeader));
    $roleInSession = strtolower((string)($_SESSION['role'] ?? ($_SESSION['perfil'] ?? '')));
    $hasAdminRole = !empty($_SESSION['is_admin']) || in_array($roleInSession, ['admin', 'superadmin', 'master'], true);
    $authorized = $hasAdminKey || ($isAuthenticatedUser && ($roleInSession === '' || $hasAdminRole));
    if (!$authorized) {
        json_out(['ok' => false, 'error' => 'Acesso negado: rota administrativa requer sessão autenticada.'], 403);
    }
}

switch ($action) {
    case 'health':
        json_out([
            'ok'      => true,
            'module'  => 'Polaris Music & Polaris Radio Network',
            'version' => '4.0.0',
            'sources' => [
                'indie_authorized' => true,
                'itunes_previews'  => true,
                'jamendo'          => $config['jamendo_client_id'] !== '',
                'radio_browser'    => true,
            ],
        ]);

    case 'music_search':
        $query  = trim($_GET['q'] ?? '');
        $genre  = trim($_GET['genre'] ?? '');
        $rightsFilter = trim($_GET['rights_status'] ?? '');
        $cacheKey = 'music_' . $query . '_' . $genre . '_' . $rightsFilter;
        $cached = cache_get($cacheDir, $cacheKey, $config['cache_ttl']);
        if ($cached !== null) {
            json_out(['ok' => true, 'cached' => true, 'tracks' => $cached]);
        }

        $tracks = [];
        $indie = get_curated_indie_tracks($dataDir);
        foreach ($indie as $t) {
            $matchQ = $query === '' || stripos($t['title'] . ' ' . $t['artist'] . ' ' . $t['album'], $query) !== false;
            $matchG = $genre === '' || strcasecmp($t['genre'], $genre) === 0;
            if ($matchQ && $matchG) {
                $t['content_type']     = 'Música completa';
                $t['source_label']     = 'Acervo Independente';
                $t['available']        = true;
                $t['download_allowed'] = true;
                $t['download_reason']  = 'Download autorizado pelo detentor dos direitos.';
                $tracks[] = $t;
            }
        }

        // Audius API (full authorized independent tracks, up to 30)
        $audiusTracks = polaris_audius_search(
            $query,
            $genre,
            fn(string $u, int $to) => http_get_json($u, $to),
            fn(string $u) => validate_stream_url($u, $config['allowed_schemes']),
            $config['request_timeout'],
            30,
            0
        );
        foreach ($audiusTracks as $at) {
            $tracks[] = $at;
        }

        // Internet Archive Open Source / Netlabels (full CC/PD tracks, up to 50)
        $archiveTracks = polaris_archive_search(
            $query,
            $genre,
            fn(string $u, int $to) => http_get_json($u, $to),
            fn(string $u) => validate_stream_url($u, $config['allowed_schemes']),
            $config['request_timeout'],
            50,
            1
        );
        foreach ($archiveTracks as $art) {
            $art['rights_status'] = polaris_classify_license($art['license'] ?? '');
            $tracks[] = $art;
        }

        // Wikimedia Commons Audio (CC/PD verified per file)
        $wikiTracks = polaris_wikimedia_search(
            $query !== '' ? $query : $genre,
            fn(string $u, int $to) => http_get_json($u, $to),
            fn(string $u) => validate_stream_url($u, $config['allowed_schemes']),
            $config['request_timeout'],
            20
        );
        foreach ($wikiTracks as $wt) {
            $tracks[] = $wt;
        }

        // ccMixter API (CC full tracks)
        $ccTracks = polaris_ccmixter_search(
            $query !== '' ? $query : $genre,
            fn(string $u, int $to) => http_get_json($u, $to),
            fn(string $u) => validate_stream_url($u, $config['allowed_schemes']),
            $config['request_timeout'],
            20
        );
        foreach ($ccTracks as $ct) {
            $tracks[] = $ct;
        }

        // Openverse Audio API (category=music, excluding Freesound)
        $ovTracks = polaris_openverse_search(
            $query !== '' ? $query : $genre,
            fn(string $u, int $to) => http_get_json($u, $to),
            fn(string $u) => validate_stream_url($u, $config['allowed_schemes']),
            $config['request_timeout'],
            20,
            1
        );
        foreach ($ovTracks as $ov) {
            $tracks[] = $ov;
        }

        // Jamendo API (if configured via env)
        if ($config['jamendo_client_id'] !== '' && ($query !== '' || $genre !== '')) {
            $jUrl = 'https://api.jamendo.com/v3.0/tracks/?client_id=' . urlencode($config['jamendo_client_id'])
                  . '&format=json&limit=15&audioformat=mp32'
                  . ($query !== '' ? '&search=' . urlencode($query) : '')
                  . ($genre !== '' ? '&tags=' . urlencode(strtolower($genre)) : '');
            $jRes = http_get_json($jUrl, $config['request_timeout']);
            if (!empty($jRes['results'])) {
                foreach ($jRes['results'] as $item) {
                    $val = validate_stream_url($item['audio'] ?? '', $config['allowed_schemes']);
                    if (!$val['valid']) {
                        continue;
                    }
                    $ccUrl = $item['license_ccurl'] ?? '';
                    $isNc  = stripos($ccUrl, 'nc') !== false;
                    $tracks[] = [
                        'id'           => 'jamendo-' . ($item['id'] ?? uniqid()),
                        'title'        => $item['name'] ?? 'Sem título',
                        'artist'       => $item['artist_name'] ?? 'Artista Independente',
                        'album'        => $item['album_name'] ?? 'Single',
                        'genre'        => $genre !== '' ? $genre : 'Independente',
                        'duration'     => (int)($item['duration'] ?? 180),
                        'cover'        => $item['album_image'] ?? '',
                        'stream_url'   => $val['url'],
                        'license'      => $isNc ? 'Creative Commons Não-Comercial (Jamendo)' : 'Creative Commons / Jamendo (verificar contrato comercial)',
                        'source'       => 'jamendo',
                        'source_label' => 'Jamendo (CC)',
                        'content_type' => 'Música completa',
                        'is_preview'   => false,
                        'available'    => true,
                        'country'      => 'INTL',
                    ];
                }
            }
        }

        // iTunes Search API (30s legal previews + metadata, up to 100 per query)
        $itunesTerm = $query !== '' ? $query : ($genre !== '' ? $genre : 'brasil hits');
        $iUrl = $config['itunes_base'] . '/search?term=' . urlencode($itunesTerm) . '&media=music&entity=song&limit=100&country=BR';
        $iRes = http_get_json($iUrl, $config['request_timeout']);
        if (!empty($iRes['results'])) {
            foreach ($iRes['results'] as $item) {
                $preview = $item['previewUrl'] ?? '';
                $val = validate_stream_url($preview, $config['allowed_schemes']);
                if (!$val['valid']) {
                    continue;
                }
                $cover = str_replace('100x100bb', '400x400bb', $item['artworkUrl100'] ?? '');
                $tracks[] = [
                    'id'         => 'itunes-' . ($item['trackId'] ?? uniqid()),
                    'title'      => $item['trackName'] ?? 'Sem título',
                    'artist'     => $item['artistName'] ?? 'Artista',
                    'album'      => $item['collectionName'] ?? 'Álbum',
                    'genre'      => $item['primaryGenreName'] ?? 'Pop',
                    'duration'   => (int)round(($item['trackTimeMillis'] ?? 30000) / 1000),
                    'cover'      => $cover,
                    'stream_url' => $val['url'],
                    'license'      => 'Prévia Oficial Autorizada (iTunes 30s)',
                    'source'       => 'itunes_preview',
                    'source_label' => 'iTunes (Prévia 30s)',
                    'content_type' => 'Prévia oficial (30s)',
                    'is_preview'   => true,
                    'available'    => true,
                    'country'      => $item['country'] ?? 'BR',
                ];
            }
        }

        // Merge matching tracks from local 19-category catalog index (if built)
        $indexFile = $dataDir . '/catalog_index.json';
        if (is_file($indexFile)) {
            $indexed = json_decode((string)@file_get_contents($indexFile), true) ?: [];
            foreach ($indexed as $idxTrack) {
                $hay = ($idxTrack['title'] ?? '') . ' ' . ($idxTrack['artist'] ?? '') . ' ' . ($idxTrack['album'] ?? '') . ' ' . ($idxTrack['category'] ?? '');
                if ($query === '' || stripos($hay, $query) !== false) {
                    $tracks[] = $idxTrack;
                }
            }
        }

        // Deduplicate by normalized title + artist
        $seen = [];
        $deduped = [];
        foreach ($tracks as $tr) {
            if ($rightsFilter !== '' && ($tr['rights_status'] ?? '') !== $rightsFilter) {
                continue;
            }
            $sig = polaris_lower(trim(($tr['title'] ?? '') . '|' . ($tr['artist'] ?? '')));
            if ($sig !== '|' && isset($seen[$sig])) {
                continue;
            }
            $seen[$sig] = true;
            $deduped[] = $tr;
        }
        $tracks = $deduped;

        $page  = max(1, (int)($_GET['page'] ?? 1));
        $limit = max(1, min(50, (int)($_GET['limit'] ?? 24)));
        $total = count($tracks);
        $paged = array_slice($tracks, ($page - 1) * $limit, $limit);

        cache_set($cacheDir, $cacheKey, $tracks);
        json_out(['ok' => true, 'cached' => false, 'total' => $total, 'page' => $page, 'has_more' => ($page * $limit) < $total, 'tracks' => $paged]);

    case 'indie_submit':
        $title  = trim($jsonBody['title'] ?? '');
        $artist = trim($jsonBody['artist'] ?? '');
        $album  = trim($jsonBody['album'] ?? 'Single Independente');
        $genre  = trim($jsonBody['genre'] ?? 'Independentes');
        $url    = trim($jsonBody['stream_url'] ?? '');
        $cover  = trim($jsonBody['cover'] ?? '');
        $auth   = !empty($jsonBody['authorized']);

        if ($title === '' || $artist === '' || !$auth) {
            json_out(['ok' => false, 'error' => 'Título, artista e declaração de autorização são obrigatórios.'], 400);
        }
        $val = validate_stream_url($url, $config['allowed_schemes']);
        if (!$val['valid']) {
            json_out(['ok' => false, 'error' => 'URL de áudio inválida: ' . $val['reason']], 400);
        }

        $customFile = $dataDir . '/indie_tracks.json';
        $custom = store_read($customFile, []);
        $newTrack = [
            'id'         => 'indie-' . uniqid(),
            'title'      => $title,
            'artist'     => $artist,
            'album'      => $album,
            'genre'      => $genre,
            'duration'   => (int)($jsonBody['duration'] ?? 180),
            'cover'      => $cover !== '' ? $cover : 'https://images.unsplash.com/photo-1511671782779-c97d3d27a1d4?auto=format&fit=crop&w=400&q=80',
            'stream_url' => $val['url'],
            'license'    => 'Autorizado pelo Artista / Independente',
            'source'     => 'indie',
            'is_preview' => false,
            'country'    => 'BR',
        ];
        array_unshift($custom, $newTrack);
        store_write($customFile, $custom);
        json_out(['ok' => true, 'track' => $newTrack]);

    case 'music_categories':
        json_out([
            'ok' => true,
            'categories' => [
                'Sertanejo', 'Funk brasileiro', 'Pagode', 'Samba', 'MPB', 'Gospel',
                'Forró', 'Pop nacional', 'Pop internacional', 'Rock', 'Eletrônica',
                'Rap e Hip-Hop', 'Reggae', 'Jazz e Blues', 'Música clássica',
                'Infantil', 'Trilhas sonoras', 'Instrumental', 'Música internacional',
            ],
        ]);

    case 'radio_categories':
        json_out(['ok' => true, 'categories' => get_radio_categories()]);

    case 'radio_search':
        $catId = trim($_GET['category'] ?? 'brasil');
        $q     = trim($_GET['q'] ?? '');
        $cacheKey = 'radio_' . $catId . '_' . $q;
        $cached = cache_get($cacheDir, $cacheKey, $config['cache_ttl']);
        if ($cached !== null) {
            json_out(['ok' => true, 'cached' => true, 'stations' => $cached]);
        }

        $cats = get_radio_categories();
        $selectedCat = $cats[0];
        foreach ($cats as $c) {
            if ($c['id'] === $catId) {
                $selectedCat = $c;
                break;
            }
        }

        $params = [
            'limit'      => 24,
            'hidebroken' => 'true',
            'order'      => 'clickcount',
            'reverse'    => 'true',
        ];
        if ($q !== '') {
            $params['name'] = $q;
        } else {
            if ($selectedCat['tag'] !== '') {
                $params['tag'] = $selectedCat['tag'];
            }
            if ($selectedCat['country'] !== '') {
                $params['countrycode'] = $selectedCat['country'];
            }
        }

        $rbUrl = $config['radiobrowser_base'] . '/stations/search?' . http_build_query($params);
        $rbRes = http_get_json($rbUrl, $config['request_timeout']);

        $stations = [];
        if (is_array($rbRes)) {
            foreach ($rbRes as $st) {
                $streamUrl = $st['url_resolved'] ?? ($st['url'] ?? '');
                $val = validate_stream_url($streamUrl, $config['allowed_schemes']);
                if (!$val['valid']) {
                    continue;
                }
                $stations[] = [
                    'id'         => 'rb-' . ($st['stationuuid'] ?? uniqid()),
                    'name'       => $st['name'] ?? 'Rádio',
                    'category'   => $selectedCat['label'],
                    'country'    => $st['countrycode'] ?? 'INTL',
                    'language'   => $st['language'] ?? '',
                    'bitrate'    => (int)($st['bitrate'] ?? 128),
                    'codec'      => $st['codec'] ?? 'MP3',
                    'favicon'    => $st['favicon'] ?? '',
                    'stream_url' => $val['url'],
                    'program'    => $st['tags'] ? 'Tags: ' . $st['tags'] : 'Transmissão ao vivo',
                    'schedule'     => '24h Ao Vivo (metadados fornecidos pela emissora)',
                    'source_label' => 'Radio Browser',
                    'content_type' => 'Rádio ao vivo',
                    'status'       => 'live',
                ];
            }
        }

        cache_set($cacheDir, $cacheKey, $stations);
        json_out(['ok' => true, 'cached' => false, 'stations' => $stations]);

    case 'own_stations_list':
        $file = $dataDir . '/own_stations.json';
        $defaultStations = [
            [
                'id'            => 'polaris-fm-01',
                'name'          => 'Polaris Hits FM',
                'slogan'        => 'A frequência oficial da Macedo Stars',
                'category'      => 'Pop',
                'visual_color'  => '#38bdf8',
                'announcers'    => ['Equipe Macedo Stars'],
                'schedule'      => [
                    ['time' => '08:00 - 12:00', 'program' => 'Manhã Polaris', 'host' => 'Planejado'],
                    ['time' => '14:00 - 18:00', 'program' => 'Conexão Internacional', 'host' => 'Planejado'],
                ],
                'playlist'      => ['Aurora Boreal (Instrumental)', 'Noite de Estrelas'],
                'audience'      => ['listeners_now' => 0, 'status' => 'Planejado (aguardando servidor de streaming)'],
                'stream_status' => 'planned',
                'stream_url'    => '',
            ],
        ];
        $stations = store_read($file, $defaultStations);
        json_out(['ok' => true, 'stations' => $stations]);

    case 'own_stations_save':
        $file = $dataDir . '/own_stations.json';
        $stations = store_read($file, []);
        $name = trim($jsonBody['name'] ?? '');
        if ($name === '') {
            json_out(['ok' => false, 'error' => 'Nome da emissora é obrigatório.'], 400);
        }
        $streamUrl = trim($jsonBody['stream_url'] ?? '');
        if ($streamUrl !== '') {
            $val = validate_stream_url($streamUrl, $config['allowed_schemes']);
            if (!$val['valid']) {
                json_out(['ok' => false, 'error' => 'URL de stream inválida: ' . $val['reason']], 400);
            }
        }
        $newStation = [
            'id'            => $jsonBody['id'] ?? ('polaris-own-' . uniqid()),
            'name'          => $name,
            'slogan'        => trim($jsonBody['slogan'] ?? ''),
            'category'      => trim($jsonBody['category'] ?? 'Brasil'),
            'visual_color'  => trim($jsonBody['visual_color'] ?? '#6366f1'),
            'announcers'    => is_array($jsonBody['announcers'] ?? null) ? $jsonBody['announcers'] : [],
            'schedule'      => is_array($jsonBody['schedule'] ?? null) ? $jsonBody['schedule'] : [],
            'playlist'      => is_array($jsonBody['playlist'] ?? null) ? $jsonBody['playlist'] : [],
            'audience'      => ['listeners_now' => 0, 'status' => $streamUrl !== '' ? 'Configurado' : 'Planejado (sem servidor de áudio ativo)'],
            'stream_status' => $streamUrl !== '' ? 'configured' : 'planned',
            'stream_url'    => $streamUrl,
        ];
        $stations[] = $newStation;
        store_write($file, $stations);
        json_out(['ok' => true, 'station' => $newStation]);

    case 'library_get':
        $libFile = $dataDir . '/library_' . $userId . '.json';
        $lib = polaris_2_0_normalize_library(store_read($libFile, polaris_2_0_default_library()));
        json_out(['ok' => true, 'session_scope' => $userId, 'library' => $lib]);

    case 'favorite_toggle':
        $libFile = $dataDir . '/library_' . $userId . '.json';
        $lib = polaris_2_0_normalize_library(store_read($libFile, polaris_2_0_default_library()));
        $rawType = $jsonBody['type'] ?? 'track';
        $typeMap = [
            'track'   => 'favorites_tracks',
            'station' => 'favorites_stations',
            'album'   => 'favorites_albums',
            'artist'  => 'favorites_artists',
        ];
        $type = $typeMap[$rawType] ?? 'favorites_tracks';
        $item = $jsonBody['item'] ?? null;
        if (!is_array($item) || empty($item['id'])) {
            json_out(['ok' => false, 'error' => 'Item inválido.'], 400);
        }
        $exists = false;
        $filtered = [];
        foreach ($lib[$type] as $existing) {
            if (($existing['id'] ?? '') === $item['id']) {
                $exists = true;
            } else {
                $filtered[] = $existing;
            }
        }
        if (!$exists) {
            array_unshift($filtered, $item);
        }
        $lib[$type] = $filtered;
        store_write($libFile, $lib);
        json_out(['ok' => true, 'favorited' => !$exists, 'library' => $lib]);

    case 'playlist_save':
        $libFile = $dataDir . '/library_' . $userId . '.json';
        $lib = polaris_2_0_normalize_library(store_read($libFile, polaris_2_0_default_library()));
        $name = trim($jsonBody['name'] ?? '');
        if ($name === '') {
            json_out(['ok' => false, 'error' => 'Nome da playlist é obrigatório.'], 400);
        }
        $pl = [
            'id'     => $jsonBody['id'] ?? ('pl-' . uniqid()),
            'name'   => $name,
            'public' => !empty($jsonBody['public']),
            'tracks' => is_array($jsonBody['tracks'] ?? null) ? $jsonBody['tracks'] : [],
        ];
        $updated = false;
        foreach ($lib['playlists'] as &$existing) {
            if (($existing['id'] ?? '') === $pl['id']) {
                $existing = $pl;
                $updated = true;
                break;
            }
        }
        unset($existing);
        if (!$updated) {
            $lib['playlists'][] = $pl;
        }
        store_write($libFile, $lib);
        json_out(['ok' => true, 'playlist' => $pl, 'library' => $lib]);

    case 'playlist_delete':
        $libFile = $dataDir . '/library_' . $userId . '.json';
        $lib = polaris_2_0_normalize_library(store_read($libFile, polaris_2_0_default_library()));
        $plId = trim($jsonBody['id'] ?? ($_GET['id'] ?? ''));
        if ($plId === '') {
            json_out(['ok' => false, 'error' => 'ID da playlist é obrigatório.'], 400);
        }
        $lib['playlists'] = array_values(array_filter($lib['playlists'], fn($p) => ($p['id'] ?? '') !== $plId));
        store_write($libFile, $lib);
        json_out(['ok' => true, 'library' => $lib]);

    case 'playlist_add_track':
        $libFile = $dataDir . '/library_' . $userId . '.json';
        $lib = polaris_2_0_normalize_library(store_read($libFile, polaris_2_0_default_library()));
        $plId = trim($jsonBody['playlist_id'] ?? '');
        $track = $jsonBody['track'] ?? null;
        if ($plId === '' || !is_array($track) || empty($track['id'])) {
            json_out(['ok' => false, 'error' => 'Playlist e faixa são obrigatórios.'], 400);
        }
        foreach ($lib['playlists'] as &$pl) {
            if (($pl['id'] ?? '') === $plId) {
                $exists = false;
                foreach ($pl['tracks'] as $t) {
                    if (($t['id'] ?? '') === $track['id']) { $exists = true; break; }
                }
                if (!$exists) $pl['tracks'][] = $track;
                break;
            }
        }
        unset($pl);
        store_write($libFile, $lib);
        json_out(['ok' => true, 'library' => $lib]);

    case 'playlist_remove_track':
        $libFile = $dataDir . '/library_' . $userId . '.json';
        $lib = polaris_2_0_normalize_library(store_read($libFile, polaris_2_0_default_library()));
        $plId = trim($jsonBody['playlist_id'] ?? '');
        $trackId = trim($jsonBody['track_id'] ?? '');
        foreach ($lib['playlists'] as &$pl) {
            if (($pl['id'] ?? '') === $plId) {
                $pl['tracks'] = array_values(array_filter($pl['tracks'], fn($t) => ($t['id'] ?? '') !== $trackId));
                break;
            }
        }
        unset($pl);
        store_write($libFile, $lib);
        json_out(['ok' => true, 'library' => $lib]);

    case 'history_add':
        $libFile = $dataDir . '/library_' . $userId . '.json';
        $lib = store_read($libFile, ['favorites_tracks' => [], 'favorites_stations' => [], 'playlists' => [], 'history' => []]);
        $item = $jsonBody['item'] ?? null;
        if (is_array($item) && !empty($item['id'])) {
            $item['played_at'] = date('c');
            array_unshift($lib['history'], $item);
            $lib['history'] = array_slice($lib['history'], 0, 50);
            store_write($libFile, $lib);
        }
        json_out(['ok' => true]);

    case 'validate_stream':
        $url = $_GET['url'] ?? ($jsonBody['url'] ?? '');
        json_out(validate_stream_url($url, $config['allowed_schemes']));

    case 'video_search':
        $q      = trim($_GET['q'] ?? '');
        $format = trim($_GET['format'] ?? 'all');
        $cacheKey = 'video_' . $q . '_' . $format;
        $cached = cache_get($cacheDir, $cacheKey, $config['cache_ttl']);
        if ($cached !== null) {
            json_out(array_merge($cached, ['cached' => true]));
        }
        $res = polaris_video_search($q, fn(string $u, int $to) => http_get_json($u, $to), $config['request_timeout'], $format);
        if (!empty($res['ok']) && !empty($res['key_configured'])) {
            cache_set($cacheDir, $cacheKey, $res);
        }
        json_out($res);

    case 'video_for_track':
        $artist = trim($_GET['artist'] ?? '');
        $title  = trim($_GET['title'] ?? '');
        $res = polaris_video_for_track($artist, $title, fn(string $u, int $to) => http_get_json($u, $to), $config['request_timeout']);
        json_out($res);

    case 'video_catalog_list':
        $videosFile = $dataDir . '/videos_index.json';
        $videos = is_file($videosFile) ? (json_decode((string)@file_get_contents($videosFile), true) ?: []) : [];
        $q      = trim($_GET['q'] ?? '');
        $art    = trim($_GET['artist'] ?? '');
        $genreF = trim($_GET['genre'] ?? '');
        $fmt    = trim($_GET['format'] ?? 'all');
        $verifF = trim($_GET['verification'] ?? '');
        $incFlg = ($_GET['include_flagged'] ?? '0') === '1';
        $page   = max(1, (int)($_GET['page'] ?? 1));
        $limit  = 24;
        $filtered = array_values(array_filter($videos, function ($v) use ($q, $art, $genreF, $fmt, $verifF, $incFlg) {
            if (!$incFlg && (($v['audit_status'] ?? 'approved') === 'flagged' || ($v['available'] ?? true) === false)) return false;
            if ($fmt !== '' && $fmt !== 'all' && ($v['format_type'] ?? '') !== $fmt) return false;
            if ($verifF !== '' && ($v['verification_status'] ?? '') !== $verifF) return false;
            if ($art !== '' && polaris_lower(trim($v['artist'] ?? '')) !== polaris_lower($art)) return false;
            if ($genreF !== '' && stripos(($v['genre'] ?? ''), $genreF) === false) return false;
            if ($q !== '' && stripos(($v['title'] ?? '') . ' ' . ($v['artist'] ?? '') . ' ' . ($v['channel'] ?? ''), $q) === false) return false;
            return true;
        }));
        json_out([
            'ok'       => true,
            'total'    => count($filtered),
            'page'     => $page,
            'has_more' => ($page * $limit) < count($filtered),
            'videos'   => array_slice($filtered, ($page - 1) * $limit, $limit),
        ]);

    case 'video_discover_batch':
        @set_time_limit(180);
        $limit = max(1, min(20, (int)($_GET['limit'] ?? 20)));
        $pages = max(1, min(2, (int)($_GET['pages'] ?? 1)));
        $mode  = trim($_GET['mode'] ?? 'run');
        $strictQ = ($_GET['strict_quota'] ?? '0') === '1';
        $rawArtists = trim($_GET['artists'] ?? '');
        $reqArtists = $rawArtists !== '' ? array_values(array_filter(array_map('trim', explode(',', $rawArtists)))) : [];
        $res   = polaris_video_discover_batch($dataDir, fn(string $u, int $to) => http_get_json($u, $to), $limit, $pages, $mode, $reqArtists, false, $strictQ);
        json_out($res);

    case 'video_catalog_audit':
        $audit = polaris_video_audit_existing($dataDir);
        $videosFile = $dataDir . '/videos_index.json';
        $stateFile  = $dataDir . '/video_discovery_state.json';
        $videos = is_file($videosFile) ? (json_decode((string)@file_get_contents($videosFile), true) ?: []) : [];
        $state  = array_merge(
            polaris_video_discovery_default_state(),
            is_file($stateFile) ? (json_decode((string)@file_get_contents($stateFile), true) ?: []) : []
        );
        json_out(['ok' => true, 'audit' => $audit, 'stats' => polaris_video_catalog_stats($videos, $state)]);

    case 'video_identity_audit':
        @set_time_limit(120);
        $enrichMb = ($_GET['enrich_mb'] ?? '0') === '1';
        $mbLimit  = max(1, min(30, (int)($_GET['mb_limit'] ?? 20)));
        json_out(polaris_video_identity_audit($dataDir, fn(string $u, int $to) => http_get_json($u, $to), $enrichMb, $mbLimit));

    case 'video_integrity_audit':
        json_out(polaris_video_integrity_audit($dataDir));

    case 'video_reconcile_counters':
        json_out(polaris_video_reconcile_counters($dataDir, false));

    case 'video_verify_availability':
        @set_time_limit(120);
        $maxV = max(1, min(500, (int)($_GET['max'] ?? 250)));
        json_out(polaris_video_verify_availability($dataDir, fn(string $u, int $to) => http_get_json($u, $to), $maxV));

    case 'video_discovery_status':
        $videosFile = $dataDir . '/videos_index.json';
        $stateFile  = $dataDir . '/video_discovery_state.json';
        $videos = is_file($videosFile) ? (json_decode((string)@file_get_contents($videosFile), true) ?: []) : [];
        $state  = array_merge(
            polaris_video_discovery_default_state(),
            is_file($stateFile) ? (json_decode((string)@file_get_contents($stateFile), true) ?: []) : []
        );
        json_out(['ok' => true, 'stats' => polaris_video_catalog_stats($videos, $state)]);

    case 'lyrics':
        $artist = trim($_GET['artist'] ?? '');
        $title  = trim($_GET['title'] ?? '');
        $res    = polaris_lyrics_fetch($artist, $title, fn(string $u, int $to) => http_get_json($u, $to), $config['request_timeout']);
        json_out($res);

    case 'catalog_stats':
        $indexFile = $dataDir . '/catalog_index.json';
        $indexed   = is_file($indexFile) ? (json_decode((string)@file_get_contents($indexFile), true) ?: []) : [];
        json_out(['ok' => true, 'stats' => polaris_catalog_stats($indexed)]);

    case 'home_sections':
        $indexFile = $dataDir . '/catalog_index.json';
        $indexed   = is_file($indexFile) ? (json_decode((string)@file_get_contents($indexFile), true) ?: []) : [];
        $period    = trim($_GET['period'] ?? '90d');
        $year      = trim($_GET['year'] ?? '');
        $recent    = polaris_filter_releases_by_period($indexed, $period, $year);
        $week      = polaris_filter_releases_by_period($indexed, '7d');
        $artists   = polaris_build_artists_directory($indexed);
        $singlesEps = array_values(array_filter($indexed, fn($t) => in_array(polaris_infer_release_type($t), ['single', 'ep'], true)));
        $albumsRec  = array_values(array_filter($recent, fn($t) => polaris_infer_release_type($t) === 'album'));
        $rankings   = polaris_internal_rankings($dataDir);
        $trending   = array_values(array_filter($indexed, fn($t) => ($t['source'] ?? '') === 'audius'));
        $brRecent   = array_values(array_filter($recent, fn($t) => polaris_is_brazilian_track($t)));
        $libFile    = $dataDir . '/library_' . $userId . '.json';
        $userLib    = polaris_2_0_normalize_library(store_read($libFile, polaris_2_0_default_library()));
        $recs       = polaris_2_0_personalized_recommendations($indexed, $userLib, 12);
        json_out([
            'ok'               => true,
            'recent_releases'  => array_slice($recent, 0, 12),
            'br_releases'      => array_slice($brRecent, 0, 12),
            'week_releases'    => array_slice($week, 0, 12),
            'albums_recent'    => array_slice($albumsRec, 0, 12),
            'singles_eps'      => array_slice($singlesEps, 0, 12),
            'trending'         => array_slice($trending, 0, 12),
            'recommendations'  => $recs,
            'featured'         => array_slice(array_filter($indexed, fn($t) => empty($t['is_preview'])), 0, 12),
            'new_artists'      => array_slice($artists, 0, 12),
            'most_played'      => $rankings['most_played_tracks'],
            'most_played_artists' => $rankings['most_played_artists'],
            'radar_summary'    => polaris_radar_summary($indexed),
            'categories'       => polaris_all_categories(),
        ]);

    case 'quality_report':
        $indexFile = $dataDir . '/catalog_index.json';
        $indexed   = is_file($indexFile) ? (json_decode((string)@file_get_contents($indexFile), true) ?: []) : [];
        json_out(['ok' => true, 'report' => polaris_quality_report($dataDir, $indexed)]);

    case 'enrich_batch':
        @set_time_limit(60);
        $limit = max(1, min(30, (int)($_GET['limit'] ?? 15)));
        $res   = polaris_enrich_batch($dataDir, fn(string $u, int $to) => http_get_json($u, $to), $limit);
        json_out(array_merge(['ok' => true], $res));

    case 'consolidate_catalog':
        $dryRun = ($_GET['dry_run'] ?? '1') !== '0';
        $res    = polaris_consolidate_catalog($dataDir, $dryRun);
        json_out(array_merge(['ok' => true], $res));

    case 'sync_from_homolog':
        @set_time_limit(120);
        $homologIndex = '/home2/serg6465/homolog.starspolaris.com/data/polaris_music/catalog_index.json';
        $res = polaris_merge_catalog_safe(
            $dataDir,
            $homologIndex,
            fn(string $u) => validate_stream_url($u, $config['allowed_schemes'])
        );
        if (!empty($res['ok'])) {
            $indexed = json_decode((string)@file_get_contents($dataDir . '/catalog_index.json'), true) ?: [];
            $res['br_stats'] = polaris_br_stats($indexed);
            $res['catalog_stats'] = polaris_catalog_stats($indexed);
        }
        json_out($res, !empty($res['ok']) ? 200 : 404);

    case 'reconcile_audit':
        $prodIndex    = $dataDir . '/catalog_index.json';
        $homologIndex = '/home2/serg6465/homolog.starspolaris.com/data/polaris_music/catalog_index.json';
        $res          = polaris_reconcile_audit($prodIndex, $homologIndex);
        json_out($res, !empty($res['ok']) ? 200 : 404);

    case 'br_stats':
        $indexFile = $dataDir . '/catalog_index.json';
        $indexed   = is_file($indexFile) ? (json_decode((string)@file_get_contents($indexFile), true) ?: []) : [];
        json_out(['ok' => true, 'br_stats' => polaris_br_stats($indexed)]);

    case 'br_discography_enrich':
        @set_time_limit(60);
        $limit = max(1, min(15, (int)($_GET['limit'] ?? 8)));
        $res   = polaris_br_discography_enrich(
            $dataDir,
            fn(string $u, int $to) => http_get_json($u, $to),
            fn(string $u) => validate_stream_url($u, $config['allowed_schemes']),
            $limit
        );
        json_out(array_merge(['ok' => true], $res));

    case 'albums_list':
        $indexFile = $dataDir . '/catalog_index.json';
        $indexed   = is_file($indexFile) ? (json_decode((string)@file_get_contents($indexFile), true) ?: []) : [];
        $q         = trim($_GET['q'] ?? '');
        $artist    = trim($_GET['artist'] ?? '');
        $year      = trim($_GET['year'] ?? '');
        $type      = trim($_GET['type'] ?? 'all');
        $page      = max(1, (int)($_GET['page'] ?? 1));
        $limit     = 24;
        $all       = polaris_build_albums_directory($indexed, $q, $artist, $year, $type);
        json_out([
            'ok'       => true,
            'total'    => count($all),
            'page'     => $page,
            'has_more' => ($page * $limit) < count($all),
            'albums'   => array_slice($all, ($page - 1) * $limit, $limit),
        ]);

    case 'radar_update':
        $state = polaris_radar_update(
            $dataDir,
            fn(string $u, int $to) => http_get_json($u, $to),
            fn(string $u) => validate_stream_url($u, $config['allowed_schemes'])
        );
        json_out(['ok' => true, 'radar' => $state]);

    case 'radar_status':
        $indexFile = $dataDir . '/catalog_index.json';
        $stateFile = $dataDir . '/radar_state.json';
        $indexed   = is_file($indexFile) ? (json_decode((string)@file_get_contents($indexFile), true) ?: []) : [];
        $state     = is_file($stateFile) ? (json_decode((string)@file_get_contents($stateFile), true) ?: []) : null;
        json_out([
            'ok'       => true,
            'state'    => $state,
            'summary'  => polaris_radar_summary($indexed),
            'rankings' => polaris_internal_rankings($dataDir),
        ]);

    case 'artists_list':
        $indexFile = $dataDir . '/catalog_index.json';
        $indexed   = is_file($indexFile) ? (json_decode((string)@file_get_contents($indexFile), true) ?: []) : [];
        $q         = trim($_GET['q'] ?? '');
        $letter    = trim($_GET['letter'] ?? '');
        $origin    = trim($_GET['origin'] ?? 'all'); // all | br | intl
        $genreF    = trim($_GET['genre'] ?? '');
        $sortBy    = trim($_GET['sort'] ?? 'name'); // name | tracks
        if ($origin === 'br') {
            $indexed = array_values(array_filter($indexed, fn($t) => polaris_is_brazilian_track($t)));
        } elseif ($origin === 'intl') {
            $indexed = array_values(array_filter($indexed, fn($t) => !polaris_is_brazilian_track($t)));
        }
        if ($genreF !== '') {
            $indexed = array_values(array_filter($indexed, fn($t) => stripos(($t['category'] ?? '') . ' ' . ($t['genre'] ?? ''), $genreF) !== false));
        }
        $page      = max(1, (int)($_GET['page'] ?? 1));
        $limit     = 24;
        $all       = polaris_build_artists_directory($indexed, $q, $letter);
        if ($sortBy === 'tracks') {
            usort($all, fn($a, $b) => $b['track_count'] <=> $a['track_count']);
        }
        json_out([
            'ok'       => true,
            'total'    => count($all),
            'page'     => $page,
            'has_more' => ($page * $limit) < count($all),
            'artists'  => array_slice($all, ($page - 1) * $limit, $limit),
        ]);

    case 'artist_detail':
        $indexFile = $dataDir . '/catalog_index.json';
        $indexed   = is_file($indexFile) ? (json_decode((string)@file_get_contents($indexFile), true) ?: []) : [];
        $name      = trim($_GET['name'] ?? '');
        if ($name === '') {
            json_out(['ok' => false, 'error' => 'Nome do artista é obrigatório.'], 400);
        }
        $prof = polaris_discovery_artist_profile($indexed, $name);
        $vFile = $dataDir . '/videos_index.json';
        $allV  = is_file($vFile) ? (json_decode((string)@file_get_contents($vFile), true) ?: []) : [];
        $prof['videos'] = array_values(array_filter($allV, fn($v) => ($v['audit_status'] ?? 'approved') !== 'flagged' && ($v['available'] ?? true) !== false && polaris_lower(trim($v['artist'] ?? '')) === polaris_lower($name)));
        json_out(['ok' => true, 'artist' => $prof]);

    case 'discovery_overview':
        $indexFile = $dataDir . '/catalog_index.json';
        $indexed   = is_file($indexFile) ? (json_decode((string)@file_get_contents($indexFile), true) ?: []) : [];
        json_out(['ok' => true, 'discovery' => polaris_discovery_overview($indexed)]);

    case 'smart_search':
        $indexFile = $dataDir . '/catalog_index.json';
        $indexed   = is_file($indexFile) ? (json_decode((string)@file_get_contents($indexFile), true) ?: []) : [];
        $q         = trim($_GET['q'] ?? '');
        $sort      = trim($_GET['sort'] ?? 'relevance');
        json_out(array_merge(['ok' => true], polaris_smart_search($indexed, $q, $sort)));

    case 'catalog_audit_rights':
        $indexFile = $dataDir . '/catalog_index.json';
        $indexed   = is_file($indexFile) ? (json_decode((string)@file_get_contents($indexFile), true) ?: []) : [];
        $before    = polaris_catalog_stats($indexed);
        foreach ($indexed as &$tr) {
            $src = $tr['source'] ?? '';
            if ($src === 'itunes_preview') {
                $tr['rights_status'] = 'preview_only';
            } elseif ($src === 'audius') {
                // Audius without explicit CC commercial contract -> non_commercial
                $tr['rights_status'] = 'non_commercial';
            } elseif ($src === 'archive' || $src === 'wikimedia' || $src === 'ccmixter' || $src === 'openverse') {
                $tr['rights_status'] = polaris_classify_license($tr['license_url'] ?? ($tr['license'] ?? ''), $tr['license'] ?? '');
            }
        }
        unset($tr);
        @file_put_contents($indexFile, json_encode($indexed, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
        $after = polaris_catalog_stats($indexed);
        json_out(['ok' => true, 'before' => $before, 'after' => $after]);

    case 'catalog_build':
        @set_time_limit(120);
        $allCats = polaris_all_categories();
        $batchIdx = max(0, (int)($_GET['batch'] ?? 0));
        $pageNum  = max(1, (int)($_GET['page'] ?? 1));
        $batchSize = 5;
        $catsBatch = array_slice($allCats, $batchIdx * $batchSize, $batchSize);
        if (empty($catsBatch)) {
            $indexFile = $dataDir . '/catalog_index.json';
            $indexed   = is_file($indexFile) ? (json_decode((string)@file_get_contents($indexFile), true) ?: []) : [];
            json_out(['ok' => true, 'done' => true, 'stats' => polaris_catalog_stats($indexed)]);
        }
        $stats = polaris_catalog_build_batch($dataDir, $catsBatch, function (string $cat) use ($config, $pageNum): array {
            $a = polaris_audius_search($cat, '', fn(string $u, int $to) => http_get_json($u, $to), fn(string $u) => validate_stream_url($u, $config['allowed_schemes']), 8, 50, ($pageNum - 1) * 50);
            $ar = polaris_archive_search($cat, '', fn(string $u, int $to) => http_get_json($u, $to), fn(string $u) => validate_stream_url($u, $config['allowed_schemes']), 10, 80, $pageNum);
            foreach ($ar as &$art) {
                $art['rights_status'] = polaris_classify_license($art['license'] ?? '');
            }
            unset($art);
            $wk = polaris_wikimedia_search($cat, fn(string $u, int $to) => http_get_json($u, $to), fn(string $u) => validate_stream_url($u, $config['allowed_schemes']), 8, 30, ($pageNum - 1) * 30);
            $cc = polaris_ccmixter_search($cat, fn(string $u, int $to) => http_get_json($u, $to), fn(string $u) => validate_stream_url($u, $config['allowed_schemes']), 8, 30, ($pageNum - 1) * 30);
            $ov = polaris_openverse_search($cat, fn(string $u, int $to) => http_get_json($u, $to), fn(string $u) => validate_stream_url($u, $config['allowed_schemes']), 8, 20, $pageNum);
            $iUrl = $config['itunes_base'] . '/search?term=' . urlencode($cat) . '&media=music&entity=song&limit=200&country=BR';
            $iRes = http_get_json($iUrl, 8);
            $it = [];
            if (!empty($iRes['results'])) {
                foreach ($iRes['results'] as $item) {
                    $val = validate_stream_url($item['previewUrl'] ?? '', $config['allowed_schemes']);
                    if (!$val['valid']) continue;
                    $it[] = [
                        'id'           => 'itunes-' . ($item['trackId'] ?? uniqid()),
                        'title'        => $item['trackName'] ?? 'Sem título',
                        'artist'       => $item['artistName'] ?? 'Artista',
                        'album'        => $item['collectionName'] ?? 'Álbum',
                        'genre'        => $item['primaryGenreName'] ?? $cat,
                        'duration'     => (int)round(($item['trackTimeMillis'] ?? 30000) / 1000),
                        'track_count'  => (int)($item['trackCount'] ?? 0),
                        'track_number' => (int)($item['trackNumber'] ?? 0),
                        'release_date' => !empty($item['releaseDate']) ? substr($item['releaseDate'], 0, 10) : '',
                        'release_type' => ((int)($item['trackCount'] ?? 0) === 1) ? 'single' : (((int)($item['trackCount'] ?? 0) <= 6 && (int)($item['trackCount'] ?? 0) >= 2) ? 'ep' : 'album'),
                        'cover'        => str_replace('100x100bb', '400x400bb', $item['artworkUrl100'] ?? ''),
                        'stream_url'   => $val['url'],
                        'license'      => 'Prévia Oficial Autorizada (iTunes 30s)',
                        'source'       => 'itunes_preview',
                        'source_label' => 'iTunes (Prévia 30s)',
                        'content_type' => 'Prévia oficial (30s)',
                        'is_preview'   => true,
                        'available'    => true,
                        'country'      => $item['country'] ?? 'BR',
                    ];
                }
            }
            return array_merge($a, $ar, $wk, $cc, $ov, $it);
        });
        json_out(['ok' => true, 'done' => false, 'batch' => $batchIdx, 'categories_processed' => $catsBatch, 'stats' => $stats]);

    case 'download_authorize':
        $source    = trim($jsonBody['source'] ?? ($_GET['source'] ?? ''));
        $streamUrl = trim($jsonBody['stream_url'] ?? ($_GET['stream_url'] ?? ''));
        $policy    = polaris_download_policy($source);
        if (!$policy['allowed']) {
            json_out(['ok' => false, 'allowed' => false, 'reason' => $policy['reason']], 403);
        }
        $val = validate_stream_url($streamUrl, $config['allowed_schemes']);
        if (!$val['valid']) {
            json_out(['ok' => false, 'allowed' => false, 'reason' => 'URL inválida: ' . $val['reason']], 400);
        }
        json_out(['ok' => true, 'allowed' => true, 'download_url' => $val['url'], 'reason' => $policy['reason']]);

    default:
        json_out(['ok' => false, 'error' => 'Ação desconhecida.'], 404);
}
