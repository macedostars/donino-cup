#!/usr/bin/env bash
# Fila de aprovações e permissões dos agentes (etapa 4).
#
# O agente de WhatsApp PEDE; um humano com permissão APROVA; só então algo sai.
# Cobre: o pedido nasce junto com o rascunho; ninguém aprova sem permissão (por
# pessoa e por departamento); o DESTINO não vem do navegador (só o texto pode ser
# ajustado); recusar não envia; aprovar envia exatamente uma vez (duplo clique e
# falha com nova tentativa); limite por hora; token nunca vaza; auditoria com o
# número mascarado; e o caminho do e-mail (em modo teste, simulado).
#
# ATENÇÃO: a Meta aqui é um servidor FALSO (tests/fakes/servicos_falsos.js). Prova
# o que o Polaris manda e como reage; NÃO prova a Graph API de verdade.
#
# Uso: bash tests/agentes_aprovacao_test.sh

source "$(dirname "${BASH_SOURCE[0]}")/lib.sh"
RAIZ="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
subir_polaris 8904 || { echo "FALHA: fixture não subiu"; exit 1; }
TMP="$(mktemp -d)"; FAKE=8995
trap 'derrubar_polaris; [ -n "${FAKE_PID:-}" ] && kill "$FAKE_PID" 2>/dev/null; rm -rf "$TMP"' EXIT
pg() { rm -f "$SEGREDOS/rate-limit.json"; polaris_post "$1" "$2"; }
jp() { php -r '$d=json_decode(stream_get_contents(STDIN),true); $v=$d; foreach (explode(".",$argv[1]) as $p) $v=(is_array($v) && array_key_exists($p,$v)) ? $v[$p] : null; echo is_bool($v)?($v?"true":"false"):(is_array($v)?json_encode($v,JSON_UNESCAPED_UNICODE):(string)$v);' "$1"; }
php_json() { local c="$1"; shift; php -r '$d=json_decode(stream_get_contents(STDIN),true); '"$c" "$@"; }
SEM_PERM='Você não tem permissão para os agentes. Peça ao Master.'
estado_fake() { printf '%s' "$1" > "$TMP/estado.json"; }
envios() { grep -c '^META_ENVIO' "$TMP/fake.log" 2>/dev/null || echo 0; }
estado_fake '{"meta":200}'
node "$RAIZ/tests/fakes/servicos_falsos.js" "$FAKE" "$TMP/estado.json" "$TMP/fake.log" > "$TMP/fake.out" 2>&1 &
FAKE_PID=$!
for _ in $(seq 1 30); do grep -q pronto "$TMP/fake.out" 2>/dev/null && break; sleep 0.2; done
cat >> "$SEGREDOS/config.php" <<PHPC
define('WHATSAPP_APP_SECRET', 'segredo-app'); define('WHATSAPP_TOKEN', 'token-whats-secreto'); define('WHATSAPP_PHONE_ID', '123456');
define('WHATSAPP_API_BASE', 'http://127.0.0.1:$FAKE/v21.0'); define('POLARIS_AGENTES_DONO', 'chefe');
PHPC
hook() { local c="$1" a="sha256=$(printf '%s' "$1" | openssl dgst -sha256 -hmac segredo-app | sed 's/^.* //')"; curl -s -o /dev/null -X POST "$BASE/api/conectores.php" -H 'Content-Type: application/json' -H 'X-Forwarded-Proto: https' -H "X-Hub-Signature-256: $a" -d "$c"; }
w() { printf '{"object":"whatsapp_business_account","entry":[{"changes":[{"value":{"contacts":[{"profile":{"name":"%s"},"wa_id":"%s"}],"messages":[{"from":"%s","id":"%s","timestamp":"1790000000","type":"text","text":{"body":"%s"}}]}}]}]}' "$3" "$2" "$2" "$1" "$4"; }
hook "$(w wamid.Q1 5511999990001 'Maria Souza' 'Oi, gostaria de comprar camera CFTV, quanto custa?')"
hook "$(w wamid.Q2 5511999990002 'Banco do Zé' 'Seu boleto vence amanhã, faça o pix do pagamento')"
hook "$(w wamid.Q3 5511999990003 'Promo' 'Promoção imperdível!!! clique aqui e ganhe dinheiro')"
hook "$(w wamid.Q4 5511999990004 'Carlos' 'Preciso de suporte urgente')"
pg TOKEN_MASTER '{"acao":"agentes_executar","id":"whatsapp-triagem"}' > /dev/null
ids() { pg TOKEN_MASTER "{\"acao\":\"aprovacoes_listar\",\"status\":\"$1\"}" | php_json 'foreach ($d["aprovacoes"] as $a) echo $a["origem_id"],"=",$a["id"],"\n";'; }
id_de() { ids "${2:-pendente}" | grep "^$1=" | cut -d= -f2; }

