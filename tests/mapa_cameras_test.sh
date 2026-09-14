#!/usr/bin/env bash
# Mapa isométrico das câmeras — a ferramenta de desenho que não existia.
#
# A lista de conferência do monitoramento pede o mapa DUAS vezes:
#   1.8  "Produzir mapa/desenho com a posição prevista de cada câmera"
#   8.1  "Mapa final da instalação"
#
# Não é redundância: uma é o plano, a outra é o que ficou de pé. Entre as
# duas a obra mexe em tudo — parede que não podia ser furada, poste que
# não existia na planta, ângulo que pegava reflexo. Até hoje o app não
# tinha ferramenta de desenho nenhuma: quem instalava fazia o mapa fora
# do sistema e os dois itens ficavam marcados na confiança.
#
# POR QUE ISOMÉTRICA
# Nela os três eixos encurtam igualmente e não existe ponto de fuga: um
# metro perto da borda desenha do mesmo tamanho que um metro no meio da
# sala. Em perspectiva não desenharia — e mapa de instalação é documento
# de medida. É a mesma razão pela qual os gráficos deste projeto são
# planos, e é isso que estas travas guardam.
#
# Uso: bash tests/mapa_cameras_test.sh

source "$(dirname "${BASH_SOURCE[0]}")/lib.sh"
RAIZ="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
FONTE="$RAIZ/index-integrado.html"
PHP="$RAIZ/polaris.php"

echo "=== A projeção é isométrica, e continua sendo ==="
check "os dois eixos saem de 30 graus"               "1" \
  "$(grep -c 'const ISO_COS = Math.cos(Math.PI / 6);' "$FONTE")"
# Ponto de fuga é o que separa perspectiva de isométrica. Se aparecer
# divisão pela profundidade na conversão, a projeção deixou de preservar
# comprimento e o desenho parou de ser documento de medida.
check "a conversão não divide pela profundidade"     "0" \
  "$(grep -A4 'const paraTela = (x, y, z)' "$FONTE" | grep -cE '/ *\(.*z|/ *z')"
check "e existe a volta, da tela pra grade"          "1" \
  "$(grep -c 'const paraGrade = (sx, sy)' "$FONTE")"
# Sem a inversa o desenho seria só de leitura: é ela que faz o dedo da
# pessoa virar posição de câmera.
check "a grade é declarada em metros"                "1" \
  "$(grep -c 'const GRADE = 12;' "$FONTE")"

echo ""
echo "=== Duas camadas, porque a lista pede duas vezes ==="
check "a tela conhece previsto e final"              "1" \
  "$(grep -c '\[\["previsto", "Previsto", "1.8"\], \["final", "Final", "8.1"\]\]' "$FONTE")"
check "o backend guarda as duas"                     "1" \
  "$(grep -c "'previsto' => \\\$mapa\['previsto'\]" "$PHP")"
check "e num arquivo próprio, fora do status"        "1" \
  "$(grep -c "define('MONITORAMENTO_MAPA_FILE'" "$PHP")"
# O status é indexado por "secao.item" e a marcação automática reescreve
# o array inteiro — desenho morando junto seria apagado numa sincronização.
LINHA_CONST="$(grep -n "define('MONITORAMENTO_MAPA_FILE'" "$PHP" | head -1 | cut -d: -f1)"
LINHA_ACAO="$(grep -n "if ((\$body\['acao'\] ?? '')" "$PHP" | head -1 | cut -d: -f1)"
check "a constante vem antes do 1o handler de ação"  "sim" \
  "$([ -n "$LINHA_CONST" ] && [ "$LINHA_CONST" -lt "$LINHA_ACAO" ] && echo sim || echo nao)"

echo ""
echo "=== O item da lista se marca pelo ato de desenhar ==="
# Mesmo mecanismo que 9.1 já usa. Marcar caixinha à mão depois de
# desenhar é o passo que todo mundo esquece.
check "salvar marca o item certo de cada camada"     "1" \
  "$(grep -c "\\\$qual = \\\$camada === 'final' ? \['8_documentacao', '8.1'\] : \['1_levantamento', '1.8'\];" "$PHP")"
check "e mapa vazio DESMARCA o item"                 "1" \
  "$(grep -c "\\\$temCamera = count(\\\$cameras) > 0;" "$PHP")"
# Lista marcada sem mapa é lista mentindo — pior que lista pendente.

echo ""
echo "=== O que vem da tela é desenho, não comando ==="
check "altura entra com faixa"                       "1" \
  "$(grep -c "max(2.0, min(8.0, round((float)" "$PHP")"
check "direção volta pro círculo"                    "1" \
  "$(grep -c "% 360 + 360) % 360" "$PHP")"
check "abertura entra com faixa"                     "1" \
  "$(grep -c "max(20, min(140," "$PHP")"
check "e o número de câmeras tem teto"               "1" \
  "$(grep -c "array_slice((array) (\\\$desenho\['cameras'\] ?? \[\]), 0, 60)" "$PHP")"

echo ""
echo "=== O cone diz direção e abertura, não alcance ==="
# Desenhar um raio "realista" seria inventar cobertura que ninguém mediu.
# A lente não é conhecida por este desenho, e a tela diz isso.
check "o raio do cone é fixo e declarado"            "1" \
  "$(grep -c 'const RAIO_CONE = 5;' "$FONTE")"
check "e a tela avisa que não é alcance"             "1" \
  "$(grep -c 'não o alcance da lente' "$FONTE")"

echo ""
echo "=== A diferença entre os dois mapas é escrita, não só desenhada ==="
check "a conta do que mudou existe"                  "1" \
  "$(grep -c 'const diferenca = (() => {' "$FONTE")"
# "1 ficaram onde estavam" é o erro que só aparece lendo a tela pronta.
check "o rótulo concorda com o número"               "1" \
  "$(grep -c 'const rotulo = n === 1 ? formas\[0\] : formas\[1\];' "$FONTE")"

resumo "Mapa isométrico das câmeras"
