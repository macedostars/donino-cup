#!/usr/bin/env bash
# Um link de pagamento que "vai pra lugar nenhum".
#
# O relato foi esse, exatamente esse: um link de checkout da MercadoPago
# que abre e não leva a nada. Um link morto tem pelo menos quatro causas
# diferentes, e NENHUMA delas dá pra distinguir olhando a URL:
#
#   1. credencial de TESTE no config.php — a preferência só existe no
#      sandbox, e o link de produção não acha nada;
#   2. preferência expirada — checkout único nasce com 7 dias de prazo;
#   3. preferência de OUTRA conta — a credencial de hoje não a enxerga;
#   4. notification_url num host que não é o site — este não deixa a
#      página morta, deixa coisa pior: paga e não libera.
#
# Como nenhuma delas se vê de fora, este round criou uma ação que
# PERGUNTA pra própria MercadoPago (mp_diagnosticar_link) e um teste que
# prova que ela separa os quatro casos. A API da MercadoPago aqui é
# simulada num php -S separado, apontado por MERCADOPAGO_API_BASE — o
# código sob teste é o real, byte a byte.
#
# Uso: bash tests/mercadopago_link_test.sh

source "$(dirname "${BASH_SOURCE[0]}")/lib.sh"
RAIZ="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
FONTE="$RAIZ/index-integrado.html"

PORTA_MP=8841
PORTA_APP=8842

# --- A MercadoPago de mentira -------------------------------------------
# Não simula o Polaris: simula só o provedor externo, que é a única peça
# que não dá pra ter aqui dentro. Cada pref_id devolve um cenário.
MPDIR="$(mktemp -d)"
cat > "$MPDIR/router.php" <<'PHPMP'
<?php
header('Content-Type: application/json');
$caminho = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
if (strpos($caminho, '/checkout/preferences/') !== 0) { http_response_code(404); echo '{}'; exit; }
$id = rawurldecode(substr($caminho, strlen('/checkout/preferences/')));
$base = [
    'id' => $id, 'collector_id' => 3513617151,
    'external_reference' => 'comum:pro',
    'items' => [['title' => 'StarsPolaris — plano pro', 'quantity' => 1, 'unit_price' => 39.9]],
    'notification_url' => 'https://starspolaris.com/api/conectores.php',
    'back_urls' => ['success' => 'https://starspolaris.com/', 'failure' => 'https://starspolaris.com/', 'pending' => 'https://starspolaris.com/'],
    'init_point' => 'https://www.mercadopago.com.br/checkout/v1/redirect?pref_id=' . $id,
    'sandbox_init_point' => 'https://sandbox.mercadopago.com.br/checkout/v1/redirect?pref_id=' . $id,
    'expires' => false,
];
if ($id === 'PREF-DE-OUTRA-CONTA') { http_response_code(404); echo json_encode(['message' => 'not found']); exit; }
if ($id === 'PREF-EXPIRADA') { $base['expires'] = true; $base['expiration_date_to'] = date('Y-m-d\TH:i:sP', time() - 86400); }
if ($id === 'PREF-VALE-AINDA') { $base['expires'] = true; $base['expiration_date_to'] = date('Y-m-d\TH:i:sP', time() + 86400); }
if ($id === 'PREF-HOST-ERRADO') { $base['notification_url'] = 'https://outro-dominio-qualquer.com/api/conectores.php'; }
if ($id === 'PREF-SEM-AVISO') { $base['notification_url'] = ''; }
if ($id === 'PREF-SEM-REFERENCIA') { $base['external_reference'] = ''; }
echo json_encode($base);
PHPMP

porta_ocupada "$PORTA_MP" && exit 1
php -S "127.0.0.1:${PORTA_MP}" "$MPDIR/router.php" > "$MPDIR/mp.log" 2>&1 &
MP_PID=$!
for _ in $(seq 1 40); do
  curl -s -o /dev/null --max-time 1 "http://127.0.0.1:${PORTA_MP}/checkout/preferences/x" && break
  sleep 0.25
done

limpar() { kill "$MP_PID" 2>/dev/null; rm -rf "$MPDIR"; derrubar_polaris; }
subir_polaris "$PORTA_APP" || { echo "FALHA: fixture não subiu"; kill "$MP_PID" 2>/dev/null; exit 1; }
trap limpar EXIT

SENTINELA_PROD='APP_USR_SENTINELA_DE_PRODUCAO_9z8y7x'
cat >> "$SEGREDOS/config.php" <<PHPEXTRA
define('MERCADOPAGO_ACCESS_TOKEN', '${SENTINELA_PROD}');
define('MERCADOPAGO_API_BASE', 'http://127.0.0.1:${PORTA_MP}');
define('POLARIS_HOST_PUBLICO', 'starspolaris.com');
PHPEXTRA

