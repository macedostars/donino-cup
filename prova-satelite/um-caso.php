<?php
// UM caso por processo. A ação termina com exit — rodar dois casos no
// mesmo processo faz o primeiro matar os outros, e a saída vazia parece
// defeito do código quando é defeito da bancada.
// E eval() recebe o bloco PURO. Com a tag de fechamento na frente, o PHP
// sai do modo de codigo e imprime o fonte inteiro como texto — e o PHP
// fecha nessa tag mesmo quando ela esta dentro de um comentario //.
[$_, $arquivo, $slug, $areas, $com, $admin] = array_pad($argv, 6, '');

define('POLARIS_API_URL', 'http://127.0.0.1:3399');
define('POLARIS_API_KEY', 'chave-de-bancada-nao-e-segredo-de-ninguem');
define('POLARIS_AREA_CHAMADAS', 'chamadas');

function polaris_registrar_auditoria($s, $a, $alvo) { fwrite(STDERR, "AUDITORIA $s|$a|$alvo\n"); }
function polaris_log_error($m) { fwrite(STDERR, "LOG $m\n"); }
function polaris_usuario_tem_area($info, $area) { return in_array($area, $info['areas'] ?? [], true); }
function polaris_classificar_falha_ia($c, $b, $e = '') { return ['tipo' => 'pedido', 'motivo' => '']; }
function polaris_falha_ia_exige_dono($c) { return false; }
function polaris_avisar_master_insumo($p, $c) {}
function polaris_todos_usuarios() {
    return [
        ['slug' => 'sergio',  'areas' => ['chamadas']],
        ['slug' => 'daniela', 'areas' => ['chamadas']],
        ['slug' => 'luiz',    'areas' => []],
        ['slug' => 'admin1',  'areas' => [], 'admin' => true],
    ];
}

$fonte = file_get_contents($arquivo);
preg_match("/if \(\(\\\$body\['acao'\] \?\? ''\) === 'chamada_token_agora'\) \{.*?\n\}/s", $fonte, $m)
    or exit("nao achei a acao\n");

$currentUser = ['slug' => $slug, 'nome' => $slug, 'areas' => $areas === '' ? [] : explode(',', $areas), 'admin' => $admin === 'sim'];
$currentUserSlug = $slug;
$body = ['acao' => 'chamada_token_agora'];
if ($com !== '') $body['com'] = $com;

eval($m[0]);
