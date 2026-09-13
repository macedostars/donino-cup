// "Nada genérico" virando regra que a máquina cobra.
//
// O dono disse, com todas as letras: nada genérico. Eu tinha acabado de
// escrever 'app-versiculo-do-dia' com 100 caracteres em três passos —
// um deles era "Menu → Versículo do dia." Isso não ensina nada: é o
// título repetido com uma seta na frente.
//
// DUAS regras, e a história de uma terceira que eu tirei.
//
// Tentei uma regra de "âncora": todo guia precisa citar algo
// verificável — número, rótulo entre aspas, nome próprio do sistema.
// Ela acusou 32 dos 39. Olhando os acusados, quase todos eram textos
// bons: "Ele enxerga, não só anexa. A imagem vai junto com a sua
// pergunta" é específico e não tem número nenhum.
//
// A regra não media genérico. Media se o texto usava as palavras da
// MINHA lista. Teste que grita à toa é pior que teste nenhum: em duas
// semanas alguém desliga ele e leva as travas boas junto. Fora.
//
// Ficaram as duas que não dão falso positivo:
//   1. Nenhum passo é só caminho de menu.
//   2. Todo passo tem chão: 40 caracteres. Abaixo disso não cabe uma
//      informação, só um rótulo.
//
// Se o texto ENSINA alguma coisa, nenhuma regex decide. Isso se resolve
// indo ler o código antes de escrever o guia — que é exatamente o que
// falhou nos doze que precisaram ser reescritos.
//
// Uso: node ferramentas/conferir-guias-genericos.js

const CONTEUDO = require('./guias-conteudo.js');

const PISO_CHARS = 40;
// Só o caminho e mais nada: "Menu → Segurança." Se vier informação
// DEPOIS do destino, não é caminho solto — é caminho com conteúdo, que
// é justamente o que a gente quer.
const SO_CAMINHO = /^(Menu|"\+"|O menu)\s*(→|->)\s*[A-ZÀ-Úa-zà-ú ]{2,28}\.?$/;

const problemas = [];
for (const [slug, passos] of Object.entries(CONTEUDO)) {
  for (const [titulo, texto] of passos) {
    const t = String(texto).trim();
    if (SO_CAMINHO.test(t)) {
      problemas.push(slug + ' · "' + titulo + '" é só caminho de menu: ' + t);
    }
    if (t.length < PISO_CHARS) {
      problemas.push(slug + ' · "' + titulo + '" tem ' + t.length + ' chars (piso ' + PISO_CHARS + '): ' + t);
    }
  }
}

if (problemas.length) {
  console.log('GENERICO DEMAIS (' + problemas.length + '):');
  problemas.forEach((p) => console.log('  - ' + p));
  process.exit(1);
}
console.log('ok: ' + Object.keys(CONTEUDO).length + ' guias, nenhum passo solto');
