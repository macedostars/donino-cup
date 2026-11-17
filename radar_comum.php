<?php
declare(strict_types=1);

/**
 * RADAR / MUNDO REAL — NÚCLEO COMUM (autenticação, regras de visibilidade, armazenamento).
 *
 * Usado por radar_telemetria.php e radar_contas.php. Substitui as versões anteriores, que:
 *   - devolviam a lista de todos (com GPS real) para QUALQUER pessoa, até sem token;
 *   - tratavam como master qualquer token com "admin" no meio, ou começando com "stars_"/"Dg3",
 *     e aceitavam token escrito no código;
 *   - aceitavam o "slug" mandado pelo cliente quando o token era inválido (qualquer um gravava
 *     posição como outra pessoa), e a página mandava slug fixo "sergio" para todo mundo;
 *   - gravavam chaves ilimitadas no arquivo e guardavam o IP (campo que o cliente pode forjar);
 *   - respondiam com Access-Control-Allow-Origin: *.
 *
 * Regras daqui:
 *   - Quem é a pessoa vem SÓ do token, resolvido pelo AuthService do gateway (JWT do login ou
 *     token legado do POLARIS_USERS). Nada do que o cliente escreve no corpo define identidade.
 *   - Admin/master vê todos. Conta comum vê só a própria posição.
 *   - Conta de criança (flag 'crianca' no POLARIS_USERS) só aparece para o responsável, para a
 *     própria conta e para o master — mesma regra de posição de menor do monólito.
 *   - Posições cadastradas de membros NÃO ficam mais no código: vêm de radar-contas-base.json
 *     dentro de polaris-secrets/ (fora do site) e só aparecem para admin/master.
 */

require_once __DIR__ . '/bootstrap.php';

const RADAR_AO_VIVO_SEGUNDOS = 300;      // posição enviada nos últimos 5 min = "ao vivo"
const RADAR_ATIVO_SEGUNDOS   = 1800;     // última atividade no app em 30 min = "online"
const RADAR_GUARDA_SEGUNDOS  = 86400;    // posição mais velha que 24 h é apagada
const RADAR_MAX_REGISTROS    = 500;
const RADAR_INTERVALO_MIN    = 1;        // no máximo 1 gravação por segundo por pessoa

function radar_responder(int $codigo, array $corpo): void
{
    if (!headers_sent()) {
        http_response_code($codigo);
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store');   // localização de pessoas nunca fica em cache
    }
    echo json_encode($corpo, JSON_UNESCAPED_UNICODE);
    exit;
}

/** Sem CORS aberto. Só devolve os cabeçalhos para a origem exata configurada em ALLOWED_ORIGIN. */
function radar_cors(): void
{
    $origem = (string)($_SERVER['HTTP_ORIGIN'] ?? '');
    $permitida = defined('ALLOWED_ORIGIN') ? rtrim((string)ALLOWED_ORIGIN, '/') : '';
    if ($origem !== '' && $permitida !== '' && hash_equals($permitida, rtrim($origem, '/'))) {
        header('Access-Control-Allow-Origin: ' . $permitida);
        header('Vary: Origin');
        header('Access-Control-Allow-Methods: GET, POST, OPTIONS');
        header('Access-Control-Allow-Headers: Content-Type, X-Polaris-Token, Authorization');
    }
    if (($_SERVER['REQUEST_METHOD'] ?? '') === 'OPTIONS') {
        http_response_code(204);
        exit;
    }
}

function radar_exigir_https(): void
{
    $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
    $dev = function_exists('polaris_ambiente_dev') && polaris_ambiente_dev();
    if (!$https && !$dev) {
        radar_responder(403, ['ok' => false, 'error' => 'HTTPS obrigatório.']);
    }
}

/** Corpo JSON da requisição, lido uma vez só. */
function radar_corpo(): array
{
    static $cache = null;
    if ($cache === null) {
        $bruto = (string)file_get_contents('php://input');
        if (strlen($bruto) > 8192) {
            radar_responder(413, ['ok' => false, 'error' => 'Corpo grande demais.']);
        }
        $j = json_decode($bruto, true);
        $cache = is_array($j) ? $j : [];
    }
    return $cache;
}

/** Token: cabeçalho X-Polaris-Token (preferido), Bearer, ou ?token= (compatibilidade). */
function radar_token(): string
{
    $t = (string)($_SERVER['HTTP_X_POLARIS_TOKEN'] ?? '');
    if ($t === '') {
        $a = (string)($_SERVER['HTTP_AUTHORIZATION'] ?? '');
        if (stripos($a, 'Bearer ') === 0) {
            $t = trim(substr($a, 7));
        }
    }
    if ($t === '') {
        $t = (string)($_GET['token'] ?? '');
    }
    return substr($t, 0, 4096);
}

function radar_ip(): string
{
    // Só o endereço da conexão. X-Forwarded-For e CF-Connecting-IP o cliente consegue forjar.
    return (string)($_SERVER['REMOTE_ADDR'] ?? '0.0.0.0');
}

