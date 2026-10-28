#!/usr/bin/env bash
# Vigia de serviços e Piloto do dia (etapa 3).
#
# Vigia: sonda Loja WooCommerce, Câmeras/CFTV, Make.com e Bling; avisa o Master
# quando um serviço CAI e quando VOLTA (nunca a cada checagem; só depois de 2
# falhas seguidas). Make.com e Bling não têm integração no código: entram por
# URL em POLARIS_VIGIA_SERVICOS e, sem ela, aparecem "não configurado" (nunca "no ar").
# Piloto: resumo diário a partir do que existe; seção sem fonte aparece como
# indisponível / não configurado, com o motivo.
#
# ATENÇÃO: os serviços aqui são FALSOS (tests/fakes/servicos_falsos.js). Prova o
# comportamento do Polaris diante de cada resposta; não prova Bling, Make.com,
# a loja nem o servidor de câmeras reais.
#
# Uso: bash tests/agentes_piloto_vigia_test.sh

source "$(dirname "${BASH_SOURCE[0]}")/lib.sh"
RAIZ="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
subir_polaris 8902 || { echo "FALHA: fixture não subiu"; exit 1; }
TMP="$(mktemp -d)"; FAKE=8993
trap 'derrubar_polaris; [ -n "${FAKE_PID:-}" ] && kill "$FAKE_PID" 2>/dev/null; rm -rf "$TMP"' EXIT
pg() { rm -f "$SEGREDOS/rate-limit.json"; polaris_post "$1" "$2"; }
jp() { php -r '$d=json_decode(stream_get_contents(STDIN),true); $v=$d; foreach (explode(".",$argv[1]) as $p) $v=(is_array($v) && array_key_exists($p,$v)) ? $v[$p] : null; echo is_bool($v)?($v?"true":"false"):(is_array($v)?json_encode($v,JSON_UNESCAPED_UNICODE):(string)$v);' "$1"; }
php_json() { local c="$1"; shift; php -r '$d=json_decode(stream_get_contents(STDIN),true); '"$c" "$@"; }
rodar() { pg TOKEN_MASTER "{\"acao\":\"agentes_executar\",\"id\":\"$1\"}"; }
estado_de() { pg TOKEN_MASTER '{"acao":"vigia_ver"}' | php_json 'foreach ($d["servicos"] as $s) if ($s["id"]===$argv[1]) echo $s[$argv[2]];' "$1" "$2"; }
avisos() { pg TOKEN_MASTER '{"acao":"ver_notificacoes"}' | php_json 'foreach (($d["notificacoes"] ?? $d) as $n) if (strpos($n["origem"] ?? "", "vigia:") === 0) echo $n["titulo"], "\n";'; }
estado_fake() { printf '%s' "$1" > "$TMP/estado.json"; }
estado_fake '{"woo":200,"cameras":[true,true],"make":200,"bling":401,"pedidos_woo":[{"status":"processing","horas":2},{"status":"completed","horas":5},{"status":"completed","horas":72}]}'
node "$RAIZ/tests/fakes/servicos_falsos.js" "$FAKE" "$TMP/estado.json" "$TMP/fake.log" > "$TMP/fake.out" 2>&1 &
FAKE_PID=$!
for _ in $(seq 1 30); do grep -q pronto "$TMP/fake.out" 2>/dev/null && break; sleep 0.2; done

