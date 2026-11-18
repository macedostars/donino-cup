#!/usr/bin/env bash
# Governed Executor — fila de aprovação e kill switch na Central Master.
#
# A ponte do polaris.php só sabia PEDIR execução. Ação de risco voltava
# "aguardando sua aprovação explícita — não foi executada ainda", e não
# havia onde aprovar: ApprovalManager::decide() e KillSwitch::activate()
# só existiam como PHP digitado no terminal do servidor. A mensagem
# prometia uma aprovação que nenhuma tela oferecia.
#
# E o buraco ia além da falta de botão: cada chamada da ponte gera uma
# sessão nova, e o Gateway só reconhece a aprovação se a sessão for a
# mesma. Aprovar e "tentar de novo" nunca executaria — criaria outro
# pedido pendente. Por isso aprovar aqui EXECUTA, com a sessão e os
# parâmetros guardados no pedido (e não os que o navegador mandar depois).
#
# Sobe um MariaDB de verdade com as 8 migrations e o polaris.php real. Sem
# MariaDB na máquina, PULA com aviso (mesma regra de governed_executor_test).
#
# Uso: bash tests/ge_aprovacao_test.sh

source "$(dirname "${BASH_SOURCE[0]}")/lib.sh"
RAIZ="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
GE="$RAIZ/governed-executor"
FONTE="$RAIZ/index-integrado.html"

echo "=== A Central tem a tela, e ela fala com as quatro ações ==="
check "a aba existe na Central Master"           "1" "$(grep -c 'key: "governedExecutor"' "$FONTE")"
# Conta só dentro da própria tela: o Painel (aba de leitura) também lê o
# status do kill switch, e isso não é a tela do Executor chamando duas vezes.
TELA_GE="$(sed -n '/^function GovernedExecutorView/,/^}/p' "$FONTE")"
for a in ge_aprovacoes_listar ge_aprovacao_decidir ge_kill_switch_status ge_kill_switch_alterar; do
  check "a tela chama $a" "1" "$(echo "$TELA_GE" | grep -c "acao: \"$a\"")"
  check "$a é só do Master no polaris.php" "1" "$(grep -c "'$a' => 'master'" "$RAIZ/polaris.php")"
done

if ! command -v mariadb >/dev/null 2>&1 || ! command -v mariadbd >/dev/null 2>&1; then
  echo "PULADO — sem MariaDB nesta máquina: a parte que fala com o kernel não rodou."
  echo ""
  resumo "Governed Executor: aprovação e kill switch"
  exit 0
fi

SOCK=/run/mysqld/mysqld.sock
if ! mariadb --socket="$SOCK" -e "SELECT 1" >/dev/null 2>&1; then
  mkdir -p /run/mysqld
  (mariadbd --user=root --datadir=/var/lib/mysql --socket="$SOCK" > /tmp/ge-mysqld.log 2>&1 &)
  for _ in $(seq 1 30); do mariadb --socket="$SOCK" -e "SELECT 1" >/dev/null 2>&1 && break; sleep 1; done
fi
mariadb --socket="$SOCK" -e "SELECT 1" >/dev/null 2>&1 || { echo "FALHA: MariaDB não subiu"; exit 1; }

