#!/usr/bin/env bash
# Ganchos e funil no painel de Agentes (Central Master).
#
# O que a tela promete e o teste guarda: só manda o texto colado (a conta é do servidor); o
# erro do servidor aparece; a leitura de cada gancho é dita em TEXTO (não só por cor); a tabela
# rola na horizontal sem estourar a tela; explica a regra de amostra mínima; o bloco só aparece
# para quem enxerga o departamento Conteúdo.
#
# Uso: bash tests/agentes_funil_tela_test.sh

source "$(dirname "${BASH_SOURCE[0]}")/lib.sh"
RAIZ="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
FONTE="$RAIZ/index-integrado.html"
FUNIL="$(sed -n '/^function FunilConteudo/,/^}/p' "$FONTE")"
VIEW="$(sed -n '/^function AgentesView/,/^}/p' "$FONTE")"

check "analisa por funil_analisar"                 "1" "$(echo "$FUNIL" | grep -c 'acao: "funil_analisar"')"
check "lê o último conjunto por funil_ver"         "1" "$(echo "$FUNIL" | grep -c 'acao: "funil_ver"')"
check "manda só o texto colado"                    "1" "$(echo "$FUNIL" | grep 'funil_analisar' | grep -c '{ acao: "funil_analisar", csv }')"
check "nenhuma taxa é calculada na tela (só formatada)" "0" "$(echo "$FUNIL" | grep -cE '/ *g\.(impressoes|cliques)|vendas */|cliques */')"
check "trava duplo clique"                         "1" "$(echo "$FUNIL" | grep -c 'if (enviando) return;')"
check "tabela vazia pede para colar"               "1" "$(echo "$FUNIL" | grep -c 'Cole a tabela primeiro.')"
check "erro do servidor aparece"                   "1" "$(echo "$FUNIL" | grep -c 'role="alert"')"
check "estado sem dados"                           "1" "$(echo "$FUNIL" | grep -c 'Ainda não há dados de funil guardados.')"
check "a leitura de cada gancho é texto"           "5" "$(sed -n '/^const FUNIL_DIAGNOSTICO/p' "$FONTE" | grep -oE '(bom|atrai_nao_vende|vende_pouca_gente_clica|fraco|amostra_pequena): "' | wc -l | tr -d ' ')"
check "amostra pequena não é julgado, e diz"       "1" "$(grep -c 'Amostra pequena (não julgado)' "$FONTE")"
check "explica o mínimo para julgar"               "1" "$(echo "$FUNIL" | grep -c 'Mínimo para julgar')"
check "tabela rola na horizontal"                  "1" "$(echo "$FUNIL" | grep -c 'overflowX: "auto"')"
check "números alinhados (tabular-nums)"           "1" "$(echo "$FUNIL" | grep -c 'fontVariantNumeric: "tabular-nums"')"
check "campo com label ligada"                     "1" "$(echo "$FUNIL" | grep -c 'htmlFor="funil-csv"')"
check "o exemplo é identificado como exemplo"      "1" "$(echo "$FUNIL" | grep -c 'Preencher com um exemplo')"
check "o bloco só aparece com Conteúdo"            "1" "$(echo "$VIEW" | grep '<FunilConteudo ' | grep -c 'veConteudo &&')"
check "a visibilidade vem do servidor"             "1" "$(echo "$VIEW" | grep -c 'const veConteudo = veDepartamento("conteudo");')"

resumo "Ganchos e funil na Central"
