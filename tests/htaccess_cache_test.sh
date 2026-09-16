#!/usr/bin/env bash
# O .htaccess de cache — a regra que não pode ser quebrada por engano.
#
# A implantação aqui é troca de arquivo pelo cPanel, com o MESMO NOME (a
# conferência de subida é comparação de bytes). Não existe nome novo por
# versão. Então guardar por tempo longo qualquer arquivo que muda a cada
# subida é um jeito silencioso de fazer gente ficar presa numa versão
# velha, sem erro nenhum aparecendo em lugar nenhum.
#
# É o tipo de coisa que só dá as caras semanas depois, com alguém dizendo
# "aqui não mudou nada". Por isso virou teste: se um dia alguém acrescentar
# html, json ou sw.js na lista de max-age longo, esta suíte falha na hora.
#
# A parte estática roda em qualquer lugar (só lê o arquivo). A parte de
# cabeçalho de verdade só roda se houver um Apache instalado na máquina —
# em máquina sem Apache ela é pulada, não falha.
#
# Conferido uma vez contra Apache 2.4.58 de verdade, com mod_headers:
#   /                      Cache-Control: no-cache
#   /sw.js                 Cache-Control: no-cache, no-store, must-revalidate
#   /urso-mascote.png      Cache-Control: public, max-age=86400
#   /videos/...mp4         Cache-Control: public, max-age=604800
#   /qualquer.php          Cache-Control: no-store, ... + Pragma: no-cache
# e um segundo acesso baixou 140 KB no lugar de 3.751 KB.
#
# Uso: bash tests/htaccess_cache_test.sh

source "$(dirname "${BASH_SOURCE[0]}")/lib.sh"

ROOT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
HT="$ROOT_DIR/.htaccess"

# Devolve a política que o .htaccess aplica a um nome de arquivo. Em
# Apache, quando mais de um bloco casa, o ÚLTIMO "Header set" é o que
# vale — então a função varre na ordem e fica com o último que casou.
politica() {
  php -r '
    $ht = $argv[1]; $nome = $argv[2];
    $linhas = file($ht, FILE_IGNORE_NEW_LINES);
    $regex = null; $valor = "";
    foreach ($linhas as $l) {
      if (preg_match("#<FilesMatch\s+\"(.+)\"\s*>#", $l, $m)) { $regex = $m[1]; continue; }
      if (preg_match("#</FilesMatch>#", $l)) { $regex = null; continue; }
      if ($regex !== null && preg_match("#Header\s+always\s+set\s+Cache-Control\s+\"([^\"]*)\"#", $l, $m)) {
        if (preg_match("#" . str_replace("#", "\\#", $regex) . "#", $nome)) $valor = $m[1];
      }
    }
    echo $valor;
  ' "$HT" "$1"
}

# "É longo?" = guarda por mais de uma hora sem conferir com o servidor.
guarda_por_muito_tempo() {
  php -r '
    $cc = $argv[1];
    if ($cc === "") { echo "sem-regra"; exit; }
    if (strpos($cc, "no-store") !== false || strpos($cc, "no-cache") !== false) { echo "nao"; exit; }
    if (preg_match("#max-age=(\d+)#", $cc, $m) && (int)$m[1] > 3600) { echo "sim"; exit; }
    echo "nao";
  ' "$1"
}

echo "=== O arquivo existe e está inteiro ==="
check "existe .htaccess na raiz" "sim" "$([ -f "$HT" ] && echo sim || echo nao)"
check "toda regra de Header está dentro de <IfModule>" "sim" \
  "$(php -r '
     $t = file_get_contents($argv[1]);
     // remove os blocos IfModule inteiros; se sobrar algum Header, está solto
     $fora = preg_replace("#<IfModule[^>]*>.*?</IfModule>#s", "", $t);
     echo preg_match("#^\s*Header\s#m", $fora) ? "nao" : "sim";
   ' "$HT")"

echo ""
echo "=== O que muda a cada subida NÃO pode ficar guardado ==="
for arquivo in index.html guias/app-guia-completo.html manifest.json sw.js polaris.php api/core/router.php; do
  nome="$(basename "$arquivo")"
  check "$arquivo não fica guardado por tempo longo" "nao" "$(guarda_por_muito_tempo "$(politica "$nome")")"
done
check "index.html tem regra própria (não fica sem nenhuma)" "no-cache" "$(politica index.html)"
check "sw.js nunca é guardado (armadilha antiga do projeto)" "sim" \
  "$(case "$(politica sw.js)" in *no-store*) echo sim;; *) echo nao;; esac)"
check "PHP responde no-store" "sim" \
  "$(case "$(politica polaris.php)" in *no-store*) echo sim;; *) echo nao;; esac)"

echo ""
echo "=== O que é pesado e quase nunca muda PODE ficar guardado ==="
check "vídeo de abertura guardado por tempo longo" "sim" "$(guarda_por_muito_tempo "$(politica starspolaris-abertura.mp4)")"
check "vídeo de fundo do chat guardado por tempo longo" "sim" "$(guarda_por_muito_tempo "$(politica starspolaris-chat-bg.mp4)")"
check "urso guardado (1 dia)" "public, max-age=86400" "$(politica urso-mascote.png)"
check "ícone do PWA guardado (1 dia)" "public, max-age=86400" "$(politica icone-192.png)"

