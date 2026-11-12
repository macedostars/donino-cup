<?php
declare(strict_types=1);

namespace Polaris\Connectors;

/**
 * Conectores de Mídia Social & Canais
 * 
 * Agrupa YouTube, TikTok, LinkedIn e X (Twitter), preservando as implementações
 * originais de postagem e upload.
 */
class MediaConnectors
{
    public function uploadYouTube(string $videoUrl, string $title, string $description): array
    {
        if (function_exists('polaris_conector_youtube_upload')) {
            return polaris_conector_youtube_upload($videoUrl, $title, $description);
        }
        return ['ok' => false, 'erro' => 'YouTube não configurado'];
    }

    public function postTikTok(string $videoUrl, string $caption): array
    {
        if (function_exists('polaris_conector_tiktok_postar_video')) {
            return polaris_conector_tiktok_postar_video($videoUrl, $caption);
        }
        return ['ok' => false, 'erro' => 'TikTok não configurado'];
    }

    public function postLinkedIn(string $text): array
    {
        if (function_exists('polaris_conector_linkedin_postar')) {
            return polaris_conector_linkedin_postar($text);
        }
        return ['ok' => false, 'erro' => 'LinkedIn não configurado'];
    }

    public function postX(string $text): array
    {
        if (function_exists('polaris_conector_x_postar')) {
            return polaris_conector_x_postar($text);
        }
        return ['ok' => false, 'erro' => 'X não configurado'];
    }
}
