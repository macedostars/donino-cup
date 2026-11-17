#!/usr/bin/env bash
# A jornada de quem se cadastra a partir de agora, do clique ao login.
#
# Duas coisas, as duas do mesmo tipo — dois lugares que precisam concordar
# e não concordam:
#
# 1. QUEM PAGA NÃO ENTRA. Existem DUAS funções chamadas
#    polaris_atualizar_plano_usuario(). A do polaris.php grava o plano E
#    libera o acesso (status 'pendente_pagamento' -> 'aprovado'). A do
#    conectores.php grava só o plano. O webhook da MercadoPago chega
#    direto no conectores.php, sem carregar o polaris.php — o próprio
#    comentário de lá diz isso — então quem roda no pagamento é a metade
#    incompleta. Resultado: o dinheiro entra, o plano é gravado, o status
#    fica 'pendente_pagamento' e a pessoa é recusada no login com "Seu
#    acesso ainda não foi aprovado". Pior: a tela de retorno lê
#    planos-usuarios.json e diz "confirmado".
#
# 2. DUAS PESSOAS, UMA CONTA. O token de acesso é a própria senha
#    escolhida (cadastro.php linha 248), com mínimo de 6 caracteres, e
#    nada confere se ela já é o token de outra pessoa. Duas contas com a
#    mesma senha: a resolução de token pega a PRIMEIRA que casar, e a
#    segunda pessoa entra na conta da primeira.
#
# Uso: bash tests/jornada_conta_nova_test.sh

source "$(dirname "${BASH_SOURCE[0]}")/lib.sh"
RAIZ="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"