echo "=== Antes de configurar nada ==="
pg TOKEN_MASTER '{"acao":"agentes_listar"}' > /dev/null
check "vigia e piloto já têm executor"       "pausado|pausado" "$(pg TOKEN_MASTER '{"acao":"agentes_listar"}' | php_json 'foreach ($d["agentes"] as $a) if (in_array($a["id"], ["vigia-servicos","piloto-do-dia"])) $o[]=$a["status"]; echo implode("|",$o);')"
check "admin sem permissão e comum não veem vigia/piloto" "Você não tem permissão para os agentes. Peça ao Master.|Só o admin pode fazer isso." "$(pg TOKEN_ADMIN '{"acao":"vigia_ver"}' | jp erro)|$(pg TOKEN_COMUM '{"acao":"piloto_ver"}' | jp erro)"
R="$(rodar vigia-servicos)"
check "sem nada configurado: roda ok"        "ok" "$(echo "$R" | jp resultado)"
check "os 4 aparecem como 'sem integração' (nunca 'no ar')" "nao_configurado|nao_configurado|nao_configurado|nao_configurado" "$(for s in woocommerce cftv make bling; do estado_de $s estado; echo -n '|'; done | sed 's/|$//')"
check "o resumo diz isso"                    "4 sem integração." "$(echo "$R" | jp resumo)"
check "e diz como configurar o Make.com"     "sim" "$(estado_de make detalhe | grep -q "POLARIS_VIGIA_SERVICOS\['make'\]" && echo sim || echo nao)"
check "nenhum aviso foi enviado"             "" "$(avisos)"

cat >> "$SEGREDOS/config.php" <<PHPC
define('WOO_URL', 'http://127.0.0.1:$FAKE'); define('WOO_CONSUMER_KEY', 'ck_chave-woo-secreta'); define('WOO_CONSUMER_SECRET', 'cs_segredo-woo-secreto');
define('STARS_POLARIS_API_URL', 'http://127.0.0.1:$FAKE'); define('STARS_POLARIS_SERVICE_EMAIL', 'servico@teste'); define('STARS_POLARIS_SERVICE_SENHA', 'senha-do-vms-secreta');
define('POLARIS_VIGIA_SERVICOS', ['make' => ['url' => 'http://127.0.0.1:$FAKE/make'], 'bling' => ['url' => 'http://127.0.0.1:$FAKE/bling']]);
PHPC

echo ""
echo "=== Tudo no ar ==="
R="$(rodar vigia-servicos)"
check "os 4 no ar (o 401 do Bling conta: o serviço respondeu)" "ok|ok|ok|ok" "$(for s in woocommerce cftv make bling; do estado_de $s estado; echo -n '|'; done | sed 's/|$//')"
check "resumo: 4 no ar"                      "4 no ar." "$(echo "$R" | jp resumo)"
check "câmeras: 2 de 2 ativas"               "2 de 2 câmeras ativas." "$(estado_de cftv detalhe)"
check "Bling: respondeu HTTP 401"            "Respondeu HTTP 401" "$(estado_de bling detalhe)"
check "tempo de resposta medido"             "sim" "$([ "$(estado_de make ms)" -ge 0 ] 2>/dev/null && echo sim || echo nao)"
check "sem aviso quando está tudo bem"       "" "$(avisos)"

echo ""
echo "=== A loja cai ==="
estado_fake '{"woo":500,"cameras":[true,true],"make":200,"bling":401}'
R="$(rodar vigia-servicos)"
check "1ª falha: já aparece como fora"       "fora" "$(estado_de woocommerce estado)"
check "mas NÃO avisa (pode ser um soluço de rede)" "" "$(avisos)"
check "o resumo já aponta a loja"            "sim" "$(echo "$R" | jp resumo | grep -q 'Atenção: Loja WooCommerce' && echo sim || echo nao)"
rodar vigia-servicos > /dev/null
check "2ª falha seguida: avisa o Master"     "Serviço fora do ar: Loja WooCommerce" "$(avisos)"
rodar vigia-servicos > /dev/null; rodar vigia-servicos > /dev/null
check "continua fora: NÃO repete o aviso"    "1" "$(avisos | wc -l | tr -d ' ')"
check "o aviso é só do Master (comum não vê)" "0" "$(pg TOKEN_COMUM '{"acao":"ver_notificacoes"}' | grep -c 'Serviço fora do ar')"
check "o detalhe vem da loja"                "sim" "$(estado_de woocommerce detalhe | grep -q '500' && echo sim || echo nao)"
check "a chave da loja NUNCA vai para estado, log ou aviso" "0" "$(cat "$SEGREDOS/vigia-servicos.json" "$SEGREDOS/agentes.json" "$SEGREDOS/notificacoes.json" 2>/dev/null | grep -c 'chave-woo-secreta\|segredo-woo-secreto')"
echo ""
echo "=== A loja volta ==="
estado_fake '{"woo":200,"cameras":[true,true],"make":200,"bling":401}'
rodar vigia-servicos > /dev/null
check "volta a 'ok'"                         "ok" "$(estado_de woocommerce estado)"
check "avisa que voltou (uma vez)"           "Serviço de volta: Loja WooCommerce" "$(avisos | grep 'de volta')"
rodar vigia-servicos > /dev/null
check "e não repete"                         "1" "$(avisos | grep -c 'de volta')"

