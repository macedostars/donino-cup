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
$origem = __DIR__ . '/../polaris.php';

$codigo = file_get_contents($origem);
if ($codigo === false) {
    fwrite(STDERR, "não consegui ler {$origem}\n");
    exit(1);
}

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

$faltando = array_diff($queridas, array_keys($achadas));
if ($faltando) {
    fwrite(STDERR, "não encontrei no polaris.php: " . implode(', ', $faltando) . "\n");
    exit(1);
}

$conteudo  = "<?php\n// GERADO por tests/extrair_funcoes.php — não edite à mão.\n";
$conteudo .= "// Recortado de polaris.php em " . date('Y-m-d H:i:s') . ".\n\n";
foreach ($queridas as $nome) {
    $conteudo .= $achadas[$nome] . "\n\n";
}

if (file_put_contents($saida, $conteudo) === false) {
    fwrite(STDERR, "não consegui escrever {$saida}\n");
    exit(1);
}
echo "extraídas " . count($achadas) . " funções para {$saida}\n";
