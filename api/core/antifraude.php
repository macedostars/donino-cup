<?php
// api/core/antifraude.php — bloqueio de IP por força bruta no router.
//
// ACHADO NESTA BRANCH (regressão real introduzida pela 3.0-ai, corrigida
// aqui antes de mais nada): a partir da 3.0-ai, TODO tráfego do app passa
// pelo router antes de chegar no polaris.php. O mecanismo de força bruta
// (polaris_detectar_ataque_login/polaris_ip_esta_bloqueado, polaris.php)
// só roda pra requisição que CHEGA no polaris.php — e o router, ao dar
// 401 direto num token inválido, nunca deixava a tentativa chegar lá.
// Resultado: nem a notificação de alerta disparava, nem o bloqueio de
// IP depois de 5 falhas em 5 min funcionava mais pra ninguém passando
// pelo router (ou seja, praticamente todo mundo desde a 3.0-ai).
//
// Corrigido replicando a MESMA lógica aqui, sobre o MESMO arquivo
// (tentativas-login.json) e o MESMO arquivo de notificações
// (notificacoes.json) que polaris.php já usa — estado compartilhado, não
// um contador paralelo. Uma tentativa que falha aqui conta pro mesmo
// limite de uma que falha direto no polaris.php (e vice-versa), e o
// bloqueio vale pros dois lados.

define('POLARIS_CORE_ANTIFRAUDE_JANELA_SEGUNDOS', 300);
define('POLARIS_CORE_ANTIFRAUDE_LIMITE_FALHAS', 5);

function polaris_core_tentativas_login_arquivo() {
    $dir = polaris_core_secrets_dir();
    return $dir === false ? false : $dir . '/tentativas-login.json';
}

function polaris_core_notificacoes_arquivo() {
    $dir = polaris_core_secrets_dir();
    return $dir === false ? false : $dir . '/notificacoes.json';
}

// Mesma checagem de polaris_ip_esta_bloqueado() — chamada ANTES de
// resolver qualquer token, pra quem já bateu o limite nem chegar a
// comparar token de novo.
function polaris_core_ip_bloqueado() {
    $arquivo = polaris_core_tentativas_login_arquivo();
    if ($arquivo === false || !file_exists($arquivo)) return false;
    $ip = $_SERVER['REMOTE_ADDR'] ?? 'desconhecido';
    $agora = time();
    $tentativas = json_decode(@file_get_contents($arquivo), true) ?: [];
    $recentes = array_filter($tentativas[$ip] ?? [], fn($ts) => $agora - $ts < POLARIS_CORE_ANTIFRAUDE_JANELA_SEGUNDOS);
    return count($recentes) >= POLARIS_CORE_ANTIFRAUDE_LIMITE_FALHAS;
}

// Mesma lógica de polaris_detectar_ataque_login() — registra a falha e
// dispara alerta na primeira vez que bate o limite dentro da janela.
function polaris_core_registrar_falha_login() {
    $arquivo = polaris_core_tentativas_login_arquivo();
    if ($arquivo === false) return;
    $ip = $_SERVER['REMOTE_ADDR'] ?? 'desconhecido';
    $agora = time();

    $tentativas = file_exists($arquivo) ? (json_decode(@file_get_contents($arquivo), true) ?: []) : [];
    foreach ($tentativas as $ipSalvo => $lista) {
        $tentativas[$ipSalvo] = array_values(array_filter($lista, fn($ts) => $agora - $ts < POLARIS_CORE_ANTIFRAUDE_JANELA_SEGUNDOS));
        if (empty($tentativas[$ipSalvo])) unset($tentativas[$ipSalvo]);
    }
    $tentativas[$ip][] = $agora;
    @file_put_contents($arquivo, json_encode($tentativas), LOCK_EX);

    if (count($tentativas[$ip]) === POLARIS_CORE_ANTIFRAUDE_LIMITE_FALHAS) {
        $arquivoNotif = polaris_core_notificacoes_arquivo();
        if ($arquivoNotif === false) return;
        $notificacoes = file_exists($arquivoNotif) ? (json_decode(@file_get_contents($arquivoNotif), true) ?: []) : [];
        $notificacoes[] = [
            'id' => uniqid(),
            'titulo' => 'Possível ataque de força bruta',
            'mensagem' => "O IP {$ip} errou o token " . POLARIS_CORE_ANTIFRAUDE_LIMITE_FALHAS . " vezes em menos de 5 minutos (via router). Bloqueado automaticamente pelos próximos 5 minutos. Se reconhece esse IP, ignora — senão, vale considerar bloquear ele no cPanel (IP Blocker) de forma permanente.",
            'tipo' => 'urgente',
            'ts' => $agora,
            'lida_por' => [],
        ];
        @file_put_contents($arquivoNotif, json_encode($notificacoes), LOCK_EX);
    }
}
