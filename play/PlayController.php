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
    private StreamController $streamController;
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
        $this->streamController = $streamController ?? new StreamController();
        $this->transcoderService = $transcoderService ?? new HlsTranscoderService();
        $this->authService = $authService ?? new AuthService();
        $this->rbacService = $rbacService ?? new RbacService();
        $this->seederService = $seederService ?? new MovieSeederService();
        $this->iptvImporter = $iptvImporter ?? new IptvImporterService();
    }

    public function handle(string $action, array $params = []): void
    {
        switch ($action) {
            case 'play_verificar_acesso':
                $res = $this->authClient->verifyPlayAccess();
                polaris_json_response($res, $res['status_code'] ?? 200);
                break;

            case 'play_catalogo':
            case 'listar_videos':
                $categoria = !empty($params['categoria']) ? (string)$params['categoria'] : null;
                $catalogo = $this->seederService->getCatalog($categoria);
                polaris_json_response([
                    'ok' => true,
                    'total' => count($catalogo),
                    'catalogo' => $catalogo
                ], 200);
                break;

            case 'play_seeder':
            case 'seeder_executar':
                // Só master: o semeador reescreve o catálogo (ON DUPLICATE KEY
                // UPDATE) e rodava sem login nenhum.
                $usuarioSemeador = $this->authService->resolveCurrentUser();
                if (!$usuarioSemeador || empty($usuarioSemeador['master_admin'])) {
                    polaris_json_response(['ok' => false, 'error' => 'Ação não disponível.'], 403);
                }
                $res = $this->seederService->seed();
                polaris_json_response($res, 200);
                break;

            case 'importar_iptv':
            case 'play_importar_m3u':
            case 'play_importar_lista':
                $access = $this->authClient->verifyPlayAccess();
                if (empty($access['ok'])) {
                    polaris_json_response($access, $access['status_code'] ?? 403);
                }

                // Importar lista é do admin: a URL vira uma requisição feita
                // de DENTRO do servidor (ver IptvImporterService::destinoPublico).
                $usuarioImporta = $this->authService->resolveCurrentUser();
                if (!$usuarioImporta || empty($usuarioImporta['admin'])) {
                    polaris_json_response(['ok' => false, 'error' => 'Só o admin importa listas.'], 403);
                }
                $url = trim((string)($params['url'] ?? $params['m3u_url'] ?? ''));
                $content = trim((string)($params['m3u_content'] ?? $params['conteudo'] ?? ''));
                $affLink = trim((string)($params['link_afiliado'] ?? 'https://starspolaris.com?aff=contatostarspolaris@gmail.com'));

                if ($url !== '') {
                    $res = $this->iptvImporter->importFromUrl($url, $affLink);
                } elseif ($content !== '') {
                    $res = $this->iptvImporter->importFromContent($content, $affLink);
                } else {
                    polaris_json_response(['ok' => false, 'error' => 'Informe a URL da lista M3U/M3U8 ou o conteúdo em texto.'], 400);
                }

                polaris_json_response($res, !empty($res['ok']) ? 200 : 400);
                break;

            case 'obter_stream':
            case 'get_stream_url':
                $access = $this->authClient->verifyPlayAccess();
                if (empty($access['ok'])) {
                    polaris_json_response($access, $access['status_code'] ?? 403);
                }

                $videoId = (string)($params['video_id'] ?? 'starspolaris-abertura');
                $videoInfo = $this->seederService->getVideoBySlug($videoId);

                if (!$videoInfo) {
                    polaris_json_response([
                        'ok'    => false,
                        'error' => "Vídeo '{$videoId}' não encontrado no catálogo.",
                    ], 404);
                    break;
                }

                $userEmail = !empty($params['user_email'])
                    ? (string)$params['user_email']
                    : (!empty($access['email']) ? $access['email'] : 'contatostarspolaris@gmail.com');

                $manifesto = trim((string)($videoInfo['manifesto_url'] ?? ''));

                // URL externa (https://...): entregue diretamente ao Video.js sem proxy HLS
                if (str_starts_with($manifesto, 'http://') || str_starts_with($manifesto, 'https://')) {
                    $streamUrl = $manifesto;
                    $protocol  = (str_ends_with($manifesto, '.mp4')) ? 'MP4' : 'HLS';
                } else {
                    // Arquivo local (.m3u8 / slug no container): assina via StreamController
                    $slugForSigning = preg_replace('/\.m3u8$/', '', $manifesto) ?: $videoId;
                    $streamUrl = $this->streamController->generateSignedStreamUrl($slugForSigning, $userEmail);
                    $protocol  = 'HLS';
                }

                $myAffiliateLink = 'https://starspolaris.com?aff=' . urlencode($userEmail);

                polaris_json_response([
                    'ok'         => true,
                    'video_id'   => $videoId,
                    'titulo'     => $videoInfo['titulo'] ?? $videoId,
                    'categoria'  => $videoInfo['categoria'] ?? 'Filmes Lançamentos',
                    'thumbnail'  => $videoInfo['thumbnail'] ?? '',
                    'stream_url' => $streamUrl,
                    'protocol'   => $protocol,
                    'ttl_seconds'=> 7200,
                    'afiliado'   => [
                        'tag'          => $videoInfo['afiliado_tag']   ?? '⚡ Patrocínio Master • Cashback PLC',
                        'titulo'       => $videoInfo['afiliado_titulo'] ?? 'Acesso Exclusivo Polaris VIP',
                        'link'         => $videoInfo['link_afiliado_contextual'] ?: $myAffiliateLink,
                        'cta'          => $videoInfo['afiliado_cta']   ?? 'Garantir Acesso ↗',
                        'banner_imagem'=> $videoInfo['thumbnail']      ?? 'icone-192.png',
                    ],
                ], 200);
                break;


            case 'status_transcode':
                $videoId = (string)($params['video_id'] ?? '');
                $status = $this->transcoderService->getStatus($videoId);
                polaris_json_response(['ok' => true, 'data' => $status]);
                break;

            default:
                polaris_json_response(['ok' => false, 'error' => 'Ação do Play não reconhecida.'], 404);
        }
    }
}
