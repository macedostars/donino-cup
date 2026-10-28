#!/usr/bin/env bash
# Aprovações, Permissões e Atividade no painel de Agentes (Central Master).
#
# O que a tela promete e o teste guarda: o envio só acontece pelo botão de
# confirmar (segundo passo, com o destinatário escrito); a tela manda só o
# id, a decisão e o TEXTO (nunca destino nem canal); quem não pode aprovar
# não vê textarea nem botões; permissões só aparecem para o Master.
#
# Uso: bash tests/agentes_aprovacao_tela_test.sh

source "$(dirname "${BASH_SOURCE[0]}")/lib.sh"
RAIZ="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
FONTE="$RAIZ/index-integrado.html"
APR="$(sed -n '/^function AprovacoesAgentes/,/^}/p' "$FONTE")"
PERM="$(sed -n '/^function PermissoesAgentes/,/^}/p' "$FONTE")"
ATIV="$(sed -n '/^function AtividadeAgentes/,/^}/p' "$FONTE")"
VIEW="$(sed -n '/^function AgentesView/,/^}/p' "$FONTE")"

check "aprovações lê aprovacoes_listar"           "1" "$(echo "$APR" | grep -c 'acao: "aprovacoes_listar"')"
check "decisão chama aprovacao_decidir"           "1" "$(echo "$APR" | grep -c 'acao: "aprovacao_decidir"')"
check "a tela não manda destino nem canal"        "0" "$(echo "$APR" | grep -cE 'corpo\.(destino|canal|para|telefone|email)|destino:|canal:')"
check "só manda id, decisão, texto e motivo"      "1" "$(echo "$APR" | grep -c 'corpo.texto = \|corpo.motivo = ' | awk '{print ($1>=1) ? 1 : 0}')"
check "envio em dois passos (confirmando)"        "1" "$(echo "$APR" | grep -c 'confirmando === a.id ?')"
check "o botão final escreve o destinatário"      "1" "$(echo "$APR" | grep -c 'Confirmar envio para " + a.destino_mascarado')"
check "o primeiro clique não chama o servidor"    "1" "$(echo "$APR" | grep 'Aprovar e enviar' | grep -c 'setConfirmando(a.id)')"
check "trava duplo clique (enviando)"             "1" "$(echo "$APR" | grep -c 'if (enviando) return;')"
check "texto vazio não passa"                     "1" "$(echo "$APR" | grep -c 'O texto não pode ficar vazio.')"
check "textarea limita 1500 caracteres"           "1" "$(echo "$APR" | grep -c 'maxLength={1500}')"
check "sem permissão de aprovar: sem textarea"    "1" "$(echo "$APR" | grep -c 'aberta && dados.pode_aprovar ? (')"
check "sem permissão de aprovar: sem botões"      "1" "$(echo "$APR" | grep -c '{aberta && dados.pode_aprovar && (')"
check "avisa que só pode ver"                     "1" "$(echo "$APR" | grep -c 'Você pode ver, mas não aprovar.')"
check "falha mostra erro e permite tentar de novo" "1" "$(echo "$APR" | grep -c 'Tentar de novo')"
check "erro do servidor aparece (não engole)"     "1" "$(echo "$APR" | grep -c 'role="alert"' | awk '{print ($1>=1) ? 1 : 0}')"
check "texto de terceiros quebra linha"           "sim" "$(echo "$APR" | grep -c 'overflowWrap: "anywhere"' | awk '{print ($1>=3) ? "sim" : "nao"}')"
check "recusar manda o motivo"                    "1" "$(echo "$APR" | grep -c 'corpo.motivo = motivos')"
check "recarrega a lista depois de decidir"       "1" "$(echo "$APR" | grep -c 'await carregar();')"
check "filtros: aguardando, enviadas, recusadas, todas" "4" "$(echo "$APR" | grep -oE '\["(pendente|enviada|recusada|todas)", "' | wc -l | tr -d ' ')"

check "permissões lê agentes_permissoes_ver"      "1" "$(echo "$PERM" | grep -c 'acao: "agentes_permissoes_ver"')"
check "permissões salva por agentes_permissoes_salvar" "1" "$(echo "$PERM" | grep -c 'acao: "agentes_permissoes_salvar"')"
check "aprovar exige ao menos um departamento"    "1" "$(echo "$PERM" | grep -c 'pode_aprovar: a.pode_aprovar && a.departamentos.length > 0')"
check "um checkbox por departamento"              "1" "$(echo "$PERM" | grep -c 'Object.keys(dados.departamentos).map')"
check "checkbox de aprovar existe"                "1" "$(echo "$PERM" | grep -c 'Pode aprovar o que os agentes pedem')"

check "atividade lê agentes_atividade"            "1" "$(echo "$ATIV" | grep -c 'acao: "agentes_atividade"')"
check "atividade tem estado vazio"                "1" "$(echo "$ATIV" | grep -c 'Nada registrado ainda.')"

check "o painel mostra as aprovações"             "1" "$(echo "$VIEW" | grep -c '<AprovacoesAgentes ')"
check "o painel mostra a atividade"               "1" "$(echo "$VIEW" | grep -c '<AtividadeAgentes ')"
check "permissões só para o Master"               "1" "$(echo "$VIEW" | grep '<PermissoesAgentes ' | grep -c 'dados.acesso.master &&')"
check "decidir recarrega a caixa de triagem"      "1" "$(echo "$VIEW" | grep '<AprovacoesAgentes ' | grep -c 'setVersaoCaixa((v) =>')"

resumo "Aprovações e permissões na Central"
