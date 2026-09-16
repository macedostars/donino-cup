// A CHAMADA DE VÍDEO, PONTA A PONTA, ENTRE DOIS NAVEGADORES DE VERDADE.
//
// POR QUE ESTE ARQUIVO EXISTE
// O recurso de chamadas está no produto há semanas: gateway de
// sinalização completo (chamar/aceitar/recusar/oferta/resposta/ice), e
// cliente com RTCPeerConnection, getUserMedia e ontrack. Nunca ninguém
// verificou se uma chamada CONECTA. Era o único item do produto sobre o
// qual não havia resposta — só código que parecia certo.
//
// O QUE ESTA PROVA NÃO FAZ
// Não usa imitação do servidor: sobe o gateway NestJS com os cinco
// fontes do repositório, sem uma linha alterada. O único desvio é o
// POLARIS_PHP_URL apontando pra um stub — e isso é configuração que o
// próprio serviço já oferece, não mudança de código.
//
// CÂMERA FALSA NÃO É TRAPAÇA
// --use-fake-device-for-media-stream faz o Chromium gerar um vídeo
// sintético em vez de abrir hardware. O que passa pela pilha WebRTC
// depois disso é idêntico: mesma negociação SDP, mesmo ICE, mesmos
// codecs, mesmo transporte. É assim que o próprio Chromium é testado.
//
// A PERGUNTA QUE ELE RESPONDE
// Não "apareceu vídeo na tela" — isso um <video> com fundo preto também
// responde. A pergunta é: o RTCPeerConnection chegou a 'connected', e
// os BYTES de vídeo estão crescendo dos dois lados? Isso vem de
// getStats(), que é o próprio navegador contando, não eu olhando.
const { chromium } = require('playwright');
const fs = require('fs');
const path = require('path');

const URL_CHAMADAS = 'http://127.0.0.1:2705/index.html';
const SAIDA = __dirname;

// Flags de mídia falsa. Sem elas, getUserMedia falha num container sem
// câmera e a chamada morre antes de negociar — o que provaria só que
// não há webcam aqui, não que o produto está quebrado.
const ARGS = [
  '--use-fake-device-for-media-stream',
  '--use-fake-ui-for-media-stream',
  '--allow-file-access-from-files',
  '--autoplay-policy=no-user-gesture-required',
];

async function abrir(navegador, token, rotulo, registro) {
  const ctx = await navegador.newContext({
    permissions: ['camera', 'microphone'],
    viewport: { width: 500, height: 900 },
  });

  // O cliente guarda o RTCPeerConnection dentro de uma IIFE — `window.pc`
  // não existe. Em vez de pedir ao produto que exponha a variável só pra
  // eu medir (mudar o código pra caber no teste é como o teste vira
  // mentira), embrulho o CONSTRUTOR antes da página rodar e fico com a
  // referência do lado de fora. O produto continua idêntico.
  await ctx.addInitScript(() => {
    const Original = window.RTCPeerConnection;
    window.__pcs = [];
    window.RTCPeerConnection = function (...args) {
      const inst = new Original(...args);
      window.__pcs.push(inst);
      return inst;
    };
    window.RTCPeerConnection.prototype = Original.prototype;
    Object.defineProperty(window, '__pc', { get: () => window.__pcs[window.__pcs.length - 1] });
    // O socket também mora dentro da IIFE. Mesma técnica.
    let ioOriginal = null;
    Object.defineProperty(window, 'io', {
      configurable: true,
      get: () => ioOriginal && function (...a) { const s = ioOriginal(...a); window.__sock = s; return s; },
      set: (v) => { ioOriginal = v; },
    });
  });

  // O socket.io vem de cdn.socket.io. Aqui não há saída pra internet, e
  // sem ele a página nem conecta — então sirvo a mesma biblioteca do
  // node_modules do próprio serviço. Mesma versão, mesmo código.
  // O cliente tem o endereço do polaris.php fixo em starspolaris.com.
  // Aqui não há saída pra internet: o fetch fica pendurado até estourar,
  // e só DEPOIS o `.catch()` emite o 'chamar'. Isso não é defeito do
  // produto — no servidor real o endereço responde — mas atrasa a
  // medição além do que eu esperava, e me fez concluir errado uma vez.
  // Roteio pro stub, que é o mesmo que o produto encontraria em produção.
  await ctx.route('**/starspolaris.com/api/polaris.php', async (r) => {
    const resp = await fetch('http://127.0.0.1:8777/polaris.php', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json', 'X-Polaris-Token': r.request().headers()['x-polaris-token'] || '' },
      body: r.request().postData() || '{}',
    });
    r.fulfill({ status: 200, contentType: 'application/json', body: await resp.text() });
  });

  await ctx.route('**/socket.io.min.js', async (r) => {
    r.fulfill({
      status: 200,
      contentType: 'application/javascript',
      body: fs.readFileSync('/tmp/prova-chamada/node_modules/socket.io/client-dist/socket.io.min.js', 'utf8'),
    });
  });

  const pg = await ctx.newPage();
  pg.on('console', (m) => registro.push(`[${rotulo}] console.${m.type()}: ${m.text()}`));
  pg.on('pageerror', (e) => registro.push(`[${rotulo}] PAGEERROR: ${e.message}`));
  pg.on('requestfailed', (r) => registro.push(`[${rotulo}] FALHOU: ${r.url()} — ${r.failure()?.errorText}`));
  await pg.goto(`${URL_CHAMADAS}?token=${token}`, { waitUntil: 'domcontentloaded' });
  return pg;
}

