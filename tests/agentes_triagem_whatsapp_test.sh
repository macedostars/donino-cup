#!/usr/bin/env bash
# Agente de WhatsApp (etapa 2): entrada pelo webhook da Meta, triagem e rascunho.
#
# O conectores.php recebe o webhook da Meta (Cloud API) com ASSINATURA
# (X-Hub-Signature-256, HMAC-SHA256 do corpo com WHATSAPP_APP_SECRET) e guarda
# a mensagem numa caixa de entrada. O agente lê a caixa, classifica por regras
# e PREPARA a resposta, que nasce "pendente": este agente NUNCA envia.
#
# ATENÇÃO: os payloads aqui seguem o formato documentado pela Meta, mas são
# SINTÉTICOS; não foram recebidos de um número real.
#
# Uso: bash tests/agentes_triagem_whatsapp_test.sh

source "$(dirname "${BASH_SOURCE[0]}")/lib.sh"
RAIZ="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
subir_polaris 8901 || { echo "FALHA: fixture não subiu"; exit 1; }
trap derrubar_polaris EXIT
pg() { rm -f "$SEGREDOS/rate-limit.json"; polaris_post "$1" "$2"; }
jp() { php -r '$d=json_decode(stream_get_contents(STDIN),true); $v=$d; foreach (explode(".",$argv[1]) as $p) $v=(is_array($v) && array_key_exists($p,$v)) ? $v[$p] : null; echo is_bool($v)?($v?"true":"false"):(is_array($v)?json_encode($v,JSON_UNESCAPED_UNICODE):(string)$v);' "$1"; }
php_json() { local c="$1"; shift; php -r '$d=json_decode(stream_get_contents(STDIN),true); '"$c" "$@"; }
SEGREDO_APP="segredo-do-app-de-teste"
hook() { # corpo, assinatura-ou-"auto"-ou-"nenhuma"
  local corpo="$1" ass="$2" h=()
  [ "$ass" = "auto" ] && ass="sha256=$(printf '%s' "$corpo" | openssl dgst -sha256 -hmac "$SEGREDO_APP" | sed 's/^.* //')"
  [ "$ass" != "nenhuma" ] && h=(-H "X-Hub-Signature-256: $ass")
  curl -s -o "$FIXTURE/hook.out" -w '%{http_code}' -X POST "$BASE/api/conectores.php" -H 'Content-Type: application/json' -H 'X-Forwarded-Proto: https' "${h[@]}" -d "$corpo"
}
msg() { # id from nome texto [tipo]
  local tipo="${5:-text}"
  if [ "$tipo" = "text" ]; then corpo="\"type\":\"text\",\"text\":{\"body\":\"$4\"}"; else corpo="\"type\":\"$tipo\""; fi
  printf '{"object":"whatsapp_business_account","entry":[{"changes":[{"value":{"contacts":[{"profile":{"name":"%s"},"wa_id":"%s"}],"messages":[{"from":"%s","id":"%s","timestamp":"1790000000",%s}]}}]}]}' "$3" "$2" "$2" "$1" "$corpo"
}

echo "=== O webhook exige assinatura ==="
M1="$(msg wamid.A1 5511999990001 'Maria Souza' 'Oi, gostaria de comprar câmeras CFTV, quanto custa?')"
check "sem WHATSAPP_APP_SECRET configurado: recusa (falha segura)" "401" "$(hook "$M1" "sha256=qualquer")"
check "e nada foi guardado"                "nao" "$([ -f "$SEGREDOS/whatsapp-entrada.json" ] && echo sim || echo nao)"
echo "define('WHATSAPP_APP_SECRET', '$SEGREDO_APP');" >> "$SEGREDOS/config.php"
check "sem assinatura: 401"                "401" "$(hook "$M1" nenhuma)"
check "assinatura errada: 401"             "401" "$(hook "$M1" "sha256=0000000000000000000000000000000000000000000000000000000000000000")"
check "assinatura de OUTRO corpo: 401"     "401" "$(hook "$M1" "sha256=$(printf '%s' 'outro corpo' | openssl dgst -sha256 -hmac "$SEGREDO_APP" | sed 's/^.* //')")"
check "assinatura com outro segredo: 401"  "401" "$(hook "$M1" "sha256=$(printf '%s' "$M1" | openssl dgst -sha256 -hmac 'segredo-errado' | sed 's/^.* //')")"
check "nada foi guardado pelas recusas"    "nao" "$([ -f "$SEGREDOS/whatsapp-entrada.json" ] && echo sim || echo nao)"
check "a recusa fica na auditoria"         "sim" "$(grep -q 'whatsapp_assinatura_invalida' "$SEGREDOS/auditoria.json" && echo sim || echo nao)"
check "assinatura certa: 200"              "200|EVENT_RECEIVED" "$(hook "$M1" auto)|$(cat "$FIXTURE/hook.out")"

