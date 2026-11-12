#!/usr/bin/env bash
# Qual versão está de fato no ar?
#
# O polaris.php declara POLARIS_VERSION e POLARIS_BUILD_DATE desde sempre, e
# o comentário em cima delas diz, com todas as letras, que servem pro "rodapé
# do app e no endpoint 'versao' — nunca mais fica dúvida de qual código está
# rodando de fato no servidor". O endpoint existia. O rodapé nunca foi feito.
# Pra saber a versão era preciso abrir o PHP no servidor por FTP.
#
# E a data era pior que ausente: '2026-07-30' escrita à mão, seis semanas
# depois do dia 30/07, em constante que só muda se alguém lembrar. Data
# errada num rodapé parece confirmação de deploy. Agora quem carimba é o
# montador, que é quem sabe o dia em que o pacote foi fechado.
#
# Uso: bash tests/versao_build_test.sh

source "$(dirname "${BASH_SOURCE[0]}")/lib.sh"
RAIZ="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
FONTE="$RAIZ/index-integrado.html"
MONTADOR="$RAIZ/ferramentas/montar-pacote.js"

echo "=== O servidor responde a versão, e sem exigir token ==="
# É de propósito que não exija: a tela de ENTRADA precisa mostrar a versão
# antes de qualquer login, que é justamente quando se confere um deploy.
subir_polaris 8832 || { echo "FALHA: fixture não subiu"; exit 1; }
trap derrubar_polaris EXIT

SEM_TOKEN="$(curl -s -X POST "$BASE/api/polaris.php" -H 'X-Forwarded-Proto: https' \
              -H 'Content-Type: application/json' -d '{"acao":"versao"}')"
VERSAO_PHP="$(grep -o "define('POLARIS_VERSION', '[^']*'" "$RAIZ/polaris.php" | grep -o "v[0-9.]*")"
check "responde sem token"       "$VERSAO_PHP" "$(echo "$SEM_TOKEN" | campo versao)"
check "e manda a data de build"  "sim"         "$(echo "$SEM_TOKEN" | campo build | grep -qE '^[0-9]{4}-[0-9]{2}-[0-9]{2}$' && echo sim || echo nao)"

echo ""
echo "=== A tela de entrada pede e desenha ==="
check "existe um gancho único"      "1" "$(grep -c 'function useVersaoServidor()' "$FONTE")"
# UMA busca, não uma por tela. Duas telas mostram a versão (a de entrada e a
# barra da Central Master); duas cópias da busca é o começo de duas versões.
check "e a busca acontece só nele"  "1" "$(grep -c 'acao: \"versao\"' "$FONTE")"
# a definição também casa em "useVersaoServidor()"; conta só quem CHAMA
check "as duas telas usam o gancho" "2" "$(grep -c '= useVersaoServidor()' "$FONTE")"
check "desenha versão e build"      "1" "$(grep -c 'versaoServidor.versao} · build {versaoServidor.build' "$FONTE")"
check "e sem token, como o endpoint" "0" "$(grep -A4 'acao: \"versao\"' "$FONTE" | grep -c 'X-Polaris-Token')"
check "chegou no compilado"         "sim" "$(grep -q 'useVersaoServidor' "$RAIZ/index.html" && echo sim || echo nao)"

echo "  --- e nenhuma versão escrita à mão no front:"
# A barra da Central Master dizia "StarsPolaris · v2.5.0" em texto fixo, e
# envelheceu no instante em que o polaris.php virou v2.6.0. Duas fontes pra
# mesma verdade: uma delas sempre vira mentira. Comentário não conta.
VERSAO_FIXA=$(grep -oE 'v[0-9]+\.[0-9]+\.[0-9]+' "$FONTE" | wc -l | tr -d ' ')
VERSAO_EM_COMENTARIO=$(grep -E '^\s*//' "$FONTE" | grep -oE 'v[0-9]+\.[0-9]+\.[0-9]+' | wc -l | tr -d ' ')
check "zero versões fixas fora de comentário" "0" "$((VERSAO_FIXA - VERSAO_EM_COMENTARIO))"

