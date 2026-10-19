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

Sobe o ecossistema numa máquina Windows: o Docker (o site em PHP+Apache, o
MySQL e o que mais estiver no `docker-compose.yml`), o servidor de jogos,
o OpenWA — que nessa máquina carrega as chamadas dentro dele — e o túnel do
Ngrok. No fim, mede cada serviço e diz `[ok]` ou `[FORA]` linha por linha.

Por que existe: este script passou meses fora do repositório, numa máquina
só. Era a única descrição executável de como o ecossistema sobe — a ordem
de partida, as portas, as variáveis — e se aquela máquina falhasse, nada
disso seria reconstruível. É a peça mais barata de salvar e era a única
que não estava salva.

    ferramentas\subir-ecossistema.bat

Trocar de máquina é editar o bloco CAMINHOS no topo, e mais nada. Os
quatro caminhos de pasta saem de `%USERPROFILE%` e o do Docker Desktop sai
de `%ProgramFiles%`; nenhum começa com letra de disco. Antes de subir
qualquer coisa, o script confere as pastas e as três ferramentas de que
depende: `docker`, `curl.exe` e `ngrok.exe`.

Três chaves no topo, todas com o valor do dia a dia:

| Chave      | Padrão | O que muda                                                       |
|------------|--------|------------------------------------------------------------------|
| `RECRIAR`  | `0`    | `1` derruba os contêineres antes de subir, e pede confirmação    |
| `SERVICOS` | vazio  | vazio sobe todo o compose; com nomes, só aqueles serviços        |
| `TUNEL`    | `1`    | `0` deixa o OpenWA e as chamadas só na máquina, sem Ngrok        |

Rodar de novo não abre nada em dobro. Se o OpenWA já atende na 2785, se os
jogos já atendem na 3000 ou se o Ngrok já tem túnel aberto, o script diz
isso e não abre outra janela — dois OpenWA na mesma sessão do WhatsApp
brigam por ela.

Os jogos não seguram o arranque: a janela deles abre e o script segue.
Antes da conferência, se os jogos abriram nesta rodada e ainda não atendem
na 3000, o script espera até 30 segundos e diz quando responderam. Sem
isso, com o OpenWA e o túnel já de pé, a conferência chegava antes do Node
e dava `[FORA]` num servidor que ainda estava subindo — foi o que o
`cmd.exe` do Windows mostrou na bancada, em 19/10. Na subida normal os
jogos já atendem nessa hora, e a tela fica como estava.

No fim da conferência, o script diz quanto levou, por etapa (a espera
pelos jogos antes da conferência conta nos jogos, e as quatro somam o
total):

    Tempo ate a conferencia: 64 s - Docker 42 s, jogos 1 s, OpenWA 18 s, tunel 3 s

É o número que responde "subiu mais rápido?" na máquina de verdade. A hora
vem do relógio do Windows, cujo formato muda com o idioma (`9:05:23,45` em
pt-BR, `09:05:23.45` em outros); hora que não dá para ler vira o aviso
"cronometre a mão", nunca um número inventado.

## O que ele NÃO sobe

O live-location, na porta 4000. Jogos, chamadas e OpenWA sobem; esse não.
Vale saber, porque explica sozinho por que a chamada entre redes
diferentes nunca foi exercitada: ela não está no arranque do dia a dia.

## O que as fotos da máquina real mudaram (19/10)

Cinco fotos do PC em funcionamento, de 17 e 18/10, mostraram seis coisas
que a versão de 17/10 deste script não sabia.

**O motor do Docker estava desligado, e nada avisava.** A janela azul do
PowerShell mostra o arranque antigo ("LIGANDO MOTORES CORE DOCKER...") e,
logo abaixo, os três comandos do compose caindo com
`failed to connect to the docker API at npipe:////./pipe/dockerDesktopLinuxEngine`:
o Docker Desktop estava fechado. Como o compose rodava numa janela à
parte, o resto do arranque seguia como se nada fosse. Agora o script
pergunta ao motor (`docker info`), abre o Docker Desktop se precisar,
espera até 3 minutos e roda o compose na própria janela, onde o erro
aparece e o script fica sabendo dele. Se a construção das imagens falhar,
ele tenta de novo com as imagens que já existem.

