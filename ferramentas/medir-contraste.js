// Contraste de TODOS os temas, medido contra a PIOR superfície de cada um.
//
// A primeira versão media contra o bg. Estava otimista: nos temas escuros o
// painel é mais CLARO que o fundo, então texto sobre painel tem menos
// contraste, não mais. E no Holograma sol o card é mais escuro que o fundo.
// Medir contra o fundo é medir o caso fácil e chamar de resultado.
// Saída: uma linha por combinação, e no fim os totais. Código de saída 1 se
// qualquer par reprovar — é assim que a suíte o usa.
const fs = require('fs');
const src = fs.readFileSync(process.argv[2], 'utf8');
const ini = src.indexOf('const TEMAS_NOMEADOS = {');
const TEMAS = eval('(' + src.slice(ini + 'const TEMAS_NOMEADOS = '.length, src.indexOf('\n};', ini) + 2) + ')');
const hex2rgb = h => { const c=h.replace('#',''); return [0,2,4].map(i=>parseInt(c.substr(i,2),16)); };
const rgb2hex = r => '#'+r.map(v=>Math.max(0,Math.min(255,Math.round(v))).toString(16).padStart(2,'0')).join('');
const lum = h => { const v=hex2rgb(h).map(x=>{x/=255;return x<=0.03928?x/12.92:Math.pow((x+0.055)/1.055,2.4);}); return 0.2126*v[0]+0.7152*v[1]+0.0722*v[2]; };
const razao = (a,b) => { const [x,y]=[lum(a),lum(b)].sort((p,q)=>q-p); return (x+0.05)/(y+0.05); };
const sobre = (cor, fundo) => { const m=/rgba?\(([^)]+)\)/.exec(cor); if(!m) return cor;
  const [r,g,b,a=1]=m[1].split(',').map(Number), f=hex2rgb(fundo); return rgb2hex([r,g,b].map((v,i)=>v*a+f[i]*(1-a))); };

// A pior superfície: num tema claro, a mais escura; num escuro, a mais clara.
// É contra ela que o texto tem que fechar, porque é onde ele se lê pior.
function piorSuperficie(p, claro) {
  const cands = ['bg','panel','panelAlt','card','input']
    .filter(n => p[n]).map(n => sobre(p[n], p.bg));
  return cands.reduce((a, b) => (claro ? (lum(b) < lum(a) ? b : a) : (lum(b) > lum(a) ? b : a)));
}

const R = [];
for (const [chave, t] of Object.entries(TEMAS)) {
  for (const modo of ['sol','lua']) {
    const p = t[modo]; if (!p) continue;
    const claro = modo === 'sol';
    const sup = piorSuperficie(p, claro);
    const pares = [
      ['texto',  sobre(p.text, sup),  sup],
      ['muted',  sobre(p.muted, sup), sup],
      // Depois da mudança quem carrega o texto é o accentTexto. Onde ele
      // ainda não existe (arquivo antigo), cai no accent e a medida é a
      // mesma de antes — então o script serve pros dois estados.
      ['acento', sobre(p.accentTexto || p.accent, sup), sup],
      ['botão',  p.onAccent,          p.accent],
    ];
    R.push({ tema: t.nome, chave, modo, sup, pares: pares.map(([n,a,b]) => ({ n, r: razao(a,b) })) });
  }
}
let tot=0, ok=0;
for (const l of R) {
  const falhas = l.pares.filter(x => { tot++; if (x.r >= 4.5) { ok++; return false; } return true; });
  console.log(`${falhas.length ? 'REPROVA' : '  passa'}  ${(l.tema+' '+l.modo).padEnd(24)} pior=${l.sup}  ${falhas.map(f=>`${f.n} ${f.r.toFixed(2)}`).join(' · ')}`);
}
console.log(`\npares: ${tot} · passam: ${ok} · reprovam: ${tot-ok} · ${(ok/tot*100).toFixed(1)}%`);
console.log(`combinações: ${R.length} · limpas: ${R.filter(l=>l.pares.every(x=>x.r>=4.5)).length}`);
if (tot - ok > 0) process.exit(1);
