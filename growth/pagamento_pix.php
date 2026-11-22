<?php
declare(strict_types=1);

/**
 * PIX DO PEDIDO (Growth fase 6c, 22/11/2026) — o comprador paga o pedido do Mart com Pix do Mercado Pago, em reais.
 *
 * O pedido é em dólar (o Mart inteiro é); a cobrança é em reais pela COTACAO_USD_BRL e o valor em reais fica
 * CONGELADO na cobrança (cg_pedido_pix). O pedido só vira "pago" quando o pagamento, CONSULTADO na API do Mercado
 * Pago (nunca o corpo de uma notificação), está aprovado, em reais e no valor exato da cobrança. A confirmação
 * chega por três caminhos — webhook, a própria tela perguntando e a conciliação do cron — e é idempotente: o mesmo
 * pagamento nunca paga duas vezes.
 *
 * Pagamento que chega para um pedido que já não espera pagamento (cancelado, pago por outro meio) ou com valor
 * diferente NÃO muda o pedido: vai para "revisão" e o admin devolve pelo painel do Mercado Pago.
 *
 * Trava: POLARIS_MART_PIX_ATIVO (desligada por padrão) e o Mercado Pago configurado (MERCADOPAGO_ACCESS_TOKEN).
 */

const CG_PIX_PREFIXO = 'cgped:';
const CG_PIX_REUSO_HORAS = 20;   // cobrança pendente mais nova que isso é devolvida de novo (repetir o clique não cria outra)

function cg_cotacao(): float
{
    $c = defined('COTACAO_USD_BRL') ? (float) COTACAO_USD_BRL : 5.10;
    return $c > 0 ? $c : 5.10;
}

/** Centavos de real a partir de dólares, pela cotação do Mart. */
function cg_brl_centavos(float $usd, ?float $cotacao = null): int { return (int) round($usd * ($cotacao ?? cg_cotacao()) * 100); }

function cg_pix_carregar_mp(): bool
{
    if (function_exists('polaris_mp_criar_cobranca_pix')) return true;
    if (!defined('POLARIS_CONECTORES_SO_FUNCOES')) define('POLARIS_CONECTORES_SO_FUNCOES', true);
    foreach ([__DIR__ . '/../conectores.php', __DIR__ . '/../api/conectores.php'] as $arq) {
        if (is_file($arq)) { require_once $arq; break; }
    }
    return function_exists('polaris_mp_criar_cobranca_pix');
}

function cg_pix_ligado(): bool
{
    return defined('POLARIS_MART_PIX_ATIVO') && POLARIS_MART_PIX_ATIVO === true
        && defined('MERCADOPAGO_ACCESS_TOKEN') && trim((string) MERCADOPAGO_ACCESS_TOKEN) !== '' && !str_starts_with((string) MERCADOPAGO_ACCESS_TOKEN, 'COLE_');
}

/** A tabela da migração 009 existe? Sem ela, o Pix do pedido simplesmente não aparece. */
function cg_pix_instalado(PDO $db): bool
{
    static $sim = null;
    if ($sim === null) {
        try { $db->query("SELECT 1 FROM cg_pedido_pix LIMIT 1"); $sim = true; } catch (\PDOException $e) { $sim = false; }
    }
    return $sim;
}

function cg_pix_do_pedido(PDO $db, string $pedidoId): ?array
{
    if (!cg_pix_instalado($db)) return null;
    $st = $db->prepare("SELECT * FROM cg_pedido_pix WHERE pedido_id = ? ORDER BY id DESC LIMIT 1");
    $st->execute([$pedidoId]);
    $r = $st->fetch(); return $r ?: null;
}

/** O que a tela mostra da cobrança (sem nada além do que o próprio comprador recebeu). */
function cg_pix_saida(array $c): array
{
    return ['estado' => $c['estado'], 'valor_brl' => (int) $c['valor_centavos_brl'] / 100, 'cotacao' => (float) $c['cotacao'],
            'copia_e_cola' => $c['estado'] === 'pendente' ? $c['qr_code'] : null,
            'qr_base64' => $c['estado'] === 'pendente' ? $c['qr_base64'] : null, 'expira_em' => $c['expira_em'], 'criado_em' => $c['criado_em']];
}

