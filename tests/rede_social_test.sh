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
# 26/10/2026, mesmo dia, pedido maior aprovado pelo dono (via rotina
# agendada, confirmado por ele direto): bloquear, denunciar, apagar
# conteúdo próprio, desfazer amizade. Ações novas: usuario_bloquear/
# usuario_desbloquear/usuario_bloqueados_listar, denunciar_conteudo,
# post_apagar/comentario_apagar/mensagem_apagar, amigo_desfazer.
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

# Limpa as tabelas da rede social antes de começar — o banco é
# compartilhado entre execuções da suíte, ao contrário da pasta JSON
# que cada rodada ganha nova. 'publicacoes' primeiro: curtidas e
# comentarios têm FK ON DELETE CASCADE nela.
#
# notificacoes_sociais/bloqueios/denuncias entraram aqui em 26/10/2026:
# sem isso, "não lidas" de uma rodada soma com o lixo de notificação
# de rodadas anteriores (bug real, pego pelo teste de contagem de não
# lidas voltando 9 em vez de 1).
mysql_teste -e "DELETE FROM publicacoes; DELETE FROM amizades; DELETE FROM mensagens_privadas; DELETE FROM notificacoes_sociais; DELETE FROM bloqueios; DELETE FROM denuncias;" 2>&1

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
    // Dois a mais, só pra 26/10 (bloquear/apagar/desfazer): Ana e Bruno
    // já chegam perto do teto de 20 req/60s (polaris_checar_rate_limit)
    // com o resto da suíte sozinho — ver o comentário em
    // mono_disciplina_test.sh sobre o mesmo tipo de achado. Gustavo e
    // Helena entram frescos, sem carga nenhuma do resto do arquivo.
    'TOKEN_GUSTAVO'   => ['slug' => 'gustavo',   'nome' => 'Gustavo',   'admin' => false],
    'TOKEN_HELENA'    => ['slug' => 'helena',    'nome' => 'Helena',    'admin' => false],
    'TOKEN_ISABEL'    => ['slug' => 'isabel',    'nome' => 'Isabel',    'admin' => false],
    // Segunda conta de criança só pra dividir o loop de "22 ações
    // bloqueadas" abaixo em dois — 22 chamadas seguidas no MESMO token
    // bate no mesmo teto de 20/60s, e o Joãozinho sozinho não cabe mais
    // nisso desde que a lista cresceu de 14 pra 22.
    'TOKEN_MARIAZINHA'=> ['slug' => 'mariazinha', 'nome' => 'Mariazinha', 'admin' => false, 'crianca' => true, 'responsavel' => 'ana'],
    // Mais dois frescos, 26/10/2026, pra mídia+visualização única no
    // chat e notificações: Gustavo e Helena já estão perto do teto só
    // com o bloco anterior (bloquear/apagar/desfazer).
    'TOKEN_LEONARDO'  => ['slug' => 'leonardo',  'nome' => 'Leonardo',  'admin' => false],
    'TOKEN_MARINA'    => ['slug' => 'marina',    'nome' => 'Marina',    'admin' => false],
    // Mais frescos, 26/10/2026, pra paginação/rate-limit: ninguém do
    // bloco anterior tem fôlego pra mais chamadas sem bater no teto
    // global de 20/60s.
    'TOKEN_PEDRO'     => ['slug' => 'pedro',     'nome' => 'Pedro',     'admin' => false],
    'TOKEN_QUELE'     => ['slug' => 'quele',     'nome' => 'Quele',     'admin' => false],
    'TOKEN_RUI'       => ['slug' => 'rui',       'nome' => 'Rui',       'admin' => false],
    'TOKEN_SONIA'     => ['slug' => 'sonia',     'nome' => 'Sônia',     'admin' => false],
    'TOKEN_TIAGO'     => ['slug' => 'tiago',     'nome' => 'Tiago',     'admin' => false],
    // Master Admin só pra exercitar master_excluir_conta — 'vitima-lgpd'
    // (a conta apagada no teste) é um pré-cadastro, não um POLARIS_USERS:
    // a Trava 3 de master_excluir_conta recusa de propósito qualquer
    // slug vindo deste array fixo ("vive no config.php, fora da pasta
    // pública"), então a conta de teste tem que nascer por outro
    // caminho pra ser excluível de verdade.
    'TOKEN_MASTER_LGPD' => ['slug' => 'master-lgpd', 'nome' => 'Master LGPD', 'admin' => true, 'master_admin' => true],
]);
PHPC
cat > "$FIX/polaris-secrets/pre-cadastros.json" <<'JSON'
[{"nome":"Vitima LGPD","email":"vitima-lgpd@exemplo.com","slug":"vitima-lgpd","token":"TOKEN_VITIMA_LGPD",
  "status":"aprovado","plano":"free","ts":1750000000}]
JSON
# -d opcache.enable=0: a suíte de rate-limit/compressão mais abaixo
# muda polaris.php EM TEMPO DE EXECUÇÃO (mutação pra provar que o
# teste tem dente) e checa o efeito na requisição SEGUINTE, as duas
# dentro do mesmo segundo. php -S roda como SAPI "cli-server" (não
# "cli"), então é opcache.enable — não opcache.enable_cli — que manda
# aqui, e estava OLIGADO (herdado do php.ini do ambiente). O
# revalidate_freq padrão (2s) deixa passar bytecode velho numa janela
# mais rápida que isso — achado de verdade (26/10/2026): a mutação do
# limite de taxa falhava silenciosamente ~1 vez em 1, sem nenhuma
# mudança no código, só por rodar rápido demais pro opcache notar.
php -S "127.0.0.1:${PORTA}" -d opcache.enable=0 -t "$FIX/public_html" > "$FIX/servidor.log" 2>&1 &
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

lista_tem_slug() {
  # Confere se um slug aparece em algum item {slug:...} de um array no
  # JSON, ex: lista_tem_slug aceitos carla — usado pra "sumiu da lista"
  # depois de bloquear ou desfazer amizade.
  local campo="$1" slug="$2"
  php -r '
    $d = json_decode(stream_get_contents(STDIN), true);
    $lista = $d[$argv[1]] ?? [];
    foreach ($lista as $item) { if (($item["slug"] ?? null) === $argv[2]) { echo "1"; exit; } }
    echo "0";
  ' "$campo" "$slug"
}

campo_mensagem() {
  # Lê um campo de UMA mensagem específica dentro de {"mensagens":[...]},
  # achada pelo id — diferente de campo_aninhado (que é por posição), as
  # mensagens de visualização única mudam de posição conforme o teste
  # manda mais mensagens, e o que importa aqui é SE a chave existe, não
  # só o valor: "AUSENTE" é a prova de que o campo foi omitido de
  # propósito (midia_url escondida do remetente, ou já consumida).
  local id="$1" campo="$2"
  php -r '
    $d = json_decode(stream_get_contents(STDIN), true);
    foreach ($d["mensagens"] ?? [] as $m) {
      if ((int) ($m["id"] ?? 0) === (int) $argv[1]) {
        if (!array_key_exists($argv[2], $m)) { echo "AUSENTE"; exit; }
        $v = $m[$argv[2]];
        echo is_bool($v) ? ($v ? "true" : "false") : (is_scalar($v) ? $v : json_encode($v));
        exit;
      }
    }
    echo "MENSAGEM_NAO_ACHADA";
  ' "$id" "$campo"
}

campo_notificacao() {
  # Confere se existe uma notificação com {tipo, ator_slug} dados dentro
  # de {"notificacoes":[...]} — devolve "1"/"0". alvo_id é opcional
  # (string vazia = não confere).
  local tipo="$1" ator="$2" alvo="${3:-}"
  php -r '
    $d = json_decode(stream_get_contents(STDIN), true);
    foreach ($d["notificacoes"] ?? [] as $n) {
      if (($n["tipo"] ?? null) === $argv[1] && ($n["ator_slug"] ?? null) === $argv[2]
          && ($argv[3] === "" || (string) ($n["alvo_id"] ?? "") === $argv[3])) { echo "1"; exit; }
    }
    echo "0";
  ' "$tipo" "$ator" "$alvo"
}

echo "=== Conta de criança: nenhuma das 24 ações da rede social funciona ==="
# Duas contas de criança, não uma: 24 chamadas seguidas no MESMO token
# bate no teto de 20/60s (polaris_checar_rate_limit) — a Mariazinha
# pega a segunda metade da lista, sem dividir nada na metade de uma
# chamada só.
for ACAO in post_criar story_criar curtida_alternar comentario_criar feed_listar \
            amigo_solicitar amigo_aceitar amigo_recusar amigo_cancelar amigo_desfazer amigos_listar; do
  RESP="$(polaris_post TOKEN_JOAOZINHO "{\"acao\":\"${ACAO}\"}")"
  check "criança bloqueada em '${ACAO}'" "Rede social não está disponível nessa conta." "$(echo "$RESP" | campo erro)"
