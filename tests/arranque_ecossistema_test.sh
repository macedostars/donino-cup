#!/usr/bin/env bash
# O script que sobe o ecossistema — as regras que não podem voltar a quebrar.
#
# POR QUE ISTO EXISTE
#
# Este arquivo passou meses fora do repositório, numa máquina só. Era a
# única descrição executável de como o ecossistema inteiro sobe, e se
# aquela máquina falhasse, ninguém reconstruiria a ordem de partida, as
# portas e as variáveis. Agora está versionado — e o que entra no
# repositório ganha teste, senão volta a apodrecer em silêncio.
#
# Cada conferência abaixo é um defeito que existiu de verdade: os quatro
# da versão que vivia solta, achados em 17/10, e os que as fotos da
# máquina real mostraram em 19/10 — o motor do Docker desligado, o "down"
# a cada arranque, portas que o compose nem publica dando [FORA], aviso
# com ponto de exclamação comido pelo cmd. Não testam se o Windows sobe o
# Docker (isso só a máquina dele responde); testam que o script não
# voltou a mentir nem a se atropelar.
#
# Uso: bash tests/arranque_ecossistema_test.sh [outro.bat]
#      Com um argumento, confere aquele arquivo. É assim que se prova que
#      estas conferências pegam a versão antiga, e não só aprovam a nova.

source "$(dirname "${BASH_SOURCE[0]}")/lib.sh"

ROOT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
BAT="${1:-$ROOT_DIR/ferramentas/subir-ecossistema.bat}"

# Uma barra invertida só: é o que um caminho do Windows tem. A primeira
# versão deste teste escrevia '\\\\' — duas barras seguidas, coisa que .bat
# nenhum escreve — e as duas conferências de caminho nasceram cegas: davam
# 0 até para o arquivo antigo, cheio de c:\Users\User. O fim deste arquivo
# testa as duas regras contra um caminho de verdade, para não cegarem de
# novo em silêncio.
RE_DISCO='[a-z]:\\[a-z]'
RE_USUARIO='\\Users\\[A-Za-z]'

# O .bat é CRLF de propósito (ver abaixo); as conferências leem o texto sem
# o \r, senão toda âncora de fim de linha erra.
#
# O arquivo é lido UMA vez, para variáveis, e toda busca é feita com
# "<<<" — nunca "algo | grep -q". Com pipefail ligado (lib.sh), o grep -q
# sai na primeira linha que casa, quem escrevia no cano morre de SIGPIPE,
# e a conferência dá "nao" com o texto lá dentro. Foi assim que a primeira
# rodada desta versão acusou duas falhas que não existiam: depende de onde
# o texto cai no arquivo, então ora passa, ora não.
TEXTO="$(tr -d '\r' < "$BAT")"

# Corpo = tudo depois do bloco CAMINHOS. É onde caminho absoluto não pode
# aparecer: o bloco de cima existe justamente para concentrá-los.
CORPO="$(sed -n '/--- COMPORTAMENTO/,$p' <<< "$TEXTO")"

# Só as linhas de CÓDIGO. Comentário em .bat começa com REM ou ::
#
# Isto não é detalhe: a primeira versão deste teste procurava a palavra
# "OPERACIONAL" no arquivo inteiro e falhava — por causa do comentário que
# explica que a versão ANTIGA imprimia essa palavra. O teste acusava o seu
# próprio texto explicativo. É a terceira vez que esta armadilha aparece no
# projeto, e a saída é sempre a mesma: medir o código, não o que fala sobre
# ele.
CODIGO="$(grep -viE '^[[:space:]]*(REM|::)' <<< "$TEXTO")"

# Quantas linhas casam. grep -c lê a entrada inteira, então não tem a
# corrida do grep -q.
conta_texto()  { grep -c "$@" <<< "$TEXTO"; }
conta_codigo() { grep -c "$@" <<< "$CODIGO"; }
tem_texto()    { grep -q "$@" <<< "$TEXTO" && echo sim || echo nao; }
tem_codigo()   { grep -q "$@" <<< "$CODIGO" && echo sim || echo nao; }

# Um trecho do código: da primeira linha que casa com $1 até a que casa
# com $2.
trecho() { sed -n "/$1/,/$2/p" <<< "$CODIGO"; }

