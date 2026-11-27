#!/usr/bin/env bash
# Agente de vendas (versão segura), ponta a ponta no polaris.php do fixture:
# rodar cria UM rascunho por produto na fila; aprovar só libera o texto (canal manual), nada é publicado;
# recusar encerra; um produto com rascunho não entra de novo.
#
# Uso: bash tests/vendas_rascunho_fluxo_test.sh

source "$(dirname "${BASH_SOURCE[0]}")/lib.sh"
subir_polaris 8898 || { echo "FALHA: fixture não subiu"; exit 1; }
trap derrubar_polaris EXIT
pg() { rm -f "$SEGREDOS/rate-limit.json"; polaris_post "$1" "$2"; }
php_json() { local c="$1"; shift; php -r '$d=json_decode(stream_get_contents(STDIN),true); '"$c" "$@"; }

cat > "$SEGREDOS/produtos.json" <<'JSON'
{
  "curso-1": {"nome": "Curso de Tatame", "descricao": "Curso em vídeo com 12 aulas.", "preco_dolar": 97, "ativo": true, "tipo": "interno", "estoque": 5},
  "curso-2": {"nome": "Oculto", "descricao": "", "preco_dolar": 10, "ativo": false, "tipo": "interno", "estoque": 5}
}
JSON

echo "=== Rodar o agente cria um rascunho"
R1=$(pg TOKEN_MASTER '{"acao":"agentes_executar","id":"vendas-rascunho"}')
check "executa com sucesso" "true" "$(echo "$R1" | campo ok)"
A=$(pg TOKEN_MASTER '{"acao":"aprovacoes_listar"}')
check "uma aprovação pendente" "1" "$(echo "$A" | php_json 'echo count(array_filter($d["aprovacoes"] ?? $d["itens"] ?? [], fn($x)=>($x["agente"]??"")==="vendas-rascunho"));')"
ID=$(echo "$A" | php_json 'foreach (($d["aprovacoes"] ?? $d["itens"] ?? []) as $x) if (($x["agente"]??"")==="vendas-rascunho") { echo $x["id"]; break; }')
check "o texto vem do cadastro" "1" "$(echo "$A" | php_json 'foreach (($d["aprovacoes"] ?? $d["itens"] ?? []) as $x) if (($x["agente"]??"")==="vendas-rascunho") echo (str_contains($x["texto"],"Curso de Tatame") && str_contains($x["texto"],"US$ 97,00")) ? 1 : 0;')"
check "produto inativo não entra" "0" "$(echo "$A" | php_json 'foreach (($d["aprovacoes"] ?? $d["itens"] ?? []) as $x) if (($x["agente"]??"")==="vendas-rascunho") echo str_contains($x["texto"],"Oculto") ? 1 : 0;')"

echo "=== Rodar de novo não duplica"
pg TOKEN_MASTER '{"acao":"agentes_executar","id":"vendas-rascunho"}' > /dev/null
A2=$(pg TOKEN_MASTER '{"acao":"aprovacoes_listar"}')
check "continua uma aprovação" "1" "$(echo "$A2" | php_json 'echo count(array_filter($d["aprovacoes"] ?? $d["itens"] ?? [], fn($x)=>($x["agente"]??"")==="vendas-rascunho"));')"

echo "=== Aprovar só libera o texto"
D=$(pg TOKEN_MASTER "{\"acao\":\"aprovacao_decidir\",\"id\":\"$ID\",\"decisao\":\"aprovar\"}")
check "aprovação aceita" "true" "$(echo "$D" | campo ok)"
TODAS=$(pg TOKEN_MASTER '{"acao":"aprovacoes_listar","status":"todas"}')
check "pedido ficou enviada, com a nota de publicação manual" "1" "$(echo "$TODAS" | php_json 'foreach (($d["aprovacoes"] ?? []) as $x) if (($x["agente"]??"")==="vendas-rascunho") echo ($x["status"]==="enviada" && str_contains((string)$x["resultado"],"publicação manual")) ? 1 : 0;')"
check "nada foi enviado por e-mail ou WhatsApp" "0" "$(echo "$D" | php_json 'echo str_contains(json_encode($d),"Enviado pelo") ? 1 : 0;')"

echo "=== Produto já rascunhado não entra de novo"
pg TOKEN_MASTER '{"acao":"agentes_executar","id":"vendas-rascunho"}' > /dev/null
A3=$(pg TOKEN_MASTER '{"acao":"aprovacoes_listar"}')
check "nenhum rascunho novo na fila de pendentes" "0" "$(echo "$A3" | php_json 'echo count(array_filter($d["aprovacoes"] ?? [], fn($x)=>($x["agente"]??"")==="vendas-rascunho"));')"
TODAS3=$(pg TOKEN_MASTER '{"acao":"aprovacoes_listar","status":"todas"}')
check "continua um único pedido no total" "1" "$(echo "$TODAS3" | php_json 'echo count(array_filter($d["aprovacoes"] ?? [], fn($x)=>($x["agente"]??"")==="vendas-rascunho"));')"

resumo "Agente de vendas (rascunho) — fluxo completo"
