<?php
declare(strict_types=1);

namespace Polaris\Mart;

/**
 * Motor de Injeção Contextual do Polaris Mart
 * 
 * Injeta produtos/infoprodutos contextuais com afiliação master no:
 * 1. POLARIS PLAY: Banners e overlays dinâmicos em vídeos
 * 2. POLARIS INTELLIGENCE / RADAR: Sugestões reativas a alertas climáticos/geográficos
 * 3. POLARIS CALLS / AI: Sugestões automatizadas para WhatsApp/Push após chamadas
 */
class ContextualInjectorService
{
    private CatalogService $catalogService;

    public function __construct(?CatalogService $catalogService = null)
    {
        $this->catalogService = $catalogService ?? new CatalogService();
    }

    /**
     * Retorna banners contextuais para sobreposição no reprodutor de vídeo POLARIS PLAY
     */
    public function getPlayOverlayBanners(string $videoCategory = 'geral', ?string $userSlug = null): array
    {
        $products = $this->catalogService->getShowcase($userSlug);
        $banners = [];

        foreach ($products as $prod) {
            $tags = $prod['tags'] ?? [];
            if ($videoCategory === 'geral' || in_array($videoCategory, $tags, true) || ($prod['category'] ?? '') === $videoCategory) {
                $banners[] = [
                    'product_id' => $prod['id'],
                    'title' => $prod['title'],
                    'subtitle' => 'Oferta Exclusiva Polaris Club',
                    'price' => 'R$ ' . number_format((float)$prod['price'], 2, ',', '.'),
                    'cta_text' => 'Garantir Acesso & Ganhar Cashback',
                    'banner_image' => $prod['image_url'],
                    'click_url' => $prod['checkout_url'],
                    'display_at_second' => 15, // surge aos 15 segundos do vídeo
                    'duration_seconds' => 12,
                ];
            }
        }

        return $banners;
    }

    /**
     * Gera recomendações contextuais para o POLARIS INTELLIGENCE / RADAR com base no clima
     * 
     * @param array $climateData Ex.: ['temperature' => 12.5, 'weathercode' => 61, 'windspeed' => 35]
     */
    public function getRadarClimateRecommendations(array $climateData, ?string $userSlug = null): array
    {
        $temperature = (float)($climateData['temperature'] ?? 24.0);
        $weatherCode = (int)($climateData['weathercode'] ?? 0);
        $isRainOrStorm = in_array($weatherCode, [51, 53, 55, 61, 63, 65, 80, 81, 82, 95, 96, 99], true);
        $isCold = ($temperature <= 14.0);
        $isHot = ($temperature >= 32.0);

        $products = $this->catalogService->getShowcase($userSlug);
        $recommendations = [];

        foreach ($products as $prod) {
            $tags = $prod['tags'] ?? [];
            $matched = false;
            $alertReason = '';

            if ($isRainOrStorm && (in_array('tempestade', $tags, true) || in_array('emergencia', $tags, true) || in_array('solar', $tags, true))) {
                $matched = true;
                $alertReason = 'Alerta Meteorológico: Risco de chuvas intensas ou instabilidade elétrica na sua região.';
            } elseif ($isCold && (in_array('frio', $tags, true) || in_array('inverno', $tags, true))) {
                $matched = true;
                $alertReason = 'Alerta de Baixas Temperaturas: Prevenção térmica e proteção familiar.';
            } elseif ($isHot && (in_array('calor', $tags, true) || in_array('verao', $tags, true))) {
                $matched = true;
                $alertReason = 'Alerta de Onda de Calor: Cuidados com desidratação e estresse térmico.';
            }

            if ($matched) {
                $recommendations[] = [
                    'alert_reason' => $alertReason,
                    'product_id' => $prod['id'],
                    'product_title' => $prod['title'],
                    'price' => $prod['price'],
                    'checkout_url' => $prod['checkout_url'],
                    'image_url' => $prod['image_url'],
                ];
            }
        }

        // Se nenhuma condição extrema ocorrer, devolve o infoproduto principal de IA & Tecnologia
        if (empty($recommendations) && !empty($products)) {
            $recommendations[] = [
                'alert_reason' => 'Clima favorável para estudos e evolução profissional no Polaris Ecosystem.',
                'product_id' => $products[0]['id'],
                'product_title' => $products[0]['title'],
                'price' => $products[0]['price'],
                'checkout_url' => $products[0]['checkout_url'],
                'image_url' => $products[0]['image_url'],
            ];
        }

        return $recommendations;
    }

    /**
     * Gera mensagens contextuais prontas para disparo via WhatsApp (OpenWA) ou Push
     */
    public function getCallsAiSuggestions(string $callTopic = '', ?string $userSlug = null): array
    {
        $products = $this->catalogService->getShowcase($userSlug);
        $suggestions = [];

        foreach ($products as $prod) {
            $suggestions[] = [
                'type' => 'whatsapp_followup',
                'product_name' => $prod['title'],
                'message_template' => "Olá! Identificamos que você tem interesse em {$prod['title']}. Acesse pelo link exclusivo com cashback em Polaris Coin: {$prod['checkout_url']}",
                'checkout_url' => $prod['checkout_url'],
            ];
        }

        return $suggestions;
    }
}
