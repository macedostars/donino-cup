#!/usr/bin/env bash
# O menu de quem assina: cinco gavetas, não uma.
#
# Negócio, Pessoas e Sistema são apenasAdmin e somem inteiros pra quem
# assina. Medido: o assinante via 20 itens e DEZENOVE estavam dentro de
# "Conversar" — um grupo que se descrevia como "voz, memória e
# capacidades do chat". Segurança, plano, recompensas e suporte não são
# nada disso. Era o app inteiro numa lista.
#
# OS NOMES saem do vocabulário que o app já usa (o cabeçalho diz "Central
# de Operações"; o avatar animado se chama núcleo), e nenhum começa com
# "Meu" — "Meu dia" e "Minha conta" foram rejeitados pelo dono, com
# razão: é o padrão mais genérico que existe.
#
# Uso: bash tests/menu_grupos_test.sh

source "$(dirname "${BASH_SOURCE[0]}")/lib.sh"
RAIZ="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
FONTE="$RAIZ/index-integrado.html"

echo "=== As cinco gavetas existem ==="
for g in nucleo saldo operacao ajuda ajustes; do
  check "grupo $g declarado"                        "1" \
    "$(grep -c "{ key: \"$g\", nome:" "$FONTE")"
done
# A gaveta de bagunça não pode voltar.
check "o grupo 'conversar' não existe mais"         "0" \
  "$(grep -c '"conversar"' "$FONTE")"

echo ""
echo "=== Cada item na gaveta certa ==="
item_em() {  # nome do item, grupo esperado
  grep -c "{ grupo: \"$2\", Icon: [A-Za-z]*, nome: \"$1\"" "$FONTE" 2>/dev/null || echo 0
}
for par in "Voz:nucleo" "Memória:nucleo" "Conversas:nucleo" "Sobre mim:nucleo" \
           "Visão:nucleo" "Busca na web:nucleo" "Versículo do dia:nucleo" \
           "Meu plano:saldo" "Custo de todos:saldo" "Recompensas:saldo" "Meu desempenho:saldo" \
           "Minha tarefa:operacao" "Meus arquivos:operacao" \
           "Suporte:ajuda" "Falar com o admin:ajuda" "Sugerir livro:ajuda" \
           "Segurança:ajustes" "Biometria:ajustes" "Aparência:ajustes" "Polaris Shield:ajustes"; do
  nome="${par%:*}"; grupo="${par##*:}"
  check "$nome em $grupo" "1" "$(grep -cE "\{ grupo: \"$grupo\", Icon: [A-Za-z]+, nome: \"$nome\"" "$FONTE")"
done

echo ""
echo "=== O item que não dava pra achar ==="
# "Custo" não é marcado como só-admin, mas morava dentro de "Sistema",
# que é. Pra quem assina ele aparecia no Ctrl+K e não existia navegando
# — único item do app nessa situação.
check "Custo saiu de Sistema"                       "0" \
  "$(grep -cE '\{ grupo: "sistema", Icon: [A-Za-z]+, nome: "Custo' "$FONTE")"

echo ""
echo "=== O cromo: mesmo peso, cada um o seu ==="
# O menu misturava duas escalas: ícone de viewBox 64 desenha a 28px, o de
# viewBox 24 a 14px. Cinco dos treze grupos estavam fora — e 'chamadas'
# (16px) já estava errado ANTES desta arrumação. Metade do tamanho, numa
# lista, lê como "menos importante".
check "existe o invólucro que fixa o tamanho"       "1" \
  "$(grep -c 'const IconeMenu = ' "$FONTE")"
# Era width="28" literal. Virou o degrau grande da régua de ícone
# (ICONE.lg), que vale 28 — a trava passou a ser mais forte, porque agora
# quem mudar o 28 tem que mudar a régua, não uma linha solta.
check "e ele desenha no degrau grande da régua"      "1" \
  "$(grep -A1 'const IconeMenu = ' "$FONTE" | grep -c 'width={ICONE.lg} height={ICONE.lg}')"
check "e o degrau grande vale 28"                    "1" \
  "$(grep -c 'const ICONE = { sm: 16, md: 20, lg: 28 };' "$FONTE")"
# A trava que importa: nenhum grupo pode repetir ícone de outro — foi
# assim que Painel e Ajustes ficaram com o mesmo sol, e ninguém
# distinguia um do outro.
TOTAL_G="$(grep -cE 'key: "[a-z-]+", nome: "[^"]+", desc: "[^"]*", Icon: [A-Za-z]+' "$FONTE")"
check "nenhum ícone repetido entre grupos"          "$TOTAL_G" \
  "$(grep -oE 'key: "[a-z-]+", nome: "[^"]+", desc: "[^"]*", Icon: [A-Za-z]+' "$FONTE" | grep -oE 'Icon: [A-Za-z]+' | sort -u | wc -l | tr -d ' ')"
# Nome de variável não é desenho. IconEngrenagem desenha um SOL e
# IconMencao desenha um SINO — descobri dando os dois pros grupos errados
# e olhando a tela depois.
check "Ajustes não usa o 'IconEngrenagem' (que é sol)" "0" \
  "$(grep -cE 'key: "ajustes".*Icon: IconEngrenagem' "$FONTE")"
check "Ajuda não usa o 'IconMencao' (que é sino)"     "0" \
  "$(grep -cE 'key: "ajuda".*Icon: IconMencao' "$FONTE")"

resumo "Grupos do menu"
