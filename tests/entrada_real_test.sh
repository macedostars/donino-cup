#!/usr/bin/env bash
# O endereço que o navegador usa de verdade — nas DUAS implantações.
#
# Por que esta suíte existe: todas as anteriores batiam em
# /api/polaris.php. O navegador NUNCA chama esse endereço. O index faz
# fetch("api/core/router.php"), e o router é que encaminha. Testávamos um
# caminho que ninguém percorre, e por isso dois defeitos passaram direto
# até produção — um deles quebrando a instalação 3.0 inteira.
#
# Aqui a árvore é montada como no servidor, e a mesma bateria roda nas
# duas profundidades: a raiz (public_html/api/) e a pasta 3.0
# (public_html/3.0/api/). É a diferença que o polaris.php e o
# identidade.php dizem tratar, e que ninguém tinha verificado.
#
# Uso: bash tests/entrada_real_test.sh

source "$(dirname "${BASH_SOURCE[0]}")/lib.sh"
trap derrubar_polaris EXIT

# --- O cálculo da base a partir do SCRIPT_NAME, sem rede -----------------
# É o que faz a pasta 3.0 funcionar sem editar nada. Vale provar isolado,
# porque no teste de rede a URL é fixada no config.
echo "=== O router descobre sozinho em que pasta está ==="
calc() {
  php -r '$s=$argv[1]; echo preg_replace("#/api/core/router\.php$#", "", $s);' "$1"
}
check "na raiz, a base fica vazia"        ""      "$(calc '/api/core/router.php')"
check "na 3.0, a base vira /3.0"          "/3.0"  "$(calc '/3.0/api/core/router.php')"
check "em pasta aninhada, idem"           "/a/b"  "$(calc '/a/b/api/core/router.php')"

# --- A mesma bateria nas duas implantações -------------------------------
bateria() {
  local nome="$1"
  echo ""
  echo "=== ${nome} ==="

  # 500 aqui significaria: config não encontrado, require faltando, ou
  # erro fatal. É o sintoma exato que apareceu na 3.0.
  local cod
  cod="$(router_status 'TOKEN_QUE_NAO_EXISTE' '{"acao":"qualquer"}')"
  check "[${nome}] router responde 401, não 500" "401" "$cod"

  local corpo
  corpo="$(router_post 'TOKEN_QUE_NAO_EXISTE' '{"acao":"qualquer"}')"
  check "[${nome}] e devolve JSON, não tela branca" \
    "Acesso não autorizado. Token inválido ou ausente." "$(echo "$corpo" | campo error)"

  # Sem HTTPS tem que barrar — mesma regra do polaris.php.
  cod="$(curl -s -o /dev/null -w '%{http_code}' -X POST "$BASE/api/core/router.php" \
        -H 'Content-Type: application/json' -d '{}')"
  check "[${nome}] sem HTTPS -> 403" "403" "$cod"

  # Método errado.
  cod="$(curl -s -o /dev/null -w '%{http_code}' "$BASE/api/core/router.php" \
        -H 'X-Forwarded-Proto: https')"
  check "[${nome}] GET -> 405" "405" "$cod"

  # O caminho INTEIRO: navegador -> router -> polaris -> resposta.
  # Estes testes rodam SEM banco de propósito. É a condição que derrubava
  # tudo com 500 e corpo vazio, e é a condição em que o sistema precisa
  # continuar dizendo alguma coisa.
  cod="$(router_status 'TOKEN_MASTER' '{"acao":"rewards_resgatar","pontos":0}')"
  check "[${nome}] admin atravessa router e polaris mesmo sem banco" "200" "$cod"

  cod="$(router_status 'TOKEN_COMUM' '{"acao":"rewards_resgatar","pontos":0}')"
  check "[${nome}] não-admin sem banco -> 503, não 500" "503" "$cod"

  corpo="$(router_post 'TOKEN_COMUM' '{"acao":"rewards_resgatar","pontos":0}')"
  check "[${nome}] e o 503 explica o motivo" "banco_indisponivel" \
    "$(echo "$corpo" | campo codigo)"

  # Nunca o contrário: indisponibilidade não pode virar permissão.
  check "[${nome}] o 503 não devolve dado nenhum" "false" \
    "$(echo "$corpo" | campo ok)"

  # E o polaris.php direto continua de pé (o app nativo usa esse).
  cod="$(polaris_status 'TOKEN_COMUM' '{"acao":"rewards_resgatar","pontos":0}')"
  check "[${nome}] polaris.php direto também responde" "200" "$cod"
}

subir_app_completo 8821 "" || exit 1
bateria "raiz"
derrubar_polaris

subir_app_completo 8822 "3.0" || exit 1
bateria "pasta 3.0"

resumo "Entrada real (router) nas duas implantações"
