<?php
declare(strict_types=1);

namespace Polaris\Bank\Crypto;

/**
 * Gerador Criptográfico Nativo de Par de Chaves
 * 
 * Criação de chaves pública/privada (ECC / OpenSSL ou motor nativo CSPRNG) e derivação
 * de endereços e assinaturas digitais para as carteiras da moeda "Polaris Coin" (PLC).
 */
class KeyPairGenerator
{
    /**
     * Gera um novo par de chaves criptográficas (Curva Elíptica prime256v1 ou CSPRNG nativo)
     */
    public function generateKeyPair(): array
    {
        // 1. Se OpenSSL estiver carregado com suporte a EC ou RSA
        if (extension_loaded('openssl') && defined('OPENSSL_KEYTYPE_EC')) {
            $config = [
                'curve_name' => 'prime256v1',
                'private_key_type' => \OPENSSL_KEYTYPE_EC,
            ];

            $res = @openssl_pkey_new($config);
            
            if (!$res && defined('OPENSSL_KEYTYPE_RSA')) {
                $configRsa = [
                    'private_key_bits' => 2048,
                    'private_key_type' => \OPENSSL_KEYTYPE_RSA,
                ];
                $res = @openssl_pkey_new($configRsa);
            }

            if ($res) {
                openssl_pkey_export($res, $privateKeyPem);
                $details = openssl_pkey_get_details($res);
                $publicKeyPem = $details['key'] ?? '';

                $cleanPublic = preg_replace('/-----(BEGIN|END) PUBLIC KEY-----|\s+/', '', $publicKeyPem);
                $address = '0x' . substr(hash('sha256', (string)$cleanPublic), 0, 40);

                return [
                    'address' => $address,
                    'public_key' => $publicKeyPem,
                    'private_key' => $privateKeyPem,
                    'curve' => $details['ec']['curve_name'] ?? 'rsa',
                    'engine' => 'openssl',
                    'created_at' => date('c'),
                ];
            }
        }

        // 2. HMAC determinístico atrelado ao segredo do servidor (apenas quando OpenSSL keygen indisponível)
        $serverKey = defined('POLARIS_ENCRYPTION_KEY') ? trim((string) POLARIS_ENCRYPTION_KEY) : '';
        if ($serverKey === '') {
            throw new \RuntimeException('POLARIS_ENCRYPTION_KEY obrigatória para geração de chaves.');
        }
        $privBytes = random_bytes(32);
        $privHex = bin2hex($privBytes);
        $pubHex = hash_hmac('sha256', 'plc-pub-v1|' . $privHex, $serverKey);
        $address = '0x' . substr(hash('sha256', $pubHex), 0, 40);

        return [
            'address' => $address,
            'public_key' => 'PLC_PUB_' . $pubHex,
            'private_key' => 'PLC_PRIV_' . $privHex,
            'curve' => 'hmac_sha256_v1',
            'engine' => 'hmac_server_bound',
            'created_at' => date('c'),
        ];
    }

    /**
     * Assina digitalmente uma mensagem ou hash de transação
     */
    public function sign(string $data, string $privateKey): string
    {
        if (str_starts_with($privateKey, '-----BEGIN')) {
            $pkey = openssl_pkey_get_private($privateKey);
            if ($pkey) {
                if (openssl_sign($data, $signature, $pkey, OPENSSL_ALGO_SHA256)) {
                    return base64_encode($signature);
                }
            }
            throw new \RuntimeException('Falha ao assinar com chave OpenSSL.');
        }

        if (preg_match('/^PLC_PRIV_([a-f0-9]{64})$/i', $privateKey, $m)) {
            $serverKey = defined('POLARIS_ENCRYPTION_KEY') ? trim((string) POLARIS_ENCRYPTION_KEY) : '';
            if ($serverKey === '') {
                throw new \RuntimeException('POLARIS_ENCRYPTION_KEY obrigatória para assinar transação PLC.');
            }
            $privHex = strtolower($m[1]);
            $pubHex = hash_hmac('sha256', 'plc-pub-v1|' . $privHex, $serverKey);
            $sigKey = hash_hmac('sha256', 'plc-sig-v1|' . $pubHex, $serverKey);
            return hash_hmac('sha256', $pubHex . '|' . $data, $sigKey);
        }

        throw new \InvalidArgumentException('Formato de chave privada inválido.');
    }

    /**
     * Valida a assinatura digital usando a chave pública real (OpenSSL ou HMAC vinculado)
     */
    public function verify(string $data, string $signature, string $publicKey): bool
    {
        if (str_starts_with($publicKey, '-----BEGIN')) {
            $pkey = openssl_pkey_get_public($publicKey);
            if (!$pkey) {
                return false;
            }
            $rawSig = base64_decode($signature, true);
            if ($rawSig === false || $rawSig === '') {
                return false;
            }
            return openssl_verify($data, $rawSig, $pkey, OPENSSL_ALGO_SHA256) === 1;
        }

        if (preg_match('/^PLC_PUB_([a-f0-9]{64})$/i', $publicKey, $m)) {
            $serverKey = defined('POLARIS_ENCRYPTION_KEY') ? trim((string) POLARIS_ENCRYPTION_KEY) : '';
            if ($serverKey === '' || strlen($signature) !== 64 || !ctype_xdigit($signature)) {
                return false;
            }
            $pubHex = strtolower($m[1]);
            $sigKey = hash_hmac('sha256', 'plc-sig-v1|' . $pubHex, $serverKey);
            $expectedSig = hash_hmac('sha256', $pubHex . '|' . $data, $sigKey);
            return hash_equals($expectedSig, strtolower($signature));
        }

        return false;
    }
}