/** O comprador pede o Pix do próprio pedido. Repetir o pedido devolve a MESMA cobrança enquanto ela valer. */
function cg_acao_pedido_pix(CgPessoa $p, array $b): array
{
    if (!cg_pix_ligado()) throw new CgErro('Pagar com Pix ainda não está ligado nesta loja. A equipe confirma o pagamento.', 'pix_desligado', 503);
    $db = cg_db();
    if (!cg_pix_instalado($db)) throw new CgErro('Pagar com Pix ainda não está disponível.', 'pix_desligado', 503);
    cg_limite($p, 'pedido');
    $pe = cg_pedido_ver_interno((string) ($b['pedido_id'] ?? ''));
    if (!$pe || $pe['comprador_slug'] !== $p->slug) throw new CgErro('Pedido não encontrado.', 'nao_encontrado', 404);
    if ($pe['estado'] !== 'aguardando_pagamento') throw new CgErro('Este pedido não está aguardando pagamento.', 'estado_invalido', 409);
    if ($pe['modelo_entrega'] === 'dropshipping' && function_exists('cg_drop_vinculo') && cg_drop_vinculo($db, (string) $pe['produto_id'], $pe['variacao_id'] !== null ? (string) $pe['variacao_id'] : null)
        && !cg_drop_entrega($db, (string) $pe['pedido_id'])) {
        throw new CgErro('Informe o endereço de entrega antes de pagar.', 'entrega_obrigatoria', 409);
    }
    $cot = cg_cotacao();
    $centavos = cg_brl_centavos((float) $pe['valor_usd'], $cot);
    if ($centavos < 100) throw new CgErro('Valor mínimo para Pix é R$ 1,00.', 'valor_baixo', 409);

    $atual = cg_pix_do_pedido($db, (string) $pe['pedido_id']);
    if ($atual && $atual['estado'] === 'pendente' && strtotime($atual['criado_em'] . ' UTC') > time() - CG_PIX_REUSO_HORAS * 3600) {
        return ['ok' => true, 'pix' => cg_pix_saida($atual), 'repetido' => true];
    }
    if (!cg_pix_carregar_mp()) throw new CgErro('Mercado Pago indisponível agora.', 'mp_indisponivel', 503);
    // a cobrança anterior (vencida) deixa de valer aqui; se ela ainda for paga, vai para revisão
    if ($atual && $atual['estado'] === 'pendente') $db->prepare("UPDATE cg_pedido_pix SET estado = 'expirado' WHERE id = ?")->execute([$atual['id']]);

    $ref = CG_PIX_PREFIXO . $pe['pedido_id'] . ':' . bin2hex(random_bytes(4));
    $nome = (string) (cg_mart_catalogo()[$pe['produto_id']]['nome'] ?? 'Pedido');
    $email = filter_var($p->email, FILTER_VALIDATE_EMAIL) ? $p->email : 'contatostarspolaris@gmail.com';
    $cob = polaris_mp_criar_cobranca_pix($ref, $centavos / 100, mb_substr('Polaris Mart: ' . $nome, 0, 120), $email);
    if (empty($cob['ok']) || empty($cob['payment_id'])) {
        error_log('[pedido-pix] ' . ($cob['erro'] ?? 'sem resposta') . ' pedido ' . $pe['pedido_id']);
        throw new CgErro('Não consegui gerar o Pix agora. Tente de novo em instantes.', 'mp_recusou', 502);
    }
    $db->prepare("INSERT INTO cg_pedido_pix (pedido_id, referencia, payment_id, valor_centavos_brl, cotacao, qr_code, qr_base64, expira_em) VALUES (?,?,?,?,?,?,?,?)")
       ->execute([$pe['pedido_id'], $ref, (string) $cob['payment_id'], $centavos, $cot, (string) $cob['qr_code_copia_cola'], $cob['qr_code_base64'] ?? null, $cob['expira_em'] ?? null]);
    cg_auditar($p->slug, 'pedido_pix_gerado', 'pedido', (string) $pe['pedido_id'], ['payment_id' => (string) $cob['payment_id'], 'valor_brl' => $centavos / 100]);
    return ['ok' => true, 'pix' => cg_pix_saida(cg_pix_do_pedido($db, (string) $pe['pedido_id'])), 'repetido' => false];
}

/**
 * Leva um pagamento JÁ CONSULTADO na API do Mercado Pago ao pedido. Usado pelo webhook, pela tela e pelo cron.
 * @return array{acao:string, motivo?:string, pedido_id?:string}
 *   acao: 'pago' | 'duplicado' | 'ignorado' (não é de pedido / ainda não aprovado) | 'expirado' | 'revisao'
 */
