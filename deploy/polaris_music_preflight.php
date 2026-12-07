<?php
/**
 * Polaris Music & Radio Network - Linux/PHP Production Preflight Diagnostic
 * Run on target server: php deploy/polaris_music_preflight.php
 */

$checks = [
    'php_version'   => ['ok' => version_compare(PHP_VERSION, '8.1.0', '>='), 'value' => PHP_VERSION],
    'ext_curl'      => ['ok' => extension_loaded('curl'), 'value' => extension_loaded('curl') ? 'enabled' : 'missing'],
    'ext_openssl'   => ['ok' => extension_loaded('openssl'), 'value' => extension_loaded('openssl') ? 'enabled' : 'missing'],
    'ext_json'      => ['ok' => extension_loaded('json'), 'value' => extension_loaded('json') ? 'enabled' : 'missing'],
    'data_writable' => ['ok' => is_writable(__DIR__ . '/../data') || @mkdir(__DIR__ . '/../data/polaris_music', 0755, true), 'value' => realpath(__DIR__ . '/../data') ?: 'not_created'],
    'env_jamendo'   => ['ok' => true, 'value' => getenv('JAMENDO_CLIENT_ID') ? 'configured' : 'optional_unset'],
    'env_radiobrowser' => ['ok' => true, 'value' => getenv('RADIOBROWSER_BASE') ?: 'default (de1.api.radio-browser.info)'],
];

foreach (['itunes' => 'https://itunes.apple.com/search?term=brasil&limit=1', 'radiobrowser' => 'https://de1.api.radio-browser.info/json/stations/search?limit=1'] as $name => $url) {
    if (!extension_loaded('curl')) {
        $checks['https_' . $name] = ['ok' => false, 'value' => 'curl_missing'];
        continue;
    }
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT        => 8,
        CURLOPT_USERAGENT      => 'StarsPolarisPreflight/4.0',
        CURLOPT_SSL_VERIFYPEER => true,
        CURLOPT_SSL_VERIFYHOST => 2,
    ]);
    $res  = curl_exec($ch);
    $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $err  = curl_error($ch);
    curl_close($ch);
    $checks['https_' . $name] = ['ok' => ($res !== false && $code >= 200 && $code < 400), 'value' => "HTTP $code" . ($err ? " ($err)" : '')];
}

echo json_encode($checks, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . PHP_EOL;
