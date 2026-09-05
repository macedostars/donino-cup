#!/usr/bin/env bash
# Prova as barreiras de entrada e os três níveis de permissão do
# polaris.php: sem token não entra, token inválido não entra, HTTPS é
# exigido, método errado é recusado, e o registro $ACOES_NIVEL_MINIMO
# barra de verdade no servidor — não só escondendo o botão na tela.
#
# Uso: bash tests/auth_permissoes_test.sh

source "$(dirname "${BASH_SOURCE[0]}")/lib.sh"
trap derrubar_polaris EXIT
subir_polaris 8781 || exit 1

echo "=== Barreiras de entrada ==="

check "sem token -> 401 (credencial ausente)" "401" \
  "$(curl -s -o /dev/null -w '%{http_code}' -X POST "$BASE/api/polaris.php" \
      -H 'X-Forwarded-Proto: https' -H 'Content-Type: application/json' -d '{}')"

check "token inválido -> 401" "401" "$(polaris_status 'TOKEN_QUE_NAO_EXISTE' '{}')"

check "sem HTTPS -> 403 mesmo com token válido" "403" \
  "$(curl -s -o /dev/null -w '%{http_code}' -X POST "$BASE/api/polaris.php" \
      -H 'X-Polaris-Token: TOKEN_MASTER' -H 'Content-Type: application/json' -d '{}')"

check "corpo sem HTTPS traz o motivo certo" "HTTPS obrigatório." \
  "$(curl -s -X POST "$BASE/api/polaris.php" -H 'X-Polaris-Token: TOKEN_MASTER' \
      -H 'Content-Type: application/json' -d '{}' | campo error)"

check "GET -> 405" "405" \
  "$(curl -s -o /dev/null -w '%{http_code}' "$BASE/api/polaris.php" -H 'X-Forwarded-Proto: https')"

check "OPTIONS -> 204 (pré-voo do navegador)" "204" \
  "$(curl -s -o /dev/null -w '%{http_code}' -X OPTIONS "$BASE/api/polaris.php" -H 'X-Forwarded-Proto: https')"

echo ""
echo "=== Nível 'admin': o registro barra no servidor ==="

for acao in ver_auditoria ver_localizacoes ver_leads enviar_mensagem_todos \
            executar_conector_risco rewards_listar_todas_indicacoes mp_criar_link_pagamento; do
  check "comum não executa '${acao}'" "Só o admin pode fazer isso." \
    "$(polaris_post 'TOKEN_COMUM' "{\"acao\":\"${acao}\"}" | campo erro)"
done

echo ""
echo "=== Nível 'master': mais restrito que admin ==="

for acao in saldos_apis historico_gastos diagnostico_configuracao \
            diagnostico_conexao listar_perfis_secretos apagar_perfil_secreto; do
  check "admin comum não executa '${acao}'" "Restrito ao Master Admin." \
    "$(polaris_post 'TOKEN_ADMIN' "{\"acao\":\"${acao}\"}" | campo erro)"
  check "comum também não executa '${acao}'" "Restrito ao Master Admin." \
    "$(polaris_post 'TOKEN_COMUM' "{\"acao\":\"${acao}\"}" | campo erro)"
done

echo ""
echo "=== O master passa por onde os outros são barrados ==="
# Não checa o conteúdo da resposta (varia por ação), só que NÃO é a
# recusa por permissão — é isso que separa "barrado" de "executou".
RESP_MASTER="$(polaris_post 'TOKEN_MASTER' '{"acao":"diagnostico_configuracao"}' | campo erro)"
check "master não recebe 'Restrito ao Master Admin.'" "1" \
  "$([ "$RESP_MASTER" != "Restrito ao Master Admin." ] && echo 1 || echo 0)"

RESP_ADMIN="$(polaris_post 'TOKEN_ADMIN' '{"acao":"ver_auditoria"}' | campo erro)"
check "admin não recebe 'Só o admin pode fazer isso.'" "1" \
  "$([ "$RESP_ADMIN" != "Só o admin pode fazer isso." ] && echo 1 || echo 0)"

resumo "Auth e permissões do polaris.php"
