#!/usr/bin/env bash
# O extrato do Polaris Bank: toda mudança de saldo deixa linha, e a linha
# não pode ser alterada em silêncio.
#
# POR QUE ESTA SUÍTE EXISTE
# Antes dela, "para onde foi o dinheiro" só tinha duas respostas possíveis:
# o saldo de agora (que não conta história) e o log de auditoria (que é
# texto solto, sem valor nem saldo). Um cliente perguntando "por que meu
# saldo caiu US$ 0,40 ontem" não tinha resposta.
#
# O QUE ELA COBRA DE VERDADE
# Não basta a linha aparecer. Três coisas mais difíceis:
#   1) a linha nasce DENTRO da trava do saldo — então nunca existe um
#      instante, visível de fora, com saldo novo e extrato velho;
#   2) recusa também vira linha (RECUSADO), senão a pergunta "por que não
#      passou" fica sem resposta;
#   3) editar uma linha antiga quebra o selo dela E o de todas as seguintes.
#      Não impede a edição — o dono do servidor sempre pode abrir o arquivo.
#      Torna a edição visível, que é o máximo que um arquivo permite.
#
# Uso: bash tests/extrato_bank_test.sh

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
    polaris_extrato_conferir || exit 1

cat > "$AREA/base.php" <<'PHP'
<?php
define('SALDOS_EXTRA_FILE', __DIR__ . '/saldos.json');
define('EXTRATO_FILE',      __DIR__ . '/extrato.jsonl');
function polaris_log_error($m) {}
function polaris_estado_log($m) {}
require __DIR__ . '/funcoes.php';
PHP

echo "=== A linha nasce junto com o movimento ==="

cat > "$AREA/t1.php" <<'PHP'
<?php
require __DIR__ . '/base.php';
polaris_adicionar_saldo_extra('ana', 10.00, 'Recarga Pix via MP', 'mp-9911', 'teste');
polaris_usar_saldo_extra('ana', 2.50, 'Compra Polaris Mart', 'prod-1', 'teste');
$linhas = polaris_extrato_ler(['usuario_id' => 'ana']);
// polaris_extrato_ler devolve do mais novo pro mais velho
echo "n=" . count($linhas) . "\n";
echo "tipo_novo=" . $linhas[0]['tipo'] . "\n";
echo "tipo_velho=" . $linhas[1]['tipo'] . "\n";
echo "ref=" . $linhas[1]['external_reference'] . "\n";
echo "desc=" . $linhas[0]['descricao'] . "\n";
echo "antes=" . $linhas[0]['saldo_antes'] . " depois=" . $linhas[0]['saldo_depois'] . "\n";
echo "carteira=" . polaris_saldo_extra_de('ana') . "\n";
PHP
S1="$(php "$AREA/t1.php")"
check "crédito e débito deixam 2 linhas"        "n=2"                       "$(grep '^n=' <<<"$S1")"
check "o movimento mais novo é SAIDA"           "tipo_novo=SAIDA"           "$(grep '^tipo_novo=' <<<"$S1")"
check "o mais velho é ENTRADA"                  "tipo_velho=ENTRADA"        "$(grep '^tipo_velho=' <<<"$S1")"
check "o ID do pagamento fica na linha"         "ref=mp-9911"               "$(grep '^ref=' <<<"$S1")"
check "a descrição é a que o chamador passou"   "desc=Compra Polaris Mart"  "$(grep '^desc=' <<<"$S1")"
check "saldo antes e depois do débito"          "antes=10 depois=7.5"       "$(grep '^antes=' <<<"$S1")"
check "a carteira concorda com o extrato"       "carteira=7.5"              "$(grep '^carteira=' <<<"$S1")"

echo
echo "=== Recusa também vira linha ==="

cat > "$AREA/t2.php" <<'PHP'
<?php
require __DIR__ . '/base.php';
$ok = polaris_usar_saldo_extra('ana', 999.00, 'Compra cara demais', null, 'teste');
echo "aceitou=" . ($ok ? 'sim' : 'nao') . "\n";
echo "carteira=" . polaris_saldo_extra_de('ana') . "\n";
$r = polaris_extrato_ler(['usuario_id' => 'ana', 'status' => 'RECUSADO']);
echo "recusadas=" . count($r) . "\n";
echo "afeta=" . ($r[0]['afeta_saldo'] ? 'sim' : 'nao') . "\n";
PHP
S2="$(php "$AREA/t2.php")"
check "saldo insuficiente não passa"            "aceitou=nao"    "$(grep '^aceitou=' <<<"$S2")"
check "e não encosta na carteira"               "carteira=7.5"   "$(grep '^carteira=' <<<"$S2")"
check "mas deixa uma linha RECUSADO"            "recusadas=1"    "$(grep '^recusadas=' <<<"$S2")"
check "linha recusada não conta no saldo"       "afeta=nao"      "$(grep '^afeta=' <<<"$S2")"

echo
echo "=== O selo: adulterar é possível, esconder não ==="

