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

echo ""
echo "=== O laço do núcleo emenda sem salto ==="
# Relato do dono: "o núcleo tem um loop que trava e volta". Não era o
# código — era o arquivo. O vídeo original era uma animação de UMA VEZ: o
# núcleo se formando (0-4s) e depois o orbe montado girando. Emendar o fim
# de volta no começo mostrava o orbe montado virar o clarão inicial de
# repente, e a volta pro zero travava porque os 10s inteiros tinham UM
# único quadro-chave — o decodificador reprocessava tudo na emenda.
RAIZ_NV="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
# A comparação da emenda usa Pillow (PIL). Nem todo python3 do PATH tem —
# nesta máquina o `python3` padrão não tem e o /usr/bin/python3 tem. Antes,
# sem PIL o one-liner falhava calado e o ${RAZAO:-99} virava um FALSO 'nao'.
# Escolhe aqui um python COM PIL; se nenhum tiver, pula a emenda (como se
# pula sem ffprobe), em vez de reprovar vídeo que está bom.
PY_PIL=""
for cand in python3 /usr/bin/python3 /usr/local/bin/python3; do
  command -v "$cand" >/dev/null 2>&1 && "$cand" -c 'import PIL' >/dev/null 2>&1 && { PY_PIL="$cand"; break; }
done
if ! command -v ffprobe > /dev/null 2>&1; then
  echo "  PULADO — sem ffprobe nesta máquina; as conferências de arquivo precisam dele."
else
  for g in masculino feminino; do
    V="$RAIZ_NV/mascote/nucleo-$g.mp4"
    # Um quadro-chave por segundo: voltar pro zero passa a ser barato.
    CHAVES=$(ffprobe -v error -select_streams v -show_entries frame=key_frame -of csv=p=0 "$V" 2>/dev/null | grep -c "^1")
    check "$g: mais de um quadro-chave" "sim" "$([ "${CHAVES:-0}" -ge 3 ] && echo sim || echo nao)"
    if [ -z "$PY_PIL" ]; then
      echo "  ($g: emenda PULADA — sem Pillow em nenhum python3 desta máquina)"
      continue
    fi
    # A emenda tem que caber dentro do movimento normal do vídeo. Comparar
    # com zero não diria nada: um orbe girando muda de um quadro pro outro
    # o tempo todo. O que não pode é a emenda destoar disso.
    ffmpeg -loglevel error -ss 2.0   -i "$V" -frames:v 1 -y /tmp/nv_m1.png 2>/dev/null
    ffmpeg -loglevel error -ss 2.042 -i "$V" -frames:v 1 -y /tmp/nv_m2.png 2>/dev/null
    ffmpeg -loglevel error -i "$V" -vf "select=eq(n\,0)" -frames:v 1 -y /tmp/nv_p.png 2>/dev/null
    ffmpeg -loglevel error -sseof -0.05 -i "$V" -frames:v 1 -y /tmp/nv_u.png 2>/dev/null
    RAZAO=$("$PY_PIL" -c "
from PIL import Image, ImageChops
def d(x,y):
    a=Image.open(x).convert('RGB'); b=Image.open(y).convert('RGB').resize(a.size)
    px=list(ImageChops.difference(a,b).getdata()); return sum(max(p) for p in px)/len(px)
viz=max(d('/tmp/nv_m1.png','/tmp/nv_m2.png'), 0.1)
print(round(d('/tmp/nv_u.png','/tmp/nv_p.png')/viz, 1))
" 2>/dev/null)
    echo "  (${g}: a emenda é ${RAZAO}x o movimento normal entre quadros)"
    check "$g: emenda dentro do movimento normal" "sim" \
      "$("$PY_PIL" -c "print('sim' if float('${RAZAO:-99}') <= 2.0 else 'nao')" 2>/dev/null)"
    rm -f /tmp/nv_m1.png /tmp/nv_m2.png /tmp/nv_p.png /tmp/nv_u.png
  done
fi

resumo "Vídeos do núcleo"
