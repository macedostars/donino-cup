#!/usr/bin/env bash
# A porta de entrada do funil tem que existir em algum lugar.
#
# O funil de venda já sobe no pacote desde a v16: planos.html, cadastro.php,
# checkout_self_service.php e termos/. Só que ele começa em planos.html — e
# a página que traz a pessoa ATÉ planos.html, a landing aprovada, não estava
# em repositório nenhum. Vivia num zip de materiais de agosto. Quem quisesse
# publicar a landing teria que achar o zip.
#
# Junto vinha um problema pior e invisível: os CTAs dela eram href="#". A
# página inteira levava a lugar nenhum. Uma landing sem link para o funil não
# é o começo do funil — é uma folha solta.
#
# Uso: bash tests/landing_test.sh

source "$(dirname "${BASH_SOURCE[0]}")/lib.sh"
RAIZ="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
MONTADOR="$RAIZ/ferramentas/montar-pacote.js"
LANDING="$RAIZ/landing.html"

echo "=== A landing existe no repositório ==="
check "landing.html existe" "sim" "$([ -f "$LANDING" ] && echo sim || echo nao)"
for img in logo urso-hero urso-seguranca urso-suporte; do
  check "landing/$img.png existe" "sim" "$([ -f "$RAIZ/landing/$img.png" ] && echo sim || echo nao)"
done

echo ""
echo "=== E leva a algum lugar: nenhum CTA morto ==="
check 'nenhum href="#"'          "0" "$(grep -c 'href="#"' "$LANDING")"
check "leva ao cadastro grátis"  "1" "$(grep -c 'href="/cadastro.php"' "$LANDING")"
check "leva aos planos pagos"    "1" "$(grep -c 'href="/planos.html"' "$LANDING")"
check "leva ao termo de uso"     "2" "$(grep -o 'href="/termos"' "$LANDING" | wc -l | tr -d ' ')"

echo ""
echo "=== Os destinos existem mesmo ==="
for arq in cadastro.php planos.html termos/index.html; do
  check "$arq existe no repositório" "sim" "$([ -f "$RAIZ/$arq" ] && echo sim || echo nao)"
done

echo ""
echo "=== Nada de imagem embutida em base64 ==="
# As quatro imagens vinham dentro do HTML: 2,7 MB de página, com fotos de
# 539 a 722px de largura exibidas a 100-150px pelo CSS. Nada disso era
# cacheável e tudo era baixado antes do primeiro texto aparecer.
check "sem data:image no HTML" "0" "$(grep -c 'data:image' "$LANDING")"
PESO_HTML=$(wc -c < "$LANDING")
check "HTML abaixo de 40 KB" "sim" "$([ "$PESO_HTML" -lt 40960 ] && echo sim || echo nao)"
PESO_TOTAL=$(( PESO_HTML + $(cat "$RAIZ"/landing/*.png | wc -c) ))
check "página inteira abaixo de 400 KB" "sim" "$([ "$PESO_TOTAL" -lt 409600 ] && echo sim || echo nao)"

echo ""
echo "=== Toda imagem que ela pede existe ==="
while read -r img; do
  check "existe: $img" "sim" "$([ -f "$RAIZ/$img" ] && echo sim || echo nao)"
done < <(grep -o '<img[^>]*src="[^"]*"' "$LANDING" | sed 's/.*src="//; s/"//')

echo ""
echo "=== O preço na landing é o mesmo do polaris.php ==="
# A tabela de preços da landing é texto fixo. O preço de verdade mora em
# $PLANOS_PRECOS_BRL. Duas fontes que precisam concordar e ninguém conferia:
# baixar o preço no código e esquecer a landing é propaganda enganosa.
for plano in pro:39,90 plus:84,90 premium:139,90; do
  nome="${plano%%:*}"; valor="${plano##*:}"
  no_php=$(grep -A4 "PLANOS_PRECOS_BRL = \[" "$RAIZ/polaris.php" | grep "'$nome'" | grep -o "[0-9]\+\.[0-9]\+" | tr '.' ',')
  check "$nome: polaris.php diz $valor"  "$valor" "$no_php"
  check "$nome: landing diz o mesmo"     "1"      "$(grep -c "R\$$valor/mês" "$LANDING")"
done

echo ""
echo "=== E sobe junto com o resto ==="
check "landing.html no montador" "1" "$(grep -cE "^ *\\['landing.html', *'" "$MONTADOR")"
for img in logo urso-hero urso-seguranca urso-suporte; do
  check "landing/$img.png no montador" "1" "$(grep -cE "^ *\\['landing/$img.png', *'" "$MONTADOR")"
done

SAIDA="$(mktemp -d)"
node "$MONTADOR" teste "$SAIDA" > /dev/null 2>&1
check "saiu no pacote: landing.html" "sim" "$([ -f "$SAIDA/pacote/landing.html" ] && echo sim || echo nao)"
for img in logo urso-hero urso-seguranca urso-suporte; do
  check "saiu no pacote: landing/$img.png" "sim" "$([ -f "$SAIDA/pacote/landing/$img.png" ] && echo sim || echo nao)"
done
rm -rf "$SAIDA"

echo ""
echo "=== O montador RECUSA uma landing com link morto ==="
# Mesma disciplina do resto do montador: ele já se recusa a fechar com
# dependência faltando. Link morto no funil é a mesma classe de defeito.
CLONE="$(mktemp -d)"
cp -r "$RAIZ"/. "$CLONE/" 2>/dev/null
sed -i 's|href="/cadastro.php"|href="#"|' "$CLONE/landing.html"
SAIDA2="$(mktemp -d)"
POLARIS_RAIZ="$CLONE" node "$MONTADOR" teste "$SAIDA2" > /dev/null 2>&1
check "recusou montar (código de saída 1)" "1" "$?"
rm -rf "$CLONE" "$SAIDA2"

resumo "Landing — a porta de entrada do funil"
