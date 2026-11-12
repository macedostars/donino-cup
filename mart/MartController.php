<?php
declare(strict_types=1);

namespace Polaris\Mart;

use Polaris\Auth\AuthService;

/**
 * Controller de Endpoints do Polaris Mart
 */
class MartController
{
    private CatalogService $catalogService;
    private ContextualInjectorService $injectorService;
    private AuthService $authService;

    public function __construct(
        ?CatalogService $catalogService = null,
        ?ContextualInjectorService $injectorService = null,
        ?AuthService $authService = null
    ) {
        $this->catalogService = $catalogService ?? new CatalogService();
        $this->injectorService = $injectorService ?? new ContextualInjectorService();
        $this->authService = $authService ?? new AuthService();
    }

    public function handle(string $action, array $params = []): void
    {
        $user = $this->authService->resolveCurrentUser();
        $userSlug = $user['slug'] ?? null;

        switch ($action) {
            case 'vitrine':
            case 'showcase':
                $category = $params['categoria'] ?? $params['category'] ?? null;
                $products = $this->catalogService->getShowcase($userSlug, $category);
                polaris_json_response(['ok' => true, 'produtos' => $products]);
                break;

            case 'play_banners':
                $cat = $params['video_categoria'] ?? 'geral';
                $banners = $this->injectorService->getPlayOverlayBanners($cat, $userSlug);
                polaris_json_response(['ok' => true, 'banners' => $banners]);
                break;

            case 'radar_clima':
                $climate = $params['clima'] ?? [
                    'temperature' => (float)($params['temperatura'] ?? 22.0),
                    'weathercode' => (int)($params['codigo_clima'] ?? 0)
                ];
                $recs = $this->injectorService->getRadarClimateRecommendations($climate, $userSlug);
                polaris_json_response(['ok' => true, 'recomendacoes' => $recs]);
                break;

            case 'calls_sugestoes':
                $topic = $params['topico'] ?? '';
                $sugestoes = $this->injectorService->getCallsAiSuggestions($topic, $userSlug);
                polaris_json_response(['ok' => true, 'sugestoes' => $sugestoes]);
                break;

            default:
                polaris_json_response(['ok' => false, 'error' => 'Ação do Mart não reconhecida.'], 404);
        }
    }
}
