# Gerador dos vídeos dos guias

Produz `videos/guias/<slug>.mp4` para os 43 guias, sem custo e sem chave de IA. Usado em 19/11/2026.

## O que sai

- **Formato:** 1280×720, 25 fps, cerca de 1,5 MB por minuto.
- **Urso apresentador:** fala a narração com a boca acompanhando a voz.
- **Cartão do passo:** guia, "Passo N de M", título, texto e barra de progresso.
- **Celular:** mostra a página do guia, com o passo da vez destacado.

## Ursos

As imagens estão em `mascote/ursos-linhas/` e cada guia tem um urso por tema (ver `URSO` em `render.py`):

| Urso | Guias |
|---|---|
| Terno | Segurança e guias de empresa (eco-*) |
| Pedraria Premium | Dinheiro: plano, recompensas, desempenho |
| Brilhante | Suporte e guias gerais |
| Crochê Bordado | Pessoal: perfil, arquivos, tarefas, aparência |
| Sublimação | Conversa e voz (é o padrão) |

A linha DNL Luxury é sigilosa e **não** entra.

## Voz e trilha

- **Voz:** Letícia-F123 (RHVoice), licença CC BY-SA 4.0. Ao publicar o vídeo fora do app, credite a voz.
- **Trilha:** `trilha.mp3`, feita para o projeto.

## Como refazer

Pré-requisitos: `rhvoice` + `rhvoice-brazilian-portuguese` (apt), Python 3 com numpy e Pillow, Node com Playwright, ffmpeg.

```sh
export VG_RAIZ=$PWD VG_TRABALHO=/tmp/videos-guias
mkdir -p $VG_TRABALHO/{telas,cart,ursos,vo,tempos,saida}
cp ferramentas/videos-guias/cartao/* $VG_TRABALHO/cart/
# ursos ampliados 3x e recortados no contorno, com o nome que o render espera
python3 - <<'PY'
import json,os
from PIL import Image
r=json.load(open('ferramentas/videos-guias/rostos.json'))
for k,arq in r['arquivos'].items():
    im=Image.open(f'mascote/ursos-linhas/{arq}.png').convert('RGBA');im=im.crop(im.getbbox())
    im.resize((im.width*3,im.height*3),Image.LANCZOS).save(f"{os.environ['VG_TRABALHO']}/ursos/u-{k}.png")
PY
python3 -m http.server 8977 --bind 127.0.0.1 &        # serve as páginas dos guias
node ferramentas/videos-guias/telas.cjs $VG_TRABALHO/telas
python3 ferramentas/videos-guias/narrar.py $VG_TRABALHO
node ferramentas/videos-guias/cartoes.cjs $VG_TRABALHO
python3 ferramentas/videos-guias/render.py app-conversar videos/guias/app-conversar.mp4   # um guia
```

Depois de refazer:

1. Copie os tempos de `$VG_TRABALHO/tempos/<slug>.json` para `guias-capitulos.json`. O campo `inicio` de cada passo vira o `inicio` do capítulo.
2. Rode `node ferramentas/gerar-capitulos.js --conferir`.

## Limites conhecidos

- **Boca:** abre e fecha pelo volume da voz, mas não forma cada som.
- **Olhos:** o urso não pisca. Com as imagens atuais, o olho fechado sai deformado.
- **Resolução:** as imagens dos ursos são pequenas (cerca de 340 px de altura) e foram ampliadas. Com os originais em alta resolução, o urso fica nítido: troque os arquivos em `mascote/ursos-linhas/` e marque de novo a boca em `rostos.json`.
- **Versão profissional:** clipes do Veo 3 com o urso de verdade se movendo e falando, mais uma voz única para tudo. Isso precisa de `GEMINI_API_KEY`.
