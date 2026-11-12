<?php
declare(strict_types=1);

namespace Polaris\Connectors;

/**
 * Registro Central de Conectores
 * 
 * Orquestra e disponibiliza todas as instâncias de conectores do sistema Polaris.
 */
class ConnectorRegistry
{
    /** @var array<string, ConnectorInterface> */
    private array $connectors = [];

    public function __construct()
    {
        $this->register(new HotmartConnector());
        $this->register(new EduzzConnector());
        $this->register(new KiwifyConnector());
        $this->register(new MonetizzeConnector());
        $this->register(new MercadoPagoConnector());
        $this->register(new WooCommerceConnector());
        $this->register(new MetaSocialConnector());
        $this->register(new OpenWaConnector());
    }

    public function register(ConnectorInterface $connector): void
    {
        $this->connectors[$connector->getName()] = $connector;
    }

    public function get(string $name): ?ConnectorInterface
    {
        return $this->connectors[$name] ?? null;
    }

    /**
     * Retorna o status de conexão de todos os conectores (para o painel administrativo)
     */
    public function getStatuses(): array
    {
        $statuses = [];
        foreach ($this->connectors as $name => $conn) {
            $statuses[$name] = $conn->isConfigured();
        }
        return $statuses;
    }

    /**
     * Retorna todos os conectores registrados
     * @return array<string, ConnectorInterface>
     */
    public function getAll(): array
    {
        return $this->connectors;
    }
}
