// Gera guias-capitulos.json a partir de guias-conteudo.js.
//
// POR QUE UM ARQUIVO GERADO, E NÃO UMA SEGUNDA TABELA
// Os passos já existem, escritos e revisados, em guias-conteudo.js. Se o
// capítulo do vídeo fosse uma lista à mão, seriam duas listas dizendo a
// mesma coisa — e a segunda apodrece na primeira vez que alguém mexe num
// passo. Aqui a fonte continua sendo uma só; este arquivo é derivado.
//
// O PHP não lê .js, por isso o formato de troca é JSON.
//
// DE ONDE SAI O TEMPO DE CADA CAPÍTULO
// Do tamanho do próprio texto. 14 caracteres por segundo é ritmo de fala
// calma — e é exatamente o texto que a voz do app já lê em voz alta
// hoje, então não é constante inventada: é a mesma fala. Mais 6 segundos
// de tela e respiro, com piso de 18s, porque passo curto ainda precisa
// de tempo pra pessoa ver o que está sendo apontado.
//
// ESTIMATIVA É PONTO DE PARTIDA, NÃO VERDADE. Quando o vídeo de um guia
// for gravado, o tempo real de cada capítulo entra aqui no lugar — o
// campo "estimado" marca quais ainda não foram conferidos contra a
// gravação, pra ninguém confundir os dois.
//
// Uso: node ferramentas/gerar-capitulos.js [--conferir]
const fs = require('fs');
const path = require('path');
const CONTEUDO = require('./guias-conteudo.js');
const MARCAS = require('./guias-marcas.js');

const CAR_POR_SEG = 14;
const RESPIRO = 6;
const PISO = 18;

const duracao = (texto) => Math.max(PISO, Math.round(texto.length / CAR_POR_SEG) + RESPIRO);

// A MARCA VIAJA JUNTO, com a cor trocada por currentColor.
//
// As 43 marcas foram desenhadas pra página de guia e pintam com as
// variáveis CSS de lá (--gelo-acento, --gelo-texto-suave). Dentro do app
// essas variáveis não existem, e o traço sairia sem cor — a capa ficaria
// vazia. Isso aconteceu de verdade na primeira maquete desta tela.
//
// Trocando por currentColor, quem manda na cor é o React, pelo 'color'
// do elemento de volta. E é o que impede o defeito que já foi consertado
// uma vez aqui: os 33 guias antigos abriam todos com a MESMA imagem, e
// nada dizia qual guia você tinha aberto. Capa igual pra todos é o mesmo
// defeito com outra roupa.
const marcaParaApp = (svg) => String(svg || '')
  .replace(/var\(--gelo-acento\)/g, 'currentColor')
  .replace(/var\(--gelo-texto-suave\)/g, 'currentColor');

const SAIDA = path.join(__dirname, '..', 'guias-capitulos.json');
const conferir = process.argv.includes('--conferir');

// Preserva o que já foi conferido contra gravação: se o arquivo existe e
// um guia está marcado como não-estimado, ele não é recalculado.
let anterior = {};
if (fs.existsSync(SAIDA)) {
  try { anterior = JSON.parse(fs.readFileSync(SAIDA, 'utf8')); } catch (e) { anterior = {}; }
}

const saida = {};
let preservados = 0;
for (const slug of Object.keys(CONTEUDO)) {
  if (anterior[slug] && anterior[slug].estimado === false) {
    // Preserva o TEMPO conferido contra gravação, mas a marca é
    // regerada sempre: ela vem do desenho, não da gravação.
    saida[slug] = Object.assign({}, anterior[slug], { marca: marcaParaApp(MARCAS[slug]) });
    preservados++;
    continue;
  }
  let t = 0;
  const capitulos = CONTEUDO[slug].map(([titulo, texto], i) => {
    const d = duracao(texto);
    const cap = { n: i + 1, titulo, texto, inicio: t, dur: d };
    t += d;
    return cap;
  });
  saida[slug] = { estimado: true, total: t, marca: marcaParaApp(MARCAS[slug]), capitulos };
}

const json = JSON.stringify(saida, null, 1) + '\n';
const igual = fs.existsSync(SAIDA) && fs.readFileSync(SAIDA, 'utf8') === json;
if (!conferir && !igual) fs.writeFileSync(SAIDA, json);

const guias = Object.keys(saida).length;
const caps = Object.values(saida).reduce((a, g) => a + g.capitulos.length, 0);
const seg = Object.values(saida).reduce((a, g) => a + g.total, 0);
console.log(
  (conferir ? 'conferido: ' : (igual ? 'ja em dia: ' : 'escrito: ')) +
  guias + ' guias, ' + caps + ' capitulos, ' +
  Math.round(seg / 60) + ' min de acervo' +
  (preservados ? ('   (' + preservados + ' preservado(s): tempo real, nao estimado)') : ''));
if (conferir && !igual) { console.log('FORA DE DIA: rode sem --conferir'); process.exit(1); }
