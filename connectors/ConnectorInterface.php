<?php
declare(strict_types=1);

namespace Polaris\Connectors;

/**
 * Interface padronizada para todos os conectores do ecossistema Polaris
 */
interface ConnectorInterface
{
    /**
     * Identificador único do conector (ex.: 'hotmart', 'kiwify', 'mercadopago')
     */
    public function getName(): string;

    /**
     * Verifica se as credenciais e configurações mínimas estão presentes
     */
    public function isConfigured(): bool;

    /**
     * Executa teste de conectividade ou validação de chave
     */
    public function testConnection(): array;

    /**
     * Processa webhook ou notificação recebida da plataforma externa
     */
    public function handleWebhook(array $payload, array $headers = []): array;
}
