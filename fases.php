<?php
declare(strict_types=1);

/**
 * Movido do repositório Stars-Polaris (pertencia ao StarsPolaris de
 * verdade — mesmo config.php, mesmo starspolaris.com — estava só no
 * repositório errado). Ajustes feitos na mudança:
 *  - require_once do config.php trocado pro caminho relativo já usado
 *    em polaris.php (__DIR__ . '/../../polaris-secrets/config.php'),
 *    em vez do caminho absoluto fixo '/home2/serg6465/...' — mais
 *    portável entre staging/produção.
 *  - Autenticação trocada de header "Authorization: Bearer" (lido via
 *    getallheaders(), só funciona sob SAPI Apache com mod_php) pra
 *    header "X-Admin-Token" custom, lido via $_SERVER['HTTP_X_ADMIN_TOKEN'].
 *    Mesmo motivo que fez polaris.php usar X-Polaris-Token em vez de
 *    Authorization: em hospedagem compartilhada (Apache/mod_php), o
 *    header Authorization é frequentemente descartado antes de chegar
 *    no PHP, a menos que .htaccess libere explicitamente (CGIPassAuth
 *    ou regra de rewrite) — headers custom com prefixo X- não sofrem
 *    esse problema. Sem essa troca, a autenticação de admin desse
 *    endpoint arriscava falhar silenciosamente no servidor real.
 *
 * O config.php continua fora deste repositório (vive em
 * polaris-secrets/config.php no servidor) e precisa definir:
 *   define('POLARIS_ENV', 'staging'); // ou 'producao'
 *   define('ADMIN_TOKEN', '...');
 * Ver config-referencia-completo.php para o restante do template.
 */
// Duas profundidades, como polaris.php e conectores.php: raiz (api/) sobe 2
// níveis, deploy em pasta separada (3.0/api/) sobe 3. Sem isso o arquivo
// morre com erro fatal fora da raiz, antes de emitir qualquer JSON.
$fasesConfigEncontrado = null;
foreach ([
    __DIR__ . '/../polaris-secrets/config.php',
    __DIR__ . '/../../polaris-secrets/config.php',
    __DIR__ . '/../../../polaris-secrets/config.php',
] as $fasesCandidato) {
    if (is_file($fasesCandidato)) { $fasesConfigEncontrado = $fasesCandidato; break; }
}
if ($fasesConfigEncontrado === null) {
    http_response_code(500);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['ok' => false, 'erro' => 'Configuração não encontrada (polaris-secrets).']);
    exit;
}
require_once($fasesConfigEncontrado);

header('Content-Type: application/json; charset=utf-8');
header('X-Content-Type-Options: nosniff');
header('Cache-Control: no-store');

$fasesHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
    || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
$fasesDev = defined('POLARIS_ENV') && strtolower((string)POLARIS_ENV) === 'development'
    && in_array((string)($_SERVER['REMOTE_ADDR'] ?? ''), ['127.0.0.1', '::1'], true);
if (!$fasesHttps && !$fasesDev && PHP_SAPI !== 'cli') {
    http_response_code(403);
    echo json_encode(['erro' => 'HTTPS obrigatório.'], JSON_UNESCAPED_UNICODE);
    exit;
}

define(
    'FASES_CONFIG_PATH',
    is_file(__DIR__ . '/fases-config.json')
        ? __DIR__ . '/fases-config.json'
        : __DIR__ . '/../fases-config.json'
);
const CAMPOS_PERMITIDOS = ['status_staging', 'status_producao'];

function fases_responder(int $codigoHttp, array $corpo): void
{
    http_response_code($codigoHttp);
    echo json_encode($corpo, JSON_UNESCAPED_UNICODE);
    exit;
}

function fases_carregar(): array
{
    if (!file_exists(FASES_CONFIG_PATH)) {
        fases_responder(500, ['erro' => 'fases-config.json não encontrado neste ambiente']);
    }

    $config = json_decode((string) file_get_contents(FASES_CONFIG_PATH), true);

    if (!is_array($config) || !isset($config['fases'])) {
        fases_responder(500, ['erro' => 'fases-config.json inválido']);
    }

    return $config;
}

function fases_salvar(array $config): void
{
    file_put_contents(
        FASES_CONFIG_PATH,
        json_encode($config, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE) . "\n",
        LOCK_EX
    );
}

function fases_admin_autenticado(): bool
{
    if (!defined('ADMIN_TOKEN') || ADMIN_TOKEN === '') {
        return false;
    }

    $token = trim($_SERVER['HTTP_X_ADMIN_TOKEN'] ?? '');

    return $token !== '' && hash_equals(ADMIN_TOKEN, $token);
}

$metodo = $_SERVER['REQUEST_METHOD'] ?? 'GET';

if (!fases_admin_autenticado()) {
    fases_responder(403, ['erro' => 'Acesso negado: token de admin inválido']);
}

if ($metodo === 'GET') {
    fases_responder(200, fases_carregar());
}

if ($metodo === 'POST') {

    $entrada = json_decode((string) file_get_contents('php://input'), true);
    $id = $entrada['id'] ?? null;
    $campo = $entrada['campo'] ?? null;
    $valor = $entrada['valor'] ?? null;

    if (!is_string($id) || !in_array($campo, CAMPOS_PERMITIDOS, true) || !is_bool($valor)) {
        fases_responder(400, ['erro' => 'Parâmetros inválidos. Esperado: {id, campo, valor:boolean}']);
    }

    $config = fases_carregar();
    $encontrada = false;

    foreach ($config['fases'] as &$fase) {
        if ($fase['id'] !== $id) {
            continue;
        }

        $encontrada = true;

        // Regra de proteção: não é possível promover pra produção sem
        // antes estar validada (status_staging: true) na mesma config.
        if ($campo === 'status_producao' && $valor === true && empty($fase['status_staging'])) {
            fases_responder(422, [
                'erro' => "Não é possível ativar '{$id}' em produção sem status_staging=true primeiro",
            ]);
        }

        $fase[$campo] = $valor;
        break;
    }
    unset($fase);

    if (!$encontrada) {
        fases_responder(404, ['erro' => "Fase '{$id}' não encontrada"]);
    }

    fases_salvar($config);
    fases_responder(200, $config);
}

fases_responder(405, ['erro' => 'Método não permitido']);