**O `down` rodava a cada arranque.** O arquivo que aquela máquina usa
ainda é o antigo, com `docker compose down` antes de todo `up`. A versão
anterior deste guia dizia que o `down` "apaga volume anônimo"; não é bem
isso, e a diferença importa. O `down` não apaga o volume: o `up` seguinte
é que cria outro e não monta o antigo. O banco aparece vazio, e os dados
ficam num volume solto que o app não enxerga mais. Agora o padrão é
`RECRIAR=0`, só `up`, que sobe o que estiver parado e não mexe no que está
de pé. Com `RECRIAR=1`, o script olha se o compose declara volume nomeado
e pede confirmação antes de derrubar.

**Porta não publicada dá `[FORA]` em falso.** No Docker Desktop, só o
`polaris-app` (80:80) e o OpenWA do Docker (2786:2785) mostram porta
publicada; banco, Redis e `polaris-calls` não publicam nada para o
Windows. Uma porta que o compose não publica não responde fora do
contêiner, mesmo com o contêiner rodando — e a versão de 17/10 perguntava
justamente a 3306, a 6379 e a 2705 por fora. Agora o estado de cada
contêiner vem do próprio Docker (`docker compose ps`), e contêiner parado
só conta como problema se devia estar de pé.

**O Redis não tem cliente.** Nenhuma linha de código dos dois repositórios
nem do pacote 3.0 conecta nele; no código, a palavra só aparece em dois
comentários sobre um futuro com mais de um processo
(`nest-chamadas/src/calls.service.ts:22` e, no Polaris-live-location,
`jogos/server/rooms.js:3`). O compose que o sobe existe só na pasta de
setembro daquela máquina. O script deixou de medi-lo como peça do sistema,
e `SERVICOS` permite deixá-lo de fora sem editar o compose.

**As chamadas rodam dentro do OpenWA.** O log do OpenWA da máquina imprime
`[CallsGateway] CONECTOU slug=...`, e o painel do Ngrok mostra
`/assets/chamadas/app.js`, `/api/chamadas/pessoas` e `/socket.io/`
passando pela 2785. Subir o OpenWA é subir as chamadas. O script mede isso
pelo que a rota faz: sem token, `/api/chamadas/pessoas` tem que recusar
com 401, que é o que `nest-chamadas/src/calls.controller.ts:14` faz. 404
quer dizer que o OpenWA da pasta não tem a rota; 200 quer dizer que a
lista de pessoas saiu sem login.

**`PORT` saiu do `.env`.** O servidor de jogos já usa 3000 quando ela
falta (`jogos/server/index.js`), e `PORT` num `.env` que outros serviços
também leem pode mudar a porta de um deles. Ficaram duas:
`POLARIS_PHP_URL` — sem ela, os jogos conferem o login no site de
produção (`jogos/server/polaris-auth.js:21-23`), e não no PHP da máquina —
e `ALLOWED_ORIGINS`. Antes da primeira variável nova vai uma quebra de
linha: um `.env` que termina sem ela colaria a variável na última linha e
estragaria as duas.

E um defeito que era meu, da versão de 17/10: quatro avisos começavam com
`[!]`. Com a expansão atrasada ligada na linha 2 do script, o cmd come o
`!`, e o aviso sairia na tela como `[] ATENCAO: ...`. Agora os avisos são
`[aviso]`, e o teste proíbe `!` fora de `!VARIAVEL!`.

## Os quatro defeitos da versão que vivia solta (17/10)

**Os dois `.env` se atropelavam.** Os passos 1 e 2 testavam
`if not exist .env` na mesma pasta. O passo 1 criava o arquivo a partir do
`.env.example`; o passo 2 via que já existia e pulava. As variáveis do
servidor de jogos nunca eram escritas — nunca, nenhuma vez. Medido na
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
nem existisse. Agora cada serviço é medido no fim, e a saída diz `[ok]`,
`[FORA]` ou `[ERRO]` por linha, com o código HTTP que respondeu.

