<?php
/**
 * Dropshipping (22/11/2026): sincroniza o hub de fornecedores e anda a fila de envio.
 *
 * Uso (cron):
 *   php ferramentas/sincronizar-dropshipping.php fila        a cada 10 min: envia o que foi aprovado, acompanha
 *                                                            rastreio e apaga endereços vencidos (LGPD)
 *   php ferramentas/sincronizar-dropshipping.php catalogo    a cada 6 h: busca produtos com estoque no Brasil,
 *                                                            filtra, calcula preço sugerido e atualiza o Mart
 *   php ferramentas/sincronizar-dropshipping.php tudo        as duas coisas
 *
 * Nada aqui cobra o cliente. Mandar pedido ao fornecedor só acontece para pedido PAGO e, com
 * DROP_ENVIO_AUTOMATICO desligado (padrão), só depois de o admin aprovar no painel.
 * Sai com código 1 quando não consegue falar com o banco de dados.
 */

if (PHP_SAPI !== 'cli') {
    header('HTTP/1.1 403 Forbidden');
    echo "Este script so roda por linha de comando.\n";
    exit(1);
}

$modo = $argv[1] ?? 'fila';
if (!in_array($modo, ['fila', 'catalogo', 'tudo'], true)) {
    fwrite(STDERR, "uso: php ferramentas/sincronizar-dropshipping.php fila|catalogo|tudo\n");
    exit(2);
}

$raiz = dirname(__DIR__);
foreach ([$raiz . '/bootstrap.php', $raiz . '/api/bootstrap.php'] as $b) { if (is_file($b)) { require_once $b; break; } }
foreach ([$raiz . '/estado.php', $raiz . '/api/estado.php'] as $b) { if (is_file($b)) { require_once $b; break; } }
foreach ([$raiz . '/growth/roteador.php', $raiz . '/api/growth/roteador.php'] as $b) { if (is_file($b)) { require_once $b; break; } }

if (!function_exists('cg_drop_sincronizar_tudo')) {
    fwrite(STDERR, "Módulo de dropshipping não encontrado (growth/dropshipping.php).\n");
    exit(1);
}
try {
    $db = cg_db();
    if (!cg_drop_instalado($db)) { fwrite(STDERR, "Migração 008_dropshipping.sql não aplicada. Nada foi feito.\n"); exit(1); }
} catch (\Throwable $e) {
    fwrite(STDERR, "Sem acesso ao banco de dados. Nada foi feito.\n");
    exit(1);
}

// uma rodada por vez: o cron pode chamar de novo antes de a anterior acabar (a CJ aceita 1 chamada por segundo)
$trava = fopen(sys_get_temp_dir() . '/polaris-dropshipping-' . $modo . '.lock', 'c');
if (!$trava || !flock($trava, LOCK_EX | LOCK_NB)) { echo "Outra rodada ainda está em andamento.\n"; exit(0); }

$saida = [];
if ($modo === 'catalogo' || $modo === 'tudo') $saida['catalogo'] = cg_drop_sincronizar_tudo($db);
if ($modo === 'fila' || $modo === 'tudo') $saida['fila'] = cg_drop_processar_fila($db);
echo json_encode($saida, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT) . "\n";
