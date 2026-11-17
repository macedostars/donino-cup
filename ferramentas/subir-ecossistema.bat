@echo off
setlocal enabledelayedexpansion
title Stars Polaris 3.0 - subir o ecossistema
cls

REM ===========================================================================
REM  SUBIR O ECOSSISTEMA STARS POLARIS 3.0
REM ===========================================================================
REM  Este arquivo e a unica descricao executavel de como o ecossistema sobe.
REM  Trocar de maquina e editar o bloco CAMINHOS abaixo, e mais nada.
REM
REM  O QUE ELE SOBE                                      ONDE
REM    Docker: site PHP+Apache, banco MySQL e o resto    porta 80 e conteineres
REM      do docker-compose.yml da pasta DIR_DOCKER
REM    Servidor de jogos, em Node                        porta 3000
REM    OpenWA, o WhatsApp, com as chamadas dentro dele   porta 2785
REM    Tunel publico do Ngrok para o OpenWA              URL na janela do Ngrok
REM
REM  O QUE ELE NAO SOBE
REM    O live-location, porta 4000. Se precisar dele, suba a mao.
REM
REM  Se um servico ja estiver de pe, ele nao abre outro por cima. No fim,
REM  cada servico e MEDIDO, e a tela diz [ok] ou [FORA] linha por linha.
REM
REM  Nenhuma mensagem deste arquivo usa ponto de exclamacao: com a expansao
REM  atrasada ligada na linha 2, o cmd come esse caractere e o texto sai
REM  mutilado na tela.
REM ===========================================================================

REM --- CAMINHOS: a unica parte que muda de maquina para maquina --------------
set "DIR_DOCKER=%USERPROFILE%\Downloads\polaris-2026-09-16-completo-v3"
set "DIR_JOGOS=%DIR_DOCKER%"
set "DIR_OPENWA=%USERPROFILE%\openWA"
set "DIR_NGROK=%USERPROFILE%\Downloads\ngrok-v3-stable-windows-amd64"
set "APP_DOCKER=%ProgramFiles%\Docker\Docker\Docker Desktop.exe"

REM --- COMPORTAMENTO --------------------------------------------------------
REM  RECRIAR=0, o padrao: so "docker compose up -d --build". Sobe o que
REM  estiver parado, reconstroi so o que mudou e nao mexe no que ja esta de
REM  pe. E o arranque do dia a dia, e nao arrisca o banco.
REM
REM  RECRIAR=1: derruba os conteineres antes, com "docker compose down".
REM  Se o MySQL nao estiver num volume NOMEADO, o banco volta VAZIO: o down
REM  nao apaga o volume anonimo, mas o up seguinte cria outro e nao monta o
REM  antigo. O script olha o compose e pede confirmacao antes de derrubar.
set "RECRIAR=0"

REM  SERVICOS vazio sobe todos os servicos do docker-compose.yml. Para subir
REM  so os que tem uso, ponha os nomes que "docker compose config --services"
REM  imprime, separados por espaco. Dois candidatos a ficar de fora: o Redis,
REM  que nenhum codigo do projeto usa, e o OpenWA do Docker, que fica parado
REM  ou reiniciando porque quem atende na 2785 e o OpenWA desta maquina.
set "SERVICOS="

REM  TUNEL=1 abre o Ngrok (exige NGROK_AUTH=usuario:senha no ambiente). Com 0
REM  (padrao seguro), o OpenWA e as chamadas ficam so nesta maquina.
set "TUNEL=0"

REM  Endereco do polaris.php para o servidor de jogos. O NOME IMPORTA: use
REM  POLARIS_PHP_URL, nao POLARIS_API_URL. No PHP esse segundo nome significa
REM  OUTRA coisa, a API do Railway com POLARIS_API_KEY ao lado, e aqui o .env
REM  e compartilhado com o PHP. Sem POLARIS_PHP_URL, os jogos conferem o
REM  login no site de producao, e nao no PHP desta maquina.
set "URL_PHP=http://localhost/api/polaris.php"
set "ORIGENS=http://localhost:3000,http://localhost"
REM  PORTA_JOGOS so serve para a conferencia: o servidor de jogos usa 3000
REM  quando o .env nao diz outra porta.
set "PORTA_JOGOS=3000"

echo =======================================================================
echo   STARS POLARIS 3.0 - SUBINDO O ECOSSISTEMA
echo =======================================================================