echo "=== O pedido nasce com o rascunho ==="
L="$(pg TOKEN_MASTER '{"acao":"aprovacoes_listar"}')"
check "3 pedidos pendentes (o spam não ganha rascunho)" "3" "$(echo "$L" | php_json 'echo count($d["aprovacoes"]);')"
A1="$(id_de wamid.Q1)"; A2="$(id_de wamid.Q2)"; A4="$(id_de wamid.Q4)"
ap() { echo "$L" | php_json 'foreach ($d["aprovacoes"] as $a) if ($a["origem_id"]===$argv[1]) echo $a[$argv[2]];' "$1" "$2"; }
check "traz o agente, o departamento e o canal" "whatsapp-triagem|comunicacao|whatsapp" "$(ap wamid.Q1 agente)|$(ap wamid.Q1 departamento)|$(ap wamid.Q1 canal)"
check "o destino é o número de quem escreveu"   "5511999990001" "$(ap wamid.Q1 destino)"
check "e vem o número mascarado para a tela"    "5511*****0001" "$(ap wamid.Q1 destino_mascarado)"
check "o rascunho, com o primeiro nome"         "Olá, Maria! Recebi a sua mensagem e já vou verificar. Retorno em breve." "$(ap wamid.Q1 texto)"
check "nasce pendente, sem decisão"             "pendente||" "$(ap wamid.Q1 status)|$(ap wamid.Q1 decidido_por)|$(ap wamid.Q1 decidido_em)"
check "o rascunho da triagem aponta para o pedido" "$A1" "$(pg TOKEN_MASTER '{"acao":"triagem_listar","canal":"whatsapp"}' | php_json 'foreach ($d["itens"] as $i) if ($i["origem_id"]==="wamid.Q1") echo $i["rascunho"]["aprovacao_id"];')"
check "nada foi enviado ainda"                  "0" "$(envios)"

echo ""
echo "=== Permissões: por pessoa e por departamento ==="
for acao in aprovacoes_listar agentes_listar agentes_atividade triagem_listar vigia_ver piloto_ver; do
  check "admin sem liberação: $acao é recusado" "$SEM_PERM" "$(pg TOKEN_ADMIN "{\"acao\":\"$acao\"}" | jp erro)"
