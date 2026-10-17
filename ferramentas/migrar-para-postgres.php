<?php
/**
 * migrar-para-postgres.php — os arquivos JSON viram linhas no Postgres da
 * Railway, uma vez, conferidas, sem converter moeda nenhuma.
 *
 * ENSAIO POR PADRÃO. Sem --aplicar ele não grava nada em lugar nenhum: le,
 * monta, manda em modo seco e imprime o que aconteceria. E assim porque a
 * primeira execucao de um script de dinheiro deve ser sempre inofensiva.
 *
 * O QUE ELE RECUSA FAZER
 * Converter real para dolar. Essa conversao ja tem dono:
 * migrar-saldo-para-usd.php, que divide por 5,10 UMA vez e carimba o arquivo
 * com __migrado_para_usd. Se o carimbo nao estiver la, este script para e
 * manda rodar aquele primeiro. Converter aqui um arquivo ja carimbado
 * dividiria tudo por 5,10 de novo — quem tem US$ 10,00 ficaria com US$ 1,96.
 *
 * ORDEM CORRETA:
 *   1. php migrar-saldo-para-usd.php <secrets>/saldos-extra.json --aplicar
 *   2. php ferramentas/migrar-para-postgres.php <secrets>            (ensaio)
 *   3. php ferramentas/migrar-para-postgres.php <secrets> --aplicar
 *   4. conferir a soma que ele imprime contra o arquivo
 *   5. so entao, se quiser: --congelar
 *
 * Uso: php ferramentas/migrar-para-postgres.php <pasta-secrets> [--aplicar] [--congelar]
 */

if (PHP_SAPI !== 'cli') {
    header('HTTP/1.1 403 Forbidden');
    echo "Este script so roda por linha de comando. Ele mexe em saldo.\n";
    exit(1);
}

const CARIMBO_USD = '__migrado_para_usd';

$pasta    = $argv[1] ?? null;
$aplicar  = in_array('--aplicar', $argv, true);
$congelar = in_array('--congelar', $argv, true);

if (!$pasta || !is_dir($pasta)) {
    fwrite(STDERR, "Falta a pasta do polaris-secrets.\n");
    fwrite(STDERR, "Uso: php ferramentas/migrar-para-postgres.php <pasta-secrets> [--aplicar] [--congelar]\n");
    exit(1);
}
$pasta = rtrim($pasta, '/');

// A URL e a chave vem do config.php do servidor, nunca de argumento de linha
// de comando: argumento aparece no `ps` de qualquer processo da maquina e
// fica gravado no historico do shell.
$config = $pasta . '/config.php';
if (!is_file($config)) {
    fwrite(STDERR, "Nao achei {$config}. E de la que saem POLARIS_API_URL e POLARIS_API_KEY.\n");
    exit(1);
}
require_once $config;

if (!defined('POLARIS_API_URL') || POLARIS_API_URL === '' ||
    !defined('POLARIS_API_KEY') || POLARIS_API_KEY === '') {
    fwrite(STDERR, "POLARIS_API_URL ou POLARIS_API_KEY estao vazias no config.php.\n");
    fwrite(STDERR, "Sem elas nao ha para onde migrar. Preencha as duas e rode de novo.\n");
    exit(1);
}

function lerJson($caminho) {
    if (!is_file($caminho)) return [];
    $b = file_get_contents($caminho);
    if ($b === false || trim($b) === '') return [];
    $d = json_decode($b, true);
    if (json_last_error() !== JSON_ERROR_NONE) {
        fwrite(STDERR, "ERRO: {$caminho} nao e JSON valido (" . json_last_error_msg() . ").\n");
        fwrite(STDERR, "NAO migrei nada. Conserte o arquivo antes.\n");
        exit(2);
    }
    return is_array($d) ? $d : [];
}

$saldos = lerJson($pasta . '/saldos-extra.json');
$planos = lerJson($pasta . '/planos-usuarios.json');
$pontos = lerJson($pasta . '/pontos-usuarios.json');

