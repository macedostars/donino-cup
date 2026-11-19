<?php
// ============================================================
// api/core/router.php — FRENTE ÚNICA do ecossistema Stars Polaris 3.0
// ============================================================
// Todo módulo (AI, Store, Security, e futuramente Bank/Pay/Rewards) passa
// por aqui antes de chegar no backend real dele. AI/Store/Security têm
// backend de verdade pra encaminhar (o próprio polaris.php — nenhum dos
// três tem arquivo separado ainda, todos vivem dentro dele). Bank/Pay/
// Rewards já aparecem no catálogo e já respeitam permissão, mas devolvem
// "ainda não implementado" até terem backend de verdade.
//
// DECISÃO DE ARQUITETURA: encaminha por HTTP (cURL), não por include/
// require do polaris.php. Dois motivos: (1) é o mesmo padrão que o
// projeto já usa pra toda chamada entre serviços (Governed Executor,
// MercadoPago, ElevenLabs — sempre cURL, nunca include cross-arquivo);
// (2) garante ZERO mudança de comportamento no polaris.php — ele continua
// recebendo a requisição exatamente como sempre recebeu (mesmo header,
// mesmo corpo bruto), então nenhuma regressão é possível por causa deste
// arquivo. O preço é uma chamada HTTP interna a mais por requisição.
//
// migração aditiva: nenhum arquivo existente foi alterado pra este
// router existir.
// ============================================================

require_once __DIR__ . '/db.php';
require_once __DIR__ . '/identidade.php';
require_once __DIR__ . '/modulos.php';
require_once __DIR__ . '/permissoes.php';
require_once __DIR__ . '/auditoria.php';
require_once __DIR__ . '/antifraude.php';
require_once __DIR__ . '/risco.php';

if (!polaris_core_config_carregado()) {
    http_response_code(500);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['ok' => false, 'erro' => 'Configuração do Core não encontrada (polaris-secrets). Ver WORK_LOG.md.']);
    exit;
}

function polaris_core_hosts_permitidos() {
    $hosts = [];
    foreach ([defined('POLARIS_HOST_PUBLICO') ? POLARIS_HOST_PUBLICO : '', defined('ALLOWED_ORIGIN') ? ALLOWED_ORIGIN : ''] as $origem) {
        $origem = trim((string)$origem);
        if ($origem === '' || $origem === '*') continue;
        $url = strpos($origem, '://') !== false ? $origem : ('https://' . $origem);
        $p = @parse_url($url);
        if (!is_array($p) || empty($p['host'])) continue;
        $h = strtolower((string)$p['host']);
        $porta = !empty($p['port']) ? ':' . (int)$p['port'] : '';
        $hosts[] = $h . $porta;
        if ($porta !== '') $hosts[] = $h;
        if (!filter_var($h, FILTER_VALIDATE_IP) && $h !== 'localhost') {
            if (strpos($h, 'www.') === 0) {
                $hosts[] = substr($h, 4) . $porta;
            } else {
                $hosts[] = 'www.' . $h . $porta;
            }
        }
    }
    return array_values(array_unique(array_filter($hosts)));
}

function polaris_core_encaminhar_backend($corpoBruto, $sentToken = '') {
    $headers = ['Content-Type: application/json', 'X-Forwarded-Proto: https'];
    $tokLimpo = str_replace(["\r", "\n"], '', (string)$sentToken);
    if ($tokLimpo !== '') {
        $headers[] = 'X-Polaris-Token: ' . $tokLimpo;
    }
    $ch = curl_init(POLARIS_CORE_BACKEND_AI_URL);
    curl_setopt_array($ch, [
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => $corpoBruto,
        CURLOPT_HTTPHEADER => $headers,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_FOLLOWLOCATION => false,
        CURLOPT_CONNECTTIMEOUT => 5,
        CURLOPT_TIMEOUT => 120,
    ]);
    $resposta = curl_exec($ch);
    $erro = curl_error($ch);
    $codigo = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    return [$codigo, $resposta, $erro];
}