echo "=== 1. Pagou: o webhook libera o acesso, não só o plano? ==="
CAIXA="$(mktemp -d)"
mkdir -p "$CAIXA/polaris-secrets" "$CAIXA/public_html/api"
cp "$RAIZ"/*.php "$CAIXA/public_html/api/"
cat > "$CAIXA/polaris-secrets/config.php" <<'PHPCONF'
<?php
define('ANTHROPIC_API_KEY','x'); define('ALLOWED_ORIGIN','http://127.0.0.1');
define('POLARIS_ENCRYPTION_KEY','01234567890123456789012345678901');
define('LIMITE_DIARIO_NAO_ADMIN', 1.0);
define('DB_HOST','127.0.0.1'); define('DB_NAME','x'); define('DB_USER','x'); define('DB_PASS','x');
define('POLARIS_USERS', []);
PHPCONF

# A pessoa comprou pela landing: checkout_self_service.php grava assim.
cat > "$CAIXA/polaris-secrets/pre-cadastros.json" <<'JSONEOF'
[{"nome":"Maria Compradora","email":"maria@exemplo.com","slug":"maria-compradora",
  "token":"senha-forte-da-maria","status":"pendente_pagamento","plano":"plus","ts":1757000000}]
JSONEOF

# Roda EXATAMENTE como o webhook roda: conectores.php sozinho, sem o
# polaris.php carregado — que é o que decide qual das duas funções existe.
php -r '
  define("POLARIS_CONECTORES_SO_FUNCOES", true);
  require $argv[1] . "/public_html/api/conectores.php";
  polaris_atualizar_plano_usuario("maria-compradora", "plus");
' "$CAIXA" > /dev/null 2>&1

LER='$d=json_decode(file_get_contents($argv[1]),true); echo $d[0][$argv[2]] ?? "AUSENTE";'
check "o plano foi gravado"        "plus"     "$(php -r 'echo json_decode(file_get_contents($argv[1]),true)["maria-compradora"] ?? "AUSENTE";' "$CAIXA/polaris-secrets/planos-usuarios.json" 2>/dev/null)"
check "e o ACESSO foi liberado"    "aprovado" "$(php -r "$LER" "$CAIXA/polaris-secrets/pre-cadastros.json" status)"

echo ""
echo "=== E aí ela consegue entrar? ==="
cp "$CAIXA/polaris-secrets/pre-cadastros.json" "$CAIXA/pre-cadastros-depois.json"
php -S 127.0.0.1:8841 -t "$CAIXA/public_html" > "$CAIXA/srv.log" 2>&1 &
PID_CAIXA=$!
trap 'kill $PID_CAIXA 2>/dev/null; rm -rf "$CAIXA"' EXIT
for _ in $(seq 1 40); do curl -s -o /dev/null --max-time 1 "http://127.0.0.1:8841/api/polaris.php" && break; sleep 0.25; done
STATUS_LOGIN=$(curl -s -o /dev/null -w '%{http_code}' -X POST "http://127.0.0.1:8841/api/polaris.php" \
  -H 'X-Forwarded-Proto: https' -H 'X-Polaris-Token: senha-forte-da-maria' \
  -H 'Content-Type: application/json' -d '{"acao":"meu_plano"}')
check "quem pagou entra (não 401)" "200" "$STATUS_LOGIN"
PLANO_VISTO=$(curl -s -X POST "http://127.0.0.1:8841/api/polaris.php" \
  -H 'X-Forwarded-Proto: https' -H 'X-Polaris-Token: senha-forte-da-maria' \
  -H 'Content-Type: application/json' -d '{"acao":"meu_plano"}' | campo plano)
check "e vê o plano que comprou"   "plus"    "$PLANO_VISTO"

echo ""
echo "=== 2. Duas pessoas podem escolher a mesma senha sem oráculo nem colisão ==="
: > "$CAIXA/polaris-secrets/pre-cadastros.json"
cadastrar() {
  curl -s -X POST "http://127.0.0.1:8841/api/cadastro.php" \
    -H 'Content-Type: application/json' \
    -d "{\"nome\":\"$1\",\"email\":\"$2\",\"senha\":\"$3\",\"nascimento\":\"1990-05-15\",\"termo_aceito\":true}"
}
R1=$(cadastrar "Ana Primeira"  "ana@exemplo.com"   "senha-comum-123")
check "a primeira se cadastra"        "true" "$(echo "$R1" | campo ok)"
check "e já entra liberada"           "aprovado" "$(echo "$R1" | campo status)"

R2=$(cadastrar "Bruno Segundo" "bruno@exemplo.com" "senha-comum-123")
check "a segunda TAMBÉM cadastra sem oráculo de senha" "true" "$(echo "$R2" | campo ok)"
check "sem devolver motivo 'token_ja_existe'"          ""     "$(echo "$R2" | campo motivo)"

QUANTOS=$(php -r 'echo count(json_decode(file_get_contents($argv[1]),true) ?: []);' "$CAIXA/polaris-secrets/pre-cadastros.json")
check "as duas contas foram gravadas" "2" "$QUANTOS"

HASH_OK=$(php -r '
  $d = json_decode(file_get_contents($argv[1]), true) ?: [];
  $ok = count($d) === 2
    && !empty($d[0]["senha_hash"]) && password_verify("senha-comum-123", $d[0]["senha_hash"])
    && !empty($d[1]["senha_hash"]) && password_verify("senha-comum-123", $d[1]["senha_hash"])
    && strpos($d[0]["token"] ?? "", "spc_") === 0
    && strpos($d[1]["token"] ?? "", "spc_") === 0
    && ($d[0]["token"] ?? "") !== ($d[1]["token"] ?? "");
  echo $ok ? 1 : 0;
' "$CAIXA/polaris-secrets/pre-cadastros.json")
check "tokens aleatórios distintos e senha apenas em hash" "1" "$HASH_OK"

STATUS_SENHA_DIRETA=$(curl -s -o /dev/null -w '%{http_code}' -X POST "http://127.0.0.1:8841/api/polaris.php" \
  -H 'X-Forwarded-Proto: https' -H 'X-Polaris-Token: senha-comum-123' \
  -H 'Content-Type: application/json' -d '{"acao":"meu_plano"}')
check "a senha em texto puro NÃO abre sessão como token (401)" "401" "$STATUS_SENHA_DIRETA"

L_ANA=$(curl -s -X POST "http://127.0.0.1:8841/api/polaris.php" \
  -H 'X-Forwarded-Proto: https' -H 'Content-Type: application/json' \
  -d '{"acao":"login_por_email","email":"ana@exemplo.com","senha":"senha-comum-123"}')
TOK_ANA=$(echo "$L_ANA" | campo token)
L_BRUNO=$(curl -s -X POST "http://127.0.0.1:8841/api/polaris.php" \
  -H 'X-Forwarded-Proto: https' -H 'Content-Type: application/json' \
  -d '{"acao":"login_por_email","email":"bruno@exemplo.com","senha":"senha-comum-123"}')
TOK_BRUNO=$(echo "$L_BRUNO" | campo token)
check "Ana entra por e-mail e recebe token único" "true" "$(echo "$L_ANA" | campo ok)"
check "Bruno entra com a mesma senha e recebe token diferente" "sim" "$([ -n "$TOK_ANA" ] && [ -n "$TOK_BRUNO" ] && [ "$TOK_ANA" != "$TOK_BRUNO" ] && echo sim || echo nao)"

SLUG_DA_SESSAO=$(curl -s -X POST "http://127.0.0.1:8841/api/polaris.php" \
  -H 'X-Forwarded-Proto: https' -H "X-Polaris-Token: ${TOK_ANA}" \
  -H 'Content-Type: application/json' -d '{"acao":"meu_plano"}' -o /dev/null -w '%{http_code}')
check "o token aleatório da Ana abre sessão (200)" "200" "$SLUG_DA_SESSAO"

echo ""
echo "=== Cadastro sem oráculo público e gravação transacional ==="
check "cadastro.php não contém motivo token_ja_existe" "0" "$(grep -c 'token_ja_existe' "$RAIZ/cadastro.php")"
check "cadastro.php gera hash de senha" "1" "$(grep -c 'password_hash(' "$RAIZ/cadastro.php")"
check "cadastro.php grava pré-cadastros via polaris_json_transacao" "1" "$(grep -c 'polaris_json_transacao(PRECADASTROS_FILE' "$RAIZ/cadastro.php")"
check "checkout não contém motivo token_ja_existe" "0" "$(grep -c 'token_ja_existe' "$RAIZ/checkout_self_service.php")"
check "checkout gera hash de senha e grava via transação" "1" "$([ "$(grep -c 'password_hash(' "$RAIZ/checkout_self_service.php")" -ge 1 ] && [ "$(grep -c 'polaris_json_transacao(PRECADASTROS_FILE_CHECKOUT' "$RAIZ/checkout_self_service.php")" -ge 1 ] && echo 1 || echo 0)"

echo ""
echo "=== As DUAS cópias de polaris_atualizar_plano_usuario liberam acesso ==="
# A causa raiz foi uma função com o mesmo nome em dois arquivos, e só uma
# das duas fazendo o trabalho inteiro. Enquanto as duas existirem, isto
# aqui é o que impede a metade de voltar.
for arq in polaris.php conectores.php; do
  CORPO=$(sed -n "/function polaris_atualizar_plano_usuario/,/^\( *\)}$/p" "$RAIZ/$arq")
  check "$arq grava o plano"      "sim" "$(echo "$CORPO" | grep -q 'planos-usuarios.json\|PLANOS_USUARIOS_FILE\|salvar_planos_usuarios' && echo sim || echo nao)"
  check "$arq libera o acesso"    "sim" "$(echo "$CORPO" | grep -q "pendente_pagamento" && echo sim || echo nao)"
  check "$arq marca aprovado"     "sim" "$(echo "$CORPO" | grep -q "'aprovado'" && echo sim || echo nao)"
done

echo ""
echo "=== 4. O funil não termina em beco sem saída ==="
# landing -> planos -> cadastro -> app. O último degrau era o único sem o
# degrau seguinte: quem se cadastrava lia "entre agora" e não tinha onde
# clicar.
check "cadastro leva ao app"          "1" "$(grep -c "entrar.href = '/index.html'" "$RAIZ/cadastro.php")"
check "landing leva ao cadastro"      "1" "$(grep -c 'href="/cadastro.php"' "$RAIZ/landing.html")"
check "landing leva aos planos"       "1" "$(grep -c 'href="/planos.html"' "$RAIZ/landing.html")"
check "planos leva ao app pós-compra" "1" "$(grep -c 'href="/index.html"' "$RAIZ/planos.html")"

echo ""
echo "=== E o app que eles abrem é o DESTE pacote ==="
# planos.html e master/index.html apontam pra '/index.html' — a RAIZ. Se o
# pacote entregasse o index.html só em 3.0/, quem comprasse cairia no app
# antigo da raiz: sem preço na tela, sem versão no rodapé.
MONTADOR="$RAIZ/ferramentas/montar-pacote.js"
check "index.html vai pra raiz também" "sim" \
  "$(grep -A1 "\\['index.html'," "$MONTADOR" | grep -qi "raiz" && echo sim || echo nao)"
# E a trava geral que impede link absoluto sem alvo entregue.
CLONE="$(mktemp -d)"; cp -r "$RAIZ"/. "$CLONE/" 2>/dev/null
sed -i 's|href="/index.html"|href="/pagina-que-nao-existe.html"|' "$CLONE/planos.html"
SAIDA9="$(mktemp -d)"
POLARIS_RAIZ="$CLONE" node "$MONTADOR" teste "$SAIDA9" > /dev/null 2>&1
check "montador recusa link sem alvo" "1" "$?"
rm -rf "$CLONE" "$SAIDA9"

echo ""
echo "=== Arquivo faltando não pode virar 500 em branco ==="
# Relato real: "o link do cadastro vai direto pro 500". Causa: o
# estado.php da RAIZ do site não subiu (ele vai em DOIS lugares, raiz e
# api/). Um require de irmão que não existe mata o PHP antes de qualquer
# saída — o navegador recebe 500 com ZERO byte, sem uma palavra do que
# faltou, e o dono do site fica olhando pra uma página vazia.
#
# O pacote já entrega o arquivo nos dois lugares e o montador tem trava
# pra isso. Esta parte prova a OUTRA metade: quando o arquivo faltar por
# qualquer motivo (upload parcial, cópia manual, restauração de backup),
# a página tem que DIZER o que faltou.
PORTA_500=8853
porta_ocupada "$PORTA_500" && exit 1
FIX500="$(mktemp -d)"
mkdir -p "$FIX500/polaris-secrets" "$FIX500/public_html"
cp "$RAIZ"/*.php "$FIX500/public_html/" 2>/dev/null
cat > "$FIX500/polaris-secrets/config.php" <<'PHPC500'
<?php
define('ALLOWED_ORIGIN', 'http://127.0.0.1');
define('POLARIS_ENCRYPTION_KEY', '01234567890123456789012345678901');
define('POLARIS_USERS', []);
PHPC500
php -S "127.0.0.1:${PORTA_500}" -t "$FIX500/public_html" > "$FIX500/log" 2>&1 &
PID500=$!
for _ in $(seq 1 40); do curl -s -o /dev/null --max-time 1 "http://127.0.0.1:${PORTA_500}/cadastro.php" && break; sleep 0.25; done

check "com estado.php no lugar, o cadastro abre" "200" \
  "$(curl -s -o /dev/null -w '%{http_code}' "http://127.0.0.1:${PORTA_500}/cadastro.php")"

mv "$FIX500/public_html/estado.php" "$FIX500/public_html/estado.php.fora"
CORPO500="$(curl -s "http://127.0.0.1:${PORTA_500}/cadastro.php")"
check "sem ele, ainda responde 500"        "500" \
  "$(curl -s -o /dev/null -w '%{http_code}' "http://127.0.0.1:${PORTA_500}/cadastro.php")"
check "mas NÃO em branco"                  "nao" "$([ -z "$CORPO500" ] && echo sim || echo nao)"
check "e diz o arquivo que falta"          "1"   "$(echo "$CORPO500" | grep -c 'estado.php')"
check "e diz que ele vai em dois lugares"  "1"   "$(echo "$CORPO500" | grep -c 'DOIS lugares')"
# O caminho absoluto do servidor (/home2/...) não pode vazar numa página
# pública — só o nome da pasta basta pra achar o arquivo.
check "sem vazar o caminho do servidor"    "0"   "$(echo "$CORPO500" | grep -c '/home')"
mv "$FIX500/public_html/estado.php.fora" "$FIX500/public_html/estado.php"

# As outras três portas de entrada têm o mesmo require e o mesmo risco.
for porta_php in checkout_self_service.php conectores.php polaris.php; do
  check "$porta_php também checa antes de exigir" "1" \
    "$(grep -c 'Falta o arquivo estado.php' "$RAIZ/$porta_php")"
done
kill "$PID500" 2>/dev/null; rm -rf "$FIX500"

resumo "Jornada de uma conta nova"
