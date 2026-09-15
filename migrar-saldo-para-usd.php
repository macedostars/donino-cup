<?php
// Converte saldos-extra.json de REAL para DÓLAR, uma vez só. RODA NO SERVIDOR.
//
// POR QUE EXISTE UMA VERSÃO PHP
// A versão em Node (ferramentas/migrar-saldo-para-usd.js) roda na máquina
// de quem desenvolve. Mas o arquivo que precisa ser convertido mora em
// polaris-secrets/ NO SERVIDOR, e hospedagem compartilhada cPanel quase
// nunca tem Node. Ferramenta que não roda onde o arquivo está é
// ferramenta que não conserta nada.
//
// O QUE ELE CONSERTA
// Até 15/09/2026 o saldo extra nascia em real (webhook da MercadoPago
// creditava transaction_amount; resgate de pontos idem) e era gasto em
// dólar (IMAGE_GEN_COST_USD e companhia). Sem conversão entre os dois
// lados. Uma unidade valia R$ 1,00 na entrada e US$ 1,00 na saída: 5,1x.
//
// O código já foi corrigido e credita em dólar. Mas o que JÁ ESTÁ GRAVADO
// continua sendo número de real sendo gasto como dólar — o vazamento
// sobrevive nos saldos antigos até esta passagem rodar.
//
// SÓ LINHA DE COMANDO, NUNCA PELO NAVEGADOR
// Este arquivo mexe em dinheiro. Se alguém subir ele pra dentro do
// public_html por engano e abrir no navegador, ele se recusa e não mostra
// saldo de ninguém. No cPanel: Terminal, ou SSH.
//
// USO:
//   php migrar-saldo-para-usd.php /caminho/polaris-secrets/saldos-extra.json
//   php migrar-saldo-para-usd.php /caminho/.../saldos-extra.json --aplicar
//
// DEPOIS DE RODAR, APAGUE ESTE ARQUIVO DO SERVIDOR.

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    header('Content-Type: text/plain; charset=utf-8');
    echo "Este script so roda por linha de comando.\n";
    echo "Ele mexe em saldo; pelo navegador nao roda e nao mostra nada.\n";
    exit(1);
}

// TEM que bater com COTACAO_USD_BRL do estado.php. O teste
// saldo_extra_test.sh falha se as duas divergirem.
const COTACAO = 5.10;
const CARIMBO = '__migrado_para_usd';

$arquivo = $argv[1] ?? null;
$aplicar = in_array('--aplicar', $argv, true);

if (!$arquivo) {
    fwrite(STDERR, "Falta o caminho do saldos-extra.json.\n");
    fwrite(STDERR, "Uso: php migrar-saldo-para-usd.php <arquivo> [--aplicar]\n");
    exit(1);
}
if (!file_exists($arquivo)) {
    echo "O arquivo {$arquivo} nao existe.\n";
    echo "Isso quer dizer que ninguem tem saldo extra — nao ha nada pra migrar.\n";
    echo "NAO criei nada.\n";
    exit(0);
}

$bruto = file_get_contents($arquivo);
$dados = json_decode($bruto, true);
if (json_last_error() !== JSON_ERROR_NONE) {
    fwrite(STDERR, "ERRO: {$arquivo} nao e JSON valido (" . json_last_error_msg() . ").\n");
    fwrite(STDERR, "NAO escrevi nada. Confira o arquivo a mao antes de tentar de novo.\n");
    exit(2);
}
if (!is_array($dados) || (array_keys($dados) === range(0, count($dados) - 1) && $dados !== [])) {
    fwrite(STDERR, "ERRO: o conteudo nao e um objeto {slug: valor}. NAO escrevi nada.\n");
    exit(2);
}

if (!empty($dados[CARIMBO])) {
    echo "Este arquivo ja foi migrado em {$dados[CARIMBO]}.\n";
    echo "Nao fiz nada — migrar de novo dividiria os saldos uma segunda vez.\n";
    exit(0);
}

$pessoas = array_diff(array_keys($dados), [CARIMBO]);
foreach ($pessoas as $slug) {
    if (!is_int($dados[$slug]) && !is_float($dados[$slug])) {
        fwrite(STDERR, "ERRO: '{$slug}' tem valor que nao e numero. NAO escrevi nada.\n");
        exit(2);
    }
}

printf("Arquivo:  %s\n", $arquivo);
printf("Cotacao:  R$ %.2f por dolar\n", COTACAO);
printf("Pessoas:  %d\n\n", count($pessoas));

$novo = [];
$somaAntes = 0.0; $somaDepois = 0.0;
foreach ($pessoas as $slug) {
    $antes = (float) $dados[$slug];
    $depois = round($antes / COTACAO, 4);
    $novo[$slug] = $depois;
    $somaAntes += $antes; $somaDepois += $depois;
    printf("  %-24s %10s  ->  %10s\n", $slug, rtrim(rtrim(number_format($antes, 4, '.', ''), '0'), '.') ?: '0',
                                              rtrim(rtrim(number_format($depois, 4, '.', ''), '0'), '.') ?: '0');
}
if ($pessoas) {
    printf("  %-24s %10s      %10s\n", '', str_repeat('-', 10), str_repeat('-', 10));
    printf("  %-24s %10.2f  ->  %10.2f\n", 'total', $somaAntes, $somaDepois);
    printf("\n  Em dinheiro: R$ %.2f de saldo vendido continua valendo R$ %.2f de uso.\n",
        $somaAntes, $somaDepois * COTACAO);
    printf("  Antes da correcao, valia R$ %.2f — que e o vazamento.\n", $somaAntes * COTACAO);
} else {
    echo "Nenhum saldo gravado. Nada a converter.\n";
}

if (!$aplicar) {
    echo "\n--- ENSAIO. Nao escrevi nada. ---\n";
    echo "Rode de novo com --aplicar para gravar.\n";
    exit(0);
}

$copia = $arquivo . '.antes-da-migracao-' . date('Y-m-d');
if (!copy($arquivo, $copia)) {
    fwrite(STDERR, "ERRO: nao consegui gravar a copia em {$copia}. NAO escrevi nada.\n");
    exit(2);
}
$novo[CARIMBO] = date('Y-m-d');
$escrito = file_put_contents($arquivo, json_encode($novo, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
if ($escrito === false) {
    fwrite(STDERR, "ERRO: a copia foi feita mas a gravacao falhou. O original esta em {$copia}.\n");
    exit(2);
}
printf("\nCopia do original: %s\n", $copia);
printf("Gravado. Carimbo: %s\n", $novo[CARIMBO]);
echo "\nAgora APAGUE este script do servidor.\n";
