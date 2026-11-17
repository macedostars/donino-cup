<?php
declare(strict_types=1);

namespace Polaris\Mart;

/**
 * Motor de Afiliação Master do Polaris Mart
 * 
 * Intercepta produtos e infoprodutos dos marketplaces parceiros e injeta
 * as credenciais e links de Afiliação Master, preservando o tracking
 * do usuário final para atribuição de cashback.
 */
class AffiliateMasterService
{
    private string $storageFile;
    private array $defaultAffiliateCodes;

    public function __construct()
    {
        $this->storageFile = defined('POLARIS_SECRETS_DIR') 
            ? POLARIS_SECRETS_DIR . '/affiliate-master.json' 
            : __DIR__ . '/../../polaris-secrets/affiliate-master.json';

        $this->defaultAffiliateCodes = [
            'hotmart' => defined('HOTMART_MASTER_AFFILIATE_ID') ? HOTMART_MASTER_AFFILIATE_ID : 'STARS_MASTER_HOT',
            'eduzz' => defined('EDUZZ_MASTER_AFFILIATE_ID') ? EDUZZ_MASTER_AFFILIATE_ID : 'STARS_MASTER_EDZ',
            'kiwify' => defined('KIWIFY_MASTER_AFFILIATE_ID') ? KIWIFY_MASTER_AFFILIATE_ID : 'STARS_MASTER_KIW',
            'monetizze' => defined('MONETIZZE_MASTER_AFFILIATE_ID') ? MONETIZZE_MASTER_AFFILIATE_ID : 'STARS_MASTER_MNZ',
            'woocommerce' => defined('WOO_MASTER_AFFILIATE_CODE') ? WOO_MASTER_AFFILIATE_CODE : 'STARS_MASTER_WOO',
        ];
    }

    /**
     * Retorna o código master configurado para a plataforma
     */
    public function getMasterCode(string $platform): string
    {
        $platform = strtolower($platform);
        $saved = $this->loadConfig();
        return $saved[$platform] ?? $this->defaultAffiliateCodes[$platform] ?? 'STARS_MASTER';
    }

    /**
     * Injeta o link/parâmetro de afiliação master no checkout ou produto
     * 
     * @param string $platform Plataforma (hotmart, eduzz, kiwify, monetizze, woocommerce)
     * @param string $originalUrl URL direta do produto ou checkout
     * @param string|null $userSlug Identificador do usuário que está comprando/compartilhando (para cashback)
     * @return string URL com afiliação master e tag de tracking injetadas
     */
    public function injectAffiliateLink(string $platform, string $originalUrl, ?string $userSlug = null): string
    {
        $originalUrl = trim($originalUrl);
        $parsed = parse_url($originalUrl);
        $scheme = strtolower((string) ($parsed['scheme'] ?? ''));
        $host = (string) ($parsed['host'] ?? '');
        if ($scheme !== 'https' || $host === '' || !filter_var($originalUrl, FILTER_VALIDATE_URL)) {
            return '';
        }

        $platform = strtolower($platform);
        $masterCode = $this->getMasterCode($platform);
        $srcTag = $userSlug ? 'usr_' . rawurlencode($userSlug) : 'polaris_organic';

        $query = [];
        if (!empty($parsed['query'])) {
            parse_str($parsed['query'], $query);
        }

        switch ($platform) {
            case 'hotmart':
                if (str_contains($originalUrl, 'go.hotmart.com')) {
                    $query['src'] = $srcTag;
                    $query['sck'] = $srcTag;
                } else {
                    $query['ref'] = $masterCode;
                    $query['src'] = $srcTag;
                }
                break;

            case 'eduzz':
                $query['a'] = $masterCode;
                $query['utm_source'] = $srcTag;
                break;

            case 'kiwify':
                $query['afiliado'] = $masterCode;
                $query['src'] = $srcTag;
                break;

            case 'monetizze':
                $query['aff'] = $masterCode;
                $query['src'] = $srcTag;
                break;

            case 'woocommerce':
            default:
                $query['ref'] = $masterCode;
                $query['tracking'] = $srcTag;
                break;
        }

        $port = !empty($parsed['port']) ? ':' . (int) $parsed['port'] : '';
        $path = $parsed['path'] ?? '';
        $newQuery = http_build_query($query);

        return "https://{$host}{$port}{$path}" . ($newQuery !== '' ? '?' . $newQuery : '');
    }

    private function loadConfig(): array
    {
        if (function_exists('polaris_json_ler')) {
            return polaris_json_ler($this->storageFile);
        }
        if (file_exists($this->storageFile)) {
            $content = @file_get_contents($this->storageFile);
            return $content ? (json_decode($content, true) ?: []) : [];
        }
        return [];
    }
}
