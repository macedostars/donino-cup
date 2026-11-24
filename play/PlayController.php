<?php
declare(strict_types=1);

namespace Polaris\Play;

use Polaris\Auth\AuthService;
use Polaris\Security\RbacService;
use Polaris\Play\Services\MovieSeederService;
use Polaris\Play\Services\IptvImporterService;

/**
 * Controller do Polaris Play (Cinema, VOD, IPTV e Transmissões HLS)
 */
class PlayController
{
    private CoreAuthClient $authClient;
    private ?StreamController $streamController;
    private HlsTranscoderService $transcoderService;
    private AuthService $authService;
    private RbacService $rbacService;
    private MovieSeederService $seederService;
    private IptvImporterService $iptvImporter;

    public function __construct(
        ?CoreAuthClient $authClient = null,
        ?StreamController $streamController = null,
        ?HlsTranscoderService $transcoderService = null,
        ?AuthService $authService = null,
        ?RbacService $rbacService = null,
        ?MovieSeederService $seederService = null,
        ?IptvImporterService $iptvImporter = null
    ) {
        $this->authClient = $authClient ?? new CoreAuthClient();
        $this->streamController = $streamController;
        $this->transcoderService = $transcoderService ?? new HlsTranscoderService();
        $this->authService = $authService ?? new AuthService();
        $this->rbacService = $rbacService ?? new RbacService();
        $this->seederService = $seederService ?? new MovieSeederService();
        $this->iptvImporter = $iptvImporter ?? new IptvImporterService();
    }

    private function streamController(): StreamController
    {
        if ($this->streamController === null) {
            $this->streamController = new StreamController();
        }
        return $this->streamController;
    }

