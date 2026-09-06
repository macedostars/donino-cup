#!/usr/bin/env bash
# O sistema tem que continuar de pé quando o disco falha numa coisa pequena.
#
# As três portas de estado chamam polaris_log_error() quando não conseguem
# abrir ou travar um arquivo, e polaris_log_error() usa ERROR_LOG_FILE.
# Acontece que TRÊS dessas chamadas rodam no topo do polaris.php, a cada
# requisição — o registro de última atividade e o limitador de taxa — antes
# do ponto onde essa constante era definida.
#
# Em PHP 8 constante indefinida é Error fatal, não aviso. Então uma falha
# pequena e recuperável virava tela branca: o limitador de taxa não
# conseguia abrir o arquivo dele e, em vez de deixar a requisição passar
# (que é o comportamento certo, e era o de antes), a requisição morria.
#
# Este teste reproduz isso: transforma os arquivos num DIRETÓRIO, o que faz
# fopen() falhar para qualquer usuário, inclusive root — chmod não seguraria
# porque a suíte roda como root.
#
# É a terceira vez que este arquivo pisa nesta pedra: LIVROS_FILE e
# AUDITORIA_FILE já tinham vindo para o topo pela mesma razão. Por isso
# virou teste em vez de só comentário.
#
# Uso: bash tests/robustez_test.sh

source "$(dirname "${BASH_SOURCE[0]}")/lib.sh"
trap derrubar_polaris EXIT
subir_polaris 8794 || exit 1

NORMAL='{"acao":"rewards_resgatar","pontos":0}'

echo "=== Antes de quebrar nada ==="
check "requisição comum responde 200" "200" "$(polaris_status 'TOKEN_COMUM' "$NORMAL")"

echo ""
echo "=== O arquivo do limitador de taxa fica impossível de abrir ==="
rm -f "$SEGREDOS/rate-limit.json"
mkdir -p "$SEGREDOS/rate-limit.json"

check "o sistema NÃO morre por causa disso" "200" "$(polaris_status 'TOKEN_COMUM' "$NORMAL")"
check "e responde JSON de verdade, não tela branca" "false" \
  "$(polaris_post 'TOKEN_COMUM' "$NORMAL" | campo ok)"

echo ""
echo "=== O registro de última atividade também ==="
rm -f "$SEGREDOS/ultima-atividade.json"
mkdir -p "$SEGREDOS/ultima-atividade.json"

check "segue de pé com os dois quebrados" "200" "$(polaris_status 'TOKEN_COMUM' "$NORMAL")"

echo ""
echo "=== E a auditoria, que é escrita em toda ação sensível ==="
rm -f "$SEGREDOS/auditoria.json"
mkdir -p "$SEGREDOS/auditoria.json"

check "ação de admin não morre por auditoria ilegível" "200" \
  "$(polaris_status 'TOKEN_MASTER' '{"acao":"master_modo_definir","modo":"test"}')"

resumo "Robustez quando o disco falha"