// O PORTAO. Antes de qualquer outra coisa.
$carimbo = $saldos[CARIMBO_USD] ?? null;
if (!$carimbo && !empty($saldos)) {
    fwrite(STDERR, "PARADO: o saldos-extra.json nao tem o carimbo " . CARIMBO_USD . ".\n");
    fwrite(STDERR, "Isso quer dizer que os saldos ainda estao em REAL.\n");
    fwrite(STDERR, "Rode primeiro:\n");
    fwrite(STDERR, "  php migrar-saldo-para-usd.php {$pasta}/saldos-extra.json --aplicar\n");
    fwrite(STDERR, "Este script nao converte moeda de proposito: converter um arquivo\n");
    fwrite(STDERR, "ja convertido dividiria todos os saldos por 5,10 outra vez.\n");
    exit(3);
}
if (empty($saldos)) {
    echo "Nao ha saldos-extra.json com conteudo. Nada para migrar.\n";
    exit(0);
}

$pessoas = [];
$somaLocal = 0.0;
foreach ($saldos as $slug => $valor) {
    if ($slug === CARIMBO_USD) continue;
    if (!is_int($valor) && !is_float($valor)) {
        fwrite(STDERR, "ERRO: '{$slug}' tem saldo que nao e numero. NAO migrei nada.\n");
        exit(2);
    }
    $somaLocal += (float) $valor;

    $entrada = ['slug' => (string) $slug, 'saldo_usd' => round((float) $valor, 4)];

    // O plano, quando existir. A forma de planos-usuarios.json varia entre
    // string simples e objeto com validade — os dois casos entram.
    if (isset($planos[$slug])) {
        $p = $planos[$slug];
        $nomePlano = is_array($p) ? ($p['plano'] ?? null) : $p;
        $validade  = is_array($p) ? ($p['expira_em'] ?? $p['validade'] ?? null) : null;
        // Os nomes do PHP nao sao os do enum do Prisma. Mapa explicito: um
        // nome que nao esteja aqui vai como nulo, e assinatura nenhuma e
        // criada — melhor sem plano do que com o plano errado.
        $mapa = ['mensal' => 'MONTHLY', 'trimestral' => 'QUARTERLY', 'anual' => 'YEARLY',
                 'monthly' => 'MONTHLY', 'quarterly' => 'QUARTERLY', 'yearly' => 'YEARLY'];
        $planoEnum = $mapa[strtolower((string) $nomePlano)] ?? null;
        if ($planoEnum && $validade) {
            $entrada['plano'] = $planoEnum;
            $entrada['expira_em'] = is_numeric($validade)
                ? gmdate('c', (int) $validade) : (string) $validade;
        }
    }

    // Pontos NAO viram dinheiro. Vao como contagem de credito, que e o que
    // eles sao. Somar pontos ao saldo aqui criaria dolar do nada.
    if (isset($pontos[$slug]) && is_numeric($pontos[$slug])) {
        $entrada['creditos'] = (int) $pontos[$slug];
    }

    $pessoas[] = $entrada;
}

printf("Pasta:    %s\n", $pasta);
printf("Carimbo:  %s\n", $carimbo);
printf("Pessoas:  %d\n", count($pessoas));
printf("Soma:     US$ %.4f\n", $somaLocal);
printf("Modo:     %s\n\n", $aplicar ? 'APLICANDO' : 'ENSAIO (nada sera gravado)');

$corpo = json_encode([
    'seco' => !$aplicar,
    'carimbo_usd' => $carimbo,
    'lote' => 'hostgator-' . gmdate('Ymd-His'),
    'pessoas' => $pessoas,
], JSON_UNESCAPED_UNICODE);

$ch = curl_init(rtrim(POLARIS_API_URL, '/') . '/api/v1/migracao/importar');
curl_setopt_array($ch, [
    CURLOPT_POST => true,
    CURLOPT_POSTFIELDS => $corpo,
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_HTTPHEADER => ['Content-Type: application/json', 'x-polaris-key: ' . POLARIS_API_KEY],
    // Generoso: mil pessoas numa transacao por pessoa leva tempo, e um
    // timeout no meio deixaria metade migrada sem o relatorio de qual metade.
    CURLOPT_TIMEOUT => 300,
]);
$resp = curl_exec($ch);
$http = curl_getinfo($ch, CURLINFO_HTTP_CODE);
$erro = curl_error($ch);
curl_close($ch);

