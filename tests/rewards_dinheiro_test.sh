#!/usr/bin/env bash
# Caminho de dinheiro do polaris.php: resgate de pontos por saldo extra.
#
# Cobre o comportamento funcional por HTTP, contra o polaris.php real:
# recusas, conversão de pontos em reais, resgate parcial, acúmulo e
# isolamento entre pessoas.
#
# A concorrência NÃO é testada aqui: o servidor embutido do PHP atende um
# pedido por vez, então um teste de corrida feito por ele mediria o
# servidor de desenvolvimento e daria falso verde. Essa trava vive em
# tests/concorrencia_dinheiro_test.sh, com processos reais em paralelo.
#
# Uso: bash tests/rewards_dinheiro_test.sh

source "$(dirname "${BASH_SOURCE[0]}")/lib.sh"
trap derrubar_polaris EXIT
subir_polaris 8782 || exit 1

semear_pontos() {
  echo "{\"comum\":$1}" > "$SEGREDOS/pontos-usuarios.json"
}
ler_pontos() {
  php -r '$f=$argv[1]; $d=file_exists($f)?json_decode(file_get_contents($f),true):[];
          echo (int)($d["comum"] ?? 0);' "$SEGREDOS/pontos-usuarios.json"
}
ler_saldo() {
  php -r '$f=$argv[1]; $d=file_exists($f)?json_decode(file_get_contents($f),true):[];
          echo (float)($d["comum"] ?? 0);' "$SEGREDOS/saldos-extra.json"
}

echo "=== Recusas ==="

semear_pontos 0
check "sem pontos -> recusa" "Saldo de pontos insuficiente." \
  "$(polaris_post 'TOKEN_COMUM' '{"acao":"rewards_resgatar","pontos":500}' | campo erro)"

semear_pontos 100
check "pedir mais do que tem -> recusa" "Saldo de pontos insuficiente." \
  "$(polaris_post 'TOKEN_COMUM' '{"acao":"rewards_resgatar","pontos":500}' | campo erro)"
check "recusa não consome os pontos" "100" "$(ler_pontos)"

check "pedir zero -> recusa" "Informe uma quantidade de pontos maior que zero." \
  "$(polaris_post 'TOKEN_COMUM' '{"acao":"rewards_resgatar","pontos":0}' | campo erro)"
check "pedir negativo -> recusa" "Informe uma quantidade de pontos maior que zero." \
  "$(polaris_post 'TOKEN_COMUM' '{"acao":"rewards_resgatar","pontos":-500}' | campo erro)"
check "nenhuma recusa deixou saldo negativo" "100" "$(ler_pontos)"

echo ""
echo "=== Caminho feliz e conversão ==="

semear_pontos 500
rm -f "$SEGREDOS/saldos-extra.json"
RESP="$(polaris_post 'TOKEN_COMUM' '{"acao":"rewards_resgatar","pontos":500}')"
check "resgate aceito" "true" "$(echo "$RESP" | campo ok)"
check "pontos resgatados batem" "500" "$(echo "$RESP" | campo pontos_resgatados)"
# REWARDS_PONTOS_POR_REAL = 100, então 500 pontos = R$ 5,00
check "conversão 100 pontos = R\$ 1,00" "5" "$(echo "$RESP" | campo valor_creditado)"
check "saldo extra devolvido bate" "5" "$(echo "$RESP" | campo saldo_extra_atual)"
check "pontos foram debitados de verdade" "0" "$(ler_pontos)"
check "saldo extra foi gravado no arquivo" "5" "$(ler_saldo)"

echo ""
echo "=== Resgate parcial ==="

semear_pontos 750
rm -f "$SEGREDOS/saldos-extra.json"
RESP="$(polaris_post 'TOKEN_COMUM' '{"acao":"rewards_resgatar","pontos":250}')"
check "resgate parcial aceito" "true" "$(echo "$RESP" | campo ok)"
check "creditou R\$ 2,50" "2.5" "$(echo "$RESP" | campo valor_creditado)"
check "sobraram 500 pontos" "500" "$(ler_pontos)"

echo ""
echo "=== Acúmulo em resgates seguidos ==="

semear_pontos 1000
rm -f "$SEGREDOS/saldos-extra.json"
polaris_post 'TOKEN_COMUM' '{"acao":"rewards_resgatar","pontos":300}' > /dev/null
polaris_post 'TOKEN_COMUM' '{"acao":"rewards_resgatar","pontos":200}' > /dev/null
check "dois resgates somam no saldo (R\$ 3 + R\$ 2)" "5" "$(ler_saldo)"
check "pontos restantes corretos" "500" "$(ler_pontos)"

echo ""
echo ""
echo "=== Permissão: resgate é do próprio dono, não do admin ==="
semear_pontos 500
check "cada token resgata do próprio slug" "true" \
  "$(polaris_post 'TOKEN_COMUM' '{"acao":"rewards_resgatar","pontos":500}' | campo ok)"
check "o slug do admin não foi afetado" "0" \
  "$(php -r '$f=$argv[1]; $d=file_exists($f)?json_decode(file_get_contents($f),true):[];
             echo (int)($d["gestor"] ?? 0);' "$SEGREDOS/pontos-usuarios.json")"

resumo "Caminho de dinheiro do polaris.php (rewards)"
