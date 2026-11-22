<?php
/**
 * conciliar-mercadopago.php — caca o pagamento que o webhook perdeu.
 *
 * POR QUE ISTO PRECISA EXISTIR
 * O webhook e a unica coisa que credita dinheiro, e ele depende de uma
 * requisicao HTTP chegar da MercadoPago ate a HostGator. Essa requisicao pode
 * nao chegar: o servidor estava reiniciando, a rede piscou, o PHP estourou
 * memoria, o Apache devolveu 500 por meio segundo. A MercadoPago tenta de
 * novo algumas vezes e depois desiste.
 *
 * Quando isso acontece, o cliente pagou, o dinheiro esta na conta do dono, e
 * o saldo dele nao subiu. Ele nao tem como saber por que, e o sistema nao tem
 * como descobrir sozinho — porque tudo que o sistema sabe sobre pagamentos
 * veio, justamente, do webhook que nao chegou.
 *
 * Esta rotina inverte a direcao: em vez de esperar, ela PERGUNTA.
 *
 * AS TRES TRAVAS CONTRA CREDITAR DUAS VEZES
 *   1. o extrato: ja existe linha ENTRADA com external_reference = id do
 *      pagamento? Entao ja foi.
 *   2. polaris_mp_ja_processado_ou_marca(): a MESMA trava que o webhook usa.
 *      Ela marca de forma atomica — se o webhook chegar no mesmo segundo,
 *      um dos dois ve 'duplicado' e para.
 *   3. ensaio por padrao: sem --aplicar nao credita nada.
 *
 * E a regra de QUANTO creditar nao e copiada daqui: e polaris_mp_credito_usd(),
 * em estado.php, a mesma que o webhook chama.
 *
 * CRON sugerido (a cada 30 min, no cPanel):
 *   cd /home/USUARIO/public_html/api && \
 *     php ferramentas/conciliar-mercadopago.php --aplicar >> \
 *     ../polaris-secrets/conciliacao.log 2>&1
 *
 * Uso: php ferramentas/conciliar-mercadopago.php [--aplicar] [--dias=N]
 */

if (PHP_SAPI !== 'cli') {
    header('HTTP/1.1 403 Forbidden');
    echo "Este script so roda por linha de comando. Ele credita dinheiro.\n";
    exit(1);
}

require_once __DIR__ . '/../estado.php';

$raiz = dirname(__DIR__);
foreach ([$raiz . '/../polaris-secrets/config.php', $raiz . '/../../polaris-secrets/config.php', $raiz . '/config.php'] as $tentativa) {
    if (is_file($tentativa)) { require_once $tentativa; break; }
}
if (!defined('POLARIS_SECRETS_DIR')) {
    fwrite(STDERR, "Nao achei o config.php. A conciliacao precisa do token da MercadoPago.\n");
    exit(1);
}
if (!defined('MERCADOPAGO_ACCESS_TOKEN') || MERCADOPAGO_ACCESS_TOKEN === '') {
    fwrite(STDERR, "MERCADOPAGO_ACCESS_TOKEN esta vazio no config.php. Sem ele nao da pra perguntar nada.\n");
    exit(1);
}
if (!defined('FUNDO_INFRA_PERCENTUAL')) {
    define('FUNDO_INFRA_PERCENTUAL', 0.30);
}
foreach ([$raiz . '/conectores.php', $raiz . '/api/conectores.php'] as $conectaArq) {
    if ((!function_exists('polaris_atualizar_plano_usuario') || !function_exists('polaris_fundo_infra_reservar')) && is_file($conectaArq)) {
        if (!defined('POLARIS_CONECTORES_SO_FUNCOES')) {
            define('POLARIS_CONECTORES_SO_FUNCOES', true);
        }
        require_once $conectaArq;
        break;
    }
}

$aplicar = in_array('--aplicar', $argv, true);
$dias = 3;
foreach ($argv as $a) { if (preg_match('/^--dias=(\d+)$/', $a, $m)) $dias = max(1, min(60, (int) $m[1])); }

