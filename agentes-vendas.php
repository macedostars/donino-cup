<?php
declare(strict_types=1);
/**
 * Agente de vendas (versão segura): escreve o texto de divulgação de um produto do Mart
 * a partir do cadastro, e manda para a fila de aprovação. Nunca publica sozinho.
 *
 * Regras:
 *   - só produto ativo, interno (não afiliado nem dropshipping), com estoque;
 *   - o texto usa só nome, descrição e preço do cadastro. Sem desconto, prazo ou resultado inventado;
 *   - um rascunho por produto (o mesmo produto não entra duas vezes na fila).
 */

/** Escolhe o próximo produto para divulgar, ou null. $jaRascunhados: ids que já têm rascunho. */
function polaris_vendas_escolher_produto(array $catalogo, array $jaRascunhados): ?array
{
    foreach ($catalogo as $id => $p) {
        if (!is_array($p) || empty($p['ativo'])) continue;
        if (($p['tipo'] ?? 'interno') !== 'interno') continue;
        if ((int) ($p['estoque'] ?? 0) <= 0) continue;
        if (in_array((string) $id, $jaRascunhados, true)) continue;
        return ['id' => (string) $id] + $p;
    }
    return null;
}

/** Texto de divulgação montado só com dados do cadastro. */
function polaris_vendas_texto_post(array $p): string
{
    $nome = trim((string) ($p['nome'] ?? ''));
    $desc = trim((string) ($p['descricao'] ?? ''));
    $preco = number_format((float) ($p['preco_dolar'] ?? 0), 2, ',', '.');
    $linhas = [$nome];
    if ($desc !== '') $linhas[] = $desc;
    $linhas[] = 'Preço: US$ ' . $preco . '. O valor em real aparece na vitrine do Polaris Mart.';
    $linhas[] = 'Confira no Polaris Mart.';
    return implode("\n\n", $linhas);
}
