#!/usr/bin/env bash
# O cliente do WooCommerce, contra uma loja de mentira.
#
# A forma da API veio do código-fonte do servidor MCP wppoland/woocommerce-mcp
# (commit dd49144), não de memória. Este teste sobe um servidor que responde
# EXATAMENTE naqueles endereços, com os campos daquele código, e exercita o
# cliente contra ele — incluindo os caminhos de erro, que é onde integração
# costuma quebrar em silêncio.
#
# O que ele NÃO prova: que a loja real do Macedo Stars responde igual. Isso
# só a loja de verdade responde, com as chaves no config.php. Aqui provamos
# que o cliente trata certo o que o formato documentado devolve.
#
# Uso: bash tests/woocommerce_test.sh

set -uo pipefail
FAILED=0; CHECKS=0
check() {
  local label="$1" esperado="$2" obtido="$3"
  CHECKS=$((CHECKS + 1))
  if [ "$esperado" != "$obtido" ]; then
    FAILED=$((FAILED + 1)); echo "FALHA: ${label} (esperado='${esperado}' obtido='${obtido}')"
  else echo "  ok  - ${label}"; fi
}

ROOT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
AREA="$(mktemp -d)"
PORTA=8871
trap 'kill "${LOJA_PID:-0}" 2>/dev/null; rm -rf "$AREA"' EXIT

# --- a loja de mentira -------------------------------------------------
mkdir -p "$AREA/loja"
cat > "$AREA/loja/router.php" <<'PHP'
<?php
// Responde no formato REAL do WooCommerce, com os campos que o código do
// MCP lê. A chave é conferida: chave errada devolve 401 com 'message',
// que é o que a loja de verdade faz.
header('Content-Type: application/json');
$caminho = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
$q = $_GET;

if (($q['consumer_key'] ?? '') !== 'ck_teste' || ($q['consumer_secret'] ?? '') !== 'cs_teste') {
    if (strpos($caminho, '/wp/v2/') === false) {
        http_response_code(401);
        echo json_encode(['code' => 'woocommerce_rest_cannot_view',
                          'message' => 'Sorry, you cannot list resources.']);
        exit;
    }
}

if ($caminho === '/wp-json/wc/v3/products') {
    $todos = [
        ['id'=>10,'name'=>'Chinelo Macedo Stars 38','sku'=>'CHN-38','price'=>'39.90','stock_status'=>'instock','permalink'=>'https://loja/chinelo-38','extra'=>'ignorado'],
        ['id'=>11,'name'=>'Caneca Polar','sku'=>'CAN-01','price'=>'24.00','stock_status'=>'outofstock','permalink'=>'https://loja/caneca'],
    ];
    if (!empty($q['search'])) $todos = array_values(array_filter($todos, fn($p) => stripos($p['name'], $q['search']) !== false));
    echo json_encode(array_slice($todos, 0, (int)($q['per_page'] ?? 10)));
    exit;
}
if ($caminho === '/wp-json/wc/v3/orders') {
    $todos = [
        ['id'=>500,'number'=>'500','status'=>'completed','total'=>'79.80','currency'=>'BRL','date_created'=>'2026-09-05T10:00:00','billing'=>['email'=>'cliente@exemplo.com']],
        ['id'=>499,'number'=>'499','status'=>'refunded','total'=>'39.90','currency'=>'BRL','date_created'=>'2026-09-04T09:00:00','billing'=>[]],
    ];
    if (!empty($q['status']) && $q['status'] !== 'any') $todos = array_values(array_filter($todos, fn($o) => $o['status'] === $q['status']));
    echo json_encode(array_slice($todos, 0, (int)($q['per_page'] ?? 10)));
    exit;
}
if ($caminho === '/wp-json/wc/v3/reports/sales') {
    echo json_encode([['total_sales'=>'119.70','net_sales'=>'110.00','total_orders'=>3,'total_items'=>5,'period'=>$q['period'] ?? 'week']]);
    exit;
}
if ($caminho === '/wp-json/wc/v3/naojson') { echo "<html>pagina de login</html>"; exit; }

http_response_code(404);
echo json_encode(['code' => 'rest_no_route', 'message' => 'No route was found matching the URL.']);
PHP

php -S "127.0.0.1:${PORTA}" "$AREA/loja/router.php" > "$AREA/loja.log" 2>&1 &
LOJA_PID=$!
for _ in $(seq 1 40); do curl -s -o /dev/null --max-time 1 "http://127.0.0.1:${PORTA}/" && break; sleep 0.25; done

# --- o cliente, recortado do arquivo real ------------------------------
php "$ROOT_DIR/tests/extrair_funcoes.php" "$AREA/funcoes.php" \
    polaris_woo_configurado polaris_woo_get polaris_woo_produtos \
    polaris_woo_produto polaris_woo_pedidos polaris_woo_relatorio_vendas \
    polaris_conector_configurado polaris_conector_registrar_sucesso \
    polaris_json_transacao polaris_json_ler polaris_json_escrever || exit 1

base() {
  cat > "$AREA/base.php" <<PHP
<?php
define('POLARIS_SECRETS_DIR', '$AREA');
define('WOO_URL', '$1');
define('WOO_CONSUMER_KEY', '${2-ck_teste}');
define('WOO_CONSUMER_SECRET', '${3-cs_teste}');
function polaris_log_error(\$m) {}
function polaris_estado_log(\$m) {}
require __DIR__ . '/funcoes.php';
PHP
}
rodar() { php -r "require '$AREA/base.php'; \$r = $1; echo json_encode(\$r, JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);" 2>&1; }
campo() { php -r '$d=json_decode(stream_get_contents(STDIN),true); $ks=explode(".",$argv[1]); foreach($ks as $k){ $d = is_array($d)&&array_key_exists($k,$d)?$d[$k]:null; } echo is_bool($d)?($d?"true":"false"):(is_scalar($d)?$d:json_encode($d,JSON_UNESCAPED_UNICODE));' "$1"; }

