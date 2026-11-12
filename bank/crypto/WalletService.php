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
     */
    public function getOrCreateWallet(string $userSlug): array
    {
        $wallets = $this->loadWallets();

        if (isset($wallets[$userSlug])) {
            $wallet = $wallets[$userSlug];
            $wallet['balance_plc'] = $this->ledger->getBalance($wallet['address']);
            return $wallet;
        }

        // Gera novo par criptográfico
        $keyPair = $this->keyGenerator->generateKeyPair();
        
        $newWallet = [
            'user_slug' => $userSlug,
            'address' => $keyPair['address'],
            'public_key' => $keyPair['public_key'],
            'private_key' => $keyPair['private_key'], // Armazenado no diretório secrets isolado
            'created_at' => date('c'),
        ];

        if (function_exists('polaris_json_transacao')) {
            polaris_json_transacao($this->walletsFile, function (array $list) use ($userSlug, $newWallet) {
                $list[$userSlug] = $newWallet;
                return [$list, null];
            });
        }

        $this->logger->log($userSlug, 'carteira_cripto_criada', "Endereço: {$newWallet['address']}");

        $newWallet['balance_plc'] = 0.0;
        return $newWallet;
    }

    /**
     * Transfere Polaris Coin entre duas contas de usuários ou endereços
     */
    public function transfer(string $fromSlug, string $targetAddressOrSlug, float $amountPlc): array
    {
        $senderWallet = $this->getOrCreateWallet($fromSlug);

        // Saldo ANTES de tocar no destino: uma transferência recusada não pode
        // deixar uma carteira nova (com chave privada) criada pra trás.
        $balance = $this->ledger->getBalance($senderWallet['address']);
        if ($balance < $amountPlc) {
            return ['ok' => false, 'erro' => 'Saldo insuficiente de Polaris Coin.'];
        }

        // Verifica se o destino é um slug de usuário ou um endereço direto
        $recipientAddress = $targetAddressOrSlug;
        if (!str_starts_with($targetAddressOrSlug, '0x')) {
            $destWallet = $this->getOrCreateWallet($targetAddressOrSlug);
            $recipientAddress = $destWallet['address'];
        }

        // Assina a transação com a chave privada do remetente
        $signatureData = $senderWallet['address'] . '|' . $recipientAddress . '|' . sprintf('%.6f', $amountPlc);
        $signature = $this->keyGenerator->sign($signatureData, $senderWallet['private_key']);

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
