<?php
declare(strict_types=1);

namespace Polaris\Bank;

/**
 * O caminho de um saque Pix, num lugar só: o pedido no app, a notificação do provedor e a conciliação
 * chamam estas mesmas funções (19/11/2026).
 *
 *   requested  --(despachar)-->  processing  --(provedor confirma)-->  paid
 *                                     \------(provedor recusa)------->  failed (valor volta ao cliente)
 *
 * O que decide 'paid' ou 'failed' é sempre a resposta do PROVEDOR a uma pergunta nossa, nunca o
 * conteúdo de uma notificação recebida (a do Mercado Pago chega sem assinatura).
 */
final class SaquesPix
{
    /** Envia ao provedor. Sem provedor configurado não faz nada (o saque fica 'requested', valor reservado). */
    public static function despachar(LedgerService $ledger, PayoutGatewayInterface $gw, int $id, string $status): string
    {
        if (!$gw->isConfigured()) {
            return $status;
        }
        try {
            if (!$ledger->claimWithdrawal($id)) {
                return 'processing'; // outro processo já pegou
            }
            $w = $ledger->getWithdrawal($id);
            try {
                $res = $gw->send($w ?? []);
            } catch (\Throwable $e) {
                $res = ['status' => 'indeterminate'];
            }
            return self::aplicarEnvio($ledger, $id, $res);
        } catch (\Throwable $e) {
            error_log('[polaris-bank] falha ao despachar saque ' . $id . ': ' . $e->getMessage());
            return 'processing';
        }
    }

    /**
     * Leva um saque em aberto o mais perto possível do fim:
     *  - 'requested' (pedido quando o provedor estava desligado): despacha;
     *  - 'processing' sem referência (timeout no envio): reenvia como RETENTATIVA, com a mesma chave
     *    de idempotência — o provedor devolve o mesmo pagamento, nunca cria outro, e nada é estornado;
     *  - 'processing' com referência: pergunta ao provedor e aplica a resposta.
     * Devolve o status em que o saque ficou.
     */
    public static function conciliar(LedgerService $ledger, PayoutGatewayInterface $gw, int $id): string
    {
        $w = $ledger->getWithdrawal($id);
        if ($w === null) {
            return 'inexistente';
        }
        $status = (string) $w['status'];
        if ($status === 'requested') {
            return self::despachar($ledger, $gw, $id, $status);
        }
        if ($status !== 'processing' || !$gw->isConfigured()) {
            return $status;
        }
        $ref = trim((string) ($w['psp_ref'] ?? ''));
        try {
            if ($ref === '') {
                $res = $gw->send($w + ['_retentativa' => true]);
                if (($res['status'] ?? '') === 'failed') {
                    $res['status'] = 'indeterminate'; // retentativa nunca estorna
                }
                return self::aplicarEnvio($ledger, $id, $res);
            }
            if (!method_exists($gw, 'consultar')) {
                return 'processing';
            }
            $c = $gw->consultar($ref);
            switch ((string) ($c['status'] ?? '')) {
                case 'paid':
                    $ledger->markWithdrawalPaid($id, $ref);
                    return 'paid';
                case 'failed':
                    $ledger->failWithdrawal($id, (string) ($c['message'] ?? 'Recusado pelo provedor'));
                    return 'failed';
                case 'review':
                    self::avisar('saque_pix_revisao', "Saque {$id} ({$ref}): " . (string) ($c['message'] ?? 'pede revisão'));
                    return 'processing';
                default:
                    return 'processing';
            }
        } catch (\Throwable $e) {
            error_log('[polaris-bank] falha ao conciliar saque ' . $id . ': ' . $e->getMessage());
            return 'processing';
        }
    }

    /** Concilia os saques em aberto, mais antigos primeiro. */
    public static function conciliarTodos(LedgerService $ledger, PayoutGatewayInterface $gw, int $limite = 50): array
    {
        $resumo = ['conferidos' => 0, 'paid' => 0, 'failed' => 0, 'processing' => 0, 'requested' => 0];
        foreach ($ledger->listOpenWithdrawals($limite) as $w) {
            $resumo['conferidos']++;
            $s = self::conciliar($ledger, $gw, (int) $w['id']);
            $resumo[$s] = ($resumo[$s] ?? 0) + 1;
        }
        return $resumo;
    }

    /** O id do saque a partir da referência que mandamos ao Mercado Pago ("pwd-<id>-<hash>"), ou 0. */
    public static function idDaReferencia(string $ref): int
    {
        return preg_match('/^pwd-(\d{1,18})-[0-9a-f]{12}$/', trim($ref), $m) === 1 ? (int) $m[1] : 0;
    }

    private static function aplicarEnvio(LedgerService $ledger, int $id, array $res): string
    {
        switch ((string) ($res['status'] ?? '')) {
            case 'paid':
                $ledger->markWithdrawalPaid($id, (string) ($res['psp_ref'] ?? ''));
                return 'paid';
            case 'failed':
                $ledger->failWithdrawal($id, (string) ($res['message'] ?? 'Recusado pelo provedor'));
                return 'failed';
            case 'accepted':
                if (!empty($res['psp_ref'])) {
                    $ledger->setWithdrawalPspRef($id, (string) $res['psp_ref']);
                }
                return 'processing';
            default: // 'indeterminate': pode ter pago, nunca estornar às cegas
                return 'processing';
        }
    }

    private static function avisar(string $evento, string $texto): void
    {
        if (function_exists('polaris_registrar_auditoria')) {
            polaris_registrar_auditoria('polaris-bank', $evento, $texto, 'sistema');
        }
        error_log('[polaris-bank] ' . $evento . ': ' . $texto);
    }
}