/**
 * Quem está chamando, ou encerra com 401. Usa o mesmo AuthService do gateway (relê o cadastro,
 * não confia em claims) e o mesmo limitador de força bruta por IP do login.
 */
function radar_usuario_ou_401(): array
{
    $limitador = class_exists('\\Polaris\\Security\\RateLimiter') ? new \Polaris\Security\RateLimiter() : null;
    $ip = radar_ip();
    try {
        if ($limitador !== null && $limitador->isIpBlocked($ip)) {
            radar_responder(401, ['ok' => false, 'error' => 'Acesso não autorizado.']);
        }
    } catch (\Throwable $e) {
        // limitador indisponível não pode abrir a porta: segue para a checagem do token
    }

    $token = radar_token();
    $usuario = null;
    if ($token !== '' && class_exists('\\Polaris\\Auth\\AuthService')) {
        try {
            $usuario = (new \Polaris\Auth\AuthService())->resolveCurrentUser($token);
        } catch (\Throwable $e) {
            $usuario = null;
        }
    }
    if (!is_array($usuario) || empty($usuario['slug'])) {
        try {
            if ($limitador !== null) {
                $limitador->recordFailedAttempt($ip);
            }
        } catch (\Throwable $e) {
        }
        radar_responder(401, ['ok' => false, 'error' => 'Acesso não autorizado.']);
    }
    return $usuario;
}

function radar_ve_todos(array $usuario): bool
{
    return !empty($usuario['master_admin']) || !empty($usuario['admin']);
}

/** Flags de menor vindas do POLARIS_USERS, pré-cadastros aprovados e AuthService. */
function radar_info_menor(string $slug): array
{
    if ($slug === '') {
        return ['crianca' => false, 'responsavel' => ''];
    }
    if (defined('POLARIS_USERS') && is_array(POLARIS_USERS)) {
        foreach (POLARIS_USERS as $info) {
            if (is_array($info) && ($info['slug'] ?? '') === $slug && !empty($info['crianca'])) {
                return ['crianca' => true, 'responsavel' => (string)($info['responsavel'] ?? '')];
            }
        }
    }
    if (defined('POLARIS_SECRETS_DIR')) {
        $pcFile = rtrim((string)POLARIS_SECRETS_DIR, '/\\') . '/pre-cadastros.json';
        if (is_file($pcFile)) {
            $listaPc = json_decode((string)@file_get_contents($pcFile), true);
            if (is_array($listaPc)) {
                if (!function_exists('polaris_pi_aplicar_idade')) {
                    foreach ([__DIR__ . '/protecao-infantil.php', __DIR__ . '/../protecao-infantil.php'] as $_piCand) {
                        if (is_file($_piCand)) { require_once $_piCand; break; }
                    }
                }
                foreach ($listaPc as $pc) {
                    if (!is_array($pc) || ($pc['slug'] ?? '') !== $slug || ($pc['status'] ?? '') !== 'aprovado') {
                        continue;
                    }
                    $pcNorm = function_exists('polaris_pi_aplicar_idade') ? polaris_pi_aplicar_idade($pc) : $pc;
                    if (!empty($pcNorm['crianca'])) {
                        return ['crianca' => true, 'responsavel' => (string)($pcNorm['responsavel'] ?? '')];
                    }
                }
            }
        }
    }
    if (class_exists('\\Polaris\\Auth\\AuthService')) {
        try {
            foreach ((new \Polaris\Auth\AuthService())->getAllUsers() as $u) {
                if (is_array($u) && ($u['slug'] ?? '') === $slug && !empty($u['crianca'])) {
                    return ['crianca' => true, 'responsavel' => (string)($u['responsavel'] ?? '')];
                }
            }
        } catch (\Throwable $e) {
        }
    }
    return ['crianca' => false, 'responsavel' => ''];
}

function radar_pode_ver_entrada(array $entrada, array $usuario): bool
{
    if (empty($entrada['crianca'])) {
        return true;
    }
    return !empty($usuario['master_admin'])
        || (string)$usuario['slug'] === (string)($entrada['slug'] ?? '')
        || ((string)($entrada['responsavel'] ?? '') !== '' && (string)$usuario['slug'] === (string)$entrada['responsavel']);
}

function radar_texto_seguro(string $s, int $max): string
{
    $s = preg_replace('/[\x00-\x1F\x7F]/u', '', $s) ?? '';
    return function_exists('mb_substr') ? mb_substr($s, 0, $max) : substr($s, 0, $max);
}

function radar_arquivo_telemetria(): string
{
    return POLARIS_SECRETS_DIR . '/telemetria_dispositivos.json';
}

/** Lê, deixa $alterar mexer e grava, tudo sob flock (duas gravações juntas não se perdem). */
function radar_atualizar_telemetria(callable $alterar): void
{
    $fp = @fopen(radar_arquivo_telemetria(), 'c+');
    if (!$fp) {
        radar_responder(500, ['ok' => false, 'error' => 'Não foi possível gravar a posição.']);
    }
    if (flock($fp, LOCK_EX)) {
        $bruto = stream_get_contents($fp);
        $dados = json_decode((string)$bruto, true);
        $dados = is_array($dados) ? $dados : [];
        $dados = $alterar($dados);
        ftruncate($fp, 0);
        rewind($fp);
        fwrite($fp, json_encode($dados, JSON_UNESCAPED_UNICODE));
        fflush($fp);
        flock($fp, LOCK_UN);
    }
    fclose($fp);
}

