#!/usr/bin/env bash
# Trava de regressão do "Nunca entrou" em todas as contas.
#
# O DEFEITO (medido em 18/10/2026): cada chamada autenticada regravava o
# ultima-atividade.json para marcar a hora de quem chamou — ler, mudar,
# gravar, sem trava no ciclo. E a leitura não esperava a escrita: o
# file_put_contents(LOCK_EX) esvazia o arquivo antes de gravar, e quem lia
# nesse instante recebia []. Então gravava de volta só a si mesmo, e todo
# mundo que não estava usando o app sumia do arquivo. No painel do Master
# isso aparece como "Nunca entrou". Na bancada, com 8 acessos simultâneos,
# as 20 pessoas paradas sumiam: 20 de 20.
#
# O mesmo ciclo sem trava existia em mais 41 lugares (admins, planos,
# códigos de indicação, contatos...). A leitura que espera a escrita
# protege todos eles de uma vez; a presença, além disso, passou a gravar
# pela polaris_json_transacao(), que segura a trava no ciclo inteiro.
#
# Mesmo método do concorrencia_dinheiro_test.sh e pelo mesmo motivo (o
# php -S atende um pedido por vez e daria falso verde): processos PHP
# reais disputando o mesmo arquivo, com as funções recortadas do código
# de verdade pelo tests/extrair_funcoes.php, não cópias.
#
# Uso: bash tests/presenca_concorrencia_test.sh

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
    polaris_json_ler polaris_json_escrever polaris_json_transacao \
    polaris_estado_congelado polaris_marcar_atividade || exit 1

cat > "$AREA/base.php" <<'PHP'
<?php
define('ULTIMA_ATIVIDADE_FILE', __DIR__ . '/ultima-atividade.json');
function polaris_log_error($m) {}   // silencioso no teste
function polaris_estado_log($m) {}  // idem, usado pelas portas em estado.php
require __DIR__ . '/funcoes.php';
PHP

# Quem está usando o app: o que o polaris.php faz a cada chamada autenticada.
cat > "$AREA/acessar.php" <<'PHP'
<?php
require __DIR__ . '/base.php';
[$eu, $voltas] = [$argv[1], (int) $argv[2]];
for ($i = 0; $i < $voltas; $i++) polaris_marcar_atividade($eu);
PHP

# Os outros 41 lugares: ler, mudar e regravar sem transação.
cat > "$AREA/regravar.php" <<'PHP'
<?php
require __DIR__ . '/base.php';
[$eu, $voltas] = [$argv[1], (int) $argv[2]];
for ($i = 0; $i < $voltas; $i++) {
    $todas = polaris_json_ler(ULTIMA_ATIVIDADE_FILE);
    $todas[$eu] = time();
    polaris_json_escrever(ULTIMA_ATIVIDADE_FILE, $todas);
}
PHP

# O painel do Master lendo durante as gravações (ver_quem_esta_online).
cat > "$AREA/painel.php" <<'PHP'
<?php
require __DIR__ . '/base.php';
$voltas = (int) $argv[1];
$faltou = 0;
for ($i = 0; $i < $voltas; $i++) {
    $d = polaris_json_ler(ULTIMA_ATIVIDADE_FILE);
    $n = 0;
    for ($k = 1; $k <= 20; $k++) if (isset($d["parada$k"])) $n++;
    if ($n < 20) $faltou++;
    usleep(200);
}
echo $faltou;
PHP

semear() {
  php -r '$d = []; for ($i = 1; $i <= 20; $i++) $d["parada$i"] = time() - 7200;
          file_put_contents($argv[1], json_encode($d));' "$AREA/ultima-atividade.json"
}
contar() {  # $1 = prefixo, $2 = quantos existem
  php -r '$d = json_decode(file_get_contents($argv[1]), true) ?: []; $n = 0;
          for ($i = 1; $i <= (int) $argv[3]; $i++) if (isset($d[$argv[2] . $i])) $n++;
          echo $n;' "$AREA/ultima-atividade.json" "$1" "$2"
}

echo "=== Presença: 8 pessoas usando o app ao mesmo tempo, 20 paradas ==="
semear
php "$AREA/painel.php" 1500 > "$AREA/painel.txt" &
for i in 1 2 3 4 5 6 7 8; do php "$AREA/acessar.php" "ativa$i" 300 & done
wait
check "ninguém parado sumiu do arquivo" "20" "$(contar parada 20)"
check "as 8 que estavam usando ficaram gravadas" "8" "$(contar ativa 8)"
check "o painel nunca viu gente faltando" "0" "$(cat "$AREA/painel.txt")"

echo ""
echo "=== Os outros lugares que leem, mudam e regravam sem transação ==="
semear
for i in 1 2 3 4 5 6 7 8; do php "$AREA/regravar.php" "ativa$i" 300 & done
wait
check "ler-e-regravar não apaga mais quem não mexeu" "20" "$(contar parada 20)"

echo ""
echo "=== O polaris.php grava a presença pela transação ==="
check "a chamada autenticada usa polaris_marcar_atividade" "1" \
  "$(grep -c 'polaris_marcar_atividade(\$currentUserSlug);' "$ROOT_DIR/polaris.php")"
check "nenhuma gravação solta do ultima-atividade.json" "0" \
  "$(grep -c 'polaris_json_escrever(ULTIMA_ATIVIDADE_FILE' "$ROOT_DIR/polaris.php")"

echo ""
if [ "$FAILED" -eq 0 ]; then
  echo "PASS - Presença sob concorrência (Total: ${CHECKS} checks, ${FAILED} failed.)"
else
  echo "FALHOU - Presença sob concorrência (Total: ${CHECKS} checks, ${FAILED} failed.)"
fi
exit $((FAILED > 0))
