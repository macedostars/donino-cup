#!/usr/bin/env bash
# Polaris Bank × Mercado Pago: depósito e saque Pix de ponta a ponta (19/11/2026).
#
# O QUE SE PROVA
#  - A tela chega ao Bank: "pix_saque" e "pix_deposito" no polaris.php entram no BankController (antes
#    caíam na conversa com a IA e voltavam "Corpo da requisição inválido").
#  - Depósito: cobrança Pix do Mercado Pago com o dono na referência; o saldo só sobe com o pagamento
#    APROVADO consultado na API, uma vez só, e nunca acima do teto automático.
#  - Saque: vai assinado (Ed25519) com a chave de idempotência do saque; a baixa ou o estorno saem da
#    CONSULTA ao Mercado Pago, nunca do corpo da notificação; timeout não estorna; reenvio não cria
#    um segundo Pix; recusa na hora estorna.
#  - Travas: com POLARIS_BANK_PIX_ATIVO / POLARIS_BANK_DINHEIRO_REAL desligadas, nada acontece.
#  - Ao fim, a conciliação interna do ledger fecha (soma zero, sem divergência, ninguém negativo).
#
# O Mercado Pago é de mentira (tests/mp_falso_bank.php). Precisa do MySQL de teste (127.0.0.1:3307,
# polaris_teste), o mesmo das outras suítes.
#
# Uso: bash tests/saque_pix_mp_test.sh
set -uo pipefail
source "$(dirname "${BASH_SOURCE[0]}")/lib.sh"
RAIZ="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
DBH="${POLARIS_TEST_DB_HOST:-127.0.0.1}"; DBP="${POLARIS_TEST_DB_PORT:-3307}"
DBU="${POLARIS_TEST_DB_USER:-polaris_teste}"; DBS="${POLARIS_TEST_DB_PASS:-senha-de-teste}"; DBN="${POLARIS_TEST_DB_NAME:-polaris_teste}"
CLI="$(command -v mysql || command -v mariadb)"
sql() { "$CLI" --no-defaults -h "$DBH" -P "$DBP" -u "$DBU" -p"$DBS" "$DBN" -N -e "$1" 2>/dev/null; }
if ! sql "SELECT 1" >/dev/null; then echo "FALHA: não consegui falar com o MySQL de teste em $DBH:$DBP/$DBN"; exit 1; fi
for f in 01_polaris_users 02_bank 03_ledger; do
  "$CLI" --no-defaults -h "$DBH" -P "$DBP" -u "$DBU" -p"$DBS" "$DBN" < "$RAIZ/sql_polaris_bank/$f.sql" || { echo "FALHA: $f.sql"; exit 1; }
done

PORTA="$(php -r '$s=stream_socket_server("tcp://127.0.0.1:0");$n=stream_socket_get_name($s,false);fclose($s);echo substr($n,strrpos($n,":")+1);')"
PORTA_MP="$(php -r '$s=stream_socket_server("tcp://127.0.0.1:0");$n=stream_socket_get_name($s,false);fclose($s);echo substr($n,strrpos($n,":")+1);')"
subir_polaris "$PORTA" || { echo "FALHA: fixture não subiu"; exit 1; }
MPD="$(mktemp -d)"
limpar() { [ -n "${PID_MP:-}" ] && kill "$PID_MP" 2>/dev/null; rm -rf "$MPD"; derrubar_polaris; }
trap limpar EXIT
for d in bank auth security mart; do cp -r "$RAIZ/$d" "$FIXTURE/public_html/$d"; done

