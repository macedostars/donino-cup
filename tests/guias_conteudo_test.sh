#!/usr/bin/env bash
# Os guias cumprem o que o subtítulo promete.
#
# Cada guia diz "Guia passo a passo — StarsPolaris" embaixo do título.
# 31 dos 33 tinham UM passo, chamado "Como usar", com uma frase. A
# página prometia uma coisa e entregava outra — e o pior: o conteúdo bom
# já existia, nos 'resumo' do POLARIS_GUIAS, e a página não usava.
#
# O ERRO QUE ESTA SUÍTE GUARDA
# A primeira rodada do gerador passou por cima do app-guia-completo, que
# já tinha sido trabalhado à mão com listas e notas de seção. Eu tratei
# 33 arquivos como se fossem todos o mesmo template magro sem olhar. Só
# apareceu porque o diff mostrou 74 linhas apagadas que não eram passo
# nenhum. A guarda MARCAS_DE_TRABALHO_MANUAL existe por causa disso, e é
# ela que estas travas protegem.
#
# Uso: bash tests/guias_conteudo_test.sh

source "$(dirname "${BASH_SOURCE[0]}")/lib.sh"
RAIZ="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
DIR="$RAIZ/guias"

echo "=== Nenhum guia continua sendo o template ==="
check "todo guia tem pelo menos 3 passos"          "0" \
  "$(for f in "$DIR"/*.html; do n=$(grep -c 'class="passo"' "$f"); [ "$n" -lt 3 ] && echo x; done | wc -l | tr -d ' ')"
check "nenhum passo se chama só 'Como usar'"       "0" \
  "$(grep -l '<div class="passo-titulo">Como usar</div>' "$DIR"/*.html 2>/dev/null | wc -l | tr -d ' ')"
# Contagem fixa envelhece: esta suíte já falhou sozinha quando os guias
# do ecossistema entraram. O que importa não é QUANTOS são — é que todo
# guia que existe esteja inteiro.
TOTAL="$(ls "$DIR"/*.html | wc -l | tr -d ' ')"
check "existe pelo menos os 33 do app"             "1" \
  "$(test "$TOTAL" -ge 33 && echo 1 || echo 0)"

echo ""
echo "=== O gerador não sobrescreve trabalho manual ==="
check "a guarda existe e é usada"                   "2" \
  "$(grep -c 'MARCAS_DE_TRABALHO_MANUAL' "$RAIZ/ferramentas/gerar-guias.js")"
check "e cobre as três marcações"                   "3" \
  "$(grep -oE "'(mapa-lista|secao-nota|class=\"secao\")'" "$RAIZ/ferramentas/gerar-guias.js" | sort -u | wc -l | tr -d ' ')"
check "o guia completo segue com as listas dele"    "1" \
  "$(test "$(grep -c 'mapa-lista' "$DIR/app-guia-completo.html")" -ge 5 && echo 1 || echo 0)"

echo ""
echo "=== O que o gerador NÃO pode tocar ==="
# É este script que garante que só quem está logado e tem permissão vê o
# guia. O template manda, em letras maiúsculas, nunca mexer nele.
check "TODO guia mantém a verificação de acesso"    "$TOTAL" \
  "$(grep -l 'TOKEN_STORAGE_KEY' "$DIR"/*.html | wc -l | tr -d ' ')"
check "e todos assinam com a família de ursos"      "$TOTAL" \
  "$(grep -l 'familia-ursos-guia.png' "$DIR"/*.html | wc -l | tr -d ' ')"

echo ""
echo "=== Cada guia tem a marca dele, e só dele ==="
# Os 33 abriam com a MESMA foto de 320px: nada dizia qual guia era. A
# foto virou assinatura do rodapé e cada área ganhou um traço próprio,
# desenhado em SVG dentro do HTML — zero arquivo novo num pacote que já
# tem 6,5 MB, e funciona sem internet.
check "todo guia tem marca"                         "$TOTAL" \
  "$(grep -l 'class=\"marca-svg\"' "$DIR"/*.html | wc -l | tr -d ' ')"
