// A lista de títulos do acervo em domínio público — escolhidos à mão.
//
// POR QUE À MÃO, E NÃO VARRENDO A API
// O Internet Archive tem dezenas de milhares de filmes. Ter mil títulos
// não é ter mil títulos que alguém quer ver: o acervo está cheio de
// cópia ruim, som estourado, filme cortado pela metade e duplicata da
// mesma obra em cinco qualidades diferentes. Varredura automática traz
// tudo isso junto e a prateleira fica parecendo um depósito.
//
// Então a curadoria é humana e a lista é curta de propósito. Cada
// entrada diz POR QUE está aqui — se não dá pra escrever o motivo, o
// título não entra.
//
// ISTO AQUI É UMA LISTA DE CANDIDATOS, NÃO DE VERDADES
// Nada nesta lista chega no produto sozinho. O gerador
// (ferramentas/gerar-acervo.js) vai no archive.org, confere identificador
// por identificador, e RECUSA escrever o que não conseguiu confirmar.
// Um identificador errado aqui vira um aviso no terminal e um título a
// menos — nunca um cartão quebrado no aplicativo.
//
// COMO ACRESCENTAR UM TÍTULO
// 1. Abra https://archive.org/details/<identificador> e veja se presta:
//    imagem, som, o filme inteiro.
// 2. Confira a página de direitos. Domínio público nos Estados Unidos
//    NÃO é domínio público no Brasil — a Lei 9.610/98 conta 70 anos da
//    morte do autor, e a conta de lá é outra. Quando as duas contas não
//    baterem, deixe o título de fora. Prateleira menor é mais barata que
//    notificação.
// 3. Acrescente aqui com o motivo escrito, e rode:
//       node ferramentas/gerar-acervo.js
//
// O campo 'prateleira' agrupa na tela. Use os nomes que já existem, ou
// crie um novo — a tela deriva as prateleiras daqui, não tem lista
// separada pra manter em dia.

module.exports = [
  {
    slug: 'noite-dos-mortos-vivos',
    identificador: 'Night.Of.The.Living.Dead_1080p',
    prateleira: 'Clássicos',
    porque: 'O filme que fundou o gênero moderno de zumbi. Caiu em domínio '
          + 'público nos EUA em 1968 por falha no aviso de copyright da '
          + 'distribuidora, e é dos títulos mais bem documentados do acervo.',
  },
  {
    slug: 'gabinete-dr-caligari',
    identificador: 'DasKabinettdesDoktorCaligariTheCabinetofDrCaligari',
    prateleira: 'Clássicos',
    porque: 'Obra-prima do expressionismo alemão de 1919/1920 dirigida por '
          + 'Robert Wiene (falecido em 1938), em domínio público internacional '
          + 'inclusive sob a regra dos 70 anos da Lei nº 9.610/98.',
  },
  {
    slug: 'o-fantasma-da-opera-1925',
    identificador: 'ThePhantomoftheOpera',
    prateleira: 'Clássicos',
    porque: 'Clássico do cinema mudo de 1925 dirigido por Rupert Julian '
          + '(falecido em 1943) e estrelado por Lon Chaney, em domínio público '
          + 'há décadas e preservado no Internet Archive.',
  },
  {
    slug: 'vinte-mil-leguas-submarinas-1916',
    identificador: '20000LeaguesUndertheSea',
    prateleira: 'Aventura',
    porque: 'Adaptação pioneira de 1916 dirigida por Stuart Paton (falecido '
          + 'em 1944), baseada na obra de Júlio Verne, com filmagens subaquáticas '
          + 'históricas em domínio público.',
  },
  {
    slug: 'encouracado-potemkin-1925',
    identificador: 'BattleshipPotemkin',
    prateleira: 'Históricos',
    porque: 'Marco mundial da montagem cinematográfica de 1925 dirigido por '
          + 'Sergei Eisenstein (falecido em 1948), amplamente estudado e em '
          + 'domínio público nos termos da legislação brasileira.',
  },
];
