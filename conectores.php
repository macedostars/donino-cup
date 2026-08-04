<?php
// ============================================================
// CONECTORES.PHP — Estrutura pronta pra redes sociais
// ============================================================
// Nenhum desses conectores está ativo de verdade ainda — cada
// função só funciona depois que a credencial correspondente for
// preenchida no config.php. Até lá, todas retornam "não configurado",
// sem quebrar nada e sem fingir que funcionam.
//
// Como ativar um conector, quando tiver a credencial:
// 1. Cola a credencial no config.php (linha indicada em cada bloco abaixo)
// 2. Testa a função correspondente
// 3. Me chama pra ligar isso no fluxo do polaris.php (gatilho de voz/texto)
// ============================================================

require_once __DIR__ . '/../../polaris-secrets/config.php';

header('Content-Type: application/json; charset=utf-8');

function polaris_conector_configurado($constante) {
    return defined($constante) && trim(constant($constante)) !== '' && strpos(constant($constante), 'COLE_') !== 0;
}

// ------------------------------------------------------------
// WHATSAPP BUSINESS (via Meta / Graph API)
// Credenciais esperadas no config.php:
//   define('WHATSAPP_TOKEN', '...');
//   define('WHATSAPP_PHONE_ID', '...');
//   define('WHATSAPP_VERIFY_TOKEN', '...'); // pra validar o webhook da Meta
// ------------------------------------------------------------
function polaris_conector_whatsapp_enviar($paraNumero, $mensagem) {
    if (!polaris_conector_configurado('WHATSAPP_TOKEN') || !polaris_conector_configurado('WHATSAPP_PHONE_ID')) {
        return ['ok' => false, 'erro' => 'WhatsApp Business ainda não configurado — adicione WHATSAPP_TOKEN e WHATSAPP_PHONE_ID no config.php'];
    }
    $ch = curl_init("https://graph.facebook.com/v21.0/" . WHATSAPP_PHONE_ID . "/messages");
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true, CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => json_encode(['messaging_product' => 'whatsapp', 'to' => $paraNumero, 'text' => ['body' => $mensagem]]),
        CURLOPT_HTTPHEADER => ['Content-Type: application/json', 'Authorization: Bearer ' . WHATSAPP_TOKEN],
    ]);
    $resposta = curl_exec($ch);
    curl_close($ch);
    return ['ok' => true, 'resposta' => json_decode($resposta, true)];
}

// ------------------------------------------------------------
// INSTAGRAM (via Meta Graph API — Instagram Business)
// Credenciais esperadas no config.php:
//   define('INSTAGRAM_TOKEN', '...');
//   define('INSTAGRAM_BUSINESS_ID', '...');
// ------------------------------------------------------------
function polaris_conector_instagram_postar($legendaTexto, $urlImagem) {
    if (!polaris_conector_configurado('INSTAGRAM_TOKEN') || !polaris_conector_configurado('INSTAGRAM_BUSINESS_ID')) {
        return ['ok' => false, 'erro' => 'Instagram ainda não configurado — adicione INSTAGRAM_TOKEN e INSTAGRAM_BUSINESS_ID no config.php'];
    }
    // Publicação no Instagram é em 2 passos (cria o container, depois publica) — implementar quando tiver credencial real.
    return ['ok' => false, 'erro' => 'Estrutura pronta, falta implementar os 2 passos de publicação quando a credencial for validada'];
}

// ------------------------------------------------------------
// TIKTOK (via TikTok for Developers — Content Posting API)
// Credenciais esperadas no config.php:
//   define('TIKTOK_CLIENT_KEY', '...');
//   define('TIKTOK_CLIENT_SECRET', '...');
//   define('TIKTOK_ACCESS_TOKEN', '...'); // obtido via OAuth, expira e precisa renovar
// ------------------------------------------------------------
function polaris_conector_tiktok_postar_video($urlVideo, $legenda) {
    if (!polaris_conector_configurado('TIKTOK_ACCESS_TOKEN')) {
        return ['ok' => false, 'erro' => 'TikTok ainda não configurado — adicione TIKTOK_CLIENT_KEY, TIKTOK_CLIENT_SECRET e TIKTOK_ACCESS_TOKEN no config.php'];
    }
    return ['ok' => false, 'erro' => 'Estrutura pronta, falta implementar o fluxo de upload quando a credencial for validada'];
}

// ------------------------------------------------------------
// YOUTUBE (via YouTube Data API v3 — mesma conta Google Cloud já em uso)
// Credenciais esperadas no config.php:
//   define('YOUTUBE_API_KEY', '...');
//   define('YOUTUBE_OAUTH_TOKEN', '...'); // upload de vídeo exige OAuth, não só API key
// ------------------------------------------------------------
function polaris_conector_youtube_upload($urlVideo, $titulo, $descricao) {
    if (!polaris_conector_configurado('YOUTUBE_OAUTH_TOKEN')) {
        return ['ok' => false, 'erro' => 'YouTube ainda não configurado — adicione YOUTUBE_API_KEY e YOUTUBE_OAUTH_TOKEN no config.php'];
    }
    return ['ok' => false, 'erro' => 'Estrutura pronta, falta implementar o upload quando a credencial for validada'];
}

