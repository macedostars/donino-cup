#!/usr/bin/env bash
# Hierarquia tipográfica — a régua existe, o app precisa USAR a régua.
#
# O dono disse que o app "ficou genérico, até o WhatsApp tem design
# melhor". A suspeita óbvia era paleta pobre. Estava errada: o app já
# tinha 7 temas × 2 modos = 14 paletas, e uma régua de 5 tamanhos, 5
# espaços e 4 raios, cada degrau com a regra de uso escrita ao lado.
#
# A medição mostrou outra coisa. A régua estava sendo usada de cabeça
# pra baixo:
#
#   tam.xs (11px, "rótulo, selo, carimbo de hora")   375 usos
#   tam.sm (13px, "texto corrido, campo, botão")     290 usos
#   tam.md (15px, "nome de item, título de bloco")    55 usos
#   tam.lg (19px, "título de tela")                    8 usos
#   tam.xl (25px, "número que É a informação")         0 usos  <--
#
# Zero. O topo da escala nunca foi usado. E o cabeçalho que dá título a
# TODAS as 44 telas do app desenhava em tam.xs, mono, na cor de texto
# secundário — ou seja, todo título de tela do produto estava escrito no
# tamanho e na cor de legenda.
#
# Não havia hierarquia pra ler. Era essa a origem do "tudo parece igual",
# e é isso que estas travas impedem de voltar.
#
# Uso: bash tests/tipografia_test.sh

source "$(dirname "${BASH_SOURCE[0]}")/lib.sh"
RAIZ="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
FONTE="$RAIZ/index-integrado.html"

echo "=== O título de tela é um título ==="
# Uma linha só, e ela serve as 44 telas. Se voltar pra tam.xs/mono/muted,
# o app inteiro volta a ser plano — por isso a trava é aqui.
check "o cabeçalho das telas usa a fonte de título" "1" \
  "$(grep -c 'CABEÇALHO DE TELA' "$FONTE")"
check "e não desenha mais em tamanho de legenda"    "0" \
  "$(grep -A2 'CABEÇALHO DE TELA' "$FONTE" | grep -c 'className="polaris-mono"')"
check "o título ocupa a linha, os botões não encolhem" "1" \
  "$(grep -c 'gap: T.esp.sm, flexShrink: 0 }}>' "$FONTE")"

echo ""
echo "=== O topo da régua existe em uso, não só na definição ==="
check "tam.xl saiu do zero"                          "1" \
  "$(test "$(grep -cE 'tam\.xl' "$FONTE")" -ge 8 && echo 1 || echo 0)"
check "e toda figura grande alinha os dígitos"       "1" \
  "$(test "$(grep -cE 'fontVariantNumeric' "$FONTE")" -ge 8 && echo 1 || echo 0)"
# Regra única, pra não virar sopa: figura que É a informação usa a fonte
# de título + tam.xl + tabular-nums. Se alguém criar uma xl sem tabular,
# esta conta desempata.
check "nenhuma figura xl ficou sem tabular-nums"     "0" \
  "$(grep -oE 'fontSize: T\.tam\.xl[^}]*' "$FONTE" | grep -vc 'tabular-nums')"

echo ""
echo "=== Nada de tamanho escolhido à mão dentro da régua ==="
# Sobram só os display deliberados ACIMA da escala (wordmark 32/34,
# herói 26/28, emoji 30). Qualquer número novo entre 9 e 25 é alguém
# inventando um degrau que já existe — foi assim que o arquivo acumulou
# 10,5 · 11 · 11,5 · 12 · 12,5 convivendo.
check "nenhum fontSize literal abaixo de 26"         "0" \
  "$(grep -oE 'fontSize: [0-9]+(\.[0-9]+)?' "$FONTE" | awk '{ if ($2+0 < 26) c++ } END { print c+0 }')"

echo ""
echo "=== Número que falta aparece como traço, não como vazio ==="
# Visto num navegador de verdade: o cartão desenhava o rótulo e um
# buraco no lugar do número. 'objeto ? objeto.campo : traço' dá o
# objeto como verdadeiro e entrega undefined, que o React não desenha.
# Cartão vazio é indistinguível de tela quebrada.
check "os KPIs usam ?? e não ternário sobre o objeto" "0" \
  "$(grep -cE '\{atividadeResumo \? atividadeResumo\.' "$FONTE")"
check "e caem pra traço quando o campo não vem"       "2" \
  "$(grep -cE 'atividadeResumo\?\.[a-z_]+ \?\? "—"' "$FONTE")"

resumo "Hierarquia tipográfica"
