#!/usr/bin/env bash
# Extrato por pessoa na Central Master.
#
# meu_extrato já aceitava o admin pedindo o livro-caixa de outra pessoa e já
# sabia conferir a própria integridade, mas nenhuma tela o fazia. E ler o
# dinheiro de OUTRA pessoa não deixava rastro nenhum na auditoria.
#
# Três camadas:
#  1. a aba existe e chama as ações certas (e meu_extrato sai da lista de
#     ações sem tela);
#  2. a leitura da conferência, extraída do index-integrado.html e executada
#     no Node: o que a tela diz quando o livro está bom, quando a cadeia de
#     selos quebra e quando o saldo não bate;
#  3. o polaris.php real, com livro-caixa de verdade (crédito e compra no
#     Mart): o que o admin lê, que a leitura de outra pessoa fica na
#     auditoria, que quem não é admin não lê a conta alheia, e que adulterar
#     o arquivo é acusado na linha certa.
#
# Uso: bash tests/extrato_pessoa_central_test.sh

source "$(dirname "${BASH_SOURCE[0]}")/lib.sh"
RAIZ="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
FONTE="$RAIZ/index-integrado.html"

echo "=== A aba existe e chama as ações ==="
check "a aba está registrada na Central Master" "1" "$(grep -c 'key: "extratoPessoa"' "$FONTE")"
check "a tela pede o extrato de outra pessoa, com conferência opcional" "1" "$(grep -c 'acao: "meu_extrato", usuario_id: alvo, limite: 100, conferir: !!conferir' "$FONTE")"
check "a tela lista as pessoas por master_listar_contas" "1" "$(sed -n '/^function ExtratoPessoaView/,/^}/p' "$FONTE" | grep -c 'acao: "master_listar_contas"')"
check "meu_extrato saiu da lista de ações sem tela" "0" "$(grep -c '^meu_extrato$' "$RAIZ/tests/acoes-sem-tela.txt")"
check "a tela lê o erro do servidor (não engole)" "1" "$(sed -n '/^function ExtratoPessoaView/,/^}/p' "$FONTE" | grep -c 'return polarisJson(resp)')"

echo ""
echo "=== A leitura da conferência, extraída do próprio arquivo ==="
SAIDA="$(FONTE="$FONTE" node - <<'JS'
const fs = require('fs');
const src = fs.readFileSync(process.env.FONTE, 'utf8');
const i = src.indexOf('function descreverConferencia(c) {');
const f = src.indexOf('function ExtratoPessoaView', i);
if (i < 0 || f < 0) { console.log('SEM_LOGICA'); process.exit(0); }
const { descreverConferencia: d } = new Function(src.slice(i, f) + '\nreturn { descreverConferencia };')();
console.log('nulo=' + JSON.stringify(d(null)));
console.log('bom=' + JSON.stringify(d({ linhas: 6, selo_ok: true, quebra_na_linha: null, saldo_ok: true, saldo_extrato: 20.5, saldo_carteira: 20.5 })));
const q = d({ linhas: 6, selo_ok: false, quebra_na_linha: 4, saldo_ok: true, saldo_extrato: 20.5, saldo_carteira: 20.5 });
console.log('quebra=' + q.ok + '|' + q.problemas.length + '|' + /linha 4/.test(q.problemas[0]));
const s = d({ linhas: 6, selo_ok: true, quebra_na_linha: null, saldo_ok: false, saldo_extrato: 20.5, saldo_carteira: 25 });
console.log('saldo=' + s.ok + '|' + s.problemas.length + '|' + /20\.50.*25\.00/.test(s.problemas[0]));
const dois = d({ linhas: 6, selo_ok: false, quebra_na_linha: 2, saldo_ok: false, saldo_extrato: 1, saldo_carteira: 2 });
console.log('dois=' + dois.ok + '|' + dois.problemas.length);
console.log('semLivro=' + JSON.stringify(d({ linhas: 0, selo_ok: true, quebra_na_linha: null, saldo_ok: null, saldo_extrato: null, saldo_carteira: null })));
JS
)"
check "a lógica existe no arquivo"           "sim" "$(echo "$SAIDA" | grep -q SEM_LOGICA && echo nao || echo sim)"
check "sem conferência: nada a mostrar"      'nulo=null' "$(echo "$SAIDA" | grep '^nulo=')"
check "livro bom: ok e sem problema"         'bom={"ok":true,"linhas":6,"problemas":[]}' "$(echo "$SAIDA" | grep '^bom=')"
check "selo quebrado: aponta a linha"        'quebra=false|1|true' "$(echo "$SAIDA" | grep '^quebra=')"
check "saldo que não bate: mostra os dois valores" 'saldo=false|1|true' "$(echo "$SAIDA" | grep '^saldo=')"
check "os dois problemas aparecem juntos"    'dois=false|2' "$(echo "$SAIDA" | grep '^dois=')"
check "pessoa sem livro (saldo_ok nulo) conta como ok" 'semLivro={"ok":true,"linhas":0,"problemas":[]}' "$(echo "$SAIDA" | grep '^semLivro=')"

echo ""
echo "=== O servidor de verdade, com livro-caixa de verdade ==="
subir_polaris 8899 || { echo "FALHA: fixture não subiu"; exit 1; }
trap derrubar_polaris EXIT
pg() { rm -f "$SEGREDOS/rate-limit.json"; polaris_post "$1" "$2"; }
campos() { php -r '$d=json_decode(stream_get_contents(STDIN),true); $o=[]; foreach (array_slice($argv,1) as $k) { $v=$d; foreach (explode(".",$k) as $p) $v=$v[$p] ?? null; $o[]=is_bool($v)?($v?"true":"false"):(is_array($v)?count($v):(string)$v);} echo implode("|",$o);' "$@"; }

