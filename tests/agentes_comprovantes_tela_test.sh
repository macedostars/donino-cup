#!/usr/bin/env bash
# Comprovantes arquivados no painel de Agentes (Central Master).
#
# O que a tela promete e o teste guarda: só LISTA e BAIXA (manda o id, nunca um caminho); o erro
# do servidor aparece; o download usa o PDF devolvido pelo servidor; o bloco só aparece para
# quem enxerga o departamento Financeiro; filtros por tipo e por mês.
#
# Uso: bash tests/agentes_comprovantes_tela_test.sh

source "$(dirname "${BASH_SOURCE[0]}")/lib.sh"
RAIZ="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
FONTE="$RAIZ/index-integrado.html"
COMP="$(sed -n '/^function ComprovantesFinanceiro/,/^}/p' "$FONTE")"
VIEW="$(sed -n '/^function AgentesView/,/^}/p' "$FONTE")"

check "lista por comprovantes_listar"              "1" "$(echo "$COMP" | grep -c 'acao: "comprovantes_listar"')"
check "baixa por comprovante_baixar"               "1" "$(echo "$COMP" | grep -c 'acao: "comprovante_baixar"')"
check "o download manda só o id (nenhum caminho)"  "1" "$(echo "$COMP" | grep 'comprovante_baixar' | grep -c 'id: it.id })')"
check "nenhum campo de caminho sai da tela"        "0" "$(echo "$COMP" | grep -cE 'arquivo:|caminho|path:')"
check "o PDF vira Blob application/pdf"            "1" "$(echo "$COMP" | grep -c 'type: "application/pdf"')"
check "libera a URL do Blob depois"                "1" "$(echo "$COMP" | grep -c 'URL.revokeObjectURL')"
check "trava duplo clique no download"             "1" "$(echo "$COMP" | grep -c 'if (baixando) return;')"
check "o erro do servidor aparece"                 "1" "$(echo "$COMP" | grep -c 'role="alert"')"
check "estado vazio"                               "1" "$(echo "$COMP" | grep -c 'Nenhum comprovante arquivado ainda.')"
check "filtro por tipo e por mês"                  "2" "$(echo "$COMP" | grep -cE 'aria-label="Filtrar comprovantes por (tipo|mês)"')"
check "botão com nome acessível"                   "1" "$(echo "$COMP" | grep -c 'aria-label={"Baixar " + it.nome}')"
check "texto de e-mail quebra linha"               "sim" "$(echo "$COMP" | grep -c 'overflowWrap: "anywhere"' | awk '{print ($1>=3) ? "sim" : "nao"}')"
check "explica que o agente só lê o e-mail"        "1" "$(echo "$COMP" | grep -c 'não apaga, não move e não marca nada')"
check "o bloco só aparece com Financeiro"          "1" "$(echo "$VIEW" | grep '<ComprovantesFinanceiro ' | grep -c 'veFinanceiro &&')"
check "a visibilidade do Financeiro vem do servidor" "1" "$(echo "$VIEW" | grep -c 'const veFinanceiro = veDepartamento("financeiro");')"

resumo "Comprovantes na Central"
