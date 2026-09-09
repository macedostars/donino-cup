<?php
declare(strict_types=1);

// ============================================================
// ARQUIVO TEMPORÁRIO DE DIAGNÓSTICO — polaris-secrets/ultima-atividade.json
// ============================================================
// NÃO é parte do runtime do Polaris. É só uma casca fina que faz pelo
// navegador o equivalente a "ls -la" + "cat" + um teste de escrita,
// porque esta conta não tem SSH/terminal.
//
// DELETE ESTE ARQUIVO DO SERVIDOR ASSIM QUE COPIAR A SAÍDA. Ele fica
// na pasta pública (starspolaris.com/) só o tempo necessário pra rodar
// este diagnóstico uma vez — não deixe publicado depois.
// ============================================================

$TOKEN_ESPERADO = '785a412acea64ef27635ec5a8853e089777f1f30ebd2b463';

if (!hash_equals($TOKEN_ESPERADO, $_GET['token'] ?? '')) {
    http_response_code(403);
    header('Content-Type: text/plain; charset=utf-8');
    echo "Acesso negado.";
    exit;
}

header('Content-Type: text/plain; charset=utf-8');

// Este arquivo fica em starspolaris.com/ (raiz pública, mesma
// profundidade de cadastro.php) — polaris-secrets/ é irmã dessa
// pasta na raiz da conta, por isso só 1 "../".
$pastaSecrets = __DIR__ . '/../polaris-secrets';
$arquivo = $pastaSecrets . '/ultima-atividade.json';

echo "=== DIAGNÓSTICO: polaris-secrets/ultima-atividade.json ===\n";
echo "Caminho resolvido (real): " . (realpath($arquivo) ?: '(ainda não existe / sem acesso)') . "\n";
echo "Caminho resolvido (pasta secrets): " . (realpath($pastaSecrets) ?: '(não existe / sem acesso)') . "\n\n";

// ------------------------------------------------------------
// 1) Equivalente a "ls -la" — existência, tamanho, data, permissões
// ------------------------------------------------------------
echo "--- 1) EXISTÊNCIA / METADADOS (equivalente a ls -la) ---\n";

if (!file_exists($arquivo)) {
    echo "NÃO EXISTE neste caminho.\n";
} else {
    clearstatcache(true, $arquivo);

    $tamanho = filesize($arquivo);
    $mtime = filemtime($arquivo);
    $perms = fileperms($arquivo);

    // Monta string simbólica tipo "-rw-r--r--", igual ls -la
    $tipo = is_link($arquivo) ? 'l' : (is_dir($arquivo) ? 'd' : '-');
    $flags = [
        'r' => $perms & 0x0100, 'w' => $perms & 0x0080, 'x' => $perms & 0x0040,
    ];
    $simbolico = $tipo;
    $simbolico .= ($perms & 0x0100) ? 'r' : '-';
    $simbolico .= ($perms & 0x0080) ? 'w' : '-';
    $simbolico .= ($perms & 0x0040) ? 'x' : '-';
    $simbolico .= ($perms & 0x0020) ? 'r' : '-';
    $simbolico .= ($perms & 0x0010) ? 'w' : '-';
    $simbolico .= ($perms & 0x0008) ? 'x' : '-';
    $simbolico .= ($perms & 0x0004) ? 'r' : '-';
    $simbolico .= ($perms & 0x0002) ? 'w' : '-';
    $simbolico .= ($perms & 0x0001) ? 'x' : '-';

    echo "Existe: SIM\n";
    echo "Tamanho: {$tamanho} bytes" . ($tamanho === 0 ? "  <-- VAZIO" : "") . "\n";
    echo "Última modificação: " . date('Y-m-d H:i:s', $mtime) . " (" . $mtime . ")\n";
    echo "Há quanto tempo: " . round((time() - $mtime) / 60, 1) . " minutos atrás\n";
    echo "Permissões (octal): " . substr(sprintf('%o', $perms), -4) . "\n";
    echo "Permissões (simbólico): {$simbolico}\n";
    echo "is_readable(): " . (is_readable($arquivo) ? 'sim' : 'NÃO') . "\n";
    echo "is_writable(): " . (is_writable($arquivo) ? 'sim' : 'NÃO') . "\n";

    if (function_exists('posix_getpwuid') && function_exists('fileowner')) {
        $ownerInfo = @posix_getpwuid(fileowner($arquivo));
        $groupInfo = @posix_getgrgid(filegroup($arquivo));
        echo "Dono: " . ($ownerInfo['name'] ?? fileowner($arquivo)) . "\n";
        echo "Grupo: " . ($groupInfo['name'] ?? filegroup($arquivo)) . "\n";
    } else {
        echo "Dono/Grupo: função posix_* indisponível neste PHP, não dá pra checar por aqui.\n";
    }
}