done
for ACAO in amigos_pessoas_disponiveis chat_privado_mandar_mensagem chat_privado_historico chats_listar \
            usuario_bloquear usuario_desbloquear usuario_bloqueados_listar denunciar_conteudo \
            post_apagar comentario_apagar mensagem_apagar \
            notificacoes_sociais_listar notificacoes_sociais_marcar_lida; do
  RESP="$(polaris_post TOKEN_MARIAZINHA "{\"acao\":\"${ACAO}\"}")"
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

echo ""
echo "=== Bloquear usuário: impede pedido, curtida e comentário nos dois sentidos ==="
# Carla e Elis já são amigas (seção "Pedido mútuo" lá em cima). A Carla
# publica algo fresco só pra este bloco ter o que curtir/comentar.
RESP_POST_CARLA="$(polaris_post TOKEN_CARLA '{"acao":"post_criar","texto":"Postagem nova da Carla"}')"
ID_POST_CARLA="$(echo "$RESP_POST_CARLA" | campo publicacao_id)"

RESP_BLOQ_1="$(polaris_post TOKEN_CARLA '{"acao":"usuario_bloquear","bloqueado_slug":"elis"}')"
check "Carla bloqueou a Elis" "true" "$(echo "$RESP_BLOQ_1" | campo ok)"

RESP_LISTAR_CARLA_POS_BLOQ="$(polaris_post TOKEN_CARLA '{"acao":"amigos_listar"}')"
check "bloquear desfez a amizade — a Elis some dos aceitos da Carla" "0" "$(echo "$RESP_LISTAR_CARLA_POS_BLOQ" | lista_tem_slug aceitos elis)"
RESP_LISTAR_ELIS_POS_BLOQ="$(polaris_post TOKEN_ELIS '{"acao":"amigos_listar"}')"
check "e a Carla some dos aceitos da Elis (os dois lados)" "0" "$(echo "$RESP_LISTAR_ELIS_POS_BLOQ" | lista_tem_slug aceitos carla)"

RESP_PEDE_BLOQUEADA_1="$(polaris_post TOKEN_ELIS '{"acao":"amigo_solicitar","destinatario_slug":"carla"}')"
check "a Elis não consegue pedir amizade de volta pra Carla" "Não é possível adicionar essa pessoa." "$(echo "$RESP_PEDE_BLOQUEADA_1" | campo erro)"
RESP_PEDE_BLOQUEADA_2="$(polaris_post TOKEN_CARLA '{"acao":"amigo_solicitar","destinatario_slug":"elis"}')"
check "nem a própria Carla consegue pedir de novo" "Não é possível adicionar essa pessoa." "$(echo "$RESP_PEDE_BLOQUEADA_2" | campo erro)"

RESP_CURTE_BLOQUEADA="$(polaris_post TOKEN_ELIS "{\"acao\":\"curtida_alternar\",\"publicacao_id\":\"${ID_POST_CARLA}\"}")"
check "a Elis não consegue curtir o post da Carla depois do bloqueio" "Não é possível interagir com essa pessoa." "$(echo "$RESP_CURTE_BLOQUEADA" | campo erro)"
RESP_COMENTA_BLOQUEADA="$(polaris_post TOKEN_ELIS "{\"acao\":\"comentario_criar\",\"publicacao_id\":\"${ID_POST_CARLA}\",\"texto\":\"oi\"}")"
check "nem comentar" "Não é possível interagir com essa pessoa." "$(echo "$RESP_COMENTA_BLOQUEADA" | campo erro)"

RESP_DISPONIVEIS_CARLA_BLOQ="$(polaris_post TOKEN_CARLA '{"acao":"amigos_pessoas_disponiveis"}')"
check "a Elis some do diretório de 'quem dá pra adicionar' da Carla" "0" "$(echo "$RESP_DISPONIVEIS_CARLA_BLOQ" | php -r '$d=json_decode(stream_get_contents(STDIN),true); foreach($d["pessoas"]??[] as $p){ if($p["slug"]==="elis"){echo 1; exit;}} echo 0;')"
RESP_DISPONIVEIS_ELIS_BLOQ="$(polaris_post TOKEN_ELIS '{"acao":"amigos_pessoas_disponiveis"}')"
check "e a Carla some do diretório da Elis" "0" "$(echo "$RESP_DISPONIVEIS_ELIS_BLOQ" | php -r '$d=json_decode(stream_get_contents(STDIN),true); foreach($d["pessoas"]??[] as $p){ if($p["slug"]==="carla"){echo 1; exit;}} echo 0;')"

RESP_LISTA_BLOQUEADOS="$(polaris_post TOKEN_CARLA '{"acao":"usuario_bloqueados_listar"}')"
check "a Elis aparece na lista de bloqueados da Carla" "1" "$(echo "$RESP_LISTA_BLOQUEADOS" | lista_tem_slug bloqueados elis)"

RESP_BLOQ_DUPLICADO="$(polaris_post TOKEN_CARLA '{"acao":"usuario_bloquear","bloqueado_slug":"elis"}')"
check "bloquear quem já está bloqueado não dá erro (INSERT IGNORE)" "true" "$(echo "$RESP_BLOQ_DUPLICADO" | campo ok)"

RESP_DESBLOQ="$(polaris_post TOKEN_CARLA '{"acao":"usuario_desbloquear","bloqueado_slug":"elis"}')"
check "Carla desbloqueou a Elis" "true" "$(echo "$RESP_DESBLOQ" | campo ok)"
RESP_DESBLOQ_DE_NOVO="$(polaris_post TOKEN_CARLA '{"acao":"usuario_desbloquear","bloqueado_slug":"elis"}')"
check "desbloquear de novo (já não tinha bloqueio) é recusado" "Você não tinha bloqueado essa pessoa." "$(echo "$RESP_DESBLOQ_DE_NOVO" | campo erro)"

RESP_DISPONIVEIS_CARLA_POS_DESBLOQ="$(polaris_post TOKEN_CARLA '{"acao":"amigos_pessoas_disponiveis"}')"
check "desbloquear devolve a Elis ao diretório, mas NÃO devolve a amizade" "nenhuma" "$(echo "$RESP_DISPONIVEIS_CARLA_POS_DESBLOQ" | php -r '$d=json_decode(stream_get_contents(STDIN),true); foreach($d["pessoas"]??[] as $p){ if($p["slug"]==="elis"){echo $p["relacao"]; exit;}} echo "faltou";')"

echo ""
echo "=== Bloquear quem nunca foi amigo ==="
# Gustavo e Isabel, não Bruno/Carla: o resto da suíte já deixa Bruno e
# Carla perto do teto de 20 req/60s por pessoa.
RESP_BLOQ_ESTRANHO="$(polaris_post TOKEN_GUSTAVO '{"acao":"usuario_bloquear","bloqueado_slug":"isabel"}')"
check "Gustavo bloqueou a Isabel, sem nunca terem sido amigos" "true" "$(echo "$RESP_BLOQ_ESTRANHO" | campo ok)"
RESP_PEDE_ESTRANHO_1="$(polaris_post TOKEN_ISABEL '{"acao":"amigo_solicitar","destinatario_slug":"gustavo"}')"
check "a Isabel não consegue pedir amizade ao Gustavo" "Não é possível adicionar essa pessoa." "$(echo "$RESP_PEDE_ESTRANHO_1" | campo erro)"
RESP_PEDE_ESTRANHO_2="$(polaris_post TOKEN_GUSTAVO '{"acao":"amigo_solicitar","destinatario_slug":"isabel"}')"
check "nem o Gustavo pro lado dele" "Não é possível adicionar essa pessoa." "$(echo "$RESP_PEDE_ESTRANHO_2" | campo erro)"
polaris_post TOKEN_GUSTAVO '{"acao":"usuario_desbloquear","bloqueado_slug":"isabel"}' > /dev/null

echo ""
echo "=== Denunciar conteúdo/perfil: guarda a denúncia, sem painel ainda ==="
RESP_DENUNCIA_POST="$(polaris_post TOKEN_ANA "{\"acao\":\"denunciar_conteudo\",\"tipo_alvo\":\"publicacao\",\"alvo_id\":\"${ID_POST_CARLA}\",\"motivo\":\"conteúdo ofensivo\"}")"
check "denúncia de publicação registrada" "true" "$(echo "$RESP_DENUNCIA_POST" | campo ok)"
RESP_DENUNCIA_PESSOA="$(polaris_post TOKEN_BRUNO '{"acao":"denunciar_conteudo","tipo_alvo":"pessoa","alvo_id":"carla","motivo":"perfil suspeito"}')"
check "denúncia de pessoa registrada" "true" "$(echo "$RESP_DENUNCIA_PESSOA" | campo ok)"
RESP_DENUNCIA_TIPO_INVALIDO="$(polaris_post TOKEN_ANA '{"acao":"denunciar_conteudo","tipo_alvo":"empresa","alvo_id":"x","motivo":"x"}')"
check "tipo_alvo fora do enum é recusado" "Informe o tipo, o alvo e o motivo da denúncia." "$(echo "$RESP_DENUNCIA_TIPO_INVALIDO" | campo erro)"
RESP_DENUNCIA_SEM_MOTIVO="$(polaris_post TOKEN_ANA "{\"acao\":\"denunciar_conteudo\",\"tipo_alvo\":\"publicacao\",\"alvo_id\":\"${ID_POST_CARLA}\",\"motivo\":\"\"}")"
check "motivo vazio é recusado" "Informe o tipo, o alvo e o motivo da denúncia." "$(echo "$RESP_DENUNCIA_SEM_MOTIVO" | campo erro)"

