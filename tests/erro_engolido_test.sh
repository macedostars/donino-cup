#!/usr/bin/env bash
# Erro engolido — Gestão de Admins e Perfil Secreto.
#
# renovar, revogar, restaurar (Gestão de Admins) e apagar (Perfil Secreto)
# faziam o fetch, jogavam a resposta fora e tinham "catch (e) {}". Se o
# servidor recusava (sem permissão, admin que já não existe) ou caía, a
# lista recarregava igual e a pessoa achava que tinha funcionado. O apagar
# ainda fechava o perfil aberto mesmo quando o servidor se recusou.
#
# Duas camadas:
#  1. comportamento: o ajudante executarAcao é extraído do próprio
#     index-integrado.html e roda no Node, com fetch e setErro de mentira,
#     contra respostas ok, recusa, HTML no lugar de JSON e rede caída;
#  2. estrutura: nenhum dos quatro handlers volta a descartar a resposta.
#
# Uso: bash tests/erro_engolido_test.sh

source "$(dirname "${BASH_SOURCE[0]}")/lib.sh"
RAIZ="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
FONTE="$RAIZ/index-integrado.html"

echo "=== Gestão de Admins: o ajudante mostra a recusa do servidor ==="
SAIDA="$(FONTE="$FONTE" node - <<'JS'
const fs = require('fs');
const src = fs.readFileSync(process.env.FONTE, 'utf8');
const pega = (inicio, fim) => {
  const i = src.indexOf(inicio);
  if (i < 0) return null;
  const f = src.indexOf(fim, i);
  return src.slice(i, f + fim.length);
};
const polarisJson = pega('async function polarisJson(resposta) {', '\n}\n');
const helper = pega('  const executarAcao = async (corpo, mensagemPadrao) => {', '\n  };\n');
if (!helper) { console.log('SEM_HELPER'); process.exit(0); }

const roda = async (resposta) => {
  const erros = [];
  const chamadas = [];
  const fabrica = new Function('fetch', 'setErro', 'POLARIS_API_URL', 'token',
    polarisJson + '\n' + helper.replace('const executarAcao', 'const _x') + '\nreturn _x;');
  const fetchFalso = async (url, opc) => { chamadas.push(JSON.parse(opc.body)); return resposta(); };
  const fn = fabrica(fetchFalso, (m) => erros.push(m), 'http://x', 't');
  const ok = await fn({ acao: 'master_revogar_admin', slug: 'a' }, 'padrao');
  return { ok, erros, chamadas: chamadas.length };
};
const resp = (status, texto) => () => Promise.resolve({ status, text: async () => texto });

(async () => {
  const bom = await roda(resp(200, '{"ok":true}'));
  console.log('ok_retorno=' + bom.ok, 'ok_erros=' + JSON.stringify(bom.erros));
  const recusa = await roda(resp(200, '{"ok":false,"erro":"Sem permissão."}'));
  console.log('recusa_retorno=' + recusa.ok, 'recusa_erros=' + JSON.stringify(recusa.erros));
  const semMsg = await roda(resp(200, '{"ok":false}'));
  console.log('padrao_erros=' + JSON.stringify(semMsg.erros));
  const html = await roda(resp(500, '<!DOCTYPE html><html>erro'));
  console.log('html_retorno=' + html.ok, 'html_tem_http=' + /HTTP 500/.test(html.erros[0] || ''));
  const caiu = await roda(() => Promise.reject(new Error('rede caiu')));
  console.log('rede_retorno=' + caiu.ok, 'rede_erros=' + JSON.stringify(caiu.erros));
})();
JS
)"
check "o ajudante existe no código"                     "sim"  "$(echo "$SAIDA" | grep -q SEM_HELPER && echo nao || echo sim)"
check "resposta ok: devolve true e não mostra erro"      'ok_retorno=true ok_erros=[""]' "$(echo "$SAIDA" | grep '^ok_retorno')"
check "recusa: devolve false e mostra o motivo do servidor" 'recusa_retorno=false recusa_erros=["Sem permissão."]' "$(echo "$SAIDA" | grep '^recusa_retorno')"
check "recusa sem texto: mostra a mensagem padrão"       'padrao_erros=["padrao"]' "$(echo "$SAIDA" | grep '^padrao_erros')"
check "HTML no lugar de JSON: erro com o código HTTP"    'html_retorno=false html_tem_http=true' "$(echo "$SAIDA" | grep '^html_retorno')"
check "rede caída: mostra o erro"                        'rede_retorno=false rede_erros=["rede caiu"]' "$(echo "$SAIDA" | grep '^rede_retorno')"

echo ""
echo "=== Os quatro handlers não descartam mais a resposta ==="
trecho() { # trecho <início> <fim>: do marcador até o fim do handler
  awk -v ini="$1" 'index($0, ini) {p=1} p {print} p && /^  };$/ {exit}' "$FONTE"
}
for H in "const renovar = async" "const revogar = async" "const restaurar = async"; do
  T="$(trecho "$H")"
  check "${H#const } usa executarAcao"                   "1" "$(echo "$T" | grep -c 'executarAcao(')"
  check "${H#const } não tem catch vazio"                "0" "$(echo "$T" | grep -c 'catch (e) {}')"
done
APAGAR="$(trecho "const apagar = async")"
check "apagar lê a resposta (polarisJson)"               "1" "$(echo "$APAGAR" | grep -c 'polarisJson(resp)')"
check "apagar não tem catch vazio"                       "0" "$(echo "$APAGAR" | grep -c 'catch (e) {}')"
check "apagar só fecha o perfil aberto se apagou"        "1" "$(echo "$APAGAR" | grep -c 'apagou && perfilAberto === slug')"
check "apagar mostra a recusa na tela"                   "1" "$(echo "$APAGAR" | grep -c 'setErro(data.erro')"

resumo "Erro engolido em Admins e Perfil Secreto"