// getStats() do próprio navegador: quantos bytes de vídeo saíram e
// entraram. É a única medição que distingue "conectou" de "parece que
// conectou".
async function medirTrafego(pg) {
  return pg.evaluate(async () => {
    const pc = window.__pc;
    if (!pc || typeof pc.getStats !== 'function') return { semPc: true };
    const stats = await pc.getStats();
    let enviados = 0, recebidos = 0, candidatoAtivo = null, codec = null;
    stats.forEach((r) => {
      if (r.type === 'outbound-rtp' && r.kind === 'video') enviados += (r.bytesSent || 0);
      if (r.type === 'inbound-rtp'  && r.kind === 'video') recebidos += (r.bytesReceived || 0);
      if (r.type === 'candidate-pair' && r.state === 'succeeded') candidatoAtivo = r.nominated !== false;
      if (r.type === 'codec' && r.mimeType && r.mimeType.startsWith('video/')) codec = r.mimeType;
    });
    return {
      estadoConexao: pc.connectionState,
      estadoIce: pc.iceConnectionState,
      estadoSinalizacao: pc.signalingState,
      bytesVideoEnviados: enviados,
      bytesVideoRecebidos: recebidos,
      candidatoAtivo,
      codec,
    };
  });
}

// O <video> remoto está de fato PINTANDO quadros, ou é um elemento
// preto com srcObject preenchido? Um canvas lê o pixel de verdade.
async function remotoTemImagem(pg) {
  return pg.evaluate(() => {
    const v = document.getElementById('video-remoto');
    if (!v || !v.srcObject) return { temStream: false };
    const c = document.createElement('canvas');
    c.width = 64; c.height = 64;
    const cx = c.getContext('2d');
    try { cx.drawImage(v, 0, 0, 64, 64); } catch (e) { return { temStream: true, erroDesenho: String(e.message) }; }
    const d = cx.getImageData(0, 0, 64, 64).data;
    let soma = 0, distintos = new Set();
    for (let i = 0; i < d.length; i += 4) { soma += d[i] + d[i+1] + d[i+2]; distintos.add(`${d[i]},${d[i+1]},${d[i+2]}`); }
    return {
      temStream: true,
      largura: v.videoWidth, altura: v.videoHeight,
      tocando: !v.paused && v.readyState >= 2,
      // Tudo preto dá soma 0 e uma cor só. Vídeo de verdade tem variação.
      brilhoMedio: Math.round(soma / (64 * 64 * 3)),
      coresDistintas: distintos.size,
    };
  });
}

