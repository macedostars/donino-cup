#!/usr/bin/env bash
# Feed/Stories, Amigos e Chat privado — a rede social interna.
#
# Pedido do dono, 25/10/2026. Cobre as 8 ações de escrita pedidas
# (post_criar, story_criar, curtida_alternar, comentario_criar,
# amigo_solicitar, amigo_aceitar, amigo_recusar,
# chat_privado_mandar_mensagem) mais as ações de leitura que a tela
# (Opção A: Feed em carrossel, Amigos em abas, Chat em lista) precisa pra
# funcionar de verdade: feed_listar, amigos_listar, amigos_pessoas_disponiveis
# (quem dá pra adicionar), chat_privado_historico e chats_listar (a lista
# de conversas que abre primeiro no Chat).
#
# 26/10/2026, pedido do dono de volta ("Quero a função de cancelar, e
# tem que fazer upload real"): amigo_cancelar (desfaz um pedido que EU
# mandei, antes da resposta) e midia_base64 em post_criar/story_criar
# (upload de verdade — base64 validado contra uma lista branca de
# extensão, salvo em arquivo, devolve URL — não mais um campo de link
# pra colar).
#
# Diferente do resto dos testes, este fala com um MySQL de verdade (as
# tabelas crescem e pedem busca/paginação — não cabem em arquivo JSON).
# Sobe contra um servidor MariaDB DESCARTÁVEL, igual ao app PHP sobe
# contra uma pasta de segredos descartável: nada aqui é simulado, só o
# banco é isolado do de produção.
#
# Variáveis de ambiente (todas têm padrão pra rodar local, igual ao
# resto da bancada):
#   SOCIAL_DB_HOST (padrão 127.0.0.1), SOCIAL_DB_PORT (padrão 3307 —
#   DE PROPÓSITO, não 3306: a suíte do Governed Executor já sobe o
#   PRÓPRIO MariaDB na 3306, pra ela mesma; na mesma porta, as duas
#   colidem quando a suíte inteira roda tudo junto),
#   SOCIAL_DB_NAME (padrão polaris_teste), SOCIAL_DB_USER/SOCIAL_DB_PASS
#   (padrão polaris_teste / senha-de-teste)
#
# Uso: bash tests/rede_social_test.sh

source "$(dirname "${BASH_SOURCE[0]}")/lib.sh"
RAIZ="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
PORTA=8877

DB_HOST="${SOCIAL_DB_HOST:-127.0.0.1}"
DB_PORT="${SOCIAL_DB_PORT:-3307}"
DB_NAME="${SOCIAL_DB_NAME:-polaris_teste}"
DB_USER="${SOCIAL_DB_USER:-polaris_teste}"
DB_PASS="${SOCIAL_DB_PASS:-senha-de-teste}"

mysql_teste() {
  mysql -h "$DB_HOST" -P "$DB_PORT" -u "$DB_USER" -p"$DB_PASS" "$DB_NAME" "$@"
}

if ! mysql_teste -e "SELECT 1;" > /dev/null 2>&1; then
  echo "FALHA: não consegui falar com o MySQL de teste em ${DB_HOST}:${DB_PORT}/${DB_NAME}" >&2
  echo "       suba um MariaDB descartável e aplique schema.sql nele antes de rodar esta suíte." >&2
  exit 1
fi

# Limpa as 5 tabelas da rede social antes de começar — o banco é
# compartilhado entre execuções da suíte, ao contrário da pasta JSON
# que cada rodada ganha nova. 'publicacoes' primeiro: curtidas e
# comentarios têm FK ON DELETE CASCADE nela.
mysql_teste -e "DELETE FROM publicacoes; DELETE FROM amizades; DELETE FROM mensagens_privadas;" 2>&1

