#!/usr/bin/env bash
# O pacote de implantação tem que subir sozinho — sem contar com sorte.
#
# POR QUE ESTA SUÍTE EXISTE
# O pacote v12 levava o polaris.php e não levava o estado.php, que o
# polaris.php exige na linha 54. Na 3.0 não deu em nada, porque o
# estado.php já estava lá de um pacote anterior. Na RAIZ, que rodava o
# polaris.php antigo, a API morreu no segundo em que o upload terminou.
#
# Nenhuma das 19 suítes pegou isso, e o motivo é constrangedor: a
# subir_app_completo() do lib.sh copia TODOS os *.php do repositório pro
# fixture. Ela testa o repositório, não o pacote. O que vai pro servidor
# nunca tinha sido testado como o servidor recebe.
#
# Esta suíte instala o PACOTE, e só ele, nas DUAS profundidades reais, e
# chama a API de verdade. Se faltar arquivo, ela morre igual morreu lá.
#
# Uso: bash tests/pacote_test.sh

source "$(dirname "${BASH_SOURCE[0]}")/lib.sh"

ROOT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
TMP="$(mktemp -d)"
trap 'rm -rf "$TMP"; [ -n "${PID_PACOTE:-}" ] && kill "$PID_PACOTE" 2>/dev/null' EXIT

echo "=== O montador fecha a conta antes de fechar o zip ==="
if node "$ROOT_DIR/ferramentas/montar-pacote.js" v-teste "$TMP/pacote" > "$TMP/montagem.log" 2>&1; then
  check "montador aceita o pacote atual" "sim" "sim"
else
  check "montador aceita o pacote atual" "sim" "nao — veja $TMP/montagem.log"
fi
check "o pacote leva o estado.php" "sim" \
  "$([ -f "$TMP/pacote/pacote/api/estado.php" ] && echo sim || echo nao)"
check "o pacote leva o polaris.php" "sim" \
  "$([ -f "$TMP/pacote/pacote/api/polaris.php" ] && echo sim || echo nao)"
check "o pacote leva o MANIFESTO" "sim" \
  "$([ -f "$TMP/pacote/pacote/MANIFESTO.txt" ] && echo sim || echo nao)"

echo ""
echo "=== O montador RECUSA quando falta dependência (o caso do v12) ==="
# Cópia do montador sem o estado.php na lista — exatamente o v12.
sed "/'estado.php',/d" "$ROOT_DIR/ferramentas/montar-pacote.js" > "$TMP/montador-quebrado.js"
if POLARIS_RAIZ="$ROOT_DIR" node "$TMP/montador-quebrado.js" v-quebrado "$TMP/quebrado" > "$TMP/quebrado.log" 2>&1; then
  check "montador recusa pacote sem o estado.php" "recusa" "aceitou"
else
  check "montador recusa pacote sem o estado.php" "recusa" "recusa"
fi
check "e diz qual arquivo faltou" "sim" \
  "$(grep -q "estado.php" "$TMP/quebrado.log" && echo sim || echo nao)"

echo ""
echo "=== Os agentes no pacote ==="
check "o guia dos agentes NÃO vai dentro do pacote (nenhum .md sai no zip)" "nao" \
  "$([ -f "$TMP/pacote/pacote/LEIA-AGENTES.md" ] && echo sim || echo nao)"
check "mas o roteiro diz onde ele está (ao lado do zip)" "sim" \
  "$(grep -q 'AO LADO do zip' "$TMP/pacote/pacote/LEIA-COMO-SUBIR-E-TESTAR.md" && echo sim || echo nao)"
check "o roteiro tem a seção dos agentes e os passos de conferência" "sim" \
  "$(grep -q '^## 3b. Os agentes' "$TMP/pacote/pacote/LEIA-COMO-SUBIR-E-TESTAR.md" && grep -q 'Os agentes aparecem, todos pausados' "$TMP/pacote/pacote/LEIA-COMO-SUBIR-E-TESTAR.md" && echo sim || echo nao)"
check "o roteiro diz que todos nascem pausados" "sim" \
  "$(grep -q 'Todos nascem PAUSADOS' "$TMP/pacote/pacote/LEIA-COMO-SUBIR-E-TESTAR.md" && echo sim || echo nao)"
