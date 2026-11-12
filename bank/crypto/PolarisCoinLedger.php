<?php
declare(strict_types=1);

namespace Polaris\Bank\Crypto;

/**
 * Livro-Razão (Ledger) Criptográfico da Polaris Coin (PLC)
 * 
 * Estrutura imutável encadeada por hash SHA-256 (estilo blockchain local),
 * garantindo auditoria ponta a ponta, prevenção contra gasto duplo e rastreabilidade total.
 */
class PolarisCoinLedger
{
    private string $ledgerFile;
    private const GENESIS_HASH = '0000000000000000000000000000000000000000000000000000000000000000';
    public const SYSTEM_MINT_ADDRESS = '0x0000000000000000000000000000000000000000';

    public function __construct(?string $ledgerFile = null)
    {
        $this->ledgerFile = $ledgerFile ?? (defined('POLARIS_SECRETS_DIR')
            ? POLARIS_SECRETS_DIR . '/polaris-coin-ledger.json'
            : __DIR__ . '/../../../polaris-secrets/polaris-coin-ledger.json');
    }

    /**
     * Registra uma transação no Ledger de forma atômica sob bloqueio exclusivo
     */
    public function appendTransaction(
        string $type,
        string $fromAddress,
        string $toAddress,
        float $amountPlc,
        array $metadata = [],
        string $signature = ''
    ): array {
        if ($amountPlc <= 0.0) {
            throw new \InvalidArgumentException('O montante de Polaris Coin deve ser estritamente positivo.');
        }

        $txResult = [];

        if (function_exists('polaris_json_transacao')) {
            [$novos, $retorno] = polaris_json_transacao($this->ledgerFile, function (array $blocks) use (
                $type, $fromAddress, $toAddress, $amountPlc, $metadata, $signature
            ) {
                $blocks = is_array($blocks) ? $blocks : [];
                $count = count($blocks);

                // Verifica saldo do remetente caso não seja MINT
                if ($fromAddress !== self::SYSTEM_MINT_ADDRESS) {
                    $saldo = $this->calculateBalanceFromList($blocks, $fromAddress);
                    if ($saldo < $amountPlc) {
                        return [null, ['ok' => false, 'erro' => 'Saldo insuficiente de Polaris Coin.']];
                    }
                }

                $prevHash = $count > 0 ? ($blocks[$count - 1]['hash'] ?? self::GENESIS_HASH) : self::GENESIS_HASH;
                $timestamp = time();
                $txId = 'tx_' . bin2hex(random_bytes(8));

                $contentToHash = $prevHash . '|' . $txId . '|' . $fromAddress . '|' . $toAddress . '|' . sprintf('%.6f', $amountPlc) . '|' . $timestamp;
                $blockHash = hash('sha256', $contentToHash);

                $newBlock = [
                    'index' => $count + 1,
                    'tx_id' => $txId,
                    'type' => $type,
                    'prev_hash' => $prevHash,
                    'hash' => $blockHash,
                    'from' => $fromAddress,
                    'to' => $toAddress,
                    'amount_plc' => $amountPlc,
                    'timestamp' => $timestamp,
                    'metadata' => $metadata,
                    'signature' => $signature,
                ];

                $blocks[] = $newBlock;
                return [$blocks, ['ok' => true, 'tx' => $newBlock]];
            });

            return $retorno ?? ['ok' => false, 'erro' => 'Falha de transação no ledger.'];
        }

        return ['ok' => false, 'erro' => 'Ambiente transacional estado.php não carregado.'];
    }

    /**
     * Calcula o saldo consolidado de um endereço varrendo a cadeia do Ledger
     */
    public function getBalance(string $address): float
    {
        $blocks = $this->loadLedger();
        return $this->calculateBalanceFromList($blocks, $address);
    }

    /**
     * Retorna o histórico de transações de um endereço
     */
    public function getHistory(string $address, int $limit = 50): array
    {
        $blocks = $this->loadLedger();
        $history = [];

        foreach (array_reverse($blocks) as $block) {
            if (strcasecmp($block['from'] ?? '', $address) === 0 || strcasecmp($block['to'] ?? '', $address) === 0) {
                $history[] = $block;
                if (count($history) >= $limit) break;
            }
        }

        return $history;
    }

    /**
     * Valida a integridade matemática da cadeia de blocos (Proof of Chain)
     */
    public function verifyIntegrity(): array
    {
        $blocks = $this->loadLedger();
        $total = count($blocks);

        if ($total === 0) {
            return ['valid' => true, 'blocks_count' => 0];
        }

        $expectedPrev = self::GENESIS_HASH;
        for ($i = 0; $i < $total; $i++) {
            $b = $blocks[$i];
            if (($b['prev_hash'] ?? '') !== $expectedPrev) {
                return ['valid' => false, 'corrupted_index' => $i, 'error' => 'Hash anterior inválido.'];
            }

            $contentToHash = $b['prev_hash'] . '|' . $b['tx_id'] . '|' . $b['from'] . '|' . $b['to'] . '|' . sprintf('%.6f', (float)$b['amount_plc']) . '|' . $b['timestamp'];
            $calculatedHash = hash('sha256', $contentToHash);

            if (!hash_equals($calculatedHash, $b['hash'] ?? '')) {
                return ['valid' => false, 'corrupted_index' => $i, 'error' => 'Hash adulterado.'];
            }

            $expectedPrev = $b['hash'];
        }

        return ['valid' => true, 'blocks_count' => $total, 'latest_hash' => $expectedPrev];
    }

    private function calculateBalanceFromList(array $blocks, string $address): float
    {
        $balance = 0.0;
        foreach ($blocks as $block) {
            if (strcasecmp($block['to'] ?? '', $address) === 0) {
                $balance += (float)($block['amount_plc'] ?? 0.0);
            }
            if (strcasecmp($block['from'] ?? '', $address) === 0) {
                $balance -= (float)($block['amount_plc'] ?? 0.0);
            }
        }
        return round($balance, 6);
    }

    private function loadLedger(): array
    {
        if (function_exists('polaris_json_ler')) {
            return polaris_json_ler($this->ledgerFile);
        }
        if (file_exists($this->ledgerFile)) {
            $content = @file_get_contents($this->ledgerFile);
            return $content ? (json_decode($content, true) ?: []) : [];
        }
        return [];
    }
}
