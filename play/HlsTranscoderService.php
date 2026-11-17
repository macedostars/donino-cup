<?php
declare(strict_types=1);

namespace Polaris\Play;

/**
 * Serviço de Transcodificação e Fatiamento HLS com FFmpeg
 * 
 * Processa uploads de vídeo gerando manifestos HLS (.m3u8) e fragmentos (.ts)
 * em segundo plano com alta performance e sem travar requisições web.
 */
class HlsTranscoderService
{
    private string $ffmpegBinary;
    private string $outputBaseDir;
    private string $jobsFile;

    public function __construct(?string $ffmpegBinary = null, ?string $outputBaseDir = null)
    {
        $envFfmpeg = getenv('FFMPEG_BINARY_PATH') ?: ($_ENV['FFMPEG_BINARY_PATH'] ?? '');
        $this->ffmpegBinary = $ffmpegBinary ?? (defined('FFMPEG_BINARY_PATH') ? (string)FFMPEG_BINARY_PATH : ($envFfmpeg !== '' ? (string)$envFfmpeg : 'ffmpeg'));
        $this->outputBaseDir = $outputBaseDir ?? (defined('POLARIS_SECRETS_DIR')
            ? POLARIS_SECRETS_DIR . '/play_hls'
            : __DIR__ . '/../../videos/hls');
        $this->jobsFile = defined('POLARIS_SECRETS_DIR')
            ? POLARIS_SECRETS_DIR . '/hls-transcode-jobs.json'
            : __DIR__ . '/../../polaris-secrets/hls-transcode-jobs.json';

        if (!is_dir($this->outputBaseDir)) {
            @mkdir($this->outputBaseDir, 0755, true);
        }
    }

    public function isFfmpegAvailable(): bool
    {
        $bin = trim($this->ffmpegBinary);
        if ($bin === '') {
            return false;
        }
        if (str_contains($bin, '/') || str_contains($bin, '\\')) {
            return is_file($bin) && (stripos(PHP_OS, 'WIN') === 0 || is_executable($bin));
        }
        $out = [];
        $code = 1;
        if (stripos(PHP_OS, 'WIN') === 0) {
            @exec('where ' . escapeshellarg($bin) . ' 2>NUL', $out, $code);
        } else {
            @exec('command -v ' . escapeshellarg($bin) . ' 2>/dev/null', $out, $code);
        }
        return $code === 0 && !empty($out);
    }

    /**
     * Inicia o fatiamento de um arquivo de vídeo em segundo plano
     */
    public function startTranscoding(string $sourceFilePath, string $videoId): array
    {
        $cleanVideoId = preg_replace('/[^a-zA-Z0-9_-]/', '', $videoId);
        if ($cleanVideoId === '') {
            return ['ok' => false, 'status' => 'invalid', 'erro' => 'Identificador de vídeo inválido.'];
        }
        if (!file_exists($sourceFilePath) || !is_file($sourceFilePath)) {
            return ['ok' => false, 'status' => 'not_found', 'erro' => 'Arquivo de origem não encontrado.'];
        }
        if (!$this->isFfmpegAvailable()) {
            $this->saveJob($cleanVideoId, [
                'video_id' => $cleanVideoId,
                'source' => $sourceFilePath,
                'status' => 'failed',
                'erro' => 'Binário FFmpeg não encontrado no servidor.',
                'updated_at' => date('c'),
            ]);
            return ['ok' => false, 'status' => 'unavailable', 'erro' => 'Binário FFmpeg não encontrado no servidor.'];
        }

        $videoDir = $this->outputBaseDir . '/' . $cleanVideoId;

        if (!is_dir($videoDir) && !@mkdir($videoDir, 0755, true)) {
            return ['ok' => false, 'status' => 'failed', 'erro' => 'Não foi possível preparar diretório HLS de saída.'];
        }

        $playlistPath = $videoDir . '/playlist.m3u8';
        $segmentPattern = $videoDir . '/segment_%03d.ts';
        $posterPath = $videoDir . '/poster.jpg';

        // 1. Gera poster snapshot no primeiro segundo (não fatal se vídeo < 1s, mas registrado)
        $posterCmd = sprintf(
            '%s -y -ss 00:00:01 -i %s -vframes 1 -q:v 2 %s 2>&1',
            escapeshellcmd($this->ffmpegBinary),
            escapeshellarg($sourceFilePath),
            escapeshellarg($posterPath)
        );
        $posterOut = [];
        $posterCode = 0;
        @exec($posterCmd, $posterOut, $posterCode);

        // 2. Comando FFmpeg para segmentação HLS (segmentos de 4 segundos)
        $hlsCmd = sprintf(
            '%s -y -i %s -c:v h264 -preset fast -crf 22 -c:a aac -b:a 128k -hls_time 4 -hls_list_size 0 -hls_segment_filename %s %s',
            escapeshellcmd($this->ffmpegBinary),
            escapeshellarg($sourceFilePath),
            escapeshellarg($segmentPattern),
            escapeshellarg($playlistPath)
        );

        // Disparo assíncrono em segundo plano dependendo do SO
        $logFile = $videoDir . '/transcode.log';
        $iniciado = false;
        if (stripos(PHP_OS, 'WIN') === 0) {
            $proc = @popen('start /B "" ' . $hlsCmd . ' > ' . escapeshellarg($logFile) . ' 2>&1', 'r');
            if ($proc !== false) {
                pclose($proc);
                $iniciado = true;
            }
        } else {
            $bgOut = [];
            $bgCode = 1;
            @exec($hlsCmd . ' > ' . escapeshellarg($logFile) . ' 2>&1 & echo $!', $bgOut, $bgCode);
            $iniciado = ($bgCode === 0);
        }

        if (!$iniciado) {
            $this->saveJob($cleanVideoId, [
                'video_id' => $cleanVideoId,
                'source' => $sourceFilePath,
                'status' => 'failed',
                'erro' => 'Falha ao iniciar processo FFmpeg em segundo plano.',
                'updated_at' => date('c'),
            ]);
            return ['ok' => false, 'status' => 'failed', 'erro' => 'Falha ao iniciar transcodificação HLS.'];
        }

        $job = [
            'video_id' => $cleanVideoId,
            'source' => $sourceFilePath,
            'status' => 'processing',
            'created_at' => date('c'),
            'playlist' => $playlistPath,
            'log_file' => $logFile,
        ];

        $this->saveJob($cleanVideoId, $job);

        return [
            'ok' => true,
            'video_id' => $cleanVideoId,
            'status' => 'processing',
            'message' => 'Fatiamento HLS iniciado em segundo plano com sucesso.'
        ];
    }