    public function handle(string $action, array $params = [], ?string $tokenOverride = null, ?array $resolvedUser = null): void
    {
        switch ($action) {
            case 'play_verificar_acesso':
                $res = $this->authClient->verifyPlayAccess($tokenOverride, $resolvedUser);
                polaris_json_response($res, $res['status_code'] ?? 200);
                break;

            case 'play_catalogo':
            case 'listar_videos':
                $access = $this->authClient->verifyPlayAccess($tokenOverride, $resolvedUser);
                if (empty($access['ok'])) {
                    polaris_json_response($access, $access['status_code'] ?? 403);
                }
                $categoria = !empty($params['categoria']) ? (string)$params['categoria'] : null;
                $busca = !empty($params['busca']) ? (string)$params['busca'] : null;
                $catalogo = array_map(static function (array $item): array {
                    $espelhosPublicos = [];
                    $temRelay = false;
                    if (!empty($item['espelhos']) && is_array($item['espelhos'])) {
                        foreach ($item['espelhos'] as $esp) {
                            if (is_array($esp) && !empty($esp['nome'])) {
                                $nomeEsp = (string)$esp['nome'];
                                if (stripos($nomeEsp, 'relay') !== false) {
                                    $temRelay = true;
                                }
                                $espelhosPublicos[] = ['nome' => $nomeEsp];
                            }
                        }
                    }
                    if ($espelhosPublicos === []) {
                        $espelhosPublicos[] = ['nome' => 'Stream Principal'];
                    }
                    $manifestoRaw = trim((string)($item['manifesto_url'] ?? ''));
                    $ehHlsExterno = str_starts_with($manifestoRaw, 'http') && !preg_match('/\.(mp4|webm|ogg)(?:\?|$)/i', $manifestoRaw);
                    if ($ehHlsExterno && !$temRelay) {
                        $espelhosPublicos[] = ['nome' => 'Relay Polaris (Anti-CORS)'];
                    }
                    unset(
                        $item['manifesto_url'],
                        $item['espelhos_json'],
                        $item['id'],
                        $item['status'],
                        $item['created_at'],
                        $item['updated_at']
                    );
                    if (empty($item['link_afiliado_contextual'])) {
                        unset($item['afiliado_tag'], $item['afiliado_titulo'], $item['afiliado_cta'], $item['link_afiliado_contextual']);
                    }
                    if (($item['thumbnail'] ?? '') === '/icone-512.png' || ($item['thumbnail'] ?? '') === 'icone-512.png') {
                        $item['thumbnail'] = '';
                    }
                    $item['espelhos'] = $espelhosPublicos;
                    $item['tem_stream'] = true;
                    return $item;
                }, $this->seederService->getCatalog($categoria, $busca));
                polaris_json_response([
                    'ok' => true,
                    'total' => count($catalogo),
                    'catalogo' => $catalogo
                ], 200);
                break;

            case 'play_seeder':
            case 'seeder_executar':
                $usuarioSemeador = $resolvedUser ?? $this->authService->resolveCurrentUser($tokenOverride);
                if (!$usuarioSemeador) {
                    polaris_json_response(['ok' => false, 'error' => 'Sessão inválida ou expirada.'], 401);
                }
                if (empty($usuarioSemeador['master_admin']) || !empty($usuarioSemeador['crianca'])) {
                    polaris_json_response(['ok' => false, 'error' => 'Ação não disponível.'], 403);
                }
                $res = $this->seederService->seed();
                polaris_json_response($res, !empty($res['ok']) ? 200 : 500);
                break;

            case 'importar_iptv':
            case 'play_importar_m3u':
            case 'play_importar_lista':
                $access = $this->authClient->verifyPlayAccess($tokenOverride, $resolvedUser);
                if (empty($access['ok'])) {
                    polaris_json_response($access, $access['status_code'] ?? 403);
                }

                $usuarioImporta = $resolvedUser ?? $this->authService->resolveCurrentUser($tokenOverride);
                if (!$usuarioImporta || empty($usuarioImporta['admin']) || !empty($usuarioImporta['crianca'])) {
                    polaris_json_response(['ok' => false, 'error' => 'Só o admin importa listas.'], 403);
                }
                $url = trim((string)($params['url'] ?? $params['m3u_url'] ?? ''));
                $content = trim((string)($params['m3u_content'] ?? $params['conteudo'] ?? ''));
                $preset = trim((string)($params['preset'] ?? ''));
                $affLink = trim((string)($params['link_afiliado'] ?? ''));

                $replace = !empty($params['replace']);

                if ($url === '' && $preset === 'br') {
                    $url = 'https://iptv-org.github.io/iptv/countries/br.m3u';
                } elseif ($url === '' && $preset === 'global') {
                    $url = 'https://iptv-org.github.io/iptv/index.m3u';
                }

                if ($url !== '') {
                    $res = $this->iptvImporter->importFromUrl($url, $affLink);
                } elseif ($content !== '') {
                    $res = $this->iptvImporter->importFromContent($content, $affLink);
                } else {
                    polaris_json_response(['ok' => false, 'error' => 'Informe a URL da lista M3U/M3U8 ou o conteúdo em texto.'], 400);
                }

                if (!empty($res['ok']) && $replace && !empty($res['slugs_importados']) && is_array($res['slugs_importados'])) {
                    $res['stale_deactivated'] = $this->iptvImporter->deactivateStaleIptv($res['slugs_importados']);
                }
                unset($res['slugs_importados']);

                polaris_json_response($res, !empty($res['ok']) ? 200 : 400);
                break;

            case 'obter_stream':
            case 'get_stream_url':
                $access = $this->authClient->verifyPlayAccess($tokenOverride, $resolvedUser);
                if (empty($access['ok'])) {
                    polaris_json_response($access, $access['status_code'] ?? 403);
                }

                $videoId = trim((string)($params['video_id'] ?? $params['slug'] ?? 'starspolaris-abertura'));
                $videoInfo = $this->seederService->getVideoBySlug($videoId);

                if (!$videoInfo) {
                    polaris_json_response([
                        'ok'    => false,
                        'error' => "Vídeo '{$videoId}' não encontrado no catálogo.",
                    ], 404);
                    break;
                }

                $userSlug = trim((string)($access['slug'] ?? ''));
                if ($userSlug === '') {
                    polaris_json_response(['ok' => false, 'error' => 'Sessão sem identificador válido.'], 401);
                }

                $manifesto = trim((string)($videoInfo['manifesto_url'] ?? ''));
                $espelhoSolicitado = trim((string)($params['espelho'] ?? $params['espelho_nome'] ?? ''));
                $mirrorIndex = -1;
                $preferRelay = stripos($espelhoSolicitado, 'relay') !== false;
                if ($espelhoSolicitado !== '' && !$preferRelay && !empty($videoInfo['espelhos']) && is_array($videoInfo['espelhos'])) {
                    foreach ($videoInfo['espelhos'] as $idxEsp => $esp) {
                        if (is_array($esp) && (string)($esp['nome'] ?? '') === $espelhoSolicitado && !empty($esp['url'])) {
                            $manifesto = trim((string)$esp['url']);
                            $mirrorIndex = (int)$idxEsp;
                            break;
                        }
                    }
                }

                if ($manifesto === '') {
                    polaris_json_response(['ok' => false, 'error' => 'Este título não possui stream configurado.'], 404);
                }

                $relayUrl = null;
                $relayFullUrl = null;
                if (str_starts_with($manifesto, 'http://') || str_starts_with($manifesto, 'https://')) {
                    $ehHttpDev = str_starts_with($manifesto, 'http://') && function_exists('polaris_ambiente_dev') && polaris_ambiente_dev();
                    if (str_starts_with($manifesto, 'http://') && !$ehHttpDev) {
                        polaris_json_response(['ok' => false, 'error' => 'Stream externo requer HTTPS para reprodução segura.'], 400);
                    }
                    $streamUrl = $manifesto;
                    $protocol  = (str_ends_with($manifesto, '.mp4') || str_contains($manifesto, '.mp4?')) ? 'MP4' : 'HLS';
                    if ($protocol === 'HLS') {
                        try {
                            $sc = $this->streamController();
                            $relayUrl = $sc->generateSignedRemoteStreamUrl($videoId, $userSlug, $mirrorIndex, false);
                            $relayFullUrl = $sc->generateSignedRemoteStreamUrl($videoId, $userSlug, $mirrorIndex, true);
                        } catch (\Throwable $eSig) {
                            $relayUrl = null;
                            $relayFullUrl = null;
                        }
                        $hostLower = strtolower((string)(parse_url($manifesto, PHP_URL_HOST) ?? ''));
                        $hostRequerRelay = ($hostLower === 'jmp2.uk' || $hostLower === 'pluto.tv' || str_ends_with($hostLower, '.pluto.tv') || str_ends_with($hostLower, '.plutotv.net'));
                        if ($preferRelay && $relayFullUrl) {
                            $streamUrl = $relayFullUrl;
                        } elseif ($hostRequerRelay && $relayUrl) {
                            $streamUrl = $relayUrl;
                        }
                    }
                } elseif (preg_match('/\.mp4(?:\?|$)/i', $manifesto)) {
                    // Arquivo MP4 local verificado no servidor (compatível com raiz e /3.0/)
                    $streamUrl = ltrim($manifesto, '/');
                    $protocol  = 'MP4';
                } else {
                    // Arquivo local (.m3u8 / slug no container): assina via StreamController
                    $slugCandidate = preg_replace('#^.*/videos/hls/([^/]+)/[^/]+\.m3u8$#i', '$1', $manifesto);
                    $slugForSigning = preg_replace('/\.m3u8$/i', '', basename((string)$slugCandidate)) ?: $videoId;
                    try {
                        $streamUrl = $this->streamController()->generateSignedStreamUrl($slugForSigning, $userSlug);
                    } catch (\Throwable $eSig) {
                        polaris_json_response(['ok' => false, 'error' => 'Serviço de assinatura HLS indisponível.'], 500);
                    }
                    $protocol = 'HLS';
                }

                $myAffiliateLink = 'https://starspolaris.com?aff=' . rawurlencode($userSlug);

                polaris_json_response([
                    'ok'          => true,
                    'video_id'    => $videoId,
                    'titulo'      => $videoInfo['titulo'] ?? $videoId,
                    'categoria'   => $videoInfo['categoria'] ?? 'Filmes',
                    'thumbnail'   => $videoInfo['thumbnail'] ?? '',
                    'stream_url'  => $streamUrl,
                    'relay_url'   => ($relayFullUrl && $streamUrl !== $relayFullUrl) ? $relayFullUrl : null,
                    'protocol'    => $protocol,
                    'ttl_seconds' => 7200,
                    'afiliado'    => [
                        'tag'           => $videoInfo['afiliado_tag']   ?? '⚡ Patrocínio Master • Cashback PLC',
                        'titulo'        => $videoInfo['afiliado_titulo'] ?? 'Acesso Exclusivo Polaris VIP',
                        'link'          => !empty($videoInfo['link_afiliado_contextual']) ? $videoInfo['link_afiliado_contextual'] : $myAffiliateLink,
                        'cta'           => $videoInfo['afiliado_cta']   ?? 'Garantir Acesso ↗',
                        'banner_imagem' => $videoInfo['thumbnail']      ?? 'icone-192.png',
                    ],
                ], 200);
                break;

            case 'status_transcode':
                $access = $this->authClient->verifyPlayAccess($tokenOverride, $resolvedUser);
                if (empty($access['ok'])) {
                    polaris_json_response($access, $access['status_code'] ?? 403);
                }
                $videoId = trim((string)($params['video_id'] ?? ''));
                if ($videoId === '') {
                    polaris_json_response(['ok' => false, 'erro' => 'video_id obrigatório.'], 400);
                }
                $status = $this->transcoderService->getStatus($videoId);
                polaris_json_response(['ok' => ($status['status'] ?? '') !== 'invalid', 'data' => $status]);
                break;

            default:
                polaris_json_response(['ok' => false, 'error' => 'Ação do Play não reconhecida.'], 404);
        }
    }
}
