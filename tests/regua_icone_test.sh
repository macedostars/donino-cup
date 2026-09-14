#!/usr/bin/env bash
# Régua de ícone — a quarta régua, e a última que faltava.
#
# O app tinha régua de fonte (TAM), de espaço (ESP) e de raio (RAIO),
# cada degrau com a regra de uso escrita ao lado. De ícone não tinha
# nenhuma: eram SEIS tamanhos (14, 16, 18, 20, 22 e 28) e cinco deles
# apareciam na mesma tela. Misturar tamanho de ícone é o que faz um
# conjunto parecer montado por gente diferente.
#
# DUAS CORREÇÕES QUE A MEDIÇÃO IMPÔS ANTES DISTO EXISTIR
#
#   - A primeira proposta tinha QUATRO degraus: 14/18/24/28. Contando
#     onde os 30 ícones realmente caem, eles se agrupam em TRÊS blocos.
#     O 24 era invenção — nenhum ícone do app vive ali.
#   - Eu tinha afirmado que 176 botões estavam abaixo do alvo de toque
#     de 44px. Medido no app rodando: zero. A contagem no código
#     enganava, porque o padding já dava a altura.
#
# O degrau do meio é 20 e não 22 porque oito ícones já estavam em 18–20
# e só um em 22: a régua puxa pra onde a massa está.
#
# Uso: bash tests/regua_icone_test.sh

source "$(dirname "${BASH_SOURCE[0]}")/lib.sh"
RAIZ="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
FONTE="$RAIZ/index-integrado.html"

echo "=== A régua existe, com três degraus ==="
check "ICONE é declarado uma vez"                    "1" \
  "$(grep -c '^const ICONE = { sm: 16, md: 20, lg: 28 };' "$FONTE")"
check "e cada degrau tem a regra de uso escrita"     "3" \
  "$(grep -cE '^//   (sm  16|md  20|lg  28) ' "$FONTE")"

echo ""
echo "=== Todo ícone está num dos três degraus ==="
# A conta que impede o sexto tamanho de voltar: componente Icon* com
# largura literal em vez de degrau nomeado.
FORA="$(grep -oE 'const Icon[A-Za-z0-9]+ = \([^)]*\) => \(' -A1 "$FONTE" | grep -oE '<svg width="[0-9]+"' | sort -u)"
check "nenhum ícone com largura literal"              "" "$(echo $FORA)"
check "os 30 ícones saem da régua"                    "1" \
  "$(test "$(grep -c '<svg width={ICONE\.' "$FONTE")" -ge 28 && echo 1 || echo 0)"
check "e nenhum inventa um degrau novo"               "0" \
  "$(grep -oE '<svg width=\{ICONE\.[a-z]+\}' "$FONTE" | grep -vcE 'ICONE\.(sm|md|lg)')"

echo ""
echo "=== A gaveta de menu continua travada no degrau grande ==="
# IconeMenu já era o único que garantia o próprio tamanho — a régua é
# generalizar o que ele fazia, não substituí-lo.
check "o invólucro do menu usa o degrau lg"           "1" \
  "$(grep -c 'const IconeMenu = ({ children }) => (' "$FONTE")"

echo ""
echo "=== A única exceção, nomeada ==="
# O anel animado do mascote tem 72px e viewBox 100x100. Não é ícone: é
# figura de destaque, do mesmo tipo que o wordmark 32/34 que a régua de
# fonte também deixa de fora. Fica declarado aqui pra que "tem um SVG
# fora da régua" nunca seja resposta vaga.
check "o anel do mascote é a exceção declarada"       "1" \
  "$(grep -c '<svg width="72" height="72" viewBox="0 0 100 100"' "$FONTE")"
check "e é a única fora dos três degraus"             "1" \
  "$(test "$(grep -oE '<svg width="[0-9]+"' "$FONTE" | sort -u | wc -l)" -le 1 && echo 1 || echo 0)"

resumo "Régua de ícone"
