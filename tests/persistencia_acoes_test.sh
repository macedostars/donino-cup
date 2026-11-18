#!/usr/bin/env bash
# Persistência das ações que gravam — provada RODANDO, em dois processos.
#
# POR QUE ESTA SUÍTE EXISTE
#
# Responder {"ok":true} não é gravar. O monitoramento_mapa_salvar devolvia
# ok e parecia verde, mas lia 'camada' e 'desenho' de uma variável ($body)
# que ainda não existia naquele ponto do script — então salvava SEMPRE um
# mapa vazio na camada 'previsto' e descartava o desenho do admin. Nenhum
# teste de "responde ok" pegaria isso: o ok era verdadeiro, o dado é que
# sumia.
#
# A única prova de que um escritor grava é escrever com um SELO único por
# uma requisição e LER DE VOLTA por outra — processo separado, sem memória
# compartilhada. Se o selo volta, o dado persistiu de verdade. Isso cobre
# de graça os arquivos cifrados (.enc): o selo nunca aparece em texto no
# disco, mas o leitor decifra e devolve — um grep de texto mentiria aqui,
# a leitura real não.
#
# Sem banco de propósito (mesma linha do lib.sh): os escritores cobertos
# gravam em arquivo JSON ou .enc. A cadeia de tarefa (task_tracking, MySQL)
# é validada à parte, na bancada, pra esta suíte não exigir banco em CI.
#
# Uso: bash tests/persistencia_acoes_test.sh

source "$(dirname "${BASH_SOURCE[0]}")/lib.sh"

PORTA=8847
subir_polaris "$PORTA" || { echo "FALHA: não subiu o polaris de teste"; exit 1; }
trap derrubar_polaris EXIT

SUF="$RANDOM$RANDOM"

# Escreve com um selo e exige que (1) a escrita diga ok e (2) o selo volte
# pelo leitor-par, numa requisição nova.
#   $1 rótulo  $2 corpo-de-escrita  $3 selo  $4 ação-leitora
grava_e_le() {
  local rotulo="$1" corpo="$2" selo="$3" leitor="$4"
  local wr rd leu
  wr="$(polaris_post TOKEN_MASTER "$corpo")"
  check "${rotulo}: a escrita responde ok" "true" "$(printf '%s' "$wr" | campo ok)"
  rd="$(polaris_post TOKEN_MASTER "{\"acao\":\"${leitor}\"}")"
  printf '%s' "$rd" | grep -q "$selo" && leu=sim || leu=NAO
  check "${rotulo}: o selo volta pelo ${leitor} (persistiu)" "sim" "$leu"
}

# Variante para o escritor cujo leitor-par toca o banco (ver_ranking monta um
# resumo de task_tracking via polaris_db()), que esta suíte sem-banco não
# sobe. O arquivo de ranking é texto puro — então aqui a prova é o selo no
# arquivo de estado, escrito pelo handler real. Para .enc isto não valeria
# (o disco é cifrado); por isso só o ranking usa esta variante.
#   $1 rótulo  $2 corpo-de-escrita  $3 selo
grava_e_disco() {
  local rotulo="$1" corpo="$2" selo="$3" wr achou
  wr="$(polaris_post TOKEN_MASTER "$corpo")"
  check "${rotulo}: a escrita responde ok" "true" "$(printf '%s' "$wr" | campo ok)"
  grep -rql "$selo" "$SEGREDOS" 2>/dev/null && achou=sim || achou=NAO
  check "${rotulo}: o selo está no arquivo de estado (persistiu)" "sim" "$achou"
}

echo "=== Arquivos JSON ==="
grava_e_disco "salvar_ranking" \
  "{\"acao\":\"salvar_ranking\",\"titulo\":\"selo-rank-$SUF\",\"valor\":\"9\"}" \
  "selo-rank-$SUF"
grava_e_le "criar_notificacao" \
  "{\"acao\":\"criar_notificacao\",\"titulo\":\"t\",\"mensagem\":\"selo-notif-$SUF\"}" \
  "selo-notif-$SUF" ver_notificacoes
grava_e_le "salvar_meu_perfil" \
  "{\"acao\":\"salvar_meu_perfil\",\"bio\":\"selo-bio-$SUF\"}" \
  "selo-bio-$SUF" ver_perfis
# Uma linha de custo, como a tela grava. Até 20/10/2026 este teste mandava
# os custos como objeto, e o servidor aceitava: foi assim que o Financeiro
# da bancada passou a apagar o app inteiro (B2). Agora objeto é recusado.
grava_e_le "salvar_dashboard_dados" \
  "{\"acao\":\"salvar_dashboard_dados\",\"custos\":[{\"linha\":\"selo-dash-$SUF\"}]}" \
  "selo-dash-$SUF" ver_dashboard_dados

echo ""
echo "=== Custos e roadmap só como lista de linhas (B2) ==="
check "custos como objeto é recusado, com o motivo" "'custos' tem de ser uma lista de linhas." \
  "$(polaris_post TOKEN_MASTER '{"acao":"salvar_dashboard_dados","custos":{"linha":"objeto-b2"}}' | campo erro)"