function radar_ler_json(string $arquivo): array
{
    if (!is_file($arquivo)) {
        return [];
    }
    $j = json_decode((string)@file_get_contents($arquivo), true);
    return is_array($j) ? $j : [];
}

/** Monta a resposta (contas/aparelhos) já filtrada para quem pergunta. */
function radar_montar_lista(array $usuario): array
{
    $agora = time();
    $verTodos = radar_ve_todos($usuario);
    $telemetria = radar_ler_json(radar_arquivo_telemetria());
    $atividade = radar_ler_json(POLARIS_SECRETS_DIR . '/ultima-atividade.json');
    $base = $verTodos ? radar_ler_json(POLARIS_SECRETS_DIR . '/radar-contas-base.json') : [];

    if ($verTodos) {
        $slugs = array_values(array_unique(array_merge(array_keys($base), array_keys($telemetria))));
    } else {
        // conta comum: a própria posição + a dos menores pelos quais é responsável
        $slugs = [(string)$usuario['slug']];
        foreach ($telemetria as $k => $v) {
            if (!empty($v['crianca']) && (string)($v['responsavel'] ?? '') === (string)$usuario['slug']) {
                $slugs[] = (string)$k;
            }
        }
    }

    $lista = [];
    foreach ($slugs as $slug) {
        $slug = (string)$slug;
        $ao = $telemetria[$slug] ?? null;
        $cad = $base[$slug] ?? null;
        if ($ao === null && $cad === null) {
            continue;
        }
        $entrada = $ao ?? ['slug' => $slug, 'crianca' => false];
        if (!radar_pode_ver_entrada($entrada, $usuario)) {
            continue;
        }

        $eu = ($slug === (string)$usuario['slug']);
        if ($ao !== null) {
            $diff = max(0, $agora - (int)($ao['timestamp'] ?? 0));
            $vivo = $diff < RADAR_AO_VIVO_SEGUNDOS;
            $lat = (float)$ao['lat'];
            $lng = (float)$ao['lng'];
            $fonte = 'gps_aparelho_real';
            $textoAtividade = $vivo ? '🟢 GPS AO VIVO DO APARELHO' : '🛰️ ÚLTIMO SINAL DO APARELHO';
            $online = $vivo;
            $dispositivo = ($verTodos || $eu) ? (string)($ao['dispositivo'] ?? '') : '';
            $segundos = $diff;
            $precisao = (float)($ao['accuracy'] ?? 0);
            $vel = (float)($ao['speed'] ?? 0);
            $rumo = (float)($ao['heading'] ?? 0);
            $alt = (float)($ao['altitude'] ?? 0);
        } else {
            $ts = (int)($atividade[$slug] ?? 0);
            $online = $ts > 0 && ($agora - $ts) < RADAR_ATIVO_SEGUNDOS;
            $lat = (float)$cad['lat'];
            $lng = (float)$cad['lng'];
            $fonte = 'posicao_cadastrada';
            $textoAtividade = $online ? '🟢 ATIVO NO APP' : '⚪ POSIÇÃO CADASTRADA';
            $dispositivo = '';
            $segundos = $ts > 0 ? max(0, $agora - $ts) : -1;
            $precisao = 0.0;
            $vel = $rumo = $alt = 0.0;
        }

        $lista[] = [
            'slug' => $slug,
            'nome' => (string)($cad['nome'] ?? $ao['nome'] ?? $slug),
            'cargo' => (string)($cad['cargo'] ?? $ao['cargo'] ?? 'Membro'),
            'cidade' => (string)($cad['cidade'] ?? '—'),
            'lat' => $lat,
            'lng' => $lng,
            'accuracy' => $precisao,
            'speed' => $vel,
            'heading' => $rumo,
            'altitude' => $alt,
            'cor' => (string)($cad['cor'] ?? '#38bdf8'),
            'veiculo' => (string)($cad['veiculo'] ?? '—'),
            'nivel' => (string)($cad['nivel'] ?? (!empty($ao['is_master']) ? 'Master' : 'Membro')),
            'avatar' => (string)($cad['avatar'] ?? ''),
            'online' => $online,
            'atividade' => $textoAtividade,
            'fonte' => $fonte,
            'dispositivo' => $dispositivo,
            'segundos_atras' => $segundos,
            'eu' => $eu,
        ];
    }

    return [
        'ok' => true,
        'servidor_tempo' => date('Y-m-d H:i:s'),
        'solicitante' => (string)($usuario['nome'] ?? ''),
        'visualizador' => (string)($usuario['nome'] ?? ''),
        'is_master' => $verTodos,
        'total_contas_ativas' => count($lista),
        'total_aparelhos' => count($lista),
        'contas' => $lista,
        'aparelhos' => $lista,
    ];
}
