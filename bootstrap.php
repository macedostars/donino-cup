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

// Ambiente de desenvolvimento: exige POLARIS_ENV=development explicitamente
// (qualquer definição de POLARIS_ENV=production vence) e pedido vindo de loopback local.
// Nunca confia em faixas privadas RFC1918 atrás de proxy/Docker.
if (!function_exists('polaris_ambiente_dev')) {
    function polaris_ambiente_dev(): bool
    {
        $envConst = defined('POLARIS_ENV') ? strtolower(trim((string)POLARIS_ENV)) : '';
        $envVar   = strtolower(trim((string)(getenv('POLARIS_ENV') ?: ($_ENV['POLARIS_ENV'] ?? ''))));
        if ($envConst === 'production' || $envVar === 'production') {
            return false;
        }
        $env = $envConst !== '' ? $envConst : ($envVar !== '' ? $envVar : 'production');
        if ($env !== 'development') {
            return false;
        }
        $ip = (string)($_SERVER['REMOTE_ADDR'] ?? '');
        return PHP_SAPI === 'cli' || $ip === '127.0.0.1' || $ip === '::1';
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
            if (str_starts_with($l, 'export ')) {
                $l = trim(substr($l, 7));
            }
            if ($l === '' || str_starts_with($l, '#') || !str_contains($l, '=')) {
                continue;
            }
            [$k, $v] = explode('=', $l, 2);
            $k = trim($k);
            $v = trim($v);
            if (preg_match('/^"([^"]*)"(?:\s+#.*)?$/', $v, $m) || preg_match("/^'([^']*)'(?:\s+#.*)?$/", $v, $m)) {
                $v = $m[1];
            } elseif (preg_match('/^([^#]*?)\s+#/', $v, $m)) {
                $v = trim($m[1]);
            }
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

// 1. Configuração e segredos (suporta raiz /../, api/ /../../ e pasta 3.0/api/ /../../../)
$polarisConfigEncontrado = null;
if (defined('POLARIS_SECRETS_DIR') && defined('POLARIS_ENCRYPTION_KEY')) {
    $candidatoDefinido = rtrim((string)POLARIS_SECRETS_DIR, '/\\') . '/config.php';
    $polarisConfigEncontrado = file_exists($candidatoDefinido) ? $candidatoDefinido : (string)POLARIS_SECRETS_DIR;
} else {
    $polarisConfigCandidatos = [
        __DIR__ . '/../polaris-secrets/config.php',
        __DIR__ . '/../../polaris-secrets/config.php',
        __DIR__ . '/../../../polaris-secrets/config.php',
    ];
    foreach ($polarisConfigCandidatos as $candidato) {
        if (file_exists($candidato)) {
            $polarisConfigEncontrado = $candidato;
            break;
        }
    }
}

if ($polarisConfigEncontrado !== null) {
    if (is_file($polarisConfigEncontrado)) {
        require_once $polarisConfigEncontrado;
    }
    if (!defined('POLARIS_SECRETS_DIR')) {
        define('POLARIS_SECRETS_DIR', is_dir($polarisConfigEncontrado) ? $polarisConfigEncontrado : dirname($polarisConfigEncontrado));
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

// 2. Porta de estado unificada (carregada quando ainda não carregada pelo entrypoint)
if (!function_exists('polaris_json_ler')) {
    foreach ([__DIR__ . '/estado.php', __DIR__ . '/api/estado.php', dirname(__DIR__) . '/estado.php'] as $candEstado) {
        if (file_exists($candEstado)) {
            require_once $candEstado;
            break;
        }
    }
}

// 2b. Primitivas Encrypt-then-MAC disponíveis para módulos OOP (Bank WalletService, Core router)
if (!function_exists('polaris_mac_key')) {
    function polaris_mac_key() {
        if (!defined('POLARIS_ENCRYPTION_KEY') || POLARIS_ENCRYPTION_KEY === '') {
            return '';
        }
        return hash_hmac('sha256', 'polaris-hmac-v1', POLARIS_ENCRYPTION_KEY, true);
    }
}
if (!function_exists('polaris_encrypt')) {
    function polaris_encrypt($plainText) {
        if (!defined('POLARIS_ENCRYPTION_KEY') || POLARIS_ENCRYPTION_KEY === '') {
            return false;
        }
        $iv = openssl_random_pseudo_bytes(16);
        $cipherText = openssl_encrypt($plainText, 'aes-256-cbc', POLARIS_ENCRYPTION_KEY, 0, $iv);
        if ($cipherText === false) {
            return false;
        }
        $mac = hash_hmac('sha256', $iv . $cipherText, polaris_mac_key(), true);
        return base64_encode($mac . $iv . $cipherText);
    }
}
if (!function_exists('polaris_decrypt')) {
    function polaris_decrypt($encoded) {
        if (!defined('POLARIS_ENCRYPTION_KEY') || POLARIS_ENCRYPTION_KEY === '') {
            return null;
        }
        if (!is_string($encoded) || trim($encoded) === '') return null;
        $raw = base64_decode(trim($encoded), true);
        if ($raw === false || strlen($raw) < 49) return null;
        $mac = substr($raw, 0, 32);
        $iv = substr($raw, 32, 16);
        $cipherText = substr($raw, 48);
        $macEsperado = hash_hmac('sha256', $iv . $cipherText, polaris_mac_key(), true);
        if (!hash_equals($macEsperado, $mac)) {
            return null;
        }
        $plain = openssl_decrypt($cipherText, 'aes-256-cbc', POLARIS_ENCRYPTION_KEY, 0, $iv);
        return $plain === false ? null : $plain;
    }
}

// 3. Autoloader PSR-4 para o namespace Polaris\*. Pastas em minúsculas (auth/, bank/...)
//    e classes em CamelCase, o que também funciona em servidores Linux (sensíveis a maiúsculas).
spl_autoload_register(function (string $class) {
    $prefix = 'Polaris\\';

    $len = strlen($prefix);
    if (strncmp($prefix, $class, $len) !== 0) {
        return;
    }

    $relativeClass = substr($class, $len);
    $parts = explode('\\', $relativeClass);
    $className = array_pop($parts);
    $subDir = strtolower(implode('/', $parts));
    $relPath = ($subDir ? $subDir . '/' : '') . $className . '.php';

    foreach ([__DIR__ . '/' . $relPath, dirname(__DIR__) . '/' . $relPath] as $file) {
        if (file_exists($file)) {
            require_once $file;
            return;
        }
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