REM --- Confere caminhos e ferramentas ANTES de comecar ----------------------
set "FALTOU="
if not exist "%DIR_DOCKER%" ( echo [x] nao achei a pasta: !DIR_DOCKER! & set "FALTOU=1" )
if not exist "%DIR_OPENWA%" ( echo [x] nao achei a pasta: !DIR_OPENWA! & set "FALTOU=1" )
if "%TUNEL%"=="1" if not exist "%DIR_NGROK%\ngrok.exe" ( echo [x] nao achei o ngrok.exe em: !DIR_NGROK! & set "FALTOU=1" )
where docker >nul 2>&1
if errorlevel 1 ( echo [x] nao achei o comando docker - o Docker Desktop esta instalado? & set "FALTOU=1" )
where curl.exe >nul 2>&1
if errorlevel 1 ( echo [x] nao achei o curl.exe, que mede os servicos - ele vem no Windows 10 de 2018 em diante & set "FALTOU=1" )
if defined FALTOU (
    echo.
    echo Corrija o bloco CAMINHOS no topo deste arquivo e rode de novo.
    pause
    exit /b 1
)

REM  O relogio comeca aqui; a conferencia diz quanto cada etapa levou.
call :agora
set /a "T0=AGORA"

REM ===========================================================================
echo.
echo [1/4] Docker: o motor e os conteineres
REM ===========================================================================
REM  A versao anterior mandava os comandos sem saber se o motor do Docker
REM  estava ligado. Com o Docker Desktop fechado, os tres falhavam com
REM  "failed to connect to the docker API at npipe" numa janela a parte, e o
REM  resto subia como se nada fosse. Agora o script liga o Docker Desktop se
REM  precisar, espera o motor responder e roda o compose NESTA janela, onde o
REM  erro aparece e o script fica sabendo dele.
set "DOCKER_OK="
docker info >nul 2>&1
if not errorlevel 1 set "DOCKER_OK=1"
if not defined DOCKER_OK call :ligar_motor
if not defined DOCKER_OK (
    echo      [aviso] o motor do Docker nao respondeu em 3 minutos. O site, o
    echo              banco e o login local dos jogos dependem dele. O resto
    echo              sobe assim mesmo, e a conferencia mostra o que ficou fora.
    goto :jogos
)

pushd "%DIR_DOCKER%"

if not exist ".env" (
    if exist ".env.example" (
        echo      criando o .env a partir do .env.example
        copy /y ".env.example" ".env" >nul
    ) else (
        echo      [aviso] sem .env e sem .env.example - o PHP vai subir sem config
    )
)

REM  Enquanto o compose tiver a linha "version:" no topo, o Docker avisa que
REM  ela e obsoleta. O aviso nao quebra nada; o script so diz o que ele e.
for %%f in (docker-compose.yml docker-compose.yaml compose.yml compose.yaml) do (
    if exist "%%f" (
        findstr /B /C:"version:" "%%f" >nul 2>&1
        if not errorlevel 1 echo      [i] o %%f ainda tem a linha "version:" no topo, e o Docker vai avisar que ela e obsoleta. Apagar essa linha tira o aviso e nao muda mais nada.
    )
)

if "%RECRIAR%"=="1" call :derrubar

echo      docker compose up -d --build %SERVICOS%
docker compose up -d --build %SERVICOS%
if errorlevel 1 (
    echo      [aviso] o compose falhou ao construir ou subir - a mensagem dele esta acima.
    echo              Tento de novo sem reconstruir, com as imagens que ja existem...
    docker compose up -d %SERVICOS%
    if errorlevel 1 echo      [aviso] falhou de novo - os conteineres ficam como estavam.
)
popd

echo      esperando o site responder na porta 80...
set "SITE_OK="
for /l %%t in (1,1,40) do (
    if not defined SITE_OK (
        call :http "http://localhost/"
        if not "!COD!"=="000" ( set "SITE_OK=1" ) else ( timeout /t 3 /nobreak >nul )
    )
)
if defined SITE_OK ( echo      o site respondeu. ) else ( echo      [aviso] o site nao respondeu em 2 minutos - leia as mensagens do compose acima. )

:jogos
call :agora
set /a "T1=AGORA"
REM ===========================================================================
echo.
echo [2/4] Servidor de jogos - porta %PORTA_JOGOS%
REM ===========================================================================
cd /d "%DIR_JOGOS%"

