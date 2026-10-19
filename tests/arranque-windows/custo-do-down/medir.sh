#!/usr/bin/env bash
# Quanto custa o "docker compose down" que o .bat antigo fazia a cada
# arranque — medido com Docker de verdade, numa pilha parecida com a do PC
# (as quatro imagens do Docker Desktop das fotos: PHP+Apache construido,
# MySQL 8, Redis e Node).
#
# 1. Tempo. Jeito antigo: down e depois up. Jeito novo (o .bat de 19/10):
#    so up, com tudo de pe. O cronometro vai do comando ate o site
#    responder 200 COM o banco aceitando conexao — o "subiu de verdade".
#    Antes de cada arranque grava uma marca no banco e depois confere se ela
#    sobreviveu. Mede com o banco sem volume nomeado e com volume nomeado.
#    O "--build" fica de fora dos dois lados: com tudo em cache ele custa
#    igual nos dois, e cada construcao pergunta ao Docker Hub pela imagem
#    base — que e justamente o que a parte 2 mede.
# 2. Sem internet. A construcao aponta para um registro que nao existe, como
#    fica sem internet ou com o Docker Hub recusando (429, que aconteceu na
#    bancada em 19/10). Antigo: down + up --build. Novo: up --build e, se
#    falhar, up com as imagens que ja existem — o que o .bat de 19/10 faz.
#
# Docker no Linux; o Docker Desktop do Windows, por cima do WSL2, costuma
# ser mais lento, entao no PC o custo do jeito antigo tende a ser maior.
#
# Uso: bash tests/arranque-windows/custo-do-down/medir.sh   (VOLTAS=3)
set -uo pipefail
cd "$(dirname "${BASH_SOURCE[0]}")"
PROJ=custo-do-down
VOLTAS="${VOLTAS:-3}"
URL=http://127.0.0.1:8080/
ARQS=()

dc() { docker compose -p "$PROJ" "${ARQS[@]}" "$@" >/dev/null 2>&1; }
codigo() { curl -s -o /dev/null -w '%{http_code}' --max-time 2 "$URL"; }
pronto() {
  local fim=$((SECONDS + 300))
  while [ $SECONDS -lt $fim ]; do [ "$(codigo)" = 200 ] && return 0; sleep 0.2; done
  return 1
}
jeito_antigo() { dc down && dc up -d && pronto; }
jeito_novo()   { dc up -d && pronto; }
medir() { local ini; ini=$(date +%s%N); "$1" || { echo erro; return 1; }; echo $(( ($(date +%s%N) - ini) / 1000000 )); }
marca()  { curl -s --max-time 3 "$URL"; }
gravar() { curl -s --max-time 3 "${URL}?gravar=1" >/dev/null; }
mediana() { printf '%s\n' "$@" | grep -E '^[0-9]+$' | sort -n | awk '{v[NR]=$1} END{if (NR) print v[int((NR+1)/2)]; else print "erro"}'; }
# Milissegundos na conta; na tabela, decimos. Abaixo de 0,1 s a tabela diz
# "< 0.1 s" e o numero exato, em vez de arredondar para um "0.0 s" que
# parece medicao quebrada.
seg() { case "$1" in erro) echo erro ;; *) awk -v d="$1" 'BEGIN{ if (d < 100) printf "< 0.1 s (%d ms)", d; else printf "%.1f s", d/1000 }' ;; esac; }
soltos() { docker volume ls -qf dangling=true | wc -l; }

# A imagem do app e construida uma vez, com internet. Se ja existe e a
# construcao falhar (Docker Hub recusando), segue com a que existe.
ARQS=(-f docker-compose.yml)
dc build || docker image inspect "${PROJ}-app" >/dev/null 2>&1 || { echo "sem imagem do app e sem como construir"; exit 1; }
# As imagens prontas (MySQL, Redis, Node) baixam antes do cronometro: a
# "primeira subida" e o tempo de criar a pilha e iniciar o banco, e nao o
# de baixar imagem. Sem como baixar, segue com as que ja existem.
dc pull --ignore-buildable || dc pull --ignore-pull-failures || true

variante() {
  local nome="$1"; shift; ARQS=("$@")
  dc down -v
  local frio; frio=$(medir jeito_novo); gravar
  local antes; antes=$(soltos)
  local antigos=() novos=() vivo_antigo=sim vivo_novo=sim
  for _ in $(seq 1 "$VOLTAS"); do
    antigos+=("$(medir jeito_antigo)"); [ "$(marca)" = "marca:antes do arranque" ] || vivo_antigo=nao; gravar
    novos+=("$(medir jeito_novo)");     [ "$(marca)" = "marca:antes do arranque" ] || vivo_novo=nao;   gravar
  done
  local orfaos=$(( $(soltos) - antes ))
  dc down -v
  printf '%s|%s|%s|%s|%s|%s|%s\n' "$nome" "$(seg "$frio")" "$(seg "$(mediana "${antigos[@]}")")" "$vivo_antigo" \
    "$(seg "$(mediana "${novos[@]}")")" "$vivo_novo" "$orfaos"
}
L1=$(variante "sem volume nomeado" -f docker-compose.yml)
L2=$(variante "com volume nomeado" -f docker-compose.yml -f docker-compose.volume.yml)

# Parte 2: sem internet, com a pilha de pe e o banco num volume nomeado.
ARQS=(-f docker-compose.yml -f docker-compose.volume.yml); dc up -d; pronto
ARQS=(-f docker-compose.yml -f docker-compose.volume.yml -f docker-compose.sem-internet.yml)
dc down; dc up -d --build; sleep 3; ANTIGO_SEM=$(codigo)
ARQS=(-f docker-compose.yml -f docker-compose.volume.yml); dc up -d; pronto
ARQS=(-f docker-compose.yml -f docker-compose.volume.yml -f docker-compose.sem-internet.yml)
dc up -d --build || { ARQS=(-f docker-compose.yml -f docker-compose.volume.yml); dc up -d; }; pronto; NOVO_SEM=$(codigo)
ARQS=(-f docker-compose.yml -f docker-compose.volume.yml); dc down -v
docker volume ls -qf dangling=true | xargs -r docker volume rm >/dev/null 2>&1 || true
sem() { [ "$1" = 200 ] && echo "o site continua de pe" || echo "o site ficou fora (HTTP $1)"; }

{
  echo "## Quanto custa o down a cada arranque ($VOLTAS voltas, mediana)"
  echo ""
  echo "| Banco | Primeira subida | Jeito antigo: down + up | A marca sobreviveu? | Jeito novo: só up | A marca sobreviveu? | Volumes soltos deixados |"
  echo "|---|---:|---:|:---:|---:|:---:|---:|"
  for l in "$L1" "$L2"; do
    IFS='|' read -r n f a va o vo s <<< "$l"
    echo "| $n | $f | $a | $va | $o | $vo | $s |"
  done
  echo ""
  echo "Sem internet (a construção não alcança o registro):"
  echo "- jeito antigo (down + up --build): $(sem "$ANTIGO_SEM")"
  echo "- jeito novo (up --build; se falhar, up com as imagens que já existem): $(sem "$NOVO_SEM")"
  echo ""
  echo "Cronômetro: do comando até o site responder 200 com o banco aceitando conexão. Docker $(docker version --format '{{.Server.Version}}' 2>/dev/null) no Linux."
} | tee -a "${GITHUB_STEP_SUMMARY:-/dev/null}"
