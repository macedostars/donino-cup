#!/usr/bin/env bash
# Polaris Mart no app: vitrine e compra com o saldo do Polaris Bank.
#
# mart_catalogo e mart_comprar existiam e nenhuma tela do app os usava.
# Comprar DEBITA a carteira, então esta suíte guarda o que importa em tela de
# dinheiro:
#   - a única chamada de mart_comprar fica em pagar(), que só o botão do
#     passo "confirmar" aciona (com o valor escrito nele);
#   - enquanto paga, o botão trava: o servidor não tem chave de
#     idempotência, e duplo toque seriam duas compras;
#   - a conta de "quanto vai custar" não deixa pagar o que não pode;
#   - o servidor continua mandando: o que a tela mostra depois é o resultado
#     dele (saldo, estoque, pedido).
#
# Quatro camadas:
#  1. o item, o título e as chamadas;
#  2. a trava do pagamento (estrutura do código);
#  3. a conta de compra e o link do parceiro, extraídos do index-integrado.html
#     e executados no Node;
#  4. o polaris.php real: o que a tela lê em cada resposta (sucesso, saldo
#     insuficiente, afiliado, estoque).
#
# Uso: bash tests/mart_app_test.sh

source "$(dirname "${BASH_SOURCE[0]}")/lib.sh"
RAIZ="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
FONTE="$RAIZ/index-integrado.html"
VIEW="$(sed -n '/^function MartView/,/^}/p' "$FONTE")"

echo "=== O item, o título e as chamadas ==="
check "o item está no grupo Saldo"                "1" "$(grep -cE '\{ grupo: "saldo", Icon: [A-Za-z]+, nome: "Polaris Mart"' "$FONTE")"
check "o item abre a vista 'mart'"                "1" "$(grep -c 'nome: "Polaris Mart".*setVista("mart")' "$FONTE")"
check "a vista tem título e grupo no cabeçalho"   "1" "$(grep -c '^  mart: *\["Saldo", *"Polaris Mart"\],' "$FONTE")"
check "a vista é desenhada"                       "1" "$(grep -c 'vista === "mart" && <MartView' "$FONTE")"
check "a vitrine pede mart_catalogo (sem os ocultos)" "1" "$(echo "$VIEW" | grep -c 'acao: "mart_catalogo" }')"
check "mart_comprar saiu da lista de ações sem tela" "0" "$(grep -c '^mart_comprar$' "$RAIZ/tests/acoes-sem-tela.txt")"
check "lê o erro do servidor (não engole)"        "1" "$(echo "$VIEW" | grep -c 'return polarisJson(resp)')"
check "o saldo em real e o preço em real vêm do servidor" "0" "$(echo "$VIEW" | grep -c 'COTACAO_USD_BRL')"

echo ""
echo "=== A trava do pagamento ==="
check "mart_comprar é chamado em UM lugar"        "1" "$(echo "$VIEW" | grep -c 'acao: "mart_comprar"')"
check "esse lugar é dentro de pagar()"            "1" "$(echo "$VIEW" | sed -n '/const pagar = async () => {/,/^  };/p' | grep -c 'acao: "mart_comprar"')"
check "pagar() só roda no passo 'confirmar'"      "1" "$(echo "$VIEW" | sed -n '/const pagar = async () => {/,/^  };/p' | grep -c 'compra.passo !== "confirmar"')"
check "pagar() recusa chamada dupla (pagando)"    "1" "$(echo "$VIEW" | sed -n '/const pagar = async () => {/,/^  };/p' | grep -c 'if (pagando ||')"
check "pagar() é ligado a UM botão"               "1" "$(echo "$VIEW" | grep -c 'onClick={pagar}')"
check "o botão que paga diz o valor"              "1" "$(echo "$VIEW" | grep -c '"Confirmar pagamento de US\$ "')"
check "e trava enquanto paga"                     "1" "$(echo "$VIEW" | grep 'onClick={pagar}' | grep -c 'disabled={pagando}')"
check "o botão do passo 1 só avança, não paga"    "1" "$(echo "$VIEW" | grep 'Pagar com Saldo Polaris Bank' | grep -c 'passo: "confirmar"')"
check "o link do parceiro abre fora e sem opener" "1" "$(echo "$VIEW" | grep -c 'target="_blank" rel="noopener noreferrer"')"

