<?php
declare(strict_types=1);

/**
 * RECEITA (Growth fase 8) — apura cada venda ou repasse CONFIRMADO por admin e avisa o Revenue Engine.
 *
 * Percentuais: parâmetros sugeridos, ainda não confirmados pelo dono (CG_COMISSAO_STATUS). Trocar aqui muda o que
 * for apurado daqui para frente; receitas já apuradas não são recalculadas.
 * Venda própria do Mart (produto 'interno'): a receita fica 100% com a plataforma (comissão 0), porque o catálogo
 * ainda não tem lojista terceiro. A comissão de 12% só se aplica quando existir favorecido de loja parceira.
 * Nada é cobrado aqui: é o registro de receita. Cobrança e repasse são do Revenue Engine e do provedor.
 */

const CG_COMISSAO = ['mart_pedido' => 12.0, 'assinatura_criador' => 10.0, 'gorjeta' => 10.0];
const CG_COMISSAO_STATUS = 'sugerido: aguardando confirmação do dono';

/** Apura uma receita. Repetir a mesma origem não grava de novo (chave única). Devolve a linha ou null. */
function cg_receita_apurar(string $origemTipo, string $origemId, string $favorecido, float $valorUsd, string $ator, bool $comissaoPlataforma = true): ?array
{
    if (!array_key_exists($origemTipo, CG_COMISSAO) && $origemTipo !== 'mart_pedido') throw new CgErro('Tipo de receita desconhecido.', 'receita_invalida');
    $pct = $comissaoPlataforma ? CG_COMISSAO[$origemTipo] : 0.0;
    $bruto = (int) round($valorUsd * 100);
    $comissao = (int) round($bruto * $pct / 100);
    $liquido = $bruto - $comissao;
    $id = cg_id('rc');
    $db = cg_db();
    $ins = $db->prepare("INSERT IGNORE INTO cg_receita (receita_id, origem_tipo, origem_id, modulo, favorecido, bruto_centavos, percentual, comissao_centavos, liquido_centavos)
                         VALUES (?,?,?,'community',?,?,?,?,?)");
    $ins->execute([$id, $origemTipo, $origemId, $favorecido, $bruto, $pct, $comissao, $liquido]);
    if ($ins->rowCount() !== 1) return null;   // já apurada: nada novo a avisar
    $linha = $db->prepare("SELECT * FROM cg_receita WHERE receita_id = ?");
    $linha->execute([$id]);
    $r = $linha->fetch();
    cg_auditar($ator, 'receita_apurar', 'receita', $id, ['origem' => $origemTipo, 'origem_id' => $origemId, 'bruto_centavos' => $bruto]);
    cg_evento('growth.revenue.recorded', $ator, 'receita', $id, [
        'modulo' => 'community', 'origem_tipo' => $origemTipo, 'origem_id' => $origemId, 'favorecido' => $favorecido,
        'bruto_centavos' => $bruto, 'percentual' => $pct, 'comissao_centavos' => $comissao, 'liquido_centavos' => $liquido,
    ], "revenue.recorded:{$origemTipo}:{$origemId}", 1, 'growth');
    return $r;
}

/** Estorna a receita de uma origem (reembolso). Só altera receita ainda apurada; avisa o Revenue Engine uma vez. */
function cg_receita_estornar(string $origemTipo, string $origemId, string $ator): bool
{
    $up = cg_db()->prepare("UPDATE cg_receita SET estado = 'estornada', estornado_em = UTC_TIMESTAMP() WHERE origem_tipo = ? AND origem_id = ? AND estado = 'apurada'");
    $up->execute([$origemTipo, $origemId]);
    if ($up->rowCount() !== 1) return false;
    cg_auditar($ator, 'receita_estornar', 'receita', $origemId, ['origem' => $origemTipo]);
    cg_evento('growth.revenue.reversed', $ator, 'receita', $origemId, [
        'modulo' => 'community', 'origem_tipo' => $origemTipo, 'origem_id' => $origemId,
    ], "revenue.reversed:{$origemTipo}:{$origemId}", 1, 'growth');
    return true;
}

/** Resumo da receita apurada de um favorecido (criador). Só valores apurados (não estornados). */
function cg_receita_do_favorecido(string $favorecido): array
{
    $st = cg_db()->prepare("SELECT COALESCE(SUM(bruto_centavos),0) b, COALESCE(SUM(comissao_centavos),0) c, COALESCE(SUM(liquido_centavos),0) l
                            FROM cg_receita WHERE favorecido = ? AND estado = 'apurada'");
    $st->execute([$favorecido]);
    $r = $st->fetch();
    return ['bruto_usd' => round((int)$r['b'] / 100, 2), 'comissao_usd' => round((int)$r['c'] / 100, 2), 'liquido_usd' => round((int)$r['l'] / 100, 2)];
}
