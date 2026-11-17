<?php
declare(strict_types=1);

/**
 * COMÉRCIO AUTÔNOMO (Growth fase 6) — pedidos do Mart feitos pela Community.
 *
 * Regras de segurança do dinheiro:
 *   - NENHUMA cobrança automática: o pedido nasce "aguardando_pagamento" e só vira "pago" quando um ADMIN confirma
 *     o pagamento (confirmação financeira manual até o gateway ser ligado, fase 8). Sem pagamento confirmado, nada é enviado;
 *   - reembolso só de pedido pago, feito por admin, e devolve o estoque reservado;
 *   - o estoque reservado é contado a partir dos pedidos ativos (não é gravado no catálogo do Mart);
 *   - a reserva é feita com trava por produto (cg_estoque_trava + SELECT ... FOR UPDATE): pedidos simultâneos não passam do estoque;
 *   - pedido com a mesma chave do mesmo comprador devolve o mesmo pedido (repetir um clique não cobra duas vezes).
 *
 * Limite conhecido: o estoque base vem do Mart (campo estoque). Quando uma compra for feita pelo Mart original,
 * o estoque base dele diminui, e a Community reconhece isso. Mas o Mart mostra o estoque original sem descontar
 * os pedidos da Community até a integração do Mart (fase 8). Ver docs da fase 6.
 */

const CG_PEDIDO_ATIVOS = ['aguardando_pagamento', 'pago', 'enviado', 'concluido'];
const CG_PEDIDO_QTD_MAX = 10;

/** Limite de estoque para um produto/variação: variação da extensão quando existe, senão o estoque do Mart. */
function cg_estoque_limite(string $produtoId, ?string $variacaoId): ?int
{
    $ext = cg_mart_ext_ler()[$produtoId] ?? null;
    if ($ext && !empty($ext['variacoes'])) {
        if ($variacaoId === null) return null;
        foreach ($ext['variacoes'] as $v) if ($v['id'] === $variacaoId) return (int)$v['estoque'];
        return null;
    }
    $orig = cg_mart_original($produtoId);
    return $orig ? (int)($orig['estoque'] ?? 0) : null;
}

/** Unidades já reservadas por pedidos ativos (sem cancelados nem reembolsados). */
function cg_estoque_reservado(PDO $db, string $produtoId, ?string $variacaoId): int
{
    $sql = "SELECT COALESCE(SUM(quantidade),0) FROM cg_pedidos WHERE produto_id = ? AND estado IN ('aguardando_pagamento','pago','enviado','concluido')"
         . ($variacaoId === null ? ' AND variacao_id IS NULL' : ' AND variacao_id = ?');
    $st = $db->prepare($sql); $st->execute($variacaoId === null ? [$produtoId] : [$produtoId, $variacaoId]);
    return (int)$st->fetchColumn();
}

function cg_pedido_saida(array $p, CgPessoa $viewer): array
{
    return ['pedido_id' => $p['pedido_id'], 'produto_id' => $p['produto_id'], 'variacao_id' => $p['variacao_id'], 'quantidade' => (int)$p['quantidade'],
        'valor_usd' => (float)$p['valor_usd'], 'modelo_entrega' => $p['modelo_entrega'], 'estado' => $p['estado'],
        'comprador' => cg_pessoa_publica($p['comprador_slug']), 'pagamento_confirmado' => !empty($p['pagamento_ref']),
        'motivo' => $p['motivo'], 'criado_em' => $p['criado_em'], 'atualizado_em' => $p['atualizado_em'],
        'pode_cancelar' => $p['estado'] === 'aguardando_pagamento' && ($viewer->admin || $viewer->slug === $p['comprador_slug']),
        'pode_reembolsar' => $viewer->admin && in_array($p['estado'], ['pago', 'enviado', 'concluido'], true)];
}

function cg_pedido_ver_interno(string $id): ?array
{
    $st = cg_db()->prepare("SELECT * FROM cg_pedidos WHERE pedido_id = ?"); $st->execute([$id]); $r = $st->fetch();
    return $r ?: null;
}

/* ===================== AÇÕES ===================== */

