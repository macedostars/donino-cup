<?php
declare(strict_types=1);

/**
 * secret_scan.php — verifica que nenhum segredo real está hardcoded no
 * código. Roda antes de cada go-live. Falha (exit 1) se encontrar algo
 * suspeito que não seja claramente um placeholder.
 *
 * Uso: php php/tools/secret_scan.php
 */

$root = dirname(__DIR__, 2);
$dirs = [$root . '/php', $root . '/sql'];

$placeholderMarkers = ['TROQUE', 'SUA_SENHA', 'TesteGE', 'TROCAR', 'TESTE', 'example.com', 'TesteSenh'];
$suspiciousPattern = '/(SECRET|TOKEN|PASSWORD|SENHA|_KEY)\s*=>?\s*[\'"]([A-Za-z0-9+\/=_\-]{16,})[\'"]/i';

$findings = [];

$iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root . '/php'));
$files = [];
foreach ($iterator as $file) {
    if ($file->isFile() && str_ends_with($file->getFilename(), '.php')) {
        $files[] = $file->getPathname();
    }
}
$iterator2 = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root . '/sql'));
foreach ($iterator2 as $file) {
    if ($file->isFile() && str_ends_with($file->getFilename(), '.sql')) {
        $files[] = $file->getPathname();
    }
}

foreach ($files as $path) {
    $lines = file($path);
    foreach ($lines as $lineNum => $line) {
        if (str_contains($line, 'getenv(')) {
            continue; // credencial lida de env var — correto, não é hardcode
        }
        if (preg_match($suspiciousPattern, $line, $m)) {
            $value = $m[2];
            $isPlaceholder = false;
            foreach ($placeholderMarkers as $marker) {
                if (stripos($value, $marker) !== false) {
                    $isPlaceholder = true;
                    break;
                }
            }
            if (!$isPlaceholder) {
                $findings[] = sprintf('%s:%d — %s', str_replace($root . '/', '', $path), $lineNum + 1, trim($line));
            }
        }
    }
}

if (empty($findings)) {
    echo "PASS — nenhum segredo hardcoded encontrado (" . count($files) . " arquivos verificados).\n";
    exit(0);
}

echo "FALHA — possíveis segredos hardcoded encontrados:\n";
foreach ($findings as $f) {
    echo "  - $f\n";
}
exit(1);
