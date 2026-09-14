#!/usr/bin/env bash
# Botão principal — uma régua, e a cor sob o texto não se mexe.
#
# Eram 30 botões de destaque escritos à mão, em sete formatos: o mesmo
# botão com padding "11px 18px", "9px 16px", "12px", "11px" e
# "12px 18px". O app tem régua de fonte, de espaço e de raio; de botão
# não tinha.
#
# A ARMADILHA QUE ESTA SUÍTE GUARDA
#
# A primeira versão deste botão fazia degradê de T.accent pra T.accent2,
# "os dois tons de destaque do tema". Medido nas 14 paletas antes de
# aplicar, a premissa era falsa duas vezes:
#
#   - accent2 não é o accent mais claro. Em três paletas é outra cor:
#     accent #C400A0 (magenta) com accent2 #00B8AD (turquesa).
#   - contraste do texto contra o topo do degradê: 8 das 14 paletas
#     abaixo de 4.5:1, contra 6 que já estão hoje, chapadas.
#
# O degradê foi retirado. O volume vem da aresta acesa de 1px no topo e
# da sombra projetada pra fora — nada que passe por baixo do texto.
#
# Uso: bash tests/botao_principal_test.sh

source "$(dirname "${BASH_SOURCE[0]}")/lib.sh"
RAIZ="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
FONTE="$RAIZ/index-integrado.html"

echo "=== Existe uma régua, e ela é uma só ==="
check "estiloBotaoPrincipal é declarado uma vez"     "1" \
  "$(grep -c '^function estiloBotaoPrincipal(T, opcoes) {' "$FONTE")"
check "e serve o app inteiro"                        "1" \
  "$(test "$(grep -c 'estiloBotaoPrincipal(T' "$FONTE")" -ge 25 && echo 1 || echo 0)"
# Os sete formatos à mão não podem voltar: é assim que a régua se perde.
check "nenhum botão de destaque escrito à mão"       "0" \
  "$(grep -cE 'background: T\.accent, border: "none", borderRadius: T\.raio\.(sm|md),' "$FONTE")"

echo ""
echo "=== A cor sob o texto continua sendo o accent puro ==="
# É isto que preserva o contraste. Degradê, mistura ou opacidade aqui
# mexem no que está debaixo da letra, e o app tem 14 paletas pra piorar.
check "o corpo do botão é T.accent, sem mistura"     "1" \
  "$(grep -A3 '^function estiloBotaoPrincipal' "$FONTE" | grep -c 'background: T.accent,')"
check "não voltou degradê no botão"                  "0" \
  "$(grep -A14 '^function estiloBotaoPrincipal' "$FONTE" | grep -c 'linear-gradient')"
check "nem accent2, que em 3 paletas é outra cor"    "0" \
  "$(grep -A14 '^function estiloBotaoPrincipal' "$FONTE" | grep -c 'accent2')"

echo ""
echo "=== O volume vem de fora do texto ==="
check "aresta acesa de 1px no topo"                  "1" \
  "$(grep -A14 '^function estiloBotaoPrincipal' "$FONTE" | grep -c 'inset 0 1px 0 rgba(255,255,255,0.22)')"
check "e sombra na própria cor, projetada"           "1" \
  "$(grep -A14 '^function estiloBotaoPrincipal' "$FONTE" | grep -c '0 2px 10px -4px')"

echo ""
echo "=== Alvo de toque ==="
check "o botão grande garante os 44px"               "1" \
  "$(grep -A14 '^function estiloBotaoPrincipal' "$FONTE" | grep -c 'minHeight: ALVO')"
check "e o pequeno não força altura"                 "1" \
  "$(grep -A14 '^function estiloBotaoPrincipal' "$FONTE" | grep -c 'pequeno ? {} : { minHeight: ALVO }')"

echo ""
echo "=== O achado que ficou registrado, não consertado ==="
# Seis das catorze paletas põem o texto do botão abaixo de 4.5:1 HOJE.
# Consertar é trocar onAccent nessas seis — muda a cara de temas que o
# dono escolheu. Fica escrito no código pra não se perder.
check "o comentário registra o achado do contraste"  "1" \
  "$(grep -c 'seis das catorze paletas' "$FONTE")"

resumo "Botão principal"