echo ""
echo "=== A caixa de entrada ==="
check "a mensagem foi guardada, sem processar" "1|false|5511999990001|Maria Souza" "$(php_json 'echo count($d),"|",$d[0]["processado"]?"true":"false","|",$d[0]["de"],"|",$d[0]["nome"];' < "$SEGREDOS/whatsapp-entrada.json")"
check "a mesma mensagem de novo não duplica (a Meta reenvia)" "200|1" "$(hook "$M1" auto)|$(php_json 'echo count($d);' < "$SEGREDOS/whatsapp-entrada.json")"
hook "$(msg wamid.A2 5511999990002 'Banco do Zé' 'Seu boleto vence amanhã, faça o pix do pagamento')" auto > /dev/null
hook "$(msg wamid.A3 5511999990003 'Promo' 'Promoção imperdível!!! clique aqui e ganhe dinheiro')" auto > /dev/null
hook "$(msg wamid.A4 5511999990004 'Tio Zé' 'oi' )" auto > /dev/null
hook "$(msg wamid.A5 5511999990005 'Ana' '' audio)" auto > /dev/null
check "um áudio entra como [audio]"        "[audio]" "$(php_json 'foreach ($d as $m) if ($m["id"]==="wamid.A5") echo $m["texto"];' < "$SEGREDOS/whatsapp-entrada.json")"
check "5 mensagens na caixa"               "5" "$(php_json 'echo count($d);' < "$SEGREDOS/whatsapp-entrada.json")"
check "corpo que não é da Meta não entra"  "200|5" "$(curl -s -o /dev/null -w '%{http_code}' -X POST "$BASE/api/conectores.php" -H 'Content-Type: application/json' -d '{"object":"outra","entry":[]}')|$(php_json 'echo count($d);' < "$SEGREDOS/whatsapp-entrada.json")"
check "mensagem sem id ou sem remetente é ignorada" "200|5" "$(hook '{"object":"whatsapp_business_account","entry":[{"changes":[{"value":{"messages":[{"type":"text","text":{"body":"x"}}]}}]}]}' auto)|$(php_json 'echo count($d);' < "$SEGREDOS/whatsapp-entrada.json")"

