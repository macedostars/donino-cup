#!/usr/bin/env bash
# A virada de chave: JSON para Postgres, sem perder e sem dobrar dinheiro.
#
# O ERRO QUE ESTA SUÍTE EXISTE PARA IMPEDIR
# O saldo já passou por UMA conversão de real para dólar (divisão por 5,10),
# feita por migrar-saldo-para-usd.php, que deixa o carimbo
# __migrado_para_usd no arquivo. Uma segunda conversão — natural de escrever
# "por garantia" numa migração — transformaria US$ 10,00 em US$ 1,96. Cinco
# sextos do dinheiro de cada cliente.
#
# Por isso a regra aqui é ao contrário do instinto: sem o carimbo, a migração
# PARA. Ela não converte nunca, em nenhuma circunstância.
#
# A segunda coisa que ela cobra é o congelamento. "Bloquear os JSON depois da
# migração" ao pé da letra desligaria o produto — o polaris.php lê 38
# arquivos para tudo. O que congela é só a ESCRITA, e só nos três de dinheiro.
#
# Uso: bash tests/migracao_postgres_test.sh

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
SEC="$AREA/secrets"; mkdir -p "$SEC"

cat > "$SEC/config.php" <<'PHP'
<?php
define('POLARIS_API_URL', 'http://127.0.0.1:1');  // recusa ligacao na hora
define('POLARIS_API_KEY', 'chave-de-teste');
PHP

echo "=== O portão: sem carimbo, não migra ==="

echo '{"ana": 51.00, "bruno": 10.20}' > "$SEC/saldos-extra.json"
SAIDA="$(php "$RAIZ/ferramentas/migrar-para-postgres.php" "$SEC" 2>&1)"; COD=$?
check "para com código 3 quando falta o carimbo" "3" "$COD"
check "e diz que os saldos estão em real" "sim" \
  "$(grep -q 'ainda estao em REAL' <<<"$SAIDA" && echo sim || echo nao)"
check "e manda rodar o script certo antes" "sim" \
  "$(grep -q 'migrar-saldo-para-usd.php' <<<"$SAIDA" && echo sim || echo nao)"

echo
echo "=== Com carimbo: nenhum saldo é dividido de novo ==="

cat > "$SEC/saldos-extra.json" <<'JSON'
{"__migrado_para_usd": "2026-09-16T04:00:00+00:00", "ana": 10.00, "bruno": 2.0}
JSON
echo '{"ana": 350}' > "$SEC/pontos-usuarios.json"
SAIDA="$(php "$RAIZ/ferramentas/migrar-para-postgres.php" "$SEC" 2>&1)"
check "soma sai igual ao arquivo, sem conversão" "sim" \
  "$(grep -q 'Soma:     US\$ 12.0000' <<<"$SAIDA" && echo sim || echo nao)"
check "duas pessoas no lote" "sim" \
  "$(grep -q 'Pessoas:  2' <<<"$SAIDA" && echo sim || echo nao)"
check "sem --aplicar, o modo é ensaio" "sim" \
  "$(grep -q 'ENSAIO' <<<"$SAIDA" && echo sim || echo nao)"

echo
echo "=== Pontos não viram dólar ==="
# 350 pontos da ana não podem aparecer somados aos US$ 10,00 dela.
check "a soma ignora os pontos" "sim" \
  "$(grep -q 'US\$ 12.0000' <<<"$SAIDA" && echo sim || echo nao)"

echo
echo "=== Arquivo corrompido: para antes de mandar qualquer coisa ==="
echo '{"ana": 10.00, ' > "$SEC/saldos-extra.json"
php "$RAIZ/ferramentas/migrar-para-postgres.php" "$SEC" >/dev/null 2>&1
check "JSON quebrado sai com código 2" "2" "$?"

echo '{"__migrado_para_usd":"x","ana":"dez reais"}' > "$SEC/saldos-extra.json"
php "$RAIZ/ferramentas/migrar-para-postgres.php" "$SEC" >/dev/null 2>&1
check "saldo que não é número sai com código 2" "2" "$?"

echo
echo "=== O congelamento: só escrita, só os três de dinheiro ==="

php "$RAIZ/tests/extrair_funcoes.php" "$AREA/funcoes.php" \
    polaris_json_transacao polaris_estado_congelado \
    polaris_extrato_lancar polaris_extrato_caminho polaris_extrato_nova_id \
    polaris_extrato_ultimo_selo polaris_extrato_corpo || exit 1

cat > "$AREA/gelo.php" <<'PHP'
<?php
define('POLARIS_SECRETS_DIR', __DIR__ . '/secrets');
define('EXTRATO_FILE', __DIR__ . '/secrets/extrato.jsonl');
function polaris_estado_log($m) { file_put_contents(__DIR__ . '/log.txt', $m . "\n", FILE_APPEND); }
function polaris_log_error($m) {}
require __DIR__ . '/funcoes.php';
$alvo = POLARIS_SECRETS_DIR . '/' . $argv[1];
file_put_contents($alvo, '{"ana":1}');
polaris_json_transacao($alvo, function ($d) { $d['ana'] = 999; return [$d, true]; });
$depois = json_decode(file_get_contents($alvo), true);
echo ($depois['ana'] === 999 ? 'gravou' : 'recusou') . "\n";
PHP

rm -f "$SEC/CONGELADO-POS-MIGRACAO"
check "sem sentinela, saldo grava normal" "gravou" "$(php "$AREA/gelo.php" saldos-extra.json)"

echo "congelado" > "$SEC/CONGELADO-POS-MIGRACAO"
check "com sentinela, saldo é recusado"      "recusou" "$(php "$AREA/gelo.php" saldos-extra.json)"
check "planos também"                        "recusou" "$(php "$AREA/gelo.php" planos-usuarios.json)"
check "pontos também"                        "recusou" "$(php "$AREA/gelo.php" pontos-usuarios.json)"
# A parte que impede o congelamento de derrubar o produto:
check "conversas continuam gravando"         "gravou"  "$(php "$AREA/gelo.php" conversas.json)"
check "sessões continuam gravando"           "gravou"  "$(php "$AREA/gelo.php" sessoes.json)"
check "a recusa fica registrada no log"      "sim" \
  "$(grep -q 'ESCRITA RECUSADA' "$AREA/log.txt" && echo sim || echo nao)"

rm -f "$SEC/CONGELADO-POS-MIGRACAO"
check "apagar a sentinela descongela"        "gravou" "$(php "$AREA/gelo.php" saldos-extra.json)"

echo
if [ "$FALHAS" -gt 0 ]; then
  echo "FALHOU - Migração JSON para Postgres (Total: $CHECKS checks, $FALHAS failed.)"; exit 1
fi
echo "PASS - Migração JSON para Postgres (Total: $CHECKS checks, 0 failed.)"