done
check "admin sem liberação não lê o log"        "Você não tem permissão para os agentes. Peça ao Master." "$(pg TOKEN_ADMIN '{"acao":"agentes_log","id":"whatsapp-triagem"}' | jp erro)"
check "admin sem liberação não decide"          "Você não tem permissão para aprovar neste departamento." "$(pg TOKEN_ADMIN "{\"acao\":\"aprovacao_decidir\",\"id\":\"$A1\",\"decisao\":\"recusar\"}" | jp erro)"
check "usuário comum: 'só o admin'"             "Só o admin pode fazer isso." "$(pg TOKEN_COMUM '{"acao":"aprovacoes_listar"}' | jp erro)"
check "admin não gerencia permissões (só Master)" "Restrito ao Master Admin.|Restrito ao Master Admin." "$(pg TOKEN_ADMIN '{"acao":"agentes_permissoes_ver"}' | jp erro)|$(pg TOKEN_ADMIN '{"acao":"agentes_permissoes_salvar","slug":"gestor","departamentos":["comunicacao"]}' | jp erro)"
check "o Master lista os admins sem permissão"  "gestor|[]|false" "$(pg TOKEN_MASTER '{"acao":"agentes_permissoes_ver"}' | php_json 'echo $d["admins"][0]["slug"],"|",json_encode($d["admins"][0]["departamentos"]),"|",$d["admins"][0]["pode_aprovar"]?"true":"false";')"
check "não libera para quem não é admin"        "Só dá para liberar agentes a um admin (o Master já vê tudo)." "$(pg TOKEN_MASTER '{"acao":"agentes_permissoes_salvar","slug":"comum","departamentos":["comunicacao"]}' | jp erro)"
check "nem ao Master"                           "Só dá para liberar agentes a um admin (o Master já vê tudo)." "$(pg TOKEN_MASTER '{"acao":"agentes_permissoes_salvar","slug":"chefe","departamentos":["comunicacao"]}' | jp erro)"
check "departamento inventado"                  "Departamento inválido." "$(pg TOKEN_MASTER '{"acao":"agentes_permissoes_salvar","slug":"gestor","departamentos":["rh"]}' | jp erro)"
check "aprovar exige liberar ao menos um departamento" "Para aprovar, libere ao menos um departamento." "$(pg TOKEN_MASTER '{"acao":"agentes_permissoes_salvar","slug":"gestor","departamentos":[],"pode_aprovar":true}' | jp erro)"
check "libera Comunicação, só para ver"         "true" "$(pg TOKEN_MASTER '{"acao":"agentes_permissoes_salvar","slug":"gestor","departamentos":["comunicacao"],"pode_aprovar":false}' | jp ok)"
LA="$(pg TOKEN_ADMIN '{"acao":"agentes_listar"}')"
check "o admin vê só os 5 agentes de Comunicação" "5|comunicacao" "$(echo "$LA" | jp resumo.total)|$(echo "$LA" | php_json 'echo implode(",", array_unique(array_column($d["agentes"], "departamento")));')"
check "e só o departamento dele nos cartões"    "1" "$(echo "$LA" | php_json 'echo count($d["departamentos"]);')"
check "sem o 'pode aprovar'"                    "false" "$(echo "$LA" | jp acesso.pode_aprovar)"
check "vê a triagem e os pedidos (Comunicação)" "ok|3" "$(pg TOKEN_ADMIN '{"acao":"triagem_listar"}' | jp ok | sed 's/true/ok/')|$(pg TOKEN_ADMIN '{"acao":"aprovacoes_listar"}' | php_json 'echo count($d["aprovacoes"]);')"
check "mas não o piloto e o vigia (são de Produção/Técnica)" "$SEM_PERM|$SEM_PERM" "$(pg TOKEN_ADMIN '{"acao":"piloto_ver"}' | jp erro)|$(pg TOKEN_ADMIN '{"acao":"vigia_ver"}' | jp erro)"
check "nem o log de um agente de Produção"      "$SEM_PERM" "$(pg TOKEN_ADMIN '{"acao":"agentes_log","id":"piloto-do-dia"}' | jp erro)"
check "só ver NÃO aprova"                       "Você não tem permissão para aprovar neste departamento." "$(pg TOKEN_ADMIN "{\"acao\":\"aprovacao_decidir\",\"id\":\"$A1\",\"decisao\":\"aprovar\"}" | jp erro)"
check "e nada foi enviado"                      "0" "$(envios)"
check "liberar um departamento NÃO libera o outro: Produção liberada vê o piloto" "ok" "$(pg TOKEN_MASTER '{"acao":"agentes_permissoes_salvar","slug":"gestor","departamentos":["comunicacao","producao"],"pode_aprovar":false}' >/dev/null; pg TOKEN_ADMIN '{"acao":"piloto_ver"}' | jp ok | sed 's/true/ok/')"
pg TOKEN_MASTER '{"acao":"agentes_permissoes_salvar","slug":"gestor","departamentos":["comunicacao"],"pode_aprovar":true}' > /dev/null
check "com 'pode aprovar' em Comunicação"       "true" "$(pg TOKEN_ADMIN '{"acao":"agentes_listar"}' | jp acesso.pode_aprovar)"
check "a permissão fica na auditoria"           "sim" "$(grep -q 'agentes_permissoes_salvar' "$SEGREDOS/auditoria.json" && echo sim || echo nao)"

