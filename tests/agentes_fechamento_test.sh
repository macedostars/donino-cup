#!/usr/bin/env bash
# Livro de lançamentos e Fechamento mensal (etapa 5, parte 2).
#
# Dinheiro em centavos inteiros; o total de "pagamento por peça" é calculado no servidor
# (quantidade × valor unitário), nunca recebido do navegador; lançamento removido não some
# (fica marcado e sai das contas); fechar o mês exige a permissão de aprovar; mudar algo depois
# do fechamento é sinalizado; permissão por departamento (Financeiro).
#
# Uso: bash tests/agentes_fechamento_test.sh

source "$(dirname "${BASH_SOURCE[0]}")/lib.sh"
RAIZ="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
subir_polaris 8907 || { echo "FALHA: fixture não subiu"; exit 1; }
trap 'derrubar_polaris' EXIT
pg() { rm -f "$SEGREDOS/rate-limit.json"; polaris_post "$1" "$2"; }
jp() { php -r '$d=json_decode(stream_get_contents(STDIN),true); $v=$d; foreach (explode(".",$argv[1]) as $p) $v=(is_array($v) && array_key_exists($p,$v)) ? $v[$p] : null; echo is_bool($v)?($v?"true":"false"):(is_array($v)?json_encode($v,JSON_UNESCAPED_UNICODE):(string)$v);' "$1"; }
php_json() { local c="$1"; shift; php -r '$d=json_decode(stream_get_contents(STDIN),true); '"$c" "$@"; }
SEM_PERM='Você não tem permissão para os agentes. Peça ao Master.'
S() { pg "$1" "$2"; }                       # token, corpo
LS() { pg TOKEN_MASTER "$1"; }              # como Master (atalho)
# Meses relativos a hoje: o agente "fecha o mês" fecha o ANTERIOR, e o teste não pode colidir com ele.
MES="$(date -d "$(date +%Y-%m-01) -3 month" +%Y-%m)"; MES0="$(date -d "$(date +%Y-%m-01) -4 month" +%Y-%m)"

echo "=== Quem pode ==="
for acao in lancamentos_listar lancamento_salvar lancamento_remover fechamento_ver fechamento_fechar; do
  check "admin sem liberação: $acao"            "$SEM_PERM" "$(S TOKEN_ADMIN "{\"acao\":\"$acao\",\"mes\":\"$MES\"}" | jp erro)"
  check "usuário comum: $acao"                  "Só o admin pode fazer isso." "$(S TOKEN_COMUM "{\"acao\":\"$acao\",\"mes\":\"$MES\"}" | jp erro)"
done
pg TOKEN_MASTER '{"acao":"agentes_permissoes_salvar","slug":"gestor","departamentos":["comunicacao"],"pode_aprovar":true}' > /dev/null
check "liberado só em Comunicação: continua recusado" "$SEM_PERM" "$(S TOKEN_ADMIN "{\"acao\":\"fechamento_ver\",\"mes\":\"$MES\"}" | jp erro)"
pg TOKEN_MASTER '{"acao":"agentes_permissoes_salvar","slug":"gestor","departamentos":["financeiro"],"pode_aprovar":false}' > /dev/null
check "liberado em Financeiro (sem aprovar): lista" "true" "$(S TOKEN_ADMIN "{\"acao\":\"lancamentos_listar\",\"mes\":\"$MES\"}" | jp ok)"
check "mês em formato errado"                   "O mês tem que estar no formato AAAA-MM." "$(S TOKEN_ADMIN '{"acao":"fechamento_ver","mes":"setembro"}' | jp erro)"
check "mês 13"                                  "O mês tem que estar no formato AAAA-MM." "$(S TOKEN_ADMIN '{"acao":"fechamento_ver","mes":"2026-13"}' | jp erro)"

