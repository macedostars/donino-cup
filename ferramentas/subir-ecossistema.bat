@echo off
setlocal enabledelayedexpansion
title Stars Polaris 3.0 - subir o ecossistema
cls

REM ===========================================================================
REM  SUBIR O ECOSSISTEMA STARS POLARIS 3.0
REM ===========================================================================
REM  Este arquivo e a unica descricao executavel de como o ecossistema sobe.
REM  Ele vivia solto numa maquina so; agora esta aqui, e a troca de maquina
REM  passa a ser editar o bloco CAMINHOS abaixo, e mais nada.
REM
REM  O QUE ELE SOBE                                     PORTA
REM    Docker: PHP+Apache, MySQL, Redis, calls          80, 3306, 6379, 2705
REM    Servidor de jogos (Node)                         3000
REM    OpenWA - gateway de WhatsApp                     2785
REM    Tunel publico Ngrok -> OpenWA                    (URL do Ngrok)
REM
REM  O QUE ELE NAO SOBE
REM    O live-location (porta 4000). Se precisar dele, suba a mao.
REM ===========================================================================

REM --- CAMINHOS: a unica parte que muda de maquina para maquina --------------
set "DIR_DOCKER=%USERPROFILE%\Downloads\polaris-2026-09-16-completo-v3"
set "DIR_JOGOS=%DIR_DOCKER%"
set "DIR_OPENWA=%USERPROFILE%\openWA"
set "DIR_NGROK=%USERPROFILE%\Downloads\ngrok-v3-stable-windows-amd64"

REM --- COMPORTAMENTO --------------------------------------------------------
REM  RECRIAR=1 derruba os conteineres antes de subir (docker compose down).
REM  Isso APAGA volume anonimo. Se o MySQL do seu compose nao estiver num
REM  volume NOMEADO, cada arranque leva o banco junto. O script confere isso
REM  sozinho mais abaixo e avisa, mas a decisao e sua.
set "RECRIAR=1"

REM  Endereco do polaris.php para o servidor de jogos.
REM  O NOME IMPORTA: use POLARIS_PHP_URL, nao POLARIS_API_URL. No PHP esse
REM  segundo nome significa OUTRA coisa (a API do Railway, com
REM  POLARIS_API_KEY ao lado), e aqui o .env e compartilhado com o PHP.
set "URL_PHP=http://localhost/api/polaris.php"
set "PORTA_JOGOS=3000"
set "ORIGENS=http://localhost:3000,http://localhost"

echo =======================================================================
echo   STARS POLARIS 3.0 - SUBINDO O ECOSSISTEMA
echo =======================================================================

REM --- Confere os caminhos ANTES de comecar ---------------------------------
set "FALTOU="
if not exist "%DIR_DOCKER%"  ( echo [x] nao achei: %DIR_DOCKER%  & set "FALTOU=1" )
if not exist "%DIR_OPENWA%"  ( echo [x] nao achei: %DIR_OPENWA%  & set "FALTOU=1" )
if not exist "%DIR_NGROK%"   ( echo [x] nao achei: %DIR_NGROK%   & set "FALTOU=1" )
if defined FALTOU (
    echo.
    echo Corrija o bloco CAMINHOS no topo deste arquivo e rode de novo.
    pause
    exit /b 1
)

REM ===========================================================================
echo.
echo [1/4] Docker: PHP, MySQL, Redis e o servico de chamadas
REM ===========================================================================
cd /d "%DIR_DOCKER%"

if not exist ".env" (
    if exist ".env.example" (
        echo      criando .env a partir do .env.example
        copy /y ".env.example" ".env" >nul
    ) else (
        echo      [!] sem .env e sem .env.example - o PHP vai subir sem config
    )
)

REM  O MySQL esta num volume nomeado? Se nao, "docker compose down" leva o
REM  banco junto, toda vez, sem avisar.
if "%RECRIAR%"=="1" (
    set "TEM_VOLUME="
    for /f "delims=" %%v in ('docker compose config --volumes 2^>nul') do set "TEM_VOLUME=1"
    if not defined TEM_VOLUME (
        echo.
        echo      ======================================================
        echo      [!] ATENCAO: o compose nao declara volume NOMEADO.
        echo          Com RECRIAR=1, cada arranque apaga o banco.
        echo          Ponha um volume nomeado no polaris-db, ou mude
        echo          RECRIAR para 0 no topo deste arquivo.
        echo      ======================================================
        echo.
    )
    start "POLARIS DOCKER" powershell.exe -NoExit -NoProfile -Command  "cd '%DIR_DOCKER%'; Write-Host 'Recriando os conteineres...' -ForegroundColor Cyan; docker compose down; docker compose up -d --build; docker compose ps"
) else (
    start "POLARIS DOCKER" powershell.exe -NoExit -NoProfile -Command  "cd '%DIR_DOCKER%'; Write-Host 'Subindo os conteineres (sem recriar)...' -ForegroundColor Cyan; docker compose up -d; docker compose ps"
)

