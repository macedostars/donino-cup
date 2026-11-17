#!/usr/bin/env bash
# O subir-ecossistema.bat EXECUTADO, num cmd de verdade — o do Wine.
#
# POR QUE ISTO EXISTE
#
# O tests/arranque_ecossistema_test.sh lê o texto do .bat. Ele pega
# regressão conhecida, mas não executa nada: um parêntese a mais, um rótulo
# errado ou uma decisão invertida passam por ele. Esta suíte roda o arquivo
# real, linha por linha, no cmd do Wine, com docker, curl, npm, ngrok e o
# Docker Desktop trocados por um simulado (tests/arranque-wine/simulado.c)
# que guarda o estado do "mundo" em arquivos e registra cada chamada com a
# pasta de onde veio.
#
# Ela já pagou o custo: na primeira rodada achou que, com RECRIAR=1, o
# "down" rodava em qualquer resposta que não fosse N — inclusive Ctrl+C no
# meio da pergunta, que o choice devolve como 0. O banco ia junto.
#
# O QUE O WINE NÃO É
#
# O cmd do Wine é uma reimplementação, e o do Ubuntu 24.04 (Wine 9.0) tem
# defeitos que o do Windows não tem. Os três que importam aqui, todos
# medidos antes de escrever esta suíte:
#   - "comando >nul && outro" roda o outro mesmo quando o comando falha.
#     Por isso o .bat não usa && nem || — usa "if errorlevel", que é o
#     jeito clássico e vale igual nos dois;
#   - findstr /R e /I não funcionam; o .bat não usa nenhum dos dois;
#   - "choice" é comando interno do cmd do Wine e não lê a resposta pela
#     entrada. No Windows ele é o System32\choice.exe. A variante com
#     RECRIAR=1 troca só a linha da pergunta pelo simulado, chamado por
#     caminho absoluto; o resto do código é o real.
# Passar aqui não prova que o Windows roda; prova que a lógica do arquivo
# faz o que diz num cmd real. O Windows de verdade continua sendo a
# máquina do dono — e a conferência no fim do .bat é a prova de lá.
#
# Precisa de wine64 e de x86_64-w64-mingw32-gcc. Sem eles, PULADO (o runner
# do GitHub não tem nenhum dos dois):
#   apt-get install -y --no-install-recommends wine64 gcc-mingw-w64-x86-64
#
# Uso: bash tests/arranque_wine_test.sh [outro.bat]

source "$(dirname "${BASH_SOURCE[0]}")/lib.sh"

ROOT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
# Com um argumento, executa aquele .bat no lugar do real — é assim que se
# prova que esta suíte pega a versão com defeito, e não só aprova a nova.
BAT_REAL="${1:-$ROOT_DIR/ferramentas/subir-ecossistema.bat}"

WINE="$(command -v wine64 || command -v wine || echo /usr/lib/wine/wine64)"
WINESERVER="$(command -v wineserver || echo /usr/lib/wine/wineserver)"
if [ ! -x "$WINE" ] || ! command -v x86_64-w64-mingw32-gcc >/dev/null 2>&1; then
  echo "PULADO — sem wine64 ou sem x86_64-w64-mingw32-gcc nesta máquina."
  echo "         Para rodar: apt-get install -y --no-install-recommends wine64 gcc-mingw-w64-x86-64"
  echo ""
  echo "PASS - Arranque executado no Wine (Total: 0 checks, 0 failed.)"
  exit 0
fi

AREA="$(mktemp -d)"
export WINEPREFIX="$AREA/prefixo" WINEDEBUG=-all
trap '"$WINESERVER" -k >/dev/null 2>&1; rm -rf "$AREA"' EXIT

win() { echo "Z:$(echo "$1" | tr '/' '\\')"; }

E="$AREA/estado"; LOG="$AREA/chamadas.log"
PERFIL="$AREA/perfil"; DOCKER_DIR="$PERFIL/Downloads/polaris-2026-09-16-completo-v3"
NGROK_DIR="$PERFIL/Downloads/ngrok-v3-stable-windows-amd64"
mkdir -p "$AREA/bin" "$AREA/bin-choice" "$E" "$DOCKER_DIR" "$PERFIL/openWA" "$NGROK_DIR" "$AREA/pf/Docker/Docker"

