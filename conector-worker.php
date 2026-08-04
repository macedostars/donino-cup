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
            $ch = curl_init('https://discord.com/api/v10/channels/' . $cred['canal_id'] . '/messages');
            curl_setopt_array($ch, [
                CURLOPT_RETURNTRANSFER => true, CURLOPT_POST => true,
                CURLOPT_POSTFIELDS => json_encode(['content' => $params['mensagem']]),
                CURLOPT_HTTPHEADER => ['Content-Type: application/json', 'Authorization: Bot ' . $cred['bot_token']],
                CURLOPT_TIMEOUT => 15,
            ]);
            $resp = curl_exec($ch);
            $codigo = curl_getinfo($ch, CURLINFO_HTTP_CODE);
            curl_close($ch);
            echo json_encode(['ok' => $codigo >= 200 && $codigo < 300, 'resposta' => json_decode($resp, true)]);
            break;

        case 'telegram':
            $ch = curl_init('https://api.telegram.org/bot' . $cred['bot_token'] . '/sendMessage');
            curl_setopt_array($ch, [
                CURLOPT_RETURNTRANSFER => true, CURLOPT_POST => true,
                CURLOPT_POSTFIELDS => json_encode(['chat_id' => $cred['chat_id'], 'text' => $params['mensagem']]),
                CURLOPT_HTTPHEADER => ['Content-Type: application/json'],
                CURLOPT_TIMEOUT => 15,
            ]);
            $resp = curl_exec($ch);
            $dadosResp = json_decode($resp, true);
            curl_close($ch);
            echo json_encode(['ok' => !empty($dadosResp['ok']), 'resposta' => $dadosResp]);
            break;

        case 'gmail':
            $emailRemetente = $cred['email'];
            $senhaApp = str_replace(' ', '', $cred['app_password']);
            $conexao = @stream_socket_client('ssl://smtp.gmail.com:465', $codErro, $msgErro, 15);
            if (!$conexao) { echo json_encode(['ok' => false, 'erro' => 'não conectou no smtp.gmail.com']); break; }
            $ler = function () use ($conexao) { return fgets($conexao, 515); };
            $enviar = function ($cmd) use ($conexao) { fwrite($conexao, $cmd . "\r\n"); };
            $ler();
            $enviar('EHLO polaris-sandbox'); $ler();
            $enviar('AUTH LOGIN'); $ler();
            $enviar(base64_encode($emailRemetente)); $ler();
            $enviar(base64_encode($senhaApp)); $respAuth = $ler();
            if (strpos($respAuth, '235') !== 0) { fclose($conexao); echo json_encode(['ok' => false, 'erro' => 'autenticação Gmail falhou']); break; }
            $enviar("MAIL FROM:<{$emailRemetente}>"); $ler();
            $enviar("RCPT TO:<{$params['para']}>"); $ler();
            $enviar('DATA'); $ler();
            $corpo = "Subject: =?UTF-8?B?" . base64_encode($params['assunto'] ?? '(sem assunto)') . "?=\r\n";
            $corpo .= "From: {$emailRemetente}\r\nTo: {$params['para']}\r\n";
            $corpo .= "MIME-Version: 1.0\r\nContent-Type: text/plain; charset=UTF-8\r\n\r\n";
            $corpo .= ($params['corpo'] ?? '') . "\r\n.";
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
