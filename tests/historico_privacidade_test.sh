#!/usr/bin/env bash
# Quem pode ler a conversa privada de quem.
#
# A tela "Memória -> Ver histórico" mostra uma fileira com o nome de
# todas as pessoas. Ela era liberada por ADMIN, não por Master — e
# 'Gestão de Admins' existe justamente pra criar admins. Cada admin novo
# passava a ler a conversa de todo mundo, inclusive a do dono do
# sistema, sem que ninguém tivesse decidido isso. Conversa de titular é
# dado pessoal; quem lê tem que ser uma pessoa, não um cargo que se
# distribui.
#
# Ordem de 11/09/2026: só Master.
#
# O que NÃO podia quebrar junto, e é metade deste teste:
#   - o próprio histórico continua de todo mundo;
#   - responsável continua lendo o do filho (art. 14 da LGPD — é dever
#     de quem responde por um menor, o oposto de vigiar terceiro);
#   - a ação 'usuarios' continua devolvendo a lista pro admin, porque
#     ela também alimenta "Fotos e vídeos" e a tela de entrada. Mexer
#     nela pra resolver o histórico derrubaria as duas.
#
# Uso: bash tests/historico_privacidade_test.sh

source "$(dirname "${BASH_SOURCE[0]}")/lib.sh"
RAIZ="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
FONTE="$RAIZ/index-integrado.html"
PORTA=8861

