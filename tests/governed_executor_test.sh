#!/usr/bin/env bash
# Governed Executor — o kernel existia e nunca tinha rodado.
#
# 44 arquivos no repositório, tela no app ("Conectores de risco"), o
# polaris.php procurando o CLI em dois caminhos — e nenhuma linha dele
# jamais executada. Ficou "fail closed" por tanto tempo que virou
# paisagem: o app mostrava erro claro, ninguém desconfiava de nada, e
# quatro conectores de risco (Bling, MercadoPago, Z-API, WooCommerce)
# seguiam desligados.
#
# Esta suíte sobe um MariaDB de verdade, roda as 8 migrations e exercita
# o Gateway ponta a ponta. É o primeiro teste do projeto que precisa de
# banco — as outras 40 rodam em arquivo JSON de propósito. Se não houver
# mysqld na máquina, PULA com aviso em vez de falhar: quem roda no
# cPanel não tem servidor local, e uma suíte vermelha por falta de
# ferramenta ensina a ignorar suíte vermelha.
#
# Uso: bash tests/governed_executor_test.sh

source "$(dirname "${BASH_SOURCE[0]}")/lib.sh"
RAIZ="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
GE="$RAIZ/governed-executor"

# Confere o que a suíte usa de verdade: o cliente 'mariadb' e o servidor
# 'mariadbd'. Antes bastava existir um 'mysqld' qualquer — e o runner do
# GitHub tem o do MySQL, sem nenhum dos dois: a suíte entrava, gastava 30 s
# chamando um 'mariadb' que não existe e saía "MariaDB não subiu",
# vermelha por falta de ferramenta, o contrário do que promete acima.
if ! command -v mariadb >/dev/null 2>&1 || ! command -v mariadbd >/dev/null 2>&1; then
  echo "PULADO — sem MariaDB nesta máquina (a suíte usa o mariadb e o mariadbd)."
  echo "         O kernel foi validado contra um banco real em 13/09/2026;"
  echo "         veja LEIA-GOVERNED-EXECUTOR.md pra reproduzir."
  echo ""
  echo "PASS - Governed Executor (Total: 0 checks, 0 failed.)"
  exit 0
fi

SOCK=/run/mysqld/mysqld.sock
if ! mariadb --socket="$SOCK" -e "SELECT 1" >/dev/null 2>&1; then
  mkdir -p /run/mysqld
  (mariadbd --user=root --datadir=/var/lib/mysql --socket="$SOCK" > /tmp/ge-mysqld.log 2>&1 &)
  for _ in $(seq 1 30); do mariadb --socket="$SOCK" -e "SELECT 1" >/dev/null 2>&1 && break; sleep 1; done
fi
mariadb --socket="$SOCK" -e "SELECT 1" >/dev/null 2>&1 || { echo "FALHA: MariaDB não subiu"; exit 1; }

