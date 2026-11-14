@echo off
setlocal enabledelayedexpansion
title Stars Polaris 3.0 - Ecossistema Completo
cls

REM ===========================================================================
REM  INICIAR ECOSSISTEMA STARS POLARIS (SCRIPT UNICO CONSOLIDADO)
REM ===========================================================================
REM  Substitui: subir-ecossistema.bat, subir_ecossistema_starspolaris.rapido.bat,
REM             Iniciar_Studio_e_Revenue.bat, Abrir_Stars_Polaris_Global_Experience.bat
REM             e Iniciar_Polaris_Estavel.bat.
REM
REM  Trocar de maquina: edite apenas o bloco CAMINHOS abaixo.
REM  Se um servico ja estiver escutando na porta, ele nao abre outro por cima.
REM ===========================================================================

REM --- CAMINHOS --------------------------------------------------------------
set "DIR_DOCKER=%USERPROFILE%\Downloads\polaris-2026-09-16-completo-v3"
set "DIR_JOGOS=%DIR_DOCKER%"
set "DIR_OPENWA=%USERPROFILE%\openWA"
set "DIR_GLOBAL=%USERPROFILE%\Downloads\polaris-global-experience"
set "DIR_STUDIO=%USERPROFILE%\Downloads\3-stars-polaris-studio"
set "DIR_REVENUE=%USERPROFILE%\Downloads\2-revenue-engine"
set "DIR_NGROK=%USERPROFILE%\Downloads\ngrok-v3-stable-windows-amd64"
set "APP_DOCKER=%LocalAppData%\Programs\DockerDesktop\Docker Desktop.exe"

REM --- OPCOES ----------------------------------------------------------------
set "RECRIAR=0"
set "SERVICOS="
set "SUBIR_PG_WSL=1"
set "TUNEL=0"
set "URL_PHP=http://localhost/api/polaris.php"
set "ORIGENS=http://localhost:3000,http://localhost"
set "PORTA_JOGOS=3000"

echo =======================================================================
echo   STARS POLARIS 3.0 - SUBINDO ECOSSISTEMA UNIFICADO
echo =======================================================================

REM --- Conferencia basica de ferramentas -------------------------------------
set "FALTOU="
if not exist "%DIR_DOCKER%"  ( echo [x] pasta ausente: !DIR_DOCKER! & set "FALTOU=1" )
if not exist "%DIR_OPENWA%"  ( echo [x] pasta ausente: !DIR_OPENWA! & set "FALTOU=1" )
where docker >nul 2>&1 || ( echo [x] comando docker nao encontrado & set "FALTOU=1" )
where curl.exe >nul 2>&1 || ( echo [x] comando curl.exe nao encontrado & set "FALTOU=1" )
if defined FALTOU (
    echo.
    echo Corrija os caminhos no topo deste arquivo e rode novamente.
    pause
    exit /b 1
)

REM ===========================================================================
echo.
echo [1/7] Docker: site PHP (80/8080), MySQL (3306), Calls (2705), Redis (6379)
REM ===========================================================================
set "DOCKER_OK="
docker info >nul 2>&1 && set "DOCKER_OK=1"
if not defined DOCKER_OK call :ligar_docker
if defined DOCKER_OK (
    pushd "%DIR_DOCKER%"
    if not exist ".env" if exist ".env.example" copy /y ".env.example" ".env" >nul
    if "%RECRIAR%"=="1" (
        echo      [aviso] RECRIAR=1: derrubando conteineres...
        docker compose down
    )
    docker compose up -d --build %SERVICOS%
    if errorlevel 1 docker compose up -d %SERVICOS%
    popd
    echo      aguardando porta 80...
    for /l %%t in (1,1,30) do (
        call :porta_aberta 80
        if "!ABERTA!"=="1" goto :docker_pronto
        timeout /t 2 /nobreak >nul
    )
    :docker_pronto
) else (
    echo      [aviso] Docker nao respondeu; seguindo com os servicos Node.
)

REM ===========================================================================
echo.
echo [2/7] PostgreSQL WSL2 - porta 5433
REM ===========================================================================
if "%SUBIR_PG_WSL%"=="1" (
    call :porta_aberta 5433
    if "!ABERTA!"=="1" (
        echo      PostgreSQL ja esta escutando na porta 5433.
    ) else (
        echo      iniciando PostgreSQL no WSL2...
        start "Polaris PostgreSQL WSL2 :5433" /min wsl -u root -- sh -c "service postgresql start && exec tail -f /dev/null"
        timeout /t 2 /nobreak >nul
    )
) else (
    echo      SUBIR_PG_WSL=0 - pulado.
)

REM ===========================================================================
echo.
echo [3/7] Servidor de Jogos (Node) - porta %PORTA_JOGOS%
REM ===========================================================================
call :porta_aberta %PORTA_JOGOS%
if "!ABERTA!"=="1" (
    echo      Jogos ja estao escutando na porta %PORTA_JOGOS%.
) else (
    pushd "%DIR_JOGOS%"
    if not exist "node_modules" call npm install
    call :env_jogos POLARIS_PHP_URL "%URL_PHP%"
    call :env_jogos ALLOWED_ORIGINS "%ORIGENS%"
    popd
    start "POLARIS JOGOS :%PORTA_JOGOS%" /D "%DIR_JOGOS%" cmd /k npm run dev
)

