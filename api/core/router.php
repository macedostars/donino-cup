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

// URL real do polaris.php no servidor — mesma pasta 'api/' documentada no
// cabeçalho de polaris.php, MAS calculada a partir de onde este próprio
// router.php está rodando (SCRIPT_NAME), não fixada na raiz do domínio.
// Isso é o que faz um deploy em pasta separada (ex.: starspolaris.com/3.0/)
// funcionar sem editar nada aqui: SCRIPT_NAME vira
// "/3.0/api/core/router.php" nesse caso, tira o sufixo conhecido
// ("/api/core/router.php") e sobra "/3.0" como base — na raiz, o mesmo
// cálculo sobra "" (vazio), voltando ao comportamento de sempre. Sobrepõe
// definindo POLARIS_CORE_BACKEND_AI_URL em config.php se o caminho real
// divergir mesmo assim, sem precisar tocar código.
if (!defined('POLARIS_CORE_BACKEND_AI_URL')) {
    $hostAtual = $_SERVER['HTTP_HOST'] ?? 'starspolaris.com';
    $scriptAtual = $_SERVER['SCRIPT_NAME'] ?? '/api/core/router.php';
    $basePathAtual = preg_replace('#/api/core/router\.php$#', '', $scriptAtual);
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
header('Access-Control-Allow-Headers: Content-Type, X-Polaris-Token, X-Polaris-Module');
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

$sentToken = $_SERVER['HTTP_X_POLARIS_TOKEN'] ?? '';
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

// --- Módulos ainda sem backend (Fase 2 em diante) --- security, pay e
// rewards entraram nas branches 3.0-security/3.0-pay/3.0-rewards:
// controle de acesso, Mercado Pago (link/Pix/cartão/checkout) e
// cashback/pontos/indicação (MGM) também vivem dentro de polaris.php,
// mesmo padrão de AI/Store — encaminha pro mesmo backend. ---
if (!in_array($moduloSlug, ['ai', 'store', 'security', 'pay', 'rewards'], true)) {
    polaris_core_registrar_auditoria($currentUser['slug'], $moduloSlug, $acaoSolicitada, $nivel, $exigeConfirmacao, $confirmado, 'nao_implementado');
    http_response_code(501);
    echo json_encode(['ok' => false, 'erro' => "Módulo '{$moduloSlug}' ainda não implementado (chega na Fase 2)."]);
    exit;
}

// --- Encaminha pro backend real (polaris.php, hoje único dono de AI e
// Store) — proxy transparente: mesmo corpo bruto, mesmo header de token,
// resposta relayed como veio. ---
$ch = curl_init(POLARIS_CORE_BACKEND_AI_URL);
curl_setopt_array($ch, [
    CURLOPT_POST => true,
    CURLOPT_POSTFIELDS => $corpoBruto,
    // X-Forwarded-Proto: https sempre, mesmo quando a URL de destino já é
    // https:// — defesa extra pro caso da hospedagem ficar atrás de um
    // proxy/CDN que termina TLS antes do PHP (ex.: Cloudflare); sem isso,
    // o polaris.php recusaria esta chamada interna com "HTTPS obrigatório"
    // se $_SERVER['HTTPS'] não vier setado nesse cenário.
    CURLOPT_HTTPHEADER => ['Content-Type: application/json', 'X-Polaris-Token: ' . $sentToken, 'X-Forwarded-Proto: https'],
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_TIMEOUT => 120, // chamadas de IA/voz podem demorar
]);
$respostaBackend = curl_exec($ch);
$erroCurl = curl_error($ch);
$httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
curl_close($ch);

if ($respostaBackend === false) {
    polaris_core_registrar_auditoria($currentUser['slug'], $moduloSlug, $acaoSolicitada, $nivel, $exigeConfirmacao, $confirmado, 'erro_upstream');
    http_response_code(502);
    echo json_encode(['ok' => false, 'erro' => 'Backend do módulo indisponível.', 'detalhe' => $erroCurl]);
    exit;
}

polaris_core_registrar_auditoria($currentUser['slug'], $moduloSlug, $acaoSolicitada, $nivel, $exigeConfirmacao, $confirmado, 'permitido');
http_response_code($httpCode ?: 200);
echo $respostaBackend;
