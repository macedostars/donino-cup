<?php
// ============================================================
// MIGRAÇÃO ÚNICA: cifra mensagens.conteudo gravadas em texto puro
// ============================================================
// Quando o histórico de conversas (Parte 1) foi implementado, a coluna
// mensagens.conteudo ficou em texto puro (schema.sql fornecido usava
// MEDIUMTEXT sem cifra). Depois disso o polaris.php passou a cifrar essa
// coluna com a mesma função/chave AES-256 já usada na memória
// (POLARIS_ENCRYPTION_KEY, polaris_encrypt/polaris_decrypt). Este script
// migra, uma vez só, as linhas que ainda estão em texto puro.
//
// Idempotente: se uma linha já decifra com a chave atual, ela é
// considerada já cifrada e é pulada — rodar o script mais de uma vez não
// cifra de novo por cima.
//
// COMO RODAR (uma vez, depois de subir a versão do polaris.php com a
// criptografia em produção):
//   1. Coloque este arquivo na MESMA pasta do polaris.php no servidor
//      (public_html/api/), pra reusar o mesmo caminho relativo até
//      polaris-secrets/config.php.
//   2. Via SSH/terminal do cPanel: php migrate-criptografar-mensagens.php
//   3. Confira a contagem impressa no final.
//   4. Apague este arquivo do servidor depois — ele não precisa ficar lá.
// ============================================================

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    echo 'Acesso negado.';
    exit;
}

$polarisMigrateConfig = null;
foreach ([
    __DIR__ . '/../polaris-secrets/config.php',
    __DIR__ . '/../../polaris-secrets/config.php',
    __DIR__ . '/../../../polaris-secrets/config.php',
] as $candCfg) {
    if (is_file($candCfg)) {
        $polarisMigrateConfig = $candCfg;
        break;
    }
}
if ($polarisMigrateConfig === null) {
    fwrite(STDERR, "migrate-criptografar-mensagens.php: config.php não encontrado.\n");
    exit(1);
}
require_once $polarisMigrateConfig;

if (!defined('POLARIS_ENCRYPTION_KEY') || trim((string)POLARIS_ENCRYPTION_KEY) === '') {
    fwrite(STDERR, "migrate-criptografar-mensagens.php: POLARIS_ENCRYPTION_KEY não configurada.\n");
    exit(1);
}

function polaris_mac_key_migrate(): string {
    return hash_hmac('sha256', 'polaris-hmac-v1', (string)POLARIS_ENCRYPTION_KEY, true);
}

function polaris_encrypt($plainText) {
    $iv = openssl_random_pseudo_bytes(16);
    $cipherText = openssl_encrypt((string)$plainText, 'aes-256-cbc', (string)POLARIS_ENCRYPTION_KEY, 0, $iv);
    if ($cipherText === false) {
        throw new RuntimeException('Falha ao cifrar mensagem.');
    }
    $mac = hash_hmac('sha256', $iv . $cipherText, polaris_mac_key_migrate(), true);
    return base64_encode($mac . $iv . $cipherText);
}

function polaris_decrypt($encoded) {
    if (!is_string($encoded) || trim($encoded) === '') return null;
    $raw = base64_decode(trim($encoded), true);
    if ($raw === false || strlen($raw) < 49) return null;
    $mac = substr($raw, 0, 32);
    $iv = substr($raw, 32, 16);
    $cipherText = substr($raw, 48);
    $macEsperado = hash_hmac('sha256', $iv . $cipherText, polaris_mac_key_migrate(), true);
    if (!hash_equals($macEsperado, $mac)) {
        return null;
    }
    $plain = openssl_decrypt($cipherText, 'aes-256-cbc', (string)POLARIS_ENCRYPTION_KEY, 0, $iv);
    return $plain === false ? null : $plain;
}

$dbPort = defined('DB_PORT') ? (int)DB_PORT : (int)(getenv('DB_PORT') ?: 3306);
$pdo = new PDO(
    'mysql:host=' . DB_HOST . ';port=' . $dbPort . ';dbname=' . DB_NAME . ';charset=utf8mb4',
    DB_USER,
    DB_PASS,
    [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]
);

$stmtSelect = $pdo->prepare('SELECT id, conteudo FROM mensagens WHERE id > :last_id ORDER BY id ASC LIMIT 500');
$stmtUpdate = $pdo->prepare('UPDATE mensagens SET conteudo = :conteudo WHERE id = :id');

$total = 0;
$jaCifradas = 0;
$migradas = 0;
$ultimoId = 0;

while (true) {
    $stmtSelect->execute(['last_id' => $ultimoId]);
    $lote = $stmtSelect->fetchAll();
    if (!$lote) {
        break;
    }
    $pdo->beginTransaction();
    try {
        foreach ($lote as $linha) {
            $ultimoId = (int)$linha['id'];
            $total++;
            if (polaris_decrypt((string)$linha['conteudo']) !== null) {
                $jaCifradas++;
                continue;
            }
            $cifrado = polaris_encrypt((string)$linha['conteudo']);
            $stmtUpdate->execute(['conteudo' => $cifrado, 'id' => $ultimoId]);
            $migradas++;
        }
        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }
}

echo "Total de mensagens no banco: {$total}\n";
echo "Já estavam cifradas (puladas): {$jaCifradas}\n";
echo "Migradas agora (texto puro -> cifrado): {$migradas}\n";