function cg_pix_confirmar(array $pg): array
{
    $ref = (string) ($pg['external_reference'] ?? '');
    if (!str_starts_with($ref, CG_PIX_PREFIXO)) return ['acao' => 'ignorado', 'motivo' => 'não é Pix de pedido'];
    $db = cg_db();
    $st = $db->prepare("SELECT * FROM cg_pedido_pix WHERE payment_id = ? AND referencia = ?");
    $st->execute([(string) ($pg['id'] ?? ''), $ref]);
    $c = $st->fetch();
    // só pagamento de cobrança que NÓS geramos (id e referência batendo) mexe em pedido
    if (!$c) return ['acao' => 'ignorado', 'motivo' => 'cobrança desconhecida'];
    $status = (string) ($pg['status'] ?? '');
    if (in_array($status, ['rejected', 'cancelled', 'expired', 'refunded', 'charged_back'], true)) {
        $db->prepare("UPDATE cg_pedido_pix SET estado = 'expirado' WHERE id = ? AND estado = 'pendente'")->execute([$c['id']]);
        return ['acao' => 'expirado', 'pedido_id' => $c['pedido_id']];
    }
    if ($status !== 'approved') return ['acao' => 'ignorado', 'motivo' => 'pagamento ainda não aprovado', 'pedido_id' => $c['pedido_id']];
    if ($c['estado'] === 'pago') return ['acao' => 'duplicado', 'pedido_id' => $c['pedido_id']];
    if ($c['estado'] === 'revisao') return ['acao' => 'revisao', 'motivo' => (string) $c['motivo'], 'pedido_id' => $c['pedido_id']];

    $pagoCentavos = (int) round(((float) ($pg['transaction_amount'] ?? 0)) * 100);
    $revisao = function (string $motivo) use ($db, $c): array {
        $db->prepare("UPDATE cg_pedido_pix SET estado = 'revisao', motivo = ? WHERE id = ?")->execute([$motivo, $c['id']]);
        cg_auditar('mercadopago', 'pedido_pix_revisao', 'pedido', (string) $c['pedido_id'], ['payment_id' => $c['payment_id'], 'motivo' => $motivo]);
        error_log('[pedido-pix] REVISÃO pedido ' . $c['pedido_id'] . ' pagamento ' . $c['payment_id'] . ': ' . $motivo);
        return ['acao' => 'revisao', 'motivo' => $motivo, 'pedido_id' => $c['pedido_id']];
    };
    if ((string) ($pg['currency_id'] ?? 'BRL') !== 'BRL') return $revisao('pagamento fora de reais');
    if ($pagoCentavos !== (int) $c['valor_centavos_brl']) return $revisao('valor pago (R$ ' . number_format($pagoCentavos / 100, 2, ',', '.') . ') diferente da cobrança (R$ ' . number_format((int) $c['valor_centavos_brl'] / 100, 2, ',', '.') . ')');

    $db->beginTransaction();
    try {
        $sp = $db->prepare("SELECT * FROM cg_pedidos WHERE pedido_id = ? FOR UPDATE"); $sp->execute([$c['pedido_id']]); $pe = $sp->fetch();
        $sc = $db->prepare("SELECT estado FROM cg_pedido_pix WHERE id = ? FOR UPDATE"); $sc->execute([$c['id']]);
        if ($sc->fetchColumn() === 'pago') { $db->commit(); return ['acao' => 'duplicado', 'pedido_id' => $c['pedido_id']]; }
        if (!$pe || $pe['estado'] !== 'aguardando_pagamento') {
            $db->rollBack();
            return $revisao($pe ? 'pago com o pedido ' . $pe['estado'] . ': devolva pelo Mercado Pago' : 'pedido não existe mais: devolva pelo Mercado Pago');
        }
        $refPag = 'pix:' . $c['payment_id'];
        $db->prepare("UPDATE cg_pedidos SET estado = 'pago', pagamento_ref = ? WHERE pedido_id = ?")->execute([$refPag, $pe['pedido_id']]);
        $db->prepare("UPDATE cg_pedido_pix SET estado = 'pago', motivo = NULL WHERE id = ?")->execute([$c['id']]);
        $db->prepare("UPDATE cg_pedido_pix SET estado = 'cancelado' WHERE pedido_id = ? AND id <> ? AND estado = 'pendente'")->execute([$pe['pedido_id'], $c['id']]);
        cg_auditar('mercadopago', 'pedido_pago_pix', 'pedido', (string) $pe['pedido_id'], ['payment_id' => $c['payment_id'], 'valor_brl' => $pagoCentavos / 100, 'valor_usd' => (float) $pe['valor_usd']]);
        cg_evento('commerce.order.paid', (string) $pe['comprador_slug'], 'pedido', (string) $pe['pedido_id'], ['valor_usd' => (float) $pe['valor_usd'], 'referencia' => $refPag, 'valor_brl' => $pagoCentavos / 100],
            "order.paid:{$pe['pedido_id']}", 1, 'commerce');
        cg_receita_apurar('mart_pedido', (string) $pe['pedido_id'], 'plataforma', (float) $pe['valor_usd'], (string) $pe['comprador_slug'], false);
        // dropshipping do hub: fila de envio na MESMA transação do pagamento
        if (function_exists('cg_drop_enfileirar') && function_exists('cg_drop_instalado') && cg_drop_instalado($db)) cg_drop_enfileirar($db, $pe);
        $db->commit();
    } catch (\Throwable $e) {
        if ($db->inTransaction()) $db->rollBack();
        throw $e;
    }
    cg_notificar((string) $pe['comprador_slug'], 'pedido_pago', 'mercadopago', 'pedido', (string) $pe['pedido_id']);
    return ['acao' => 'pago', 'pedido_id' => $pe['pedido_id']];
}

