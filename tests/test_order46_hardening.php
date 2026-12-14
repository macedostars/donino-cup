<?php
declare(strict_types=1);

// Order 46 Security Hardening & Integration Readiness Verification

$polarisPhp = (string)file_get_contents(__DIR__ . '/../polaris.php');
assert(str_contains($polarisPhp, 'session_regenerate_id(true)'), 'session_regenerate_id(true) must be called after login');
assert(str_contains($polarisPhp, "'httponly' => true") && str_contains($polarisPhp, "'samesite' => 'Lax'"), 'Secure cookie params required');

$conectoresPhp = (string)file_get_contents(__DIR__ . '/../conectores.php');
assert(str_contains($conectoresPhp, 'hash_equals((string)WHATSAPP_VERIFY_TOKEN'), 'Webhook verify token must use hash_equals');
assert(str_contains($conectoresPhp, "Content-Type: text/plain; charset=utf-8"), 'Webhook challenge must return text/plain');

$metaConn = (string)file_get_contents(__DIR__ . '/../connectors/MetaSocialConnector.php');
assert(str_contains($metaConn, "Content-Type: text/plain; charset=utf-8"), 'MetaSocialConnector challenge must return text/plain');

$htaccess = (string)file_get_contents(__DIR__ . '/../.htaccess');
foreach ([
    'X-Frame-Options "SAMEORIGIN"',
    'X-Content-Type-Options "nosniff"',
    'Referrer-Policy "strict-origin-when-cross-origin"',
    'Strict-Transport-Security "max-age=31536000; includeSubDomains"',
    'Content-Security-Policy-Report-Only',
] as $hdr) {
    assert(str_contains($htaccess, $hdr), "Missing security header in .htaccess: $hdr");
}

$ledger = (string)file_get_contents(__DIR__ . '/../bank/LedgerService.php');
assert(str_contains($ledger, 'FOR UPDATE') && str_contains($ledger, 'idempotency_key'), 'Bank ledger locking & idempotency required');

echo "Order 46 Security Hardening & Integration Prep Tests OK\n";