echo ""
echo "=== O arquivo existe e é o que diz ser ==="
check "o script está versionado" "sim" "$([ -f "$BAT" ] && echo sim || echo nao)"
check "declara as quatro etapas" "4" "$(conta_texto -E '^echo \[[0-9]/4\]')"
# O cmd foi feito para CRLF. Com LF puro, goto e call :rotulo podem errar
# o alvo quando o rótulo cai numa fronteira de 512 bytes — defeito que não
# aparece sempre, que é o pior tipo.
check "fim de linha CRLF em todas as linhas" "$(wc -l < "$BAT" | tr -d ' ')" \
  "$(grep -c $'\r$' "$BAT")"
# A janela do cmd não fala UTF-8: acento vira lixo na tela.
check "só caracteres ASCII" "0" \
  "$(LC_ALL=C grep -c "$(printf '[\200-\377]')" "$BAT" || true)"

echo ""
echo "=== Troca de máquina é editar o topo, e mais nada ==="
# A versão que vivia solta tinha c:\Users\User\... escrito em quatro
# lugares do corpo. Fora daquela máquina, o script não rodava — e não
# dizia por quê.
check "nenhum caminho absoluto de disco no corpo" "0" \
  "$(grep -ciE "$RE_DISCO" <<< "$CORPO")"
check "nenhum nome de usuário fixo no arquivo" "0" \
  "$(conta_texto -iE "$RE_USUARIO")"
check "nenhum caminho começa com letra de disco" "0" \
  "$(conta_texto -E '^set "(DIR|APP)_[A-Z]+=[A-Za-z]:')"
check "os quatro caminhos de pasta saem de variável" "4" \
  "$(conta_texto -E '^set "DIR_[A-Z]+=%')"
check "o Docker Desktop também sai de variável" "1" \
  "$(conta_texto -E '^set "APP_DOCKER=%ProgramFiles%')"
check "confere os caminhos antes de começar" "sim" \
  "$(tem_texto 'nao achei')"

echo ""
echo "=== Um nome por coisa ==="
# POLARIS_API_URL quer dizer OUTRA coisa no PHP (a API do Railway), e aqui
# o .env é compartilhado com ele. Ver jogos/server/polaris-auth.js no
# repositório Polaris-live-location.
check "grava POLARIS_PHP_URL" "1" \
  "$(conta_codigo '^call :env_jogos POLARIS_PHP_URL ')"
check "não grava POLARIS_API_URL" "0" \
  "$(conta_texto 'POLARIS_API_URL=')"

echo ""
echo "=== Os dois consumidores do .env não se atropelam ==="
# O defeito: os passos 1 e 2 testavam "if not exist .env" na MESMA pasta.
# O passo 1 criava o arquivo, o passo 2 via que existia e pulava — então
# as variáveis dos jogos nunca eram escritas, nunca.
check "o passo dos jogos não decide pela existência do arquivo" "0" \
  "$(trecho '^echo \[2\/4\]' '^echo \[3\/4\]' | grep -ciE 'if not exist "?\.env')"
check "cada variável é conferida antes de ser escrita" "1" \
  "$(conta_codigo -F 'findstr /B /C:"%~1=" ".env"')"
check "as duas variáveis dos jogos estão cobertas" "2" \
  "$(conta_codigo -E '^call :env_jogos (POLARIS_PHP_URL|ALLOWED_ORIGINS) ')"
# PORT num .env que outros serviços também leem pode mudar a porta de um
# deles; os jogos já usam 3000 sem ela.
check "PORT não é escrita no .env compartilhado" "0" \
  "$(conta_codigo -iE 'env_jogos PORT|echo PORT=')"
# Arquivo que termina sem quebra de linha colaria a variável nova na
# última linha — e estragaria as duas.
check "quebra de linha antes da primeira variável nova" "1" \
  "$(conta_codigo '>>".env" echo\.$')"

echo ""
echo "=== Docker: liga o motor antes e não arrisca o banco ==="
# Foto da máquina real, 18/10: os três comandos do compose falharam com
# "failed to connect to the docker API at npipe", porque o Docker Desktop
# estava fechado — numa janela à parte, enquanto o resto subia.
check "pergunta ao motor antes de usar o compose" "sim" \
  "$(tem_codigo '^docker info')"
check "abre o Docker Desktop se o motor estiver desligado" "sim" \
  "$(tem_codigo -F 'start "" "%APP_DOCKER%"')"