function cg_acao_pedido_criar(CgPessoa $p, array $b): array
{
    cg_limite($p, 'pedido');
    $produto = (string)($b['produto_id'] ?? '');
    $orig = cg_mart_original($produto);
    if (!$orig) throw new CgErro('Produto não encontrado no Polaris Mart.', 'nao_encontrado', 404);
    if (($orig['tipo'] ?? 'interno') === 'afiliado') throw new CgErro('Este produto é de loja parceira: compre pelo link do parceiro.', 'afiliado_nao_comprado_aqui', 400);
    $chave = cg_texto($b['chave'] ?? null, 80, true, 'chave do pedido');
    if (!preg_match('/^[A-Za-z0-9_.:-]{8,80}$/', $chave)) throw new CgErro('Chave do pedido inválida.', 'chave_invalida');
    $qtd = filter_var($b['quantidade'] ?? 1, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => CG_PEDIDO_QTD_MAX]]);
    if ($qtd === false) throw new CgErro('Quantidade de 1 a ' . CG_PEDIDO_QTD_MAX . '.', 'quantidade_invalida');

    $db = cg_db();
    $ja = $db->prepare("SELECT * FROM cg_pedidos WHERE comprador_slug = ? AND chave = ?"); $ja->execute([$p->slug, $chave]); $existente = $ja->fetch();
    if ($existente) return ['ok' => true, 'pedido' => cg_pedido_saida($existente, $p), 'repetido' => true];

    $ext = cg_mart_ext_ler()[$produto] ?? null;
    $modelo = $ext['modelo_entrega'] ?? 'estoque';
    $variacao = null; $preco = (float)($orig['preco_dolar'] ?? 0);
    if ($ext && !empty($ext['variacoes'])) {
        $variacao = (string)($b['variacao_id'] ?? '');
        $achou = null; foreach ($ext['variacoes'] as $v) if ($v['id'] === $variacao) $achou = $v;
        if (!$achou) throw new CgErro('Escolha uma variação do produto.', 'variacao_obrigatoria', 400);
        $preco += (float)$achou['preco_adicional_usd'];
    }
    if ($modelo === 'dropshipping' && empty($ext['fornecedor']['ativo'])) throw new CgErro('Fornecedor indisponível para este produto.', 'sem_fornecedor', 409);
    $valor = round($preco * (int)$qtd, 2);

    // a linha de trava é criada em autocommit, fora da transação: assim o FOR UPDATE não disputa lock de inserção
    // (era essa disputa que causava deadlock entre pedidos simultâneos)
    $db->prepare("INSERT IGNORE INTO cg_estoque_trava (produto_id) VALUES (?)")->execute([$produto]);
    $id = cg_id('pd');
    for ($tentativa = 1; ; $tentativa++) {
        try {
            $db->beginTransaction();
            $db->prepare("SELECT produto_id FROM cg_estoque_trava WHERE produto_id = ? FOR UPDATE")->execute([$produto]);
            // com a trava na mão: se a mesma chave já entrou antes, devolve esse pedido (sem reavaliar o estoque)
            $ja->execute([$p->slug, $chave]); $corrida = $ja->fetch();
            if ($corrida) { $db->commit(); return ['ok' => true, 'pedido' => cg_pedido_saida($corrida, $p), 'repetido' => true]; }
            if ($modelo !== 'dropshipping') {
                $limite = cg_estoque_limite($produto, $variacao);
                $livre = ($limite ?? 0) - cg_estoque_reservado($db, $produto, $variacao);
                if ($limite === null || $qtd > $livre) {
                    $db->rollBack();
                    throw new CgErro($livre > 0 ? "Só restam $livre unidade(s) deste item." : 'Este item está sem estoque agora.', 'sem_estoque', 409);
                }
            }
            $db->prepare("INSERT INTO cg_pedidos (pedido_id, chave, comprador_slug, produto_id, variacao_id, quantidade, valor_usd, modelo_entrega) VALUES (?,?,?,?,?,?,?,?)")
               ->execute([$id, $chave, $p->slug, $produto, $variacao, (int)$qtd, $valor, $modelo]);
            $db->commit();
            break;
        } catch (CgErro $e) { throw $e; }
        catch (\PDOException $e) {
            if ($db->inTransaction()) $db->rollBack();
            // deadlock do InnoDB (40001): a transação foi desfeita sem efeito, então é seguro tentar de novo
            if ((string)$e->getCode() === '40001' && $tentativa < 4) continue;
            // mesma chave que escapou da checagem: a chave única perde e devolve o pedido que ganhou
            if (str_contains($e->getMessage(), 'uq_chave')) {
                $ja->execute([$p->slug, $chave]); $existente = $ja->fetch();
                if ($existente) return ['ok' => true, 'pedido' => cg_pedido_saida($existente, $p), 'repetido' => true];
            }
            throw $e;
        }
    }

    $pedido = cg_pedido_ver_interno($id);
    cg_auditar($p->slug, 'pedido_criar', 'pedido', $id, ['produto' => $produto, 'variacao' => $variacao, 'qtd' => $qtd]);
    cg_evento('commerce.order.created', $p->slug, 'pedido', $id, ['produto_id' => $produto, 'variacao_id' => $variacao, 'quantidade' => (int)$qtd, 'valor_usd' => $valor, 'modelo_entrega' => $modelo],
        "order.created:$id", 1, 'commerce');
    return ['ok' => true, 'pedido' => cg_pedido_saida($pedido, $p), 'repetido' => false];
}

