<?php
declare(strict_types=1);

namespace Polaris\Bank;

/**
 * Provedor "vazio": enquanto não há PSP, o saque fica registrado como 'requested'
 * (saldo reservado) e NADA é enviado nem declarado como enviado.
 */
final class NullPayoutGateway implements PayoutGatewayInterface
{
    public function isConfigured(): bool
    {
        return false;
    }

    public function send(array $withdrawal): array
    {
        return ['status' => 'indeterminate', 'message' => 'Nenhum provedor de pagamento configurado.'];
    }
}