pg TOKEN_ADMIN '{"acao":"mart_salvar_produto","produto_id":"curso","nome":"Curso","preco_dolar":4.5,"estoque":9,"tipo":"interno","ativo":true}' > /dev/null
check "credita US\$ 20 para 'comum'" "true" "$(pg TOKEN_ADMIN '{"acao":"adicionar_credito_extra","usuario":"comum","valor":20}' | campo ok)"
check "'comum' compra um curso no Mart" "true" "$(pg TOKEN_COMUM '{"acao":"mart_comprar","produto_id":"curso","quantidade":1}' | campo ok)"

echo ""
echo "--- o admin lê o livro de outra pessoa"
R="$(pg TOKEN_ADMIN '{"acao":"meu_extrato","usuario_id":"comum","limite":100}')"
check "ok, de quem, saldo e 2 linhas" "true|comum|15.5|2" "$(echo "$R" | campos ok usuario_id saldo_usd linhas)"
check "a entrada e a saída, mais recente primeiro" "SAIDA,ENTRADA" "$(echo "$R" | php -r '$d=json_decode(stream_get_contents(STDIN),true); echo implode(",", array_column($d["linhas"],"tipo"));')"
check "cada linha traz o que a tela lê" "ok" "$(echo "$R" | php -r '$d=json_decode(stream_get_contents(STDIN),true); foreach ($d["linhas"] as $l) foreach (["id","tipo","status","valor_usd","valor_brl","descricao","saldo_depois_usd","afeta_saldo","selo","ts"] as $k) if (!array_key_exists($k,$l)) { echo "falta $k"; exit; } echo "ok";')"
check "sem pedir, não vem conferência" "" "$(echo "$R" | campos conferencia)"
check "pessoa sem lançamentos: lista vazia, não erro" "true|0" "$(pg TOKEN_ADMIN '{"acao":"meu_extrato","usuario_id":"ninguem"}' | campos ok linhas)"

echo ""
echo "--- a leitura de outra pessoa fica na auditoria"
AUD="$(cat "$SEGREDOS/auditoria.json")"
check "registrou quem leu e de quem" "2" "$(echo "$AUD" | grep -o 'abriu o extrato de' | wc -l | tr -d ' ')"
check "o registro nomeia a pessoa" "1" "$(echo "$AUD" | grep -c 'abriu o extrato de comum')"
pg TOKEN_ADMIN '{"acao":"meu_extrato","usuario_id":"comum","conferir":true}' > /dev/null
# O JSON da auditoria escapa o acento (confer\u00eancia): casa só o ASCII.
check "a conferência também fica registrada" "1" "$(grep -o 'com confer[^"]*integridade' "$SEGREDOS/auditoria.json" | wc -l | tr -d ' ')"
ANTES="$(grep -o 'abriu o extrato de' "$SEGREDOS/auditoria.json" | wc -l | tr -d ' ')"
pg TOKEN_ADMIN '{"acao":"meu_extrato"}' > /dev/null
check "o admin lendo o PRÓPRIO extrato não registra" "$ANTES" "$(grep -o 'abriu o extrato de' "$SEGREDOS/auditoria.json" | wc -l | tr -d ' ')"

echo ""
echo "--- quem não é admin só lê o próprio"
C="$(pg TOKEN_COMUM '{"acao":"meu_extrato","usuario_id":"gestor","conferir":true}')"
check "pedindo o de outro, recebe o PRÓPRIO" "comum" "$(echo "$C" | campo usuario_id)"
check "e não recebe conferência" "" "$(echo "$C" | campos conferencia)"
check "e isso não vira registro de leitura alheia" "$ANTES" "$(grep -o 'abriu o extrato de' "$SEGREDOS/auditoria.json" | wc -l | tr -d ' ')"

echo ""
echo "--- a conferência de integridade"
OK="$(pg TOKEN_ADMIN '{"acao":"meu_extrato","usuario_id":"comum","conferir":true}')"
check "livro intacto: 2 linhas, selo ok, saldo bate" "2|true|true" "$(echo "$OK" | campos conferencia.linhas conferencia.selo_ok conferencia.saldo_ok)"
check "saldo do extrato e da carteira iguais" "15.5|15.5" "$(echo "$OK" | campos conferencia.saldo_extrato conferencia.saldo_carteira)"
cp "$SEGREDOS/extrato.jsonl" "$SEGREDOS/extrato.bak"
php -r '$l=file($argv[1]); $a=json_decode($l[0],true); $a["valor"]=999; $l[0]=json_encode($a,JSON_UNESCAPED_UNICODE)."\n"; file_put_contents($argv[1],implode("",$l));' "$SEGREDOS/extrato.jsonl"
BAD="$(pg TOKEN_ADMIN '{"acao":"meu_extrato","usuario_id":"comum","conferir":true}')"
check "alguém editou o 1º lançamento: selo quebrado na linha 1" "false|1" "$(echo "$BAD" | campos conferencia.selo_ok conferencia.quebra_na_linha)"
cp "$SEGREDOS/extrato.bak" "$SEGREDOS/extrato.jsonl"
check "restaurado o arquivo, volta a bater" "true" "$(pg TOKEN_ADMIN '{"acao":"meu_extrato","usuario_id":"comum","conferir":true}' | campos conferencia.selo_ok)"

resumo "Extrato por pessoa na Central Master"
