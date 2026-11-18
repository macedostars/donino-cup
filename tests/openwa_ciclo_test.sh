#!/usr/bin/env bash
# A ponte de WhatsApp (openwa.php) fazendo o ciclo inteiro, de verdade.
#
# Até 18/10/2026 nenhuma suíte tinha feito esse caminho: a de "Chamadas e
# OpenWA" confere o código com grep, e a prova da chamada de vídeo
# respondeu o canal OpenWA com um stub. Rodando o ciclo contra um OpenWA
# fiel ao público (rmyndharis/OpenWA 0.25.0, contrato lido no código-fonte
# dele), três coisas apareceram — e é isso que esta suíte trava:
#
#   1. ROTA. O openwa.php chama POST {OPENWA_API_URL}/sendText. O OpenWA
#      público só tem POST /api/sessions/{sessão}/messages/send-text e
#      responde 404 na outra: o toque da chamada nunca saía. A saída é uma
#      linha no config.php (OPENWA_ENDPOINT_ENVIAR_TEXTO), sem mexer em
#      código — provada aqui.
#   2. DDI. "(51) 98765-4321", como a agenda do celular guarda, virava
#      51987654321@c.us — que o WhatsApp lê como +51, o Peru.
#   3. ESPERA. Com o OpenWA travado, chamada_tocar segurava a chamada por
#      10 s, e a tela de chamada espera essa resposta pra começar a tocar.
#
# O OpenWA é simulado num php -S separado (mesmo idioma do teste da
# MercadoPago). O código sob teste é o real, byte a byte.
#
# Uso: bash tests/openwa_ciclo_test.sh

source "$(dirname "${BASH_SOURCE[0]}")/lib.sh"
RAIZ="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
PORTA_APP=8881
PORTA_WA=8882
CHAVE='chave-de-teste-nao-e-de-ninguem'