echo ""
echo "=== Apagar o próprio post: a checagem de autoria mora dentro do DELETE ==="
# Gustavo e Helena, não Ana/Bruno — igual ao bloco de bloqueio: o resto
# da suíte já deixa Ana e Bruno perto do teto de 20 req/60s, e esta
# seção (mais apagar comentário/mensagem e desfazer amizade abaixo)
# soma quase 30 chamadas por pessoa sozinha.
polaris_post TOKEN_GUSTAVO '{"acao":"amigo_solicitar","destinatario_slug":"helena"}' > /dev/null
polaris_post TOKEN_HELENA '{"acao":"amigo_aceitar","solicitante_slug":"gustavo"}' > /dev/null

RESP_POST_PRA_APAGAR="$(polaris_post TOKEN_GUSTAVO '{"acao":"post_criar","texto":"Post pra apagar"}')"
ID_POST_APAGAR="$(echo "$RESP_POST_PRA_APAGAR" | campo publicacao_id)"

RESP_APAGA_ALHEIO="$(polaris_post TOKEN_HELENA "{\"acao\":\"post_apagar\",\"publicacao_id\":\"${ID_POST_APAGAR}\"}")"
check "a Helena não consegue apagar o post do Gustavo" "Publicação não encontrada, ou não é sua." "$(echo "$RESP_APAGA_ALHEIO" | campo erro)"
RESP_FEED_ANTES_APAGAR="$(polaris_post TOKEN_GUSTAVO '{"acao":"feed_listar"}')"
check "o post ainda existe depois da tentativa alheia" "1" "$(echo "$RESP_FEED_ANTES_APAGAR" | php -r '$d=json_decode(stream_get_contents(STDIN),true); foreach($d["feed"]??[] as $p){ if($p["publicacao_id"]==="'"${ID_POST_APAGAR}"'"){echo 1; exit;}} echo 0;')"

RESP_APAGA_PROPRIO="$(polaris_post TOKEN_GUSTAVO "{\"acao\":\"post_apagar\",\"publicacao_id\":\"${ID_POST_APAGAR}\"}")"
check "o Gustavo apaga o próprio post" "true" "$(echo "$RESP_APAGA_PROPRIO" | campo ok)"
RESP_APAGA_DE_NOVO="$(polaris_post TOKEN_GUSTAVO "{\"acao\":\"post_apagar\",\"publicacao_id\":\"${ID_POST_APAGAR}\"}")"
check "apagar de novo (já não existe) é recusado" "Publicação não encontrada, ou não é sua." "$(echo "$RESP_APAGA_DE_NOVO" | campo erro)"
RESP_FEED_DEPOIS_APAGAR="$(polaris_post TOKEN_GUSTAVO '{"acao":"feed_listar"}')"
check "o post some do feed de verdade" "0" "$(echo "$RESP_FEED_DEPOIS_APAGAR" | php -r '$d=json_decode(stream_get_contents(STDIN),true); foreach($d["feed"]??[] as $p){ if($p["publicacao_id"]==="'"${ID_POST_APAGAR}"'"){echo 1; exit;}} echo 0;')"

echo ""
echo "=== Apagar comentário: só quem ESCREVEU o comentário, nem o autor do post ==="
RESP_POST_COM_COMENTARIO="$(polaris_post TOKEN_GUSTAVO '{"acao":"post_criar","texto":"Post com comentário"}')"
ID_POST_COM_COMENTARIO="$(echo "$RESP_POST_COM_COMENTARIO" | campo publicacao_id)"
RESP_COMENTA_HELENA="$(polaris_post TOKEN_HELENA "{\"acao\":\"comentario_criar\",\"publicacao_id\":\"${ID_POST_COM_COMENTARIO}\",\"texto\":\"Comentário da Helena\"}")"
ID_COMENTARIO_HELENA="$(echo "$RESP_COMENTA_HELENA" | campo comentario_id)"

RESP_APAGA_COMENTARIO_DONO_DO_POST="$(polaris_post TOKEN_GUSTAVO "{\"acao\":\"comentario_apagar\",\"comentario_id\":${ID_COMENTARIO_HELENA}}")"
check "o Gustavo (autor do POST, não do comentário) não consegue apagar o comentário da Helena" "Comentário não encontrado, ou não é seu." "$(echo "$RESP_APAGA_COMENTARIO_DONO_DO_POST" | campo erro)"

RESP_APAGA_COMENTARIO_PROPRIO="$(polaris_post TOKEN_HELENA "{\"acao\":\"comentario_apagar\",\"comentario_id\":${ID_COMENTARIO_HELENA}}")"
check "a Helena apaga o próprio comentário" "true" "$(echo "$RESP_APAGA_COMENTARIO_PROPRIO" | campo ok)"
RESP_FEED_POS_APAGAR_COMENTARIO="$(polaris_post TOKEN_GUSTAVO '{"acao":"feed_listar"}')"
check "o comentário some da publicação" "[]" "$(echo "$RESP_FEED_POS_APAGAR_COMENTARIO" | php -r '$d=json_decode(stream_get_contents(STDIN),true); foreach($d["feed"]??[] as $p){ if($p["publicacao_id"]==="'"${ID_POST_COM_COMENTARIO}"'"){echo json_encode($p["comentarios"]); exit;}} echo "faltou";')"

echo ""
echo "=== Apagar mensagem: soft delete, vira 'Mensagem apagada' pros dois lados ==="
RESP_MSG_PRA_APAGAR="$(polaris_post TOKEN_GUSTAVO '{"acao":"chat_privado_mandar_mensagem","destinatario_slug":"helena","texto":"Mensagem pra apagar"}')"
ID_MSG_APAGAR="$(echo "$RESP_MSG_PRA_APAGAR" | campo mensagem_id)"

RESP_APAGA_MSG_ALHEIA="$(polaris_post TOKEN_HELENA "{\"acao\":\"mensagem_apagar\",\"mensagem_id\":${ID_MSG_APAGAR}}")"
check "a Helena não consegue apagar a mensagem do Gustavo" "Mensagem não encontrada, ou não é sua." "$(echo "$RESP_APAGA_MSG_ALHEIA" | campo erro)"

RESP_APAGA_MSG_PROPRIA="$(polaris_post TOKEN_GUSTAVO "{\"acao\":\"mensagem_apagar\",\"mensagem_id\":${ID_MSG_APAGAR}}")"
check "o Gustavo apaga a própria mensagem" "true" "$(echo "$RESP_APAGA_MSG_PROPRIA" | campo ok)"

RESP_HIST_POS_APAGAR="$(polaris_post TOKEN_HELENA '{"acao":"chat_privado_historico","com_slug":"gustavo"}')"
check "no histórico da Helena, a mensagem apagada vira 'Mensagem apagada'" "1" "$(echo "$RESP_HIST_POS_APAGAR" | php -r '$d=json_decode(stream_get_contents(STDIN),true); foreach($d["mensagens"]??[] as $m){ if($m["id"]=='"${ID_MSG_APAGAR}"' && $m["texto"]==="Mensagem apagada" && $m["apagada"]===true){echo 1; exit;}} echo 0;')"

RESP_CHATS_POS_APAGAR="$(polaris_post TOKEN_HELENA '{"acao":"chats_listar"}')"
check "e a lista de conversas da Helena mostra a última mensagem como apagada" "true" "$(echo "$RESP_CHATS_POS_APAGAR" | campo_aninhado chats.0.ultima_apagada)"

echo ""
echo "=== Desfazer amizade: zero checagem nova em chat/curtida/comentário ==="
RESP_DESFAZ="$(polaris_post TOKEN_GUSTAVO '{"acao":"amigo_desfazer","amigo_slug":"helena"}')"
check "Gustavo desfez a amizade com a Helena" "true" "$(echo "$RESP_DESFAZ" | campo ok)"
RESP_LISTAR_GUSTAVO_POS_DESFAZER="$(polaris_post TOKEN_GUSTAVO '{"acao":"amigos_listar"}')"
check "a Helena some dos aceitos do Gustavo" "0" "$(echo "$RESP_LISTAR_GUSTAVO_POS_DESFAZER" | lista_tem_slug aceitos helena)"

RESP_MSG_POS_DESFAZER="$(polaris_post TOKEN_HELENA '{"acao":"chat_privado_mandar_mensagem","destinatario_slug":"gustavo","texto":"oi de novo"}')"
check "mandar mensagem nova pra quem não é mais amigo é recusado — nenhum código novo, é o check de sao_amigos que já existia" "O chat privado é só entre amigos." "$(echo "$RESP_MSG_POS_DESFAZER" | campo erro)"
RESP_HIST_POS_DESFAZER="$(polaris_post TOKEN_HELENA '{"acao":"chat_privado_historico","com_slug":"gustavo"}')"
check "e reabrir o histórico antigo também — fica inacessível, não perdido" "O chat privado é só entre amigos." "$(echo "$RESP_HIST_POS_DESFAZER" | campo erro)"
RESP_CURTE_POS_DESFAZER="$(polaris_post TOKEN_HELENA "{\"acao\":\"curtida_alternar\",\"publicacao_id\":\"${ID_POST_COM_COMENTARIO}\"}")"
check "e curtir o post antigo do Gustavo também fica recusado" "Só amigos podem interagir com essa publicação." "$(echo "$RESP_CURTE_POS_DESFAZER" | campo erro)"