check "o roteiro avisa que nada foi testado contra serviço real" "sim" \
  "$(grep -q 'Os agentes contra servicos reais' "$TMP/pacote/pacote/LEIA-COMO-SUBIR-E-TESTAR.md" && echo sim || echo nao)"
# O roteiro cita constantes do config; se citar uma que o exemplo não descreve, o montador recusa.
sed "s/'POLARIS_AGENDA_FUSO',/'POLARIS_AGENDA_FUSO', 'POLARIS_CONSTANTE_QUE_NAO_EXISTE',/" "$ROOT_DIR/ferramentas/montar-pacote.js" > "$TMP/montador-agentes.js"
if POLARIS_RAIZ="$ROOT_DIR" node "$TMP/montador-agentes.js" v-agentes "$TMP/agentes" > "$TMP/agentes.log" 2>&1; then
  check "montador recusa roteiro que cita constante sem descrição no exemplo" "recusa" "aceitou"
else
  check "montador recusa roteiro que cita constante sem descrição no exemplo" "recusa" "recusa"
fi
check "e diz qual constante" "sim" \
  "$(grep -q 'POLARIS_CONSTANTE_QUE_NAO_EXISTE' "$TMP/agentes.log" && echo sim || echo nao)"

# --- Instala o pacote como o servidor recebe, nas duas profundidades ----
# A diferença que importa: só entra no docroot o que o pacote leva. Nada
# de copiar o repositório inteiro, que é o que escondeu o defeito.
instalar_pacote() {
  local base="$1" sub="$2"
  local alvo="$base/public_html"; [ -n "$sub" ] && alvo="$alvo/$sub"
  mkdir -p "$alvo/api" "$alvo/videos" "$base/polaris-secrets"
  cp "$TMP/pacote/pacote/index.html" "$TMP/pacote/pacote/manifest.json" "$TMP/pacote/pacote/sw.js" "$alvo/"
  cp "$TMP/pacote/pacote/api/"*.php "$alvo/api/"
  cat > "$base/polaris-secrets/config.php" <<'PHPCONF'
<?php
define('ANTHROPIC_API_KEY', 'chave-de-teste-nunca-usada');
define('ALLOWED_ORIGIN', 'http://127.0.0.1');
define('CLAUDE_MODEL_HAIKU', 'claude-haiku-4-5-20251001');
define('CLAUDE_MODEL_SONNET', 'claude-sonnet-5');
define('POLARIS_ENCRYPTION_KEY', '01234567890123456789012345678901');
define('LIMITE_DIARIO_NAO_ADMIN', 1.0);
define('DB_HOST', '127.0.0.1');
define('DB_NAME', 'nunca_conectado_nos_testes');
define('DB_USER', 'nunca_conectado_nos_testes');
define('DB_PASS', 'nunca_conectado_nos_testes');
define('POLARIS_USERS', [
    'TOKEN_MASTER' => ['slug' => 'chefe', 'nome' => 'Chefe', 'admin' => true, 'master_admin' => true],
]);
PHPCONF
}