if not exist "node_modules" (
    echo      instalando as dependencias do Node...
    call npm install
)

REM  As variaveis dos jogos entram UMA A UMA, e so se faltarem.
REM
REM  A versao anterior testava "if not exist .env" aqui. Como o passo 1
REM  acabara de criar esse mesmo arquivo, o teste dava sempre falso e o bloco
REM  NUNCA rodava: o servidor de jogos subia com as 50 variaveis do PHP e
REM  nenhuma das dele. Testar por variavel, e nao por arquivo, conserta isso
REM  sem um segundo .env.
REM
REM  PORT nao entra: os jogos ja usam 3000 quando ela falta, e PORT num .env
REM  que outros servicos tambem leem pode mudar a porta de um deles.
set "ENV_MUDOU="
call :env_jogos POLARIS_PHP_URL "%URL_PHP%"
call :env_jogos ALLOWED_ORIGINS "%ORIGENS%"

set "JOGOS_ABERTO="
call :http "http://localhost:%PORTA_JOGOS%/"
if "%COD%"=="000" (
    start "POLARIS JOGOS" /D "%DIR_JOGOS%" cmd /k npm run dev
    set "JOGOS_ABERTO=1"
) else (
    echo      os jogos ja estavam de pe - nao abri outra janela.
    if defined ENV_MUDOU echo      [aviso] o .env mudou agora: feche a janela dos jogos e rode este arquivo de novo para valer.
)

call :agora
set /a "T2=AGORA"
REM ===========================================================================
echo.
echo [3/4] OpenWA, com as chamadas dentro dele - porta 2785
REM ===========================================================================
REM  Nesta maquina as chamadas rodam DENTRO do processo do OpenWA: o log dele
REM  imprime "[CallsGateway] CONECTOU slug=..." e e ele que serve a pagina
REM  /assets/chamadas/ e a rota /api/chamadas/pessoas. Subir o OpenWA e subir
REM  as chamadas. Dois OpenWA na mesma sessao do WhatsApp brigam por ela, por
REM  isso o script so abre um se nenhum estiver atendendo.
set "OPENWA_OK="
call :http "http://localhost:2785/"
if not "%COD%"=="000" (
    set "OPENWA_OK=1"
    echo      o OpenWA ja estava de pe - nao abri outro.
    goto :tunel
)
start "POLARIS OPENWA" /D "%DIR_OPENWA%" cmd /k npm start

echo      esperando o OpenWA responder...
for /l %%t in (1,1,30) do (
    if not defined OPENWA_OK (
        call :http "http://localhost:2785/"
        if not "!COD!"=="000" ( set "OPENWA_OK=1" ) else ( timeout /t 3 /nobreak >nul )
    )
)
if defined OPENWA_OK ( echo      o OpenWA respondeu. ) else ( echo      [aviso] o OpenWA nao respondeu em 90 segundos - veja a janela POLARIS OPENWA. )

:tunel
call :agora
set /a "T3=AGORA"
REM ===========================================================================
echo.
echo [4/4] Tunel publico do Ngrok para o OpenWA
REM ===========================================================================
REM  O tunel e CIFRADO, nao e CONTROLADO: a URL do Ngrok e publica e esses
REM  enderecos sao varridos por robos. Quem chegar nela fala direto com o
REM  OpenWA, sem passar pelo PHP. O que protege a API do WhatsApp e a chave do
REM  OpenWA, em data\.api-key. A pagina de chamadas e aberta de proposito, e
REM  quem barra e o login dela, o token do Polaris. Feche a janela do tunel
REM  quando ninguem de fora for usar.
REM
REM  Para abrir com seguranca, defina NGROK_AUTH=usuario:senha antes de
REM  ativar TUNEL=1; o comando exige autenticacao basica:
REM    ngrok.exe http 2785 --basic-auth "usuario:senha-que-voce-escolher"
if not "%TUNEL%"=="1" (
    echo      TUNEL=0 no topo do arquivo - o tunel fica fechado.
    goto :conferencia
)
if not defined NGROK_AUTH (
    echo      [aviso] TUNEL=1 exige NGROK_AUTH=usuario:senha no ambiente - tunel bloqueado por seguranca.
    goto :conferencia
)
if not defined OPENWA_OK (
    echo      [aviso] sem o OpenWA de pe, o tunel apontaria para o vazio - nao abri.
    echo              Quando ele subir, rode na pasta do Ngrok: ngrok.exe http 2785 --basic-auth usuario:senha
    goto :conferencia
)
set "TUNEL_OK="
call :tunel_aberto
if defined TUNEL_OK (
    echo      o tunel ja estava aberto - nao abri outro.
    goto :conferencia
)
start "NGROK TUNNEL" /D "%DIR_NGROK%" cmd /k ngrok.exe http 2785 --basic-auth "%NGROK_AUTH%"

