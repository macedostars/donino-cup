<?php
declare(strict_types=1);

/**
 * CRIADORES (Growth fase 7) — assinatura mensal e gorjeta para criadores da Community.
 *
 * Regras de dinheiro (as mesmas do comércio):
 *   - nada é cobrado sozinho: assinatura e gorjeta nascem "aguardando_pagamento" e só viram confirmadas com confirmação de ADMIN;
 *   - a comissão da plataforma é o parâmetro sugerido em receita.php (CG_COMISSAO), ainda não confirmado pelo dono;
 *   - os ganhos mostram só valores CONFIRMADOS: o criador nunca vê dinheiro que não entrou;
 *   - o criador não vê quem assina nem quem dá gorjeta (só valor e mensagem); o assinante vê a própria assinatura;
 *   - ninguém assina nem dá gorjeta para si mesmo; criança já é barrada em cg_pessoa_atual.
 * O Bank não é debitado aqui: a gorjeta pelo saldo do Bank depende de autorização financeira e da fase 8.
 */

const CG_GORJETA_MIN = 1.0;
const CG_GORJETA_MAX = 500.0;
const CG_ASSINATURA_MIN = 1.0;
const CG_ASSINATURA_MAX = 99.99;

function cg_valor_usd($v, float $min, float $max, string $campo): float
{
    $n = filter_var($v, FILTER_VALIDATE_FLOAT);
    if ($n === false || $n < $min || $n > $max) {
        throw new CgErro(sprintf('%s entre %.2f e %.2f.', ucfirst($campo), $min, $max), 'valor_invalido');
    }
    return round((float)$n, 2);
}

function cg_criador_ativo(string $slug): ?array
{
    $st = cg_db()->prepare("SELECT * FROM cg_criadores WHERE criador_slug = ? AND ativo = 1");
    $st->execute([$slug]);
    $r = $st->fetch();
    return $r ?: null;
}

function cg_criador_saida(array $c, CgPessoa $viewer): array
{
    $minha = null;
    if ($viewer->slug !== $c['criador_slug']) {
        $st = cg_db()->prepare("SELECT estado FROM cg_assinaturas_criador WHERE assinante_slug = ? AND criador_slug = ?");
        $st->execute([$viewer->slug, $c['criador_slug']]);
        $minha = $st->fetchColumn() ?: null;
    }
    return ['criador' => cg_pessoa_publica($c['criador_slug']), 'nome_exibicao' => $c['nome_exibicao'], 'descricao' => $c['descricao'],
        'preco_assinatura_usd' => (float)$c['preco_assinatura_usd'], 'ativo' => (bool)$c['ativo'], 'minha_assinatura' => $minha];
}

function cg_assinatura_ver_interno(string $id): ?array
{
    $st = cg_db()->prepare("SELECT * FROM cg_assinaturas_criador WHERE assinatura_id = ?");
    $st->execute([$id]);
    $r = $st->fetch();
    return $r ?: null;
}

function cg_assinatura_saida(array $a, CgPessoa $viewer): array
{
    $eDona = $viewer->admin || $viewer->slug === $a['assinante_slug'];
    return ['assinatura_id' => $a['assinatura_id'], 'criador' => cg_pessoa_publica($a['criador_slug']),
        'assinante' => $eDona ? cg_pessoa_publica($a['assinante_slug']) : null,
        'estado' => $a['estado'], 'valor_usd' => (float)$a['valor_usd'], 'pagamento_confirmado' => !empty($a['pagamento_ref']),
        'pode_cancelar' => $eDona && in_array($a['estado'], ['aguardando_pagamento', 'ativa'], true),
        'criado_em' => $a['criado_em'], 'atualizado_em' => $a['atualizado_em']];
}

function cg_gorjeta_ver_interno(string $id): ?array
{
    $st = cg_db()->prepare("SELECT * FROM cg_gorjetas WHERE gorjeta_id = ?");
    $st->execute([$id]);
    $r = $st->fetch();
    return $r ?: null;
}

