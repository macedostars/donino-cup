import {
  WebSocketGateway,
  WebSocketServer,
  SubscribeMessage,
  MessageBody,
  ConnectedSocket,
  OnGatewayConnection,
  OnGatewayDisconnect,
} from '@nestjs/websockets';
import { Server, Socket } from 'socket.io';
import { PolarisAuthService } from './polaris-auth.service';
import { CallsService } from './calls.service';

// CORS aqui é o do próprio Gateway — some junto do CORS geral do Nest
// (configurado no main.ts) porque o handshake do Socket.IO é uma
// conexão HTTP separada, com preflight próprio.
const ORIGENS_PERMITIDAS = (process.env.POLARIS_CORS_ORIGINS || 'https://starspolaris.com')
  .split(',')
  .map((s) => s.trim());

interface SocketAutenticado extends Socket {
  data: {
    slug?: string;
    nome?: string;
    chamada?: { origemSlug: string; origemNome: string; destinoSlug: string; sala: string; video: boolean };
  };
}

@WebSocketGateway({
  cors: {
    origin: ORIGENS_PERMITIDAS,
    credentials: true,
  },
  // Namespace próprio pra não colidir com o Socket.IO que o Live
  // Location/Jogos já possam estar usando neste mesmo processo/porta.
  namespace: '/chamadas',
})
export class CallsGateway implements OnGatewayConnection, OnGatewayDisconnect {
  @WebSocketServer()
  server: Server;

  // slug -> socket.id, pra achar rápido quem está com o app aberto
  // agora (mesmo processo, cabe em memória — não precisa de Redis pro
  // volume desta operação).
  private presentes = new Map<string, string>();

  constructor(
    private readonly polarisAuth: PolarisAuthService,
    private readonly callsService: CallsService,
  ) {}

  async handleConnection(client: SocketAutenticado) {
    // Dois jeitos de chegar aqui autenticado:
    // 1) auth.token — token de sessão normal do Polaris (veio do menu
    //    do app principal). Validado ao vivo contra o polaris.php.
    // 2) auth.tokenChamada — token curto assinado por
    //    polaris_gerar_token_chamada (veio de um link de toque via
    //    WhatsApp). Validado localmente por HMAC, sem bater no PHP.
    const token = client.handshake.auth?.token;
    const tokenChamada = client.handshake.auth?.tokenChamada;
    const salaSolicitada = String(client.handshake.auth?.sala || '');

    if (token) {
      const acesso = await this.polarisAuth.verificarAcesso(String(token));
      if (!acesso.ok) {
        client.emit('erro', { mensagem: acesso.erro || 'Acesso negado.' });
        client.disconnect(true);
        return;
      }
      client.data.slug = acesso.slug;
      client.data.nome = acesso.nome;
    } else if (tokenChamada) {
      const validado = this.callsService.validarTokenChamada(String(tokenChamada));
      if (!validado.ok || (salaSolicitada && validado.sala !== salaSolicitada)) {
        client.emit('erro', { mensagem: 'Link de chamada inválido ou expirado.' });
        client.disconnect(true);
        return;
      }
      // Quem entra por link de toque é sempre o DESTINO da chamada
      // original (quem recebeu o WhatsApp) — usa o slug de destino
      // como identidade provisória nesta sala.
      client.data.slug = validado.destino;
      client.data.nome = validado.nomeOrigem || validado.destino;
      client.data.chamada = {
        origemSlug: validado.origem as string,
        origemNome: validado.nomeOrigem || (validado.origem as string),
        destinoSlug: validado.destino as string,
        sala: validado.sala as string,
        video: true,
      };
      client.join(validado.sala as string);

      // O token só é emitido pelo PHP para uma chamada criada por aquele
      // usuário. Só confirma o atendimento se o chamador ainda estiver
      // conectado e tiver uma chamada pendente exatamente nesta sala.
      const socketOrigem = this.presentes.get(validado.origem as string);
      if (socketOrigem) {
        const origemClient = this.server.sockets.sockets.get(socketOrigem) as SocketAutenticado | undefined;
        const pendente = origemClient?.data?.chamada;
        if (pendente && pendente.destinoSlug === validado.destino && pendente.sala === validado.sala) {
          origemClient?.join(validado.sala as string);
          origemClient?.emit('chamada-aceita', { sala: validado.sala });
        }
      }
    } else {
      client.emit('erro', { mensagem: 'Nenhuma credencial de acesso enviada.' });
      client.disconnect(true);
      return;
    }

    this.presentes.set(client.data.slug as string, client.id);
    client.emit('conectado', { slug: client.data.slug, nome: client.data.nome });
  }