# Slugs únicos por rodada: o banco de teste é compartilhado e o ledger não apaga lançamentos.
R="$(date +%s%N | tail -c 7)"; ANA="ana$R"; BIA="bia$R"; MASTER="chefe$R"
read -r PRIV PUB <<<"$(php -r '$k=sodium_crypto_sign_keypair(); echo base64_encode(sodium_crypto_sign_secretkey($k))," ",base64_encode(sodium_crypto_sign_publickey($k));')"
SEGREDO_WH="segredo-do-webhook-de-teste"
CFG="$SEGREDOS/config.php"
php -r '$f=$argv[1]; $c=file_get_contents($f);
  $c=str_replace(["\x27DB_NAME\x27, \x27nunca_conectado_nos_testes\x27","\x27DB_USER\x27, \x27nunca_conectado_nos_testes\x27","\x27DB_PASS\x27, \x27nunca_conectado_nos_testes\x27","\x27DB_HOST\x27, \x27127.0.0.1\x27"],
                 ["\x27DB_NAME\x27, \x27".$argv[2]."\x27","\x27DB_USER\x27, \x27".$argv[3]."\x27","\x27DB_PASS\x27, \x27".$argv[4]."\x27","\x27DB_HOST\x27, \x27".$argv[5]."\x27"],$c);
  $c=str_replace("\x27TOKEN_MASTER\x27 => [\x27slug\x27 => \x27chefe\x27", "\x27TOKEN_MASTER\x27 => [\x27slug\x27 => \x27".$argv[6]."\x27", $c);
  $c=str_replace("\x27TOKEN_COMUM\x27  => [\x27slug\x27 => \x27comum\x27,  \x27nome\x27 => \x27Comum\x27,  \x27admin\x27 => false],",
    "\x27TOKEN_COMUM\x27  => [\x27slug\x27 => \x27".$argv[7]."\x27,  \x27nome\x27 => \x27Ana\x27,  \x27admin\x27 => false, \x27email\x27 => \x27ana@exemplo.test\x27],\n    \x27TOKEN_BIA\x27 => [\x27slug\x27 => \x27".$argv[8]."\x27, \x27nome\x27 => \x27Bia\x27, \x27admin\x27 => false],\n    \x27TOKEN_FILHO\x27 => [\x27slug\x27 => \x27filho".$argv[8]."\x27, \x27nome\x27 => \x27Filho\x27, \x27admin\x27 => false, \x27crianca\x27 => true, \x27responsavel\x27 => \x27".$argv[7]."\x27],", $c);
  file_put_contents($f,$c);' "$CFG" "$DBN" "$DBU" "$DBS" "$DBH" "$MASTER" "$ANA" "$BIA"
cat >> "$CFG" <<PHP
define('DB_PORT', ${DBP});
define('MERCADOPAGO_ACCESS_TOKEN', 'APP_USR-teste-falso');
define('MERCADOPAGO_WEBHOOK_SECRET', '${SEGREDO_WH}');
define('MERCADOPAGO_API_BASE', 'http://127.0.0.1:${PORTA_MP}');
define('MERCADOPAGO_PAYOUT_CHAVE_PRIVADA', '${PRIV}');
define('MERCADOPAGO_VALOR_MAXIMO_AUTOMATICO', 500.00);
define('POLARIS_HOST_PUBLICO', 'polaris.exemplo.test');
define('POLARIS_BANK_PIX_ATIVO', true);
PHP
check "fixture aponta para o banco de teste" "1" "$(grep -c "'DB_NAME', '$DBN'" "$CFG")"

# Numeração de pagamento única por rodada: o ledger não credita duas vezes o mesmo id de pagamento,
# e o banco de teste guarda as rodadas anteriores.
echo "{\"pub\":\"$PUB\",\"seq\":$(( (10#$R + 1) * 1000 ))}" > "$MPD/estado.json"
MP_FALSO_DIR="$MPD" php -S "127.0.0.1:${PORTA_MP}" "$RAIZ/tests/mp_falso_bank.php" > "$MPD/srv.log" 2>&1 &
PID_MP=$!
for _ in $(seq 1 40); do curl -s -o /dev/null --max-time 1 "http://127.0.0.1:${PORTA_MP}/" && break; sleep 0.2; done

p() { rm -f "$SEGREDOS/rate-limit.json" "$SEGREDOS/rate-limiter.json"; polaris_post "$1" "$2"; }
estado() { php -r '$f=$argv[1]; $e=json_decode(file_get_contents($f),true); eval($argv[2]); file_put_contents($f,json_encode($e));' "$MPD/estado.json" "$1"; }
saldo() { sql "SELECT COALESCE(balance_cents,0) FROM polaris_accounts WHERE code='user:$1'"; }
saque() { sql "SELECT $2 FROM polaris_withdrawals WHERE id=$1"; }
wh_pagamento() {   # notificação de pagamento assinada como o Mercado Pago assina
  local id="$1" ts; ts="$(date +%s)"
  local v1; v1="$(php -r 'echo hash_hmac("sha256","id:".$argv[1].";request-id:req-1;ts:".$argv[2].";",$argv[3]);' "$id" "$ts" "$SEGREDO_WH")"
  curl -s -o /dev/null -w '%{http_code}' -X POST "$BASE/api/conectores.php?type=payment&data.id=$id" -H "x-signature: ts=$ts,v1=$v1" -H 'x-request-id: req-1' \
    -H 'Content-Type: application/json' -d "{\"type\":\"payment\",\"data\":{\"id\":\"$id\"}}"
}
wh_saque() { curl -s -o /dev/null -w '%{http_code}' -X POST "$BASE/api/conectores.php?polaris_payout=1" -H 'Content-Type: application/json' -d "{\"external_reference\":\"$1\",\"status\":\"success\",\"status_detail\":\"accredited\"}"; }

