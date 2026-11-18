#!/usr/bin/env bash
# Polaris Mart: pagar com saldo Polaris Bank sem acionar a MercadoPago.
#
# AS DUAS CORRIDAS QUE ESTA SUÍTE PROVA
#
# 1) A ÚLTIMA UNIDADE. Estoque 1, dez pessoas comprando ao mesmo tempo. Só
#    uma pode levar, e as outras nove não podem ter perdido um centavo. O
#    erro clássico aqui é ler o estoque, achar que tem, e só então baixar —
#    dez processos leem "1" ao mesmo tempo e dez compram.
#
# 2) A ORDEM DAS TRAVAS. Estoque e saldo são arquivos diferentes, então são
#    duas travas em sequência. Este teste prova a ordem escolhida: estoque
#    primeiro. Quando o saldo não cobre, a unidade tem que voltar para a
#    prateleira — senão cada tentativa frustrada some com uma unidade do
#    catálogo, e um cliente sem saldo consegue esvaziar a loja de graça.
#
# Uso: bash tests/mart_saldo_test.sh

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
AREA="$(mktemp -d)"; trap 'rm -rf "$AREA"' EXIT

php "$RAIZ/tests/extrair_funcoes.php" "$AREA/funcoes.php" \
    polaris_json_transacao polaris_json_ler polaris_estado_congelado \
    polaris_usar_saldo_extra polaris_adicionar_saldo_extra \
    polaris_saldo_extra_de polaris_ler_saldos_extra \
    polaris_extrato_lancar polaris_extrato_caminho polaris_extrato_nova_id \
    polaris_extrato_ultimo_selo polaris_extrato_corpo polaris_extrato_ler \
    polaris_extrato_conferir \
    polaris_mart_catalogo polaris_mart_reservar_estoque \
    polaris_mart_devolver_estoque polaris_mart_comprar_com_saldo || exit 1

cat > "$AREA/base.php" <<'PHP'
<?php
define('SALDOS_EXTRA_FILE', __DIR__ . '/saldos.json');
define('EXTRATO_FILE',      __DIR__ . '/extrato.jsonl');
define('PRODUTOS_FILE',     __DIR__ . '/produtos.json');
define('PEDIDOS_FILE',      __DIR__ . '/pedidos.json');
define('COTACAO_USD_BRL',   5.10);
define('POLARIS_MART_DINHEIRO_REAL', true); // o caminho de compra é testado ligado
function polaris_log_error($m) {}
function polaris_estado_log($m) {}
require __DIR__ . '/funcoes.php';
PHP

semear() {
  cat > "$AREA/produtos.json" <<JSON
{"camiseta": {"nome": "Camiseta Polaris", "preco_dolar": $1, "estoque": $2, "ativo": true}}
JSON
  rm -f "$AREA/saldos.json" "$AREA/extrato.jsonl" "$AREA/pedidos.json"
}

echo "=== A compra simples ==="

semear 12.00 5
cat > "$AREA/t1.php" <<'PHP'
<?php
require __DIR__ . '/base.php';
polaris_adicionar_saldo_extra('ana', 50.00, 'Recarga', 'mp-1', 'teste');
$r = polaris_mart_comprar_com_saldo('ana', 'camiseta', 2);
echo "ok=" . ($r['ok'] ? 'sim' : 'nao') . "\n";
echo "total=" . $r['total_usd'] . "\n";
echo "saldo=" . $r['saldo_usd'] . "\n";
echo "estoque=" . $r['estoque_restante'] . "\n";
$saidas = polaris_extrato_ler(['usuario_id' => 'ana', 'tipo' => 'SAIDA']);
echo "linhas_saida=" . count($saidas) . "\n";
echo "ref_bate=" . ($saidas[0]['external_reference'] === $r['pedido_id'] ? 'sim' : 'nao') . "\n";
echo "desc=" . $saidas[0]['descricao'] . "\n";
$c = polaris_extrato_conferir('ana');
echo "fecha=" . ($c['saldo_ok'] ? 'sim' : 'nao') . "\n";
PHP
S1="$(php "$AREA/t1.php")"
check "a compra passa"                     "ok=sim"                 "$(grep '^ok=' <<<"$S1")"
check "2 x US\$ 12 = US\$ 24"              "total=24"               "$(grep '^total=' <<<"$S1")"
check "sobram US\$ 26 na carteira"         "saldo=26"               "$(grep '^saldo=' <<<"$S1")"
check "estoque caiu de 5 para 3"           "estoque=3"              "$(grep '^estoque=' <<<"$S1")"
check "uma linha SAIDA no extrato"         "linhas_saida=1"         "$(grep '^linhas_saida=' <<<"$S1")"
check "a linha aponta o número do pedido"  "ref_bate=sim"           "$(grep '^ref_bate=' <<<"$S1")"
check "e diz o que foi comprado"           "desc=Compra Polaris Mart: Camiseta Polaris x2" "$(grep '^desc=' <<<"$S1")"
check "extrato fecha com a carteira"       "fecha=sim"              "$(grep '^fecha=' <<<"$S1")"

