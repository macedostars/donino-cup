import {
  WebSocketGateway,
  WebSocketServer,
  SubscribeMessage,
  MessageBody,
  ConnectedSocket,
  OnGatewayConnection,
  OnGatewayDisconnect,
} from '@nestjs/websockets';
import { Server, Socket, Namespace } from 'socket.io';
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
    bloqueados?: string[];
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
  // O TIPO ESTAVA MENTINDO, E FOI POR ISSO QUE O DEFEITO SOBREVIVEU.
  //
  // Quando o gateway declara um namespace, o Nest injeta aqui um
  // Namespace — não um Server. Declarado como Server, o TypeScript
  // aprovava `this.server.sockets.sockets.get(...)`, porque em Server
  // `.sockets` é o Namespace padrão e tem `.sockets` dentro. Em tempo de
  // execução, sendo Namespace, `.sockets` já É o Map e o segundo acesso
  // estourava.
  //
  // Compilava limpo, passava em revisão, e não funcionava. Trocar o tipo
  // pelo verdadeiro faz o compilador voltar a ser útil: com Namespace
  // declarado, `.sockets.sockets` vira erro de compilação — o defeito
  // não teria como nascer de novo em silêncio.
  server: Namespace;

  // A presença mudou de casa: mora no CallsService, que é o que o módulo
  // exporta e o único lugar que o gateway E o controller alcançam.
  // Enquanto era privada daqui, o controller não tinha como perguntar
  // quem estava online, e a tela dizia "Offline" para todo mundo.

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
      client.data.bloqueados = Array.isArray(acesso.bloqueados) ? acesso.bloqueados.map(String) : [];
    } else if (tokenChamada) {
      const validado = this.callsService.validarTokenChamada(String(tokenChamada));
      if (!validado.ok || (salaSolicitada && validado.sala !== salaSolicitada)) {
        client.emit('erro', { mensagem: 'Link de chamada inválido ou expirado.' });
        client.disconnect(true);
        return;
      }
      // Quem entra por link de toque é sempre o DESTINO da chamada
      // original (quem recebeu o WhatsApp) — usa identidade do destino.
      client.data.slug = validado.destino;
      client.data.nome = validado.destinoNome || validado.destino;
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
      const socketOrigem = this.callsService.socketDe(validado.origem as string);
      if (socketOrigem) {
        // UM NÍVEL, NÃO DOIS. Este gateway declara namespace '/chamadas',
        // e aí o Nest injeta em @WebSocketServer() o NAMESPACE, não o
        // Server. No socket.io v4 isso muda o significado de .sockets:
        //   Server.sockets    -> o Namespace padrão (daí .sockets.sockets = Map)
        //   Namespace.sockets -> JÁ é o Map (daí .sockets.sockets = undefined)
        //
        // Com '.sockets.sockets' o acesso estourava
        // "Cannot read properties of undefined (reading 'get')", o Nest
        // engolia a exceção no WsExceptionsHandler, e o evento
        // simplesmente não saía. Sem erro na tela, sem log no cliente:
        // a chamada tocava do lado de quem liga e nunca chegava no
        // outro. Medido em 15/09/2026 com dois navegadores reais — foi
        // a primeira vez que alguém rodou uma chamada de ponta a ponta.
        //
        // Três lugares tinham o mesmo erro: aqui (reentrada por link de
        // toque), no 'chamar' e no 'aceitar'.
        const origemClient = this.server.sockets.get(socketOrigem) as SocketAutenticado | undefined;
        const pendente = origemClient?.data?.chamada;
        if (pendente && pendente.destinoSlug === validado.destino && pendente.sala === validado.sala) {
          origemClient?.join(validado.sala as string);
          origemClient?.emit('chamada-aceita', { sala: validado.sala });
        } else {
          this.linkSemConvite(client, validado.origem as string, validado.sala as string);
        }
      } else {
        this.linkSemConvite(client, validado.origem as string, validado.sala as string);
      }
    } else {
      client.emit('erro', { mensagem: 'Nenhuma credencial de acesso enviada.' });
      client.disconnect(true);
      return;
    }

    this.callsService.marcarPresente(client.data.slug as string, client.id);
    client.emit('conectado', { slug: client.data.slug, nome: client.data.nome });
  }

  handleDisconnect(client: SocketAutenticado) {
    const slug = client.data?.slug;
    if (slug) this.callsService.removerSePresente(slug, client.id);
  }

  // Só quem TERMINOU a autenticação fala com o gateway. O handleConnection
  // é assíncrono (pergunta ao polaris.php, que está na HostGator) e o Nest
  // liga os eventos do socket antes de ele terminar. Sem esta trava, um
  // token qualquer tinha toda a demora do PHP para tocar no telefone de
  // quem estivesse online: medido, 1,2 s de espera bastaram para tocar em
  // duas pessoas antes da recusa chegar.
  private autenticado(client: SocketAutenticado): boolean {
    return !!client.data?.slug;
  }

  // Entrou pelo link, mas quem ligou já desistiu ou saiu: a pessoa volta
  // para a lista em vez de ficar sozinha em "Conectando…" (e presa como
  // ocupada para quem tentasse ligar para ela).
  private linkSemConvite(client: SocketAutenticado, origem: string, sala: string) {
    client.data.chamada = undefined;
    client.leave(sala);
    client.emit('chamada-encerrada', { deSlug: origem });
  }

  // Desligar encerra a conversa para TODOS da sala, não só para quem
  // desligou. Sem isto o outro lado ficava com o estado da chamada preso
  // e, com a regra de "ocupado" do 'chamar', ninguém mais conseguiria
  // ligar para ele.
  private encerrarSala(sala: string) {
    const ids = this.server.adapter.rooms.get(sala);
    if (!ids) return;
    for (const id of [...ids]) {
      const s = this.server.sockets.get(id) as SocketAutenticado | undefined;
      if (!s) continue;
      if (s.data.chamada?.sala === sala) s.data.chamada = undefined;
      s.leave(sala);
    }
  }

  // --- Convite: quem liga avisa o destino que tem uma chamada chegando.
  // Se o destino não estiver conectado agora, devolve 'destino_ausente'. O
  // toque por WhatsApp já saiu antes, pelo polaris.php ('chamada_tocar'), e
  // o convite fica guardado aqui para quando a pessoa entrar pelo link. ---
  @SubscribeMessage('chamar')
  aoChamar(
    @ConnectedSocket() client: SocketAutenticado,
    @MessageBody() body: { destinoSlug: string; sala: string; video: boolean },
  ) {
    if (!this.autenticado(client)) return;
    if (!body || typeof body !== 'object' || typeof body.destinoSlug !== 'string' || typeof body.sala !== 'string') return;
    if (!body.destinoSlug || !body.sala || body.sala.length > 120) return;

    const mySlug = client.data.slug as string;
    if (body.destinoSlug === mySlug) return;
    const socketDestino = this.callsService.socketDe(body.destinoSlug);
    const destinoClient = socketDestino
      ? (this.server.sockets.get(socketDestino) as SocketAutenticado | undefined)
      : undefined;

    if (
      (client.data.bloqueados && client.data.bloqueados.includes(body.destinoSlug)) ||
      (destinoClient?.data.bloqueados && destinoClient.data.bloqueados.includes(mySlug))
    ) {
      client.emit('erro', { mensagem: 'Chamada bloqueada entre estes usuários.' });
      return;
    }

    const pendente = destinoClient?.data.chamada;
    if (pendente && destinoClient && destinoClient.rooms.has(pendente.sala)) {
      client.emit('destino_ocupado', { destinoSlug: body.destinoSlug });
      return;
    }
    const conviteOrigem = {
      origemSlug: mySlug,
      origemNome: client.data.nome as string,
      destinoSlug: body.destinoSlug,
      sala: body.sala,
      video: !!body.video,
    };
    client.data.chamada = conviteOrigem;
    if (!destinoClient) {
      client.emit('destino_ausente', { destinoSlug: body.destinoSlug });
      return;
    }
    destinoClient.data.chamada = { ...conviteOrigem };
    destinoClient.emit('chamada-recebida', {
      deSlug: client.data.slug,
      deNome: client.data.nome,
      sala: body.sala,
      video: !!body.video,
    });
  }

  @SubscribeMessage('aceitar')
  aoAceitar(
    @ConnectedSocket() client: SocketAutenticado,
    @MessageBody() body: { sala: string; paraSlug: string },
  ) {
    if (!this.autenticado(client)) return;
    if (!body || typeof body !== 'object' || typeof body.sala !== 'string' || typeof body.paraSlug !== 'string') return;
    const chamada = client.data.chamada;
    if (!chamada || chamada.sala !== body.sala || chamada.origemSlug !== body.paraSlug || chamada.destinoSlug !== client.data.slug) {
      client.emit('erro', { mensagem: 'Convite de chamada inválido ou expirado.' });
      return;
    }
    client.join(body.sala);
    const socketOrigem = this.callsService.socketDe(body.paraSlug);
    if (socketOrigem) {
      const origemClient = this.server.sockets.get(socketOrigem) as SocketAutenticado | undefined;
      origemClient?.join(body.sala);
      this.server.to(socketOrigem).emit('chamada-aceita', { sala: body.sala });
    }
  }

  @SubscribeMessage('recusar')
  aoRecusar(@ConnectedSocket() client: SocketAutenticado, @MessageBody() body: { paraSlug: string; sala: string }) {
    if (!this.autenticado(client)) return;
    if (!body || typeof body !== 'object' || typeof body.sala !== 'string' || typeof body.paraSlug !== 'string') return;
    const chamada = client.data.chamada;
    if (!chamada || chamada.sala !== body.sala || chamada.origemSlug !== body.paraSlug || chamada.destinoSlug !== client.data.slug) return;
    const socketOrigem = this.callsService.socketDe(body.paraSlug);
    if (socketOrigem) this.server.to(socketOrigem).emit('chamada-recusada', { sala: body.sala });
    client.data.chamada = undefined;
  }

  private naSala(client: SocketAutenticado, sala: string): boolean {
    return this.autenticado(client) && client.data.chamada?.sala === sala && client.rooms.has(sala);
  }

  @SubscribeMessage('oferta')
  aoReceberOferta(@ConnectedSocket() client: SocketAutenticado, @MessageBody() body: { sala: string; sdp: any }) {
    if (!body || typeof body !== 'object' || typeof body.sala !== 'string') return;
    if (!this.naSala(client, body.sala)) return;
    client.to(body.sala).emit('oferta', { sdp: body.sdp, deSlug: client.data.slug });
  }

  @SubscribeMessage('resposta')
  aoReceberResposta(@ConnectedSocket() client: SocketAutenticado, @MessageBody() body: { sala: string; sdp: any }) {
    if (!body || typeof body !== 'object' || typeof body.sala !== 'string') return;
    if (!this.naSala(client, body.sala)) return;
    client.to(body.sala).emit('resposta', { sdp: body.sdp, deSlug: client.data.slug });
  }

  @SubscribeMessage('ice-candidate')
  aoReceberIce(@ConnectedSocket() client: SocketAutenticado, @MessageBody() body: { sala: string; candidate: any }) {
    if (!body || typeof body !== 'object' || typeof body.sala !== 'string') return;
    if (!this.naSala(client, body.sala)) return;
    client.to(body.sala).emit('ice-candidate', { candidate: body.candidate, deSlug: client.data.slug });
  }

  @SubscribeMessage('desligar')
  aoDesligar(@ConnectedSocket() client: SocketAutenticado, @MessageBody() body: { sala: string }) {
    if (!this.autenticado(client)) return;
    if (!body || typeof body !== 'object' || typeof body.sala !== 'string' || !body.sala) return;
    if (this.naSala(client, body.sala)) {
      client.to(body.sala).emit('chamada-encerrada', { deSlug: client.data.slug });
      this.encerrarSala(body.sala);
      return;
    }
    // Desistiu ANTES de atenderem (ainda fora da sala): cancela o convite
    // dos dois lados. Antes este 'desligar' era descartado: o outro telefone
    // seguia tocando e, se atendessem depois, a câmera de quem já tinha
    // desistido ligava sozinha.
    const chamada = client.data.chamada;
    if (!chamada || chamada.sala !== body.sala) return;
    client.data.chamada = undefined;
    const outroSlug = chamada.origemSlug === client.data.slug ? chamada.destinoSlug : chamada.origemSlug;
    const socketOutro = this.callsService.socketDe(outroSlug);
    const outro = socketOutro ? (this.server.sockets.get(socketOutro) as SocketAutenticado | undefined) : undefined;
    if (outro?.data.chamada?.sala === body.sala) {
      outro.data.chamada = undefined;
      outro.emit('chamada-encerrada', { deSlug: client.data.slug });
    }
  }
}
