<?php
declare(strict_types=1);

namespace Polaris\Bank;

use Polaris\Bank\Crypto\PolarisCoinLedger;
use Polaris\Bank\Crypto\WalletService;
use Polaris\Security\AuditLogger;

/**
 * Motor de Recompensas e Cashback do Polaris Bank
 * 
 * Conecta os webhooks dos conectores de infoprodutos e marketplaces ao ecossistema financeiro.
 * Toda vez que uma venda é confirmada por um conector parceiro (Hotmart, Eduzz, Kiwify,
 * Monetizze, MercadoPago, WooCommerce), calcula e cunha (mint) automaticamente a fração
 * correspondente de Polaris Coin (PLC) na carteira do usuário.
 */
class RewardEngine
{
    private WalletService $walletService;
    private PolarisCoinLedger $ledger;
    private AuditLogger $logger;
    private float $cashbackPercentage; // Ex.: 0.10 (10%)
    private float $plcRateBrl;          // Ex.: 5.00 BRL por 1 PLC

    public function __construct(
        ?WalletService $walletService = null,
        ?PolarisCoinLedger $ledger = null,
        ?AuditLogger $logger = null,
        float $cashbackPercentage = 0.10,
        float $plcRateBrl = 5.00
    ) {
        $this->walletService = $walletService ?? new WalletService();
        $this->ledger = $ledger ?? new PolarisCoinLedger();
        $this->logger = $logger ?? new AuditLogger();
        $this->cashbackPercentage = $cashbackPercentage;
        $this->plcRateBrl = $plcRateBrl;
    }

    /**
     * Processa uma venda aprovada oriunda de qualquer conector parceiro
     */
    public function processSaleReward(array $saleData): array
    {
        if (empty($saleData['is_approved'])) {
            return ['ok' => false, 'motivo' => 'Venda não aprovada.'];
        }

        $platform = strtolower(trim((string)($saleData['source'] ?? 'desconhecido')));
        $txId = trim((string)($saleData['transaction_id'] ?? ''));
        if ($txId === '') {
            return ['ok' => false, 'motivo' => 'transaction_id obrigatório para evitar emissão duplicada.'];
        }

        $amountBrl = (float)($saleData['amount_brl'] ?? 0.0);
        if ($amountBrl <= 0.0) {
            return ['ok' => false, 'motivo' => 'Valor da venda zerado ou inválido.'];
        }

        $dedupFile = defined('POLARIS_SECRETS_DIR')
            ? POLARIS_SECRETS_DIR . '/rewards-sales-processed.json'
            : __DIR__ . '/../../polaris-secrets/rewards-sales-processed.json';
        $dedupKey = $platform . ':' . $txId;
        if (function_exists('polaris_json_transacao')) {
            [$gravouDedup, $resDedup] = polaris_json_transacao($dedupFile, function (array $processed) use ($dedupKey) {
                if (isset($processed[$dedupKey])) {
                    return [null, ['duplicado' => true, 'dados' => $processed[$dedupKey]]];
                }
                $processed[$dedupKey] = ['ts' => time(), 'status' => 'processando'];
                if (count($processed) > 10000) {
                    $processed = array_slice($processed, -10000, null, true);
                }
                return [$processed, ['duplicado' => false]];
            });
            if (!empty($resDedup['duplicado'])) {
                return [
                    'ok' => true,
                    'idempotent_duplicate' => true,
                    'motivo' => 'Recompensa já processada anteriormente para esta transação.',
                ];
            }
            if ($gravouDedup === null) {
                return ['ok' => false, 'motivo' => 'Falha ao travar controle de idempotência de recompensas.'];
            }
        }

        $desmarcarDedup = function () use ($dedupFile, $dedupKey) {
            if (!function_exists('polaris_json_transacao')) return;
            polaris_json_transacao($dedupFile, function (array $processed) use ($dedupKey) {
                unset($processed[$dedupKey]);
                return [$processed, true];
            });
        };

        // Identifica o usuário beneficiário através do custom_user_ref (injetado pelo AffiliateMasterService)
        $userRef = (string)($saleData['custom_user_ref'] ?? '');
        $userSlug = null;

        if (str_starts_with($userRef, 'usr_')) {
            $userSlug = substr($userRef, 4);
        } elseif ($userRef !== '' && $userRef !== 'polaris_organic') {
            $userSlug = $userRef;
        }

        // Se não houver slug rastreado, tenta localizar pelo e-mail do comprador
        if (!$userSlug && !empty($saleData['buyer_email'])) {
            $userSlug = $this->findUserSlugByEmail($saleData['buyer_email']);
        }

        // Se ainda assim não encontrar usuário específico, credita para o Tesouro / Fundo da Plataforma
        if (!$userSlug) {
            $userSlug = 'fundo_comunitario_polaris';
        }

        // Cálculo de Cashback e Fração de Polaris Coin
        $cashbackBrl = round($amountBrl * $this->cashbackPercentage, 2);
        $amountPlc = round($cashbackBrl / $this->plcRateBrl, 6);

        // Obtém ou cria a carteira cripto do usuário
        try {
            $wallet = $this->walletService->getOrCreateWallet($userSlug);
            $targetAddress = $wallet['address'];

            // Cunhagem (Minting) no Ledger
            $metadata = [
                'reason' => 'cashback_marketplace_sale',
                'platform' => $platform,
                'transaction_id' => $txId,
                'product_name' => $saleData['product_name'] ?? '',
                'sale_amount_brl' => $amountBrl,
                'cashback_brl' => $cashbackBrl,
                'user_slug' => $userSlug,
            ];

            $mintResult = $this->ledger->appendTransaction(
                'mint',
                PolarisCoinLedger::SYSTEM_MINT_ADDRESS,
                $targetAddress,
                $amountPlc,
                $metadata,
                'polaris_system_mint_signature'
            );
        } catch (\Throwable $e) {
            $desmarcarDedup();
            return ['ok' => false, 'motivo' => 'Falha ao processar recompensa no ledger.'];
        }

        if (empty($mintResult['ok'])) {
            $desmarcarDedup();
            return ['ok' => false, 'motivo' => $mintResult['erro'] ?? 'Falha ao cunhar recompensa no ledger.'];
        }

        if (function_exists('polaris_json_transacao')) {
            polaris_json_transacao($dedupFile, function (array $processed) use ($dedupKey, $userSlug, $amountPlc) {
                $processed[$dedupKey] = ['ts' => time(), 'status' => 'concluido', 'user_slug' => $userSlug, 'amount_plc' => $amountPlc];
                return [$processed, true];
            });
        }

        $this->logger->log(
            $userSlug,
            'cashback_mint_sucesso',
            "Cunhados " . sprintf('%.4f', $amountPlc) . " PLC (R$ {$cashbackBrl}) da venda {$txId} ({$platform})"
        );

        return [
            'ok' => true,
            'user_slug' => $userSlug,
            'target_address' => $targetAddress,
            'amount_plc_minted' => $amountPlc,
            'cashback_brl' => $cashbackBrl,
            'ledger_tx' => $mintResult['tx'] ?? null,
        ];
    }

