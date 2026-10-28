#!/usr/bin/env bash
# Agente de e-mail (etapa 2): triagem por IMAP em 7 caixas.
#
# O polaris.php lê a caixa de entrada por IMAP (só leitura: BODY.PEEK, nada
# de STORE/EXPUNGE), classifica por regras (sem IA: e-mail é conteúdo de
# terceiros) e guarda o resultado na caixa de triagem. O motor roda quem
# está vencido, não duplica, e registra o resultado no log do agente.
#
# ATENÇÃO: o servidor IMAP aqui é um FALSO (tests/fakes/imap_falso.js). Prova o
# cliente contra o protocolo; NÃO prova o Gmail de verdade.
#
# Uso: bash tests/agentes_triagem_email_test.sh

source "$(dirname "${BASH_SOURCE[0]}")/lib.sh"
RAIZ="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
subir_polaris 8900 || { echo "FALHA: fixture não subiu"; exit 1; }
TMP="$(mktemp -d)"
IMAP_PORTA=8991
trap 'derrubar_polaris; [ -n "${IMAP_PID:-}" ] && kill "$IMAP_PID" 2>/dev/null; rm -rf "$TMP"' EXIT
pg() { rm -f "$SEGREDOS/rate-limit.json"; polaris_post "$1" "$2"; }
jp() { php -r '$d=json_decode(stream_get_contents(STDIN),true); $v=$d; foreach (explode(".",$argv[1]) as $p) $v=(is_array($v) && array_key_exists($p,$v)) ? $v[$p] : null; echo is_bool($v)?($v?"true":"false"):(is_array($v)?json_encode($v,JSON_UNESCAPED_UNICODE):(string)$v);' "$1"; }
php_json() { local c="$1"; shift; php -r '$d=json_decode(stream_get_contents(STDIN),true); '"$c" "$@"; }

# --- 8 e-mails: um por caixa + um sem pista + um já lido (que não deve aparecer)
SUBJ_B64="=?UTF-8?B?$(printf 'Boleto vencendo amanhã' | base64 -w0)?="
cat > "$TMP/msgs.json" <<JSON
[
 {"uid":101,"seen":false,"from":"Banco <aviso@itau.com.br>","subject":"$SUBJ_B64","date":"Tue, 27 Oct 2026 09:00:00 -0300","messageId":"<m101@x>","body":"Seu boleto com vencimento amanh=C3=A3 est=C3=A1 dispon=C3=ADvel. Pague pelo pix."},
 {"uid":102,"seen":false,"from":"Maria Souza <maria@cliente.com>","subject":"Orçamento de câmeras","date":"Tue, 27 Oct 2026 09:05:00 -0300","messageId":"<m102@x>","body":"Oi, gostaria de comprar 4 cameras CFTV e preciso de instalacao. Quanto custa?"},
 {"uid":103,"seen":false,"from":"Prefeitura <compras@cidade.gov.br>","subject":"Edital de pregão 12/2026","date":"Tue, 27 Oct 2026 09:10:00 -0300","messageId":"<m103@x>","body":"Segue o edital do pregao eletronico para habilitacao dos fornecedores."},
 {"uid":104,"seen":false,"from":"Promoções <ofertas@lixo.biz>","subject":"Promoção imperdível!!! clique aqui","date":"Tue, 27 Oct 2026 09:15:00 -0300","messageId":"<m104@x>","body":"Ganhe dinheiro rapido, oferta exclusiva, clique aqui. Para descadastrar responda."},
 {"uid":105,"seen":false,"from":"Shopee <no-reply@shopee.com.br>","subject":"Venda realizada","date":"Tue, 27 Oct 2026 09:20:00 -0300","messageId":"<m105@x>","body":"Sua venda foi realizada. Novo pedido no marketplace."},
 {"uid":106,"seen":false,"from":"Atacado <vendas@fornecedor.com>","subject":"Cotação e prazo de entrega","date":"Tue, 27 Oct 2026 09:25:00 -0300","messageId":"<m106@x>","body":"Segue a tabela de precos e o prazo de entrega. Frete incluso."},
 {"uid":107,"seen":false,"from":"Tio Zé <ze@familia.net>","subject":"oi","date":"Tue, 27 Oct 2026 09:30:00 -0300","messageId":"<m107@x>","body":"tudo bem por ai?"},
 {"uid":108,"seen":true,"from":"Já lido <lido@x.com>","subject":"Boleto antigo","date":"Mon, 26 Oct 2026 09:00:00 -0300","messageId":"<m108@x>","body":"boleto"}
]
JSON
node "$RAIZ/tests/fakes/imap_falso.js" "$IMAP_PORTA" "$TMP/msgs.json" "$TMP/imap.log" > "$TMP/imap.out" 2>&1 &
IMAP_PID=$!
for _ in $(seq 1 30); do grep -q pronto "$TMP/imap.out" 2>/dev/null && break; sleep 0.2; done