echo
echo "=== Sem saldo: a unidade volta para a prateleira ==="

semear 12.00 3
cat > "$AREA/t2.php" <<'PHP'
<?php
require __DIR__ . '/base.php';
polaris_adicionar_saldo_extra('pobre', 1.00, 'Recarga', null, 'teste');
for ($i = 0; $i < 5; $i++) { $r = polaris_mart_comprar_com_saldo('pobre', 'camiseta', 1); }
echo "ok=" . ($r['ok'] ? 'sim' : 'nao') . "\n";
echo "faltam=" . $r['faltam_usd'] . "\n";
$cat = polaris_mart_catalogo();
echo "estoque=" . $cat['camiseta']['estoque'] . "\n";
echo "saldo=" . polaris_saldo_extra_de('pobre') . "\n";
$rec = polaris_extrato_ler(['usuario_id' => 'pobre', 'status' => 'RECUSADO']);
echo "recusadas=" . count($rec) . "\n";
PHP
S2="$(php "$AREA/t2.php")"
check "a compra não passa"                       "ok=nao"        "$(grep '^ok=' <<<"$S2")"
check "diz quanto falta"                         "faltam=11"     "$(grep '^faltam=' <<<"$S2")"
check "5 tentativas frustradas, estoque INTACTO" "estoque=3"     "$(grep '^estoque=' <<<"$S2")"
check "e o dinheiro dela não foi tocado"         "saldo=1"       "$(grep '^saldo=' <<<"$S2")"
check "as 5 recusas viraram 5 linhas"            "recusadas=5"   "$(grep '^recusadas=' <<<"$S2")"

echo
echo "=== A última unidade: 10 processos, 1 camiseta ==="

semear 5.00 1
php -r "require '$AREA/base.php'; for (\$i=0;\$i<10;\$i++) polaris_adicionar_saldo_extra('p'.\$i, 100.00, 'Recarga', null, 'teste');"
cat > "$AREA/corrida.php" <<'PHP'
<?php
require __DIR__ . '/base.php';
usleep(random_int(0, 4000));
$r = polaris_mart_comprar_com_saldo('p' . $argv[1], 'camiseta', 1);
echo $r['ok'] ? "LEVOU\n" : "nao\n";
PHP
for i in $(seq 0 9); do php "$AREA/corrida.php" "$i" & done > "$AREA/corrida.txt"
wait
LEVARAM=$(grep -c LEVOU "$AREA/corrida.txt" || true)
check "exatamente um comprador levou"  "1" "$LEVARAM"

cat > "$AREA/t3.php" <<'PHP'
<?php
require __DIR__ . '/base.php';
$cat = polaris_mart_catalogo();
echo "estoque=" . $cat['camiseta']['estoque'] . "\n";
$saldos = polaris_ler_saldos_extra();
$gastaram = 0; $soma = 0;
for ($i = 0; $i < 10; $i++) { $s = $saldos['p' . $i]; $soma += $s; if ($s < 100) $gastaram++; }
echo "gastaram=" . $gastaram . "\n";
echo "soma=" . $soma . "\n";
$aprov = polaris_extrato_ler(['tipo' => 'SAIDA', 'status' => 'APROVADO', 'limite' => 100]);
echo "saidas_aprovadas=" . count($aprov) . "\n";
$c = polaris_extrato_conferir();
echo "selo=" . ($c['selo_ok'] ? 'sim' : 'nao') . "\n";
PHP
S3="$(php "$AREA/t3.php")"
check "o estoque zerou, não ficou negativo"  "estoque=0"           "$(grep '^estoque=' <<<"$S3")"
check "só uma pessoa foi debitada"           "gastaram=1"          "$(grep '^gastaram=' <<<"$S3")"
check "o total das carteiras caiu só US\$ 5" "soma=995"            "$(grep '^soma=' <<<"$S3")"
check "uma única SAIDA aprovada no livro"    "saidas_aprovadas=1"  "$(grep '^saidas_aprovadas=' <<<"$S3")"
check "o encadeamento do extrato aguentou"   "selo=sim"            "$(grep '^selo=' <<<"$S3")"

echo
echo "=== Produto inativo ou inexistente não vende ==="