# Fixture própria: a de lib.sh não tem conta infantil, e 'crianca'/
# 'responsavel' só existem em POLARIS_USERS (o pré-cadastro não propaga
# esses campos — ver polaris_todos_usuarios()). Sem isso, o caso do
# responsável não teria como ser provado.
porta_ocupada "$PORTA" && exit 1
FIX="$(mktemp -d)"
mkdir -p "$FIX/polaris-secrets" "$FIX/public_html/api"
cp "$RAIZ"/*.php "$FIX/public_html/api/" 2>/dev/null
cat > "$FIX/polaris-secrets/config.php" <<'PHPC'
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
    'TOKEN_MASTER' => ['slug' => 'chefe',  'nome' => 'Chefe',  'admin' => true, 'master_admin' => true],
    'TOKEN_ADMIN'  => ['slug' => 'gestor', 'nome' => 'Gestor', 'admin' => true],
    'TOKEN_COMUM'  => ['slug' => 'comum',  'nome' => 'Comum',  'admin' => false],
    'TOKEN_PAI'    => ['slug' => 'pai',    'nome' => 'Pai',    'admin' => false],
    'TOKEN_FILHO'  => ['slug' => 'filho',  'nome' => 'Filho',  'admin' => false, 'crianca' => true, 'responsavel' => 'pai'],
    'TOKEN_ALHEIO' => ['slug' => 'alheio', 'nome' => 'Alheio', 'admin' => false, 'crianca' => true, 'responsavel' => 'outra-pessoa'],
]);
PHPC
php -S "127.0.0.1:${PORTA}" -t "$FIX/public_html" > "$FIX/log" 2>&1 &
PID=$!
BASE="http://127.0.0.1:${PORTA}"
for _ in $(seq 1 40); do curl -s -o /dev/null --max-time 1 "$BASE/api/polaris.php" && break; sleep 0.25; done
trap 'kill "$PID" 2>/dev/null; rm -rf "$FIX"' EXIT

# Devolve o slug cujo histórico REALMENTE veio — a ação 'historico'
# sempre responde com 'usuario', que é o alvo depois da permissão.
de_quem() {
  local token="$1" pedido="$2"
  polaris_post "$token" "{\"acao\":\"historico\",\"usuario\":\"$pedido\"}" | campo usuario
}

echo "=== Todo mundo lê o próprio (isso não podia mudar) ==="
check "master lê o próprio" "chefe"  "$(de_quem TOKEN_MASTER chefe)"
check "admin lê o próprio"  "gestor" "$(de_quem TOKEN_ADMIN gestor)"
check "comum lê o próprio"  "comum"  "$(de_quem TOKEN_COMUM comum)"
check "sem pedir ninguém, cai no próprio" "comum" \
  "$(polaris_post TOKEN_COMUM '{"acao":"historico"}' | campo usuario)"

echo ""
echo "=== O MASTER continua lendo o de qualquer um ==="
check "master lê o do gestor" "gestor" "$(de_quem TOKEN_MASTER gestor)"
check "master lê o do comum"  "comum"  "$(de_quem TOKEN_MASTER comum)"

echo ""
echo "=== O ADMIN COMUM não lê mais o dos outros (a mudança) ==="
# Fail-safe: não dá erro, devolve o próprio. Um erro contaria pro admin
# que aquela pessoa existe; devolver o próprio não conta nada.
check "admin pedindo o do master recebe o DELE" "gestor" "$(de_quem TOKEN_ADMIN chefe)"
check "admin pedindo o do comum recebe o DELE"  "gestor" "$(de_quem TOKEN_ADMIN comum)"
check "e responde 200, não erro"                "200" \
  "$(polaris_status TOKEN_ADMIN '{"acao":"historico","usuario":"chefe"}')"

echo ""
echo "=== O usuário comum nunca leu, e continua não lendo ==="
check "comum pedindo o do master recebe o DELE" "comum" "$(de_quem TOKEN_COMUM chefe)"

echo ""
echo "=== Responsável por conta infantil NÃO foi junto ==="
# Esta é a regressão mais provável desta mudança: trocar admin por master
# sem olhar teria tirado do pai o acesso ao histórico do filho menor.
check "pai lê o do filho"                  "filho" "$(de_quem TOKEN_PAI filho)"
check "mas não o de criança de outro"      "pai"   "$(de_quem TOKEN_PAI alheio)"
check "e nem o de um adulto qualquer"      "pai"   "$(de_quem TOKEN_PAI comum)"
check "admin também não lê o do filho"     "gestor" "$(de_quem TOKEN_ADMIN filho)"

echo ""
echo "=== Mexer na mensagem do outro segue a MESMA regra ==="
# Ler e editar tinham que andar juntos: sem isso, o admin perderia a
# leitura e continuaria podendo excluir/arquivar mensagem alheia.
#
# Estas ações só respondem {"ok":true} — não dizem em quem mexeram. Então
# a prova é por EFEITO: semeia o histórico das duas pessoas com o mesmo
# 'ts', manda o admin excluir "a do chefe", e confere quem apagou.
# O arquivo é semeado com a MESMA função que o polaris.php usa em
# produção, recortada com tests/extrair_funcoes.php — nada de uma versão
# de teste da criptografia.
SEMEIA="$FIX/semeia.php"
php "$RAIZ/tests/extrair_funcoes.php" "$FIX/cripto.php" \
  polaris_encrypt polaris_decrypt polaris_mac_key polaris_write_memory_arquivo polaris_read_memory_arquivo > /dev/null
cat > "$SEMEIA" <<'PHPSEED'
<?php
define('POLARIS_ENCRYPTION_KEY', '01234567890123456789012345678901');
// estado.php e a biblioteca real de leitura/escrita com lock (nao e um
// front controller), entao entra inteiro — nada simulado.
require $argv[3];
require $argv[1];
foreach (['chefe', 'gestor'] as $slug) {
    polaris_write_memory_arquivo($argv[2] . '/memory-' . $slug . '.enc',
        [['role' => 'user', 'content' => 'mensagem de ' . $slug, 'ts' => 777]]);
}
PHPSEED
php "$SEMEIA" "$FIX/cripto.php" "$FIX/polaris-secrets" "$RAIZ/estado.php"

excluida_de() {
  polaris_post TOKEN_MASTER "{\"acao\":\"historico\",\"usuario\":\"$1\",\"mostrar_excluidas\":true}" \
    | php -r '$d=json_decode(stream_get_contents(STDIN),true);
              foreach ($d["historico"] ?? [] as $m) if (($m["ts"]??0)==777) { echo empty($m["excluida"])?"nao":"sim"; return; }
              echo "SEM-MENSAGEM";'
}

check "semeadura funcionou (chefe intacto)"  "nao" "$(excluida_de chefe)"
check "semeadura funcionou (gestor intacto)" "nao" "$(excluida_de gestor)"

# O admin manda excluir a mensagem DO CHEFE.
polaris_post TOKEN_ADMIN '{"acao":"excluir_mensagem_historico","usuario":"chefe","ts":777}' > /dev/null
check "a do chefe continua intacta"       "nao" "$(excluida_de chefe)"
check "quem foi excluída foi a do ADMIN"  "sim" "$(excluida_de gestor)"

# E o master consegue mesmo — senão o teste acima passaria por acidente,
# provando só que a ação não funciona pra ninguém.
polaris_post TOKEN_MASTER '{"acao":"restaurar_mensagem_historico","usuario":"gestor","ts":777}' > /dev/null
check "master restaura a do gestor"       "nao" "$(excluida_de gestor)"
polaris_post TOKEN_MASTER '{"acao":"excluir_mensagem_historico","usuario":"chefe","ts":777}' > /dev/null
check "e o master exclui a do chefe"      "sim" "$(excluida_de chefe)"

echo ""
echo "=== A ação 'usuarios' NÃO foi mexida (Fotos e vídeos depende dela) ==="
R_ADM="$(polaris_post TOKEN_ADMIN '{"acao":"usuarios"}')"
check "admin continua recebendo a lista" "true" "$(echo "$R_ADM" | campo admin)"
check "e ela não vem vazia"              "nao"  \
  "$(echo "$R_ADM" | php -r '$d=json_decode(stream_get_contents(STDIN),true); echo count($d["usuarios"]??[]) ? "nao":"sim";')"
check "mas o admin não é master"         "false" "$(echo "$R_ADM" | campo master)"
check "o master é"                       "true"  "$(polaris_post TOKEN_MASTER '{"acao":"usuarios"}' | campo master)"
check "e nenhum token vaza na lista"     "0"     "$(echo "$R_ADM" | grep -c 'TOKEN_')"
check "comum sem filho recebe lista vazia" "sim" \
  "$(polaris_post TOKEN_COMUM '{"acao":"usuarios"}' | php -r '$d=json_decode(stream_get_contents(STDIN),true); echo count($d["usuarios"]??[]) ? "nao":"sim";')"
check "pai recebe só o filho"              "1"   \
  "$(polaris_post TOKEN_PAI '{"acao":"usuarios"}' | php -r '$d=json_decode(stream_get_contents(STDIN),true); echo count($d["usuarios"]??[]);')"

echo ""
echo "=== E a tela esconde a fileira de quem não pode ==="
check "a trava do backend cobra master"  "1" \
  "$(grep -c 'function polaris_slug_historico_permitido($usuarioSolicitado, $currentUserSlug, $currentUserIsMaster)' "$RAIZ/polaris.php")"
check "os 2 chamadores passam master"    "2" \
  "$(grep -c 'polaris_slug_historico_permitido($body\[.usuario.\] ?? null, $currentUserSlug, $currentUserIsMasterAdmin)' "$RAIZ/polaris.php")"
check "nenhum chamador passa admin"      "0" \
  "$(grep -c 'polaris_slug_historico_permitido($body\[.usuario.\] ?? null, $currentUserSlug, $currentUserIsAdmin)' "$RAIZ/polaris.php")"
check "a fileira do histórico é condicionada" "1" \
  "$(grep -c 'usuarios.length > 0 && (souMasterAdmin || !souAdmin)' "$FONTE")"
# Fotos e vídeos usa a MESMA lista e continua sendo admin — a condição
# nova não pode ter vazado pra lá.
check "e a de Fotos e vídeos NÃO"             "1" \
  "$(grep -c '^            {usuarios.length > 0 && ($' "$FONTE")"
check "o compilado saiu com a condição"       "1" \
  "$(grep -c 'souMasterAdmin || !souAdmin' "$RAIZ/index.html")"

resumo "Privacidade do histórico"
