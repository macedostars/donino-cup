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

const ABRE = '    <div class="passos">';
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
let escritos = 0, semConteudo = [], semArquivo = [], jaOk = 0;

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
  const marca = MARCAS_DE_TRABALHO_MANUAL.find((m) => html.includes(m));
  if (marca) { preservados.push(slug + ' (tem ' + marca + ')'); continue; }
  const i = html.indexOf(ABRE);
  const j = html.indexOf(FECHA, i);
  if (i === -1 || j === -1) { semConteudo.push(slug + ' (bloco de passos não encontrado)'); continue; }
  const novo = html.slice(0, i) + montarPassos(CONTEUDO[slug]) + html.slice(j);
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
if (semConteudo.length) { console.log('SEM CONTEUDO: ' + semConteudo.join(', ')); process.exit(1); }