echo ""
echo "=== Recusar não envia ==="
R="$(pg TOKEN_ADMIN "{\"acao\":\"aprovacao_decidir\",\"id\":\"$A2\",\"decisao\":\"recusar\",\"motivo\":\"é cobrança falsa\"}")"
check "recusado"                                "true|recusada" "$(echo "$R" | jp ok)|$(echo "$R" | jp status)"
check "nada foi enviado"                        "0" "$(envios)"
check "a decisão guarda quem e o motivo"        "gestor|é cobrança falsa" "$(pg TOKEN_MASTER '{"acao":"aprovacoes_listar","status":"recusada"}' | php_json 'echo $d["aprovacoes"][0]["decidido_por"],"|",$d["aprovacoes"][0]["motivo"];')"
check "o rascunho da triagem passa a 'recusada'" "recusada" "$(pg TOKEN_MASTER '{"acao":"triagem_listar","canal":"whatsapp"}' | php_json 'foreach ($d["itens"] as $i) if ($i["origem_id"]==="wamid.Q2") echo $i["rascunho"]["status"];')"
check "decidir de novo é recusado"              "Este pedido já foi decidido." "$(pg TOKEN_ADMIN "{\"acao\":\"aprovacao_decidir\",\"id\":\"$A2\",\"decisao\":\"aprovar\"}" | jp erro)"
check "e ainda nada foi enviado"                "0" "$(envios)"

echo ""
echo "=== Aprovar envia, com o texto ajustado e o destino original ==="
check "decisão inventada"                       "Decisão tem que ser 'aprovar' ou 'recusar'." "$(pg TOKEN_ADMIN "{\"acao\":\"aprovacao_decidir\",\"id\":\"$A1\",\"decisao\":\"talvez\"}" | jp erro)"
check "pedido que não existe"                   "Pedido não encontrado." "$(pg TOKEN_ADMIN '{"acao":"aprovacao_decidir","id":"naoexiste","decisao":"aprovar"}' | jp erro)"
check "texto vazio é recusado (nada enviado)"   "O texto tem que ter de 1 a 1500 caracteres." "$(pg TOKEN_ADMIN "{\"acao\":\"aprovacao_decidir\",\"id\":\"$A1\",\"decisao\":\"aprovar\",\"texto\":\"   \"}" | jp erro)"
GRANDE="$(php -r 'echo str_repeat("a", 1501);')"
check "texto grande demais é recusado"          "O texto tem que ter de 1 a 1500 caracteres." "$(pg TOKEN_ADMIN "{\"acao\":\"aprovacao_decidir\",\"id\":\"$A1\",\"decisao\":\"aprovar\",\"texto\":\"$GRANDE\"}" | jp erro)"
check "nada saiu pelos erros de validação"      "0" "$(envios)"
# o cliente TENTA trocar o destino: o servidor ignora
R="$(pg TOKEN_ADMIN "{\"acao\":\"aprovacao_decidir\",\"id\":\"$A1\",\"decisao\":\"aprovar\",\"texto\":\"Olá, Maria! O kit com 4 câmeras sai por R\$ 1.890. Posso enviar o orçamento?\",\"destino\":\"5511000000000\",\"canal\":\"email\"}")"
check "aprovado e enviado"                      "true|enviada" "$(echo "$R" | jp ok)|$(echo "$R" | jp status)"
check "UM envio saiu"                           "1" "$(envios)"
ENV="$(grep '^META_ENVIO' "$TMP/fake.log" | tail -1)"
check "para o número ORIGINAL (o destino do navegador foi ignorado)" "sim" "$(echo "$ENV" | grep -q '"to":"5511999990001"' && ! echo "$ENV" | grep -q 5511000000000 && echo sim || echo nao)"
check "com o texto ajustado"                    "sim" "$(echo "$ENV" | php -r 'preg_match("/corpo=(.*)$/", stream_get_contents(STDIN), $m); $c=json_decode($m[1],true); echo ($c["text"]["body"] ?? "") === "Olá, Maria! O kit com 4 câmeras sai por R\$ 1.890. Posso enviar o orçamento?" ? "sim" : "nao";')"
check "pelo canal certo, com o token no cabeçalho" "sim" "$(echo "$ENV" | grep -q 'auth=Bearer token-whats-secreto' && echo sim || echo nao)"
check "o pedido guarda o texto original e o final" "sim" "$(pg TOKEN_MASTER '{"acao":"aprovacoes_listar","status":"enviada"}' | php_json '$a=$d["aprovacoes"][0]; echo ($a["texto_original"]==="Olá, Maria! Recebi a sua mensagem e já vou verificar. Retorno em breve." && strpos($a["texto"],"R\$ 1.890")!==false && $a["resultado"]==="Enviado pelo WhatsApp." && $a["decidido_por"]==="gestor") ? "sim" : "nao";')"
check "o rascunho da triagem mostra 'enviada' com o texto final" "enviada" "$(pg TOKEN_MASTER '{"acao":"triagem_listar","canal":"whatsapp"}' | php_json 'foreach ($d["itens"] as $i) if ($i["origem_id"]==="wamid.Q1") echo $i["rascunho"]["status"];')"
check "aprovar de novo: já decidido (não reenvia)" "Este pedido já foi decidido." "$(pg TOKEN_ADMIN "{\"acao\":\"aprovacao_decidir\",\"id\":\"$A1\",\"decisao\":\"aprovar\"}" | jp erro)"
check "continua UM envio"                       "1" "$(envios)"

