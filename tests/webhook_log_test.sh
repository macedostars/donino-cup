#!/usr/bin/env bash
# Teste real (servidor PHP embutido + curl, nada mockado) do log de
# webhooks recebidos (conectores.php) — confirma que a correção do
# vazamento de texto em claro (nome/telefone/mensagem de usuário real)
# funciona de verdade, e que a rotação por tamanho evita crescimento
# infinito do arquivo.
set -uo pipefail

ROOT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
WORK=$(mktemp -d)
SITE_DIR="$WORK/site/api"
SECRETS_DIR="$WORK/polaris-secrets"
PORT=8199
BASE="http://127.0.0.1:${PORT}"

FAILED=0
CHECKS=0

check() {
  local label="$1" expected="$2" actual="$3"
  CHECKS=$((CHECKS + 1))
  if [ "$expected" != "$actual" ]; then
    FAILED=$((FAILED + 1))
    echo "FAIL: ${label} (expected='${expected}' actual='${actual}')"
  else
    echo "ok   - ${label}"
  fi
}

cleanup() {
  [ -n "${SERVER_PID:-}" ] && kill "$SERVER_PID" >/dev/null 2>&1
  rm -rf "$WORK"
}
trap cleanup EXIT

mkdir -p "$SITE_DIR" "$SECRETS_DIR"
# __DIR__/../../polaris-secrets a partir de site/api/conectores.php aponta
# pra $WORK/polaris-secrets — mesmo layout usado em produção
# (starspolaris.com/api/conectores.php + polaris-secrets/ como irmão de
# starspolaris.com).
cp "$ROOT_DIR/conectores.php" "$SITE_DIR/conectores.php"
# O conectores.php desta linha do projeto exige estado.php (as portas de
# estado — a MercadoPago chama /api/conectores.php direto, sem passar pelo
# polaris.php, então a trava de gasto duplo precisa valer aqui também). A
# versão de onde este teste veio não tinha essa dependência, e a fixture
# original não copiava o arquivo: o servidor morria com "Failed to open
# stream" antes de chegar no webhook, e as conferências de vazamento
# passavam por AUSÊNCIA de log, não por acerto. Mesma classe de falha que
# derrubou a v12 — dependência de PHP que ninguém levou junto.
cp "$ROOT_DIR/estado.php" "$SITE_DIR/estado.php"

cat > "$SECRETS_DIR/config.php" << 'PHP'
<?php
define('POLARIS_ENCRYPTION_KEY', 'chave-de-teste-32-bytes-1234567890');
PHP

# Porta ocupada mente feio: se outra coisa já responde na 8199, o curl
# abaixo bate NELA, o log nunca aparece, e as conferências de vazamento
# passam por AUSÊNCIA de log em vez de acerto — sete falhas que não têm
# nada a ver com o código sob teste. Aconteceu de verdade durante a
# unificação, com servidores de diagnóstico esquecidos. Mesma trava que
# a tests/lib.sh já usa.
if curl -s -o /dev/null --max-time 1 "http://127.0.0.1:${PORT}/" 2>/dev/null; then
  echo "FALHA: a porta ${PORT} já está ocupada por outro processo — derrube ele antes de rodar os testes" >&2
  exit 1
fi

php -S "127.0.0.1:${PORT}" -t "$WORK/site" >"$WORK/php_server.log" 2>&1 &
SERVER_PID=$!

# Espera o servidor responder de verdade, em vez de dormir um segundo e
# torcer — depois de 25 suítes o processo demora mais pra subir.
for _ in $(seq 1 40); do
  curl -s -o /dev/null --max-time 1 "$BASE/api/conectores.php" 2>/dev/null && break
  sleep 0.25
done

LOG_FILE="$SECRETS_DIR/webhook-recebido.log"

# --- 1. Payload real de webhook da Meta (WhatsApp), com dado sensível de
# verdade: telefone, nome e um texto de mensagem que até menciona "senha"
# de propósito — pra garantir que NADA disso sobrevive no log. ---
TELEFONE='5511999998888'
NOME='Fulano de Tal da Silva'
TEXTO_MENSAGEM='Minha senha do banco é 12345, pode anotar?'
PAYLOAD=$(cat << JSON
{"object":"whatsapp_business_account","entry":[{"id":"1","changes":[{"value":{"messages":[{"from":"${TELEFONE}","text":{"body":"${TEXTO_MENSAGEM}"}}],"contacts":[{"profile":{"name":"${NOME}"}}]}}]}]}
JSON
)

curl -s -X POST "$BASE/api/conectores.php" -H "Content-Type: application/json" -d "$PAYLOAD" >/dev/null

check "log foi criado após o webhook" "1" "$([ -f "$LOG_FILE" ] && echo 1 || echo 0)"
CONTEUDO_LOG=$(cat "$LOG_FILE" 2>/dev/null)

check "telefone NÃO aparece em claro no log" "0" "$(echo "$CONTEUDO_LOG" | grep -c "$TELEFONE")"
check "nome NÃO aparece em claro no log" "0" "$(echo "$CONTEUDO_LOG" | grep -c "$NOME")"
check "texto da mensagem NÃO aparece em claro no log" "0" "$(echo "$CONTEUDO_LOG" | grep -c "senha do banco")"
check "palavra 'senha' não sobra nem isolada no log" "0" "$(echo "$CONTEUDO_LOG" | grep -ci "senha")"
check "log identifica a plataforma (metadado, não conteúdo)" "1" "$(echo "$CONTEUDO_LOG" | grep -c "plataforma=whatsapp_business_account")"
check "log conta as entradas recebidas (metadado)" "1" "$(echo "$CONTEUDO_LOG" | grep -c "entradas=1")"
check "log guarda um hash do corpo (correlação sem conteúdo)" "1" "$(echo "$CONTEUDO_LOG" | grep -cE "hash=[0-9a-f]{16}")"

# --- 2. Rotação: enche o log além do limite de tamanho e confirma que a
# próxima gravação dispara a rotação (nunca cresce sem limite). ---
python3 -c "
with open('$LOG_FILE', 'w') as f:
    linha = 'linha de enchimento pra forcar rotacao ' * 5 + chr(10)
    for _ in range(20000):
        f.write(linha)
"
TAMANHO_ANTES=$(stat -c%s "$LOG_FILE" 2>/dev/null || stat -f%z "$LOG_FILE")

curl -s -X POST "$BASE/api/conectores.php" -H "Content-Type: application/json" -d "$PAYLOAD" >/dev/null

TAMANHO_DEPOIS=$(stat -c%s "$LOG_FILE" 2>/dev/null || stat -f%z "$LOG_FILE")
LINHAS_DEPOIS=$(wc -l < "$LOG_FILE")

check "arquivo estava acima do limite antes da rotação" "1" "$([ "$TAMANHO_ANTES" -gt 524288 ] && echo 1 || echo 0)"
check "rotação disparou: arquivo ficou bem menor depois" "1" "$([ "$TAMANHO_DEPOIS" -lt "$TAMANHO_ANTES" ] && echo 1 || echo 0)"
check "rotação respeita o teto de linhas (<=1001: 1000 mantidas + 1 nova)" "1" "$([ "$LINHAS_DEPOIS" -le 1001 ] && echo 1 || echo 0)"
check "gravação nova ainda aconteceu depois da rotação (não perdeu o registro atual)" "1" "$(tail -1 "$LOG_FILE" | grep -c "plataforma=whatsapp_business_account")"

echo
echo "${CHECKS} checks run, ${FAILED} failed."
exit $([ "$FAILED" -eq 0 ] && echo 0 || echo 1)
