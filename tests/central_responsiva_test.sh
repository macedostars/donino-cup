#!/usr/bin/env bash
# A Central Master no celular.
#
# A barra lateral da Central tinha 236px FIXOS em estilo inline. Num celular
# de 390px sobravam ~130px para o conteúdo: as abas novas (Mart, Extrato,
# Moderação) viravam uma coluna de texto quebrado de uma palavra por linha.
# Estilo inline não responde a @media, então o conserto segue a regra do
# arquivo (ver o comentário "ESTRUTURA" no <style>): LAYOUT em classe com
# @media, COR continua inline por causa do tema.
#
# Cobre: o layout mora em classes; abaixo de 760px a barra vira uma faixa
# horizontal rolável no topo e o conteúdo ocupa a largura toda; o computador
# não muda; e nenhuma dimensão de layout voltou para o estilo inline.
#
# Uso: bash tests/central_responsiva_test.sh

source "$(dirname "${BASH_SOURCE[0]}")/lib.sh"
RAIZ="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
FONTE="$RAIZ/index-integrado.html"
VIEW="$(sed -n '/^function CentralMasterView/,/^}/p' "$FONTE")"
CSS="$(sed -n '/<style>/,/<\/style>/p' "$FONTE")"
bloco() { echo "$CSS" | awk -v sel="$1" 'index($0, sel) && /\{/ {f=1} f {print} f && /\}/ {exit}'; }
mobile() { echo "$CSS" | awk '/@media \(max-width: 760px\)/ {f=1} f {print} f && /^  }$/ {exit}'; }

echo "=== O layout mora em classes ==="
check "o contêiner usa a classe"          "1" "$(echo "$VIEW" | grep -c 'className="polaris-central"')"
check "a barra lateral usa a classe"      "1" "$(echo "$VIEW" | grep -c 'className="polaris-central-nav"')"
check "o conteúdo usa a classe"           "1" "$(echo "$VIEW" | grep -c 'className="polaris-central-main"')"
check "a marca usa a classe"              "1" "$(echo "$VIEW" | grep -c 'className="polaris-central-marca"')"
check "a barra não fixa largura no inline" "0" "$(echo "$VIEW" | grep '<nav' | grep -c 'width: 236')"
check "o conteúdo não fixa padding no inline" "0" "$(echo "$VIEW" | grep '<main' | grep -c 'padding:')"
check "o contêiner não fixa flex no inline" "0" "$(echo "$VIEW" | grep 'polaris-central"' | grep -c 'display: "flex"')"

echo ""
echo "=== No computador continua como era ==="
check "a barra tem 236px de largura"      "1" "$(bloco '.polaris-central-nav {' | grep -c 'width: 236px')"
check "a barra é uma coluna"              "1" "$(bloco '.polaris-central-nav {' | grep -c 'flex-direction: column')"
check "a divisória fica à direita"        "1" "$(bloco '.polaris-central-nav {' | grep -c 'border-width: 0 1px 0 0')"
check "o conteúdo tem o padding de antes" "1" "$(bloco '.polaris-central-main {' | grep -c 'padding: 26px 32px')"

echo ""
echo "=== No celular (até 760px) ==="
M="$(mobile)"
check "existe a regra para telas estreitas" "sim" "$([ -n "$M" ] && echo sim || echo nao)"
check "o contêiner empilha"               "1" "$(echo "$M" | grep -c 'flex-direction: column')"
check "a barra vira uma linha rolável"    "1" "$(echo "$M" | grep -c 'overflow-x: auto')"
check "a barra ocupa a largura toda"      "1" "$(echo "$M" | grep -c 'width: auto')"
check "a divisória passa para baixo"      "1" "$(echo "$M" | grep -c 'border-width: 0 0 1px 0')"
check "as abas não quebram de linha"      "1" "$(echo "$M" | grep -c 'white-space: nowrap')"
check "as abas não encolhem"              "1" "$(echo "$M" | grep -c 'flex-shrink: 0')"
check "o conteúdo usa menos padding"      "1" "$(echo "$M" | grep -c 'padding: 18px 16px')"
check "a marca sai da faixa (as abas ganham o espaço)" "1" "$(echo "$M" | grep -A0 'polaris-central-marca' | grep -c 'display: none')"

echo ""
echo "=== A pessoa vê em qual aba está ==="
check "a aba aberta se declara (aria-current)" "1" "$(echo "$VIEW" | grep -c 'aria-current={ativa ? "page" : undefined}')"
check "a aba aberta é levada para a vista"    "1" "$(echo "$VIEW" | grep -c 'scrollIntoView({ block: "nearest", inline: "center" })')"
check "e isso reage à troca de aba"           "1" "$(echo "$VIEW" | grep -c '}, \[abaAtiva\]);')"

echo ""
echo "=== A cor continua inline (muda com o tema) ==="
check "a divisória pega a cor do tema"    "1" "$(echo "$VIEW" | grep '<nav' | grep -c 'borderColor: T.border')"

resumo "Central Master no celular"
