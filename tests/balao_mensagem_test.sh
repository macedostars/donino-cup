#!/usr/bin/env bash
# Balão de mensagem — quem fala se lê pela forma, não só pela cor.
#
# As duas pontas da conversa tinham exatamente a mesma caixa: mesmo raio
# nos quatro cantos, dos dois lados. O que separava você do Polaris era
# a cor de fundo e o lado em que o balão encosta. Cor sozinha é a pior
# forma de dizer quem fala — some pra quem não distingue os dois tons, e
# em várias das 14 paletas eles são vizinhos.
#
# O canto de baixo do lado de quem fala fecha em raio.sm em vez de
# raio.lg. É o rabicho do balão, sem desenhar rabicho: funciona nas 14
# paletas, funciona sem cor, e não passa por baixo do texto.
#
# O "véu turquesa" da proposta original NÃO entrou. A régua do botão
# principal acabou de mostrar o custo de mexer no que está debaixo da
# letra: piora contraste em paleta que ninguém está olhando.
#
# Uso: bash tests/balao_mensagem_test.sh

source "$(dirname "${BASH_SOURCE[0]}")/lib.sh"
RAIZ="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
FONTE="$RAIZ/index-integrado.html"

echo "=== Um balão só, para os dois lugares que o desenham ==="
check "estiloBalao é declarado uma vez"              "1" \
  "$(grep -c '^function estiloBalao(T, ehUsuario, opcoes) {' "$FONTE")"
# O chat e a pré-visualização da conversa salva. Estavam divergindo:
# raio.lg contra raio.md, tam.md contra tam.sm, border contra border2.
#
# 2 -> 3 em 25/10/2026, pelo chat privado da rede social: o terceiro
# fio (ChatPrivadoThread) reusa o mesmo estiloBalao em vez de desenhar
# balão próprio — é reuso, não divergência nova.
check "e usado nos três — chat, chat privado e conversa salva" "3" \
  "$(grep -c '\.\.\.estiloBalao(T,' "$FONTE")"
check "nenhum balão escrito à mão sobrou"            "0" \
  "$(grep -c 'background: isUser ? T.userBubble : T.panelAlt' "$FONTE")"
check "nem na pré-visualização"                      "0" \
  "$(grep -c 'background: m.role === "user" ? T.userBubble : T.panelAlt' "$FONTE")"

echo ""
echo "=== O canto vivo aponta pra quem falou ==="
check "quem fala à direita fecha embaixo à direita"  "1" \
  "$(grep -c 'ehUsuario ? { borderBottomRightRadius: vivo }' "$FONTE")"
check "quem fala à esquerda, embaixo à esquerda"     "1" \
  "$(grep -c '{ borderBottomLeftRadius: vivo }' "$FONTE")"
# Número solto aqui viraria o oitavo raio do app. A régua tem quatro.
check "o canto vivo sai da régua de raio"            "1" \
  "$(grep -c 'const vivo = T.raio.sm;' "$FONTE")"

echo ""
echo "=== Nada mudou debaixo do texto ==="
check "o fundo continua userBubble / panelAlt"       "1" \
  "$(grep -A12 '^function estiloBalao' "$FONTE" | grep -c 'background: ehUsuario ? T.userBubble : T.panelAlt,')"
check "não entrou véu nem mistura no balão"          "0" \
  "$(grep -A14 '^function estiloBalao' "$FONTE" | grep -cE 'linear-gradient|color-mix|rgba\(')"

echo ""
echo "=== A variante compacta continua compacta ==="
# A pré-visualização é menor de propósito; o canto vivo vale nos dois.
check "compacto usa o degrau menor de fonte"         "1" \
  "$(grep -A14 '^function estiloBalao' "$FONTE" | grep -c 'compacto ? T.tam.sm : T.tam.md')"
check "e o raio de cartão, não o de balão"           "1" \
  "$(grep -A14 '^function estiloBalao' "$FONTE" | grep -c 'compacto ? T.raio.md : T.raio.lg')"

resumo "Balão de mensagem"