echo ""
echo "=== A conta de compra e o link, extraídos do próprio arquivo ==="
SAIDA="$(FONTE="$FONTE" node - <<'JS'
const fs = require('fs');
const src = fs.readFileSync(process.env.FONTE, 'utf8');
const i = src.indexOf('function calcularCompra(produto, quantidade, saldoUsd) {');
const f = src.indexOf('function MartView', i);
if (i < 0 || f < 0) { console.log('SEM_LOGICA'); process.exit(0); }
const { calcularCompra: c, linkDoParceiro: l } = new Function(src.slice(i, f) + '\nreturn { calcularCompra, linkDoParceiro };')();
const curso = { id: 'curso', tipo: 'interno', preco_usd: 4.5, estoque: 12 };
const j = (o) => JSON.stringify([o.qtd, o.maxQtd, o.total, o.saldoDepois, o.falta, o.podePagar]);
console.log('um=' + j(c(curso, 1, 20.5)));
console.log('dois=' + j(c(curso, 2, 20.5)));
console.log('semSaldo=' + j(c(curso, 1, 3)));
console.log('saldoExato=' + j(c(curso, 1, 4.5)));
console.log('estoqueLimita=' + j(c({ ...curso, estoque: 3 }, 9, 100)));
console.log('tetoDe50=' + j(c({ ...curso, estoque: 99 }, 80, 1000)));
console.log('qtdZero=' + j(c(curso, 0, 20)));
console.log('qtdTexto=' + j(c(curso, 'abc', 20)));
console.log('esgotado=' + j(c({ ...curso, estoque: 0 }, 1, 20)));
console.log('afiliado=' + j(c({ ...curso, tipo: 'afiliado', estoque: 0 }, 1, 20)));
console.log('afiliadoComEstoque=' + j(c({ ...curso, tipo: 'afiliado', estoque: 50 }, 1, 100)));
console.log('arredonda=' + j(c({ ...curso, preco_usd: 0.1 }, 3, 1)));
console.log('nulo=' + j(c(null, 1, 10)));
console.log('link=' + l({ url_afiliado: 'https://loja.example/x' }));
console.log('linkHttp=[' + l({ url_afiliado: 'http://loja.example/x' }) + ']');
console.log('linkJs=[' + l({ url_afiliado: 'javascript:alert(1)' }) + ']');
console.log('linkVazio=[' + l({ url_afiliado: '' }) + ']');
console.log('linkNulo=[' + l(null) + ']');
JS
)"
check "a lógica existe no arquivo"                "sim" "$(echo "$SAIDA" | grep -q SEM_LOGICA && echo nao || echo sim)"
check "1 unidade com saldo: pode pagar"           'um=[1,12,4.5,16,0,true]' "$(echo "$SAIDA" | grep '^um=')"
check "2 unidades: total e saldo depois"          'dois=[2,12,9,11.5,0,true]' "$(echo "$SAIDA" | grep '^dois=')"
check "sem saldo: mostra quanto falta e não paga" 'semSaldo=[1,12,4.5,-1.5,1.5,false]' "$(echo "$SAIDA" | grep '^semSaldo=')"
check "saldo exato paga (fica zerado)"            'saldoExato=[1,12,4.5,0,0,true]' "$(echo "$SAIDA" | grep '^saldoExato=')"
check "o estoque limita a quantidade"             'estoqueLimita=[3,3,13.5,86.5,0,true]' "$(echo "$SAIDA" | grep '^estoqueLimita=')"
check "e há teto de 50 por compra (como no servidor)" 'tetoDe50=[50,50,225,775,0,true]' "$(echo "$SAIDA" | grep '^tetoDe50=')"
check "quantidade zero vira 1"                    'qtdZero=[1,12,4.5,15.5,0,true]' "$(echo "$SAIDA" | grep '^qtdZero=')"
check "quantidade em texto vira 1"                'qtdTexto=[1,12,4.5,15.5,0,true]' "$(echo "$SAIDA" | grep '^qtdTexto=')"
check "esgotado não paga"                         'esgotado=[1,0,4.5,15.5,0,false]' "$(echo "$SAIDA" | grep '^esgotado=')"
check "afiliado nunca paga com saldo"             'afiliado=[1,0,4.5,15.5,0,false]' "$(echo "$SAIDA" | grep '^afiliado=')"
check "afiliado com estoque cadastrado também não" 'afiliadoComEstoque=[1,0,4.5,95.5,0,false]' "$(echo "$SAIDA" | grep '^afiliadoComEstoque=')"
check "centavos não viram dízima"                 'arredonda=[3,12,0.3,0.7,0,true]' "$(echo "$SAIDA" | grep '^arredonda=')"
check "produto nulo não quebra e não paga"        'nulo=[1,0,0,10,0,false]' "$(echo "$SAIDA" | grep '^nulo=')"
check "link https do parceiro é aceito"           'link=https://loja.example/x' "$(echo "$SAIDA" | grep '^link=')"
check "link http é recusado"                      'linkHttp=[]' "$(echo "$SAIDA" | grep '^linkHttp=')"
check "link javascript: é recusado"               'linkJs=[]' "$(echo "$SAIDA" | grep '^linkJs=')"
check "link vazio e nulo não quebram"             '[] []' "$(echo "$SAIDA" | grep '^linkVazio=' | sed 's/linkVazio=//') $(echo "$SAIDA" | grep '^linkNulo=' | sed 's/linkNulo=//')"