// ------------------------------------------------------------
// FACEBOOK (via Meta Graph API — Página do Facebook)
// Credenciais esperadas no config.php:
//   define('FACEBOOK_PAGE_TOKEN', '...');
//   define('FACEBOOK_PAGE_ID', '...');
// ------------------------------------------------------------
function polaris_conector_facebook_postar($mensagem) {
    if (!polaris_conector_configurado('FACEBOOK_PAGE_TOKEN') || !polaris_conector_configurado('FACEBOOK_PAGE_ID')) {
        return ['ok' => false, 'erro' => 'Facebook ainda não configurado — adicione FACEBOOK_PAGE_TOKEN e FACEBOOK_PAGE_ID no config.php'];
    }
    $ch = curl_init("https://graph.facebook.com/v21.0/" . FACEBOOK_PAGE_ID . "/feed");
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true, CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => http_build_query(['message' => $mensagem, 'access_token' => FACEBOOK_PAGE_TOKEN]),
    ]);
    $resposta = curl_exec($ch);
    curl_close($ch);
    return ['ok' => true, 'resposta' => json_decode($resposta, true)];
}

// ------------------------------------------------------------
// LINKEDIN (via LinkedIn Marketing API)
// Credenciais esperadas no config.php:
//   define('LINKEDIN_ACCESS_TOKEN', '...');
//   define('LINKEDIN_ORG_ID', '...');
// ------------------------------------------------------------
function polaris_conector_linkedin_postar($texto) {
    if (!polaris_conector_configurado('LINKEDIN_ACCESS_TOKEN')) {
        return ['ok' => false, 'erro' => 'LinkedIn ainda não configurado — adicione LINKEDIN_ACCESS_TOKEN e LINKEDIN_ORG_ID no config.php'];
    }
    return ['ok' => false, 'erro' => 'Estrutura pronta, falta implementar quando a credencial for validada'];
}

// ------------------------------------------------------------
// X / TWITTER (via API v2)
// Credenciais esperadas no config.php:
//   define('X_API_KEY', '...');
//   define('X_API_SECRET', '...');
//   define('X_ACCESS_TOKEN', '...');
//   define('X_ACCESS_SECRET', '...');
// ------------------------------------------------------------
function polaris_conector_x_postar($texto) {
    if (!polaris_conector_configurado('X_ACCESS_TOKEN')) {
        return ['ok' => false, 'erro' => 'X (Twitter) ainda não configurado — adicione as 4 credenciais de API no config.php'];
    }
    return ['ok' => false, 'erro' => 'Estrutura pronta, falta implementar a assinatura OAuth 1.0a quando a credencial for validada'];
}

// ------------------------------------------------------------
// HOTMART (via API oficial — vendas, comissões de afiliado)
// Credenciais esperadas no config.php:
//   define('HOTMART_CLIENT_ID', '...');
//   define('HOTMART_CLIENT_SECRET', '...');
//   define('HOTMART_BASIC_TOKEN', '...'); // Client Basic, gerado junto no painel de credenciais da Hotmart
// Pega em: Ferramentas > Credenciais de acesso, dentro do painel da Hotmart
// ------------------------------------------------------------
function polaris_hotmart_token() {
    if (!polaris_conector_configurado('HOTMART_CLIENT_ID') || !polaris_conector_configurado('HOTMART_CLIENT_SECRET')) {
        return null;
    }
    $ch = curl_init('https://api-sec-vlc.hotmart.com/security/oauth/token?grant_type=client_credentials&client_id=' . urlencode(HOTMART_CLIENT_ID) . '&client_secret=' . urlencode(HOTMART_CLIENT_SECRET));
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true, CURLOPT_POST => true,
        CURLOPT_HTTPHEADER => ['Authorization: Basic ' . (polaris_conector_configurado('HOTMART_BASIC_TOKEN') ? HOTMART_BASIC_TOKEN : '')],
        CURLOPT_TIMEOUT => 15,
    ]);
    $resp = curl_exec($ch);
    curl_close($ch);
    $dados = json_decode($resp, true);
    return $dados['access_token'] ?? null;
}

function polaris_hotmart_vendas($dataInicio, $dataFim) {
    $token = polaris_hotmart_token();
    if (!$token) {
        return ['ok' => false, 'erro' => 'Hotmart ainda não configurado — adicione HOTMART_CLIENT_ID, HOTMART_CLIENT_SECRET e HOTMART_BASIC_TOKEN no config.php'];
    }
    $ch = curl_init('https://developers.hotmart.com/payments/api/v1/sales/history?start_date=' . urlencode($dataInicio) . '&end_date=' . urlencode($dataFim));
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HTTPHEADER => ['Authorization: Bearer ' . $token],
        CURLOPT_TIMEOUT => 15,
    ]);
    $resp = curl_exec($ch);
    curl_close($ch);
    return ['ok' => true, 'vendas' => json_decode($resp, true)];
}

