<?php
// Quais constantes lidas pelo código NÃO estão descritas num dado config.
//
// Existe UMA cópia desta regra, e é esta. A suíte config_documentado_test.sh
// chama este arquivo, e o montar-pacote.js também — porque a primeira versão
// da conferência do montador reescreveu a regra em JavaScript, esqueceu o
// filtro de constante interna, e recusou a montagem por 65 falsos positivos.
// Um montador que recusa por engano é um montador que alguém desliga.
//
// A REGRA
//
// Entra na cobrança toda constante lida por defined('NOME'), constant('NOME')
// ou polaris_conector_configurado('NOME'). A terceira forma checa por string,
// e foi ela que escondeu WOO_URL, WOO_CONSUMER_KEY, WOO_CONSUMER_SECRET e
// OPENWA_API_URL de toda busca por 'defined('.
//
// NÃO entra a que o próprio código define com um padrão útil —
// if (!defined(X)) define(X, valor_bom). Essas são internas: caminho de
// arquivo, limite, versão. Documentá-las encheria o config de linha que
// ninguém precisa escrever, e config cheio de ruído é config que não se lê.
// Padrão que é placeholder (COLE_, SEU-, SEU_) não conta como útil: ali o
// código está pedindo um valor de verdade.
//
// Uso: php ferramentas/constantes-que-faltam.php <raiz> <arquivo-de-config>
// Imprime os nomes separados por espaço. Silêncio significa nada faltando.

if (PHP_SAPI !== 'cli') { http_response_code(403); echo "Só roda por linha de comando.\n"; exit(1); }
if ($argc < 3) { fwrite(STDERR, "uso: php ferramentas/constantes-que-faltam.php <raiz> <config>\n"); exit(1); }

$raiz = rtrim($argv[1], '/');
$alvoCaminho = $argv[2];
if (!is_file($alvoCaminho)) { fwrite(STDERR, "não achei: $alvoCaminho\n"); exit(1); }

$fontes = array_merge(
    glob("$raiz/*.php") ?: [],
    glob("$raiz/api/core/*.php") ?: [],
    glob("$raiz/api/club/*.php") ?: [],
    glob("$raiz/auth/*.php") ?: [],
    glob("$raiz/security/*.php") ?: [],
    glob("$raiz/bank/*.php") ?: [],
    glob("$raiz/mart/*.php") ?: [],
    glob("$raiz/calls/*.php") ?: [],
    glob("$raiz/play/*.php") ?: [],
    glob("$raiz/play/services/*.php") ?: [],
    glob("$raiz/connectors/*.php") ?: []
);
$todo = '';
$usadas = [];
foreach ($fontes as $f) {
    // Os próprios configs não contam como fonte: eles DESCREVEM constante,
    // não consomem. Contá-los faria cada um se justificar sozinho.
    $nome = basename($f);
    if ($nome === 'config-referencia-completo.php' || $nome === 'config.php') continue;
    $txt = file_get_contents($f);
    $todo .= "\n" . $txt;
    preg_match_all(
        "/(?:defined\(['\"]|constant\(['\"]|polaris_conector_configurado\(['\"])([A-Z][A-Z0-9_]+)/",
        $txt, $m
    );
    foreach ($m[1] as $c) $usadas[$c] = true;
}

$alvo = file_get_contents($alvoCaminho);
$faltam = [];
foreach (array_keys($usadas) as $c) {
    if (preg_match("/if \(!defined\(['\"]" . $c . "['\"]\)\)\s*\{?\s*define\(['\"]" . $c . "['\"],\s*(.+?)\);/", $todo, $mm)) {
        $v = $mm[1];
        $ehPlaceholder = strpos($v, 'COLE_') !== false
            || strpos($v, 'SEU-') !== false
            || strpos($v, 'SEU_') !== false;
        if (!$ehPlaceholder) continue; // interna, com padrão útil
    }
    if (strpos($alvo, $c) === false) $faltam[] = $c;
}
sort($faltam);
echo implode(' ', $faltam);