echo ""
echo "=== O servidor de verdade: o que a tela lê em cada resposta ==="
subir_polaris 8891 || { echo "FALHA: fixture não subiu"; exit 1; }
trap derrubar_polaris EXIT
pg() { rm -f "$SEGREDOS/rate-limit.json"; polaris_post "$1" "$2"; }
campos() { php -r '$d=json_decode(stream_get_contents(STDIN),true); $o=[]; foreach (array_slice($argv,1) as $k) { $v=$d; foreach (explode(".",$k) as $p) $v=$v[$p] ?? null; $o[]=is_bool($v)?($v?"true":"false"):(is_array($v)?count($v):(string)$v);} echo implode("|",$o);' "$@"; }
estoque() { pg TOKEN_COMUM '{"acao":"mart_catalogo"}' | php -r '$d=json_decode(stream_get_contents(STDIN),true); foreach ($d["itens"] as $x) if ($x["id"]===$argv[1]) echo $x["estoque"];' "$1"; }

pg TOKEN_ADMIN '{"acao":"mart_salvar_produto","produto_id":"curso","nome":"Curso de Voz","preco_dolar":4.5,"estoque":3,"tipo":"interno","ativo":true}' > /dev/null
pg TOKEN_ADMIN '{"acao":"mart_salvar_produto","produto_id":"headset","nome":"Headset","preco_dolar":28.9,"tipo":"afiliado","url_afiliado":"https://loja.example/headset","ativo":true}' > /dev/null
pg TOKEN_ADMIN '{"acao":"adicionar_credito_extra","usuario":"comum","valor":10}' > /dev/null

V="$(pg TOKEN_COMUM '{"acao":"mart_catalogo"}')"
check "a vitrine traz o saldo em dólar e em real" "10|51" "$(echo "$V" | campos saldo_usd saldo_brl)"

echo "--- compra com sucesso"
R="$(pg TOKEN_COMUM '{"acao":"mart_comprar","produto_id":"curso","quantidade":2}')"
check "ok, produto e quantidade"                  "true|Curso de Voz|2" "$(echo "$R" | campos ok produto quantidade)"
check "total em dólar e em real vêm do servidor"  "9|45.9" "$(echo "$R" | campos total_usd total_brl)"
check "o saldo depois bate com a conta da tela"   "1" "$(echo "$R" | campos saldo_usd)"
check "traz o número do pedido"                   "sim" "$(echo "$R" | php -r '$d=json_decode(stream_get_contents(STDIN),true); echo strpos($d["pedido_id"] ?? "", "mart-") === 0 ? "sim" : "nao";')"
check "o estoque foi baixado (3 → 1)"             "1" "$(estoque curso)"

echo "--- saldo insuficiente (a tela mostra quanto falta)"
R="$(pg TOKEN_COMUM '{"acao":"mart_comprar","produto_id":"curso","quantidade":1}')"
check "recusa com a mensagem e quanto falta"      "false|Saldo insuficiente.|3.5" "$(echo "$R" | campos ok erro faltam_usd)"
check "o estoque voltou para a prateleira"        "1" "$(estoque curso)"
check "o saldo não mexeu"                         "1" "$(pg TOKEN_COMUM '{"acao":"mart_catalogo"}' | campos saldo_usd)"

echo "--- afiliado nunca debita"
R="$(pg TOKEN_COMUM '{"acao":"mart_comprar","produto_id":"headset","quantidade":1}')"
check "recusa e devolve o link do parceiro"       "false|afiliado|https://loja.example/headset" "$(echo "$R" | campos ok motivo url_afiliado)"
check "o saldo continua o mesmo"                  "1" "$(pg TOKEN_COMUM '{"acao":"mart_catalogo"}' | campos saldo_usd)"

echo "--- estoque e produto"
pg TOKEN_ADMIN '{"acao":"adicionar_credito_extra","usuario":"comum","valor":50}' > /dev/null
R="$(pg TOKEN_COMUM '{"acao":"mart_comprar","produto_id":"curso","quantidade":5}')"
check "pedir mais do que há: recusa com mensagem" "false" "$(echo "$R" | campo ok)"
check "e nada foi debitado"                       "51" "$(pg TOKEN_COMUM '{"acao":"mart_catalogo"}' | campos saldo_usd)"
check "produto que não existe"                    "false" "$(pg TOKEN_COMUM '{"acao":"mart_comprar","produto_id":"fantasma"}' | campo ok)"
check "sem dizer o produto"                       "Falta dizer qual produto." "$(pg TOKEN_COMUM '{"acao":"mart_comprar"}' | campo erro)"

echo "--- fica na auditoria e no extrato"
check "a compra aparece no extrato como SAIDA"    "SAIDA" "$(pg TOKEN_COMUM '{"acao":"meu_extrato","apenas":"SAIDA","limite":1}' | php -r '$d=json_decode(stream_get_contents(STDIN),true); echo $d["linhas"][0]["tipo"] ?? "";')"
check "e na auditoria"                            "1" "$(grep -c 'mart_compra' "$SEGREDOS/auditoria.json")"

resumo "Polaris Mart no app"
