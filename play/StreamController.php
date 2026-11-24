<?php
declare(strict_types=1);

namespace Polaris\Play;

use Exception;
use PDO;

/**
 * Controlador de Links Seguros de Streaming (HLS)
 * 
 * Assina e valida URLs de streaming com hash HMAC-SHA256 e TTL estrito de 2 horas (7200 segundos),
 * servindo os manifestos .m3u8 e fragmentos .ts com cabeçalhos MIME padronizados e CORS totalmente liberado.
 */
class StreamController
{
    private string $signingKey;
    private int $ttlSeconds;
    private string $mediaBaseDir;

    public function __construct(?string $signingKey = null, int $ttlSeconds = 7200)
    {
        $resolvedKey = $signingKey;
        if ($resolvedKey === null) {
            if (defined('POLARIS_ENCRYPTION_KEY') && trim((string)POLARIS_ENCRYPTION_KEY) !== '') {
                $resolvedKey = (string)POLARIS_ENCRYPTION_KEY;
            } else {
                $envKey = getenv('POLARIS_ENCRYPTION_KEY') ?: ($_ENV['POLARIS_ENCRYPTION_KEY'] ?? '');
                $resolvedKey = trim((string)$envKey);
            }
        }
        $resolvedKey = trim((string)$resolvedKey);
        if ($resolvedKey === '') {
            throw new \RuntimeException('POLARIS_ENCRYPTION_KEY obrigatório para assinatura HLS.');
        }

        $this->signingKey = $resolvedKey;
        $this->ttlSeconds = $ttlSeconds; // 2 horas de validade estrita
        $this->mediaBaseDir = defined('POLARIS_SECRETS_DIR') 
            ? POLARIS_SECRETS_DIR . '/play_hls' 
            : __DIR__ . '/../../videos/hls';

        if (!is_dir($this->mediaBaseDir)) {
            @mkdir($this->mediaBaseDir, 0755, true);
        }
    }

    /**
     * Gera URL assinada temporária para reprodução HLS vinculada ao usuário autenticado
     */
    public function generateSignedStreamUrl(string $videoId, ?string $userSlug = null): string
    {
        $cleanVideoId = preg_replace('/[^a-zA-Z0-9_-]/', '', $videoId);
        if ($cleanVideoId === '') {
            throw new \InvalidArgumentException('videoId inválido para assinatura HLS.');
        }
        $user = trim((string)$userSlug);
        if ($user === '') {
            throw new \InvalidArgumentException('Identificador de usuário obrigatório para assinatura HLS.');
        }

        $expires = time() + $this->ttlSeconds;
        $signature = $this->createSignature($cleanVideoId, $user, $expires);

        $params = http_build_query([
            'v' => $cleanVideoId,
            'u' => $user,
            'expires' => $expires,
            'sig' => $signature,
        ]);

        return 'play/hls.php?' . $params;
    }

    /**
     * Gera URL assinada para relay autenticado e anti-CORS de stream HLS remoto cadastrado no catálogo
     */
    public function generateSignedRemoteStreamUrl(
        string $videoId,
        string $userSlug,
        int $mirrorIndex = -1,
        bool $fullMode = false,
        string $remoteTarget = ''
    ): string {
        $cleanVideoId = preg_replace('/[^a-zA-Z0-9_-]/', '', $videoId);
        if ($cleanVideoId === '') {
            throw new \InvalidArgumentException('videoId inválido para relay HLS.');
        }
        $user = trim($userSlug);
        if ($user === '') {
            throw new \InvalidArgumentException('Identificador de usuário obrigatório para relay HLS.');
        }

        $mode = ($fullMode ? 'full' : 'pl') . ($mirrorIndex >= 0 ? ':' . $mirrorIndex : '');
        $rEncoded = $remoteTarget !== '' ? $this->base64UrlEncode($remoteTarget) : '';
        $expires = time() + $this->ttlSeconds;
        $signature = $this->createRemoteSignature($cleanVideoId, $user, $expires, $mode, $rEncoded);

        $query = [
            'v'       => $cleanVideoId,
            'u'       => $user,
            'expires' => $expires,
            'm'       => $mode,
            'sig'     => $signature,
        ];
        if ($rEncoded !== '') {
            $query['r'] = $rEncoded;
        }

        return 'play/hls.php?' . http_build_query($query);
    }