RESP_DESFAZ_DE_NOVO="$(polaris_post TOKEN_GUSTAVO '{"acao":"amigo_desfazer","amigo_slug":"helena"}')"
check "desfazer de novo (já não eram amigos) é recusado" "Vocês não são amigos." "$(echo "$RESP_DESFAZ_DE_NOVO" | campo erro)"

echo ""
echo "=== E virar amigo de novo destrava tudo — histórico incluído ==="
polaris_post TOKEN_GUSTAVO '{"acao":"amigo_solicitar","destinatario_slug":"helena"}' > /dev/null
RESP_REACEITA="$(polaris_post TOKEN_HELENA '{"acao":"amigo_aceitar","solicitante_slug":"gustavo"}')"
check "Helena aceitou o Gustavo de novo" "true" "$(echo "$RESP_REACEITA" | campo ok)"
RESP_HIST_POS_REAMIZADE="$(polaris_post TOKEN_HELENA '{"acao":"chat_privado_historico","com_slug":"gustavo"}')"
check "o histórico antigo reaparece inteiro — nada foi perdido, só ficou inacessível" "true" "$(echo "$RESP_HIST_POS_REAMIZADE" | campo ok)"
check "e a mensagem de antes do desfazer continua lá" "1" "$(echo "$RESP_HIST_POS_REAMIZADE" | php -r '$d=json_decode(stream_get_contents(STDIN),true); echo count($d["mensagens"]??[]) >= 1 ? 1 : 0;')"

echo ""
echo "=== Notificações de verdade: pedido de amizade e aceite ==="
# Leonardo e Marina, não Gustavo/Helena — o bloco acima já deixou os
# dois perto do teto de 20 req/60s.
RESP_PEDE_LM="$(polaris_post TOKEN_LEONARDO '{"acao":"amigo_solicitar","destinatario_slug":"marina"}')"
check "Leonardo pediu amizade à Marina" "pendente" "$(echo "$RESP_PEDE_LM" | campo status)"
RESP_NOTIF_MARINA_1="$(polaris_post TOKEN_MARINA '{"acao":"notificacoes_sociais_listar"}')"
check "a Marina tem notificação de pedido de amizade" "1" "$(echo "$RESP_NOTIF_MARINA_1" | campo_notificacao pedido_amizade leonardo)"
check "e está contada em não lidas" "1" "$(echo "$RESP_NOTIF_MARINA_1" | campo nao_lidas)"

RESP_ACEITA_LM="$(polaris_post TOKEN_MARINA '{"acao":"amigo_aceitar","solicitante_slug":"leonardo"}')"
check "Marina aceitou" "true" "$(echo "$RESP_ACEITA_LM" | campo ok)"
RESP_NOTIF_LEONARDO_1="$(polaris_post TOKEN_LEONARDO '{"acao":"notificacoes_sociais_listar"}')"
check "o Leonardo é notificado do aceite" "1" "$(echo "$RESP_NOTIF_LEONARDO_1" | campo_notificacao pedido_aceito marina)"

echo ""
echo "=== Marcar como lida: uma por vez, ou todas de uma vez ==="
ID_NOTIF_PEDIDO="$(echo "$RESP_NOTIF_MARINA_1" | php -r '$d=json_decode(stream_get_contents(STDIN),true); foreach($d["notificacoes"]??[] as $n){ if($n["tipo"]==="pedido_amizade"){echo $n["id"]; exit;}} echo 0;')"
polaris_post TOKEN_MARINA "{\"acao\":\"notificacoes_sociais_marcar_lida\",\"notificacao_id\":${ID_NOTIF_PEDIDO}}" > /dev/null
RESP_NOTIF_MARINA_2="$(polaris_post TOKEN_MARINA '{"acao":"notificacoes_sociais_listar"}')"
check "marcar uma específica zera as não lidas (só tinha essa)" "0" "$(echo "$RESP_NOTIF_MARINA_2" | campo nao_lidas)"

echo ""
echo "=== Notificações: curtida (só ao curtir), comentário, e nunca em si mesmo ==="
RESP_POST_LEONARDO="$(polaris_post TOKEN_LEONARDO '{"acao":"post_criar","texto":"Post do Leonardo"}')"
ID_POST_LEONARDO="$(echo "$RESP_POST_LEONARDO" | campo publicacao_id)"

polaris_post TOKEN_MARINA "{\"acao\":\"curtida_alternar\",\"publicacao_id\":\"${ID_POST_LEONARDO}\"}" > /dev/null
RESP_NOTIF_LEONARDO_2="$(polaris_post TOKEN_LEONARDO '{"acao":"notificacoes_sociais_listar"}')"
check "curtir notifica o autor" "1" "$(echo "$RESP_NOTIF_LEONARDO_2" | campo_notificacao curtida marina "$ID_POST_LEONARDO")"

polaris_post TOKEN_MARINA "{\"acao\":\"curtida_alternar\",\"publicacao_id\":\"${ID_POST_LEONARDO}\"}" > /dev/null
RESP_NOTIF_LEONARDO_3="$(polaris_post TOKEN_LEONARDO '{"acao":"notificacoes_sociais_listar"}')"
check "descurtir NÃO soma notificação nova (continua só 1 curtida)" "1" "$(echo "$RESP_NOTIF_LEONARDO_3" | php -r '$d=json_decode(stream_get_contents(STDIN),true); echo count(array_filter($d["notificacoes"]??[], fn($n)=>$n["tipo"]==="curtida"));')"

polaris_post TOKEN_LEONARDO "{\"acao\":\"curtida_alternar\",\"publicacao_id\":\"${ID_POST_LEONARDO}\"}" > /dev/null
RESP_NOTIF_LEONARDO_4="$(polaris_post TOKEN_LEONARDO '{"acao":"notificacoes_sociais_listar"}')"
check "curtir o PRÓPRIO post não notifica ninguém (continua só 1 curtida)" "1" "$(echo "$RESP_NOTIF_LEONARDO_4" | php -r '$d=json_decode(stream_get_contents(STDIN),true); echo count(array_filter($d["notificacoes"]??[], fn($n)=>$n["tipo"]==="curtida"));')"

polaris_post TOKEN_MARINA "{\"acao\":\"comentario_criar\",\"publicacao_id\":\"${ID_POST_LEONARDO}\",\"texto\":\"Legal!\"}" > /dev/null
RESP_NOTIF_LEONARDO_5="$(polaris_post TOKEN_LEONARDO '{"acao":"notificacoes_sociais_listar"}')"
check "comentar notifica o autor" "1" "$(echo "$RESP_NOTIF_LEONARDO_5" | campo_notificacao comentario marina "$ID_POST_LEONARDO")"

echo ""
echo "=== Chat: mídia normal (sempre visível, não consome) ==="
PNG_1X1="iVBORw0KGgoAAAANSUhEUgAAAAEAAAABAQAAAAA3bvkPAAAACklEQVR4AWMAAQAABQABDQottAAAAABJRU5ErkJggg=="
RESP_MSG_FOTO_NORMAL="$(polaris_post TOKEN_LEONARDO "{\"acao\":\"chat_privado_mandar_mensagem\",\"destinatario_slug\":\"marina\",\"midia_base64\":\"data:image/png;base64,${PNG_1X1}\"}")"
check "mensagem só de mídia (sem texto) é aceita" "true" "$(echo "$RESP_MSG_FOTO_NORMAL" | campo ok)"
ID_MSG_FOTO_NORMAL="$(echo "$RESP_MSG_FOTO_NORMAL" | campo mensagem_id)"

RESP_NOTIF_MARINA_3="$(polaris_post TOKEN_MARINA '{"acao":"notificacoes_sociais_listar"}')"
check "mensagem (com mídia) notifica a destinatária" "1" "$(echo "$RESP_NOTIF_MARINA_3" | campo_notificacao mensagem leonardo)"

RESP_HIST_FOTO_1="$(polaris_post TOKEN_MARINA '{"acao":"chat_privado_historico","com_slug":"leonardo"}')"
check "a Marina vê a URL da foto normal" "1" "$(echo "$RESP_HIST_FOTO_1" | php -r '$d=json_decode(stream_get_contents(STDIN),true); foreach($d["mensagens"]??[] as $m){ if($m["id"]=='"${ID_MSG_FOTO_NORMAL}"'){echo !empty($m["midia_url"])?1:0; exit;}} echo 0;')"
RESP_HIST_FOTO_2="$(polaris_post TOKEN_MARINA '{"acao":"chat_privado_historico","com_slug":"leonardo"}')"
check "reabrir de novo — mídia normal NÃO se consome, continua lá" "1" "$(echo "$RESP_HIST_FOTO_2" | php -r '$d=json_decode(stream_get_contents(STDIN),true); foreach($d["mensagens"]??[] as $m){ if($m["id"]=='"${ID_MSG_FOTO_NORMAL}"'){echo !empty($m["midia_url"])?1:0; exit;}} echo 0;')"
RESP_CHATS_MARINA_FOTO="$(polaris_post TOKEN_MARINA '{"acao":"chats_listar"}')"
check "a prévia da lista mostra '📷 Foto'" "📷 Foto" "$(echo "$RESP_CHATS_MARINA_FOTO" | campo_aninhado chats.0.ultima_mensagem)"