check "o compose roda nesta janela, não numa janela à parte" "0" \
  "$(conta_codigo -iE '^[[:space:]]*start .*(powershell|cmd).*docker')"
# O "down" a cada arranque: depois dele, um MySQL sem volume nomeado sobe
# com volume novo e o banco aparece vazio.
check "o padrão é não derrubar" "1" "$(conta_codigo '^set "RECRIAR=0"')"
check "existe um down só" "1" "$(conta_codigo '^[[:space:]]*docker compose down')"
# Só o S derruba. O choice devolve 2 para N, 255 para erro e 0 para
# Ctrl+C no meio da pergunta — a primeira versão desta rodada tratava
# "não é 2" como "sim" e derrubava o banco nos dois últimos casos. Quem
# achou foi a suíte que executa o arquivo (tests/arranque_wine_test.sh).
check "N, erro e Ctrl+C não derrubam" "2" \
  "$(conta_codigo -E '^if (errorlevel 2|not errorlevel 1) goto :derrubar_nao$')"
check "e ele só roda depois de uma confirmação" "sim" \
  "$(grep -nE '^[[:space:]]*(choice(\.exe)? |docker compose down)' <<< "$CODIGO" \
     | awk -F: '/choice/{c=$1} /down/ && !f {r=(c && c<$1) ? "sim" : "nao"; f=1} END{print f ? r : "nao"}')"

echo ""
echo "=== Não declara vitória sem medir ==="
# A versão que vivia solta imprimia "SISTEMA INTEGRADO OPERACIONAL" mesmo
# com tudo quebrado. Quem lê aquilo e acredita perde a tarde.
check "não há frase de sucesso incondicional" "0" \
  "$(conta_codigo -iE 'OPERACIONAL|TUDO (PRONTO|OK)|SUCESSO')"
check "cada serviço é medido no fim" "6" "$(conta_codigo '^call :medir_')"
check "a conferência distingue ok de fora do ar" "sim" \
  "$(tem_codigo '\[FORA\]')"
# 3306, 6379 e 2705 não são publicadas pelo compose daquela máquina:
# perguntar a elas por fora dava [FORA] com o serviço de pé. O estado de
# cada contêiner vem do próprio Docker.
check "não pergunta por fora a portas que o compose não publica" "0" \
  "$(conta_codigo -E '3306|6379|2705')"
check "o estado dos contêineres vem do docker compose ps" "sim" \
  "$(tem_codigo 'docker compose ps -a --format')"
# Ninguém conecta no Redis; ele não é medido como se fosse peça do sistema.
check "o Redis não aparece como serviço medido" "0" \
  "$(conta_codigo -i 'redis')"
# As chamadas são medidas pelo que fazem: sem token, a rota de pessoas tem
# que recusar. 200 ali seria a lista saindo sem login.
check "as chamadas são medidas pela recusa sem token" "sim" \
  "$([ "$(tem_codigo '/api/chamadas/pessoas')$(tem_codigo -F '"%COD%"=="401"')" = simsim ] && echo sim || echo nao)"

echo ""
echo "=== O próprio script diz quanto levou ==="
# "Subiu mais rápido?" só se responde medindo na máquina de verdade. O
# relógio é marcado na entrada de cada etapa, inclusive quando o script
# pula para ela, e a conferência escreve o tempo de cada uma.
check "o relógio é marcado no início, nas quatro etapas e depois da espera dos jogos" "6" \
  "$(conta_codigo '^call :agora$')"
check "a conferência escreve o tempo" "sim" "$(tem_codigo 'Tempo ate a conferencia: ')"
# A hora do Windows muda de formato com o idioma; hora ilegível não pode
# virar número inventado.
check "lê 9:05 e 09:05 (espaço vira zero, sem octal)" "sim" \
  "$([ "$(tem_codigo -F '%TIME: =0%')$(tem_codigo -F '(1%%a-100)')" = simsim ] && echo sim || echo nao)"
check "hora ilegível vira aviso, não número" "sim" "$(tem_codigo 'cronometre a mao')"

echo ""
echo "=== A conferência não chega antes dos jogos ==="
# Achado no cmd.exe do Windows em 19/10: com o OpenWA e o túnel já de pé,
# os passos 3 e 4 pulam, e a conferência perguntava à 3000 logo depois de
# abrir a janela dos jogos — [FORA] num Node que ainda estava subindo.
check "marca quando abriu os jogos nesta rodada" "1" \
  "$(grep -A1 'start "POLARIS JOGOS"' <<< "$CODIGO" | grep -c 'set "JOGOS_ABERTO=1"')"