echo ""
echo "=== Câmeras: uma falha de câmera é 'com problema' ==="
estado_fake '{"woo":200,"cameras":[true,false,false],"make":200,"bling":401}'
rodar vigia-servicos > /dev/null; rodar vigia-servicos > /dev/null
check "degradado, com o detalhe"             "degradado|1 de 3 câmeras ativas." "$(estado_de cftv estado)|$(estado_de cftv detalhe)"
check "avisa 'com problema'"                 "Serviço com problema: Câmeras/CFTV" "$(avisos | grep 'Câmeras')"
estado_fake '{"woo":200,"cameras":null,"make":200,"bling":401}'
rodar vigia-servicos > /dev/null; rodar vigia-servicos > /dev/null
check "servidor de câmeras fora do ar"       "fora" "$(estado_de cftv estado)"
check "avisa que caiu"                       "1" "$(avisos | grep -c 'Serviço fora do ar: Câmeras/CFTV')"
estado_fake '{"woo":200,"cameras":[true,true],"make":503,"bling":401}'
rodar vigia-servicos > /dev/null; rodar vigia-servicos > /dev/null
check "Make.com com 503: fora"               "fora|Respondeu HTTP 503" "$(estado_de make estado)|$(estado_de make detalhe)"
check "câmeras voltaram"                     "ok" "$(estado_de cftv estado)"

echo ""
echo "=== Serviço inteiro fora do ar (nada responde) ==="
kill "$FAKE_PID" 2>/dev/null; sleep 0.5
R="$(rodar vigia-servicos)"
check "o vigia não quebra"                   "ok" "$(echo "$R" | jp resultado)"
check "todos fora, com a causa"              "fora|fora|fora|fora" "$(for s in woocommerce cftv make bling; do estado_de $s estado; echo -n '|'; done | sed 's/|$//')"
check "a causa de rede aparece"              "sim" "$(estado_de make detalhe | grep -q 'Sem resposta' && echo sim || echo nao)"

echo ""
echo "=== Pelo motor ==="
pg TOKEN_MASTER '{"acao":"agentes_status","id":"vigia-servicos","status":"ativo"}' > /dev/null
php -r '$f=$argv[1]; $d=json_decode(file_get_contents($f),true); $d["vigia-servicos"]["ultima_tentativa"]=date("c", time()-6*60); file_put_contents($f, json_encode($d));' "$SEGREDOS/agentes.json"
check "passou 5 min: o motor roda o vigia"   "vigia-servicos" "$(pg TOKEN_MASTER '{"acao":"agentes_executar_vencidos"}' | php_json 'echo implode(",", array_column($d["rodadas"], "id"));')"
check "recém-rodado: não repete"             "0" "$(pg TOKEN_MASTER '{"acao":"agentes_executar_vencidos"}' | php_json 'echo count($d["rodadas"]);')"