echo ""
echo "=== Duplo clique: duas aprovações ao mesmo tempo, um envio só ==="
(pg TOKEN_ADMIN "{\"acao\":\"aprovacao_decidir\",\"id\":\"$A4\",\"decisao\":\"aprovar\"}" > "$TMP/d1.out" &) ; (pg TOKEN_MASTER "{\"acao\":\"aprovacao_decidir\",\"id\":\"$A4\",\"decisao\":\"aprovar\"}" > "$TMP/d2.out" &) ; sleep 3
check "só um envio saiu (1 + 1)"                "2" "$(envios)"
check "uma resposta foi ok e a outra recusada"  "1" "$(cat "$TMP/d1.out" "$TMP/d2.out" | grep -c '"status":"enviada"')"
check "a outra foi barrada ('já decidido' ou 'já está sendo enviado')" "1" "$( (cat "$TMP/d1.out"; echo; cat "$TMP/d2.out") | php -r 'foreach (explode("\n", stream_get_contents(STDIN)) as $l) { $d=json_decode($l,true); if (is_array($d) && preg_match("/já foi decidido|já está sendo enviado/u", $d["erro"] ?? "")) $n=($n ?? 0)+1; } echo $n ?? 0;')"

# O servidor de teste atende um pedido por vez, então o "ao mesmo tempo" acima acaba em sequência;
# a trava contra o envio SIMULTÂNEO de verdade (outro processo no meio do envio) é o estado "enviando":
php -r '$f=$argv[1]; $d=json_decode(file_get_contents($f),true); $d["noar"]=["id"=>"noar","agente"=>"whatsapp-triagem","departamento"=>"comunicacao","canal"=>"whatsapp","destino"=>"5511999990099","nome"=>"X","assunto"=>"","texto"=>"oi","texto_original"=>"oi","origem_id"=>"mid-noar","status"=>"enviando","criado_em"=>date("c"),"decidido_por"=>"outro","decidido_em"=>date("c"),"motivo"=>"","resultado"=>""]; file_put_contents($f, json_encode($d));' "$SEGREDOS/aprovacoes-agentes.json"
check "um pedido que OUTRO processo está enviando agora: barrado" "Este pedido já está sendo enviado." "$(pg TOKEN_ADMIN '{"acao":"aprovacao_decidir","id":"noar","decisao":"aprovar"}' | jp erro)"
check "e recusar um pedido em envio também é barrado" "Este pedido já está sendo enviado." "$(pg TOKEN_ADMIN '{"acao":"aprovacao_decidir","id":"noar","decisao":"recusar"}' | jp erro)"
check "o pedido em envio aparece na fila"       "enviando" "$(pg TOKEN_MASTER '{"acao":"aprovacoes_listar"}' | php_json 'foreach ($d["aprovacoes"] as $a) if ($a["id"]==="noar") echo $a["status"];')"
check "continua sem envio extra"                "2" "$(envios)"

echo ""
echo "=== Falha da Meta: fica para nova tentativa ==="
hook "$(w wamid.Q5 5511999990005 'Ana' 'Quanto custa a instalação de camera?')"
pg TOKEN_MASTER '{"acao":"agentes_executar","id":"whatsapp-triagem"}' > /dev/null
A5="$(id_de wamid.Q5)"
estado_fake '{"meta":400}'
R="$(pg TOKEN_ADMIN "{\"acao\":\"aprovacao_decidir\",\"id\":\"$A5\",\"decisao\":\"aprovar\"}")"
check "a Meta recusou: o Polaris diz a verdade"  "false|falhou|WhatsApp Business recusou o envio" "$(echo "$R" | jp ok)|$(echo "$R" | jp status)|$(echo "$R" | jp erro)"
check "o pedido continua na fila (falhou)"      "falhou" "$(pg TOKEN_MASTER '{"acao":"aprovacoes_listar"}' | php_json 'foreach ($d["aprovacoes"] as $a) if ($a["id"]===$argv[1]) echo $a["status"];' "$A5")"
check "e o rascunho da triagem NÃO diz 'enviada'" "pendente" "$(pg TOKEN_MASTER '{"acao":"triagem_listar","canal":"whatsapp"}' | php_json 'foreach ($d["itens"] as $i) if ($i["origem_id"]==="wamid.Q5") echo $i["rascunho"]["status"];')"
estado_fake '{"meta":200}'
R="$(pg TOKEN_ADMIN "{\"acao\":\"aprovacao_decidir\",\"id\":\"$A5\",\"decisao\":\"aprovar\"}")"
check "nova tentativa funciona"                 "true|enviada" "$(echo "$R" | jp ok)|$(echo "$R" | jp status)"

