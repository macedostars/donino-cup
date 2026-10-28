#!/usr/bin/env bash
# Radar de concorrentes (etapa 6): lê as páginas do config e diz o que MUDOU.
#
# Cobre: primeira leitura vira base (sem "mudança"); depois aponta título, descrição, H1, preço
# novo/removido e "texto mudou"; página que falha é registrada sem derrubar as outras; página é
# conteúdo de terceiros (HTML vira texto puro); a busca recusa endereço interno, http fora do
# laço local, usuário:senha na URL, redirecionamento para fora, página enorme e o que não é HTML;
# a URL (que pode ter token) nunca aparece em resposta, log ou auditoria; permissão por
# departamento (Marketing); só o Master roda o agente.
#
# ATENÇÃO: os "concorrentes" aqui são um servidor FALSO (tests/fakes/servicos_falsos.js).
#
# Uso: bash tests/agentes_radar_test.sh

source "$(dirname "${BASH_SOURCE[0]}")/lib.sh"
RAIZ="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
subir_polaris 8909 || { echo "FALHA: fixture não subiu"; exit 1; }
TMP="$(mktemp -d)"; FAKE=8999
trap 'derrubar_polaris; [ -n "${FAKE_PID:-}" ] && kill "$FAKE_PID" 2>/dev/null; rm -rf "$TMP"' EXIT
pg() { rm -f "$SEGREDOS/rate-limit.json"; polaris_post "$1" "$2"; }
jp() { php -r '$d=json_decode(stream_get_contents(STDIN),true); $v=$d; foreach (explode(".",$argv[1]) as $p) $v=(is_array($v) && array_key_exists($p,$v)) ? $v[$p] : null; echo is_bool($v)?($v?"true":"false"):(is_array($v)?json_encode($v,JSON_UNESCAPED_UNICODE):(string)$v);' "$1"; }
php_json() { local c="$1"; shift; php -r '$d=json_decode(stream_get_contents(STDIN),true); '"$c" "$@"; }
SEM_PERM='Você não tem permissão para os agentes. Peça ao Master.'
estado() { php -r 'file_put_contents($argv[1], json_encode(["concorrentes"=>json_decode($argv[2], true)], JSON_UNESCAPED_UNICODE));' "$TMP/estado.json" "$1"; }
RODAR() { pg TOKEN_MASTER '{"acao":"agentes_executar","id":"radar-concorrentes"}'; }
VER() { pg TOKEN_MASTER '{"acao":"radar_ver"}'; }
conc() { VER | php_json 'foreach ($d["concorrentes"] as $c) if ($c["nome"]===$argv[1]) { $v=$c; foreach (explode(".",$argv[2]) as $p) $v=is_array($v) ? ($v[$p] ?? null) : null; echo is_bool($v)?($v?"true":"false"):(is_array($v)?json_encode($v,JSON_UNESCAPED_UNICODE):(string)$v); }' "$1" "$2"; }

PAG_A='<html><head><title>Câmera IP Full HD | Loja A</title><meta name="description" content="Câmera com visão noturna"><script>var preco="R$ 1,00";</script></head><body><h1>Câmera IP Full HD</h1><p>Por apenas R$ 99,90 ou 3x de R$ 33,30. De R$&nbsp;129,90.</p><!-- R$ 5,00 --></body></html>'
PAG_B='<html><head><title>Kit 4 câmeras</title></head><body><h1>Kit CFTV</h1><p>R$ 1.890,00 à vista</p><p>Atendimento 24h</p></body></html>'
estado "$(php -r 'echo json_encode(["a"=>["html"=>$argv[1]], "b"=>["html"=>$argv[2]], "c"=>["html"=>"<html><title>C</title></html>"]], JSON_UNESCAPED_UNICODE);' "$PAG_A" "$PAG_B")"
node "$RAIZ/tests/fakes/servicos_falsos.js" "$FAKE" "$TMP/estado.json" "$TMP/fake.log" > "$TMP/fake.out" 2>&1 &
FAKE_PID=$!
for _ in $(seq 1 30); do grep -q pronto "$TMP/fake.out" 2>/dev/null && break; sleep 0.2; done

