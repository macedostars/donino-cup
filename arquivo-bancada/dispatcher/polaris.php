<?php
declare(strict_types=1);

/**
 * STARS POLARIS 3.0 — GATEWAY ÚNICO (api/polaris.php)
 *
 * Ponto de entrada do ecossistema. Atende por ação o login, os módulos
 * Bank, Calls e Play, e delega TODAS as demais ações ao polaris.legacy.php
 * (o backend original em produção), que continua sendo a fonte de verdade
 * para chat, admin, planos, conectores, jogos e localização.
 */

ini_set('display_errors', '0');
ini_set('display_startup_errors', '0');
error_reporting(E_ALL);
ini_set('log_errors', '1');

// ── 1. BOOTSTRAP MODULAR ─────────────────────────────────────
$bootstrapPath = __DIR__ . '/bootstrap.php';
if (!file_exists($bootstrapPath)) {
    http_response_code(500);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['error' => 'Bootstrap não encontrado. Verifique a instalação.'], JSON_UNESCAPED_UNICODE);
    exit;
}
require_once $bootstrapPath;

// Versão exibida no rodapé do app e na ação pública "versao". O polaris.legacy.php
// só define estas constantes se ainda não existirem, então esta é a fonte única.
if (!defined('POLARIS_VERSION')) define('POLARIS_VERSION', 'v3.0.0');
if (!defined('POLARIS_BUILD_DATE')) define('POLARIS_BUILD_DATE', '2026-10-12');

// Registra erros fatais no log e devolve uma resposta genérica, sem expor a mensagem interna.
register_shutdown_function(function (): void {
    $err = error_get_last();
    if ($err && in_array($err['type'], [E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR], true)) {
        $line = '[' . date('Y-m-d H:i:s') . '] FATAL: ' . $err['message']
            . ' em ' . $err['file'] . ':' . $err['line'] . PHP_EOL;
        if (defined('POLARIS_SECRETS_DIR')) {
            @file_put_contents(POLARIS_SECRETS_DIR . '/error.log', $line, FILE_APPEND | LOCK_EX);
        }
        if (!headers_sent()) {
            http_response_code(500);
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode([
                'ok' => false,
                'error' => 'Erro interno de processamento no gateway Polaris.',
            ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        }
    }
});

// ── 2. HTTPS OBRIGATÓRIO ─────────────────────────────────────
// A dispensa existe só em desenvolvimento explícito (POLARIS_ENV=development, rede local).
$viaHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
    || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
if (!$viaHttps && !polaris_ambiente_dev()) {
    http_response_code(403);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['error' => 'HTTPS obrigatório.']);
    exit;
}

// ── 3. HEADERS DE SEGURANÇA & CORS ──────────────────────────
// Sem ALLOWED_ORIGIN configurado, nenhuma origem externa é liberada (mesma origem apenas).
if (defined('ALLOWED_ORIGIN') && ALLOWED_ORIGIN !== '') {
    header('Access-Control-Allow-Origin: ' . ALLOWED_ORIGIN);
    header('Vary: Origin');
}
header('Access-Control-Allow-Methods: POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, X-Polaris-Token, Authorization');
header('Content-Type: application/json; charset=utf-8');
header('Strict-Transport-Security: max-age=31536000; includeSubDomains');
header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: DENY');
header("Content-Security-Policy: default-src 'none'; frame-ancestors 'none'");
header('Referrer-Policy: strict-origin-when-cross-origin');

// ── 4. PRE-FLIGHT CORS ───────────────────────────────────────
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'OPTIONS') {
    http_response_code(204);
    exit;
}

// ── 4.1 STREAMING HLS (URL assinada; a assinatura é validada em play/StreamController) ──
if (isset($_GET['v']) && isset($_GET['sig'])) {
    require __DIR__ . '/play/hls.php';
    exit;
}

// ── 5. MÉTODO HTTP ───────────────────────────────────────────
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    http_response_code(405);
    echo json_encode(['error' => 'Método não permitido.']);
    exit;
}