echo ""
echo "=== Chat: visualização única — consome na primeira leitura do DESTINATÁRIO ==="
RESP_MSG_UNICA="$(polaris_post TOKEN_LEONARDO "{\"acao\":\"chat_privado_mandar_mensagem\",\"destinatario_slug\":\"marina\",\"midia_base64\":\"data:image/png;base64,${PNG_1X1}\",\"visualizacao_unica\":true}")"
check "mensagem de visualização única é aceita" "true" "$(echo "$RESP_MSG_UNICA" | campo ok)"
ID_MSG_UNICA="$(echo "$RESP_MSG_UNICA" | campo mensagem_id)"

RESP_CHATS_LEONARDO_PREV="$(polaris_post TOKEN_LEONARDO '{"acao":"chats_listar"}')"
check "prévia mostra 'visualização única' pros dois lados, antes de abrir" "📷 Foto · visualização única" "$(echo "$RESP_CHATS_LEONARDO_PREV" | campo_aninhado chats.0.ultima_mensagem)"

RESP_HIST_LEONARDO_ANTES="$(polaris_post TOKEN_LEONARDO '{"acao":"chat_privado_historico","com_slug":"marina"}')"
check "o REMETENTE nunca vê a própria mídia de visualização única, nem antes da Marina abrir" "AUSENTE" "$(echo "$RESP_HIST_LEONARDO_ANTES" | campo_mensagem "$ID_MSG_UNICA" midia_url)"
check "mas sabe que é de visualização única" "true" "$(echo "$RESP_HIST_LEONARDO_ANTES" | campo_mensagem "$ID_MSG_UNICA" midia_visualizacao_unica)"
check "e que ainda não foi vista" "false" "$(echo "$RESP_HIST_LEONARDO_ANTES" | campo_mensagem "$ID_MSG_UNICA" midia_visualizada)"

# O peek direto no banco tem que vir ANTES da primeira leitura da Marina:
# ler o histórico É o que consome (apaga o arquivo) — pegar a URL da
# PRÓPRIA resposta que consumiu e só então checar o disco sempre dá 404,
# porque o apagamento já aconteceu dentro dessa mesma chamada. Mesmo
# truque de CAMINHO_ARQUIVO_2 mais abaixo: espiar a coluna antes de
# disparar a ação que a esvazia.
CAMINHO_ARQUIVO_UNICO="$(mysql_teste -N -e "SELECT midia_url FROM mensagens_privadas WHERE id = ${ID_MSG_UNICA};" | sed -E 's#https?://[^/]+/##')"
STATUS_ANTES_CONSUMO="$(curl -s -o /dev/null -w '%{http_code}' "$BASE/${CAMINHO_ARQUIVO_UNICO}")"
check "o arquivo existe de verdade no disco antes de ser consumido" "200" "$STATUS_ANTES_CONSUMO"

RESP_HIST_MARINA_PRIMEIRA="$(polaris_post TOKEN_MARINA '{"acao":"chat_privado_historico","com_slug":"leonardo"}')"
URL_MIDIA_UNICA="$(echo "$RESP_HIST_MARINA_PRIMEIRA" | campo_mensagem "$ID_MSG_UNICA" midia_url)"
check "a Marina vê a mídia na PRIMEIRA leitura (é a vez dela)" "1" "$([ -n "$URL_MIDIA_UNICA" ] && [ "$URL_MIDIA_UNICA" != "AUSENTE" ] && echo 1 || echo 0)"
STATUS_DURANTE_DOWNLOAD="$(curl -s -o /dev/null -w '%{http_code}' "$BASE/${CAMINHO_ARQUIVO_UNICO}")"
check "o arquivo segue acessível para download antes da confirmação pós-download" "200" "$STATUS_DURANTE_DOWNLOAD"
RESP_CONSUMO_MARINA="$(polaris_post TOKEN_MARINA "{\"acao\":\"chat_privado_consumir_midia\",\"mensagem_id\":${ID_MSG_UNICA}}")"
check "confirmação pós-download apaga a mídia" "true" "$(echo "$RESP_CONSUMO_MARINA" | campo ok)"

RESP_HIST_MARINA_SEGUNDA="$(polaris_post TOKEN_MARINA '{"acao":"chat_privado_historico","com_slug":"leonardo"}')"
check "reabrir de novo — a mídia já não está mais lá (consumida na primeira vez)" "AUSENTE" "$(echo "$RESP_HIST_MARINA_SEGUNDA" | campo_mensagem "$ID_MSG_UNICA" midia_url)"
check "e o status agora é 'visualizada: true'" "true" "$(echo "$RESP_HIST_MARINA_SEGUNDA" | campo_mensagem "$ID_MSG_UNICA" midia_visualizada)"
STATUS_DEPOIS_CONSUMO="$(curl -s -o /dev/null -w '%{http_code}' "$BASE/${CAMINHO_ARQUIVO_UNICO}")"
check "o arquivo físico realmente sumiu do disco (404), não só o campo no banco" "404" "$STATUS_DEPOIS_CONSUMO"

RESP_HIST_LEONARDO_DEPOIS="$(polaris_post TOKEN_LEONARDO '{"acao":"chat_privado_historico","com_slug":"marina"}')"
check "o remetente, depois de consumida, só sabe que FOI vista — nunca reabre o conteúdo" "true" "$(echo "$RESP_HIST_LEONARDO_DEPOIS" | campo_mensagem "$ID_MSG_UNICA" midia_visualizada)"
check "e continua sem a URL" "AUSENTE" "$(echo "$RESP_HIST_LEONARDO_DEPOIS" | campo_mensagem "$ID_MSG_UNICA" midia_url)"

RESP_CHATS_MARINA_DEPOIS="$(polaris_post TOKEN_MARINA '{"acao":"chats_listar"}')"
check "a prévia da lista agora diz 'Foto visualizada'" "📷 Foto visualizada" "$(echo "$RESP_CHATS_MARINA_DEPOIS" | campo_aninhado chats.0.ultima_mensagem)"

echo ""
echo "=== Chat: apagar mensagem com mídia única ainda não vista também apaga o arquivo ==="
RESP_MSG_UNICA_2="$(polaris_post TOKEN_LEONARDO "{\"acao\":\"chat_privado_mandar_mensagem\",\"destinatario_slug\":\"marina\",\"midia_base64\":\"data:image/png;base64,${PNG_1X1}\",\"visualizacao_unica\":true}")"
ID_MSG_UNICA_2="$(echo "$RESP_MSG_UNICA_2" | campo mensagem_id)"
RESP_HIST_PRA_PEGAR_URL="$(polaris_post TOKEN_LEONARDO '{"acao":"chat_privado_historico","com_slug":"marina"}')"
# O remetente não vê a URL (correto) — pega ela direto do banco de teste, só pra montar o caminho do arquivo nesta checagem.
CAMINHO_ARQUIVO_2="$(mysql_teste -N -e "SELECT midia_url FROM mensagens_privadas WHERE id = ${ID_MSG_UNICA_2};" | sed -E 's#https?://[^/]+/##')"
polaris_post TOKEN_LEONARDO "{\"acao\":\"mensagem_apagar\",\"mensagem_id\":${ID_MSG_UNICA_2}}" > /dev/null
STATUS_APOS_APAGAR="$(curl -s -o /dev/null -w '%{http_code}' "$BASE/${CAMINHO_ARQUIVO_2}")"
check "apagar a mensagem apaga o arquivo da mídia única que ninguém tinha visto ainda" "404" "$STATUS_APOS_APAGAR"
RESP_HIST_APOS_APAGAR="$(polaris_post TOKEN_MARINA '{"acao":"chat_privado_historico","com_slug":"leonardo"}')"
check "pra Marina, a mensagem apagada vira 'Mensagem apagada', nunca mostrou a mídia" "Mensagem apagada" "$(echo "$RESP_HIST_APOS_APAGAR" | campo_mensagem "$ID_MSG_UNICA_2" texto)"