echo ""
echo "=============== PILOTO DO DIA ==============="
# Sobe os serviços de novo (loja com pedidos) e cria dados reais pelas mesmas ações do app.
estado_fake '{"woo":200,"cameras":[true,true],"make":200,"bling":401,"pedidos_woo":[{"status":"processing","horas":2},{"status":"completed","horas":5},{"status":"on-hold","horas":3},{"status":"completed","horas":72}]}'
node "$RAIZ/tests/fakes/servicos_falsos.js" "$FAKE" "$TMP/estado.json" "$TMP/fake.log" > "$TMP/fake.out" 2>&1 &
FAKE_PID=$!
for _ in $(seq 1 30); do grep -q pronto "$TMP/fake.out" 2>/dev/null && break; sleep 0.2; done
pg TOKEN_MASTER '{"acao":"mart_salvar_produto","produto_id":"cabo-rj45","nome":"Cabo RJ45","preco_dolar":2.5,"estoque":2,"tipo":"interno"}' > /dev/null
pg TOKEN_MASTER '{"acao":"mart_salvar_produto","produto_id":"camera-ip","nome":"Câmera IP","preco_dolar":30,"estoque":40,"tipo":"interno"}' > /dev/null
pg TOKEN_MASTER '{"acao":"mart_salvar_produto","produto_id":"kit-parceiro","nome":"Kit do parceiro","preco_dolar":50,"tipo":"afiliado","url_afiliado":"https://loja.example/kit"}' > /dev/null
pg TOKEN_MASTER '{"acao":"mart_salvar_produto","produto_id":"item-oculto","nome":"Oculto","preco_dolar":1,"estoque":1,"tipo":"interno","ativo":false}' > /dev/null
pg TOKEN_ADMIN '{"acao":"adicionar_credito_extra","usuario":"comum","valor":100}' > /dev/null
pg TOKEN_COMUM '{"acao":"mart_comprar","produto_id":"camera-ip","quantidade":2}' > /dev/null
echo "define('WHATSAPP_APP_SECRET', 'segredo-app');" >> "$SEGREDOS/config.php"
hook() { local c="$1" a="sha256=$(printf '%s' "$1" | openssl dgst -sha256 -hmac segredo-app | sed 's/^.* //')"; curl -s -o /dev/null -X POST "$BASE/api/conectores.php" -H 'Content-Type: application/json' -H 'X-Forwarded-Proto: https' -H "X-Hub-Signature-256: $a" -d "$c"; }
w() { printf '{"object":"whatsapp_business_account","entry":[{"changes":[{"value":{"contacts":[{"profile":{"name":"%s"},"wa_id":"%s"}],"messages":[{"from":"%s","id":"%s","timestamp":"1790000000","type":"text","text":{"body":"%s"}}]}}]}]}' "$3" "$2" "$2" "$1" "$4"; }
hook "$(w wamid.P1 5511999990011 'Maria' 'URGENTE: a camera caiu, preciso de suporte')"
hook "$(w wamid.P2 5511999990012 'Tio' 'oi')"
rodar whatsapp-triagem > /dev/null
R="$(rodar piloto-do-dia)"
check "o piloto roda"                        "ok" "$(echo "$R" | jp resultado)"
P="$(pg TOKEN_MASTER '{"acao":"piloto_ver"}')"
s() { echo "$P" | jp "ultimo.secoes.$1"; }
check "triagem: 2 itens, 1 urgente, 1 a confirmar, 2 rascunhos pendentes" "2|1|1|2" "$(s triagem.total)|$(s triagem.urgentes)|$(s triagem.a_confirmar)|$(s triagem.rascunhos_pendentes)"
check "pedidos do Mart: 1 pedido de US\$ 60"  "1|60" "$(s pedidos.mart.qtd)|$(s pedidos.mart.total_usd)"
check "loja: 3 pedidos nas últimas 24 h (o de 72 h fica fora), 2 aguardando" "ok|3|2" "$(s pedidos.woocommerce.estado)|$(s pedidos.woocommerce.qtd)|$(s pedidos.woocommerce.aguardando)"
check "estoque baixo: só o cabo (interno, ativo, ≤ 3); afiliado e oculto não contam" '[{"id":"cabo-rj45","nome":"Cabo RJ45","estoque":2}]' "$(s estoque.baixos)"
check "serviços: o vigia já rodou antes e a loja está ok (sem problema registrado agora)" "sim" "$(echo "$P" | jp ultimo.secoes.servicos.estado | grep -q 'ok' && echo sim || echo nao)"
check "pendências: sem banco, diz que está indisponível (não finge zero)" "indisponivel" "$(s pendencias.estado)"
check "produção e prazos: sem fonte, com o motivo" "nao_configurado|sim" "$(s producao_prazos.estado)|$(s producao_prazos.detalhe | grep -q 'Bling e Make.com não estão integrados' && echo sim || echo nao)"
TXT="$(echo "$P" | jp ultimo.texto)"
check "o texto abre pela triagem"            "Triagem: 2 novos nas últimas 24 h, 1 urgente(s), 1 a confirmar, 2 rascunho(s) aguardando aprovação." "$(echo "$TXT" | head -1)"
check "o texto traz os pedidos"              "sim" "$(echo "$TXT" | grep -q 'Pedidos: 1 no Mart (US\$ 60,00), 3 na loja (2 aguardando).' && echo sim || echo nao)"
check "o texto traz o estoque baixo"         "sim" "$(echo "$TXT" | grep -q 'Estoque baixo: Cabo RJ45 (2).' && echo sim || echo nao)"
check "o texto diz o que está sem fonte"     "sim" "$(echo "$TXT" | grep -q 'Produção e prazos: sem fonte ligada ainda.' && echo sim || echo nao)"
check "o resumo do agente conta as seções sem fonte" "sim" "$(echo "$R" | jp resumo | grep -q '2 seção(ões) sem fonte.' && echo sim || echo nao)"
echo ""
echo "--- loja fora do ar e sem configurar"
estado_fake '{"woo":500,"cameras":[true,true],"make":200,"bling":401}'
rodar piloto-do-dia > /dev/null
check "loja com erro: 'indisponivel', sem derrubar o piloto" "indisponivel" "$(pg TOKEN_MASTER '{"acao":"piloto_ver"}' | jp ultimo.secoes.pedidos.woocommerce.estado)"
check "e o texto diz 'loja indisponível'"    "sim" "$(pg TOKEN_MASTER '{"acao":"piloto_ver"}' | jp ultimo.texto | grep -q 'loja indisponível' && echo sim || echo nao)"
echo ""
echo "--- histórico"
check "guarda os dias anteriores (2 briefings até aqui)" "sim" "$(pg TOKEN_MASTER '{"acao":"piloto_ver"}' | php_json 'echo count($d["datas"]) >= 2 ? "sim" : "nao";')"
for i in $(seq 1 16); do rodar piloto-do-dia > /dev/null; done
check "o histórico guarda só os 14 últimos"  "14" "$(php_json 'echo count($d);' < "$SEGREDOS/piloto-do-dia.json")"

