#!/usr/bin/env bash
# Extrato no app: "onde foi meu dinheiro".
#
# meu_extrato devolvia o livro-caixa de cada pessoa (ENTRADA, SAIDA e CUSTO,
# com o saldo depois de cada linha) e nenhuma tela do app o mostrava: a
# carteira só se conferia por curl. O custo de IA e a recarga pendente NÃO
# mexem no saldo, e a tela precisa dizer isso em vez de inventar um "saldo
# depois" que não existe.
#
# Três camadas:
#  1. o item de menu, o título de tela e a chamada existem;
#  2. o texto do "saldo depois" e o sinal de cada tipo, extraídos do
#     index-integrado.html e executados no Node;
#  3. o polaris.php real, com livro-caixa de verdade (crédito e compra no
#     Mart): o saldo em real vem do servidor (a cotação mora num lugar só),
#     o filtro por tipo funciona e cada pessoa só vê o próprio.
#
# Uso: bash tests/extrato_app_test.sh

source "$(dirname "${BASH_SOURCE[0]}")/lib.sh"
RAIZ="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
FONTE="$RAIZ/index-integrado.html"

echo "=== O item, o título e a chamada ==="
check "o item está no grupo Saldo, com nome que não começa com 'Meu'" "1" \
  "$(grep -cE '\{ grupo: "saldo", Icon: [A-Za-z]+, nome: "Extrato"' "$FONTE")"
check "o item abre a vista 'extrato'"            "1" "$(grep -c 'nome: "Extrato".*setVista("extrato")' "$FONTE")"
check "a vista tem título e grupo no cabeçalho"  "1" "$(grep -c '^  extrato: *\["Saldo", *"Extrato"\],' "$FONTE")"
check "a vista é desenhada"                      "1" "$(grep -c 'vista === "extrato" && <ExtratoView' "$FONTE")"
check "a tela pede meu_extrato, filtrando por tipo" "1" "$(sed -n '/^function ExtratoView/,/^}/p' "$FONTE" | grep -c 'acao: "meu_extrato", limite: 100')"
check "e lê o erro do servidor (não engole)"     "1" "$(sed -n '/^function ExtratoView/,/^}/p' "$FONTE" | grep -c 'await polarisJson(resp)')"
check "o saldo em real não é calculado na tela"  "0" "$(sed -n '/^function ExtratoView/,/^}/p' "$FONTE" | grep -c 'COTACAO_USD_BRL')"

echo ""
echo "=== A lógica da tela, extraída do próprio arquivo ==="
SAIDA="$(FONTE="$FONTE" node - <<'JS'
const fs = require('fs');
const src = fs.readFileSync(process.env.FONTE, 'utf8');
const i = src.indexOf('function textoSaldoDepois(l) {');
const f = src.indexOf('const ROTULO_LANCAMENTO', i);
if (i < 0 || f < 0) { console.log('SEM_LOGICA'); process.exit(0); }
const { textoSaldoDepois: t, sinalDoLancamento: s } = new Function(src.slice(i, f) + '\nreturn { textoSaldoDepois, sinalDoLancamento };')();
console.log('saida=' + t({ afeta_saldo: true, saldo_depois_usd: 15.5, status: 'APROVADO' }));
console.log('zero=' + t({ afeta_saldo: true, saldo_depois_usd: 0, status: 'APROVADO' }));
console.log('pendente=' + t({ afeta_saldo: false, saldo_depois_usd: null, status: 'PENDENTE' }));
console.log('custo=' + t({ afeta_saldo: false, saldo_depois_usd: null, status: 'APROVADO' }));
console.log('semSaldoMasAfeta=' + t({ afeta_saldo: true, saldo_depois_usd: null, status: 'APROVADO' }));
console.log('nulo=' + t(null));
console.log('sinais=' + s('ENTRADA') + s('SAIDA') + s('CUSTO'));
JS
)"
check "a lógica existe no arquivo"            "sim" "$(echo "$SAIDA" | grep -q SEM_LOGICA && echo nao || echo sim)"
check "lançamento que mexe no saldo mostra o saldo depois" "saida=saldo depois US\$ 15.50" "$(echo "$SAIDA" | grep '^saida=')"
check "saldo depois igual a zero é mostrado (não some)" "zero=saldo depois US\$ 0.00" "$(echo "$SAIDA" | grep '^zero=')"
check "recarga pendente: 'ainda não entrou no saldo'" "pendente=ainda não entrou no saldo" "$(echo "$SAIDA" | grep '^pendente=')"
check "custo de IA: 'não mexeu no saldo'"      "custo=não mexeu no saldo" "$(echo "$SAIDA" | grep '^custo=')"
check "afeta saldo mas sem valor: não inventa" "semSaldoMasAfeta=não mexeu no saldo" "$(echo "$SAIDA" | grep '^semSaldoMasAfeta=')"
check "linha nula não quebra"                  "nulo=não mexeu no saldo" "$(echo "$SAIDA" | grep '^nulo=')"
check "entrada é +, saída e custo são −"       "sinais=+−−" "$(echo "$SAIDA" | grep '^sinais=')"

