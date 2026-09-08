#!/usr/bin/env bash
# Reclassificar Ações — a tela do Master que muda QUEM PODE FAZER O QUÊ.
#
# Veio da instalação da raiz, que tinha isso e o repositório não. É o
# mecanismo mais sensível do arquivo: um erro aqui não derruba o sistema,
# ele ABRE uma porta. Por isso o teste que mais importa é o último —
# reclassificar de verdade e conferir que o admin comum passa a ser barrado.
#
# Uso: bash tests/niveis_acao_test.sh

source "$(dirname "${BASH_SOURCE[0]}")/lib.sh"
trap derrubar_polaris EXIT
subir_polaris 8793 || exit 1

overrides() { cat "$SEGREDOS/nivel-acao-overrides.json" 2>/dev/null || echo "{}"; }
auditoria_tem() {
  php -r '$f=$argv[1]; $log=file_exists($f)?json_decode(file_get_contents($f),true):[];
          $achou="nao"; foreach ((array)$log as $l) {
            if (($l["acao"] ?? "") === $argv[2]) $achou="sim"; }
          echo $achou;' "$SEGREDOS/auditoria.json" "$1"
}

echo "=== Só o Master mexe nisso ==="
for token in TOKEN_ADMIN TOKEN_COMUM; do
  R=$(polaris_post "$token" '{"acao":"master_listar_niveis_acao"}')
  check "[$token] não lista os níveis" "" "$(echo "$R" | campo ok | grep -x true || true)"
  R=$(polaris_post "$token" '{"acao":"master_definir_nivel_acao","nome_acao":"ver_localizacoes","nivel":"master"}')
  check "[$token] não reclassifica" "" "$(echo "$R" | campo ok | grep -x true || true)"
done

echo
echo "=== O Master lista, com padrão e atual lado a lado ==="
R=$(polaris_post TOKEN_MASTER '{"acao":"master_listar_niveis_acao"}')
check "responde ok" "true" "$(echo "$R" | campo ok)"
check "e traz as ações registradas" "1" "$(echo "$R" | grep -c 'ver_localizacoes')"
check "cada uma com nivel_padrao" "1" "$(echo "$R" | grep -c 'nivel_padrao')"
check "e com nivel_atual" "1" "$(echo "$R" | grep -c 'nivel_atual')"

echo
echo "=== Nome de ação inventado é recusado ==="
R=$(polaris_post TOKEN_MASTER '{"acao":"master_definir_nivel_acao","nome_acao":"acao_que_nao_existe","nivel":"master"}')
check "responde ok:false" "false" "$(echo "$R" | campo ok)"
check "e explica o porquê" "1" "$(echo "$R" | campo erro | grep -c 'desconhecida')"
check "nada foi gravado" "1" "$(echo "$(overrides)" | grep -c 'acao_que_nao_existe' | sed 's/^1$/0/;s/^0$/1/')"

echo
echo "=== Nível inválido é recusado ==="
R=$(polaris_post TOKEN_MASTER '{"acao":"master_definir_nivel_acao","nome_acao":"ver_localizacoes","nivel":"deus"}')
check "responde ok:false" "false" "$(echo "$R" | campo ok)"
check "e diz quais valem" "1" "$(echo "$R" | campo erro | grep -c 'admin ou master')"

echo
echo "=== O que mais importa: reclassificar fecha a porta de verdade ==="
check "antes, o admin comum vê as localizações" "" "$(polaris_post TOKEN_ADMIN '{"acao":"ver_localizacoes"}' | campo erro | grep -c 'Só o Master' | sed 's/^0$//')"

R=$(polaris_post TOKEN_MASTER '{"acao":"master_definir_nivel_acao","nome_acao":"ver_localizacoes","nivel":"master"}')
check "o Master promove a ação para master" "true" "$(echo "$R" | campo ok)"
check "ficou gravado no arquivo" "1" "$(echo "$(overrides)" | grep -c 'ver_localizacoes')"
check "e na auditoria" "sim" "$(auditoria_tem master_definir_nivel_acao)"

R=$(polaris_post TOKEN_ADMIN '{"acao":"ver_localizacoes"}')
check "DEPOIS, o admin comum é barrado" "1" "$(echo "$R" | campo erro | grep -c 'Master')"

echo
echo "=== Voltar ao padrão limpa o override, não guarda lixo ==="
R=$(polaris_post TOKEN_MASTER '{"acao":"master_definir_nivel_acao","nome_acao":"ver_localizacoes","nivel":"admin"}')
check "aceita a volta" "true" "$(echo "$R" | campo ok)"
check "e o arquivo não guarda valor redundante" "0" "$(echo "$(overrides)" | grep -c 'ver_localizacoes')"
check "o admin comum volta a passar" "0" "$(polaris_post TOKEN_ADMIN '{"acao":"ver_localizacoes"}' | campo erro | grep -c 'Só o Master')"

resumo "Reclassificar Ações"
