#!/usr/bin/env bash
# O Polaris sabe explicar o próprio app — e sabe COMO trabalhar.
#
# Duas coisas diferentes, que entram no prompt por caminhos separados:
#
# 1. O MANUAL (polaris_manual_app_contexto) diz O QUE o app faz. Ele é
#    montado a partir do campo 'resumo' de cada entrada em POLARIS_GUIAS,
#    no config.php. Enquanto esse catálogo estiver vazio, o Polaris
#    responde "não tenho certeza" sobre o próprio produto — e foi assim
#    que ele ficou até hoje: 33 arquivos de guia na pasta, todos ainda
#    sendo o template em branco, e nenhum resumo cadastrado.
#
# 2. O MÉTODO (polaris_metodo_engenharia) diz COMO ele responde quando o
#    assunto é técnico. Cada regra saiu de um erro real deste projeto.
#
# Uso: bash tests/conhecimento_polaris_test.sh

source "$(dirname "${BASH_SOURCE[0]}")/lib.sh"
RAIZ="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"

echo "=== O método de engenharia existe e entra no prompt ==="
check "a função existe"           "1" "$(grep -c 'function polaris_metodo_engenharia' "$RAIZ/polaris.php")"
check "entra no prompt"           "1" "$(grep -cF '{$linhaMetodoEngenharia}' "$RAIZ/polaris.php")"
check "com gatilho por assunto"   "1" "$(grep -c 'pareceTecnico = true' "$RAIZ/polaris.php")"
# Free não recebe: é contexto caro e de pouco uso pra quem não mexe em
# código — mesma lógica do teto de gasto por plano.
check "fora do plano Free"        "1" "$(grep -c "pareceTecnico && \$planoAtualPrompt !== 'free'" "$RAIZ/polaris.php")"

echo ""
echo "=== As regras que custaram caro estão lá ==="
for regra in "MEDIR ANTES DE AFIRMAR" "REPRODUZIR O DEFEITO PRIMEIRO" \
             "DUAS COISAS QUE DEVIAM CONCORDAR" "FALHA SILENCIOSA" \
             "LISTA ESCRITA À MÃO APODRECE" "VER COM OS PRÓPRIOS OLHOS" \
             "DIZER O QUE NÃO FOI FEITO"; do
  check "regra: $regra" "1" "$(grep -c "$regra" "$RAIZ/polaris.php")"
done

echo ""
echo "=== O manual do app continua ligado no catálogo ==="
check "a função do manual existe"     "1" "$(grep -c 'function polaris_manual_app_contexto' "$RAIZ/polaris.php")"
check "e lê o campo resumo"           "1" "$(grep -c "trim(\$infoGuia\['resumo'\] ?? '')" "$RAIZ/polaris.php")"
# Sem catálogo, o manual some do prompt em vez de virar seção vazia.
check "some do prompt se vazio"       "1"   "$(grep -c 'manualAppTexto !== ' "$RAIZ/polaris.php")"

echo ""
echo "=== O catálogo pronto pro config.php foi entregue ==="
CAT="$RAIZ/POLARIS_GUIAS-para-o-config.php"
check "o arquivo existe"              "sim" "$([ -f "$CAT" ] && echo sim || echo nao)"
check "é PHP válido"                  "0"   "$(php -l "$CAT" >/dev/null 2>&1; echo $?)"
# Contagem fixa envelhece. Esta suíte falhou sozinha quando os 6 guias do
# ecossistema entraram — e "falhou" não era defeito nenhum, era o produto
# crescendo. O que importa: todo guia catalogado tem resumo, e o catálogo
# bate com o que está em disco.
N_GUIAS="$(grep -c "'url'" "$CAT")"
check "tem pelo menos os 33 do app"   "1"   "$(test "$N_GUIAS" -ge 33 && echo 1 || echo 0)"
check "todos com resumo"              "$N_GUIAS" "$(grep -c "'resumo'" "$CAT")"
check "e o catálogo bate com o disco" "$N_GUIAS" \
  "$(ls "$(dirname "$CAT")"/guias/*.html 2>/dev/null | wc -l | tr -d ' ')"
check "e nenhum resumo vazio"         "0"   "$(grep -c "resumo. => ..," "$CAT")"

echo ""
echo "=== Os guias em HTML: o estado real, sem maquiagem ==="
# Descoberto em 13/09/2026: os 33 arquivos são 33 cópias do template.
# O empacotamento deles foi corrigido antes — mas não havia conteúdo pra
# empacotar. O número abaixo é a dívida, medida, não escondida.
TEMPLATES=0
for f in "$RAIZ"/guias/*.html; do
  grep -q "Título do guia\|Título do passo\|Texto do passo" "$f" && TEMPLATES=$((TEMPLATES+1))
done
echo "  --- $TEMPLATES de $(ls "$RAIZ"/guias/*.html | wc -l) guias ainda são o template em branco"
# O teste NÃO falha por isso: escrever 33 guias é trabalho de conteúdo,
# não de código. Falha se alguém disser que estão prontos sem estarem.
check "o catálogo cobre todos os arquivos" "sim" \
  "$(for f in "$RAIZ"/guias/*.html; do s=$(basename "$f" .html); grep -q "'$s'" "$CAT" || { echo nao; exit; }; done; echo sim)"

resumo "Conhecimento do Polaris"