**A espera estava no lugar errado.** Esperava cinco segundos "pela
estabilização dos túneis seguros" antes de o Ngrok existir. Quem precisa
de tempo é o Docker; agora o script espera o site responder na porta 80,
e o OpenWA na 2785, antes de abrir o túnel.

## O risco que o script escreve no passo 4

**O túnel é cifrado, não é controlado.** A URL do Ngrok é pública e esses
endereços são varridos por robôs; quem chegar nela fala direto com o
OpenWA, sem passar pelo PHP. O que protege a API do WhatsApp é a chave do
OpenWA (`data/.api-key`); a página de chamadas é aberta de propósito, e
quem barra é o login dela, o token do Polaris. `TUNEL=0` deixa tudo só na
máquina, e o comentário no passo 4 mostra como pôr uma tranca a mais com
`--basic-auth` — ao custo de quem recebe o link de chamada também precisar
da senha.

## Mais rápido que antes? O que foi medido (19/10)

O único lugar que dá o número final é o PC do dono, e é para isso que a
linha de tempo existe. No `cmd.exe` do Windows ela bateu com o cronômetro
de fora: 4 s contra 3,8 s, 20 s contra 19,8 s, 23 s contra 22,5 s.

A comparação que vale é até tudo estar de pé, e não até o script parar. O
arquivo antigo parava em uns 5 s em qualquer caso, porque não esperava
nada: o compose seguia sozinho numa janela à parte, e os jogos e o OpenWA
subiam por conta própria. O novo só para depois de medir. O que dá para
medir fora do PC foi medido:

**O `down` a cada arranque era a parte cara.** Medido com Docker de verdade
(`tests/arranque-windows/custo-do-down/`), numa pilha com as mesmas quatro
imagens das fotos — PHP+Apache construído, MySQL 8, Redis e Node —,
cronometrando até o site responder com o banco aceitando conexão, 3 voltas,
mediana. Primeiro número: runner do GitHub, Docker 28. Segundo: a bancada
daqui, Docker 29.

| Banco               | Jeito antigo: down + up | Jeito novo: só up | O banco, depois do antigo |
|---------------------|------------------------:|------------------:|---------------------------|
| sem volume nomeado  | 19,3 s · 20,9 s         | 0,1 s · 0,3 s     | volta vazio               |
| com volume nomeado  | 11,7 s · 12,3 s         | 0,1 s · 0,2 s     | intacto                   |

Boa parte do antigo é espera: o contêiner Node não atende o pedido de
parada, e o Docker espera os 10 s de cortesia antes de matá-lo (medido:
10,3 s só para parar o Node; 1,4 s o Apache, 1,8 s o MySQL). Cada `down`
também deixou volumes soltos — 6 em 3 voltas sem volume nomeado, 3 com —,
com os bancos velhos dentro. No Docker Desktop do Windows, por cima do
WSL2, os dois lados tendem a ser mais lentos, e o antigo paga a diferença
toda vez.

**Sem internet, o antigo derrubava tudo.** Cada `up --build` pergunta ao
Docker Hub pela imagem base — e na bancada o Docker Hub chegou a recusar,
com 429. Simulando a construção sem alcançar o registro: o jeito antigo
fez o `down`, não conseguiu construir e deixou o site fora (HTTP 000); o
novo nunca derruba, e quando a construção falha sobe com as imagens que já
existem — o site seguiu de pé. Deu o mesmo nas duas máquinas.

**Com o Docker Desktop fechado** (o dia da foto), o antigo falhava na hora e
seguia sem site e sem banco; o novo abre o Docker Desktop e espera ele
ligar. O antigo terminava antes, mas sem nada do Docker de pé.