function cg_acao_pedidos_listar(CgPessoa $p, array $b): array
{
    if ($p->admin && ($b['todos'] ?? false) === true) {
        $st = cg_db()->query("SELECT * FROM cg_pedidos ORDER BY criado_em DESC LIMIT 100");
    } else {
        $st = cg_db()->prepare("SELECT * FROM cg_pedidos WHERE comprador_slug = ? ORDER BY criado_em DESC LIMIT 100"); $st->execute([$p->slug]);
    }
    return ['ok' => true, 'pedidos' => array_map(fn($x) => cg_pedido_saida($x, $p), $st->fetchAll())];
}

function cg_acao_pedido_ver(CgPessoa $p, array $b): array
{
    $pe = cg_pedido_ver_interno((string)($b['pedido_id'] ?? ''));
    if (!$pe || (!$p->admin && $pe['comprador_slug'] !== $p->slug)) throw new CgErro('Pedido não encontrado.', 'nao_encontrado', 404);
    return ['ok' => true, 'pedido' => cg_pedido_saida($pe, $p)];
}

/** Cancela um pedido ainda não pago (comprador ou admin). Libera o estoque. */
function cg_acao_pedido_cancelar(CgPessoa $p, array $b): array
{
    $pe = cg_pedido_ver_interno((string)($b['pedido_id'] ?? ''));
    if (!$pe || (!$p->admin && $pe['comprador_slug'] !== $p->slug)) throw new CgErro('Pedido não encontrado.', 'nao_encontrado', 404);
    $st = cg_db()->prepare("UPDATE cg_pedidos SET estado = 'cancelado', motivo = ? WHERE pedido_id = ? AND estado = 'aguardando_pagamento'");
    $st->execute([cg_texto($b['motivo'] ?? 'Cancelado pelo comprador', 300, false, 'motivo') ?? 'Cancelado', $pe['pedido_id']]);
    if ($st->rowCount() === 0) throw new CgErro('Só dá para cancelar um pedido que ainda não foi pago.', 'estado_invalido', 409);
    cg_auditar($p->slug, 'pedido_cancelar', 'pedido', $pe['pedido_id']);
    return ['ok' => true, 'pedido' => cg_pedido_saida(cg_pedido_ver_interno($pe['pedido_id']), $p)];
}

/** Confirmação financeira manual (admin). Sem pagamento confirmado, o pedido não avança. */
function cg_acao_pedido_confirmar_pagamento(CgPessoa $p, array $b): array
{
    if (!$p->admin) throw new CgErro('Só o admin confirma pagamento.', 'sem_permissao', 403);
    // Trava do Mart com dinheiro real (desligada por padrão; ver polaris.php).
    if (!(defined('POLARIS_MART_DINHEIRO_REAL') && POLARIS_MART_DINHEIRO_REAL === true)) throw new CgErro('O Mart com dinheiro real está desligado nesta instalação.', 'mart_desligado', 503);
    $pe = cg_pedido_ver_interno((string)($b['pedido_id'] ?? '')); if (!$pe) throw new CgErro('Pedido não encontrado.', 'nao_encontrado', 404);
    $ref = cg_texto($b['pagamento_ref'] ?? null, 120, true, 'referência do pagamento');
    $db = cg_db();
    $db->beginTransaction();
    try {
        $st = $db->prepare("UPDATE cg_pedidos SET estado = 'pago', pagamento_ref = ? WHERE pedido_id = ? AND estado = 'aguardando_pagamento'");
        $st->execute([$ref, $pe['pedido_id']]);
        if ($st->rowCount() === 0) throw new CgErro('Este pedido não está aguardando pagamento.', 'estado_invalido', 409);
        cg_auditar($p->slug, 'pedido_pago', 'pedido', $pe['pedido_id'], ['referencia' => $ref]);
        cg_evento('commerce.order.paid', $p->slug, 'pedido', $pe['pedido_id'], ['valor_usd' => (float)$pe['valor_usd'], 'referencia' => $ref], "order.paid:{$pe['pedido_id']}", 1, 'commerce');
        // venda própria do Mart: receita 100% da plataforma (sem lojista terceiro no catálogo)
        cg_receita_apurar('mart_pedido', $pe['pedido_id'], 'plataforma', (float)$pe['valor_usd'], $p->slug, false);
        $db->commit();
    } catch (\Throwable $e) {
        if ($db->inTransaction()) $db->rollBack();
        throw $e;
    }
    return ['ok' => true, 'pedido' => cg_pedido_saida(cg_pedido_ver_interno($pe['pedido_id']), $p)];
}