// URL real do polaris.php no servidor, calculada de SCRIPT_NAME com host
// estritamente validado na allowlist (POLARIS_HOST_PUBLICO / ALLOWED_ORIGIN)
// para impedir SSRF e vazamento de token por cabeçalho Host forjado.
if (!defined('POLARIS_CORE_BACKEND_AI_URL')) {
    $hostsPermitidos = polaris_core_hosts_permitidos();
    $hostCanonico = $hostsPermitidos[0] ?? 'starspolaris.com';
    $hostReq = strtolower(trim((string)($_SERVER['HTTP_HOST'] ?? '')));
    $hostAtual = (preg_match('/^[a-z0-9.-]+(?::\d{1,5})?$/', $hostReq) && in_array($hostReq, $hostsPermitidos, true))
        ? $hostReq
        : $hostCanonico;
    $scriptAtual = (string)($_SERVER['SCRIPT_NAME'] ?? '/api/core/router.php');
    $basePathAtual = preg_replace('#/api/core/router\.php$#', '', $scriptAtual);
    if (!is_string($basePathAtual) || preg_match('#^(?:/[A-Za-z0-9_.-]+)*$#', $basePathAtual) !== 1) {
        $basePathAtual = '';
    }
    define('POLARIS_CORE_BACKEND_AI_URL', 'https://' . $hostAtual . $basePathAtual . '/api/polaris.php');
}

$viaHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
    || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
if (!$viaHttps) {
    http_response_code(403);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['error' => 'HTTPS obrigatório.']);
    exit;
}

header('Access-Control-Allow-Origin: ' . ALLOWED_ORIGIN);
header('Access-Control-Allow-Methods: POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Authorization, X-Polaris-Token, X-Polaris-Module');
header('Strict-Transport-Security: max-age=31536000; includeSubDomains');
header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: DENY');
header('Referrer-Policy: strict-origin-when-cross-origin');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(204);
    exit;
}
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['error' => 'Método não permitido']);
    exit;
}

header('Content-Type: application/json; charset=utf-8');

define('POLARIS_CORE_MAX_REQUEST_BYTES', 15 * 1024 * 1024);
$corpoBruto = file_get_contents('php://input', false, null, 0, POLARIS_CORE_MAX_REQUEST_BYTES + 1);
if ($corpoBruto !== false && strlen($corpoBruto) > POLARIS_CORE_MAX_REQUEST_BYTES) {
    http_response_code(413);
    echo json_encode(['error' => 'Requisição grande demais.']);
    exit;
}
$body = json_decode((string)$corpoBruto, true) ?: [];

// --- Antifraude (3.0-security): checado ANTES de qualquer token, mesma
// regra e mesmo arquivo compartilhado que polaris.php já usa — quem já
// bateu o limite de falhas nem chega a comparar token de novo. Resposta
// genérica de propósito (não diz "bloqueado por força bruta"), mesma
// razão de sempre: não confirma pro atacante que foi detectado. ---
if (polaris_core_ip_bloqueado()) {
    http_response_code(401);
    echo json_encode(['error' => 'Acesso não autorizado. Token inválido ou ausente.']);
    exit;
}

$acaoPublica = (string)($body['acao'] ?? '');
if ($acaoPublica === 'versao' || $acaoPublica === 'login_por_email') {
    [$httpCodePub, $respostaPub, ] = polaris_core_encaminhar_backend($corpoBruto, '');
    if ($respostaPub === false) {
        polaris_core_registrar_auditoria('publico', 'core', $acaoPublica, 'publico', false, false, 'erro_upstream');
        http_response_code(502);
        echo json_encode(['ok' => false, 'erro' => 'Backend do módulo indisponível.']);
        exit;
    }
    polaris_core_registrar_auditoria('publico', 'core', $acaoPublica, 'publico', false, false, ($httpCodePub >= 200 && $httpCodePub < 400) ? 'permitido' : 'negado');
    http_response_code($httpCodePub ?: 200);
    echo $respostaPub;
    exit;
}

$sentToken = trim((string)($_SERVER['HTTP_X_POLARIS_TOKEN'] ?? ''));
if ($sentToken === '') {
    $authHeader = (string)($_SERVER['HTTP_AUTHORIZATION'] ?? $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ?? '');
    if (preg_match('/^\s*Bearer\s+(.+)$/i', $authHeader, $mAuth)) {
        $sentToken = trim($mAuth[1]);
    }
}
$currentUser = polaris_core_resolver_usuario($sentToken);
if ($currentUser === null) {
    // Desde a 3.0-ai, praticamente todo tráfego do app passa por aqui
    // primeiro — sem registrar a falha aqui, o bloqueio de força bruta
    // de polaris.php nunca mais via tentativa nenhuma (ele só conta
    // requisição que chega até ele). Mesmo arquivo/contador que
    // polaris.php usa, então os dois lados ficam em sincronia.
    polaris_core_registrar_falha_login();
    http_response_code(401);
    echo json_encode(['error' => 'Acesso não autorizado. Token inválido ou ausente.']);
    exit;
}