echo ""
echo "=== Limite por hora ==="
hook "$(w wamid.Q6 5511999990006 'Beto' 'Quanto custa camera?')"
pg TOKEN_MASTER '{"acao":"agentes_executar","id":"whatsapp-triagem"}' > /dev/null
A6="$(id_de wamid.Q6)"
php -r '$f=$argv[1]; $d=json_decode(file_get_contents($f),true); for ($i=0;$i<30;$i++) { $d["fake$i"]=["id"=>"fake$i","agente"=>"whatsapp-triagem","departamento"=>"comunicacao","canal"=>"whatsapp","destino"=>"5500","status"=>"enviada","decidido_em"=>date("c"),"criado_em"=>date("c"),"origem_id"=>"x$i"]; } file_put_contents($f, json_encode($d));' "$SEGREDOS/aprovacoes-agentes.json"
check "30 envios na última hora: o 31º é barrado" "Limite de 30 envios por hora deste agente atingido." "$(pg TOKEN_ADMIN "{\"acao\":\"aprovacao_decidir\",\"id\":\"$A6\",\"decisao\":\"aprovar\"}" | jp erro)"
check "e não saiu nada (o log do fake tem 4: a recusada pela Meta também conta como tentativa)" "4" "$(envios | awk '{print $1}')"

echo ""
echo "=== Auditoria e segredos ==="
AUD="$(cat "$SEGREDOS/auditoria.json")"
check "toda decisão está na auditoria"          "sim" "$(echo "$AUD" | grep -q 'agentes_aprovacao' && echo sim || echo nao)"
check "com o número MASCARADO"                  "sim" "$(echo "$AUD" | grep -q '5511\*\*\*\*\*0001' && echo sim || echo nao)"
check "o número inteiro NUNCA aparece na auditoria" "0" "$(echo "$AUD" | grep -c '5511999990001')"
check "o texto da mensagem não vai para a auditoria" "0" "$(echo "$AUD" | grep -c 'kit com 4 câmeras')"
check "o token da Meta nunca vai para estado, log ou auditoria" "0" "$(cat "$SEGREDOS/auditoria.json" "$SEGREDOS/agentes.json" "$SEGREDOS/aprovacoes-agentes.json" "$SEGREDOS/caixa-triagem.json" 2>/dev/null | grep -c 'token-whats-secreto')"
check "o log do agente mostra a aprovação e quem aprovou" "sim" "$(pg TOKEN_MASTER '{"acao":"agentes_log","id":"whatsapp-triagem","limite":50}' | php_json 'foreach ($d["log"] as $l) if (strpos($l["texto"], "enviada — por gestor") !== false) { echo "sim"; break; }')"

echo ""
echo "=== Linha do tempo (o que cada agente fez) ==="
ATIV="$(pg TOKEN_MASTER '{"acao":"agentes_atividade","limite":100}')"
check "traz execuções, aprovações e pedidos"    "sim" "$(echo "$ATIV" | php_json '$t=implode("\n", array_column($d["eventos"],"texto")); echo (strpos($t,"mensagens novas")!==false && strpos($t,"enviada — por gestor")!==false && strpos($t,"aguardando aprovação")!==false) ? "sim" : "nao";')"
check "do mais recente para o mais antigo"      "sim" "$(echo "$ATIV" | php_json '$e=array_column($d["eventos"],"em"); $s=$e; rsort($s); echo $e===$s ? "sim" : "nao";')"
check "filtra por agente"                       "whatsapp-triagem" "$(pg TOKEN_MASTER '{"acao":"agentes_atividade","agente":"whatsapp-triagem"}' | php_json 'echo implode(",", array_unique(array_column($d["eventos"],"agente")));')"
check "admin de Comunicação vê; sem liberação não vê" "ok|$SEM_PERM" "$(pg TOKEN_ADMIN '{"acao":"agentes_atividade"}' | jp ok | sed 's/true/ok/')|$(pg TOKEN_MASTER '{"acao":"agentes_permissoes_salvar","slug":"gestor","departamentos":[]}' >/dev/null; pg TOKEN_ADMIN '{"acao":"agentes_atividade"}' | jp erro)"
pg TOKEN_MASTER '{"acao":"agentes_permissoes_salvar","slug":"gestor","departamentos":["comunicacao"],"pode_aprovar":true}' > /dev/null

