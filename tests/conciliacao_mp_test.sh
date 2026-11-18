#!/usr/bin/env bash
# A conciliação: o pagamento que o webhook perdeu é achado e creditado uma
# vez só.
#
# O CENÁRIO REAL QUE ELA COBRE
# A MercadoPago confirma o pagamento por webhook. Se essa requisição não
# chegar — servidor reiniciando, rede piscando, 500 por meio segundo — ela
# tenta de novo algumas vezes e desiste. O cliente pagou, o dinheiro está na
# conta do dono, e o saldo dele não subiu. Ninguém descobre: tudo que o
# sistema sabe sobre pagamentos veio do webhook que não chegou.
#
# Esta rotina pergunta em vez de esperar. E o perigo dela é o oposto do
# perigo do webhook: creditar DUAS vezes o mesmo pagamento. Por isso a suíte
# insiste nesse ponto — roda a conciliação duas vezes seguidas e exige que a
# segunda não credite nada.
#
# A MercadoPago aqui é de mentira: um servidor PHP local que devolve uma
# resposta de /v1/payments/search montada à mão. O que se testa é a NOSSA
# decisão, não a API deles.
#
# Uso: bash tests/conciliacao_mp_test.sh

set -uo pipefail
FALHAS=0; CHECKS=0
check() {
  local rotulo="$1" esperado="$2" obtido="$3"
  CHECKS=$((CHECKS + 1))
  if [ "$esperado" != "$obtido" ]; then
    FALHAS=$((FALHAS + 1)); echo "FALHA: ${rotulo} (esperado='${esperado}' obtido='${obtido}')"
  else echo "  ok  - ${rotulo}"; fi
}

RAIZ="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
AREA="$(mktemp -d)"
SEC="$AREA/polaris-secrets"; mkdir -p "$SEC"

# Porta livre escolhida pelo sistema, não chutada: porta chutada já segurou
# este banco de provas antes, com um processo velho ainda de pé nela.
PORTA="$(php -r '$s=stream_socket_server("tcp://127.0.0.1:0");$n=stream_socket_get_name($s,false);fclose($s);echo substr($n,strrpos($n,":")+1);')"

limpar() {
  [ -n "${PID_MP:-}" ] && kill "$PID_MP" 2>/dev/null
  rm -rf "$AREA"
}
trap limpar EXIT

# A MercadoPago de mentira. Quatro pagamentos aprovados: um de plano
# (Pro, R$ 39,90), que libera o plano e NÃO vira saldo de uso; um avulso
# (R$ 19,90, sem plano), que vira saldo convertido; um de recarga que não
# casa com pacote nenhum (R$ 7,77), que tem que cair na revisão manual em vez
# de ser creditado por aproximação; e um sem dono.
cat > "$AREA/mp-falsa.php" <<'PHP'
<?php
header('Content-Type: application/json');
if (strpos($_SERVER['REQUEST_URI'], '/v1/payments/search') !== 0) {
    http_response_code(404); echo '{}'; exit;
}
echo json_encode(['paging' => ['total' => 4, 'limit' => 50, 'offset' => 0], 'results' => [
    ['id' => 111, 'status' => 'approved', 'transaction_amount' => 39.90,
     'external_reference' => 'ana:pro',        'date_created' => gmdate('c')],
    ['id' => 444, 'status' => 'approved', 'transaction_amount' => 19.90,
     'external_reference' => 'carla:',         'date_created' => gmdate('c')],
    ['id' => 222, 'status' => 'approved', 'transaction_amount' => 7.77,
     'external_reference' => 'bruno:saldo:x',  'date_created' => gmdate('c')],
    ['id' => 333, 'status' => 'approved', 'transaction_amount' => 50.00,
     'external_reference' => '',               'date_created' => gmdate('c')],
]]);
PHP
php -S "127.0.0.1:${PORTA}" "$AREA/mp-falsa.php" >/dev/null 2>&1 &
PID_MP=$!

# Espera o servidor responder de verdade, em vez de dormir um tempo fixo e
# torcer: já perdemos uma tarde com um "sleep 1" curto demais.
for _ in $(seq 1 40); do
  curl -s -o /dev/null "http://127.0.0.1:${PORTA}/v1/payments/search" && break
  sleep 0.1
done

cat > "$SEC/config.php" <<PHP
<?php
define('POLARIS_SECRETS_DIR', '${SEC}');
define('MERCADOPAGO_ACCESS_TOKEN', 'token-de-mentira');
define('MERCADOPAGO_API_BASE', 'http://127.0.0.1:${PORTA}');
define('MERCADOPAGO_VALOR_MAXIMO_AUTOMATICO', 500.0);
define('COTACAO_USD_BRL', 5.10);
function polaris_log_error(\$m) {}
function polaris_registrar_auditoria(\$q, \$a, \$d = '', \$n = 'token') {}
function polaris_atualizar_plano_usuario(\$s, \$p) {
    file_put_contents('${SEC}/planos-aplicados.txt', "\$s=\$p\n", FILE_APPEND);
}
PHP