echo "\n--- Permissões da PASTA polaris-secrets/ (o que importa pra criar/reescrever arquivo) ---\n";
if (!is_dir($pastaSecrets)) {
    echo "Pasta polaris-secrets/ NÃO ENCONTRADA no caminho esperado.\n";
} else {
    clearstatcache(true, $pastaSecrets);
    $permsDir = fileperms($pastaSecrets);
    echo "Permissões da pasta (octal): " . substr(sprintf('%o', $permsDir), -4) . "\n";
    echo "is_writable() na pasta: " . (is_writable($pastaSecrets) ? 'sim' : 'NÃO') . "\n";
}

// ------------------------------------------------------------
// 2) Equivalente a "cat" — conteúdo real
// ------------------------------------------------------------
echo "\n--- 2) CONTEÚDO REAL (equivalente a cat) ---\n";
if (!file_exists($arquivo)) {
    echo "(arquivo não existe, nada pra mostrar)\n";
} else {
    $conteudoBruto = @file_get_contents($arquivo);
    if ($conteudoBruto === false) {
        echo "FALHA AO LER o arquivo (file_get_contents retornou false, apesar de file_exists=true) — indício de permissão de leitura negada na prática.\n";
    } elseif ($conteudoBruto === '') {
        echo "Arquivo existe mas está VAZIO (0 bytes de conteúdo).\n";
    } else {
        $decodificado = json_decode($conteudoBruto, true);
        if (json_last_error() === JSON_ERROR_NONE) {
            echo "JSON válido. Conteúdo formatado:\n";
            echo json_encode($decodificado, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE) . "\n";
            echo "\nTotal de pessoas registradas: " . count($decodificado) . "\n";
            if (count($decodificado) > 0) {
                echo "Resumo (slug => última atividade):\n";
                foreach ($decodificado as $slug => $ts) {
                    $quandoFoi = is_numeric($ts) ? date('Y-m-d H:i:s', (int)$ts) . " (" . round((time() - (int)$ts) / 60, 1) . " min atrás)" : "(valor inesperado: " . var_export($ts, true) . ")";
                    echo "  - {$slug}: {$quandoFoi}\n";
                }
            }
        } else {
            echo "JSON INVÁLIDO / CORROMPIDO — json_last_error(): " . json_last_error_msg() . "\n";
            echo "Conteúdo bruto (primeiros 2000 caracteres):\n";
            echo substr($conteudoBruto, 0, 2000) . "\n";
        }
    }
}

// ------------------------------------------------------------
// 3) Teste real de escrita — NÃO mexe no arquivo real, usa um
//    arquivo descartável na MESMA pasta, mesma permissão efetiva.
// ------------------------------------------------------------
echo "\n--- 3) TESTE DE ESCRITA REAL (arquivo separado, não mexe nos dados reais) ---\n";
$arquivoTeste = $pastaSecrets . '/_teste-escrita-diagnostico-' . bin2hex(random_bytes(4)) . '.tmp';
$valorTeste = 'diagnostico-' . date('Y-m-d-H-i-s') . '-' . bin2hex(random_bytes(4));

$escreveu = @file_put_contents($arquivoTeste, $valorTeste, LOCK_EX);
if ($escreveu === false) {
    echo "FALHA AO ESCREVER — @file_put_contents retornou false. Confirma permissão de escrita negada na prática (não é suposição, é o resultado real agora).\n";
} else {
    echo "Escrita OK ({$escreveu} bytes gravados em " . basename($arquivoTeste) . ").\n";
    $releu = @file_get_contents($arquivoTeste);
    if ($releu === $valorTeste) {
        echo "Releitura confirmou o valor gravado — escrita E leitura funcionam de verdade agora, neste exato momento.\n";
    } else {
        echo "Escreveu mas a releitura NÃO bateu com o valor esperado (esperado: '{$valorTeste}', leu: " . var_export($releu, true) . ") — merece atenção.\n";
    }
    $apagou = @unlink($arquivoTeste);
    echo "Limpeza do arquivo de teste: " . ($apagou ? "removido com sucesso" : "FALHOU AO REMOVER — apague manualmente: {$arquivoTeste}") . "\n";
}

echo "\n=== FIM DO DIAGNÓSTICO ===\n";
