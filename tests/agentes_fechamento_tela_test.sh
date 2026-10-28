#!/usr/bin/env bash
# Fechamento mensal e lançamentos no painel de Agentes (Central Master).
#
# O que a tela promete e o teste guarda: o navegador manda os campos e NUNCA um total de
# pagamento por peça (o servidor calcula); as frases de validação são as do servidor; remover e
# fechar pedem confirmação; mês fechado mostra quem fechou e avisa se mudou depois; prejuízo é
# dito em texto (não só por cor); o bloco só aparece para quem enxerga o Financeiro; dinheiro
# só vira texto na tela (centavos inteiros no resto).
#
# Uso: bash tests/agentes_fechamento_tela_test.sh

source "$(dirname "${BASH_SOURCE[0]}")/lib.sh"
RAIZ="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
FONTE="$RAIZ/index-integrado.html"
FORM="$(sed -n '/^function LancamentoForm/,/^}/p' "$FONTE")"
FECH="$(sed -n '/^function FechamentoFinanceiro/,/^}/p' "$FONTE")"
VIEW="$(sed -n '/^function AgentesView/,/^}/p' "$FONTE")"
VALID="$(sed -n '/^function validarLancamentoForm/,/^}/p' "$FONTE")"

check "o form lança por lancamento_salvar"          "2" "$(echo "$FORM" | grep -c 'acao: "lancamento_salvar"')"
check "pagamento por peça NÃO manda total/valor_centavos" "0" "$(echo "$FORM" | grep 'tipo: f.tipo, data: f.data, peca' | grep -cE 'valor_centavos|total|valor:')"
check "manda quantidade, valor por peça e pessoa"   "1" "$(echo "$FORM" | grep -c 'peca: f.peca, quantidade: Number(f.quantidade), valor_unitario: f.valor_unitario, pessoa: f.pessoa')"
check "avisa que o total é do servidor"             "1" "$(echo "$FORM" | grep -c 'O total é calculado pelo servidor')"
check "trava duplo clique"                          "1" "$(echo "$FORM" | grep -c 'if (enviando) return;')"
check "valida antes de enviar"                      "1" "$(echo "$FORM" | grep -c 'validarLancamentoForm(f)')"
check "campos com label ligada (id/htmlFor)"        "sim" "$(echo "$FORM" | grep -c 'htmlFor="lanc-' | awk '{print ($1>=7) ? "sim" : "nao"}')"
check "erro do servidor aparece"                    "1" "$(echo "$FORM" | grep -c 'd.erro || d.error || "Não consegui lançar."')"

for frase in "A data tem que ser válida, no formato AAAA-MM-DD." "Diga qual é a peça (até 60 caracteres)." "A quantidade tem que ser um número inteiro de 1 a 1000000." "Informe o valor por peça, maior que zero (ex.: 2,50)." "Dê uma descrição (até 120 caracteres)." "Informe o valor, maior que zero (ex.: 1.234,56)."; do
  # O teto (1000000) vem de uma constante no servidor: compara o começo da frase.
  parte="${frase%%1000000.}"
  check "frase da tela existe no servidor: ${frase:0:40}…" "sim" "$(grep -cF "$parte" "$RAIZ/polaris.php" | awk '{print ($1>=1) ? "sim" : "nao"}')"
  check "e na tela"                                 "1" "$(echo "$VALID" | grep -cF "$frase")"
done

check "fechamento lê fechamento_ver e lancamentos_listar" "2" "$(echo "$FECH" | grep -oE 'acao: "(fechamento_ver|lancamentos_listar)"' | wc -l | tr -d ' ')"
check "remover chama lancamento_remover"            "1" "$(echo "$FECH" | grep -c 'acao: "lancamento_remover"')"
check "fechar chama fechamento_fechar"              "1" "$(echo "$FECH" | grep -c 'acao: "fechamento_fechar"')"
check "o primeiro clique de fechar só pede confirmação" "1" "$(echo "$FECH" | grep 'Fechar este mês' | grep -c 'setConfirmaFechar(true)')"
check "a confirmação diz o resultado"               "1" "$(echo "$FECH" | grep -c 'Confirmar: fechar {mes} com resultado de')"
check "o primeiro clique de remover só pede confirmação" "1" "$(echo "$FECH" | grep -c 'setRemovendo(l.id)')"
check "prejuízo é dito em texto"                    "1" "$(echo "$FECH" | grep -c 'Resultado (prejuízo)')"
check "mostra quem fechou"                          "1" "$(echo "$FECH" | grep -c '"Fechado por " + dados.fechado.por')"
check "avisa que mudou depois do fechamento"        "1" "$(echo "$FECH" | grep -c 'dados.fechado.mudou_desde')"
check "removido fica na lista, riscado e com quem/por quê" "sim" "$(echo "$FECH" | grep -oE 'line-through|Removido por' | wc -l | awk '{print ($1>=3) ? "sim" : "nao"}')"
check "sem permissão de aprovar não fecha"          "1" "$(echo "$FECH" | grep -c 'dados.pode_fechar ?')"
check "fechar mês vazio fica desabilitado"          "1" "$(echo "$FECH" | grep -c 'disabled={f.lancamentos === 0}')"
check "mostra os comprovantes do mês"               "1" "$(echo "$FECH" | grep -c 'comprovante(s) arquivado(s) no mês')"
check "números alinhados (tabular-nums)"            "sim" "$(echo "$FECH" | grep -c 'tabular-nums' | awk '{print ($1>=3) ? "sim" : "nao"}')"
check "erro do servidor aparece"                    "1" "$(echo "$FECH" | grep -c 'role="alert" style={{ color: T.error')"
check "dinheiro só vira texto pelo brlCentavos"     "1" "$(grep -c '^const brlCentavos = (c) => (c / 100).toLocaleString("pt-BR"' "$FONTE")"
check "o mês e a data usam o fuso local (não UTC)"  "0" "$( (echo "$FECH"; echo "$FORM") | grep -c 'toISOString')"
check "o bloco só aparece com Financeiro"           "1" "$(echo "$VIEW" | grep '<FechamentoFinanceiro ' | grep -c 'veFinanceiro &&')"

resumo "Fechamento mensal na Central"
