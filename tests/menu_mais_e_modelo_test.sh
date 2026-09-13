#!/usr/bin/env bash
# O "+" do chat e o nome do modelo — dois pedidos do dono, mesma lição.
#
# 1. "o certo seria colocar [Meus arquivos] na onde tem o + encima de
#    câmera e fotos". Estava no menu lateral, grupo Conversar: três
#    toques longe de onde a mão está quando a pessoa pensa em anexar.
#    Anexar é gesto do chat, e no chat o gesto de anexar é o "+".
#
# 2. "quero um modelo de ia com o nome do Polaris como padrão". A tela
#    mostrava "Claude (padrão)". O valor no fio continua 'claude' —
#    é o que o polaris.php roteia (bloco MODELO ALTERNATIVO). Renomear
#    o valor quebraria o backend sem ganhar nada. Nome na tela e valor
#    no fio são coisas diferentes, e esta suíte guarda as duas.
#
# A ARMADILHA QUE OS DOIS COMPARTILHAM: abrir a tela certa não é a mesma
# coisa que a tela ter conteúdo. setVista("meusarquivos") troca a tela;
# quem BUSCA os arquivos é carregarMeusArquivos(). O caso "voz" já tinha
# caído nessa exata pedra e deixado o comentário escrito no código —
# provado num navegador de verdade: sem o carregador, a tela abre com o
# cabeçalho certo e a lista vazia.
#
# Uso: bash tests/menu_mais_e_modelo_test.sh

source "$(dirname "${BASH_SOURCE[0]}")/lib.sh"
RAIZ="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
FONTE="$RAIZ/index-integrado.html"

echo "=== Meus arquivos mora no \"+\", junto de Câmera / Fotos ==="
check "o item está no menu do +"                    "1" \
  "$(grep -c 'IconBaixar color={T.textIcon} /> Meus arquivos' "$FONTE")"
# Ordem, não distância: contar linhas quebra assim que alguém escreve um
# comentário no meio. O que o dono pediu foi a POSIÇÃO — depois de
# Câmera/Fotos, antes do resto.
check "vem depois de Câmera / Fotos"                "1" \
  "$(test "$(grep -n '/> Câmera / Fotos' "$FONTE" | cut -d: -f1)" \
       -lt "$(grep -n '/> Meus arquivos' "$FONTE" | cut -d: -f1)" && echo 1 || echo 0)"
check "e antes de Conectores"                       "1" \
  "$(test "$(grep -n '/> Meus arquivos' "$FONTE" | cut -d: -f1)" \
       -lt "$(grep -n '/> Conectores ' "$FONTE" | head -1 | cut -d: -f1)" && echo 1 || echo 0)"
check "abre a tela reusando vistaAoAbrirPainel"     "1" \
  "$(grep -c 'setVistaAoAbrirPainel("meusarquivos"); setShowPainel(true)' "$FONTE")"
# A trava que importa: sem esta linha a tela abre vazia.
check "e CARREGA a lista ao abrir pelo atalho"      "1" \
  "$(grep -c 'if (vistaInicial === "meusarquivos") carregarMeusArquivos();' "$FONTE")"
check "o carregador é declarado antes do efeito"    "1" \
  "$(test "$(grep -n 'const carregarMeusArquivos' "$FONTE" | cut -d: -f1)" \
       -lt "$(grep -n 'vistaInicial === "meusarquivos"' "$FONTE" | cut -d: -f1)" && echo 1 || echo 0)"

echo ""
echo "=== O padrão se chama Polaris na tela, 'claude' no fio ==="
check "existe UMA lista servindo rótulo e menu"     "1" \
  "$(grep -c 'const MODELOS_IA_UI = \[' "$FONTE")"
check "o padrão aparece como Polaris"               "1" \
  "$(grep -c '\["claude", "Polaris",' "$FONTE")"
check "nenhum 'Claude' sobrou na escolha de modelo" "0" \
  "$(grep -c '"Claude (padrão)"' "$FONTE")"
# Esta é a trava de não-quebrar: o backend roteia pelo VALOR.
check "o valor mandado ao backend continua claude"  "1" \
  "$(grep -c 'useState("claude")' "$FONTE")"
check "o polaris.php ainda espera 'claude'"         "1" \
  "$(grep -c "modeloIaEscolhido = \$body\['modelo_ia'\] ?? 'claude'" "$RAIZ/polaris.php")"
check "o rótulo do botão lê da mesma lista"         "1" \
  "$(grep -c '{nomeModeloIa(modeloIaAtivo)}' "$FONTE")"

resumo "Menu + e nome do modelo"
