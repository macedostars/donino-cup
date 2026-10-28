#!/usr/bin/env bash
# Arquivador de comprovantes (etapa 5): PDFs da caixa de entrada → pastas do financeiro.
#
# Cobre: extrai PDF de e-mail multipart (inclusive aninhado, nome com acento em RFC 2047 e
# RFC 2231); classifica em boleto/comprovante/nota fiscal/outros; grava só dentro da pasta do
# financeiro (nome saneado: "../" não escapa); rejeita o que não começa com %PDF-; não duplica
# (nem por conteúdo, nem baixando a mesma mensagem de novo); não baixa mensagem gigante; só
# lê o e-mail (BODY.PEEK, EXAMINE); permissão por departamento; download pelo índice.
#
# ATENÇÃO: o IMAP aqui é um FALSO (tests/fakes/imap_falso.js). NÃO prova o Gmail de verdade.
#
# Uso: bash tests/agentes_comprovantes_test.sh

source "$(dirname "${BASH_SOURCE[0]}")/lib.sh"
RAIZ="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
subir_polaris 8906 || { echo "FALHA: fixture não subiu"; exit 1; }
TMP="$(mktemp -d)"; IMAP=8998
trap 'derrubar_polaris; [ -n "${IMAP_PID:-}" ] && kill "$IMAP_PID" 2>/dev/null; rm -rf "$TMP"' EXIT
pg() { rm -f "$SEGREDOS/rate-limit.json"; polaris_post "$1" "$2"; }
jp() { php -r '$d=json_decode(stream_get_contents(STDIN),true); $v=$d; foreach (explode(".",$argv[1]) as $p) $v=(is_array($v) && array_key_exists($p,$v)) ? $v[$p] : null; echo is_bool($v)?($v?"true":"false"):(is_array($v)?json_encode($v,JSON_UNESCAPED_UNICODE):(string)$v);' "$1"; }
php_json() { local c="$1"; shift; php -r '$d=json_decode(stream_get_contents(STDIN),true); '"$c" "$@"; }
SEM_PERM='Você não tem permissão para os agentes. Peça ao Master.'

