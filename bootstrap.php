<?php
declare(strict_types=1);

/**
 * STARS POLARIS 3.0 — BOOTSTRAP & AUTOLOADER MODULAR
 *
 * Resolve a configuração e os segredos, registra o autoloader PSR-4 dos
 * módulos (Polaris\*) e expõe a conexão PDO com o MySQL. Em produção a
 * configuração vem sempre do config.php que fica FORA da pasta pública
 * (polaris-secrets/); sem ele o sistema responde 500 e não sobe.
 */

// Ambiente de desenvolvimento: só vale com POLARIS_ENV=development E pedido vindo
// de loopback ou rede privada. Em produção (variável ausente) é sempre falso.
if (!function_exists('polaris_ambiente_dev')) {
    function polaris_ambiente_dev(): bool
    {
        $env = getenv('POLARIS_ENV') ?: (defined('POLARIS_ENV') ? (string)POLARIS_ENV : 'production');
        if ($env !== 'development') {
            return false;
        }
        $ip = (string)($_SERVER['REMOTE_ADDR'] ?? '');
        return $ip === '127.0.0.1' || $ip === '::1'
            || preg_match('/^(10\.|192\.168\.|172\.(1[6-9]|2\d|3[01])\.)/', $ip) === 1;
    }
}

// Carrega um .env (somente desenvolvimento/Docker). Preenche apenas o que ainda
// não existe: nunca sobrescreve constante nem variável já definidas pelo config.php.
if (!function_exists('polaris_carregar_env')) {
    function polaris_carregar_env(string $caminho): void
    {
        if (!is_file($caminho)) {
            return;
        }
        $linhas = @file($caminho, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [];
        foreach ($linhas as $l) {
            $l = trim($l);
            if ($l === '' || str_starts_with($l, '#') || !str_contains($l, '=')) {
                continue;
            }
            [$k, $v] = explode('=', $l, 2);
            $k = trim($k);
            $v = trim($v);
            if (preg_match('/^[A-Z][A-Z0-9_]*$/', $k) !== 1) {
                continue;
            }
            if (getenv($k) === false) {
                $_ENV[$k] = $v;
                putenv("{$k}={$v}");
            }
            if (!defined($k)) {
                define($k, $v);
            }
        }
    }
}

// 1. Configuração e segredos (mesmos caminhos do polaris.legacy.php, fora do public_html)
$polarisConfigCandidatos = [
    __DIR__ . '/../../polaris-secrets/config.php',
    __DIR__ . '/../../../polaris-secrets/config.php',
];
$polarisConfigEncontrado = null;
foreach ($polarisConfigCandidatos as $candidato) {
    if (file_exists($candidato)) {
        $polarisConfigEncontrado = $candidato;
        break;
    }
}

if ($polarisConfigEncontrado !== null) {
    require_once $polarisConfigEncontrado;
    if (!defined('POLARIS_SECRETS_DIR')) {
        define('POLARIS_SECRETS_DIR', dirname($polarisConfigEncontrado));
    }
    // .env opcional (Docker local): só completa o que o config.php não definiu.
    polaris_carregar_env(__DIR__ . '/../.env');
} else {
    // Sem config.php só é aceitável em desenvolvimento, com as chaves vindas do .env.
    polaris_carregar_env(__DIR__ . '/../.env');
    if (!polaris_ambiente_dev() || !defined('POLARIS_ENCRYPTION_KEY') || POLARIS_ENCRYPTION_KEY === '') {
        http_response_code(500);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['error' => 'Configuração não encontrada.']);
        exit;
    }
    if (!defined('POLARIS_SECRETS_DIR')) {
        define('POLARIS_SECRETS_DIR', __DIR__ . '/../polaris-secrets');
    }
    if (!is_dir(POLARIS_SECRETS_DIR)) {
        @mkdir(POLARIS_SECRETS_DIR, 0750, true);
    }
}

