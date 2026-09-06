<?php
declare(strict_types=1);

/**
 * extrair_funcoes.php — recorta funções nomeadas do polaris.php pra um
 * arquivo carregável, usando o tokenizador do próprio PHP (token_get_all),
 * não expressão regular.
 *
 * Existe porque o polaris.php é um front controller: dar require nele
 * EXECUTA a requisição inteira (lê $_SERVER, decide, imprime, sai). Não
 * dá pra carregá-lo só pra chamar uma função — e adaptar o arquivo pra
 * ficar testável significaria testar uma versão que não é a que roda em
 * produção. Recortar preserva o código exatamente como está no arquivo
 * real: se alguém mudar a função, o teste passa a exercitar a versão
 * mudada, que é o comportamento desejado.
 *
 * Uso:
 *   php tests/extrair_funcoes.php <saida.php> <funcao> [funcao...]
 */

if ($argc < 3) {
    fwrite(STDERR, "uso: php tests/extrair_funcoes.php <saida.php> <funcao> [funcao...]\n");
    exit(1);
}

$saida = $argv[1];
$queridas = array_slice($argv, 2);
// Procura em todos os arquivos que definem função de verdade. Era só o
// polaris.php, e passou a ser mais quando as portas de estado saíram dele
// para estado.php e os pontos de entrada deixaram de ter cópias próprias.
$fontes = array_merge(
    [__DIR__ . '/../polaris.php', __DIR__ . '/../estado.php',
     __DIR__ . '/../conectores.php', __DIR__ . '/../cadastro.php',
     __DIR__ . '/../checkout_self_service.php'],
    glob(__DIR__ . '/../api/core/*.php') ?: []
);

// Cada arquivo é tokenizado SEPARADAMENTE. Concatenar parecia mais
// simples e estava errado: basta um deles ter uma tag de fechamento de
// PHP (cadastro.php tem) para todo o resto do fluxo virar HTML aos olhos do
// tokenizador, e as funções dos arquivos seguintes sumirem em silêncio.
$achadas = [];
foreach ($fontes as $origem) {
    if (!is_file($origem)) continue;
    $bruto = file_get_contents($origem);
    if ($bruto === false) continue;
    $achadas += extrair_de($bruto, $queridas);
}

$faltando = array_diff($queridas, array_keys($achadas));
if ($faltando) {
    fwrite(STDERR, "não encontrei nas fontes: " . implode(', ', $faltando) . "\n");
    exit(1);
}

function extrair_de($codigo, array $queridas) {
$tokens = token_get_all($codigo);
$total = count($tokens);
$achadas = [];

for ($i = 0; $i < $total; $i++) {
    if (!is_array($tokens[$i]) || $tokens[$i][0] !== T_FUNCTION) continue;

    // Nome da função vem depois de espaços em branco.
    $j = $i + 1;
    while ($j < $total && is_array($tokens[$j]) && $tokens[$j][0] === T_WHITESPACE) $j++;
    if ($j >= $total || !is_array($tokens[$j]) || $tokens[$j][0] !== T_STRING) continue;

    $nome = $tokens[$j][1];
    if (!in_array($nome, $queridas, true)) continue;

    // Do 'function' até a chave que fecha o corpo.
    $nivel = 0; $abriu = false; $trecho = '';
    for ($k = $i; $k < $total; $k++) {
        $t = $tokens[$k];
        $texto = is_array($t) ? $t[1] : $t;
        $trecho .= $texto;
        if ($texto === '{') { $nivel++; $abriu = true; }
        elseif ($texto === '}') {
            $nivel--;
            if ($abriu && $nivel === 0) break;
        }
    }
    $achadas[$nome] = $trecho;
}
return $achadas;
}

$conteudo  = "<?php\n// GERADO por tests/extrair_funcoes.php — não edite à mão.\n";
$conteudo .= "// Recortado das fontes do repositório em " . date('Y-m-d H:i:s') . ".\n\n";
foreach ($queridas as $nome) {
    $conteudo .= $achadas[$nome] . "\n\n";
}

if (file_put_contents($saida, $conteudo) === false) {
    fwrite(STDERR, "não consegui escrever {$saida}\n");
    exit(1);
}
echo "extraídas " . count($achadas) . " funções para {$saida}\n";