    private function findUserSlugByEmail(string $email): ?string
    {
        $email = trim($email);
        if ($email === '') return null;

        if (defined('POLARIS_USERS')) {
            foreach (POLARIS_USERS as $info) {
                if (!empty($info['email']) && strcasecmp((string)$info['email'], $email) === 0) {
                    return $info['slug'] ?? null;
                }
            }
        }

        if (function_exists('polaris_get_db')) {
            $db = polaris_get_db();
            if ($db !== null) {
                try {
                    $st = $db->prepare('SELECT slug FROM polaris_users WHERE LOWER(email) = LOWER(?) AND status = ? LIMIT 1');
                    $st->execute([$email, 'aprovado']);
                    $slug = $st->fetchColumn();
                    if (is_string($slug) && $slug !== '') return $slug;
                } catch (\Throwable $e) {}
            }
        }

        $secretsDir = defined('POLARIS_SECRETS_DIR') ? POLARIS_SECRETS_DIR : '';
        if ($secretsDir !== '') {
            $adminsFile = $secretsDir . '/admins-extra.json';
            if (file_exists($adminsFile) && function_exists('polaris_json_ler')) {
                foreach (polaris_json_ler($adminsFile) as $ae) {
                    if (($ae['status'] ?? 'ativo') === 'ativo' && !empty($ae['email']) && strcasecmp((string)$ae['email'], $email) === 0) {
                        return $ae['slug'] ?? null;
                    }
                }
            }
            $precadastrosFile = $secretsDir . '/pre-cadastros.json';
            if (file_exists($precadastrosFile) && function_exists('polaris_json_ler')) {
                foreach (polaris_json_ler($precadastrosFile) as $pc) {
                    if (($pc['status'] ?? '') === 'aprovado' && !empty($pc['email']) && strcasecmp((string)$pc['email'], $email) === 0) {
                        return $pc['slug'] ?? null;
                    }
                }
            }
        }
        return null;
    }
}