check "linha de roadmap que não é objeto é recusada" "Cada linha de 'roadmap' tem de ser um objeto com os campos dela." \
  "$(polaris_post TOKEN_MASTER '{"acao":"salvar_dashboard_dados","roadmap":["texto solto"]}' | campo erro)"
check "e o que foi recusado não chegou ao arquivo" "0" \
  "$(grep -rl 'objeto-b2\|texto solto' "$SEGREDOS" 2>/dev/null | wc -l | tr -d ' ')"
check "o que está gravado continua sendo lista" "lista" \
  "$(polaris_post TOKEN_MASTER '{"acao":"ver_dashboard_dados"}' \
      | php -r '$d=json_decode(stream_get_contents(STDIN),true); echo (array_is_list($d["custos"] ?? []) && array_is_list($d["roadmap"] ?? [])) ? "lista" : "outra coisa";')"

FONTE_TELA="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)/index-integrado.html"
check "a tela do Financeiro só soma lista" "2" \
  "$(grep -cE 'Array\.isArray\(data\.(custos|roadmap)\) \? data\.(custos|roadmap) : \[\]' "$FONTE_TELA")"
check "existe um limite de erro de tela" "1" \
  "$(grep -c '^class LimiteDeTela extends React.Component {' "$FONTE_TELA")"
check "e ele abraça as telas da folha, zerando a cada tela" "1" \
  "$(grep -c '<LimiteDeTela key={vista} T={T} tela={tituloDaTela}>' "$FONTE_TELA")"

echo ""
echo "=== Arquivos cifrados (.enc) — o grep de texto mentiria, a leitura real não ==="
grava_e_le "salvar_sobre_mim" \
  "{\"acao\":\"salvar_sobre_mim\",\"texto\":\"selo-sobre-$SUF\"}" \
  "selo-sobre-$SUF" ver_sobre_mim
grava_e_le "adicionar_contato" \
  "{\"acao\":\"adicionar_contato\",\"nome\":\"selo-contato-$SUF\",\"telefone\":\"11999\"}" \
  "selo-contato-$SUF" ver_meus_contatos
# Plataforma só da lista permitida (polaris_conectores_pessoais_schema), e a
# leitura devolve só QUAIS estão ligadas, nunca o valor. Então a prova é o
# antes/depois: telegram não está ligado, grava, passa a estar.
ANTES_CON="$(polaris_post TOKEN_MASTER '{"acao":"ver_meus_conectores"}')"
check "salvar_conector_pessoal: telegram ainda não está ligado" "NAO" \
  "$(printf '%s' "$ANTES_CON" | grep -q '"telegram":true' && echo sim || echo NAO)"
grava_e_le "salvar_conector_pessoal" \
  "{\"acao\":\"salvar_conector_pessoal\",\"plataforma\":\"telegram\",\"campos\":{\"bot_token\":\"selo-conector-$SUF\",\"chat_id\":\"12345\"}}" \
  '"telegram":true' ver_meus_conectores

echo ""
echo "=== Checklist do monitoramento ==="
grava_e_le "monitoramento_marcar" \
  "{\"acao\":\"monitoramento_marcar\",\"secao\":\"1_levantamento\",\"item\":\"1.1\",\"concluido\":true,\"observacao\":\"selo-mon-$SUF\"}" \
  "selo-mon-$SUF" monitoramento_status

echo ""
echo "=== O mapa das câmeras — o bug exato que originou esta suíte ==="
# Não basta persistir: tem que persistir na CAMADA PEDIDA. O bug gravava
# tudo em 'previsto'. Aqui salvamos uma câmera marcada na 'final' e exigimos
# que ela esteja na 'final', não na 'previsto'.
SELO_MAPA="selo-cam-$SUF"
mapa_wr="$(polaris_post TOKEN_MASTER "{\"acao\":\"monitoramento_mapa_salvar\",\"camada\":\"final\",\"desenho\":{\"cameras\":[{\"id\":\"$SELO_MAPA\",\"nome\":\"c\",\"x\":2,\"y\":3}],\"paredes\":[]}}")"
check "mapa: a escrita responde ok" "true" "$(printf '%s' "$mapa_wr" | campo ok)"
mapa_rd="$(polaris_post TOKEN_MASTER '{"acao":"monitoramento_mapa_ler"}')"
camada_do_selo="$(printf '%s' "$mapa_rd" | php -r '
  $d = json_decode(stream_get_contents(STDIN), true);
  $s = $argv[1]; $m = $d["mapa"] ?? [];
  foreach (["previsto", "final"] as $c) {
    foreach (($m[$c]["cameras"] ?? []) as $cam) {
      if (($cam["id"] ?? "") === $s) { echo $c; exit; }
    }
  }
  echo "nenhuma";' "$SELO_MAPA")"
check "mapa: a câmera foi pra camada FINAL (não a 'previsto' do bug)" "final" "$camada_do_selo"

resumo "Persistência das ações que gravam"
