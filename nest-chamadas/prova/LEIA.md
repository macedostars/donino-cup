# A prova da chamada de vídeo

Em 15/09/2026 uma chamada de vídeo foi estabelecida entre dois navegadores
reais pela primeira vez. Até então o recurso existia — gateway de
sinalização completo, cliente com `RTCPeerConnection` — e ninguém sabia se
funcionava.

**Não funcionava.** A prova achou um defeito que tornava impossível receber
qualquer chamada, e ele está corrigido no `calls.gateway.ts`.

## O defeito

`@WebSocketGateway({ namespace: '/chamadas' })` faz o Nest injetar em
`@WebSocketServer()` um **Namespace**, não um **Server**. No socket.io v4:

| | `.sockets` é | logo `.sockets.sockets` é |
|---|---|---|
| `Server` | o Namespace padrão | o `Map` de sockets |
| `Namespace` | **já é o `Map`** | **`undefined`** |

O código fazia `this.server.sockets.sockets.get(socketDestino)` em três
lugares. Em produção isso estoura `TypeError: Cannot read properties of
undefined (reading 'get')`, o Nest engole a exceção no
`WsExceptionsHandler`, e **o evento simplesmente não sai**. Quem liga vê
"chamando…" para sempre; quem deveria receber não vê nada. Sem erro na
tela, sem log no cliente.

O campo estava **declarado** como `Server`. Por isso o TypeScript aprovava:
o tipo dizia uma coisa e o tempo de execução entregava outra. O conserto
troca o tipo pelo verdadeiro — e aí o compilador volta a ser útil, porque
`.sockets.sockets` passa a ser erro de compilação.

## O segundo defeito, achado na mesma execução

`GET /api/chamadas/pessoas` devolvia a lista vinda do `polaris.php` e
**nunca consultava quem estava conectado**. O campo `online` chegava sempre
`undefined`, e a tela mostrava **"Offline" para todo mundo, sempre** —
inclusive para quem estava com a página aberta do outro lado. Os dois
navegadores desta prova se viam como Offline enquanto trocavam vídeo.

Não travava a chamada: ligar para quem aparecia Offline funcionava. Era
pior do que travar — quem olhasse aquela tela concluiria que o recurso
está quebrado e nunca apertaria o botão.

O gateway *sabia* (mantinha o mapa `presentes`), mas ele era privado dele.
O mapa foi para o `CallsService`, que é o que o módulo exporta e o único
lugar que o gateway **e** o controller alcançam. O gateway alimenta em
`handleConnection`/`handleDisconnect`; o controller lê. Um mapa só, não
duas fontes de verdade que podem divergir.

Corrigido em 16/09/2026 e medido: lista mostrando "Offline", o outro
entra, lista mostra "Online agora", o outro sai, volta a "Offline".

## Como rodar a prova

Precisa de Node, PHP e Chromium.

```bash
# 1. Um projeto NestJS de prova, com os fontes de verdade
mkdir -p /tmp/prova-chamada && cd /tmp/prova-chamada && npm init -y
npm install socket.io@4 socket.io-client@4 @nestjs/core@10 @nestjs/common@10 \
            @nestjs/platform-express@10 @nestjs/websockets@10 \
            @nestjs/platform-socket.io@10 reflect-metadata rxjs typescript

mkdir src && cp ../../nest-chamadas/src/*.ts src/
cp ../../nest-chamadas/prova/main-de-prova.ts src/main.ts
cp ../../nest-chamadas/prova/tsconfig.json .
cp -r ../../nest-chamadas/public .
npx tsc

# 2. O stub do polaris.php (duas pessoas com a área 'chamadas')
mkdir stub && cp ../../nest-chamadas/prova/stub-polaris.php stub/polaris.php
(cd stub && php -S 127.0.0.1:8777 &)

# 3. O serviço, apontando pro stub
POLARIS_PHP_URL=http://127.0.0.1:8777/polaris.php node dist/main.js &

# 4. Os dois navegadores
CHROMIUM_BIN=/caminho/do/chromium node ../../nest-chamadas/prova/chamada-e2e.js
```

## O que a prova mede

Não "apareceu vídeo na tela" — um `<video>` preto também responde isso.
Ela lê `getStats()`, que é o próprio navegador contando:

- `connectionState` e `iceConnectionState` em `connected`
- bytes de vídeo enviados **e** recebidos, medidos duas vezes com cinco
  segundos de intervalo — o que importa é **crescerem**, porque contador
  parado num valor alto seria mídia que passou e travou
