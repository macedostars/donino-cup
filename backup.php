<?php
// ============================================================
// BACKUP.PHP — Cópia de segurança diária, automática
// ============================================================
// Rodado via CRON JOB do cPanel (não é acessado pelo navegador).
// Zipa os arquivos de polaris-secrets/ (memória, custos, conectores,
// etc — tudo, exceto as chaves de API do config.php) e envia por
// e-mail pro admin. Também guarda uma cópia local com rotação (só os
// últimos 7 dias), como segunda camada.
//
// BUG CORRIGIDO: até aqui, o backup só cobria polaris-secrets/ — os
// arquivos de mídia de produção (vídeos de núcleo/boot/chat-bg, imagens
// do mascote, ícones do PWA, sw.js, manifest.json) nunca entravam em
// nenhum backup. Cada vídeo é trabalho de produção real, não só um
// arquivo estático qualquer — perder isso por falta de backup seria
// perder o trabalho de verdade, não só configuração recriável. Agora
// gera um SEGUNDO zip (backup-midia-*.zip), separado do de segredos —
// muda com muito menos frequência que os dados administrativos, então
// não faz sentido misturar no mesmo arquivo nem na mesma lógica de
// rotação/tamanho.
//
// Como agendar no cPanel:
// 1. cPanel → "Cron Jobs"
// 2. Adiciona um novo: rodar 1x por dia (ex: todo dia às 03:00)
// 3. Comando: php /home2/SEU_USUARIO/starspolaris.com/api/backup.php
//    (troca SEU_USUARIO pelo usuário certo do seu cPanel)
// ============================================================

// Mesma busca de profundidade do polaris.php: um deploy na raiz
// (starspolaris.com/api/) sobe 2 níveis até /home2/serg6465 e acha a pasta
// irmã polaris-secrets; um deploy em pasta separada (ex.: 3.0/api/) está 1
// nível mais fundo e precisa subir 3. Com o caminho fixo de 2 níveis, este
// script morria calado fora da raiz — e um backup que não roda é pior que
// nenhum, porque ninguém percebe.
$polarisBackupSecretsDir = null;
foreach ([__DIR__ . '/../../polaris-secrets', __DIR__ . '/../../../polaris-secrets', __DIR__ . '/../polaris-secrets'] as $candidatoSecrets) {
    if (is_dir($candidatoSecrets) && is_file($candidatoSecrets . '/config.php')) {
        $polarisBackupSecretsDir = $candidatoSecrets;
        break;
    }
}
if ($polarisBackupSecretsDir === null) {
    // error_log em vez de STDERR: a constante STDERR só existe na SAPI CLI, e
    // a checagem de CLI deste script vem mais abaixo — escrever nela aqui
    // quebraria o próprio aviso quando alguém abrisse o arquivo pelo navegador.
    error_log('backup.php: pasta polaris-secrets nao encontrada a partir de ' . __DIR__);
    if (php_sapi_name() !== 'cli') { http_response_code(500); }
    exit(1);
}
require_once $polarisBackupSecretsDir . '/config.php';

// Só roda por linha de comando (CRON), nunca pelo navegador — proteção
// extra, já que esse script mexe com arquivo sensível.
if (php_sapi_name() !== 'cli') {
    http_response_code(403);
    echo 'Acesso negado.';
    exit;
}

$pastaSecrets = $polarisBackupSecretsDir;
$pastaBackups = $pastaSecrets . '/backups';
if (!is_dir($pastaBackups)) mkdir($pastaBackups, 0700, true);

$dataHoje = date('Y-m-d');
$nomeZip = "backup-polaris-{$dataHoje}.zip";
$caminhoZip = $pastaBackups . '/' . $nomeZip;

// --- Monta o ZIP com tudo de polaris-secrets (incluindo subpastas), EXCETO config.php e backups/
// (as chaves de API não devem estar no backup por e-mail) ---
$zip = new ZipArchive();
if ($zip->open($caminhoZip, ZipArchive::CREATE | ZipArchive::OVERWRITE) === true) {
    $realSecrets = realpath($pastaSecrets) ?: $pastaSecrets;
    $itSecrets = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($realSecrets, FilesystemIterator::SKIP_DOTS),
        RecursiveIteratorIterator::SELF_FIRST
    );
    foreach ($itSecrets as $item) {
        if (!$item->isFile()) continue;
        $caminhoAbs = $item->getPathname();
        $rel = ltrim(str_replace('\\', '/', substr($caminhoAbs, strlen($realSecrets))), '/');
        if ($rel === '' || $rel === 'config.php' || strpos($rel, 'backups/') === 0) continue;
        $zip->addFile($caminhoAbs, $rel);
    }
    if (!$zip->close() || !is_file($caminhoZip) || filesize($caminhoZip) === 0) {
        error_log("backup.php: falha ao finalizar ou gravar {$caminhoZip}");
        echo "Falha ao finalizar o ZIP de segredos.\n";
        exit(1);
    }
    @chmod($caminhoZip, 0600);
    echo "Backup criado: {$nomeZip}\n";
} else {
    echo "Falha ao criar o ZIP.\n";
    exit(1);
}

