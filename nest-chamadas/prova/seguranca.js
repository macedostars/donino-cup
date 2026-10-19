// Prova de segurança e de ciclo do nest-chamadas, com clientes Socket.IO
// de verdade contra o gateway REAL (os cinco fontes do repositório,
// compilados sem alteração) e um polaris.php de mentira com 4 pessoas.
//
// Mede o que a prova de 15/09 (dois navegadores, mídia de verdade) não
// mediu: quem NÃO deveria entrar, e quem NÃO deveria interferir.
const { io } = require('socket.io-client');
const crypto = require('crypto');

const URL = process.env.URL_CHAMADAS || 'http://127.0.0.1:2705/chamadas';
const SEGREDO = process.env.POLARIS_CHAMADAS_HMAC_SECRET;

let total = 0;
let falhas = 0;
function confere(oque, esperado, obtido) {
  total++;
  if (JSON.stringify(esperado) === JSON.stringify(obtido)) console.log('  ok   ' + oque);
  else { falhas++; console.log(`  FALHA ${oque} — esperava ${JSON.stringify(esperado)}, veio ${JSON.stringify(obtido)}`); }
}

const abertos = [];
function conectar(auth) {
  const s = io(URL, { auth, transports: ['websocket'], reconnection: false, forceNew: true });
  s.log = [];
  s.onAny((ev, dados) => s.log.push([ev, dados]));
  s.on('disconnect', (motivo) => s.log.push(['disconnect', motivo]));
  abertos.push(s);
  return s;
}
const pausa = (ms) => new Promise((r) => setTimeout(r, ms));
function esperar(s, ev, ms = 3000) {
  return new Promise((res) => {
    const t = setTimeout(() => res(null), ms);
    s.once(ev, (d) => { clearTimeout(t); res(d === undefined ? true : d); });
  });
}
// Espera o evento aparecer no registro do socket. Ouvir com once() depois
// de outro await perde o evento que chega no meio (o 'disconnect' vem
// colado no 'erro'); o registro guarda tudo desde a criação.
async function noLog(s, ev, ms = 3000) {
  const t0 = Date.now();
  while (Date.now() - t0 < ms) {
    const achado = s.log.find(([e]) => e === ev);
    if (achado) return achado[1] === undefined ? true : achado[1];
    await pausa(25);
  }
  return null;
}
// Quantas vezes o evento chegou depois da marca (para provar que NÃO chegou).
function chegouDepois(s, marca, ev) { return s.log.slice(marca).filter(([e]) => e === ev).length; }
async function entrar(token) {
  const s = conectar({ token });
  const d = await esperar(s, 'conectado');
  if (!d) throw new Error('não conectou com ' + token);
  return s;
}
function tokenChamada(p, segredo = SEGREDO) {
  const b64 = Buffer.from(JSON.stringify(p)).toString('base64');
  return b64 + '.' + crypto.createHmac('sha256', segredo).update(b64).digest('hex');
}
const agora = () => Math.floor(Date.now() / 1000);
const sala = (n) => `polaris_teste_${n}_${crypto.randomBytes(6).toString('hex')}`;

// Liga, atende e confere que os dois estão na conversa. Devolve a sala.
async function emChamada(a, b, slugA, slugB) {
  const S = sala(slugA + slugB);
  a.emit('chamar', { destinoSlug: slugB, sala: S, video: true });
  await esperar(b, 'chamada-recebida');
  b.emit('aceitar', { sala: S, paraSlug: slugA });
  await esperar(a, 'chamada-aceita');
  return S;
}

