<?php
// ============================================================================
// revenue-bank.php — ponte ADITIVA entre o Polaris Bank e o Polaris Revenue Engine
// ============================================================================
// Aplicada em 18/11/2026 ao lado do polaris.php (public_html/api/). Não altera
// nenhuma linha existente: usa as funções da
// carteira que já existem no estado.php (polaris_usar_saldo_extra e
// polaris_adicionar_saldo_extra), que já travam o arquivo e escrevem o extrato
// com selo encadeado.
//
// Para que serve: a pessoa paga uma fatura de EMPRESA no Revenue Engine com o
// próprio saldo do Polaris Bank (em US$). O Revenue Engine é o livro da
// receita; aqui só sai (ou volta, no reembolso) saldo da pessoa — com a mesma
// external_reference do lado de lá, para conciliar linha a linha.
//
// Segurança:
//   - só servidor a servidor: cabeçalho X-Revenue-Assinatura = HMAC-SHA256 de
//     "{ts}.{corpo}" com POLARIS_REVENUE_SEGREDO (config.php, 32+ caracteres);
//     relógio com tolerância de 5 minutos; sem o segredo configurado, desligado;
//   - idempotente pela referência: repetir o mesmo débito devolve o mesmo
//     resultado e não debita duas vezes (trava própria em volta de
//     conferir-e-debitar, porque o extrato não tem índice único);
//   - estorno nunca devolve mais do que o débito original;
//   - carteira congelada pós-migração: responde "indisponivel", não debita;
//   - DÉBITO atrás de POLARIS_BANK_DINHEIRO_REAL (desligada por padrão), a
//     mesma trava do saque, da transferência e do resgate de pontos: pagar uma
//     fatura com o saldo é dinheiro saindo da carteira da pessoa. Consultar e
//     estornar continuam funcionando com a trava desligada — devolver o que já
//     foi debitado nunca pode depender de religar a trava.
// ============================================================================

$cfg = null;
foreach ([__DIR__ . '/../../polaris-secrets/config.php', __DIR__ . '/../../../polaris-secrets/config.php'] as $c) {
    if (file_exists($c)) { $cfg = $c; break; }
}
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
function rb_sair($codigo, $dados) { http_response_code($codigo); echo json_encode($dados, JSON_UNESCAPED_UNICODE); exit; }
if ($cfg === null) rb_sair(500, ['ok' => false, 'erro' => 'configuracao']);
require_once $cfg;
if (!defined('POLARIS_SECRETS_DIR')) define('POLARIS_SECRETS_DIR', dirname($cfg));
require_once __DIR__ . '/estado.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') rb_sair(405, ['ok' => false, 'erro' => 'metodo']);
$segredo = defined('POLARIS_REVENUE_SEGREDO') ? (string) POLARIS_REVENUE_SEGREDO : '';
if (strlen($segredo) < 32) rb_sair(503, ['ok' => false, 'erro' => 'ponte_desligada']);

$corpo = file_get_contents('php://input', false, null, 0, 16385);
if ($corpo === false || strlen($corpo) > 16384) rb_sair(413, ['ok' => false, 'erro' => 'corpo']);
$ts = $_SERVER['HTTP_X_REVENUE_TS'] ?? '';
$ass = strtolower($_SERVER['HTTP_X_REVENUE_ASSINATURA'] ?? '');
if (!preg_match('/^[0-9]{10}$/', $ts) || abs(time() - (int) $ts) > 300 || !preg_match('/^[0-9a-f]{64}$/', $ass)
    || !hash_equals(hash_hmac('sha256', $ts . '.' . $corpo, $segredo), $ass)) {
    rb_sair(401, ['ok' => false, 'erro' => 'assinatura']);
}
$p = json_decode($corpo, true);
if (!is_array($p)) rb_sair(400, ['ok' => false, 'erro' => 'json']);

$acao = (string) ($p['acao'] ?? '');
$slug = (string) ($p['pessoa'] ?? '');
$ref = (string) ($p['referencia'] ?? '');
if (!preg_match('/^[a-zA-Z0-9_.-]{1,80}$/', $slug)) rb_sair(400, ['ok' => false, 'erro' => 'pessoa']);
if (!preg_match('/^rv[a-z-]*:[0-9a-f-]{36}(:[0-9a-f-]{36})?$/', $ref)) rb_sair(400, ['ok' => false, 'erro' => 'referencia']);
$valor = isset($p['valor_usd']) ? (string) $p['valor_usd'] : '0';
if (!preg_match('/^[0-9]{1,7}(\.[0-9]{1,4})?$/', $valor)) rb_sair(400, ['ok' => false, 'erro' => 'valor']);
$valor = round((float) $valor, 4);