if ($resp === false) {
    fwrite(STDERR, "ERRO de rede: {$erro}\n");
    fwrite(STDERR, "Nada foi migrado. Os arquivos estao intactos.\n");
    exit(4);
}
$r = json_decode($resp, true);
if ($http !== 200 || empty($r['ok'])) {
    fwrite(STDERR, "A API recusou (HTTP {$http}):\n");
    fwrite(STDERR, ($r['erro'] ?? $resp) . "\n");
    if (!empty($r['o_que_fazer'])) fwrite(STDERR, "\n" . $r['o_que_fazer'] . "\n");
    exit(5);
}

printf("Criados:     %d\n", $r['criados'] ?? 0);
printf("Atualizados: %d\n", $r['atualizados'] ?? 0);
printf("Recusados:   %d\n", $r['recusados'] ?? 0);
foreach (($r['relatos'] ?? []) as $rel) {
    if (($rel['acao'] ?? '') === 'recusado') {
        printf("  RECUSADO %s: %s\n", $rel['slug'], $rel['motivo'] ?? '?');
    }
}

if (!$aplicar) {
    echo "\nEnsaio terminado. Nada foi gravado.\n";
    echo "Se os numeros acima estao certos, rode de novo com --aplicar.\n";
    exit(0);
}

// A CONFERENCIA. Migrar sem conferir e o mesmo que nao migrar: ninguem
// descobre o erro ate um cliente reclamar do saldo.
$ch = curl_init(rtrim(POLARIS_API_URL, '/') . '/api/v1/migracao/conferir');
curl_setopt_array($ch, [
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_HTTPHEADER => ['x-polaris-key: ' . POLARIS_API_KEY],
    CURLOPT_TIMEOUT => 60,
]);
$conf = json_decode((string) curl_exec($ch), true);
curl_close($ch);

$somaRemota = (float) ($conf['soma_usd'] ?? -1);
printf("\nSoma no arquivo: US$ %.4f\n", $somaLocal);
printf("Soma no banco:   US$ %.4f\n", $somaRemota);

// Meio centavo de folga: a soma local passa por float do PHP e a remota por
// Decimal do Postgres. Diferenca maior que isso nao e arredondamento, e
// dinheiro que nao chegou.
if (abs($somaLocal - $somaRemota) > 0.005) {
    fwrite(STDERR, "\nAS DUAS SOMAS NAO BATEM. NAO CONGELE NADA.\n");
    fwrite(STDERR, "Os arquivos continuam sendo a verdade. Investigue antes de seguir.\n");
    exit(6);
}
echo "As somas batem.\n";

if (!$congelar) {
    echo "\nOs arquivos JSON continuam ativos (nao passei --congelar).\n";
    echo "E de proposito: o polaris.php ainda LE esses arquivos para tudo, e\n";
    echo "nenhuma tela foi reescrita para ler do Postgres. Congelar agora\n";
    echo "derrubaria o produto. Quando as telas estiverem migradas, rode:\n";
    echo "  php ferramentas/migrar-para-postgres.php {$pasta} --aplicar --congelar\n";
    exit(0);
}

// O congelamento. So a ESCRITA, so os tres arquivos de dinheiro.
$sentinela = $pasta . '/CONGELADO-POS-MIGRACAO';
file_put_contents($sentinela, implode("\n", [
    'Congelado em ' . gmdate('c'),
    'Soma conferida: US$ ' . number_format($somaRemota, 4, '.', ''),
    'Pessoas: ' . (int) ($conf['pessoas'] ?? 0),
    '',
    'Enquanto este arquivo existir, saldos-extra.json, planos-usuarios.json e',
    'pontos-usuarios.json sao SOMENTE LEITURA. Toda tentativa de escrita neles',
    'e recusada e registrada no log de estado.',
    '',
    'Para descongelar: apague este arquivo. E reversivel de proposito — um',
    'congelamento que so o autor do script sabe desfazer e uma armadilha.',
]) . "\n");
echo "\nCongelado. Os tres arquivos de dinheiro viraram somente leitura.\n";
echo "Para desfazer: apague {$sentinela}\n";
