// Servidor IMAP FALSO para os testes dos agentes de triagem. Fala o mínimo do
// protocolo (LOGIN, SELECT, UID SEARCH UNSEEN, UID FETCH com literais, LOGOUT)
// no formato que um servidor real usa, e GRAVA cada comando recebido no log
// para o teste provar que o cliente só LÊ (BODY.PEEK, nunca STORE/EXPUNGE).
// NÃO é o Gmail: prova o cliente contra o protocolo, não contra o provedor.
//
// Uso: node imap_falso.js <porta> <mensagens.json> <log.txt>
const net = require('net');
const fs = require('fs');
const [porta, arqMsgs, arqLog] = process.argv.slice(2);
const USER = 'caixa@exemplo.com', PASS = 'senhadeapp';
const msgs = JSON.parse(fs.readFileSync(arqMsgs, 'utf8'));
const log = (l) => fs.appendFileSync(arqLog, l.split(PASS).join('***') + '\n');
const literal = (s) => `{${Buffer.byteLength(s)}}\r\n${s}`;
function tratar(sock, linha) {
  log(linha);
  const m = /^(\S+) (\S+)(?: (.*))?$/.exec(linha);
  if (!m) return;
  const [, tag, cmd, resto = ''] = m;
  const c = cmd.toUpperCase();
  if (c === 'LOGIN') {
    const q = [...resto.matchAll(/"((?:[^"\\]|\\.)*)"/g)].map((x) => x[1].replace(/\\(.)/g, '$1'));
    return sock.write(q[0] === USER && q[1] === PASS ? `${tag} OK LOGIN completed\r\n` : `${tag} NO [AUTHENTICATIONFAILED] Invalid credentials\r\n`);
  }
  if (c === 'SELECT') return sock.write(`* ${msgs.length} EXISTS\r\n* OK [UIDVALIDITY 1] ok\r\n${tag} OK [READ-WRITE] SELECT completed\r\n`);
  if (c === 'LOGOUT') { sock.write(`* BYE\r\n${tag} OK LOGOUT completed\r\n`); return sock.end(); }
  if (c === 'UID') {
    const [sub, ...r] = resto.split(' ');
    if (sub.toUpperCase() === 'SEARCH') {
      const uids = msgs.filter((x) => !x.seen).map((x) => x.uid);
      return sock.write(`* SEARCH ${uids.join(' ')}\r\n${tag} OK SEARCH completed\r\n`);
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
