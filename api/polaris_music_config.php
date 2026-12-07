<?php
/**
 * Polaris Music & Polaris Radio Network - Configuration
 *
 * All API keys and sensitive credentials MUST be provided via environment
 * variables. Never hardcode secrets in source code.
 */

return [
    'jamendo_client_id' => getenv('JAMENDO_CLIENT_ID') ?: '',
    'radiobrowser_base' => getenv('RADIOBROWSER_BASE') ?: 'https://de1.api.radio-browser.info/json',
    'itunes_base'       => 'https://itunes.apple.com',
    'data_dir'          => __DIR__ . '/../data/polaris_music',
    'cache_ttl'         => 300, // 5 minutes metadata cache
    'request_timeout'   => 8,
    'allowed_schemes'   => ['http', 'https'],
];