cat > "$AREA/t3.php" <<'PHP'
<?php
require __DIR__ . '/base.php';
$c = polaris_extrato_conferir('ana');
echo "selo_ok=" . ($c['selo_ok'] ? 'sim' : 'nao') . "\n";
echo "saldo_ok=" . ($c['saldo_ok'] ? 'sim' : 'nao') . "\n";
echo "linhas=" . $c['linhas'] . "\n";
PHP
S3="$(php "$AREA/t3.php")"
check "encadeamento íntegro antes de mexer"     "selo_ok=sim"   "$(grep '^selo_ok=' <<<"$S3")"
check "extrato fecha com a carteira"            "saldo_ok=sim"  "$(grep '^saldo_ok=' <<<"$S3")"
check "três linhas no livro"                    "linhas=3"      "$(grep '^linhas=' <<<"$S3")"

# Agora a fraude: trocar o valor da PRIMEIRA linha de 10 para 1000, como
# faria quem quer aparecer com crédito que não comprou.
python3 - "$AREA/extrato.jsonl" <<'PY'
import sys, json
c = sys.argv[1]
ls = [json.loads(l) for l in open(c, encoding='utf-8') if l.strip()]
ls[0]['valor'] = 1000.0
open(c, 'w', encoding='utf-8').write('\n'.join(json.dumps(l, ensure_ascii=False) for l in ls) + '\n')
PY
S4="$(php "$AREA/t3.php")"
check "a adulteração é detectada"               "selo_ok=nao"   "$(grep '^selo_ok=' <<<"$S4")"

cat > "$AREA/t5.php" <<'PHP'
<?php
require __DIR__ . '/base.php';
$c = polaris_extrato_conferir('ana');
echo "quebra=" . $c['quebra_na_linha'] . "\n";
PHP
check "e aponta a linha exata"                  "quebra=1"      "$(php "$AREA/t5.php")"

echo
echo "=== Concorrência: 20 créditos ao mesmo tempo, 20 linhas ==="

rm -f "$AREA/saldos.json" "$AREA/extrato.jsonl"
cat > "$AREA/creditar.php" <<'PHP'
<?php
require __DIR__ . '/base.php';
usleep(random_int(0, 3000));
polaris_adicionar_saldo_extra('bruno', 1.00, 'Recarga simultânea', 'mp-' . getmypid(), 'teste');
PHP
for i in $(seq 1 20); do php "$AREA/creditar.php" & done; wait

cat > "$AREA/t6.php" <<'PHP'
<?php
require __DIR__ . '/base.php';
$c = polaris_extrato_conferir('bruno');
echo "linhas=" . $c['linhas'] . "\n";
echo "selo_ok=" . ($c['selo_ok'] ? 'sim' : 'nao') . "\n";
echo "carteira=" . polaris_saldo_extra_de('bruno') . "\n";
echo "saldo_ok=" . ($c['saldo_ok'] ? 'sim' : 'nao') . "\n";
PHP
S6="$(php "$AREA/t6.php")"
check "20 processos deixaram 20 linhas"             "linhas=20"      "$(grep '^linhas=' <<<"$S6")"
check "o encadeamento aguentou a corrida"           "selo_ok=sim"    "$(grep '^selo_ok=' <<<"$S6")"
check "e a carteira somou os 20 dólares"            "carteira=20"    "$(grep '^carteira=' <<<"$S6")"
check "extrato e carteira fecham depois da corrida" "saldo_ok=sim"   "$(grep '^saldo_ok=' <<<"$S6")"

echo
echo "=== Só cresce: linha gravada não muda de byte ==="

ANTES="$(md5sum < "$AREA/extrato.jsonl")"
BYTES_ANTES=$(wc -c < "$AREA/extrato.jsonl")
php -r "require '$AREA/base.php'; polaris_adicionar_saldo_extra('bruno', 5.00, 'mais uma', null, 'teste');"
DEPOIS_PREFIXO="$(head -c "$BYTES_ANTES" "$AREA/extrato.jsonl" | md5sum)"
check "o começo do arquivo é byte a byte o mesmo" "$ANTES" "$DEPOIS_PREFIXO"

echo
echo "=== Valor negativo não vira crédito disfarçado ==="

cat > "$AREA/t7.php" <<'PHP'
<?php
require __DIR__ . '/base.php';
$l = polaris_extrato_lancar(['usuario_id' => 'ana', 'tipo' => 'SAIDA', 'valor' => -7.00,
                             'descricao' => 'tentativa', 'origem' => 'teste']);
echo "valor=" . $l['valor'] . "\n";
$mau = polaris_extrato_lancar(['usuario_id' => 'ana', 'tipo' => 'TRANSFERENCIA', 'valor' => 1, 'origem' => 'teste']);
echo "tipo_invalido=" . ($mau === null ? 'recusado' : 'aceito') . "\n";
PHP
S7="$(php "$AREA/t7.php")"
check "valor guardado sempre positivo"          "valor=7"                  "$(grep '^valor=' <<<"$S7")"
check "tipo fora da lista é recusado"           "tipo_invalido=recusado"   "$(grep '^tipo_invalido=' <<<"$S7")"

echo
if [ "$FALHAS" -gt 0 ]; then
  echo "FALHOU - Extrato do Polaris Bank (Total: $CHECKS checks, $FALHAS failed.)"; exit 1
fi
echo "PASS - Extrato do Polaris Bank (Total: $CHECKS checks, 0 failed.)"