# --- 7 e-mails montados em MIME de verdade
php -r '
$pdf = fn($t) => "%PDF-1.4\n1 0 obj<<>>endobj\n% $t\ntrailer<<>>\n%%EOF\n";
$b64 = fn($s) => chunk_split(base64_encode($s), 76, "\r\n");
$cab = fn($de,$assunto,$mid,$extra) => "From: $de\r\nTo: caixa@exemplo.com\r\nSubject: $assunto\r\nDate: Mon, 26 Oct 2026 10:00:00 -0300\r\nMessage-ID: $mid\r\nMIME-Version: 1.0\r\n$extra";
$misto = fn($partes,$bd="BND") => "Content-Type: multipart/mixed; boundary=\"$bd\"\r\n\r\n" . implode("", array_map(fn($p) => "--$bd\r\n$p\r\n", $partes)) . "--$bd--\r\n";
$txt = "Content-Type: text/plain; charset=utf-8\r\n\r\nSegue em anexo.";
$anexo = fn($tipo,$cd,$conteudo) => "Content-Type: $tipo\r\nContent-Disposition: $cd\r\nContent-Transfer-Encoding: base64\r\n\r\n" . $b64($conteudo);
$nomeAcento = "=?UTF-8?B?" . base64_encode("comprovante pix único.pdf") . "?=";
$msgs = [
 [101, "Banco <aviso@itau.com.br>", "Seu boleto vence amanhã", "<b101@x>", $cab("Banco <aviso@itau.com.br>","Seu boleto vence amanhã","<b101@x>", $misto([$txt, $anexo("application/pdf","attachment; filename=\"Boleto_Outubro.pdf\"",$pdf("boleto"))]))],
 [102, "Maria <maria@fornecedor.com>", "Comprovante de pagamento", "<b102@x>", $cab("Maria <maria@fornecedor.com>","Comprovante de pagamento","<b102@x>", $misto([$txt, $anexo("application/pdf","attachment; filename=\"$nomeAcento\"",$pdf("pix"))]))],
 [103, "Contab <nf@contab.com>", "NF-e 123", "<b103@x>", $cab("Contab <nf@contab.com>","NF-e 123","<b103@x>", "Content-Type: multipart/mixed; boundary=\"EXT\"\r\n\r\n--EXT\r\nContent-Type: multipart/alternative; boundary=\"ALT\"\r\n\r\n--ALT\r\nContent-Type: text/plain\r\n\r\nNota em anexo\r\n--ALT\r\nContent-Type: text/html\r\n\r\n<p>Nota em anexo</p>\r\n--ALT--\r\n\r\n--EXT\r\n" . $anexo("application/pdf","attachment; filename*=UTF-8\x27\x27Nota%20Fiscal%20123.pdf",$pdf("nf")) . "\r\n--EXT--\r\n")],
 [104, "Mal <mal@x.com>", "documentos", "<b104@x>", $cab("Mal <mal@x.com>","documentos","<b104@x>", $misto([$txt, $anexo("application/pdf","attachment; filename=\"../../../passwd.pdf\"",$pdf("traversal")), $anexo("application/pdf","attachment; filename=\"virus.pdf\"","MZ\x90\x00 executavel disfarcado"), $anexo("application/octet-stream","attachment; filename=\"extrato.pdf\"",$pdf("extrato"))]))],
 [105, "Sem <sem@x.com>", "so texto", "<b105@x>", $cab("Sem <sem@x.com>","so texto","<b105@x>", "Content-Type: text/plain\r\n\r\nnada de anexo")],
 [106, "Banco <aviso@itau.com.br>", "Reenvio do boleto", "<b106@x>", $cab("Banco <aviso@itau.com.br>","Reenvio do boleto","<b106@x>", $misto([$txt, $anexo("application/pdf","attachment; filename=\"copia.pdf\"",$pdf("boleto"))]))],
 [107, "Gigante <g@x.com>", "arquivo enorme", "<b107@x>", $cab("Gigante <g@x.com>","arquivo enorme","<b107@x>", $misto([$txt, $anexo("application/pdf","attachment; filename=\"enorme.pdf\"",$pdf("enorme"))])), 30000000],
];
$out = [];
foreach ($msgs as $m) $out[] = ["uid"=>$m[0], "seen"=>true, "from"=>$m[1], "subject"=>$m[2], "date"=>"Mon, 26 Oct 2026 10:00:00 -0300", "messageId"=>$m[3], "body"=>"x", "raw"=>$m[4], "size"=>$m[5] ?? null];
file_put_contents($argv[1], json_encode(["INBOX"=>$out]));
' "$TMP/msgs.json"
node "$RAIZ/tests/fakes/imap_falso.js" "$IMAP" "$TMP/msgs.json" "$TMP/imap.log" > "$TMP/imap.out" 2>&1 &
IMAP_PID=$!
for _ in $(seq 1 30); do grep -q pronto "$TMP/imap.out" 2>/dev/null && break; sleep 0.2; done
cat >> "$SEGREDOS/config.php" <<PHPC
define('POLARIS_IMAP_HOST', '127.0.0.1'); define('POLARIS_IMAP_PORT', $IMAP); define('POLARIS_IMAP_SSL', false);
define('POLARIS_AGENTES_DONO', 'chefe');
PHPC
PASTA="$SEGREDOS/financeiro"

echo "=== Antes de rodar ==="
check "o agente tem executor (nasce pausado)"   "pausado" "$(pg TOKEN_MASTER '{"acao":"agentes_listar"}' | php_json 'foreach ($d["agentes"] as $a) if ($a["id"]==="arquivador-comprovantes") echo $a["status"];')"
check "sem Gmail conectado diz o que falta"     "erro" "$(pg TOKEN_MASTER '{"acao":"agentes_executar","id":"arquivador-comprovantes"}' | jp resultado)"
check "e nada foi criado"                       "nao" "$([ -d "$PASTA" ] && echo sim || echo nao)"
pg TOKEN_MASTER '{"acao":"salvar_conector_pessoal","plataforma":"gmail","campos":{"email":"caixa@exemplo.com","app_password":"senhadeapp"}}' > /dev/null

