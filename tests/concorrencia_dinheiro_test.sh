#!/usr/bin/env bash
# Trava de regressão do gasto duplo.
#
# POR QUE ESTE TESTE NÃO PASSA POR HTTP: o servidor embutido do PHP
# (php -S) atende uma requisição por vez. Sob doze conexões simultâneas
# ele serializa ou trava, então um teste de concorrência feito por ali
# mediria o servidor de desenvolvimento, não o código — e daria falso
# verde justamente no cenário que interessa. Em produção o Apache atende
# de verdade em paralelo, e é esse cenário que precisa de rede.
#
# Então a corrida é exercitada onde ela acontece de fato: vários PROCESSOS
# PHP reais disputando o mesmo arquivo de estado ao mesmo tempo, chamando
# as funções recortadas do polaris.php pelo tokenizador (ver
# tests/extrair_funcoes.php) — o código exercitado é o que está no arquivo
# de verdade, não uma cópia adaptada.
#
# O bug foi real: antes de polaris_json_transacao(), dez pedidos com 500
# pontos em conta (R$ 5,00, suficiente pra UM resgate) creditavam R$ 10,00.
#
# Uso: bash tests/concorrencia_dinheiro_test.sh

set -uo pipefail

FAILED=0
CHECKS=0
check() {
  local label="$1" esperado="$2" obtido="$3"
  CHECKS=$((CHECKS + 1))
  if [ "$esperado" != "$obtido" ]; then
    FAILED=$((FAILED + 1))
    echo "FALHA: ${label} (esperado='${esperado}' obtido='${obtido}')"
  else
    echo "  ok  - ${label}"
  fi
}

ROOT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
AREA="$(mktemp -d)"
trap 'rm -rf "$AREA"' EXIT

php "$ROOT_DIR/tests/extrair_funcoes.php" "$AREA/funcoes.php" \
    polaris_json_transacao polaris_pontos_debitar polaris_pontos_creditar \
    polaris_usar_saldo_extra polaris_adicionar_saldo_extra || exit 1

cat > "$AREA/base.php" <<'PHP'
<?php
define('PONTOS_USUARIOS_FILE', __DIR__ . '/pontos.json');
define('SALDOS_EXTRA_FILE',    __DIR__ . '/saldos.json');
define('EXTRATO_FILE',         __DIR__ . '/extrato.jsonl');
function polaris_log_error($m) {}   // silencioso no teste
function polaris_estado_log($m) {}  // idem, usado pelas portas em estado.php
require __DIR__ . '/funcoes.php';
PHP

cat > "$AREA/debitar.php" <<'PHP'
<?php
require __DIR__ . '/base.php';
usleep(random_int(0, 3000)); // espalha a largada, aumenta a chance de colisão
echo polaris_pontos_debitar('comum', 500) ? "ACEITO\n" : "recusado\n";
PHP

cat > "$AREA/gastar.php" <<'PHP'
<?php
require __DIR__ . '/base.php';
usleep(random_int(0, 3000));
echo polaris_usar_saldo_extra('comum', 5.0) ? "ACEITO\n" : "recusado\n";
PHP

cat > "$AREA/creditar.php" <<'PHP'
<?php
require __DIR__ . '/base.php';
usleep(random_int(0, 3000));
polaris_pontos_creditar('comum', 10);
PHP

ler() { php -r '$f=$argv[1]; $d=file_exists($f)?json_decode(file_get_contents($f),true):[];
                echo $d["comum"] ?? 0;' "$1"; }

echo "=== Débito de pontos: 500 em conta permitem UM resgate ==="
RUINS=0
for r in 1 2 3 4 5; do
  echo '{"comum":500}' > "$AREA/pontos.json"
  D="$(mktemp -d)"
  for i in $(seq 1 20); do ( php "$AREA/debitar.php" > "$D/$i" ) & done
  wait
  A="$(grep -lc ACEITO "$D"/* 2>/dev/null | wc -l | tr -d ' ')"
  P="$(ler "$AREA/pontos.json")"
  rm -rf "$D"
  echo "    rodada ${r}: 20 processos simultâneos -> ${A} aceito(s), sobraram ${P} pontos"
  { [ "$A" = "1" ] && [ "$P" = "0" ]; } || RUINS=$((RUINS + 1))
done
check "nenhuma rodada debitou duas vezes (5 rodadas x 20 processos)" "0" "$RUINS"

echo ""
echo "=== Gasto de saldo extra: R\$ 5,00 cobrem UMA cobrança de R\$ 5,00 ==="
RUINS=0
for r in 1 2 3; do
  echo '{"comum":5}' > "$AREA/saldos.json"
  D="$(mktemp -d)"
  for i in $(seq 1 15); do ( php "$AREA/gastar.php" > "$D/$i" ) & done
  wait
  A="$(grep -lc ACEITO "$D"/* 2>/dev/null | wc -l | tr -d ' ')"
  S="$(ler "$AREA/saldos.json")"
  rm -rf "$D"
  echo "    rodada ${r}: 15 processos simultâneos -> ${A} aceito(s), saldo final R\$ ${S}"
  { [ "$A" = "1" ] && [ "$S" = "0" ]; } || RUINS=$((RUINS + 1))
done
check "nenhuma rodada gastou o mesmo saldo duas vezes" "0" "$RUINS"

echo ""
echo "=== Crédito concorrente: nenhuma atualização pode se perder ==="
# O outro lado da moeda: sem trava no ciclo inteiro, dois créditos
# simultâneos leem o mesmo total e um sobrescreve o outro — o cliente
# perde pontos em silêncio.
echo '{"comum":0}' > "$AREA/pontos.json"
for i in $(seq 1 30); do ( php "$AREA/creditar.php" ) & done
wait
check "30 créditos de 10 pontos somam exatamente 300" "300" "$(ler "$AREA/pontos.json")"

echo ""
if [ "$FAILED" -eq 0 ]; then
  echo "PASS - Concorrência no caminho de dinheiro (Total: ${CHECKS} checks, 0 failed.)"
else
  echo "FALHOU - Concorrência no caminho de dinheiro (Total: ${CHECKS} checks, ${FAILED} failed.)"
fi
exit $((FAILED > 0))