# --- O simulado: um .exe só, copiado com cada nome --------------------------
python3 - "$(win "$E")\\" "$(win "$LOG")" > "$AREA/caminhos.h" <<'PY'
import sys
esc = lambda s: s.replace('\\', '\\\\')
print(f'#define ESTADO "{esc(sys.argv[1])}"')
print(f'#define LOG "{esc(sys.argv[2])}"')
PY
if ! x86_64-w64-mingw32-gcc -O1 -I"$AREA" -o "$AREA/simulado.exe" "$ROOT_DIR/tests/arranque-wine/simulado.c"; then
  echo "FALHA: o simulado não compilou"; exit 1
fi
for n in docker curl npm where timeout; do cp "$AREA/simulado.exe" "$AREA/bin/$n.exe"; done
cp "$AREA/simulado.exe" "$AREA/bin-choice/choice.exe"
cp "$AREA/simulado.exe" "$NGROK_DIR/ngrok.exe"
cp "$AREA/simulado.exe" "$AREA/pf/Docker/Docker/Docker Desktop.exe"

# Primeira subida do Wine cria o prefixo (uns 10 s); fora da conta.
"$WINE" cmd /c "echo." >/dev/null 2>&1 < /dev/null

# --- Cenário: prepara o mundo, roda o .bat, guarda a tela -------------------
mundo() {
  rm -rf "$E"; mkdir -p "$E"; rm -rf "$DOCKER_DIR/node_modules"
  # .env sem quebra de linha no fim: a variável nova não pode grudar nele.
  printf 'DB_HOST=db\nDB_NAME=polaris' > "$DOCKER_DIR/.env"
  printf 'DB_HOST=db\n' > "$DOCKER_DIR/.env.example"
  printf 'version: "3.8"\nservices:\n  app:\n    image: php:8.2-apache\n' > "$DOCKER_DIR/docker-compose.yml"
  # Os cinco contêineres da foto de 18/10: o Redis e o OpenWA do Docker parados.
  printf 'app running\ndb running\nredis exited\ncalls running\nopenwa exited\n' > "$E/ps"
}

# variante K=V [K=V...] [pergunta-simulada] -> uma cópia do .bat real com só
# aquelas linhas trocadas.
variante() {
  python3 - "$BAT_REAL" "$AREA/variante.bat" "$(win "$AREA/bin-choice/choice.exe")" "$@" <<'PY'
import sys
s = open(sys.argv[1], newline='').read()
for par in sys.argv[4:]:
    if par == 'pergunta-simulada':
        a = 'choice /C SN /N /M "'
        assert s.count(a) == 1
        s = s.replace(a, '"' + sys.argv[3] + '" /C SN /N /M "')
        continue
    k, v = par.split('=', 1)
    i = s.index('\r\nset "' + k + '=') + 2
    j = s.index('\r\n', i)
    s = s[:i] + 'set "' + k + '=' + v + '"' + s[j:]
open(sys.argv[2], 'w', newline='').write(s)
PY
  echo "$AREA/variante.bat"
}

rodar() {
  local bat="${1:-$BAT_REAL}"
  : > "$LOG"
  # HORA_FIXA põe uma hora legível no lugar do relógio do Wine, que vem
  # como "2:16 PM" (sem segundos, em 12 horas) — o do Windows vem como
  # "14:16:05,12". Com hora fixa, todo intervalo dá 0 s.
  local hora=""; [ -n "${HORA_FIXA:-}" ] && hora="set TIME=$HORA_FIXA& "
  (cd "$AREA" && timeout 240 "$WINE" cmd /c "${hora}set USERPROFILE=$(win "$PERFIL")& set ProgramFiles=$(win "$AREA/pf")& set PATH=$(win "$AREA/bin");%PATH%& call $(win "$bat")" < /dev/null 2>&1 | tr -d '\r' > "$AREA/tela.txt")
  "$WINESERVER" -k >/dev/null 2>&1
  sleep 1
  TELA="$(cat "$AREA/tela.txt")"
  # O simulado escreve em modo texto do Windows: \r\n no fim de cada linha.
  CHAMADAS="$(tr -d '\r' < "$LOG")"
}
na_tela()     { grep -c -F -- "$1" <<< "$TELA"; }
nas_chamadas() { grep -c -E -- "$1" <<< "$CHAMADAS"; }