**Rodar de novo, com tudo de pé:** o antigo recriava os contêineres e abria
outro OpenWA, outro servidor de jogos e outro túnel por cima; o novo não
mexe em nada. No `cmd.exe` do Windows, com os serviços simulados, o `.bat`
inteiro levou 0,3 s nesse caso.

**Onde o novo ainda não é o mais rápido possível: a ordem.** O arquivo
antigo disparava tudo de uma vez — o compose numa janela à parte, os jogos
e o OpenWA — e esperava 5 s fixos antes do Ngrok. O novo vai em ordem:
Docker de pé, jogos, OpenWA, túnel. Com o Docker já ligado, ele ganha os
11 a 21 s do `down`, mas só abre o OpenWA depois do passo do Docker; quem
chega antes depende de quanto o OpenWA leva para carregar o WhatsApp. Se
leva menos do que o `down` custava, chega o novo; se leva mais, o antigo
chegava alguns segundos antes — com os contêineres recriados e, sem volume
nomeado, o banco vazio. Abrir o OpenWA antes de esperar o Docker faria o
novo ganhar sempre: no lugar de "Docker + OpenWA", o arranque passaria a
custar o maior dos dois. Não está aplicado, porque muda a ordem de
partida. As fotos dizem que dá: o banco e o Redis do Docker não publicam
porta para o Windows, então o OpenWA da máquina não tem como depender
deles para subir. Falta conferir no log dele se reclama na partida quando
o site ainda não responde. A linha de tempo do PC dá os dois números, e
com eles a economia — o menor dos dois tempos.

**O próprio script, no Windows de verdade.** O workflow
`.github/workflows/arranque-windows.yml` roda o `.bat` no `cmd.exe` de um
runner `windows-latest`, nos cenários da bancada do Wine
(`tests/arranque-windows/cenarios.ps1`), e cronometra cada um. Com os
serviços simulados respondendo na hora, o tempo medido é o custo do
script: 0,3 s rodando de novo com tudo de pé, 1 a 4 s subindo tudo. Ele só
roda quando o `.bat` ou as bancadas mudam. Em 19/10, na terceira rodada,
passou nas 52 conferências; as duas primeiras ensinaram as duas coisas que
estão na seção dos testes.

## O que só o dono do compose pode fazer

O `docker-compose.yml` vive na pasta de setembro daquela máquina, fora de
qualquer repositório. Três mudanças nele deixam o arranque limpo de
verdade, e nenhuma é urgente:

- **Apagar a linha `version:` do topo.** É ela que faz o Docker avisar
  "the attribute `version` is obsolete" a cada comando. Não muda mais
  nada.
- **Tirar o Redis e o OpenWA do Docker**, ou listar em `SERVICOS` só o que
  é usado. Antes de tirar o Redis, dá para medir que ninguém fala com ele:
  `docker exec polaris-redis redis-cli INFO clients` deve mostrar
  `connected_clients:1` (o próprio comando), e `INFO stats` um
  `total_connections_received` baixo para um contêiner de pé há dias.
- **Conferir o que é o `polaris-calls`.** As chamadas que são usadas
  rodam no OpenWA, na 2785. `docker port polaris-calls` diz se ele publica
  alguma porta, e `docker inspect polaris-calls --format "{{.Config.Cmd}}"`
  diz o que ele roda; nenhum dos dois imprime segredo.

## Os três testes

**`tests/arranque_ecossistema_test.sh`** lê o texto do script: 49
conferências, cada uma um defeito que existiu de verdade. Não tenta subir
o Docker — isso só a máquina Windows responde; guarda o que pode regredir
no texto. Com um argumento, confere outro arquivo:

    bash tests/arranque_ecossistema_test.sh caminho/para/outro.bat

É assim que se prova que as conferências pegam o que dizem pegar, e não só
aprovam a versão nova. Rodado em 19/10: a versão atual passa nas 49; a
anterior a esta, que já dizia o tempo, cai nas 5 da espera dos jogos; a de
17/10 cai em 30; a que vivia solta, em 39.

