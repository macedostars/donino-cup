<?php
declare(strict_types=1);

namespace Polaris\Bank;

/**
 * Contrato do provedor que realmente paga o Pix de saque (PSP / BaaS licenciado).
 * A chamada acontece FORA de qualquer transação do banco de dados.
 */
interface PayoutGatewayInterface
{
    /** false enquanto não houver provedor contratado e configurado. */
    public function isConfigured(): bool;

    /**
     * @param array $withdrawal linha de polaris_withdrawals (id, amount_cents, pix_key, pix_key_type, ...)
     * @return array{status:string, psp_ref?:string, message?:string}
     *   status:
     *     'paid'          pago e confirmado
     *     'accepted'      aceito pelo provedor; a confirmação final vem por webhook
     *     'failed'        recusa DEFINITIVA (só então o saque pode ser estornado)
     *     'indeterminate' timeout/erro de rede: não sabemos se pagou. NUNCA estornar às cegas
     */
    public function send(array $withdrawal): array;
}