BANCO="ge_aprov_$$"
mariadb --socket="$SOCK" -e "CREATE DATABASE $BANCO CHARACTER SET utf8mb4;
  CREATE USER IF NOT EXISTS 'ge_app'@'localhost' IDENTIFIED BY 'senha_de_teste_local';
  CREATE USER IF NOT EXISTS 'ge_app'@'127.0.0.1' IDENTIFIED BY 'senha_de_teste_local';
  GRANT ALL PRIVILEGES ON \`$BANCO\`.* TO 'ge_app'@'localhost';
  GRANT ALL PRIVILEGES ON \`$BANCO\`.* TO 'ge_app'@'127.0.0.1'; FLUSH PRIVILEGES;"
export GE_DB_HOST=127.0.0.1 GE_DB_NAME="$BANCO" GE_DB_USER=ge_app GE_DB_PASSWORD=senha_de_teste_local

GE_CONFIG="$GE/php/config.php"
GE_CONFIG_BACKUP=""
if [ -f "$GE_CONFIG" ]; then GE_CONFIG_BACKUP="$GE_CONFIG.bak-teste-$$"; mv "$GE_CONFIG" "$GE_CONFIG_BACKUP"; fi
# Valores LITERAIS, não getenv(): quem chama o kernel aqui é o polaris.php
# via proc_open, e o ambiente do servidor web não é garantia de chegar ao
# processo filho (em produção o config.php do kernel também é literal).
cat > "$GE_CONFIG" <<PHPCFG
<?php
return ['db' => [
    'host' => '127.0.0.1', 'port' => '3306', 'name' => '$BANCO',
    'user' => 'ge_app', 'password' => 'senha_de_teste_local', 'charset' => 'utf8mb4',
]];
PHPCFG
limpar() {
  mariadb --socket="$SOCK" -e "DROP DATABASE IF EXISTS $BANCO;" 2>/dev/null
  rm -f "$GE_CONFIG"
  [ -n "$GE_CONFIG_BACKUP" ] && mv "$GE_CONFIG_BACKUP" "$GE_CONFIG"
  derrubar_polaris
}
trap limpar EXIT

for f in $(ls "$GE"/sql/*.sql | sort); do mariadb --socket="$SOCK" "$BANCO" < "$f" 2>/dev/null; done
sql() { mariadb --socket="$SOCK" --default-character-set=utf8mb4 "$BANCO" -N -e "$1"; }

# Credencial do polaris.php para o Governed Executor: mercado_pago, modo teste
# (nunca chama a API de verdade), com a ação que exige aprovação.
TOKEN_GE="$(cd "$GE" && php -r '
require "php/db.php"; require "php/AgentManager.php";
$id = AgentManager::create("polaris-php","teste","suíte de aprovação");
echo AgentManager::issueCredential($id, "mercado_pago", ["consultar_pagamento","estornar_pagamento"], "test");' 2>/dev/null)"
check "credencial emitida" "64" "${#TOKEN_GE}"

subir_polaris 8896 || exit 1
cat >> "$SEGREDOS/config.php" <<PHPADD
define('GE_CLI_PATH', '$GE/php/cli/execute_action.php');
define('GOVERNED_EXECUTOR_TOKEN', '$TOKEN_GE');
PHPADD

# O limite de 20 req/min por pessoa (rate-limit.json) é de outra suíte; esta faz
# mais de 20 chamadas seguidas como Master, então zera o contador a cada uma.
pg() { rm -f "$SEGREDOS/rate-limit.json"; polaris_post "$1" "$2"; }
ge_risco() { pg TOKEN_ADMIN "{\"acao\":\"executar_conector_risco\",\"connector\":\"mercado_pago\",\"acao_ge\":\"$1\",\"params\":$2}"; }

echo ""
echo "=== Só o Master mexe nisto ==="
for A in '{"acao":"ge_aprovacoes_listar"}' '{"acao":"ge_kill_switch_status"}' \
         '{"acao":"ge_aprovacao_decidir","id":1,"decisao":"aprovar","motivo":"teste"}' \
         '{"acao":"ge_kill_switch_alterar","escopo":"global","ligar":true,"motivo":"teste"}'; do
  NOME="$(echo "$A" | campo acao)"
  check "$NOME: usuário comum é barrado" "false" "$(pg TOKEN_COMUM "$A" | campo ok)"
  check "$NOME: admin que não é master é barrado" "Restrito ao Master Admin." "$(pg TOKEN_ADMIN "$A" | campo erro)"
done
check "o kill switch continua desligado depois das tentativas" "0" "$(sql 'SELECT active FROM kill_switch_global WHERE id=1')"

echo ""
echo "=== A ação de risco fica pendente e aparece na fila ==="
R1="$(ge_risco estornar_pagamento '{"payment_id":"PAG-111","valor":10}')"
check "estorno fica aguardando aprovação" "pending_approval" "$(echo "$R1" | campo status)"
R2="$(ge_risco estornar_pagamento '{"payment_id":"PAG-222","valor":20}')"
FILA="$(pg TOKEN_MASTER '{"acao":"ge_aprovacoes_listar"}')"
check "a listagem responde ok" "true" "$(echo "$FILA" | campo ok)"
check "dois pedidos pendentes" "2" "$(echo "$FILA" | php -r '$d=json_decode(stream_get_contents(STDIN),true); echo count($d["pendentes"] ?? []);')"
check "cada um traz conector, ação e parâmetros" "mercado_pago estornar_pagamento sim" \
  "$(echo "$FILA" | php -r '$d=json_decode(stream_get_contents(STDIN),true); $p=$d["pendentes"][0]; echo $p["connector"]." ".$p["action"]." ".(strpos($p["params"],"PAG-111")!==false?"sim":"nao");')"
ID1="$(echo "$FILA" | php -r '$d=json_decode(stream_get_contents(STDIN),true); echo $d["pendentes"][0]["id"];')"
ID2="$(echo "$FILA" | php -r '$d=json_decode(stream_get_contents(STDIN),true); echo $d["pendentes"][1]["id"];')"

echo ""
echo "=== A decisão exige motivo e pedido válido ==="
check "sem motivo: recusa" "Diga o motivo da decisão — ele fica no registro." "$(pg TOKEN_MASTER "{\"acao\":\"ge_aprovacao_decidir\",\"id\":$ID1,\"decisao\":\"aprovar\"}" | campo erro)"
check "decisão inventada: recusa" "Pedido ou decisão inválidos." "$(pg TOKEN_MASTER "{\"acao\":\"ge_aprovacao_decidir\",\"id\":$ID1,\"decisao\":\"talvez\",\"motivo\":\"teste\"}" | campo erro)"
check "pedido que não existe: recusa" "pedido não encontrado ou já decidido" "$(pg TOKEN_MASTER '{"acao":"ge_aprovacao_decidir","id":99999,"decisao":"aprovar","motivo":"teste"}' | campo erro)"
check "nada foi executado até aqui" "0" "$(sql "SELECT COUNT(*) FROM audit_logs_ge WHERE action='estornar_pagamento' AND final_result='success'")"

echo ""
echo "=== Rejeitar: não executa e fica registrado ==="
RJ="$(pg TOKEN_MASTER "{\"acao\":\"ge_aprovacao_decidir\",\"id\":$ID2,\"decisao\":\"rejeitar\",\"motivo\":\"valor não confere\"}")"
check "rejeição ok" "rejected" "$(echo "$RJ" | campo status)"
check "no banco: rejected, por quem, por quê" "rejected|chefe|valor não confere" "$(sql "SELECT CONCAT(status,'|',decided_by,'|',decision_reason) FROM approval_requests WHERE id=$ID2")"
check "continua sem executar" "0" "$(sql "SELECT COUNT(*) FROM audit_logs_ge WHERE action='estornar_pagamento' AND final_result='success'")"

echo ""
echo "=== Aprovar executa o que foi aprovado — com os parâmetros guardados ==="
AP="$(pg TOKEN_MASTER "{\"acao\":\"ge_aprovacao_decidir\",\"id\":$ID1,\"decisao\":\"aprovar\",\"motivo\":\"cliente confirmou\",\"params\":{\"payment_id\":\"OUTRO\",\"valor\":99999}}")"
check "aprovação ok"                         "approved" "$(echo "$AP" | campo status)"
check "e a ação foi executada"               "True" "$(echo "$AP" | php -r '$d=json_decode(stream_get_contents(STDIN),true); echo var_export($d["executado"] ?? null, true) === "true" ? "True" : "False";')"
# Depois de executada, a aprovação vira 'consumed' (Gateway.php): a mesma
# aprovação não pode disparar a ação de novo. Quem decidiu e por quê ficam.
check "no banco: consumed, por quem, por quê" "consumed|chefe|cliente confirmou" "$(sql "SELECT CONCAT(status,'|',decided_by,'|',decision_reason) FROM approval_requests WHERE id=$ID1")"
check "e o momento do consumo foi gravado" "1" "$(sql "SELECT COUNT(*) FROM approval_requests WHERE id=$ID1 AND consumed_at IS NOT NULL")"
check "executou UMA vez" "1" "$(sql "SELECT COUNT(*) FROM audit_logs_ge WHERE action='estornar_pagamento' AND final_result='success'")"
check "com os parâmetros do pedido (PAG-111), não os do navegador" "1" \
  "$(sql "SELECT COUNT(*) FROM audit_logs_ge WHERE action='estornar_pagamento' AND final_result='success' AND input_summary LIKE '%PAG-111%'")"
check "nenhum parâmetro do navegador chegou ao kernel" "0" "$(sql "SELECT COUNT(*) FROM audit_logs_ge WHERE input_summary LIKE '%OUTRO%' OR input_summary LIKE '%99999%'")"
check "o token do kernel não volta pro navegador" "0" "$(echo "$AP" | grep -c "$TOKEN_GE")"
check "aprovar de novo é recusado" "pedido não encontrado ou já decidido" "$(pg TOKEN_MASTER "{\"acao\":\"ge_aprovacao_decidir\",\"id\":$ID1,\"decisao\":\"aprovar\",\"motivo\":\"de novo\"}" | campo erro)"
check "e não executou uma segunda vez" "1" "$(sql "SELECT COUNT(*) FROM audit_logs_ge WHERE action='estornar_pagamento' AND final_result='success'")"
check "a fila ficou vazia" "0" "$(pg TOKEN_MASTER '{"acao":"ge_aprovacoes_listar"}' | php -r '$d=json_decode(stream_get_contents(STDIN),true); echo count($d["pendentes"] ?? []);')"

echo ""
echo "=== Kill switch: status, ligar, efeito e desligar ==="
ST="$(pg TOKEN_MASTER '{"acao":"ge_kill_switch_status"}')"
check "status responde: global desligado" "false" "$(echo "$ST" | php -r '$d=json_decode(stream_get_contents(STDIN),true); echo var_export($d["global"], true);')"
check "lista os conectores (mercado_pago entre eles)" "1" "$(echo "$ST" | grep -c '"mercado_pago"')"
check "sem motivo: recusa" "Diga o motivo — ele fica no registro do kill switch." "$(pg TOKEN_MASTER '{"acao":"ge_kill_switch_alterar","escopo":"global","ligar":true}' | campo erro)"
check "escopo inventado: recusa" "Escopo ou estado do kill switch inválidos." "$(pg TOKEN_MASTER '{"acao":"ge_kill_switch_alterar","escopo":"tudo","ligar":true,"motivo":"teste"}' | campo erro)"
check "'ligar' como texto: recusa" "Escopo ou estado do kill switch inválidos." "$(pg TOKEN_MASTER '{"acao":"ge_kill_switch_alterar","escopo":"global","ligar":"sim","motivo":"teste"}' | campo erro)"
check "alvo que não existe: recusa" "alvo do kill switch não existe" "$(pg TOKEN_MASTER '{"acao":"ge_kill_switch_alterar","escopo":"connector","alvo_id":99999,"ligar":true,"motivo":"teste"}' | campo erro)"
check "antes de ligar, consultar executa" "success" "$(ge_risco consultar_pagamento '{"payment_id":"1"}' | campo status)"

check "liga o global" "true" "$(pg TOKEN_MASTER '{"acao":"ge_kill_switch_alterar","escopo":"global","ligar":true,"motivo":"incidente de teste"}' | campo ok)"
check "no banco: ligado" "1" "$(sql 'SELECT active FROM kill_switch_global WHERE id=1')"
check "com ele ligado, a execução é negada" "kill_switch_active" "$(ge_risco consultar_pagamento '{"payment_id":"1"}' | campo erro)"
R3="$(ge_risco estornar_pagamento '{"payment_id":"PAG-333"}')"
check "...e nem pedido novo de aprovação nasce" "0" "$(sql "SELECT COUNT(*) FROM approval_requests WHERE params_summary LIKE '%PAG-333%'")"
check "o status mostra ligado" "true" "$(pg TOKEN_MASTER '{"acao":"ge_kill_switch_status"}' | php -r '$d=json_decode(stream_get_contents(STDIN),true); echo var_export($d["global"], true);')"
check "o registro guarda quem, o quê e por quê" "global|1|chefe|incidente de teste" "$(sql "SELECT CONCAT(scope,'|',active,'|',activated_by,'|',reason) FROM kill_switch_log ORDER BY id DESC LIMIT 1")"
check "o status traz esse evento no histórico" "1" "$(pg TOKEN_MASTER '{"acao":"ge_kill_switch_status"}' | grep -c 'incidente de teste')"

# Pedido pendente criado ANTES do kill switch não pode ser aprovado "no escuro".
sql "SET FOREIGN_KEY_CHECKS=0; INSERT INTO approval_requests (session_id, agent_id, connector_id, action, params_summary, risk_level, mode)
     SELECT 'aaaaaaaa-bbbb-cccc-dddd-eeeeeeeeeeee', (SELECT id FROM agents LIMIT 1), id, 'estornar_pagamento', '{\"payment_id\":\"PAG-444\"}', 'high', 'test'
     FROM connectors WHERE name='mercado_pago';"
ID4="$(sql "SELECT id FROM approval_requests WHERE params_summary LIKE '%PAG-444%'")"
check "com o kill switch ligado, aprovar é recusado" "kill switch ligado para este pedido — desligue antes de aprovar" \
  "$(pg TOKEN_MASTER "{\"acao\":\"ge_aprovacao_decidir\",\"id\":$ID4,\"decisao\":\"aprovar\",\"motivo\":\"teste\"}" | campo erro)"
check "e o pedido continua pendente (nada se perdeu)" "pending" "$(sql "SELECT status FROM approval_requests WHERE id=$ID4")"
check "rejeitar continua possível" "rejected" "$(pg TOKEN_MASTER "{\"acao\":\"ge_aprovacao_decidir\",\"id\":$ID4,\"decisao\":\"rejeitar\",\"motivo\":\"incidente\"}" | campo status)"

check "desliga o global" "true" "$(pg TOKEN_MASTER '{"acao":"ge_kill_switch_alterar","escopo":"global","ligar":false,"motivo":"incidente encerrado"}' | campo ok)"
check "desligado, volta a executar" "success" "$(ge_risco consultar_pagamento '{"payment_id":"1"}' | campo status)"

MP_ID="$(sql "SELECT id FROM connectors WHERE name='mercado_pago'")"
check "liga só o conector mercado_pago" "true" "$(pg TOKEN_MASTER "{\"acao\":\"ge_kill_switch_alterar\",\"escopo\":\"connector\",\"alvo_id\":$MP_ID,\"ligar\":true,\"motivo\":\"conector em revisão\"}" | campo ok)"
check "o conector fica bloqueado" "kill_switch_active" "$(ge_risco consultar_pagamento '{"payment_id":"1"}' | campo erro)"
check "o global segue desligado" "0" "$(sql 'SELECT active FROM kill_switch_global WHERE id=1')"
pg TOKEN_MASTER "{\"acao\":\"ge_kill_switch_alterar\",\"escopo\":\"connector\",\"alvo_id\":$MP_ID,\"ligar\":false,\"motivo\":\"revisão ok\"}" > /dev/null
check "desliga o conector e volta" "success" "$(ge_risco consultar_pagamento '{"payment_id":"1"}' | campo status)"

echo ""
echo "=== Tudo isso fica na auditoria do polaris.php ==="
AUD="$(cat "$SEGREDOS/auditoria.json" 2>/dev/null)"
check "aprovação registrada"        "1" "$(echo "$AUD" | grep -c 'aprovou pedido #')"
check "rejeição registrada"         "2" "$(echo "$AUD" | grep -o 'rejeitou pedido #' | wc -l | tr -d ' ')"
check "kill switch LIGADO registrado" "1" "$(echo "$AUD" | grep -c 'LIGOU o kill switch do Governed Executor (global)')"
check "o motivo vai junto"          "1" "$(echo "$AUD" | grep -c 'incidente de teste')"

resumo "Governed Executor: aprovação e kill switch"