# O PHP guarda o config compilado; escrever no arquivo não basta.
for _ in $(seq 1 25); do
  polaris_post TOKEN_ADMIN '{"acao":"mp_diagnosticar_link","link_ou_id":"PREF-VALE-AINDA"}' | grep -q 'veredito' && break
  sleep 0.4
done

diag() { polaris_post TOKEN_ADMIN "{\"acao\":\"mp_diagnosticar_link\",\"link_ou_id\":\"$1\"}"; }
achados() { php -r '$d=json_decode(stream_get_contents(STDIN),true); echo count($d["achados"] ?? []);'; }
textos()  { php -r '$d=json_decode(stream_get_contents(STDIN),true);
                    foreach ($d["achados"] ?? [] as $a) echo $a["gravidade"], "|", $a["texto"], "\n";'; }

echo "=== Só o admin diagnostica (é visão financeira) ==="
check "usuário comum é recusado"  "false" "$(diag PREF-VALE-AINDA <<<'' >/dev/null; polaris_post TOKEN_COMUM '{"acao":"mp_diagnosticar_link","link_ou_id":"PREF-VALE-AINDA"}' | campo ok)"
check "e com HTTP 200, não 500"   "200"   "$(polaris_status TOKEN_COMUM '{"acao":"mp_diagnosticar_link","link_ou_id":"PREF-VALE-AINDA"}')"
check "admin passa"               "true"  "$(diag PREF-VALE-AINDA | campo ok)"

echo ""
echo "=== Aceita o link inteiro colado da barra de endereço ==="
# É assim que ele chega quando alguém avisa que não abriu — ninguém
# recorta o pref_id à mão.
LINK='https://www.mercadopago.com.br/checkout/v1/redirect?pref_id=PREF-VALE-AINDA'
R_LINK="$(polaris_post TOKEN_ADMIN "{\"acao\":\"mp_diagnosticar_link\",\"link_ou_id\":\"$LINK\"}")"
check "o link inteiro funciona" "true" "$(echo "$R_LINK" | campo ok)"
check "e o pref_id foi extraído dele" "PREF-VALE-AINDA" \
  "$(echo "$R_LINK" | php -r '$d=json_decode(stream_get_contents(STDIN),true); echo $d["resumo"]["preference_id"] ?? "AUSENTE";')"
check "vazio é recusado com instrução" "1" \
  "$(polaris_post TOKEN_ADMIN '{"acao":"mp_diagnosticar_link","link_ou_id":"  "}' | campo erro | grep -c 'preference_id')"

echo ""
echo "=== Caso 1: preferência saudável — não inventa problema ==="
R_OK="$(diag PREF-VALE-AINDA)"
check "nenhum achado"        "0" "$(echo "$R_OK" | achados)"
check "e o veredito aponta pro lado de fora" "1" \
  "$(echo "$R_OK" | campo veredito | grep -c 'pagar pra si mesmo')"
check "ambiente lido como produção" "producao" "$(echo "$R_OK" | campo ambiente_desta_credencial)"

echo ""
echo "=== Caso 2: credencial de TESTE — a causa nº 1 do link morto ==="
sed -i "s/${SENTINELA_PROD}/TEST-1234567890/" "$SEGREDOS/config.php"
for _ in $(seq 1 25); do
  diag PREF-VALE-AINDA | grep -q '"teste"' && break
  sleep 0.4
done
R_TESTE="$(diag PREF-VALE-AINDA)"
check "ambiente lido como teste" "teste" "$(echo "$R_TESTE" | campo ambiente_desta_credencial)"
check "e vira um achado que bloqueia" "1" "$(echo "$R_TESTE" | textos | grep -c '^bloqueia|.*TESTE')"
check "com o link de sandbox junto — o certo pra essa credencial" "1" \
  "$(echo "$R_TESTE" | php -r '$d=json_decode(stream_get_contents(STDIN),true);
     $n=0; foreach ($d["achados"] ?? [] as $a)
       if (strpos((string)($a["link_certo_para_esta_credencial"] ?? ""), "sandbox.mercadopago") !== false) $n++;
     echo $n;')"
sed -i "s/TEST-1234567890/${SENTINELA_PROD}/" "$SEGREDOS/config.php"
for _ in $(seq 1 25); do
  diag PREF-VALE-AINDA | grep -q '"producao"' && break
  sleep 0.4
done

echo ""
echo "=== Caso 3: preferência expirada ==="
R_EXP="$(diag PREF-EXPIRADA)"
check "acusa expirada"                "1" "$(echo "$R_EXP" | textos | grep -c '^bloqueia|.*EXPIROU')"
check "e a que ainda vale não acusa"  "0" "$(diag PREF-VALE-AINDA | textos | grep -c 'EXPIROU')"

echo ""
echo "=== Caso 4: preferência de outra conta (404 na credencial de hoje) ==="
R_404="$(diag PREF-DE-OUTRA-CONTA)"
check "não finge que deu certo" "false" "$(echo "$R_404" | campo ok)"
check "e explica que é de outra credencial" "1" "$(echo "$R_404" | campo erro | grep -c 'outra credencial')"

echo ""
echo "=== Caso 5: aviso de pagamento no host errado — 'pagou e não liberou' ==="
# Este é o que não deixa a página morta: deixa o dinheiro entrar sem
# liberar o plano. Mesma classe da falha que já prendeu um cliente em
# 'pendente_pagamento'.
R_HOST="$(diag PREF-HOST-ERRADO)"
check "acusa o host divergente"   "1" "$(echo "$R_HOST" | textos | grep -c '^bloqueia|.*outro-dominio-qualquer.com')"
check "e diz qual é o host certo" "1" "$(echo "$R_HOST" | textos | grep -c 'starspolaris.com')"
check "sem notification_url nenhum também acusa" "1" "$(diag PREF-SEM-AVISO | textos | grep -c '^bloqueia|.*SEM notification_url')"
check "e o host do site vem na resposta" "starspolaris.com" "$(echo "$R_HOST" | campo host_do_site)"

echo ""
echo "=== Caso 6: sem external_reference o webhook não sabe quem pagou ==="
check "acusa, como atenção" "1" "$(diag PREF-SEM-REFERENCIA | textos | grep -c '^atencao|.*external_reference')"

echo ""
echo "=== O token de cobrança nunca sai daqui ==="
VAZOU=""
for id in PREF-VALE-AINDA PREF-EXPIRADA PREF-HOST-ERRADO PREF-DE-OUTRA-CONTA; do
  diag "$id" | grep -q "$SENTINELA_PROD" && VAZOU="$VAZOU $id"
done
check "nenhum diagnóstico devolve o access token" "" "$VAZOU"

echo ""
echo "=== O host das back_urls vem do config, não do navegador ==="
# HTTP_HOST é o que o NAVEGADOR mandou. Se ele decidir o notification_url,
# quem controla o cabeçalho controla pra onde a MercadoPago avisa.
check "existe polaris_mp_host_publico()"        "1" "$(grep -c 'function polaris_mp_host_publico' conectores.php)"
check "e as 3 chamadas de fora usam ela"        "3" "$(grep -c 'hostAtual = polaris_mp_host_publico()' conectores.php)"
check "HTTP_HOST não decide mais sozinho"       "0" "$(grep -c "hostAtual = \$_SERVER\['HTTP_HOST'\]" conectores.php)"
check "ALLOWED_ORIGIN é a fonte preferida"      "1" "$(grep -c "parse_url(trim(ALLOWED_ORIGIN), PHP_URL_HOST)" conectores.php)"

echo ""
echo "=== O link certo pro ambiente certo ==="
check "existe polaris_mp_ambiente()"                  "1" "$(grep -c 'function polaris_mp_ambiente' conectores.php)"
check "credencial TEST- é reconhecida"                "1" "$(grep -c "strpos(MERCADOPAGO_ACCESS_TOKEN, 'TEST-') === 0" conectores.php)"
check "a criação devolve os dois links"               "1" "$(grep -c "sandbox_init_point. => .linkSandbox" conectores.php)"
check "e escolhe o sandbox quando a credencial é de teste" "1" \
  "$(grep -c "ambiente === .teste. && .linkSandbox" conectores.php)"

echo ""
echo "=== A tela desenha o link que a API realmente manda ==="
# A API devolve 'url_pagamento'. Esta tela só olhava init_point/link —
# nomes que ela nunca recebeu. A cobrança era criada e o link ficava
# invisível: um "vai pra lugar nenhum" que nem link tinha.
check "o painel lê url_pagamento"          "3" "$(grep -c 'resultado.url_pagamento || resultado.init_point' "$FONTE")"
check "avisa quando é link de sandbox"     "1" "$(grep -c 'resultado.ambiente === "teste"' "$FONTE")"
check "existe o campo de diagnóstico"      "1" "$(grep -c 'const \[dgEntrada, setDgEntrada\]' "$FONTE")"
check "e ele chama a ação certa"           "1" "$(grep -c 'acao: "mp_diagnosticar_link"' "$FONTE")"
check "o botão respeita o alvo de 44px"    "1" "$(grep -A6 'onClick={diagnosticar}' "$FONTE" | grep -c 'minHeight: 44')"
check "o campo também"                     "1" "$(grep -A5 'value={dgEntrada}' "$FONTE" | grep -c 'minHeight: 44')"
check "e o compilado saiu com tudo isso"   "1" "$(grep -c 'mp_diagnosticar_link' "$RAIZ/index.html")"

resumo "Link de pagamento da MercadoPago"
