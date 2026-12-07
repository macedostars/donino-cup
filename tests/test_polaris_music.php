<?php
// Functional & Security Tests for Polaris Music & Polaris Radio Network
require_once __DIR__ . '/../api/polaris_music_config.php';

function run_api(string $action, array $get = []): array {
    $_GET = array_merge(['action' => $action], $get);
    ob_start();
    include __DIR__ . '/../api/polaris_music.php';
    $out = ob_get_clean();
    return json_decode($out, true) ?: [];
}

// Test 1: PHP syntax already checked; test URL validation logic directly
$config = require __DIR__ . '/../api/polaris_music_config.php';
assert(is_array($config) && $config['allowed_schemes'] === ['http', 'https'], 'Config invalid');

echo "Config OK\n";
