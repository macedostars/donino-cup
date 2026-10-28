#!/usr/bin/env bash
# Mart · Catálogo na Central Master.
#
# mart_salvar_produto existia no backend e nenhuma tela o chamava: o catálogo
# só mudava por curl. E mart_catalogo só devolvia produto ATIVO e sem o tipo,
# então nem uma tela de cadastro teria como listar o que a vitrine esconde,
# nem uma vitrine saberia se o botão é "Comprar" (saldo) ou "Ver na loja do
# parceiro" (afiliado).
#
# Três camadas:
#  1. a aba existe e chama as duas ações (que saem da lista sem tela);
#  2. a validação da tela, extraída do index-integrado.html e executada no
#     Node, igual à regra do servidor;
#  3. o servidor de verdade (polaris.php real): cadastrar, editar, ocultar,
#     o que cada perfil enxerga, e que o servidor continua recusando o que a
#     tela já barra.
#
# Uso: bash tests/mart_catalogo_central_test.sh

source "$(dirname "${BASH_SOURCE[0]}")/lib.sh"
RAIZ="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
FONTE="$RAIZ/index-integrado.html"

echo "=== A aba existe e chama as ações ==="
check "a aba está registrada na Central Master" "1" "$(grep -c 'key: "martCatalogo"' "$FONTE")"
check "a tela chama mart_catalogo (com os ocultos)" "1" "$(grep -c 'acao: "mart_catalogo", incluir_inativos: true' "$FONTE")"
check "a tela chama mart_salvar_produto"        "1" "$(grep -c 'acao: "mart_salvar_produto"' "$FONTE")"
check "mart_catalogo saiu da lista sem tela"     "0" "$(grep -c '^mart_catalogo$' "$RAIZ/tests/acoes-sem-tela.txt")"
check "mart_salvar_produto saiu da lista sem tela" "0" "$(grep -c '^mart_salvar_produto$' "$RAIZ/tests/acoes-sem-tela.txt")"
check "a tela lê o erro do servidor (não engole)" "1" "$(sed -n '/^function MartCatalogoView/,/^}/p' "$FONTE" | grep -c 'return polarisJson(resp)')"

echo ""
echo "=== A validação da tela, extraída do próprio arquivo ==="
SAIDA="$(FONTE="$FONTE" node - <<'JS'
const fs = require('fs');
const src = fs.readFileSync(process.env.FONTE, 'utf8');
const i = src.indexOf('function validarProdutoMart(f) {');
const f = src.indexOf('const PRODUTO_MART_VAZIO', i);
if (i < 0 || f < 0) { console.log('SEM_LOGICA'); process.exit(0); }
const { validarProdutoMart } = new Function(src.slice(i, f) + '\nreturn { validarProdutoMart };')();
const ok = { id: 'curso-1', nome: 'Curso', preco: '4,50', tipo: 'interno', url: '' };
const k = (o) => JSON.stringify(Object.keys(validarProdutoMart(o).erros).sort());
console.log('ok=' + k(ok) + ' preco=' + validarProdutoMart(ok).preco);
console.log('semNome=' + k({ ...ok, nome: '  ' }));
console.log('semId=' + k({ ...ok, id: '' }));
console.log('idComEspaco=' + k({ ...ok, id: 'meu curso' }));
console.log('precoZero=' + k({ ...ok, preco: '0' }));
console.log('precoTexto=' + k({ ...ok, preco: 'abc' }));
console.log('precoNegativo=' + k({ ...ok, preco: '-3' }));
console.log('precoPonto=' + validarProdutoMart({ ...ok, preco: '12.5' }).preco);
console.log('afiliadoSemLink=' + k({ ...ok, tipo: 'afiliado', url: '' }));
console.log('afiliadoHttp=' + k({ ...ok, tipo: 'afiliado', url: 'http://loja.example/x' }));
console.log('afiliadoHttps=' + k({ ...ok, tipo: 'afiliado', url: 'https://loja.example/x' }));
console.log('internoIgnoraLink=' + k({ ...ok, tipo: 'interno', url: 'lixo' }));
console.log('nulo=' + k(null));
JS
)"
check "a lógica existe no arquivo"            "sim" "$(echo "$SAIDA" | grep -q SEM_LOGICA && echo nao || echo sim)"
check "produto válido: sem erro, preço 4.5"   'ok=[] preco=4.5' "$(echo "$SAIDA" | grep '^ok=')"
check "sem nome: erro de nome"                'semNome=["nome"]' "$(echo "$SAIDA" | grep '^semNome=')"
check "sem id: erro de nome (id e nome juntos)" 'semId=["nome"]' "$(echo "$SAIDA" | grep '^semId=')"
check "id com espaço: erro de id"             'idComEspaco=["id"]' "$(echo "$SAIDA" | grep '^idComEspaco=')"
check "preço zero: erro de preço"             'precoZero=["preco"]' "$(echo "$SAIDA" | grep '^precoZero=')"
check "preço em texto: erro de preço"         'precoTexto=["preco"]' "$(echo "$SAIDA" | grep '^precoTexto=')"
check "preço negativo: erro de preço"         'precoNegativo=["preco"]' "$(echo "$SAIDA" | grep '^precoNegativo=')"
check "preço com ponto decimal é aceito"      'precoPonto=12.5' "$(echo "$SAIDA" | grep '^precoPonto=')"
check "afiliado sem link: erro de link"       'afiliadoSemLink=["url"]' "$(echo "$SAIDA" | grep '^afiliadoSemLink=')"
check "afiliado com http: erro de link"       'afiliadoHttp=["url"]' "$(echo "$SAIDA" | grep '^afiliadoHttp=')"
check "afiliado com https: aceito"            'afiliadoHttps=[]' "$(echo "$SAIDA" | grep '^afiliadoHttps=')"
check "interno não exige link"                'internoIgnoraLink=[]' "$(echo "$SAIDA" | grep '^internoIgnoraLink=')"
check "formulário nulo não quebra"            'nulo=["nome","preco"]' "$(echo "$SAIDA" | grep '^nulo=')"