check "a conferência espera por eles, e só nesse caso" "sim" \
  "$(tem_codigo -F 'if defined JOGOS_ABERTO call :esperar_jogos')"
check "a espera tem fim: 15 voltas de 2 s" "1" \
  "$(trecho '^:esperar_jogos' '^exit \/b 0' | grep -cF 'for /l %%t in (1,1,15)')"
check "e o tempo dela entra na conta dos jogos" "sim" "$(tem_codigo -F 'set /a "D_JOGOS+=DUR"')"

echo ""
echo "=== Rodar de novo não abre nada em dobro ==="
# Dois OpenWA na mesma sessão do WhatsApp brigam por ela; dois servidores
# de jogos brigam pela porta. Rodar o arquivo de novo não pode piorar nada.
check "só abre o OpenWA se a 2785 não atender" "sim" \
  "$(grep -B8 '^start "POLARIS OPENWA"' <<< "$CODIGO" | grep -cF ':http "http://localhost:2785/"' | sed 's/^[1-9][0-9]*$/sim/; s/^0$/nao/')"
check "só abre os jogos se a porta deles não atender" "sim" \
  "$(grep -B4 'start "POLARIS JOGOS"' <<< "$CODIGO" | grep -cF ':http "http://localhost:%PORTA_JOGOS%/"' | sed 's/^[1-9][0-9]*$/sim/; s/^0$/nao/')"
check "só abre o túnel se não houver um aberto" "sim" \
  "$(grep -B8 '^start "NGROK TUNNEL"' <<< "$CODIGO" | grep -cF 'call :tunel_aberto' | sed 's/^[1-9][0-9]*$/sim/; s/^0$/nao/')"
check "o túnel Ngrok vem desligado por padrão (TUNEL=0)" "1" \
  "$(conta_codigo '^set "TUNEL=0"$')"
check "o comando do Ngrok exige --basic-auth" "sim" \
  "$([ "$(tem_codigo -F -e 'if not defined NGROK_AUTH')$(tem_codigo -F -e '--basic-auth "%NGROK_AUTH%"')" = simsim ] && echo sim || echo nao)"

echo ""
echo "=== O texto da tela é o texto escrito ==="
# Com "setlocal enabledelayedexpansion", o cmd trata ! como marcador de
# variável: "[!] aviso" saía na tela como "[] aviso". Fora de !VARIAVEL!
# (e da troca !VARIAVEL:de=para!), nenhum ! no código.
check "nenhum ! solto fora de !VARIAVEL!" "0" \
  "$(sed -E 's/![A-Za-z_][A-Za-z0-9_]*(:[^!]*)?!//g' <<< "$CODIGO" | grep -c '!')"

echo ""
echo "=== O que ele NÃO sobe está escrito ==="
# Jogos, chamadas e OpenWA sobem; o live-location não.
check "diz que o live-location fica de fora" "sim" \
  "$(tem_texto -i 'live-location.*4000\|4000.*nao sobe\|nao sobe por aqui')"

echo ""
echo "=== Os riscos ficam escritos onde a pessoa lê ==="
check "avisa sobre volume anônimo do banco" "sim" \
  "$(tem_texto -i 'volume NOMEADO')"
check "avisa que o túnel é cifrado, não controlado" "sim" \
  "$(tem_texto -i 'nao e CONTROLADO')"
# Cadeia longa COM letra e dígito misturados — uma fileira de traços de
# separador não é chave, e a primeira versão deste teste achava que era.
check "nenhuma chave ou senha de verdade no arquivo" "0" \
  "$(conta_texto -iE 'owa_k[0-9a-z_]{4,}|ngrok-free\.dev|[A-Za-z0-9_-]*[A-Za-z][A-Za-z0-9_-]*[0-9][A-Za-z0-9_-]{30,}')"

echo ""
echo "=== O teste do próprio teste ==="
amostra='cd /d C:\Users\User\openWA'
check "a regra de caminho enxerga um caminho de verdade" "1" \
  "$(printf '%s\n' "$amostra" | grep -ciE "$RE_DISCO")"
check "a regra de usuário enxerga um usuário de verdade" "1" \
  "$(printf '%s\n' "$amostra" | grep -ciE "$RE_USUARIO")"

resumo "Arranque do ecossistema"