cat >> "$SEGREDOS/config.php" <<PHPC
define('POLARIS_IMAP_HOST', '127.0.0.1'); define('POLARIS_IMAP_PORT', $IMAP_PORTA); define('POLARIS_IMAP_SSL', false);
define('POLARIS_AGENTES_DONO', 'chefe');
PHPC

echo "=== Antes de configurar ==="
pg TOKEN_MASTER '{"acao":"agentes_listar"}' > /dev/null
check "o agente de e-mail já tem executor (passa a pausado)" "pausado" "$(pg TOKEN_MASTER '{"acao":"agentes_listar"}' | php_json 'foreach ($d["agentes"] as $a) if ($a["id"]==="email-triagem") echo $a["status"];')"
# Um agente que o próprio Master cadastra nunca tem executor (o catálogo muda a cada etapa; este não).
pg TOKEN_MASTER '{"acao":"agentes_salvar","id":"agente-sem-executor","nome":"Sem executor","departamento":"vendas","tipo":"proativo","gatilho":{"tipo":"diario","hora":"07:30"},"descricao":"teste"}' > /dev/null
check "um agente sem executor segue planejado" "planejado" "$(pg TOKEN_MASTER '{"acao":"agentes_listar"}' | php_json 'foreach ($d["agentes"] as $a) if ($a["id"]==="agente-sem-executor") echo $a["status"];')"
check "rodar sem Gmail conectado diz o que falta" "erro|Gmail não conectado para chefe (Conectores → Gmail)." "$(pg TOKEN_MASTER '{"acao":"agentes_executar","id":"email-triagem"}' | jp resultado)|$(pg TOKEN_MASTER '{"acao":"agentes_log","id":"email-triagem"}' | php_json 'echo $d["log"][0]["texto"];')"
check "agente sem executor não roda"      "Este agente ainda não tem executor: fica como planejado até o executor existir." "$(pg TOKEN_MASTER '{"acao":"agentes_executar","id":"agente-sem-executor"}' | jp erro)"
check "comum e admin não rodam agente"    "Restrito ao Master Admin.|Restrito ao Master Admin." "$(pg TOKEN_COMUM '{"acao":"agentes_executar","id":"email-triagem"}' | jp erro)|$(pg TOKEN_ADMIN '{"acao":"agentes_executar_vencidos"}' | jp erro)"
check "nem a caixa de triagem (admin sem permissão)" "Você não tem permissão para os agentes. Peça ao Master." "$(pg TOKEN_ADMIN '{"acao":"triagem_listar"}' | jp erro)"

echo ""
echo "=== Senha errada ==="
pg TOKEN_MASTER '{"acao":"salvar_conector_pessoal","plataforma":"gmail","campos":{"email":"caixa@exemplo.com","app_password":"senha-errada"}}' > /dev/null
R="$(pg TOKEN_MASTER '{"acao":"agentes_executar","id":"email-triagem"}')"
check "o IMAP recusa: o agente vai para erro com a causa" "erro|O IMAP recusou o login (a senha de app pode ter mudado ou expirado)." "$(echo "$R" | jp resultado)|$(echo "$R" | jp resumo)"
check "e o status do agente é erro"       "erro" "$(pg TOKEN_MASTER '{"acao":"agentes_listar"}' | php_json 'foreach ($d["agentes"] as $a) if ($a["id"]==="email-triagem") echo $a["status"];')"
check "a senha NUNCA aparece no log do agente" "0" "$(pg TOKEN_MASTER '{"acao":"agentes_log","id":"email-triagem"}' | grep -c 'senha-errada')"
check "nem na auditoria"                  "0" "$(grep -c 'senha-errada' "$SEGREDOS/auditoria.json")"

