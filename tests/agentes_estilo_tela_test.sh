#!/usr/bin/env bash
# "Responder no meu estilo" e "Meu estilo" no painel de Agentes (Central Master).
#
# O que a tela promete e o teste guarda: o botão manda só o id da mensagem (nunca destino nem
# canal); some em spam e em rascunho já decidido; avisa que NADA foi enviado; mostra os avisos
# (link/valor novo) e os erros do servidor; apagar o estilo exige confirmação e só aparece para
# quem pode; e cada bloco só aparece para quem enxerga o departamento dele.
#
# Uso: bash tests/agentes_estilo_tela_test.sh

source "$(dirname "${BASH_SOURCE[0]}")/lib.sh"
RAIZ="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
FONTE="$RAIZ/index-integrado.html"
CAIXA="$(sed -n '/^function CaixaTriagem/,/^}/p' "$FONTE")"
ESTILO="$(sed -n '/^function EstiloAgentes/,/^}/p' "$FONTE")"
VIEW="$(sed -n '/^function AgentesView/,/^}/p' "$FONTE")"

check "o botão chama rascunho_estilo_gerar"        "1" "$(echo "$CAIXA" | grep -c 'acao: "rascunho_estilo_gerar"')"
check "manda só o id da mensagem"                  "1" "$(echo "$CAIXA" | grep 'rascunho_estilo_gerar' | grep -c 'item_id: it.id })')"
check "não manda destino nem canal"                "0" "$(echo "$CAIXA" | grep 'rascunho_estilo_gerar' | grep -cE 'destino|canal:|para:')"
check "o botão some em spam"                       "1" "$(echo "$CAIXA" | grep -c 'it.categoria !== "spam"')"
check "e em rascunho já decidido (só pendente)"    "1" "$(echo "$CAIXA" | grep -c 'it.rascunho.status === "pendente"')"
check "trava duplo clique"                         "1" "$(echo "$CAIXA" | grep -c 'if (gerando) return;')"
check "diz 'Escrevendo…' enquanto espera"          "1" "$(echo "$CAIXA" | grep -c 'Escrevendo…')"
check "refazer quando já é do estilo"              "1" "$(echo "$CAIXA" | grep -c 'Refazer no meu estilo')"
check "diz que NADA foi enviado"                   "1" "$(echo "$CAIXA" | grep -c 'nada foi enviado')"
check "mostra os avisos do servidor"               "1" "$(echo "$CAIXA" | grep -c 'retorno\[it.id\].avisos.map')"
check "mostra o erro do servidor (não engole)"     "1" "$(echo "$CAIXA" | grep -c 'retorno\[it.id\].erro')"
check "gerar recarrega as aprovações"              "1" "$(echo "$CAIXA" | grep -c 'if (d.ok && onMudou) onMudou();')"
check "a caixa continua sem ação de envio"         "0" "$(echo "$CAIXA" | grep -cE 'acao: "(enviar|aprovacao_decidir|whatsapp_enviar|gmail_enviar)')"

check "meu estilo lê estilo_ver"                   "1" "$(echo "$ESTILO" | grep -c 'acao: "estilo_ver"')"
check "esquecer chama estilo_esquecer"             "1" "$(echo "$ESTILO" | grep -c 'acao: "estilo_esquecer"')"
check "esquecer só para quem pode"                 "1" "$(echo "$ESTILO" | grep -c 'dados.pode_esquecer &&')"
check "esquecer pede confirmação com o número"     "1" "$(echo "$ESTILO" | grep -c 'Confirmar: apagar os {dados.total} exemplos')"
check "o primeiro clique não apaga"                "1" "$(echo "$ESTILO" | grep 'Esquecer tudo' | grep -c 'setConfirmando(true)')"
check "explica que o texto vai para a IA"          "1" "$(echo "$ESTILO" | grep -c 'vão para a IA')"
check "estado vazio diz o que fazer"               "1" "$(echo "$ESTILO" | grep -c 'Ainda não há exemplos')"
check "erro do servidor aparece"                   "1" "$(echo "$ESTILO" | grep -c 'role="alert"')"
check "texto dos exemplos quebra linha"            "1" "$(echo "$ESTILO" | grep -c 'overflowWrap: "anywhere"')"

check "a caixa só aparece para quem vê Comunicação" "1" "$(echo "$VIEW" | grep '<CaixaTriagem ' | grep -c 'veComunicacao &&')"
check "o estilo também"                            "1" "$(echo "$VIEW" | grep '<EstiloAgentes ' | grep -c 'veComunicacao &&')"
check "piloto e vigia só para quem vê Produção"    "1" "$(echo "$VIEW" | grep -c '{veProducao && (')"
check "a visibilidade vem dos departamentos que o servidor devolveu" "1" "$(echo "$VIEW" | grep -c 'dados.departamentos.some((d) => d.chave === k)')"

resumo "Responder no meu estilo na Central"