    /**
     * Consulta o status do fatiamento HLS
     */
    public function getStatus(string $videoId): array
    {
        $cleanVideoId = preg_replace('/[^a-zA-Z0-9_-]/', '', $videoId);
        if ($cleanVideoId === '') {
            return ['video_id' => '', 'status' => 'invalid', 'erro' => 'Identificador de vídeo inválido.'];
        }
        $playlist = $this->outputBaseDir . '/' . $cleanVideoId . '/playlist.m3u8';
        $logFile = $this->outputBaseDir . '/' . $cleanVideoId . '/transcode.log';

        if (file_exists($playlist) && filesize($playlist) > 0) {
            return [
                'video_id' => $cleanVideoId,
                'status' => 'ready',
                'hls_manifest' => 'playlist.m3u8',
                'has_poster' => file_exists($this->outputBaseDir . '/' . $cleanVideoId . '/poster.jpg')
            ];
        }

        $job = $this->loadJob($cleanVideoId);
        if (is_file($logFile)) {
            $logConteudo = (string)@file_get_contents($logFile);
            if (preg_match('/(Invalid data found|No such file or directory|Conversion failed|Permission denied|Error opening|not recognized|command not found)/i', $logConteudo)) {
                return [
                    'video_id' => $cleanVideoId,
                    'status' => 'failed',
                    'erro' => 'Transcodificação HLS falhou durante o processamento.',
                ];
            }
        }

        if ($job) {
            if (($job['status'] ?? '') === 'failed') {
                return [
                    'video_id' => $cleanVideoId,
                    'status' => 'failed',
                    'erro' => (string)($job['erro'] ?? 'Falha na transcodificação HLS.'),
                ];
            }
            $createdTs = isset($job['created_at']) ? strtotime((string)$job['created_at']) : false;
            if ($createdTs !== false && (time() - $createdTs) > 600) {
                return [
                    'video_id' => $cleanVideoId,
                    'status' => 'failed',
                    'erro' => 'Tempo limite de transcodificação excedido.',
                ];
            }
            return [
                'video_id' => $cleanVideoId,
                'status' => 'processing',
            ];
        }

        return [
            'video_id' => $cleanVideoId,
            'status' => 'not_found',
        ];
    }

    private function loadJob(string $id): ?array
    {
        if (function_exists('polaris_json_ler')) {
            $jobs = polaris_json_ler($this->jobsFile);
            return isset($jobs[$id]) && is_array($jobs[$id]) ? $jobs[$id] : null;
        }
        if (is_file($this->jobsFile)) {
            $jobs = json_decode((string)@file_get_contents($this->jobsFile), true);
            return is_array($jobs[$id] ?? null) ? $jobs[$id] : null;
        }
        return null;
    }

    private function saveJob(string $id, array $jobData): void
    {
        if (function_exists('polaris_json_transacao')) {
            polaris_json_transacao($this->jobsFile, function (array $jobs) use ($id, $jobData) {
                $jobs[$id] = $jobData;
                return [$jobs, null];
            });
            return;
        }
        $dir = dirname($this->jobsFile);
        if (!is_dir($dir)) {
            @mkdir($dir, 0755, true);
        }
        $jobs = is_file($this->jobsFile) ? (json_decode((string)@file_get_contents($this->jobsFile), true) ?: []) : [];
        $jobs[$id] = $jobData;
        @file_put_contents($this->jobsFile, json_encode($jobs, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE), LOCK_EX);
    }
}