porta_ocupada "$PORTA" && exit 1
FIX="$(mktemp -d)"
mkdir -p "$FIX/polaris-secrets" "$FIX/public_html/api"
cp "$RAIZ"/*.php "$FIX/public_html/api/" 2>/dev/null
cat > "$FIX/polaris-secrets/config.php" <<PHPC
<?php
define('ANTHROPIC_API_KEY', 'chave-de-teste-nunca-usada');
define('ALLOWED_ORIGIN', 'http://127.0.0.1');
define('CLAUDE_MODEL_HAIKU', 'claude-haiku-4-5-20251001');
define('CLAUDE_MODEL_SONNET', 'claude-sonnet-5');
define('POLARIS_ENCRYPTION_KEY', '01234567890123456789012345678901');
define('LIMITE_DIARIO_NAO_ADMIN', 1.0);
define('DB_HOST', '${DB_HOST}');
define('DB_PORT', '${DB_PORT}');
define('DB_NAME', '${DB_NAME}');
define('DB_USER', '${DB_USER}');
define('DB_PASS', '${DB_PASS}');
define('POLARIS_USERS', [
    'TOKEN_ANA'       => ['slug' => 'ana',       'nome' => 'Ana',       'admin' => false],
    'TOKEN_BRUNO'     => ['slug' => 'bruno',     'nome' => 'Bruno',     'admin' => false],
    'TOKEN_CARLA'     => ['slug' => 'carla',     'nome' => 'Carla',     'admin' => false],
    'TOKEN_ELIS'      => ['slug' => 'elis',      'nome' => 'Elis',      'admin' => false],
    'TOKEN_JOAOZINHO' => ['slug' => 'joaozinho', 'nome' => 'Joãozinho', 'admin' => false, 'crianca' => true, 'responsavel' => 'ana'],
]);
PHPC
php -S "127.0.0.1:${PORTA}" -t "$FIX/public_html" > "$FIX/servidor.log" 2>&1 &
SERVIDOR_PID=$!
BASE="http://127.0.0.1:${PORTA}"
SEGREDOS="$FIX/polaris-secrets"
for _ in $(seq 1 40); do
  curl -s -o /dev/null --max-time 1 "$BASE/api/polaris.php" 2>/dev/null && break
  sleep 0.25
done
derrubar_fixture() { [ -n "${SERVIDOR_PID:-}" ] && kill "$SERVIDOR_PID" 2>/dev/null; [ -n "${FIX:-}" ] && rm -rf "$FIX"; }
trap derrubar_fixture EXIT

campo_aninhado() {
  # Lê um campo que pode ser aninhado, ex: 'feed.0.texto' ou 'aceitos.0.slug'.
  local caminho="$1"
  php -r '
    $d = json_decode(stream_get_contents(STDIN), true);
    $v = $d;
    foreach (explode(".", $argv[1]) as $parte) {
      if (is_array($v) && array_key_exists($parte, $v)) { $v = $v[$parte]; }
      else { $v = null; break; }
    }
    echo is_bool($v) ? ($v ? "true" : "false") : (is_scalar($v) ? $v : json_encode($v));
  ' "$caminho"
}

echo "=== Conta de criança: nenhuma das 14 ações da rede social funciona ==="
for ACAO in post_criar story_criar curtida_alternar comentario_criar feed_listar \
            amigo_solicitar amigo_aceitar amigo_recusar amigo_cancelar amigos_listar amigos_pessoas_disponiveis \
            chat_privado_mandar_mensagem chat_privado_historico chats_listar; do
  RESP="$(polaris_post TOKEN_JOAOZINHO "{\"acao\":\"${ACAO}\"}")"
  check "criança bloqueada em '${ACAO}'" "Rede social não está disponível nessa conta." "$(echo "$RESP" | campo erro)"
done

echo ""
echo "=== Post e story: Ana publica ==="
RESP_POST="$(polaris_post TOKEN_ANA '{"acao":"post_criar","texto":"Bom dia, Polaris!"}')"
check "post criado" "true" "$(echo "$RESP_POST" | campo ok)"
ID_POST="$(echo "$RESP_POST" | campo publicacao_id)"
[ -n "$ID_POST" ] && [ "$ID_POST" != "null" ]
check "publicacao_id veio preenchido" "1" "$([ -n "$ID_POST" ] && [ "$ID_POST" != "null" ] && echo 1 || echo 0)"

RESP_STORY_VAZIA="$(polaris_post TOKEN_ANA '{"acao":"story_criar"}')"
check "story sem texto nem mídia é recusada" "false" "$(echo "$RESP_STORY_VAZIA" | campo ok)"

RESP_STORY="$(polaris_post TOKEN_ANA '{"acao":"story_criar","texto":"Minha story de hoje"}')"
check "story criada" "true" "$(echo "$RESP_STORY" | campo ok)"
ID_STORY="$(echo "$RESP_STORY" | campo publicacao_id)"

echo ""
echo "=== Visibilidade: só amigos aceitos veem o feed de alguém ==="
RESP_FEED_ANA="$(polaris_post TOKEN_ANA '{"acao":"feed_listar"}')"
check "Ana vê o próprio post no feed"  "Bom dia, Polaris!"    "$(echo "$RESP_FEED_ANA" | campo_aninhado feed.1.texto)"
check "Ana vê a própria story no feed" "Minha story de hoje"  "$(echo "$RESP_FEED_ANA" | campo_aninhado feed.0.texto)"

RESP_FEED_CARLA_ANTES="$(polaris_post TOKEN_CARLA '{"acao":"feed_listar"}')"
check "Carla (não é amiga) não vê nada de Ana" "[]" "$(echo "$RESP_FEED_CARLA_ANTES" | campo feed)"

RESP_FEED_BRUNO_ANTES="$(polaris_post TOKEN_BRUNO '{"acao":"feed_listar"}')"
check "Bruno, antes de ser amigo, não vê o post de Ana" "[]" "$(echo "$RESP_FEED_BRUNO_ANTES" | campo feed)"

echo ""
echo "=== Amizade: pedido com aceite, não é 'seguir' direto ==="
RESP_SOLIC="$(polaris_post TOKEN_BRUNO '{"acao":"amigo_solicitar","destinatario_slug":"ana"}')"
check "Bruno pediu amizade a Ana" "pendente" "$(echo "$RESP_SOLIC" | campo status)"

RESP_SOLIC_DUP="$(polaris_post TOKEN_BRUNO '{"acao":"amigo_solicitar","destinatario_slug":"ana"}')"
check "pedido repetido é recusado" "Pedido já enviado, esperando resposta." "$(echo "$RESP_SOLIC_DUP" | campo erro)"

RESP_LISTAR_ANA_1="$(polaris_post TOKEN_ANA '{"acao":"amigos_listar"}')"
check "Ana vê o pedido pendente do Bruno" "bruno" "$(echo "$RESP_LISTAR_ANA_1" | campo_aninhado pendentes_recebidos.0.slug)"

RESP_ACEITA="$(polaris_post TOKEN_ANA '{"acao":"amigo_aceitar","solicitante_slug":"bruno"}')"
check "Ana aceitou o Bruno" "true" "$(echo "$RESP_ACEITA" | campo ok)"

RESP_LISTAR_ANA_2="$(polaris_post TOKEN_ANA '{"acao":"amigos_listar"}')"
check "Bruno aparece nos amigos aceitos da Ana" "bruno" "$(echo "$RESP_LISTAR_ANA_2" | campo_aninhado aceitos.0.slug)"
RESP_LISTAR_BRUNO="$(polaris_post TOKEN_BRUNO '{"acao":"amigos_listar"}')"
check "Ana aparece nos amigos aceitos do Bruno (os dois sentidos)" "ana" "$(echo "$RESP_LISTAR_BRUNO" | campo_aninhado aceitos.0.slug)"

RESP_SOLIC_DE_NOVO="$(polaris_post TOKEN_BRUNO '{"acao":"amigo_solicitar","destinatario_slug":"ana"}')"
check "pedir amizade a quem já é amigo é recusado" "Vocês já são amigos." "$(echo "$RESP_SOLIC_DE_NOVO" | campo erro)"

echo ""
echo "=== Agora que são amigos, Bruno vê o feed da Ana ==="
RESP_FEED_BRUNO_DEPOIS="$(polaris_post TOKEN_BRUNO '{"acao":"feed_listar"}')"
check "o feed do Bruno agora tem 2 publicações da Ana" "2" "$(echo "$RESP_FEED_BRUNO_DEPOIS" | php -r '$d=json_decode(stream_get_contents(STDIN),true); echo count($d["feed"]??[]);')"

echo ""
echo "=== Pedido mútuo: os dois pedem um pro outro, vira amizade na hora ==="
polaris_post TOKEN_CARLA '{"acao":"amigo_solicitar","destinatario_slug":"elis"}' > /dev/null
RESP_MUTUO="$(polaris_post TOKEN_ELIS '{"acao":"amigo_solicitar","destinatario_slug":"carla"}')"
check "o segundo pedido fecha a amizade direto" "aceita" "$(echo "$RESP_MUTUO" | campo status)"

echo ""
echo "=== Recusar e tentar de novo ==="
polaris_post TOKEN_ELIS '{"acao":"amigo_solicitar","destinatario_slug":"bruno"}' > /dev/null
RESP_RECUSA="$(polaris_post TOKEN_BRUNO '{"acao":"amigo_recusar","solicitante_slug":"elis"}')"
check "Bruno recusou o pedido da Elis" "true" "$(echo "$RESP_RECUSA" | campo ok)"
RESP_LISTAR_ELIS_APOS_RECUSA="$(polaris_post TOKEN_ELIS '{"acao":"amigos_listar"}')"
check "o pedido recusado some dos pendentes enviados da Elis" "[]" "$(echo "$RESP_LISTAR_ELIS_APOS_RECUSA" | campo pendentes_enviados)"
RESP_RETENTA="$(polaris_post TOKEN_ELIS '{"acao":"amigo_solicitar","destinatario_slug":"bruno"}')"
check "a Elis pode pedir de novo depois da recusa" "pendente" "$(echo "$RESP_RETENTA" | campo status)"

echo ""
echo "=== Curtida e comentário: só amigo ou o próprio autor ==="
RESP_CURTE_1="$(polaris_post TOKEN_BRUNO "{\"acao\":\"curtida_alternar\",\"publicacao_id\":\"${ID_POST}\"}")"
check "Bruno curtiu o post da Ana"       "true" "$(echo "$RESP_CURTE_1" | campo curtido)"
check "total de curtidas é 1"            "1"    "$(echo "$RESP_CURTE_1" | campo curtidas_total)"
RESP_CURTE_2="$(polaris_post TOKEN_BRUNO "{\"acao\":\"curtida_alternar\",\"publicacao_id\":\"${ID_POST}\"}")"
check "curtir de novo descurte (alterna)" "false" "$(echo "$RESP_CURTE_2" | campo curtido)"
check "total de curtidas volta a 0"       "0"     "$(echo "$RESP_CURTE_2" | campo curtidas_total)"

RESP_CURTE_ESTRANHA="$(polaris_post TOKEN_CARLA "{\"acao\":\"curtida_alternar\",\"publicacao_id\":\"${ID_POST}\"}")"
check "Carla (não amiga) não pode curtir o post da Ana" "Só amigos podem interagir com essa publicação." "$(echo "$RESP_CURTE_ESTRANHA" | campo erro)"

# Prova direta da regra R10: mesmo mandando um 'autor_slug' estranho no
# corpo, quem fica gravado como autor do comentário é o dono do token.
RESP_COMENTA="$(polaris_post TOKEN_BRUNO "{\"acao\":\"comentario_criar\",\"publicacao_id\":\"${ID_POST}\",\"texto\":\"Bom dia!\",\"autor_slug\":\"ana\"}")"
check "Bruno comentou no post da Ana" "true" "$(echo "$RESP_COMENTA" | campo ok)"
RESP_FEED_COM_COMENTARIO="$(polaris_post TOKEN_ANA '{"acao":"feed_listar"}')"
check "o comentário aparece no feed, com o autor de verdade (o do token)" "bruno" "$(echo "$RESP_FEED_COM_COMENTARIO" | campo_aninhado feed.1.comentarios.0.autor_slug)"

RESP_COMENTA_ESTRANHA="$(polaris_post TOKEN_CARLA "{\"acao\":\"comentario_criar\",\"publicacao_id\":\"${ID_POST}\",\"texto\":\"oi\"}")"
check "Carla (não amiga) não pode comentar no post da Ana" "Só amigos podem interagir com essa publicação." "$(echo "$RESP_COMENTA_ESTRANHA" | campo erro)"

echo ""
echo "=== Story expirada some do feed ==="
mysql_teste -e "UPDATE publicacoes SET expira_em = DATE_SUB(NOW(), INTERVAL 1 HOUR) WHERE publicacao_id = '${ID_STORY}';" 2>&1
RESP_FEED_SEM_STORY="$(polaris_post TOKEN_ANA '{"acao":"feed_listar"}')"
check "a story vencida não aparece mais" "0" "$(echo "$RESP_FEED_SEM_STORY" | php -r '$d=json_decode(stream_get_contents(STDIN),true); foreach($d["feed"]??[] as $p){ if(($p["publicacao_id"]??"")===$argv[1]){echo 1; exit;}} echo 0;' "$ID_STORY")"
check "o post normal continua no feed"   "1" "$(echo "$RESP_FEED_SEM_STORY" | php -r '$d=json_decode(stream_get_contents(STDIN),true); foreach($d["feed"]??[] as $p){ if(($p["publicacao_id"]??"")===$argv[1]){echo 1; exit;}} echo 0;' "$ID_POST")"

echo ""
echo "=== Chat privado: só entre amigos, um fio só pros dois ==="
RESP_CHAT_ESTRANHO="$(polaris_post TOKEN_CARLA '{"acao":"chat_privado_mandar_mensagem","destinatario_slug":"ana","texto":"oi"}')"
check "Carla (não amiga) não manda mensagem pra Ana" "O chat privado é só entre amigos." "$(echo "$RESP_CHAT_ESTRANHO" | campo erro)"

RESP_MSG_1="$(polaris_post TOKEN_ANA '{"acao":"chat_privado_mandar_mensagem","destinatario_slug":"bruno","texto":"Oi Bruno!"}')"
check "Ana mandou mensagem pro Bruno" "true" "$(echo "$RESP_MSG_1" | campo ok)"
CHAT_ID="$(echo "$RESP_MSG_1" | campo chat_id)"

RESP_MSG_2="$(polaris_post TOKEN_BRUNO '{"acao":"chat_privado_mandar_mensagem","destinatario_slug":"ana","texto":"Oi Ana, tudo bem?"}')"
check "o chat_id é o mesmo nos dois sentidos" "$CHAT_ID" "$(echo "$RESP_MSG_2" | campo chat_id)"

RESP_HIST_BRUNO="$(polaris_post TOKEN_BRUNO '{"acao":"chat_privado_historico","com_slug":"ana"}')"
check "o histórico do Bruno tem as 2 mensagens, na ordem" "Oi Bruno!" "$(echo "$RESP_HIST_BRUNO" | campo_aninhado mensagens.0.texto)"
check "a mensagem da Ana chegou marcada como lida (o Bruno acabou de ler)" "1" "$(echo "$RESP_HIST_BRUNO" | php -r '$d=json_decode(stream_get_contents(STDIN),true); echo !empty($d["mensagens"][0]["lida_em"]) ? 1 : 0;')"

RESP_HIST_ANA="$(polaris_post TOKEN_ANA '{"acao":"chat_privado_historico","com_slug":"bruno"}')"
check "o histórico da Ana é o mesmo fio, com a resposta do Bruno" "Oi Ana, tudo bem?" "$(echo "$RESP_HIST_ANA" | campo_aninhado mensagens.1.texto)"

echo ""
echo "=== Lista de conversas: só quem já tem histórico aparece ==="
RESP_CHATS_ANA="$(polaris_post TOKEN_ANA '{"acao":"chats_listar"}')"
check "a Ana tem 1 conversa (com o Bruno)" "1" "$(echo "$RESP_CHATS_ANA" | php -r '$d=json_decode(stream_get_contents(STDIN),true); echo count($d["chats"]??[]);')"
check "a última mensagem é a resposta do Bruno"    "Oi Ana, tudo bem?" "$(echo "$RESP_CHATS_ANA" | campo_aninhado chats.0.ultima_mensagem)"
check "não foi a Ana quem mandou por último"       "false"             "$(echo "$RESP_CHATS_ANA" | campo_aninhado chats.0.ultima_de_mim)"
check "a Ana já leu, 0 não lidas"                  "0"                 "$(echo "$RESP_CHATS_ANA" | campo_aninhado chats.0.nao_lidas)"

RESP_CHATS_CARLA_ANTES="$(polaris_post TOKEN_CARLA '{"acao":"chats_listar"}')"
check "Carla é amiga da Elis mas não tem conversa ainda — lista vazia" "[]" "$(echo "$RESP_CHATS_CARLA_ANTES" | campo chats)"

polaris_post TOKEN_CARLA '{"acao":"chat_privado_mandar_mensagem","destinatario_slug":"elis","texto":"Valeu pela dica!"}' > /dev/null
RESP_CHATS_ELIS="$(polaris_post TOKEN_ELIS '{"acao":"chats_listar"}')"
check "a Elis agora vê a conversa com a Carla"     "carla" "$(echo "$RESP_CHATS_ELIS" | campo_aninhado chats.0.slug)"
check "1 mensagem não lida (a Elis ainda não abriu)" "1"   "$(echo "$RESP_CHATS_ELIS" | campo_aninhado chats.0.nao_lidas)"

RESP_CHATS_CARLA_DEPOIS="$(polaris_post TOKEN_CARLA '{"acao":"chats_listar"}')"
check "pro remetente (Carla), a própria mensagem não conta como não lida" "0" "$(echo "$RESP_CHATS_CARLA_DEPOIS" | campo_aninhado chats.0.nao_lidas)"

echo ""
echo "=== Quem dá pra adicionar: todo mundo, com a relação certa, sem criança ==="
RESP_DISPONIVEIS_ANA="$(polaris_post TOKEN_ANA '{"acao":"amigos_pessoas_disponiveis"}')"
check "a relação com o Bruno aparece como amigo" "amigo" "$(echo "$RESP_DISPONIVEIS_ANA" | php -r '$d=json_decode(stream_get_contents(STDIN),true); foreach($d["pessoas"]??[] as $p){ if($p["slug"]==="bruno"){echo $p["relacao"]; exit;}} echo "faltou";')"
check "a relação com a Carla aparece como nenhuma" "nenhuma" "$(echo "$RESP_DISPONIVEIS_ANA" | php -r '$d=json_decode(stream_get_contents(STDIN),true); foreach($d["pessoas"]??[] as $p){ if($p["slug"]==="carla"){echo $p["relacao"]; exit;}} echo "faltou";')"
check "a Ana mesma não aparece na própria lista" "0" "$(echo "$RESP_DISPONIVEIS_ANA" | php -r '$d=json_decode(stream_get_contents(STDIN),true); foreach($d["pessoas"]??[] as $p){ if($p["slug"]==="ana"){echo 1; exit;}} echo 0;')"
check "o Joãozinho (conta de criança) não aparece pra ninguém adicionar" "0" "$(echo "$RESP_DISPONIVEIS_ANA" | php -r '$d=json_decode(stream_get_contents(STDIN),true); foreach($d["pessoas"]??[] as $p){ if($p["slug"]==="joaozinho"){echo 1; exit;}} echo 0;')"

RESP_DISPONIVEIS_BRUNO="$(polaris_post TOKEN_BRUNO '{"acao":"amigos_pessoas_disponiveis"}')"
check "pro Bruno, a relação com a Elis aparece como pedido recebido (ela pediu, ele não respondeu)" "pendente_recebido" "$(echo "$RESP_DISPONIVEIS_BRUNO" | php -r '$d=json_decode(stream_get_contents(STDIN),true); foreach($d["pessoas"]??[] as $p){ if($p["slug"]==="elis"){echo $p["relacao"]; exit;}} echo "faltou";')"

echo ""
echo "=== Cancelar pedido enviado, antes da resposta ==="
# Ana <-> Carla estava "nenhuma" até aqui (conferido acima) — usar esse
# par e terminar o bloco com ele cancelado de volta pra "nenhuma" é o
# que deixa o teste anterior (linha acima) continuar válido sem precisar
# reordenar nada.
RESP_PEDE_CARLA="$(polaris_post TOKEN_ANA '{"acao":"amigo_solicitar","destinatario_slug":"carla"}')"
check "Ana pediu amizade a Carla" "pendente" "$(echo "$RESP_PEDE_CARLA" | campo status)"
RESP_CARLA_VE_PEDIDO="$(polaris_post TOKEN_CARLA '{"acao":"amigos_listar"}')"
check "Carla vê o pedido da Ana chegando" "ana" "$(echo "$RESP_CARLA_VE_PEDIDO" | campo_aninhado pendentes_recebidos.0.slug)"

RESP_CANCELA="$(polaris_post TOKEN_ANA '{"acao":"amigo_cancelar","destinatario_slug":"carla"}')"
check "Ana cancelou o próprio pedido" "true" "$(echo "$RESP_CANCELA" | campo ok)"
RESP_CARLA_DEPOIS_CANCELA="$(polaris_post TOKEN_CARLA '{"acao":"amigos_listar"}')"
check "o pedido cancelado some da lista da Carla" "[]" "$(echo "$RESP_CARLA_DEPOIS_CANCELA" | campo pendentes_recebidos)"

RESP_CANCELA_DE_NOVO="$(polaris_post TOKEN_ANA '{"acao":"amigo_cancelar","destinatario_slug":"carla"}')"
check "cancelar de novo (já não há nada pra cancelar) é recusado" "Não há pedido seu esperando essa pessoa responder." "$(echo "$RESP_CANCELA_DE_NOVO" | campo erro)"

RESP_CANCELA_ERRADO="$(polaris_post TOKEN_BRUNO '{"acao":"amigo_cancelar","destinatario_slug":"elis"}')"
check "cancelar um pedido que não é seu (é a Elis quem pediu pro Bruno, não o contrário) é recusado" "Não há pedido seu esperando essa pessoa responder." "$(echo "$RESP_CANCELA_ERRADO" | campo erro)"

echo ""
echo "=== Upload real de mídia no post/story (base64, não link colado) ==="
# Usa a Elis pro bloco inteiro, não a Ana: o limitador de taxa é 20
# requisições/60s POR PESSOA (polaris_checar_rate_limit), e a Ana já
# soma quase 20 só no resto desta suíte — rodar mais 6 chamadas nela
# aqui furava o teto e virava 429 ("Muitas requisições"), não o que
# este bloco quer medir. A Elis mal foi usada até aqui.
#
# PNG 1x1 transparente, de domínio público — só precisa decodificar como
# bytes válidos, a mesma régua de rigor do avatar (salvar_meu_perfil):
# ninguém abre o arquivo pra confirmar que É mesmo uma foto.
PNG_1X1="iVBORw0KGgoAAAANSUhEUgAAAAEAAAABAQAAAAA3bvkPAAAACklEQVR4AWMAAQAABQABDQottAAAAABJRU5ErkJggg=="
RESP_UPLOAD_OK="$(polaris_post TOKEN_ELIS "{\"acao\":\"post_criar\",\"texto\":\"Com foto de verdade\",\"midia_base64\":\"data:image/png;base64,${PNG_1X1}\"}")"
check "post com upload real foi criado" "true" "$(echo "$RESP_UPLOAD_OK" | campo ok)"
RESP_FEED_UPLOAD="$(polaris_post TOKEN_ELIS '{"acao":"feed_listar"}')"
MIDIA_SALVA="$(echo "$RESP_FEED_UPLOAD" | campo_aninhado feed.0.midia_url)"
check "a mídia virou arquivo de verdade em /midias-sociais/, não o link colado" "1" "$(echo "$MIDIA_SALVA" | grep -cE '^https://[^ ]+/midias-sociais/midia-elis-.+\.png$')"

RESP_UPLOAD_VAZIO="$(polaris_post TOKEN_ELIS '{"acao":"post_criar","midia_base64":"não é um data URI"}')"
check "lixo no lugar do data URI é recusado" "Arquivo inválido ou maior que 10MB — use foto ou vídeo." "$(echo "$RESP_UPLOAD_VAZIO" | campo erro)"

# A tentativa de injeção: o cabeçalho "data:TIPO/EXTENSÃO;base64," é
# texto que o CLIENTE escreve. Sem lista branca, "data:image/php;..."
# passaria o regex de "é image/algo" e viraria um .php dentro de uma
# pasta pública — a ação está bloqueada bem antes disso, na extensão.
FALSO_PHP="$(printf '<?php echo "pwned"; ?>' | base64 -w0)"
RESP_UPLOAD_PHP="$(polaris_post TOKEN_ELIS "{\"acao\":\"post_criar\",\"midia_base64\":\"data:image/php;base64,${FALSO_PHP}\"}")"
check "extensão fora da lista branca (image/php) é recusada, não salva um .php" "Arquivo inválido ou maior que 10MB — use foto ou vídeo." "$(echo "$RESP_UPLOAD_PHP" | campo erro)"

# Maior que o teto (10MB) — mas ainda abaixo do limite de corpo da
# requisição inteira (15MB, ver POLARIS_MAX_REQUEST_BYTES), senão o que
# essa checagem mediria era o OUTRO limite, não o da mídia.
ARQUIVO_GRANDE_B64="$(head -c $((10 * 1024 * 1024 + 1024)) /dev/zero | base64 -w0)"
printf '{"acao":"post_criar","midia_base64":"data:image/png;base64,%s"}' "$ARQUIVO_GRANDE_B64" > "$FIX/corpo-midia-grande.json"
RESP_UPLOAD_GRANDE="$(curl -s -X POST "$BASE/api/polaris.php" -H 'X-Forwarded-Proto: https' -H 'X-Polaris-Token: TOKEN_ELIS' -H 'Content-Type: application/json' --data "@$FIX/corpo-midia-grande.json")"
check "arquivo maior que 10MB é recusado" "Arquivo inválido ou maior que 10MB — use foto ou vídeo." "$(echo "$RESP_UPLOAD_GRANDE" | campo erro)"
rm -f "$FIX/corpo-midia-grande.json"

RESP_UPLOAD_STORY="$(polaris_post TOKEN_ELIS "{\"acao\":\"story_criar\",\"midia_base64\":\"data:image/png;base64,${PNG_1X1}\"}")"
check "story_criar também aceita upload real (mesma função compartilhada)" "true" "$(echo "$RESP_UPLOAD_STORY" | campo ok)"

resumo "Rede social: Feed/Stories, Amigos e Chat privado"
