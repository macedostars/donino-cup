#!/usr/bin/env node
// ============================================================
// COMPILAR PRODUÇÃO — remove o maior gargalo de performance do
// frontend multiplataforma (web/Android/iOS, é o mesmo HTML nos 3).
//
// PROBLEMA REAL (medido, não suposição): index-integrado.html carrega
// @babel/standalone (2.46 MB) e recompila ~8.500 linhas de JSX NO
// NAVEGADOR, do zero, TODA vez que a página abre — em qualquer
// dispositivo, em qualquer plataforma. Medido neste projeto: ~788ms só
// de Babel.transform() num processo Node desktop; em celular Android
// médio, dentro de WebView, isso costuma ser vários múltiplos mais
// lento — e a tela fica em branco até isso terminar, porque não existe
// árvore React nenhuma até a transpilação acabar.
//
// SOLUÇÃO: pré-compilar o JSX aqui, uma vez, no computador de quem
// está mexendo no código (ou do Claude, na entrega) — não no aparelho
// de quem usa o app. Gera index.html: mesmo app, mesmo comportamento
// (mesma chamada Babel.transform(jsx, {presets:['react']}) usada o
// tempo todo nesta sessão pra validar sintaxe — resultado idêntico ao
// que o navegador já produzia, só que calculado uma vez só, aqui),
// sem o script do Babel, sem a transpilação em tempo real.
//
// COMO USAR
//   npm install        (só na primeira vez, ou se o Babel mudar de versão)
//   npm run build       (ou: node scripts/compilar-producao.js)
// Gera/atualiza index.html na raiz do projeto — esse é o arquivo pra
// subir em produção (o nome já é o nome real usado no servidor).
//
// index-integrado.html continua sendo o arquivo fonte, editável em
// JSX normalmente — este script só gera o pacote final a partir dele.
// Rodar de novo sempre que index-integrado.html mudar, antes de subir.
// ============================================================

const fs = require('fs');
const path = require('path');
const Babel = require('@babel/standalone');

const ORIGEM = path.join(__dirname, '..', 'index-integrado.html');
const DESTINO = path.join(__dirname, '..', 'index.html');

const html = fs.readFileSync(ORIGEM, 'utf8');

const regexBabelScript = /<script type="text\/babel">([\s\S]*?)<\/script>/;
const match = html.match(regexBabelScript);
if (!match) {
  console.error('Não encontrei o <script type="text/babel"> em ' + ORIGEM + ' — nada foi gerado.');
  process.exit(1);
}
const jsx = match[1];

const resultado = Babel.transform(jsx, { presets: ['react'] });
const jsCompilado = resultado.code;

let saida = html;
// Remove o carregador do compilador Babel do <head> — não é mais
// necessário em produção, já que o JS abaixo já vem pronto.
saida = saida.replace(
  /<script defer src="https:\/\/unpkg\.com\/@babel\/standalone\/babel\.min\.js"><\/script>\s*\n?/,
  ''
);
// Troca o script JSX (interpretado em tempo real) pelo JS já compilado
// (executado direto, sem passo de transpilação).
//
// IMPORTANTE (achado testando de verdade, não óbvio): "defer" NÃO tem
// efeito nenhum em <script> inline sem "src" — a especificação do HTML
// ignora "defer" nesse caso, e o script roda imediatamente no meio do
// parsing, ANTES de React/ReactDOM (que são scripts externos "defer")
// terem sido executados. Testei isso e reproduzi de verdade o erro
// "React is not defined" antes de chegar nesta versão. O <script
// type="text/babel"> original não tinha esse problema porque o Babel só
// processa o texto do script depois que a página termina de carregar —
// então aqui, em vez de imitar "defer" (que não funciona pra inline),
// empacoto o código compilado dentro de um listener de
// DOMContentLoaded, que É garantido rodar só depois que os scripts
// "defer" do <head> (React, ReactDOM) já executaram — mesmo efeito de
// espera do comportamento original, sem depender do Babel.
saida = saida.replace(
  regexBabelScript,
  '<script>\ndocument.addEventListener("DOMContentLoaded", function () {\n' + jsCompilado + '\n});\n</script>'
);

fs.writeFileSync(DESTINO, saida, 'utf8');

const tamanhoOrigem = Buffer.byteLength(html);
const tamanhoDestino = Buffer.byteLength(saida);
console.log('OK — gerado ' + DESTINO);
console.log('  index-integrado.html (fonte, com Babel):  ' + (tamanhoOrigem / 1024).toFixed(0) + ' KB');
console.log('  index.html (produção, pré-compilado):     ' + (tamanhoDestino / 1024).toFixed(0) + ' KB');
console.log('  economia por carregamento: ~2.46 MB do babel.min.js que deixam de ser baixados, e a transpilação (centenas de ms de tela em branco) deixa de acontecer no aparelho de quem usa o app.');
