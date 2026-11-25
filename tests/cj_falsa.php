<?php
// CJdropshipping de mentira para tests/dropshipping_test.sh (php -S ... tests/cj_falsa.php).
// Imita o formato da API 2.0 documentada (developers.cjdropshipping.com, lida em 22/11/2026); o que se testa é a
// NOSSA decisão. Estado em CJ_FALSA_DIR/estado.json; cada chamada vai para CJ_FALSA_DIR/chamadas.jsonl.
//   POST /api2.0/v1/authentication/getAccessToken      {apiKey}          → accessToken (estado.token)
//   POST /api2.0/v1/authentication/refreshAccessToken  {refreshToken}    → novo accessToken
//   GET  /api2.0/v1/product/listV2                      → produtos com estoque no país pedido (countryCode)
//   GET  /api2.0/v1/product/query?pid=                  → detalhe com variants[].inventories[]
//   GET  /api2.0/v1/product/productComments?pid=        → {list:[{score}], total} (code 0, como na doc)
//   POST /api2.0/v1/logistic/freightCalculate           → opções de frete
//   POST /api2.0/v1/shopping/order/createOrderV2        → cria; orderNumber repetido = erro "already exists"
//   GET  /api2.0/v1/shopping/order/getOrderDetail?orderId= (aceita o orderNumber)
$dir = getenv('CJ_FALSA_DIR') ?: __DIR__;
$fp = fopen($dir . '/estado.json', 'c+');
flock($fp, LOCK_EX);
$est = json_decode(stream_get_contents($fp) ?: '{}', true) ?: [];
$est += ['token' => 'tok-1', 'tokens_emitidos' => 0, 'produtos' => [], 'comentarios' => [], 'frete' => '2.00', 'pedidos' => [], 'modo_pedido' => 'aceita'];

$metodo = $_SERVER['REQUEST_METHOD'];
$caminho = preg_replace('#^/api2\.0/v1#', '', (string) parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH));
parse_str((string) parse_url($_SERVER['REQUEST_URI'], PHP_URL_QUERY), $q);
$corpo = json_decode(file_get_contents('php://input') ?: 'null', true);
$tok = $_SERVER['HTTP_CJ_ACCESS_TOKEN'] ?? '';
file_put_contents($dir . '/chamadas.jsonl', json_encode(['m' => $metodo, 'p' => $caminho, 'q' => $q, 'corpo' => $corpo, 'tok' => $tok]) . "\n", FILE_APPEND);

$fim = function ($http, $j) use ($fp, &$est) {
    ftruncate($fp, 0); rewind($fp); fwrite($fp, json_encode($est)); flock($fp, LOCK_UN); fclose($fp);
    http_response_code($http); header('Content-Type: application/json'); echo json_encode($j); exit;
};
$ok = fn($data, $code = 200) => $fim(200, ['code' => $code, 'result' => true, 'message' => 'Success', 'data' => $data]);

if ($caminho === '/authentication/getAccessToken') {
    if (($corpo['apiKey'] ?? '') !== 'chave-cj-teste') $fim(200, ['code' => 1600100, 'result' => false, 'message' => 'apiKey invalid', 'data' => null]);
    $est['tokens_emitidos']++;
    $ok(['accessToken' => $est['token'], 'accessTokenExpiryDate' => gmdate('Y-m-d\TH:i:sP', time() + 15 * 86400), 'refreshToken' => 'ref-1', 'refreshTokenExpiryDate' => gmdate('Y-m-d\TH:i:sP', time() + 180 * 86400)]);
}
if ($caminho === '/authentication/refreshAccessToken') {
    if (($corpo['refreshToken'] ?? '') !== 'ref-1') $fim(200, ['code' => 1600001, 'result' => false, 'message' => 'refresh invalid', 'data' => null]);
    $est['tokens_emitidos']++;
    $ok(['accessToken' => $est['token'], 'accessTokenExpiryDate' => gmdate('Y-m-d\TH:i:sP', time() + 15 * 86400), 'refreshToken' => 'ref-1']);
}
if ($tok !== $est['token']) $fim(200, ['code' => 1600001, 'result' => false, 'message' => 'Invalid token', 'data' => null]);