- o `<video>` remoto desenhado num canvas e lido pixel a pixel: tudo preto
  daria uma cor só

Resultado da execução de 15/09/2026, depois do conserto:

```
ANA                        BRUNO
estadoConexao  connected   connected
estadoIce      connected   connected
bytes enviados    294.326     294.332
bytes recebidos   294.332     294.326
codec          video/VP8   video/VP8
vídeo remoto   640x480, 119 cores distintas, tocando
```

## Sobre a câmera falsa

`--use-fake-device-for-media-stream` faz o Chromium gerar vídeo sintético
em vez de abrir hardware. O que passa pela pilha WebRTC depois disso é
idêntico: mesma negociação SDP, mesmo ICE, mesmos codecs, mesmo
transporte. É assim que o próprio Chromium é testado.

## O que esta prova NÃO cobre

- **Rede real.** Os dois navegadores estão na mesma máquina, então o ICE
  resolve por candidato local (host). Chamada entre redes diferentes
  depende de STUN/TURN, que não foi exercitado aqui. É o próximo teste.
- **O toque por WhatsApp.** O canal OpenWA foi respondido pelo stub. Só
  diz que a chamada segue quando o toque falha, não que o toque funciona.
- **Áudio.** A medição olha `kind === 'video'`. O áudio negocia junto, mas
  não foi contado.

## A prova de segurança (19/10/2026)

A prova de 15/09 mediu a mídia: dois navegadores, vídeo indo e voltando.
Ela não mediu quem **não** deveria entrar nem quem **não** deveria
interferir. `seguranca.js` mede isso com clientes Socket.IO de verdade
contra o gateway real, e um `polaris.php` de mentira (`stub-seguranca.php`)
com quatro pessoas e dois tokens que demoram 1,2 s para responder, como a
HostGator demora quando está longe.

São 38 conferências em seis grupos: autenticação, o ciclo completo,
quem é de fora, a janela antes da autenticação, o toque por WhatsApp e a
desistência antes de atenderem. Contra o gateway anterior, **11 falham**.
Os cinco defeitos que elas pegaram, todos corrigidos no
`calls.gateway.ts`:

1. **A janela antes da autenticação.** O `handleConnection` é assíncrono
   (pergunta ao PHP) e o Nest liga os eventos do socket antes de ele
   terminar. Com um token qualquer, durante a espera do PHP, dava para
   tocar no telefone de quem estivesse online. Agora nenhum evento passa
   antes da autenticação terminar.
2. **Ligar para quem está em conversa atropelava a conversa.** O convite
   novo sobrescrevia o estado de quem estava falando: a tela dele trocava
   para "recebendo chamada" e o "desligar" seguinte não chegava mais no
   outro lado. Agora quem liga recebe `destino_ocupado`.
3. **Sala alheia.** Oferta, resposta, ICE e desligar passavam de quem não
   estava na sala, bastando saber o nome dela, que viaja no link do
   WhatsApp. Agora só passam de quem está dentro.
4. **O toque por WhatsApp nunca completava a chamada.** Com o destino
   fora do app, o convite não era guardado, e quem entrava pelo link
   ficava sozinho em "Conectando…". A tela de quem ligou, além disso,
   cobria na hora o aviso "Avisei pelo WhatsApp" com uma tela de erro.
5. **Desistir antes de atenderem não cancelava.** O outro telefone seguia
   tocando e, se atendessem depois, a câmera de quem já tinha desistido
   ligava sozinha.

Com o conserto, as 38 passam, e a prova de mídia de 15/09 continua
`connected`, com o vídeo crescendo nos dois sentidos.

```bash
# Mesmo projeto Nest de prova do passo 1 acima, com os fontes de verdade.
mkdir stub-seg && cp ../../nest-chamadas/prova/stub-seguranca.php stub-seg/polaris.php
(cd stub-seg && PHP_CLI_SERVER_WORKERS=4 php -S 127.0.0.1:8777 &)
POLARIS_PHP_URL=http://127.0.0.1:8777/polaris.php \
POLARIS_CHAMADAS_HMAC_SECRET=segredo-de-bancada-nao-e-de-ninguem \
  node dist/main.js &
POLARIS_CHAMADAS_HMAC_SECRET=segredo-de-bancada-nao-e-de-ninguem \
  node ../../nest-chamadas/prova/seguranca.js
```

`PHP_CLI_SERVER_WORKERS` importa: o `php -S` atende um pedido por vez, e o
token lento seguraria os outros.