echo      esperando o Ngrok abrir o tunel...
for /l %%t in (1,1,10) do (
    if not defined TUNEL_OK (
        call :tunel_aberto
        if not defined TUNEL_OK timeout /t 2 /nobreak >nul
    )
)

:conferencia
call :agora
set /a "T4=AGORA"
REM  Os jogos abertos no passo 2 levam uns segundos para atender. Quase
REM  sempre os passos 3 e 4 cobrem esse tempo; quando os dois pulam, porque
REM  o OpenWA e o tunel ja estavam de pe, a conferencia chegava antes do
REM  Node e dava [FORA] num servidor que ainda estava subindo. Por isso ela
REM  espera ate 30 segundos, e so quando os jogos abriram nesta rodada.
if defined JOGOS_ABERTO call :esperar_jogos
call :agora
set /a "T5=AGORA"
REM ===========================================================================
echo.
echo =======================================================================
echo   CONFERENCIA FINAL - cada linha foi medida agora
echo =======================================================================
REM  A versao anterior imprimia uma frase de vitoria mesmo com tudo
REM  quebrado. Aqui nenhuma linha e escrita sem uma medicao por tras.
REM ===========================================================================
set /a FORAS=0
call :medir_http "Site PHP+Apache na 80" "http://localhost/"
call :medir_http "Jogos na %PORTA_JOGOS%" "http://localhost:%PORTA_JOGOS%/"
call :medir_http "OpenWA na 2785" "http://localhost:2785/"
call :medir_chamadas
call :medir_tunel
call :medir_conteineres
echo.
if !FORAS! equ 0 ( echo   Nenhuma linha [FORA] ou [ERRO] nesta medicao. ) else ( echo   Linhas com problema: !FORAS! - comece por elas. )
REM  Quanto levou ate tudo estar de pe e medido. E o numero que responde
REM  "subiu mais rapido?" na maquina de verdade: rode duas vezes e compare.
REM  A espera pelos jogos antes da conferencia conta nos jogos, e as quatro
REM  etapas somam o total.
call :intervalo %T0% %T1%
set "D_DOCKER=!DUR!"
call :intervalo %T1% %T2%
set "D_JOGOS=!DUR!"
call :intervalo %T4% %T5%
set /a "D_JOGOS+=DUR"
call :intervalo %T2% %T3%
set "D_OPENWA=!DUR!"
call :intervalo %T3% %T4%
set "D_TUNEL=!DUR!"
call :intervalo %T0% %T5%
set "D_TOTAL=!DUR!"
if defined SEM_RELOGIO (
    echo   Tempo: o relogio deste Windows veio num formato que o script nao le - cronometre a mao.
) else (
    echo   Tempo ate a conferencia: !D_TOTAL! s - Docker !D_DOCKER! s, jogos !D_JOGOS! s, OpenWA !D_OPENWA! s, tunel !D_TUNEL! s
)
echo.
if defined TUNEL_OK echo   A URL publica do tunel esta na janela NGROK TUNNEL. Feche aquela janela quando ninguem de fora for usar.
echo   O live-location, porta 4000, nao sobe por aqui.
echo =======================================================================
pause
exit /b 0


REM ===========================================================================
REM  SUB-ROTINAS
REM ===========================================================================

:http
REM  Pergunta a URL e guarda o codigo HTTP em COD. 000 = ninguem atendeu.
set "COD=000"
for /f "delims=" %%c in ('curl.exe -s -o nul --noproxy "*" --connect-timeout 2 -m 4 -w "%%{http_code}" "%~1" 2^>nul') do set "COD=%%c"
exit /b 0

