// Servidor IMAP FALSO para os testes dos agentes de triagem. Fala o mínimo do
// protocolo (LOGIN, SELECT, UID SEARCH UNSEEN, UID FETCH com literais, LOGOUT)
// no formato que um servidor real usa, e GRAVA cada comando recebido no log
// para o teste provar que o cliente só LÊ (BODY.PEEK, nunca STORE/EXPUNGE).
// NÃO é o Gmail: prova o cliente contra o protocolo, não contra o provedor.
//
// Uso: node imap_falso.js <porta> <mensagens.json> <log.txt>
// mensagens.json: uma lista (= INBOX) ou { "INBOX": [...], "[Gmail]/Sent Mail": [...] }.
const net = require('net');
const fs = require('fs');
const [porta, arqMsgs, arqLog] = process.argv.slice(2);
const USER = 'caixa@exemplo.com', PASS = 'senhadeapp';
const lido = JSON.parse(fs.readFileSync(arqMsgs, 'utf8'));
const pastas = Array.isArray(lido) ? { INBOX: lido } : lido;
const log = (l) => fs.appendFileSync(arqLog, l.split(PASS).join('***') + '\n');
const literal = (s) => `{${Buffer.byteLength(s)}}\r\n${s}`;
function tratar(sock, linha) {
  log(linha);
  const msgs = pastas[sock.pasta || 'INBOX'] || [];
  const m = /^(\S+) (\S+)(?: (.*))?$/.exec(linha);
  if (!m) return;
  const [, tag, cmd, resto = ''] = m;
  const c = cmd.toUpperCase();
  if (c === 'LOGIN') {
    const q = [...resto.matchAll(/"((?:[^"\\]|\\.)*)"/g)].map((x) => x[1].replace(/\\(.)/g, '$1'));
    return sock.write(q[0] === USER && q[1] === PASS ? `${tag} OK LOGIN completed\r\n` : `${tag} NO [AUTHENTICATIONFAILED] Invalid credentials\r\n`);
  }
  if (c === 'SELECT' || c === 'EXAMINE') {
    const nome = ((/^"((?:[^"\\]|\\.)*)"/.exec(resto.trim()) || [])[1] || resto.trim()).replace(/\\(.)/g, '$1');
    if (!pastas[nome]) return sock.write(`${tag} NO [NONEXISTENT] pasta inexistente\r\n`);
    sock.pasta = nome;
    const n = pastas[nome].length;
    return sock.write(`* ${n} EXISTS\r\n* OK [UIDVALIDITY 1] ok\r\n${tag} OK [${c === 'SELECT' ? 'READ-WRITE' : 'READ-ONLY'}] ${c} completed\r\n`);
  }
  if (c === 'LOGOUT') { sock.write(`* BYE\r\n${tag} OK LOGOUT completed\r\n`); return sock.end(); }
  if (c === 'UID') {
    const [sub, ...r] = resto.split(' ');
    if (sub.toUpperCase() === 'SEARCH') {
      const todos = /\bALL\b/i.test(r.join(' '));
      const uids = msgs.filter((x) => todos || !x.seen).map((x) => x.uid);
      return sock.write(`* SEARCH ${uids.join(' ')}\r\n${tag} OK SEARCH completed\r\n`);
    }
    if (sub.toUpperCase() === 'FETCH' && /RFC822\.SIZE/.test(r.join(' '))) {
      const lista = r[0].split(',').map((n) => parseInt(n, 10));
      const linhas = lista.map((u, i) => { const x = msgs.find((y) => y.uid === u); return x ? `* ${i + 1} FETCH (UID ${u} RFC822.SIZE ${x.size || (x.raw ? x.raw.length : 1000)})\r\n` : ''; }).join('');
      return sock.write(`${linhas}${tag} OK FETCH completed\r\n`);
    }
    if (sub.toUpperCase() === 'FETCH' && /BODY\.PEEK\[\]/.test(r.join(' '))) {
      const x = msgs.find((y) => y.uid === parseInt(r[0], 10));
      if (!x || !x.raw) return sock.write(`${tag} NO no such message\r\n`);
      return sock.write(`* 1 FETCH (UID ${x.uid} BODY[] ${literal(x.raw)})\r\n${tag} OK FETCH completed\r\n`);
    }
    if (sub.toUpperCase() === 'FETCH') {
      const uid = parseInt(r[0], 10);
      const x = msgs.find((y) => y.uid === uid);
      if (!x) return sock.write(`${tag} NO no such message\r\n`);
      const cab = `From: ${x.from}\r\nSubject: ${x.subject}\r\nDate: ${x.date}\r\nMessage-ID: ${x.messageId}\r\n\r\n`;
      return sock.write(`* 1 FETCH (UID ${uid} BODY[HEADER.FIELDS (FROM SUBJECT DATE MESSAGE-ID)] ${literal(cab)} BODY[TEXT]<0> ${literal(x.body)})\r\n${tag} OK FETCH completed\r\n`);
    }
  }
  sock.write(`${tag} BAD comando não suportado\r\n`);
}
net.createServer((sock) => {
  sock.write('* OK IMAP falso pronto\r\n');
  let buf = '';
  sock.on('data', (d) => { buf += d; let i; while ((i = buf.indexOf('\r\n')) >= 0) { const l = buf.slice(0, i); buf = buf.slice(i + 2); tratar(sock, l); } });
  sock.on('error', () => {});
}).listen(parseInt(porta, 10), '127.0.0.1', () => console.log('pronto'));