// Módulo: PATH_INFO (rota bonita futura, /api/core/router.php/ai) > query
// string > header custom > corpo. Vários caminhos aceitos de propósito —
// ainda não existe reescrita de URL (.htaccess) publicando /ai, /store
// etc. como caminho bonito; isso é trabalho de front-end/infra da Fase 2,
// fora do escopo do Core em si.
$moduloSlug = '';
if (!empty($_SERVER['PATH_INFO'])) {
    $moduloSlug = trim($_SERVER['PATH_INFO'], '/');
} elseif (!empty($_GET['modulo'])) {
    $moduloSlug = (string)$_GET['modulo'];
} elseif (!empty($_SERVER['HTTP_X_POLARIS_MODULE'])) {
    $moduloSlug = (string)$_SERVER['HTTP_X_POLARIS_MODULE'];
} elseif (!empty($body['modulo'])) {
    $moduloSlug = (string)$body['modulo'];
}

$acaoSolicitada = (string)($body['acao'] ?? '');
$usuarioId = polaris_core_sincronizar_usuario($currentUser);

// Banco fora do ar não pode calar o sistema inteiro. Antes, esta linha
// lançava PDOException que ninguém capturava: erro fatal, HTTP 500 com
// corpo vazio, em TODA requisição — inclusive o chat, que não usa banco
// pra nada. Era um sintoma sem mensagem, impossível de diagnosticar sem
// abrir o log do servidor.
//
// Agora: quem é admin passa, porque o nível dele é resolvido sem tocar no
// banco (ver polaris_core_nivel_efetivo). Quem não é admin depende do
// banco pra ter a permissão conferida, e sem essa conferência a resposta
// é recusa explícita — nunca liberação. Fecha, mas fecha dizendo por quê.
if ($usuarioId === null && empty($currentUser['admin'])) {
    http_response_code(503);
    echo json_encode([
        'ok' => false,
        'erro' => 'Banco de dados indisponível. Suas permissões não puderam ser conferidas, '
                . 'e por segurança o acesso fica suspenso até o banco voltar.',
        'codigo' => 'banco_indisponivel',
    ]);
    exit;
}

// --- Seletor de módulo (rota "/") — só por ação explícita
// ('core_modulos_listar'), NUNCA por corpo "vazio" de 'acao': o envio de
// chat principal (enviarAoPolaris, index-integrado.html) não manda
// 'acao' nenhuma — só messages/agente/modelo_ia/conversa_id. Tratar
// 'acao' vazia como pedido de seletor interceptava e quebrava o chat
// (achado testando esta branch: corpo sem 'acao' voltava a lista de
// módulos em vez da resposta da IA). Sem módulo E sem 'acao' reconhecida
// cai no padrão 'ai' logo abaixo, como qualquer outro tráfego legado. ---
if ($moduloSlug === '' && $acaoSolicitada === 'core_modulos_listar') {
    $catalogo = [];
    foreach (POLARIS_CORE_MODULOS as $slug => $info) {
        $catalogo[] = [
            'modulo' => $slug,
            'nome' => $info['nome'],
            'risco_padrao' => $info['risco_padrao'],
            'nivel' => polaris_core_nivel_efetivo($usuarioId, $slug, $currentUser['admin']),
        ];
    }
    echo json_encode(['ok' => true, 'usuario' => $currentUser['slug'], 'modulos' => $catalogo]);
    exit;
}

// --- Ações de administração do próprio Core (permissão/auditoria) —
// tratadas aqui, nunca encaminhadas pra frente, porque não existem em
// nenhum módulo real ainda. ---
if ($acaoSolicitada === 'core_status') {
    echo json_encode(['ok' => true, 'core' => true, 'usuario' => $currentUser['slug']]);
    exit;
}
if (in_array($acaoSolicitada, ['core_permissao_definir', 'core_permissao_listar', 'core_auditoria_listar'], true)) {
    if (!$currentUser['admin']) {
        http_response_code(403);
        echo json_encode(['ok' => false, 'erro' => 'Só o admin pode fazer isso.']);
        exit;
    }
    if ($acaoSolicitada === 'core_permissao_definir') {
        $resultado = polaris_core_definir_permissao(
            trim((string)($body['usuario_slug'] ?? '')),
            trim((string)($body['modulo_slug'] ?? '')),
            trim((string)($body['nivel'] ?? '')),
            $currentUser['slug']
        );
        polaris_core_registrar_auditoria($currentUser['slug'], 'core', 'core_permissao_definir', 'admin', false, false, $resultado['ok'] ? 'permitido' : 'erro');
        echo json_encode($resultado);
        exit;
    }
    if ($acaoSolicitada === 'core_permissao_listar') {
        $filtro = !empty($body['usuario_slug']) ? (string)$body['usuario_slug'] : null;
        echo json_encode(['ok' => true, 'permissoes' => polaris_core_listar_permissoes($filtro)]);
        exit;
    }
    if ($acaoSolicitada === 'core_auditoria_listar') {
        echo json_encode(['ok' => true, 'log' => polaris_core_listar_auditoria(
            (int)($body['limite'] ?? 100),
            !empty($body['usuario_slug']) ? (string)$body['usuario_slug'] : null,
            !empty($body['modulo_slug']) ? (string)$body['modulo_slug'] : null
        )]);
        exit;
    }
}

