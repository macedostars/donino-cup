<?php
declare(strict_types=1);

namespace Polaris\Calls;

use Polaris\Auth\AuthService;
use Polaris\Connectors\OpenWaConnector;

/**
 * Controller do Módulo Polaris Calls
 * 
 * Mantém o ecossistema satélite do NestJS (Socket.IO + WebRTC + OpenWA) isolado,
 * disponibilizando endpoints PHP leves para o Nest consultar o Core via 'chamada_verificar_acesso'.
 */
class CallsController
{
    private CallsCoreClient $client;
    private AuthService $authService;
    private OpenWaConnector $openWa;

    public function __construct(
        ?CallsCoreClient $client = null,
        ?AuthService $authService = null,
        ?OpenWaConnector $openWa = null
    ) {
        $this->client = $client ?? new CallsCoreClient();
        $this->authService = $authService ?? new AuthService();
        $this->openWa = $openWa ?? new OpenWaConnector();
    }

    public function handle(string $action, array $params = [], ?string $tokenOverride = null, ?array $resolvedUser = null): void
    {
        switch ($action) {
            case 'chamada_verificar_acesso':
            case 'verificar_acesso':
                $token = $params['token'] ?? $tokenOverride;
                $res = $this->client->verifyCallAccess($token);
                polaris_json_response($res, $res['status_code'] ?? 200);
                break;

            case 'chamada_listar_pessoas':
            case 'listar_pessoas':
                $user = $resolvedUser ?? $this->authService->resolveCurrentUser($tokenOverride);
                if (!$user) {
                    polaris_json_response(['ok' => false, 'error' => 'Não autenticado'], 401);
                }
                if (!empty($user['crianca'])) {
                    polaris_json_response(['ok' => false, 'erro' => 'Chamadas não disponíveis para contas infantis.', 'pessoas' => []], 403);
                }

                $access = $resolvedUser ? ['ok' => true] : $this->client->verifyCallAccess($tokenOverride);
                if (empty($access['ok'])) {
                    polaris_json_response(['ok' => false, 'erro' => $access['erro'] ?? 'Acesso negado', 'pessoas' => []], (int)($access['status_code'] ?? 403));
                }

                $pessoas = $this->listCallableUsers((string)$user['slug']);
                polaris_json_response(['ok' => true, 'pessoas' => $pessoas], 200);
                break;

            case 'chamadas_disponivel':
                $access = $this->client->verifyCallAccess($tokenOverride);
                $hostSeguro = $this->resolvePublicHost();
                $chamadasUrl = defined('POLARIS_CHAMADAS_URL') && trim((string)POLARIS_CHAMADAS_URL) !== ''
                    ? rtrim((string)POLARIS_CHAMADAS_URL, '/')
                    : ('https://' . $hostSeguro . '/chamadas');
                polaris_json_response([
                    'ok' => true,
                    'liberado' => !empty($access['ok']),
                    'url' => $chamadasUrl,
                    'webrtc_port' => 2705,
                    'openwa_port' => 2785,
                    'openwa_status' => $this->openWa->isConfigured() ? 'online' : 'nao_configurado',
                ], 200);
                break;

            case 'notificar_whatsapp_chamada':
            case 'disparar_template_pos_chamada':
                // Só admin dispara (sempre via servidor).
                $usuarioDisparo = $resolvedUser ?? $this->authService->resolveCurrentUser($tokenOverride);
                if (!$usuarioDisparo) {
                    polaris_json_response(['ok' => false, 'error' => 'Não autenticado'], 401);
                }
                if (empty($usuarioDisparo['admin']) || !empty($usuarioDisparo['crianca'])) {
                    polaris_json_response(['ok' => false, 'error' => 'Ação restrita a administradores.'], 403);
                }
                if (!$this->openWa->isConfigured()) {
                    polaris_json_response(['ok' => false, 'erro' => 'Canal OpenWA não configurado neste servidor.'], 503);
                }
                // Dispara aviso de chamada ou template pós-chamada via OpenWA (Porta 2785)
                $destinoNumero = trim((string)($params['telefone'] ?? ''));
                $remetenteNome = (string)($params['remetente_nome'] ?? 'Polaris Master Admin');
                $tipoTemplate = (string)($params['tipo_template'] ?? 'pos_chamada');
                $hostSeguro = $this->resolvePublicHost();
                // O link sai do endereço da plataforma, nunca do corpo do pedido:
                // a mensagem vai pelo número oficial e não pode apontar pra fora.
                $linkChamada = defined('POLARIS_CHAMADAS_URL') && trim((string)POLARIS_CHAMADAS_URL) !== ''
                    ? rtrim((string)POLARIS_CHAMADAS_URL, '/')
                    : ('https://' . $hostSeguro . '/chamadas');
                $conteudoExtra = (string)($params['mensagem'] ?? '');

                if ($destinoNumero !== '') {
                    $msg = "⚡ *STARS POLARIS 3.0 · PROTOCOLO DE ATENDIMENTO*\n\n";
                    if ($tipoTemplate === 'pos_chamada') {
                        $msg .= "Olá! Sua sessão de alinhamento com *{$remetenteNome}* foi concluída com sucesso.\n\n";
                        $msg .= "📋 *Resumo da Sessão:* {$conteudoExtra}\n";
                        $msg .= "🔗 *Painel do Membro:* {$linkChamada}\n\n";
                        $msg .= "Qualquer dúvida, responda diretamente a esta mensagem.";
                    } elseif ($tipoTemplate === 'proposta_comercial') {
                        $msg .= "Olá! Conforme alinhado em nossa chamada, segue a proposta de aceleração comercial Polaris:\n\n";
                        $msg .= "💰 *Condição Especial:* {$conteudoExtra}\n";
                        $msg .= "💳 *Checkout Seguro Mercado Pago:* https://{$hostSeguro}/planos.html\n\n";
                        $msg .= "Aguardamos sua confirmação para ativação do ecossistema.";
                    } else {
                        $msg .= "📞 *Chamada de Áudio/Vídeo Iniciada*\n{$remetenteNome} está disponível na sala de operações.\n\n";
                        $msg .= "Acesse o link direto: {$linkChamada}";
                    }

                    $envio = $this->openWa->sendMessage($destinoNumero, $msg);
                    if (empty($envio['ok'])) {
                        polaris_json_response([
                            'ok' => false,
                            'erro' => $envio['erro'] ?? 'Falha ao enviar notificação via OpenWA.',
                            'envio' => $envio,
                        ], 502);
                    }

                    polaris_json_response([
                        'ok' => true,
                        'mensagem' => 'Template disparado com sucesso via OpenWA Gateway!',
                        'envio' => $envio
                    ]);
                }

                polaris_json_response(['ok' => false, 'erro' => 'Número de WhatsApp de destino não informado.'], 400);
                break;

            default:
                polaris_json_response(['ok' => false, 'error' => 'Ação de chamadas desconhecida.'], 404);
        }
    }

