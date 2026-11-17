#!/usr/bin/env bash
# O alerta de ataque não é assunto de quem assina.
#
# "Possível ataque de força bruta" aparecia no mural de TODO MUNDO —
# ver_notificacoes só filtrava 'somente_master', e esse aviso nunca
# recebeu a flag. Dois problemas num cartão só:
#
#   1. Pega mal. Quem paga R$39,90 abre o app e vê alarme de invasão.
#   2. Pior: a mensagem traz o IP de quem tentou. IP é dado pessoal de
#      terceiro, servido pra base inteira sem base legal nenhuma.
#
# E empilhava: o disparo é na igualdade exata com o limite, mas a janela
# é de 5 minutos — atacante insistente abre sequência nova a cada janela
# e ganhava um cartão por sequência.
#
# NOTA DE MÉTODO, que custou uma versão errada deste teste:
# a primeira tentativa provocava o ataque e depois perguntava pela API
# se cada perfil via o alerta. Os três "não vê" passaram — mas passaram
# porque o bloqueio por IP já estava valendo e TODO MUNDO tomava 401 do
# mesmo 127.0.0.1. Verde por motivo errado. O filtro nem chegava a ser
# exercitado. Agora as duas metades são testadas separadas:
#   A) o FILTRO, com o mural semeado e nenhum IP bloqueado;
#   B) a CRIAÇÃO e o dedupe, lidos do arquivo em disco depois do ataque.
#
# Uso: bash tests/alerta_seguranca_test.sh

source "$(dirname "${BASH_SOURCE[0]}")/lib.sh"
RAIZ="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"

subir_polaris 8871 || { echo "FALHA: fixture não subiu"; exit 1; }
trap derrubar_polaris EXIT

# ---------------------------------------------------------------- A
echo "=== A) O sino: alerta de segurança não aparece pra ninguém ==="
# 20/10/2026, pedido do dono: o alerta sai do sino de TODAS as contas, a
# do Master inclusive. No sino ele mostra fragilidade do produto; o dono
# lê os alertas pela Central Master (ver_alertas_seguranca).
# n0 é o cartão ANTIGO, gravado antes de existir a marca somente_master /
# origem (65fd92f). Era ele que ainda chegava a todo mundo, com o IP.
cat > "$SEGREDOS/notificacoes.json" <<'JSON'
[
  {"id":"n0","titulo":"Possível ataque de força bruta",
   "mensagem":"O IP 198.51.100.23 errou o token 5 vezes em menos de 5 minutos.",
   "tipo":"urgente","ts":1756000000,"lida_por":[]},
  {"id":"n1","titulo":"Possível ataque de força bruta",
   "mensagem":"O IP 203.0.113.7 errou o token 10 vezes em menos de 5 minutos.",
   "tipo":"urgente","somente_master":true,"origem":"bruteforce:203.0.113.7",
   "ts":1757000000,"lida_por":[]},
  {"id":"n2","titulo":"Aviso normal","mensagem":"Isso é pra todo mundo",
   "tipo":"aviso","ts":1757000001,"lida_por":[]}
]
JSON

alertas_para() {
  polaris_post "$1" '{"acao":"ver_notificacoes"}' \
    | php -r '$d=json_decode(stream_get_contents(STDIN),true);
              $n=0; foreach ($d["notificacoes"] ?? [] as $x)
                if (strpos($x["titulo"] ?? "", "força bruta") !== false) $n++;
              echo $n;'
}

# Trava contra o falso verde de antes: se o perfil nem está autenticando,
# "não vê o alerta" não prova nada. O aviso normal é a prova de vida.
for quem in TOKEN_MASTER TOKEN_ADMIN TOKEN_COMUM; do
  check "$quem está autenticando (prova de vida)" "1" \
    "$(polaris_post "$quem" '{"acao":"ver_notificacoes"}' | grep -c 'Aviso normal')"
done

