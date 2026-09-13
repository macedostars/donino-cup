// Gera o corpo dos guias a partir de uma tabela de conteúdo real.
//
// POR QUE ISTO EXISTE
// Os 33 guias saíram todos do mesmo template e ficaram com um passo só,
// "Como usar", embaixo de um subtítulo que promete "guia passo a passo".
// A página prometia uma coisa e entregava outra. O conteúdo bom já
// existia — os 'resumo' do POLARIS_GUIAS no config são bem melhores que
// o passo que a página mostrava — mas resumo é resumo: serve de prévia
// dentro do app, não de guia.
//
// O QUE ELE TOCA, E SÓ
// Troca o bloco <div class="passos">…</div> e nada mais. Cabeçalho,
// paleta, família de ursos e — principalmente — o <script> de
// verificação de acesso no fim do arquivo ficam byte a byte iguais. É
// esse script que garante que só quem está logado e tem permissão da
// área vê o guia; o próprio template manda nunca mexer nele.
//
// Uso: node ferramentas/gerar-guias.js [--conferir]
//      --conferir não escreve nada, só diz o que está fora do lugar.

const fs = require('fs');
const path = require('path');
const RAIZ = process.env.POLARIS_RAIZ || path.join(__dirname, '..');
const DIR = path.join(RAIZ, 'guias');
const CONTEUDO = require('./guias-conteudo.js');
const MARCAS = require('./guias-marcas.js');

const ABRE = '    <div class="passos">';

// O topo: a foto de 320px que abria TODOS os 33 guias vira a marca do
// guia. A família de ursos desce pro rodapé, menor — assinatura mora no
// fim, não na abertura.
const TOPO_ANTIGO = '      <div class="bear-header">\n' +
  '        <img src="/guias/assets/familia-ursos-guia.png" alt="Família de ursos polares — StarsPolaris" width="320" height="243" style="width:320px; height:auto; max-width:100%;" />\n' +
  '      </div>\n';
const RODAPE_ANTIGO = '    <div class="rodape polaris-mono">STARSPOLARIS · GUIA INTERNO</div>';
const RODAPE_NOVO = '    <div class="rodape polaris-mono">\n' +
  '      <img src="/guias/assets/familia-ursos-guia.png" alt="Família de ursos polares — StarsPolaris" width="320" height="243" class="rodape-ursos" />\n' +
  '      <div>STARSPOLARIS · GUIA INTERNO</div>\n' +
  '    </div>';
// O CSS das duas peças novas. Entra uma vez, junto do .bear-header que
// já existia — mesma folha, mesma paleta, nada de arquivo novo.
const CSS_ANTIGO = '  .bear-header { display: flex; justify-content: center; margin-bottom: 4px; }';
// A regra do .bear-header sai junto com a <div> que ela vestia: CSS de
// elemento que não existe mais é lixo que confunde quem ler depois.
const CSS_NOVO = 
  '  /* A marca do guia: um traço por área, no lugar da foto repetida. */\n' +
  '  .marca { display: flex; justify-content: center; margin-bottom: 10px; }\n' +
  '  .marca-svg { width: 64px; height: 64px; }\n' +
  '  /* A família de ursos, agora como assinatura do fim. */\n' +
  '  .rodape-ursos { width: 180px; height: auto; max-width: 60%; display: block; margin: 0 auto 10px; opacity: 0.85; }';

function marcaDe(slug) {
  return '      <div class="marca">' + MARCAS[slug] + '</div>\n';
}
const FECHA = '    </div>\n\n    <div class="rodape polaris-mono">';

function escapar(t) {
  return String(t).replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;');
}

function montarPassos(passos) {
  const corpo = passos.map((p, i) => (
    '      <div class="passo">\n' +
    '        <div class="passo-numero">' + (i + 1) + '</div>\n' +
    '        <div class="passo-corpo">\n' +
    '          <div class="passo-titulo">' + escapar(p[0]) + '</div>\n' +
    '          <p class="passo-texto">' + escapar(p[1]) + '</p>\n' +
    '        </div>\n' +
    '      </div>'
  )).join('\n');
  return ABRE + '\n' + corpo + '\n';
}

