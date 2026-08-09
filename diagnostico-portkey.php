<?php
// ============================================================
// DIAGNÓSTICO ÚNICO: confirma se PORTKEY_API_KEY está sendo lida
// corretamente e se as chamadas estão realmente passando pelo Portkey.
// ============================================================
// Roda uma chamada de teste real (gasta uma fração de centavo de crédito
// da Anthropic) e mostra, na hora, o que aconteceu — sem adivinhação.
//
// COMO RODAR (uma vez, via SSH):
//   1. Coloque este arquivo na MESMA pasta do polaris.php no servidor
//      (public_html/api/), pra reusar o mesmo caminho relativo até
//      polaris-secrets/config.php.
//   2. No SSH: php diagnostico-portkey.php
//   3. Leia a saída — ela te diz exatamente onde está o problema, se
//      houver.
//   4. APAGUE este arquivo do servidor depois de rodar. Ele não tem
//      nenhuma trava de autenticação (roda só por linha de comando,
//      igual ao migrate-criptografar-mensagens.php) e faz uma chamada
//      paga de verdade — não é pra ficar residente no servidor.
// ============================================================

if (php_sapi_name() !== 'cli') {
    http_response_code(403);
    die("Este script só roda por linha de comando (SSH), não pelo navegador.\n");
}

require_once __DIR__ . '/../../polaris-secrets/config.php';

echo "=== Diagnóstico Portkey ===\n\n";

// --- Passo 1: a constante existe e não está vazia? ---
if (!defined('PORTKEY_API_KEY')) {
    echo "[FALHA] PORTKEY_API_KEY não está definida em config.php.\n";
    echo "Confere se a linha define('PORTKEY_API_KEY', '...'); foi salva no\n";
    echo "arquivo certo — o mesmo config.php que este script acabou de carregar:\n";
    echo realpath(__DIR__ . '/../../polaris-secrets/config.php') . "\n";
    exit(1);
}
if (PORTKEY_API_KEY === '') {
    echo "[FALHA] PORTKEY_API_KEY está definida, mas VAZIA ('').\n";
    echo "Confere se colou o valor de verdade entre as aspas, não deixou\n";
    echo "'' ou o texto placeholder.\n";
    exit(1);
}

$mascarada = substr(PORTKEY_API_KEY, 0, 6) . str_repeat('*', max(0, strlen(PORTKEY_API_KEY) - 10)) . substr(PORTKEY_API_KEY, -4);
echo "[OK] PORTKEY_API_KEY está definida: {$mascarada}\n\n";

if (!defined('ANTHROPIC_API_KEY') || ANTHROPIC_API_KEY === '') {
    echo "[FALHA] ANTHROPIC_API_KEY não está configurada — não dá pra testar a\n";
    echo "chamada real sem ela (o Portkey ainda precisa da chave do provedor).\n";
    exit(1);
}

// --- Passo 2: chamada real, exatamente como o polaris.php faz hoje ---
echo "Fazendo uma chamada de teste real (Anthropic, via Portkey)...\n";
$ch = curl_init('https://api.portkey.ai/v1/messages');
curl_setopt_array($ch, [
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_POST => true,
    CURLOPT_POSTFIELDS => json_encode([
        'model' => defined('CLAUDE_MODEL_HAIKU') ? CLAUDE_MODEL_HAIKU : 'claude-haiku-4-5-20251001',
        'max_tokens' => 20,
        'messages' => [['role' => 'user', 'content' => 'Responda só "diagnostico ok".']],
    ]),
    CURLOPT_HTTPHEADER => [
        'Content-Type: application/json',
        'x-api-key: ' . ANTHROPIC_API_KEY,
        'anthropic-version: 2023-06-01',
        'x-portkey-api-key: ' . PORTKEY_API_KEY,
        'x-portkey-provider: anthropic',
    ],
    CURLOPT_TIMEOUT => 30,
]);
$resposta = curl_exec($ch);
$codigo = curl_getinfo($ch, CURLINFO_HTTP_CODE);
$erroCurl = curl_error($ch);
curl_close($ch);

echo "HTTP: {$codigo}\n";
if ($erroCurl) {
    echo "[FALHA DE CONEXÃO] curl: {$erroCurl}\n";
    echo "Isso costuma significar que a hospedagem está bloqueando saída\n";
    echo "HTTPS pra api.portkey.ai (alguns planos compartilhados restringem\n";
    echo "domínios de saída) — vale confirmar com o suporte da hospedagem.\n";
    exit(1);
}

echo "Resposta bruta (primeiros 500 caracteres):\n" . substr($resposta, 0, 500) . "\n\n";

if ($codigo === 200) {
    echo "[SUCESSO] A chamada funcionou de ponta a ponta.\n";
    echo "Agora abre app.portkey.ai -> Logs -- essa chamada de teste\n";
    echo "('diagnostico ok') deve aparecer lá, na hora, com o custo real.\n";
    echo "Se NÃO aparecer lá mesmo com HTTP 200 aqui, o problema é no\n";
    echo "workspace/projeto que você está olhando no dashboard (pode ter\n";
    echo "mais de um workspace na conta, e a chave pertence a um específico).\n";
} elseif ($codigo === 401) {
    echo "[FALHA] HTTP 401 -- a PORTKEY_API_KEY não está sendo aceita pelo\n";
    echo "Portkey. Confere se copiou a chave certa (não um ID de outra\n";
    echo "coisa) e se não sobrou espaço/quebra de linha colado junto.\n";
} else {
    echo "[FALHA] HTTP {$codigo} -- copia esse código + a resposta bruta acima\n";
    echo "e me manda, eu leio o motivo exato.\n";
}

echo "\n>>> APAGA ESSE ARQUIVO DO SERVIDOR AGORA <<<\n";