echo ""
echo "=== Chat: vídeo também funciona, não só foto ==="
VIDEO_FAKE="$(printf '\x00\x00\x00\x18ftypmp42\x00\x00\x00\x00mp42isom' | base64 -w0)"
RESP_MSG_VIDEO="$(polaris_post TOKEN_LEONARDO "{\"acao\":\"chat_privado_mandar_mensagem\",\"destinatario_slug\":\"marina\",\"midia_base64\":\"data:video/mp4;base64,${VIDEO_FAKE}\"}")"
ID_MSG_VIDEO="$(echo "$RESP_MSG_VIDEO" | campo mensagem_id)"
RESP_HIST_VIDEO="$(polaris_post TOKEN_MARINA '{"acao":"chat_privado_historico","com_slug":"leonardo"}')"
check "o tipo da mídia é 'video', não 'foto'" "video" "$(echo "$RESP_HIST_VIDEO" | campo_mensagem "$ID_MSG_VIDEO" midia_tipo)"
RESP_CHATS_MARINA_VIDEO="$(polaris_post TOKEN_MARINA '{"acao":"chats_listar"}')"
check "a prévia da lista mostra '🎥 Vídeo'" "🎥 Vídeo" "$(echo "$RESP_CHATS_MARINA_VIDEO" | campo_aninhado chats.0.ultima_mensagem)"

echo ""
echo "=== Paginação por cursor: feed_listar ==="
# Semeado direto no banco, não via post_criar: o novo limite de taxa
# (5 posts/60s, ver seção de rate limit mais abaixo) tornaria 25
# chamadas reais impossíveis na mesma janela. A paginação em si é
# lógica de LEITURA — testar com linhas semeadas é fiel ao que o
# código de feed_listar realmente faz (SELECT ... WHERE id < cursor).
for i in $(seq 1 25); do
  mysql_teste -e "INSERT INTO publicacoes (publicacao_id, autor_slug, tipo, texto, criado_em) VALUES ('pag-feed-$i', 'pedro', 'post', 'Post $i', DATE_ADD('2026-01-01 00:00:00', INTERVAL $i SECOND));" 2>&1 >/dev/null
done
RESP_PAGINA_1="$(polaris_post TOKEN_PEDRO '{"acao":"feed_listar"}')"
check "primeira página tem exatamente 20 itens" "20" "$(echo "$RESP_PAGINA_1" | php -r '$d=json_decode(stream_get_contents(STDIN),true); echo count($d["feed"]??[]);')"
CURSOR_PAGINA_1="$(echo "$RESP_PAGINA_1" | campo proximo_cursor)"
check "a primeira página diz que tem mais (cursor não é null)" "1" "$([ -n "$CURSOR_PAGINA_1" ] && [ "$CURSOR_PAGINA_1" != "null" ] && echo 1 || echo 0)"
check "a primeira página vem da mais nova pra mais velha" "Post 25" "$(echo "$RESP_PAGINA_1" | campo_aninhado feed.0.texto)"
RESP_PAGINA_2="$(polaris_post TOKEN_PEDRO "{\"acao\":\"feed_listar\",\"antes_de\":${CURSOR_PAGINA_1}}")"
check "a segunda página tem as 5 que faltavam" "5" "$(echo "$RESP_PAGINA_2" | php -r '$d=json_decode(stream_get_contents(STDIN),true); echo count($d["feed"]??[]);')"
check "a segunda página diz que não tem mais (cursor é null)" "null" "$(echo "$RESP_PAGINA_2" | campo proximo_cursor)"
check "nenhum item se repete entre as duas páginas" "0" "$(php -r '
  $a = json_decode($argv[1], true)["feed"] ?? [];
  $b = json_decode($argv[2], true)["feed"] ?? [];
  $idsA = array_column($a, "id"); $idsB = array_column($b, "id");
  echo count(array_intersect($idsA, $idsB));
' "$RESP_PAGINA_1" "$RESP_PAGINA_2")"
check "as duas páginas juntas somam as 25 publicações semeadas" "25" "$(php -r '
  $a = json_decode($argv[1], true)["feed"] ?? [];
  $b = json_decode($argv[2], true)["feed"] ?? [];
  echo count($a) + count($b);
' "$RESP_PAGINA_1" "$RESP_PAGINA_2")"

echo ""
echo "=== Paginação por cursor: notificacoes_sociais_listar ==="
for i in $(seq 1 25); do
  mysql_teste -e "INSERT INTO notificacoes_sociais (destinatario_slug, tipo, ator_slug, alvo_id, criado_em) VALUES ('quele', 'curtida', 'rui', 'pag-notif-$i', DATE_ADD('2026-01-01 00:00:00', INTERVAL $i SECOND));" 2>&1 >/dev/null
done
RESP_NOTIF_PAGINA_1="$(polaris_post TOKEN_QUELE '{"acao":"notificacoes_sociais_listar"}')"
check "primeira página de notificações tem 20" "20" "$(echo "$RESP_NOTIF_PAGINA_1" | php -r '$d=json_decode(stream_get_contents(STDIN),true); echo count($d["notificacoes"]??[]);')"
check "'não lidas' conta as 25, não só as 20 da página" "25" "$(echo "$RESP_NOTIF_PAGINA_1" | campo nao_lidas)"
CURSOR_NOTIF_1="$(echo "$RESP_NOTIF_PAGINA_1" | campo proximo_cursor)"
RESP_NOTIF_PAGINA_2="$(polaris_post TOKEN_QUELE "{\"acao\":\"notificacoes_sociais_listar\",\"antes_de\":${CURSOR_NOTIF_1}}")"
check "segunda página de notificações tem as 5 que faltavam" "5" "$(echo "$RESP_NOTIF_PAGINA_2" | php -r '$d=json_decode(stream_get_contents(STDIN),true); echo count($d["notificacoes"]??[]);')"
check "'não lidas' continua 25 na segunda página também — não é cortada pelo cursor" "25" "$(echo "$RESP_NOTIF_PAGINA_2" | campo nao_lidas)"

echo ""
echo "=== Limite de taxa por categoria: postar/comentar/curtir/pedir amizade ==="
# 5 postagens seguidas (dentro do limite de post_criar) — todas passam.
for i in 1 2 3 4 5; do
  RESP_POST_LIMITE="$(polaris_post TOKEN_SONIA "{\"acao\":\"post_criar\",\"texto\":\"Post $i da Sônia\"}")"
  check "post $i/5 da Sônia passa (dentro do limite)" "true" "$(echo "$RESP_POST_LIMITE" | campo ok)"
done
RESP_POST_ESTOUROU="$(polaris_post TOKEN_SONIA '{"acao":"post_criar","texto":"Post 6 — devia ser recusado"}')"
check "o 6º post na mesma janela é recusado (429)" "Muitas requisições. Aguarde um momento." "$(echo "$RESP_POST_ESTOUROU" | campo erro)"
STATUS_POST_ESTOUROU="$(polaris_status TOKEN_SONIA '{"acao":"post_criar","texto":"Post 6 de novo"}')"
check "o código HTTP do estouro é 429" "429" "$STATUS_POST_ESTOUROU"

# Categoria independente: a Sônia estourou 'publicar', mas 'curtir' e
# 'comentar' são contadores separados — não ficam presos pelo mesmo motivo.
ID_POST_SONIA="$(echo "$RESP_POST_LIMITE" | campo publicacao_id)"
RESP_CURTE_APESAR_DO_ESTOURO="$(polaris_post TOKEN_SONIA "{\"acao\":\"curtida_alternar\",\"publicacao_id\":\"${ID_POST_SONIA}\"}")"
check "mesmo com 'publicar' estourado, a Sônia ainda consegue curtir (categoria diferente)" "true" "$(echo "$RESP_CURTE_APESAR_DO_ESTOURO" | campo ok)"

# Pessoa diferente: o limite é por PESSOA, não global — o Tiago posta
# livremente mesmo com a Sônia estourada.
RESP_POST_TIAGO="$(polaris_post TOKEN_TIAGO '{"acao":"post_criar","texto":"Post do Tiago, categoria independente da Sônia"}')"
check "o Tiago posta sem problema — o limite da Sônia é só dela" "true" "$(echo "$RESP_POST_TIAGO" | campo ok)"

# Mutação: afrouxar o limite de 'post_criar' pra um número absurdo faz
# o 6º post (que devia ser recusado) passar — prova que o teste acima
# depende de verdade do limite, não de outra coisa.
sed -i "s/'post_criar'       => \['categoria' => 'publicar',       'max' => 5\]/'post_criar'       => ['categoria' => 'publicar',       'max' => 999]/" "$RAIZ/polaris.php"
cp "$RAIZ/polaris.php" "$FIX/public_html/api/polaris.php"
RESP_MUTACAO_LIMITE="$(polaris_post TOKEN_SONIA '{"acao":"post_criar","texto":"Post 7 — só passa com o limite afrouxado"}')"
check "MUTAÇÃO: com o limite afrouxado, o que antes era recusado agora passa" "true" "$(echo "$RESP_MUTACAO_LIMITE" | campo ok)"
sed -i "s/'post_criar'       => \['categoria' => 'publicar',       'max' => 999\]/'post_criar'       => ['categoria' => 'publicar',       'max' => 5]/" "$RAIZ/polaris.php"
cp "$RAIZ/polaris.php" "$FIX/public_html/api/polaris.php"
RESP_POS_RESTAURO_LIMITE="$(polaris_status TOKEN_SONIA '{"acao":"post_criar","texto":"Post 8 — restaurado, devia recusar de novo"}')"
check "restaurado o código original, volta a recusar (a suíte continua valendo)" "429" "$RESP_POS_RESTAURO_LIMITE"

