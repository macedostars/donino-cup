#!/usr/bin/env bash
# O contexto das decisões que vai pro prompt do agente.
#
# A ideia: o que melhora a resposta quase nunca é acesso a mais arquivo, é
# acesso ao histórico das DECISÕES — o que já foi escolhido e por quê. Mas
# colar documento em prompt tem três armadilhas, e este teste guarda as três:
#
#   1. custo — o WORK_LOG.md tem ~26 mil tokens; sem teto, cada mensagem
#      pagaria por ele;
#   2. vazamento — o log cita a pasta real da conta no servidor;
#   3. alcance — o prompt é o mesmo pra todo mundo, e decisão de
#      arquitetura não é assunto de quem pergunta sobre chinelo.
#
# Uso: bash tests/contexto_decisoes_test.sh

set -uo pipefail
FAILED=0; CHECKS=0
check() {
  local label="$1" esperado="$2" obtido="$3"
  CHECKS=$((CHECKS + 1))
  if [ "$esperado" != "$obtido" ]; then
    FAILED=$((FAILED + 1)); echo "FALHA: ${label} (esperado='${esperado}' obtido='${obtido}')"
  else echo "  ok  - ${label}"; fi
}

ROOT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
AREA="$(mktemp -d)"
trap 'rm -rf "$AREA"' EXIT

php "$ROOT_DIR/tests/extrair_funcoes.php" "$AREA/funcoes.php" \
    polaris_contexto_decisoes polaris_doc_decisao polaris_redigir_interno || exit 1
# POLARIS_SECRETS_DIR aponta pra pasta descartável: é de LÁ que os
# documentos podem vir, nunca de dentro do site.
printf '<?php\ndefine("POLARIS_SECRETS_DIR", "%s");\nrequire __DIR__ . "/funcoes.php";\n' "$AREA/segredos" > "$AREA/base.php"
mkdir -p "$AREA/segredos"
ctx() { php -r "require '$AREA/base.php'; echo polaris_contexto_decisoes(${1:-12000});"; }

echo "=== Sem documento nenhum, não quebra e não inventa ==="
check "devolve vazio" "" "$(ctx)"

echo ""
echo "=== Com os documentos, entra o conteúdo ==="
cat > "$AREA/segredos/MIGRACAO-ESTADO.md" <<'DOC'
# Onde o estado mora
A ordem entre as duas migrações importa: a Migração 1 vem primeiro.
Migrar armazenamento com duas instalações no ar é fazer tudo duas vezes.
DOC
cat > "$AREA/segredos/WORK_LOG.md" <<'DOC'
Entrada antiga: decisão que já virou código faz tempo.
MARCADOR_DO_COMECO
... muitas linhas no meio ...
Decisão recente: o webhook chega direto em conectores.php, sem passar pelo dispatch.
MARCADOR_DO_FIM
DOC
R="$(ctx)"
check "traz a decisão do MIGRACAO-ESTADO" "1" "$(echo "$R" | grep -c 'Migração 1 vem primeiro')"
check "traz a entrada recente do WORK_LOG" "1" "$(echo "$R" | grep -c 'MARCADOR_DO_FIM')"
check "nomeia de onde veio cada trecho" "2" "$(echo "$R" | grep -c -- '--- .*\.md')"

echo ""
echo "=== A instrução anti-invenção está junto ==="
check "manda dizer quando não está registrado" "1" "$(echo "$R" | grep -c 'não está registrado')"
check "e proíbe inventar o motivo" "1" "$(echo "$R" | grep -c 'Não invente o motivo')"

echo ""
echo "=== Teto de tamanho: o log entra pela CAUDA, não pelo começo ==="
R="$(ctx 700)"
check "o bloco fica dentro do orçamento" "1" "$([ "${#R}" -le 1400 ] && echo 1 || echo 0)"
# Com orçamento apertado o WORK_LOG nem entra; com um pouco mais, entra o fim.
python3 - "$AREA/segredos" <<'PY'
import sys, os
# log grande o bastante pra forçar o corte
d = sys.argv[1]
open(os.path.join(d, 'MIGRACAO-ESTADO.md'), 'w').write("# curto\n")
open(os.path.join(d, 'WORK_LOG.md'), 'w').write("COMECO_ANTIGO\n" + ("linha de enchimento\n" * 900) + "FIM_RECENTE\n")
PY
R="$(ctx 3000)"
check "a cauda do log entra" "1" "$(echo "$R" | grep -c 'FIM_RECENTE')"
check "o começo antigo NÃO entra" "0" "$(echo "$R" | grep -c 'COMECO_ANTIGO')"

echo ""
echo "=== O caminho da conta no servidor é redigido ==="
cat > "$AREA/segredos/WORK_LOG.md" <<'DOC'
O executor vai para /home2/serg6465/governed-executor/ fora da raiz web.
E os segredos ficam em /home2/serg6465/polaris-secrets/config.php.
DOC
R="$(ctx)"
check "a pasta real da conta sumiu" "0" "$(echo "$R" | grep -c 'serg6465')"
check "e sobrou um marcador legível no lugar" "2" "$(echo "$R" | grep -c 'pasta-do-servidor')"

echo ""
echo "=== Documento DENTRO do site é ignorado ==="
# O risco: .md em public_html é servido como texto puro pra qualquer um.
# A função só pode ler de fora da raiz web.
rm -f "$AREA/segredos/WORK_LOG.md"
echo "SEGREDO_QUE_NAO_PODE_ENTRAR" > "$AREA/WORK_LOG.md"
R="$(ctx)"
check "não lê documento ao lado do código" "0" "$(echo "$R" | grep -c 'SEGREDO_QUE_NAO_PODE_ENTRAR')"

echo ""
echo "=== O portão de admin existe no arquivo real ==="
# Verificação estática: o bloco só pode ser somado ao prompt sob o if de admin.
check "a injeção está dentro de if (\$currentUserIsAdmin)" "1" \
  "$(grep -A3 'if (\$currentUserIsAdmin) {' "$ROOT_DIR/polaris.php" | grep -c 'polaris_contexto_decisoes()')"
check "e não é chamada em nenhum outro ponto do prompt" "1" \
  "$(grep -c 'polaris_contexto_decisoes()' "$ROOT_DIR/polaris.php")"

echo ""
if [ "$FAILED" -eq 0 ]; then
  echo "PASS - Contexto das decisões (Total: ${CHECKS} checks, 0 failed.)"; exit 0
else
  echo "FAIL - Contexto das decisões (Total: ${CHECKS} checks, ${FAILED} failed.)"; exit 1
fi
