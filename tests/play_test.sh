#!/usr/bin/env bash
# Polaris Play — os guias em vídeo.
#
# A ideia inteira: os 171 passos escritos JÁ são numerados e curtos,
# então eles não viram roteiro — viram capítulo. Não existe roteiro em
# paralelo pra manter, e é isso que estas travas guardam.
#
# TER VÍDEO É O ARQUIVO EXISTIR. Não há segunda lista dizendo quais guias
# têm vídeo: basta pôr videos/guias/<slug>.mp4 no lugar. Lista à mão
# apodrece na primeira vez que alguém sobe um arquivo e esquece de
# anotar — este projeto já teve esse defeito duas vezes (a conta fixa de
# guias de ecossistema e a das ações de monitoramento).
#
# Uso: bash tests/play_test.sh

source "$(dirname "${BASH_SOURCE[0]}")/lib.sh"
RAIZ="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
FONTE="$RAIZ/index-integrado.html"
PHP="$RAIZ/polaris.php"
CAPS="$RAIZ/guias-capitulos.json"

echo "=== Os capítulos são os passos, e estão em dia ==="
check "guias-capitulos.json existe"                  "1" \
  "$([ -f "$CAPS" ] && echo 1 || echo 0)"
# Se alguém mexer num passo e não regerar, os dois discordam em silêncio.
check "e está em dia com guias-conteudo.js"          "0" \
  "$(cd "$RAIZ" && node ferramentas/gerar-capitulos.js --conferir >/dev/null 2>&1; echo $?)"
check "todo guia do conteúdo tem capítulos"          "sim" \
  "$(cd "$RAIZ" && node -e '
     const c = require("./ferramentas/guias-conteudo.js");
     const k = require("./guias-capitulos.json");
     const falta = Object.keys(c).filter(s => !k[s] || k[s].capitulos.length !== c[s].length);
     console.log(falta.length ? falta.join(",") : "sim");')"

echo ""
echo "=== A marca de cada guia viaja junto, e é a dele ==="
# Capa igual pra todos é o defeito que os 33 guias antigos tinham: a
# mesma foto em todos, e nada dizia qual guia você abriu.
check "as 43 marcas são distintas entre si"          "sim" \
  "$(cd "$RAIZ" && node -e '
     const k = require("./guias-capitulos.json");
     const m = Object.values(k).map(g => g.marca).filter(Boolean);
     console.log(m.length === Object.keys(k).length && new Set(m).size === m.length ? "sim" : "nao");')"
# As marcas foram desenhadas pra página de guia e pintam com as
# variáveis CSS de lá. Dentro do app elas não existem e o traço sai sem
# cor — a capa fica vazia. Aconteceu de verdade na primeira maquete.
check "nenhuma marca depende de var(--gelo"          "0" \
  "$(grep -c 'var(--gelo' "$CAPS")"
check "e todas pintam com currentColor"              "sim" \
  "$(cd "$RAIZ" && node -e '
     const k = require("./guias-capitulos.json");
     console.log(Object.values(k).every(g => (g.marca||"").includes("currentColor")) ? "sim" : "nao");')"

echo ""
echo "=== Mesma permissão dos guias escritos, não uma nova ==="
check "play_listar filtra pela área da pessoa"       "1" \
  "$(sed -n '/play_listar/,/^}/p' "$PHP" | grep -c 'polaris_usuario_tem_area(\$currentUser')"
check "play_marcar também"                           "1" \
  "$(sed -n '/play_marcar/,/^}/p' "$PHP" | grep -c 'polaris_usuario_tem_area(\$currentUser')"

echo ""
echo "=== Ter vídeo é o arquivo existir ==="
check "o backend decide por file_exists"             "1" \
  "$(grep -c 'file_exists(\$dirVideos' "$PHP")"
check "sem vídeo vira null, não string vazia"        "1" \
  "$(grep -c "'video' => \\\$temVideo ?" "$PHP")"
# String vazia daria <video src=""> — player quebrado em vez do estado
# "só escrito", que é o estado da maioria no primeiro dia.
check "a tela trata ausência de vídeo"               "1" \
  "$(grep -c 'const semVideo = !guia.video;' "$FONTE")"

echo ""
echo "=== O progresso é por pessoa, com teto ==="
check "o arquivo de progresso é declarado no topo"   "1" \
  "$(grep -c "define('PLAY_PROGRESSO_FILE'" "$PHP")"
LINHA_CONST="$(grep -n "define('PLAY_PROGRESSO_FILE'" "$PHP" | head -1 | cut -d: -f1)"
LINHA_ACAO="$(grep -n "if ((\$body\['acao'\] ?? '')" "$PHP" | head -1 | cut -d: -f1)"
check "e vem antes do 1o handler de ação"            "sim" \
  "$([ -n "$LINHA_CONST" ] && [ "$LINHA_CONST" -lt "$LINHA_ACAO" ] && echo sim || echo nao)"
check "a gravação é transação com trava"             "1" \
  "$(grep -c 'polaris_json_transacao(PLAY_PROGRESSO_FILE' "$PHP")"
# Mesmo padrão de NOTIFICACOES_LIMITE e RANKING_LIMITE_POR_PESSOA: o
# extrator de testes recorta função e não define(), então constante nua
# quebraria fora do polaris.php com "Undefined constant".
check "com teto por pessoa, lido com defensiva"      "1" \
  "$(grep -cF "defined('PLAY_LIMITE_POR_PESSOA') ? PLAY_LIMITE_POR_PESSOA : 60" "$PHP")"

echo ""
echo "=== No menu, no grupo que já existe ==="
# Guia escrito e guia em vídeo são o MESMO assunto. Grupo novo partiria o
# assunto em dois, que é o defeito que o raio-X do menu apontou como o
# que mais aparece pra quem usa.
check "o item mora no grupo guias"                   "1" \
  "$(grep -c 'grupo: "guias", Icon: IconVisao, nome: "Guias em vídeo"' "$FONTE")"
check "e não nasceu grupo novo pra ele"              "0" \
  "$(grep -c 'key: "play"' "$FONTE")"
check "a tela tem título e sobrenome"                "1" \
  "$(grep -c 'play:                  \["Guias",    "Guias em vídeo"\]' "$FONTE")"

echo ""
echo "=== O pacote leva o que a tela precisa ==="
# O pacote já levou UM dos 33 guias uma vez, e os outros 32 davam 404. O
# guias-capitulos.json tem o mesmo peso: sem ele a área sobe e mostra
# zero capítulo em todo guia — quebra silenciosa.
PAC="$(mktemp -d)"
node "$RAIZ/ferramentas/montar-pacote.js" v2.9.0 "$PAC" >/dev/null 2>&1
check "guias-capitulos.json vai no pacote"           "1" \
  "$([ -f "$PAC/pacote/guias-capitulos.json" ] && echo 1 || echo 0)"
check "e a pasta de vídeo é varrida, não listada"    "1" \
  "$(grep -c "readdirSync(path.join(RAIZ, 'videos/guias'))" "$RAIZ/ferramentas/montar-pacote.js")"
rm -rf "$PAC"

resumo "Polaris Play"