echo ""
echo "=== O servidor de verdade, com livro-caixa de verdade ==="
subir_polaris 8890 || { echo "FALHA: fixture não subiu"; exit 1; }
trap derrubar_polaris EXIT
pg() { rm -f "$SEGREDOS/rate-limit.json"; polaris_post "$1" "$2"; }
campos() { php -r '$d=json_decode(stream_get_contents(STDIN),true); $o=[]; foreach (array_slice($argv,1) as $k) { $v=$d; foreach (explode(".",$k) as $p) $v=$v[$p] ?? null; $o[]=is_bool($v)?($v?"true":"false"):(is_array($v)?count($v):(string)$v);} echo implode("|",$o);' "$@"; }
tipos() { php -r '$d=json_decode(stream_get_contents(STDIN),true); echo implode(",", array_column($d["linhas"] ?? [], "tipo"));'; }

pg TOKEN_ADMIN '{"acao":"mart_salvar_produto","produto_id":"curso","nome":"Curso","preco_dolar":4.5,"estoque":9,"tipo":"interno","ativo":true}' > /dev/null
pg TOKEN_ADMIN '{"acao":"adicionar_credito_extra","usuario":"comum","valor":20}' > /dev/null
pg TOKEN_COMUM '{"acao":"mart_comprar","produto_id":"curso","quantidade":1}' > /dev/null

R="$(pg TOKEN_COMUM '{"acao":"meu_extrato","limite":100}')"
check "ok, de quem e o saldo em dólar"   "true|comum|15.5" "$(echo "$R" | campos ok usuario_id saldo_usd)"
check "o saldo em real vem do servidor (15,50 × 5,10)" "79.05" "$(echo "$R" | campos saldo_brl)"
check "duas linhas, mais recente primeiro (saída, entrada)" "SAIDA,ENTRADA" "$(echo "$R" | tipos)"
check "a saída diz o saldo depois (15,50)" "15.5" "$(echo "$R" | php -r '$d=json_decode(stream_get_contents(STDIN),true); echo $d["linhas"][0]["saldo_depois_usd"];')"
check "cada linha traz o valor em real calculado" "22.95" "$(echo "$R" | php -r '$d=json_decode(stream_get_contents(STDIN),true); echo $d["linhas"][0]["valor_brl"];')"
check "filtro ENTRADA"  "ENTRADA" "$(pg TOKEN_COMUM '{"acao":"meu_extrato","apenas":"ENTRADA"}' | tipos)"
check "filtro SAIDA"    "SAIDA"   "$(pg TOKEN_COMUM '{"acao":"meu_extrato","apenas":"SAIDA"}' | tipos)"
check "filtro CUSTO (nenhum ainda): lista vazia, não erro" "true|0" "$(pg TOKEN_COMUM '{"acao":"meu_extrato","apenas":"CUSTO"}' | campos ok linhas)"
check "filtro inventado é ignorado (vem tudo)" "SAIDA,ENTRADA" "$(pg TOKEN_COMUM '{"acao":"meu_extrato","apenas":"QUALQUER"}' | tipos)"
check "o limite corta a lista" "1" "$(pg TOKEN_COMUM '{"acao":"meu_extrato","limite":1}' | campos linhas)"
check "pessoa sem lançamentos: saldo zero e lista vazia" "true|0|0" "$(pg TOKEN_MASTER '{"acao":"meu_extrato"}' | campos ok saldo_usd linhas)"
check "pedir o extrato de outra pessoa não funciona para quem não é admin" "comum" "$(pg TOKEN_COMUM '{"acao":"meu_extrato","usuario_id":"gestor"}' | campo usuario_id)"

resumo "Extrato no app"
