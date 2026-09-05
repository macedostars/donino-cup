<?php
declare(strict_types=1);

interface ConnectorInterface
{
    /**
     * Executa uma ação. Em mode='test', DEVE simular e nunca produzir efeito
     * externo real (nunca chamar a API de produção). Em mode='live', executa
     * de verdade contra a API real do provedor — exige credenciais em env var
     * específica do conector (nunca hardcoded, nunca compartilhada).
     *
     * Lança exceção (nunca retorna sucesso falso) se credencial de live faltar.
     */
    public function execute(string $action, array $params, string $mode): array;
}