# O script procura o config em ../polaris-secrets/config.php a partir da raiz.
CENARIO="$AREA/api"; mkdir -p "$CENARIO"
cp -r "$RAIZ/ferramentas" "$CENARIO/"
cp "$RAIZ/estado.php" "$CENARIO/"

echo "=== Ensaio: acha o que falta e não credita ==="

SAIDA="$(php "$CENARIO/ferramentas/conciliar-mercadopago.php" --dias=1 2>&1)"
check "achou os 4 pagamentos aprovados" "sim" \
  "$(grep -q 'Pagamentos aprovados na janela: 4' <<<"$SAIDA" && echo sim || echo nao)"
check "diria que processaria o plano da ana, sem saldo" "sim" \
  "$(grep -q 'FALTA  111 (ana): creditaria US\$ 0.0000 .*plano)' <<<"$SAIDA" && echo sim || echo nao)"
check "diria que creditaria o avulso da carla"          "sim" \
  "$(grep -q 'FALTA  444 (carla): creditaria US\$ 3.9020 .*avulso)' <<<"$SAIDA" && echo sim || echo nao)"
check "e nada foi creditado"           "0" \
  "$([ -f "$SEC/saldos-extra.json" ] && php -r "echo count(json_decode(file_get_contents('$SEC/saldos-extra.json'),true));" || echo 0)"

echo
echo "=== Aplicando: credita o que faltava ==="

SAIDA="$(php "$CENARIO/ferramentas/conciliar-mercadopago.php" --dias=1 --aplicar 2>&1)"
SALDO_ANA="$(php -r "\$s=json_decode(file_get_contents('$SEC/saldos-extra.json'),true); echo \$s['ana'] ?? 'nenhum';")"
SALDO_CARLA="$(php -r "\$s=json_decode(file_get_contents('$SEC/saldos-extra.json'),true); echo \$s['carla'] ?? 'nenhum';")"
# Plano: o que ela comprou é o plano. Nenhum dólar de uso avulso a mais.
check "o pagamento do plano NÃO virou saldo de uso" "0" "$SALDO_ANA"
check "o plano dela foi aplicado"               "ana=pro" \
  "$(cat "$SEC/planos-aplicados.txt" 2>/dev/null | head -1)"
# Avulso: R$ 19,90 / 5,10 = US$ 3,902
check "o avulso virou saldo convertido"         "3.902" "$SALDO_CARLA"
check "e o avulso não mexeu em plano"           "1" \
  "$(wc -l < "$SEC/planos-aplicados.txt" | tr -d ' ')"

echo
echo "=== A recarga de valor estranho NÃO é creditada ==="

BRUNO="$(php -r "\$s=json_decode(file_get_contents('$SEC/saldos-extra.json'),true); echo \$s['bruno'] ?? 'nenhum';")"
check "bruno não recebeu nada por aproximação"  "nenhum" "$BRUNO"
check "e foi para a fila de revisão"            "sim" \
  "$(grep -q '\"payment_id\":\"222\"' "$SEC/pagamentos-pendentes-revisao.json" 2>/dev/null && echo sim || echo nao)"
check "o pagamento sem dono também parou"       "sim" \
  "$(grep -q 'PARADO 333' <<<"$SAIDA" && echo sim || echo nao)"
check "sai com código 7 quando sobra revisão"   "7" \
  "$(php "$CENARIO/ferramentas/conciliar-mercadopago.php" --dias=1 >/dev/null 2>&1; echo $?)"

echo
echo "=== Rodar de novo NÃO credita de novo ==="

php "$CENARIO/ferramentas/conciliar-mercadopago.php" --dias=1 --aplicar >"$AREA/segunda.txt" 2>&1
SALDO_DEPOIS="$(php -r "\$s=json_decode(file_get_contents('$SEC/saldos-extra.json'),true); echo \$s['ana'];")"
check "o saldo da ana continua zero"         "0" "$SALDO_DEPOIS"
check "o saldo da carla não dobrou"          "3.902" \
  "$(php -r "\$s=json_decode(file_get_contents('$SEC/saldos-extra.json'),true); echo \$s['carla'];")"
check "o plano não foi aplicado duas vezes"  "1" \
  "$(wc -l < "$SEC/planos-aplicados.txt" | tr -d ' ')"
check "a segunda rodada creditou zero"       "sim" \
  "$(grep -q 'Creditados agora:      0' "$AREA/segunda.txt" && echo sim || echo nao)"
