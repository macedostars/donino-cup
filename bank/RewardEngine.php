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

        $amountBrl = (float)($saleData['amount_brl'] ?? 0.0);
        if ($amountBrl <= 0.0) {
            return ['ok' => false, 'motivo' => 'Valor da venda zerado ou inválido.'];
        }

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
        $wallet = $this->walletService->getOrCreateWallet($userSlug);
        $targetAddress = $wallet['address'];

        // Cunhagem (Minting) no Ledger
        $metadata = [
            'reason' => 'cashback_marketplace_sale',
            'platform' => $saleData['source'] ?? 'desconhecido',
            'transaction_id' => $saleData['transaction_id'] ?? '',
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

        if (!empty($mintResult['ok'])) {
            $this->logger->log(
                $userSlug,
                'cashback_mint_sucesso',
                "Cunhados " . sprintf('%.4f', $amountPlc) . " PLC (R$ {$cashbackBrl}) da venda {$saleData['transaction_id']} ({$saleData['source']})"
            );
        }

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
        $precadastrosFile = defined('POLARIS_SECRETS_DIR') ? POLARIS_SECRETS_DIR . '/pre-cadastros.json' : '';
        if (file_exists($precadastrosFile)) {
            $list = function_exists('polaris_json_ler') ? polaris_json_ler($precadastrosFile) : [];
            foreach ($list as $pc) {
                if (strcasecmp($pc['email'] ?? '', $email) === 0) {
                    return $pc['slug'] ?? null;
                }
            }
        }
        return null;
    }
}
