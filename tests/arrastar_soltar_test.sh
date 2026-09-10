#!/usr/bin/env bash
# Soltar um arquivo na página não pode derrubar o aplicativo.
#
# Relato do dono: "se eu apertar no mouse e colar sai tudo na aba de URL".
# É o padrão do navegador, e o aplicativo não tinha UM ouvinte de drop —
# nem um. Sem ninguém tratando o evento, soltar imagem ou texto em
# qualquer ponto da página faz o navegador NAVEGAR pro que foi solto: a
# aba vira o arquivo e a sessão inteira se perde — conversa aberta, tela
# em que a pessoa estava, tudo. Basta um arrasto sem querer, e num app de
# conversa arrastar imagem é gesto natural.
#
# Uso: bash tests/arrastar_soltar_test.sh

source "$(dirname "${BASH_SOURCE[0]}")/lib.sh"
RAIZ="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
FONTE="$RAIZ/index-integrado.html"

echo "=== Os quatro eventos são tratados na JANELA ==="
# Na janela, não num canto da tela: o objetivo é cobrir a página inteira,
# inclusive as bordas e as telas que não têm campo de anexo.
for ev in dragenter dragleave dragover drop; do
  check "escuta $ev na janela" "1" "$(grep -c "window.addEventListener(\"$ev\"" "$FONTE")"
  check "e desliga ao sair"    "1" "$(grep -c "window.removeEventListener(\"$ev\"" "$FONTE")"
done

echo ""
echo "=== dragover também precisa de preventDefault ==="
# Sem ele o navegador nem dispara o drop — e volta a navegar. É o erro
# clássico de quem trata só o drop e acha que resolveu.
check "aoPassar previne o padrão" "1" "$(grep -c 'const aoPassar = (e) => { e.preventDefault(); };' "$FONTE")"
check "aoSoltar previne o padrão" "1" "$(grep -A1 'const aoSoltar = (e) => {' "$FONTE" | grep -c 'e.preventDefault();')"

echo ""
echo "=== O que é solto vai pra onde serve ==="
check "imagem vira anexo da conversa" "1" "$(grep -c 'if (imagem) { aceitarArquivoImagem(imagem); return; }' "$FONTE")"
check "texto cai no campo da mensagem" "1" "$(grep -c 'if (texto) setTextInput' "$FONTE")"
check "arquivo que não é imagem avisa"  "1" "$(grep -A2 'if (dt.files && dt.files.length)' "$FONTE" | grep -c 'Só é possível enviar arquivos de imagem')"

echo ""
echo "=== O seletor de arquivo e o arrastar-soltar compartilham o caminho ==="
# Antes, a leitura do arquivo vivia dentro do onChange do <input file> e
# não tinha como ser reaproveitada. Duas cópias divergiriam.
check "existe uma função só"        "1" "$(grep -c 'const aceitarArquivoImagem = (file) =>' "$FONTE")"
check "o seletor usa ela"           "1" "$(grep -A3 'const handleFileSelect = (e) =>' "$FONTE" | grep -c 'aceitarArquivoImagem(file)')"

echo ""
echo "=== E a pessoa vê que pode soltar ==="
check "existe o estado do arrasto"  "1" "$(grep -c 'const \[arrastandoArquivo, setArrastandoArquivo\]' "$FONTE")"
check "e a dica na tela"            "1" "$(grep -c '{arrastandoArquivo && (' "$FONTE")"
check "a dica não rouba o evento"   "1" "$(grep -A2 '{arrastandoArquivo && (' "$FONTE" | grep -c 'pointerEvents: "none"')"

echo ""
echo "=== Chegou no compilado ==="
check "o index.html tem o ouvinte" "sim" "$(grep -q 'dragenter' "$RAIZ/index.html" && echo sim || echo nao)"

resumo "Arrastar e soltar"
