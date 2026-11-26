<?php
// Testes do módulo Polaris ↔ Visual Studio (studio-mart.php). Rodar: php tests/studio_mart_test.php
// Sem rede e sem servidor web: só assinatura do webhook, teto de custo e validação de entrada.
declare(strict_types=1);

$falhas = 0; $total = 0;
function checar(string $nome, bool $ok): void {
    global $falhas, $total; $total++;
    if ($ok) { echo "  ok   $nome\n"; } else { $falhas++; echo "  FALHA $nome\n"; }
}

define('POLARIS_SECRETS_DIR', sys_get_temp_dir() . '/studio-mart-teste-' . getmypid());
@mkdir(POLARIS_SECRETS_DIR, 0700, true);
define('PRODUTOS_FILE', POLARIS_SECRETS_DIR . '/produtos.json');
define('STUDIO_URL', 'https://studio.teste');
define('STUDIO_TOKEN_SERVICO', 'token-de-teste');
define('STUDIO_SEGREDO_EVENTOS', 'segredo-de-teste');
define('STUDIO_TETO_MENSAL_USD', 10.0);

require __DIR__ . '/../estado.php';
require __DIR__ . '/../studio-mart.php';
function polaris_mart_catalogo($incluirInativos = false) { return json_decode((string) @file_get_contents(PRODUTOS_FILE), true) ?: []; }
function polaris_registrar_auditoria(...$a) { return true; }

echo "Assinatura do webhook\n";
$corpo = '{"evento":"pedido.estado_mudou","pedido_id":"vp_1","estado":"aguardando_aprovacao"}';
$agora = 1800000000;
$t = (string) $agora;
$assin = 't=' . $t . ',v1=' . hash_hmac('sha256', $t . '.' . $corpo, 'segredo-de-teste');
checar('assinatura correta é aceita', polaris_studio_mart_assinatura_valida($corpo, $assin, 'segredo-de-teste', $agora));
checar('corpo alterado é recusado', !polaris_studio_mart_assinatura_valida($corpo . ' ', $assin, 'segredo-de-teste', $agora));
checar('segredo errado é recusado', !polaris_studio_mart_assinatura_valida($corpo, $assin, 'outro', $agora));
checar('marca de tempo com mais de 300 s é recusada', !polaris_studio_mart_assinatura_valida($corpo, $assin, 'segredo-de-teste', $agora + 301));
checar('cabeçalho vazio é recusado', !polaris_studio_mart_assinatura_valida($corpo, '', 'segredo-de-teste', $agora));
checar('t não numérico é recusado', !polaris_studio_mart_assinatura_valida($corpo, 't=abc,v1=ff', 'segredo-de-teste', $agora));

echo "Teto mensal e gasto\n";
$arq = polaris_studio_mart_arquivo();
@unlink($arq);
checar('gasto do mês começa em zero', polaris_studio_mart_gasto_mes() === 0.0);
file_put_contents($arq, json_encode([
    'a' => ['criado_em' => gmdate('Y-m') . '-05T10:00:00Z', 'custo_usd' => 3.0, 'estado' => 'aprovado'],
    'b' => ['criado_em' => gmdate('Y-m') . '-06T10:00:00Z', 'custo_usd' => 0.0, 'estado' => 'gerando_video', 'estimativa_max_usd' => 3.25],
    'c' => ['criado_em' => '2019-01-01T00:00:00Z', 'custo_usd' => 99.0, 'estado' => 'aprovado'],
]));
checar('soma o custo do mês e a estimativa de pedidos em andamento, ignorando meses antigos', abs(polaris_studio_mart_gasto_mes() - 6.25) < 0.001);
@unlink($arq);

