<?php
declare(strict_types=1);
/**
 * Vitrine do Mart: o que pode ser vendido agora.
 *
 * Produto próprio (interno ou dropshipping) só aparece quando tem estoque; ao esgotar, sai sozinho
 * da vitrine e volta quando a reposição chega. Produto de afiliado não depende de estoque próprio.
 * O admin continua vendo tudo (inclusive o que está esgotado), na tela de catálogo.
 */

/** true se o produto pode aparecer para a pessoa agora. */
function polaris_mart_vendavel_agora(array $item): bool
{
    if (($item['tipo'] ?? 'interno') === 'afiliado') return true;
    return (int) ($item['estoque'] ?? 0) > 0;
}

/** Só o que pode ser vendido agora, para quem não é admin. */
function polaris_mart_vitrine_publica(array $itens): array
{
    return array_values(array_filter($itens, 'polaris_mart_vendavel_agora'));
}
