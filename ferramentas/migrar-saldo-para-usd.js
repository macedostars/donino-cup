#!/usr/bin/env node
// Converte saldos-extra.json de REAL para DÓLAR, uma vez só.
//
// POR QUE ISTO EXISTE
// Até 15/09/2026 o saldo extra era creditado em real (webhook da
// MercadoPago, resgate de pontos) e gasto em dólar (IMAGE_GEN_COST_USD e
// companhia). A correção fez a carteira ser dólar dos dois lados — mas o
// que já está gravado no servidor continua sendo o número velho, em real.
// Sem esta passagem, quem tem saldo passa a gastar 5,1x mais rápido do
// que devia, sem aviso.
//
// COMO ELE SE RECUSA A FAZER BESTEIRA
// 1. Escreve um carimbo dentro do próprio arquivo. Rodar duas vezes NÃO
//    divide duas vezes — a segunda vez sai sem tocar em nada.
// 2. Salva cópia do original antes de escrever, com a data no nome.
// 3. Não inventa arquivo: se não existir, diz que não existe e sai. Um
//    arquivo ausente significa "ninguém tem saldo", que é o estado que o
//    dono descreveu em 15/09 — e criar um vazio só confundiria.
// 4. Sem --aplicar, só MOSTRA o que faria. O padrão é não escrever.
//
// Uso:
//   node ferramentas/migrar-saldo-para-usd.js /caminho/saldos-extra.json
//   node ferramentas/migrar-saldo-para-usd.js /caminho/saldos-extra.json --aplicar
const fs = require('fs');
const path = require('path');

const COTACAO = 5.10;              // tem que bater com COTACAO_USD_BRL do estado.php
const CARIMBO = '__migrado_para_usd';

const arquivo = process.argv[2];
const aplicar = process.argv.includes('--aplicar');

if (!arquivo) {
  console.error('Falta o caminho do saldos-extra.json.');
  console.error('Uso: node ferramentas/migrar-saldo-para-usd.js <arquivo> [--aplicar]');
  process.exit(1);
}
if (!fs.existsSync(arquivo)) {
  console.log(`O arquivo ${arquivo} não existe.`);
  console.log('Isso quer dizer que ninguém tem saldo extra — não há nada pra migrar.');
  console.log('NÃO criei nada.');
  process.exit(0);
}

let dados;
try {
  dados = JSON.parse(fs.readFileSync(arquivo, 'utf8'));
} catch (e) {
  console.error(`ERRO: ${arquivo} não é JSON válido (${e.message}).`);
  console.error('NÃO escrevi nada. Confira o arquivo à mão antes de tentar de novo.');
  process.exit(2);
}
if (dados === null || typeof dados !== 'object' || Array.isArray(dados)) {
  console.error('ERRO: o conteúdo não é um objeto {slug: valor}. NÃO escrevi nada.');
  process.exit(2);
}

if (dados[CARIMBO]) {
  console.log(`Este arquivo já foi migrado em ${dados[CARIMBO]}.`);
  console.log('Não fiz nada — migrar de novo dividiria os saldos uma segunda vez.');
  process.exit(0);
}

const pessoas = Object.keys(dados).filter((k) => k !== CARIMBO);
const naoNumericos = pessoas.filter((k) => typeof dados[k] !== 'number' || !isFinite(dados[k]));
if (naoNumericos.length) {
  console.error(`ERRO: ${naoNumericos.length} entrada(s) com valor que não é número: ${naoNumericos.slice(0, 5).join(', ')}`);
  console.error('NÃO escrevi nada.');
  process.exit(2);
}

console.log(`Arquivo:  ${arquivo}`);
console.log(`Cotação:  R$ ${COTACAO.toFixed(2)} por dólar`);
console.log(`Pessoas:  ${pessoas.length}\n`);

if (pessoas.length === 0) {
  console.log('Nenhum saldo gravado. Nada a converter.');
  if (!aplicar) console.log('\n(Rode com --aplicar só se quiser gravar o carimbo mesmo assim.)');
}

const novo = {};
let somaAntes = 0, somaDepois = 0;
for (const slug of pessoas) {
  const antes = dados[slug];
  const depois = Math.round((antes / COTACAO) * 10000) / 10000;
  novo[slug] = depois;
  somaAntes += antes;
  somaDepois += depois;
  console.log(`  ${slug.padEnd(24)} ${String(antes).padStart(10)}  ->  ${String(depois).padStart(10)}`);
}
if (pessoas.length) {
  console.log(`  ${''.padEnd(24)} ${'─'.repeat(10)}      ${'─'.repeat(10)}`);
  console.log(`  ${'total'.padEnd(24)} ${somaAntes.toFixed(2).padStart(10)}  ->  ${somaDepois.toFixed(2).padStart(10)}`);
  console.log(`\n  Em dinheiro: R$ ${somaAntes.toFixed(2)} de saldo vendido continua valendo R$ ${(somaDepois * COTACAO).toFixed(2)} de uso.`);
  console.log('  Antes da correção, valia ' + (somaAntes * COTACAO).toFixed(2) + ' — que é o vazamento.');
}

if (!aplicar) {
  console.log('\n--- ENSAIO. Não escrevi nada. ---');
  console.log('Rode de novo com --aplicar para gravar.');
  process.exit(0);
}

const copia = arquivo + '.antes-da-migracao-' + new Date().toISOString().slice(0, 10);
fs.copyFileSync(arquivo, copia);
novo[CARIMBO] = new Date().toISOString().slice(0, 10);
fs.writeFileSync(arquivo, JSON.stringify(novo, null, 2));
console.log(`\nCópia do original: ${copia}`);
console.log(`Gravado. Carimbo: ${novo[CARIMBO]}`);