testar_instalacao() {
  local nome="$1" porta="$2" sub="$3"
  # PORTA OCUPADA MENTE, E ESTA FUNÇÃO ESTAVA DESPROTEGIDA.
  # A lib.sh tem porta_ocupada() justamente pra isto, mas quem sobe o
  # servidor aqui é este arquivo, direto, sem passar por subir_polaris —
  # então o guarda nunca rodava. Com outra coisa atendendo na porta, o
  # laço de espera abaixo dá por pronto na primeira volta e a suíte inteira
  # roda contra o servidor errado: aconteceu, e apareceu como "a API NÃO
  # responde 500 (obtido 501)", que não diz nada sobre a causa.
  if porta_ocupada "$porta"; then
    check "$nome — a porta $porta está livre" "sim" "nao"
    return 1
  fi
  local base="$TMP/inst-$porta"
  instalar_pacote "$base" "$sub"
  php -S "127.0.0.1:${porta}" -t "$base/public_html" > "$base/servidor.log" 2>&1 &
  PID_PACOTE=$!
  local prefixo=""; [ -n "$sub" ] && prefixo="/$sub"
  local url="http://127.0.0.1:${porta}${prefixo}/api/polaris.php"
  for _ in $(seq 1 40); do curl -s -o /dev/null --max-time 1 "$url" && break; sleep 0.25; done

  local codigo corpo
  codigo=$(curl -s -o /dev/null -w '%{http_code}' -X POST "$url" \
    -H 'X-Forwarded-Proto: https' -H 'X-Polaris-Token: TOKEN_MASTER' \
    -H 'Content-Type: application/json' -d '{"acao":"usuarios"}')
  corpo=$(curl -s -X POST "$url" \
    -H 'X-Forwarded-Proto: https' -H 'X-Polaris-Token: TOKEN_MASTER' \
    -H 'Content-Type: application/json' -d '{"acao":"usuarios"}')

  echo ""
  echo "=== ${nome} ==="
  check "a API NÃO responde 500" "200" "$codigo"
  check "e o master é reconhecido como master" "true" "$(echo "$corpo" | campo master)"
  # grep -c imprime "0" e SAI COM 1 quando não acha nada. Com "|| echo 0"
  # o zero saía duas vezes e a comparação nunca batia — erro do teste, não
  # do que estava sendo testado.
  local fatais
  fatais=$(grep -c "Failed opening required" "$base/servidor.log" 2>/dev/null | head -1)
  check "nenhum fatal de require no log do servidor" "0" "${fatais:-0}"
  kill "$PID_PACOTE" 2>/dev/null; PID_PACOTE=""
  sleep 0.3
}

testar_instalacao "Pacote instalado na RAIZ (config 2 níveis acima)" 8908 ""
testar_instalacao "Pacote instalado na 3.0 (config 3 níveis acima)"  8909 "3.0"

echo ""
echo "=== Presença não é posição: cada require na pasta de quem chama ==="
# O cadastro quebrou em produção por causa disso. cadastro.php mora na RAIZ
# do site (não em api/) e faz require_once __DIR__ . '/estado.php' — a
# PRÓPRIA pasta. O pacote entregava estado.php só dentro de api/; a
# conferência de dependência dava por satisfeita ("está no pacote") e o
# cadastro morria com erro 500 no primeiro visitante.
RAIZ_PKG="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
MONTADOR_POS="$RAIZ_PKG/ferramentas/montar-pacote.js"
SAIDA_POS="$(mktemp -d)"
node "$MONTADOR_POS" teste "$SAIDA_POS" > /dev/null 2>&1
check "estado.php ao lado do cadastro.php" "sim" \
  "$([ -f "$SAIDA_POS/pacote/estado.php" ] && echo sim || echo nao)"
check "e também dentro de api/"            "sim" \
  "$([ -f "$SAIDA_POS/pacote/api/estado.php" ] && echo sim || echo nao)"
# planos.html chama '/api/checkout_self_service.php' — caminho absoluto, ou
# seja a instalação da RAIZ. Entregar só em 3.0/api/ dá 404 no "Comprar".
check "o checkout vai pra raiz também" "1" \
  "$(grep -cE "\\['checkout_self_service.php', *'api/checkout_self_service.php', *'raiz" "$MONTADOR_POS")"
rm -rf "$SAIDA_POS"

echo ""
echo "=== E o montador RECUSA quando a posição não bate ==="
CLONE_POS="$(mktemp -d)"; cp -r "$RAIZ_PKG"/. "$CLONE_POS/" 2>/dev/null
python3 - "$CLONE_POS" <<'PYSED'
import pathlib, sys
p = pathlib.Path(sys.argv[1] + '/ferramentas/montar-pacote.js')
s = p.read_text(encoding='utf-8')
alvo = "  ['estado.php',                       'estado.php',                       'raiz do site'],\n"
assert alvo in s, 'a linha do estado.php na raiz sumiu do montador'
p.write_text(s.replace(alvo, '', 1), encoding='utf-8')
PYSED
SAIDA_POS2="$(mktemp -d)"
POLARIS_RAIZ="$CLONE_POS" node "$CLONE_POS/ferramentas/montar-pacote.js" teste "$SAIDA_POS2" > /dev/null 2>&1
check "recusou montar (código de saída 1)" "1" "$?"
rm -rf "$CLONE_POS" "$SAIDA_POS2"

resumo "Pacote de implantação"