**`tests/arranque_wine_test.sh`** EXECUTA o script, linha por linha, no
`cmd` do Wine, com `docker`, `curl`, `npm`, `ngrok` e o Docker Desktop
trocados por um simulado (`tests/arranque-wine/simulado.c`) que guarda o
estado do "mundo" em arquivos e registra cada chamada com a pasta de onde
veio. São 47 conferências em onze cenários: o dia da foto (motor
desligado, nada de pé), a mesma coisa com uma hora legível, rodar de novo
com tudo de pé, motor que nunca liga, a rota de chamadas respondendo 200 e
404, `SERVICOS` preenchido, `RECRIAR=1` com as quatro respostas possíveis,
construção que falha, ferramenta faltando, `TUNEL=0` e só os jogos fora,
com um Node que demora a atender. Precisa de `wine64` e do
`x86_64-w64-mingw32-gcc`; sem eles, sai PULADO — o runner do GitHub não
tem nenhum dos dois.

Ela achou um defeito que o teste de texto não tinha como achar: com
`RECRIAR=1`, a primeira versão desta rodada tratava "não é 2" como "sim" e
derrubava o banco quando a pergunta era interrompida com Ctrl+C (o
`choice` devolve 0) ou dava erro (255). Agora só o S, que é 1, derruba. A
suíte, rodada contra a lógica antiga, cai exatamente nessa conferência.

O `cmd` do Wine é uma reimplementação, e a do Ubuntu 24.04 (Wine 9.0) tem
defeitos que o Windows não tem — os três que importam estão no cabeçalho
da suíte. Por causa de um deles, o script não usa `&&` nem `||`: usa
`if errorlevel`, que é o jeito clássico e vale igual nos dois. Passar no
Wine prova que a lógica faz o que diz num `cmd` real; o Windows de verdade
continua sendo a máquina do dono, e a conferência no fim do script é a
prova de lá.

**`tests/arranque-windows/cenarios.ps1`** roda os mesmos cenários no
`cmd.exe` da Microsoft, num runner `windows-latest` do GitHub, com o mesmo
simulado compilado como `.exe` — e mais um que só existe lá: o `.bat` sem
a bancada no Program Files, contra o Program Files de verdade do runner. A
linha `APP_DOCKER` tem que apontar para onde o instalador põe o Docker
Desktop, e o aviso tem que mostrar esse caminho inteiro. São 52
conferências em 15 rodadas. As duas primeiras execuções, em 19/10,
caíram, e cada queda ensinou uma coisa:

- Um `ProgramFiles` trocado no PowerShell não chega ao `cmd` filho: o
  Windows entrega o de verdade. A bancada passou a pôr o dela pelo próprio
  `cmd`, com `set` antes do `call`, como no Wine. Esse era da bancada.
- A conferência chegava antes dos jogos, o `[FORA]` falso descrito no
  começo deste guia. Esse era do `.bat`, e foi consertado.

Quando uma conferência cai lá, o log do GitHub traz a tela inteira da
rodada, as chamadas, a hora de cada uma e o que ainda estava aberto no
fim.

Três observações sobre o teste de texto, porque cada uma já custou caro:

- A primeira versão falhava sozinha: procurava "OPERACIONAL" no arquivo
  inteiro e casava com o comentário que explica que a versão antiga
  imprimia essa palavra. Por isso ele filtra as linhas `REM` e mede o
  código, não o texto que fala sobre o código.
- Duas conferências de caminho nasceram cegas: procuravam duas barras
  invertidas seguidas, coisa que `.bat` nenhum escreve, e davam 0 até para
  o arquivo antigo, cheio de `c:\Users\User`. Agora é uma barra só, e o
  fim do teste prova as duas regras contra um caminho de verdade.
- `algo | grep -q` não serve com `pipefail`: o `grep -q` sai na primeira
  linha que casa, quem escrevia no cano morre de SIGPIPE, e a conferência
  dá "nao" com o texto lá dentro — ora passa, ora não, conforme onde o
  texto cai no arquivo. O teste lê o arquivo uma vez e busca com `<<<`.
