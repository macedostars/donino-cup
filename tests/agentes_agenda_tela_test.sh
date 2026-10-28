#!/usr/bin/env bash
# Briefing de agenda no painel de Agentes (Central Master).
#
# O que a tela promete e o teste guarda: só LÊ (agenda_ver); nunca mostra o endereço da agenda;
# título/local/descrição dos convites são texto (nada de innerHTML); conflito e "acontecendo
# agora" são ditos em texto; estados sem config / sem briefing dizem o que fazer; o bloco só
# aparece para quem enxerga a Comunicação e recarrega depois de "Rodar agora".
#
# Uso: bash tests/agentes_agenda_tela_test.sh

source "$(dirname "${BASH_SOURCE[0]}")/lib.sh"
RAIZ="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
FONTE="$RAIZ/index-integrado.html"
AG="$(sed -n '/^function BriefingAgenda/,/^}/p' "$FONTE")"
VIEW="$(sed -n '/^function AgentesView/,/^}/p' "$FONTE")"

check "lê por agenda_ver"                          "1" "$(echo "$AG" | grep -c 'acao: "agenda_ver"')"
check "a tela não chama ação de escrita"           "0" "$(echo "$AG" | grep -cE 'acao: "(agentes_salvar|agentes_executar|agentes_status)')"
check "nenhum HTML de convite é injetado"          "0" "$(echo "$AG" | grep -cE 'dangerouslySetInnerHTML|innerHTML')"
check "nenhuma referência à URL da agenda"         "0" "$(echo "$AG" | grep -cE 'ICS_URL.*\{|\.url\b')"
check "mostra o próximo com hora e antecedência"   "1" "$(echo "$AG" | grep -c 'Próximo compromisso ·')"
check "mostra local, participantes e organizador"  "1" "$(echo "$AG" | grep -c 'participante(s)')"
check "mostra as mensagens recentes de quem vai"   "1" "$(echo "$AG" | grep -c 'Mensagens recentes de quem está no compromisso')"
check "conflito dito em texto"                     "1" "$(echo "$AG" | grep -c 'Conflito de horário (')"
check "'acontecendo agora' dito em texto"          "1" "$(echo "$AG" | grep -c 'Acontecendo agora:')"
check "avisos do servidor (recorrência, fuso) aparecem" "1" "$(echo "$AG" | grep -c 'b.avisos.map')"
check "sem config diz o que definir"               "1" "$(echo "$AG" | grep -c 'Defina POLARIS_AGENDA_ICS_URL no config.php')"
check "sem briefing diz o que fazer"               "1" "$(echo "$AG" | grep -c 'Use "Rodar agora" no agente.')"
check "sem compromisso diz isso"                   "1" "$(echo "$AG" | grep -c 'Nenhum compromisso com horário nas próximas')"
check "erro do servidor aparece"                   "1" "$(echo "$AG" | grep -c 'role="alert" style={{ color: T.error')"
check "texto de convite quebra linha"              "sim" "$(echo "$AG" | grep -c 'overflowWrap: "anywhere"' | awk '{print ($1>=5) ? "sim" : "nao"}')"
check "diz quando foi atualizado e o fuso"         "1" "$(echo "$AG" | grep -c 'Atualizado em')"
check "o bloco só aparece com Comunicação"         "1" "$(echo "$VIEW" | grep '<BriefingAgenda ' | grep -c 'veComunicacao &&')"
check "recarrega depois de Rodar agora"            "1" "$(echo "$VIEW" | grep '<BriefingAgenda ' | grep -c 'versao={versaoCaixa}')"

resumo "Briefing de agenda na Central"