:agora
REM  Segundos desde a meia-noite, pelo relogio do Windows. O formato da hora
REM  muda com o idioma, 9:05:23,45 ou 09:05:23.45: espaco vira zero, e o
REM  1xx-100 tira o zero da frente, que o set /a leria como octal. Hora que
REM  nao da para ler nao vira numero inventado: marca SEM_RELOGIO.
set "AGORA="
for /f "tokens=1-3 delims=:.," %%a in ("%TIME: =0%") do set /a "AGORA=(1%%a-100)*3600+(1%%b-100)*60+(1%%c-100)" 2>nul
if not defined AGORA set "SEM_RELOGIO=1"
if not defined AGORA set "AGORA=0"
exit /b 0

:intervalo
REM  Segundos entre dois instantes de :agora; virar a meia-noite no meio
REM  nao da numero negativo.
set /a "DUR=%~2-%~1"
if !DUR! lss 0 set /a "DUR+=86400"
exit /b 0

:ligar_motor
if exist "%APP_DOCKER%" (
    echo      o motor do Docker esta desligado - abrindo o Docker Desktop...
    start "" "%APP_DOCKER%"
) else (
    echo      o motor do Docker esta desligado, e nao achei o Docker Desktop em:
    echo          !APP_DOCKER!
    echo      Abra o Docker Desktop pelo menu Iniciar - eu espero.
)
echo      esperando o motor responder, ate 3 minutos...
for /l %%t in (1,1,60) do (
    if not defined DOCKER_OK (
        docker info >nul 2>&1
        if errorlevel 1 ( timeout /t 3 /nobreak >nul ) else ( set "DOCKER_OK=1" )
    )
)
if defined DOCKER_OK echo      o motor do Docker respondeu.
exit /b 0

:esperar_jogos
REM  Pergunta uma vez antes de escrever qualquer coisa: na subida normal os
REM  jogos ja atendem aqui, e a tela fica como estava.
set "JOGOS_OK="
call :http "http://localhost:%PORTA_JOGOS%/"
if not "%COD%"=="000" exit /b 0
echo.
echo      Os jogos abriram no passo 2 e ainda nao atendem na porta %PORTA_JOGOS% - espero ate 30 segundos...
for /l %%t in (1,1,15) do (
    if not defined JOGOS_OK (
        timeout /t 2 /nobreak >nul
        call :http "http://localhost:%PORTA_JOGOS%/"
        if not "!COD!"=="000" set "JOGOS_OK=1"
    )
)
if defined JOGOS_OK ( echo      os jogos responderam. ) else ( echo      [aviso] os jogos nao responderam em 30 segundos - veja a janela POLARIS JOGOS. )
exit /b 0

:derrubar
REM  O MySQL esta num volume nomeado? Se nao, depois do down o banco volta
REM  vazio, toda vez, sem avisar.
set "TEM_VOLUME="
for /f "delims=" %%v in ('docker compose config --volumes 2^>nul') do set "TEM_VOLUME=1"
echo.
echo      RECRIAR=1: vou derrubar os conteineres antes de subir.
if not defined TEM_VOLUME (
    echo      ======================================================
    echo      ATENCAO: este compose nao declara volume NOMEADO.
    echo      Depois do down, o MySQL sobe com um volume novo e o
    echo      banco aparece VAZIO. Os dados antigos ficam num
    echo      volume solto, que o up nao monta de volta.
    echo      ======================================================
)
choice /C SN /N /M "     Derrubar mesmo assim? [S/N] "
REM  So o S derruba, que e o codigo 1. O N da 2, erro do choice da 255 e
REM  Ctrl+C no meio da pergunta da 0: na duvida, o banco fica.
if errorlevel 2 goto :derrubar_nao
if not errorlevel 1 goto :derrubar_nao
docker compose down
exit /b 0
:derrubar_nao
echo      sem derrubar - sigo so com o up.
exit /b 0

:env_jogos
REM  Escreve NOME=valor no .env so se NOME ainda nao estiver la. Antes da
REM  primeira linha nova vai uma quebra de linha: se o arquivo terminar sem
REM  ela, a variavel nova grudaria na ultima linha e estragaria as duas.
if exist ".env" (
    findstr /B /C:"%~1=" ".env" >nul 2>&1
    if not errorlevel 1 exit /b 0
    if not defined ENV_MUDOU >>".env" echo.
)
>>".env" echo %~1=%~2
set "ENV_MUDOU=1"
echo      .env: acrescentei %~1
exit /b 0

