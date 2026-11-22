<?php
// Mercado Pago de mentira para tests/saque_pix_mp_test.sh (php -S ... tests/mp_falso_bank.php).
// Guarda o estado em MP_FALSO_DIR/estado.json e cada pedido em MP_FALSO_DIR/pedidos.jsonl.
// Imita o que a documentação de Payouts e de Pagamentos descreve; o que se testa é a NOSSA decisão.
//   POST /v1/payouts                      cria o lote; mesma X-Idempotency-Key => mesmo lote (não cria outro)
//                                         produção (X-enforce-signature: true): confere X-signature (Ed25519 do corpo)
//   GET  /v1/payouts/{p}/transactions/{t} status da transação, controlado por estado.tx[t]
//   POST /v1/payments                     cria a cobrança Pix (pendente)
//   GET  /v1/payments/{id}                devolve o pagamento como está em estado.pagamentos
//   GET  /v1/payments/search              os aprovados (para a conciliação)
$dir = getenv('MP_FALSO_DIR') ?: __DIR__;
$arq = $dir . '/estado.json';
$fp = fopen($arq, 'c+');
flock($fp, LOCK_EX);
$est = json_decode(stream_get_contents($fp) ?: '{}', true) ?: [];
$est += ['payout_modo' => 'aceita', 'lotes' => [], 'tx' => [], 'pagamentos' => [], 'pub' => '', 'seq' => 9000];

$metodo = $_SERVER['REQUEST_METHOD'];
$caminho = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
$corpo = file_get_contents('php://input');
$h = function ($n) { $k = 'HTTP_' . strtoupper(str_replace('-', '_', $n)); return $_SERVER[$k] ?? ''; };
file_put_contents($dir . '/pedidos.jsonl', json_encode([
    'm' => $metodo, 'p' => $caminho, 'idem' => $h('X-Idempotency-Key'), 'assin' => $h('X-signature'),
    'forca' => $h('X-enforce-signature'), 'teste' => $h('X-test-token'), 'auth' => $h('Authorization') !== '', 'corpo' => $corpo,
]) . "\n", FILE_APPEND);

$resp = function ($codigo, $dados) use ($fp, &$est) {
    ftruncate($fp, 0); rewind($fp); fwrite($fp, json_encode($est)); flock($fp, LOCK_UN); fclose($fp);
    http_response_code($codigo); header('Content-Type: application/json'); echo json_encode($dados); exit;
};

if ($metodo === 'POST' && $caminho === '/v1/payouts') {
    if ($est['payout_modo'] === 'erro500') $resp(500, ['message' => 'internal error']);
    if ($est['payout_modo'] === 'recusa') $resp(400, ['message' => 'invalid pix key', 'error' => 'bad_request']);
    if ($h('X-enforce-signature') === 'true') {
        $sig = base64_decode($h('X-signature'), true);
        $pub = base64_decode((string) $est['pub'], true);
        if ($sig === false || $pub === false || strlen($sig) !== 64 || !sodium_crypto_sign_verify_detached($sig, $corpo, $pub)) {
            $resp(400, ['message' => 'invalid signature', 'error' => 'invalid_signature']);
        }
    }
    $idem = $h('X-Idempotency-Key');
    if (!isset($est['lotes'][$idem])) {
        $d = json_decode($corpo, true);
        $n = count($est['lotes']) + 1;
        $est['lotes'][$idem] = ['id' => 'POP' . $n, 'tid' => 'TOP' . $n, 'ref' => $d['external_reference'] ?? '', 'valor' => $d['transactions'][0]['amount']['value'] ?? null];
        $est['tx']['TOP' . $n] = ['approved', ''];
    }
    $l = $est['lotes'][$idem];
    $resp(202, ['id' => $l['id'], 'external_reference' => $l['ref'], 'status' => 'created',
        'transactions' => [['id' => $l['tid'], 'amount' => ['currency' => 'BRL', 'value' => $l['valor']], 'external_reference' => $l['ref']]]]);
}
if ($metodo === 'GET' && preg_match('#^/v1/payouts/([^/]+)/transactions/([^/]+)$#', $caminho, $m)) {
    $s = $est['tx'][$m[2]] ?? null;
    if ($s === null) $resp(404, ['message' => 'not found']);
    $resp(200, ['id' => $m[2], 'status' => $s[0], 'status_detail' => $s[1]]);
}
if ($metodo === 'POST' && $caminho === '/v1/payments') {
    $d = json_decode($corpo, true);
    $id = (string) (++$est['seq']);
    $est['pagamentos'][$id] = ['id' => (int) $id, 'status' => 'pending', 'transaction_amount' => (float) $d['transaction_amount'],
        'currency_id' => 'BRL', 'external_reference' => (string) $d['external_reference']];
    $resp(201, ['id' => (int) $id, 'status' => 'pending', 'date_of_expiration' => '2026-11-20T00:00:00-03:00',
        'point_of_interaction' => ['transaction_data' => ['qr_code' => '00020126PIXFALSO' . $id, 'qr_code_base64' => base64_encode('qr' . $id)]]]);
}
if ($metodo === 'GET' && $caminho === '/v1/payments/search') {   // a conciliação: só os aprovados
    $ap = array_values(array_filter($est['pagamentos'], fn($x) => ($x['status'] ?? '') === 'approved'));
    $resp(200, ['results' => $ap, 'paging' => ['total' => count($ap), 'limit' => 50, 'offset' => 0]]);
}
if ($metodo === 'GET' && preg_match('#^/v1/payments/(\d+)$#', $caminho, $m)) {
    $p = $est['pagamentos'][$m[1]] ?? null;
    $p === null ? $resp(404, ['message' => 'not found']) : $resp(200, $p);
}
$resp(404, ['message' => 'rota desconhecida no MP falso']);
