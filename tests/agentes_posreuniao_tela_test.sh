#!/usr/bin/env bash
# Pós-reunião no painel de Agentes (Central Master).
#
# O que a tela promete e o teste guarda: manda só título, data e anotações; as frases de validação
# são as do servidor; avisa que nada sai do Polaris e que as anotações vão para a IA; registro
# pendente mostra a causa e deixa tentar de novo (as anotações não se perdem); tarefas marcam com
# caixa de seleção e dizem quem fez; só o Master vê "Apagar" e ele pede confirmação; o resumo e as
# tarefas são texto (nada de innerHTML).
#
# Uso: bash tests/agentes_posreuniao_tela_test.sh

source "$(dirname "${BASH_SOURCE[0]}")/lib.sh"
RAIZ="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
FONTE="$RAIZ/index-integrado.html"
POS="$(sed -n '/^function PosReuniao/,/^}/p' "$FONTE")"
VIEW="$(sed -n '/^function AgentesView/,/^}/p' "$FONTE")"

check "registra por reuniao_registrar"             "1" "$(echo "$POS" | grep -c 'acao: "reuniao_registrar"')"
check "manda só título, data e anotações"          "1" "$(echo "$POS" | grep 'reuniao_registrar' | grep -c '{ acao: "reuniao_registrar", titulo, data, notas }')"
check "lê por reunioes_listar"                     "1" "$(echo "$POS" | grep -c 'acao: "reunioes_listar"')"
check "tentar de novo por reuniao_reprocessar"     "1" "$(echo "$POS" | grep -c 'acao: "reuniao_reprocessar"')"
check "marca tarefa por reuniao_tarefa_marcar"     "1" "$(echo "$POS" | grep -c 'acao: "reuniao_tarefa_marcar"')"
check "apagar por reuniao_apagar"                  "1" "$(echo "$POS" | grep -c 'acao: "reuniao_apagar"')"
check "trava duplo clique"                         "1" "$(echo "$POS" | grep -c 'if (enviando) return;')"
check "frase de título igual à do servidor"        "2" "$( (echo "$POS" | grep -c 'Dê um título à reunião (até 120 caracteres).'; grep -c 'Dê um título à reunião (até 120 caracteres).' "$RAIZ/polaris.php") | paste -sd+ | bc)"
check "frase de anotações igual à do servidor"     "2" "$( (echo "$POS" | grep -c 'As anotações têm que ter de 20 a 8000 caracteres.'; grep -c "As anotações têm que ter de ' . REUNIAO_NOTAS_MIN . ' a ' . REUNIAO_NOTAS_MAX . ' caracteres." "$RAIZ/polaris.php") | paste -sd+ | bc)"
check "diz que nada sai do Polaris"               "1" "$(echo "$POS" | grep -c 'nada é enviado nem agendado fora do Polaris')"
check "diz que as anotações vão para a IA"         "1" "$(echo "$POS" | grep -c 'As anotações vão para a API da Anthropic')"
check "pendente mostra a causa e as anotações guardadas" "1" "$(echo "$POS" | grep -c 'estão guardadas')"
check "o aviso de falha diz que as anotações ficaram guardadas" "1" "$(echo "$POS" | grep -c 'As anotações ficaram guardadas, mas o registro ainda não foi gerado')"
check "tarefa é caixa de seleção com rótulo"       "1" "$(echo "$POS" | grep -c 'type="checkbox" checked={t.feita}')"
check "diz quem fez a tarefa"                      "1" "$(echo "$POS" | grep -c 'feita por')"
check "Apagar só para quem pode"                   "1" "$(echo "$POS" | grep -c 'dados.pode_apagar &&')"
check "Apagar pede confirmação"                    "1" "$(echo "$POS" | grep -c 'Confirmar: apagar registro e anotações')"
check "nenhum HTML gerado pela IA é injetado"      "0" "$(echo "$POS" | grep -cE 'dangerouslySetInnerHTML|innerHTML')"
check "campos com label ligada"                    "sim" "$(echo "$POS" | grep -c 'htmlFor="reuniao-' | awk '{print ($1>=3) ? "sim" : "nao"}')"
check "o bloco só aparece com Comunicação"         "1" "$(echo "$VIEW" | grep '<PosReuniao ' | grep -c 'veComunicacao &&')"
check "recarrega depois de Rodar agora"            "1" "$(echo "$VIEW" | grep '<PosReuniao ' | grep -c 'versao={versaoCaixa}')"

resumo "Pós-reunião na Central"
