#!/usr/bin/env bash
# Analisador de ganchos e funil (etapa 6): o dono cola a tabela, o agente faz a CONTA.
#
# Cobre: separadores (; , tab), BOM, cabeçalhos com acento e sinônimos, milhar "10.000",
# receita em reais; recusa de dado incoerente (mais cliques que impressões) com a linha;
# taxas, ranking e diagnóstico por gancho (bom / atrai e não vende / fraco / amostra pequena);
# ganchos repetidos somados; nada é guardado quando a tabela é recusada; permissão por
# departamento (Conteúdo); o agente resume o último conjunto guardado.
#
# Uso: bash tests/agentes_funil_test.sh

source "$(dirname "${BASH_SOURCE[0]}")/lib.sh"
RAIZ="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
subir_polaris 8908 || { echo "FALHA: fixture não subiu"; exit 1; }
TMP="$(mktemp -d)"
trap 'derrubar_polaris; rm -rf "$TMP"' EXIT
pg() { rm -f "$SEGREDOS/rate-limit.json"; polaris_post "$1" "$2"; }
jp() { php -r '$d=json_decode(stream_get_contents(STDIN),true); $v=$d; foreach (explode(".",$argv[1]) as $p) $v=(is_array($v) && array_key_exists($p,$v)) ? $v[$p] : null; echo is_bool($v)?($v?"true":"false"):(is_array($v)?json_encode($v,JSON_UNESCAPED_UNICODE):(string)$v);' "$1"; }
php_json() { local c="$1"; shift; php -r '$d=json_decode(stream_get_contents(STDIN),true); '"$c" "$@"; }
SEM_PERM='Você não tem permissão para os agentes. Peça ao Master.'
# corpo JSON a partir de um arquivo de texto (preserva quebras de linha e acentos)
corpo() { php -r 'echo json_encode(["acao"=>$argv[2],"csv"=>file_get_contents($argv[1])], JSON_UNESCAPED_UNICODE);' "$1" "${2:-funil_analisar}"; }
A() { pg "${2:-TOKEN_ADMIN}" "$(corpo "$1")"; }
guardado() { [ -f "$SEGREDOS/funil-dados.json" ] && echo sim || echo nao; }

printf 'gancho;impressões;cliques;vendas;receita\nFrete grátis hoje;10.000;500;50;4.950,00\nAntes e depois;8000;160;3;297,00\nDepoimento da Ana;12.000;600;12;1188,00\nNovo kit;300;12;1;99\n' > "$TMP/ok.csv"

echo "=== Quem pode ==="
check "admin sem liberação"                     "$SEM_PERM|$SEM_PERM" "$(A "$TMP/ok.csv" | jp erro)|$(pg TOKEN_ADMIN '{"acao":"funil_ver"}' | jp erro)"
check "usuário comum"                           "Só o admin pode fazer isso." "$(A "$TMP/ok.csv" TOKEN_COMUM | jp erro)"
pg TOKEN_MASTER '{"acao":"agentes_permissoes_salvar","slug":"gestor","departamentos":["comunicacao"],"pode_aprovar":true}' > /dev/null
check "liberado só em Comunicação: continua recusado" "$SEM_PERM" "$(A "$TMP/ok.csv" | jp erro)"
pg TOKEN_MASTER '{"acao":"agentes_permissoes_salvar","slug":"gestor","departamentos":["conteudo"],"pode_aprovar":false}' > /dev/null
check "nada guardado pelas recusas"             "nao" "$(guardado)"

