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

require_once(__DIR__ . '/../../polaris-secrets/config.php');

function polaris_encrypt($plainText) {
    $iv = openssl_random_pseudo_bytes(16);
    $cipherText = openssl_encrypt($plainText, 'aes-256-cbc', POLARIS_ENCRYPTION_KEY, 0, $iv);
    return base64_encode($iv . $cipherText);
}

function polaris_decrypt($encoded) {
    $raw = base64_decode($encoded);
    if ($raw === false || strlen($raw) < 17) return null;
    $iv = substr($raw, 0, 16);
    $cipherText = substr($raw, 16);
    $plain = openssl_decrypt($cipherText, 'aes-256-cbc', POLARIS_ENCRYPTION_KEY, 0, $iv);
    return $plain === false ? null : $plain;
}

$pdo = new PDO(
    'mysql:host=' . DB_HOST . ';dbname=' . DB_NAME . ';charset=utf8mb4',
    DB_USER,
    DB_PASS,
    [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]
);

$linhas = $pdo->query('SELECT id, conteudo FROM mensagens')->fetchAll();
$stmtUpdate = $pdo->prepare('UPDATE mensagens SET conteudo = :conteudo WHERE id = :id');

$total = count($linhas);
$jaCifradas = 0;
$migradas = 0;

foreach ($linhas as $linha) {
    // Se já decifra com a chave atual, presumimos que já está cifrada —
    // não cifra de novo por cima (é o que torna o script idempotente).
    if (polaris_decrypt($linha['conteudo']) !== null) {
        $jaCifradas++;
        continue;
    }
    $cifrado = polaris_encrypt($linha['conteudo']);
    $stmtUpdate->execute(['conteudo' => $cifrado, 'id' => $linha['id']]);
    $migradas++;
}

echo "Total de mensagens no banco: {$total}\n";
echo "Já estavam cifradas (puladas): {$jaCifradas}\n";
echo "Migradas agora (texto puro -> cifrado): {$migradas}\n";