/** O criador vê valor e mensagem, nunca quem enviou. O remetente e o admin veem o remetente. */
function cg_gorjeta_saida(array $g, CgPessoa $viewer): array
{
    $eRemetente = $viewer->admin || $viewer->slug === $g['remetente_slug'];
    return ['gorjeta_id' => $g['gorjeta_id'], 'criador' => cg_pessoa_publica($g['criador_slug']),
        'remetente' => $eRemetente ? cg_pessoa_publica($g['remetente_slug']) : null,
        'valor_usd' => (float)$g['valor_usd'], 'mensagem' => $g['mensagem'], 'estado' => $g['estado'],
        'pagamento_confirmado' => !empty($g['pagamento_ref']),
        'pode_cancelar' => $eRemetente && $g['estado'] === 'aguardando_pagamento',
        'criado_em' => $g['criado_em']];
}

/* ===================== AÇÕES: CRIADOR ===================== */

/** Liga, ajusta ou desliga o próprio perfil de criador. Desligar só bloqueia novas assinaturas e gorjetas. */
function cg_acao_criador_ativar(CgPessoa $p, array $b): array
{
    cg_limite($p, 'criador');
    $nome = cg_texto($b['nome_exibicao'] ?? null, 60, true, 'nome de exibição');
    $desc = cg_texto($b['descricao'] ?? null, 300, false, 'descrição');
    $preco = cg_valor_usd($b['preco_assinatura_usd'] ?? null, CG_ASSINATURA_MIN, CG_ASSINATURA_MAX, 'preço da assinatura');
    $ativo = ($b['ativo'] ?? true) !== false;
    cg_db()->prepare("INSERT INTO cg_criadores (criador_slug, nome_exibicao, descricao, preco_assinatura_usd, ativo) VALUES (?,?,?,?,?)
        ON DUPLICATE KEY UPDATE nome_exibicao = VALUES(nome_exibicao), descricao = VALUES(descricao),
        preco_assinatura_usd = VALUES(preco_assinatura_usd), ativo = VALUES(ativo)")
       ->execute([$p->slug, $nome, $desc, $preco, $ativo ? 1 : 0]);
    cg_auditar($p->slug, 'criador_ativar', 'criador', $p->slug, ['ativo' => $ativo, 'preco_usd' => $preco]);
    $st = cg_db()->prepare("SELECT * FROM cg_criadores WHERE criador_slug = ?");
    $st->execute([$p->slug]);
    return ['ok' => true, 'criador' => cg_criador_saida($st->fetch(), $p)];
}

function cg_acao_criador_ver(CgPessoa $p, array $b): array
{
    $slug = (string)($b['slug'] ?? $p->slug);
    $st = cg_db()->prepare("SELECT * FROM cg_criadores WHERE criador_slug = ?");
    $st->execute([$slug]);
    $c = $st->fetch();
    if (!$c || (!$c['ativo'] && $slug !== $p->slug)) throw new CgErro('Criador não encontrado.', 'nao_encontrado', 404);
    return ['ok' => true, 'criador' => cg_criador_saida($c, $p)];
}

function cg_acao_criadores_listar(CgPessoa $p, array $b): array
{
    $st = cg_db()->query("SELECT * FROM cg_criadores WHERE ativo = 1 ORDER BY criado_em DESC LIMIT 50");
    return ['ok' => true, 'criadores' => array_map(fn($c) => cg_criador_saida($c, $p), $st->fetchAll())];
}

/** Ganhos do próprio criador: só valores confirmados. O admin pode consultar qualquer criador passando criador_slug. */
function cg_acao_ganhos(CgPessoa $p, array $b): array
{
    $slug = ($p->admin && !empty($b['criador_slug'])) ? (string)$b['criador_slug'] : $p->slug;
    $db = cg_db();
    $g = $db->prepare("SELECT COALESCE(SUM(valor_usd),0) AS total, COUNT(*) AS n FROM cg_gorjetas WHERE criador_slug = ? AND estado = 'confirmada'");
    $g->execute([$slug]); $gorj = $g->fetch();
    $a = $db->prepare("SELECT COUNT(*) AS n, COALESCE(SUM(valor_usd),0) AS mensal FROM cg_assinaturas_criador WHERE criador_slug = ? AND estado = 'ativa'");
    $a->execute([$slug]); $ass = $a->fetch();
    $pend = $db->prepare("SELECT (SELECT COUNT(*) FROM cg_assinaturas_criador WHERE criador_slug = ? AND estado = 'aguardando_pagamento')
        + (SELECT COUNT(*) FROM cg_gorjetas WHERE criador_slug = ? AND estado = 'aguardando_pagamento') AS n");
    $pend->execute([$slug, $slug]);
    return ['ok' => true, 'ganhos' => [
        'gorjetas_confirmadas_usd' => round((float)$gorj['total'], 2), 'quantidade_gorjetas' => (int)$gorj['n'],
        'assinantes_ativos' => (int)$ass['n'], 'receita_mensal_ativa_usd' => round((float)$ass['mensal'], 2),
        'aguardando_confirmacao' => (int)$pend->fetchColumn()],
        'comissao' => array_merge(['percentual' => CG_COMISSAO['gorjeta'], 'status' => CG_COMISSAO_STATUS], cg_receita_do_favorecido($slug))];
}

/* ===================== AÇÕES: ASSINATURA ===================== */

function cg_acao_assinatura_criar(CgPessoa $p, array $b): array
{
    cg_limite($p, 'assinatura');
    $alvo = (string)($b['criador_slug'] ?? '');
    $c = $alvo !== '' ? cg_criador_ativo($alvo) : null;
    if (!$c) throw new CgErro('Criador não encontrado ou indisponível.', 'nao_encontrado', 404);
    if ($alvo === $p->slug) throw new CgErro('Você não pode assinar o próprio perfil.', 'proprio_criador', 400);

    $db = cg_db();
    $ins = $db->prepare("INSERT IGNORE INTO cg_assinaturas_criador (assinatura_id, assinante_slug, criador_slug, estado, valor_usd) VALUES (?,?,?,'aguardando_pagamento',?)");
    $ins->execute([cg_id('as'), $p->slug, $alvo, $c['preco_assinatura_usd']]);
    $novo = $ins->rowCount() === 1;

    $st = $db->prepare("SELECT * FROM cg_assinaturas_criador WHERE assinante_slug = ? AND criador_slug = ?");
    $st->execute([$p->slug, $alvo]);
    $a = $st->fetch();

    // assinatura cancelada ou encerrada volta a pedido, sem criar outra linha (o par é único)
    $reativado = false;
    if (!$novo && in_array($a['estado'], ['cancelada', 'encerrada'], true)) {
        $up = $db->prepare("UPDATE cg_assinaturas_criador SET estado = 'aguardando_pagamento', valor_usd = ?, pagamento_ref = NULL WHERE assinatura_id = ? AND estado IN ('cancelada','encerrada')");
        $up->execute([$c['preco_assinatura_usd'], $a['assinatura_id']]);
        $reativado = $up->rowCount() === 1;
        if ($reativado) $a = cg_assinatura_ver_interno($a['assinatura_id']);
    }

    if ($novo || $reativado) {
        cg_auditar($p->slug, 'assinatura_criar', 'assinatura', $a['assinatura_id'], ['criador' => $alvo]);
        cg_evento('creator.subscription.requested', $p->slug, 'assinatura', $a['assinatura_id'],
            ['criador_slug' => $alvo, 'valor_usd' => (float)$a['valor_usd']], 'subscription.requested:' . $a['assinatura_id'] . ':' . bin2hex(random_bytes(4)), 1, 'creators');
    }
    return ['ok' => true, 'assinatura' => cg_assinatura_saida($a, $p), 'repetido' => !($novo || $reativado)];
}

function cg_acao_assinatura_cancelar(CgPessoa $p, array $b): array
{
    $a = cg_assinatura_ver_interno((string)($b['assinatura_id'] ?? ''));
    if (!$a || (!$p->admin && $a['assinante_slug'] !== $p->slug)) throw new CgErro('Assinatura não encontrada.', 'nao_encontrado', 404);
    // cancelar não devolve dinheiro: o reembolso, se houver, é ato do admin (cg_pedido_reembolsar vale só para pedidos)
    $up = cg_db()->prepare("UPDATE cg_assinaturas_criador SET estado = 'cancelada' WHERE assinatura_id = ? AND estado IN ('aguardando_pagamento','ativa')");
    $up->execute([$a['assinatura_id']]);
    if ($up->rowCount() === 0) throw new CgErro('Esta assinatura já não está ativa nem aguardando pagamento.', 'estado_invalido', 409);
    cg_auditar($p->slug, 'assinatura_cancelar', 'assinatura', $a['assinatura_id']);
    return ['ok' => true, 'assinatura' => cg_assinatura_saida(cg_assinatura_ver_interno($a['assinatura_id']), $p)];
}

/** Confirmação financeira manual (admin): a assinatura só ativa com referência de pagamento. */
function cg_acao_assinatura_confirmar(CgPessoa $p, array $b): array
{
    if (!$p->admin) throw new CgErro('Só o admin confirma pagamento.', 'sem_permissao', 403);
    $a = cg_assinatura_ver_interno((string)($b['assinatura_id'] ?? ''));
    if (!$a) throw new CgErro('Assinatura não encontrada.', 'nao_encontrado', 404);
    $ref = cg_texto($b['pagamento_ref'] ?? null, 120, true, 'referência do pagamento');
    $db = cg_db();
    $db->beginTransaction();
    try {
        $up = $db->prepare("UPDATE cg_assinaturas_criador SET estado = 'ativa', pagamento_ref = ? WHERE assinatura_id = ? AND estado = 'aguardando_pagamento'");
        $up->execute([$ref, $a['assinatura_id']]);
        if ($up->rowCount() === 0) throw new CgErro('Esta assinatura não está aguardando pagamento.', 'estado_invalido', 409);
        cg_auditar($p->slug, 'assinatura_ativar', 'assinatura', $a['assinatura_id'], ['referencia' => $ref]);
        cg_evento('creator.subscription.activated', $p->slug, 'assinatura', $a['assinatura_id'],
            ['criador_slug' => $a['criador_slug'], 'valor_usd' => (float)$a['valor_usd']], "subscription.activated:{$a['assinatura_id']}", 1, 'creators');
        cg_receita_apurar('assinatura_criador', $a['assinatura_id'], $a['criador_slug'], (float)$a['valor_usd'], $p->slug);
        $db->commit();
    } catch (\Throwable $e) {
        if ($db->inTransaction()) $db->rollBack();
        throw $e;
    }
    return ['ok' => true, 'assinatura' => cg_assinatura_saida(cg_assinatura_ver_interno($a['assinatura_id']), $p)];
}

function cg_acao_assinaturas_listar(CgPessoa $p, array $b): array
{
    if ($p->admin && ($b['todas'] ?? false) === true) {
        $st = cg_db()->query("SELECT * FROM cg_assinaturas_criador ORDER BY criado_em DESC LIMIT 100");
    } else {
        $st = cg_db()->prepare("SELECT * FROM cg_assinaturas_criador WHERE assinante_slug = ? ORDER BY criado_em DESC LIMIT 100");
        $st->execute([$p->slug]);
    }
    return ['ok' => true, 'assinaturas' => array_map(fn($x) => cg_assinatura_saida($x, $p), $st->fetchAll())];
}

/* ===================== AÇÕES: GORJETA ===================== */

function cg_acao_gorjeta_enviar(CgPessoa $p, array $b): array
{
    cg_limite($p, 'gorjeta');
    $chave = cg_texto($b['chave'] ?? null, 80, true, 'chave da gorjeta');
    if (!preg_match('/^[A-Za-z0-9_.:-]{8,80}$/', $chave)) throw new CgErro('Chave da gorjeta inválida.', 'chave_invalida');
    $alvo = (string)($b['criador_slug'] ?? '');
    $valor = cg_valor_usd($b['valor_usd'] ?? null, CG_GORJETA_MIN, CG_GORJETA_MAX, 'valor da gorjeta');
    $msg = cg_texto($b['mensagem'] ?? null, 200, false, 'mensagem');

    $db = cg_db();
    $busca = $db->prepare("SELECT * FROM cg_gorjetas WHERE remetente_slug = ? AND chave = ?");
    $busca->execute([$p->slug, $chave]);
    if ($existente = $busca->fetch()) return ['ok' => true, 'gorjeta' => cg_gorjeta_saida($existente, $p), 'repetido' => true];

    $c = $alvo !== '' ? cg_criador_ativo($alvo) : null;
    if (!$c) throw new CgErro('Criador não encontrado ou indisponível.', 'nao_encontrado', 404);
    if ($alvo === $p->slug) throw new CgErro('Você não pode dar gorjeta para o próprio perfil.', 'proprio_criador', 400);

    $id = cg_id('gj');
    $ins = $db->prepare("INSERT IGNORE INTO cg_gorjetas (gorjeta_id, chave, remetente_slug, criador_slug, valor_usd, mensagem, estado) VALUES (?,?,?,?,?,?,'aguardando_pagamento')");
    $ins->execute([$id, $chave, $p->slug, $alvo, $valor, $msg]);
    $novo = $ins->rowCount() === 1;
    $busca->execute([$p->slug, $chave]);
    $g = $busca->fetch();
    if ($novo) {
        cg_auditar($p->slug, 'gorjeta_enviar', 'gorjeta', $g['gorjeta_id'], ['criador' => $alvo, 'valor_usd' => $valor]);
        cg_evento('creator.tip.requested', $p->slug, 'gorjeta', $g['gorjeta_id'], ['criador_slug' => $alvo, 'valor_usd' => $valor],
            "tip.requested:{$g['gorjeta_id']}", 1, 'creators');
    }
    return ['ok' => true, 'gorjeta' => cg_gorjeta_saida($g, $p), 'repetido' => !$novo];
}

function cg_acao_gorjeta_confirmar(CgPessoa $p, array $b): array
{
    if (!$p->admin) throw new CgErro('Só o admin confirma pagamento.', 'sem_permissao', 403);
    $g = cg_gorjeta_ver_interno((string)($b['gorjeta_id'] ?? ''));
    if (!$g) throw new CgErro('Gorjeta não encontrada.', 'nao_encontrado', 404);
    $ref = cg_texto($b['pagamento_ref'] ?? null, 120, true, 'referência do pagamento');
    $db = cg_db();
    $db->beginTransaction();
    try {
        $up = $db->prepare("UPDATE cg_gorjetas SET estado = 'confirmada', pagamento_ref = ? WHERE gorjeta_id = ? AND estado = 'aguardando_pagamento'");
        $up->execute([$ref, $g['gorjeta_id']]);
        if ($up->rowCount() === 0) throw new CgErro('Esta gorjeta não está aguardando pagamento.', 'estado_invalido', 409);
        cg_auditar($p->slug, 'gorjeta_confirmar', 'gorjeta', $g['gorjeta_id'], ['referencia' => $ref]);
        cg_evento('creator.tip.confirmed', $p->slug, 'gorjeta', $g['gorjeta_id'], ['criador_slug' => $g['criador_slug'], 'valor_usd' => (float)$g['valor_usd']],
            "tip.confirmed:{$g['gorjeta_id']}", 1, 'creators');
        cg_receita_apurar('gorjeta', $g['gorjeta_id'], $g['criador_slug'], (float)$g['valor_usd'], $p->slug);
        $db->commit();
    } catch (\Throwable $e) {
        if ($db->inTransaction()) $db->rollBack();
        throw $e;
    }
    return ['ok' => true, 'gorjeta' => cg_gorjeta_saida(cg_gorjeta_ver_interno($g['gorjeta_id']), $p)];
}

function cg_acao_gorjeta_cancelar(CgPessoa $p, array $b): array
{
    $g = cg_gorjeta_ver_interno((string)($b['gorjeta_id'] ?? ''));
    if (!$g || (!$p->admin && $g['remetente_slug'] !== $p->slug)) throw new CgErro('Gorjeta não encontrada.', 'nao_encontrado', 404);
    $up = cg_db()->prepare("UPDATE cg_gorjetas SET estado = 'cancelada' WHERE gorjeta_id = ? AND estado = 'aguardando_pagamento'");
    $up->execute([$g['gorjeta_id']]);
    if ($up->rowCount() === 0) throw new CgErro('Só dá para cancelar uma gorjeta que ainda não foi confirmada.', 'estado_invalido', 409);
    cg_auditar($p->slug, 'gorjeta_cancelar', 'gorjeta', $g['gorjeta_id']);
    return ['ok' => true, 'gorjeta' => cg_gorjeta_saida(cg_gorjeta_ver_interno($g['gorjeta_id']), $p)];
}

function cg_acao_gorjetas_listar(CgPessoa $p, array $b): array
{
    $db = cg_db();
    if ($p->admin && ($b['todas'] ?? false) === true) {
        $st = $db->query("SELECT * FROM cg_gorjetas ORDER BY criado_em DESC LIMIT 100");
    } else {
        // enviadas por mim, ou recebidas como criador
        $st = $db->prepare("SELECT * FROM cg_gorjetas WHERE remetente_slug = ? OR criador_slug = ? ORDER BY criado_em DESC LIMIT 100");
        $st->execute([$p->slug, $p->slug]);
    }
    return ['ok' => true, 'gorjetas' => array_map(fn($x) => cg_gorjeta_saida($x, $p), $st->fetchAll())];
}