check "e viu que os dois já estavam no extrato" "sim" \
  "$(grep -q 'Ja estavam no extrato: 2' "$AREA/segunda.txt" && echo sim || echo nao)"

echo
echo "=== O extrato registrou a recuperação ==="

cat > "$AREA/conf.php" <<PHP
<?php
define('POLARIS_SECRETS_DIR', '${SEC}');
function polaris_log_error(\$m) {}
require '${CENARIO}/estado.php';
\$l = polaris_extrato_ler(['usuario_id' => 'ana']);
echo "linhas=" . count(\$l) . "\n";
echo "ref=" . \$l[0]['external_reference'] . "\n";
echo "origem=" . \$l[0]['origem'] . "\n";
\$c = polaris_extrato_conferir('ana');
echo "fecha=" . (\$c['saldo_ok'] ? 'sim' : 'nao') . "\n";
PHP
SC="$(php "$AREA/conf.php")"
check "uma linha só para a ana"             "linhas=1"                       "$(grep '^linhas=' <<<"$SC")"
check "com o id do pagamento"               "ref=111"                        "$(grep '^ref=' <<<"$SC")"
check "e marcada como vinda da conciliação" "origem=conciliacao-mercadopago" "$(grep '^origem=' <<<"$SC")"
check "extrato fecha com a carteira"        "fecha=sim"                      "$(grep '^fecha=' <<<"$SC")"

echo
echo "=== A regra, direto na função (polaris_mp_credito_usd) ==="

cat > "$AREA/regra.php" <<PHP
<?php
define('POLARIS_SECRETS_DIR', '${SEC}');
define('COTACAO_USD_BRL', 5.10);
function polaris_log_error(\$m) {}
require '${CENARIO}/estado.php';
foreach ([['pro', 39.90], ['premium', 139.90], ['', 19.90], ['saldo:p20', 19.90], ['mensal', 39.90], ['free', 10.00]] as [\$pl, \$v]) {
    \$d = polaris_mp_credito_usd(\$pl, \$v);
    echo (\$pl === '' ? 'avulso' : \$pl) . '=' . (\$d['ok'] ? 'ok' : 'parado') . ':' . \$d['tipo'] . ':' . number_format(\$d['usd'], 2, '.', '') . "\n";
}
PHP
RG="$(php "$AREA/regra.php")"
check "plano Pro: libera, US\$ 0 de saldo"       "pro=ok:plano:0.00"          "$(grep '^pro=' <<<"$RG")"
check "plano Premium: libera, US\$ 0 de saldo"   "premium=ok:plano:0.00"      "$(grep '^premium=' <<<"$RG")"
check "avulso: vira saldo convertido"             "avulso=ok:avulso:3.90"      "$(grep '^avulso=' <<<"$RG")"
check "recarga p20: valor de tabela"              "saldo:p20=ok:recarga:1.30"  "$(grep '^saldo:p20=' <<<"$RG")"
check "plano desconhecido: para na revisão"       "mensal=parado:revisao:0.00" "$(grep '^mensal=' <<<"$RG")"
check "free não é plano pagável: revisão"         "free=parado:revisao:0.00"   "$(grep '^free=' <<<"$RG")"

# A lista de planos pagáveis mora em estado.php porque o webhook não carrega
# o polaris.php. Ela tem que ser exatamente as chaves da tabela de preços.
PRECOS="$(awk '/^\$PLANOS_PRECOS_BRL = \[/{f=1;next} f&&/\];/{exit} f' "$RAIZ/polaris.php" | grep -oE "'[a-z]+'" | tr -d "'" | sort | tr '\n' ' ')"
PAGAVEIS="$(php -r "define('POLARIS_SECRETS_DIR','${SEC}'); function polaris_log_error(\$m){} require '${CENARIO}/estado.php'; \$l=polaris_planos_pagaveis(); sort(\$l); echo implode(' ', \$l), ' ';")"
check "planos pagáveis = chaves de \$PLANOS_PRECOS_BRL" "$PRECOS" "$PAGAVEIS"

echo
echo "=== Rede caída: para e avisa, não credita às cegas ==="

kill "$PID_MP" 2>/dev/null; PID_MP=""
php "$CENARIO/ferramentas/conciliar-mercadopago.php" --dias=1 --aplicar >"$AREA/semrede.txt" 2>&1
check "sai com código 4 quando a rede falha" "4" "$?"
check "e diz que nada foi creditado"         "sim" \
  "$(grep -q 'Nada foi creditado' "$AREA/semrede.txt" && echo sim || echo nao)"

echo
if [ "$FALHAS" -gt 0 ]; then
  echo "FALHOU - Conciliação MercadoPago (Total: $CHECKS checks, $FALHAS failed.)"; exit 1
fi
echo "PASS - Conciliação MercadoPago (Total: $CHECKS checks, 0 failed.)"
