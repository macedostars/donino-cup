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
echo "=== Os números internos do Financeiro (R8) ==="
# ver_dashboard_dados entregava os custos e o roadmap internos do projeto
# a qualquer conta logada; só a escrita era de admin. Visto na bancada em
# 20/10/2026 com uma conta comum de teste.
check "comum não lê os números do Financeiro" "Só o admin pode fazer isso." \
  "$(polaris_post 'TOKEN_COMUM' '{"acao":"ver_dashboard_dados"}' | campo erro)"
check "admin lê os números do Financeiro" "1" \
  "$(polaris_post 'TOKEN_ADMIN' '{"acao":"ver_dashboard_dados"}' \
      | php -r '$d=json_decode(stream_get_contents(STDIN),true); echo (isset($d["custos"]) && isset($d["roadmap"])) ? 1 : 0;')"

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

echo
echo "=== Chave pública da MercadoPago: quem pega e o que ela NÃO entrega ==="
# A chave pública é o único segredo-que-não-é-segredo do sistema: ela
# PRECISA chegar ao navegador pro formulário de cartão cifrar os dados
# lá. O que não pode chegar nunca é o ACCESS_TOKEN, que é quem cobra.
# Os dois são parecidos e ficam lado a lado no config — trocar um pelo
# outro é o erro caro deste módulo, e o único irreversível.
check "pessoa comum não recebe a chave" "" "$(polaris_post TOKEN_COMUM '{"acao":"mp_chave_publica"}' | campo ok | grep -x true || true)"
check "e a recusa é explícita" "1" "$(polaris_post TOKEN_COMUM '{"acao":"mp_chave_publica"}' | campo erro | grep -c 'admin')"

# No config de teste não existe MERCADOPAGO_PUBLIC_KEY, então o admin
# recebe ok:false com a instrução — não um 500, nem uma chave vazia que
# faria o SDK falhar lá na frente com erro incompreensível.
R=$(polaris_post TOKEN_ADMIN '{"acao":"mp_chave_publica"}')
check "admin sem chave configurada recebe ok:false" "false" "$(echo "$R" | campo ok)"
check "com a instrução de onde pegar" "1" "$(echo "$R" | campo erro | grep -c 'MERCADOPAGO_PUBLIC_KEY')"
# json null vira a string "null" ao atravessar o helper — o que importa
# é não vir uma chave vazia, que faria o SDK falhar lá na frente com um
# erro incompreensível em vez de dizer o que falta agora.
check "e chave_publica vem nula, não vazia-mentirosa" "null" "$(echo "$R" | campo chave_publica)"
check "com HTTP 200, não 500" "200" "$(polaris_status TOKEN_ADMIN '{"acao":"mp_chave_publica"}')"

echo
echo "--- o ACCESS_TOKEN não sai daqui, e isso é medido plantando um ---"
# A primeira versão deste teste procurava o NOME da constante nas
# respostas e acusou o Diagnóstico injustamente: ele devolve só nomes e
# um status, nunca valores. Procurar nome é procurar a coisa errada.
# Agora um valor sentinela vai pro config e a busca é por ELE — se algum
# dia alguma ação passar a devolver o token de cobrança, aparece aqui.
SENTINELA="APP_USR_SENTINELA_NAO_PODE_VAZAR_9z8y7x"
cat >> "$SEGREDOS/config.php" <<PHPEXTRA
define('MERCADOPAGO_ACCESS_TOKEN', '${SENTINELA}');
define('MERCADOPAGO_PUBLIC_KEY', 'APP_USR_CHAVE_PUBLICA_DE_TESTE');
PHPEXTRA

# O PHP guarda o config.php compilado em memória e só revalida de tempos
# em tempos — é exatamente o comportamento que fez o botão "Limpar cache"
# do Painel de Ações existir. Escrever no arquivo não basta: é preciso
# esperar o servidor ENXERGAR a mudança. Sem este laço o teste passava ou
# falhava conforme o segundo em que rodasse, que é a pior espécie de
# teste — o que ensina a ignorar o resultado dele.
for _ in $(seq 1 25); do
  polaris_post TOKEN_ADMIN '{"acao":"mp_chave_publica"}' | grep -q 'APP_USR_CHAVE_PUBLICA_DE_TESTE' && break
  sleep 0.4
done

VAZOU=""
for acao in mp_chave_publica mp_listar_links_pagamento diagnostico_configuracao diagnostico_conectores ver_conectores_todos; do
  polaris_post TOKEN_MASTER "{\"acao\":\"$acao\"}" | grep -q "$SENTINELA" && VAZOU="$VAZOU $acao"
done
check "nenhuma ação devolve o token de cobrança" "" "$VAZOU"

# E agora que a chave pública existe no config, o admin recebe ela — o
# outro lado da mesma moeda: essa PRECISA chegar ao navegador.
R2=$(polaris_post TOKEN_ADMIN '{"acao":"mp_chave_publica"}')
check "com a chave configurada, o admin recebe" "true" "$(echo "$R2" | campo ok)"
check "e é a pública, não a de cobrança" "APP_USR_CHAVE_PUBLICA_DE_TESTE" "$(echo "$R2" | campo chave_publica)"
check "o token de cobrança continua fora" "0" "$(echo "$R2" | grep -c "$SENTINELA")"

resumo "Auth e permissões do polaris.php"