echo ""
echo "=== Compressão de imagem no upload (GD disponível neste ambiente) ==="
IMAGEM_GRANDE="$(mktemp --suffix=.jpg)"
php -r '
$im = imagecreatetruecolor(2400, 1600);
imagefill($im, 0, 0, imagecolorallocate($im, 90, 140, 200));
for ($i = 0; $i < 50; $i++) {
  imagesetpixel($im, random_int(0, 2399), random_int(0, 1599), imagecolorallocate($im, random_int(0,255), random_int(0,255), random_int(0,255)));
}
imagejpeg($im, $argv[1], 95);
imagedestroy($im);
' "$IMAGEM_GRANDE"
TAMANHO_ORIGINAL="$(stat -c%s "$IMAGEM_GRANDE" 2>/dev/null || stat -f%z "$IMAGEM_GRANDE")"
IMAGEM_B64="$(base64 -w0 "$IMAGEM_GRANDE")"
# Corpo grande demais pra ir como argumento de linha de comando do
# curl (MAX_ARG_STRLEN do Linux é 128KB por argumento — o base64 desta
# imagem sozinho já passa disso) — mesmo padrão de corpo-midia-grande.json
# mais acima no arquivo: escreve em arquivo, manda com --data "@arquivo".
printf '{"acao":"post_criar","texto":"Foto grande","midia_base64":"data:image/jpeg;base64,%s"}' "$IMAGEM_B64" > "$FIX/corpo-midia-compressao.json"
RESP_UPLOAD_GRANDE="$(curl -s -X POST "$BASE/api/polaris.php" -H 'X-Forwarded-Proto: https' -H 'X-Polaris-Token: TOKEN_PEDRO' -H 'Content-Type: application/json' --data "@$FIX/corpo-midia-compressao.json")"
check "upload de imagem grande (2400x1600, ${TAMANHO_ORIGINAL} bytes) é aceito" "true" "$(echo "$RESP_UPLOAD_GRANDE" | campo ok)"
# post_criar só devolve publicacao_id, nunca midia_url — a URL é lida
# direto do banco, mesmo padrão de espiar coluna usado no resto do
# arquivo (ex.: CAMINHO_ARQUIVO_UNICO, mais acima).
ID_POST_COMPRESSAO="$(echo "$RESP_UPLOAD_GRANDE" | campo publicacao_id)"
URL_IMAGEM_GRANDE="$(mysql_teste -N -e "SELECT midia_url FROM publicacoes WHERE publicacao_id='${ID_POST_COMPRESSAO}';")"
ARQUIVO_SALVO="$(mktemp --suffix=.jpg)"
# A URL salva é https:// fixo (polaris_rede_social_salvar_midia monta
# com 'https://' . HTTP_HOST, sempre, não é um bug novo), mas o servidor
# de teste é http puro — mesmo truque de CAMINHO_ARQUIVO_UNICO mais
# acima: tira esquema+host e busca pelo $BASE de verdade.
curl -s -o "$ARQUIVO_SALVO" "$BASE/$(echo "$URL_IMAGEM_GRANDE" | sed -E 's#https?://[^/]+/##')"
DIMENSOES_SALVAS="$(php -r '$i = getimagesize($argv[1]); echo $i ? "{$i[0]}x{$i[1]}" : "erro";' "$ARQUIVO_SALVO")"
LARGURA_SALVA="$(echo "$DIMENSOES_SALVAS" | cut -dx -f1)"
check "a imagem salva foi redimensionada pro teto de 1600 no lado maior" "1600" "$LARGURA_SALVA"
TAMANHO_SALVO="$(stat -c%s "$ARQUIVO_SALVO" 2>/dev/null || stat -f%z "$ARQUIVO_SALVO")"
check "o arquivo salvo pesa menos que o original (compressão de verdade, não só redimensionamento)" "1" "$([ "$TAMANHO_SALVO" -lt "$TAMANHO_ORIGINAL" ] && echo 1 || echo 0)"
rm -f "$IMAGEM_GRANDE" "$ARQUIVO_SALVO"

# Mutação: desligar a compressão (a função passa a devolver os bytes
# originais sem tocar) faz a imagem salva voltar a sair 2400 de largura
# — prova que o teste de dimensão acima depende de verdade da função.
sed -i "s/if (\$extensao !== 'jpg' || !extension_loaded('gd')) return \$bytes;/if (true) return \$bytes; \/\/ MUTACAO TEMPORARIA/" "$RAIZ/polaris.php"
cp "$RAIZ/polaris.php" "$FIX/public_html/api/polaris.php"
IMAGEM_GRANDE_2="$(mktemp --suffix=.jpg)"
php -r '$im = imagecreatetruecolor(2400, 1600); imagefill($im, 0, 0, imagecolorallocate($im, 90, 140, 200)); imagejpeg($im, $argv[1], 95); imagedestroy($im);' "$IMAGEM_GRANDE_2"
IMAGEM_B64_2="$(base64 -w0 "$IMAGEM_GRANDE_2")"
printf '{"acao":"post_criar","texto":"Foto grande 2","midia_base64":"data:image/jpeg;base64,%s"}' "$IMAGEM_B64_2" > "$FIX/corpo-midia-compressao-2.json"
RESP_MUTACAO_COMPRESSAO="$(curl -s -X POST "$BASE/api/polaris.php" -H 'X-Forwarded-Proto: https' -H 'X-Polaris-Token: TOKEN_PEDRO' -H 'Content-Type: application/json' --data "@$FIX/corpo-midia-compressao-2.json")"
ID_POST_MUTACAO_COMPRESSAO="$(echo "$RESP_MUTACAO_COMPRESSAO" | campo publicacao_id)"
URL_MUTACAO_COMPRESSAO="$(mysql_teste -N -e "SELECT midia_url FROM publicacoes WHERE publicacao_id='${ID_POST_MUTACAO_COMPRESSAO}';")"
ARQUIVO_MUTACAO="$(mktemp --suffix=.jpg)"
curl -s -o "$ARQUIVO_MUTACAO" "$BASE/$(echo "$URL_MUTACAO_COMPRESSAO" | sed -E 's#https?://[^/]+/##')"
LARGURA_MUTACAO="$(php -r '$i = getimagesize($argv[1]); echo $i ? $i[0] : "erro";' "$ARQUIVO_MUTACAO")"
check "MUTAÇÃO: com a compressão desligada, a imagem salva fica no tamanho original (2400)" "2400" "$LARGURA_MUTACAO"
sed -i "s/if (true) return \$bytes; \/\/ MUTACAO TEMPORARIA/if (\$extensao !== 'jpg' || !extension_loaded('gd')) return \$bytes;/" "$RAIZ/polaris.php"
cp "$RAIZ/polaris.php" "$FIX/public_html/api/polaris.php"
rm -f "$IMAGEM_GRANDE_2" "$ARQUIVO_MUTACAO"

echo ""
echo "=== LGPD: exclusão de conta limpa os rastros da rede social ==="
# vitima-lgpd é um pré-cadastro (não um POLARIS_USERS), de propósito —
# ver comentário na definição de TOKEN_MASTER_LGPD, mais acima.
polaris_post TOKEN_VITIMA_LGPD '{"acao":"amigo_solicitar","destinatario_slug":"tiago"}' > /dev/null
polaris_post TOKEN_TIAGO '{"acao":"amigo_aceitar","solicitante_slug":"vitima-lgpd"}' > /dev/null
RESP_POST_TIAGO_LGPD="$(polaris_post TOKEN_TIAGO '{"acao":"post_criar","texto":"Post do Tiago pro teste de LGPD"}')"
ID_POST_TIAGO_LGPD="$(echo "$RESP_POST_TIAGO_LGPD" | campo publicacao_id)"
polaris_post TOKEN_VITIMA_LGPD "{\"acao\":\"curtida_alternar\",\"publicacao_id\":\"${ID_POST_TIAGO_LGPD}\"}" > /dev/null
polaris_post TOKEN_VITIMA_LGPD "{\"acao\":\"comentario_criar\",\"publicacao_id\":\"${ID_POST_TIAGO_LGPD}\",\"texto\":\"Comentário da vítima\"}" > /dev/null
RESP_POST_VITIMA_LGPD="$(polaris_post TOKEN_VITIMA_LGPD '{"acao":"post_criar","texto":"Post da própria vítima"}')"
ID_POST_VITIMA_LGPD="$(echo "$RESP_POST_VITIMA_LGPD" | campo publicacao_id)"
RESP_MSG_NORMAL_LGPD="$(polaris_post TOKEN_VITIMA_LGPD "{\"acao\":\"chat_privado_mandar_mensagem\",\"destinatario_slug\":\"tiago\",\"texto\":\"Mensagem normal\",\"midia_base64\":\"data:image/png;base64,${PNG_1X1}\"}")"
ID_MSG_NORMAL_LGPD="$(echo "$RESP_MSG_NORMAL_LGPD" | campo mensagem_id)"
RESP_MSG_UNICA_LGPD="$(polaris_post TOKEN_VITIMA_LGPD "{\"acao\":\"chat_privado_mandar_mensagem\",\"destinatario_slug\":\"tiago\",\"midia_base64\":\"data:image/png;base64,${PNG_1X1}\",\"visualizacao_unica\":true}")"
ID_MSG_UNICA_LGPD="$(echo "$RESP_MSG_UNICA_LGPD" | campo mensagem_id)"
# O Tiago NUNCA abre o histórico depois dessa — a mídia de visualização
# única fica sem ser vista, exatamente o caso que o pedido apontou.
polaris_post TOKEN_VITIMA_LGPD '{"acao":"usuario_bloquear","bloqueado_slug":"quele"}' > /dev/null
RESP_DENUNCIA_FEITA="$(polaris_post TOKEN_VITIMA_LGPD "{\"acao\":\"denunciar_conteudo\",\"tipo_alvo\":\"publicacao\",\"alvo_id\":\"${ID_POST_TIAGO_LGPD}\",\"motivo\":\"motivo de teste\"}")"
polaris_post TOKEN_TIAGO '{"acao":"denunciar_conteudo","tipo_alvo":"pessoa","alvo_id":"vitima-lgpd","motivo":"denúncia contra a vítima, tem que sobreviver"}' > /dev/null

