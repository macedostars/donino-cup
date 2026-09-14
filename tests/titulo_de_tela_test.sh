#!/usr/bin/env bash
# Título de tela — toda tela tem nome, e o nome diz de onde ela vem.
#
# O cabeçalho do painel escolhia o título numa cadeia de 41 ternários
# numa linha só, com : "Menu" no fim como último caso. Contando os
# alvos de setVista contra os ramos da cadeia, seis telas não estavam
# nela e caíam nesse último caso:
#
#   auditoria · controleSistema · gastosContinuos · saldosApis
#   gestaoadmins · gestaoperfissecretos
#
# Todas escreviam "Menu" no próprio cabeçalho. Nenhum teste de string
# pegaria: "Menu" é uma palavra legítima, e a cadeia compilava.
#
# A cadeia virou um mapa, TELAS_DO_PAINEL, com [área, título] por tela.
# A área é o nome do grupo de menu que abre a tela — extraída do campo
# "grupo" de cada item, não escrita à mão numa segunda tabela. Tela que
# não vem do menu fica com área vazia e desenha só o título.
#
# Uso: bash tests/titulo_de_tela_test.sh

source "$(dirname "${BASH_SOURCE[0]}")/lib.sh"
RAIZ="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
FONTE="$RAIZ/index-integrado.html"

echo "=== O mapa existe e o cabeçalho lê dele ==="
check "TELAS_DO_PAINEL é declarado uma vez"          "1" \
  "$(grep -c '^const TELAS_DO_PAINEL = {' "$FONTE")"
check "o cabeçalho tira o título do mapa"            "1" \
  "$(grep -c 'const telaAtual = TELAS_DO_PAINEL\[vista\];' "$FONTE")"
check "a cadeia de ternários não voltou"             "0" \
  "$(grep -c 'vista === "conversas" ? "Conversas"' "$FONTE")"

echo ""
echo "=== Nenhuma tela cai no fallback 'Menu' ==="
# A conta que achou o defeito. Se alguém criar uma tela nova e esquecer
# de nomeá-la, esta linha acusa antes de o cabeçalho escrever "Menu".
SEM_NOME=""
for V in $(grep -oE 'setVista\("[a-zA-Z]+"\)' "$FONTE" | sed 's/setVista("//;s/")//' | sort -u); do
  [ "$V" = "recursos" ] && continue
  grep -qE "^  $V: *\[" "$FONTE" || SEM_NOME="$SEM_NOME $V"
done
check "toda tela alcançável tem entrada no mapa"     "" "$(echo $SEM_NOME)"

echo ""
echo "=== As seis que estavam sem título ==="
for V in auditoria controleSistema gastosContinuos saldosApis gestaoadmins gestaoperfissecretos; do
  check "  $V tem nome próprio"                      "1" \
    "$(grep -cE "^  $V: *\[" "$FONTE")"
done

echo ""
echo "=== O sobrenome só usa nome de grupo que existe ==="
# Área inventada é pior que área nenhuma: manda a pessoa procurar uma
# gaveta que não está no menu.
INVENTADA=""
for A in $(grep -oE '^  [a-zA-Z]+: *\["[^"]*"' "$FONTE" | sed -E 's/.*\["([^"]*)"/\1/' | sort -u); do
  [ -z "$A" ] && continue
  grep -q "nome: \"$A\"" "$FONTE" || INVENTADA="$INVENTADA $A"
done
check "toda área é um grupo de menu de verdade"      "" "$(echo $INVENTADA)"
check "o sobrenome só desenha quando existe"         "1" \
  "$(grep -c '{areaDaTela && (' "$FONTE")"
check "e some na própria gaveta do menu"             "1" \
  "$(grep -c 'const areaDaTela = vista === "recursos" ? ""' "$FONTE")"

echo ""
echo "=== O título continua sendo um título ==="
check "o título usa a fonte de título, não mono"     "1" \
  "$(grep -A1 '{areaDaTela && (' "$FONTE" | grep -c 'polaris-mono')"
check "e o sobrenome é o degrau de rótulo (xs)"      "1" \
  "$(grep -c 'fontSize: T.tam.xs, letterSpacing: "0.18em", textTransform: "uppercase", color: T.muted' "$FONTE")"

resumo "Título de tela"
