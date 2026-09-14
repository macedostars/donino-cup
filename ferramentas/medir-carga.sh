#!/usr/bin/env bash
# MEDIR O PRODUTO SOB CARGA — 1 ano, 5 anos, e todo mundo ao mesmo tempo.
#
# Não é teste de aprovação: é medição. Sobe o polaris.php de verdade num
# servidor PHP de verdade, com N usuários de verdade no config, e bate
# nele com o volume que 1 e 5 anos de uso produzem. Depois mede o que
# importa em hospedagem compartilhada: TAMANHO DE ARQUIVO e TEMPO POR
# ESCRITA, que é onde este produto tem o pescoço — o estado mora em JSON
# e cada escrita reescreve o arquivo inteiro.
#
# Uso: bash ferramentas/medir-carga.sh <usuarios> <dias> [porta]
set -u
USUARIOS="${1:-50}"
DIAS="${2:-365}"
PORTA="${3:-8971}"
RAIZ="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"

FIX="$(mktemp -d)"
mkdir -p "$FIX/polaris-secrets" "$FIX/public_html/api"
cp "$RAIZ"/*.php "$FIX/public_html/api/" 2>/dev/null

# Config com N usuários gerados. Mesmo formato do config real.
{
  echo '<?php'
  echo "define('ANTHROPIC_API_KEY', 'chave-de-teste-nunca-usada');"
  echo "define('ALLOWED_ORIGIN', 'http://127.0.0.1');"
  echo "define('CLAUDE_MODEL_HAIKU', 'claude-haiku-4-5-20251001');"
  echo "define('CLAUDE_MODEL_SONNET', 'claude-sonnet-5');"
  echo "define('POLARIS_ENCRYPTION_KEY', '01234567890123456789012345678901');"
  echo "define('LIMITE_DIARIO_NAO_ADMIN', 1.0);"
  echo "define('DB_HOST', '127.0.0.1'); define('DB_NAME', 'x'); define('DB_USER', 'x'); define('DB_PASS', 'x');"
  echo "define('POLARIS_USERS', ["
  echo "    'TOKEN_MASTER' => ['slug' => 'chefe', 'nome' => 'Chefe', 'admin' => true, 'master_admin' => true],"
  for i in $(seq 1 "$USUARIOS"); do
    echo "    'TK$i' => ['slug' => 'p$i', 'nome' => 'Pessoa $i', 'admin' => false],"
  done
  echo "]);"
} > "$FIX/polaris-secrets/config.php"

php -S "127.0.0.1:${PORTA}" -t "$FIX/public_html" > "$FIX/servidor.log" 2>&1 &
PID=$!
trap 'kill $PID 2>/dev/null; rm -rf "$FIX"' EXIT
BASE="http://127.0.0.1:${PORTA}"
for _ in $(seq 1 40); do curl -s -o /dev/null --max-time 1 "$BASE/api/polaris.php" 2>/dev/null && break; sleep 0.25; done

bater() { # token, json -> só o tempo em ms
  curl -s -o /dev/null -w '%{time_total}' -X POST "$BASE/api/polaris.php" \
    -H 'X-Forwarded-Proto: https' -H "X-Polaris-Token: $1" \
    -H 'Content-Type: application/json' -d "$2"
}