:tunel_aberto
REM  O painel local do Ngrok, na 4040, lista os tuneis abertos.
set "TUNEIS=%TEMP%\polaris-tuneis.json"
del "%TUNEIS%" >nul 2>&1
curl.exe -s --noproxy "*" -m 3 -o "%TUNEIS%" http://127.0.0.1:4040/api/tunnels 2>nul
findstr /C:"public_url" "%TUNEIS%" >nul 2>&1
if not errorlevel 1 set "TUNEL_OK=1"
del "%TUNEIS%" >nul 2>&1
exit /b 0

:medir_http
REM  Qualquer resposta HTTP conta como de pe; 000 quer dizer que ninguem
REM  atendeu. Resposta 5xx e erro do proprio servico.
call :http "%~2"
set "C1=%COD:~0,1%"
if "%COD%"=="000" (
    echo   [FORA] %~1 - ninguem atendeu
    set /a FORAS+=1
) else if "%C1%"=="5" (
    echo   [ERRO] %~1 - respondeu com erro HTTP %COD%
    set /a FORAS+=1
) else (
    echo   [ok]   %~1 - respondeu HTTP %COD%
)
exit /b 0

:medir_chamadas
REM  Sem token, a rota de pessoas TEM que recusar com 401 ou 403. Essa recusa
REM  e a prova de que o modulo de chamadas esta montado no OpenWA e pedindo
REM  login. 404 quer dizer que o OpenWA desta pasta nao tem as chamadas, e
REM  200 quer dizer que a lista de pessoas saiu sem login nenhum.
call :http "http://localhost:2785/api/chamadas/pessoas"
if "%COD%"=="401" ( echo   [ok]   Chamadas na 2785 - recusou sem login, como deve & exit /b 0 )
if "%COD%"=="403" ( echo   [ok]   Chamadas na 2785 - recusou sem login, como deve & exit /b 0 )
set /a FORAS+=1
if "%COD%"=="000" ( echo   [FORA] Chamadas na 2785 - ninguem atendeu & exit /b 0 )
if "%COD%"=="404" ( echo   [FORA] Chamadas na 2785 - o OpenWA atende, mas sem a rota de chamadas & exit /b 0 )
if "%COD%"=="200" ( echo   [ERRO] Chamadas na 2785 - entregou a lista de pessoas SEM login & exit /b 0 )
echo   [ERRO] Chamadas na 2785 - respondeu HTTP %COD% - veja a janela POLARIS OPENWA
exit /b 0

:medir_tunel
if not "%TUNEL%"=="1" ( echo   [--]   Tunel Ngrok - fechado, TUNEL=0 no topo & exit /b 0 )
set "TUNEL_OK="
call :tunel_aberto
if defined TUNEL_OK ( echo   [ok]   Tunel Ngrok - aberto, a URL esta na janela NGROK TUNNEL ) else ( echo   [FORA] Tunel Ngrok - o Ngrok desta maquina nao tem tunel aberto & set /a FORAS+=1 )
exit /b 0

:medir_conteineres
REM  As portas 3306, 6379 e 2705 NAO sao medidas por fora: o compose nao as
REM  publica para o Windows, e perguntar a elas dava [FORA] com o servico de
REM  pe. Quem diz o estado de cada conteiner e o proprio Docker. Conteiner
REM  parado so conta como problema se ele devia estar de pe: todos, com
REM  SERVICOS vazio, ou so os da lista.
if not defined DOCKER_OK (
    echo   [FORA] Docker - o motor nao respondeu; site, banco e conteineres fora
    set /a FORAS+=1
    exit /b 0
)
pushd "%DIR_DOCKER%"
set "ACHOU="
set "LISTA= %SERVICOS% "
for /f "tokens=1,2" %%a in ('docker compose ps -a --format "{{.Service}} {{.State}}" 2^>nul') do (
    set "ACHOU=1"
    set "ESPERADO=1"
    if defined SERVICOS if "!LISTA: %%a =!"=="!LISTA!" set "ESPERADO="
    if /i "%%b"=="running" (
        echo   [ok]   conteiner %%a - rodando
    ) else if defined ESPERADO (
        echo   [FORA] conteiner %%a - %%b
        set /a FORAS+=1
    ) else (
        echo   [--]   conteiner %%a - %%b, fora da lista SERVICOS
    )
)
if not defined ACHOU (
    echo   [FORA] Docker - nao consegui ler o estado dos conteineres; a tabela do compose vem abaixo
    set /a FORAS+=1
    docker compose ps -a
)
popd
exit /b 0