// --- Rotação: apaga backups com mais de 7 dias ---
foreach (glob($pastaBackups . '/backup-polaris-*.zip') ?: [] as $antigo) {
    if (filemtime($antigo) < strtotime('-7 days')) {
        @unlink($antigo);
    }
}

// --- Segundo ZIP: arquivos de mídia de produção (public_html) ---
// Suporta execução a partir de public_html/api ou diretamente da raiz public_html.
$pastaPublicHtml = is_file(__DIR__ . '/index.html') ? __DIR__ : (__DIR__ . '/..');
$nomeZipMidia = "backup-midia-{$dataHoje}.zip";
$caminhoZipMidia = $pastaBackups . '/' . $nomeZipMidia;
$pastasMidia = ['videos', 'mascote', 'midia'];
$arquivosMidiaRaiz = ['urso-mascote.png', 'icone-192.png', 'icone-180.png', 'sw.js', 'manifest.json'];

$zipMidia = new ZipArchive();
$midiaOk = false;
$arquivosMidiaAdicionados = 0;
if ($zipMidia->open($caminhoZipMidia, ZipArchive::CREATE | ZipArchive::OVERWRITE) === true) {
    foreach ($pastasMidia as $pasta) {
        $caminhoPasta = $pastaPublicHtml . '/' . $pasta;
        if (!is_dir($caminhoPasta)) continue;
        $realMidiaPasta = realpath($caminhoPasta) ?: $caminhoPasta;
        $itMidia = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($realMidiaPasta, FilesystemIterator::SKIP_DOTS),
            RecursiveIteratorIterator::SELF_FIRST
        );
        foreach ($itMidia as $itemM) {
            if (!$itemM->isFile()) continue;
            $absM = $itemM->getPathname();
            $relM = ltrim(str_replace('\\', '/', substr($absM, strlen($realMidiaPasta))), '/');
            if ($relM !== '' && $zipMidia->addFile($absM, $pasta . '/' . $relM)) {
                $arquivosMidiaAdicionados++;
            }
        }
    }
    foreach ($arquivosMidiaRaiz as $nomeArquivo) {
        $caminhoArquivo = $pastaPublicHtml . '/' . $nomeArquivo;
        if (is_file($caminhoArquivo) && $zipMidia->addFile($caminhoArquivo, $nomeArquivo)) {
            $arquivosMidiaAdicionados++;
        }
    }
    $fechouMidia = $zipMidia->close();
    if ($arquivosMidiaAdicionados === 0) {
        echo "Nenhum arquivo de mídia encontrado para compactar.\n";
    } elseif ($fechouMidia && is_file($caminhoZipMidia) && filesize($caminhoZipMidia) > 0) {
        @chmod($caminhoZipMidia, 0600);
        $midiaOk = true;
        echo "Backup de mídia criado: {$nomeZipMidia}\n";
    } else {
        error_log("backup.php: falha ao fechar o ZIP de mídia {$caminhoZipMidia}");
        echo "Falha ao finalizar o ZIP de mídia.\n";
    }
} else {
    echo "Falha ao criar o ZIP de mídia.\n";
}

foreach (glob($pastaBackups . '/backup-midia-*.zip') as $antigo) {
    if (filemtime($antigo) < strtotime('-7 days')) {
        @unlink($antigo);
    }
}

// Mídia muda bem menos que os dados administrativos (um vídeo novo é
// evento raro, não diário) — reenviar os mesmos MBs por e-mail todo dia
// é desperdício e engorda o risco de estourar limite de anexo do Gmail
// à toa. Só entra no e-mail quando o conteúdo realmente mudou desde o
// último envio (hash do zip comparado a um marcador salvo); a cópia
// local (com a mesma rotação de 7 dias de sempre) continua sendo feita
// TODO santo dia, independente disso.
$marcadorHashMidia = $pastaBackups . '/.ultimo-hash-midia-enviado';
$hashMidiaAtual = $midiaOk ? md5_file($caminhoZipMidia) : null;
$hashMidiaAnterior = file_exists($marcadorHashMidia) ? trim(file_get_contents($marcadorHashMidia)) : null;
$midiaMudou = $midiaOk && $hashMidiaAtual !== $hashMidiaAnterior;

