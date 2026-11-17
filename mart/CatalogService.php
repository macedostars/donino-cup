<?php
declare(strict_types=1);

namespace Polaris\Mart;

use Polaris\Connectors\ConnectorRegistry;
use Polaris\Connectors\WooCommerceConnector;

/**
 * Catálogo Unificado do Polaris Mart
 * 
 * Agrega infoprodutos (cursos, e-books, mentorias) e produtos de e-commerce (WooCommerce),
 * formatando a vitrine com links master de afiliação e suporte a injeção contextual.
 */
class CatalogService
{
    private AffiliateMasterService $affiliateService;
    private ConnectorRegistry $registry;
    private string $catalogFile;

    public function __construct(?AffiliateMasterService $affiliateService = null, ?ConnectorRegistry $registry = null)
    {
        $this->affiliateService = $affiliateService ?? new AffiliateMasterService();
        $this->registry = $registry ?? new ConnectorRegistry();
        $this->catalogFile = defined('POLARIS_SECRETS_DIR') 
            ? POLARIS_SECRETS_DIR . '/mart-catalog.json' 
            : __DIR__ . '/../../polaris-secrets/mart-catalog.json';
    }

    /**
     * Retorna a vitrine de produtos e infoprodutos com links de afiliado master injetados
     */
    public function getShowcase(?string $userSlug = null, ?string $category = null): array
    {
        $products = $this->loadStaticCatalog();

        // Se o WooCommerce estiver configurado, mescla produtos da loja
        $woo = $this->registry->get('woocommerce');
        if ($woo instanceof WooCommerceConnector && $woo->isConfigured()) {
            $wooRes = $woo->getProducts();
            if (!empty($wooRes['ok']) && is_array($wooRes['dados'])) {
                foreach ($wooRes['dados'] as $wp) {
                    $products[] = [
                        'id' => 'woo_' . ($wp['id'] ?? uniqid()),
                        'platform' => 'woocommerce',
                        'title' => $wp['nome'] ?? 'Produto',
                        'description' => 'Disponível na loja oficial',
                        'price' => (float)($wp['preco'] ?? 0.0),
                        'image_url' => $wp['imagem'] ?? '',
                        'raw_url' => $wp['link'] ?? '',
                        'category' => 'ecommerce',
                        'tags' => ['loja', 'fisico', 'moda', 'utilidades'],
                    ];
                }
            }
        }

        // Filtra por categoria se solicitada
        if ($category !== null && $category !== '') {
            $products = array_filter($products, fn($p) => strcasecmp($p['category'] ?? '', $category) === 0);
        }

        // Injeta afiliação master em todos os links
        return array_values(array_map(function (array $prod) use ($userSlug) {
            $platform = $prod['platform'] ?? 'polaris';
            $rawUrl = $prod['raw_url'] ?? '';
            $prod['checkout_url'] = $rawUrl !== '' 
                ? $this->affiliateService->injectAffiliateLink($platform, $rawUrl, $userSlug)
                : '';
            return $prod;
        }, $products));
    }

    private function loadStaticCatalog(): array
    {
        if (function_exists('polaris_json_ler') && file_exists($this->catalogFile)) {
            $data = polaris_json_ler($this->catalogFile);
            if (is_array($data)) {
                return $data;
            }
        }
        return [];
    }
}
