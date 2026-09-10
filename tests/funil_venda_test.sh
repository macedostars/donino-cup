#!/usr/bin/env bash
# O funil de venda tem que subir junto com o app.
#
# planos.html, cadastro.php, checkout_self_service.php e a pasta termos/
# existiam no repositório e ficavam de fora de TODO pacote de implantação.
# A cada versão o app subia e a porta de entrada do cliente não — o estado
# desses arquivos no servidor era simplesmente desconhecido. Não havia
# caminho confiável entre "o cliente quer comprar" e "o cliente é usuário".
#
# Não era erro de código: era um vazio no processo, e vazio no processo não
# quebra teste nenhum até alguém tentar vender. Esta suíte fecha isso.
#
# Uso: bash tests/funil_venda_test.sh

source "$(dirname "${BASH_SOURCE[0]}")/lib.sh"
RAIZ="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
MONTADOR="$RAIZ/ferramentas/montar-pacote.js"

echo "=== Os quatro arquivos do funil estão no montador ==="
for arq in planos.html cadastro.php checkout_self_service.php termos/index.html; do
  check "$arq no pacote" "1" "$(grep -cE "^ *\\['$arq', *'" "$MONTADOR")"
done

echo ""
echo "=== E existem mesmo no repositório ==="
for arq in planos.html cadastro.php checkout_self_service.php termos/index.html; do
  check "$arq existe" "sim" "$([ -f "$RAIZ/$arq" ] && echo sim || echo nao)"
done

echo ""
echo "=== O montador realmente os copia ==="
SAIDA="$(mktemp -d)"
node "$MONTADOR" teste "$SAIDA" > /dev/null 2>&1
for arq in planos.html cadastro.php api/checkout_self_service.php termos/index.html; do
  check "saiu no pacote: $arq" "sim" "$([ -f "$SAIDA/pacote/$arq" ] && echo sim || echo nao)"
done
rm -rf "$SAIDA"

echo ""
echo "=== Depois de pagar, o cliente entra em algo que existe ==="
# O botão "Entrar no Polaris" que aparece DEPOIS da compra apontava para
# /index-integrado.html — que é o JSX de origem, artefato de build que
# nunca é implantado. O cliente pagava e caía num 404. É o pior lugar
# possível para um link quebrado.
check "não aponta para o JSX de origem" "0" "$(grep -c 'href="/index-integrado.html"' "$RAIZ/planos.html")"
check "aponta para o compilado"         "1" "$(grep -c 'href="/index.html"' "$RAIZ/planos.html")"
# E o alvo do link tem que ser algo que o montador de fato entrega.
check "e o index.html vai no pacote"    "1" "$(grep -c "\['index.html'," "$MONTADOR")"

resumo "Funil de venda"
