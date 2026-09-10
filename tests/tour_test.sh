#!/usr/bin/env bash
# O tour tem que falar do app que existe HOJE.
#
# Ele nasceu explicando cinco grupos. O menu foi pra oito — Guias, Jogos e
# Live Location entraram e o tour não soube. Pior: quem entrava pela
# primeira vez recebia o tour automático e não ouvia uma palavra sobre a
# Chamada, que é o núcleo do produto.
#
# Nada disso quebrava teste nenhum, porque nada disso é erro de código: é
# o texto envelhecendo em silêncio enquanto o app anda. Esta suíte é a
# coleira. Ela cobra três coisas:
#
#   1. todo grupo do menu tem um passo no tour;
#   2. um passo só aparece sob a MESMA condição que faz o grupo aparecer
#      (senão o tour explica tela que a pessoa não tem);
#   3. a Chamada é apresentada, e é o último passo.
#
# Uso: bash tests/tour_test.sh

source "$(dirname "${BASH_SOURCE[0]}")/lib.sh"
FONTE="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)/index-integrado.html"

echo "=== Todo grupo do menu tem passo no tour ==="
# Os nomes vêm do próprio polarisGruposMenu, não de uma lista copiada
# aqui: se alguém acrescentar um grupo novo amanhã, este teste passa a
# cobrar o passo dele sozinho.
INI=$(grep -n 'function polarisGruposMenu' "$FONTE" | cut -d: -f1)
FIM=$((INI + 25))
GRUPOS=$(sed -n "${INI},${FIM}p" "$FONTE" | grep -oP '(?<=nome: ")[^"]+')
for g in $(echo "$GRUPOS" | tr ' ' '_'); do
  nome=$(echo "$g" | tr '_' ' ')
  check "passo do grupo '$nome'" "1" "$(grep -c "{ grupo: \"$nome\"," "$FONTE")"
done

echo ""
echo "=== As condições do tour são as mesmas do menu ==="
for flag in apenasAdmin precisaGuia precisaJogos precisaLiveLocation; do
  check "menu usa $flag"  "1" "$([ "$(grep -c "$flag" "$FONTE")" -ge 2 ] && echo 1 || echo 0)"
done
# O filtro do tour precisa checar as quatro. Já esteve checando só
# apenasAdmin — e por isso prometia Jogos pra quem não tem Jogos.
FILTRO=$(sed -n "$(grep -n 'const GUIA_TOUR = GUIA_TOUR_BASE' "$FONTE" | cut -d: -f1),+6p" "$FONTE")
for flag in apenasAdmin precisaGuia precisaJogos precisaLiveLocation; do
  check "filtro do tour olha $flag" "1" "$(echo "$FILTRO" | grep -c "passo.$flag")"
done

echo ""
echo "=== A Chamada é apresentada, e por último ==="
check "existe passo da Chamada" "1" "$(grep -c '{ grupo: "Chamada",' "$FONTE")"
ULTIMO=$(grep -oP '(?<=\{ grupo: ")[^"]+' "$FONTE" | tail -1)
check "Chamada é o último passo" "Chamada" "$ULTIMO"
# O núcleo é o único lugar do tour com vídeo: nos outros passos o urso é a
# imagem do splash, que já está em cache. Sem esta trava, um vídeo por
# passo entra sem ninguém notar e o primeiro login passa a baixar megabytes.
BLOCO=$(sed -n "$(grep -n 'O urso grande' "$FONTE" | cut -d: -f1),+32p" "$FONTE")
check "vídeo só no passo da Chamada" "1" "$(echo "$BLOCO" | grep -c 'grupo === "Chamada" ?')"
check "um único <video> no tour"     "1" "$(echo "$BLOCO" | grep -c '<video')"
check "nos demais passos, imagem"    "1" "$(echo "$BLOCO" | grep -c 'src="urso-mascote.png"')"

echo ""
echo "=== O tour para de falar quando deixa de ser o tour ==="
# Relato do dono: "o tour fica falando no meio". Duas causas, as duas de
# assincronia — o efeito que dispara a fala não tinha limpeza, então
# avançar um passo ou FECHAR o tour não calava nada; e cada fala é uma ida
# ao servidor ('gerar_voz'), cuja resposta chegava segundos depois e
# começava a tocar mesmo já sem tour nenhum na tela.
check "o efeito da fala tem limpeza"  "1" "$(grep -c 'return () => { if (onParar)' "$FONTE")"
check "o componente recebe onParar"   "1" "$(grep -c 'onFalar, onParar,' "$FONTE")"
check "e quem chama passa a função"   "1" "$(grep -c 'onParar={pararTodaVozAtiva}' "$FONTE")"

echo ""
echo "=== E voz que chega tarde não toca ==="
# Parar o que já toca não basta: o pedido em voo chega depois e recomeça.
check "existe número de pedido"       "1" "$(grep -c 'const pedidoVozRef = useRef(0)' "$FONTE")"
check "parar a voz invalida o que vem" "1" "$(grep -A5 'const pararTodaVozAtiva = useCallback' "$FONTE" | grep -c 'pedidoVozRef.current++')"
check "confere depois de cada espera"  "3" "$(grep -c 'if (!aindaVale()) { setStatus("idle"); return; }' "$FONTE")"
check "e a voz de reserva também"     "1" "$(grep -B2 'speakNativo(text);' "$FONTE" | grep -c 'aindaVale()')"

resumo "Tour do ecossistema"