# --- O OpenWA de mentira --------------------------------------------------
# Contrato do OpenWA público 0.25.0: POST /api/sessions/{sessionId}/messages/
# send-text, chave em X-API-Key, corpo {chatId, text} — o DTO só exige texto
# não-vazio, nenhuma regra de formato no chatId (por isso um número sem DDI
# passa e vai pra outro país) —, resposta 201 {messageId, timestamp}, e o
# 404 padrão do Nest pra rota que não existe. O guard de chave só roda em
# rota que existe. O modo 'compat' aceita também POST /api/sendText, que é o
# contrato que o openwa.php assume por padrão. Estado em arquivos, relido a
# cada requisição: troca de modo sem reiniciar.
WADIR="$(mktemp -d)"
printf '%s' "$CHAVE" > "$WADIR/chave"; printf polaris > "$WADIR/sessao"
printf compat > "$WADIR/modo";        printf 0 > "$WADIR/atraso"
cat > "$WADIR/router.php" <<'PHPWA'
<?php
$dir = __DIR__;
$ler = function ($n, $p) use ($dir) { return is_file("$dir/$n") ? trim(file_get_contents("$dir/$n")) : $p; };
$metodo = $_SERVER['REQUEST_METHOD'];
$rota = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
$bruto = file_get_contents('php://input');
$chave = $ler('chave', '');
$chaveVeio = null;
foreach (getallheaders() as $k => $v) if (strtolower($k) === 'x-api-key') $chaveVeio = $v;
// A chave em si nunca vai pro registro: só se veio e se confere.
file_put_contents("$dir/recebidas.jsonl", json_encode([
    'rota' => $rota,
    'chave_veio' => $chaveVeio !== null,
    'chave_confere' => $chaveVeio !== null && $chave !== '' && hash_equals($chave, $chaveVeio),
    'content_type' => $_SERVER['CONTENT_TYPE'] ?? null,
    'corpo' => json_decode($bruto, true),
], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . "\n", FILE_APPEND | LOCK_EX);
$atraso = (int) $ler('atraso', '0');
if ($atraso > 0) sleep($atraso);
function sai($codigo, $dados) {
    http_response_code($codigo);
    header('Content-Type: application/json');
    echo json_encode($dados, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}
$real = $metodo === 'POST' && preg_match('#^/api/sessions/([^/]+)/messages/send-text$#', $rota, $m);
$compat = $metodo === 'POST' && $rota === '/api/sendText' && $ler('modo', 'upstream') === 'compat';
if (!$real && !$compat) sai(404, ['message' => "Cannot $metodo $rota", 'error' => 'Not Found', 'statusCode' => 404]);
if ($chaveVeio === null || $chave === '' || !hash_equals($chave, $chaveVeio)) {
    sai(401, ['message' => 'Invalid API key', 'error' => 'Unauthorized', 'statusCode' => 401]);
}
if ($real && $m[1] !== $ler('sessao', '')) sai(404, ['message' => 'Session not found', 'error' => 'Not Found', 'statusCode' => 404]);
$c = json_decode($bruto, true);
$chatId = is_array($c) ? ($c['chatId'] ?? null) : null;
$texto = is_array($c) ? ($c['text'] ?? null) : null;
$erros = [];
if (!is_string($chatId) || $chatId === '') $erros[] = 'chatId should not be empty';
if (!is_string($texto) || $texto === '') $erros[] = 'text should not be empty';
if ($erros) sai(400, ['message' => $erros, 'error' => 'Bad Request', 'statusCode' => 400]);
sai(201, ['messageId' => 'true_' . $chatId . '_3EB0' . strtoupper(bin2hex(random_bytes(8))), 'timestamp' => time()]);
PHPWA

subir_wa() {
  porta_ocupada "$PORTA_WA" && return 1
  # Vários processos: o teste do OpenWA travado deixa um dormindo, e o
  # resto da suíte não pode ficar na fila atrás dele.
  PHP_CLI_SERVER_WORKERS=4 php -S "127.0.0.1:${PORTA_WA}" "$WADIR/router.php" > "$WADIR/wa.log" 2>&1 &
  WA_PID=$!
  for _ in $(seq 1 40); do curl -s -o /dev/null --max-time 1 "http://127.0.0.1:${PORTA_WA}/" && break; sleep 0.25; done
  : > "$WADIR/recebidas.jsonl"   # a sondagem de "subiu?" não conta
}
derrubar_wa() { pkill -P "$WA_PID" 2>/dev/null; kill "$WA_PID" 2>/dev/null; wait "$WA_PID" 2>/dev/null; }

jcampo() {   # campo aninhado ("a.b.c") de um JSON, sem depender de jq
  php -r '$d=json_decode(stream_get_contents(STDIN),true);
    foreach(explode(".",$argv[1]) as $k){ if(!is_array($d)||!array_key_exists($k,$d)){$d="";break;} $d=$d[$k]; }
    echo is_bool($d)?($d?"true":"false"):(is_scalar($d)?$d:json_encode($d,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES));' "$1"
}
recebidas() { wc -l < "$WADIR/recebidas.jsonl" | tr -d ' '; }
ultima()    { tail -n1 "$WADIR/recebidas.jsonl"; }
# O limite de 20 por minuto por pessoa vale pra chamada_tocar e pra
# adicionar_contato. Aqui ele é zerado antes de cada uma: o assunto desta
# suíte é o WhatsApp, não o limitador (que tem suíte própria).
sem_limite() { rm -f "$SEGREDOS/rate-limit.json"; }
testar_envio() { polaris_post "$1" "{\"acao\":\"admin_openwa_testar_envio\",\"numero\":\"$2\",\"mensagem\":\"$3\"}"; }
tocar() { sem_limite; polaris_post "$1" "{\"acao\":\"chamada_tocar\",\"destino_slug\":\"$2\"}"; }
contato() { sem_limite; polaris_post "$1" "{\"acao\":\"adicionar_contato\",\"nome\":\"$2\",\"telefone\":\"$3\"}" > /dev/null; }
config_troca() { sed -i "s|$1|$2|" "$SEGREDOS/config.php"; }
# Mesmo idioma do auth_permissoes_test.sh: o servidor guarda o config.php
# compilado (OPcache) e só revalida de tempos em tempos. Editar não basta —
# repete o envio de teste até a mudança aparecer, e deixa a última
# resposta em $WADIR/resp.json.
envio_ate() {
  for _ in $(seq 1 25); do
    testar_envio TOKEN_MASTER '5551987654321' 'sonda de config' > "$WADIR/resp.json"
    { cat "$WADIR/resp.json"; ultima; } | grep -qF -- "$1" && return 0
    sleep 0.4
  done
  echo "FALHA: o servidor não enxergou a mudança do config em 10 s" >&2; return 1
}

subir_polaris "$PORTA_APP" || exit 1
trap 'derrubar_wa; derrubar_polaris; rm -rf "$WADIR"' EXIT
cat >> "$SEGREDOS/config.php" <<PHPCONF
define('OPENWA_API_URL', 'http://127.0.0.1:${PORTA_WA}/api');
define('OPENWA_API_KEY', '${CHAVE}');
define('POLARIS_CHAMADAS_HMAC_SECRET', 'segredo-hmac-de-teste');
PHPCONF
subir_wa || exit 1
envio_ate '"ok":true' || exit 1
: > "$WADIR/recebidas.jsonl"

echo "=== 1. Instância que responde /api/sendText (o padrão do openwa.php) ==="
R="$(testar_envio TOKEN_MASTER '(51) 98765-4321' 'teste de bancada')"
check "envio de teste: ok" "true" "$(echo "$R" | jcampo ok)"
check "messageId do OpenWA volta pro admin" "true_5551987654321@c.us_" "$(echo "$R" | jcampo resposta.messageId | cut -c1-24)"
L="$(ultima)"
check "número da agenda sem 55 ganha o DDI" "5551987654321@c.us" "$(echo "$L" | jcampo corpo.chatId)"
check "o texto chega igual" "teste de bancada" "$(echo "$L" | jcampo corpo.text)"
check "a chave vai no X-API-Key e confere" "true" "$(echo "$L" | jcampo chave_confere)"
check "Content-Type JSON" "application/json" "$(echo "$L" | jcampo content_type)"
AUD="$(php -r '$a=json_decode(file_get_contents($argv[1]),true); $e=end($a); echo $e["acao"]."|".$e["detalhe"];' "$SEGREDOS/auditoria.json")"
check "a auditoria registra o teste" "admin_openwa_testar_envio|(51) 98765-4321 => ok" "$AUD"
check "admin que não é master também testa" "true" "$(testar_envio TOKEN_ADMIN '5551987654321' 'do gestor' | jcampo ok)"
ANTES="$(recebidas)"
R="$(testar_envio TOKEN_MASTER '' 'sem numero')"
check "sem número: recusa antes de sair" "Informe \"numero\" e \"mensagem\" para o teste." "$(echo "$R" | jcampo erro)"
check "pessoa comum não dispara o teste" "400" \
  "$(polaris_status TOKEN_COMUM '{"acao":"admin_openwa_testar_envio","numero":"5551987654321","mensagem":"x"}')"
check "e nada disso chega no OpenWA" "$ANTES" "$(recebidas)"
printf outra-chave > "$WADIR/chave"
R="$(testar_envio TOKEN_MASTER '5551987654321' 'chave trocada')"
check "chave trocada no OpenWA: o admin vê o 401" "OpenWA respondeu HTTP 401" "$(echo "$R" | jcampo erro)"
check "com o corpo bruto pra diagnóstico" "Invalid API key" "$(echo "$R" | jcampo resposta_bruta | jcampo message)"
printf '%s' "$CHAVE" > "$WADIR/chave"
config_troca "define('OPENWA_API_KEY', '${CHAVE}');" "define('OPENWA_API_KEY', 'COLE_QUANDO_TIVER');"
envio_ate '"chave_veio":false' || exit 1
check "chave não preenchida: vai SEM o cabeçalho" "false" "$(ultima | jcampo chave_veio)"
check "e o OpenWA recusa com 401" "OpenWA respondeu HTTP 401" "$(jcampo erro < "$WADIR/resp.json")"
config_troca "define('OPENWA_API_KEY', 'COLE_QUANDO_TIVER');" "define('OPENWA_API_KEY', '${CHAVE}');"
envio_ate '"chave_veio":true' || exit 1
config_troca "define('OPENWA_API_URL', 'http://127.0.0.1:${PORTA_WA}/api');" "define('OPENWA_API_URL', 'COLE_QUANDO_TIVER');"
envio_ate 'OPENWA_API_URL no config' || exit 1
ANTES="$(recebidas)"
R="$(testar_envio TOKEN_MASTER '5551987654321' 'sem url')"
check "URL não preenchida: diz o que falta" "OpenWA ainda não configurado — adicione OPENWA_API_URL no config.php." "$(echo "$R" | jcampo erro)"
check "e não tenta sair" "$ANTES" "$(recebidas)"
config_troca "define('OPENWA_API_URL', 'COLE_QUANDO_TIVER');" "define('OPENWA_API_URL', 'http://127.0.0.1:${PORTA_WA}/api');"
envio_ate '"ok":true' || exit 1

echo ""
echo "=== 2. OpenWA público: a rota certa vem do config.php ==="
printf upstream > "$WADIR/modo"
R="$(testar_envio TOKEN_MASTER '5551987654321' 'sem a linha')"
check "sem a linha no config, o público responde 404" "OpenWA respondeu HTTP 404" "$(echo "$R" | jcampo erro)"
check "porque a ponte chamou /api/sendText" "/api/sendText" "$(ultima | jcampo rota)"
cat >> "$SEGREDOS/config.php" <<'PHPCONF'
define('OPENWA_ENDPOINT_ENVIAR_TEXTO', '/sessions/polaris/messages/send-text');
PHPCONF
envio_ate '/api/sessions/polaris/messages/send-text' || exit 1
R="$(cat "$WADIR/resp.json")"
check "com a linha: ok" "true" "$(echo "$R" | jcampo ok)"
check "pela rota real" "/api/sessions/polaris/messages/send-text" "$(ultima | jcampo rota)"
check "messageId de volta" "true_5551987654321@c.us_" "$(echo "$R" | jcampo resposta.messageId | cut -c1-24)"
printf outra-sessao > "$WADIR/sessao"
R="$(testar_envio TOKEN_MASTER '5551987654321' 'sessao errada')"
check "ID de sessão errado: o admin vê o 404" "OpenWA respondeu HTTP 404" "$(echo "$R" | jcampo erro)"
check "com a explicação do OpenWA" "Session not found" "$(echo "$R" | jcampo resposta_bruta | jcampo message)"
printf polaris > "$WADIR/sessao"

echo ""
echo "=== 3. O toque da chamada, ponta a ponta ==="
contato TOKEN_MASTER 'Gestor' '+55 51 98765-4321'
ANTES="$(recebidas)"
R="$(tocar TOKEN_MASTER gestor)"
check "chamada_tocar ok" "true" "$(echo "$R" | jcampo ok)"
check "toque por WhatsApp enviado" "true" "$(echo "$R" | jcampo toque_whatsapp)"
check "uma mensagem chegou no OpenWA" "$((ANTES + 1))" "$(recebidas)"
L="$(ultima)"
check "pro telefone salvo do Gestor" "5551987654321@c.us" "$(echo "$L" | jcampo corpo.chatId)"
# Desde 18/11 o toque leva um link para atender direto (sala + token
# assinado da chamada), no lugar de "Abra o app pra atender".
TXT="$(echo "$L" | jcampo corpo.text)"
check "com o texto exato na 1ª linha, emoji incluso" "📞 Chefe está te chamando agora no Stars Polaris!" \
  "$(printf '%s' "$TXT" | head -1)"
SALA="$(echo "$R" | jcampo sala)"
TOKEN_CH="$(echo "$R" | jcampo tokenChamada)"
check "2ª linha: link para atender com a sala desta chamada" "sim" \
  "$(printf '%s' "$TXT" | sed -n 2p | grep -qF "sala=${SALA}&t=" && echo sim || echo nao)"
check "e o token do link é o token assinado desta chamada" "sim" \
  "$(php -r '$l=$argv[1]; parse_str(parse_url(trim(substr($l, strpos($l, "http"))), PHP_URL_QUERY), $q); echo ($q["t"] ?? "") === $argv[2] ? "sim" : "nao";' "$(printf '%s' "$TXT" | sed -n 2p)" "$TOKEN_CH")"
check "sala nomeada origem_destino" "polaris_chefe_gestor_" "${SALA:0:21}"
TOK="$(echo "$R" | jcampo tokenChamada)"
PAYLOAD="$(printf '%s' "${TOK%%.*}" | base64 -d 2>/dev/null)"
check "o token assinado está preso a ESTA sala" "$SALA" "$(echo "$PAYLOAD" | jcampo sala)"
check "e ao destino certo" "gestor" "$(echo "$PAYLOAD" | jcampo destino)"
check "assinatura HMAC confere" \
  "$(php -r 'echo hash_hmac("sha256",$argv[1],"segredo-hmac-de-teste");' "${TOK%%.*}")" "${TOK##*.}"
ANTES="$(recebidas)"
R="$(tocar TOKEN_MASTER comum)"
check "destino sem contato salvo: a chamada segue" "true" "$(echo "$R" | jcampo ok)"
check "sem toque" "false" "$(echo "$R" | jcampo toque_whatsapp)"
check "e nada sai pro OpenWA" "$ANTES" "$(recebidas)"
contato TOKEN_MASTER 'Comum' '(51) 98765-4321'
tocar TOKEN_MASTER comum > /dev/null
check "contato salvo sem 55: o toque vai pro Brasil, não pro Peru" "5551987654321@c.us" "$(ultima | jcampo corpo.chatId)"
contato TOKEN_ADMIN 'CHEFE' '+55 11 91234-5678'
check "nome do contato em maiúsculas ainda casa" "true" "$(tocar TOKEN_ADMIN chefe | jcampo toque_whatsapp)"

echo ""
echo "=== 4. OpenWA travado ou fora do ar ==="
printf 12 > "$WADIR/atraso"
sem_limite
T="$(curl -s -o "$WADIR/resp.json" -w '%{time_total}' -X POST "$BASE/api/polaris.php" \
  -H 'X-Forwarded-Proto: https' -H 'X-Polaris-Token: TOKEN_MASTER' -H 'Content-Type: application/json' \
  -d '{"acao":"chamada_tocar","destino_slug":"gestor"}')"
echo "  ..  com o OpenWA travado, chamada_tocar levou ${T}s"
check "a chamada volta em menos de 7 s (eram 10)" "sim" "$(php -r 'echo $argv[1] < 7 ? "sim" : "nao";' "$T")"
check "a chamada segue" "true" "$(jcampo ok < "$WADIR/resp.json")"
check "sem toque" "false" "$(jcampo toque_whatsapp < "$WADIR/resp.json")"
printf 0 > "$WADIR/atraso"
derrubar_wa
R="$(tocar TOKEN_MASTER gestor)"
check "OpenWA desligado: a chamada segue" "true" "$(echo "$R" | jcampo ok)"
check "sem toque" "false" "$(echo "$R" | jcampo toque_whatsapp)"
ERRO="$(testar_envio TOKEN_MASTER '5551987654321' 'desligado' | jcampo erro)"
check "e o teste do admin explica a falha" "sim" \
  "$([[ "$ERRO" == 'Falha de conexão com o OpenWA (porta 2785):'* ]] && echo sim || echo nao)"

echo ""
echo "=== 5. A mesma regra de DDI no link wa.me do assistente ==="
# O link é montado no meio da conversa com a IA, que esta suíte não chama.
# A regra é uma função só, usada pelas duas pontas; ela é recortada do
# arquivo real e exercitada direto.
AREA="$(mktemp -d)"
php "$RAIZ/tests/extrair_funcoes.php" "$AREA/f.php" polaris_telefone_internacional > /dev/null
tel() { php -r 'define("OPENWA_DDI_PADRAO","55"); require $argv[1]; echo polaris_telefone_internacional($argv[2]);' "$AREA/f.php" "$1"; }
check "(51) 98765-4321 -> DDI 55"           "5551987654321" "$(tel '(51) 98765-4321')"
check "+1 415 555-1234 fica nos EUA"        "14155551234"   "$(tel '+1 415 555-1234')"
check "0055 (discagem internacional)"       "5551987654321" "$(tel '0055 51 98765-4321')"
check "0 do interurbano sai"                "5551987654321" "$(tel '051 98765-4321')"
check "quem já tem 55 não ganha outro"      "5551987654321" "$(tel '5551987654321')"
check "fixo com DDD também ganha DDI"       "551134567890"  "$(tel '(11) 3456-7890')"
rm -rf "$AREA"
check "o link wa.me usa a mesma função"     "1" "$(grep -c 'telefoneLimpo = polaris_telefone_internacional(' "$RAIZ/polaris.php")"
check "e o recorte antigo saiu"             "0" \
  "$(grep -c "telefoneLimpo = preg_replace('/\\\\D/', '', \$contatoAchado" "$RAIZ/polaris.php")"

resumo "Ciclo real da ponte OpenWA"
