#!/usr/bin/env bash
# Os sete temas, nos dois modos, passam na AA — medidos, não olhados.
#
# O QUE ACONTECEU
#
# O Pacote de Entrega de 10/08 avisava, com todas as letras, que as seis
# variantes "Sol" tiveram o hex DERIVADO por mim, porque o pedido original
# só especificou a versão escura de cada tema: "legível nos testes
# automatizados, mas ninguém bateu o olho ao vivo ainda". Cinco semanas
# depois, ninguém tinha medido. Em 16/09 a primeira medição real achou 19
# pares reprovando de 56 — e o padrão era um só: o acento da marca é bonito
# como fundo e ilegível como texto no claro.
#
# DUAS CORREÇÕES QUE A MEDIÇÃO IMPÔS ANTES DESTE ARQUIVO EXISTIR
#
#   - A primeira medição comparava tudo contra o FUNDO (bg), e deu 77%.
#     Estava medindo o caso fácil: nos temas escuros o painel é mais CLARO
#     que o fundo, então texto sobre painel tem MENOS contraste, não mais.
#     Contra a pior superfície de cada tema o número real era 66%, e o
#     "Claro lua", que eu tinha dado como limpo, reprovava.
#   - A derivação do rótulo do botão mirava em branco puro. O onAccent do
#     Estelar Dourada é #FFFAF0 — branco quebrado — e ele parou em 4,36.
#     Otimizar contra um substituto em vez do valor real.
#
# O QUE MUDOU, E O QUE NAO
#
# A marca NÃO mudou. O accent continua o que era, e segue sendo fundo,
# traço e ícone. Nasceu um parente dele, o accentTexto, só para uso como
# texto — mesma matiz, mesma saturação, mais escuro.
#
# O muted foi corrigido no lugar, sem religar nada: ele é usado 209 vezes
# como cor e ZERO vezes como fundo. É um token de texto puro.
#
# No botão, a saída B, escolhida por você: o fundo fica, o rótulo escurece.
# Branco não fica mais claro que branco, e o rótulo tem 13px em peso 700 —
# a AA só afrouxa para 3,0 em texto grande. E o rótulo não virou um cinza
# inventado: parte do escuro que a própria paleta já tem e desce só até
# fechar. Em três dos seis temas ele já fechava e nada mudou.
#
# Uso: bash tests/contraste_temas_test.sh
set -uo pipefail
source "$(dirname "${BASH_SOURCE[0]}")/lib.sh"
RAIZ="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
FONTE="$RAIZ/index-integrado.html"

echo "=== Os 56 pares de contraste fecham na AA ==="
SAIDA="$(node "$RAIZ/ferramentas/medir-contraste.js" "$FONTE" 2>&1)"
check "nenhuma combinação reprova" "0" "$(printf '%s' "$SAIDA" | grep -c '^REPROVA')"
check "os 56 pares passam"         "pares: 56 · passam: 56 · reprovam: 0 · 100.0%" \
  "$(printf '%s' "$SAIDA" | grep -oE 'pares: [0-9]+ · passam: [0-9]+ · reprovam: [0-9]+ · [0-9.]+%')"
check "as 14 combinações limpas"   "combinações: 14 · limpas: 14" \
  "$(printf '%s' "$SAIDA" | grep -oE 'combinações: [0-9]+ · limpas: [0-9]+')"

echo ""
echo "=== Todo tema tem o accentTexto, nos dois modos ==="
# 7 temas x 2 modos. Faltando um, o `color: T.accentTexto` daquele tema vira
# `color: undefined` e o texto cai na cor herdada — sem erro, sem aviso.
check "14 declarações de accentTexto" "14" "$(grep -c 'accentTexto: "#' "$FONTE")"

echo ""
echo "=== A marca continua onde ela é marca ==="
# Se alguém "arrumar" isto trocando o accent pelo accentTexto no fundo, o
# botão fica escuro e a identidade do tema some da tela.
# 18/11/2026: eram 4 quando este teste nasceu; hoje são 7, todos legítimos — o botão principal, o selo "PEDIDO DE
# PLANO" e o contador de não lidas (os três com texto em T.onAccent, par medido acima), o ponto de "não lida" e três
# barras de progresso (sem texto). Se o número CAIR, alguém trocou a marca por outra cor; se SUBIR, confira o uso novo.
check "o acento ainda pinta fundo e traço" "7" \
  "$(grep -cE '(background|backgroundColor|borderColor|stroke|fill): T\.accent\b' "$FONTE")"
# O que protege a leitura: texto sobre o acento só em T.onAccent, a cor medida para ele.
check "texto sobre o acento usa só o onAccent" "0" \
  "$(grep -E 'background: T\.accent\b' "$FONTE" | grep -E 'color: ' | grep -cvE 'color: T\.onAccent\b')"
check "e nenhum texto usa o acento cru"    "0" \
  "$(grep -cE 'color: T\.accent\b' "$FONTE")"
# O muted é token de TEXTO. No dia em que alguém pintar fundo com ele, a
# derivação deste arquivo passa a estar errada — e é melhor saber na hora.
check "o muted continua só como texto"     "0" \
  "$(grep -cE '(background|backgroundColor|borderColor|stroke|fill): T\.muted\b' "$FONTE")"

resumo "Contraste dos temas"
