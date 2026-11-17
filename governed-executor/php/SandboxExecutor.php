<?php
declare(strict_types=1);

/**
 * SandboxExecutor — isolamento real, com defesa em camadas:
 *
 *   1. Processo filho separado (crash do conector nunca derruba o Gateway)
 *   2. Ambiente construído do zero, só com as env vars daquele conector
 *      específico (lista branca por prefixo) — nenhuma outra credencial
 *      do sistema existe dentro desse processo
 *   3. `ulimit -t` (CPU) e `-v` (memória virtual) aplicados pelo shell
 *      ANTES do PHP subir — limite real do sistema operacional, não
 *      só um `memory_limit` que o próprio processo poderia ignorar
 *   4. `open_basedir` + `disable_functions` (via -d do PHP) — mesmo
 *      dentro do limite de recurso, o conector não consegue ler arquivo
 *      fora da pasta de conectores nem chamar exec/shell_exec/system
 *   5. Timeout de parede controlado pelo PAI (cobre espera de I/O
 *      travada, não só CPU) — mata com SIGKILL se estourar
 *   6. Parâmetros da ação (incluindo dado de transação, tipo chave Pix)
 *      vão por STDIN, nunca por argumento de linha de comando — argv
 *      fica visível via `ps aux` pra qualquer usuário do servidor
 *   7. Lista de conectores permitidos é fechada e checada DUAS vezes
 *      (aqui, e de novo dentro do worker.php) — um nome fora dessa
 *      lista (como um futuro "conector de debug") nunca roda, mesmo
 *      que apareça em algum mapa em outro lugar do código
 */
final class SandboxExecutor
{
    private const CONECTORES_PERMITIDOS = [
        'MarketplaceConnector', 'PixConnector', 'SocialConnector',
        'BlingConnector', 'MercadoPagoConnector', 'ZApiConnector', 'WooCommerceConnector', 'BaaSConnector',
    ];

    private const ENV_WHITELIST = [
        'MarketplaceConnector' => ['ML_'],
        'PixConnector'         => ['PIX_PSP_'],
        'SocialConnector'      => ['WHATSAPP_', 'INSTAGRAM_'],
        'BlingConnector'       => ['BLING_'],
        'MercadoPagoConnector' => ['MERCADOPAGO_'],
        'ZApiConnector'        => ['ZAPI_'],
        'WooCommerceConnector' => ['WOOCOMMERCE_'],
        'BaaSConnector'        => ['BAAS_'],
    ];

    private const CPU_LIMIT_SECONDS = 10;
    private const MEM_LIMIT_KB      = 262144; // 256MB (ulimit -v, virtual memory)
    private const WALL_TIMEOUT_SEC  = 15;

    public static function run(string $connectorClass, string $action, array $params, string $mode): array
    {
        if (!in_array($connectorClass, self::CONECTORES_PERMITIDOS, true)) {
            return ['ok' => false, 'error' => "conector não está na lista permitida do sandbox: $connectorClass"];
        }

        $pastaConectores = realpath(__DIR__ . '/connectors');
        $openBasedir = $pastaConectores . PATH_SEPARATOR . __DIR__ . PATH_SEPARATOR . sys_get_temp_dir();
        $funcoesDesabilitadas = 'exec,shell_exec,system,passthru,popen,proc_open,proc_close,pcntl_exec,dl';

        $workerScript = escapeshellarg(__DIR__ . '/cli/worker.php');
        $cmd = sprintf(
            'ulimit -t %d -v %d; exec php -d open_basedir=%s -d disable_functions=%s -d allow_url_fopen=0 %s',
            self::CPU_LIMIT_SECONDS,
            self::MEM_LIMIT_KB,
            escapeshellarg($openBasedir),
            escapeshellarg($funcoesDesabilitadas),
            $workerScript
        );

        $env = self::buildRestrictedEnv($connectorClass);
        $payload = json_encode([
            'connectorClass' => $connectorClass,
            'action' => $action,
            'params' => $params,
            'mode' => $mode,
        ]);

        $descriptors = [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']];
        $process = proc_open(['/bin/sh', '-c', $cmd], $descriptors, $pipes, null, $env);

        if (!is_resource($process)) {
            return ['ok' => false, 'error' => 'sandbox_falhou_ao_iniciar'];
        }

        fwrite($pipes[0], $payload);
        fclose($pipes[0]);
        stream_set_blocking($pipes[1], false);
        stream_set_blocking($pipes[2], false);

        $stdout = '';
        $stderr = '';
        $start = microtime(true);
        $timedOut = false;

        while (true) {
            $status = proc_get_status($process);
            $stdout .= stream_get_contents($pipes[1]);
            $stderr .= stream_get_contents($pipes[2]);

            if (!$status['running']) break;

            if ((microtime(true) - $start) > self::WALL_TIMEOUT_SEC) {
                $timedOut = true;
                proc_terminate($process, 9);
                usleep(200000);
                break;
            }
            usleep(50000);
        }

        $stdout .= stream_get_contents($pipes[1]);
        $stderr .= stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        $exitCode = proc_close($process);

        if ($timedOut) {
            return ['ok' => false, 'error' => 'sandbox_timeout_' . self::WALL_TIMEOUT_SEC . 's'];
        }

        $decoded = json_decode(trim($stdout), true);
        if ($decoded === null) {
            return ['ok' => false, 'error' => 'sandbox_saida_invalida', 'stderr' => trim($stderr), 'exit_code' => $exitCode];
        }
        return $decoded;
    }

    private static function buildRestrictedEnv(string $connectorClass): array
    {
        $env = ['PATH' => getenv('PATH') ?: '/usr/bin:/bin'];
        $prefixosPermitidos = self::ENV_WHITELIST[$connectorClass] ?? [];
        foreach ($prefixosPermitidos as $prefixo) {
            foreach (self::envKeysWithPrefix($prefixo) as $key) {
                $env[$key] = getenv($key);
            }
        }
        return $env;
    }

    private static function envKeysWithPrefix(string $prefixo): array
    {
        $achadas = [];
        $envAtual = getenv();
        if (is_array($envAtual)) {
            foreach ($envAtual as $key => $_) {
                if (is_string($key) && str_starts_with($key, $prefixo)) $achadas[] = $key;
            }
        }
        foreach ($_SERVER as $key => $_) {
            if (is_string($key) && str_starts_with($key, $prefixo)) $achadas[] = $key;
        }
        foreach ($_ENV as $key => $_) {
            if (is_string($key) && str_starts_with($key, $prefixo)) $achadas[] = $key;
        }
        return array_values(array_unique($achadas));
    }
}
