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
        $this->signingKey = $signingKey ?? (defined('POLARIS_ENCRYPTION_KEY') ? POLARIS_ENCRYPTION_KEY : 'polaris_stream_salt_2026');
        $this->ttlSeconds = $ttlSeconds; // 2 horas de validade estrita
        $this->mediaBaseDir = defined('POLARIS_SECRETS_DIR') 
            ? POLARIS_SECRETS_DIR . '/play_hls' 
            : __DIR__ . '/../../videos/hls';

        if (!is_dir($this->mediaBaseDir)) {
            @mkdir($this->mediaBaseDir, 0755, true);
        }
    }

    /**
     * Gera URL assinada temporária para reprodução HLS usando o e-mail master por padrão
     */
    public function generateSignedStreamUrl(string $videoId, ?string $userSlug = null): string
    {
        $user = (!empty($userSlug) && $userSlug !== 'admin-polaris-ecommerce') 
            ? $userSlug 
            : 'contatostarspolaris@gmail.com';

        $expires = time() + $this->ttlSeconds;
        $signature = $this->createSignature($videoId, $user, $expires);

        $params = http_build_query([
            'v' => $videoId,
            'u' => $user,
            'expires' => $expires,
            'sig' => $signature,
        ]);

        return '/api/play/hls.php?' . $params;
    }

    /**
     * Valida a assinatura de uma requisição de streaming com suporte retrocompatível
     */
    public function validateSignature(string $videoId, string $userSlug, int $expires, string $providedSignature): bool
    {
        if (time() > $expires) {
            return false; // Link expirado após o TTL de 2 horas
        }

        $expected = $this->createSignature($videoId, $userSlug, $expires);
        if (hash_equals($expected, $providedSignature)) {
            return true;
        }

        // Suporte a transição suave entre o slug antigo e o email do admin master
        $alternateUser = ($userSlug === 'admin-polaris-ecommerce') ? 'contatostarspolaris@gmail.com' : 'admin-polaris-ecommerce';
        $expectedAlt = $this->createSignature($videoId, $alternateUser, $expires);
        return hash_equals($expectedAlt, $providedSignature);
    }

    /**
     * Entrega o arquivo .m3u8 ou .ts validado com headers e CORS estritos
     */
    public function serveMediaFile(string $videoId, string $filename, string $userSlug, int $expires, string $signature): void
    {
        // Headers CORS universais sempre enviados
        header('Access-Control-Allow-Origin: *');
        header('Access-Control-Allow-Methods: GET, POST, OPTIONS, HEAD');
        header('Access-Control-Allow-Headers: Content-Type, X-Polaris-Token, Authorization, Range');
        header('Access-Control-Expose-Headers: Content-Length, Content-Range');

        if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
            http_response_code(204);
            exit;
        }

        if (!$this->validateSignature($videoId, $userSlug, $expires, $signature)) {
            http_response_code(403);
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['error' => 'Link de streaming expirado ou assinatura inválida.']);
            exit;
        }

        // Sanitização contra path traversal
        $cleanVideoId = preg_replace('/[^a-zA-Z0-9_-]/', '', $videoId);
        $cleanFilename = basename($filename);

        // Procura o arquivo nos diretórios suportados
        $searchDirs = [
            $this->mediaBaseDir . '/' . $cleanVideoId,
            __DIR__ . '/../../videos/hls/' . $cleanVideoId,
            __DIR__ . '/../../polaris-secrets/play_hls/' . $cleanVideoId,
            '/var/www/html/polaris-secrets/play_hls/' . $cleanVideoId,
            '/var/www/html/videos/hls/' . $cleanVideoId,
        ];

        $filePath = null;
        foreach ($searchDirs as $dir) {
            $candidate = $dir . '/' . $cleanFilename;
            if (file_exists($candidate)) {
                $filePath = $candidate;
                break;
            }
        }

        // Fallback 1: se for playlist.m3u8 e o vídeo original .mp4 existir, transcodifica na hora com FFmpeg
        if (!$filePath && ($cleanFilename === 'playlist.m3u8' || $cleanFilename === 'master.m3u8')) {
            $mp4Candidate = __DIR__ . '/../../videos/' . $cleanVideoId . '.mp4';
            if (!file_exists($mp4Candidate)) {
                $mp4Candidate = '/var/www/html/videos/' . $cleanVideoId . '.mp4';
            }
            if (file_exists($mp4Candidate)) {
                $targetHlsDir = $this->mediaBaseDir . '/' . $cleanVideoId;
                if (!is_dir($targetHlsDir)) {
                    @mkdir($targetHlsDir, 0755, true);
                }
                $targetM3u8 = $targetHlsDir . '/playlist.m3u8';
                $ffmpegCmd = sprintf(
                    'ffmpeg -y -i %s -codec: copy -start_number 0 -hls_time 4 -hls_list_size 0 -f hls %s 2>&1',
                    escapeshellarg($mp4Candidate),
                    escapeshellarg($targetM3u8)
                );
                @exec($ffmpegCmd);
                if (file_exists($targetM3u8)) {
                    $filePath = $targetM3u8;
                }
            }
        }

        // Fallback 2: Busca a URL real cadastrada no banco de dados para este video_id
        if (!$filePath) {
            try {
                $dbHosts = [getenv('DB_HOST') ?: 'polaris-db', 'polaris-database', '127.0.0.1', 'localhost'];
                $dbUser = (getenv('DB_USER') ?: (defined('DB_USER') ? (string)DB_USER : ''));
                $dbPass = (getenv('DB_PASS') ?: (defined('DB_PASS') ? (string)DB_PASS : ''));
                $dbName = getenv('DB_NAME') ?: 'serg6465_Polaris';
                $dbPort = (int)(getenv('DB_PORT') ?: 3306);
                $pdo = null;
                foreach ($dbHosts as $h) {
                    try {
                        $pdo = new PDO("mysql:host={$h};port={$dbPort};dbname={$dbName};charset=utf8mb4", $dbUser, $dbPass, [
                            PDO::ATTR_TIMEOUT => 2,
                            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION
                        ]);
                        break;
                    } catch (Exception $e) {}
                }
                if ($pdo) {
                    $stmt = $pdo->prepare("SELECT manifesto_url FROM polaris_videos WHERE slug = :slug LIMIT 1");
                    $stmt->execute([':slug' => $cleanVideoId]);
                    $manifesto = (string)($stmt->fetchColumn() ?: '');
                    if ($manifesto !== '' && (str_starts_with($manifesto, 'http://') || str_starts_with($manifesto, 'https://'))) {
                        header('Location: ' . $manifesto);
                        exit;
                    }
                }
            } catch (Exception $e) {}
        }


        if (!$filePath || !file_exists($filePath)) {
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
            $lines = explode("\n", $content);
            $newLines = [];
            foreach ($lines as $line) {
                $trimmed = trim($line);
                if ($trimmed !== '' && !str_starts_with($trimmed, '#') && str_ends_with($trimmed, '.ts')) {
                    $newLines[] = "hls.php?v={$cleanVideoId}&file=" . urlencode($trimmed) . "&u=" . urlencode($userSlug) . "&expires={$expires}&sig={$signature}";
                } else {
                    $newLines[] = $line;
                }
            }
            $output = implode("\n", $newLines);
            header('Content-Length: ' . strlen($output));
            echo $output;
            exit;
        } elseif ($ext === 'ts') {
            header('Content-Type: video/MP2T');
            header('Cache-Control: public, max-age=3600');
        } else {
            header('Content-Type: application/octet-stream');
        }

        header('Content-Length: ' . filesize($filePath));
        readfile($filePath);
        exit;
    }

    public function createSignature(string $videoId, string $userSlug, int $expires): string
    {
        $payload = "v={$videoId}&u={$userSlug}&exp={$expires}";
        return hash_hmac('sha256', $payload, $this->signingKey);
    }
}