echo ""
echo "=== A: o dia da foto — motor do Docker desligado, nada de pé (TUNEL=0 padrão) ==="
mundo; rodar
check "abre o Docker Desktop" "1" "$(nas_chamadas '^docker desktop')"
check "espera o motor e segue" "1" "$(na_tela 'o motor do Docker respondeu.')"
check "o compose roda na pasta do Docker" "1" \
  "$(nas_chamadas '^docker compose up -d --build \| pasta=.*polaris-2026-09-16-completo-v3$')"
check "explica o aviso da linha version" "1" "$(na_tela 'ainda tem a linha "version:"')"
check "os jogos sobem na pasta deles" "1" "$(nas_chamadas '^npm run dev \| pasta=.*polaris-2026-09-16-completo-v3$')"
check "o OpenWA sobe na pasta dele" "1" "$(nas_chamadas '^npm start \| pasta=.*openWA$')"
check "túnel fica fechado por padrão (TUNEL=0)" "0" "$(nas_chamadas '^ngrok')"
check "a conferência diz que túnel está fechado" "1" "$(na_tela '[--]   Tunel Ngrok - fechado, TUNEL=0 no topo')"
check "a última linha do .env não ganhou nada grudado" "1" "$(grep -c '^DB_NAME=polaris.$' "$DOCKER_DIR/.env")"
check "POLARIS_PHP_URL entrou numa linha própria" "1" "$(grep -c '^POLARIS_PHP_URL=http://localhost/api/polaris.php' "$DOCKER_DIR/.env")"
check "PORT não entrou no .env" "0" "$(grep -c '^PORT=' "$DOCKER_DIR/.env")"
check "as chamadas são conferidas pela recusa sem login" "1" "$(na_tela '[ok]   Chamadas na 2785 - recusou sem login, como deve')"
check "o Redis parado aparece como FORA" "1" "$(na_tela '[FORA] conteiner redis - exited')"
check "a conta de problemas bate" "1" "$(na_tela 'Linhas com problema: 2')"
check "nenhuma mensagem saiu mutilada" "0" "$(grep -c '\[\]' <<< "$TELA")"
# O relógio do Wine vem num formato que o script não lê: aviso, não número.
check "relógio ilegível vira aviso" "1" "$(na_tela 'Tempo: o relogio deste Windows veio num formato que o script nao le')"
check "e nenhum erro de número na tela" "0" "$(grep -c -i 'Badly formed\|Invalid number' <<< "$TELA")"

echo ""
echo "=== A2: com uma hora legível, o tempo sai em números ==="
mundo; HORA_FIXA="10:00:00,00" rodar
check "a conferência escreve o tempo de cada etapa" "1" \
  "$(grep -c -E '^  Tempo ate a conferencia: [0-9]+ s - Docker [0-9]+ s, jogos [0-9]+ s, OpenWA [0-9]+ s, tunel [0-9]+ s$' <<< "$TELA")"

echo ""
echo "=== B: rodar de novo, com tudo de pé ==="
rodar
check "não abre outro servidor de jogos" "0" "$(nas_chamadas '^npm run dev')"
check "não abre outro OpenWA" "0" "$(nas_chamadas '^npm start')"
check "não abre outro túnel" "0" "$(nas_chamadas '^ngrok')"
check "não duplica variável no .env" "1" "$(grep -c '^POLARIS_PHP_URL=' "$DOCKER_DIR/.env")"
check "não espera por jogos que já estavam de pé" "0" "$(na_tela 'ainda nao atendem na porta')"

echo ""
echo "=== C: o motor do Docker nunca liga ==="
mundo; touch "$E/motor_nao_liga"; rodar
check "avisa que o motor não respondeu" "1" "$(na_tela 'o motor do Docker nao respondeu em 3 minutos')"
check "não chama o compose sem motor" "0" "$(nas_chamadas '^docker compose up')"
check "o resto sobe assim mesmo" "1" "$(nas_chamadas '^npm start')"
check "a conferência diz que o Docker ficou fora" "1" "$(na_tela '[FORA] Docker - o motor nao respondeu')"

echo ""
echo "=== D: o que a rota de chamadas responde ==="
mundo; touch "$E/motor"; echo 200 > "$E/codigo_chamadas"; rodar
check "200 sem login é ERRO" "1" "$(na_tela '[ERRO] Chamadas na 2785 - entregou a lista de pessoas SEM login')"
mundo; touch "$E/motor"; echo 404 > "$E/codigo_chamadas"; rodar
check "404 é OpenWA sem a rota" "1" "$(na_tela '[FORA] Chamadas na 2785 - o OpenWA atende, mas sem a rota de chamadas')"

