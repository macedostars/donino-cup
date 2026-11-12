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
        $this->ffmpegBinary = $ffmpegBinary ?? (defined('FFMPEG_BINARY_PATH') ? FFMPEG_BINARY_PATH : 'ffmpeg');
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

    /**
     * Inicia o fatiamento de um arquivo de vídeo em segundo plano
     */
    public function startTranscoding(string $sourceFilePath, string $videoId): array
    {
        if (!file_exists($sourceFilePath)) {
            return ['ok' => false, 'erro' => 'Arquivo de origem não encontrado.'];
        }

        $cleanVideoId = preg_replace('/[^a-zA-Z0-9_-]/', '', $videoId);
        $videoDir = $this->outputBaseDir . '/' . $cleanVideoId;

        if (!is_dir($videoDir)) {
            @mkdir($videoDir, 0755, true);
        }

        $playlistPath = $videoDir . '/playlist.m3u8';
        $segmentPattern = $videoDir . '/segment_%03d.ts';
        $posterPath = $videoDir . '/poster.jpg';

        // 1. Gera poster snapshot no primeiro segundo
        $posterCmd = sprintf(
            '%s -y -ss 00:00:01 -i %s -vframes 1 -q:v 2 %s 2>&1',
            escapeshellcmd($this->ffmpegBinary),
            escapeshellarg($sourceFilePath),
            escapeshellarg($posterPath)
        );
        @exec($posterCmd);

        // 2. Comando FFmpeg para segmentação HLS (segmentos de 4 segundos)
        $hlsCmd = sprintf(
            '%s -i %s -c:v h264 -preset fast -crf 22 -c:a aac -b:a 128k -hls_time 4 -hls_list_size 0 -hls_segment_filename %s %s',
            escapeshellcmd($this->ffmpegBinary),
            escapeshellarg($sourceFilePath),
            escapeshellarg($segmentPattern),
            escapeshellarg($playlistPath)
        );

        // Disparo assíncrono em segundo plano dependendo do SO
        $logFile = $videoDir . '/transcode.log';
        if (stripos(PHP_OS, 'WIN') === 0) {
            // Windows background execution
            pclose(popen("start /B " . $hlsCmd . " > " . escapeshellarg($logFile) . " 2>&1", "r"));
        } else {
            // Linux/Unix background execution
            exec($hlsCmd . ' > ' . escapeshellarg($logFile) . ' 2>&1 &');
        }

        $job = [
            'video_id' => $cleanVideoId,
            'source' => $sourceFilePath,
            'status' => 'processing',
            'created_at' => date('c'),
            'playlist' => $playlistPath,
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
        $playlist = $this->outputBaseDir . '/' . $cleanVideoId . '/playlist.m3u8';

        if (file_exists($playlist) && filesize($playlist) > 0) {
            return [
                'video_id' => $cleanVideoId,
                'status' => 'ready',
                'hls_manifest' => 'playlist.m3u8',
                'has_poster' => file_exists($this->outputBaseDir . '/' . $cleanVideoId . '/poster.jpg')
            ];
        }

        return [
            'video_id' => $cleanVideoId,
            'status' => 'processing_or_pending'
        ];
    }

    private function saveJob(string $id, array $jobData): void
    {
        if (function_exists('polaris_json_transacao')) {
            polaris_json_transacao($this->jobsFile, function (array $jobs) use ($id, $jobData) {
                $jobs[$id] = $jobData;
                return [$jobs, null];
            });
        }
    }
}
