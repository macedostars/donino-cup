<?php
declare(strict_types=1);

$geEnv = static function (string $chave, string $padrao = ''): string {
    $v = getenv($chave);
    if ($v !== false && $v !== '') {
        return (string)$v;
    }
    if (isset($_ENV[$chave]) && $_ENV[$chave] !== '') {
        return (string)$_ENV[$chave];
    }
    if (isset($_SERVER[$chave]) && $_SERVER[$chave] !== '') {
        return (string)$_SERVER[$chave];
    }
    return $padrao;
};

return [
    'db' => [
        'host'     => $geEnv('GE_DB_HOST', '127.0.0.1'),
        'port'     => $geEnv('GE_DB_PORT', '3306'),
        'name'     => $geEnv('GE_DB_NAME', 'governed_executor'),
        'user'     => $geEnv('GE_DB_USER', 'ge_app'),
        'password' => $geEnv('GE_DB_PASSWORD', ''),
        'charset'  => 'utf8mb4',
    ],
];