/** A tela pergunta: "já pagou?". Consulta o Mercado Pago (não espera o webhook) e leva o resultado ao pedido. */
function cg_acao_pedido_pix_status(CgPessoa $p, array $b): array
{
    $db = cg_db();
    $pe = cg_pedido_ver_interno((string) ($b['pedido_id'] ?? ''));
    if (!$pe || ($pe['comprador_slug'] !== $p->slug && !$p->admin)) throw new CgErro('Pedido não encontrado.', 'nao_encontrado', 404);
    $c = cg_pix_do_pedido($db, (string) $pe['pedido_id']);
    if (!$c) return ['ok' => true, 'pix' => null, 'estado_pedido' => $pe['estado']];
    if ($c['estado'] === 'pendente' && cg_pix_ligado() && cg_pix_carregar_mp() && function_exists('polaris_mp_buscar_pagamento')) {
        $pg = polaris_mp_buscar_pagamento((string) $c['payment_id']);
        if (is_array($pg) && !empty($pg['id'])) cg_pix_confirmar($pg);
        $c = cg_pix_do_pedido($db, (string) $pe['pedido_id']);
    }
    return ['ok' => true, 'pix' => cg_pix_saida($c), 'estado_pedido' => cg_pedido_ver_interno((string) $pe['pedido_id'])['estado']];
}

/** Admin: pagamentos Pix que chegaram e não puderam pagar o pedido (devolver pelo Mercado Pago). */
function cg_acao_pedido_pix_revisao(CgPessoa $p, array $b): array
{
    if (!$p->admin) throw new CgErro('Só o admin vê os Pix em revisão.', 'sem_permissao', 403);
    $db = cg_db();
    if (!cg_pix_instalado($db)) return ['ok' => true, 'itens' => []];
    if (!empty($b['resolver_id'])) {
        $st = $db->prepare("UPDATE cg_pedido_pix SET estado = 'cancelado', motivo = CONCAT(IFNULL(motivo,''), ' · resolvido por ', ?) WHERE id = ? AND estado = 'revisao'");
        $st->execute([$p->slug, (int) $b['resolver_id']]);
        if ($st->rowCount() === 0) throw new CgErro('Este Pix não está em revisão.', 'estado_invalido', 409);
        cg_auditar($p->slug, 'pedido_pix_revisao_resolvida', 'pix', (string) (int) $b['resolver_id']);
    }
    $rows = $db->query("SELECT id, pedido_id, payment_id, valor_centavos_brl, motivo, atualizado_em FROM cg_pedido_pix WHERE estado = 'revisao' ORDER BY id DESC LIMIT 100")->fetchAll();
    return ['ok' => true, 'itens' => array_map(fn($r) => ['id' => (int) $r['id'], 'pedido_id' => $r['pedido_id'], 'payment_id' => $r['payment_id'],
        'valor_brl' => (int) $r['valor_centavos_brl'] / 100, 'motivo' => $r['motivo'], 'quando' => $r['atualizado_em']], $rows)];
}

/** Para o webhook e o cron (fora do roteador do Growth): carrega o módulo e confirma. null = não deu para carregar. */
function cg_pix_confirmar_de_fora(array $pg): ?array
{
    try { return cg_pix_confirmar($pg); }
    catch (\Throwable $e) { error_log('[pedido-pix] confirmar ' . ($pg['id'] ?? '?') . ': ' . $e->getMessage()); return null; }
}