$estoqueNo = function (array $p, string $pais) {
    $t = 0; foreach ($p['variants'] as $v) foreach ($v['inventories'] as $i) if ($i['countryCode'] === $pais) $t += $i['totalInventory'];
    return $t;
};
if ($caminho === '/product/listV2') {
    $lista = [];
    foreach ($est['produtos'] as $pid => $p) {
        if (!empty($q['countryCode']) && $estoqueNo($p, $q['countryCode']) <= 0 && empty($p['mente_na_busca'])) continue;
        $lista[] = ['id' => $pid, 'nameEn' => $p['productNameEn'], 'sellPrice' => $p['variants'][0]['variantSellPrice'], 'listedNum' => $p['listedNum']];
    }
    $ok(['pageSize' => 20, 'pageNumber' => 1, 'totalRecords' => count($lista), 'totalPages' => 1, 'content' => [['productList' => $lista]]]);
}
if ($caminho === '/product/globalWarehouseList') {
    $ok([['areaEn' => 'China Warehouse', 'countryCode' => 'CN', 'id' => '1'], ['areaEn' => 'Brazil Warehouse', 'countryCode' => 'BR', 'id' => '9']]);
}
if ($caminho === '/product/query') {
    $p = $est['produtos'][$q['pid'] ?? ''] ?? null;
    if (!$p) $fim(200, ['code' => 1600200, 'result' => false, 'message' => 'product not found', 'data' => null]);
    $ok(['pid' => $q['pid']] + $p);
}
if ($caminho === '/product/productComments') {
    $c = $est['comentarios'][$q['pid'] ?? ''] ?? ['list' => [], 'total' => 0];
    $ok($c, 0);
}
if ($caminho === '/logistic/freightCalculate') {
    if (($corpo['endCountryCode'] ?? '') !== 'BR') $ok([]);
    if (($corpo['startCountryCode'] ?? '') === 'CN') $ok([['logisticName' => 'CJPacket Ordinary', 'logisticPrice' => (float) $est['frete'] + 5, 'logisticAging' => '10-20']]);
    if (($corpo['startCountryCode'] ?? '') !== 'BR') $ok([]);
    $ok([['logisticName' => 'CJ Expresso BR', 'logisticPrice' => (float) $est['frete'] + 3, 'logisticAging' => '2-4'],
         ['logisticName' => 'CJPacket BR', 'logisticPrice' => (float) $est['frete'], 'logisticAging' => '3-7']]);
}
if ($caminho === '/shopping/order/createOrderV2') {
    if ($est['modo_pedido'] === 'erro500') $fim(500, ['code' => 1600500, 'result' => false, 'message' => 'internal error', 'data' => null]);
    $num = (string) ($corpo['orderNumber'] ?? '');
    foreach ($est['pedidos'] as $p) if ($p['orderNumber'] === $num) $fim(200, ['code' => 1603002, 'result' => false, 'message' => 'The order number already exists', 'data' => null]);
    $id = 'CJ' . (count($est['pedidos']) + 1001);
    $est['pedidos'][$id] = ['orderId' => $id, 'orderNumber' => $num, 'orderStatus' => 'CREATED', 'trackNumber' => '', 'logisticName' => $corpo['logisticName'] ?? '', 'orderAmount' => '6.00', 'corpo' => $corpo];
    // resposta perdida: o pedido FOI criado, mas quem chamou só vê um erro (o caso que não pode virar pedido duplo)
    if ($est['modo_pedido'] === 'perde_resposta') { $est['modo_pedido'] = 'aceita'; $fim(502, ['message' => 'bad gateway']); }
    $ok(['orderId' => $id, 'orderNumber' => $num, 'orderAmount' => 6.0, 'orderStatus' => 'CREATED']);
}
if ($caminho === '/shopping/order/getOrderDetail') {
    $chave = (string) ($q['orderId'] ?? '');
    foreach ($est['pedidos'] as $p) if ($p['orderId'] === $chave || $p['orderNumber'] === $chave) { unset($p['corpo']); $p['orderNum'] = $p['orderNumber']; $ok($p); }
    $fim(200, ['code' => 1603001, 'result' => false, 'message' => 'order not found', 'data' => null]);
}
$fim(404, ['code' => 404, 'result' => false, 'message' => 'rota desconhecida na CJ falsa', 'data' => null]);