echo ""
echo "=== O agente ==="
check "o agente de WhatsApp tem executor (pausado)" "pausado" "$(pg TOKEN_MASTER '{"acao":"agentes_listar"}' | php_json 'foreach ($d["agentes"] as $a) if ($a["id"]==="whatsapp-triagem") echo $a["status"];')"
R="$(pg TOKEN_MASTER '{"acao":"agentes_executar","id":"whatsapp-triagem"}')"
check "roda ok"                            "ok" "$(echo "$R" | jp resultado)"
check "5 mensagens novas, 4 rascunhos (spam não tem)" "sim" "$(echo "$R" | jp resumo | grep -q '^5 mensagens novas: .*4 rascunho(s) aguardando aprovação\.$' && echo sim || echo nao)"
T="$(pg TOKEN_MASTER '{"acao":"triagem_listar","canal":"whatsapp"}')"
it() { echo "$T" | php_json 'foreach ($d["itens"] as $i) if ($i["origem_id"]===$argv[1]) { $v=$i; foreach (explode(".",$argv[2]) as $p) $v=is_array($v)?($v[$p] ?? null):null; echo is_bool($v)?($v?"true":"false"):$v; }' "$1" "$2"; }
check "orçamento de câmeras → clientes"    "clientes" "$(it wamid.A1 categoria)"
check "boleto/pix → financeiro"            "financeiro" "$(it wamid.A2 categoria)"
check "promoção → spam"                    "spam" "$(it wamid.A3 categoria)"
check "'oi' → pessoal incerto"             "pessoal|true" "$(it wamid.A4 categoria)|$(it wamid.A4 incerto)"
check "o canal e o remetente vêm na triagem" "whatsapp|5511999990001|Maria Souza" "$(it wamid.A1 canal)|$(it wamid.A1 de)|$(it wamid.A1 nome)"
check "rascunho para o cliente, com o primeiro nome" "Olá, Maria! Recebi a sua mensagem e já vou verificar. Retorno em breve." "$(it wamid.A1 rascunho.texto)"
check "o rascunho nasce PENDENTE (aguarda aprovação)" "pendente" "$(it wamid.A1 rascunho.status)"
check "e diz quem o gerou"                 "modelo-fixo" "$(it wamid.A1 rascunho.gerado_por)"
check "spam não ganha rascunho"            "" "$(it wamid.A3 rascunho.texto)"
check "as mensagens foram marcadas como processadas" "0" "$(php_json 'echo count(array_filter($d, fn($m)=>empty($m["processado"])));' < "$SEGREDOS/whatsapp-entrada.json")"
R="$(pg TOKEN_MASTER '{"acao":"agentes_executar","id":"whatsapp-triagem"}')"
check "rodar de novo: nada novo"           "ok|Nenhuma mensagem nova." "$(echo "$R" | jp resultado)|$(echo "$R" | jp resumo)"
check "a triagem continua com 5"           "5" "$(pg TOKEN_MASTER '{"acao":"triagem_listar","canal":"whatsapp","limite":200}' | php_json 'echo count($d["itens"]);')"
hook "$(msg wamid.B1 5511999990006 'Carlos' 'URGENTE: a câmera caiu, o cliente reclamou do suporte')" auto > /dev/null
pg TOKEN_MASTER '{"acao":"agentes_executar","id":"whatsapp-triagem"}' > /dev/null
T="$(pg TOKEN_MASTER '{"acao":"triagem_listar","canal":"whatsapp"}')"
check "urgência é marcada"                 "true|clientes" "$(it wamid.B1 urgente)|$(it wamid.B1 categoria)"

echo ""
echo "=== Nunca envia ==="
EXEC_WPP="$(sed -n '/^function polaris_agente_exec_whatsapp_triagem/,/^}/p' "$RAIZ/polaris.php"; sed -n '/^function polaris_triagem_rascunho_whatsapp/,/^}/p' "$RAIZ/polaris.php")"
check "o executor não chama nenhuma função de envio" "0" "$(echo "$EXEC_WPP" | grep -cE 'whatsapp_enviar|openwa_enviar|gmail_enviar|polaris_sandbox_conector|curl_|stream_socket_client')"
check "nenhum envio foi feito: sem WhatsApp configurado e sem log de envio" "0" "$(grep -c 'sendText\|whatsapp_enviar' "$SEGREDOS/auditoria.json" 2>/dev/null)"

echo ""
echo "=== Pelo motor (vencido) ==="
pg TOKEN_MASTER '{"acao":"agentes_status","id":"whatsapp-triagem","status":"ativo"}' > /dev/null
hook "$(msg wamid.C1 5511999990007 'Zeca' 'preciso de um orçamento de instalação')" auto > /dev/null
php -r '$f=$argv[1]; $d=json_decode(file_get_contents($f),true); $d["whatsapp-triagem"]["ultima_tentativa"]=date("c", time()-6*60); file_put_contents($f, json_encode($d));' "$SEGREDOS/agentes.json"
check "passou 5 min: o motor roda o WhatsApp sozinho" "whatsapp-triagem" "$(pg TOKEN_MASTER '{"acao":"agentes_executar_vencidos"}' | php_json 'echo implode(",", array_column($d["rodadas"], "id"));')"
check "e a mensagem nova foi triada"       "clientes" "$(pg TOKEN_MASTER '{"acao":"triagem_listar","canal":"whatsapp"}' | php_json 'foreach ($d["itens"] as $i) if ($i["origem_id"]==="wamid.C1") echo $i["categoria"];')"

resumo "Agente de WhatsApp: triagem"
