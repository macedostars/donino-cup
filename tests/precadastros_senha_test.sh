#!/usr/bin/env bash
# A senha de cada pré-cadastro só aparece para o master (R1).
#
# O 'token' do cadastro É a senha que a pessoa escolheu: quem tem o token
# entra como a pessoa. A tela mostrava a senha de cada um a qualquer admin;
# agora só o master vê — é quem cria os acessos, e é quem a Justiça cobra
# numa eventual investigação. Um admin comum continua vendo a lista (nome,
# e-mail, status, plano) e continua aprovando/rejeitando/revogando/
# restaurando, tudo pelo slug, sem nunca ver a senha de ninguém.
#
# Uso: bash tests/precadastros_senha_test.sh

source "$(dirname "${BASH_SOURCE[0]}")/lib.sh"
trap derrubar_polaris EXIT
subir_polaris 8876 || exit 1

cat > "$SEGREDOS/pre-cadastros.json" <<'JSON'
[
 {"nome":"Bia Cadastro","email":"bia@exemplo.com","slug":"bia-cadastro","token":"senha-da-bia-teste",
  "status":"pendente","plano":"plus","ts":1757000000}
]
JSON

ver() { polaris_post "$1" '{"acao":"ver_precadastros"}'; }

primeiro_slug() {
  php -r '$d=json_decode(stream_get_contents(STDIN),true); echo $d["precadastros"][0]["slug"] ?? "";'
}
tem_senha() {
  php -r '$d=json_decode(stream_get_contents(STDIN),true);
          echo array_key_exists("senha", $d["precadastros"][0] ?? []) ? 1 : 0;'
}
valor_senha() {
  php -r '$d=json_decode(stream_get_contents(STDIN),true); echo $d["precadastros"][0]["senha"] ?? "";'
}

echo "=== O master vê a senha ==="
RESP_MASTER="$(ver TOKEN_MASTER)"
check "a Bia aparece"              "bia-cadastro"        "$(echo "$RESP_MASTER" | primeiro_slug)"
check "o campo senha vem"          "1"                   "$(echo "$RESP_MASTER" | tem_senha)"
check "a senha é a senha de verdade" "senha-da-bia-teste" "$(echo "$RESP_MASTER" | valor_senha)"

echo ""
echo "=== O admin comum não vê a senha ==="
RESP_ADMIN="$(ver TOKEN_ADMIN)"
check "a Bia continua aparecendo pro admin" "bia-cadastro" "$(echo "$RESP_ADMIN" | primeiro_slug)"
check "o campo senha não vem na resposta do admin" "0"     "$(echo "$RESP_ADMIN" | tem_senha)"

echo ""
echo "=== O admin comum continua aprovando pelo slug, sem a senha ==="
RESP_APROV="$(polaris_post TOKEN_ADMIN '{"acao":"aprovar_precadastro","slug":"bia-cadastro"}')"
check "aprovou" "true" "$(echo "$RESP_APROV" | campo 'ok')"
STATUS_DEPOIS="$(ver TOKEN_MASTER | php -r '$d=json_decode(stream_get_contents(STDIN),true); echo $d["precadastros"][0]["status"] ?? "";')"
check "o status mudou pra aprovado" "aprovado" "$STATUS_DEPOIS"

echo ""
echo "=== Cada vez que o master vê a lista com senha, fica registrado ==="
AUDIT="$(polaris_post TOKEN_MASTER '{"acao":"ver_auditoria"}')"
check "tem 'ver_precadastros_com_senha' na auditoria" "1" "$(echo "$AUDIT" | php -r '
  $d=json_decode(stream_get_contents(STDIN),true);
  foreach ($d["log"] ?? [] as $e) { if (($e["acao"] ?? "") === "ver_precadastros_com_senha") { echo 1; exit; } }
  echo 0;')"

resumo "Senha de pré-cadastro só para o master"
