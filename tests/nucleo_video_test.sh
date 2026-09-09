#!/usr/bin/env bash
# O núcleo não pode ficar coberto.
#
# A Chamada é a parte futurista do produto e o núcleo é o rosto dela. Ele
# é desenhado por dois vídeos empilhados: o loop (o globo, sempre rodando,
# muted) e a capa de abertura, que toca UMA vez por cima, com som.
#
# A capa é o risco. Ela sai da tela por evento, e por muito tempo só teve
# dois: 'ended' e 'error'. Faltava o caso que trava de verdade — não
# começou. play() recusado, ou o arquivo pendurado em rede ruim: nenhum
# evento dispara e a capa fica congelada por cima do núcleo, em zIndex 2,
# até a pessoa fechar e abrir de novo.
#
# Nada disso quebrava teste, porque nada disso é erro de sintaxe. Esta
# suíte trava os atributos e as três saídas.
#
# Uso: bash tests/nucleo_video_test.sh

source "$(dirname "${BASH_SOURCE[0]}")/lib.sh"
FONTE="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)/index-integrado.html"

LOOP=$(sed -n "$(grep -n 'data-testid="polaris-nucleo-video"' "$FONTE" | cut -d: -f1),+12p" "$FONTE")
CAPA=$(sed -n "$(grep -n 'data-testid="polaris-abertura-video"' "$FONTE" | cut -d: -f1),+14p" "$FONTE")

echo "=== O loop do núcleo ==="
# muted é o que permite o autoplay silencioso sem gesto; playsInline é o
# que impede o iPhone de abrir o vídeo em tela cheia e engolir a Chamada.
check "muted"        "1" "$(echo "$LOOP" | grep -c 'muted')"
check "loop"         "1" "$(echo "$LOOP" | grep -c ' loop ')"
check "playsInline"  "1" "$(echo "$LOOP" | grep -c 'playsInline')"
check "tem onError"  "1" "$(echo "$LOOP" | grep -c 'onError')"
# Sem isto, arquivo que não subiu (foi o que derrubou a v12) deixa o
# núcleo como um círculo preto, sem nada avisando.
check "cai pro urso quando falha" "1" "$(grep -c 'data-testid="polaris-nucleo-reserva"' "$FONTE")"

echo ""
echo "=== A capa de abertura tem TRÊS saídas ==="
check "1) onEnded"      "1" "$(echo "$CAPA" | grep -c 'onEnded')"
check "2) onError"      "1" "$(echo "$CAPA" | grep -c 'onError')"
check "3) relógio"      "1" "$(grep -c 'ABERTURA_SEM_METADADOS_MS' "$FONTE" | tr -d ' ' | grep -q '^0$' && echo 0 || echo 1)"
check "relógio é usado num setTimeout" "1" "$(grep -c 'setTimeout(() => setMostrarAberturaVideo(false), ABERTURA_SEM_METADADOS_MS)' "$FONTE")"
check "espera a duração real quando ela chega" "1" "$(grep -c 'dur + ABERTURA_FOLGA_MS' "$FONTE")"
check "limpa o relógio ao desmontar" "1" "$(grep -c 'clearTimeout(relogio); v.removeEventListener' "$FONTE")"
check "playsInline na capa"  "1" "$(echo "$CAPA" | grep -c 'playsInline')"

echo ""
echo "=== A aposta do som só vale dentro do gesto ==="
# A capa toca COM SOM. Isso só passa no Safari/iOS porque o play() cai
# dentro da janela de ativação do usuário — o que depende de a Chamada ser
# aberta por um clique, e só por um clique. Se alguém amanhã abrir a
# Chamada por comando de voz, por link ou por temporizador, o som é
# bloqueado e a capa trava. O teste cobra que a porta continue sendo uma só.
check "uma única porta pra abrir a Chamada" "1" "$(grep -c 'setChamadaAberta(true)' "$FONTE")"
check "e ela é um onClick"                  "1" "$(grep -c 'onClick={() => setChamadaAberta(true)}' "$FONTE")"

echo ""
echo "=== Quem pede menos movimento recebe menos movimento ==="
# O loop já respeitava prefers-reduced-motion; a capa escapava — quem
# pediu menos movimento levava o mais movimento que existe no app.
check "a capa respeita reduced-motion" "1" "$(grep -c 'chamadaAberta && !polaris_reduced_motion_ativo()' "$FONTE")"
check "o loop respeita reduced-motion" "1" "$([ "$(grep -c 'polaris_reduced_motion_ativo()' "$FONTE")" -ge 3 ] && echo 1 || echo 0)"

resumo "Vídeos do núcleo"
