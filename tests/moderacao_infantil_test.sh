#!/usr/bin/env bash
# Moderação das contas infantis: o que acontece quando ela NÃO responde.
#
# Toda mensagem de criança passa pela moderação da OpenAI antes de chegar
# na IA (sexo, ódio, violência, autolesão, assédio). Rodando a conta
# infantil de verdade com a moderação fora, o mesmo bloco mostrou dois
# defeitos opostos (18/10/2026):
#
#   1. Sem OPENAI_API_KEY no config.php: erro fatal ("Undefined constant"),
#      HTTP 500 — criança nenhuma conversava.
#   2. Com a chave de exemplo, recusada, sem crédito ou a OpenAI fora do
#      ar: o código lia "categories" de uma resposta que não veio, tratava
#      vazio como "nada encontrado", e a mensagem da criança seguia SEM
#      filtro pra IA principal.
#
# Pra conta infantil o certo é falhar FECHADO: sem moderação, a conversa
# pausa com uma frase gentil. Os dois casos abaixo não fazem chamada
# externa nenhuma — o bloqueio acontece antes de qualquer rede.
#
# Uso: bash tests/moderacao_infantil_test.sh

source "$(dirname "${BASH_SOURCE[0]}")/lib.sh"
RAIZ="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
PORTA=8891
PAUSA='Agora eu não consigo conversar. Tenta de novo daqui a pouco, ou chama um adulto responsável.'
MSG='{"messages":[{"role":"user","content":"oi, me ajuda no dever de casa?"}]}'

# Fixture própria: a de lib.sh não tem conta infantil, e cada caso precisa
# de um config diferente — um servidor novo por caso, sem depender de o
# OPcache enxergar a edição.
subir_com() {   # subir_com <linha extra do config, ou vazio>
  porta_ocupada "$PORTA" && return 1
  FIX="$(mktemp -d)"
  mkdir -p "$FIX/polaris-secrets" "$FIX/public_html/api"
  cp "$RAIZ"/*.php "$FIX/public_html/api/" 2>/dev/null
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
define('POLARIS_USERS', [
    'TOKEN_PAI'   => ['slug' => 'pai',   'nome' => 'Pai',   'admin' => false],
    'TOKEN_FILHO' => ['slug' => 'filho', 'nome' => 'Filho', 'admin' => false, 'crianca' => true, 'responsavel' => 'pai', 'idade' => 9],
]);
$1
PHPC
  php -S "127.0.0.1:${PORTA}" -t "$FIX/public_html" > "$FIX/log" 2>&1 &
  PID=$!
  BASE="http://127.0.0.1:${PORTA}"
  for _ in $(seq 1 40); do curl -s -o /dev/null --max-time 1 "$BASE/api/polaris.php" && return 0; sleep 0.25; done
  return 1
}
derrubar() { kill "$PID" 2>/dev/null; wait "$PID" 2>/dev/null; rm -rf "$FIX"; }
trap 'derrubar; rm -f "${EXTR:-}"' EXIT

echo "=== 1. Config sem OPENAI_API_KEY ==="
subir_com "" || exit 1
check "a criança recebe resposta, não erro 500" "200" "$(polaris_status TOKEN_FILHO "$MSG")"
check "a resposta é a pausa gentil" "$PAUSA" "$(polaris_post TOKEN_FILHO "$MSG" | campo reply)"
check "nenhum erro fatal no servidor" "0" "$(grep -c 'Undefined constant' "$FIX/log")"
derrubar

echo ""
echo "=== 2. A chave de exemplo do config de referência ==="
subir_com "define('OPENAI_API_KEY', 'COLE_SUA_CHAVE_OPENAI_AQUI');" || exit 1
check "sem moderação de verdade, a conversa da criança pausa" "$PAUSA" "$(polaris_post TOKEN_FILHO "$MSG" | campo reply)"
# A prova de que nada passou do portão: o registro de menções fica logo
# DEPOIS da moderação. Uma mensagem que cite o nome do dono e chegue nele
# é uma mensagem que passou sem filtro.
polaris_post TOKEN_FILHO '{"messages":[{"role":"user","content":"Sérgio, me conta uma coisa"}]}' > /dev/null
check "e nada chegou ao bloco seguinte" "nao" "$([ -f "$FIX/polaris-secrets/mencoes.json" ] && echo sim || echo nao)"
derrubar

echo ""
echo "=== 3. O código: falha fechada, e o aviso pro dono pela porta de sempre ==="
P="$RAIZ/polaris.php"
check "o vazio não vale mais como 'nada encontrado'" "0" \
  "$(grep -c "\$categoriasCrianca = json_decode(\$respostaModCrianca, true)\['results'\]\[0\]\['categories'\] ?? \[\];" "$P")"
check "a constante é conferida antes de usar" "1" \
  "$(grep -c "\$chaveModeracaoOk = defined('OPENAI_API_KEY')" "$P")"
check "a falha é classificada como as das outras IAs" "1" \
  "$(grep -c 'classeModCrianca = polaris_classificar_falha_ia(' "$P")"
check "e o dono é avisado quando a causa é dele" "1" \
  "$(grep -c "polaris_avisar_master_insumo('OpenAI (moderação infantil)'" "$P")"

echo ""
echo "=== 4. A menção ao nome do dono reconhece o acento ==="
# Sem o "u" na expressão, o [eé] comparava bytes e "Sérgio" — a grafia de
# quase todo mundo — nunca era registrado. A expressão é lida do arquivo
# real, não copiada pra cá.
EXTR="$(mktemp)"
cat > "$EXTR" <<'PHPX'
<?php
$f = file_get_contents($argv[1]);
if (!preg_match('~preg_match\(\'(/\\\\bs\[eé\]rgio[^\']*)\', \$lastUserText\)~u', $f, $m)) { echo 'sem-expressao'; exit; }
echo preg_match($m[1], $argv[2]);
PHPX
mencao() { php "$EXTR" "$P" "$1"; }
check "Sérgio"                           "1" "$(mencao 'oi Sérgio, tudo bem?')"
check "SÉRGIO"                           "1" "$(mencao 'SÉRGIO')"
check "Sergio, sem acento, continua"     "1" "$(mencao 'Sergio')"
check "Luiz Henrique continua de fora"   "0" "$(mencao 'Luiz Henrique')"
check "Sergiomar não é o Sérgio"         "0" "$(mencao 'Sergiomar')"

resumo "Moderação das contas infantis"