(async () => {
  const registro = [];
  const rel = { passos: [], ana: {}, bruno: {} };
  const navegador = await chromium.launch({ executablePath: process.env.CHROMIUM_BIN, args: ARGS });

  const ana = await abrir(navegador, 'token-ana', 'ana', registro);
  const bruno = await abrir(navegador, 'token-bruno', 'bruno', registro);
  await ana.waitForTimeout(3000);

  const passo = async (nome, fn) => {
    try { await fn(); rel.passos.push(`${nome}: ok`); return true; }
    catch (e) { rel.passos.push(`${nome}: FALHOU — ${String(e.message).split('\n')[0]}`); return false; }
  };

  // Com os DOIS já dentro, recarrego o diretório — que é o estado que
  // uma pessoa encontra ao abrir a tela quando o outro já está lá.
  await ana.reload({ waitUntil: 'domcontentloaded' });
  await bruno.reload({ waitUntil: 'domcontentloaded' });
  await ana.waitForTimeout(2500);

  // Os dois entraram? O gateway confirma com 'conectado'.
  rel.entrada = {
    ana: await ana.evaluate(() => document.body.innerText.slice(0, 200)),
    bruno: await bruno.evaluate(() => document.body.innerText.slice(0, 200)),
  };
  await ana.screenshot({ path: path.join(SAIDA, 'ch-1-ana-entrada.png') });
  await bruno.screenshot({ path: path.join(SAIDA, 'ch-1-bruno-entrada.png') });

  // Ana liga pro Bruno, pelo botão de VÍDEO do cartão dele.
  //
  // Clicar em 'text=Bruno' pega o <div> do nome, que não tem handler:
  // o passo "passava" e nenhuma chamada saía. Quarta vez nesta sessão
  // que o seletor acha o elemento vizinho do certo — a família de erro
  // mais teimosa que eu tenho.
  await passo('ana-liga-pro-bruno', async () => {
    const cartao = ana.locator('.pessoa-card', { hasText: 'Bruno' }).first();
    await cartao.waitFor({ timeout: 10000 });
    await cartao.locator('button[data-video="1"]').click();
  });
  await ana.waitForTimeout(2500);
  await ana.screenshot({ path: path.join(SAIDA, 'ch-2-ana-chamando.png') });
  await bruno.screenshot({ path: path.join(SAIDA, 'ch-2-bruno-tocando.png') });

  // Bruno atende. O botão é '✓', com a classe .btn-atender — não tem a
  // palavra "Atender" em lugar nenhum. Procurar pelo texto que eu
  // imaginei em vez do que está na tela foi a QUINTA vez nesta sessão
  // que o seletor errou o alvo. Ancorar na classe, que é o que o
  // produto declara.
  await passo('bruno-recebe-o-toque', async () => {
    await bruno.waitForSelector('#tela-recebendo:visible', { timeout: 15000 });
  });
  await bruno.screenshot({ path: path.join(SAIDA, 'ch-2b-bruno-tocando.png') });
  await passo('bruno-atende', async () => {
    await bruno.locator('.btn-atender').click({ timeout: 10000 });
  });

  // A negociação leva alguns segundos: SDP ida e volta, ICE, e só
  // depois os primeiros pacotes. Espero o ESTADO, não um relógio.
  await passo('a-conexao-fica-connected', async () => {
    await ana.waitForFunction(
      () => window.__pc && (window.__pc.connectionState === 'connected' || window.__pc.iceConnectionState === 'connected' || window.__pc.iceConnectionState === 'completed'),
      null, { timeout: 25000 },
    );
  });

  // Primeira leitura, depois uma segunda alguns segundos adiante: o que
  // importa não é o número, é ele CRESCER. Contador parado num valor
  // alto seria mídia que passou e travou.
  const a1 = await medirTrafego(ana), b1 = await medirTrafego(bruno);
  await ana.waitForTimeout(5000);
  const a2 = await medirTrafego(ana), b2 = await medirTrafego(bruno);

  rel.ana = { ...a2, bytesCresceram: (a2.bytesVideoEnviados || 0) > (a1.bytesVideoEnviados || 0) };
  rel.bruno = { ...b2, bytesCresceram: (b2.bytesVideoRecebidos || 0) > (b1.bytesVideoRecebidos || 0) };
  rel.imagemRemota = { ana: await remotoTemImagem(ana), bruno: await remotoTemImagem(bruno) };

  await ana.screenshot({ path: path.join(SAIDA, 'ch-3-ana-em-chamada.png') });
  await bruno.screenshot({ path: path.join(SAIDA, 'ch-3-bruno-em-chamada.png') });

  rel.socket = {
    ana: await ana.evaluate(() => ({ existe: !!window.io, conectado: !!(window.__sock && window.__sock.connected) })),
    bruno: await bruno.evaluate(() => ({ existe: !!window.io, conectado: !!(window.__sock && window.__sock.connected) })),
  };
  rel.registro = registro.filter((l) => /PAGEERROR|console.error|FALHOU:/.test(l));
  fs.writeFileSync(path.join(SAIDA, 'relatorio-chamada.json'), JSON.stringify(rel, null, 2));
  console.log(JSON.stringify(rel, null, 2));
  await navegador.close();
})();
