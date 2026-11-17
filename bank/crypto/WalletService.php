<?php
declare(strict_types=1);

namespace Polaris\Bank\Crypto;

use Polaris\Security\AuditLogger;

/**
 * Serviço de Gestão de Carteiras de Criptoativos
 * 
 * Vincula cada usuário do Polaris a um endereço de carteira criptográfica autônoma,
 * permitindo consulta de saldo, histórico, transferências e custódia segura.
 */
class WalletService
{
    private KeyPairGenerator $keyGenerator;
    private PolarisCoinLedger $ledger;
    private AuditLogger $logger;
    private string $walletsFile;

    public function __construct(
        ?KeyPairGenerator $keyGenerator = null,
        ?PolarisCoinLedger $ledger = null,
        ?AuditLogger $logger = null
    ) {
        $this->keyGenerator = $keyGenerator ?? new KeyPairGenerator();
        $this->ledger = $ledger ?? new PolarisCoinLedger();
        $this->logger = $logger ?? new AuditLogger();
        $this->walletsFile = defined('POLARIS_SECRETS_DIR')
            ? POLARIS_SECRETS_DIR . '/crypto-wallets.json'
            : __DIR__ . '/../../../polaris-secrets/crypto-wallets.json';
    }

    /**
     * Obtém ou cria automaticamente a carteira criptográfica para um usuário
     * (armazena a chave privada sempre cifrada via polaris_encrypt e nunca retorna a chave privada crua).
     */
    public function getOrCreateWallet(string $userSlug): array
    {
        if (!function_exists('polaris_encrypt')) {
            throw new \RuntimeException('Função polaris_encrypt() indisponível; criação de carteira bloqueada.');
        }

        if (function_exists('polaris_json_transacao')) {
            [$gravado, $walletResult] = polaris_json_transacao($this->walletsFile, function (array $list) use ($userSlug) {
                if (isset($list[$userSlug]) && is_array($list[$userSlug])) {
                    return [null, ['wallet' => $list[$userSlug], 'criada' => false]];
                }
                $keyPair = $this->keyGenerator->generateKeyPair();
                $encryptedPriv = polaris_encrypt($keyPair['private_key']);
                if (!is_string($encryptedPriv) || $encryptedPriv === '') {
                    throw new \RuntimeException('Falha ao criptografar chave privada da carteira.');
                }
                $newWallet = [
                    'user_slug' => $userSlug,
                    'address' => $keyPair['address'],
                    'public_key' => $keyPair['public_key'],
                    'private_key' => $encryptedPriv,
                    'private_key_encrypted' => true,
                    'created_at' => date('c'),
                ];
                $list[$userSlug] = $newWallet;
                return [$list, ['wallet' => $newWallet, 'criada' => true]];
            });
            $wallet = $walletResult['wallet'] ?? [];
            if (!empty($walletResult['criada']) && !empty($wallet['address'])) {
                $this->logger->log($userSlug, 'carteira_cripto_criada', "Endereço: {$wallet['address']}");
            }
            $walletPublic = $this->stripPrivateFields($wallet);
            if (!empty($walletPublic['address'])) {
                $walletPublic['balance_plc'] = !empty($walletResult['criada'])
                    ? 0.0
                    : $this->ledger->getBalance($walletPublic['address']);
            }
            return $walletPublic;
        }

        throw new \RuntimeException('Ambiente transacional estado.php não carregado para WalletService.');
    }