  handleDisconnect(client: SocketAutenticado) {
    const slug = client.data?.slug;
    if (slug && this.presentes.get(slug) === client.id) {
      this.presentes.delete(slug);
    }
  }

  // --- Convite: quem liga avisa o destino que tem uma chamada chegando.
  // Se o destino não estiver conectado agora, devolve 'destino_ausente'
  // pro chamador decidir se tenta o toque por WhatsApp (endpoint REST
  // /api/chamadas/iniciar, que já existe) como alternativa. ---
  @SubscribeMessage('chamar')
  aoChamar(
    @ConnectedSocket() client: SocketAutenticado,
    @MessageBody() body: { destinoSlug: string; sala: string; video: boolean },
  ) {
    if (!body.destinoSlug || !body.sala || body.sala.length > 120) return;
    const socketDestino = this.presentes.get(body.destinoSlug);
    if (!socketDestino) {
      client.emit('destino_ausente', { destinoSlug: body.destinoSlug });
      return;
    }
    client.data.chamada = {
      origemSlug: client.data.slug as string,
      origemNome: client.data.nome as string,
      destinoSlug: body.destinoSlug,
      sala: body.sala,
      video: !!body.video,
    };
    const destinoClient = this.server.sockets.sockets.get(socketDestino) as SocketAutenticado | undefined;
    if (destinoClient) {
      destinoClient.data.chamada = client.data.chamada;
      destinoClient.emit('chamada-recebida', {
        deSlug: client.data.slug,
        deNome: client.data.nome,
        sala: body.sala,
        video: !!body.video,
      });
    }
  }

  @SubscribeMessage('aceitar')
  aoAceitar(
    @ConnectedSocket() client: SocketAutenticado,
    @MessageBody() body: { sala: string; paraSlug: string },
  ) {
    const chamada = client.data.chamada;
    if (!chamada || chamada.sala !== body.sala || chamada.origemSlug !== body.paraSlug || chamada.destinoSlug !== client.data.slug) {
      client.emit('erro', { mensagem: 'Convite de chamada inválido ou expirado.' });
      return;
    }
    client.join(body.sala);
    const socketOrigem = this.presentes.get(body.paraSlug);
    if (socketOrigem) {
      const origemClient = this.server.sockets.sockets.get(socketOrigem) as SocketAutenticado | undefined;
      origemClient?.join(body.sala);
      this.server.to(socketOrigem).emit('chamada-aceita', { sala: body.sala });
    }
  }

  @SubscribeMessage('recusar')
  aoRecusar(@ConnectedSocket() client: SocketAutenticado, @MessageBody() body: { paraSlug: string; sala: string }) {
    const chamada = client.data.chamada;
    if (!chamada || chamada.sala !== body.sala || chamada.origemSlug !== body.paraSlug || chamada.destinoSlug !== client.data.slug) return;
    const socketOrigem = this.presentes.get(body.paraSlug);
    if (socketOrigem) this.server.to(socketOrigem).emit('chamada-recusada', { sala: body.sala });
    client.data.chamada = undefined;
  }

  @SubscribeMessage('oferta')
  aoReceberOferta(@ConnectedSocket() client: SocketAutenticado, @MessageBody() body: { sala: string; sdp: any }) {
    if (!client.data.chamada || client.data.chamada.sala !== body.sala) return;
    client.to(body.sala).emit('oferta', { sdp: body.sdp, deSlug: client.data.slug });
  }

  @SubscribeMessage('resposta')
  aoReceberResposta(@ConnectedSocket() client: SocketAutenticado, @MessageBody() body: { sala: string; sdp: any }) {
    if (!client.data.chamada || client.data.chamada.sala !== body.sala) return;
    client.to(body.sala).emit('resposta', { sdp: body.sdp, deSlug: client.data.slug });
  }

  @SubscribeMessage('ice-candidate')
  aoReceberIce(@ConnectedSocket() client: SocketAutenticado, @MessageBody() body: { sala: string; candidate: any }) {
    if (!client.data.chamada || client.data.chamada.sala !== body.sala) return;
    client.to(body.sala).emit('ice-candidate', { candidate: body.candidate, deSlug: client.data.slug });
  }

  @SubscribeMessage('desligar')
  aoDesligar(@ConnectedSocket() client: SocketAutenticado, @MessageBody() body: { sala: string }) {
    if (!client.data.chamada || client.data.chamada.sala !== body.sala) return;
    client.to(body.sala).emit('chamada-encerrada', { deSlug: client.data.slug });
    client.leave(body.sala);
  }
}
