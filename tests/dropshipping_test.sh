#!/usr/bin/env bash
# Dropshipping (Growth fase 6b) e Pix do pedido (6c) contra o PACOTE REAL do site, um MariaDB de verdade, uma CJ de
# mentira e um Mercado Pago de mentira (tests/mp_falso_bank.php, o mesmo do Bank).
#
# Monta o pacote com ferramentas/montar-pacote.js, sobe o PHP, sobe a CJ falsa (tests/cj_falsa.php) e roda
# tests/growth/teste_dropshipping.py: sincronização só com estoque no Brasil, importação em 1 clique, margem mínima,
# endereço obrigatório, fila de envio (aprovação, resposta perdida, rastreio, reembolso), token vencido, LGPD.
# O cron (ferramentas/sincronizar-dropshipping.php) roda de dentro do pacote, como na hospedagem.
# Depois, tests/growth/teste_pedido_pix.py: Pix do pedido em reais, webhook assinado, tela perguntando, conciliação,
# valor diferente e pagamento depois de cancelar (revisão), app principal levando o dropshipping à tela de pedido.
#
# Banco: o mesmo MariaDB descartável das outras suítes (3307, polaris_teste). Aplica as migrações do Growth (todas
# usam CREATE TABLE IF NOT EXISTS).
# Uso: bash tests/dropshipping_test.sh
RAIZ="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
export GROWTH_DB_HOST="${SOCIAL_DB_HOST:-127.0.0.1}" GROWTH_DB_PORT="${SOCIAL_DB_PORT:-3307}" GROWTH_DB_NAME="${SOCIAL_DB_NAME:-polaris_teste}"
export GROWTH_DB_USER="${SOCIAL_DB_USER:-polaris_teste}" GROWTH_DB_PASS="${SOCIAL_DB_PASS:-senha-de-teste}"
CLIENTE_BANCO="$(command -v mariadb || command -v mysql)"
banco() { "$CLIENTE_BANCO" --no-defaults -h "$GROWTH_DB_HOST" -P "$GROWTH_DB_PORT" -u "$GROWTH_DB_USER" -p"$GROWTH_DB_PASS" "$GROWTH_DB_NAME" "$@"; }
if ! banco -e "SELECT 1" >/dev/null 2>&1; then
  echo "FALHA: não consegui falar com o MySQL de teste em ${GROWTH_DB_HOST}:${GROWTH_DB_PORT}/${GROWTH_DB_NAME}" >&2; exit 1
fi
for m in "$RAIZ"/sql_polaris_bank/0[123]_*.sql; do banco < "$m" 2>/dev/null || { echo "FALHA: SQL do Bank $(basename "$m")" >&2; exit 1; }; done
for m in "$RAIZ"/growth/migracoes/0[0-8][0-9]_*.sql; do banco < "$m" 2>/dev/null || { echo "FALHA: migração $(basename "$m")" >&2; exit 1; }; done

