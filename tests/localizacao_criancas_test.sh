#!/usr/bin/env bash
# A posição de uma conta infantil só chega ao responsável e ao master (R2).
#
# 'ver_localizacoes' devolvia a última posição de TODO MUNDO a qualquer
# admin, criança inclusa, sem deixar rastro. Agora: o master vê as crianças
# (e fica registrado), o admin comum vê só os adultos, e um admin que seja
# responsável de uma criança vê a própria, nunca a de outro responsável.
#
# Uso: bash tests/localizacao_criancas_test.sh

source "$(dirname "${BASH_SOURCE[0]}")/lib.sh"
RAIZ="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
PORTA=8862

porta_ocupada "$PORTA" && exit 1
FIX="$(mktemp -d)"
mkdir -p "$FIX/polaris-secrets" "$FIX/public_html/api"
cp "$RAIZ"/*.php "$FIX/public_html/api/" 2>/dev/null
cat > "$FIX/polaris-secrets/config.php" <<'PHPC'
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
define('POLARIS_USERS', [
    'TOKEN_MASTER'   => ['slug' => 'chefe',    'nome' => 'Chefe',    'admin' => true, 'master_admin' => true],
    'TOKEN_ADMIN'    => ['slug' => 'gestor',   'nome' => 'Gestor',   'admin' => true],
    'TOKEN_ADMINPAI' => ['slug' => 'adminpai', 'nome' => 'Admin Pai', 'admin' => true],
    'TOKEN_COMUM'    => ['slug' => 'comum',    'nome' => 'Comum',    'admin' => false],
    'TOKEN_FILHO'    => ['slug' => 'filho',    'nome' => 'Filho',    'admin' => false, 'crianca' => true, 'responsavel' => 'adminpai'],
    'TOKEN_ALHEIO'   => ['slug' => 'alheio',   'nome' => 'Alheio',   'admin' => false, 'crianca' => true, 'responsavel' => 'outra-pessoa'],
]);
PHPC
cat > "$FIX/polaris-secrets/localizacoes.json" <<'JSON'
{
 "comum":  {"lat": -23.55, "lng": -46.63, "ts": 1757000000},
 "filho":  {"lat": -23.56, "lng": -46.64, "ts": 1757000001},
 "alheio": {"lat": -23.57, "lng": -46.65, "ts": 1757000002}
}
JSON
php -S "127.0.0.1:${PORTA}" -t "$FIX/public_html" > "$FIX/log" 2>&1 &
PID=$!
BASE="http://127.0.0.1:${PORTA}"
for _ in $(seq 1 40); do curl -s -o /dev/null --max-time 1 "$BASE/api/polaris.php" && break; sleep 0.25; done
trap 'kill "$PID" 2>/dev/null; rm -rf "$FIX"' EXIT

slugs() {
  polaris_post "$1" '{"acao":"ver_localizacoes"}' | php -r '
    $d=json_decode(stream_get_contents(STDIN),true);
    $s=array_map(fn($l)=>$l["slug"], $d["localizacoes"] ?? []); sort($s); echo implode(",", $s);'
}

echo "=== O master vê todo mundo, crianças inclusas ==="
check "master vê comum, filho e alheio" "alheio,comum,filho" "$(slugs TOKEN_MASTER)"

echo ""
echo "=== O admin comum vê os adultos e nenhuma criança ==="
check "admin vê só o comum" "comum" "$(slugs TOKEN_ADMIN)"

echo ""
echo "=== Admin que é responsável vê só o próprio filho ==="
check "admin-pai vê o comum e o filho dele, não o alheio" "comum,filho" "$(slugs TOKEN_ADMINPAI)"

echo ""
echo "=== Quem não é admin continua sem ver nada ==="
check "comum recebe lista vazia ou é barrado" "" "$(slugs TOKEN_COMUM)"
check "a criança não vê a de ninguém" "" "$(slugs TOKEN_FILHO)"

echo ""
echo "=== Ver a posição de criança deixa rastro na auditoria ==="
AUDIT="$(polaris_post TOKEN_MASTER '{"acao":"ver_auditoria"}')"
check "tem 'ver_localizacao_crianca' na auditoria" "1" "$(echo "$AUDIT" | php -r '
  $d=json_decode(stream_get_contents(STDIN),true);
  foreach ($d["log"] ?? [] as $e) { if (($e["acao"] ?? "") === "ver_localizacao_crianca") { echo 1; exit; } }
  echo 0;')"

resumo "Posição de criança só para responsável e master"