echo ""
echo "=== Triagem de verdade ==="
pg TOKEN_MASTER '{"acao":"salvar_conector_pessoal","plataforma":"gmail","campos":{"email":"caixa@exemplo.com","app_password":"senhadeapp"}}' > /dev/null
R="$(pg TOKEN_MASTER '{"acao":"agentes_executar","id":"email-triagem"}')"
check "roda ok"                           "ok" "$(echo "$R" | jp resultado)"
check "7 e-mails novos (o já lido fica de fora)" "sim" "$(echo "$R" | jp resumo | grep -q '^7 e-mails novos triados:' && echo sim || echo nao)"
T="$(pg TOKEN_MASTER '{"acao":"triagem_listar","limite":50}')"
cat_de() { echo "$T" | php_json 'foreach ($d["itens"] as $i) if (strpos($i["origem_id"], $argv[1]) !== false) { $v = $i[$argv[2]]; echo is_bool($v) ? ($v ? "true" : "false") : $v; }' "$1" "$2"; }
check "boleto do banco → financeiro"      "financeiro" "$(cat_de m101 categoria)"
check "o assunto codificado (RFC 2047) foi decodificado" "Boleto vencendo amanhã" "$(cat_de m101 assunto)"
check "o corpo em quoted-printable foi decodificado" "sim" "$(cat_de m101 trecho | grep -q 'amanhã está disponível' && echo sim || echo nao)"
check "pedido de câmeras → clientes"      "clientes" "$(cat_de m102 categoria)"
check "assunto com UTF-8 cru (sem RFC 2047) mantém os acentos" "Orçamento de câmeras" "$(cat_de m102 assunto)"
check "idem no spam"                      "Promoção imperdível!!! clique aqui" "$(cat_de m104 assunto)"
check "e o remetente com acento (Tio Zé)" "Tio Zé <ze@familia.net>" "$(cat_de m107 de)"
check "edital de pregão → B2G/licitações" "licitacoes" "$(cat_de m103 categoria)"
check "promoção imperdível → spam"        "spam" "$(cat_de m104 categoria)"
check "Shopee → marketplaces"             "marketplaces" "$(cat_de m105 categoria)"
check "cotação e frete → fornecedores"    "fornecedores" "$(cat_de m106 categoria)"
check "sem pista: cai em pessoal MARCADO como incerto" "pessoal|true" "$(cat_de m107 categoria)|$(cat_de m107 incerto)"
check "a triagem certa NÃO é marcada incerta" "false" "$(cat_de m101 incerto)"
check "o e-mail já lido não entrou"       "0" "$(echo "$T" | php_json 'echo count(array_filter($d["itens"], fn($i)=>strpos($i["origem_id"],"m108")!==false));')"
check "contagem por categoria para o painel" "1|1|1|1|1|1|1" "$(echo "$T" | php_json 'foreach (["financeiro","clientes","licitacoes","spam","marketplaces","fornecedores","pessoal"] as $c) $o[]=$d["contagem"][$c] ?? 0; echo implode("|",$o);')"
check "as 7 caixas vêm com nome para a tela" "7" "$(echo "$T" | php_json 'echo count($d["categorias"]);')"
check "filtro por categoria"              "1" "$(pg TOKEN_MASTER '{"acao":"triagem_listar","categoria":"spam"}' | php_json 'echo count($d["itens"]);')"
check "o agente registrou a execução no log" "sim" "$(pg TOKEN_MASTER '{"acao":"agentes_log","id":"email-triagem"}' | php_json 'echo strpos($d["log"][0]["texto"], "7 e-mails novos triados") === 0 ? "sim" : "nao";')"

echo ""
echo "--- só lê"
check "usou BODY.PEEK (não marca como lido)" "sim" "$(grep -q 'BODY.PEEK\[TEXT\]' "$TMP/imap.log" && echo sim || echo nao)"
check "nenhum comando de escrita (STORE/EXPUNGE/DELETE/APPEND/COPY)" "0" "$(grep -cE ' (STORE|EXPUNGE|DELETE|APPEND|COPY|MOVE) |UID (STORE|COPY|MOVE|EXPUNGE)' "$TMP/imap.log")"
check "nenhum BODY[ sem PEEK"             "0" "$(grep -E 'FETCH' "$TMP/imap.log" | grep -v 'BODY.PEEK' | wc -l | tr -d ' ')"
check "a senha não vai em claro para o log do servidor falso (mascarada) mas o LOGIN usou aspas" "sim" "$(grep -q 'LOGIN "caixa@exemplo.com" "\*\*\*"' "$TMP/imap.log" && echo sim || echo nao)"

echo ""
echo "=== Não duplica ==="
R="$(pg TOKEN_MASTER '{"acao":"agentes_executar","id":"email-triagem"}')"
check "rodar de novo: nada novo"          "ok|Nenhum e-mail novo." "$(echo "$R" | jp resultado)|$(echo "$R" | jp resumo)"
check "a caixa continua com 7"            "7" "$(pg TOKEN_MASTER '{"acao":"triagem_listar","limite":200}' | php_json 'echo count($d["itens"]);')"

