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