// Normalização de aliases do banco (DB_NAME/DB_DATABASE, DB_USER/DB_USERNAME, DB_PASS/DB_PASSWORD).
// Não existe valor padrão para usuário e senha: sem credencial configurada a conexão falha fechada.
if (!function_exists('polaris_env_valor')) {
    function polaris_env_valor(array $chaves, string $padrao = ''): string
    {
        foreach ($chaves as $c) {
            if (defined($c) && constant($c) !== '') {
                return (string)constant($c);
            }
            $v = getenv($c);
            if ($v !== false && $v !== '') {
                return (string)$v;
            }
        }
        return $padrao;
    }
}
$aliasesBanco = [
    ['DB_DATABASE', 'DB_NAME'],
    ['DB_USERNAME', 'DB_USER'],
    ['DB_PASSWORD', 'DB_PASS'],
];
foreach ($aliasesBanco as $grupo) {
    $valor = polaris_env_valor($grupo);
    if ($valor === '') {
        continue;
    }
    foreach ($grupo as $nome) {
        if (!defined($nome)) {
            define($nome, $valor);
        }
    }
}

// 2. Porta de estado unificada (carregada quando existe, como no polaris.legacy.php)
if (file_exists(__DIR__ . '/estado.php')) {
    require_once __DIR__ . '/estado.php';
}

// 3. Autoloader PSR-4 para o namespace Polaris\*. Pastas em minúsculas (auth/, bank/...)
//    e classes em CamelCase, o que também funciona em servidores Linux (sensíveis a maiúsculas).
spl_autoload_register(function (string $class) {
    $prefix = 'Polaris\\';
    $baseDir = __DIR__ . '/';

    $len = strlen($prefix);
    if (strncmp($prefix, $class, $len) !== 0) {
        return;
    }

    $relativeClass = substr($class, $len);
    $parts = explode('\\', $relativeClass);
    $className = array_pop($parts);
    $subDir = strtolower(implode('/', $parts));

    $file = $baseDir . ($subDir ? $subDir . '/' : '') . $className . '.php';
    if (file_exists($file)) {
        require_once $file;
    }
});

// 4. Conexão PDO com retry e reconexão ("MySQL server has gone away")
if (!function_exists('polaris_get_db')) {
    /**
     * Retorna uma conexão PDO ativa. Usa somente o host, o usuário e a senha
     * configurados; sem credencial configurada devolve null (falha fechada).
     */
    function polaris_get_db(?string $dbName = null, int $maxRetries = 3): ?PDO
    {
        static $cachedPdo = [];

        $host = polaris_env_valor(['DB_HOST'], '127.0.0.1');
        $port = (int)polaris_env_valor(['DB_PORT'], '3306');
        $database = $dbName ?: polaris_env_valor(['DB_DATABASE', 'DB_NAME']);
        $user = polaris_env_valor(['DB_USERNAME', 'DB_USER']);
        $pass = polaris_env_valor(['DB_PASSWORD', 'DB_PASS']);

        if ($database === '' || $user === '') {
            return null;
        }

        $cacheKey = "{$host}:{$port}:{$database}:{$user}";
        if (isset($cachedPdo[$cacheKey])) {
            try {
                $cachedPdo[$cacheKey]->query('SELECT 1');
                return $cachedPdo[$cacheKey];
            } catch (\Throwable $e) {
                unset($cachedPdo[$cacheKey]);
            }
        }

        for ($attempt = 1; $attempt <= $maxRetries; $attempt++) {
            try {
                $pdo = new PDO("mysql:host={$host};port={$port};dbname={$database};charset=utf8mb4", $user, $pass, [
                    PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
                    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                    PDO::ATTR_TIMEOUT            => 3,
                    PDO::ATTR_PERSISTENT         => false,
                    PDO::MYSQL_ATTR_INIT_COMMAND => "SET NAMES utf8mb4, sql_mode = 'NO_ENGINE_SUBSTITUTION'",
                ]);
                $cachedPdo[$cacheKey] = $pdo;
                return $pdo;
            } catch (\Throwable $e) {
                if ($attempt < $maxRetries) {
                    usleep(50000);
                }
            }
        }
        return null;
    }
}

// 5. Resposta JSON padrão dos módulos
if (!function_exists('polaris_json_response')) {
    function polaris_json_response(array $data, int $statusCode = 200): void
    {
        http_response_code($statusCode);
        header('Content-Type: application/json; charset=utf-8');
        header('X-Content-Type-Options: nosniff');
        echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        exit;
    }
}

