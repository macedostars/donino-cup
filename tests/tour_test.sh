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
FILTRO=$(sed -n "$(grep -n 'const GUIA_TOUR_COMPLETO = GUIA_TOUR_BASE' "$FONTE" | cut -d: -f1),+6p" "$FONTE")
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

echo ""
echo "=== A porta de entrada são três cartões, não catorze ==="
# O tour completo tem 7 cartões pra quem assina e 14 pro admin, e abria
# INTEIRO no primeiro login — antes de a pessoa ter visto o app. O
# conteúdo é bom e chegava no pior momento: dava pra clicar "Próximo"
# sete vezes sem ler nada, e a primeira coisa que o produto ensinava
# era fechar o que ele diz.
check "existe a lista curta de entrada"            "1" \
  "$(grep -c 'const GUIA_TOUR_ENTRADA = ' "$FONTE")"
# Janela delimitada pelo ']' que fecha a lista, não por um número de
# linhas: a primeira versão usava "+20p" e vazava pra GUIA_TOUR_BASE,
# contando 6 cartões onde há 3.
ENTRADA=$(awk '/const GUIA_TOUR_ENTRADA = \[/{d=1} d{print} d&&/^  \];/{exit}' "$FONTE")
check "e ela tem exatamente três cartões"          "3" \
  "$(echo "$ENTRADA" | grep -c 'ursao:')"
check "os três têm as duas falas (ursão e ursinho)" "3" \
  "$(echo "$ENTRADA" | grep -c 'ursinho:')"

echo ""
echo "=== Abrir o tour e QUAL tour são coisas diferentes ==="
# Os dois caminhos usavam a mesma bandeira. Sem separar, o botão "Oi, eu
# sou o Polaris" — tocado DE PROPÓSITO por quem quer conhecer o app —
# abriria a versão curta de primeira entrada. Teste de string não pegava:
# as duas chamadas eram idênticas.
check "existe a bandeira que separa as duas"       "1" \
  "$(grep -c 'const \[tourEntrada, setTourEntrada\]' "$FONTE")"
check "primeiro login pede a curta"                "1" \
  "$(grep -c 'setTourEntrada(true);   // gente nova' "$FONTE")"
check "o botão do menu pede a completa"            "1" \
  "$(grep -c 'setTourEntrada(false);  // pediu a volta guiada' "$FONTE")"
check "a volta completa continua existindo"        "1" \
  "$(grep -c 'const GUIA_TOUR_COMPLETO = ' "$FONTE")"

echo ""
echo "=== Cada grupo se explica na primeira vez (item C) ==="
# A terceira via: o cartão de UM grupo, sozinho, no momento em que a
# pessoa abre aquele grupo — com a tela dele atrás, que é quando a
# informação tem onde encaixar.
check "existe o modo de cartão avulso"             "1" \
  "$(grep -c 'const \[tourGrupoUnico, setTourGrupoUnico\]' "$FONTE")"
check "a lista filtra pelo grupo pedido"           "1" \
  "$(grep -c 'GUIA_TOUR_COMPLETO.filter((p) => p.grupo === tourGrupoUnico)' "$FONTE")"
# 2: uma leitura e uma escrita. Contei 1 e o teste me corrigiu.
check "o que já foi explicado é lido E gravado"    "2" \
  "$(grep -c 'polaris_grupos_explicados' "$FONTE")"

# O GATILHO. Existem DOIS caminhos pra abrir um grupo: a lista dentro do
# painel e a gaveta lateral, que passa grupoInicial e vira grupoAtivo
# direto no useState, sem clique nenhum. Pus a lógica no clique do
# painel primeiro: funcionava lá e não funcionava pela gaveta — que é
# por onde a pessoa costuma entrar. grupoAtivo é onde os dois chegam.
check "o gatilho está em grupoAtivo, não no clique" "1" \
  "$(grep -c '}, \[grupoAtivo\]);' "$FONTE")"
check "e depois de GRUPOS existir"                  "1" \
  "$(test "$(grep -n 'const GRUPOS = polarisGruposMenu' "$FONTE" | cut -d: -f1)" \
       -lt "$(grep -n 'O GATILHO MORA AQUI' "$FONTE" | cut -d: -f1)" && echo 1 || echo 0)"

# Sem limpar o filtro ao fechar, o PRÓXIMO tour — inclusive a volta
# completa do menu — nasceria preso no último grupo aberto, mostrando um
# cartão só e parecendo quebrado.
check "fechar limpa o filtro do grupo"             "1" \
  "$(grep -A6 'const fecharTour = ' "$FONTE" | grep -c 'setTourGrupoUnico(null);')"
check "e os outros dois caminhos também limpam"    "2" \
  "$(grep -c 'setTourGrupoUnico(null); setTour' "$FONTE")"

resumo "Tour do ecossistema"