// Trava de tamanho: base64 infla o arquivo em ~33% dentro do e-mail;
// a maioria dos provedores (Gmail incluso) rejeita mensagem acima de
// ~25MB no total. Sem essa trava, um dia com vídeo novo grande demais
// faria o e-mail inteiro falhar silenciosamente (nem o zip de segredos,
// que é pequeno e crítico, chegaria). Acima do limite: mídia fica só
// na cópia local, e o log abaixo avisa isso claramente — nunca falha
// silenciosa.
define('BACKUP_MIDIA_LIMITE_MB', 15);
$midiaGrandeDemais = $midiaOk && (filesize($caminhoZipMidia) > BACKUP_MIDIA_LIMITE_MB * 1024 * 1024);
$anexarMidiaNoEmail = $midiaOk && $midiaMudou && !$midiaGrandeDemais;

if ($midiaOk && $midiaGrandeDemais) {
    echo "Mídia mudou mas passou de " . BACKUP_MIDIA_LIMITE_MB . "MB — fica só na cópia local, não vai por e-mail.\n";
} elseif ($midiaOk && !$midiaMudou) {
    echo "Mídia sem mudança desde o último e-mail — cópia local atualizada, e-mail não reenviado.\n";
}

// --- Envia por e-mail (segunda cópia, fora do servidor) ---
// Usa a mesma lógica de SMTP do Gmail, mas com a credencial do ADMIN
// (precisa o admin ter conectado o próprio Gmail em "+" → Conectores)
define('CONECTORES_PESSOAIS_FILE', $pastaSecrets . '/conectores-pessoais.enc');
function polaris_decrypt_backup($encoded) {
    if (!defined('POLARIS_ENCRYPTION_KEY') || POLARIS_ENCRYPTION_KEY === '') return null;
    if (!is_string($encoded) || trim($encoded) === '') return null;
    $raw = base64_decode(trim($encoded), true);
    if ($raw === false || strlen($raw) < 49) return null;
    $mac = substr($raw, 0, 32);
    $iv = substr($raw, 32, 16);
    $cipherText = substr($raw, 48);
    $macKey = hash_hmac('sha256', 'polaris-hmac-v1', POLARIS_ENCRYPTION_KEY, true);
    $macEsperado = hash_hmac('sha256', $iv . $cipherText, $macKey, true);
    if (!hash_equals($macEsperado, $mac)) {
        return null;
    }
    $plain = openssl_decrypt($cipherText, 'aes-256-cbc', POLARIS_ENCRYPTION_KEY, 0, $iv);
    return $plain === false ? null : $plain;
}

$slugsAdmins = [];
if (defined('POLARIS_USERS') && is_array(POLARIS_USERS)) {
    foreach (POLARIS_USERS as $info) {
        if (!empty($info['admin']) && !empty($info['slug'])) {
            $slugsAdmins[] = (string)$info['slug'];
        }
    }
}
$arqAdminsExtra = $pastaSecrets . '/admins-extra.json';
if (is_file($arqAdminsExtra)) {
    $extras = json_decode((string)@file_get_contents($arqAdminsExtra), true);
    if (is_array($extras)) {
        $agora = time();
        foreach ($extras as $adm) {
            if (!is_array($adm) || !empty($adm['revogado_em']) || ($adm['status'] ?? 'ativo') !== 'ativo') continue;
            if (!empty($adm['expira_em']) && strtotime((string)$adm['expira_em']) !== false && strtotime((string)$adm['expira_em']) < $agora) continue;
            if (!empty($adm['slug'])) {
                $slugsAdmins[] = (string)$adm['slug'];
            }
        }
    }
}
$slugsAdmins = array_values(array_unique($slugsAdmins));