echo ""
echo "=== O motor: quem está vencido roda ==="
pg TOKEN_MASTER '{"acao":"agentes_status","id":"email-triagem","status":"ativo"}' > /dev/null
check "recém-rodado: não está vencido"    "0" "$(pg TOKEN_MASTER '{"acao":"agentes_executar_vencidos"}' | php_json 'echo count($d["rodadas"]);')"
# envelhece a última tentativa em 16 min (o intervalo do e-mail é 15)
php -r '$f=$argv[1]; $d=json_decode(file_get_contents($f),true); $d["email-triagem"]["ultima_tentativa"]=date("c", time()-16*60); file_put_contents($f, json_encode($d));' "$SEGREDOS/agentes.json"
R="$(pg TOKEN_MASTER '{"acao":"agentes_executar_vencidos"}')"
check "passou o intervalo: roda sozinho"  "email-triagem" "$(echo "$R" | php_json 'echo implode(",", array_column($d["rodadas"], "id"));')"
check "pausado não roda, mesmo vencido"   "0" "$(pg TOKEN_MASTER '{"acao":"agentes_status","id":"email-triagem","status":"pausado"}' >/dev/null; php -r '$f=$argv[1]; $d=json_decode(file_get_contents($f),true); $d["email-triagem"]["ultima_tentativa"]=date("c", time()-99*60); file_put_contents($f, json_encode($d));' "$SEGREDOS/agentes.json"; pg TOKEN_MASTER '{"acao":"agentes_executar_vencidos"}' | php_json 'echo count($d["rodadas"]);')"
echo ""
echo "--- trava contra execução dupla"
pg TOKEN_MASTER '{"acao":"agentes_status","id":"email-triagem","status":"ativo"}' > /dev/null
php -r '$f=$argv[1]; $d=json_decode(file_get_contents($f),true); $d["email-triagem"]["em_execucao_desde"]=date("c"); file_put_contents($f, json_encode($d));' "$SEGREDOS/agentes.json"
check "já está rodando: a segunda chamada não executa" "erro|Este agente já está rodando." "$(pg TOKEN_MASTER '{"acao":"agentes_executar","id":"email-triagem"}' | jp resultado)|$(pg TOKEN_MASTER '{"acao":"agentes_executar","id":"email-triagem"}' | jp resumo)"
php -r '$f=$argv[1]; $d=json_decode(file_get_contents($f),true); $d["email-triagem"]["em_execucao_desde"]=date("c", time()-700); file_put_contents($f, json_encode($d));' "$SEGREDOS/agentes.json"
check "trava velha (mais de 10 min) é ignorada" "ok" "$(pg TOKEN_MASTER '{"acao":"agentes_executar","id":"email-triagem"}' | jp resultado)"
check "e a trava é liberada no fim"       "nao" "$(grep -q em_execucao_desde "$SEGREDOS/agentes.json" && echo sim || echo nao)"

echo ""
echo "=== Servidor IMAP fora do ar ==="
kill "$IMAP_PID" 2>/dev/null; sleep 0.5
R="$(pg TOKEN_MASTER '{"acao":"agentes_executar","id":"email-triagem"}')"
check "o agente avisa que não conectou, sem quebrar" "erro|Não conectou em 127.0.0.1:$IMAP_PORTA." "$(echo "$R" | jp resultado)|$(echo "$R" | jp resumo)"

echo ""
echo "=== A classificação, regra por regra ==="
CLASS="$(cd "$RAIZ" && php -r '
  define("POLARIS_SECRETS_DIR", sys_get_temp_dir());
  function mb_x(){}
  $src = file_get_contents("polaris.php");
  $i = strpos($src, "function polaris_triagem_normalizar"); $f = strpos($src, "// Guarda os itens triados");
  eval(substr($src, $i, $f - $i));
  $c = function ($de, $as, $tx) { [$cat, $inc, $urg] = polaris_triagem_classificar($de, $as, $tx); return $cat . ($inc ? "?" : "") . ($urg ? "!" : ""); };
  echo "a=", $c("x@gov.br", "Pregão", "edital"), "\n";
  echo "b=", $c("x@y.com", "URGENTE: câmera offline", "o cliente reclamou, suporte por favor"), "\n";
  echo "c=", $c("x@y.com", "", ""), "\n";
  echo "d=", $c("aviso@itau.com.br", "oi", ""), "\n";
  echo "e=", $c("x@y.com", "Cotação", "boleto de frete, prazo de entrega, tabela de preços"), "\n";
')"
check "domínio .gov.br + palavras = licitações"   "a=licitacoes"  "$(echo "$CLASS" | grep '^a=')"
check "urgência é detectada (e não troca a categoria)" "b=clientes!" "$(echo "$CLASS" | grep '^b=')"
check "vazio: pessoal incerto"                    "c=pessoal?"    "$(echo "$CLASS" | grep '^c=')"
check "só o domínio do banco já pesa (3) → financeiro" "d=financeiro" "$(echo "$CLASS" | grep '^d=')"
check "mistura: ganha quem pontua mais"           "e=fornecedores" "$(echo "$CLASS" | grep '^e=')"

resumo "Agente de e-mail: triagem"