$fim    = time();
$inicio = $fim - ($dias * 86400);

function conciliar_log($msg) {
    echo '[' . gmdate('Y-m-d H:i:s') . '] ' . $msg . "\n";
}

// A busca. /v1/payments/search pagina de 50 em 50; sem o laco, uma janela
// movimentada perderia exatamente os pagamentos mais antigos dela — que sao
// os mais provaveis de ja terem perdido o webhook.
function buscar_pagamentos_aprovados($inicioTs, $fimTs) {
    $todos = [];
    $offset = 0;
    do {
        $params = http_build_query([
            'sort' => 'date_created', 'criteria' => 'desc',
            'range' => 'date_created',
            'begin_date' => gmdate('Y-m-d\TH:i:s.000\Z', $inicioTs),
            'end_date'   => gmdate('Y-m-d\TH:i:s.000\Z', $fimTs),
            'status' => 'approved',
            'limit' => 50, 'offset' => $offset,
        ]);
        // O endereco sai de uma constante para o teste poder apontar para uma
        // MercadoPago de mentira em 127.0.0.1. Em producao a constante nao
        // existe e o valor e o oficial — nao ha caminho em que um config mal
        // preenchido mande os pagamentos para outro lugar.
        $base = defined('MERCADOPAGO_API_BASE') && MERCADOPAGO_API_BASE !== ''
            ? rtrim(MERCADOPAGO_API_BASE, '/') : 'https://api.mercadopago.com';
        $ch = curl_init($base . '/v1/payments/search?' . $params);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HTTPHEADER => ['Authorization: Bearer ' . MERCADOPAGO_ACCESS_TOKEN],
            CURLOPT_TIMEOUT => 45,
        ]);
        $corpo = curl_exec($ch);
        $http  = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $erroRede = curl_error($ch);
        curl_close($ch);

        if ($corpo === false) {
            conciliar_log("ERRO de rede na busca: {$erroRede}. Nada foi creditado.");
            return null;
        }
        if ($http !== 200) {
            // 401 aqui quer dizer token errado, e nesse caso PARAR e avisar e
            // o unico caminho certo: seguir em silencio faria a conciliacao
            // nunca mais achar nada e ninguem perceber.
            conciliar_log("A MercadoPago respondeu HTTP {$http} na busca. Nada foi creditado.");
            conciliar_log(substr((string) $corpo, 0, 300));
            return null;
        }
        $r = json_decode($corpo, true);
        $lote = $r['results'] ?? [];
        $todos = array_merge($todos, $lote);
        $offset += 50;
        $total = (int) ($r['paging']['total'] ?? 0);
    } while (count($lote) === 50 && $offset < $total && $offset < 1000);

    return $todos;
}

conciliar_log("Conciliacao MercadoPago — janela de {$dias} dia(s), modo " . ($aplicar ? 'APLICANDO' : 'ENSAIO'));

$pagamentos = buscar_pagamentos_aprovados($inicio, $fim);
if ($pagamentos === null) exit(4);

conciliar_log('Pagamentos aprovados na janela: ' . count($pagamentos));

$faltando = 0; $creditados = 0; $revisao = 0; $jaOk = 0;

