#!/usr/bin/env bash
# Abrir o Polaris não é entrar na última conversa.
#
# Antes, montar o componente (login, volta de biometria, ou só reabrir o
# app) baixava a última conversa e jogava a pessoa dentro dela. Quem abria
# o Polaris pra começar OUTRA coisa caía no meio de um assunto antigo — e
# não havia caminho nenhum, a partir do chat, nem pra lista de conversas
# nem pra começar uma nova: as duas só existiam dentro do painel de menu.
# A conversa era aberta sozinha justamente porque não havia como escolher.
#
# Uso: bash tests/conversas_test.sh

source "$(dirname "${BASH_SOURCE[0]}")/lib.sh"
RAIZ="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
FONTE="$RAIZ/index-integrado.html"

echo "=== A última conversa não é aberta sozinha ==="
# O efeito que fazia isso chamava 'ver_conversa' ao montar. O que sobrou lê
# id e título do armazenamento local — sem rede — e só isso.
check "não busca a conversa ao montar" "0" \
  "$(grep -A6 'const \[ultimaConversa, setUltimaConversa\] = useState(null);' "$FONTE" | grep -c 'acao: "ver_conversa"')"
check "só lê o que já está guardado"   "1" \
  "$(grep -A4 'const \[ultimaConversa, setUltimaConversa\] = useState(null);' "$FONTE" | grep -c 'localStorage.getItem(conversaAtivaKey(token))')"
check "e carrega quando a pessoa pede" "1" "$(grep -c 'const continuarUltimaConversa = useCallback' "$FONTE")"

echo ""
echo "=== O título fica guardado junto do id ==="
# Sem o título, oferecer "continuar" exigiria baixar a conversa inteira —
# que é exatamente o que se queria parar de fazer.
check "existe chave pro título"     "1" "$(grep -c 'function conversaAtivaTituloKey(token)' "$FONTE")"
check "um ajudante grava os dois"   "1" "$(grep -c 'function lembrarConversaAtiva(token, id, titulo)' "$FONTE")"
check "abrir uma conversa lembra"   "1" "$(grep -c 'lembrarConversaAtiva(token, conversa.id, conversa.titulo)' "$FONTE")"
check "nova conversa esquece"       "1" "$(grep -A4 'const novaConversa = useCallback' "$FONTE" | grep -c 'lembrarConversaAtiva(token, null)')"

echo ""
echo "=== Do chat dá pra voltar, num toque ==="
check "convite pra continuar"       "1" "$(grep -c 'Continuar a última conversa' "$FONTE")"
check "mostra o nome da conversa"   "1" "$(grep -c 'Continuar: \${ultimaConversa.titulo}' "$FONTE")"
check "atalho pra lista completa"   "1" "$(grep -c 'Conversas anteriores' "$FONTE")"
check "o atalho abre a tela certa"  "1" "$(grep -c 'setVistaAoAbrirPainel("conversas"); setShowPainel(true);' "$FONTE")"
# Sem conversa anterior o convite não aparece — botão que não leva a lugar
# nenhum é pior que botão nenhum.
check "convite só se houver conversa" "1" "$(grep -c '{ultimaConversa && (' "$FONTE")"

echo ""
echo "=== Renomear conversa, como no Claude ==="
check "a tela tem o modo de edição"  "1" "$(grep -c 'const \[renomeandoId, setRenomeandoId\]' "$FONTE")"
check "salva com Enter"              "1" "$(grep -c 'if (e.key === "Enter") salvarTitulo(c.id)' "$FONTE")"
check "cancela com Esc"              "1" "$(grep -c 'if (e.key === "Escape") cancelarRenomear()' "$FONTE")"
# Trocar só a linha mexida preserva a busca em andamento e a rolagem.
check "não recarrega a lista toda"   "1" "$(grep -c 'setConversas((atuais) => atuais.map' "$FONTE")"
# O ícone é só "✎": sem aria-label, um leitor de tela anuncia o botão sem
# dizer o que ele faz nem de qual conversa.
check "o lápis tem nome pra leitor de tela" "1" "$(grep -c 'aria-label={.Renomear ' "$FONTE")"

echo ""
echo "=== E o backend só deixa renomear o que é seu ==="
subir_polaris 8854 || { echo "FALHA: fixture não subiu"; exit 1; }
trap derrubar_polaris EXIT
check "a ação existe" "1" "$(grep -c "=== 'renomear_conversa'" "$RAIZ/polaris.php")"
# O WHERE leva usuario_slug junto com o id: só o id deixaria alguém
# renomear conversa alheia mandando um id adivinhado.
check "o UPDATE filtra pelo dono" "1" \
  "$(grep -c "UPDATE conversas SET titulo = :titulo WHERE conversa_id = :id AND usuario_slug = :slug" "$RAIZ/polaris.php")"
check "recusa título vazio" "O título não pode ficar vazio." \
  "$(polaris_post TOKEN_COMUM '{"acao":"renomear_conversa","id":"x","titulo":"   "}' | campo erro)"
check "recusa sem id"       "Informe qual conversa." \
  "$(polaris_post TOKEN_COMUM '{"acao":"renomear_conversa","id":"","titulo":"nome"}' | campo erro)"
# Título gigante é cortado, não recusado: quem colou um parágrafo quis um
# título, não um erro.
check "corta título longo em vez de recusar" "1" \
  "$(grep -A2 'if (mb_strlen($tituloNovoConversa) > 120)' "$RAIZ/polaris.php" | grep -c 'mb_substr')"
check "renomear vai pra auditoria" "1" \
  "$(grep -c "polaris_registrar_auditoria(\$currentUserSlug, 'conversa_renomeada'" "$RAIZ/polaris.php")"

resumo "Conversas: início limpo e renomear"
