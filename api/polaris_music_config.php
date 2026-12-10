<?php
/**
 * Polaris Music & Polaris Radio Network - Configuration
 *
 * All API keys and sensitive credentials MUST be provided via environment
 * variables or server-side polaris-secrets/config.php. Never hardcode secrets in source code.
 */

foreach ([
    __DIR__ . '/../../polaris-secrets/config.php',
    __DIR__ . '/../../../polaris-secrets/config.php',
    __DIR__ . '/../polaris-secrets/config.php',
    __DIR__ . '/../config.php',
] as $__pmCfgPath) {
    if (is_file($__pmCfgPath)) {
        @include_once $__pmCfgPath;
        break;
    }
}
unset($__pmCfgPath);

return [
    'jamendo_client_id' => defined('JAMENDO_CLIENT_ID') ? (string)JAMENDO_CLIENT_ID : (getenv('JAMENDO_CLIENT_ID') ?: ''),
    'youtube_api_key'   => defined('YOUTUBE_API_KEY') ? (string)YOUTUBE_API_KEY : (getenv('YOUTUBE_API_KEY') ?: ''),
    'radiobrowser_base' => getenv('RADIOBROWSER_BASE') ?: 'https://de1.api.radio-browser.info/json',
    'itunes_base'       => 'https://itunes.apple.com',
    'data_dir'          => __DIR__ . '/../data/polaris_music',
    'cache_ttl'         => 300, // 5 minutes metadata cache
    'request_timeout'   => 8,
    'allowed_schemes'   => ['http', 'https'],
];