$emailEnviado = false;
if (!empty($slugsAdmins) && file_exists(CONECTORES_PESSOAIS_FILE)) {
    $encoded = (string)@file_get_contents(CONECTORES_PESSOAIS_FILE);
    $raw = polaris_decrypt_backup($encoded);
    $todosConectores = $raw ? (json_decode($raw, true) ?: []) : [];
    $credGmail = null;
    foreach ($slugsAdmins as $candSlug) {
        if (!empty($todosConectores[$candSlug]['gmail']['email']) && !empty($todosConectores[$candSlug]['gmail']['app_password'])) {
            $credGmail = $todosConectores[$candSlug]['gmail'];
            break;
        }
    }

    if ($credGmail && !empty($credGmail['email']) && !empty($credGmail['app_password'])) {
        $destinoBruto = (defined('BACKUP_EMAIL_DESTINO') && trim((string)BACKUP_EMAIL_DESTINO) !== '' && strpos((string)BACKUP_EMAIL_DESTINO, 'COLE_') !== 0)
            ? (string)BACKUP_EMAIL_DESTINO
            : (string)$credGmail['email'];
        $destino = str_replace(["\r", "\n"], '', trim($destinoBruto));
        $emailRemetente = str_replace(["\r", "\n"], '', trim((string)$credGmail['email']));
        $senhaApp = str_replace([' ', "\r", "\n"], '', (string)$credGmail['app_password']);

        if (filter_var($destino, FILTER_VALIDATE_EMAIL) && filter_var($emailRemetente, FILTER_VALIDATE_EMAIL)) {
            $zipBase64 = base64_encode((string)file_get_contents($caminhoZip));
            $boundary = md5(uniqid('', true));

            $conexao = @stream_socket_client('ssl://smtp.gmail.com:465', $codErro, $msgErro, 15);
            if ($conexao) {
                stream_set_timeout($conexao, 20);
                $lerResposta = function () use ($conexao): string {
                    $resp = '';
                    while (($linha = fgets($conexao, 515)) !== false) {
                        $resp .= $linha;
                        if (strlen($linha) < 4 || $linha[3] !== '-') break;
                    }
                    return $resp;
                };
                $esperaCodigo = function (array $codigos) use ($lerResposta): bool {
                    $r = $lerResposta();
                    foreach ($codigos as $c) {
                        if (strpos($r, (string)$c) === 0) return true;
                    }
                    error_log('backup.php SMTP falhou: ' . trim($r));
                    return false;
                };
                $enviar = function (string $cmd) use ($conexao): void {
                    fwrite($conexao, $cmd . "\r\n");
                };

                $okSmtp = $esperaCodigo([220]);
                if ($okSmtp) { $enviar('EHLO starspolaris.com'); $okSmtp = $esperaCodigo([250]); }
                if ($okSmtp) { $enviar('AUTH LOGIN'); $okSmtp = $esperaCodigo([334]); }
                if ($okSmtp) { $enviar(base64_encode($emailRemetente)); $okSmtp = $esperaCodigo([334]); }
                if ($okSmtp) { $enviar(base64_encode($senhaApp)); $okSmtp = $esperaCodigo([235]); }
                if ($okSmtp) { $enviar("MAIL FROM:<{$emailRemetente}>"); $okSmtp = $esperaCodigo([250]); }
                if ($okSmtp) { $enviar("RCPT TO:<{$destino}>"); $okSmtp = $esperaCodigo([250, 251]); }
                if ($okSmtp) { $enviar('DATA'); $okSmtp = $esperaCodigo([354]); }

                if ($okSmtp) {
                    $textoAviso = "Backup automático em anexo.";
                    $textoAviso .= $anexarMidiaNoEmail ? "\r\nInclui também os arquivos de mídia (vídeos/imagens) que mudaram desde o último backup." : "";
                    $corpo = "Subject: Backup diário do Polaris - {$dataHoje}\r\n";
                    $corpo .= "From: {$emailRemetente}\r\nTo: {$destino}\r\n";
                    $corpo .= "MIME-Version: 1.0\r\nContent-Type: multipart/mixed; boundary=\"{$boundary}\"\r\n\r\n";
                    $corpo .= "--{$boundary}\r\nContent-Type: text/plain; charset=UTF-8\r\n\r\n{$textoAviso}\r\n\r\n";
                    $corpo .= "--{$boundary}\r\nContent-Type: application/zip; name=\"{$nomeZip}\"\r\nContent-Transfer-Encoding: base64\r\nContent-Disposition: attachment; filename=\"{$nomeZip}\"\r\n\r\n";
                    $corpo .= chunk_split($zipBase64);
                    if ($anexarMidiaNoEmail) {
                        $zipMidiaBase64 = base64_encode((string)file_get_contents($caminhoZipMidia));
                        $corpo .= "--{$boundary}\r\nContent-Type: application/zip; name=\"{$nomeZipMidia}\"\r\nContent-Transfer-Encoding: base64\r\nContent-Disposition: attachment; filename=\"{$nomeZipMidia}\"\r\n\r\n";
                        $corpo .= chunk_split($zipMidiaBase64);
                    }
                    $corpo .= "\r\n--{$boundary}--\r\n.";
                    $enviar($corpo);
                    $emailEnviado = $esperaCodigo([250]);
                }
                $enviar('QUIT');
                fclose($conexao);
            }
        }
    }
}

// Só atualiza o marcador de "já mandei essa versão da mídia" se o
// e-mail realmente saiu com ela anexada — se o envio falhar, tenta de
// novo no próximo dia em vez de achar que já mandou.
if ($emailEnviado && $anexarMidiaNoEmail) {
    file_put_contents($marcadorHashMidia, $hashMidiaAtual);
}

echo $emailEnviado ? "Backup enviado por e-mail.\n" : "Backup salvo só localmente (conecta o Gmail do admin pra também enviar por e-mail).\n";