echo ""
echo "=== E-mail (em modo TESTE: simulado, nada sai) ==="
check "o Master liga o modo teste"              "test" "$(pg TOKEN_MASTER '{"acao":"master_modo_definir","modo":"test"}' | jp modo)"
pg TOKEN_MASTER '{"acao":"salvar_conector_pessoal","plataforma":"gmail","campos":{"email":"dono@exemplo.com","app_password":"senha-do-gmail-secreta"}}' > /dev/null
php -r '$f=$argv[1]; $d=json_decode(file_get_contents($f),true); $d["emailped"]=["id"=>"emailped","agente"=>"rascunho-estilo","departamento"=>"comunicacao","canal"=>"email","destino"=>"cliente@empresa.com","nome"=>"Cliente","assunto"=>"Re: Orçamento","texto"=>"Prezado, segue o orçamento.","texto_original"=>"Prezado, segue o orçamento.","origem_id"=>"mail-1","status"=>"pendente","criado_em"=>date("c"),"decidido_por"=>null,"decidido_em"=>null,"motivo"=>"","resultado"=>""]; file_put_contents($f, json_encode($d));' "$SEGREDOS/aprovacoes-agentes.json"
R="$(pg TOKEN_ADMIN '{"acao":"aprovacao_decidir","id":"emailped","decisao":"aprovar"}')"
check "e-mail aprovado"                         "true|enviada" "$(echo "$R" | jp ok)|$(echo "$R" | jp status)"
check "diz que foi SIMULADO"                    "Enviado em modo TESTE (simulado, nada saiu)." "$(pg TOKEN_MASTER '{"acao":"aprovacoes_listar","status":"enviada"}' | php_json 'foreach ($d["aprovacoes"] as $a) if ($a["id"]==="emailped") echo $a["resultado"];')"
check "o e-mail aparece mascarado"              "cl***@empresa.com" "$(pg TOKEN_MASTER '{"acao":"aprovacoes_listar","status":"enviada"}' | php_json 'foreach ($d["aprovacoes"] as $a) if ($a["id"]==="emailped") echo $a["destino_mascarado"];')"
check "a senha do Gmail nunca vai para estado ou auditoria" "0" "$(cat "$SEGREDOS/auditoria.json" "$SEGREDOS/aprovacoes-agentes.json" "$SEGREDOS/agentes.json" | grep -c 'senha-do-gmail-secreta')"
check "e nenhum envio novo saiu pela Meta"      "4" "$(envios | awk '{print $1}')"

echo ""
echo "=== Por dentro ==="
DEC="$(sed -n "/^if (\$acaoSolicitada === 'aprovacao_decidir') {/,/^}/p" "$RAIZ/polaris.php")"
check "o handler de decidir NUNCA lê destino nem canal do navegador" "0" "$(echo "$DEC" | grep -cE "body\['(destino|canal|para|numero)'\]")"
check "só um lugar envia de verdade (polaris_agentes_enviar)" "1" "$(grep -c 'polaris_conector_whatsapp_enviar(\$destino, \$texto)' "$RAIZ/polaris.php")"
check "o executor de WhatsApp não chama envio"  "0" "$(sed -n '/^function polaris_agente_exec_whatsapp_triagem/,/^}/p' "$RAIZ/polaris.php" | grep -cE 'whatsapp_enviar|agentes_enviar|gmail_enviar|aprovacao_decidir')"
check "WHATSAPP_API_BASE fora do laço local exige https" "1" "$(grep -c 'WHATSAPP_API_BASE precisa começar com https://' "$RAIZ/conectores.php")"

resumo "Fila de aprovações e permissões"