for quem in TOKEN_MASTER TOKEN_ADMIN TOKEN_COMUM; do
  CORPO="$(polaris_post "$quem" '{"acao":"ver_notificacoes"}')"
  check "$quem NÃO vê alerta no sino"     "0" "$(alertas_para "$quem")"
  check "$quem não recebe nenhum dos IPs" "0" "$(echo "$CORPO" | grep -c '203.0.113.7\|198.51.100.23')"
  check "$quem: só o aviso normal conta como não lido" "1" \
    "$(echo "$CORPO" | php -r '$d=json_decode(stream_get_contents(STDIN),true); echo $d["nao_lidas"] ?? -1;')"
done

echo "  --- o dono lê os alertas pela Central"
LIDOS="$(polaris_post TOKEN_MASTER '{"acao":"ver_alertas_seguranca"}')"
check "master lê os dois, o antigo e o novo" "2" \
  "$(echo "$LIDOS" | php -r '$d=json_decode(stream_get_contents(STDIN),true); echo count($d["alertas"] ?? []);')"
check "o aviso normal não entra na lista do dono" "0" "$(echo "$LIDOS" | grep -c 'Aviso normal')"
for quem in TOKEN_ADMIN TOKEN_COMUM; do
  CORPO="$(polaris_post "$quem" '{"acao":"ver_alertas_seguranca"}')"
  check "$quem é recusado na leitura do dono" "1" "$(echo "$CORPO" | grep -c 'Restrito ao Master Admin')"
  check "$quem não recebe IP pela porta nova" "0" "$(echo "$CORPO" | grep -c '203.0.113.7\|198.51.100.23')"
done

# ---------------------------------------------------------------- B
echo ""
echo "=== B) A criação: provoca o ataque de verdade ==="
echo '[]' > "$SEGREDOS/notificacoes.json"
# 'versao' NAO serve aqui: ela responde antes da checagem de token
# (HTTP 200 mesmo com token lixo), entao nunca contava falha nenhuma.
# Precisa de uma acao que exija token de verdade.
for _ in $(seq 1 8); do
  polaris_post TOKEN_QUE_NAO_EXISTE '{"acao":"meu_plano"}' > /dev/null
done

# Lido do DISCO, não pela API: a partir daqui o 127.0.0.1 está bloqueado
# (é o que o sistema deve fazer), então perguntar pela API devolveria 401
# pra qualquer perfil e não provaria nada.
conta_no_disco() {
  php -r '$n=json_decode(file_get_contents($argv[1]),true) ?: [];
          $c=0; foreach ($n as $x) if (strpos($x["titulo"] ?? "", "força bruta") !== false) $c++;
          echo $c;' "$SEGREDOS/notificacoes.json"
}
campo_do_alerta() {
  php -r '$n=json_decode(file_get_contents($argv[1]),true) ?: [];
          foreach ($n as $x) if (strpos($x["titulo"] ?? "", "força bruta") !== false) {
            $v = $x[$argv[2]] ?? "AUSENTE";
            echo is_bool($v) ? ($v?"true":"false") : $v; return; }
          echo "SEM-ALERTA";' "$SEGREDOS/notificacoes.json" "$1"
}

check "o alerta foi criado"            "1"    "$(conta_no_disco)"
check "já nasce somente_master"        "true" "$(campo_do_alerta somente_master)"
check "e carimbado com a origem"       "bruteforce:127.0.0.1" "$(campo_do_alerta origem)"
check "e o IP bloqueado de fato"       "401"  "$(polaris_status TOKEN_COMUM '{"acao":"meu_plano"}')"

echo ""
echo "=== Não empilha: mais ataque não vira mais cartão ==="
for _ in $(seq 1 30); do
  polaris_post OUTRO_TOKEN_ERRADO '{"acao":"meu_plano"}' > /dev/null
done
check "continua UM, não uma pilha" "1" "$(conta_no_disco)"