echo      aguardando o Apache responder na porta 80...
set "APACHE_OK="
for /l %%t in (1,1,60) do (
    if not defined APACHE_OK (
        powershell -NoProfile -Command "exit [int](-not (Test-NetConnection -ComputerName localhost -Port 80 -InformationLevel Quiet))" >nul 2>&1
        if !errorlevel! equ 0 ( set "APACHE_OK=1" ) else ( timeout /t 2 /nobreak >nul )
    )
)
if defined APACHE_OK ( echo      Apache respondeu. ) else ( echo      [!] o Apache nao respondeu em 2 min - siga, mas confira a janela do Docker. )

REM ===========================================================================
echo.
echo [2/4] Servidor de jogos (porta %PORTA_JOGOS%)
REM ===========================================================================
cd /d "%DIR_JOGOS%"

if not exist "node_modules" (
    echo      instalando dependencias do Node...
    call npm install
)

REM  As variaveis dos jogos entram UMA A UMA, e so se faltarem.
REM
REM  A versao anterior deste script testava "if not exist .env" aqui. Como o
REM  passo 1 acabara de criar esse mesmo arquivo, o teste dava sempre falso e
REM  o bloco inteiro NUNCA rodava: o servidor de jogos subia com 50 variaveis
REM  do PHP e nenhuma das dele. Testar por variavel, e nao por arquivo, e o
REM  que conserta isso sem precisar de um segundo .env.
if exist ".env" (
    findstr /B /C:"POLARIS_PHP_URL=" ".env" >nul 2>&1 || echo POLARIS_PHP_URL=%URL_PHP%>> ".env"
    findstr /B /C:"PORT=" ".env"            >nul 2>&1 || echo PORT=%PORTA_JOGOS%>> ".env"
    findstr /B /C:"ALLOWED_ORIGINS=" ".env" >nul 2>&1 || echo ALLOWED_ORIGINS=%ORIGENS%>> ".env"
) else (
    > ".env" echo POLARIS_PHP_URL=%URL_PHP%
    >>".env" echo PORT=%PORTA_JOGOS%
    >>".env" echo ALLOWED_ORIGINS=%ORIGENS%
)

start "POLARIS JOGOS" cmd /k "cd /d ""%DIR_JOGOS%"" && npm run dev"

REM ===========================================================================
echo.
echo [3/4] OpenWA - gateway de WhatsApp (porta 2785)
REM ===========================================================================
start "POLARIS OPENWA" cmd /k "cd /d ""%DIR_OPENWA%"" && npm start"

echo      aguardando o OpenWA responder...
set "OPENWA_OK="
for /l %%t in (1,1,45) do (
    if not defined OPENWA_OK (
        powershell -NoProfile -Command "exit [int](-not (Test-NetConnection -ComputerName localhost -Port 2785 -InformationLevel Quiet))" >nul 2>&1
        if !errorlevel! equ 0 ( set "OPENWA_OK=1" ) else ( timeout /t 2 /nobreak >nul )
    )
)
if defined OPENWA_OK ( echo      OpenWA respondeu. ) else ( echo      [!] o OpenWA nao respondeu - o tunel vai subir apontando pro vazio. )

REM ===========================================================================
echo.
echo [4/4] Tunel publico Ngrok -^> OpenWA
REM ===========================================================================
REM  O tunel e CIFRADO, nao e CONTROLADO: a URL do Ngrok e publica e esses
REM  enderecos sao varridos por robos. Quem chegar nela fala direto com o
REM  OpenWA, sem passar pelo PHP e sem login. O que protege e a chave do
REM  OpenWA (data/.api-key) - confira que ela existe antes de deixar o tunel
REM  aberto, e feche a janela quando terminar.
REM
REM  Se quiser uma tranca a mais, troque a linha abaixo por:
REM    ngrok.exe http 2785 --basic-auth "usuario:senha-que-voce-escolher"
cd /d "%DIR_NGROK%"
start "NGROK TUNNEL" cmd /k "ngrok.exe http 2785"

REM ===========================================================================
echo.
echo =======================================================================
echo   CONFERENCIA FINAL
echo =======================================================================
REM  A versao anterior imprimia "SISTEMA INTEGRADO OPERACIONAL" mesmo que
REM  tudo tivesse falhado. Agora cada porta e perguntada, e o texto diz o
REM  que foi medido.
REM ===========================================================================
call :conferir "Apache / PHP      " 80
call :conferir "MySQL             " 3306
call :conferir "Redis             " 6379
call :conferir "Chamadas (WebRTC) " 2705
call :conferir "Jogos             " %PORTA_JOGOS%
call :conferir "OpenWA            " 2785
echo.
echo   A URL publica do tunel esta na janela NGROK TUNNEL.
echo   O live-location (porta 4000) nao sobe por aqui.
echo =======================================================================
pause
exit /b 0

:conferir
powershell -NoProfile -Command "exit [int](-not (Test-NetConnection -ComputerName localhost -Port %2 -InformationLevel Quiet))" >nul 2>&1
if %errorlevel% equ 0 ( echo   [ok]   %~1 porta %2 ) else ( echo   [FORA] %~1 porta %2 )
exit /b 0
