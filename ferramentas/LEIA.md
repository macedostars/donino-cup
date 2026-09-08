# ferramentas/compilar-index.js

Transforma `index-integrado.html` (JSX + Babel no navegador) na versão
compilada que vai para o servidor — o mesmo formato que já roda na raiz hoje.

Por que existe: o `index.html` de produção estava compilado e o JSX que o
gerou não estava neste repositório. Duas linhagens do mesmo arquivo, e
ninguém sabia reproduzir uma a partir da outra. Agora sabe.

    npm install @babel/standalone
    node ferramentas/compilar-index.js index-integrado.html index.html

Confirmado contra o arquivo real de produção (556.064 bytes, 1.285
React.createElement): a saída bate no formato, e a diferença é só o que
foi acrescentado depois.

O compilado NÃO fica no repositório — é artefato de build, gerado na hora
de subir. O que se versiona é o JSX.

## O erro que a primeira versão deste script cometeu

Ela trocava o bloco `text/babel` por um `<script>` inline comum. Parece
inofensivo e não é: o React é carregado com `defer`, então só executa
DEPOIS que o documento é lido. O bloco `text/babel` também rodava depois
(o Babel compila no load). Um `<script>` inline comum roda na hora — antes
do React existir.

Resultado no navegador: `Uncaught ReferenceError: React is not defined`,
tela parada em "Carregando…". O arquivo subiu assim e derrubou o 3.0.

A correção é envolver tudo em `DOMContentLoaded` — que é exatamente o que
o compilado de produção já fazia. Eu tinha o arquivo certo na mão e não
olhei como ele abria o bloco.

Agora o script confere quatro coisas antes de gravar, e falha se alguma
não passar: DOMContentLoaded presente, nenhum resto de Babel,
React.createElement gerado, e `<script>` balanceado.

E antes de qualquer upload: abrir o arquivo num navegador de verdade,
servido por HTTP (file:// não serve — o atributo crossorigin dos scripts
do React faz o CORS barrar). Playwright + Chromium fazem isso em segundos:
se a tela de login aparecer e o console não acusar erro, o arquivo presta.
