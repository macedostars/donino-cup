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
    const pessoas = await this.polarisAuth.listarPessoas(token);
    return { pessoas, eu: { slug: acesso.slug, nome: acesso.nome } };
  }

  // REMOVIDO (13/09/2026): POST /api/chamadas/iniciar.
  //
  // Ele só existia pra chamar dispararNotificacaoChamada(), que dependia
  // de um whatsappClient que nunca foi conectado — respondia sucesso sem
  // enviar nada. Quem toca agora é o polaris.php ('chamada_tocar', canal
  // OpenWA na 2785), acionado pela própria página de chamada.
}
