<?php
declare(strict_types=1);

/**
 * conector-worker.php — executa UMA ação de conector (Discord, Telegram
 * ou Gmail), isolado num processo separado. Não importa polaris.php,
 * config.php nem nenhum arquivo do resto do sistema — só sabe fazer a
 * chamada de rede específica que recebeu.
 *
 * Chamado pelo polaris_sandbox_conector() via proc_open(), nunca direto.
 * Recebe { tipo, params, credenciais } via STDIN — nunca por argumento
 * de linha de comando (fica visível via `ps aux` pra outros usuários
 * do mesmo servidor compartilhado).
 */

$entrada = stream_get_contents(STDIN);
$dados = json_decode($entrada, true);

if (!is_array($dados) || !isset($dados['tipo'], $dados['params'], $dados['credenciais'])) {
    echo json_encode(['ok' => false, 'erro' => 'payload inválido pro worker de conector']);
    exit;
}

$tipo = $dados['tipo'];
$params = $dados['params'];
$cred = $dados['credenciais'];

try {
    switch ($tipo) {
        case 'discord':
            $canalId = trim((string)($cred['canal_id'] ?? ''));
            $botToken = str_replace(["\r", "\n", "\0"], '', trim((string)($cred['bot_token'] ?? '')));
            if (!preg_match('/^[a-zA-Z0-9_-]{1,64}$/', $canalId) || $botToken === '') {
                echo json_encode(['ok' => false, 'erro' => 'credencial Discord inválida']);
                break;
            }
            $ch = curl_init('https://discord.com/api/v10/channels/' . rawurlencode($canalId) . '/messages');
            curl_setopt_array($ch, [
                CURLOPT_RETURNTRANSFER => true, CURLOPT_POST => true,
                CURLOPT_POSTFIELDS => json_encode(['content' => (string)($params['mensagem'] ?? '')]),
                CURLOPT_HTTPHEADER => ['Content-Type: application/json', 'Authorization: Bot ' . $botToken],
                CURLOPT_CONNECTTIMEOUT => 10,
                CURLOPT_TIMEOUT => 15,
            ]);
            $resp = curl_exec($ch);
            if ($resp === false) {
                $errMsg = curl_error($ch);
                curl_close($ch);
                echo json_encode(['ok' => false, 'erro' => 'falha de rede Discord: ' . $errMsg]);
                break;
            }
            $codigo = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
            curl_close($ch);
            echo json_encode(['ok' => $codigo >= 200 && $codigo < 300, 'resposta' => json_decode($resp, true)]);
            break;

        case 'telegram':
            $botTokenT = trim((string)($cred['bot_token'] ?? ''));
            if (!preg_match('/^[0-9]{5,15}:[a-zA-Z0-9_-]{20,80}$/', $botTokenT)) {
                echo json_encode(['ok' => false, 'erro' => 'bot_token Telegram inválido']);
                break;
            }
            $ch = curl_init('https://api.telegram.org/bot' . rawurlencode($botTokenT) . '/sendMessage');
            curl_setopt_array($ch, [
                CURLOPT_RETURNTRANSFER => true, CURLOPT_POST => true,
                CURLOPT_POSTFIELDS => json_encode(['chat_id' => $cred['chat_id'] ?? '', 'text' => (string)($params['mensagem'] ?? '')]),
                CURLOPT_HTTPHEADER => ['Content-Type: application/json'],
                CURLOPT_CONNECTTIMEOUT => 10,
                CURLOPT_TIMEOUT => 15,
            ]);
            $resp = curl_exec($ch);
            if ($resp === false) {
                $errMsg = curl_error($ch);
                curl_close($ch);
                echo json_encode(['ok' => false, 'erro' => 'falha de rede Telegram: ' . $errMsg]);
                break;
            }
            $dadosResp = json_decode($resp, true);
            curl_close($ch);
            echo json_encode(['ok' => is_array($dadosResp) && !empty($dadosResp['ok']), 'resposta' => $dadosResp]);
            break;

        case 'gmail':
            $limparLinha = static fn(string $v): string => str_replace(["\r", "\n", "\0"], '', trim($v));
            $emailRemetente = $limparLinha((string)($cred['email'] ?? ''));
            $paraDest = $limparLinha((string)($params['para'] ?? ''));
            if (!filter_var($emailRemetente, FILTER_VALIDATE_EMAIL) || !filter_var($paraDest, FILTER_VALIDATE_EMAIL)) {
                echo json_encode(['ok' => false, 'erro' => 'e-mail remetente ou destinatário inválido']);
                break;
            }
            $assuntoLimpo = $limparLinha((string)($params['assunto'] ?? '(sem assunto)'));
            $senhaApp = str_replace(' ', '', $limparLinha((string)($cred['app_password'] ?? '')));
            if ($senhaApp === '') {
                echo json_encode(['ok' => false, 'erro' => 'senha de app Gmail ausente']);
                break;
            }
            $conexao = @stream_socket_client('ssl://smtp.gmail.com:465', $codErro, $msgErro, 15);
            if (!$conexao) { echo json_encode(['ok' => false, 'erro' => 'não conectou no smtp.gmail.com']); break; }
            stream_set_timeout($conexao, 15);
            $ler = function () use ($conexao) {
                $lin = '';
                while (($l = fgets($conexao, 515)) !== false) {
                    $lin = $l;
                    if (strlen($l) < 4 || $l[3] === ' ') break;
                }
                return $lin;
            };
            $enviar = function ($cmd) use ($conexao) { fwrite($conexao, $cmd . "\r\n"); };
            if (strpos($ler(), '220') !== 0) { fclose($conexao); echo json_encode(['ok' => false, 'erro' => 'banner SMTP inválido']); break; }
            $enviar('EHLO polaris-sandbox');
            if (strpos($ler(), '250') !== 0) { fclose($conexao); echo json_encode(['ok' => false, 'erro' => 'EHLO SMTP recusado']); break; }
            $enviar('AUTH LOGIN');
            if (strpos($ler(), '334') !== 0) { fclose($conexao); echo json_encode(['ok' => false, 'erro' => 'AUTH LOGIN recusado']); break; }
            $enviar(base64_encode($emailRemetente)); $ler();
            $enviar(base64_encode($senhaApp)); $respAuth = $ler();
            if (strpos($respAuth, '235') !== 0) { fclose($conexao); echo json_encode(['ok' => false, 'erro' => 'autenticação Gmail falhou']); break; }
            $enviar("MAIL FROM:<{$emailRemetente}>");
            if (strpos($ler(), '250') !== 0) { fclose($conexao); echo json_encode(['ok' => false, 'erro' => 'MAIL FROM recusado']); break; }
            $enviar("RCPT TO:<{$paraDest}>");
            if (strpos($ler(), '250') !== 0) { fclose($conexao); echo json_encode(['ok' => false, 'erro' => 'RCPT TO recusado']); break; }
            $enviar('DATA');
            if (strpos($ler(), '354') !== 0) { fclose($conexao); echo json_encode(['ok' => false, 'erro' => 'DATA SMTP recusado']); break; }
            $textoCorpo = str_replace("\0", '', (string)($params['corpo'] ?? ''));
            $textoCorpo = str_replace(["\r\n", "\r"], "\n", $textoCorpo);
            $textoCorpo = str_replace("\n", "\r\n", $textoCorpo);
            $textoCorpo = preg_replace('/^\./m', '..', $textoCorpo);
            $corpo = "Subject: =?UTF-8?B?" . base64_encode($assuntoLimpo) . "?=\r\n";
            $corpo .= "From: {$emailRemetente}\r\nTo: {$paraDest}\r\n";
            $corpo .= "MIME-Version: 1.0\r\nContent-Type: text/plain; charset=UTF-8\r\n\r\n";
            $corpo .= $textoCorpo . "\r\n.";
            $enviar($corpo);
            $respEnvio = $ler();
            $enviar('QUIT');
            fclose($conexao);
            echo json_encode(['ok' => strpos($respEnvio, '250') === 0]);
            break;

        default:
            echo json_encode(['ok' => false, 'erro' => "tipo de conector não suportado no worker: $tipo"]);
    }
} catch (\Throwable $e) {
    echo json_encode(['ok' => false, 'erro' => $e->getMessage()]);
}