echo ""
echo "=== Validação (mesma frase que a tela mostra) ==="
V() { S TOKEN_ADMIN "$1" | jp erro; }
check "tipo inventado"                          "Tipo tem que ser 'venda', 'custo' ou 'pagamento_peca'." "$(V '{"acao":"lancamento_salvar","tipo":"doacao","data":"2026-09-01","descricao":"x","valor":"1"}')"
check "data impossível (30/02)"                 "A data tem que ser válida, no formato AAAA-MM-DD." "$(V '{"acao":"lancamento_salvar","tipo":"venda","data":"2026-02-30","descricao":"x","valor":"1"}')"
check "data antiga demais"                      "A data tem que ser válida, no formato AAAA-MM-DD." "$(V '{"acao":"lancamento_salvar","tipo":"venda","data":"2019-12-31","descricao":"x","valor":"1"}')"
check "data em texto"                           "A data tem que ser válida, no formato AAAA-MM-DD." "$(V '{"acao":"lancamento_salvar","tipo":"venda","data":"ontem","descricao":"x","valor":"1"}')"
check "sem descrição"                           "Dê uma descrição (até 120 caracteres)." "$(V '{"acao":"lancamento_salvar","tipo":"venda","data":"2026-09-01","descricao":"  ","valor":"1"}')"
for v in '"0"' '"-5"' '"abc"' '"1,234"' '""' '"1e3"'; do
  check "valor $v é recusado"                   "Informe o valor, maior que zero (ex.: 1.234,56)." "$(V "{\"acao\":\"lancamento_salvar\",\"tipo\":\"custo\",\"data\":\"2026-09-01\",\"descricao\":\"x\",\"valor\":$v}")"
done
check "valor acima de R\$ 10 milhões"           "O valor passa de R\$ 10.000.000,00: confira." "$(V '{"acao":"lancamento_salvar","tipo":"custo","data":"2026-09-01","descricao":"x","valor":"10.000.000,01"}')"
check "peça sem nome"                           "Diga qual é a peça (até 60 caracteres)." "$(V '{"acao":"lancamento_salvar","tipo":"pagamento_peca","data":"2026-09-01","quantidade":10,"valor_unitario":"2,50"}')"
for q in 0 1.5 '"abc"' -3 1000001; do
  check "quantidade $q é recusada"              "A quantidade tem que ser um número inteiro de 1 a 1000000." "$(V "{\"acao\":\"lancamento_salvar\",\"tipo\":\"pagamento_peca\",\"data\":\"2026-09-01\",\"peca\":\"calça\",\"quantidade\":$q,\"valor_unitario\":\"2,50\"}")"
done
check "valor por peça zero"                     "Informe o valor por peça, maior que zero (ex.: 2,50)." "$(V '{"acao":"lancamento_salvar","tipo":"pagamento_peca","data":"2026-09-01","peca":"calça","quantidade":10,"valor_unitario":"0"}')"
check "total estoura o teto"                    "O total passa de R\$ 10.000.000,00: confira a quantidade e o valor por peça." "$(V '{"acao":"lancamento_salvar","tipo":"pagamento_peca","data":"2026-09-01","peca":"calça","quantidade":1000000,"valor_unitario":"100"}')"
check "nada foi gravado pelas recusas (em mês nenhum)" "0" "$(php -r '$d=@json_decode(@file_get_contents($argv[1]),true); echo is_array($d) ? count($d) : 0;' "$SEGREDOS/financeiro-lancamentos.json")"

echo ""
echo "=== Dinheiro em centavos inteiros ==="
c() { S TOKEN_ADMIN "{\"acao\":\"lancamento_salvar\",\"tipo\":\"venda\",\"data\":\"$MES0-15\",\"descricao\":\"t\",\"valor\":$1}" | jp lancamento.valor_centavos; }
check "1.234,56 → 123456"                       "123456" "$(c '"1.234,56"')"
check "12,5 → 1250"                             "1250" "$(c '"12,5"')"
check "R\$ 99 → 9900"                           "9900" "$(c '"R$ 99"')"
check "número 12.5 → 1250"                      "1250" "$(c 12.5)"
check "número inteiro 7 → 700"                  "700" "$(c 7)"
check "1.234 (separador de milhar) → 123400"    "123400" "$(c '"1.234"')"
check "0,01 → 1"                                "1" "$(c '"0,01"')"
check "19,99 em float não perde centavo"        "1999" "$(c 19.99)"
check "tudo gravado como inteiro no arquivo"    "sim" "$(php -r '$d=json_decode(file_get_contents($argv[1]),true); $ok=true; foreach ($d as $l) if (!is_int($l["valor_centavos"])) $ok=false; echo $ok ? "sim" : "nao";' "$SEGREDOS/financeiro-lancamentos.json")"
for id in $(LS "{\"acao\":\"lancamentos_listar\",\"mes\":\"$MES0\"}" | php_json 'foreach ($d["lancamentos"] as $l) echo $l["id"],"\n";'); do S TOKEN_ADMIN "{\"acao\":\"lancamento_remover\",\"id\":\"$id\"}" > /dev/null; done

