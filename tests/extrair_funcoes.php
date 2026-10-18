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
$queridas = array_values(array_filter(array_slice($argv, 2), function ($a) {
    return strpos($a, '--') !== 0;
}));
// Procura em todos os arquivos que definem função de verdade. Era só o
// polaris.php, e passou a ser mais quando as portas de estado saíram dele
// para estado.php e os pontos de entrada deixaram de ter cópias próprias.
$fontes = array_merge(
    [__DIR__ . '/../polaris.php', __DIR__ . '/../estado.php',
     __DIR__ . '/../conectores.php', __DIR__ . '/../cadastro.php',
     __DIR__ . '/../checkout_self_service.php', __DIR__ . '/../openwa.php'],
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

// DEPENDÊNCIAS, PUXADAS SOZINHAS.
//
// O DIA EM QUE ISTO PASSOU A SER NECESSÁRIO
// polaris_json_transacao ganhou duas chamadas novas: polaris_estado_congelado
// (o congelamento pós-migração) e polaris_extrato_lancar (a linha do extrato).
// Quinze suítes recortavam a transação sozinha, e todas as quinze morreram de
// uma vez com "Call to undefined function" — não porque o código estivesse
// errado, mas porque o andaime não sabia que a função tinha crescido.
//
// A correção errada seria abrir as quinze suítes e acrescentar os nomes na
// mão. Aí a próxima função que ganhasse uma chamada quebraria de novo, e a
// lista de cada suíte apodreceria em silêncio — a mesma doença dos 33 guias
// e da lista de constantes escrita a dedo.
//
// A correção certa é esta: depois de recortar o que foi pedido, olhar dentro
// do que foi recortado, achar as chamadas a outras polaris_* que existam nas
// fontes, e puxá-las também. Repete até não achar nada novo.
//
// --sem-dependencias desliga o puxão, e existe para porta_unica_test.sh: ela
// prova que nenhuma função de DOMÍNIO chama fopen() direto. Com o puxão
// ligado, o recorte trazia junto a própria porta, polaris_json_transacao, que
// obviamente chama fopen(): é o trabalho dela. A suíte então acusava a porta
// de violar a regra que a porta existe para impor. O andaime não pode mudar o
// que a medição significa.
$semDependencias = in_array('--sem-dependencias', $argv, true);
$rodada = 0;
do {
    if ($semDependencias) break;
    $novas = [];
    foreach ($achadas as $corpo) {
        if (preg_match_all('/\b(polaris_[a-z0-9_]+)\s*\(/i', $corpo, $m)) {
            foreach ($m[1] as $chamada) {
                if (isset($achadas[$chamada]) || in_array($chamada, $novas, true)) continue;
                $novas[] = $chamada;
            }
        }
    }
    if (!$novas) break;
    $antes = count($achadas);
    foreach ($fontes as $origem) {
        if (!is_file($origem)) continue;
        $bruto = file_get_contents($origem);
        if ($bruto === false) continue;
        // += e não array_merge: preserva a PRIMEIRA definição encontrada,
        // que é a canônica (estado.php vem antes das cópias mortas).
        $achadas += extrair_de($bruto, $novas);
    }
    // Sem esta parada, uma chamada a função que não existe em fonte nenhuma
    // (uma nativa que case com o padrão, um stub do próprio teste) faria
    // este laço rodar para sempre procurando o que nunca vai achar.
    if (count($achadas) === $antes) break;
} while (++$rodada < 12);

// Só o que a suíte PEDIU é obrigatório. Dependência que não apareceu em
// fonte nenhuma costuma ser um stub definido pelo próprio teste
// (polaris_estado_log, polaris_log_error) — e exigir essas quebraria tudo.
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
// Percorre $achadas, e não $queridas: as dependências puxadas acima também
// precisam sair no arquivo. A ordem não importa — declaração de função no
// topo do arquivo é içada pelo PHP antes de qualquer linha executar.
foreach ($achadas as $nome => $corpo) {
    if (in_array($nome, $queridas, true)) {
        // O que a suíte PEDIU sai cru. É esse código que ela quer exercitar.
        $conteudo .= $corpo . "\n\n";
        continue;
    }
    // Dependência puxada sozinha sai atrás de function_exists.
    //
    // POR QUÊ: várias suítes definem DUBLÊS de propósito no base.php delas —
    // polaris_todos_usuarios devolvendo três pessoas de mentira, por exemplo.
    // Sem o guarda, a versão de verdade puxada por transitividade chegava
    // depois e o PHP morria com "Cannot redeclare". Com ele, o dublê da
    // suíte vence, que é exatamente o que a suíte queria.
    $conteudo .= "if (!function_exists('{$nome}')) {\n" . $corpo . "\n}\n\n";
}

if (file_put_contents($saida, $conteudo) === false) {
    fwrite(STDERR, "não consegui escrever {$saida}\n");
    exit(1);
}
echo "extraídas " . count($achadas) . " funções para {$saida}\n";
