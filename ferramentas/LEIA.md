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


# ferramentas/subir-ecossistema.bat

Sobe o ecossistema inteiro numa máquina Windows: o Docker (PHP+Apache,
MySQL, Redis e o serviço de chamadas), o servidor de jogos, o OpenWA e o
túnel do Ngrok. Depois pergunta a cada porta se ela respondeu, e só então
diz o que subiu.

Por que existe: este script passou meses fora do repositório, numa máquina
só. Era a única descrição executável de como o ecossistema sobe — a ordem
de partida, as portas, as variáveis — e se aquela máquina falhasse, nada
disso seria reconstruível. É a peça mais barata de salvar e era a única
que não estava salva.

    ferramentas\subir-ecossistema.bat

Trocar de máquina é editar o bloco CAMINHOS no topo, e mais nada. Os
quatro caminhos saem de `%USERPROFILE%` ou de outra variável; nenhum
começa com letra de disco, e o script confere que as pastas existem antes
de começar a subir qualquer coisa.

## O que ele NÃO sobe

O live-location, na porta 4000. Jogos, chamadas e OpenWA sobem; esse não.
Vale saber, porque explica sozinho por que a chamada entre redes
diferentes nunca foi exercitada: ela não está no arranque do dia a dia.

## Os quatro defeitos que a versão anterior tinha

**Os dois `.env` se atropelavam.** Os passos 1 e 2 testavam
`if not exist .env` na mesma pasta. O passo 1 criava o arquivo a partir do
`.env.example`; o passo 2 via que já existia e pulava. As três variáveis
do servidor de jogos nunca eram escritas — nunca, nenhuma vez. Medido na
máquina real: a janela dos jogos imprime `injected env (50) from .env`, e
o bloco do passo 2 escreveria três. Agora o teste é por variável, com
`findstr`, e não por existência de arquivo.

**O nome da variável era ambíguo.** O script escrevia
`POLARIS_API_URL=http://localhost/api/polaris.php`. No PHP esse mesmo nome
significa outra coisa — a API do Railway, com `POLARIS_API_KEY` ao lado,
de onde o `ferramentas/migrar-para-postgres.php` tira o destino. Como o
`api/bootstrap.php` carrega esse `.env` também em produção e transforma
cada chave em constante, o valor pensado para os jogos apontaria a
migração para o host errado, sem erro na tela. Agora é `POLARIS_PHP_URL`,
que é o nome que o serviço de chamadas já usava para dizer a mesma coisa.

**Declarava vitória sem medir.** Imprimia "SISTEMA INTEGRADO OPERACIONAL"
mesmo que o Docker tivesse falhado, o `npm install` quebrado ou o OpenWA
nem existisse. Agora cada uma das seis portas é perguntada ao sistema, e a
saída diz `[ok]` ou `[FORA]` por serviço.

**A espera estava no lugar errado.** Esperava cinco segundos "pela
estabilização dos túneis seguros" antes de o Ngrok existir. Quem precisa
de tempo é o Docker; agora o script espera o Apache responder na porta 80,
e o OpenWA na 2785, antes de abrir o túnel.

## Dois riscos que o script agora escreve na tela

**`docker compose down` apaga volume anônimo.** Se o MySQL do compose não
estiver num volume nomeado, cada arranque leva o banco junto. O script
pergunta ao próprio compose se existe volume nomeado e avisa alto quando
não existe. `RECRIAR=0` no topo desliga o `down`.

**O túnel é cifrado, não é controlado.** A URL do Ngrok é pública e esses
endereços são varridos por robôs; quem chegar nela fala direto com o
OpenWA, sem passar pelo PHP e sem login. O que protege é a chave do OpenWA
(`data/.api-key`). O comentário no passo 4 mostra como pôr uma tranca a
mais com `--basic-auth`.

## O teste

`tests/arranque_ecossistema_test.sh`, 18 conferências. Ele não tenta subir
o Docker — isso só a máquina Windows responde. Ele guarda o que pode
regredir no texto do script: caminho absoluto voltando para o corpo, o
nome ambíguo da variável voltando, o teste por arquivo voltando no lugar
do teste por variável, e frase de sucesso incondicional voltando.

Uma observação sobre o próprio teste: a primeira versão dele falhava
sozinha, porque procurava a palavra "OPERACIONAL" no arquivo inteiro e
casava com o comentário que explica que a versão antiga imprimia essa
palavra. É a terceira vez que essa armadilha aparece neste projeto. A
saída é sempre a mesma: medir o código, não o texto que fala sobre o
código — por isso o teste filtra as linhas `REM` antes de procurar.
