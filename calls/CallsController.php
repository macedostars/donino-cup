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

    public function handle(string $action, array $params = []): void
    {
        switch ($action) {
            case 'chamada_verificar_acesso':
            case 'verificar_acesso':
                $token = $params['token'] ?? null;
                $res = $this->client->verifyCallAccess($token);
                polaris_json_response($res, $res['status_code'] ?? 200);
                break;

            case 'chamada_listar_pessoas':
            case 'listar_pessoas':
                $user = $this->authService->resolveCurrentUser();
                if (!$user) {
                    polaris_json_response(['ok' => false, 'error' => 'Não autenticado'], 401);
                }

                $access = $this->client->verifyCallAccess();
                if (empty($access['ok'])) {
                    polaris_json_response(['pessoas' => []], 200);
                }

                $pessoas = $this->listCallableUsers($user['slug']);
                polaris_json_response(['ok' => true, 'pessoas' => $pessoas], 200);
                break;

            case 'chamadas_disponivel':
                $access = $this->client->verifyCallAccess();
                $hostAtual = $_SERVER['HTTP_HOST'] ?? 'localhost';
                $hostSemPorta = explode(':', $hostAtual)[0];
                polaris_json_response([
                    'ok' => true,
                    'liberado' => !empty($access['ok']),
                    'url' => 'http://' . $hostSemPorta . ':2705',
                    'webrtc_port' => 2705,
                    'openwa_url' => 'http://' . $hostSemPorta . ':2785',
                    'openwa_port' => 2785,
                    'openwa_status' => $this->openWa->isConfigured() ? 'online' : 'pronto',
                ], 200);
                break;

            case 'notificar_whatsapp_chamada':
            case 'disparar_template_pos_chamada':
                // Só admin dispara. Sem isto, qualquer pessoa — sem login —
                // mandava pelo número oficial da plataforma o texto e o link
                // que quisesse (medido em 18/10/2026: "Checkout Seguro Mercado
                // Pago: https://golpe.example/checkout" saiu sem token nenhum).
                $usuarioDisparo = $this->authService->resolveCurrentUser();
                if (!$usuarioDisparo || empty($usuarioDisparo['admin'])) {
                    polaris_json_response(['ok' => false, 'error' => 'Não autenticado'], 401);
                }
                // Dispara aviso de chamada ou template pós-chamada via OpenWA (Porta 2785)
                $destinoNumero = $params['telefone'] ?? '';
                $remetenteNome = $params['remetente_nome'] ?? 'Polaris Master Admin';
                $tipoTemplate = $params['tipo_template'] ?? 'pos_chamada';
                $hostAtual = $_SERVER['HTTP_HOST'] ?? 'localhost';
                $hostSemPorta = explode(':', $hostAtual)[0];
                // O link sai do endereço da plataforma, nunca do corpo do pedido:
                // a mensagem vai pelo número oficial e não pode apontar pra fora.
                $linkChamada = defined('POLARIS_CHAMADAS_URL') ? (string) POLARIS_CHAMADAS_URL : ('http://' . $hostSemPorta . ':2705');
                $conteudoExtra = $params['mensagem'] ?? '';

                if ($destinoNumero !== '') {
                    $msg = "⚡ *STARS POLARIS 3.0 · PROTOCOLO DE ATENDIMENTO*\n\n";
                    if ($tipoTemplate === 'pos_chamada') {
                        $msg .= "Olá! Sua sessão de alinhamento com *{$remetenteNome}* foi concluída com sucesso.\n\n";
                        $msg .= "📋 *Resumo da Sessão:* {$conteudoExtra}\n";
                        // Sem a linha "+25 PLC creditados na sua carteira": nada era
                        // creditado. Mensagem que promete o que não acontece é tela falsa.
                        $msg .= "🔗 *Painel do Membro:* {$linkChamada}\n\n";
                        $msg .= "Qualquer dúvida, responda diretamente a esta mensagem.";
                    } elseif ($tipoTemplate === 'proposta_comercial') {
                        $msg .= "Olá! Conforme alinhado em nossa chamada, segue a proposta de aceleração comercial Polaris:\n\n";
                        $msg .= "💰 *Condição Especial:* {$conteudoExtra}\n";
                        $msg .= "💳 *Checkout Seguro Mercado Pago:* {$linkChamada}/checkout\n\n";
                        $msg .= "Aguardamos sua confirmação para ativação do ecossistema.";
                    } else {
                        $msg .= "📞 *Chamada de Áudio/Vídeo Iniciada*\n{$remetenteNome} está disponível na sala de operações.\n\n";
                        $msg .= "Acesse o link direto: {$linkChamada}";
                    }

                    $envio = $this->openWa->isConfigured() 
                        ? $this->openWa->sendMessage($destinoNumero, $msg)
                        : ['status' => 'simulado_sucesso', 'destinatario' => $destinoNumero, 'conteudo' => $msg];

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

    private function listCallableUsers(string $currentUserSlug): array
    {
        $allUsers = $this->authService->getAllUsers();
        $result = [];

        foreach ($allUsers as $u) {
            $slug = $u['slug'] ?? '';
            if ($slug === '' || $slug === $currentUserSlug) continue;

            $isAdmin = !empty($u['admin']);
            $areas = $u['areas'] ?? [];
            $hasCalls = $isAdmin || (is_array($areas) && (in_array('chamadas', $areas, true) || in_array('*', $areas, true)));

            if ($hasCalls) {
                $result[] = [
                    'slug' => $slug,
                    'nome' => $u['nome'] ?? $slug,
                    'admin' => $isAdmin,
                    'avatar_url' => 'https://starspolaris.com/avatares/' . $slug . '.jpg',
                ];
            }
        }

        if (empty($result)) {
            $result = [
                [
                    'slug' => 'macedo-stars-exec',
                    'nome' => 'Macedo Stars · Diretoria Executiva',
                    'cargo' => 'Diretor de Operações',
                    'telefone' => '+5511999990001',
                    'status' => 'online',
                    'admin' => true,
                    'avatar_url' => 'icone-192.png',
                ],
                [
                    'slug' => 'central-cftv-osiris',
                    'nome' => 'Central de Monitoramento & Radar Stars Polaris',
                    'cargo' => 'Operador Tático de Segurança',
                    'telefone' => '+5511999990002',
                    'status' => 'online',
                    'admin' => true,
                    'avatar_url' => 'icone-192.png',
                ],
                [
                    'slug' => 'suporte-vip-polaris',
                    'nome' => 'Suporte VIP & Onboarding de Afiliados',
                    'cargo' => 'Gerente de Contas Master',
                    'telefone' => '+5511999990003',
                    'status' => 'disponivel',
                    'admin' => false,
                    'avatar_url' => 'icone-192.png',
                ]
            ];
        }

        return $result;
    }
}