    /**
     * Valida estritamente a assinatura HMAC-SHA256 de uma requisição HLS
     */
    public function validateSignature(string $videoId, string $userSlug, int $expires, string $providedSignature): bool
    {
        $user = trim($userSlug);
        if ($videoId === '' || $user === '' || $providedSignature === '' || time() > $expires) {
            return false;
        }

        $expected = $this->createSignature($videoId, $user, $expires);
        return hash_equals($expected, $providedSignature);
    }

    /**
     * Entrega o arquivo .m3u8 ou .ts validado com headers, CORS estrito e HTTP Range (206)
     */
    public function serveMediaFile(string $videoId, string $filename, string $userSlug, int $expires, string $signature): void
    {
        // Headers CORS universais sempre enviados
        header('Access-Control-Allow-Origin: *');
        header('Access-Control-Allow-Methods: GET, POST, OPTIONS, HEAD');
        header('Access-Control-Allow-Headers: Content-Type, X-Polaris-Token, Authorization, Range');
        header('Access-Control-Expose-Headers: Content-Length, Content-Range, Accept-Ranges');

        $method = strtoupper((string)($_SERVER['REQUEST_METHOD'] ?? 'GET'));
        if ($method === 'OPTIONS') {
            http_response_code(204);
            exit;
        }

        $cleanVideoId = preg_replace('/[^a-zA-Z0-9_-]/', '', $videoId);
        if ($cleanVideoId === '' || $cleanVideoId !== $videoId) {
            http_response_code(400);
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['error' => 'Identificador de vídeo inválido.']);
            exit;
        }