echo "=== Antes de configurar e quem pode ==="
check "o agente tem executor (nasce pausado)"   "pausado" "$(pg TOKEN_MASTER '{"acao":"agentes_listar"}' | php_json 'foreach ($d["agentes"] as $a) if ($a["id"]==="radar-concorrentes") echo $a["status"];')"
R="$(RODAR)"
check "sem lista no config: diz o que falta"    "erro|Defina POLARIS_RADAR_CONCORRENTES no config.php (nome => endereço da página)." "$(echo "$R" | jp resultado)|$(echo "$R" | jp resumo)"
check "radar_ver sem config: não configurado"   "false" "$(VER | jp configurado)"
check "admin sem liberação"                     "$SEM_PERM" "$(pg TOKEN_ADMIN '{"acao":"radar_ver"}' | jp erro)"
check "usuário comum"                           "Só o admin pode fazer isso." "$(pg TOKEN_COMUM '{"acao":"radar_ver"}' | jp erro)"
pg TOKEN_MASTER '{"acao":"agentes_permissoes_salvar","slug":"gestor","departamentos":["comunicacao"],"pode_aprovar":false}' > /dev/null
check "liberado só em Comunicação: recusado"    "$SEM_PERM" "$(pg TOKEN_ADMIN '{"acao":"radar_ver"}' | jp erro)"
pg TOKEN_MASTER '{"acao":"agentes_permissoes_salvar","slug":"gestor","departamentos":["marketing"],"pode_aprovar":false}' > /dev/null
check "liberado em Marketing: vê"               "true" "$(pg TOKEN_ADMIN '{"acao":"radar_ver"}' | jp ok)"
check "só o Master roda o agente"               "Restrito ao Master Admin." "$(pg TOKEN_ADMIN '{"acao":"agentes_executar","id":"radar-concorrentes"}' | jp erro)"

cat >> "$SEGREDOS/config.php" <<PHPC
define('POLARIS_RADAR_CONCORRENTES', [
  'Loja A' => 'http://127.0.0.1:$FAKE/concorrente/a?token=SEGREDO-NA-URL',
  'Loja B' => 'http://127.0.0.1:$FAKE/concorrente/b',
  'Loja C' => 'http://127.0.0.1:$FAKE/concorrente/c',
]);
PHPC

echo ""
echo "=== Primeira leitura: vira base, não é 'mudança' ==="
R="$(RODAR)"
check "3 concorrentes, primeira leitura"        "ok|3 concorrente(s): primeira leitura de 3." "$(echo "$R" | jp resultado)|$(echo "$R" | jp resumo)"
check "título decodificado e sem HTML"          "Câmera IP Full HD | Loja A" "$(conc 'Loja A' snapshot.titulo)"
check "descrição"                               "Câmera com visão noturna" "$(conc 'Loja A' snapshot.descricao)"
check "H1"                                      "Câmera IP Full HD" "$(conc 'Loja A' snapshot.h1)"
check "preços em centavos (o de dentro de <script> e de comentário não conta)" "[3330,9990,12990]" "$(conc 'Loja A' snapshot.precos_centavos)"
check "preço com milhar"                        "[189000]" "$(conc 'Loja B' snapshot.precos_centavos)"
check "sem mudanças registradas na primeira vez" "[]" "$(conc 'Loja A' mudancas)"
check "só o host aparece (a URL com token não sai)" "127.0.0.1" "$(conc 'Loja A' host)"

echo ""
echo "=== O que mudou ==="
PAG_A2='<html><head><title>Câmera IP Full HD 2K | Loja A</title><meta name="description" content="Câmera com visão noturna"></head><body><h1>Câmera IP Full HD</h1><p>Por apenas R$ 89,90 ou 3x de R$ 33,30. De R$&nbsp;129,90.</p></body></html>'
PAG_B2='<html><head><title>Kit 4 câmeras</title></head><body><h1>Kit CFTV</h1><p>R$ 1.890,00 à vista</p><p>Atendimento 24h e instalação grátis</p></body></html>'
estado "$(php -r 'echo json_encode(["a"=>["html"=>$argv[1]], "b"=>["html"=>$argv[2]], "c"=>["status"=>500]], JSON_UNESCAPED_UNICODE);' "$PAG_A2" "$PAG_B2")"
R="$(RODAR)"
check "A mudou, B só no texto, C falhou"        "ok|3 concorrente(s): 2 mudou (Loja A, Loja B); 1 falhou." "$(echo "$R" | jp resultado)|$(echo "$R" | jp resumo)"
check "A: título e preços"                      '["Título mudou: \"Câmera IP Full HD | Loja A\" → \"Câmera IP Full HD 2K | Loja A\"","Preço novo: R$ 89,90","Preço removido: R$ 99,90"]' "$(conc 'Loja A' mudancas.0.itens)"
check "B: só o texto mudou (e diz isso)"        '["O texto da página mudou (sem alteração de título, descrição ou preços)."]' "$(conc 'Loja B' mudancas.0.itens)"
check "C: a falha vem explicada"                "A página respondeu HTTP 500." "$(conc 'Loja C' erro)"
check "C: a última leitura boa não foi apagada" "C" "$(conc 'Loja C' snapshot.titulo)"
R="$(RODAR)"
check "rodar sem nada novo: sem mudança"        "2 sem mudança" "$(echo "$R" | jp resumo | grep -o '2 sem mudança')"
check "e o histórico de A não ganha linha à toa" "1" "$(VER | php_json 'foreach ($d["concorrentes"] as $c) if ($c["nome"]==="Loja A") echo count($c["mudancas"]);')"