echo ""
echo "=== Um mês de lançamentos ==="
add() { S TOKEN_ADMIN "$1" | jp ok > /dev/null; }
add "{\"acao\":\"lancamento_salvar\",\"tipo\":\"venda\",\"data\":\"$MES-03\",\"descricao\":\"Loja online\",\"valor\":\"1500,00\"}"
add "{\"acao\":\"lancamento_salvar\",\"tipo\":\"venda\",\"data\":\"$MES-20\",\"descricao\":\"Atacado\",\"valor\":\"2.300,50\"}"
add "{\"acao\":\"lancamento_salvar\",\"tipo\":\"custo\",\"data\":\"$MES-05\",\"descricao\":\"Rolo de tecido\",\"categoria\":\"Tecido\",\"valor\":\"400,00\"}"
add "{\"acao\":\"lancamento_salvar\",\"tipo\":\"custo\",\"data\":\"$MES-12\",\"descricao\":\"Mais tecido\",\"categoria\":\"Tecido\",\"valor\":\"150,25\"}"
FRETE="$(S TOKEN_ADMIN "{\"acao\":\"lancamento_salvar\",\"tipo\":\"custo\",\"data\":\"$MES-14\",\"descricao\":\"Frete\",\"categoria\":\"Frete\",\"valor\":\"80\"}" | jp lancamento.id)"
R="$(S TOKEN_ADMIN "{\"acao\":\"lancamento_salvar\",\"tipo\":\"pagamento_peca\",\"data\":\"$MES-10\",\"peca\":\"calça\",\"quantidade\":120,\"valor_unitario\":\"2,50\",\"pessoa\":\"Ana\",\"valor_centavos\":1,\"valor\":\"0,01\"}")"
check "pagamento por peça: o total é calculado no servidor (120 × 2,50 = 300,00), ignorando o que o navegador mandou" "30000" "$(echo "$R" | jp lancamento.valor_centavos)"
check "e a descrição sai da conta"              "120 × calça" "$(echo "$R" | jp lancamento.descricao)"
add "{\"acao\":\"lancamento_salvar\",\"tipo\":\"pagamento_peca\",\"data\":\"$MES-18\",\"peca\":\"camisa\",\"quantidade\":50,\"valor_unitario\":\"3,10\",\"pessoa\":\"Beto\"}"
add "{\"acao\":\"lancamento_salvar\",\"tipo\":\"pagamento_peca\",\"data\":\"$MES-25\",\"peca\":\"camisa\",\"quantidade\":40,\"valor_unitario\":\"3,10\",\"pessoa\":\"Ana\"}"
F="$(S TOKEN_ADMIN "{\"acao\":\"fechamento_ver\",\"mes\":\"$MES\"}")"
check "vendas = 3.800,50"                       "380050" "$(echo "$F" | jp fechamento.vendas_centavos)"
check "custos = 630,25"                         "63025" "$(echo "$F" | jp fechamento.custos_centavos)"
check "pagamentos por peça = 579,00"            "57900" "$(echo "$F" | jp fechamento.pecas_centavos)"
check "resultado = vendas − custos − peças"     "259125" "$(echo "$F" | jp fechamento.resultado_centavos)"
check "8 lançamentos"                           "8" "$(echo "$F" | jp fechamento.lancamentos)"
check "custos por categoria"                    '{"Frete":8000,"Tecido":55025}' "$(echo "$F" | jp fechamento.custos_por_categoria)"
check "por peça: quantidade e valor"            '{"calça":{"quantidade":120,"valor_centavos":30000},"camisa":{"quantidade":90,"valor_centavos":27900}}' "$(echo "$F" | jp fechamento.pecas_por_peca)"
check "por pessoa"                              '{"Ana":42400,"Beto":15500}' "$(echo "$F" | jp fechamento.pecas_por_pessoa)"
check "o mês anterior ao do teste está limpo (as sobras foram removidas)" "0" "$(S TOKEN_ADMIN "{\"acao\":\"fechamento_ver\",\"mes\":\"$MES0\"}" | jp fechamento.lancamentos)"
check "outro mês qualquer vem zerado"           "0|0" "$(S TOKEN_ADMIN '{"acao":"fechamento_ver","mes":"2025-01"}' | php_json 'echo $d["fechamento"]["resultado_centavos"],"|",$d["fechamento"]["lancamentos"];')"
check "ainda não está fechado"                  "" "$(echo "$F" | jp fechado)"