echo "=== Depósito: cobrança do Mercado Pago, crédito só com o pagamento aprovado ==="
D="$(p TOKEN_COMUM '{"acao":"pix_deposito","valor":"80"}')"
check "a tela chega ao Bank (não cai na IA)"          "true" "$(echo "$D" | campo ok)"
PAG="$(echo "$D" | campo tx_id)"
check "devolve o Pix copia e cola do Mercado Pago"    "00020126PIXFALSO$PAG" "$(echo "$D" | campo pix_copia_cola)"
check "a referência leva o dono"                      "1" "$(grep -c "\"external_reference\\\\\":\\\\\"pbank:$ANA:" "$MPD/pedidos.jsonl")"
check "gerar a cobrança não credita nada"             "" "$(saldo "$ANA")"
check "notificação com o pagamento pendente: nada"     "200" "$(wh_pagamento "$PAG")"
check "...e o saldo continua sem nada"                "" "$(saldo "$ANA")"
check "notificação sem assinatura é recusada"         "401" "$(curl -s -o /dev/null -w '%{http_code}' -X POST "$BASE/api/conectores.php?type=payment&data.id=$PAG" -d '{}')"
estado "\$e['pagamentos']['$PAG']['status']='approved';"
check "pagamento aprovado: notificação credita"       "200" "$(wh_pagamento "$PAG")"
check "saldo da Ana: R\$ 80,00"                       "8000" "$(saldo "$ANA")"
wh_pagamento "$PAG" >/dev/null
check "a mesma notificação de novo não credita 2x"    "8000" "$(saldo "$ANA")"
D2="$(p TOKEN_COMUM '{"acao":"pix_deposito","valor":"600"}')"
check "depósito acima do teto é recusado na hora"     "false" "$(echo "$D2" | campo ok)"
D3="$(p TOKEN_COMUM '{"acao":"pix_deposito","valor":"30"}')"; PAG3="$(echo "$D3" | campo tx_id)"
estado "\$e['pagamentos']['$PAG3']['status']='approved'; \$e['pagamentos']['$PAG3']['transaction_amount']=700;"
wh_pagamento "$PAG3" >/dev/null
check "pago acima do teto vai para revisão, não credita" "8000" "$(saldo "$ANA")"
check "conta infantil não deposita"                   "false" "$(p TOKEN_FILHO '{"acao":"pix_deposito","valor":"10"}' | campo ok)"

echo "=== Saque aceito: assinado, com a chave do saque, baixa pela consulta ==="
S="$(p TOKEN_COMUM "{\"acao\":\"pix_saque\",\"valor\":\"25\",\"chave\":\"529.982.247-25\",\"tipo_chave\":\"cpf\",\"idempotency_key\":\"k1-$R\"}")"
check "a tela chega ao Bank no saque"                 "processing" "$(echo "$S" | campo status)"
W1="$(echo "$S" | campo tx_id | sed 's/WD-//')"
check "valor reservado: saldo 80 → 55"                "5500" "$(saldo "$ANA")"
PED="$(grep '"p":"\\/v1\\/payouts"' "$MPD/pedidos.jsonl" | tail -1)"
REF="$(echo "$PED" | php -r '$l=json_decode(stream_get_contents(STDIN),true); echo json_decode($l["corpo"],true)["external_reference"];')"
check "referência do saque no formato pwd-<id>-<hash>" "1" "$(echo "$REF" | grep -cE "^pwd-$W1-[0-9a-f]{12}$")"
check "chave de idempotência = referência do saque"   "$REF" "$(echo "$PED" | php -r 'echo json_decode(stream_get_contents(STDIN),true)["idem"];')"
check "vai assinado (produção)"                       "true" "$(echo "$PED" | php -r 'echo json_decode(stream_get_contents(STDIN),true)["forca"];')"
check "Pix para o CPF, só dígitos, R\$ 25"            "CPF|52998224725|25" "$(echo "$PED" | php -r '$c=json_decode(json_decode(stream_get_contents(STDIN),true)["corpo"],true)["transactions"][0]; echo $c["pix"]["type"],"|",$c["pix"]["chave"],"|",$c["amount"]["value"];')"
check "avisos voltam com ?polaris_payout=1"           "1" "$(echo "$PED" | grep -c 'polaris_payout=1')"
check "referência do provedor guardada"               "POP1/TOP1" "$(saque "$W1" psp_ref)"
check "notificação com o Pix ainda em andamento: nada" "200" "$(wh_saque "$REF")"
check "...saque continua em processamento"            "processing" "$(saque "$W1" status)"
estado "\$e['tx']['TOP1']=['success','accredited'];"
wh_saque "$REF" >/dev/null
check "creditado no destino: saque pago"              "paid" "$(saque "$W1" status)"
wh_saque "$REF" >/dev/null
check "notificação repetida não mexe de novo"         "5500" "$(saldo "$ANA")"