echo "Entrada do pedido (sem chamar o Studio)\n";
file_put_contents(PRODUTOS_FILE, json_encode([
    'curso-1' => ['nome' => 'Curso', 'descricao' => 'x', 'preco_dolar' => 97, 'ativo' => true, 'tipo' => 'interno'],
    'afiliado-1' => ['nome' => 'Afiliado', 'ativo' => true, 'tipo' => 'afiliado'],
    'inativo-1' => ['nome' => 'Inativo', 'ativo' => false, 'tipo' => 'interno'],
]));
$ext = POLARIS_SECRETS_DIR . '/growth-mart-extensao.json';
file_put_contents($ext, json_encode(['curso-1' => ['galeria' => ['midias-community/a.jpg']]]));

function resposta(callable $f): array {
    ob_start(); $f(); $txt = ob_get_clean(); return json_decode((string) $txt, true) ?: [];
}
$r = resposta(fn() => polaris_studio_mart_pedir(['produto_id' => 'curso-1'], 'ana', false));
checar('quem não é admin não pede vídeo', ($r['ok'] ?? true) === false);
$r = resposta(fn() => polaris_studio_mart_pedir(['produto_id' => 'afiliado-1'], 'ana', true));
checar('produto de afiliado é recusado', ($r['ok'] ?? true) === false && str_contains((string) ($r['erro'] ?? ''), 'afiliado'));
$r = resposta(fn() => polaris_studio_mart_pedir(['produto_id' => 'inativo-1'], 'ana', true));
checar('produto inativo é recusado', ($r['ok'] ?? true) === false);
$r = resposta(fn() => polaris_studio_mart_pedir(['produto_id' => '../../x'], 'ana', true));
checar('id com caminho é recusado', ($r['ok'] ?? true) === false);
$r = resposta(fn() => polaris_studio_mart_pedir(['produto_id' => 'curso-1', 'duracao_total_s' => 60], 'ana', true));
checar('duração acima de 24 s é recusada', ($r['ok'] ?? true) === false && str_contains((string) ($r['erro'] ?? ''), '24'));
$r = resposta(fn() => polaris_studio_mart_pedir(['produto_id' => 'curso-1', 'formato' => '4:3'], 'ana', true));
checar('formato fora de 9:16 e 16:9 é recusado', ($r['ok'] ?? true) === false);
$r = resposta(fn() => polaris_studio_mart_pedir(['produto_id' => 'curso-1', 'qualidade' => 'ultra'], 'ana', true));
checar('qualidade inválida é recusada', ($r['ok'] ?? true) === false);
file_put_contents($ext, json_encode(['curso-1' => ['galeria' => []]]));
$r = resposta(fn() => polaris_studio_mart_pedir(['produto_id' => 'curso-1'], 'ana', true));
checar('produto sem foto é recusado', ($r['ok'] ?? true) === false && str_contains((string) ($r['erro'] ?? ''), 'foto'));
file_put_contents($ext, json_encode(['curso-1' => ['galeria' => ['midias-community/a.jpg']]]));
// Teto: já há US$ 5 gastos neste mês; um vídeo final de 24 s (3 clipes de 3,20 + prévia) estima ~US$ 9,65 e passa do que sobra.
file_put_contents($arq, json_encode(['x' => ['criado_em' => gmdate('Y-m') . '-01T00:00:00Z', 'custo_usd' => 5.0, 'estado' => 'aprovado']]));
$r = resposta(fn() => polaris_studio_mart_pedir(['produto_id' => 'curso-1', 'duracao_total_s' => 24, 'qualidade' => 'final'], 'ana', true));
checar('estimativa acima do teto mensal é recusada antes de chamar o Studio', ($r['ok'] ?? true) === false && str_contains((string) ($r['erro'] ?? ''), 'teto'));
@unlink($arq);

@unlink($ext); @unlink(PRODUTOS_FILE); @unlink($arq); @rmdir(POLARIS_SECRETS_DIR);
echo "\nRESULTADO: " . ($total - $falhas) . " ok, $falhas falhas\n";
exit($falhas ? 1 : 0);