porta_livre() { php -r '$s=stream_socket_server("tcp://127.0.0.1:0");$n=stream_socket_get_name($s,false);fclose($s);echo substr($n,strrpos($n,":")+1);'; }
PORTA="$(porta_livre)"; PORTA_CJ="$(porta_livre)"; PORTA_MP="$(porta_livre)"
FIX="$(mktemp -d)"
trap '[ -n "${PID:-}" ] && kill "$PID" 2>/dev/null; [ -n "${PID_CJ:-}" ] && kill "$PID_CJ" 2>/dev/null; [ -n "${PID_MP:-}" ] && kill "$PID_MP" 2>/dev/null; rm -rf "$FIX"' EXIT
node "$RAIZ/ferramentas/montar-pacote.js" teste "$FIX/pac" > "$FIX/pacote.log" 2>&1 || { echo "FALHA: o pacote não montou"; tail -5 "$FIX/pacote.log"; exit 1; }
for g in dropshipping pagamento_pix; do [ -f "$FIX/pac/pacote/api/growth/$g.php" ] || { echo "FALHA: growth/$g.php não entrou no pacote"; exit 1; }; done
mkdir -p "$FIX/pac/polaris-secrets" "$FIX/cj" "$FIX/mp" "$FIX/pac/pacote/api/ferramentas"
# a conciliação do Mercado Pago roda do lado do api/, como no cron da hospedagem
cp "$RAIZ/ferramentas/conciliar-mercadopago.php" "$FIX/pac/pacote/api/ferramentas/"
[ -f "$FIX/pac/pacote/ferramentas/sincronizar-dropshipping.php" ] || { echo "FALHA: o cron do dropshipping não entrou no pacote"; exit 1; }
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
define('POLARIS_MART_DINHEIRO_REAL', true);
define('DROP_CJ_API_KEY', 'chave-cj-teste');
define('DROP_CJ_API_BASE', 'http://127.0.0.1:${PORTA_CJ}/api2.0/v1');
define('DROP_CJ_SANDBOX', true);
define('DROP_CJ_INTERVALO_MS', 0);
define('DROP_CJ_PALAVRAS', ['', 'pet']);
define('POLARIS_SECRETS_DIR', '${FIX}/pac/polaris-secrets');
define('COTACAO_USD_BRL', 5.0);
define('POLARIS_MART_PIX_ATIVO', true);
define('POLARIS_BANK_PIX_ATIVO', true);
define('MERCADOPAGO_ACCESS_TOKEN', 'APP_USR-teste-falso');
define('MERCADOPAGO_WEBHOOK_SECRET', 'segredo-do-webhook-de-teste');
define('MERCADOPAGO_API_BASE', 'http://127.0.0.1:${PORTA_MP}');
define('POLARIS_HOST_PUBLICO', 'polaris.exemplo.test');
define('POLARIS_USERS', [
  'tok-master' => ['slug' => 'sergio', 'nome' => 'Sérgio', 'admin' => true, 'master_admin' => true],
  'tok-admin'  => ['slug' => 'gestora', 'nome' => 'Gestora', 'admin' => true],
  'tok-ana'    => ['slug' => 'ana', 'nome' => 'Ana', 'admin' => false],
  'tok-bruno'  => ['slug' => 'bruno', 'nome' => 'Bruno', 'admin' => false],
  'tok-carla'  => ['slug' => 'carla', 'nome' => 'Carla', 'admin' => false],
  'tok-filho'  => ['slug' => 'filho', 'nome' => 'Filho', 'admin' => false, 'crianca' => true, 'responsavel' => 'ana'],
  // conta em que o app e o AuthService discordavam sobre ser admin: a Community tem de seguir o app
  'tok-papel'  => ['slug' => 'papel', 'nome' => 'Papel', 'role' => 'admin'],
]);
PHPC
rm -f "$FIX/pac/polaris-secrets/drop-cj-token.json"
# numeração de pagamento única por rodada: o ledger do Bank não credita duas vezes o mesmo id, e o banco de teste guarda
# as rodadas anteriores (mesma solução do tests/saque_pix_mp_test.sh)
echo "{\"seq\":$(( ($(date +%s) % 1000000) * 1000 ))}" > "$FIX/mp/estado.json"
MP_FALSO_DIR="$FIX/mp" php -S "127.0.0.1:${PORTA_MP}" "$RAIZ/tests/mp_falso_bank.php" > "$FIX/mp.log" 2>&1 &
PID_MP=$!
CJ_FALSA_DIR="$FIX/cj" php -S "127.0.0.1:${PORTA_CJ}" "$RAIZ/tests/cj_falsa.php" > "$FIX/cj.log" 2>&1 &
PID_CJ=$!
(cd "$FIX/pac/pacote" && PHP_CLI_SERVER_WORKERS=4 exec php -S "127.0.0.1:${PORTA}" -d opcache.enable=0 -t . > "$FIX/servidor.log" 2>&1) &
PID=$!
for _ in $(seq 1 40); do curl -s -o /dev/null --max-time 1 "http://127.0.0.1:${PORTA}/" && curl -s -o /dev/null --max-time 1 "http://127.0.0.1:${PORTA_CJ}/" && curl -s -o /dev/null --max-time 1 "http://127.0.0.1:${PORTA_MP}/" && break; sleep 0.25; done

export GROWTH_API="http://127.0.0.1:${PORTA}/api/polaris.php" GROWTH_SEC="$FIX/pac/polaris-secrets" CJ_FALSA_DIR="$FIX/cj"
export MP_FALSO_DIR="$FIX/mp" GROWTH_BASE="http://127.0.0.1:${PORTA}" CONCILIAR="$FIX/pac/pacote/api/ferramentas/conciliar-mercadopago.php"
export DROP_CRON="$FIX/pac/pacote/ferramentas/sincronizar-dropshipping.php" DROP_PHP_UNIT="$RAIZ/tests/drop_funcoes_puras.php" DROP_RAIZ="$RAIZ"
# A tela do Bank no navegador (Depositar com Pix) só roda onde o Playwright existe (bancada); o CI fica com o resto.
tela_bank() {
  if ! node -e "require('playwright')" 2>/dev/null; then echo "  (tela do Bank no navegador: Playwright ausente, pulada)"; return 0; fi
  BANK_BASE="http://127.0.0.1:${PORTA}" node "$RAIZ/tests/bank_deposito_ui.js" && BANK_BASE="http://127.0.0.1:${PORTA}" node "$RAIZ/tests/community_barra_mais_ui.js" \
    && BANK_BASE="http://127.0.0.1:${PORTA}" MART_WEB="$FIX/pac/pacote" node "$RAIZ/tests/mart_midia_ui.js" \
    && BANK_BASE="http://127.0.0.1:${PORTA}" node "$RAIZ/tests/telas_modulos_ui.js"
}
if python3 "$RAIZ/tests/growth/teste_dropshipping.py" && python3 "$RAIZ/tests/growth/teste_pedido_pix.py" && tela_bank; then
  echo "PASS - Dropshipping e Pix do pedido (hub só Brasil, importação, margem, endereço, fila, rastreio, reembolso, Pix em reais)"
else
  echo "--- servidor (fim) ---"; tail -20 "$FIX/servidor.log"; grep -h "dropshipping\|community-growth" "$FIX/servidor.log" | tail -10
  echo "FALHOU - Dropshipping"; exit 1
fi