echo ""
echo "=== Comprovantes do mês entram na conta ==="
php -r 'file_put_contents($argv[1], json_encode(["itens"=>["a1"=>["id"=>"a1","mes"=>$argv[2],"categoria"=>"boleto","nome"=>"x.pdf","arquivo"=>"x","tamanho"=>1,"de"=>"","assunto"=>"","recebido_em"=>date("c"),"arquivado_em"=>date("c")],"a2"=>["id"=>"a2","mes"=>$argv[3],"categoria"=>"boleto","nome"=>"y.pdf","arquivo"=>"y","tamanho"=>1,"de"=>"","assunto"=>"","recebido_em"=>date("c"),"arquivado_em"=>date("c")]],"vistos"=>[]]));' "$SEGREDOS/comprovantes-financeiro.json" "$MES" "$MES0"
check "só os comprovantes do mês"          "1" "$(S TOKEN_ADMIN "{\"acao\":\"fechamento_ver\",\"mes\":\"$MES\"}" | jp comprovantes_no_mes)"

echo ""
echo "=== Remover não apaga: marca ==="
check "id que não existe"                       "Lançamento não encontrado." "$(S TOKEN_ADMIN '{"acao":"lancamento_remover","id":"naoexiste"}' | jp erro)"
check "remove o frete com motivo"               "true" "$(S TOKEN_ADMIN "{\"acao\":\"lancamento_remover\",\"id\":\"$FRETE\",\"motivo\":\"lançado em duplicidade\"}" | jp ok)"
check "remover de novo"                         "Este lançamento já foi removido." "$(S TOKEN_ADMIN "{\"acao\":\"lancamento_remover\",\"id\":\"$FRETE\"}" | jp erro)"
F="$(S TOKEN_ADMIN "{\"acao\":\"fechamento_ver\",\"mes\":\"$MES\"}")"
check "sai das contas (custos 550,25; resultado 339,25... conferido)" "55025|267125|7" "$(echo "$F" | jp fechamento.custos_centavos)|$(echo "$F" | jp fechamento.resultado_centavos)|$(echo "$F" | jp fechamento.lancamentos)"
L="$(S TOKEN_ADMIN "{\"acao\":\"lancamentos_listar\",\"mes\":\"$MES\"}")"
check "mas continua na lista, marcado (quem, quando, por quê)" "gestor|lançado em duplicidade|sim" "$(echo "$L" | php_json 'foreach ($d["lancamentos"] as $l) if ($l["id"]===$argv[1]) echo $l["removido_por"],"|",$l["motivo_remocao"],"|",!empty($l["removido_em"])?"sim":"nao";' "$FRETE")"
check "a auditoria guarda os lançamentos e a remoção" "sim" "$(grep -o 'lancamento_remover\|lancamento_salvar' "$SEGREDOS/auditoria.json" | wc -l | awk '{print ($1>=10) ? "sim" : "nao"}')"
check "e o valor aparece na auditoria"          "sim" "$(grep -q 'R\$ 80,00' "$SEGREDOS/auditoria.json" && echo sim || echo nao)"

echo ""
echo "=== Fechar o mês ==="
check "sem 'pode aprovar': recusado"            "Você não tem permissão para aprovar neste departamento." "$(S TOKEN_ADMIN "{\"acao\":\"fechamento_fechar\",\"mes\":\"$MES\"}" | jp erro)"
check "a tela sabe que não pode fechar"         "false" "$(S TOKEN_ADMIN "{\"acao\":\"fechamento_ver\",\"mes\":\"$MES\"}" | jp pode_fechar)"
pg TOKEN_MASTER '{"acao":"agentes_permissoes_salvar","slug":"gestor","departamentos":["financeiro"],"pode_aprovar":true}' > /dev/null
R="$(S TOKEN_ADMIN "{\"acao\":\"fechamento_fechar\",\"mes\":\"$MES\"}")"
check "fecha"                                   "true|267125|gestor" "$(echo "$R" | jp ok)|$(echo "$R" | jp fechamento.resultado_centavos)|$(echo "$R" | jp fechamento.fechado_por)"
F="$(S TOKEN_ADMIN "{\"acao\":\"fechamento_ver\",\"mes\":\"$MES\"}")"
check "ver mostra quem fechou e que nada mudou" "gestor|false" "$(echo "$F" | jp fechado.por)|$(echo "$F" | jp fechado.mudou_desde)"
add "{\"acao\":\"lancamento_salvar\",\"tipo\":\"custo\",\"data\":\"$MES-28\",\"descricao\":\"Esquecido\",\"valor\":\"10\"}"
check "lançar depois do fechamento é sinalizado" "true" "$(S TOKEN_ADMIN "{\"acao\":\"fechamento_ver\",\"mes\":\"$MES\"}" | jp fechado.mudou_desde)"
check "a foto guardada continua a do dia do fechamento" "267125" "$(S TOKEN_ADMIN "{\"acao\":\"fechamento_ver\",\"mes\":\"$MES\"}" | jp fechado.resultado_centavos)"
check "fechar de novo substitui a foto"         "266125" "$(S TOKEN_MASTER "{\"acao\":\"fechamento_fechar\",\"mes\":\"$MES\"}" | jp fechamento.resultado_centavos)"
check "e a sinalização some"                    "false" "$(S TOKEN_ADMIN "{\"acao\":\"fechamento_ver\",\"mes\":\"$MES\"}" | jp fechado.mudou_desde)"
check "o fechamento fica na auditoria"          "sim" "$(grep -q 'fechamento_fechar' "$SEGREDOS/auditoria.json" && echo sim || echo nao)"

