#!/usr/bin/env bash
# Piloto do dia COM banco: tarefas em andamento e denúncias a moderar.
#
# O teste do vigia/piloto roda sem banco (e prova que a seção "pendências" diz
# "indisponível" em vez de fingir zero). Este cobre o outro lado: com o MySQL de
# teste no ar, as consultas reais de task_tracking e denuncias entram no resumo.
# Pula (sem falhar) se o MySQL de teste não estiver de pé: o mesmo da suíte da
# rede social e da moderação (SOCIAL_DB_*).
#
# Uso: bash tests/agentes_piloto_db_test.sh

source "$(dirname "${BASH_SOURCE[0]}")/lib.sh"
RAIZ="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
DB_HOST="${SOCIAL_DB_HOST:-127.0.0.1}"; DB_PORT="${SOCIAL_DB_PORT:-3307}"
DB_NAME="${SOCIAL_DB_NAME:-polaris_teste}"; DB_USER="${SOCIAL_DB_USER:-polaris_teste}"; DB_PASS="${SOCIAL_DB_PASS:-senha-de-teste}"
mysql_teste() { mysql -h "$DB_HOST" -P "$DB_PORT" -u "$DB_USER" -p"$DB_PASS" "$DB_NAME" "$@"; }
if ! mysql_teste -e "SELECT 1;" > /dev/null 2>&1; then
  echo "PULADO — sem o MySQL de teste em ${DB_HOST}:${DB_PORT}/${DB_NAME}."
  resumo "Piloto do dia com banco"
  exit 0
fi
mysql_teste -e "DELETE FROM task_tracking; DELETE FROM denuncias; DELETE FROM publicacoes;" 2>/dev/null

PORTA=8896
porta_ocupada "$PORTA" && exit 1
FIX="$(mktemp -d)"; mkdir -p "$FIX/polaris-secrets" "$FIX/public_html/api"
cp "$RAIZ"/*.php "$FIX/public_html/api/" 2>/dev/null
cat > "$FIX/polaris-secrets/config.php" <<PHPC
<?php
define('ANTHROPIC_API_KEY', 'chave-de-teste-nunca-usada');
define('ALLOWED_ORIGIN', 'http://127.0.0.1');
define('CLAUDE_MODEL_HAIKU', 'claude-haiku-4-5-20251001');
define('CLAUDE_MODEL_SONNET', 'claude-sonnet-5');
define('POLARIS_ENCRYPTION_KEY', '01234567890123456789012345678901');
define('LIMITE_DIARIO_NAO_ADMIN', 1.0);
define('DB_HOST', '${DB_HOST}'); define('DB_PORT', '${DB_PORT}'); define('DB_NAME', '${DB_NAME}');
define('DB_USER', '${DB_USER}'); define('DB_PASS', '${DB_PASS}');
define('POLARIS_USERS', [
    'TOKEN_ANA'    => ['slug' => 'ana',   'nome' => 'Ana',   'admin' => false],
    'TOKEN_CARLA'  => ['slug' => 'carla', 'nome' => 'Carla', 'admin' => false],
    'TOKEN_MASTER' => ['slug' => 'chefe', 'nome' => 'Chefe', 'admin' => true, 'master_admin' => true],
]);
PHPC
php -S "127.0.0.1:${PORTA}" -d opcache.enable=0 -t "$FIX/public_html" > "$FIX/servidor.log" 2>&1 &
SERVIDOR_PID=$!
BASE="http://127.0.0.1:${PORTA}"; SEGREDOS="$FIX/polaris-secrets"
trap '[ -n "${SERVIDOR_PID:-}" ] && kill "$SERVIDOR_PID" 2>/dev/null; rm -rf "$FIX"' EXIT
for _ in $(seq 1 40); do curl -s -o /dev/null --max-time 1 "$BASE/api/polaris.php" 2>/dev/null && break; sleep 0.25; done
pg() { rm -f "$SEGREDOS/rate-limit.json"; polaris_post "$1" "$2"; }
jp() { php -r '$d=json_decode(stream_get_contents(STDIN),true); $v=$d; foreach (explode(".",$argv[1]) as $p) $v=(is_array($v) && array_key_exists($p,$v)) ? $v[$p] : null; echo is_bool($v)?($v?"true":"false"):(is_array($v)?json_encode($v,JSON_UNESCAPED_UNICODE):(string)$v);' "$1"; }
sql() { mysql_teste -N -e "$1" 2>/dev/null; }

echo "=== Sem nada no banco ==="
pg TOKEN_MASTER '{"acao":"agentes_executar","id":"piloto-do-dia"}' > /dev/null
P="$(pg TOKEN_MASTER '{"acao":"piloto_ver"}')"
check "banco no ar: pendências 'ok' com zeros de verdade" "ok|0|0" "$(echo "$P" | jp ultimo.secoes.pendencias.estado)|$(echo "$P" | jp ultimo.secoes.pendencias.tarefas_em_andamento)|$(echo "$P" | jp ultimo.secoes.pendencias.denuncias_pendentes)"

echo ""
echo "=== Com tarefas e denúncias ==="
sql "INSERT INTO task_tracking (usuario_slug, tarefa, status) VALUES ('ana','Instalar câmeras do pátio','iniciada'), ('carla','Revisar orçamento','iniciada'), ('ana','Tarefa já feita','concluida'), ('carla','Tarefa pausada','pausada')"
P1="$(pg TOKEN_ANA '{"acao":"post_criar","texto":"post para denunciar"}' | jp publicacao_id)"
pg TOKEN_CARLA "{\"acao\":\"denunciar_conteudo\",\"tipo_alvo\":\"publicacao\",\"alvo_id\":\"$P1\",\"motivo\":\"spam\"}" > /dev/null
pg TOKEN_ANA "{\"acao\":\"denunciar_conteudo\",\"tipo_alvo\":\"pessoa\",\"alvo_id\":\"carla\",\"motivo\":\"perfil falso\"}" > /dev/null
D="$(sql "SELECT id FROM denuncias WHERE tipo_alvo='pessoa'")"
R="$(pg TOKEN_MASTER '{"acao":"agentes_executar","id":"piloto-do-dia"}')"
check "o piloto roda"                          "ok" "$(echo "$R" | jp resultado)"
P="$(pg TOKEN_MASTER '{"acao":"piloto_ver"}')"
check "2 tarefas em andamento (só 'iniciada'; concluída e pausada não contam)" "2" "$(echo "$P" | jp ultimo.secoes.pendencias.tarefas_em_andamento)"
check "2 denúncias a moderar"                  "2" "$(echo "$P" | jp ultimo.secoes.pendencias.denuncias_pendentes)"
check "o texto diz isso"                       "Pendências: 2 tarefa(s) em andamento, 2 denúncia(s) a moderar." "$(echo "$P" | jp ultimo.texto | grep '^Pendências')"
pg TOKEN_MASTER "{\"acao\":\"moderacao_decidir\",\"id\":$D,\"decisao\":\"manter\",\"motivo\":\"perfil verificado\"}" > /dev/null
pg TOKEN_MASTER '{"acao":"agentes_executar","id":"piloto-do-dia"}' > /dev/null
check "denúncia analisada deixa de contar"     "1" "$(pg TOKEN_MASTER '{"acao":"piloto_ver"}' | jp ultimo.secoes.pendencias.denuncias_pendentes)"

resumo "Piloto do dia com banco"
