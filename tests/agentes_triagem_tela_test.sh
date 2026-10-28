#!/usr/bin/env bash
# Caixa de triagem e "Rodar agora" no painel de Agentes (Central Master).
#
# O que a tela promete e o teste guarda: ela só LÊ a triagem e manda rodar;
# rascunho aparece "não enviado"; o que a regra não soube classificar aparece
# "A confirmar"; "Rodar agora" só existe para agente com executor; e a caixa
# não chama nenhuma ação de envio.
#
# Uso: bash tests/agentes_triagem_tela_test.sh

source "$(dirname "${BASH_SOURCE[0]}")/lib.sh"
RAIZ="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
FONTE="$RAIZ/index-integrado.html"
CAIXA="$(sed -n '/^function CaixaTriagem/,/^}/p' "$FONTE")"
VIEW="$(sed -n '/^function AgentesView/,/^}/p' "$FONTE")"

check "a caixa chama triagem_listar"             "1" "$(echo "$CAIXA" | grep -c 'acao: "triagem_listar"')"
check "o painel chama agentes_executar"          "1" "$(echo "$VIEW" | grep -c 'acao: "agentes_executar"')"
check "a caixa está dentro do painel de agentes" "1" "$(echo "$VIEW" | grep -c '<CaixaTriagem ')"
check "Rodar agora só aparece com executor"      "1" "$(echo "$VIEW" | grep 'Rodar agora' | grep -c 'a.implementado &&')"
check "rodar de novo recarrega a caixa"          "1" "$(echo "$VIEW" | grep -c '^    setVersaoCaixa((v) => v + 1);')"
check "a caixa lê o erro do servidor (não engole)" "1" "$(echo "$CAIXA" | grep -c '.then(polarisJson)')"
check "o rascunho diz que NÃO foi enviado"       "1" "$(echo "$CAIXA" | grep -c 'Rascunho aguardando aprovação · não enviado')"
check "o que a regra não soube vem como 'A confirmar'" "1" "$(echo "$CAIXA" | grep -c 'A confirmar')"
check "urgente é sinalizado"                     "1" "$(echo "$CAIXA" | grep -c '>Urgente<')"
check "a caixa não chama nenhuma ação de envio"  "0" "$(echo "$CAIXA" | grep -cE 'acao: "(enviar|whatsapp_enviar|gmail_enviar|openwa|admin_openwa)')"
check "a caixa não tem botão que envie"          "0" "$(echo "$CAIXA" | grep -ciE '<button[^>]*>(Enviar|Aprovar)')"
check "filtros por canal: e-mail e WhatsApp"     "2" "$(echo "$CAIXA" | grep -oE '\["(email|whatsapp)", "(E-mail|WhatsApp)"\]' | wc -l | tr -d ' ')"
check "texto de terceiros quebra linha (não estoura a tela)" "sim" "$(echo "$CAIXA" | grep -c 'overflowWrap: "anywhere"' | awk '{print ($1>=3) ? "sim" : "nao"}')"
check "explica que a separação é por regras, sem IA" "1" "$(echo "$CAIXA" | grep -c 'sem IA')"

resumo "Caixa de triagem na Central"
