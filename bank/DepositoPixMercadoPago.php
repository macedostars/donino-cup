<?php
declare(strict_types=1);

namespace Polaris\Bank;

/**
 * Depósito Pix no Polaris Bank pela cobrança do Mercado Pago (19/11/2026).
 *
 * Antes, o depósito gerava um QR estático para uma chave fixa: o cliente pagava e nada dizia de quem
 * era o dinheiro. Agora cada depósito é uma cobrança Pix do Mercado Pago com uma referência que leva
 * o dono ("pbank:<slug>:<aleatório>"), e o saldo só sobe quando o PAGAMENTO, consultado na API do
 * Mercado Pago, está aprovado. O crédito é idempotente pelo id do pagamento: webhook repetido e
 * conciliação rodando junto não creditam duas vezes.
 */
final class DepositoPixMercadoPago
{
    public const PREFIXO = 'pbank:';

    public static function referencia(string $slug): string
    {
        return self::PREFIXO . $slug . ':' . bin2hex(random_bytes(5));
    }

    /** O dono do depósito, ou null quando a referência não é de depósito do Bank. */
    public static function dono(string $ref): ?string
    {
        if (strncmp($ref, self::PREFIXO, strlen(self::PREFIXO)) !== 0) {
            return null;
        }
        $partes = explode(':', substr($ref, strlen(self::PREFIXO)));
        $slug = count($partes) === 2 ? trim($partes[0]) : '';
        return preg_match('/^[A-Za-z0-9._@-]{1,120}$/', $slug) === 1 ? $slug : null;
    }

    /**
     * Credita um pagamento JÁ CONSULTADO na API do Mercado Pago (nunca o corpo de uma notificação).
     * @return array{acao:string, motivo?:string, balance_cents?:int}
     *   acao: 'creditado' | 'duplicado' | 'ignorado' (não é depósito do Bank / não aprovado) | 'revisao'
     */
    public static function creditar(LedgerService $ledger, array $pagamento, ?float $tetoReais = null): array
    {
        $ref = (string) ($pagamento['external_reference'] ?? '');
        $slug = self::dono($ref);
        if ($slug === null) {
            return ['acao' => 'ignorado', 'motivo' => 'não é depósito do Bank'];
        }
        if ((string) ($pagamento['status'] ?? '') !== 'approved') {
            return ['acao' => 'ignorado', 'motivo' => 'pagamento ainda não aprovado'];
        }
        $id = (string) ($pagamento['id'] ?? '');
        $moeda = (string) ($pagamento['currency_id'] ?? 'BRL');
        $valor = (float) ($pagamento['transaction_amount'] ?? 0);
        if ($id === '' || $valor <= 0 || $moeda !== 'BRL') {
            return ['acao' => 'revisao', 'motivo' => 'pagamento sem id, sem valor ou fora de reais'];
        }
        if ($tetoReais !== null && $tetoReais > 0 && $valor > $tetoReais) {
            return ['acao' => 'revisao', 'motivo' => 'valor acima do teto automático (R$ ' . number_format($tetoReais, 2, ',', '.') . ')'];
        }
        $cents = LedgerService::toCents(number_format($valor, 2, '.', ''));
        $r = $ledger->creditDeposit($slug, $cents, 'mercadopago', $id, ['referencia' => $ref]);
        return ['acao' => !empty($r['duplicate']) ? 'duplicado' : 'creditado', 'balance_cents' => (int) ($r['balance_cents'] ?? 0)];
    }
}
