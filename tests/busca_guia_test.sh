#!/usr/bin/env bash
# Busca de comando (Ctrl+K) e o Guia completo — e o vínculo entre os dois.
#
# A busca não tem lista própria: ela recebe o MESMO array que o painel usa
# pra desenhar os grupos, já filtrado por permissão. É o ponto inteiro do
# desenho, e é o que esta suíte guarda. Duas listas separadas divergem —
# nesta sessão isso aconteceu três vezes, em formas diferentes.
#
# O guia é o outro lado: ele descreve os grupos por nome. Se alguém
# renomear um grupo no app e não no guia, o guia passa a mentir em
# silêncio, que é exatamente como a Central de Monitoramento ficou meses
# invisível. Por isso os nomes são conferidos um a um.
#
# Estático de propósito: a pergunta é de estrutura e de coerência entre
# dois arquivos, não de comportamento em servidor.
#
# Uso: bash tests/busca_guia_test.sh

source "$(dirname "${BASH_SOURCE[0]}")/lib.sh"
ROOT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
cd "$ROOT_DIR" || exit 1

FONTE="index-integrado.html"
GUIA="guias/app-guia-completo.html"

echo "=== A busca usa a lista do painel, não uma cópia ==="
check "a paleta existe" "sim" "$(grep -q 'function PaletaComandos' "$FONTE" && echo sim || echo nao)"
# A linha que importa: `itens` é o array já filtrado por permissão que o
# painel usa. Se um dia isso virar uma lista literal aqui dentro, some.
check "recebe itens={itens}, o array do painel" "sim" "$(grep -q 'PaletaComandos T={T} itens={itens}' "$FONTE" && echo sim || echo nao)"
check "e os grupos, pra mostrar onde a coisa mora" "sim" "$(grep -q 'grupos={GRUPOS}' "$FONTE" && echo sim || echo nao)"
check "não monta lista própria de destinos" "0" "$(grep -c 'const DESTINOS\|const ITENS_BUSCA\|listaDeComandos' "$FONTE")"

echo
echo "=== Acento não pode atrapalhar quem digita rápido ==="
# "cobranca" tem que achar "Cobranças" e "acao" tem que achar "Ações".
check "normaliza acentos" "sim" "$(grep -q 'normalize("NFD")' "$FONTE" && echo sim || echo nao)"
# A forma literal dos combinantes são caracteres invisíveis no arquivo —
# qualquer ferramenta de texto pode comê-los sem ninguém ver.
# O comentário ao lado também cita a faixa, então conto só a linha do regex.
check "com escape explícito, não caractere invisível" "1" "$(grep -c 'replace(/\[.u0300-.u036f\]/g' "$FONTE")"

echo
echo "=== O atalho funciona com o painel fechado ==="
# O painel só existe no DOM quando aberto. Se o atalho morasse dentro
# dele, só funcionaria quando já estivesse aberto — ou seja, nunca quando
# é preciso.
check "o listener é global (window)" "sim" "$(grep -q 'window.addEventListener("keydown", aoTeclar)' "$FONTE" && echo sim || echo nao)"
check "e é removido ao desmontar" "sim" "$(grep -q 'window.removeEventListener("keydown", aoTeclar)' "$FONTE" && echo sim || echo nao)"
check "o atalho monta o painel" "sim" "$(grep -q 'setPaletaAoAbrirPainel(true);' "$FONTE" && echo sim || echo nao)"
check "e o painel recebe a prop" "sim" "$(grep -q 'paletaInicial={paletaAoAbrirPainel}' "$FONTE" && echo sim || echo nao)"
# Sem zerar ao fechar, abrir o painel pelo caminho normal traria a busca
# aberta junto, o que ninguém pediu.
check "que é zerada ao fechar" "sim" "$(grep -q 'setPaletaAoAbrirPainel(false);' "$FONTE" && echo sim || echo nao)"

echo
echo "=== Também dá pra achar sem saber do atalho ==="
# Atalho que só quem já conhece descobre não resolve o problema de
# ninguém. Duas portas visíveis: no painel e na gaveta.
check "botão no painel" "1" "$(grep -c 'data-testid="abrir-paleta"' "$FONTE")"
# Este check já pregou uma peça: ele fixava a STRING INTEIRA do style
# inline, "fontSize: 12" incluído. Quando a escala tipográfica entrou e o 12
# virou T.tam.sm, o teste acusou que a entrada da gaveta tinha sumido — e ela
# estava lá, do lado, intacta. Teste que trava estilo em vez de comportamento
# mente nas duas direções: passa com a coisa quebrada se o estilo continuar
# igual, e falha com a coisa certa se o estilo mudar. Agora o que ele afirma
# é o que importa: existe uma porta na gaveta, com nome próprio.
check "e entrada na gaveta do hambúrguer" "1" "$(grep -c 'data-testid="gaveta-abrir-paleta"' "$FONTE")"

echo
echo "=== O guia completo existe e está inteiro ==="
check "o arquivo existe" "1" "$([ -f "$GUIA" ] && echo 1 || echo 0)"
# O template manda não mexer nessas duas coisas. Elas são o que garante
# que ninguém sem permissão lê o guia.
check "com o script de verificação de acesso" "1" "$(grep -c 'guia_verificar_acesso' "$GUIA")"
check "e o cabeçalho dos ursos do template" "1" "$(grep -c 'familia-ursos-guia.png' "$GUIA")"
check "a paleta do guia veio do template, sem alteração" "1" "$(grep -c 'gelo-acento: #B8935A' "$GUIA")"
check "e está cadastrado no config de referência" "1" "$(grep -c "app-guia-completo. => " config-referencia-completo.php)"
# Sem 'area' = recurso geral. Um guia que explica o app inteiro escondido
# atrás de uma área seria o oposto do que ele serve.
check "sem 'area', pra todo mundo ver" "0" "$(grep "app-guia-completo. => " config-referencia-completo.php | grep -c "area")"

echo
echo "=== O guia não pode mentir sobre os grupos ==="
# Renomear um grupo no app e esquecer o guia é como um documento vira
# ficção sem ninguém perceber. Cada nome real é conferido no texto.
FALTANDO=""
for g in "Painel" "Conversar" "Negócio" "Pessoas" "Sistema" "Guias"; do
  grep -q "$g" "$GUIA" || FALTANDO="$FALTANDO $g"
done
check "todos os grupos do menu aparecem no guia" "" "$FALTANDO"
check "e o guia explica o Ctrl+K" "sim" "$(grep -q 'Ctrl' "$GUIA" && echo sim || echo nao)"
# As telas que nasceram hoje precisam estar no mapa, senão o guia já
# nasce desatualizado.
TELAS_FALTANDO=""
for t in "Central de Monitoramento" "Cobranças" "Recompensas" "Painel de Ações" "Excluir conta"; do
  grep -q "$t" "$GUIA" || TELAS_FALTANDO="$TELAS_FALTANDO|$t"
done
check "e as telas novas estão no mapa" "" "$TELAS_FALTANDO"

resumo "Busca de comando e Guia completo"
