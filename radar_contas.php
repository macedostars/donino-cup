<?php
declare(strict_types=1);

/**
 * Lista de contas para o radar (usada como alternativa quando radar_telemetria.php falha).
 * Mesma autenticação e mesmas regras de visibilidade: ver radar_comum.php.
 */

require_once __DIR__ . '/radar_comum.php';

radar_cors();
radar_exigir_https();
$usuario = radar_usuario_ou_401();

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'GET') {
    radar_responder(405, ['ok' => false, 'error' => 'Método não permitido.']);
}
radar_responder(200, radar_montar_lista($usuario) + ['ecossistema' => 'Stars Polaris 3.0']);
