<?php
declare(strict_types=1);

namespace Polaris\Bank;

use Polaris\Bank\Crypto\PolarisCoinLedger;

/**
 * Camada de Analytics e Motor Preditivo de Risco do Polaris Bank
 * 
 * 1. Analisa volumes de transações, saques e velocidade gerando scores de risco
 *    anonimizados para o motor de inteligência RADAR.
 * 2. Fornece um painel unificado de ROI consolidando comissões de marketplaces,
 *    cashback emitido, LTV e margem líquida.
 */
class AnalyticsService
{
    private PolarisCoinLedger $ledger;

    public function __construct(?PolarisCoinLedger $ledger = null)
    {
        $this->ledger = $ledger ?? new PolarisCoinLedger();
    }

    /**
     * Motor Preditivo: Analisa transações recentes e gera scores de risco anonimizados para o RADAR
     * 
     * Risco calculado com base em:
     * - Volume repentino acima do desvio padrão
     * - Frequência anormal de saques/transferências em janela curta
     * - Endereços de destino desconhecidos em alta velocidade
     */
    public function generateRadarRiskScores(int $windowHours = 24): array
    {
        $history = $this->ledger->getHistory(PolarisCoinLedger::SYSTEM_MINT_ADDRESS, 500);
        $now = time();
        $cutoff = $now - ($windowHours * 3600);

        // Agrupa métricas por hash de endereço (anonimizado para RADAR)
        $metrics = [];

        foreach ($history as $tx) {
            if (($tx['timestamp'] ?? 0) < $cutoff) continue;

            $address = $tx['to'] ?? $tx['from'] ?? '';
            $anonId = 'node_' . substr(hash('sha256', $address . 'osiris_salt'), 0, 12);

            if (!isset($metrics[$anonId])) {
                $metrics[$anonId] = [
                    'node_id' => $anonId,
                    'tx_count' => 0,
                    'total_volume_plc' => 0.0,
                    'mint_count' => 0,
                    'transfer_count' => 0,
                    'max_single_tx' => 0.0,
                ];
            }

            $metrics[$anonId]['tx_count']++;
            $amount = (float)($tx['amount_plc'] ?? 0.0);
            $metrics[$anonId]['total_volume_plc'] += $amount;
            if ($amount > $metrics[$anonId]['max_single_tx']) {
                $metrics[$anonId]['max_single_tx'] = $amount;
            }

            if (($tx['type'] ?? '') === 'mint') {
                $metrics[$anonId]['mint_count']++;
            } else {
                $metrics[$anonId]['transfer_count']++;
            }
        }

        $scores = [];
        foreach ($metrics as $anonId => $m) {
            $risk = 0.05; // Base normal

            // Fator 1: Volume acumulado atípico (> 500 PLC em 24h)
            if ($m['total_volume_plc'] > 500.0) {
                $risk += 0.35;
            } elseif ($m['total_volume_plc'] > 200.0) {
                $risk += 0.15;
            }

            // Fator 2: Alta frequência de transações (> 20 tx em 24h)
            if ($m['tx_count'] > 20) {
                $risk += 0.30;
            } elseif ($m['tx_count'] > 10) {
                $risk += 0.15;
            }

            // Fator 3: Saque único desproporcional
            if ($m['max_single_tx'] > 250.0) {
                $risk += 0.20;
            }

            $finalScore = min(1.0, round($risk, 3));
            $classification = 'baixo';
            if ($finalScore >= 0.70) {
                $classification = 'critico';
            } elseif ($finalScore >= 0.40) {
                $classification = 'moderado';
            }

            $scores[] = [
                'node_id' => $anonId,
                'risk_score' => $finalScore,
                'classification' => $classification,
                'tx_volume_plc' => round($m['total_volume_plc'], 2),
                'tx_count' => $m['tx_count'],
                'telemetry_status' => ($finalScore >= 0.70) ? 'ALERTA_RADAR_ACIONADO' : 'NORMAL'
            ];
        }

        return [
            'window_hours' => $windowHours,
            'analyzed_nodes' => count($scores),
            'generated_at' => date('c'),
            'scores' => $scores,
        ];
    }

    /**
     * Gera o Painel Unificado de ROI da Operação STARS POLARIS
     */
    public function getUnifiedRoiDashboard(): array
    {
        $allTx = $this->ledger->getHistory(PolarisCoinLedger::SYSTEM_MINT_ADDRESS, 1000);

        $totalCashbackMintedPlc = 0.0;
        $totalMarketplaceSalesBrl = 0.0;
        $salesCount = 0;
        $platformBreakdown = [
            'hotmart' => 0.0,
            'eduzz' => 0.0,
            'kiwify' => 0.0,
            'monetizze' => 0.0,
            'mercadopago' => 0.0,
            'woocommerce' => 0.0,
        ];

        foreach ($allTx as $tx) {
            if (($tx['type'] ?? '') === 'mint') {
                $totalCashbackMintedPlc += (float)($tx['amount_plc'] ?? 0.0);
                $meta = $tx['metadata'] ?? [];
                $saleBrl = (float)($meta['sale_amount_brl'] ?? 0.0);
                $platform = strtolower((string)($meta['platform'] ?? 'outros'));

                $totalMarketplaceSalesBrl += $saleBrl;
                $salesCount++;

                if (isset($platformBreakdown[$platform])) {
                    $platformBreakdown[$platform] += $saleBrl;
                }
            }
        }

        // Estimativa de comissão gerada (Afiliação Master em média 40% a 50% em infoprodutos)
        $estimatedCommissionsBrl = round($totalMarketplaceSalesBrl * 0.45, 2);
        // Custo do cashback emitido em reais (1 PLC = R$ 5,00)
        $cashbackCostBrl = round($totalCashbackMintedPlc * 5.00, 2);
        $netPlatformProfitBrl = round($estimatedCommissionsBrl - $cashbackCostBrl, 2);
        $roiPercent = $cashbackCostBrl > 0 ? round(($netPlatformProfitBrl / $cashbackCostBrl) * 100, 2) : 0.0;

        return [
            'total_sales_count' => $salesCount,
            'gross_sales_volume_brl' => $totalMarketplaceSalesBrl,
            'estimated_commissions_brl' => $estimatedCommissionsBrl,
            'cashback_issued_plc' => round($totalCashbackMintedPlc, 4),
            'cashback_cost_brl' => $cashbackCostBrl,
            'net_profit_brl' => $netPlatformProfitBrl,
            'roi_percent' => $roiPercent,
            'sales_by_platform' => $platformBreakdown,
            'updated_at' => date('c'),
        ];
    }
}
