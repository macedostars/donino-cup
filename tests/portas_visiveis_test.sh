#!/usr/bin/env bash
# As portas que a pessoa precisa achar sozinha.
#
# Este projeto já perdeu tempo com o contrário: a Central de Monitoramento
# ficou meses com backend completo e nenhuma tela; a busca de comando tinha
# atalho e nenhuma porta visível; e o "Sair" morava no fundo do painel,
# dentro de uma vista específica, em texto pequeno vermelho — quatro toques
# pra achar. "Trocar de conta" não existia como ação nenhuma, mesmo o app
# já guardando várias contas.
#
# Funcionalidade sem porta é funcionalidade que não existe pra quem usa. As
# portas ganham data-testid e esta suíte cobra que continuem lá — e cobra
# pelo NOME, não pelo estilo: um teste que trava style inline já mentiu
# aqui uma vez, quando a escala tipográfica entrou e ele acusou que a
# entrada da gaveta tinha sumido (ela estava do lado, intacta).
#
# Uso: bash tests/portas_visiveis_test.sh

source "$(dirname "${BASH_SOURCE[0]}")/lib.sh"
FONTE="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)/index-integrado.html"

echo "=== Sair e trocar de conta, a um toque do chat ==="
check "botão 'Trocar de conta' existe" "1" "$(grep -c 'data-testid="trocar-de-conta"' "$FONTE")"
check "botão 'Sair' existe"             "1" "$(grep -c 'data-testid="sair-da-conta"' "$FONTE")"
# Por número de linha, não por faixa de awk: a primeira versão deste check
# tentava casar o fim do bloco por indentação e errava o fechamento — o
# teste falhava com os botões no lugar certo. Comparar posições é simples e
# não depende de como o JSX está indentado.
ABRE=$(grep -n 'menuConfigAberto &&' "$FONTE" | head -1 | cut -d: -f1)
# A PRIMEIRA ocorrência DEPOIS da abertura do menu, não a primeira do
# arquivo: 'costToday !== null' aparece duas vezes, e a de cima fica ANTES
# do menu. Com head -1 o teste comparava contra a fronteira errada e
# reprovava código correto. Terceira versão deste mesmo check — as duas
# primeiras erraram o fim do bloco de jeitos diferentes, e é por isso que
# a fronteira agora é calculada, não chutada.
DEPOIS=$(grep -n 'costToday !== null' "$FONTE" | cut -d: -f1 | awk -v a="$ABRE" '$1 > a {print; exit}')
TROCA=$(grep -n 'data-testid="trocar-de-conta"' "$FONTE" | head -1 | cut -d: -f1)
SAIR=$(grep -n 'data-testid="sair-da-conta"' "$FONTE" | head -1 | cut -d: -f1)
check "os dois vivem dentro do menu da engrenagem" "sim" \
  "$([ "$TROCA" -gt "$ABRE" ] && [ "$SAIR" -gt "$ABRE" ] && [ "$TROCA" -lt "$DEPOIS" ] && [ "$SAIR" -lt "$DEPOIS" ] && echo sim || echo nao)"

# Trocar de conta NÃO pergunta: é reversível em um toque e quem troca, troca
# várias vezes por dia. Sair pergunta, porque a intenção é outra.
check "trocar de conta não pergunta antes" "0" \
  "$(grep -A2 'data-testid="trocar-de-conta"' "$FONTE" | grep -c 'confirm(')"
check "sair pergunta antes"                "1" \
  "$(grep -A2 'data-testid="sair-da-conta"' "$FONTE" | grep -c 'confirm(')"
check "os dois chamam onAuthFailure" "2" \
  "$(grep -A2 -E 'data-testid="(trocar-de-conta|sair-da-conta)"' "$FONTE" | grep -c 'onAuthFailure()')"

echo ""
echo "=== A busca de comando tem porta, não só atalho ==="
check "botão no painel"            "1" "$(grep -c 'data-testid="abrir-paleta"' "$FONTE")"
check "entrada na gaveta do menu"  "1" "$(grep -c 'data-testid="gaveta-abrir-paleta"' "$FONTE")"

resumo "Portas visíveis"
