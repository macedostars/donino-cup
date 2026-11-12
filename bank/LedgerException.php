<?php
declare(strict_types=1);

namespace Polaris\Bank;

/**
 * Erro de regra de negócio do ledger (mensagem pode ser mostrada ao cliente).
 * Qualquer outra exceção (PDO etc.) é falha técnica: logar e responder 503 genérico.
 */
final class LedgerException extends \RuntimeException
{
    public const INSUFFICIENT_FUNDS = 'saldo_insuficiente';
    public const LIMIT              = 'limite_excedido';
    public const INVALID            = 'dados_invalidos';
    public const STATE              = 'estado_invalido';

    private string $reason;

    public function __construct(string $reason, string $message)
    {
        parent::__construct($message);
        $this->reason = $reason;
    }

    public function reason(): string
    {
        return $this->reason;
    }
}