// --- Fase 2 (3.0-ai): tráfego legado do app não rotula "modulo" no
// corpo — é a MAIORIA das ações (chat, voz, histórico, task_tracking,
// kill switch, monitoramento, tudo que hoje chama polaris.php direto).
// Sem rótulo explícito, trata como AI: é o módulo que já aceita
// qualquer 'acao' e encaminha sem alterar nada pro mesmo polaris.php de
// sempre, com nível padrão 'execucao' pra todo mundo — mesmo acesso que
// já existe hoje, sem exceção nova. Só quem rotula 'store' (ou outro
// módulo) de propósito sai desse caminho padrão. ---
if ($moduloSlug === '') {
    $moduloSlug = 'ai';
}

if (!polaris_core_modulo_existe($moduloSlug)) {
    http_response_code(400);
    echo json_encode(['ok' => false, 'erro' => 'Módulo desconhecido: ' . $moduloSlug]);
    exit;
}

$nivel = polaris_core_nivel_efetivo($usuarioId, $moduloSlug, $currentUser['admin']);
if ($nivel === 'nenhum') {
    polaris_core_registrar_auditoria($currentUser['slug'], $moduloSlug, $acaoSolicitada, $nivel, false, false, 'negado');
    http_response_code(403);
    echo json_encode(['ok' => false, 'erro' => 'Sem permissão para este módulo.']);
    exit;
}

if (!empty($currentUser['crianca']) && empty($currentUser['admin']) && in_array($moduloSlug, ['bank', 'mart'], true)) {
    polaris_core_registrar_auditoria($currentUser['slug'], $moduloSlug, $acaoSolicitada, $nivel, false, false, 'negado_menor');
    http_response_code(403);
    echo json_encode(['ok' => false, 'erro' => 'Acesso restrito a maiores de 18 anos neste módulo.']);
    exit;
}

// Ações administrativas exclusivas de Bank/Mart no roteador unificado.
if (in_array($acaoSolicitada, ['mart_salvar_produto', 'painel_roi', 'roi_dashboard', 'faturamento_master', 'analytics_master', 'radar_stars_polaris', 'radar_analytics', 'risk_scores'], true) && empty($currentUser['admin'])) {
    polaris_core_registrar_auditoria($currentUser['slug'], $moduloSlug, $acaoSolicitada, $nivel, false, false, 'negado_admin');
    http_response_code(403);
    echo json_encode(['ok' => false, 'erro' => 'Ação restrita a administradores.']);
    exit;
}

// --- Confirmação obrigatória por clique em ação de risco alto — decidida
// ação por ação (ver risco.php), não pelo módulo inteiro: dentro de
// Security, ler status do kill switch ou listar admins não é risco
// nenhum (o painel admin chama isso sozinho ao carregar a tela, sem
// nunca mandar 'confirmado' — achado testando esta branch, o padrão
// antigo por módulo quebrava exatamente essa tela), mas ativar o kill
// switch ou revogar um admin é. Pay (Fase 2 seguinte) continua coberto
// pelo padrão do módulo — lá sim toda ação é transação de verdade. ---
$exigeConfirmacao = polaris_core_exige_confirmacao($moduloSlug, $acaoSolicitada);
$confirmado = !empty($body['confirmado']);
if ($exigeConfirmacao && !$confirmado) {
    polaris_core_registrar_auditoria($currentUser['slug'], $moduloSlug, $acaoSolicitada, $nivel, true, false, 'aguardando_confirmacao');
    echo json_encode([
        'ok' => false,
        'exige_confirmacao' => true,
        'motivo' => 'Ação de risco alto — confirme explicitamente (confirmado: true) para prosseguir.',
    ]);
    exit;
}