echo ""
echo "=== Arquiva ==="
R="$(pg TOKEN_MASTER '{"acao":"agentes_executar","id":"arquivador-comprovantes"}')"
check "roda ok"                                 "ok" "$(echo "$R" | jp resultado)"
check "5 PDFs novos e 1 repetido (boleto reenviado); o vírus e o gigante ficam de fora" "5 PDF(s) arquivado(s) (1 boletos, 1 comprovantes de pagamento, 1 notas fiscais, 2 outros), 1 já estavam arquivados." "$(echo "$R" | jp resumo)"
check "os PDFs estão no disco, por mês e tipo"  "5" "$(find "$PASTA" -type f -name '*.pdf' | wc -l | tr -d ' ')"
check "boleto em 2026-10/boleto"                "1" "$(find "$PASTA/2026-10/boleto" -type f -name '*-Boleto_Outubro.pdf' | wc -l | tr -d ' ')"
check "nome com acento (RFC 2047) saneado"      "1" "$(find "$PASTA/2026-10/comprovante" -type f -name '*-comprovante_pix_unico.pdf' | wc -l | tr -d ' ')"
check "nome RFC 2231 (filename*=) decodificado" "1" "$(find "$PASTA/2026-10/nota-fiscal" -type f -name '*-Nota_Fiscal_123.pdf' | wc -l | tr -d ' ')"
check "octet-stream com nome .pdf entra como 'outros'" "1" "$(find "$PASTA/2026-10/outros" -type f -name '*-extrato.pdf' | wc -l | tr -d ' ')"
check "'../../../passwd.pdf' não escapou: ficou dentro da pasta" "1" "$(find "$PASTA/2026-10/outros" -type f -name '*-passwd.pdf' | wc -l | tr -d ' ')"
check "nenhum PDF fora da pasta do financeiro"  "0" "$(find "$SEGREDOS/.." -maxdepth 3 -name '*.pdf' -not -path "$PASTA/*" 2>/dev/null | wc -l | tr -d ' ')"
check "o executável disfarçado de PDF foi recusado" "0" "$(grep -rl 'executavel disfarcado' "$PASTA" | wc -l | tr -d ' ')"
check "arquivo 0640"                            "640" "$(stat -c %a "$(find "$PASTA" -type f -name '*Boleto_Outubro.pdf' | head -1)")"
check "o conteúdo é o do anexo (começa com %PDF-)" "5" "$(find "$PASTA" -type f -name '*.pdf' | while read -r f; do head -c5 "$f"; echo; done | grep -c '^%PDF-$')"
check "a mensagem gigante nem foi baixada"      "0" "$(grep -c 'UID FETCH 107 (BODY.PEEK\[\])' "$TMP/imap.log")"
check "só leu: EXAMINE, BODY.PEEK e nenhum comando de escrita" "0" "$(grep -E 'FETCH' "$TMP/imap.log" | grep -v 'BODY.PEEK\|RFC822.SIZE' | wc -l | tr -d ' ')"
check "nunca SELECT (abre em somente leitura)"  "0" "$(grep -c ' SELECT ' "$TMP/imap.log")"
check "nenhum STORE/EXPUNGE/DELETE/APPEND/COPY" "0" "$(grep -cE ' (STORE|EXPUNGE|DELETE|APPEND|COPY|MOVE) |UID (STORE|COPY|MOVE|EXPUNGE)' "$TMP/imap.log")"

echo ""
echo "=== Rodar de novo não duplica nem baixa de novo ==="
BAIXADAS="$(grep -c 'BODY.PEEK\[\])' "$TMP/imap.log")"
check "segunda rodada: nada novo"               "Nenhum PDF novo na caixa de entrada." "$(pg TOKEN_MASTER '{"acao":"agentes_executar","id":"arquivador-comprovantes"}' | jp resumo)"
check "e não baixou mensagem nenhuma de novo"   "$BAIXADAS" "$(grep -c 'BODY.PEEK\[\])' "$TMP/imap.log")"
check "continuam 5 arquivos"                    "5" "$(find "$PASTA" -type f -name '*.pdf' | wc -l | tr -d ' ')"

echo ""
echo "=== Lista, filtros e permissão ==="
check "admin sem liberação: recusado"           "$SEM_PERM|$SEM_PERM" "$(pg TOKEN_ADMIN '{"acao":"comprovantes_listar"}' | jp erro)|$(pg TOKEN_ADMIN '{"acao":"comprovante_baixar","id":"x"}' | jp erro)"
check "usuário comum: 'só o admin'"             "Só o admin pode fazer isso." "$(pg TOKEN_COMUM '{"acao":"comprovantes_listar"}' | jp erro)"
pg TOKEN_MASTER '{"acao":"agentes_permissoes_salvar","slug":"gestor","departamentos":["comunicacao"],"pode_aprovar":false}' > /dev/null
check "liberado só em Comunicação: continua recusado" "$SEM_PERM" "$(pg TOKEN_ADMIN '{"acao":"comprovantes_listar"}' | jp erro)"
pg TOKEN_MASTER '{"acao":"agentes_permissoes_salvar","slug":"gestor","departamentos":["financeiro"],"pode_aprovar":false}' > /dev/null
L="$(pg TOKEN_ADMIN '{"acao":"comprovantes_listar"}')"
check "liberado em Financeiro: lista os 5"      "true|5" "$(echo "$L" | jp ok)|$(echo "$L" | php_json 'echo count($d["itens"]);')"
check "contagem por tipo"                       "1|1|1|2" "$(echo "$L" | php_json 'echo ($d["contagem"]["boleto"]??0),"|",($d["contagem"]["comprovante"]??0),"|",($d["contagem"]["nota-fiscal"]??0),"|",($d["contagem"]["outros"]??0);')"
check "meses e categorias para a tela"          "2026-10|4" "$(echo "$L" | php_json 'echo implode(",",$d["meses"]),"|",count($d["categorias"]);')"
check "o caminho do arquivo NÃO vai para o navegador" "0" "$(echo "$L" | grep -c '"arquivo"')"
check "filtro por tipo"                         "2" "$(pg TOKEN_ADMIN '{"acao":"comprovantes_listar","categoria":"outros"}' | php_json 'echo count($d["itens"]);')"
check "filtro por mês que não existe"           "0" "$(pg TOKEN_ADMIN '{"acao":"comprovantes_listar","mes":"2020-01"}' | php_json 'echo count($d["itens"]);')"
check "traz remetente e assunto"                "Banco <aviso@itau.com.br>|Seu boleto vence amanhã" "$(echo "$L" | php_json 'foreach ($d["itens"] as $i) if ($i["categoria"]==="boleto") echo $i["de"],"|",$i["assunto"];')"

echo ""
echo "=== Download pelo índice ==="
ID="$(echo "$L" | php_json 'foreach ($d["itens"] as $i) if ($i["categoria"]==="boleto") echo $i["id"];')"
D="$(pg TOKEN_ADMIN "{\"acao\":\"comprovante_baixar\",\"id\":\"$ID\"}")"
ORIG="$(find "$PASTA/2026-10/boleto" -type f | head -1)"
check "devolve o PDF inteiro, byte a byte"      "$(sha1sum < "$ORIG" | cut -d' ' -f1)" "$(echo "$D" | php_json 'echo sha1(base64_decode($d["conteudo_base64"]));')"
check "e o nome saneado"                        "Boleto_Outubro.pdf" "$(echo "$D" | jp nome)"
check "id inventado"                            "Comprovante não encontrado." "$(pg TOKEN_ADMIN '{"acao":"comprovante_baixar","id":"naoexiste"}' | jp erro)"
check "caminho vindo do navegador é ignorado"   "Comprovante não encontrado." "$(pg TOKEN_ADMIN '{"acao":"comprovante_baixar","id":"../../config.php","arquivo":"../../config.php"}' | jp erro)"
check "o download fica na auditoria"            "sim" "$(grep -q 'comprovante_baixar' "$SEGREDOS/auditoria.json" && echo sim || echo nao)"
check "a senha do Gmail não vaza para índice nem log" "0" "$(cat "$SEGREDOS/comprovantes-financeiro.json" "$SEGREDOS/auditoria.json" "$SEGREDOS/agentes.json" | grep -c 'senhadeapp')"

resumo "Arquivador de comprovantes"
