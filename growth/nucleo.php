<?php
declare(strict_types=1);

/**
 * STARS POLARIS COMMUNITY & GROWTH NETWORK — núcleo do módulo (api/growth/)
 *
 * Módulo ADITIVO do servidor 3.0: atende só ações com prefixo `cg_`, chamado pelo gateway (api/polaris.php) do mesmo
 * jeito que Bank, Calls e Play. Não altera nenhuma ação, tabela ou contrato existente:
 *   - as tabelas originais da Community (publicacoes, curtidas, comentarios, amizades, bloqueios, notificacoes_sociais…)
 *     são LIDAS; nunca escritas por este módulo;
 *   - tudo o que é novo vive em tabelas cg_* (migracoes/001_community_core.sql).
 * Contrato de resposta: JSON { ok: bool, ... } ; erro → { ok:false, erro:"mensagem para pessoas", codigo:"curto" } + HTTP.
 */

const CG_VERSAO = '1.0.0';
const CG_PAGINA_FEED = 20;
const CG_MIDIA_MAX_IMAGEM = 6 * 1024 * 1024;   // depois de decodificar
const CG_MIDIA_MAX_VIDEO = 12 * 1024 * 1024;   // o gateway aceita até 15 MB de corpo
const CG_MIDIAS_POR_POST = 10;

final class CgErro extends RuntimeException
{
    public int $http; public string $codigo;
    public function __construct(string $mensagem, string $codigo = 'invalido', int $http = 400)
    { parent::__construct($mensagem); $this->http = $http; $this->codigo = $codigo; }
}

/* ---------------- ambiente ---------------- */

function cg_db(): PDO
{
    static $pdo = null;
    if ($pdo instanceof PDO) return $pdo;
    $pdo = function_exists('polaris_get_db') ? polaris_get_db() : null;
    if (!$pdo instanceof PDO) throw new CgErro('Banco de dados indisponível agora.', 'sem_banco', 503);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
    return $pdo;
}

function cg_agora(): string { return gmdate('Y-m-d H:i:s'); }

function cg_id(string $prefixo): string { return $prefixo . '_' . bin2hex(random_bytes(10)); }

function cg_uuid(): string
{
    $b = random_bytes(16); $b[6] = chr((ord($b[6]) & 0x0f) | 0x40); $b[8] = chr((ord($b[8]) & 0x3f) | 0x80);
    return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($b), 4));
}

function cg_slugify(string $texto): string
{
    $t = iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $texto) ?: $texto;
    $t = strtolower(preg_replace('/[^a-zA-Z0-9]+/', '-', $t) ?? '');
    return trim(substr($t, 0, 50), '-') ?: 'item';
}