echo ""
echo "=== O montador carimba a data, o repositório não muda ==="
ler_build() { grep -o "define('POLARIS_BUILD_DATE', '[^']*'" "$1" | grep -o '[0-9-]\{10\}'; }
ANTES="$(ler_build "$RAIZ/polaris.php")"
SOMA_ANTES="$(md5sum "$RAIZ/polaris.php" | cut -d' ' -f1)"
SAIDA="$(mktemp -d)"
node "$MONTADOR" teste "$SAIDA" > /dev/null 2>&1
HOJE="$(date -u +%F)"
check "pacote carimbado com hoje"  "$HOJE"  "$(ler_build "$SAIDA/pacote/api/polaris.php")"
# O carimbo é só na cópia. Se ele escrevesse no repositório, cada montagem
# viraria uma alteração de código a mais pra revisar — e a data do repo
# passaria a ser a do último build, não a da última edição de verdade.
check "repositório com a data antiga" "$ANTES" "$(ler_build "$RAIZ/polaris.php")"
check "e o arquivo do repo intacto"   "$SOMA_ANTES" "$(md5sum "$RAIZ/polaris.php" | cut -d' ' -f1)"
rm -rf "$SAIDA"

echo ""
echo "=== E RECUSA carimbar no escuro ==="
# Se a constante mudar de forma (ou virar duas), um carimbo silencioso
# escreveria a data em lugar nenhum e o rodapé mentiria com cara de verdade.
CLONE="$(mktemp -d)"; cp -r "$RAIZ"/. "$CLONE/" 2>/dev/null
sed -i "s/define('POLARIS_BUILD_DATE', '[0-9-]*')/define(\"POLARIS_BUILD_DATE\", \"2026-01-01\")/" "$CLONE/polaris.php"
SAIDA2="$(mktemp -d)"
POLARIS_RAIZ="$CLONE" node "$MONTADOR" teste "$SAIDA2" > /dev/null 2>&1
check "constante sumiu: recusou" "1" "$?"
rm -rf "$CLONE" "$SAIDA2"

CLONE2="$(mktemp -d)"; cp -r "$RAIZ"/. "$CLONE2/" 2>/dev/null
sed -i "s|^if (!defined('POLARIS_BUILD_DATE')).*|&\nif (!defined('X')) define('POLARIS_BUILD_DATE', '2026-01-01');|" "$CLONE2/polaris.php"
SAIDA3="$(mktemp -d)"
POLARIS_RAIZ="$CLONE2" node "$MONTADOR" teste "$SAIDA3" > /dev/null 2>&1
check "duas fontes de verdade: recusou" "1" "$?"
rm -rf "$CLONE2" "$SAIDA3"

echo ""
echo "=== E o JSX compila — nenhuma suíte conferia isso ==="
# Achado em 15/09: quebrei o index-integrado.html pondo um comentário JSX
# dentro de uma expressão, o compilador recusou, e as 59 suítes passaram
# mesmo assim. Nenhuma delas compilava — elas conferem TEXTO no fonte e no
# compilado, então um compilado velho continua respondendo certo às
# conferências antigas enquanto a mudança nova simplesmente não chegou.
#
# É a mesma família do pacote que levava 1 de 33 guias: a peça existe, o
# teste olha pro lugar errado, e a falha só aparece pra quem usa.
SAIDA_JSX="$(mktemp -d)"
node "$RAIZ/ferramentas/compilar-index.js" "$RAIZ/index-integrado.html" "$SAIDA_JSX/index.html" > /dev/null 2>&1
check "o compilador aceita o fonte de hoje" "0" "$?"
check "e produziu arquivo com conteúdo"     "sim" \
  "$([ -s "$SAIDA_JSX/index.html" ] && echo sim || echo nao)"
# A raiz é o front oficial (decisão do dono, 12/11/2026). O hash dela tem
# que ser o registrado no README; se o arquivo mudar sem registro, o teste acusa.
HASH_README="$(grep 'Hash oficial do index.html da raiz (sha256)' "$RAIZ/README.md" | grep -o -E '[0-9a-f]{64}' | head -1)"
HASH_RAIZ="$(sha256sum "$RAIZ/index.html" | cut -d' ' -f1)"
check "sha256 do index.html da raiz é igual ao hash registrado no README" "sim" \
  "$([ -n "$HASH_README" ] && [ "$HASH_README" = "$HASH_RAIZ" ] && echo sim || echo "NAO — README: ${HASH_README:-ausente} raiz: $HASH_RAIZ")"
rm -rf "$SAIDA_JSX"

resumo "Versão e data de build"