echo "=== Sem configuração, avisa em vez de quebrar ==="
cat > "$AREA/base.php" <<PHP
<?php
define('POLARIS_SECRETS_DIR', '$AREA');
function polaris_log_error(\$m) {}
function polaris_estado_log(\$m) {}
require __DIR__ . '/funcoes.php';
PHP
R="$(rodar "polaris_woo_produtos()")"
check "diz que não está configurado" "false" "$(echo "$R" | campo ok)"
check "e explica o que falta no config.php" "1" \
  "$(echo "$R" | campo erro | grep -c 'WOO_CONSUMER_KEY')"

echo ""
echo "=== HTTPS é obrigatório fora do laço local ==="
base "http://loja-de-verdade.com.br"
R="$(rodar "polaris_woo_produtos()")"
check "recusa http:// numa loja externa" "false" "$(echo "$R" | campo ok)"
check "e diz por quê (chave viajaria legível)" "1" "$(echo "$R" | campo erro | grep -c 'https://')"

echo ""
echo "=== Produtos ==="
base "http://127.0.0.1:${PORTA}"
R="$(rodar "polaris_woo_produtos()")"
check "lista os produtos" "true" "$(echo "$R" | campo ok)"
check "traduz o nome do campo" "Chinelo Macedo Stars 38" "$(echo "$R" | campo dados.0.nome)"
check "traz o SKU" "CHN-38" "$(echo "$R" | campo dados.0.sku)"
check "traz a situação de estoque" "outofstock" "$(echo "$R" | campo dados.1.estoque)"
check "descarta campo que não pedimos" "null" "$(echo "$R" | campo dados.0.extra)"
R="$(rodar "polaris_woo_produtos('Caneca')")"
check "a busca chega na loja" "Caneca Polar" "$(echo "$R" | campo dados.0.nome)"
R="$(rodar "polaris_woo_produtos(null, 1)")"
check "per_page é respeitado" "1" "$(echo "$R" | campo dados | php -r 'echo count(json_decode(stream_get_contents(STDIN),true));')"
R="$(rodar "polaris_woo_produtos(null, 10, 'inexistente')")"
check "status inválido é barrado antes de sair da máquina" "false" "$(echo "$R" | campo ok)"

echo ""
echo "=== Pedidos ==="
R="$(rodar "polaris_woo_pedidos()")"
check "lista os pedidos" "true" "$(echo "$R" | campo ok)"
check "traz o total" "79.80" "$(echo "$R" | campo dados.0.total)"
check "traz o e-mail de dentro de billing" "cliente@exemplo.com" "$(echo "$R" | campo dados.0.cliente)"
check "pedido sem e-mail não quebra (vira nulo, não erro)" "null" "$(echo "$R" | campo dados.1.cliente)"
R="$(rodar "polaris_woo_pedidos(10, 'refunded')")"
check "filtra devolvidos (é o que dá a taxa de devolução)" "refunded" "$(echo "$R" | campo dados.0.status)"

echo ""
echo "=== Relatório de vendas ==="
R="$(rodar "polaris_woo_relatorio_vendas('month')")"
check "traz o faturamento do período" "119.70" "$(echo "$R" | campo dados.0.total_sales)"
check "o período pedido chega na loja" "month" "$(echo "$R" | campo dados.0.period)"
R="$(rodar "polaris_woo_relatorio_vendas('decada')")"
check "período inválido é barrado" "false" "$(echo "$R" | campo ok)"

echo ""
echo "=== Erros da loja viram mensagem legível ==="
base "http://127.0.0.1:${PORTA}" "ck_errada" "cs_errada"
R="$(rodar "polaris_woo_produtos()")"
check "chave errada -> não finge sucesso" "false" "$(echo "$R" | campo ok)"
check "e devolve 401" "401" "$(echo "$R" | campo http)"
check "com a dica de onde conferir" "1" "$(echo "$R" | campo erro | grep -c 'API REST')"

echo ""
echo "=== A chave NUNCA aparece na mensagem de erro ==="
# É o risco real deste esquema de autenticação: a chave vai na URL, e uma
# mensagem de erro que ecoe a URL vaza a credencial pro log e pra tela.
VAZOU=0
for CHAMADA in "polaris_woo_produtos()" "polaris_woo_get('naojson')" "polaris_woo_get('rota/que/nao/existe')"; do
  R="$(rodar "$CHAMADA")"
  echo "$R" | grep -q "ck_errada\|cs_errada" && VAZOU=$((VAZOU+1))
done
check "nenhuma das 3 mensagens de erro contém a chave" "0" "$VAZOU"

base "http://127.0.0.1:${PORTA}"
R="$(rodar "polaris_woo_get('naojson')")"
check "resposta que não é JSON vira erro explicado" "false" "$(echo "$R" | campo ok)"
check "e sugere o que conferir" "1" "$(echo "$R" | campo erro | grep -c 'WOO_URL')"

echo ""
if [ "$FAILED" -eq 0 ]; then
  echo "PASS - Cliente WooCommerce (Total: ${CHECKS} checks, 0 failed.)"; exit 0
else
  echo "FAIL - Cliente WooCommerce (Total: ${CHECKS} checks, ${FAILED} failed.)"; exit 1
fi
