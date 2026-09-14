#!/usr/bin/env bash
# Cartão de pessoa — rosto no lugar de bolinha, frase no lugar de fragmento.
#
# A lista "cada pessoa" do painel dizia "online" e "há 12 min" em mono,
# no degrau de legenda. "há 12 min" sozinho não diz do que se trata, e a
# pergunta que a pessoa está fazendo ali é uma só: dá pra falar com ela
# agora? A frase inteira responde e cabe no mesmo espaço.
#
# Junto veio a foto. O avatar já existia no produto desde antes (Meu
# Perfil grava em /avatares/) e duas ações já devolviam avatar_url —
# 'ver_quem_esta_online' era a última lista de gente sem rosto.
#
# Uso: bash tests/cartao_pessoa_test.sh

source "$(dirname "${BASH_SOURCE[0]}")/lib.sh"
RAIZ="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
FONTE="$RAIZ/index-integrado.html"
PHP="$RAIZ/polaris.php"

echo "=== O backend devolve a foto ==="
check "ver_quem_esta_online devolve avatar_url"      "1" \
  "$(grep -c "'avatar_url' => (\$perfisPainel" "$PHP")"
# Dentro do laço seria uma leitura de arquivo por pessoa.
check "os perfis são lidos uma vez, fora do laço"    "1" \
  "$(grep -c 'perfisPainel = polaris_ler_perfis_publicos();' "$PHP")"
# String vazia daria <img src=""> — quadrado quebrado em vez de inicial.
check "sem foto vira null, não string vazia"         "1" \
  "$(grep -A2 "'avatar_url' => (\$perfisPainel" "$PHP" | grep -c ': null')"

# A ARMADILHA QUE ISTO IMPEDE DE VOLTAR
#
# PERFIS_PUBLICOS_FILE morava na seção "PERFIL", lá pela linha 4790,
# colada nos helpers que a usam. Função o PHP iça; CONSTANTE NÃO — a
# define() executa na ordem em que aparece. Qualquer ação tratada antes
# daquela linha que chamasse polaris_ler_perfis_publicos() morria com
# "Undefined constant", e a pessoa via 500 em branco.
#
# Ficou latente enquanto só chamada_listar_pessoas usava o helper, e
# estourou no minuto em que ver_quem_esta_online passou a mostrar foto.
# A trava compara posições: a constante tem que estar declarada antes do
# primeiro handler de ação do arquivo.
LINHA_CONST="$(grep -n "define('PERFIS_PUBLICOS_FILE'" "$PHP" | head -1 | cut -d: -f1)"
LINHA_ACAO="$(grep -n "if ((\$body\['acao'\] ?? '')" "$PHP" | head -1 | cut -d: -f1)"
check "a constante vem antes do 1o handler de ação" "sim" \
  "$([ -n "$LINHA_CONST" ] && [ -n "$LINHA_ACAO" ] && [ "$LINHA_CONST" -lt "$LINHA_ACAO" ] && echo sim || echo nao)"

echo ""
echo "=== A tela mostra rosto, e cai na inicial sem quebrar ==="
check "a lista desenha a foto quando existe"         "1" \
  "$(grep -c '{p.avatar_url ? (' "$FONTE")"
check "e a inicial quando não existe"                "1" \
  "$(grep -c 'p.nome.charAt(0).toUpperCase()' "$FONTE")"
check "a bolinha de estado ficou colada na foto"     "1" \
  "$(grep -c 'position: "absolute", right: -1, bottom: -1' "$FONTE")"

echo ""
echo "=== O estado é uma frase, não um fragmento ==="
check "'online' solto não voltou"                    "0" \
  "$(grep -c 'p.online ? "online"' "$FONTE")"
check "quem está agora está 'Disponível agora'"      "1" \
  "$(grep -c 'p.online ? "Disponível agora"' "$FONTE")"
for F in "Visto agora mesmo" "Visto ontem" "Nunca entrou"; do
  check "  diz \"$F\"" "1" "$(test "$(grep -c "$F" "$FONTE")" -ge 1 && echo 1 || echo 0)"
done
check "  diz \"Visto há N\""                          "1" \
  "$(test "$(grep -c 'Visto há ' "$FONTE")" -ge 2 && echo 1 || echo 0)"
# Parêntese de plural é linguagem de formulário, não de produto.
# Casa a forma do CÓDIGO (interpolação seguida de "dia(s)"), não a
# palavra solta: o comentário logo acima explica a decisão e cita o
# termo, e na primeira versão desta trava foi o comentário que fez o
# check falhar — o instrumento estava medindo a si mesmo.
check "'dia(s)' não voltou"                          "0" \
  "$(grep -c '} dia(s)' "$FONTE")"

echo ""
echo "=== A frase é maior que 'online': a linha tem que aguentar ==="
# Medido a 360px com nome de 26 letras: sem isto o nome encosta no estado.
check "o nome corta com reticência"                  "1" \
  "$(grep -c 'textOverflow: "ellipsis", whiteSpace: "nowrap" }}>{p.nome}' "$FONTE")"
check "e o estado não encolhe nem quebra"            "1" \
  "$(grep -c 'T.success : T.faint, flexShrink: 0, whiteSpace: "nowrap"' "$FONTE")"

resumo "Cartão de pessoa"