semear 5.00 10
cat > "$AREA/t4.php" <<'PHP'
<?php
require __DIR__ . '/base.php';
polaris_adicionar_saldo_extra('ana', 50.00, 'Recarga', null, 'teste');
$r1 = polaris_mart_comprar_com_saldo('ana', 'nao-existe', 1);
echo "fantasma=" . $r1['erro'] . "\n";
$cat = json_decode(file_get_contents(PRODUTOS_FILE), true);
$cat['camiseta']['ativo'] = false;
file_put_contents(PRODUTOS_FILE, json_encode($cat));
$r2 = polaris_mart_comprar_com_saldo('ana', 'camiseta', 1);
echo "inativo=" . $r2['erro'] . "\n";
echo "saldo=" . polaris_saldo_extra_de('ana') . "\n";
PHP
S4="$(php "$AREA/t4.php")"
check "produto inexistente é recusado"   "fantasma=Produto não existe."      "$(grep '^fantasma=' <<<"$S4")"
check "produto inativo é recusado"       "inativo=Produto fora de catálogo." "$(grep '^inativo=' <<<"$S4")"
check "e nenhum dos dois cobrou nada"    "saldo=50"                          "$(grep '^saldo=' <<<"$S4")"

echo
echo "=== Trava do dinheiro real: desligada por padrão ==="
# Este PHP NÃO define POLARIS_MART_DINHEIRO_REAL: é o padrão de produção.
cat > "$AREA/t5.php" <<'PHP'
<?php
define('SALDOS_EXTRA_FILE', __DIR__ . '/saldos.json');
define('EXTRATO_FILE',      __DIR__ . '/extrato.jsonl');
define('PRODUTOS_FILE',     __DIR__ . '/produtos.json');
define('PEDIDOS_FILE',      __DIR__ . '/pedidos.json');
define('COTACAO_USD_BRL',   5.10);
function polaris_log_error($m) {}
function polaris_estado_log($m) {}
require __DIR__ . '/funcoes.php';
polaris_adicionar_saldo_extra('ana', 50.00, 'Recarga', null, 'teste');
$antes = polaris_saldo_extra_de('ana');
$r = polaris_mart_comprar_com_saldo('ana', 'camiseta', 1);
echo "motivo=" . ($r['motivo'] ?? 'nenhum') . "\n";
echo "delta=" . round(polaris_saldo_extra_de('ana') - $antes, 2) . "\n";
PHP
semear 5.00 10
S5="$(php "$AREA/t5.php" 2>&1)"
check "sem a constante, a compra é recusada (motivo mart_desligado)" "motivo=mart_desligado" "$(grep '^motivo=' <<<"$S5")"
check "sem a constante, nenhum centavo sai do saldo"                 "delta=0"               "$(grep '^delta=' <<<"$S5")"
check "o padrão do polaris.php é desligado (false)"                  "1" "$(grep -c "define('POLARIS_MART_DINHEIRO_REAL', false)" "$RAIZ/polaris.php")"
# 18/11/2026: o Growth tem dois caminhos de dinheiro do pedido — a confirmação manual do admin e o pagamento com o
# saldo do Bank (cg_acao_pedido_pagar_saldo, via cg_pagar_saldo_ligado). Os dois atrás da mesma trava.
check "a mesma trava existe na confirmação de pagamento do Growth"   "1" "$(sed -n '/^function cg_acao_pedido_confirmar_pagamento/,/^}/p' "$RAIZ/growth/comercio.php" | grep -c "mart_desligado")"
check "e no pagamento do pedido com o saldo do Bank"                 "1" "$(sed -n '/^function cg_pagar_saldo_ligado/,/^}/p' "$RAIZ/growth/comercio.php" | grep -c "POLARIS_MART_DINHEIRO_REAL === true")"
check "o pagamento com saldo recusa quando a trava está desligada"  "1" "$(sed -n '/^function cg_acao_pedido_pagar_saldo/,/^}/p' "$RAIZ/growth/comercio.php" | grep -c "if (!cg_pagar_saldo_ligado()) throw new CgErro(.*'mart_desligado'")"
check "o padrão do Bank é desligado (polaris.php)"                   "1" "$(grep -c "define('POLARIS_BANK_DINHEIRO_REAL', false)" "$RAIZ/polaris.php")"
check "a compra do Mart pelo Bank tem a mesma trava"                 "1" "$(grep -c "POLARIS_MART_DINHEIRO_REAL === true" "$RAIZ/bank/BankController.php")"
check "transferência e saque do Bank têm a trava própria (2 pontos)" "2" "$(grep -c "POLARIS_BANK_DINHEIRO_REAL === true" "$RAIZ/bank/BankController.php")"

echo
if [ "$FALHAS" -gt 0 ]; then
  echo "FALHOU - Polaris Mart com saldo (Total: $CHECKS checks, $FALHAS failed.)"; exit 1
fi
echo "PASS - Polaris Mart com saldo (Total: $CHECKS checks, 0 failed.)"