    private function resolvePublicHost(): string
    {
        if (defined('POLARIS_HOST_PUBLICO') && trim((string)POLARIS_HOST_PUBLICO) !== '') {
            $h = parse_url(trim((string)POLARIS_HOST_PUBLICO), PHP_URL_HOST) ?: trim((string)POLARIS_HOST_PUBLICO);
            $h = trim((string)$h, '/');
            if ($h !== '' && preg_match('/^[a-z0-9.-]+$/i', $h)) {
                return $h;
            }
        }
        if (defined('ALLOWED_ORIGIN') && trim((string)ALLOWED_ORIGIN) !== '') {
            $h = parse_url(trim((string)ALLOWED_ORIGIN), PHP_URL_HOST);
            if (is_string($h) && $h !== '' && preg_match('/^[a-z0-9.-]+$/i', $h)) {
                return $h;
            }
        }
        return 'starspolaris.com';
    }

    private function listCallableUsers(string $currentUserSlug): array
    {
        $allUsers = $this->authService->getAllUsers();
        $bloqueados = CallsCoreClient::blockedSlugsFor($currentUserSlug);
        $result = [];

        foreach ($allUsers as $u) {
            $slug = (string)($u['slug'] ?? '');
            if ($slug === '' || $slug === $currentUserSlug) continue;
            if (!empty($u['crianca'])) continue;
            if (in_array($slug, $bloqueados, true)) continue;

            $isAdmin = !empty($u['admin']);
            $areas = $u['areas'] ?? [];
            $hasCalls = $isAdmin || (is_array($areas) && (in_array('chamadas', $areas, true) || in_array('*', $areas, true)));

            if ($hasCalls) {
                $result[] = [
                    'slug' => $slug,
                    'nome' => $u['nome'] ?? $slug,
                    'admin' => $isAdmin,
                    'avatar_url' => null,
                ];
            }
        }

        return $result;
    }
}