echo ""
echo "=== Página de terceiros é texto puro ==="
PAG_X='<html><head><title>&lt;b&gt;Oferta&lt;/b&gt; <img src=x onerror=alert(1)> Final</title></head><body><h1><script>alert(1)</script>Título <i>real</i></h1></body></html>'
estado "$(php -r 'echo json_encode(["a"=>["html"=>$argv[1]], "b"=>["html"=>"<title>B</title>"], "c"=>["html"=>"<title>C</title>"]], JSON_UNESCAPED_UNICODE);' "$PAG_X")"
RODAR > /dev/null
check "tags dentro do título são removidas"     "sim" "$(conc 'Loja A' snapshot.titulo | grep -q '<img\|onerror=alert' && echo nao || echo sim)"
check "e o texto legível ficou"                 "sim" "$(conc 'Loja A' snapshot.titulo | grep -q 'Final' && echo sim || echo nao)"
check "script do H1 não vira texto"             "Título real" "$(conc 'Loja A' snapshot.h1)"

echo ""
echo "=== A busca se protege ==="
estado '{"a":{"html":"<title>A</title>"},"redir":{"status":302,"location":"/concorrente/a"},"fora":{"status":302,"location":"http://10.0.0.5/segredo"},"esq":{"status":302,"location":"file:///etc/passwd"},"gig":{"gigante":true},"pdf":{"tipo":"application/pdf","html":"%PDF-1.4"}}'
cat > "$TMP/ajuste.php" <<PHPA
<?php
// reescreve só a lista do config (o define é a última linha acrescentada)
\$f = \$argv[1]; \$s = file_get_contents(\$f);
\$s = preg_replace("/define\('POLARIS_RADAR_CONCORRENTES'.*?\]\);\n/s", "", \$s);
\$s .= "define('POLARIS_RADAR_CONCORRENTES', [\n"
  . "  'Redireciona bem' => 'http://127.0.0.1:$FAKE/concorrente/redir',\n"
  . "  'Redireciona p/ rede interna' => 'http://127.0.0.1:$FAKE/concorrente/fora',\n"
  . "  'Redireciona p/ arquivo' => 'http://127.0.0.1:$FAKE/concorrente/esq',\n"
  . "  'Gigante' => 'http://127.0.0.1:$FAKE/concorrente/gig',\n"
  . "  'Não é HTML' => 'http://127.0.0.1:$FAKE/concorrente/pdf',\n"
  . "  'http fora do laço' => 'http://exemplo.com/p',\n"
  . "  'IP interno' => 'https://10.0.0.5/p',\n"
  . "  'Metadados da nuvem' => 'https://169.254.169.254/latest',\n"
  . "  'localhost https' => 'https://localhost/p',\n"
  . "  'Com senha' => 'https://usuario:senha@exemplo.com/p',\n"
  . "]);\n";
file_put_contents(\$f, \$s);
PHPA
php "$TMP/ajuste.php" "$SEGREDOS/config.php"
RODAR > /dev/null
check "redirecionamento para a mesma máquina de teste: segue e lê" "sim" "$(conc 'Redireciona bem' snapshot.titulo | grep -q '^A$' && echo sim || echo nao)"
check "redireciona para rede interna: recusado" "Redirecionamento recusado: URL não permitida: só https (ou http local de teste)." "$(conc 'Redireciona p/ rede interna' erro)"
check "redireciona para file://: recusado"      "Redirecionamento recusado: URL inválida (precisa de endereço, sem usuário e senha)." "$(conc 'Redireciona p/ arquivo' erro)"
check "página acima de 1,5 MB"                  "A página passa de 1,5 MB: não foi lida." "$(conc 'Gigante' erro)"
check "o que não é HTML"                        "A página não é HTML." "$(conc 'Não é HTML' erro)"
check "http fora do laço local"                 "URL não permitida: só https (ou http local de teste)." "$(conc 'http fora do laço' erro)"
check "https para IP interno"                   "O endereço da página é interno ou não resolve: não é permitido." "$(conc 'IP interno' erro)"
check "https para os metadados da nuvem (169.254.169.254)" "O endereço da página é interno ou não resolve: não é permitido." "$(conc 'Metadados da nuvem' erro)"
check "https para localhost"                    "O endereço da página é interno ou não resolve: não é permitido." "$(conc 'localhost https' erro)"
check "usuário:senha na URL"                    "URL inválida (precisa de endereço, sem usuário e senha)." "$(conc 'Com senha' erro)"
check "nenhuma requisição saiu para 10.0.0.5 ou para o arquivo (o fake só viu as do laço local)" "0" "$(grep -c '10.0.0.5\|etc/passwd' "$TMP/fake.log")"

echo ""
echo "=== A URL e o segredo dela nunca vazam ==="
for f in radar-concorrentes.json auditoria.json agentes.json; do
  check "o token da URL fora de $f"             "0" "$(grep -c 'SEGREDO-NA-URL' "$SEGREDOS/$f" 2>/dev/null | head -1)"
done
check "nem na resposta do radar_ver"            "0" "$(VER | grep -c 'SEGREDO-NA-URL')"
check "nem no log do agente"                    "0" "$(pg TOKEN_MASTER '{"acao":"agentes_log","id":"radar-concorrentes"}' | grep -c 'SEGREDO-NA-URL')"

resumo "Radar de concorrentes"
