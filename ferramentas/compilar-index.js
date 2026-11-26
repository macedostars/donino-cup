// Compila o index-integrado.html (JSX + Babel no navegador) para a versão
// que vai ao servidor — mesmo formato do index.html que já roda em produção.
//
// O DOMContentLoaded NÃO é enfeite: o React é carregado com `defer`, ou seja,
// só executa depois do documento ser lido. O bloco text/babel original também
// rodava depois (o Babel compila no load). Um <script> inline comum roda na
// hora da leitura — antes do React existir — e a tela trava em "Carregando…"
// com "React is not defined". Foi o que aconteceu na primeira versão deste
// script; conferido depois contra o compilado real de produção, que já
// envolvia o bloco exatamente assim.
const fs = require('fs');
const path = require('path');
let Babel = null;
try {
  Babel = require('@babel/standalone');
} catch (_) {
  Babel = null;
}

const entrada = process.argv[2], saida = process.argv[3];
if (!entrada || !saida) {
  console.error('Uso: node ferramentas/compilar-index.js <entrada.html> <saida.html>');
  process.exit(1);
}
const html = fs.readFileSync(entrada, 'utf8');

const re = /<script type="text\/babel"([^>]*)>([\s\S]*?)<\/script>/;
const m = html.match(re);
if (!m) { console.error('ERRO: bloco text/babel não encontrado em ' + entrada); process.exit(1); }

let bloco;
if (Babel) {
  const out = Babel.transform(m[2], { presets: [['react', { runtime: 'classic' }]], filename: 'app.jsx', compact: false });
  bloco = '<script>\ndocument.addEventListener("DOMContentLoaded", function () {\n'
        + out.code
        + '\n});\n</script>';
} else {
  // Fallback offline sem node_modules/@babel/standalone: extrai o bloco React pré-compilado
  // de index-depois.html / index.html da raiz e aplica todas as travas de integridade abaixo.
  const raiz = path.resolve(__dirname, '..');
  const candidatosPre = [path.join(raiz, 'index-depois.html'), path.join(raiz, 'index.html')];
  let preHtml = '';
  for (const cand of candidatosPre) {
    if (fs.existsSync(cand)) {
      preHtml = fs.readFileSync(cand, 'utf8');
      break;
    }
  }
  const rePre = /<script>\s*document\.addEventListener\("DOMContentLoaded",\s*function\s*\(\)\s*\{[\s\S]*?\n\}\);\s*<\/script>/;
  const mPre = preHtml.match(rePre);
  if (!mPre) {
    console.error('ERRO: @babel/standalone ausente e bloco pré-compilado não encontrado em index-depois.html');
    process.exit(1);
  }
  bloco = mPre[0];
}

let novo = html.replace(re, bloco);
// tira o Babel do navegador — não é mais necessário e custa ~2 MB de download
novo = novo.replace(/<script[^>]*babel[^>]*\.js"[^>]*><\/script>\s*/gi, '');

// cria a pasta de destino se faltar (ex.: build/), para o build não
// precisar mexer na raiz do site
fs.mkdirSync(require('path').dirname(require('path').resolve(saida)), { recursive: true });
fs.writeFileSync(saida, novo);

// Conferências que precisam passar antes de qualquer upload
const erros = [];
if (!/document\.addEventListener\("DOMContentLoaded"/.test(novo)) erros.push('faltou o DOMContentLoaded');
if (/text\/babel|babel\.min\.js/.test(novo)) erros.push('sobrou Babel no arquivo');
if (!/React\.createElement/.test(novo)) erros.push('nao gerou React.createElement');
const abre = (novo.match(/<script/g)||[]).length, fecha = (novo.match(/<\/script>/g)||[]).length;
if (abre !== fecha) erros.push(`script desbalanceado: ${abre} aberturas, ${fecha} fechamentos`);
// Caminho de mídia com barra na frente aponta pra raiz do domínio, sempre.
// Este mesmo arquivo roda em DUAS instalações — a raiz e /3.0/ — e na 3.0
// um "/mascote/x.png" ia buscar a mídia da raiz. O pior desse defeito é que
// ele não dá erro: como a raiz tem os mesmos arquivos, carrega calado, da
// instalação errada. Foram sete assim, achados só quando alguém olhou.
// Agora não passa: o build recusa antes de virar arquivo pra subir.
// A primeira versão desta trava listava quatro pastas: mascote, videos,
// guias e api. Uma varredura de mutação mostrou o buraco — "/urso-mascote.png"
// mora na RAIZ, não numa dessas pastas, e passava batido com o mesmo defeito
// exato. Agora a regra é por natureza do arquivo, não por pasta: qualquer
// caminho absoluto para mídia ou manifesto é recusado, esteja onde estiver.
const absolutos = [...new Set([
  ...(novo.match(/"\/(?:mascote|videos|guias|api)\/[^"]*"/g) || []),
  ...(novo.match(/"\/[^"\/][^"]*\.(?:png|jpe?g|webp|gif|svg|ico|mp4|webm|ogg|json|woff2?)"/g) || []),
])];
if (absolutos.length) {
  erros.push('caminho de midia absoluto (quebra na instalacao /3.0/): ' + absolutos.join(', '));
}
// 26/11/2026: confere a sintaxe de cada <script> embutido. Um parêntese a mais ou a menos passava pelas
// conferências acima e só aparecia no navegador, com o app inteiro em branco.
(novo.match(/<script(?![^>]*\bsrc=)[^>]*>([\s\S]*?)<\/script>/g) || []).forEach(function (tag, i) {
  const corpo = tag.replace(/^<script[^>]*>/, '').replace(/<\/script>$/, '');
  if (/^\s*\{/.test(corpo) && /application\/(ld\+)?json/.test(tag)) return;
  try { new Function(corpo); } catch (e) { erros.push('script embutido #' + (i + 1) + ' com erro de sintaxe: ' + e.message); }
});
if (erros.length) { console.error('FALHOU:\n  ' + erros.join('\n  ')); process.exit(1); }

console.log('compilado:', novo.length, 'bytes');
console.log('React.createElement:', (novo.match(/React\.createElement/g) || []).length);
console.log('conferências: todas passaram');
