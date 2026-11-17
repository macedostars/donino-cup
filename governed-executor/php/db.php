<?php
declare(strict_types=1);

final class DB
{
    private static ?PDO $instance = null;

    public static function conn(): PDO
    {
        if (self::$instance === null) {
            $cfgFile = is_file(__DIR__ . '/config.php') ? (__DIR__ . '/config.php') : (is_file(__DIR__ . '/db-config.php') ? (__DIR__ . '/db-config.php') : '');
            if ($cfgFile !== '') {
                $cfg = require $cfgFile;
                $d = is_array($cfg['db'] ?? null) ? $cfg['db'] : [];
            } else {
                $d = [
                    'host'     => getenv('GE_DB_HOST') ?: ($_ENV['GE_DB_HOST'] ?? ($_SERVER['GE_DB_HOST'] ?? '127.0.0.1')),
                    'port'     => getenv('GE_DB_PORT') ?: ($_ENV['GE_DB_PORT'] ?? ($_SERVER['GE_DB_PORT'] ?? '3306')),
                    'name'     => getenv('GE_DB_NAME') ?: ($_ENV['GE_DB_NAME'] ?? ($_SERVER['GE_DB_NAME'] ?? 'governed_executor')),
                    'user'     => getenv('GE_DB_USER') ?: ($_ENV['GE_DB_USER'] ?? ($_SERVER['GE_DB_USER'] ?? '')),
                    'password' => getenv('GE_DB_PASSWORD') ?: ($_ENV['GE_DB_PASSWORD'] ?? ($_SERVER['GE_DB_PASSWORD'] ?? '')),
                    'charset'  => 'utf8mb4',
                ];
            }
            $user = trim((string)($d['user'] ?? ''));
            $pass = (string)($d['password'] ?? '');
            if ($user === '' || $pass === '' || $pass === 'TROQUE_ESTA_SENHA') {
                throw new \RuntimeException('GE_DB_USER / GE_DB_PASSWORD não configurados (fail-closed).');
            }
            $host = (string)($d['host'] ?? '127.0.0.1');
            $port = (string)($d['port'] ?? '3306');
            $name = (string)($d['name'] ?? 'governed_executor');
            $charset = (string)($d['charset'] ?? 'utf8mb4');
            $dsn = "mysql:host={$host};port={$port};dbname={$name};charset={$charset}";
            self::$instance = new PDO($dsn, $user, $pass, [
                PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES   => false,
            ]);
        }
        return self::$instance;
    }
}