echo "=== Notificação forjada não decide nada ==="
S2="$(p TOKEN_COMUM "{\"acao\":\"pix_saque\",\"valor\":\"10\",\"chave\":\"ana@exemplo.test\",\"tipo_chave\":\"email\",\"idempotency_key\":\"k2-$R\"}")"
W2="$(echo "$S2" | campo tx_id | sed 's/WD-//')"
REF2="$(grep '"p":"\\/v1\\/payouts"' "$MPD/pedidos.jsonl" | tail -1 | php -r '$l=json_decode(stream_get_contents(STDIN),true); echo json_decode($l["corpo"],true)["external_reference"];')"
wh_saque "$REF2" >/dev/null   # corpo diz "accredited", mas o Mercado Pago (consulta) diz que está em andamento
check "corpo dizendo 'pago' não dá baixa"             "processing" "$(saque "$W2" status)"
estado "\$e['tx']['TOP2']=['error','invalid_chave_pix'];"
wh_saque "$REF2" >/dev/null
check "Mercado Pago diz erro: saque estornado"        "failed" "$(saque "$W2" status)"
check "...e o valor volta para a Ana (55)"            "5500" "$(saldo "$ANA")"

echo "=== Recusa na hora estorna; timeout não estorna; reenvio não cria outro Pix ==="
estado "\$e['payout_modo']='recusa';"
S3="$(p TOKEN_COMUM "{\"acao\":\"pix_saque\",\"valor\":\"5\",\"chave\":\"ana@exemplo.test\",\"tipo_chave\":\"email\",\"idempotency_key\":\"k3-$R\"}")"
check "recusado na hora (400): saque não concluído"   "failed" "$(echo "$S3" | campo status)"
check "...valor de volta (55)"                        "5500" "$(saldo "$ANA")"
estado "\$e['payout_modo']='erro500';"
S4="$(p TOKEN_COMUM "{\"acao\":\"pix_saque\",\"valor\":\"20\",\"chave\":\"+55 11 98765-4321\",\"tipo_chave\":\"telefone\",\"idempotency_key\":\"k4-$R\"}")"
W4="$(echo "$S4" | campo tx_id | sed 's/WD-//')"
check "erro 500: fica em processamento"               "processing" "$(echo "$S4" | campo status)"
check "...sem referência e sem estorno (55 → 35)"     "|3500" "$(saque "$W4" "COALESCE(psp_ref,'')")|$(saldo "$ANA")"
check "conciliação só para admin"                      "403" "$(curl -s -o /dev/null -w '%{http_code}' -X POST "$BASE/api/polaris.php" -H 'X-Forwarded-Proto: https' -H 'X-Polaris-Token: TOKEN_COMUM' -H 'Content-Type: application/json' -d '{"acao":"pix_saque_conciliar"}')"
p TOKEN_MASTER '{"acao":"pix_saque_conciliar"}' >/dev/null   # Mercado Pago ainda fora: nada muda
check "conciliação com o provedor fora: nada estorna" "processing|3500" "$(saque "$W4" status)|$(saldo "$ANA")"
estado "\$e['payout_modo']='aceita';"
C="$(p TOKEN_MASTER '{"acao":"pix_saque_conciliar"}')"
check "conciliação reenvia e guarda a referência"     "1" "$(saque "$W4" psp_ref | grep -c '^POP[0-9]*/TOP[0-9]*$')"
IDEM4="$(grep '"p":"\\/v1\\/payouts"' "$MPD/pedidos.jsonl" | tail -1 | php -r 'echo json_decode(stream_get_contents(STDIN),true)["idem"];')"
check "os 3 envios (falha, falha, aceito) usam a mesma chave" "3" "$(grep -c "\"idem\":\"$IDEM4\"" "$MPD/pedidos.jsonl")"
check "telefone vai como PHONE com +55"               "PHONE|+5511987654321" "$(grep '"p":"\\/v1\\/payouts"' "$MPD/pedidos.jsonl" | tail -1 | php -r '$c=json_decode(json_decode(stream_get_contents(STDIN),true)["corpo"],true)["transactions"][0]["pix"]; echo $c["type"],"|",$c["chave"];')"
TID4="$(saque "$W4" psp_ref | cut -d/ -f2)"
estado "\$e['tx']['$TID4']=['rejected','by_bank'];"
p TOKEN_MASTER '{"acao":"pix_saque_conciliar"}' >/dev/null
check "rejeitado pelo banco: estornado (35 → 55)"     "failed|5500" "$(saque "$W4" status)|$(saldo "$ANA")"
check "nenhum lote duplicado no Mercado Pago"          "0" "$(php -r '$e=json_decode(file_get_contents($argv[1]),true); $refs=array_column($e["lotes"],"ref"); echo count($refs)-count(array_unique($refs));' "$MPD/estado.json")"

