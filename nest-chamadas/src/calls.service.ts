import { Injectable } from '@nestjs/common';
import * as crypto from 'crypto';

@Injectable()
export class CallsService {
  // QUEM ESTÁ COM O APP ABERTO AGORA: slug -> socket.id.
  //
  // Este mapa morava dentro do CallsGateway, e era privado dele. O
  // efeito disso, medido em 15/09/2026: o GET /api/chamadas/pessoas
  // devolvia a lista vinda do polaris.php sem consultar ninguém, o campo
  // `online` chegava sempre undefined, e a tela mostrava "Offline" para
  // TODO MUNDO, SEMPRE — inclusive para quem estava com a página aberta
  // do outro lado, pronto pra atender.
  //
  // Não travava a chamada: ligar para quem aparecia "Offline" funcionava.
  // Era pior que isso — quem olhasse aquela tela concluiria que o recurso
  // está quebrado e nunca apertaria o botão.
  //
  // Mora aqui porque este serviço já é o que o módulo exporta, e por isso
  // é o único lugar que o gateway E o controller alcançam. Em memória,
  // no mesmo processo: cabe no volume desta operação e não precisa de
  // Redis. Se um dia o serviço rodar em mais de um processo, é ESTE
  // mapa que vira o ponto de troca — e é por isso que ele é uma
  // interface de quatro métodos, não um Map exposto.
  private readonly presentes = new Map<string, string>();
  private readonly jtisUsados = new Map<string, number>();

  marcarPresente(slug: string, socketId: string): void {
    this.presentes.set(slug, socketId);
  }

  // Só remove se o socket que está saindo for o MESMO que está
  // registrado. Sem essa conferência, uma reconexão rápida (a pessoa
  // troca de rede e o socket novo entra antes do 'disconnect' do velho
  // chegar) apagaria o registro do socket NOVO, e a pessoa ficaria
  // invisível estando conectada.
  removerSePresente(slug: string, socketId: string): void {
    if (this.presentes.get(slug) === socketId) this.presentes.delete(slug);
  }

  socketDe(slug: string): string | undefined {
    return this.presentes.get(slug);
  }

  estaPresente(slug: string): boolean {
    return this.presentes.has(slug);
  }

  // REMOVIDO (13/09/2026): whatsappClient, setWhatsappClient() e
  // dispararNotificacaoChamada().
  //
  // Esse caminho prometia avisar por WhatsApp quem estava sendo chamado,
  // e nunca avisou ninguém: setWhatsappClient() não era chamado em lugar
  // nenhum do serviço, então o `if (this.whatsappClient && ...)` nunca
  // entrava. Ele caía no else, escrevia o link no console do servidor e
  // devolvia { status: 'chamada_sinalizada' } — ou seja, respondia
  // SUCESSO sem ter enviado nada. Falha calada, do pior tipo: quem
  // ligava via "chamada sinalizada" e o outro lado nunca soube.
  //
  // Quem avisa agora é o polaris.php, pela ação 'chamada_tocar', que usa
  // o canal OpenWA já conectado de verdade (porta 2785) e é chamada pela
  // própria página de chamada antes de emitir 'chamar' no socket. O
  // endpoint POST /api/chamadas/iniciar que dependia disto saiu junto.
  //
  // validarTokenChamada() FICA: é ela que valida o HMAC de quem entra
  // pelo link do WhatsApp, e esse fluxo está vivo.

  validarTokenChamada(tokenChamada: string): {
    ok: boolean;
    origem?: string;
    nomeOrigem?: string;
    destino?: string;
    destinoNome?: string;
    sala?: string;
  } {
    const segredo = process.env.POLARIS_CHAMADAS_HMAC_SECRET;
    if (!segredo || !tokenChamada) return { ok: false };

    const partes = tokenChamada.split('.');
    if (partes.length !== 2) return { ok: false };
    const [payloadB64, assinatura] = partes;
    if (!payloadB64 || !assinatura) return { ok: false };

    const esperado = crypto.createHmac('sha256', segredo).update(payloadB64).digest('hex');
    const a = Buffer.from(esperado, 'utf8');
    const b = Buffer.from(assinatura, 'utf8');
    if (a.length !== b.length || !crypto.timingSafeEqual(a, b)) return { ok: false };

    try {
      const payload = JSON.parse(Buffer.from(payloadB64, 'base64').toString('utf8'));
      const agora = Math.floor(Date.now() / 1000);
      const exp = Number(payload.exp || 0);
      if (!exp || exp < agora) return { ok: false };
      if (!payload.origem || !payload.destino || !payload.sala) return { ok: false };

      for (const [k, expAt] of this.jtisUsados) {
        if (expAt < agora) this.jtisUsados.delete(k);
      }
      const nonceKey = payload.jti
        ? String(payload.jti)
        : crypto.createHash('sha256').update(tokenChamada).digest('hex');
      if (this.jtisUsados.has(nonceKey)) return { ok: false };
      this.jtisUsados.set(nonceKey, exp);

      return {
        ok: true,
        origem: String(payload.origem),
        nomeOrigem: String(payload.nome_origem || payload.origem),
        destino: String(payload.destino),
        destinoNome: String(payload.nome_destino || payload.destino),
        sala: String(payload.sala),
      };
    } catch {
      return { ok: false };
    }
  }
}