# Confere que o rastro existe de verdade ANTES de excluir — senão o
# teste de "sumiu depois" seria vácuo (nunca tinha existido mesmo).
CAMINHO_MIDIA_UNICA_LGPD="$(mysql_teste -N -e "SELECT midia_url FROM mensagens_privadas WHERE id = ${ID_MSG_UNICA_LGPD};" | sed -E 's#https?://[^/]+/##')"
STATUS_MIDIA_ANTES_LGPD="$(curl -s -o /dev/null -w '%{http_code}' "$BASE/${CAMINHO_MIDIA_UNICA_LGPD}")"
check "antes de excluir: o arquivo da mídia única (nunca vista) existe de verdade" "200" "$STATUS_MIDIA_ANTES_LGPD"
check "antes de excluir: a amizade existe" "1" "$(mysql_teste -N -e "SELECT COUNT(*) FROM amizades WHERE solicitante_slug='vitima-lgpd' OR destinatario_slug='vitima-lgpd';")"
check "antes de excluir: a denúncia FEITA por ela tem o slug dela" "1" "$(mysql_teste -N -e "SELECT COUNT(*) FROM denuncias WHERE denunciante_slug='vitima-lgpd';")"

RESP_EXCLUSAO_LGPD="$(polaris_post TOKEN_MASTER_LGPD '{"acao":"master_excluir_conta","slug":"vitima-lgpd","confirmacao":"vitima-lgpd"}')"
check "a exclusão roda com sucesso" "true" "$(echo "$RESP_EXCLUSAO_LGPD" | campo ok)"

check "depois: o post próprio da vítima foi apagado de vez" "0" "$(mysql_teste -N -e "SELECT COUNT(*) FROM publicacoes WHERE publicacao_id='${ID_POST_VITIMA_LGPD}';")"
check "depois: a curtida dela no post do Tiago foi apagada" "0" "$(mysql_teste -N -e "SELECT COUNT(*) FROM curtidas WHERE autor_slug='vitima-lgpd';")"
check "depois: o comentário dela no post do Tiago foi apagado" "0" "$(mysql_teste -N -e "SELECT COUNT(*) FROM comentarios WHERE autor_slug='vitima-lgpd';")"
check "depois: a amizade com o Tiago foi desfeita" "0" "$(mysql_teste -N -e "SELECT COUNT(*) FROM amizades WHERE solicitante_slug='vitima-lgpd' OR destinatario_slug='vitima-lgpd';")"
check "depois: o post do TIAGO continua existindo (não é dela)" "1" "$(mysql_teste -N -e "SELECT COUNT(*) FROM publicacoes WHERE publicacao_id='${ID_POST_TIAGO_LGPD}';")"
check "depois: as duas mensagens dela foram ANONIMIZADAS, não a linha inteira apagada" "2" "$(mysql_teste -N -e "SELECT COUNT(*) FROM mensagens_privadas WHERE id IN (${ID_MSG_NORMAL_LGPD}, ${ID_MSG_UNICA_LGPD}) AND autor_slug='conta-apagada' AND apagada=1 AND texto='' AND midia_url IS NULL;")"
STATUS_MIDIA_DEPOIS_LGPD="$(curl -s -o /dev/null -w '%{http_code}' "$BASE/${CAMINHO_MIDIA_UNICA_LGPD}")"
check "depois: o arquivo da mídia única (nunca vista) foi apagado do disco de verdade" "404" "$STATUS_MIDIA_DEPOIS_LGPD"
check "depois: os bloqueios envolvendo ela foram removidos" "0" "$(mysql_teste -N -e "SELECT COUNT(*) FROM bloqueios WHERE bloqueador_slug='vitima-lgpd' OR bloqueado_slug='vitima-lgpd';")"
check "depois: a denúncia que ela FEZ sobrevive, mas com o denunciante anonimizado" "1" "$(mysql_teste -N -e "SELECT COUNT(*) FROM denuncias WHERE denunciante_slug='conta-apagada' AND alvo_id='${ID_POST_TIAGO_LGPD}';")"
check "depois: a denúncia CONTRA ela (feita pelo Tiago) sobrevive intacta, slug-alvo incluído" "1" "$(mysql_teste -N -e "SELECT COUNT(*) FROM denuncias WHERE denunciante_slug='tiago' AND tipo_alvo='pessoa' AND alvo_id='vitima-lgpd';")"
# 2, não 1: ela curtiu E comentou no post do Tiago, cada ação gera a
# própria notificação — duas linhas, as duas com o ator anonimizado.
check "depois: as 2 notificações (curtida + comentário) dela pro Tiago sobrevivem, com o ator anonimizado" "2" "$(mysql_teste -N -e "SELECT COUNT(*) FROM notificacoes_sociais WHERE destinatario_slug='tiago' AND ator_slug='conta-apagada' AND tipo IN ('curtida','comentario');")"

# Mutação: comentar a limpeza inteira da rede social (ela some pro bloco
# virar um no-op silencioso) faz as checagens de "depois" acima falharem
# de verdade — prova que o conjunto de testes acima depende do código,
# não de coincidência do estado do banco.
cp "$RAIZ/polaris.php" "/tmp/polaris-php-backup-lgpd.php"
php -r '
$src = file_get_contents($argv[1]);
$inicio = "// Rede social (pedido do dono, 26/10/2026 — LGPD):";
$fim = "} catch (Throwable \$eRedeSocial) { /* rede social nao instalada nesta base (schema.sql antigo) */ }";
$posInicio = strpos($src, $inicio);
$posFim = strpos($src, $fim, $posInicio) + strlen($fim);
if ($posInicio === false || $posFim === false) { fwrite(STDERR, "marcador nao achado\n"); exit(1); }
$novo = substr($src, 0, $posInicio) . "/* MUTACAO TEMPORARIA: bloco de limpeza da rede social removido */" . substr($src, $posFim);
file_put_contents($argv[1], $novo);
' "$RAIZ/polaris.php"
cp "$RAIZ/polaris.php" "$FIX/public_html/api/polaris.php"
# master_excluir_conta já removeu o pré-cadastro da vítima na rodada
# normal acima (PASSO 1: "derruba o acesso") — sem semear de novo, o
# token dela nem autenticaria mais pra esta segunda rodada (mutada).
cat > "$FIX/polaris-secrets/pre-cadastros.json" <<'JSON'
[{"nome":"Vitima LGPD","email":"vitima-lgpd@exemplo.com","slug":"vitima-lgpd","token":"TOKEN_VITIMA_LGPD",
  "status":"aprovado","plano":"free","ts":1750000000}]
JSON
polaris_post TOKEN_VITIMA_LGPD '{"acao":"amigo_solicitar","destinatario_slug":"tiago"}' > /dev/null
polaris_post TOKEN_TIAGO '{"acao":"amigo_aceitar","solicitante_slug":"vitima-lgpd"}' > /dev/null
RESP_MSG_MUTACAO_LGPD="$(polaris_post TOKEN_VITIMA_LGPD '{"acao":"chat_privado_mandar_mensagem","destinatario_slug":"tiago","texto":"Mensagem que devia ser anonimizada"}')"
ID_MSG_MUTACAO_LGPD="$(echo "$RESP_MSG_MUTACAO_LGPD" | campo mensagem_id)"
polaris_post TOKEN_MASTER_LGPD '{"acao":"master_excluir_conta","slug":"vitima-lgpd","confirmacao":"vitima-lgpd"}' > /dev/null
check "MUTAÇÃO: sem a limpeza, a mensagem continua com o autor_slug original" "1" "$(mysql_teste -N -e "SELECT COUNT(*) FROM mensagens_privadas WHERE id=${ID_MSG_MUTACAO_LGPD} AND autor_slug='vitima-lgpd';")"
cp "/tmp/polaris-php-backup-lgpd.php" "$RAIZ/polaris.php"
cp "$RAIZ/polaris.php" "$FIX/public_html/api/polaris.php"
rm -f "/tmp/polaris-php-backup-lgpd.php"

resumo "Rede social: Feed/Stories, Amigos e Chat privado"
