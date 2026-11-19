<?php
/**
 * Conciliação dos saques Pix do Polaris Bank com o Mercado Pago (19/11/2026).
 *
 * Leva cada saque em aberto ao fim, perguntando ao Mercado Pago:
 *   - pedido quando o provedor estava desligado ('requested'): envia;
 *   - enviado sem resposta (timeout): reenvia com a MESMA chave de idempotência, sem nunca estornar;
 *   - aceito: consulta a transação e dá baixa (pago) ou estorna ao cliente (erro, rejeitado, devolvido).
 * O que vem numa notificação nunca decide nada: a decisão sai da consulta.
 *
 * Uso (cron, a cada 5 minutos):
 *   php ferramentas/conciliar-saques.php            mostra o resumo
 * Sai com código 1 quando não consegue falar com o banco de dados.
 */

if (PHP_SAPI !== 'cli') {
    header('HTTP/1.1 403 Forbidden');
    echo "Este script so roda por linha de comando. Ele movimenta dinheiro.\n";
    exit(1);
}

require_once __DIR__ . '/../estado.php';

$raiz = dirname(__DIR__);
foreach ([$raiz . '/../polaris-secrets/config.php', $raiz . '/../../polaris-secrets/config.php', $raiz . '/config.php'] as $tentativa) {
    if (is_file($tentativa)) { require_once $tentativa; break; }
}
foreach ([$raiz . '/conectores.php', $raiz . '/api/conectores.php'] as $conectaArq) {
    if (!function_exists('polaris_bank_ledger_mp') && is_file($conectaArq)) {
        if (!defined('POLARIS_CONECTORES_SO_FUNCOES')) {
            define('POLARIS_CONECTORES_SO_FUNCOES', true);
        }
        require_once $conectaArq;
        break;
    }
}

$ledger = function_exists('polaris_bank_ledger_mp') ? polaris_bank_ledger_mp() : null;
if ($ledger === null) {
    fwrite(STDERR, "Sem acesso ao banco de dados do Polaris Bank. Nada foi feito.\n");
    exit(1);
}
$gw = \Polaris\Bank\MercadoPagoPayoutGateway::fromConfig(
    function_exists('polaris_mp_notification_url') ? polaris_mp_notification_url(polaris_mp_host_publico()) . '?polaris_payout=1' : null
);
if ($gw === null || !$gw->isConfigured()) {
    echo "Mercado Pago sem configuração de saque (token, ou chave de assinatura em produção). Saques ficam reservados.\n";
    exit(0);
}

$resumo = \Polaris\Bank\SaquesPix::conciliarTodos($ledger, $gw, 200);
echo date('c') . ' saques conferidos: ' . $resumo['conferidos']
    . ' | pagos: ' . ($resumo['paid'] ?? 0)
    . ' | estornados: ' . ($resumo['failed'] ?? 0)
    . ' | em processamento: ' . ($resumo['processing'] ?? 0)
    . ' | aguardando envio: ' . ($resumo['requested'] ?? 0) . "\n";