    /**
     * Transfere Polaris Coin entre duas contas de usuários ou endereços
     */
    public function transfer(string $fromSlug, string $targetAddressOrSlug, float $amountPlc): array
    {
        if ($amountPlc <= 0.0) {
            return ['ok' => false, 'erro' => 'O valor da transferência deve ser positivo.'];
        }
        $senderWallet = $this->getOrCreateWallet($fromSlug);

        // Saldo ANTES de tocar no destino: uma transferência recusada não pode
        // deixar uma carteira nova (com chave privada) criada pra trás.
        $balance = $this->ledger->getBalance($senderWallet['address']);
        if ($balance < $amountPlc) {
            return ['ok' => false, 'erro' => 'Saldo insuficiente de Polaris Coin.'];
        }

        $privateKey = $this->getDecryptedPrivateKey($fromSlug);
        if ($privateKey === null) {
            return ['ok' => false, 'erro' => 'Não foi possível decifrar a chave privada da carteira.'];
        }

        // Verifica se o destino é um slug de usuário ou um endereço direto
        $recipientAddress = $targetAddressOrSlug;
        if (!str_starts_with($targetAddressOrSlug, '0x')) {
            if ($targetAddressOrSlug === $fromSlug) {
                return ['ok' => false, 'erro' => 'Não é possível transferir para a própria carteira.'];
            }
            $destWallet = $this->getOrCreateWallet($targetAddressOrSlug);
            $recipientAddress = $destWallet['address'];
        } elseif (strcasecmp($recipientAddress, $senderWallet['address']) === 0) {
            return ['ok' => false, 'erro' => 'Não é possível transferir para a própria carteira.'];
        }

        // Assina a transação com a chave privada decifrada em memória
        $signatureData = $senderWallet['address'] . '|' . $recipientAddress . '|' . sprintf('%.6f', $amountPlc);
        $signature = $this->keyGenerator->sign($signatureData, $privateKey);

        $res = $this->ledger->appendTransaction(
            'transfer',
            $senderWallet['address'],
            $recipientAddress,
            $amountPlc,
            ['from_slug' => $fromSlug, 'to_ref' => $targetAddressOrSlug],
            $signature
        );

        if (!empty($res['ok'])) {
            $this->logger->log(
                $fromSlug,
                'transferencia_plc',
                "Enviou " . sprintf('%.4f', $amountPlc) . " PLC para {$recipientAddress}"
            );
        }

        return $res;
    }

    private function stripPrivateFields(array $wallet): array
    {
        unset($wallet['private_key'], $wallet['private_key_encrypted']);
        return $wallet;
    }

    private function getDecryptedPrivateKey(string $userSlug): ?string
    {
        $wallets = $this->loadWallets();
        $w = $wallets[$userSlug] ?? null;
        if (!is_array($w) || empty($w['private_key'])) {
            return null;
        }
        $stored = (string) $w['private_key'];
        if (!empty($w['private_key_encrypted']) || (!str_starts_with($stored, '-----BEGIN') && !str_starts_with($stored, 'PLC_PRIV_'))) {
            if (!function_exists('polaris_decrypt')) {
                return null;
            }
            $plain = polaris_decrypt($stored);
            return (is_string($plain) && $plain !== '') ? $plain : null;
        }
        // Formato legado sem flag de criptografia: bloqueia se polaris_decrypt existir para evitar chaves antigas sem migração?
        // Re-encripta oportunisticamente quando encontrada em formato PEM/PLC_PRIV_ legado.
        if (function_exists('polaris_encrypt') && function_exists('polaris_json_transacao')) {
            $enc = polaris_encrypt($stored);
            if (is_string($enc) && $enc !== '') {
                polaris_json_transacao($this->walletsFile, function (array $list) use ($userSlug, $enc) {
                    if (isset($list[$userSlug])) {
                        $list[$userSlug]['private_key'] = $enc;
                        $list[$userSlug]['private_key_encrypted'] = true;
                        return [$list, true];
                    }
                    return [null, false];
                });
            }
        }
        return $stored;
    }

    private function loadWallets(): array
    {
        if (function_exists('polaris_json_ler')) {
            return polaris_json_ler($this->walletsFile);
        }
        if (file_exists($this->walletsFile)) {
            $content = @file_get_contents($this->walletsFile);
            return $content ? (json_decode($content, true) ?: []) : [];
        }
        return [];
    }
}