echo ""
echo "--- horário diário"
pg TOKEN_MASTER '{"acao":"agentes_salvar","id":"piloto-do-dia","nome":"Piloto do dia","departamento":"producao","tipo":"proativo","gatilho":{"tipo":"diario","hora":"00:00"},"descricao":""}' > /dev/null
pg TOKEN_MASTER '{"acao":"agentes_status","id":"piloto-do-dia","status":"ativo"}' > /dev/null
php -r '$f=$argv[1]; $d=json_decode(file_get_contents($f),true); $d["piloto-do-dia"]["ultima_tentativa"]=date("c", time()-2*86400); file_put_contents($f, json_encode($d));' "$SEGREDOS/agentes.json"
check "passou o horário e não rodou hoje: o motor roda o piloto" "sim" "$(pg TOKEN_MASTER '{"acao":"agentes_executar_vencidos"}' | php_json 'echo in_array("piloto-do-dia", array_column($d["rodadas"], "id")) ? "sim" : "nao";')"
check "já rodou hoje: não roda de novo"      "nao" "$(pg TOKEN_MASTER '{"acao":"agentes_executar_vencidos"}' | php_json 'echo in_array("piloto-do-dia", array_column($d["rodadas"], "id")) ? "sim" : "nao";')"

resumo "Vigia de serviços e Piloto do dia"
