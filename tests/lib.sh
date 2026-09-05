#!/usr/bin/env bash
# Base compartilhada dos testes do polaris.php.
#
# Sobe um servidor PHP real servindo o polaris.php REAL (cópia byte a byte
# do arquivo do repositório, nunca uma versão adaptada pra teste) contra
# uma pasta de segredos descartável. Mesma ideia dos tests/*.sh do
# Stars-Polaris: nada do que está sob teste é simulado; o único substituto
# é o config.php, que em produção vive fora do repositório e por definição
# não pode ser versionado.
#
# Não precisa de MySQL: polaris_db() só conecta quando alguma ação usa
# banco, e nenhuma das ações cobertas aqui usa. Isso é de propósito — os
# caminhos de dinheiro e de permissão vivem em arquivo JSON, e são
# exatamente os que precisavam de rede de segurança.

set -uo pipefail

FAILED=0
CHECKS=0

check() {
  local label="$1" esperado="$2" obtido="$3"
  CHECKS=$((CHECKS + 1))
  if [ "$esperado" != "$obtido" ]; then
    FAILED=$((FAILED + 1))
    echo "FALHA: ${label} (esperado='${esperado}' obtido='${obtido}')"
  else
    echo "  ok  - ${label}"
  fi
}

# --- Fixture -----------------------------------------------------------
# Estrutura obrigatória: o polaris.php procura o config.php dois níveis
# acima da própria pasta, então o docroot precisa ter essa profundidade.
#
#   <tmp>/polaris-secrets/config.php
#   <tmp>/public_html/api/polaris.php
#
subir_polaris() {
  local porta="$1"
  ROOT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
  FIXTURE="$(mktemp -d)"
  mkdir -p "$FIXTURE/polaris-secrets" "$FIXTURE/public_html/api"
  cp "$ROOT_DIR"/*.php "$FIXTURE/public_html/api/" 2>/dev/null

  cat > "$FIXTURE/polaris-secrets/config.php" <<'PHPCONF'
<?php
// Config de teste. Nenhuma chave real: as ações cobertas pelos testes não
// chamam provedor externo nenhum, então valores de fachada bastam e o
// teste nunca gasta crédito de API.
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
    'TOKEN_MASTER' => ['slug' => 'chefe',  'nome' => 'Chefe',  'admin' => true, 'master_admin' => true],
    'TOKEN_ADMIN'  => ['slug' => 'gestor', 'nome' => 'Gestor', 'admin' => true],
    'TOKEN_COMUM'  => ['slug' => 'comum',  'nome' => 'Comum',  'admin' => false],
]);
PHPCONF

  php -S "127.0.0.1:${porta}" -t "$FIXTURE/public_html" > "$FIXTURE/servidor.log" 2>&1 &
  SERVIDOR_PID=$!
  BASE="http://127.0.0.1:${porta}"
  SEGREDOS="$FIXTURE/polaris-secrets"

  for _ in $(seq 1 40); do
    if curl -s -o /dev/null --max-time 1 "$BASE/api/polaris.php" 2>/dev/null; then return 0; fi
    sleep 0.25
  done
  echo "FALHA: servidor PHP não subiu na porta ${porta}" >&2
  return 1
}

derrubar_polaris() {
  [ -n "${SERVIDOR_PID:-}" ] && kill "$SERVIDOR_PID" 2>/dev/null
  [ -n "${FIXTURE:-}" ] && rm -rf "$FIXTURE"
}

# X-Forwarded-Proto: https é como o polaris.php enxerga a requisição em
# produção, que roda atrás de proxy — sem isso ele recusa com 403, e é
# certo que recuse. O teste simula o proxy em vez de afrouxar o código.
polaris_post() {
  local token="$1" corpo="$2"
  curl -s -X POST "$BASE/api/polaris.php" \
    -H 'X-Forwarded-Proto: https' \
    -H "X-Polaris-Token: ${token}" \
    -H 'Content-Type: application/json' \
    -d "$corpo"
}

polaris_status() {
  local token="$1" corpo="$2"
  curl -s -o /dev/null -w '%{http_code}' -X POST "$BASE/api/polaris.php" \
    -H 'X-Forwarded-Proto: https' \
    -H "X-Polaris-Token: ${token}" \
    -H 'Content-Type: application/json' \
    -d "$corpo"
}

# Lê um campo de topo do JSON sem depender de jq estar instalado.
campo() {
  local chave="$1"
  php -r '$d=json_decode(stream_get_contents(STDIN),true); $k=$argv[1];
          $v = is_array($d) && array_key_exists($k,$d) ? $d[$k] : "";
          echo is_bool($v) ? ($v?"true":"false") : (is_scalar($v)?$v:json_encode($v));' "$chave"
}

resumo() {
  local titulo="$1"
  echo ""
  if [ "$FAILED" -eq 0 ]; then
    echo "PASS - ${titulo} (Total: ${CHECKS} checks, 0 failed.)"
  else
    echo "FALHOU - ${titulo} (Total: ${CHECKS} checks, ${FAILED} failed.)"
  fi
  return $((FAILED > 0))
}
