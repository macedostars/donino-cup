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
# REWARDS_PONTOS_POR_REAL = 100, então 500 pontos = R$ 5,00.
# O PRÊMIO continua sendo em real — é assim que a pessoa entende o que
# ganhou, e esta linha não mudou.
check "conversão 100 pontos = R\$ 1,00" "5" "$(echo "$RESP" | campo valor_creditado)"
check "pontos foram debitados de verdade" "0" "$(ler_pontos)"

# MAS A CARTEIRA GUARDA DÓLAR, E ESTE TESTE AFIRMAVA O CONTRÁRIO.
#
# Até 15/09/2026 as duas conferências abaixo esperavam 5 — o mesmo número
# do prêmio em real. Elas passavam. E o que elas provavam é que R$ 5,00
# de prêmio viravam 5 unidades de carteira, gastas depois como US$ 5,00:
# R$ 25,50 de uso liberado por R$ 5,00 de prêmio.
#
# O teste não deixou de encontrar o defeito. Ele o AFIRMAVA. Era uma
# conferência escrita a partir do código, não a partir do que deveria
# acontecer — e por isso passou por cima do erro em vez de barrá-lo.
# Vale registrar: suíte verde não é o mesmo que produto certo quando a
# régua saiu do próprio objeto medido.
#
# R$ 5,00 / 5,10 = US$ 0,9804 — que continua valendo R$ 5,00 de uso.
check "a carteira recebe DÓLAR, não real" "0.9804" "$(echo "$RESP" | campo saldo_extra_atual)"
check "e é isso que fica gravado"          "0.9804" "$(ler_saldo)"
check "o prêmio em real também viaja"      "5" "$(echo "$RESP" | campo valor_creditado)"
check "e o dólar viaja junto, nomeado"     "0.9804" "$(echo "$RESP" | campo valor_creditado_usd)"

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
# R$ 3,00 + R$ 2,00 = R$ 5,00 de prêmio, que na carteira é
# 0,5882 + 0,3922 = US$ 0,9804. A soma acontece em dólar porque é essa a
# unidade guardada — e esta conferência existe pra garantir que
# converter na entrada não quebrou o acúmulo.
check "dois resgates somam na carteira, em dólar" "0.9804" "$(ler_saldo)"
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

echo ""
echo "=== Trava: sem POLARIS_BANK_DINHEIRO_REAL (padrão de produção), o resgate não mexe em nada ==="
# A fixture liga a trava; aqui ela é tirada do config do servidor, como em produção.
# O config é relido a cada pedido, então a remoção vale já no próximo resgate.
cp "$SEGREDOS/config.php" "$SEGREDOS/config.php.ligado"
sed -i "/POLARIS_BANK_DINHEIRO_REAL', true/d" "$SEGREDOS/config.php"
semear_pontos 500
rm -f "$SEGREDOS/saldos-extra.json"
RESP_OFF="$(polaris_post 'TOKEN_COMUM' '{"acao":"rewards_resgatar","pontos":500}')"
check "sem a flag, o resgate é recusado (motivo bank_desligado)" "bank_desligado" "$(echo "$RESP_OFF" | campo motivo)"
check "sem a flag, nenhum ponto sai"                             "500" "$(ler_pontos)"
check "sem a flag, nenhum saldo extra é creditado"               "0"   "$(ler_saldo)"
cp "$SEGREDOS/config.php.ligado" "$SEGREDOS/config.php" && rm -f "$SEGREDOS/config.php.ligado"

resumo "Caminho de dinheiro do polaris.php (rewards)"
