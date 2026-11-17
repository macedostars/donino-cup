import { Controller, Get, Headers, HttpException, HttpStatus } from '@nestjs/common';
import { CallsService } from './calls.service';
import { PolarisAuthService } from './polaris-auth.service';

@Controller('api/chamadas')
export class CallsController {
  constructor(
    private readonly callsService: CallsService,
    private readonly polarisAuth: PolarisAuthService,
  ) {}

  @Get('pessoas')
  async listarPessoas(@Headers('x-polaris-token') token: string) {
    if (!token) throw new HttpException('Token ausente.', HttpStatus.UNAUTHORIZED);
    const acesso = await this.polarisAuth.verificarAcesso(token);
    if (!acesso.ok) throw new HttpException(acesso.erro || 'Acesso negado.', HttpStatus.FORBIDDEN);
    let pessoas;
    try {
      pessoas = await this.polarisAuth.listarPessoas(token);
    } catch (e) {
      throw new HttpException('Falha ao consultar diretório de chamadas no Polaris.', HttpStatus.BAD_GATEWAY);
    }
    // QUEM ESTÁ ONLINE AGORA. Esta linha faltava, e a falta era visível:
    // a tela lê `p.online` pra desenhar a bolinha verde e escrever
    // "Online agora". Sem ninguém preencher esse campo ele chegava
    // undefined, e todo mundo aparecia "Offline" — inclusive quem estava
    // com a página aberta do outro lado, pronto pra atender.
    //
    // Medido em 15/09/2026 com dois navegadores reais: os dois se viam
    // como Offline enquanto trocavam vídeo.
    //
    // A presença vem do CallsService, que é o mesmo mapa que o gateway
    // alimenta em handleConnection/handleDisconnect — não uma segunda
    // fonte de verdade que pode divergir dele.
    const comPresenca = pessoas.map((p) => ({
      ...p,
      online: this.callsService.estaPresente(p.slug),
    }));
    return { pessoas: comPresenca, eu: { slug: acesso.slug, nome: acesso.nome } };
  }

  // REMOVIDO (13/09/2026): POST /api/chamadas/iniciar.
  //
  // Ele só existia pra chamar dispararNotificacaoChamada(), que dependia
  // de um whatsappClient que nunca foi conectado — respondia sucesso sem
  // enviar nada. Quem toca agora é o polaris.php ('chamada_tocar', canal
  // OpenWA na 2785), acionado pela própria página de chamada.
}
