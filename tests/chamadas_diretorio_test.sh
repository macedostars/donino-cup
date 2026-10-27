#!/usr/bin/env bash
# Quem entrou pelo cadastro e tem a área de chamadas aparece na lista de
# quem pode atender (B1).
#
# O login da pessoa copia as áreas do cadastro dela, e por isso ela mesma
# entra em Chamadas e vê todo mundo. Mas polaris_todos_usuarios(), que
# monta o diretório que os OUTROS veem, copiava só slug, nome e plano: a
# pessoa via todo mundo e ninguém via a pessoa. Visto na bancada da
# Central Master em 19/10/2026, com três cadastros que tinham a área.
#
# Uso: bash tests/chamadas_diretorio_test.sh

source "$(dirname "${BASH_SOURCE[0]}")/lib.sh"
trap derrubar_polaris EXIT
subir_polaris 8875 || exit 1

cat > "$SEGREDOS/pre-cadastros.json" <<'JSON'
[
 {"nome":"Bia Cadastro","email":"bia@exemplo.com","slug":"bia-cadastro","token":"senha-da-bia-teste",
  "status":"aprovado","plano":"plus","areas":["chamadas"],"ts":1757000000},
 {"nome":"Caio Cadastro","email":"caio@exemplo.com","slug":"caio-cadastro","token":"senha-do-caio-teste",
  "status":"aprovado","plano":"free","ts":1757000001}
]
JSON

tem_na_lista() {
  polaris_post "$1" '{"acao":"chamada_listar_pessoas"}' \
    | php -r '$d=json_decode(stream_get_contents(STDIN),true);
              echo in_array($argv[1], array_column($d["pessoas"] ?? [], "slug"), true) ? 1 : 0;' "$2"
}

echo "=== Quem o master vê na lista de chamadas ==="
# Prova de vida: o outro admin aparece sempre (admin entra no diretório
# mesmo sem a área). Se nem ele aparece, os "0" abaixo não provam nada.
check "o outro admin aparece (prova de vida)"   "1" "$(tem_na_lista TOKEN_MASTER gestor)"
check "a Bia, que tem a área de chamadas, aparece" "1" "$(tem_na_lista TOKEN_MASTER bia-cadastro)"
check "o Caio, sem a área, não aparece"          "0" "$(tem_na_lista TOKEN_MASTER caio-cadastro)"
check "a conta comum do config, sem a área, não aparece" "0" "$(tem_na_lista TOKEN_MASTER comum)"

echo ""
echo "=== A própria Bia continua entrando em Chamadas ==="
check "a Bia vê o master na lista dela" "1" "$(tem_na_lista senha-da-bia-teste chefe)"

resumo "Diretório de chamadas"