REM ===========================================================================
echo.
echo [4/7] OpenWA + Chamadas - porta 2785
REM ===========================================================================
call :porta_aberta 2785
if "!ABERTA!"=="1" (
    echo      OpenWA ja esta escutando na porta 2785.
) else (
    start "POLARIS OPENWA :2785" /D "%DIR_OPENWA%" cmd /k npm start
    echo      aguardando OpenWA (ate 3 min)...
    for /l %%t in (1,1,60) do (
        call :porta_aberta 2785
        if "!ABERTA!"=="1" goto :openwa_pronto
        timeout /t 3 /nobreak >nul
    )
    :openwa_pronto
)

REM ===========================================================================
echo.
echo [5/7] Polaris Global Experience - porta 8700
REM ===========================================================================
if exist "%DIR_GLOBAL%\server.mjs" (
    call :porta_aberta 8700
    if "!ABERTA!"=="1" (
        echo      Global Experience ja esta escutando na porta 8700.
    ) else (
        start "POLARIS GLOBAL EXPERIENCE :8700" /D "%DIR_GLOBAL%" cmd /k node server.mjs
    )
) else (
    echo      [aviso] server.mjs nao encontrado em %DIR_GLOBAL%
)

REM ===========================================================================
echo.
echo [6/7] Stars Polaris Studio - porta 8710
REM ===========================================================================
if exist "%DIR_STUDIO%\package.json" (
    call :porta_aberta 8710
    if "!ABERTA!"=="1" (
        echo      Studio ja esta escutando na porta 8710.
    ) else (
        start "STARS POLARIS STUDIO :8710" /D "%DIR_STUDIO%" cmd /k npm run dev
    )
) else (
    echo      [aviso] package.json nao encontrado em %DIR_STUDIO%
)

REM ===========================================================================
echo.
echo [7/7] Polaris Revenue Engine - porta 8720
REM ===========================================================================
if exist "%DIR_REVENUE%\package.json" (
    call :porta_aberta 8720
    if "!ABERTA!"=="1" (
        echo      Revenue Engine ja esta escutando na porta 8720.
    ) else (
        start "POLARIS REVENUE ENGINE :8720" /D "%DIR_REVENUE%" cmd /k npm run dev
    )
) else (
    echo      [aviso] package.json nao encontrado em %DIR_REVENUE%
)

REM ===========================================================================
REM  Tunel Ngrok (opcional - exige TUNEL=1 e NGROK_AUTH=usuario:senha)
REM ===========================================================================
if "%TUNEL%"=="1" (
    if not defined NGROK_AUTH (
        echo.
        echo [aviso] TUNEL=1 sem NGROK_AUTH definida nas variaveis do Windows - tunel nao aberto.
    ) else if exist "%DIR_NGROK%\ngrok.exe" (
        start "NGROK TUNNEL :2785" /D "%DIR_NGROK%" cmd /k ngrok.exe http 2785 --basic-auth "%NGROK_AUTH%"
    )
)

REM ===========================================================================
echo.
echo =======================================================================
echo   CONFERENCIA FINAL DE PORTAS
echo =======================================================================
call :status_porta 80   "Site PHP / Apache (Core)"
call :status_porta 3306 "MySQL 8.0 (polaris-database)"
call :status_porta 6379 "Redis (polaris-cache)"
call :status_porta 2705 "Polaris Calls (Docker)"
call :status_porta 2785 "OpenWA + Chamadas"
call :status_porta 3000 "Servidor de Jogos"
call :status_porta 5433 "PostgreSQL (WSL2)"
call :status_porta 8700 "Polaris Global Experience"
call :status_porta 8710 "Stars Polaris Studio API"
call :status_porta 8720 "Polaris Revenue Engine"
echo =======================================================================
echo.
pause
exit /b 0

REM --- SUBROTINAS ------------------------------------------------------------
:ligar_docker
if not exist "%APP_DOCKER%" (
    echo      [aviso] Docker Desktop nao encontrado em %APP_DOCKER%
    exit /b 1
)
echo      iniciando Docker Desktop...
start "" "%APP_DOCKER%"
for /l %%i in (1,1,36) do (
    timeout /t 5 /nobreak >nul
    docker info >nul 2>&1 && (
        set "DOCKER_OK=1"
        exit /b 0
    )
)
exit /b 1

:porta_aberta
set "ABERTA=0"
netstat -ano | findstr /R /C:":%~1 .*LISTENING" >nul 2>&1 && set "ABERTA=1"
exit /b 0

:status_porta
call :porta_aberta %~1
if "!ABERTA!"=="1" (
    echo   [ok]   porta %~1 - %~2
) else (
    echo   [FORA] porta %~1 - %~2
)
exit /b 0

:env_jogos
set "CHAVE=%~1"
set "VALOR=%~2"
set "ARQ=%DIR_JOGOS%\.env"
if not exist "%ARQ%" type nul > "%ARQ%"
findstr /B /C:"%CHAVE%=" "%ARQ%" >nul 2>&1 && exit /b 0
echo %CHAVE%=%VALOR%>> "%ARQ%"
exit /b 0