foreach ($pagamentos as $p) {
    $id = (string) ($p['id'] ?? '');
    if ($id === '') continue;

    // Pix de pedido do Mart ("cgped:..."): paga o pedido da Community, com a mesma regra do webhook.
    if (strncmp((string) ($p['external_reference'] ?? ''), 'cgped:', 6) === 0) {
        if (!$aplicar) { $faltando++; conciliar_log("  PEDIDO {$id}: Pix de pedido aprovado (ensaio: nada aplicado)"); continue; }
        $px = function_exists('polaris_pedido_pix_confirmar') ? polaris_pedido_pix_confirmar($p) : null;
        if ($px === null) { conciliar_log("  PARADO {$id}: Pix de pedido sem acesso ao modulo ou ao banco. Tento na proxima rodada."); continue; }
        if ($px['acao'] === 'pago') { $creditados++; $faltando++; }
        elseif ($px['acao'] === 'duplicado') { $jaOk++; }
        elseif ($px['acao'] === 'revisao') { $revisao++; }
        conciliar_log("  PEDIDO {$id}: Pix de pedido " . $px['acao'] . (isset($px['motivo']) ? ' (' . $px['motivo'] . ')' : ''));
        continue;
    }

    // Deposito do Polaris Bank ("pbank:..."): vai para o ledger em reais, com a mesma regra do webhook.
    // O credito e idempotente pelo id do pagamento, entao rodar junto com o webhook nao duplica.
    if (strncmp((string) ($p['external_reference'] ?? ''), 'pbank:', 6) === 0) {
        $bkLedger = function_exists('polaris_bank_ledger_mp') ? polaris_bank_ledger_mp() : null;
        if ($bkLedger === null) {
            conciliar_log("  PARADO {$id}: deposito do Bank sem acesso ao banco de dados. Tento na proxima rodada.");
            continue;
        }
        $bkTeto = (defined('MERCADOPAGO_VALOR_MAXIMO_AUTOMATICO') && MERCADOPAGO_VALOR_MAXIMO_AUTOMATICO > 0) ? (float) MERCADOPAGO_VALOR_MAXIMO_AUTOMATICO : 500.0;
        try {
            $bk = \Polaris\Bank\DepositoPixMercadoPago::creditar($bkLedger, $p, $bkTeto);
        } catch (\Throwable $e) {
            conciliar_log("  ERRO   {$id}: deposito do Bank nao creditado: " . $e->getMessage());
            continue;
        }
        if ($bk['acao'] === 'creditado') { $creditados++; $faltando++; }
        elseif ($bk['acao'] === 'duplicado') { $jaOk++; }
        elseif ($bk['acao'] === 'revisao') { $revisao++; }
        conciliar_log("  BANK   {$id}: deposito " . $bk['acao'] . (isset($bk['motivo']) ? ' (' . $bk['motivo'] . ')' : ''));
        continue;
    }

    // TRAVA 1 — o extrato. A pergunta direta: este pagamento ja virou
    // dinheiro na carteira de alguem?
    $linhas = polaris_extrato_ler(['external_reference' => $id, 'tipo' => 'ENTRADA', 'limite' => 5]);
    $jaCreditado = false;
    foreach ($linhas as $l) { if ($l['status'] === 'APROVADO') $jaCreditado = true; }
    if ($jaCreditado) { $jaOk++; continue; }

    $faltando++;

    // De onde sai o dono do pagamento. A MercadoPago devolve o que mandamos
    // na criacao da cobranca: external_reference no formato "slug|plano".
    $ref = (string) ($p['external_reference'] ?? '');
    $partes = explode(':', $ref, 2);
    $slug  = trim($partes[0] ?? '');
    $plano = trim($partes[1] ?? '');
    $valor = (float) ($p['transaction_amount'] ?? 0);

    if ($slug === '') {
        conciliar_log("  PARADO {$id}: sem external_reference — nao da pra saber de quem e. Vai para revisao.");
        $revisao++;
        continue;
    }

    // A MESMA regra do webhook, chamada e nao copiada.
    $decisao = polaris_mp_credito_usd($plano, $valor);
    if (!$decisao['ok']) {
        conciliar_log("  PARADO {$id} ({$slug}, R\$ " . number_format($valor, 2, ',', '.') . "): {$decisao['motivo']}. Vai para revisao.");
        $revisao++;
        if ($aplicar) {
            polaris_json_transacao(POLARIS_SECRETS_DIR . '/pagamentos-pendentes-revisao.json',
                function ($pend) use ($id, $slug, $plano, $valor, $decisao) {
                    foreach ($pend as $pExistente) {
                        if ((string) ($pExistente['payment_id'] ?? '') === (string) $id) {
                            return [null, false];
                        }
                    }
                    $pend[] = ['payment_id' => $id, 'slug' => $slug, 'plano' => $plano,
                               'valor' => $valor, 'motivo' => $decisao['motivo'],
                               'achado_por' => 'conciliacao', 'ts' => time()];
                    return [$pend, true];
                }, false);
        }
        continue;
    }

    if (!$aplicar) {
        conciliar_log("  FALTA  {$id} ({$slug}): creditaria US$ " . number_format($decisao['usd'], 4, '.', '') .
                      " (R\$ " . number_format($valor, 2, ',', '.') . ", {$decisao['tipo']})");
        continue;
    }

    // TRAVA 2 — a mesma marcacao atomica do webhook. Se o webhook estiver
    // processando este pagamento agora, um dos dois le 'duplicado' e para.
    $marca = polaris_mp_ja_processado_ou_marca($id);
    if ($marca === 'duplicado') {
        conciliar_log("  PULOU  {$id}: o webhook marcou antes. Sem credito duplo.");
        continue;
    }
    if ($marca === 'erro') {
        conciliar_log("  PARADO {$id}: nao consegui confirmar a marcacao. Nao creditei — tento na proxima rodada.");
        continue;
    }

    $novoSaldo = polaris_adicionar_saldo_extra(
        $slug, $decisao['usd'],
        ($decisao['tipo'] === 'recarga' ? 'Recarga Pix via MP'
            : ($decisao['tipo'] === 'plano' ? "Pagamento do plano {$plano} (sem credito de uso)" : 'Pagamento MercadoPago')) . ' (conciliacao)',
        $id,
        'conciliacao-mercadopago'
    );
    if ($novoSaldo === null) {
        if (function_exists('polaris_mp_desmarcar_processado')) {
            polaris_mp_desmarcar_processado($id);
        }
        conciliar_log("  ERRO   {$id}: a gravacao do saldo falhou. O extrato tem a linha RECUSADO.");
        continue;
    }

    if ($plano && strpos($plano, 'saldo:') !== 0 && function_exists('polaris_atualizar_plano_usuario')) {
        polaris_atualizar_plano_usuario($slug, $plano);
    }

    $valorReservadoFundo = round($valor * FUNDO_INFRA_PERCENTUAL, 2);
    if (function_exists('polaris_fundo_infra_reservar')) {
        polaris_fundo_infra_reservar($valorReservadoFundo);
    } else {
        polaris_json_transacao(POLARIS_SECRETS_DIR . '/fundo-infra.json', function ($d) use ($valorReservadoFundo) {
            $d = is_array($d) ? $d : [];
            $d['disponivel'] = round(($d['disponivel'] ?? 0) + $valorReservadoFundo, 2);
            return [$d, true];
        }, false);
    }

    $creditados++;
    conciliar_log("  CREDITOU {$id} -> {$slug}: US$ " . number_format($decisao['usd'], 4, '.', '') .
                  ". Saldo agora US$ " . number_format((float) $novoSaldo, 4, '.', ''));
    if (function_exists('polaris_registrar_auditoria')) {
        polaris_registrar_auditoria('conciliacao-mercadopago', 'pagamento_recuperado',
            "Pagamento {$id} de '{$slug}' estava aprovado na MercadoPago e nao tinha entrado no extrato. " .
            "Creditado US$ " . number_format($decisao['usd'], 2, ',', '.') . ' pela conciliacao.', 'sistema');
    }
}

conciliar_log('---');
conciliar_log("Ja estavam no extrato: {$jaOk}");
conciliar_log("Faltavam:              {$faltando}");
conciliar_log("Creditados agora:      {$creditados}");
conciliar_log("Para revisao manual:   {$revisao}");

if (!$aplicar && $faltando > 0) {
    conciliar_log('ENSAIO: nada foi creditado. Rode com --aplicar para valer.');
}

// Codigo de saida diferente de zero quando sobrou coisa para humano olhar:
// e o que faz o cron do cPanel mandar e-mail em vez de sumir com o aviso.
exit($revisao > 0 ? 7 : 0);
