#!/usr/bin/env bash
# Painel em vidro da Central Master (aba "Painel").
#
# Duas promessas, as duas guardadas aqui:
#  1. SERVIDOR: a atualização do painel lê ~13 fontes de uma vez. O teto de
#     20 requisições/60s é por pessoa, então sem isto metade dos cartões
#     voltava 429. Só o Master lê essas ações sem teto; admin e pessoa
#     comum seguem sob o teto, e saldos_apis (chama provedor) continua contada.
#  2. TELA: cada número vem de uma ação do servidor; falha vira mensagem, e
#     dado ausente vira "sem dado" — nunca estimativa; o vidro tem plano B
#     sem backdrop-filter; o botão de atualizar tem 44px; a aba é a primeira.
#
# Uso: bash tests/painel_glass_test.sh

source "$(dirname "${BASH_SOURCE[0]}")/lib.sh"
RAIZ="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
FONTE="$RAIZ/index-integrado.html"
GLASS="$(sed -n '/^function PainelGlassView/,/^}/p' "$FONTE")"
FONTES="$(sed -n '/^const GLASS_FONTES/,/^];/p' "$FONTE")"

subir_polaris 8997 || exit 1
trap derrubar_polaris EXIT

echo "== Servidor: leituras do painel não gastam o teto do Master =="
LEITURAS="ver_metricas master_kill_switch_status master_modo_status ge_kill_switch_status ver_alertas_seguranca ver_quem_esta_online historico_gastos ver_status_uso agentes_listar aprovacoes_listar agentes_atividade moderacao_listar dashboard_executivo"
total429=0; chamadas=0
for rodada in 1 2 3; do
  for a in $LEITURAS; do
    chamadas=$((chamadas + 1))
    c="$(polaris_status TOKEN_MASTER "{\"acao\":\"$a\"}")"
    [ "$c" = "429" ] && total429=$((total429 + 1))
  done
done
check "o Master faz ${chamadas} leituras de painel em sequência sem 429" "0" "$total429"
check "depois delas, uma ação fora da lista ainda passa (cota intacta)" "200" "$(polaris_status TOKEN_MASTER '{"acao":"saldos_apis"}')"

# ação fora da lista continua sob o teto de 20/60s, mesmo para o Master
rm -f "$SEGREDOS/rate-limit.json"
codigos=""
for i in $(seq 1 22); do codigos="$codigos $(polaris_status TOKEN_MASTER '{"acao":"saldos_apis"}')"; done
check "saldos_apis (chama provedor) segue contada: a 21ª volta 429" "429" "$(echo "$codigos" | awk '{print $21}')"

# admin e pessoa comum não ganham a isenção, nem nas mesmas ações
rm -f "$SEGREDOS/rate-limit.json"
codigos=""
for i in $(seq 1 22); do codigos="$codigos $(polaris_status TOKEN_ADMIN '{"acao":"ver_metricas"}')"; done
check "admin continua sob o teto em ver_metricas: a 21ª volta 429" "429" "$(echo "$codigos" | awk '{print $21}')"
rm -f "$SEGREDOS/rate-limit.json"
codigos=""
for i in $(seq 1 22); do codigos="$codigos $(polaris_status TOKEN_COMUM '{"acao":"ver_notificacoes"}')"; done
check "pessoa comum continua sob o teto: a 21ª volta 429" "429" "$(echo "$codigos" | awk '{print $21}')"

echo "== Tela =="
check "a aba Painel é a primeira da Central"       "1" "$(sed -n '/^const CENTRAL_MASTER_ABAS/,/^];/p' "$FONTE" | sed -n '2p' | grep -c 'key: "painelGlass"')"
check "a aba aponta para PainelGlassView"          "1" "$(grep -c 'Comp: PainelGlassView' "$FONTE")"
for a in ver_metricas master_kill_switch_status master_modo_status ge_kill_switch_status ver_alertas_seguranca ver_quem_esta_online saldos_apis historico_gastos ver_status_uso agentes_listar aprovacoes_listar agentes_atividade moderacao_listar dashboard_executivo; do
  check "lê $a do servidor" "1" "$(echo "$FONTES" | grep -c "acao: \"$a\"")"
done
check "a tela lê as 13 leituras isentas mais saldos_apis (14 fontes)" "14" "$(echo "$FONTES" | grep -c 'acao:')"
check "nenhuma leitura do painel escreve (sem ação de mudança)" "0" "$(echo "$FONTES" | grep -cE 'ativar|desativar|decidir|salvar|executar|criar|apagar')"
check "falha de uma fonte aparece como mensagem"   "1" "$(echo "$GLASS" | grep -c 'Não consegui ler:')"
check "a falha tem role=alert"                     "1" "$(echo "$GLASS" | grep -c 'role="alert"')"
check "dado ausente é dito 'sem dado'"             "1" "$(echo "$GLASS" | grep -c 'v === null || v === undefined ? "sem dado"')"
check "uma fonte que falha não derruba as outras"  "1" "$(echo "$GLASS" | grep -c '.catch((e) => \[chave')"
check "nada é calculado por cima do servidor (sem Math.random/estimativa)" "0" "$(echo "$GLASS" | grep -cE 'Math\.random|estimad|aprox')"
check "estado em texto, não só em cor (pílula com texto)" "1" "$(echo "$GLASS" | grep -c 'LIGADO · app fora para todos')"
check "indicadores sem fonte dizem 'não mostram número'" "1" "$(echo "$GLASS" | grep -c 'não mostram número')"
check "gráfico tem descrição para leitor de tela"  "1" "$(echo "$GLASS" | grep -c 'role="img" aria-label=')"
check "botão de atualizar tem 44px de altura"      "1" "$(echo "$GLASS" | grep -c 'minHeight: 44')"
check "atualiza sozinho só com a aba à vista"      "1" "$(echo "$GLASS" | grep -c 'document.visibilityState === "visible"')"
check "limpa o temporizador ao sair"               "1" "$(echo "$GLASS" | grep -c 'clearInterval(id)')"
check "descarta resposta que chega depois de sair da aba" "1" "$(echo "$GLASS" | grep -c 'if (!vivo) return;')"
check "o vidro tem plano B sem backdrop-filter"    "1" "$(grep -c '@supports ((backdrop-filter: blur(1px))' "$FONTE")"
check "o plano B é um fundo quase opaco"           "1" "$(grep -A2 '^  .polaris-vidro {' "$FONTE" | grep -c 'rgba(16,26,40,0.92)')"
check "o texto do cartão não depende do vidro (cor vem do tema fixo)" "0" "$(echo "$GLASS" | grep -c 'color: "#')"
check "o compilado está em dia com o fonte"        "sim" "$(node "$RAIZ/ferramentas/compilar-index.js" "$FONTE" /tmp/painel_glass_idx.html >/dev/null 2>&1 && cmp -s /tmp/painel_glass_idx.html "$RAIZ/build/index.html" && echo sim || echo nao)"

resumo "Painel em vidro"
