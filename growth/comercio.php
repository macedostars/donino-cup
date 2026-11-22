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

/**
 * Trava compartilhada com o Mart original: o mesmo arquivo (produtos.json) que polaris_mart_reservar_estoque trava.
 * Pedido da Community sem variação e o Mart disputam a MESMA prateleira; com uma trava só, um enxerga o que o outro
 * acabou de reservar e nenhum vende a mesma unidade duas vezes. Devolve o recurso travado (ou null sem catálogo).
 */
function cg_trava_mart()
{
    $arq = defined('PRODUTOS_FILE') ? PRODUTOS_FILE : (defined('POLARIS_SECRETS_DIR') ? POLARIS_SECRETS_DIR . '/produtos.json' : '');
    if ($arq === '' || !is_file($arq)) return null;
    $fp = @fopen($arq, 'r');
    if (!$fp || !flock($fp, LOCK_EX)) { if ($fp) fclose($fp); throw new CgErro('Não consegui conferir o estoque agora. Tente de novo.', 'estoque_ocupado', 503); }
    return $fp;
}
function cg_destravar_mart($fp): void { if ($fp) { flock($fp, LOCK_UN); fclose($fp); } }
/** Estoque do Mart lido AGORA do arquivo travado (o cg_mart_catalogo guarda a leitura do começo do pedido). */
function cg_estoque_mart_fresco($fp, string $produtoId): ?int
{
    rewind($fp); $cat = json_decode((string)stream_get_contents($fp), true);
    $p = is_array($cat) ? ($cat[$produtoId] ?? null) : null;
    if (!is_array($p) || (isset($p['ativo']) && !$p['ativo'])) return null;
    return (int)($p['estoque'] ?? 0);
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
    $nomeProduto = (string)(cg_mart_catalogo()[$p['produto_id']]['nome'] ?? $p['produto_id']);
    return ['pedido_id' => $p['pedido_id'], 'produto_id' => $p['produto_id'], 'produto_nome' => $nomeProduto, 'variacao_id' => $p['variacao_id'], 'quantidade' => (int)$p['quantidade'],
        'valor_usd' => (float)$p['valor_usd'], 'modelo_entrega' => $p['modelo_entrega'], 'estado' => $p['estado'],
        'comprador' => cg_pessoa_publica($p['comprador_slug']), 'pagamento_confirmado' => !empty($p['pagamento_ref']),
        'motivo' => $p['motivo'], 'criado_em' => $p['criado_em'], 'atualizado_em' => $p['atualizado_em'],
        'pode_cancelar' => $p['estado'] === 'aguardando_pagamento' && ($viewer->admin || $viewer->slug === $p['comprador_slug']),
        'pode_reembolsar' => $viewer->admin && in_array($p['estado'], ['pago', 'enviado', 'concluido'], true),
        'pago_com' => str_starts_with((string)$p['pagamento_ref'], 'saldo:') ? 'saldo' : (str_starts_with((string)$p['pagamento_ref'], 'pix:') ? 'pix' : (!empty($p['pagamento_ref']) ? 'confirmacao_admin' : null)),
        'pode_pagar_saldo' => $p['estado'] === 'aguardando_pagamento' && $viewer->slug === $p['comprador_slug'] && cg_pagar_saldo_ligado(),
        // em reais: o valor da cobrança Pix quando existe (congelado), senão a conversão pela cotação de agora
        'valor_brl' => cg_pedido_valor_brl($p),
        'pode_pagar_pix' => $p['estado'] === 'aguardando_pagamento' && $viewer->slug === $p['comprador_slug'] && function_exists('cg_pix_ligado') && cg_pix_ligado() && cg_pix_instalado(cg_db()),
        'pix' => (function_exists('cg_pix_do_pedido') && ($px = cg_pix_do_pedido(cg_db(), (string)$p['pedido_id'])) && ($viewer->slug === $p['comprador_slug'] || $viewer->admin)) ? cg_pix_saida($px) : null,
        'envio' => ($p['modelo_entrega'] === 'dropshipping' && function_exists('cg_drop_envio_do_pedido')) ? cg_drop_envio_do_pedido(cg_db(), (string)$p['pedido_id']) : null];
}

