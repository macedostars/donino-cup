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
const Babel = require('@babel/standalone');

const entrada = process.argv[2], saida = process.argv[3];
const html = fs.readFileSync(entrada, 'utf8');

const re = /<script type="text\/babel"([^>]*)>([\s\S]*?)<\/script>/;
const m = html.match(re);
if (!m) { console.error('ERRO: bloco text/babel não encontrado em ' + entrada); process.exit(1); }

// compact:false é obrigatório, não gosto pessoal. O padrão do Babel é
// 'auto': acima de 500KB de entrada ele passa a gerar saída compactada
// sozinho. O fonte cruzou esse limite quando a exclusão de conta entrou, e
// o compilado despencou de ~560KB pra ~447KB de um build pro outro — sem
// nenhuma linha ter sido removida. Como a conferência de deploy aqui é
// comparar o tamanho do arquivo no cPanel contra o manifesto, um formato
// que muda sozinho conforme o fonte cresce transforma a única verificação
// confiável que existe em alarme falso. Fixado, o tamanho só muda quando o
// código muda.
const out = Babel.transform(m[2], { presets: [['react', { runtime: 'classic' }]], filename: 'app.jsx', compact: false });

const bloco = '<script>\ndocument.addEventListener("DOMContentLoaded", function () {\n'
            + out.code
            + '\n});\n</script>';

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
if (erros.length) { console.error('FALHOU:\n  ' + erros.join('\n  ')); process.exit(1); }

console.log('compilado:', novo.length, 'bytes');
console.log('React.createElement:', (novo.match(/React\.createElement/g) || []).length);
console.log('conferências: todas passaram');