echo ""
echo "=== O servidor de verdade ==="
subir_polaris 8898 || { echo "FALHA: fixture não subiu"; exit 1; }
trap derrubar_polaris EXIT
pg() { rm -f "$SEGREDOS/rate-limit.json"; polaris_post "$1" "$2"; }
n_itens() { php -r '$d=json_decode(stream_get_contents(STDIN),true); echo count($d["itens"] ?? []);'; }
ids() { php -r '$d=json_decode(stream_get_contents(STDIN),true); $i=array_column($d["itens"] ?? [], "id"); sort($i); echo implode(",", $i);'; }
item() { php -r '$d=json_decode(stream_get_contents(STDIN),true); foreach ($d["itens"] ?? [] as $x) if ($x["id"]===$argv[1]) echo $x[$argv[2]] === true ? "true" : ($x[$argv[2]] === false ? "false" : $x[$argv[2]]);' "$1" "$2"; }

check "cadastra um produto interno" "true" "$(pg TOKEN_ADMIN '{"acao":"mart_salvar_produto","produto_id":"curso-voz","nome":"Curso de Voz","preco_dolar":4.5,"estoque":12,"tipo":"interno","descricao":"Créditos de voz","ativo":true}' | campo ok)"
check "cadastra um produto de afiliado (estoque vem 0)" "true" "$(pg TOKEN_ADMIN '{"acao":"mart_salvar_produto","produto_id":"headset","nome":"Headset do parceiro","preco_dolar":28.9,"estoque":99,"tipo":"afiliado","url_afiliado":"https://loja.example/headset","ativo":true}' | campo ok)"
check "cadastra um produto oculto" "true" "$(pg TOKEN_ADMIN '{"acao":"mart_salvar_produto","produto_id":"antigo","nome":"Kit antigo","preco_dolar":1,"estoque":3,"tipo":"interno","ativo":false}' | campo ok)"

