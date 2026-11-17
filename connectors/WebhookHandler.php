<?php
declare(strict_types=1);

namespace Polaris\Connectors;

use Polaris\Bank\RewardEngine;
use Polaris\Security\AuditLogger;

/**
 * Webhook Handler Central
 * 
 * Recebe postbacks e notificações de plataformas externas, roteia para o respectivo conector,
 * e aciona automaticamente o POLARIS BANK RewardEngine quando uma venda for confirmada.
 */
class WebhookHandler
{
    private ConnectorRegistry $registry;
    private AuditLogger $logger;
    private ?RewardEngine $rewardEngine;

    public function __construct(?ConnectorRegistry $registry = null, ?RewardEngine $rewardEngine = null, ?AuditLogger $logger = null)
    {
        $this->registry = $registry ?? new ConnectorRegistry();
        $this->logger = $logger ?? new AuditLogger();
        $this->rewardEngine = $rewardEngine; // Injetado ou resolvido sob demanda
    }

    public function setRewardEngine(RewardEngine $rewardEngine): void
    {
        $this->rewardEngine = $rewardEngine;
    }

    public function handle(string $source, array $payload, array $headers = []): array
    {
        $connector = $this->registry->get($source);
        if (!$connector) {
            $this->logger->log('webhook-handler', 'conector_nao_encontrado', "Origem: {$source}", 'warning');
            return ['ok' => false, 'error' => "Conector não suportado: {$source}"];
        }

        $result = $connector->handleWebhook($payload, $headers);

        if (empty($result['ok']) || empty($result['verified'])) {
            $this->logger->log(
                'webhook-handler',
                'webhook_assinatura_rejeitada',
                "Origem: {$source}, Motivo: " . (string)($result['erro'] ?? 'nao_verificado'),
                'warning'
            );
            $result['ok'] = false;
            $result['is_approved'] = false;
            $result['verified'] = false;
            return $result;
        }

        // Se a venda for confirmada/aprovada, dispara o RewardEngine do Polaris Bank
        if (!empty($result['is_approved']) && !empty($result['amount_brl']) && !empty($result['transaction_id'])) {
            $this->logger->log(
                $result['custom_user_ref'] ?: 'anonimo',
                'venda_aprovada_webhook',
                "Origem: {$source}, Tx: {$result['transaction_id']}, Valor: R$ " . number_format((float)$result['amount_brl'], 2, ',', '.')
            );

            // Aciona cunhagem de cashback de Polaris Coin
            if ($this->rewardEngine !== null) {
                $rewardResult = $this->rewardEngine->processSaleReward($result);
                $result['reward_processed'] = $rewardResult;
            }
        }

        return $result;
    }
}
