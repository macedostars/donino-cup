#!/usr/bin/env bash
# Comércio autônomo (Community · Growth fase 6) contra o PACOTE REAL do site e um MariaDB de verdade.
#
# Monta o pacote com ferramentas/montar-pacote.js (o mesmo que vai para a hospedagem), sobe o PHP com vários processos
# (as corridas precisam de pedidos em paralelo de verdade) e roda:
#   - tests/growth/teste_comercio.py           (58 verificações: pedido, estoque, estados, corrida, quem vê o quê)
#   - tests/growth/teste_comercio_completo.py  (Mart e Community na mesma prateleira, pagar com saldo, devolução,
#                                               trava desligada, banco fora do ar)
# A tela é provada à parte, no navegador: node tests/growth/teste_comercio_ui.js (ver o cabeçalho dele).
#
# Banco: o mesmo MariaDB descartável da rede social (3307, polaris_teste; ver rede_social_test.sh). As tabelas cg_ são
# criadas aqui, pelas migrações de growth/migracoes, se ainda não existirem.
# Uso: bash tests/comercio_autonomo_test.sh

RAIZ="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
PORTA=8967
export GROWTH_DB_HOST="${SOCIAL_DB_HOST:-127.0.0.1}" GROWTH_DB_PORT="${SOCIAL_DB_PORT:-3307}" GROWTH_DB_NAME="${SOCIAL_DB_NAME:-polaris_teste}"
export GROWTH_DB_USER="${SOCIAL_DB_USER:-polaris_teste}" GROWTH_DB_PASS="${SOCIAL_DB_PASS:-senha-de-teste}"
CLIENTE_BANCO="$(command -v mariadb || command -v mysql)"   # o runner do GitHub tem só o cliente mysql
banco() { "$CLIENTE_BANCO" --no-defaults -h "$GROWTH_DB_HOST" -P "$GROWTH_DB_PORT" -u "$GROWTH_DB_USER" -p"$GROWTH_DB_PASS" "$GROWTH_DB_NAME" "$@"; }

if ! banco -e "SELECT 1" >/dev/null 2>&1; then
  echo "FALHA: não consegui falar com o MySQL de teste em ${GROWTH_DB_HOST}:${GROWTH_DB_PORT}/${GROWTH_DB_NAME}" >&2
  echo "       suba um MariaDB descartável e aplique schema.sql nele antes de rodar esta suíte." >&2
  exit 1
fi
if ! banco -Ne "SELECT 1 FROM cg_pedidos LIMIT 1" >/dev/null 2>&1; then
  for m in "$RAIZ"/growth/migracoes/00*.sql; do banco < "$m" || { echo "FALHA: migração $(basename "$m")" >&2; exit 1; }; done
fi
if curl -s -o /dev/null --max-time 1 "http://127.0.0.1:${PORTA}/"; then echo "FALHA: a porta ${PORTA} já está ocupada" >&2; exit 1; fi

FIX="$(mktemp -d)"
trap '[ -n "${PID:-}" ] && kill "$PID" 2>/dev/null; rm -rf "$FIX"' EXIT
node "$RAIZ/ferramentas/montar-pacote.js" teste "$FIX/pac" > "$FIX/pacote.log" 2>&1 || { echo "FALHA: o pacote não montou"; tail -5 "$FIX/pacote.log"; exit 1; }
mkdir -p "$FIX/pac/polaris-secrets"
cat > "$FIX/pac/polaris-secrets/config.php" <<PHPC
<?php
define('ANTHROPIC_API_KEY', 'chave-de-teste-nunca-usada');
define('ALLOWED_ORIGIN', 'http://127.0.0.1');
define('CLAUDE_MODEL_HAIKU', 'claude-haiku-4-5-20251001');
define('CLAUDE_MODEL_SONNET', 'claude-sonnet-5');
define('POLARIS_ENCRYPTION_KEY', '01234567890123456789012345678901');
define('LIMITE_DIARIO_NAO_ADMIN', 1.0);
define('DB_HOST', '${GROWTH_DB_HOST}'); define('DB_PORT', ${GROWTH_DB_PORT});
define('DB_NAME', '${GROWTH_DB_NAME}'); define('DB_USER', '${GROWTH_DB_USER}'); define('DB_PASS', '${GROWTH_DB_PASS}');
// LIGADA só na bancada, como nas outras fixtures; o padrão desligado é provado pela própria suíte (seção 4).
define('POLARIS_MART_DINHEIRO_REAL', true);
define('POLARIS_USERS', [
  'tok-master' => ['slug' => 'sergio', 'nome' => 'Sérgio', 'admin' => true, 'master_admin' => true],
  'tok-admin'  => ['slug' => 'gestora', 'nome' => 'Gestora', 'admin' => true],
  'tok-ana'    => ['slug' => 'ana', 'nome' => 'Ana', 'admin' => false],
  'tok-bruno'  => ['slug' => 'bruno', 'nome' => 'Bruno', 'admin' => false],
  'tok-carla'  => ['slug' => 'carla', 'nome' => 'Carla', 'admin' => false],
  'tok-filho'  => ['slug' => 'filho', 'nome' => 'Filho', 'admin' => false, 'crianca' => true, 'responsavel' => 'ana'],
]);
PHPC
(cd "$FIX/pac/pacote" && PHP_CLI_SERVER_WORKERS=8 exec php -S "127.0.0.1:${PORTA}" -d opcache.enable=0 -t . > "$FIX/servidor.log" 2>&1) &
PID=$!
for _ in $(seq 1 40); do curl -s -o /dev/null --max-time 1 "http://127.0.0.1:${PORTA}/" && break; sleep 0.25; done

export GROWTH_API="http://127.0.0.1:${PORTA}/api/polaris.php" GROWTH_SEC="$FIX/pac/polaris-secrets" GROWTH_API_PARALELA="http://127.0.0.1:${PORTA}/api/polaris.php" GROWTH_RESULTADOS="$FIX"
FALHOU=0
python3 "$RAIZ/tests/growth/teste_comercio.py" || FALHOU=1
python3 "$RAIZ/tests/growth/teste_comercio_completo.py" || FALHOU=1
if [ "$FALHOU" -ne 0 ]; then echo "FALHOU - Comércio autônomo"; exit 1; fi
echo "PASS - Comércio autônomo (pedidos, prateleira única com o Mart, pagar com saldo, devolução)"