function cg_pedido_valor_brl(array $p): float
{
    if (function_exists('cg_pix_do_pedido') && ($px = cg_pix_do_pedido(cg_db(), (string)$p['pedido_id'])) && in_array($px['estado'], ['pendente', 'pago'], true)) return (int)$px['valor_centavos_brl'] / 100;
    $cot = function_exists('cg_cotacao') ? cg_cotacao() : (defined('COTACAO_USD_BRL') ? (float)COTACAO_USD_BRL : 5.10);
    return round((float)$p['valor_usd'] * $cot, 2);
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
    // produto do hub de fornecedores (dropshipping.php): o fornecedor envia direto, então o endereço vem já no pedido
    // e o estoque conferido é o do fornecedor no Brasil (sincronizado)
    $entrega = null;
    if ($modelo === 'dropshipping' && function_exists('cg_drop_vinculo') && ($vinc = cg_drop_vinculo(cg_db(), $produto, $variacao))) {
        $entrega = cg_drop_validar_entrega($b['entrega'] ?? null);
        $est = cg_db()->prepare("SELECT stock_quantity FROM drop_hub_variants WHERE hub_product_id = ? AND external_sku_id = ?");
        $est->execute([$vinc['hub_product_id'], $vinc['external_sku_id']]);
        if ((int)$est->fetchColumn() < $qtd) throw new CgErro('O fornecedor está sem estoque suficiente deste item agora.', 'sem_estoque', 409);
    }
    $valor = round($preco * (int)$qtd, 2);

    // a linha de trava é criada em autocommit, fora da transação: assim o FOR UPDATE não disputa lock de inserção
    // (era essa disputa que causava deadlock entre pedidos simultâneos)
    $db->prepare("INSERT IGNORE INTO cg_estoque_trava (produto_id) VALUES (?)")->execute([$produto]);
    $id = cg_id('pd');
    // produto sem variação e com estoque próprio: a reserva disputa a prateleira do Mart → trava do Mart por fora
    $travaMart = ($modelo !== 'dropshipping' && $variacao === null) ? cg_trava_mart() : null;
    try {
    for ($tentativa = 1; ; $tentativa++) {
        try {
            $db->beginTransaction();
            $db->prepare("SELECT produto_id FROM cg_estoque_trava WHERE produto_id = ? FOR UPDATE")->execute([$produto]);
            // com a trava na mão: se a mesma chave já entrou antes, devolve esse pedido (sem reavaliar o estoque)
            $ja->execute([$p->slug, $chave]); $corrida = $ja->fetch();
            if ($corrida) { $db->commit(); return ['ok' => true, 'pedido' => cg_pedido_saida($corrida, $p), 'repetido' => true]; }
            if ($modelo !== 'dropshipping') {
                $limite = $travaMart ? cg_estoque_mart_fresco($travaMart, $produto) : cg_estoque_limite($produto, $variacao);
                $livre = ($limite ?? 0) - cg_estoque_reservado($db, $produto, $variacao);
                if ($limite === null || $qtd > $livre) {
                    $db->rollBack();
                    throw new CgErro($livre > 0 ? "Só restam $livre unidade(s) deste item." : 'Este item está sem estoque agora.', 'sem_estoque', 409);
                }
            }
            $db->prepare("INSERT INTO cg_pedidos (pedido_id, chave, comprador_slug, produto_id, variacao_id, quantidade, valor_usd, modelo_entrega) VALUES (?,?,?,?,?,?,?,?)")
               ->execute([$id, $chave, $p->slug, $produto, $variacao, (int)$qtd, $valor, $modelo]);
            if ($entrega !== null) cg_drop_gravar_entrega($db, $id, $entrega);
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
    } finally { cg_destravar_mart($travaMart); }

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
    // pedido não pago e cancelado: o endereço não tem mais uso
    if (function_exists('cg_drop_instalado') && cg_drop_instalado(cg_db())) cg_db()->prepare("DELETE FROM cg_pedido_entrega WHERE pedido_id = ?")->execute([$pe['pedido_id']]);
    // Pix em aberto deixa de valer; se ainda for pago, vai para revisão (o admin devolve pelo Mercado Pago)
    if (function_exists('cg_pix_instalado') && cg_pix_instalado(cg_db())) cg_db()->prepare("UPDATE cg_pedido_pix SET estado = 'cancelado' WHERE pedido_id = ? AND estado = 'pendente'")->execute([$pe['pedido_id']]);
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
        // dropshipping do hub: entra na fila de envio ao fornecedor na MESMA transação (pago e enfileirado juntos)
        if (function_exists('cg_drop_enfileirar')) cg_drop_enfileirar($db, $pe);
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
        // pago com saldo: o dinheiro volta sozinho para a carteira de quem comprou (antes do commit: se não voltar,
        // o pedido continua pago e o admin tenta de novo). Devolver nunca depende da trava de dinheiro real.
        $devolvido = str_starts_with((string)$pe['pagamento_ref'], 'saldo:') ? cg_devolver_saldo($pe) : 0.0;
        $avisoFornecedor = (function_exists('cg_drop_instalado') && cg_drop_instalado($db)) ? cg_drop_cancelar_fila($db, (string)$pe['pedido_id']) : null;
        $db->commit();
    } catch (\Throwable $e) {
        if ($db->inTransaction()) $db->rollBack();
        throw $e;
    }
    return ['ok' => true, 'pedido' => cg_pedido_saida(cg_pedido_ver_interno($pe['pedido_id']), $p), 'devolvido_saldo_usd' => $devolvido, 'aviso_fornecedor' => $avisoFornecedor];
}

/* ===================== PAGAR COM O SALDO DO POLARIS BANK ===================== */

/** Mesma trava da compra no Mart original: pagar com saldo é dinheiro real saindo da carteira. */
function cg_pagar_saldo_ligado(): bool
{
    return defined('POLARIS_MART_DINHEIRO_REAL') && POLARIS_MART_DINHEIRO_REAL === true && function_exists('polaris_usar_saldo_extra');
}

/** Soma dos lançamentos APROVADOS desta pessoa com a referência exata, por tipo (SAIDA/ENTRADA), no extrato selado. */
function cg_saldo_soma(string $slug, string $ref, string $tipo): float
{
    if (!function_exists('polaris_extrato_ler')) return 0.0;
    $s = 0.0;
    foreach (polaris_extrato_ler(['usuario_id' => $slug, 'external_reference' => $ref, 'status' => 'APROVADO', 'tipo' => $tipo, 'limite' => 5000]) as $l) $s += (float)$l['valor'];
    return round($s, 4);
}
/** Quanto do pedido está pago com saldo agora: débitos menos o que foi desfeito ou devolvido. */
function cg_saldo_liquido_pedido(string $slug, string $id): float
{
    return round(cg_saldo_soma($slug, "cg-pedido:$id", 'SAIDA') - cg_saldo_soma($slug, "cg-pedido-desfeito:$id", 'ENTRADA')
        - cg_saldo_soma($slug, "cg-pedido-estorno:$id", 'ENTRADA'), 4);
}

/**
 * O comprador paga o próprio pedido com o saldo do Polaris Bank (US$, a mesma moeda do pedido). Com o pedido travado
 * no banco (FOR UPDATE), confere quanto já saiu da carteira para ele — repetir o clique ou duas abas não debitam duas
 * vezes — e debita o que falta. Se gravar o pedido falhar depois do débito, o débito é desfeito na hora.
 */
function cg_acao_pedido_pagar_saldo(CgPessoa $p, array $b): array
{
    if (!cg_pagar_saldo_ligado()) throw new CgErro('Pagar com o saldo está desligado nesta instalação. O pedido continua aguardando e a equipe confirma o pagamento.', 'mart_desligado', 503);
    $id = (string)($b['pedido_id'] ?? '');
    $db = cg_db();
    $db->beginTransaction();
    $debitouAgora = 0.0;
    try {
        $st = $db->prepare("SELECT * FROM cg_pedidos WHERE pedido_id = ? FOR UPDATE"); $st->execute([$id]); $pe = $st->fetch();
        if (!$pe || $pe['comprador_slug'] !== $p->slug) throw new CgErro('Pedido não encontrado.', 'nao_encontrado', 404);
        if ($pe['estado'] !== 'aguardando_pagamento') {
            if (str_starts_with((string)$pe['pagamento_ref'], 'saldo:')) { $db->commit(); return ['ok' => true, 'pedido' => cg_pedido_saida($pe, $p), 'repetido' => true]; }
            throw new CgErro('Este pedido não está aguardando pagamento.', 'estado_invalido', 409);
        }
        $valor = round((float)$pe['valor_usd'], 2);
        $falta = round($valor - cg_saldo_liquido_pedido($p->slug, $id), 4);
        if ($falta > 0) {
            if (function_exists('polaris_estado_congelado') && function_exists('polaris_arquivo_saldos') && polaris_estado_congelado(polaris_arquivo_saldos()))
                throw new CgErro('A carteira está em manutenção agora. Tente de novo mais tarde.', 'carteira_congelada', 503);
            if (!polaris_usar_saldo_extra($p->slug, $falta, "Pedido $id na Community", "cg-pedido:$id", 'community_commerce'))
                throw new CgErro('Saldo insuficiente para pagar este pedido.', 'saldo_insuficiente', 409);
            $debitouAgora = $falta;
        }
        $db->prepare("UPDATE cg_pedidos SET estado = 'pago', pagamento_ref = ? WHERE pedido_id = ?")->execute(["saldo:cg-pedido:$id", $id]);
        cg_auditar($p->slug, 'pedido_pago_saldo', 'pedido', $id, ['valor_usd' => $valor]);
        cg_evento('commerce.order.paid', $p->slug, 'pedido', $id, ['valor_usd' => $valor, 'referencia' => "saldo:cg-pedido:$id"], "order.paid:$id", 1, 'commerce');
        cg_receita_apurar('mart_pedido', $id, 'plataforma', $valor, $p->slug, false);
        if (function_exists('cg_drop_enfileirar')) cg_drop_enfileirar($db, $pe);
        $db->commit();
    } catch (\Throwable $e) {
        if ($db->inTransaction()) $db->rollBack();
        if ($debitouAgora > 0) polaris_adicionar_saldo_extra($p->slug, $debitouAgora, "Pagamento desfeito: pedido $id", "cg-pedido-desfeito:$id", 'community_commerce');
        throw $e;
    }
    return ['ok' => true, 'pedido' => cg_pedido_saida(cg_pedido_ver_interno($id), $p), 'repetido' => false];
}

/** Reembolso de pedido pago com saldo: devolve à carteira o que ainda está pago (idempotente pela referência). */
function cg_devolver_saldo(array $pe): float
{
    $id = $pe['pedido_id']; $slug = $pe['comprador_slug'];
    $liquido = cg_saldo_liquido_pedido($slug, $id);
    if ($liquido <= 0) return 0.0;
    if (!function_exists('polaris_adicionar_saldo_extra') || polaris_adicionar_saldo_extra($slug, $liquido, "Reembolso do pedido $id", "cg-pedido-estorno:$id", 'community_commerce') === null)
        throw new CgErro('Não consegui devolver o saldo agora. O pedido continua pago; tente de novo.', 'devolucao_falhou', 503);
    return $liquido;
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