BANCO="ge_teste_$$"
# GRANT nos DOIS hosts: o db.php conecta por TCP em 127.0.0.1, e o
# MariaDB trata 'localhost' e '127.0.0.1' como hosts DIFERENTES. Só com
# @'localhost' a conexão TCP leva "Access denied" — exatamente o que
# aconteceu na primeira execução desta suíte.
mariadb --socket="$SOCK" -e "CREATE DATABASE $BANCO CHARACTER SET utf8mb4;
  CREATE USER IF NOT EXISTS 'ge_app'@'localhost' IDENTIFIED BY 'senha_de_teste_local';
  CREATE USER IF NOT EXISTS 'ge_app'@'127.0.0.1' IDENTIFIED BY 'senha_de_teste_local';
  GRANT ALL PRIVILEGES ON \`$BANCO\`.* TO 'ge_app'@'localhost';
  GRANT ALL PRIVILEGES ON \`$BANCO\`.* TO 'ge_app'@'127.0.0.1'; FLUSH PRIVILEGES;"
export GE_DB_HOST=127.0.0.1 GE_DB_NAME="$BANCO" GE_DB_USER=ge_app GE_DB_PASSWORD=senha_de_teste_local

# O kernel conecta por php/config.php (DB::conn() faz require dele). Esse
# arquivo é segredo e fica FORA do git (.gitignore), então na bancada e no
# CI ele não existe — e sem ele todo o resto da suíte caía com credencial
# vazia, nada a ver com a migration. Aqui a suíte cria um config.php
# descartável, apontando para o banco de teste pelas mesmas env vars que já
# exporta. Se já houver um config.php (produção), ele é preservado e
# restaurado no fim — a suíte nunca sobrescreve segredo real.
GE_CONFIG="$GE/php/config.php"
GE_CONFIG_BACKUP=""
if [ -f "$GE_CONFIG" ]; then
  GE_CONFIG_BACKUP="$GE_CONFIG.bak-teste-$$"
  mv "$GE_CONFIG" "$GE_CONFIG_BACKUP"
fi
cat > "$GE_CONFIG" <<'PHPCFG'
<?php
// Config DESCARTÁVEL criado por tests/governed_executor_test.sh. Lê as env
// vars GE_DB_* que a suíte exporta. Removido no fim do teste.
return ['db' => [
    'host'     => getenv('GE_DB_HOST') ?: '127.0.0.1',
    'port'     => getenv('GE_DB_PORT') ?: '3306',
    'name'     => getenv('GE_DB_NAME') ?: '',
    'user'     => getenv('GE_DB_USER') ?: '',
    'password' => getenv('GE_DB_PASSWORD') ?: '',
    'charset'  => 'utf8mb4',
]];
PHPCFG

limpar_ge() {
  mariadb --socket="$SOCK" -e "DROP DATABASE IF EXISTS $BANCO;" 2>/dev/null
  rm -f "$GE_CONFIG"
  [ -n "$GE_CONFIG_BACKUP" ] && mv "$GE_CONFIG_BACKUP" "$GE_CONFIG"
}
trap limpar_ge EXIT

echo "=== As 8 migrations rodam, na ordem, num banco limpo ==="
FALHOU_SQL=""
for f in $(ls "$GE"/sql/*.sql | sort); do
  mariadb --socket="$SOCK" "$BANCO" < "$f" 2>/dev/null || FALHOU_SQL="$FALHOU_SQL $(basename "$f")"
done
check "nenhuma migration falhou" "" "$FALHOU_SQL"
TABELAS="$(mariadb --socket="$SOCK" "$BANCO" -N -e "SHOW TABLES;" | tr '\n' ' ')"
for t in agents agent_credentials connectors policy_rules approval_requests audit_logs_ge kill_switch_global; do
  check "tabela $t existe" "sim" "$(echo "$TABELAS" | grep -qw "$t" && echo sim || echo nao)"
done

echo ""
echo "=== Agente e credencial de escopo ==="
cd "$GE"
TOKEN="$(php -r '
require "php/db.php"; require "php/AgentManager.php";
$id = AgentManager::create("suite-de-teste","teste","validação automatizada");
echo AgentManager::issueCredential($id, "mercado_pago", ["consultar_pagamento"], "test");' 2>/dev/null)"
check "credencial emitida" "64" "${#TOKEN}"

rodar() {
  echo "{\"token\":\"$TOKEN\",\"connector\":\"mercado_pago\",\"action\":\"$1\",\"params\":{\"payment_id\":\"1\"},\"session_id\":\"suite\"}" \
    | php php/cli/execute_action.php 2>/dev/null \
    | php -r '$d=json_decode(stream_get_contents(STDIN),true); echo ($d["status"] ?? "sem-resposta");'
}

echo ""
echo "=== Fail closed: ação fora do contrato do conector ==="
# 'consultar_saldo' não está em allowed_actions. O kernel não pode nem
# tentar — e é aqui que ele se justifica.
check "ação não declarada é NEGADA" "denied" "$(rodar consultar_saldo)"

echo ""
echo "=== Ação dentro do contrato executa ==="
check "ação declarada roda" "success" "$(rodar consultar_pagamento)"
# Modo 'test' nunca chama a API de verdade — é o que permite exercitar
# um conector de dinheiro sem mover dinheiro.
check "e em modo teste não chama a API real" "1" \
  "$(echo "{\"token\":\"$TOKEN\",\"connector\":\"mercado_pago\",\"action\":\"consultar_pagamento\",\"params\":{\"payment_id\":\"1\"},\"session_id\":\"s\"}" \
     | php php/cli/execute_action.php 2>/dev/null | grep -c 'nenhuma chamada real')"

echo ""
echo "=== Kill switch global corta tudo ==="
php -r 'require "php/db.php"; require "php/KillSwitch.php"; KillSwitch::activate("global", null, "suite", "teste");' 2>/dev/null
check "com o switch ligado, nega"   "denied"  "$(rodar consultar_pagamento)"
php -r 'require "php/db.php"; require "php/KillSwitch.php"; KillSwitch::deactivate("global", null, "suite", "fim");' 2>/dev/null
check "desligado, volta a executar" "success" "$(rodar consultar_pagamento)"

echo ""
echo "=== Tudo fica na auditoria — inclusive o que foi negado ==="
# Auditoria que só registra sucesso não serve pra nada: é justamente a
# tentativa bloqueada que você precisa ver depois.
AUD="$(mariadb --socket="$SOCK" "$BANCO" -N -e "SELECT action, policy_decision, final_result FROM audit_logs_ge ORDER BY id;")"
check "a tentativa negada está registrada"  "1" "$(echo "$AUD" | grep -c 'consultar_saldo')"
check "com o resultado 'blocked'"           "1" "$(echo "$AUD" | grep 'consultar_saldo' | grep -c 'blocked')"
# 3: a do contrato válido, a do modo-teste e a de depois do kill switch.
check "as execuções boas também"            "3" "$(echo "$AUD" | grep -c 'matched_policy_rule')"
check "e o corte do kill switch"            "1" "$(echo "$AUD" | grep -c 'kill_switch')"

echo ""
echo "=== A ponte do polaris.php aponta pra fora do public_html ==="
# O kernel tem banco e credenciais: se ficasse dentro da raiz web, o
# execute_action.php seria acessível por URL.
check "procura 2 níveis acima (deploy da raiz)" "1" \
  "$(grep -c "__DIR__ . '/../../governed-executor/php/cli/execute_action.php'" "$RAIZ/polaris.php")"
check "e 3 acima (deploy da 3.0)"               "1" \
  "$(grep -c "__DIR__ . '/../../../governed-executor/php/cli/execute_action.php'" "$RAIZ/polaris.php")"
check "o kernel NÃO vai no pacote do site"      "0" \
  "$(grep -c "'governed-executor/" "$RAIZ/ferramentas/montar-pacote.js")"

resumo "Governed Executor"