echo "=== Assinatura errada é recusada pelo Mercado Pago e não estorna às cegas ==="
estado "\$e['pub']='$(php -r 'echo base64_encode(sodium_crypto_sign_publickey(sodium_crypto_sign_keypair()));')';"
S5="$(p TOKEN_COMUM "{\"acao\":\"pix_saque\",\"valor\":\"5\",\"chave\":\"ana@exemplo.test\",\"tipo_chave\":\"email\",\"idempotency_key\":\"k5-$R\"}")"
check "assinatura inválida (400) estorna: nada saiu"   "failed|5500" "$(echo "$S5" | campo status)|$(saldo "$ANA")"

echo "=== Travas ==="
sed -i "s/define('POLARIS_BANK_PIX_ATIVO', true);/define('POLARIS_BANK_PIX_ATIVO', false);/" "$CFG"
check "depósito com a trava desligada: recusado"      "false" "$(p TOKEN_COMUM '{"acao":"pix_deposito","valor":"10"}' | campo ok)"
sed -i "s/define('POLARIS_BANK_DINHEIRO_REAL', true);/define('POLARIS_BANK_DINHEIRO_REAL', false);/" "$CFG"
check "saque com a trava desligada: recusado"         "bank_desligado" "$(p TOKEN_COMUM "{\"acao\":\"pix_saque\",\"valor\":\"5\",\"chave\":\"ana@exemplo.test\",\"tipo_chave\":\"email\",\"idempotency_key\":\"k6-$R\"}" | campo motivo)"
check "conta infantil não saca"                       "false" "$(p TOKEN_FILHO "{\"acao\":\"pix_saque\",\"valor\":\"5\",\"chave\":\"ana@exemplo.test\",\"tipo_chave\":\"email\"}" | campo ok)"

echo "=== Peças isoladas ==="
check "tabela de status do Mercado Pago" "paid paid failed failed failed failed review pending pending pending" "$(php -r 'require $argv[1]."/bank/PayoutGatewayInterface.php"; require $argv[1]."/bank/MercadoPagoPayoutGateway.php";
  $t=[["success","accredited"],["processed","approved"],["error","failed"],["rejected","high_risk"],["canceled",""],["refunded","refunded"],["approved","partially_refunded"],["success","in_progress"],["transaction_in_process","pending_bank"],["created",""]];
  echo implode(" ", array_map(fn($x)=>\Polaris\Bank\MercadoPagoPayoutGateway::interpretar($x[0],$x[1])["status"], $t));' "$RAIZ")"
check "dono da referência de depósito" "ana|||" "$(php -r 'require $argv[1]."/bank/DepositoPixMercadoPago.php"; $d="\Polaris\Bank\DepositoPixMercadoPago";
  echo $d::dono("pbank:ana:abc"),"|",$d::dono("ana:pro"),"|",$d::dono("pbank:a:b:c"),"|",$d::dono("pbank::x");' "$RAIZ")"
check "sem chave de assinatura em produção, não envia" "false" "$(php -r 'require $argv[1]."/bank/PayoutGatewayInterface.php"; require $argv[1]."/bank/MercadoPagoPayoutGateway.php";
  echo (new \Polaris\Bank\MercadoPagoPayoutGateway("tok"))->isConfigured() ? "true" : "false";' "$RAIZ")"

echo "=== O ledger fecha ==="
check "conciliação interna do ledger" "true" "$(php -r 'require $argv[1]."/bank/LedgerException.php"; require $argv[1]."/bank/LedgerService.php";
  $pdo=new PDO("mysql:host=".$argv[2].";port=".$argv[3].";dbname=".$argv[4], $argv[5], $argv[6]);
  echo (new \Polaris\Bank\LedgerService($pdo))->reconcile()["ok"] ? "true" : "false";' "$RAIZ" "$DBH" "$DBP" "$DBN" "$DBU" "$DBS")"

resumo "Polaris Bank × Mercado Pago: depósito e saque Pix"
