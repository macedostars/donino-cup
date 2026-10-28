#!/usr/bin/env bash
# Radar de concorrentes no painel de Agentes (Central Master).
#
# O que a tela promete e o teste guarda: só LÊ (radar_ver); nunca mostra a URL (só o host); o
# conteúdo das páginas aparece como texto (nada de innerHTML); falha aparece com a causa e
# mantém a leitura anterior; "primeira leitura vira base" é dito; o bloco só aparece para quem
# enxerga o Marketing e recarrega depois de "Rodar agora".
#
# Uso: bash tests/agentes_radar_tela_test.sh

source "$(dirname "${BASH_SOURCE[0]}")/lib.sh"
RAIZ="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
FONTE="$RAIZ/index-integrado.html"
RADAR="$(sed -n '/^function RadarConcorrentes/,/^}/p' "$FONTE")"
VIEW="$(sed -n '/^function AgentesView/,/^}/p' "$FONTE")"

check "lê o radar por radar_ver"                   "1" "$(echo "$RADAR" | grep -c 'acao: "radar_ver"')"
check "a tela não chama nenhuma ação de escrita"   "0" "$(echo "$RADAR" | grep -cE 'acao: "(agentes_salvar|agentes_executar|agentes_status)')"
check "nenhum HTML de terceiros é injetado"        "0" "$(echo "$RADAR" | grep -cE 'dangerouslySetInnerHTML|innerHTML')"
check "mostra o host, não a URL"                   "1" "$(echo "$RADAR" | grep -c '({c.host})')"
check "nenhum campo de URL na tela"               "0" "$(echo "$RADAR" | grep -cE 'c\.url|\.url\b')"
check "explica que a primeira leitura é a base"    "1" "$(echo "$RADAR" | grep -c 'A primeira leitura vira a base')"
check "explica que o conteúdo é de terceiros"      "1" "$(echo "$RADAR" | grep -c 'é de terceiros e só aparece como texto')"
check "falha mostra a causa e a leitura anterior"  "1" "$(echo "$RADAR" | grep -c 'Falha na última leitura: {c.erro}')"
check "estado sem config diz o que fazer"          "1" "$(echo "$RADAR" | grep -c 'POLARIS_RADAR_CONCORRENTES no config.php')"
check "estado sem mudança"                         "1" "$(echo "$RADAR" | grep -c 'Nenhuma mudança detectada desde a primeira leitura.')"
check "preços formatados pelo brlCentavos"         "1" "$(echo "$RADAR" | grep -c 'brlCentavos(p)')"
check "texto de terceiros quebra linha"            "sim" "$(echo "$RADAR" | grep -c 'overflowWrap: "anywhere"' | awk '{print ($1>=4) ? "sim" : "nao"}')"
check "erro do servidor aparece"                   "1" "$(echo "$RADAR" | grep -c 'd.erro || d.error || "Não consegui carregar o radar."')"
check "o bloco só aparece com Marketing"           "1" "$(echo "$VIEW" | grep '<RadarConcorrentes ' | grep -c 'veMarketing &&')"
check "recarrega depois de Rodar agora (versao)"   "1" "$(echo "$VIEW" | grep '<RadarConcorrentes ' | grep -c 'versao={versaoCaixa}')"

resumo "Radar de concorrentes na Central"