echo ""
echo "=== Todo arquivo que o app pede de verdade tem alguma regra ==="
# Sem regra o navegador decide sozinho, e aí volta o problema que este
# arquivo existe pra resolver.
for nome in index.html sw.js manifest.json urso-mascote.png icone-192.png \
            icone-180.png starspolaris-abertura.mp4 starspolaris-chat-bg.mp4 \
            urso-mini-filhote1.png polaris.php; do
  check "$nome tem regra" "sim" "$([ -n "$(politica "$nome")" ] && echo sim || echo nao)"
done

echo ""
echo "=== Cabeçalho de verdade, se houver Apache nesta máquina ==="
APACHE_BIN="$(command -v apache2 || command -v httpd || true)"
if [ -z "$APACHE_BIN" ]; then
  echo "  (pulado - nenhum Apache instalado aqui; a parte estática acima já rodou)"
else
  PORTA=8907
  DOC="$(mktemp -d)"; CONF="$(mktemp -d)"
  cp "$HT" "$DOC/.htaccess"
  echo "<html></html>" > "$DOC/index.html"
  echo "// sw" > "$DOC/sw.js"
  printf 'x' > "$DOC/urso-mascote.png"
  mkdir -p "$DOC/videos"; printf 'x' > "$DOC/videos/starspolaris-abertura.mp4"
  chmod -R a+rX "$DOC"
  MODULOS="$(dirname "$(dirname "$APACHE_BIN")")/lib/apache2/modules"
  [ -d "$MODULOS" ] || MODULOS=/usr/lib/apache2/modules
  cat > "$CONF/teste.conf" <<CONFEOF
ServerName 127.0.0.1
ServerRoot $CONF
PidFile $CONF/apache.pid
ErrorLog $CONF/erro.log
LoadModule mpm_prefork_module $MODULOS/mod_mpm_prefork.so
LoadModule authz_core_module $MODULOS/mod_authz_core.so
LoadModule headers_module $MODULOS/mod_headers.so
LoadModule mime_module $MODULOS/mod_mime.so
LoadModule dir_module $MODULOS/mod_dir.so
TypesConfig /etc/mime.types
Listen $PORTA
DocumentRoot $DOC
<Directory $DOC>
  AllowOverride All
  Require all granted
</Directory>
CONFEOF
  "$APACHE_BIN" -f "$CONF/teste.conf" -k start > /dev/null 2>&1
  for _ in $(seq 1 30); do curl -s -o /dev/null --max-time 1 "http://127.0.0.1:$PORTA/index.html" && break; sleep 0.2; done

  cabecalho() { curl -sI "http://127.0.0.1:$PORTA/$1" | grep -i '^cache-control:' | cut -d' ' -f2- | tr -d '\r'; }
  check "Apache aplica a regra de index.html" "no-cache" "$(cabecalho index.html)"
  check "Apache aplica a regra de sw.js" "no-cache, no-store, must-revalidate" "$(cabecalho sw.js)"
  check "Apache aplica a regra do urso" "public, max-age=86400" "$(cabecalho urso-mascote.png)"
  check "Apache aplica a regra do vídeo" "public, max-age=604800" "$(cabecalho videos/starspolaris-abertura.mp4)"
  check "o .htaccess não derruba o servidor (500)" "200" \
    "$(curl -s -o /dev/null -w '%{http_code}' "http://127.0.0.1:$PORTA/index.html")"

  "$APACHE_BIN" -f "$CONF/teste.conf" -k stop > /dev/null 2>&1
  sleep 0.5
  rm -rf "$DOC" "$CONF"
fi

echo ""
echo "=== O urso pesa pouco e desce uma vez ==="
# ISTO ERA UM ITEM DA LISTA DE PENDÊNCIAS ATÉ 16/09, E O ITEM NÃO EXISTIA.
#
# Uma nota de 09/09 dizia "urso-mascote.png continua descendo duas vezes
# (430 KB cada)". As duas metades estavam erradas:
#
#   - o peso. O arquivo foi comprimido de 440 KB para 39 KB naquela mesma
#     semana, e a nota ficou com o número velho.
#   - o mecanismo. Ele veio do conserto do fundo de galáxia, onde DOIS
#     elementos <video> com o mesmo endereço abriam DUAS requisições — isso
#     é verdade para <video>, e não é para <img>. Medido no Chromium com os
#     oito <img> do app apontando pro mesmo arquivo: 1 requisição, 39.562
#     bytes. O navegador reaproveita.
#
# Fica aqui o que é do produto e pode regredir de verdade: o tamanho. Se
# alguém trocar o urso por um PNG de 400 KB outra vez, esta linha acusa —
# e nenhum teste precisa afirmar como o navegador faz cache.
BYTES_URSO="$(stat -c%s "$ROOT_DIR/urso-mascote.png" 2>/dev/null || echo 0)"
check "o urso cabe em 60 KB" "sim" \
  "$([ "$BYTES_URSO" -gt 0 ] && [ "$BYTES_URSO" -le 61440 ] && echo sim || echo "nao ($BYTES_URSO bytes)")"
# Oito usos hoje, todos <img>. Se um dia ele virar <video>, aí sim cada
# elemento abre a própria requisição — e a conta muda.
check "e é sempre <img>, nunca <video>" "0" \
  "$(grep -c '<video[^>]*urso-mascote' "$ROOT_DIR/index-integrado.html")"

resumo "Cache do .htaccess"