echo ""
echo "=== E: SERVICOS com só o que tem uso ==="
mundo; touch "$E/motor"; rodar "$(variante 'SERVICOS=app db calls')"
check "o compose sobe só a lista" "1" "$(nas_chamadas '^docker compose up -d --build app db calls \|')"
check "o que ficou fora da lista não conta como problema" "1" "$(na_tela '[--]   conteiner redis - exited, fora da lista SERVICOS')"
check "sem problema, a tela diz isso" "1" "$(na_tela 'Nenhuma linha [FORA] ou [ERRO] nesta medicao.')"

echo ""
echo "=== F: RECRIAR=1 — só o S derruba ==="
for caso in "S:1" "N:0" "X0:0" "X255:0"; do
  resposta="${caso%%:*}"; esperado="${caso##*:}"
  mundo; touch "$E/motor"; echo "$resposta" > "$E/resposta_choice"
  rodar "$(variante 'RECRIAR=1' pergunta-simulada)"
  case "$resposta" in S) nome="S";; N) nome="N";; X0) nome="Ctrl+C (0)";; X255) nome="erro do choice (255)";; esac
  check "resposta $nome: down rodou $esperado vez(es)" "$esperado" "$(nas_chamadas '^docker compose down')"
done
check "sem volume nomeado, avisa que o banco volta vazio" "1" "$(na_tela 'banco aparece VAZIO')"

echo ""
echo "=== G: a construção das imagens falha ==="
mundo; touch "$E/motor" "$E/compose_falha_build"; rodar
check "tenta de novo sem reconstruir" "1" "$(nas_chamadas '^docker compose up -d \|')"
check "e o site sobe na segunda" "1" "$(na_tela '[ok]   Site PHP+Apache na 80')"

echo ""
echo "=== H: falta o comando docker ==="
mundo; touch "$E/sem_docker"; rodar
check "diz o que falta" "1" "$(na_tela '[x] nao achei o comando docker')"
check "e não sobe nada" "0" "$(nas_chamadas '^(npm|ngrok|docker compose)')"

echo ""
echo "=== I: TUNEL=1 sem NGROK_AUTH é bloqueado, e com NGROK_AUTH exige --basic-auth ==="
mundo; touch "$E/motor"; rodar "$(variante 'TUNEL=1')"
check "TUNEL=1 sem NGROK_AUTH não abre o Ngrok" "0" "$(nas_chamadas '^ngrok')"
check "avisa que exige NGROK_AUTH" "1" "$(na_tela 'exige NGROK_AUTH=usuario:senha')"
mundo; touch "$E/motor"; NGROK_AUTH="polaris:segredo" rodar "$(variante 'TUNEL=1')"
check "com NGROK_AUTH, abre Ngrok com --basic-auth" "1" \
  "$(nas_chamadas '^ngrok http 2785 --basic-auth polaris:segredo \| pasta=.*ngrok-v3-stable-windows-amd64$')"

echo ""
echo "=== J: só os jogos estavam fora — a conferência espera por eles ==="
# Com o OpenWA e o túnel já de pé, os passos 3 e 4 pulam, e a conferência
# perguntava à 3000 logo depois de abrir a janela dos jogos: [FORA] num
# Node que ainda estava subindo. A bancada do Windows pegou isso em 19/10.
# Aqui o simulado só atende a 3000 a partir do 4º pedido.
mundo; touch "$E/motor" "$E/openwa" "$E/tunel" "$E/jogos_lentos"; NGROK_AUTH="polaris:segredo" rodar "$(variante 'TUNEL=1')"
check "espera os jogos antes da conferência" "1" "$(na_tela 'ainda nao atendem na porta 3000')"
check "e diz quando eles respondem" "1" "$(na_tela 'os jogos responderam.')"
check "a conferência mede os jogos de pé" "1" "$(na_tela '[ok]   Jogos na 3000 - respondeu HTTP 200')"
check "só os dois contêineres parados contam" "1" "$(na_tela 'Linhas com problema: 2')"

resumo "Arranque executado no Wine"
