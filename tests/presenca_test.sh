#!/usr/bin/env bash
# "Quem está online agora" e o "visto por último".
#
# O painel do admin mostra, pra cada pessoa, se ela está online e — quando
# não está — quando foi vista pela última vez. Nada disso tinha teste, e
# foi por isso que a única forma de responder "quebrou?" foi abrir o
# código e conferir à mão.
#
# O PONTO QUE CONFUNDE, E QUE ESTE TESTE FIXA: admin NÃO aparece na lista,
# de propósito (polaris.php pula quem tem 'admin'). A lista existe pro
# admin acompanhar as PESSOAS dele, não a si mesmo. Num servidor onde só
# existem contas de admin, a lista vem vazia — e vazia não é quebrada.
#
# Uso: bash tests/presenca_test.sh

source "$(dirname "${BASH_SOURCE[0]}")/lib.sh"
subir_polaris 8853 || { echo "FALHA: fixture não subiu"; exit 1; }
trap derrubar_polaris EXIT

campo_pessoa() {
  php -r '$d=json_decode(stream_get_contents(STDIN),true);
          foreach ($d["pessoas"] ?? [] as $p) if (($p["slug"] ?? "") === $argv[1]) {
            $v = $p[$argv[2]] ?? null;
            echo is_bool($v) ? ($v ? "true" : "false") : ($v === null ? "null" : $v); return; }
          echo "AUSENTE";' "$1" "$2"
}

echo "=== Qualquer chamada autenticada marca presença ==="
polaris_post TOKEN_COMUM '{"acao":"meu_plano"}' > /dev/null
check "o arquivo de atividade é criado" "sim" \
  "$([ -f "$SEGREDOS/ultima-atividade.json" ] && echo sim || echo nao)"
RESP="$(polaris_post TOKEN_ADMIN '{"acao":"ver_quem_esta_online"}')"
check "quem acabou de usar está online" "true" "$(echo "$RESP" | campo_pessoa comum online)"

echo ""
echo "=== Passados 5 minutos, sai do online e vira 'visto por último' ==="
php -r '$f=$argv[1]."/ultima-atividade.json"; $d=json_decode(file_get_contents($f),true);
        $d["comum"]=time()-7200; file_put_contents($f,json_encode($d));' "$SEGREDOS"
RESP2="$(polaris_post TOKEN_ADMIN '{"acao":"ver_quem_esta_online"}')"
check "não está mais online"        "false" "$(echo "$RESP2" | campo_pessoa comum online)"
TS="$(echo "$RESP2" | campo_pessoa comum ultima_atividade)"
check "mas guarda quando foi vista" "sim" \
  "$([ "$TS" != "null" ] && [ "$TS" != "AUSENTE" ] && [ "$TS" -gt 0 ] 2>/dev/null && echo sim || echo nao)"

echo ""
echo "=== Quem nunca entrou aparece, com a data em branco ==="
# Some da lista seria pior: o admin não saberia que a conta existe e nunca
# foi usada. A tela escreve "nunca usou" quando este campo vem nulo.
rm -f "$SEGREDOS/ultima-atividade.json"
RESP3="$(polaris_post TOKEN_ADMIN '{"acao":"ver_quem_esta_online"}')"
check "continua na lista"            "false" "$(echo "$RESP3" | campo_pessoa comum online)"
check "sem data de última atividade" "null"  "$(echo "$RESP3" | campo_pessoa comum ultima_atividade)"
FONTE="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)/index-integrado.html"
check "a tela escreve 'nunca usou'"  "1" "$(grep -c 'if (!ts) return "nunca usou"' "$FONTE")"

echo ""
echo "=== Admin não aparece na própria lista — de propósito ==="
# Fixa a decisão pra ninguém "consertar" isso como se fosse defeito. Num
# servidor só com contas de admin, a lista vem vazia e está correta.
check "o gestor não se lista"        "AUSENTE" "$(echo "$RESP3" | campo_pessoa gestor online)"
check "o master não se lista"        "AUSENTE" "$(echo "$RESP3" | campo_pessoa chefe online)"
check "e o backend diz por quê"      "1" \
  "$(grep -c 'if (!empty($infoUsuarioOnline\[.admin.\])) continue;' "$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)/polaris.php")"

echo ""
echo "=== Usuário comum não enxerga a lista ==="
check "recusado pela permissão" "false" \
  "$(polaris_post TOKEN_COMUM '{"acao":"ver_quem_esta_online"}' | campo ok)"

resumo "Quem está online e visto por último"