        if (!$this->validateSignature($cleanVideoId, $userSlug, $expires, $signature)) {
            http_response_code(403);
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['error' => 'Link de streaming expirado ou assinatura inválida.']);
            exit;
        }

        // Allowlist estrita contra path traversal e exposição de arquivos arbitrários (.log, .php, etc.)
        $cleanFilename = basename(trim($filename));
        if ($cleanFilename === '' || !preg_match('/^[a-zA-Z0-9_.-]+\.(m3u8|ts)$/i', $cleanFilename)) {
            http_response_code(403);
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['error' => 'Arquivo de mídia não permitido.']);
            exit;
        }

        // Procura o arquivo exclusivamente dentro dos diretórios HLS de vídeos válidos
        $searchDirs = [
            $this->mediaBaseDir . '/' . $cleanVideoId,
            __DIR__ . '/../../videos/hls/' . $cleanVideoId,
            __DIR__ . '/../../polaris-secrets/play_hls/' . $cleanVideoId,
            '/var/www/html/polaris-secrets/play_hls/' . $cleanVideoId,
            '/var/www/html/videos/hls/' . $cleanVideoId,
        ];

        $filePath = null;
        foreach ($searchDirs as $dir) {
            $realDir = realpath($dir);
            if ($realDir === false || !is_dir($realDir)) {
                continue;
            }
            $candidate = $realDir . DIRECTORY_SEPARATOR . $cleanFilename;
            $realCandidate = realpath($candidate);
            if (
                $realCandidate !== false
                && is_file($realCandidate)
                && str_starts_with($realCandidate, $realDir . DIRECTORY_SEPARATOR)
            ) {
                $filePath = $realCandidate;
                break;
            }
        }

        // Fallback: busca URL HTTPS externa cadastrada na tabela polaris_videos (sem transcode síncrono no GET)
        if (!$filePath) {
            try {
                $pdo = function_exists('polaris_get_db') ? polaris_get_db() : null;
                if ($pdo === null) {
                    $dbHost = getenv('DB_HOST') ?: '127.0.0.1';
                    $dbUser = (string)(getenv('DB_USERNAME') ?: getenv('DB_USER') ?: (defined('DB_USER') ? DB_USER : ''));
                    $dbPass = (string)(getenv('DB_PASSWORD') ?: getenv('DB_PASS') ?: (defined('DB_PASS') ? DB_PASS : ''));
                    $dbName = (string)(getenv('DB_DATABASE') ?: getenv('DB_NAME') ?: (defined('DB_NAME') ? DB_NAME : ''));
                    $dbPort = (int)(getenv('DB_PORT') ?: 3306);
                    if ($dbUser !== '' && $dbName !== '') {
                        $pdo = new PDO("mysql:host={$dbHost};port={$dbPort};dbname={$dbName};charset=utf8mb4", $dbUser, $dbPass, [
                            PDO::ATTR_TIMEOUT => 2,
                            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                        ]);
                    }
                }
                if ($pdo) {
                    $stmt = $pdo->prepare('SELECT manifesto_url FROM polaris_videos WHERE slug = :slug LIMIT 1');
                    $stmt->execute([':slug' => $cleanVideoId]);
                    $manifesto = trim((string)($stmt->fetchColumn() ?: ''));
                    $ehHttps = str_starts_with($manifesto, 'https://');
                    $ehHttpDev = str_starts_with($manifesto, 'http://') && function_exists('polaris_ambiente_dev') && polaris_ambiente_dev();
                    if (($ehHttps || $ehHttpDev) && !preg_match('/[\r\n]/', $manifesto)) {
                        header('Location: ' . $manifesto);
                        exit;
                    }
                }
            } catch (Exception $e) {}
        }

        if (!$filePath || !is_file($filePath)) {
            http_response_code(404);
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['error' => 'Arquivo de mídia não encontrado no servidor.']);
            exit;
        }

        // Determina MIME type
        $ext = strtolower(pathinfo($cleanFilename, PATHINFO_EXTENSION));
        if ($ext === 'm3u8') {
            header('Content-Type: application/x-mpegURL');
            header('Cache-Control: no-cache, no-store, must-revalidate');

            // Re-escreve os fragmentos .ts para propagar os parâmetros de assinatura nos requests subsequentes
            $content = (string)file_get_contents($filePath);
            $lines = explode("\n", str_replace(["\r\n", "\r"], "\n", $content));
            $newLines = [];
            foreach ($lines as $line) {
                $trimmed = trim($line);
                $segName = basename($trimmed);
                if ($trimmed !== '' && !str_starts_with($trimmed, '#') && preg_match('/^[a-zA-Z0-9_.-]+\.ts$/i', $segName)) {
                    $newLines[] = "hls.php?v=" . rawurlencode($cleanVideoId)
                        . "&file=" . rawurlencode($segName)
                        . "&u=" . rawurlencode($userSlug)
                        . "&expires={$expires}"
                        . "&sig=" . rawurlencode($signature);
                } else {
                    $newLines[] = $line;
                }
            }
            $output = implode("\n", $newLines);
            header('Content-Length: ' . strlen($output));
            if ($method !== 'HEAD') {
                echo $output;
            }
            exit;
        }

        header('Content-Type: video/MP2T');
        header('Cache-Control: public, max-age=3600');
        header('Accept-Ranges: bytes');

        $size = (int)filesize($filePath);
        $rangeHeader = trim((string)($_SERVER['HTTP_RANGE'] ?? ''));

        if ($rangeHeader !== '') {
            if (!preg_match('/^bytes=(\d*)-(\d*)$/i', $rangeHeader, $m) || ($m[1] === '' && $m[2] === '')) {
                http_response_code(416);
                header("Content-Range: bytes */{$size}");
                exit;
            }
            if ($m[1] === '') {
                $suffix = (int)$m[2];
                if ($suffix <= 0 || $size <= 0) {
                    http_response_code(416);
                    header("Content-Range: bytes */{$size}");
                    exit;
                }
                $start = max(0, $size - $suffix);
                $end = $size - 1;
            } else {
                $start = (int)$m[1];
                $end = ($m[2] !== '') ? min($size - 1, (int)$m[2]) : ($size - 1);
            }

            if ($start > $end || $start >= $size || $start < 0) {
                http_response_code(416);
                header("Content-Range: bytes */{$size}");
                exit;
            }

            $length = $end - $start + 1;
            http_response_code(206);
            header("Content-Range: bytes {$start}-{$end}/{$size}");
            header('Content-Length: ' . $length);

            if ($method !== 'HEAD') {
                $fp = @fopen($filePath, 'rb');
                if ($fp === false) {
                    http_response_code(500);
                    exit;
                }
                fseek($fp, $start);
                $remaining = $length;
                while ($remaining > 0 && !feof($fp)) {
                    $chunk = fread($fp, min(65536, $remaining));
                    if ($chunk === false || $chunk === '') {
                        break;
                    }
                    echo $chunk;
                    $remaining -= strlen($chunk);
                }
                fclose($fp);
            }
            exit;
        }

        header('Content-Length: ' . $size);
        if ($method !== 'HEAD') {
            readfile($filePath);
        }
        exit;
    }

    public function createSignature(string $videoId, string $userSlug, int $expires): string
    {
        $payload = "v={$videoId}&u={$userSlug}&exp={$expires}";
        return hash_hmac('sha256', $payload, $this->signingKey);
    }

    public function createRemoteSignature(string $videoId, string $userSlug, int $expires, string $mode, string $rEncoded = ''): string
    {
        $payload = "v={$videoId}&u={$userSlug}&exp={$expires}&m={$mode}&r={$rEncoded}";
        return hash_hmac('sha256', $payload, $this->signingKey);
    }

    /**
     * Entrega playlist .m3u8 (com reescrita segura de sub-playlists) ou segmento HLS remoto,
     * apenas mediante assinatura HMAC válida, trava anti-SSRF por IP público e sem parâmetro URL aberto.
     */
    public function serveRemoteMedia(
        string $videoId,
        string $userSlug,
        int $expires,
        string $providedSignature,
        string $mode = 'pl',
        string $rEncoded = ''
    ): void {
        header('Access-Control-Allow-Origin: *');
        header('Access-Control-Allow-Methods: GET, POST, OPTIONS, HEAD');
        header('Access-Control-Allow-Headers: Content-Type, X-Polaris-Token, Authorization, Range');
        header('Access-Control-Expose-Headers: Content-Length, Content-Range, Accept-Ranges');

        $method = strtoupper((string)($_SERVER['REQUEST_METHOD'] ?? 'GET'));
        if ($method === 'OPTIONS') {
            http_response_code(204);
            exit;
        }

        $cleanVideoId = preg_replace('/[^a-zA-Z0-9_-]/', '', $videoId);
        $user = trim($userSlug);
        if ($cleanVideoId === '' || $cleanVideoId !== $videoId || $user === '') {
            $this->sendJsonError(400, 'Parâmetros de vídeo inválidos.');
        }

        if (!preg_match('/^(pl|full)(?::(\d+))?$/', $mode, $modeMatch)) {
            $this->sendJsonError(400, 'Modo de relay inválido.');
        }
        $fullMode = ($modeMatch[1] === 'full');
        $mirrorIndex = isset($modeMatch[2]) ? (int)$modeMatch[2] : -1;

        if ($providedSignature === '' || $expires <= 0 || time() > $expires) {
            $this->sendJsonError(403, 'Link de streaming expirado ou assinatura inválida.');
        }

        $expected = $this->createRemoteSignature($cleanVideoId, $user, $expires, $mode, $rEncoded);
        if (!hash_equals($expected, $providedSignature)) {
            $this->sendJsonError(403, 'Assinatura HMAC de streaming inválida.');
        }

        $ehHttpDev = function_exists('polaris_ambiente_dev') && polaris_ambiente_dev();

        if ($rEncoded !== '') {
            $decodedUrl = $this->base64UrlDecode($rEncoded);
            if ($decodedUrl === null) {
                $this->sendJsonError(400, 'Referência assinada malformada.');
            }
            $targetUrl = trim($decodedUrl);
        } else {
            $pdo = $this->resolveReadPdo();
            if (!class_exists('\\Polaris\\Play\\Services\\MovieSeederService') && is_file(__DIR__ . '/services/MovieSeederService.php')) {
                require_once __DIR__ . '/services/MovieSeederService.php';
            }
            $videoInfo = null;
            if (class_exists('\\Polaris\\Play\\Services\\MovieSeederService')) {
                $videoInfo = (new \Polaris\Play\Services\MovieSeederService($pdo))->getVideoBySlug($cleanVideoId);
            } elseif ($pdo) {
                $stmt = $pdo->prepare('SELECT manifesto_url, espelhos_json FROM polaris_videos WHERE slug = :slug LIMIT 1');
                $stmt->execute([':slug' => $cleanVideoId]);
                $row = $stmt->fetch(PDO::FETCH_ASSOC);
                if ($row) {
                    $row['espelhos'] = !empty($row['espelhos_json']) ? (json_decode((string)$row['espelhos_json'], true) ?: []) : [];
                    $videoInfo = $row;
                }
            }
            if (!$videoInfo) {
                $this->sendJsonError(404, 'Título não encontrado no catálogo.');
            }
            $targetUrl = trim((string)($videoInfo['manifesto_url'] ?? ''));
            if ($mirrorIndex >= 0 && !empty($videoInfo['espelhos'][$mirrorIndex]['url'])) {
                $targetUrl = trim((string)$videoInfo['espelhos'][$mirrorIndex]['url']);
            }
        }

        if (!$this->isPublicStreamingUrl($targetUrl, $ehHttpDev)) {
            $this->sendJsonError(403, 'Destino de transmissão bloqueado pela política de segurança.');
        }

        $rangeHeader = trim((string)($_SERVER['HTTP_RANGE'] ?? ''));
        if ($rangeHeader !== '' && !preg_match('/^bytes=\d*-\d*$/i', $rangeHeader)) {
            $rangeHeader = '';
        }

        $fetched = $this->fetchRemoteWithRedirectGuard($targetUrl, $ehHttpDev, $rangeHeader);
        if (!$fetched['ok']) {
            $this->sendJsonError($fetched['status'] >= 400 ? $fetched['status'] : 502, $fetched['error'] ?? 'Falha ao obter transmissão remota.');
        }

        $body = $fetched['body'];
        $httpCode = $fetched['status'];
        $contentType = $fetched['content_type'];
        $contentRange = $fetched['content_range'];
        $effectiveUrl = $fetched['effective_url'];

        $trimmedBody = ltrim($body);
        $isPlaylist = str_starts_with($trimmedBody, '#EXTM3U')
            || str_contains(strtolower($contentType), 'mpegurl')
            || (bool)preg_match('/\.m3u8?(?:\?|$)/i', $effectiveUrl);

        if ($isPlaylist) {
            if (!str_starts_with($trimmedBody, '#EXTM3U')) {
                $this->sendJsonError(502, 'Resposta da emissora não contém manifesto HLS válido.');
            }
            $rewritten = $this->rewriteHlsPlaylist($body, $effectiveUrl, $cleanVideoId, $user, $expires, $fullMode);
            header('Content-Type: application/vnd.apple.mpegurl; charset=utf-8');
            header('Cache-Control: no-cache, no-store, must-revalidate');
            header('Content-Length: ' . strlen($rewritten));
            if ($method !== 'HEAD') {
                echo $rewritten;
            }
            exit;
        }

        if ($httpCode === 206) {
            http_response_code(206);
            if ($contentRange !== '') {
                header('Content-Range: ' . $contentRange);
            }
        } else {
            http_response_code(200);
        }

        $resolvedCt = $this->resolveMediaContentType($effectiveUrl, $contentType);
        header('Content-Type: ' . $resolvedCt);
        header('Accept-Ranges: bytes');
        header('Cache-Control: public, max-age=120');
        header('Content-Length: ' . strlen($body));
        if ($method !== 'HEAD') {
            echo $body;
        }
        exit;
    }

    private function rewriteHlsPlaylist(
        string $playlist,
        string $effectiveUrl,
        string $videoId,
        string $userSlug,
        int $expires,
        bool $fullMode
    ): string {
        $parsed = parse_url($effectiveUrl);
        $scheme = $parsed['scheme'] ?? 'https';
        $host = strtolower((string)($parsed['host'] ?? ''));
        $port = isset($parsed['port']) ? ':' . $parsed['port'] : '';
        $path = $parsed['path'] ?? '/';
        $dir = dirname($path);
        if ($dir === '\\' || $dir === '.' || $dir === '/') {
            $dir = '';
        }
        $baseUrl = $scheme . '://' . $host . $port . rtrim($dir, '/') . '/';
        $rootUrl = $scheme . '://' . $host . $port;
        $childMode = $fullMode ? 'full' : 'pl';

        $signUri = function (string $absUri) use ($videoId, $userSlug, $expires, $childMode): string {
            $rEnc = $this->base64UrlEncode($absUri);
            $sig = $this->createRemoteSignature($videoId, $userSlug, $expires, $childMode, $rEnc);
            return 'hls.php?' . http_build_query([
                'v'       => $videoId,
                'u'       => $userSlug,
                'expires' => $expires,
                'm'       => $childMode,
                'r'       => $rEnc,
                'sig'     => $sig,
            ]);
        };

        $mustRelay = static function (string $absUri, bool $isSubPlaylist) use ($fullMode, $host): bool {
            if ($isSubPlaylist || $fullMode) {
                return true;
            }
            if (!str_starts_with(strtolower($absUri), 'https://')) {
                return true;
            }
            $uHost = strtolower((string)(parse_url($absUri, PHP_URL_HOST) ?? ''));
            if ($uHost !== '' && $uHost === $host) {
                return true;
            }
            if ($uHost === 'jmp2.uk' || str_ends_with($uHost, '.pluto.tv') || $uHost === 'pluto.tv') {
                return true;
            }
            return false;
        };

        $lines = explode("\n", str_replace(["\r\n", "\r"], "\n", $playlist));
        $outLines = [];
        $nextLineIsVariant = false;

        foreach ($lines as $line) {
            $trimmed = trim($line);
            if ($trimmed === '') {
                $outLines[] = '';
                continue;
            }

            if (str_contains($trimmed, 'URI="')) {
                $line = preg_replace_callback('/URI="([^"]+)"/', function (array $m) use ($baseUrl, $rootUrl, $scheme, $signUri, $mustRelay, $trimmed): string {
                    $abs = $this->resolveRelativeUri($m[1], $baseUrl, $rootUrl, $scheme);
                    $isPlaylistTag = str_contains($trimmed, '#EXT-X-MEDIA')
                        || str_contains($trimmed, '#EXT-X-I-FRAME-STREAM-INF')
                        || (bool)preg_match('/\.m3u8?(?:\?|$)/i', $abs);
                    return 'URI="' . ($mustRelay($abs, $isPlaylistTag) ? $signUri($abs) : $abs) . '"';
                }, $line);
                $outLines[] = $line;
                continue;
            }

            if (str_starts_with($trimmed, '#')) {
                $nextLineIsVariant = str_starts_with($trimmed, '#EXT-X-STREAM-INF');
                $outLines[] = $line;
                continue;
            }

            $absUri = $this->resolveRelativeUri($trimmed, $baseUrl, $rootUrl, $scheme);
            $isSubPlaylist = $nextLineIsVariant || (bool)preg_match('/\.m3u8?(?:\?|$)/i', $absUri);
            $nextLineIsVariant = false;
            $outLines[] = $mustRelay($absUri, $isSubPlaylist) ? $signUri($absUri) : $absUri;
        }

        return implode("\n", $outLines);
    }

    private function resolveRelativeUri(string $uri, string $baseUrl, string $rootUrl, string $scheme): string
    {
        $u = trim($uri);
        if (str_starts_with($u, 'http://') || str_starts_with($u, 'https://')) {
            return $u;
        }
        if (str_starts_with($u, '//')) {
            return $scheme . ':' . $u;
        }
        if (str_starts_with($u, '/')) {
            return $rootUrl . $u;
        }
        return $baseUrl . $u;
    }

    private function fetchRemoteWithRedirectGuard(string $url, bool $ehHttpDev, string $rangeHeader = ''): array
    {
        if (!function_exists('curl_init')) {
            return ['ok' => false, 'status' => 500, 'error' => 'Extensão cURL indisponível no servidor.'];
        }

        $currentUrl = $url;
        $maxBytes = 15 * 1024 * 1024;

        for ($hop = 0; $hop <= 5; $hop++) {
            $ch = curl_init($currentUrl);
            $reqHeaders = [
                'User-Agent: Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/126.0.0.0 Safari/537.36',
                'Accept: */*',
            ];
            if ($rangeHeader !== '') {
                $reqHeaders[] = 'Range: ' . $rangeHeader;
            }

            $location = '';
            $contentRange = '';
            $body = '';
            $overflow = false;

            curl_setopt_array($ch, [
                CURLOPT_RETURNTRANSFER => false,
                CURLOPT_FOLLOWLOCATION => false,
                CURLOPT_MAXREDIRS      => 0,
                CURLOPT_CONNECTTIMEOUT => 8,
                CURLOPT_TIMEOUT        => 20,
                CURLOPT_SSL_VERIFYPEER => !$ehHttpDev,
                CURLOPT_SSL_VERIFYHOST => $ehHttpDev ? 0 : 2,
                CURLOPT_HTTPHEADER     => $reqHeaders,
                CURLOPT_HEADERFUNCTION => static function ($chH, string $headerLine) use (&$location, &$contentRange): int {
                    $len = strlen($headerLine);
                    $parts = explode(':', $headerLine, 2);
                    if (count($parts) === 2) {
                        $hName = strtolower(trim($parts[0]));
                        $hVal = trim($parts[1]);
                        if ($hName === 'location') {
                            $location = $hVal;
                        } elseif ($hName === 'content-range' && !preg_match('/[\r\n]/', $hVal)) {
                            $contentRange = $hVal;
                        }
                    }
                    return $len;
                },
                CURLOPT_WRITEFUNCTION => static function ($chW, string $chunk) use (&$body, &$overflow, $maxBytes): int {
                    if (strlen($body) + strlen($chunk) > $maxBytes) {
                        $overflow = true;
                        return 0;
                    }
                    $body .= $chunk;
                    return strlen($chunk);
                },
            ]);

            $execOk = curl_exec($ch);
            $httpCode = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
            $contentType = (string)(curl_getinfo($ch, CURLINFO_CONTENT_TYPE) ?: '');
            curl_close($ch);

            if ($overflow) {
                return ['ok' => false, 'status' => 413, 'error' => 'Segmento de mídia excedeu o limite permitido pelo relay.'];
            }

            if (in_array($httpCode, [301, 302, 303, 307, 308], true) && $location !== '') {
                $parsed = parse_url($currentUrl);
                $scheme = $parsed['scheme'] ?? 'https';
                $host = $parsed['host'] ?? '';
                $port = isset($parsed['port']) ? ':' . $parsed['port'] : '';
                $path = $parsed['path'] ?? '/';
                $dir = dirname($path);
                if ($dir === '\\' || $dir === '.' || $dir === '/') {
                    $dir = '';
                }
                $baseUrl = $scheme . '://' . $host . $port . rtrim($dir, '/') . '/';
                $rootUrl = $scheme . '://' . $host . $port;
                $nextUrl = $this->resolveRelativeUri($location, $baseUrl, $rootUrl, $scheme);

                if (!$this->isPublicStreamingUrl($nextUrl, $ehHttpDev)) {
                    return ['ok' => false, 'status' => 403, 'error' => 'Redirecionamento bloqueado pela trava anti-SSRF.'];
                }
                $currentUrl = $nextUrl;
                continue;
            }

            if ($execOk === false || $httpCode === 0 || $httpCode >= 400) {
                return ['ok' => false, 'status' => ($httpCode >= 400 ? $httpCode : 502), 'error' => 'Emissora indisponível no momento.'];
            }

            return [
                'ok'            => true,
                'status'        => $httpCode,
                'content_type'  => $contentType,
                'content_range' => $contentRange,
                'effective_url' => $currentUrl,
                'body'          => $body,
            ];
        }

        return ['ok' => false, 'status' => 502, 'error' => 'Muitos redirecionamentos na transmissão remota.'];
    }

    private function isPublicStreamingUrl(string $url, bool $ehHttpDev): bool
    {
        if ($url === '' || preg_match('/[\r\n\x00-\x1f]/', $url)) {
            return false;
        }
        $parts = @parse_url($url);
        if (!is_array($parts)) {
            return false;
        }
        $scheme = strtolower((string)($parts['scheme'] ?? ''));
        if (!($scheme === 'https' || ($ehHttpDev && $scheme === 'http'))) {
            return false;
        }
        $host = trim((string)($parts['host'] ?? ''), '[]');
        if ($host === '') {
            return false;
        }
        $port = isset($parts['port']) ? (int)$parts['port'] : ($scheme === 'https' ? 443 : 80);
        if ($port < 80 || $port > 65535) {
            return false;
        }

        if (filter_var($host, FILTER_VALIDATE_IP)) {
            return (bool)filter_var($host, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE);
        }

        $ips = [];
        $v4 = @gethostbynamel($host);
        if (is_array($v4)) {
            $ips = array_merge($ips, $v4);
        }
        if (function_exists('dns_get_record')) {
            $aaaa = @dns_get_record($host, DNS_AAAA);
            if (is_array($aaaa)) {
                foreach ($aaaa as $rec) {
                    if (!empty($rec['ipv6'])) {
                        $ips[] = (string)$rec['ipv6'];
                    }
                }
            }
        }
        if (empty($ips)) {
            return false;
        }
        foreach ($ips as $ip) {
            if (!filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
                return false;
            }
        }
        return true;
    }

    private function resolveReadPdo(): ?PDO
    {
        if (function_exists('polaris_get_db')) {
            $pdo = polaris_get_db();
            if ($pdo instanceof PDO) {
                return $pdo;
            }
        }
        $dbHost = getenv('DB_HOST') ?: '127.0.0.1';
        $dbUser = (string)(getenv('DB_USERNAME') ?: getenv('DB_USER') ?: (defined('DB_USER') ? DB_USER : ''));
        $dbPass = (string)(getenv('DB_PASSWORD') ?: getenv('DB_PASS') ?: (defined('DB_PASS') ? DB_PASS : ''));
        $dbName = (string)(getenv('DB_DATABASE') ?: getenv('DB_NAME') ?: (defined('DB_NAME') ? DB_NAME : ''));
        $dbPort = (int)(getenv('DB_PORT') ?: 3306);
        if ($dbUser === '' || $dbName === '') {
            return null;
        }
        try {
            return new PDO("mysql:host={$dbHost};port={$dbPort};dbname={$dbName};charset=utf8mb4", $dbUser, $dbPass, [
                PDO::ATTR_TIMEOUT => 2,
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            ]);
        } catch (Exception $e) {
            return null;
        }
    }

    private function resolveMediaContentType(string $url, string $upstreamCt): string
    {
        $cleanPath = strtolower((string)(parse_url($url, PHP_URL_PATH) ?? ''));
        if (str_ends_with($cleanPath, '.key')) {
            return 'application/octet-stream';
        }
        if (str_ends_with($cleanPath, '.ts')) {
            return 'video/mp2t';
        }
        if (str_ends_with($cleanPath, '.vtt')) {
            return 'text/vtt; charset=utf-8';
        }
        if (str_ends_with($cleanPath, '.aac')) {
            return 'audio/aac';
        }
        if ($upstreamCt !== '' && !preg_match('/[\r\n]/', $upstreamCt)) {
            return $upstreamCt;
        }
        return 'video/mp2t';
    }

    private function base64UrlEncode(string $raw): string
    {
        return rtrim(strtr(base64_encode($raw), '+/', '-_'), '=');
    }

    private function base64UrlDecode(string $encoded): ?string
    {
        if ($encoded === '' || !preg_match('/^[A-Za-z0-9_-]+$/', $encoded)) {
            return null;
        }
        $pad = strlen($encoded) % 4;
        if ($pad > 0) {
            $encoded .= str_repeat('=', 4 - $pad);
        }
        $decoded = base64_decode(strtr($encoded, '-_', '+/'), true);
        return $decoded === false ? null : $decoded;
    }

    private function sendJsonError(int $statusCode, string $message): void
    {
        http_response_code($statusCode);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['error' => $message]);
        exit;
    }
}
