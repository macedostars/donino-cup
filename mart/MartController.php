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
        if (!$user) {
            polaris_json_response(['ok' => false, 'error' => 'Autenticação necessária para acessar o Polaris Mart.'], 401);
        }
        if (!empty($user['crianca'])) {
            polaris_json_response(['ok' => false, 'error' => 'Contas para menores de 18 anos não possuem acesso ao Polaris Mart.'], 403);
        }
        $userSlug = $user['slug'];
        $userPlan = (string) ($user['plano'] ?? 'free');

        $clubFile = __DIR__ . '/../api/club/beneficios.php';
        if (!function_exists('polaris_club_beneficios_de') && file_exists($clubFile)) {
            require_once $clubFile;
        }
        $clubBeneficios = function_exists('polaris_club_beneficios_de')
            ? polaris_club_beneficios_de($userPlan)
            : ['plano' => $userPlan, 'frete_gratis_acima_usd' => null, 'cashback_multiplicador' => 1.0, 'rotulo' => '', 'origem' => 'padrao'];

        switch ($action) {
            case 'vitrine':
            case 'showcase':
                $category = $params['categoria'] ?? $params['category'] ?? null;
                $products = $this->catalogService->getShowcase($userSlug, $category);
                polaris_json_response(['ok' => true, 'produtos' => $products, 'club' => $clubBeneficios]);
                break;

            case 'play_banners':
                $cat = $params['video_categoria'] ?? 'geral';
                $banners = $this->injectorService->getPlayOverlayBanners($cat, $userSlug);
                polaris_json_response(['ok' => true, 'banners' => $banners, 'club' => $clubBeneficios]);
                break;

            case 'radar_clima':
                $climate = $params['clima'] ?? [
                    'temperature' => (float)($params['temperatura'] ?? 22.0),
                    'weathercode' => (int)($params['codigo_clima'] ?? 0)
                ];
                $recs = $this->injectorService->getRadarClimateRecommendations($climate, $userSlug);
                polaris_json_response(['ok' => true, 'recomendacoes' => $recs, 'club' => $clubBeneficios]);
                break;

            case 'calls_sugestoes':
                $topic = $params['topico'] ?? '';
                $sugestoes = $this->injectorService->getCallsAiSuggestions($topic, $userSlug);
                polaris_json_response(['ok' => true, 'sugestoes' => $sugestoes, 'club' => $clubBeneficios]);
                break;

            default:
                polaris_json_response(['ok' => false, 'error' => 'Ação do Mart não reconhecida.'], 404);
        }
    }
}