echo ""
echo "=== Agente 'fecha o mês' (por voz / Rodar agora) ==="
ANT="$(date -d "$(date +%Y-%m-01) -1 month" +%Y-%m)"
check "o agente tem executor (nasce pausado)"   "pausado" "$(pg TOKEN_MASTER '{"acao":"agentes_listar"}' | php_json 'foreach ($d["agentes"] as $a) if ($a["id"]==="fechamento-mensal") echo $a["status"];')"
R="$(pg TOKEN_MASTER '{"acao":"agentes_executar","id":"fechamento-mensal"}')"
check "mês anterior sem lançamento: erro explicado, nada fechado" "erro|nao" "$(echo "$R" | jp resultado)|$(php -r '$d=json_decode(@file_get_contents($argv[1]),true); echo isset($d[$argv[2]]) ? "sim" : "nao";' "$SEGREDOS/fechamentos-mensais.json" "$ANT")"
check "a causa vai para o log do agente"        "sim" "$(echo "$R" | jp resumo | grep -q 'nenhum lançamento no mês' && echo sim || echo nao)"
S TOKEN_ADMIN "{\"acao\":\"lancamento_salvar\",\"tipo\":\"venda\",\"data\":\"$ANT-10\",\"descricao\":\"Venda do mês passado\",\"valor\":\"1.000,00\"}" > /dev/null
R="$(pg TOKEN_MASTER '{"acao":"agentes_executar","id":"fechamento-mensal"}')"
check "com lançamento: fecha o mês ANTERIOR"    "ok|Fechamento de $ANT: vendas R\$ 1.000,00, custos R\$ 0,00, pagamentos por peça R\$ 0,00, resultado R\$ 1.000,00 (1 lançamento(s))." "$(echo "$R" | jp resultado)|$(echo "$R" | jp resumo)"
check "e quem fechou foi o agente"              "agente fechamento-mensal" "$(S TOKEN_ADMIN "{\"acao\":\"fechamento_ver\",\"mes\":\"$ANT\"}" | jp fechado.por)"
check "só o Master roda o agente"               "Restrito ao Master Admin." "$(S TOKEN_ADMIN '{"acao":"agentes_executar","id":"fechamento-mensal"}' | jp erro)"

echo ""
echo "=== Dinheiro não se descarta em silêncio ==="
php -r '$f=$argv[1]; $d=json_decode(file_get_contents($f),true); for ($i=count($d); $i<20000; $i++) $d["x$i"]=["id"=>"x$i","tipo"=>"venda","data"=>"2026-01-01","mes"=>"2026-01","criado_por"=>"t","criado_em"=>date("c"),"removido_por"=>null,"descricao"=>"t","categoria"=>"","valor_centavos"=>1]; file_put_contents($f, json_encode($d));' "$SEGREDOS/financeiro-lancamentos.json"
check "livro cheio: recusa com explicação"      "O livro chegou a 20000 lançamentos. Fale com o suporte para arquivar os antigos." "$(V "{\"acao\":\"lancamento_salvar\",\"tipo\":\"venda\",\"data\":\"$MES-01\",\"descricao\":\"x\",\"valor\":\"1\"}")"
check "e nenhum lançamento antigo foi perdido"  "20000" "$(php -r 'echo count(json_decode(file_get_contents($argv[1]),true));' "$SEGREDOS/financeiro-lancamentos.json")"

resumo "Livro de lançamentos e fechamento mensal"