VITRINE="$(pg TOKEN_COMUM '{"acao":"mart_catalogo"}')"
check "a vitrine (comum) mostra só os ativos" "curso-voz,headset" "$(echo "$VITRINE" | ids)"
check "a vitrine traz o tipo de cada produto" "interno afiliado" "$(echo "$VITRINE" | item curso-voz tipo) $(echo "$VITRINE" | item headset tipo)"
check "o afiliado traz o link do parceiro"    "https://loja.example/headset" "$(echo "$VITRINE" | item headset url_afiliado)"
check "o interno não traz link"               "" "$(echo "$VITRINE" | item curso-voz url_afiliado)"
check "estoque de afiliado ficou 0 (mesmo mandando 99)" "0" "$(echo "$VITRINE" | item headset estoque)"
check "o preço em real vem calculado pelo servidor" "sim" "$(echo "$VITRINE" | php -r '$d=json_decode(stream_get_contents(STDIN),true); $x=$d["itens"][0]; echo ($x["preco_brl"] > $x["preco_usd"]) ? "sim" : "nao";')"
check "comum pedindo os ocultos NÃO os recebe" "curso-voz,headset" "$(pg TOKEN_COMUM '{"acao":"mart_catalogo","incluir_inativos":true}' | ids)"
check "admin sem pedir os ocultos: vitrine de sempre" "curso-voz,headset" "$(pg TOKEN_ADMIN '{"acao":"mart_catalogo"}' | ids)"
CENTRAL="$(pg TOKEN_MASTER '{"acao":"mart_catalogo","incluir_inativos":true}')"
check "master pedindo os ocultos recebe os 3" "antigo,curso-voz,headset" "$(echo "$CENTRAL" | ids)"
check "o oculto vem marcado ativo=false"      "false" "$(echo "$CENTRAL" | item antigo ativo)"

echo ""
echo "--- editar e reativar"
check "edita o preço do curso" "true" "$(pg TOKEN_MASTER '{"acao":"mart_salvar_produto","produto_id":"curso-voz","nome":"Curso de Voz","preco_dolar":5.25,"estoque":10,"tipo":"interno","ativo":true}' | campo ok)"
check "o preço novo aparece" "5.25" "$(pg TOKEN_COMUM '{"acao":"mart_catalogo"}' | item curso-voz preco_usd)"
check "reativa o produto oculto" "true" "$(pg TOKEN_MASTER '{"acao":"mart_salvar_produto","produto_id":"antigo","nome":"Kit antigo","preco_dolar":1,"estoque":3,"tipo":"interno","ativo":true}' | campo ok)"
check "agora ele está na vitrine" "antigo,curso-voz,headset" "$(pg TOKEN_COMUM '{"acao":"mart_catalogo"}' | ids)"

echo ""
echo "--- o servidor recusa o que a tela já barra"
check "preço zero"          "O preço tem que ser maior que zero." "$(pg TOKEN_MASTER '{"acao":"mart_salvar_produto","produto_id":"x","nome":"X","preco_dolar":0,"tipo":"interno"}' | campo erro)"
check "afiliado com http"   "Produto de afiliado precisa de url_afiliado começando com https://" "$(pg TOKEN_MASTER '{"acao":"mart_salvar_produto","produto_id":"x","nome":"X","preco_dolar":2,"tipo":"afiliado","url_afiliado":"http://x.example"}' | campo erro)"
check "tipo inventado"      "Tipo tem que ser 'interno' ou 'afiliado'." "$(pg TOKEN_MASTER '{"acao":"mart_salvar_produto","produto_id":"x","nome":"X","preco_dolar":2,"tipo":"dropship"}' | campo erro)"
check "sem nome"            "Produto precisa de id e nome." "$(pg TOKEN_MASTER '{"acao":"mart_salvar_produto","produto_id":"x","nome":"","preco_dolar":2,"tipo":"interno"}' | campo erro)"
check "nada disso entrou no catálogo" "antigo,curso-voz,headset" "$(pg TOKEN_MASTER '{"acao":"mart_catalogo","incluir_inativos":true}' | ids)"

echo ""
echo "--- quem não é admin não cadastra"
SEM="$(pg TOKEN_COMUM '{"acao":"mart_salvar_produto","produto_id":"invasor","nome":"Invasor","preco_dolar":1,"tipo":"interno","estoque":1}')"
check "usuário comum não recebe ok" "nao" "$(echo "$SEM" | php -r '$d=json_decode(stream_get_contents(STDIN),true); echo !empty($d["ok"]) ? "sim" : "nao";')"
check "e o produto não existe"      "antigo,curso-voz,headset" "$(pg TOKEN_MASTER '{"acao":"mart_catalogo","incluir_inativos":true}' | ids)"

echo ""
echo "--- fica na auditoria"
AUD="$(cat "$SEGREDOS/auditoria.json" 2>/dev/null)"
check "o cadastro do afiliado registra tipo e link do parceiro" "1" "$(echo "$AUD" | grep -c "Produto 'headset' (Headset do parceiro), tipo afiliado")"

resumo "Mart · Catálogo na Central Master"
