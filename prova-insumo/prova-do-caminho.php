<?php
// Recorta do polaris.php só o que o caminho precisa, e substitui as
// dependências de arquivo por memória. Sem mock de curl: os dois
// "fornecedores" são servidores HTTP de verdade nesta máquina.
$fonte = file_get_contents($argv[1]);
foreach (['polaris_classificar_falha_ia','polaris_falha_ia_exige_dono','polaris_falha_ia_permite_reserva',
          'polaris_chamar_gpt','polaris_avisar_master_insumo','polaris_reserva_de_ia'] as $fn) {
    if (!preg_match('/\nfunction ' . $fn . '\(.*?\n\}/s', $fonte, $m)) { fwrite(STDERR, "faltou $fn\n"); exit(1); }
    eval($m[0]);
}
define('AVISO_INSUMO_INTERVALO', 900);
define('POLARIS_IA_RESERVA', 'gpt');
define('OPENAI_API_KEY', 'chave-de-mentira-mas-nao-placeholder');
define('OPENAI_CHAT_MODEL', 'gpt-4o');
$GLOBALS['mural'] = [];
function polaris_ler_notificacoes() { return $GLOBALS['mural']; }
function polaris_salvar_notificacoes($t) { $GLOBALS['mural'] = $t; }
function polaris_extract_user_text($c) { return is_string($c) ? $c : json_encode($c); }
function polaris_llm_endpoint($u, $p) { return str_replace('https://api.openai.com', 'http://127.0.0.1:8812', $u); }
function polaris_llm_headers($h, $p) { return $h; }

// O corpo EXATO que apareceu na tela dele.
$corpo400 = '{"type":"error","error":{"type":"invalid_request_error","message":"Your credit balance is too low to access the Anthropic API. Please go to Plans & Billing to upgrade or purchase credits."}}';
$classe = polaris_classificar_falha_ia(400, $corpo400);
echo "classe: {$classe['tipo']}\n";
echo "avisa o dono: " . (polaris_falha_ia_exige_dono($classe) ? 'sim' : 'nao') . "\n";
echo "permite reserva: " . (polaris_falha_ia_permite_reserva($classe) ? 'sim' : 'nao') . "\n";

if (polaris_falha_ia_exige_dono($classe)) polaris_avisar_master_insumo('Anthropic', $classe);
echo "avisos no mural: " . count($GLOBALS['mural']) . "\n";
// O freio: a segunda falha em seguida NÃO pode gerar um segundo aviso.
polaris_avisar_master_insumo('Anthropic', $classe);
polaris_avisar_master_insumo('Anthropic', $classe);
echo "depois de mais duas falhas: " . count($GLOBALS['mural']) . "\n";
echo "so master: " . (($GLOBALS['mural'][0]['somente_master'] ?? false) ? 'sim' : 'nao') . "\n";
echo "titulo: " . ($GLOBALS['mural'][0]['titulo'] ?? '-') . "\n";

$r = polaris_reserva_de_ia('voce e o polaris', [['role'=>'user','content'=>'oi']]);
echo "reserva respondeu: " . ($r['texto'] ?? '(nada)') . "\n";
echo "por qual cerebro: " . ($r['modelo'] ?? '-') . "\n";
