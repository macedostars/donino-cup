#!/usr/bin/env bash
# O preço em real tem que chegar na tela.
#
# O backend calculava certo e mandava certo: a ação 'meu_plano' junta
# preco_brl em cada plano, vindo de $PLANOS_PRECOS_BRL. A tela "Meu plano"
# recebia esse campo e simplesmente não o desenhava. A pessoa via o nome do
# plano, via o limite diário em dólar de custo de API — e não via em nenhum
# lugar quanto ela paga por mês. Ficou aberto desde agosto.
#
# Uso: bash tests/preco_plano_test.sh

source "$(dirname "${BASH_SOURCE[0]}")/lib.sh"
RAIZ="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
FONTE="$RAIZ/index-integrado.html"

echo "=== O backend manda o preço ==="
subir_polaris 8831 || { echo "FALHA: fixture não subiu"; exit 1; }
trap derrubar_polaris EXIT

RESP="$(polaris_post TOKEN_COMUM '{"acao":"meu_plano"}')"
check "responde a meu_plano" "pro" "$(echo "$RESP" | campo plano)"
for plano in pro:39.9 plus:84.9 premium:139.9; do
  nome="${plano%%:*}"; valor="${plano##*:}"
  obtido="$(echo "$RESP" | php -r '$d=json_decode(stream_get_contents(STDIN),true);
            echo $d["planos_disponiveis"][$argv[1]]["preco_brl"] ?? "AUSENTE";' "$nome")"
  check "preco_brl de $nome" "$valor" "$obtido"
done
# O free não tem preço na tabela — e isso é correto, ele é gratuito. O que
# não pode é a tela tratar "sem preço" como "dado faltando".
tem_free="$(echo "$RESP" | php -r '$d=json_decode(stream_get_contents(STDIN),true);
            echo array_key_exists("free",$d["planos_disponiveis"]??[]) ? "sim" : "nao";')"
check "o free existe na lista" "sim" "$tem_free"

echo ""
echo "=== E a tela desenha ==="
check "existe a função que lê o preço" "1" "$(grep -c 'const precoDoPlano = ' "$FONTE")"
# duas vezes: uma testa se há preço, outra desenha o valor
check "o plano atual lê o preço"       "2" "$(grep -c 'precoDoPlano(meuPlano, meuPlano.plano)' "$FONTE")"
check "cada plano da lista lê o preço" "1" "$(grep -c 'infoPlano.preco_brl' "$FONTE")"
echo "  --- e os dois passam pelo formatador de moeda, não por toFixed"
check "moeda no plano atual"           "1" "$(grep -c 'fmtBRL(precoDoPlano(meuPlano, meuPlano.plano))' "$FONTE")"
check "moeda em cada plano da lista"   "1" "$(grep -c 'fmtBRL(Number(infoPlano.preco_brl))' "$FONTE")"
# grep cru contaria também a linha de comentário que explica a decisão;
# aqui interessa só o que é desenhado.
SEM_CUSTO=$(grep 'Sem custo mensal' "$FONTE" | grep -vc '^\s*//')
check "plano sem preço não vira travessão" "2" "$SEM_CUSTO"

echo ""
echo "=== O compilado carrega o que o fonte escreveu ==="
# index.html é gerado; se o build não rodou, a correção não existe no que sobe.
check "precoDoPlano no compilado" "sim" "$(grep -q 'precoDoPlano' "$RAIZ/index.html" && echo sim || echo nao)"

echo ""
echo "=== As três cópias do preço concordam entre si ==="
# O preço aparece em três lugares: $PLANOS_PRECOS_BRL (a fonte), o
# PROXIMO_PLANO_UPGRADE do front (usado no convite de upgrade) e a tabela
# da landing. Baixar o preço num lugar e esquecer os outros dois é o tipo
# de divergência que só aparece quando o cliente reclama da cobrança.
for plano in pro:39.90:39,90 plus:84.90:84,90 premium:139.90:139,90; do
  nome="$(echo "$plano" | cut -d: -f1)"
  ponto="$(echo "$plano" | cut -d: -f2)"
  virgula="$(echo "$plano" | cut -d: -f3)"
  no_php=$(grep -A4 "PLANOS_PRECOS_BRL = \[" "$RAIZ/polaris.php" | grep "'$nome'" | grep -o "[0-9]\+\.[0-9]\+")
  check "polaris.php: $nome"  "$ponto"   "$no_php"
  no_front=$(grep -A4 'const PROXIMO_PLANO_UPGRADE' "$FONTE" | grep "id: \"$nome\"" | grep -o "preco: [0-9.]*" | grep -o "[0-9.]*")
  check "front (upgrade): $nome" "$ponto" "$no_front"
  check "landing: $nome"      "1"        "$(grep -c "R\$$virgula/mês" "$RAIZ/landing.html")"
done

resumo "Preço do plano na tela"