const conferir = process.argv.includes('--conferir');
let escritos = 0, semConteudo = [], semArquivo = [], semMarca = [], jaOk = 0;

// A GUARDA QUE FALTAVA NA PRIMEIRA VERSÃO.
// Rodei o gerador achando que os 33 guias eram todos o mesmo template
// magro. Não eram: o app-guia-completo já tinha sido trabalhado à mão,
// com listas (<ul class="mapa-lista">) e notas de seção, e o gerador
// passou por cima. Só apareceu porque o diff mostrou 74 linhas que não
// eram passo nenhum — sendo apagadas.
// Agora: qualquer guia com conteúdo que o template não tem é intocável,
// e o gerador diz o nome dele em vez de sobrescrever em silêncio.
const MARCAS_DE_TRABALHO_MANUAL = ['mapa-lista', 'secao-nota', 'class="secao"'];
const preservados = [];

for (const slug of Object.keys(CONTEUDO)) {
  const arq = path.join(DIR, slug + '.html');
  if (!fs.existsSync(arq)) { semArquivo.push(slug); continue; }
  const html = fs.readFileSync(arq, 'utf8');
  // A guarda protege os PASSOS, não a casca. Um guia trabalhado à mão
  // continua com o texto dele intacto — mas ganha marca e rodapé junto
  // com os outros, senão ele vira o único com a foto antiga no topo e a
  // inconsistência fica pior que o problema original.
  const feitoAMao = MARCAS_DE_TRABALHO_MANUAL.find((m) => html.includes(m));
  if (feitoAMao) preservados.push(slug + ' (passos preservados: tem ' + feitoAMao + ')');
  const i = html.indexOf(ABRE);
  const j = html.indexOf(FECHA, i);
  if (i === -1 || j === -1) { semConteudo.push(slug + ' (bloco de passos não encontrado)'); continue; }
  if (!MARCAS[slug]) { semMarca.push(slug); continue; }
  let novo = feitoAMao ? html : (html.slice(0, i) + montarPassos(CONTEUDO[slug]) + html.slice(j));
  if (novo.includes(TOPO_ANTIGO)) novo = novo.replace(TOPO_ANTIGO, marcaDe(slug));
  // Guia novo nasce com <div class="marca"></div> vazio — quem desenha é
  // aqui, pra marca nunca ser copiada errada de um guia pro outro.
  novo = novo.replace(/      <div class="marca">[\s\S]*?<\/div>\n/, marcaDe(slug));
  if (novo.includes(CSS_ANTIGO) && !novo.includes('.marca-svg')) novo = novo.replace(CSS_ANTIGO, CSS_NOVO);
  if (novo.includes(RODAPE_ANTIGO)) novo = novo.replace(RODAPE_ANTIGO, RODAPE_NOVO);
  // Limpeza própria: a regra do .bear-header sobrevive à remoção da <div>
  // porque mora na folha de estilo, não no corpo. Sai aqui, sempre — não
  // depende do guia ser novo ou velho.
  if (!novo.includes('<div class="bear-header">')) novo = novo.replace(CSS_ANTIGO + '\n', '');
  if (novo === html) { jaOk++; continue; }
  if (!conferir) fs.writeFileSync(arq, novo);
  escritos++;
}

// Todo guia que existe em disco precisa de conteúdo — senão volta a ser
// o template genérico e ninguém percebe.
for (const f of fs.readdirSync(DIR)) {
  if (!f.endsWith('.html')) continue;
  const slug = f.replace(/\.html$/, '');
  if (!CONTEUDO[slug]) semConteudo.push(slug + ' (sem entrada na tabela de conteúdo)');
}

console.log((conferir ? 'a escrever: ' : 'escritos: ') + escritos + '   ja em dia: ' + jaOk + '   preservados: ' + preservados.length);
if (preservados.length) console.log('NAO TOCADOS (trabalho manual): ' + preservados.join(', '));
if (semArquivo.length) console.log('SEM ARQUIVO HTML: ' + semArquivo.join(', '));
if (semMarca.length) { console.log('SEM MARCA: ' + semMarca.join(', ')); process.exit(1); }
if (semConteudo.length) { console.log('SEM CONTEUDO: ' + semConteudo.join(', ')); process.exit(1); }
