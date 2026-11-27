<?php
// Testes do agente de vendas (versão segura): escolha do produto e texto. Rodar: php tests/vendas_rascunho_test.php
declare(strict_types=1);
require __DIR__ . '/../agentes-vendas.php';
$falhas = 0; $total = 0;
function checar(string $nome, bool $ok): void { global $falhas, $total; $total++; echo ($ok ? "  ok   " : "  FALHA ") . $nome . "\n"; if (!$ok) $falhas++; }

$catalogo = [
    'afiliado-1' => ['nome' => 'Afiliado', 'ativo' => true, 'tipo' => 'afiliado', 'estoque' => 9],
    'inativo-1' => ['nome' => 'Inativo', 'ativo' => false, 'tipo' => 'interno', 'estoque' => 9],
    'sem-estoque' => ['nome' => 'Sem estoque', 'ativo' => true, 'tipo' => 'interno', 'estoque' => 0],
    'drop-1' => ['nome' => 'Dropshipping', 'ativo' => true, 'tipo' => 'dropshipping', 'estoque' => 9],
    'curso-1' => ['nome' => 'Curso de Tatame', 'descricao' => 'Curso em vídeo com 12 aulas.', 'preco_dolar' => 97.0, 'ativo' => true, 'tipo' => 'interno', 'estoque' => 5],
    'curso-2' => ['nome' => 'Outro curso', 'descricao' => '', 'preco_dolar' => 47.5, 'ativo' => true, 'tipo' => 'interno', 'estoque' => 2],
];

echo "Escolha do produto\n";
checar('pula afiliado, inativo, sem estoque e dropshipping', polaris_vendas_escolher_produto($catalogo, [])['id'] === 'curso-1');
checar('não repete produto que já tem rascunho', polaris_vendas_escolher_produto($catalogo, ['curso-1'])['id'] === 'curso-2');
checar('sem nada elegível devolve null', polaris_vendas_escolher_produto($catalogo, ['curso-1', 'curso-2']) === null);
checar('lista vazia devolve null', polaris_vendas_escolher_produto([], []) === null);

echo "Texto do post\n";
$texto = polaris_vendas_texto_post($catalogo['curso-1']);
checar('traz nome, descrição e preço do cadastro', str_contains($texto, 'Curso de Tatame') && str_contains($texto, 'Curso em vídeo com 12 aulas.') && str_contains($texto, 'US$ 97,00'));
checar('não inventa desconto, prazo nem promessa', !preg_match('/desconto|%|garantia|prazo|resultado|grátis|promo/i', $texto));
checar('pula a descrição quando vazia', !str_contains(polaris_vendas_texto_post($catalogo['curso-2']), "\n\n\n\n"));
checar('não traz valor em real (fica na vitrine)', !str_contains($texto, 'R$'));

echo "\nRESULTADO: " . ($total - $falhas) . " ok, $falhas falhas\n";
exit($falhas ? 1 : 0);