echo ""
echo "=== A conta ==="
R="$(A "$TMP/ok.csv")"
check "analisa"                                 "true" "$(echo "$R" | jp ok)"
check "totais"                                  "30300|1272|66|653400" "$(echo "$R" | jp analise.totais.impressoes)|$(echo "$R" | jp analise.totais.cliques)|$(echo "$R" | jp analise.totais.vendas)|$(echo "$R" | jp analise.totais.receita_centavos)"
check "taxa de clique geral (1272/30300)"       "0.04198" "$(echo "$R" | jp analise.ctr)"
check "conversão clique→venda geral (66/1272)"  "0.051887" "$(echo "$R" | jp analise.conv_clique_venda)"
g() { echo "$R" | php_json 'foreach ($d["analise"]["ganchos"] as $g) if ($g["gancho"]===$argv[1]) { $v=$g[$argv[2]]; echo is_bool($v) ? ($v ? "true" : "false") : $v; }' "$1" "$2"; }
check "ranking: quem tem amostra primeiro, por conversão total" "Frete grátis hoje|Depoimento da Ana|Antes e depois|Novo kit" "$(echo "$R" | php_json 'echo implode("|", array_column($d["analise"]["ganchos"], "gancho"));')"
check "Frete grátis: atrai e vende → bom"       "bom|0.05|0.1|0.005" "$(g 'Frete grátis hoje' diagnostico)|$(g 'Frete grátis hoje' ctr)|$(g 'Frete grátis hoje' conv_clique_venda)|$(g 'Frete grátis hoje' conv_total)"
check "Depoimento: atrai mas não vende"         "atrai_nao_vende" "$(g 'Depoimento da Ana' diagnostico)"
check "Antes e depois: fraco nos dois"          "fraco" "$(g 'Antes e depois' diagnostico)"
check "Novo kit: amostra pequena (300 impressões) não é julgado" "amostra_pequena|false" "$(g 'Novo kit' diagnostico)|$(g 'Novo kit' amostra_ok)"
check "a receita entra em centavos"             "495000" "$(g 'Frete grátis hoje' receita_centavos)"
check "resumo em texto"                         "4 gancho(s): 30.300 impressões → 1.272 cliques (4,20%) → 66 vendas (5,19% dos cliques). Melhor: Frete grátis hoje (0,50% das impressões viram venda); pior: Antes e depois (0,04% das impressões viram venda)." "$(echo "$R" | jp resumo)"
check "os limites de amostra vão junto (a tela explica)" "500|30" "$(echo "$R" | jp analise.amostra.impressoes_min)|$(echo "$R" | jp analise.amostra.cliques_min)"
check "guardou o conjunto"                      "sim" "$(guardado)"
check "funil_ver devolve a mesma análise"       "$(echo "$R" | jp resumo)" "$(pg TOKEN_ADMIN '{"acao":"funil_ver"}' | jp resumo)"
check "e quem guardou"                          "gestor" "$(pg TOKEN_ADMIN '{"acao":"funil_ver"}' | jp guardado.por)"

echo ""
echo "=== Formatos aceitos ==="
printf '\xEF\xBB\xBFConteúdo,Alcance,Clicks,Conversões\n"Gancho, com vírgula",1000,100,10\n' > "$TMP/f1.csv"
check "BOM, vírgula, aspas, sinônimos (Conteúdo/Alcance/Clicks/Conversões)" "Gancho, com vírgula|1000|100|10" "$(A "$TMP/f1.csv" | php_json '$g=$d["analise"]["ganchos"][0]; echo $g["gancho"],"|",$g["impressoes"],"|",$g["cliques"],"|",$g["vendas"];')"
printf 'Criativo\tImpressoes\tCliques\tVendas\nVídeo A\t2000\t80\t4\n' > "$TMP/f2.csv"
check "separado por tab"                        "Vídeo A|2000" "$(A "$TMP/f2.csv" | php_json '$g=$d["analise"]["ganchos"][0]; echo $g["gancho"],"|",$g["impressoes"];')"
printf 'gancho;impressoes;cliques;vendas\nOi;1.000;50;5\noi;500;25;2\n' > "$TMP/f3.csv"
check "gancho repetido (mesmo nome, outra caixa) é somado" "1|1500|75|7" "$(A "$TMP/f3.csv" | php_json 'echo count($d["analise"]["ganchos"]),"|",$d["analise"]["ganchos"][0]["impressoes"],"|",$d["analise"]["ganchos"][0]["cliques"],"|",$d["analise"]["ganchos"][0]["vendas"];')"
printf 'gancho;impressoes;cliques;vendas;receita\nA;1000;50;5;R$ 1.234,56\n' > "$TMP/f4.csv"
check "receita 'R\$ 1.234,56' → 123456"          "123456" "$(A "$TMP/f4.csv" | jp analise.ganchos.0.receita_centavos)"
printf 'gancho;impressoes;cliques;vendas\nA;1000;50;5\n\nB;2000;100;10\n\n' > "$TMP/f5.csv"
check "linhas em branco são ignoradas"          "2" "$(A "$TMP/f5.csv" | php_json 'echo count($d["analise"]["ganchos"]);')"
printf 'gancho;impressoes;cliques;vendas\nSem venda;1000;0;0\n' > "$TMP/f6.csv"
check "zero cliques: taxa 0, sem divisão por zero" "0|0" "$(A "$TMP/f6.csv" | php_json 'echo $d["analise"]["ganchos"][0]["conv_clique_venda"],"|",$d["analise"]["ganchos"][0]["conv_total"];')"

