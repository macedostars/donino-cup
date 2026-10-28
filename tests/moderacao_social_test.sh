#!/usr/bin/env bash
# Moderação da rede social na Central Master.
#
# denunciar_conteudo guardava a denúncia e nada a lia: o painel de moderação
# ficou "pra quando a Central Master estiver pronta". moderacao_listar e
# moderacao_decidir são esse painel, e esta suíte guarda o que importa nele:
#   - só o Master lê e decide;
#   - publicação e comentário aparecem com o texto denunciado, mas MENSAGEM
#     PRIVADA nunca mostra o conteúdo;
#   - remover apaga de verdade (publicação com as curtidas e comentários;
#     comentário sozinho) e só publicação e comentário se removem;
#   - decidir encerra TODAS as denúncias pendentes sobre o mesmo alvo, não
#     decide duas vezes, e deixa decisão e motivo na auditoria.
#
# Quatro camadas:
#  1. a aba e as duas chamadas;
#  2. a regra de quais botões cada denúncia mostra, extraída do
#     index-integrado.html e executada no Node;
#  3. o polaris.php real contra um MySQL de verdade (o mesmo da suíte da rede
#     social: SOCIAL_DB_*);
#  4. o texto da tela não leva a mensagem privada para lugar nenhum.
#
# Uso: bash tests/moderacao_social_test.sh

source "$(dirname "${BASH_SOURCE[0]}")/lib.sh"
RAIZ="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
FONTE="$RAIZ/index-integrado.html"
VIEW="$(sed -n '/^function ModeracaoSocialView/,/^}/p' "$FONTE")"

echo "=== A aba e as chamadas ==="
check "a aba está registrada na Central Master" "1" "$(grep -c 'key: "moderacaoSocial"' "$FONTE")"
check "a tela lista as denúncias"               "1" "$(echo "$VIEW" | grep -c 'acao: "moderacao_listar"')"
check "a tela decide"                           "1" "$(echo "$VIEW" | grep -c 'acao: "moderacao_decidir"')"
check "lê o erro do servidor (não engole)"      "1" "$(echo "$VIEW" | grep -c 'return polarisJson(resp)')"
check "as duas ações são só do Master no polaris.php" "2" "$(grep -cE "'moderacao_(listar|decidir)' => 'master'" "$RAIZ/polaris.php")"
check "remover pede segunda confirmação antes de chamar" "1" "$(echo "$VIEW" | grep -c 'Confirmar remoção')"
check "o botão que abre a confirmação NÃO decide"   "1" "$(echo "$VIEW" | grep 'Remover do ar' | grep -c 'setConfirmando(d.id)')"
check "a decisão 'remover' só é chamada de dentro da confirmação" "1" "$(echo "$VIEW" | grep -c 'decidir(d, "remover")')"

echo ""
echo "=== Quais botões cada denúncia mostra, extraído do próprio arquivo ==="
SAIDA="$(FONTE="$FONTE" node - <<'JS'
const fs = require('fs');
const src = fs.readFileSync(process.env.FONTE, 'utf8');
const i = src.indexOf('function acoesDaDenuncia(d) {');
const f = src.indexOf('const ROTULO_ALVO_DENUNCIA', i);
if (i < 0 || f < 0) { console.log('SEM_LOGICA'); process.exit(0); }
const { acoesDaDenuncia: a } = new Function(src.slice(i, f) + '\nreturn { acoesDaDenuncia };')();
const j = (x) => JSON.stringify(x);
console.log('publicacao=' + j(a({ status: 'pendente', tipo_alvo: 'publicacao', alvo: { existe: true } })));
console.log('comentario=' + j(a({ status: 'pendente', tipo_alvo: 'comentario', alvo: { existe: true } })));
console.log('publicacaoApagada=' + j(a({ status: 'pendente', tipo_alvo: 'publicacao', alvo: { existe: false } })));
console.log('mensagem=' + j(a({ status: 'pendente', tipo_alvo: 'mensagem', alvo: { existe: true, conteudo_oculto: true } })));
console.log('pessoa=' + j(a({ status: 'pendente', tipo_alvo: 'pessoa', alvo: { existe: true } })));
console.log('jaAnalisada=' + j(a({ status: 'analisada', tipo_alvo: 'publicacao', alvo: { existe: true } })));
console.log('semAlvo=' + j(a({ status: 'pendente', tipo_alvo: 'publicacao' })));
console.log('nulo=' + j(a(null)));
JS
)"
check "a lógica existe no arquivo"             "sim" "$(echo "$SAIDA" | grep -q SEM_LOGICA && echo nao || echo sim)"
check "publicação existente: remover ou manter" 'publicacao=["remover","manter"]' "$(echo "$SAIDA" | grep '^publicacao=')"
check "comentário existente: remover ou manter" 'comentario=["remover","manter"]' "$(echo "$SAIDA" | grep '^comentario=')"
check "publicação que já não existe: só marcar como analisada" 'publicacaoApagada=["analisada"]' "$(echo "$SAIDA" | grep '^publicacaoApagada=')"
check "mensagem privada: NUNCA remover, só analisada" 'mensagem=["analisada"]' "$(echo "$SAIDA" | grep '^mensagem=')"
check "pessoa: só analisada"                    'pessoa=["analisada"]' "$(echo "$SAIDA" | grep '^pessoa=')"
check "denúncia já analisada: nenhum botão"     'jaAnalisada=[]' "$(echo "$SAIDA" | grep '^jaAnalisada=')"
check "sem dados do alvo: não oferece remover"  'semAlvo=["analisada"]' "$(echo "$SAIDA" | grep '^semAlvo=')"
check "denúncia nula não quebra"                'nulo=[]' "$(echo "$SAIDA" | grep '^nulo=')"