// ------------------------------------------------------------
// EDUZZ (via API oficial)
// Credenciais esperadas no config.php:
//   define('EDUZZ_API_KEY', '...'); // pego no painel Eduzz > Integrações > API
// ------------------------------------------------------------
function polaris_eduzz_vendas() {
    if (!polaris_conector_configurado('EDUZZ_API_KEY')) {
        return ['ok' => false, 'erro' => 'Eduzz ainda não configurado — adicione EDUZZ_API_KEY no config.php'];
    }
    return ['ok' => false, 'erro' => 'Estrutura pronta, falta validar o formato exato da API quando a credencial for testada'];
}

// ------------------------------------------------------------
// KIWIFY (via API oficial)
// Credenciais esperadas no config.php:
//   define('KIWIFY_CLIENT_ID', '...');
//   define('KIWIFY_CLIENT_SECRET', '...');
// ------------------------------------------------------------
function polaris_kiwify_vendas() {
    if (!polaris_conector_configurado('KIWIFY_CLIENT_ID')) {
        return ['ok' => false, 'erro' => 'Kiwify ainda não configurado — adicione KIWIFY_CLIENT_ID e KIWIFY_CLIENT_SECRET no config.php'];
    }
    return ['ok' => false, 'erro' => 'Estrutura pronta, falta validar o formato exato da API quando a credencial for testada'];
}

// ------------------------------------------------------------
// MONETIZZE (via API oficial)
// Credenciais esperadas no config.php:
//   define('MONETIZZE_TOKEN', '...');
// ------------------------------------------------------------
function polaris_monetizze_vendas() {
    if (!polaris_conector_configurado('MONETIZZE_TOKEN')) {
        return ['ok' => false, 'erro' => 'Monetizze ainda não configurado — adicione MONETIZZE_TOKEN no config.php'];
    }
    return ['ok' => false, 'erro' => 'Estrutura pronta, falta validar o formato exato da API quando a credencial for testada'];
}

// ------------------------------------------------------------
// A PARTIR DAQUI: só roda quando conectores.php é acessado DIRETO
// (webhook chegando, ou o painel pedindo status). Se esse arquivo foi
// só INCLUÍDO de dentro do polaris.php (pra usar uma função, tipo
// Hotmart), pula tudo isso — as funções acima já estão disponíveis,
// só não queremos rodar de novo a parte de status/webhook por engano.
// ------------------------------------------------------------
if (!defined('POLARIS_CONECTORES_SO_FUNCOES')) {

// ------------------------------------------------------------
// STATUS: devolve quais conectores já têm credencial configurada —
// usado pelo painel do Polaris pra mostrar "conectado" ou "não conectado"
// ------------------------------------------------------------
if (($_GET['acao'] ?? $_POST['acao'] ?? '') === 'status') {
    echo json_encode([
        'whatsapp'  => polaris_conector_configurado('WHATSAPP_TOKEN'),
        'instagram' => polaris_conector_configurado('INSTAGRAM_TOKEN'),
        'tiktok'    => polaris_conector_configurado('TIKTOK_ACCESS_TOKEN'),
        'youtube'   => polaris_conector_configurado('YOUTUBE_OAUTH_TOKEN'),
        'facebook'  => polaris_conector_configurado('FACEBOOK_PAGE_TOKEN'),
        'linkedin'  => polaris_conector_configurado('LINKEDIN_ACCESS_TOKEN'),
        'x'         => polaris_conector_configurado('X_ACCESS_TOKEN'),
        'hotmart'   => polaris_conector_configurado('HOTMART_CLIENT_ID'),
        'eduzz'     => polaris_conector_configurado('EDUZZ_API_KEY'),
        'kiwify'    => polaris_conector_configurado('KIWIFY_CLIENT_ID'),
        'monetizze' => polaris_conector_configurado('MONETIZZE_TOKEN'),
    ]);
    exit;
}

// ------------------------------------------------------------
// WEBHOOK: WhatsApp e Instagram/Facebook usam esse mesmo padrão da Meta
// pra receber mensagens (GET pra verificar, POST quando chega mensagem)
// ------------------------------------------------------------
if ($_SERVER['REQUEST_METHOD'] === 'GET' && isset($_GET['hub_mode'])) {
    if (($_GET['hub_mode'] ?? '') === 'subscribe'
        && polaris_conector_configurado('WHATSAPP_VERIFY_TOKEN')
        && ($_GET['hub_verify_token'] ?? '') === WHATSAPP_VERIFY_TOKEN) {
        echo $_GET['hub_challenge'] ?? '';
        exit;
    }
    http_response_code(403);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && !isset($_POST['acao'])) {
    // Mensagem recebida via webhook (WhatsApp/Instagram/Facebook) — só
    // registra por enquanto, processamento real entra quando a credencial
    // estiver configurada e o fluxo for ligado ao polaris.php.
    $corpoWebhook = file_get_contents('php://input');
    @file_put_contents(__DIR__ . '/../../polaris-secrets/webhook-recebido.log', date('c') . ' | ' . $corpoWebhook . "\n", FILE_APPEND);
    echo json_encode(['ok' => true]);
    exit;
}

} // fim do if (!defined('POLARIS_CONECTORES_SO_FUNCOES'))