/** Marca como enviado (admin). Vale para entrega própria e para dropshipping (o fornecedor envia). */
function cg_acao_pedido_enviar(CgPessoa $p, array $b): array
{
    if (!$p->admin) throw new CgErro('Só o admin marca envio.', 'sem_permissao', 403);
    $pe = cg_pedido_ver_interno((string)($b['pedido_id'] ?? '')); if (!$pe) throw new CgErro('Pedido não encontrado.', 'nao_encontrado', 404);
    $st = cg_db()->prepare("UPDATE cg_pedidos SET estado = 'enviado' WHERE pedido_id = ? AND estado = 'pago'");
    $st->execute([$pe['pedido_id']]);
    if ($st->rowCount() === 0) throw new CgErro('Só dá para enviar um pedido pago.', 'estado_invalido', 409);
    cg_auditar($p->slug, 'pedido_enviado', 'pedido', $pe['pedido_id']);
    return ['ok' => true, 'pedido' => cg_pedido_saida(cg_pedido_ver_interno($pe['pedido_id']), $p)];
}

/** Recebido pelo comprador: conclui. */
function cg_acao_pedido_concluir(CgPessoa $p, array $b): array
{
    $pe = cg_pedido_ver_interno((string)($b['pedido_id'] ?? ''));
    if (!$pe || (!$p->admin && $pe['comprador_slug'] !== $p->slug)) throw new CgErro('Pedido não encontrado.', 'nao_encontrado', 404);
    $st = cg_db()->prepare("UPDATE cg_pedidos SET estado = 'concluido' WHERE pedido_id = ? AND estado = 'enviado'");
    $st->execute([$pe['pedido_id']]);
    if ($st->rowCount() === 0) throw new CgErro('Só dá para concluir um pedido enviado.', 'estado_invalido', 409);
    cg_auditar($p->slug, 'pedido_concluido', 'pedido', $pe['pedido_id']);
    return ['ok' => true, 'pedido' => cg_pedido_saida(cg_pedido_ver_interno($pe['pedido_id']), $p)];
}

/** Reembolso (admin): só de pedido pago. Devolve o estoque (sai da reserva). */
function cg_acao_pedido_reembolsar(CgPessoa $p, array $b): array
{
    if (!$p->admin) throw new CgErro('Só o admin reembolsa.', 'sem_permissao', 403);
    $pe = cg_pedido_ver_interno((string)($b['pedido_id'] ?? '')); if (!$pe) throw new CgErro('Pedido não encontrado.', 'nao_encontrado', 404);
    $motivo = cg_texto($b['motivo'] ?? null, 300, true, 'motivo do reembolso');
    $db = cg_db();
    $db->beginTransaction();
    try {
        $st = $db->prepare("UPDATE cg_pedidos SET estado = 'reembolsado', motivo = ? WHERE pedido_id = ? AND estado IN ('pago','enviado','concluido')");
        $st->execute([$motivo, $pe['pedido_id']]);
        if ($st->rowCount() === 0) throw new CgErro('Só dá para reembolsar pedido pago.', 'estado_invalido', 409);
        cg_auditar($p->slug, 'pedido_reembolsado', 'pedido', $pe['pedido_id'], ['motivo' => $motivo]);
        cg_evento('commerce.order.refunded', $p->slug, 'pedido', $pe['pedido_id'], ['valor_usd' => (float)$pe['valor_usd'], 'motivo' => $motivo], "order.refunded:{$pe['pedido_id']}", 1, 'commerce');
        cg_receita_estornar('mart_pedido', $pe['pedido_id'], $p->slug);
        $db->commit();
    } catch (\Throwable $e) {
        if ($db->inTransaction()) $db->rollBack();
        throw $e;
    }
    return ['ok' => true, 'pedido' => cg_pedido_saida(cg_pedido_ver_interno($pe['pedido_id']), $p)];
}

/** Disponibilidade para a vitrine: estoque livre por produto/variação (sem expor pedidos de outras pessoas). */
function cg_acao_estoque_livre(CgPessoa $p, array $b): array
{
    $produto = (string)($b['produto_id'] ?? '');
    if (!cg_mart_original($produto)) throw new CgErro('Produto não encontrado no Polaris Mart.', 'nao_encontrado', 404);
    $ext = cg_mart_ext_ler()[$produto] ?? null;
    $db = cg_db(); $linhas = [];
    if ($ext && !empty($ext['variacoes'])) {
        foreach ($ext['variacoes'] as $v) $linhas[] = ['variacao_id' => $v['id'], 'livre' => max(0, (int)$v['estoque'] - cg_estoque_reservado($db, $produto, $v['id']))];
    } else {
        $linhas[] = ['variacao_id' => null, 'livre' => max(0, (cg_estoque_limite($produto, null) ?? 0) - cg_estoque_reservado($db, $produto, null))];
    }
    return ['ok' => true, 'produto_id' => $produto, 'livre' => $linhas];
}