// ── 6. LIMITE DE TAMANHO DO CORPO ────────────────────────────
$maxBytes = 15 * 1024 * 1024; // 15 MB
$declaredLen = (int)($_SERVER['CONTENT_LENGTH'] ?? 0);
if ($declaredLen > $maxBytes) {
    http_response_code(413);
    echo json_encode(['error' => 'Requisição grande demais.']);
    exit;
}
$rawBody = file_get_contents('php://input', false, null, 0, $maxBytes + 1);
if ($rawBody !== false && strlen($rawBody) > $maxBytes) {
    http_response_code(413);
    echo json_encode(['error' => 'Requisição grande demais.']);
    exit;
}
$rawBody = (string)($rawBody ?: '');

// ── 7. PARSE DO CORPO ─────────────────────────────────────────
$body = (is_array($json = json_decode($rawBody, true)) ? $json : null) ?? $_POST ?? [];
$acao = trim((string)($body['acao'] ?? $_POST['acao'] ?? ''));

// ── 8. LOGIN (antes de qualquer verificação de token) ────────
// Contrato de resposta ao front:
//   Sucesso → HTTP 200 { ok: true,  allowed: true,  token: "...", nome: "..." }
//   Falha   → HTTP 401 { ok: false, allowed: false, erro: "..." }
// A resposta nunca informa nível de acesso, papel ou qualquer detalhe interno do cadastro.
if (in_array($acao, ['login', 'login_por_email'], true)) {
    if (!class_exists('\\Polaris\\Auth\\AuthController')) {
        http_response_code(500);
        echo json_encode(['ok' => false, 'allowed' => false, 'erro' => 'Serviço de login indisponível.'], JSON_UNESCAPED_UNICODE);
        exit;
    }
    $GLOBALS['_polaris_raw_body'] = $rawBody;
    $GLOBALS['_polaris_body']     = $body;

    $authController = new \Polaris\Auth\AuthController();
    $authResult     = $authController->handleAndReturn($acao, [
        'email' => trim((string)($body['email'] ?? '')),
        'senha' => trim((string)($body['senha'] ?? '')),
    ]);

    $tokenLogin = (string)($authResult['token'] ?? '');
    if (!($authResult['ok'] ?? false) || $tokenLogin === '') {
        http_response_code(401);
        echo json_encode([
            'ok'      => false,
            'allowed' => false,
            'erro'    => (string)($authResult['erro'] ?? $authResult['error'] ?? 'E-mail ou senha incorretos.'),
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        exit;
    }

    http_response_code(200);
    echo json_encode([
        'ok'      => true,
        'allowed' => true,
        'token'   => $tokenLogin,
        'nome'    => (string)($authResult['user']['nome'] ?? ''),
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

// ── 9. AÇÃO PÚBLICA: versão ───────────────────────────────────
if ($acao === 'versao') {
    echo json_encode(['versao' => POLARIS_VERSION, 'build' => POLARIS_BUILD_DATE]);
    exit;
}

// ── 9.0 KILL SWITCH também para os módulos ───────────────────
// Estas ações são atendidas antes do polaris.legacy.php. Sem esta checagem o botão
// de emergência (kill-switch.json) não pararia Bank, Calls e Play.
$acoesDeModulos = [
    'carteira', 'wallet', 'pix_deposito', 'depositar_pix', 'pix_saque', 'sacar_pix',
    'pix_liquidar', 'liquidar_webhook_sim', 'mart_comprar', 'comprar_servico',
    'radar_stars_polaris', 'radar_analytics', 'risk_scores', 'transferir', 'transfer',
    'painel_roi', 'roi_dashboard', 'faturamento_master', 'analytics_master',
    'chamada_verificar_acesso', 'verificar_acesso', 'chamada_listar_pessoas', 'listar_pessoas',
    'notificar_whatsapp_chamada', 'disparar_template_pos_chamada',
    'play_verificar_acesso', 'obter_stream', 'get_stream_url', 'status_transcode',
    'play_catalogo', 'listar_videos', 'play_seeder', 'seeder_executar',
    'importar_iptv', 'play_importar_m3u', 'play_importar_lista',
];
if (in_array($acao, $acoesDeModulos, true) && defined('POLARIS_SECRETS_DIR')) {
    $ksArquivo = POLARIS_SECRETS_DIR . '/kill-switch.json';
    $ks = is_file($ksArquivo) ? json_decode((string)@file_get_contents($ksArquivo), true) : null;
    if (is_array($ks) && !empty($ks['ativo'])) {
        http_response_code(503);
        echo json_encode(['error' => 'Sistema temporariamente indisponível para manutenção. Tente novamente em instantes.'], JSON_UNESCAPED_UNICODE);
        exit;
    }
}

// ── 9.0.1 PROTEÇÃO INFANTIL ──────────────────────────────────
// Conta de criança não acessa os módulos bloqueados (Bank, Mart, Play, Live Location, Chamadas por padrão).
// A regra é a mesma do polaris.legacy.php (api/protecao-infantil.php); aqui ela cobre as ações que o gateway
// atende antes do backend original.
require_once __DIR__ . '/protecao-infantil.php';
if (polaris_pi_modulo_bloqueado($acao) !== null && class_exists('\Polaris\Auth\AuthService')) {
    $piUsuario = (new \Polaris\Auth\AuthService())->resolveCurrentUser();
    polaris_pi_barrar(!empty($piUsuario['crianca']), $acao);
}

// ── 9.0.2 COMMUNITY & GROWTH NETWORK (módulo aditivo) ───────────
// Só ações com prefixo cg_. Nenhuma ação existente passa por aqui. Código em api/growth/.
if (strncmp($acao, 'cg_', 3) === 0 && is_file(__DIR__ . '/growth/roteador.php')) {
    require_once __DIR__ . '/growth/roteador.php';
    cg_atender($acao, is_array($body) ? $body : []);
    exit;
}

// ── 9.1 POLARIS BANK ─────────────────────────────────────────
if (in_array($acao, [
    'carteira', 'wallet', 'pix_deposito', 'depositar_pix', 'pix_saque', 'sacar_pix',
    'pix_liquidar', 'liquidar_webhook_sim', 'mart_comprar', 'comprar_servico',
    'radar_stars_polaris', 'radar_analytics', 'risk_scores', 'transferir', 'transfer',
    'painel_roi', 'roi_dashboard', 'faturamento_master', 'analytics_master',
], true)) {
    $bankController = new \Polaris\Bank\BankController();
    $bankController->handle($acao, $body);
    exit;
}

// ── 9.2 POLARIS CALLS ────────────────────────────────────────
if (in_array($acao, [
    'chamada_verificar_acesso', 'verificar_acesso', 'chamada_listar_pessoas', 'listar_pessoas',
    'notificar_whatsapp_chamada', 'disparar_template_pos_chamada',
], true)) {
    $callsController = new \Polaris\Calls\CallsController();
    $callsController->handle($acao, $body);
    exit;
}

// ── 9.3 POLARIS PLAY (HLS / IPTV) ────────────────────────────
if (in_array($acao, [
    'play_verificar_acesso', 'obter_stream', 'get_stream_url', 'status_transcode',
    'play_catalogo', 'listar_videos', 'play_seeder', 'seeder_executar',
    'importar_iptv', 'play_importar_m3u', 'play_importar_lista',
], true)) {
    $playController = new \Polaris\Play\PlayController();
    $playController->handle($acao, $body);
    exit;
}

// ── 10. TODAS AS DEMAIS AÇÕES → BACKEND ORIGINAL ─────────────
// O polaris.legacy.php é o backend de produção (chat, admin, planos, conectores,
// jogos, localização). Inclui-se aqui, depois de o corpo já ter sido lido.
$legacyHandler = __DIR__ . '/polaris.legacy.php';
if (file_exists($legacyHandler)) {
    if (!defined('POLARIS_RAW_BODY')) {
        define('POLARIS_RAW_BODY', $rawBody);
    }
    include $legacyHandler;
} else {
    http_response_code(404);
    echo json_encode(['ok' => false, 'error' => 'Ação não reconhecida.'], JSON_UNESCAPED_UNICODE);
}