echo ""
echo "=== O servidor de verdade (MySQL) ==="
DB_HOST="${SOCIAL_DB_HOST:-127.0.0.1}"; DB_PORT="${SOCIAL_DB_PORT:-3307}"
DB_NAME="${SOCIAL_DB_NAME:-polaris_teste}"; DB_USER="${SOCIAL_DB_USER:-polaris_teste}"; DB_PASS="${SOCIAL_DB_PASS:-senha-de-teste}"
mysql_teste() { mysql -h "$DB_HOST" -P "$DB_PORT" -u "$DB_USER" -p"$DB_PASS" "$DB_NAME" "$@"; }
if ! mysql_teste -e "SELECT 1;" > /dev/null 2>&1; then
  echo "PULADO — sem o MySQL de teste em ${DB_HOST}:${DB_PORT}/${DB_NAME} (o mesmo da suíte da rede social)."
  echo ""
  resumo "Moderação da rede social"
  exit 0
fi
mysql_teste -e "DELETE FROM publicacoes; DELETE FROM mensagens_privadas; DELETE FROM denuncias; DELETE FROM notificacoes_sociais;" 2>/dev/null

PORTA=8895
porta_ocupada "$PORTA" && exit 1
FIX="$(mktemp -d)"; mkdir -p "$FIX/polaris-secrets" "$FIX/public_html/api"
cp "$RAIZ"/*.php "$FIX/public_html/api/" 2>/dev/null
cat > "$FIX/polaris-secrets/config.php" <<PHPC
<?php
define('ANTHROPIC_API_KEY', 'chave-de-teste-nunca-usada');
define('ALLOWED_ORIGIN', 'http://127.0.0.1');
define('CLAUDE_MODEL_HAIKU', 'claude-haiku-4-5-20251001');
define('CLAUDE_MODEL_SONNET', 'claude-sonnet-5');
define('POLARIS_ENCRYPTION_KEY', '01234567890123456789012345678901');
define('LIMITE_DIARIO_NAO_ADMIN', 1.0);
define('DB_HOST', '${DB_HOST}'); define('DB_PORT', '${DB_PORT}'); define('DB_NAME', '${DB_NAME}');
define('DB_USER', '${DB_USER}'); define('DB_PASS', '${DB_PASS}');
define('POLARIS_USERS', [
    'TOKEN_ANA'    => ['slug' => 'ana',    'nome' => 'Ana',    'admin' => false],
    'TOKEN_BRUNO'  => ['slug' => 'bruno',  'nome' => 'Bruno',  'admin' => false],
    'TOKEN_CARLA'  => ['slug' => 'carla',  'nome' => 'Carla',  'admin' => false],
    'TOKEN_ADMIN'  => ['slug' => 'gestor', 'nome' => 'Gestor', 'admin' => true],
    'TOKEN_MASTER' => ['slug' => 'chefe',  'nome' => 'Chefe',  'admin' => true, 'master_admin' => true],
]);
PHPC
php -S "127.0.0.1:${PORTA}" -d opcache.enable=0 -t "$FIX/public_html" > "$FIX/servidor.log" 2>&1 &
SERVIDOR_PID=$!
BASE="http://127.0.0.1:${PORTA}"; SEGREDOS="$FIX/polaris-secrets"
for _ in $(seq 1 40); do curl -s -o /dev/null --max-time 1 "$BASE/api/polaris.php" 2>/dev/null && break; sleep 0.25; done
trap '[ -n "${SERVIDOR_PID:-}" ] && kill "$SERVIDOR_PID" 2>/dev/null; rm -rf "$FIX"' EXIT
pg() { rm -f "$SEGREDOS/rate-limit.json"; polaris_post "$1" "$2"; }
campos() { php -r '$d=json_decode(stream_get_contents(STDIN),true); $o=[]; foreach (array_slice($argv,1) as $k) { $v=$d; foreach (explode(".",$k) as $p) $v=(is_array($v) && array_key_exists($p,$v)) ? $v[$p] : null; $o[]=is_bool($v)?($v?"true":"false"):(is_array($v)?count($v):(string)$v);} echo implode("|",$o);' "$@"; }
sql() { mysql_teste -N -e "$1" 2>/dev/null; }
status_de() { sql "SELECT status FROM denuncias WHERE id=$1"; }

# --- cenário ---
P1="$(pg TOKEN_ANA '{"acao":"post_criar","texto":"Texto ofensivo do post da Ana"}' | campo publicacao_id)"
P2="$(pg TOKEN_ANA '{"acao":"post_criar","texto":"Post normal da Ana"}' | campo publicacao_id)"
pg TOKEN_BRUNO "{\"acao\":\"comentario_criar\",\"publicacao_id\":\"$P2\",\"texto\":\"Comentário ofensivo do Bruno\"}" > /dev/null
C1="$(sql "SELECT id FROM comentarios WHERE publicacao_id='$P2' LIMIT 1")"
pg TOKEN_BRUNO "{\"acao\":\"curtida_alternar\",\"publicacao_id\":\"$P1\"}" > /dev/null
sql "INSERT INTO mensagens_privadas (chat_id, autor_slug, texto) VALUES ('ana_bruno','ana','SEGREDO-DA-CONVERSA-123')"
M1="$(sql "SELECT id FROM mensagens_privadas WHERE texto='SEGREDO-DA-CONVERSA-123'")"
check "cenário: 2 publicações, 1 comentário, 1 mensagem" "sim" "$([ -n "$P1" ] && [ -n "$P2" ] && [ -n "$C1" ] && [ -n "$M1" ] && echo sim || echo nao)"
den() { pg "$1" "{\"acao\":\"denunciar_conteudo\",\"tipo_alvo\":\"$2\",\"alvo_id\":\"$3\",\"motivo\":\"$4\"}" | campo ok; }
check "carla denuncia o post 1"        "true" "$(den TOKEN_CARLA publicacao "$P1" "ofensivo")"
check "bruno denuncia o MESMO post"    "true" "$(den TOKEN_BRUNO publicacao "$P1" "acho abusivo")"
check "carla denuncia o comentário"    "true" "$(den TOKEN_CARLA comentario "$C1" "xingamento")"
check "carla denuncia a mensagem"      "true" "$(den TOKEN_CARLA mensagem "$M1" "ameaça")"
check "carla denuncia a pessoa"        "true" "$(den TOKEN_CARLA pessoa ana "perfil falso")"
check "carla denuncia um post que não existe mais" "true" "$(den TOKEN_CARLA publicacao "id-que-sumiu" "era ofensivo")"

echo ""
echo "--- só o Master"
for quem in TOKEN_ADMIN TOKEN_CARLA; do
  check "$quem: listar é recusado"  "Restrito ao Master Admin." "$(pg $quem '{"acao":"moderacao_listar"}' | campo erro)"
  check "$quem: decidir é recusado" "Restrito ao Master Admin." "$(pg $quem '{"acao":"moderacao_decidir","id":1,"decisao":"manter","motivo":"teste"}' | campo erro)"
done
check "nada mudou depois das tentativas" "6" "$(sql "SELECT COUNT(*) FROM denuncias WHERE status='pendente'")"

echo ""
echo "--- a fila"
L="$(pg TOKEN_MASTER '{"acao":"moderacao_listar"}')"
check "ok, 6 denúncias, 6 pendentes" "true|6|6" "$(echo "$L" | campos ok denuncias pendentes)"
check "mais recente primeiro (a do post sumido)" "id-que-sumiu" "$(echo "$L" | campos denuncias.0.alvo_id)"
post_item() { echo "$L" | php -r '$d=json_decode(stream_get_contents(STDIN),true); foreach ($d["denuncias"] as $x) if ($x["tipo_alvo"]===$argv[1] && (string)$x["alvo_id"]===$argv[2]) { $v=$x; foreach (explode(".",$argv[3]) as $p) $v=$v[$p] ?? null; echo is_bool($v)?($v?"true":"false"):$v; exit; }' "$1" "$2" "$3"; }
check "post: texto denunciado aparece"        "Texto ofensivo do post da Ana" "$(post_item publicacao "$P1" alvo.texto)"
check "post: autor"                           "ana" "$(post_item publicacao "$P1" alvo.autor_slug)"
check "post: 2 denúncias sobre o mesmo alvo"  "2" "$(post_item publicacao "$P1" total_no_alvo)"
check "comentário: texto denunciado aparece"  "Comentário ofensivo do Bruno" "$(post_item comentario "$C1" alvo.texto)"
check "mensagem: existe, mas o conteúdo fica oculto" "true|true" "$(post_item mensagem "$M1" alvo.existe)|$(post_item mensagem "$M1" alvo.conteudo_oculto)"
check "mensagem: o texto NUNCA vai na resposta" "0" "$(echo "$L" | grep -c 'SEGREDO-DA-CONVERSA-123')"
check "pessoa: o slug aparece"                "ana" "$(post_item pessoa ana alvo.autor_slug)"
check "post que sumiu: existe=false"          "false" "$(post_item publicacao id-que-sumiu alvo.existe)"
check "traz quem denunciou e o motivo"        "carla|ameaça" "$(post_item mensagem "$M1" denunciante_slug)|$(post_item mensagem "$M1" motivo)"
check "filtro analisadas: vazio"              "0" "$(pg TOKEN_MASTER '{"acao":"moderacao_listar","status":"analisada"}' | campos denuncias)"
check "status inventado vira pendente"        "6" "$(pg TOKEN_MASTER '{"acao":"moderacao_listar","status":"qualquer"}' | campos denuncias)"
check "o limite corta a lista"                "2" "$(pg TOKEN_MASTER '{"acao":"moderacao_listar","limite":2}' | campos denuncias)"

echo ""
echo "--- validações da decisão"
ID_POST="$(sql "SELECT id FROM denuncias WHERE alvo_id='$P1' ORDER BY id LIMIT 1")"
ID_MSG="$(sql "SELECT id FROM denuncias WHERE tipo_alvo='mensagem'")"
ID_PESSOA="$(sql "SELECT id FROM denuncias WHERE tipo_alvo='pessoa'")"
dec() { pg TOKEN_MASTER "{\"acao\":\"moderacao_decidir\",\"id\":$1,\"decisao\":\"$2\",\"motivo\":\"$3\"}"; }
check "sem motivo"             "Diga o motivo da decisão — ele fica no registro." "$(dec "$ID_POST" remover '' | campo erro)"
check "decisão inventada"      "Denúncia ou decisão inválidas." "$(dec "$ID_POST" apagar 'teste' | campo erro)"
check "denúncia inexistente"   "Denúncia não encontrada." "$(dec 999999 manter 'teste' | campo erro)"
check "remover MENSAGEM é recusado" "Por aqui só se remove publicação ou comentário. Para mensagem ou pessoa, marque como analisada." "$(dec "$ID_MSG" remover 'teste' | campo erro)"
check "remover PESSOA é recusado"   "Por aqui só se remove publicação ou comentário. Para mensagem ou pessoa, marque como analisada." "$(dec "$ID_PESSOA" remover 'teste' | campo erro)"
check "a mensagem continua intacta" "1" "$(sql "SELECT COUNT(*) FROM mensagens_privadas WHERE id=$M1 AND apagada=0")"
check "nada foi decidido por engano" "6" "$(sql "SELECT COUNT(*) FROM denuncias WHERE status='pendente'")"

echo ""
echo "--- manter no ar (e marcar mensagem como analisada)"
R="$(dec "$ID_MSG" manter 'conversa entre adultos, sem infração')"
check "mensagem: analisada, 1 encerrada" "true|1" "$(echo "$R" | campos ok encerradas)"
check "e o texto da mensagem continua lá" "1" "$(sql "SELECT COUNT(*) FROM mensagens_privadas WHERE id=$M1 AND texto='SEGREDO-DA-CONVERSA-123'")"
check "decidir de novo é recusado" "Esta denúncia já foi analisada." "$(dec "$ID_MSG" manter 'de novo' | campo erro)"

echo ""
echo "--- remover uma publicação"
check "o post 1 existe e tem 1 curtida" "1|1" "$(sql "SELECT COUNT(*) FROM publicacoes WHERE publicacao_id='$P1'")|$(sql "SELECT COUNT(*) FROM curtidas WHERE publicacao_id='$P1'")"
R="$(dec "$ID_POST" remover 'conteúdo ofensivo confirmado')"
check "removido, 2 denúncias encerradas (as duas sobre o post)" "true|true|2" "$(echo "$R" | campos ok removido encerradas)"
check "o post sumiu de verdade"        "0" "$(sql "SELECT COUNT(*) FROM publicacoes WHERE publicacao_id='$P1'")"
check "e as curtidas junto (cascata)"  "0" "$(sql "SELECT COUNT(*) FROM curtidas WHERE publicacao_id='$P1'")"
check "o outro post da Ana não foi tocado" "1" "$(sql "SELECT COUNT(*) FROM publicacoes WHERE publicacao_id='$P2'")"
check "as duas denúncias do post estão analisadas" "analisada|analisada" "$(sql "SELECT GROUP_CONCAT(status SEPARATOR '|') FROM denuncias WHERE alvo_id='$P1'")"
check "a segunda denúncia do mesmo post também não pode ser decidida de novo" "Esta denúncia já foi analisada." "$(dec "$(sql "SELECT MAX(id) FROM denuncias WHERE alvo_id='$P1'")" remover 'de novo' | campo erro)"

echo ""
echo "--- remover um comentário (o post fica)"
ID_COM="$(sql "SELECT id FROM denuncias WHERE tipo_alvo='comentario'")"
R="$(dec "$ID_COM" remover 'xingamento confirmado')"
check "removido e encerrado" "true|true|1" "$(echo "$R" | campos ok removido encerradas)"
check "o comentário sumiu"   "0" "$(sql "SELECT COUNT(*) FROM comentarios WHERE id=$C1")"
check "o post do comentário continua" "1" "$(sql "SELECT COUNT(*) FROM publicacoes WHERE publicacao_id='$P2'")"

echo ""
echo "--- conteúdo que já tinha sumido"
ID_SUMIU="$(sql "SELECT id FROM denuncias WHERE alvo_id='id-que-sumiu'")"
R="$(dec "$ID_SUMIU" remover 'confirmo')"
check "pede remover o que já não existe: ok, removido=false, encerra" "true|false|1" "$(echo "$R" | campos ok removido encerradas)"
check "pessoa: marcar como analisada funciona" "true|1" "$(dec "$ID_PESSOA" manter 'perfil verificado' | campos ok encerradas)"

echo ""
echo "--- a fila fecha e a auditoria guarda tudo"
check "nenhuma pendente" "0" "$(pg TOKEN_MASTER '{"acao":"moderacao_listar"}' | campos pendentes)"
check "as analisadas aparecem no filtro" "6" "$(pg TOKEN_MASTER '{"acao":"moderacao_listar","status":"analisada"}' | campos denuncias)"
AUD="$(cat "$SEGREDOS/auditoria.json")"
check "5 decisões na auditoria (a 6ª denúncia foi encerrada junto, não decidida)" "5" "$(echo "$AUD" | grep -o 'moderacao_decidir' | wc -l | tr -d ' ')"
check "a remoção do post tem motivo e quem decidiu" "1" "$(echo "$AUD" | grep -c 'REMOVIDO')"
check "o texto da mensagem privada não vai para a auditoria" "0" "$(echo "$AUD" | grep -c 'SEGREDO-DA-CONVERSA-123')"
check "denunciar_conteudo continua funcionando para todos (regressão)" "true" "$(den TOKEN_CARLA publicacao "$P2" "outra denúncia")"

resumo "Moderação da rede social"