echo ""
echo "=== As DUAS portas gravam igual ==="
# polaris.php e api/core/antifraude.php escrevem no MESMO arquivo. Se uma
# divergir, o vazamento volta pela porta do router.
# 2 -> 3 em 16/09/2026. O terceiro é o aviso de INSUMO: quando a conta do
# fornecedor de IA fica sem crédito ou tem a chave recusada, o Master é
# avisado no mural. Antes desse dia o produto só escrevia no error.log, e
# o primeiro a descobrir que a conta da Anthropic tinha zerado foi um
# usuário, lendo inglês numa caixa vermelha.
#
# Ele pertence a esta suíte pelo mesmo motivo que o de força bruta: é
# aviso que SÓ o Master pode ver e que exige ação dele. Se um dia esse
# número subir sem alguém escrever aqui por quê, é sinal de que apareceu
# um aviso de master que ninguém revisou.
# 3 -> 4 em 28/10/2026. O quarto é o do VIGIA DE SERVIÇOS (agente da Central):
# avisa o Master quando a loja, as câmeras, o Make.com ou o Bling caem ou
# voltam (polaris_agentes_notificar_master). Só Master vê, e só depois de 2
# falhas seguidas, sem repetir o aviso enquanto o estado não muda.
check "polaris.php marca somente_master"  "4" \
  "$(grep -c 'somente_master. => true,' "$RAIZ/polaris.php")"
check "antifraude.php marca também"       "1" \
  "$(grep -c 'somente_master. => true,' "$RAIZ/api/core/antifraude.php")"
# A linha da marca, e não qualquer 'bruteforce:': desde 20/10/2026 o
# polaris.php também usa o prefixo para tirar o alerta do sino.
for arq in polaris.php api/core/antifraude.php; do
  check "$arq deduplica por IP" "1" "$(grep -c "marcaDoIp = 'bruteforce:'" "$RAIZ/$arq")"
done

echo ""
echo "=== C) login_por_email com admins-extra e proteção contra força bruta ==="
echo '[]' > "$SEGREDOS/notificacoes.json"
echo '{}' > "$SEGREDOS/tentativas-login.json"
cat > "$SEGREDOS/admins-extra.json" <<'JSONADM'
[{"slug":"adm-extra","nome":"Admin Extra","email":"extra@exemplo.com","token":"tok-adm-extra-1","status":"ativo"}]
JSONADM

RESP_ADM_EMAIL=$(curl -s -X POST "$BASE/api/polaris.php" \
  -H 'X-Forwarded-Proto: https' -H 'Content-Type: application/json' \
  -d '{"acao":"login_por_email","email":"extra@exemplo.com","senha":"tok-adm-extra-1"}')
check "admin extra entra via login_por_email" "true" "$(echo "$RESP_ADM_EMAIL" | campo ok)"
check "recebe o próprio token" "tok-adm-extra-1" "$(echo "$RESP_ADM_EMAIL" | campo token)"

for _ in $(seq 1 5); do
  CODE_FAIL=$(curl -s -o /dev/null -w '%{http_code}' -X POST "$BASE/api/polaris.php" \
    -H 'X-Forwarded-Proto: https' -H 'Content-Type: application/json' \
    -d '{"acao":"login_por_email","email":"extra@exemplo.com","senha":"errada"}')
done
check "login_por_email errado responde 401" "401" "$CODE_FAIL"
check "força bruta no login_por_email gera alerta" "1" "$(conta_no_disco)"

CODE_BLOQ_EMAIL=$(curl -s -o /dev/null -w '%{http_code}' -X POST "$BASE/api/polaris.php" \
  -H 'X-Forwarded-Proto: https' -H 'Content-Type: application/json' \
  -d '{"acao":"login_por_email","email":"extra@exemplo.com","senha":"tok-adm-extra-1"}')
check "após 5 erros, até login_por_email válido fica bloqueado (401)" "401" "$CODE_BLOQ_EMAIL"

resumo "Alerta de segurança"