// Módulos ativos suportados pelo router (AI, Store, Mart, Security, Pay, Rewards, Bank).
if (!in_array($moduloSlug, ['ai', 'store', 'mart', 'security', 'pay', 'rewards', 'bank'], true)) {
    polaris_core_registrar_auditoria($currentUser['slug'], $moduloSlug, $acaoSolicitada, $nivel, $exigeConfirmacao, $confirmado, 'nao_implementado');
    http_response_code(501);
    echo json_encode(['ok' => false, 'erro' => "Módulo '{$moduloSlug}' ainda não implementado."]);
    exit;
}

// Ações OOP do Bank/Mart roteadas quando os controllers estão presentes (fail-closed com 501 caso contrário).
$acoesBankOop = ['carteira', 'wallet', 'pix_deposito', 'depositar_pix', 'pix_saque', 'sacar_pix', 'pix_saque_conciliar', 'pix_liquidar', 'transferir', 'transfer', 'painel_roi', 'roi_dashboard', 'faturamento_master', 'analytics_master', 'radar_stars_polaris', 'radar_analytics', 'risk_scores'];
if ($moduloSlug === 'bank' && in_array($acaoSolicitada, $acoesBankOop, true)) {
    $carregouBank = class_exists('\\Polaris\\Bank\\BankController');
    if (!$carregouBank && polaris_core_carregar_auth_service()) {
        foreach ([__DIR__ . '/../../bank/BankController.php', __DIR__ . '/../bank/BankController.php'] as $_bankCtrlPath) {
            if (is_file($_bankCtrlPath)) {
                require_once $_bankCtrlPath;
                $carregouBank = class_exists('\\Polaris\\Bank\\BankController');
                break;
            }
        }
    }
    if ($carregouBank) {
        polaris_core_registrar_auditoria($currentUser['slug'], $moduloSlug, $acaoSolicitada, $nivel, $exigeConfirmacao, $confirmado, 'permitido');
        (new \Polaris\Bank\BankController())->handle($acaoSolicitada, $body);
        exit;
    }
    polaris_core_registrar_auditoria($currentUser['slug'], $moduloSlug, $acaoSolicitada, $nivel, $exigeConfirmacao, $confirmado, 'indisponivel_core');
    http_response_code(501);
    echo json_encode(['ok' => false, 'erro' => 'Operação bancária avançada indisponível neste gateway; utilize o fluxo padrão de carteira/extrato.']);
    exit;
}

$acoesMartOop = ['vitrine', 'showcase', 'play_banners', 'radar_clima', 'calls_sugestoes'];
if ($moduloSlug === 'mart' && in_array($acaoSolicitada, $acoesMartOop, true)) {
    $carregouMart = class_exists('\\Polaris\\Mart\\MartController');
    if (!$carregouMart && polaris_core_carregar_auth_service()) {
        foreach ([__DIR__ . '/../../mart/MartController.php', __DIR__ . '/../mart/MartController.php'] as $_martCtrlPath) {
            if (is_file($_martCtrlPath)) {
                require_once $_martCtrlPath;
                $carregouMart = class_exists('\\Polaris\\Mart\\MartController');
                break;
            }
        }
    }
    if ($carregouMart) {
        polaris_core_registrar_auditoria($currentUser['slug'], $moduloSlug, $acaoSolicitada, $nivel, $exigeConfirmacao, $confirmado, 'permitido');
        (new \Polaris\Mart\MartController())->handle($acaoSolicitada, $body);
        exit;
    }
    polaris_core_registrar_auditoria($currentUser['slug'], $moduloSlug, $acaoSolicitada, $nivel, $exigeConfirmacao, $confirmado, 'indisponivel_core');
    http_response_code(501);
    echo json_encode(['ok' => false, 'erro' => 'Catálogo avançado do Mart indisponível neste gateway.']);
    exit;
}

// --- Encaminha pro backend real (polaris.php, hoje único dono de AI e
// Store) — proxy transparente: mesmo corpo bruto, mesmo header de token,
// resposta relayed como veio. ---
[$httpCode, $respostaBackend, ] = polaris_core_encaminhar_backend($corpoBruto, $sentToken);

if ($respostaBackend === false) {
    polaris_core_registrar_auditoria($currentUser['slug'], $moduloSlug, $acaoSolicitada, $nivel, $exigeConfirmacao, $confirmado, 'erro_upstream');
    http_response_code(502);
    echo json_encode(['ok' => false, 'erro' => 'Backend do módulo indisponível.']);
    exit;
}

polaris_core_registrar_auditoria($currentUser['slug'], $moduloSlug, $acaoSolicitada, $nivel, $exigeConfirmacao, $confirmado, 'permitido');
http_response_code($httpCode ?: 200);
echo $respostaBackend;
