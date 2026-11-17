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

        return '/play/hls.php?' . $params;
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
}
