<?php
/**
 * Gera o par de chaves Ed25519 que assina os saques Pix enviados ao Mercado Pago (Payouts).
 *
 *   php ferramentas/gerar-chave-saque.php
 *
 * - A chave PÚBLICA (PEM) vai para o time de integrações do Mercado Pago, que a cadastra na conta.
 * - A chave PRIVADA (Base64) vai SÓ no config.php de produção, em MERCADOPAGO_PAYOUT_CHAVE_PRIVADA.
 *   Não mande por e-mail nem cole em chat; quem tem a privada assina saques em nome da empresa.
 * Rode no servidor (ou no seu computador) e copie direto para o config.php.
 */
if (PHP_SAPI !== 'cli') { http_response_code(403); exit("So por linha de comando.\n"); }
if (!function_exists('sodium_crypto_sign_keypair')) { fwrite(STDERR, "Este PHP nao tem a extensao sodium.\n"); exit(1); }
$par = sodium_crypto_sign_keypair();
$seed = substr(sodium_crypto_sign_secretkey($par), 0, 32);
$pub = sodium_crypto_sign_publickey($par);
// SubjectPublicKeyInfo de Ed25519 (RFC 8410): prefixo fixo + 32 bytes da chave
$pem = "-----BEGIN PUBLIC KEY-----\n" . chunk_split(base64_encode(hex2bin('302a300506032b6570032100') . $pub), 64, "\n") . "-----END PUBLIC KEY-----\n";
echo "CHAVE PUBLICA (mande ao Mercado Pago):\n\n" . $pem . "\n";
echo "CHAVE PRIVADA (cole SO no config.php):\n\n";
echo "define('MERCADOPAGO_PAYOUT_CHAVE_PRIVADA', '" . base64_encode($seed) . "');\n";
sodium_memzero($seed);
