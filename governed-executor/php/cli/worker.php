<?php
declare(strict_types=1);

/**
 * worker.php — ÚNICO propósito: instanciar UM conector e rodar UMA ação.
 * Nunca importa Gateway, DB, AuditLogger ou PolicyEngine — não tem como
 * alcançar o resto do sistema, porque nunca faz require desses arquivos.
 *
 * Chamado como PROCESSO FILHO pelo SandboxExecutor::run(), nunca direto.
 * Recebe o pedido via STDIN (JSON) — nunca via argumento de linha de
 * comando, porque argumento fica visível pra qualquer usuário do mesmo
 * servidor rodando `ps aux` (isso incluiria parâmetro de transação,
 * tipo chave Pix de destino — não é só segredo de API que importa proteger).
 */

$entrada = stream_get_contents(STDIN);
$dados = json_decode($entrada, true);

if (!is_array($dados) || !isset($dados['connectorClass'], $dados['action'], $dados['mode'])) {
    fwrite(STDERR, json_encode(['error' => 'entrada inválida pro sandbox worker']));
    exit(2);
}

$connectorClass = $dados['connectorClass'];
$action = $dados['action'];
$params = $dados['params'] ?? [];
$mode = $dados['mode'];

// Lista fechada, hardcoded aqui — mesmo que a lista de conectores do
// Gateway mude no futuro, esse arquivo só roda os conectores que
// realmente existem e foram revisados. Isso é a segunda camada que
// teria barrado o DebugEnvConnector mesmo se a primeira (mapa do
// Gateway) tivesse falhado — atualizada com os 4 conectores reais do
// stack (Bling, Mercado Pago, Z-API, WooCommerce) e o molde de BaaS.
$permitidos = ['MarketplaceConnector', 'PixConnector', 'SocialConnector', 'BlingConnector', 'MercadoPagoConnector', 'ZApiConnector', 'WooCommerceConnector', 'BaaSConnector'];
if (!in_array($connectorClass, $permitidos, true)) {
    fwrite(STDERR, json_encode(['error' => "conector não permitido no worker isolado: $connectorClass"]));
    exit(3);
}

require_once __DIR__ . '/../ConnectorInterface.php';
$arquivoConector = __DIR__ . '/../connectors/' . $connectorClass . '.php';
if (!file_exists($arquivoConector)) {
    fwrite(STDERR, json_encode(['error' => "arquivo de conector não encontrado: $connectorClass"]));
    exit(4);
}
require_once $arquivoConector;

if (!class_exists($connectorClass) || !is_subclass_of($connectorClass, ConnectorInterface::class)) {
    fwrite(STDERR, json_encode(['error' => "classe inválida ou não implementa ConnectorInterface: $connectorClass"]));
    exit(5);
}

try {
    $instancia = new $connectorClass();
    $resultado = $instancia->execute($action, $params, $mode);
    echo json_encode(['ok' => true, 'result' => $resultado]);
    exit(0);
} catch (\Throwable $e) {
    echo json_encode(['ok' => false, 'error' => $e->getMessage()]);
    exit(1);
}