echo ""
echo "=== Dado incoerente é recusado (e o último conjunto bom continua guardado) ==="
ANTES="$(pg TOKEN_ADMIN '{"acao":"funil_ver"}' | jp resumo)"
E() { printf "$1" > "$TMP/e.csv"; A "$TMP/e.csv" | jp erro; }
check "só o cabeçalho"                          "Cole o cabeçalho e ao menos uma linha de dados." "$(E 'gancho;impressoes;cliques;vendas\n')"
check "faltam colunas"                          "Faltam colunas: impressões, vendas. Use cabeçalhos como: gancho, impressões, cliques, vendas (e, se quiser, receita)." "$(E 'gancho;cliques\nA;5\n')"
check "mais cliques que impressões"             "Linha 2 (A): há mais cliques que impressões. Confira a tabela." "$(E 'gancho;impressoes;cliques;vendas\nA;10;50;1\n')"
check "mais vendas que cliques"                 "Linha 3 (B): há mais vendas que cliques. Confira a tabela." "$(E 'gancho;impressoes;cliques;vendas\nA;100;50;1\nB;100;5;9\n')"
check "número que não é inteiro"                "Linha 2 (A): impressoes tem que ser um número inteiro." "$(E 'gancho;impressoes;cliques;vendas\nA;10,5;5;1\n')"
check "texto no lugar do número"                "Linha 2 (A): vendas tem que ser um número inteiro." "$(E 'gancho;impressoes;cliques;vendas\nA;100;5;muitas\n')"
check "gancho vazio"                            "Linha 2: o gancho tem que ter de 1 a 100 caracteres." "$(E 'gancho;impressoes;cliques;vendas\n;100;5;1\n')"
check "receita inválida"                        "Linha 2 (A): a receita não é um valor válido (ex.: 1.234,56)." "$(E 'gancho;impressoes;cliques;vendas;receita\nA;100;5;1;abc\n')"
php -r 'echo "gancho;impressoes;cliques;vendas\n"; for ($i=1;$i<=501;$i++) echo "g$i;100;10;1\n";' > "$TMP/grande.csv"
check "mais de 500 linhas"                      "A tabela tem mais de 500 linhas." "$(A "$TMP/grande.csv" | jp erro)"
php -r 'echo "gancho;impressoes;cliques;vendas\n"; echo str_repeat("x", 100001), ";1;1;1\n";' > "$TMP/enorme.csv"
check "arquivo grande demais"                   "A tabela passa de 100 mil caracteres: mande menos linhas." "$(A "$TMP/enorme.csv" | jp erro)"
check "o conjunto bom anterior não foi trocado" "$ANTES" "$(pg TOKEN_ADMIN '{"acao":"funil_ver"}' | jp resumo)"

echo ""
echo "=== O agente (Rodar agora, só o Master) ==="
rm -f "$SEGREDOS/funil-dados.json"
check "o agente tem executor (nasce pausado)"   "pausado" "$(pg TOKEN_MASTER '{"acao":"agentes_listar"}' | php_json 'foreach ($d["agentes"] as $a) if ($a["id"]==="analisador-funil") echo $a["status"];')"
R2="$(pg TOKEN_MASTER '{"acao":"agentes_executar","id":"analisador-funil"}')"
check "sem dados guardados: erro explicado"     "erro|Nenhum dado de funil guardado. Cole a tabela (gancho, impressões, cliques, vendas) no painel do agente." "$(echo "$R2" | jp resultado)|$(echo "$R2" | jp resumo)"
A "$TMP/ok.csv" > /dev/null
R2="$(pg TOKEN_MASTER '{"acao":"agentes_executar","id":"analisador-funil"}')"
check "com dados: resume o funil"               "ok|sim" "$(echo "$R2" | jp resultado)|$(echo "$R2" | jp resumo | grep -q '^4 gancho(s): 30.300 impressões' && echo sim || echo nao)"
check "só o Master roda o agente"               "Restrito ao Master Admin." "$(pg TOKEN_ADMIN '{"acao":"agentes_executar","id":"analisador-funil"}' | jp erro)"
check "a análise fica na auditoria"             "sim" "$(grep -q 'funil_analisar' "$SEGREDOS/auditoria.json" && echo sim || echo nao)"

resumo "Analisador de ganchos e funil"