function cg_json_saida(array $dados, int $http = 200): void
{
    if (!headers_sent()) { http_response_code($http); header('Content-Type: application/json; charset=utf-8'); }
    echo json_encode($dados, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
}

function cg_texto($v, int $max, bool $obrigatorio = false, string $campo = 'texto'): ?string
{
    $t = trim((string)($v ?? ''));
    $t = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', '', $t) ?? '';
    if ($t === '') { if ($obrigatorio) throw new CgErro("Preencha o campo {$campo}.", 'campo_vazio'); return null; }
    if (mb_strlen($t) > $max) throw new CgErro("O campo {$campo} passou de {$max} caracteres.", 'muito_longo');
    return $t;
}

function cg_enum($v, array $permitidos, string $padrao, string $campo)
{
    $v = $v === null || $v === '' ? $padrao : (string)$v;
    if (!in_array($v, $permitidos, true)) throw new CgErro("Valor inválido em {$campo}.", 'valor_invalido');
    return $v;
}

function cg_exigir_sistema_ligado(): void
{
    if (!defined('POLARIS_SECRETS_DIR')) return;
    $arq = POLARIS_SECRETS_DIR . '/kill-switch.json';
    $ks = is_file($arq) ? json_decode((string)@file_get_contents($arq), true) : null;
    if (is_array($ks) && !empty($ks['ativo'])) throw new CgErro('Sistema temporariamente indisponível para manutenção. Tente novamente em instantes.', 'manutencao', 503);
}

/* ---------------- quem está pedindo ---------------- */

final class CgPessoa
{
    public string $slug; public string $nome; public bool $admin; public bool $master; public bool $crianca; public string $plano; public string $email = '';
    public function __construct(array $u)
    {
        $this->slug = (string)$u['slug']; $this->nome = (string)($u['nome'] ?? $u['slug']);
        $this->admin = !empty($u['admin']) || !empty($u['master_admin']); $this->master = !empty($u['master_admin']);
        $this->crianca = !empty($u['crianca']); $this->plano = (string)($u['plano'] ?? 'free');
        $this->email = (string)($u['email'] ?? '');
    }
}

function cg_pessoa_atual(): CgPessoa
{
    // Uma fonte só de "quem é e se é admin": quando a ação chega pelo polaris.php (o caminho normal), a pessoa já foi
    // identificada lá nesta mesma requisição ($currentUser e $currentUserIsAdmin, os mesmos que a ação 'usuarios' usa
    // para a tela decidir o que mostrar). Refazer a identificação aqui por outro caminho deixou a tela de admin aberta
    // e o servidor dizendo "só o admin" para a mesma conta (25/11/2026). Fora do polaris.php, o AuthService decide.
    if (isset($GLOBALS['currentUser'], $GLOBALS['currentUserSlug']) && is_array($GLOBALS['currentUser']) && (string)$GLOBALS['currentUserSlug'] !== '') {
        $u = $GLOBALS['currentUser'];
        $u['slug'] = (string)$GLOBALS['currentUserSlug'];
        $u['admin'] = !empty($GLOBALS['currentUserIsAdmin']);
        $u['master_admin'] = !empty($GLOBALS['currentUserIsMasterAdmin']);
        $p = new CgPessoa($u);
        if ($p->crianca) throw new CgErro('Rede social não está disponível nessa conta.', 'crianca', 403);
        return $p;
    }
    if (!class_exists('\\Polaris\\Auth\\AuthService')) throw new CgErro('Serviço de login indisponível.', 'sem_login', 503);
    $u = (new \Polaris\Auth\AuthService())->resolveCurrentUser();
    if (!$u) throw new CgErro('Sessão inválida. Entre de novo.', 'sem_sessao', 401);
    $p = new CgPessoa($u);
    // A rede social é só para adultos (regra original da Community, mantida).
    if ($p->crianca) throw new CgErro('Rede social não está disponível nessa conta.', 'crianca', 403);
    return $p;
}

/** nomes de todas as pessoas (slug => nome), sem contas de criança (nunca aparecem na rede) */
function cg_pessoas(): array
{
    static $mapa = null;
    if ($mapa !== null) return $mapa;
    $mapa = [];
    try {
        foreach ((new \Polaris\Auth\AuthService())->getAllUsers() as $u) {
            if (!is_array($u) || empty($u['slug']) || !empty($u['crianca'])) continue;
            $mapa[(string)$u['slug']] = (string)($u['nome'] ?? $u['slug']);
        }
    } catch (\Throwable $e) { /* sem lista: só os slugs aparecem */ }
    return $mapa;
}

function cg_perfis_avatares(): array
{
    static $av = null;
    if ($av !== null) return $av;
    $av = [];
    if (!defined('POLARIS_SECRETS_DIR')) return $av;
    $arq = POLARIS_SECRETS_DIR . '/perfis-publicos.json';
    if (!is_file($arq)) return $av;
    $raw = @file_get_contents($arq);
    $dados = $raw ? json_decode($raw, true) : null;
    if (!is_array($dados)) return $av;
    foreach ($dados as $slug => $info) {
        if (is_array($info) && !empty($info['avatar'])) {
            $av[(string)$slug] = '/avatares/' . $info['avatar'];
        }
    }
    return $av;
}

function cg_pessoa_publica(string $slug): array
{
    $p = cg_pessoas();
    $av = cg_perfis_avatares();
    return ['slug' => $slug, 'nome' => $p[$slug] ?? $slug, 'avatar_url' => $av[$slug] ?? null];
}

function cg_existe_pessoa(string $slug): bool { return isset(cg_pessoas()[$slug]); }

/* ---------------- relações (lidas das tabelas ORIGINAIS) ---------------- */

function cg_amigos(string $slug): array
{
    $st = cg_db()->prepare("SELECT CASE WHEN solicitante_slug = ? THEN destinatario_slug ELSE solicitante_slug END amigo
                             FROM amizades WHERE status = 'aceita' AND (solicitante_slug = ? OR destinatario_slug = ?)");
    $st->execute([$slug, $slug, $slug]);
    return array_column($st->fetchAll(), 'amigo');
}

function cg_bloqueados_com(string $slug): array
{
    // qualquer bloqueio, nos dois sentidos, some da rede para os dois
    try {
        $st = cg_db()->prepare("SELECT bloqueador_slug a, bloqueado_slug b FROM bloqueios WHERE bloqueador_slug = ? OR bloqueado_slug = ?");
        $st->execute([$slug, $slug]);
    } catch (\Throwable $e) { return []; }
    $r = [];
    foreach ($st->fetchAll() as $l) { $r[] = $l['a'] === $slug ? $l['b'] : $l['a']; }
    return array_values(array_unique($r));
}

/* ---------------- limite de frequência (anti-spam) ---------------- */

const CG_LIMITES = [
    'publicar' => [10, 60], 'comentar' => [20, 60], 'curtir' => [60, 60], 'seguir' => [30, 60], 'compartilhar' => [10, 60],
    'denunciar' => [10, 3600], 'pagina_criar' => [5, 86400], 'grupo_criar' => [10, 86400], 'buscar' => [60, 60],
    'diretor_missao' => [20, 86400], 'diretor_avancar' => [30, 60], 'interesse' => [20, 3600], 'distribuir' => [20, 3600], 'mart_ext' => [30, 60], 'pedido' => [60, 60], 'criador' => [30, 60], 'assinatura' => [20, 60], 'gorjeta' => [20, 60], 'drop' => [60, 60], 'drop_sinc' => [6, 3600],
    'geral' => [180, 60],   // qualquer ação cg_ (o limite original de 20/min do polaris.legacy.php não alcança este módulo)
];

function cg_limite(CgPessoa $p, string $acao): void
{
    if (!isset(CG_LIMITES[$acao])) return;
    [$max, $janela] = CG_LIMITES[$acao];
    $inicio = gmdate('Y-m-d H:i:s', intdiv(time(), $janela) * $janela);
    $db = cg_db();
    $db->prepare("INSERT INTO cg_limites (pessoa_slug, acao, janela_inicio, contagem) VALUES (?,?,?,1)
                  ON DUPLICATE KEY UPDATE contagem = contagem + 1")->execute([$p->slug, $acao, $inicio]);
    $st = $db->prepare("SELECT contagem FROM cg_limites WHERE pessoa_slug = ? AND acao = ? AND janela_inicio = ?");
    $st->execute([$p->slug, $acao, $inicio]);
    if ((int)$st->fetchColumn() > $max) throw new CgErro('Muitas ações seguidas. Espere um pouco e tente de novo.', 'limite', 429);
    if (random_int(1, 200) === 1) { // faxina ocasional
        $db->prepare("DELETE FROM cg_limites WHERE janela_inicio < ?")->execute([gmdate('Y-m-d H:i:s', time() - 2 * 86400)]);
    }
}

/* ---------------- auditoria, notificações, eventos ---------------- */

function cg_auditar(string $ator, string $acao, ?string $alvoTipo = null, ?string $alvoId = null, array $detalhe = []): void
{
    cg_db()->prepare("INSERT INTO cg_auditoria (ator_slug, acao, alvo_tipo, alvo_id, detalhe) VALUES (?,?,?,?,?)")
        ->execute([$ator, $acao, $alvoTipo, $alvoId, $detalhe ? json_encode($detalhe, JSON_UNESCAPED_UNICODE) : null]);
}

function cg_notificar(string $dest, string $tipo, string $ator, ?string $alvoTipo = null, ?string $alvoId = null): void
{
    if ($dest === $ator || in_array($ator, cg_bloqueados_com($dest), true)) return;
    cg_db()->prepare("INSERT INTO cg_notificacoes (destinatario_slug, tipo, ator_slug, alvo_tipo, alvo_id) VALUES (?,?,?,?,?)")
        ->execute([$dest, $tipo, $ator, $alvoTipo, $alvoId]);
}

/**
 * Registra um evento de domínio versionado (outbox). Mesma transação de quem o produziu.
 * `chave` = idempotência: o mesmo fato (ex.: "content.published:<id>") nunca gera dois eventos.
 * Cria uma entrega pendente para cada assinante ativo cujo filtro case com o tipo.
 */
function cg_evento(string $tipo, ?string $ator, ?string $sujeitoTipo, ?string $sujeitoId, array $contexto, ?string $chave = null, int $versao = 1, string $origem = 'community'): ?string
{
    $db = cg_db(); $id = cg_uuid();
    $st = $db->prepare("INSERT IGNORE INTO cg_eventos (evento_id, tipo, versao, origem, ocorrido_em, ator_slug, sujeito_tipo, sujeito_id, chave_idempotencia, contexto)
                        VALUES (?,?,?,?,?,?,?,?,?,?)");
    $st->execute([$id, $tipo, $versao, $origem, gmdate('Y-m-d H:i:s.v'), $ator, $sujeitoTipo, $sujeitoId, $chave, json_encode($contexto, JSON_UNESCAPED_UNICODE)]);
    if ($st->rowCount() === 0) return null; // já existia (idempotente)
    foreach ($db->query("SELECT assinante_id, tipos FROM cg_assinantes WHERE ativo = 1")->fetchAll() as $a) {
        $filtros = json_decode((string)$a['tipos'], true) ?: [];
        foreach ($filtros as $f) {
            $f = (string)$f;
            if ($f === '*' || $f === $tipo || (str_ends_with($f, '.*') && str_starts_with($tipo, substr($f, 0, -1)))) {
                $db->prepare("INSERT IGNORE INTO cg_entregas (evento_id, assinante_id) VALUES (?,?)")->execute([$id, $a['assinante_id']]);
                break;
            }
        }
    }
    return $id;
}

/* ---------------- mídia (imagem e vídeo) ---------------- */

function cg_dir_midia(): array
{
    // Mesmo padrão da pasta de mídia original da Community (midias-sociais/): pasta pública própria, com .htaccess que
    // impede executar qualquer coisa enviada por usuário.
    $raiz = realpath(__DIR__ . '/../..') ?: (__DIR__ . '/../..');
    $dir = defined('CG_MIDIA_DIR') ? CG_MIDIA_DIR : $raiz . '/midias-community';
    if (!is_dir($dir)) @mkdir($dir, 0755, true);
    if (!is_file($dir . '/.htaccess')) {
        @file_put_contents($dir . '/.htaccess', "Options -ExecCGI -Indexes\nRemoveHandler .php .phtml .php3 .php4 .php5 .php7 .phar\nRemoveType .php .phtml .php3 .php4 .php5 .php7 .phar\n<FilesMatch \"\\.(php|phtml|phar|pl|py|cgi|sh)$\">\n  Require all denied\n</FilesMatch>\n");
    }
    return [$dir, 'midias-community'];
}

/**
 * Salva uma mídia enviada como data URI. Lista branca de tipos, tamanho máximo, conferência do conteúdo real (não só da
 * extensão), imagem recomprimida (sem metadados/EXIF). Devolve ['url'=>..., 'tipo'=>'imagem'|'video', 'origem'=>...].
 */
function cg_salvar_midia(string $dataUri, string $origem = 'enviada'): array
{
    if (!preg_match('#^data:([a-z]+/[a-z0-9.+-]+);base64,(.+)$#is', $dataUri, $m)) throw new CgErro('Arquivo de mídia inválido.', 'midia_invalida');
    $mime = strtolower($m[1]);
    $permitidos = ['image/jpeg' => ['jpg', 'imagem'], 'image/png' => ['png', 'imagem'], 'image/webp' => ['webp', 'imagem'], 'image/gif' => ['gif', 'imagem'],
                   'video/mp4' => ['mp4', 'video'], 'video/webm' => ['webm', 'video']];
    if (!isset($permitidos[$mime])) throw new CgErro('Tipo de arquivo não aceito. Use JPG, PNG, WEBP, GIF, MP4 ou WEBM.', 'midia_tipo');
    [$ext, $tipo] = $permitidos[$mime];
    $bytes = base64_decode($m[2], true);
    if ($bytes === false || $bytes === '') throw new CgErro('Arquivo de mídia corrompido.', 'midia_invalida');
    $max = $tipo === 'video' ? CG_MIDIA_MAX_VIDEO : CG_MIDIA_MAX_IMAGEM;
    if (strlen($bytes) > $max) throw new CgErro('Arquivo grande demais (máximo ' . intdiv($max, 1048576) . ' MB).', 'midia_grande', 413);
    // confere o conteúdo de verdade
    $fi = new finfo(FILEINFO_MIME_TYPE); $real = (string)$fi->buffer($bytes);
    if ($real !== $mime && !($tipo === 'video' && in_array($real, ['video/mp4', 'video/webm', 'application/octet-stream', 'video/quicktime'], true))) {
        throw new CgErro('O conteúdo do arquivo não confere com o tipo informado.', 'midia_falsa');
    }
    if ($tipo === 'imagem' && $ext !== 'gif' && function_exists('imagecreatefromstring')) {
        $img = @imagecreatefromstring($bytes);
        if ($img === false) throw new CgErro('Imagem ilegível.', 'midia_invalida');
        $w = imagesx($img); $h = imagesy($img); $lim = 2048;
        if ($w > $lim || $h > $lim) {
            $f = $lim / max($w, $h); $nw = (int)round($w * $f); $nh = (int)round($h * $f);
            $nova = imagecreatetruecolor($nw, $nh); imagealphablending($nova, false); imagesavealpha($nova, true);
            imagecopyresampled($nova, $img, 0, 0, 0, 0, $nw, $nh, $w, $h); imagedestroy($img); $img = $nova;
        }
        ob_start();
        if ($ext === 'png') imagepng($img, null, 7); elseif ($ext === 'webp' && function_exists('imagewebp')) imagewebp($img, null, 82); else { imagejpeg($img, null, 84); $ext = 'jpg'; }
        $bytes = (string)ob_get_clean(); imagedestroy($img);
    }
    [$dir, $prefixoUrl] = cg_dir_midia();
    $nome = gmdate('Ymd') . '-' . bin2hex(random_bytes(12)) . '.' . $ext;
    if (@file_put_contents($dir . '/' . $nome, $bytes, LOCK_EX) === false) throw new CgErro('Não consegui guardar o arquivo agora.', 'midia_disco', 503);
    return ['url' => $prefixoUrl . '/' . $nome, 'tipo' => $tipo, 'origem' => in_array($origem, ['enviada', 'ia', 'mart', 'visual_studio'], true) ? $origem : 'enviada'];
}

/* ---------------- Polaris Mart (somente leitura do catálogo existente) ---------------- */

function cg_mart_catalogo(): array
{
    static $cat = null;
    if ($cat !== null) return $cat;
    $arq = defined('PRODUTOS_FILE') ? PRODUTOS_FILE : (defined('POLARIS_SECRETS_DIR') ? POLARIS_SECRETS_DIR . '/produtos.json' : '');
    $cat = [];
    if ($arq && is_file($arq)) { $j = json_decode((string)file_get_contents($arq), true); if (is_array($j)) $cat = $j; }
    return $cat;
}

/** produto público do Mart pelo id, ou null (inativo/inexistente) */
function cg_mart_produto(string $id): ?array
{
    $p = cg_mart_catalogo()[$id] ?? null;
    if (!is_array($p) || (isset($p['ativo']) && !$p['ativo'])) return null;
    return ['produto_id' => $id, 'nome' => (string)($p['nome'] ?? $id), 'preco_dolar' => (float)($p['preco_dolar'] ?? 0),
            'tipo' => (string)($p['tipo'] ?? 'interno'), 'descricao' => (string)($p['descricao'] ?? ''),
            'disponivel' => ($p['tipo'] ?? 'interno') === 'afiliado' ? true : ((int)($p['estoque'] ?? 0) > 0)];
}
