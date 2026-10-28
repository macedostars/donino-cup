#!/usr/bin/env bash
# O monólito consegue fazer login no VMS (Stars Polaris)?
#
# polaris_stars_polaris_token() mandava {email, senha}. O VMS lê
# {email, password} (AuthController::login) e responde 422 "email and
# password are required" quando falta um dos dois. O login nunca passava, o
# token nunca vinha, e "Sincronizar monitoramento" devolvia ok com um aviso
# "Não foi possível autenticar" em cada item — sem ninguém notar, porque o
# resto da resposta parecia normal.
#
# O VMS aqui é um servidor PHP de verdade que segue o contrato do
# AuthController (campos email/password, token Bearer nas demais rotas). O
# polaris.php que roda é o real.
#
# Uso: bash tests/vms_login_test.sh

source "$(dirname "${BASH_SOURCE[0]}")/lib.sh"
RAIZ="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
PORTA=8883
PORTA_VMS=8884

porta_ocupada "$PORTA" && exit 1
porta_ocupada "$PORTA_VMS" && exit 1
FIX="$(mktemp -d)"
mkdir -p "$FIX/polaris-secrets" "$FIX/public_html/api" "$FIX/vms"
cp "$RAIZ"/*.php "$FIX/public_html/api/" 2>/dev/null

# --- VMS de teste: o mesmo contrato do AuthController do Stars-Polaris ---
cat > "$FIX/vms/router.php" <<'PHPVMS'
<?php
$metodo = $_SERVER['REQUEST_METHOD'];
$caminho = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
$corpo = json_decode(file_get_contents('php://input'), true) ?: [];
header('Content-Type: application/json');
function responder($codigo, $dados) { http_response_code($codigo); echo json_encode($dados); exit; }

if ($metodo === 'POST' && $caminho === '/auth/login') {
    $email = (string) ($corpo['email'] ?? '');
    $password = (string) ($corpo['password'] ?? '');
    if ($email === '' || $password === '') responder(422, ['error' => 'email and password are required']);
    if ($email !== 'servico@teste.local' || $password !== 'segredo-de-servico-teste') responder(401, ['error' => 'Invalid credentials']);
    responder(200, ['token' => 'token-do-vms-de-teste', 'user' => ['id' => 1, 'email' => $email, 'roles' => ['auditor']]]);
}

$auth = $_SERVER['HTTP_AUTHORIZATION'] ?? '';
if ($auth !== 'Bearer token-do-vms-de-teste') responder(401, ['error' => 'Authentication required']);

if ($metodo === 'GET' && $caminho === '/cameras') {
    responder(200, [['id' => 1, 'name' => 'Entrada', 'active' => true], ['id' => 2, 'name' => 'Fundos', 'active' => true]]);
}
if ($metodo === 'GET' && $caminho === '/recordings') {
    responder(200, [['id' => 10, 'started_at' => date('c', time() - 600)]]);
}
responder(404, ['error' => 'Not found']);
PHPVMS

cat > "$FIX/polaris-secrets/config.php" <<PHPC
<?php
define('ANTHROPIC_API_KEY', 'chave-de-teste-nunca-usada');
define('ALLOWED_ORIGIN', 'http://127.0.0.1');
define('CLAUDE_MODEL_HAIKU', 'claude-haiku-4-5-20251001');
define('CLAUDE_MODEL_SONNET', 'claude-sonnet-5');
define('POLARIS_ENCRYPTION_KEY', '01234567890123456789012345678901');
define('LIMITE_DIARIO_NAO_ADMIN', 1.0);
define('DB_HOST', '127.0.0.1');
define('DB_NAME', 'nunca_conectado_nos_testes');
define('DB_USER', 'nunca_conectado_nos_testes');
define('DB_PASS', 'nunca_conectado_nos_testes');
define('STARS_POLARIS_API_URL', 'http://127.0.0.1:${PORTA_VMS}');
define('STARS_POLARIS_SERVICE_EMAIL', 'servico@teste.local');
define('STARS_POLARIS_SERVICE_SENHA', 'segredo-de-servico-teste');
define('POLARIS_USERS', [
    'TOKEN_MASTER' => ['slug' => 'chefe',  'nome' => 'Chefe',  'admin' => true, 'master_admin' => true],
    'TOKEN_ADMIN'  => ['slug' => 'gestor', 'nome' => 'Gestor', 'admin' => true],
    'TOKEN_COMUM'  => ['slug' => 'comum',  'nome' => 'Comum',  'admin' => false],
]);
PHPC

php -S "127.0.0.1:${PORTA_VMS}" "$FIX/vms/router.php" > "$FIX/vms.log" 2>&1 &
PID_VMS=$!
php -S "127.0.0.1:${PORTA}" -t "$FIX/public_html" > "$FIX/polaris.log" 2>&1 &
PID=$!
BASE="http://127.0.0.1:${PORTA}"
for _ in $(seq 1 40); do
  curl -s -o /dev/null --max-time 1 "$BASE/api/polaris.php" && curl -s -o /dev/null --max-time 1 "http://127.0.0.1:${PORTA_VMS}/x" && break
  sleep 0.25
done
trap 'kill "$PID" "$PID_VMS" 2>/dev/null; rm -rf "$FIX"' EXIT
SEGREDOS="$FIX/polaris-secrets"

sincronizar() { polaris_post "$1" '{"acao":"monitoramento_sincronizar"}'; }
lista() { php -r '$d=json_decode(stream_get_contents(STDIN),true); echo implode(",", $d[$argv[1]] ?? []);' "$1"; }

echo "=== O VMS de teste recusa o campo antigo (prova que o contrato é o do AuthController) ==="
check "email + senha: 422" "422" "$(curl -s -o /dev/null -w '%{http_code}' -X POST "http://127.0.0.1:${PORTA_VMS}/auth/login" -H 'Content-Type: application/json' -d '{"email":"servico@teste.local","senha":"segredo-de-servico-teste"}')"
check "email + password: 200" "200" "$(curl -s -o /dev/null -w '%{http_code}' -X POST "http://127.0.0.1:${PORTA_VMS}/auth/login" -H 'Content-Type: application/json' -d '{"email":"servico@teste.local","password":"segredo-de-servico-teste"}')"

echo ""
echo "=== Sincronizar monitoramento autentica no VMS e marca os itens ==="
RESP="$(sincronizar TOKEN_ADMIN)"
check "a ação responde ok"                 "true"        "$(echo "$RESP" | campo ok)"
check "nenhum aviso de falha de login"     ""            "$(echo "$RESP" | lista avisos)"
check "marcou câmeras, gravação e acesso"  "9.1,6.2,9.2,6.4" "$(echo "$RESP" | lista itens_marcados)"
check "o token do VMS ficou guardado"      "token-do-vms-de-teste" "$(php -r '$d=json_decode(file_get_contents($argv[1]),true); echo $d["token"] ?? "";' "$SEGREDOS/stars-polaris-token.json" 2>/dev/null)"

echo ""
echo "=== O que foi marcado reflete o que o VMS respondeu ==="
STATUS="$SEGREDOS/monitoramento-status.json"
check "existe o arquivo de status do monitoramento" "sim" "$([ -f "$STATUS" ] && echo sim || echo nao)"
check "9.1 marcada como concluída (2 de 2 câmeras ativas)" "true" "$(php -r '$d=json_decode(file_get_contents($argv[1]),true); echo !empty($d["9_aceite.9.1"]["concluido"]) ? "true" : "false";' "$STATUS" 2>/dev/null)"

echo ""
echo "=== Quem não é admin continua sem acesso ==="
check "usuário comum não sincroniza" "nao" "$(sincronizar TOKEN_COMUM | php -r '$d=json_decode(stream_get_contents(STDIN),true); echo isset($d["itens_marcados"]) ? "sim" : "nao";')"

resumo "Login do monólito no VMS"