/** Lançamentos APROVADOS do Revenue Engine desta pessoa com a referência (ou prefixo) dada. */
function rb_lancamentos($slug, $ref, $prefixo = false) {
    $out = [];
    foreach (polaris_extrato_ler(['usuario_id' => $slug, 'status' => 'APROVADO', 'limite' => 5000]) as $l) {
        $r = (string) ($l['external_reference'] ?? '');
        if (($l['origem'] ?? '') !== 'revenue_engine') continue;
        if ($prefixo ? strpos($r, $ref) === 0 : $r === $ref) $out[] = $l;
    }
    return $out;
}
// trava da ponte: conferir a referência e debitar/creditar acontecem juntos
$trava = @fopen(POLARIS_SECRETS_DIR . '/revenue-bank.lock', 'c');
if (!$trava || !flock($trava, LOCK_EX)) rb_sair(503, ['ok' => false, 'erro' => 'trava']);

if ($acao === 'consultar') {
    $d = rb_lancamentos($slug, $ref);
    $deb = null; foreach ($d as $l) if (($l['tipo'] ?? '') === 'SAIDA') $deb = $l;
    $est = 0.0; foreach (rb_lancamentos($slug, 'rv-estorno:' . substr($ref, 3) . ':', true) as $l) $est += (float) $l['valor'];
    rb_sair(200, ['ok' => true, 'estado' => $deb ? 'aprovado' : 'inexistente', 'valor_usd' => $deb ? (float) $deb['valor'] : 0, 'estornado_usd' => round($est, 4), 'id' => $deb['id'] ?? null]);
}

if ($acao === 'debitar') {
    if (!(defined('POLARIS_BANK_DINHEIRO_REAL') && POLARIS_BANK_DINHEIRO_REAL === true)) {
        rb_sair(503, ['ok' => false, 'erro' => 'bank_desligado', 'motivo' => 'Pagar com o saldo do Bank está desligado nesta instalação.']);
    }
    if ($valor <= 0) rb_sair(400, ['ok' => false, 'erro' => 'valor']);
    if (strpos($ref, 'rv:') !== 0) rb_sair(400, ['ok' => false, 'erro' => 'referencia']);
    foreach (rb_lancamentos($slug, $ref) as $l) {
        if (($l['tipo'] ?? '') === 'SAIDA') {
            if (abs((float) $l['valor'] - $valor) > 0.00005) rb_sair(409, ['ok' => false, 'erro' => 'referencia_com_outro_valor']);
            rb_sair(200, ['ok' => true, 'estado' => 'aprovado', 'id' => $l['id'] ?? null, 'repetido' => true]);
        }
    }
    if (polaris_estado_congelado(polaris_arquivo_saldos())) rb_sair(200, ['ok' => true, 'estado' => 'indisponivel', 'motivo' => 'carteira congelada pós-migração']);
    $desc = mb_substr((string) ($p['descricao'] ?? 'Pagamento Revenue Engine'), 0, 140);
    $ok = polaris_usar_saldo_extra($slug, $valor, $desc, $ref, 'revenue_engine');
    if (!$ok) rb_sair(200, ['ok' => true, 'estado' => 'recusado', 'motivo' => 'saldo_insuficiente']);
    $l = rb_lancamentos($slug, $ref);
    rb_sair(200, ['ok' => true, 'estado' => 'aprovado', 'id' => $l ? ($l[0]['id'] ?? null) : null]);
}

if ($acao === 'estornar') {
    // referencia = "rv-estorno:{cobranca}:{reembolso}"; o débito original é "rv:{cobranca}"
    if (!preg_match('/^rv-estorno:([0-9a-f-]{36}):[0-9a-f-]{36}$/', $ref, $m)) rb_sair(400, ['ok' => false, 'erro' => 'referencia']);
    if ($valor <= 0) rb_sair(400, ['ok' => false, 'erro' => 'valor']);
    foreach (rb_lancamentos($slug, $ref) as $l) if (($l['tipo'] ?? '') === 'ENTRADA') rb_sair(200, ['ok' => true, 'estado' => 'concluido', 'id' => $l['id'] ?? null, 'repetido' => true]);
    $deb = null; foreach (rb_lancamentos($slug, 'rv:' . $m[1]) as $l) if (($l['tipo'] ?? '') === 'SAIDA') $deb = $l;
    if (!$deb) rb_sair(409, ['ok' => false, 'erro' => 'debito_inexistente']);
    $ja = 0.0; foreach (rb_lancamentos($slug, 'rv-estorno:' . $m[1] . ':', true) as $l) $ja += (float) $l['valor'];
    if ($ja + $valor > (float) $deb['valor'] + 0.00005) rb_sair(409, ['ok' => false, 'erro' => 'estorno_maior_que_debito']);
    if (polaris_estado_congelado(polaris_arquivo_saldos())) rb_sair(200, ['ok' => true, 'estado' => 'indisponivel']);
    $novo = polaris_adicionar_saldo_extra($slug, $valor, 'Reembolso Revenue Engine', $ref, 'revenue_engine');
    if ($novo === null) rb_sair(200, ['ok' => true, 'estado' => 'falhou', 'motivo' => 'falha ao gravar']);
    $l = rb_lancamentos($slug, $ref);
    rb_sair(200, ['ok' => true, 'estado' => 'concluido', 'id' => $l ? ($l[0]['id'] ?? null) : null]);
}
rb_sair(400, ['ok' => false, 'erro' => 'acao']);
