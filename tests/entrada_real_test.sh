#!/usr/bin/env bash
# As DUAS portas de entrada, nas DUAS implantações.
#
# Por que esta suíte existe: todas as anteriores batiam em
# /api/polaris.php montado à mão. Aqui a árvore é montada como no servidor
# e a mesma bateria roda nas duas profundidades — foi assim que dois
# defeitos de caminho apareceram, um deles quebrando a 3.0 inteira.
#
# ATENÇÃO AO QUE O NAVEGADOR CHAMA HOJE (conferido, não suposto):
# POLARIS_API_URL = "api/polaris.php". O Core (api/core/router.php) existe,
# é a frente única projetada pro ecossistema, e está DORMENTE: o commit
# 7733266 apontou o front pro polaris.php porque a instalação da raiz não
# tem api/core/, e "api/polaris.php" existe nas duas. Ligar o Core de volta
# é uma linha, no dia em que Store/Bank entrarem.
#
# Esta suíte cobre os dois: o router (pra que continue correto quando for
# ligado) e o polaris.php direto (que é o caminho de hoje, do navegador e
# do app nativo). O cabeçalho já afirmou o contrário — que o navegador
# chamava o router — e continuou afirmando por um mês depois da troca. Um
# teste que descreve errado a arquitetura engana mais do que ajuda, então
# a conferência abaixo trava a porta real contra o texto.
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
  MSYS_NO_PATHCONV=1 php -r '$s=$argv[1]; echo preg_replace("#/api/core/router\.php$#", "", $s);' "$1"
}
check "na raiz, a base fica vazia"        ""      "$(calc '/api/core/router.php')"
check "na 3.0, a base vira /3.0"          "/3.0"  "$(calc '/3.0/api/core/router.php')"
check "em pasta aninhada, idem"           "/a/b"  "$(calc '/a/b/api/core/router.php')"

echo ""
echo "=== Anti-SSRF: cabeçalho Host forjado é ignorado no router ==="
HOST_RESULT=$(php -r '
  define("ALLOWED_ORIGIN", "https://starspolaris.com");
  $_SERVER["HTTP_HOST"] = "evil.attacker.com";
  $_SERVER["SCRIPT_NAME"] = "/api/core/router.php";
  preg_match("/function polaris_core_hosts_permitidos\\(\\).*?^}/ms", file_get_contents($argv[1]), $m);
  eval($m[0]);
  $hostsPermitidos = polaris_core_hosts_permitidos();
  $hostCanonico = $hostsPermitidos[0] ?? "starspolaris.com";
  $hostReq = strtolower(trim((string)($_SERVER["HTTP_HOST"] ?? "")));
  $escolhido = (preg_match("/^[a-z0-9.-]+(?::\d{1,5})?$/", $hostReq) && in_array($hostReq, $hostsPermitidos, true))
    ? $hostReq : $hostCanonico;
  echo $escolhido;
' "$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)/api/core/router.php" 2>/dev/null)
check "Host forjado cai no host canônico confiável" "starspolaris.com" "$HOST_RESULT"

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

  # Ações públicas passam pelo router sem exigir token.
  cod="$(curl -s -o /dev/null -w '%{http_code}' -X POST "$BASE/api/core/router.php" \
        -H 'X-Forwarded-Proto: https' -H 'Content-Type: application/json' -d '{"acao":"versao"}')"
  check "[${nome}] ação pública 'versao' atravessa router (200)" "200" "$cod"

  cod="$(curl -s -o /dev/null -w '%{http_code}' -X POST "$BASE/api/core/router.php" \
        -H 'X-Forwarded-Proto: https' -H 'Content-Type: application/json' -d '{"acao":"login_por_email","email":"x@y.com","senha":"err"}')"
  check "[${nome}] login_por_email errado via router -> 401" "401" "$cod"

  # Admin extra promovido preserva master_admin em identidade.php.
  cat > "$SEGREDOS/admins-extra.json" <<'JSONAE'
[{"slug":"promovido","nome":"Promovido","email":"prom@exemplo.com","token":"TOK_AE_PROM","master_admin":true,"status":"ativo"}]
JSONAE
  corpo="$(router_post 'TOK_AE_PROM' '{"acao":"diagnostico_configuracao"}')"
  check "[${nome}] admin extra master_admin não toma 'Restrito ao Master Admin.'" "0" \
    "$(echo "$corpo" | grep -c 'Restrito ao Master Admin.')"
}

echo ""
echo "=== A porta que o navegador chama de verdade ==="
# Sem isto, o front pode voltar pro Core (ou ir pra um terceiro endereço)
# e este arquivo continuaria descrevendo outra coisa — foi exatamente o que
# aconteceu entre 08/09 e hoje.
# ROOT_DIR só nasce dentro das funções da lib.sh, e estas conferências
# rodam antes de qualquer servidor subir — então é calculado aqui.
RAIZ_REPO="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
FRENTE=$(grep -oP 'const POLARIS_API_URL = "\K[^"]+' "$RAIZ_REPO/index-integrado.html")
check "o front aponta pro polaris.php" "api/polaris.php" "$FRENTE"
check "e o Core continua existindo, dormente" "8" "$(ls "$RAIZ_REPO"/api/core/*.php 2>/dev/null | wc -l | tr -d ' ')"

subir_app_completo 8821 "" || exit 1
bateria "raiz"
derrubar_polaris

subir_app_completo 8822 "3.0" || exit 1
bateria "pasta 3.0"

resumo "Entrada real (router) nas duas implantações"