(async () => {
  console.log('=== 1. Autenticação: sem credencial válida, ninguém entra ===');
  for (const [nome, auth] of [
    ['sem credencial nenhuma', {}],
    ['token inválido', { token: 'token-que-nao-existe' }],
    ['link de toque com assinatura falsa', { tokenChamada: tokenChamada({ origem: 'ana', destino: 'carla', sala: 'x', exp: agora() + 600 }, 'outro-segredo') }],
    ['link de toque vencido', { tokenChamada: tokenChamada({ origem: 'ana', destino: 'carla', sala: 'x', exp: agora() - 1 }) }],
    ['link de toque de outra sala', { tokenChamada: tokenChamada({ origem: 'ana', destino: 'carla', sala: 'sala-certa', exp: agora() + 600 }), sala: 'outra-sala' }],
  ]) {
    const s = conectar(auth);
    const erro = await noLog(s, 'erro');
    const motivo = await noLog(s, 'disconnect');
    confere(`${nome}: recusado e desconectado pelo servidor`, ['recusado', 'io server disconnect'], [erro ? 'recusado' : 'aceito', motivo]);
    confere(`${nome}: nunca recebe "conectado"`, 0, chegouDepois(s, 0, 'conectado'));
  }
  const ana = await entrar('token-ana');
  confere('token válido entra com a identidade do PHP', 'ana', ana.log.find(([e]) => e === 'conectado')[1].slug);
  const viaLink = conectar({ tokenChamada: tokenChamada({ origem: 'ana', nome_origem: 'Ana', destino: 'davi', sala: 'sala-do-link', exp: agora() + 600 }), sala: 'sala-do-link' });
  const dl = await esperar(viaLink, 'conectado');
  confere('link de toque válido entra como o DESTINO da chamada', 'davi', dl && dl.slug);
  viaLink.disconnect();

  console.log('\n=== 2. O ciclo completo: chamar → aceitar → oferta → resposta → ICE → desligar ===');
  const bruno = await entrar('token-bruno');
  const S = sala('ab');
  ana.emit('chamar', { destinoSlug: 'bruno', sala: S, video: true });
  const rec = await esperar(bruno, 'chamada-recebida');
  confere('Bruno recebe o convite da Ana, na sala certa', ['ana', S], [rec && rec.deSlug, rec && rec.sala]);
  bruno.emit('aceitar', { sala: S, paraSlug: 'ana' });
  const ac = await esperar(ana, 'chamada-aceita');
  confere('Ana fica sabendo que foi aceita', S, ac && ac.sala);
  ana.emit('oferta', { sala: S, sdp: { type: 'offer', sdp: 'v=0 oferta-da-ana' } });
  const of = await esperar(bruno, 'oferta');
  confere('a oferta (SDP) chega intacta no Bruno', 'v=0 oferta-da-ana', of && of.sdp && of.sdp.sdp);
  bruno.emit('resposta', { sala: S, sdp: { type: 'answer', sdp: 'v=0 resposta-do-bruno' } });
  const re = await esperar(ana, 'resposta');
  confere('a resposta chega intacta na Ana', 'v=0 resposta-do-bruno', re && re.sdp && re.sdp.sdp);
  ana.emit('ice-candidate', { sala: S, candidate: { candidate: 'candidate:1 1 udp 1 10.0.0.1 5000 typ host' } });
  bruno.emit('ice-candidate', { sala: S, candidate: { candidate: 'candidate:2 1 udp 1 10.0.0.2 6000 typ host' } });
  const iceB = await esperar(bruno, 'ice-candidate');
  const iceA = await esperar(ana, 'ice-candidate');
  confere('os candidatos ICE cruzam nos dois sentidos', ['10.0.0.1', '10.0.0.2'], [iceB && iceB.candidate.candidate.split(' ')[4], iceA && iceA.candidate.candidate.split(' ')[4]]);
  ana.emit('desligar', { sala: S });
  const enc = await esperar(bruno, 'chamada-encerrada');
  confere('desligar avisa o outro lado', 'ana', enc && enc.deSlug);
  const S2 = sala('recusa');
  ana.emit('chamar', { destinoSlug: 'bruno', sala: S2, video: false });
  await esperar(bruno, 'chamada-recebida');
  bruno.emit('recusar', { paraSlug: 'ana', sala: S2 });
  confere('recusar avisa quem ligou', S2, ((await esperar(ana, 'chamada-recusada')) || {}).sala);
  ana.emit('chamar', { destinoSlug: 'ninguem-online', sala: sala('aus'), video: true });
  confere('ligar para quem não está conectado avisa "destino_ausente"', 'ninguem-online', ((await esperar(ana, 'destino_ausente')) || {}).destinoSlug);

  console.log('\n=== 3. Uma pessoa não entra nem interfere na chamada de outra dupla ===');
  const carla = await entrar('token-carla');
  const davi = await entrar('token-davi');
  const S3 = await emChamada(ana, bruno, 'ana', 'bruno');
  let mA = ana.log.length, mB = bruno.log.length;
  carla.emit('oferta', { sala: S3, sdp: { type: 'offer', sdp: 'v=0 intrusa' } });
  carla.emit('ice-candidate', { sala: S3, candidate: { candidate: 'candidate:9 1 udp 1 6.6.6.6 9 typ host' } });
  carla.emit('desligar', { sala: S3 });
  await pausa(700);
  confere('sem convite, a Carla não consegue mandar oferta, ICE nem desligar para a dupla', [0, 0, 0], [chegouDepois(bruno, mB, 'oferta'), chegouDepois(ana, mA, 'ice-candidate') + chegouDepois(bruno, mB, 'ice-candidate'), chegouDepois(ana, mA, 'chamada-encerrada') + chegouDepois(bruno, mB, 'chamada-encerrada')]);
  carla.emit('aceitar', { sala: S3, paraSlug: 'ana' });
  confere('a Carla não consegue "atender" a chamada que era do Bruno', true, !!(await esperar(carla, 'erro')));

  // Pior caso: a Carla sabe o nome da sala (não deveria — o PHP sorteia 48
  // bits). Ela liga para um terceiro, o Davi, usando a sala da dupla.
  mA = ana.log.length; mB = bruno.log.length;
  carla.emit('chamar', { destinoSlug: 'davi', sala: S3, video: true });
  await esperar(davi, 'chamada-recebida');
  carla.emit('oferta', { sala: S3, sdp: { type: 'offer', sdp: 'v=0 intrusa-com-a-sala' } });
  carla.emit('desligar', { sala: S3 });
  await pausa(700);
  confere('mesmo sabendo o nome da sala, a Carla não injeta oferta na dupla', 0, chegouDepois(bruno, mB, 'oferta') + chegouDepois(ana, mA, 'oferta'));
  confere('nem derruba a chamada da dupla com um "desligar"', 0, chegouDepois(bruno, mB, 'chamada-encerrada') + chegouDepois(ana, mA, 'chamada-encerrada'));

  // Ocupado: a Carla liga para o Bruno no meio da conversa dele com a Ana.
  mA = ana.log.length; mB = bruno.log.length;
  const mC = carla.log.length;
  carla.emit('chamar', { destinoSlug: 'bruno', sala: sala('cb'), video: true });
  await pausa(700);
  confere('ligar para quem está em chamada não atropela a conversa dele', 0, chegouDepois(bruno, mB, 'chamada-recebida'));
  confere('e quem ligou fica sabendo que a pessoa está ocupada', 1, chegouDepois(carla, mC, 'destino_ocupado'));
  bruno.emit('desligar', { sala: S3 });
  const fim = await esperar(ana, 'chamada-encerrada', 1500);
  confere('depois disso, o Bruno ainda consegue desligar a conversa com a Ana', 'bruno', fim && fim.deSlug);
  mB = bruno.log.length;
  carla.emit('chamar', { destinoSlug: 'bruno', sala: sala('cb2'), video: true });
  confere('e, desligado, o Bruno volta a receber chamadas', 'carla', ((await esperar(bruno, 'chamada-recebida', 1500)) || {}).deSlug);

  console.log('\n=== 4. A janela antes da autenticação ===');
  // O PHP de verdade está na HostGator: responder leva centenas de ms.
  // Aqui ele leva 1,2 s para dizer que o token é inválido.
  mB = bruno.log.length;
  const mD = davi.log.length;
  const intruso = conectar({ token: 'token-lento-invalido' });
  await esperar(intruso, 'connect');
  intruso.emit('chamar', { destinoSlug: 'davi', sala: 'sala-de-spam', video: true });
  intruso.emit('chamar', { destinoSlug: 'bruno', sala: 'sala-de-spam-2', video: true });
  const erroIntruso = await esperar(intruso, 'erro', 3000);
  confere('o token inválido acaba recusado', true, !!erroIntruso);
  confere('mas, enquanto o PHP não respondia, ele NÃO conseguiu tocar no Davi nem no Bruno', 0, chegouDepois(davi, mD, 'chamada-recebida') + chegouDepois(bruno, mB, 'chamada-recebida'));

  console.log('\n=== 5. O toque por WhatsApp: quem estava fora entra pelo link e a chamada completa ===');
  const S5 = sala('link');
  ana.emit('chamar', { destinoSlug: 'fabio', sala: S5, video: true });
  confere('Fábio está fora do app: quem ligou recebe "destino_ausente"', 'fabio', ((await esperar(ana, 'destino_ausente')) || {}).destinoSlug);
  const fabio = conectar({ tokenChamada: tokenChamada({ origem: 'ana', nome_origem: 'Ana', destino: 'fabio', sala: S5, exp: agora() + 600 }), sala: S5 });
  const acLink = await esperar(ana, 'chamada-aceita', 2000);
  confere('o Fábio entra pelo link do WhatsApp e a Ana fica sabendo', S5, acLink && acLink.sala);
  ana.emit('oferta', { sala: S5, sdp: { type: 'offer', sdp: 'v=0 oferta-pelo-link' } });
  const ofLink = await esperar(fabio, 'oferta', 2000);
  confere('e a oferta da Ana chega no Fábio', 'v=0 oferta-pelo-link', ofLink && ofLink.sdp && ofLink.sdp.sdp);
  ana.emit('desligar', { sala: S5 });
  await esperar(fabio, 'chamada-encerrada', 1500);

  console.log('\n=== 6. Desistir antes de atenderem ===');
  const S6 = sala('desiste');
  ana.emit('chamar', { destinoSlug: 'bruno', sala: S6, video: true });
  await esperar(bruno, 'chamada-recebida');
  let mA6 = ana.log.length;
  ana.emit('desligar', { sala: S6 });
  confere('a Ana desiste: o telefone do Bruno para de tocar', 'ana', ((await esperar(bruno, 'chamada-encerrada', 1500)) || {}).deSlug);
  bruno.emit('aceitar', { sala: S6, paraSlug: 'ana' });
  await pausa(600);
  confere('e, se o Bruno atender depois, a câmera da Ana NÃO liga (nada de "chamada-aceita")', 0, chegouDepois(ana, mA6, 'chamada-aceita'));
  const S7 = sala('desiste-link');
  ana.emit('chamar', { destinoSlug: 'gil', sala: S7, video: true });
  await esperar(ana, 'destino_ausente');
  mA6 = ana.log.length;
  ana.emit('desligar', { sala: S7 });
  await pausa(300);
  const gil = conectar({ tokenChamada: tokenChamada({ origem: 'ana', nome_origem: 'Ana', destino: 'gil', sala: S7, exp: agora() + 600 }), sala: S7 });
  const voltou = await noLog(gil, 'chamada-encerrada', 1500);
  confere('nem quando a pessoa entra pelo link depois que a Ana desistiu', 0, chegouDepois(ana, mA6, 'chamada-aceita'));
  confere('e quem entrou pelo link volta para a lista, em vez de ficar em "Conectando…"', 'ana', voltou && voltou.deSlug);
  carla.emit('chamar', { destinoSlug: 'gil', sala: sala('cg'), video: true });
  confere('e não fica preso como ocupado: a Carla consegue ligar para ele', 'carla', ((await esperar(gil, 'chamada-recebida', 1500)) || {}).deSlug);

  console.log('');
  console.log(falhas === 0 ? `PASS - Chamadas: segurança e ciclo (Total: ${total} checks, 0 failed.)` : `FAIL - Chamadas: segurança e ciclo (Total: ${total} checks, ${falhas} failed.)`);
  for (const s of abertos) s.disconnect();
  process.exit(falhas ? 1 : 0);
})().catch((e) => { console.error('ERRO NA PROVA:', e.message); process.exit(2); });