# A trava que importa: marca repetida traz de volta exatamente o
# problema que ela veio resolver.
check "nenhuma marca se repete entre guias"         "$TOTAL" \
  "$(for f in "$DIR"/*.html; do grep -oE '<svg class=\"marca-svg\".*</svg>' "$f" | md5sum; done | sort -u | wc -l | tr -d ' ')"
check "os ursos saíram do topo de todos"            "0" \
  "$(grep -l '<div class="bear-header">' "$DIR"/*.html 2>/dev/null | wc -l | tr -d ' ')"
# CSS de elemento que não existe mais é lixo — e foi justamente ele que
# fez esta trava falhar achando que a <div> ainda estava lá.
check "e a regra CSS morta saiu junto"              "0" \
  "$(grep -l '.bear-header {' "$DIR"/*.html 2>/dev/null | wc -l | tr -d ' ')"
check "e desceram pro rodapé"                       "$TOTAL" \
  "$(grep -l 'rodape-ursos' "$DIR"/*.html | wc -l | tr -d ' ')"

echo ""
echo "=== O ecossistema, não só o app ==="
# O pedido era "cobre cada área do software inteiro, o Polaris sabe todas
# as áreas do ecossistema" — não só as telas do aplicativo.
#
# Esta trava nomeava as seis áreas no texto e fixava o número 6 na conta.
# Bastou nascerem duas áreas novas (WhatsApp e Live Location) pra ela
# acusar falha num acerto — a conta media o passado, não a regra. Agora
# ela percorre a lista: cada área nomeada precisa do seu guia, e área
# nova entra acrescentando um nome aqui, não mudando um número.
AREAS_ECO="monitoramento bling-erp woocommerce producao jogos central-master whatsapp live-location"
SEM_GUIA=""
for A in $AREAS_ECO; do
  [ -f "$DIR/eco-$A.html" ] || SEM_GUIA="$SEM_GUIA $A"
done
check "toda área do ecossistema tem guia" "" "$(echo $SEM_GUIA)"
# E nenhum eco-*.html órfão, sem nome na lista acima: guia que existe em
# disco e ninguém declarou é guia que ninguém mantém.
ORFAO=""
for F in "$DIR"/eco-*.html; do
  N="$(basename "$F" .html)"; N="${N#eco-}"
  echo " $AREAS_ECO " | grep -q " $N " || ORFAO="$ORFAO $N"
done
check "e nenhum guia de área fora da lista" "" "$(echo $ORFAO)"

echo ""
echo "=== Conteúdo e config andam juntos ==="
# Guia sem entrada no config não abre pelo app; entrada sem guia abre 404.
check "todo slug do config tem arquivo"             "0" \
  "$(grep -oE "^    '[a-z0-9-]+'" "$RAIZ/POLARIS_GUIAS-para-o-config.php" | tr -d " '" \
     | while read s; do [ -f "$DIR/$s.html" ] || echo x; done | wc -l | tr -d ' ')"
check "todo arquivo tem entrada no config"          "0" \
  "$(for f in "$DIR"/*.html; do s=$(basename "$f" .html); \
     grep -q "^    '$s'" "$RAIZ/POLARIS_GUIAS-para-o-config.php" || echo x; done | wc -l | tr -d ' ')"
check "e todo arquivo tem conteúdo na tabela"       "0" \
  "$(POLARIS_RAIZ="$RAIZ" node "$RAIZ/ferramentas/gerar-guias.js" --conferir >/dev/null 2>&1; echo $?)"

echo ""
echo "=== Nada genérico ==="
# O dono disse com todas as letras: nada genérico. Eu tinha acabado de
# escrever "Menu → Versículo do dia." como um dos três passos daquele
# guia — o título repetido com uma seta na frente.
# A regra que sobrou é a que não dá falso positivo (a de "âncoras"
# acusava 32 dos 39 e foi descartada — o porquê está no conferidor).
check "nenhum passo é só caminho de menu, nem raso" "0" \
  "$(POLARIS_RAIZ="$RAIZ" node "$RAIZ/ferramentas/conferir-guias-genericos.js" >/dev/null 2>&1; echo $?)"

resumo "Conteúdo dos guias"
