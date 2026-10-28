// Serviços FALSOS para os testes do vigia e do piloto do dia: uma loja
// WooCommerce, o servidor de câmeras (Stars Polaris/VMS), e dois endpoints
// simples para Make.com e Bling. O estado vem de um arquivo JSON relido a cada
// pedido, então o teste liga e desliga serviços sem reiniciar nada.
//
// Uso: node servicos_falsos.js <porta> <estado.json> <log.txt>
//   estado: { woo: 200|500|401, cameras: [true,false,...] | null (=derrubado, 503),
//             make: 200, bling: 401, meta: 200|400 (resposta do envio de WhatsApp),
//             agenda: { status, tipo, corpo } (calendário em /agenda.ics),
//             concorrentes: { <id>: { html, status, tipo, location, gigante } } (páginas em /concorrente/<id>),
//             llm: 200|500|401|402 (API de mensagens da Anthropic), llm_texto: "texto devolvido" }
const http = require('http');
const fs = require('fs');
const [porta, arqEstado, arqLog] = process.argv.slice(2);
const estado = () => JSON.parse(fs.readFileSync(arqEstado, 'utf8'));
const json = (res, code, obj) => { res.writeHead(code, { 'Content-Type': 'application/json' }); res.end(JSON.stringify(obj)); };
http.createServer((req, res) => {
  const u = new URL(req.url, 'http://x');
  fs.appendFileSync(arqLog, `${req.method} ${u.pathname}\n`);
  const e = estado();
  // WhatsApp Cloud API (Meta): POST /v21.0/<phone_id>/messages. Grava o corpo e o cabeçalho
  // de autorização para o teste conferir DESTINO, TEXTO e que o token vai no lugar certo.
  if (req.method === 'POST' && /^\/v21\.0\/[^/]+\/messages$/.test(u.pathname)) {
    let corpo = '';
    req.on('data', (d) => { corpo += d; });
    req.on('end', () => {
      fs.appendFileSync(arqLog, `META_ENVIO auth=${req.headers.authorization || '-'} corpo=${corpo}\n`);
      const meta = e.meta === undefined ? 200 : e.meta;
      if (meta !== 200) return json(res, meta, { error: { message: 'recusado de teste' } });
      json(res, 200, { messaging_product: 'whatsapp', messages: [{ id: 'wamid.OUT' + Date.now() }] });
    });
    return;
  }
  // API de mensagens (Anthropic): POST /v1/messages. Grava o pedido inteiro (uma linha, JSON) e se
  // a chave chegou no cabeçalho certo, para o teste conferir o que o modelo RECEBE.
  if (req.method === 'POST' && u.pathname === '/v1/messages') {
    let corpo = '';
    req.on('data', (d) => { corpo += d; });
    req.on('end', () => {
      fs.appendFileSync(arqLog, `LLM_PEDIDO chave=${req.headers['x-api-key'] === 'chave-de-teste-nunca-usada' ? 'ok' : 'errada'} corpo=${corpo}\n`);
      const llm = e.llm === undefined ? 200 : e.llm;
      if (llm !== 200) return json(res, llm, { type: 'error', error: { type: 'api_error', message: 'recusado de teste' } });
      json(res, 200, { id: 'msg_falsa', type: 'message', role: 'assistant', content: [{ type: 'text', text: e.llm_texto === undefined ? 'Olá! Recebi a sua mensagem.' : e.llm_texto }], stop_reason: 'end_turn' });
    });
    return;
  }
  // Calendário iCal: GET /agenda.ics, descrito no estado.
  if (req.method === 'GET' && u.pathname === '/agenda.ics') {
    const a = e.agenda || {};
    res.writeHead(a.status || 200, { 'Content-Type': a.tipo || 'text/calendar; charset=utf-8' });
    return res.end(a.corpo || '');
  }
  // Páginas de "concorrentes": GET /concorrente/<id>, descritas no estado.
  if (req.method === 'GET' && /^\/concorrente\/[^/]+$/.test(u.pathname)) {
    const c = (e.concorrentes || {})[u.pathname.split('/')[2]];
    if (!c) return json(res, 404, {});
    if (c.location) { res.writeHead(c.status || 302, { Location: c.location }); return res.end(); }
    res.writeHead(c.status || 200, { 'Content-Type': c.tipo || 'text/html; charset=utf-8' });
    return res.end(c.gigante ? '<html><body>' + 'x'.repeat(1700000) + '</body></html>' : (c.html || ''));
  }
  if (u.pathname === '/wp-json/wc/v3/products') return json(res, e.woo, e.woo === 200 ? [] : { message: 'erro de teste' });
  if (u.pathname === '/wp-json/wc/v3/orders') {
    if (e.woo !== 200) return json(res, e.woo, { message: 'erro de teste' });
    const h = (hrs) => new Date(Date.now() - hrs * 3600e3).toISOString();
    return json(res, 200, (e.pedidos_woo || []).map((p, i) => ({ id: 100 + i, number: String(100 + i), status: p.status, total: '99.90', currency: 'BRL', date_created: h(p.horas), billing: { email: 'c@x.com' } })));
  }
  if (u.pathname === '/auth/login' && req.method === 'POST') return e.cameras === null ? json(res, 503, {}) : json(res, 200, { token: 'token-falso' });
  if (u.pathname === '/cameras') return e.cameras === null ? json(res, 503, {}) : json(res, 200, e.cameras.map((a, i) => ({ id: i + 1, active: a })));
  if (u.pathname === '/make') return json(res, e.make, { ok: true });
  if (u.pathname === '/bling') return json(res, e.bling, { ok: true });
  json(res, 404, {});
}).listen(parseInt(porta, 10), '127.0.0.1', () => console.log('pronto'));
