<?php
// Vitrine do Mart: esgotado sai sozinho; afiliado não depende de estoque. Rodar: php tests/mart_vitrine_test.php
declare(strict_types=1);
require __DIR__ . '/../mart-vitrine.php';
$falhas = 0; $total = 0;
function checar(string $nome, bool $ok): void { global $falhas, $total; $total++; echo ($ok ? "  ok   " : "  FALHA ") . $nome . "\n"; if (!$ok) $falhas++; }

echo "Regra por produto\n";
checar('interno com estoque aparece', polaris_mart_vendavel_agora(['tipo' => 'interno', 'estoque' => 3]));
checar('interno esgotado não aparece', !polaris_mart_vendavel_agora(['tipo' => 'interno', 'estoque' => 0]));
checar('sem campo de tipo conta como interno', !polaris_mart_vendavel_agora(['estoque' => 0]));
checar('dropshipping sem estoque não aparece', !polaris_mart_vendavel_agora(['tipo' => 'dropshipping', 'estoque' => 0]));
checar('afiliado aparece mesmo sem estoque', polaris_mart_vendavel_agora(['tipo' => 'afiliado', 'estoque' => 0]));

echo "Vitrine\n";
$itens = [
    ['id' => 'a', 'tipo' => 'interno', 'estoque' => 2],
    ['id' => 'b', 'tipo' => 'interno', 'estoque' => 0],
    ['id' => 'c', 'tipo' => 'afiliado', 'estoque' => 0],
    ['id' => 'd', 'tipo' => 'dropshipping', 'estoque' => 0],
];
$vitrine = polaris_mart_vitrine_publica($itens);
checar('a vitrine tira só o que está esgotado', array_column($vitrine, 'id') === ['a', 'c']);
checar('a lista volta com índices contínuos', array_keys($vitrine) === [0, 1]);
checar('reposição devolve o produto à vitrine', in_array('b', array_column(polaris_mart_vitrine_publica([['id' => 'b', 'tipo' => 'interno', 'estoque' => 1]]), 'id'), true));

echo "\nRESULTADO: " . ($total - $falhas) . " ok, $falhas falhas\n";
exit($falhas ? 1 : 0);
