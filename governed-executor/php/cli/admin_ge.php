<?php
declare(strict_types=1);

/**
 * admin_ge.php — operações de OPERADOR sobre o kernel: fila de aprovação e
 * kill switch. Mesmo desenho do execute_action.php: JSON no STDIN (nada
 * sensível em argv, que apareceria em `ps aux`), JSON no STDOUT, código de
 * saída 0 quando a operação foi feita.
 *
 * Quem decide QUEM pode chamar isto é o polaris.php (só o Master Admin) —
 * este arquivo vive fora da pasta pública, como o resto do kernel, e não
 * tem outra porta de entrada. Até aqui, aprovar uma ação pendente e ligar o
 * kill switch só dava para fazer digitando PHP no terminal (ver
 * LEIA-GOVERNED-EXECUTOR.md), e a ponte do polaris.php só sabia pedir
 * execução: a ação de risco ficava "aguardando sua aprovação explícita"
 * sem lugar nenhum para aprovar.
 *
 * Operações ({"op": ...}):
 *   list_pending   -> fila de aprovações pendentes
 *   decide         -> {id, approve, decided_by, reason, token?}
 *                     Aprovar com "token" EXECUTA a ação aprovada, com a
 *                     sessão e os parâmetros GUARDADOS no pedido — nunca os
 *                     que o cliente mandar agora. O Gateway só confere
 *                     sessão+ação (não os parâmetros), então reexecutar a
 *                     partir do que veio do navegador deixaria trocar os
 *                     parâmetros depois da aprovação.
 *   kill_status    -> estado global, por agente e por conector + últimos eventos
 *   kill_set       -> {scope: global|agent|connector, target_id?, active, by, reason}
 */

require_once __DIR__ . '/../Gateway.php';
require_once __DIR__ . '/../ApprovalManager.php';
require_once __DIR__ . '/../KillSwitch.php';

function responder(array $dados, int $codigo = 0): void
{
    echo json_encode($dados, JSON_UNESCAPED_UNICODE | JSON_PARTIAL_OUTPUT_ON_ERROR) . "\n";
    exit($codigo);
}

$entrada = json_decode((string)stream_get_contents(STDIN), true);
if (!is_array($entrada) || !isset($entrada['op'])) {
    responder(['status' => 'error', 'reason' => 'payload inválido — esperado JSON com "op"'], 1);
}
$op = (string)$entrada['op'];

try {
    $pdo = DB::conn();

    if ($op === 'list_pending') {
        $itens = [];
        foreach (ApprovalManager::listPending() as $r) {
            $itens[] = [
                'id' => (int)$r['id'],
                'agent' => $r['agent_name'],
                'connector' => $r['connector_name'],
                'action' => $r['action'],
                'params' => $r['params_summary'],
                'risk_level' => $r['risk_level'],
                'mode' => $r['mode'],
                'requested_at' => $r['requested_at'],
            ];
        }
        responder(['status' => 'ok', 'pendentes' => $itens]);
    }

    if ($op === 'decide') {
        $id = (int)($entrada['id'] ?? 0);
        $approve = ($entrada['approve'] ?? null) === true;
        $decidedBy = trim((string)($entrada['decided_by'] ?? ''));
        $reason = trim((string)($entrada['reason'] ?? ''));
        if ($id <= 0 || $decidedBy === '' || $reason === '' || !is_bool($entrada['approve'] ?? null)) {
            responder(['status' => 'error', 'reason' => 'id, approve, decided_by e reason são obrigatórios'], 1);
        }

        // Lê o pedido ANTES de decidir: depois de aprovado ele continua
        // sendo este registro, mas a execução precisa dos dados originais.
        $stmt = $pdo->prepare(
            "SELECT ar.session_id, ar.action, ar.params_summary, ar.agent_id, ar.connector_id, c.name AS connector_name
             FROM approval_requests ar JOIN connectors c ON c.id = ar.connector_id
             WHERE ar.id = ? AND ar.status = 'pending'"
        );
        $stmt->execute([$id]);
        $pedido = $stmt->fetch();
        if (!$pedido) {
            responder(['status' => 'error', 'reason' => 'pedido não encontrado ou já decidido'], 1);
        }

        // Aprovar com o kill switch ligado deixaria o pedido "aprovado" e nunca
        // executado (o Gateway nega), sem como decidir de novo. Recusa antes.
        if ($approve && KillSwitch::isBlocked((int)$pedido['agent_id'], (int)$pedido['connector_id'])) {
            responder(['status' => 'error', 'reason' => 'kill switch ligado para este pedido — desligue antes de aprovar'], 1);
        }

        ApprovalManager::decide($id, $approve, $decidedBy, $reason);

        if (!$approve) {
            responder(['status' => 'rejected', 'approval_request_id' => $id]);
        }
        $token = (string)($entrada['token'] ?? '');
        if ($token === '') {
            responder(['status' => 'approved', 'approval_request_id' => $id, 'executado' => false]);
        }
        $params = json_decode((string)$pedido['params_summary'], true);
        $resultado = Gateway::execute(
            $token,
            (string)$pedido['connector_name'],
            (string)$pedido['action'],
            is_array($params) ? $params : [],
            (string)$pedido['session_id']
        );
        responder([
            'status' => 'approved',
            'approval_request_id' => $id,
            'executado' => ($resultado['status'] ?? '') === 'success',
            'execucao' => $resultado,
        ]);
    }

    if ($op === 'kill_status') {
        $global = (int)($pdo->query('SELECT active FROM kill_switch_global WHERE id = 1')->fetchColumn() ?: 0) === 1;
        $agentes = $pdo->query('SELECT id, name, kill_switch_active FROM agents ORDER BY id')->fetchAll();
        $conectores = $pdo->query('SELECT id, name, kill_switch_active FROM connectors ORDER BY name')->fetchAll();
        $log = $pdo->query('SELECT scope, target_id, active, activated_by, reason, created_at FROM kill_switch_log ORDER BY id DESC LIMIT 20')->fetchAll();
        responder([
            'status' => 'ok',
            'global' => $global,
            'agentes' => array_map(fn($a) => ['id' => (int)$a['id'], 'nome' => $a['name'], 'ativo' => (int)$a['kill_switch_active'] === 1], $agentes),
            'conectores' => array_map(fn($c) => ['id' => (int)$c['id'], 'nome' => $c['name'], 'ativo' => (int)$c['kill_switch_active'] === 1], $conectores),
            'log' => array_map(fn($l) => [
                'scope' => $l['scope'], 'target_id' => $l['target_id'] === null ? null : (int)$l['target_id'],
                'active' => (int)$l['active'] === 1, 'por' => $l['activated_by'], 'motivo' => $l['reason'], 'em' => $l['created_at'],
            ], $log),
        ]);
    }

    if ($op === 'kill_set') {
        $scope = (string)($entrada['scope'] ?? '');
        $targetId = isset($entrada['target_id']) ? (int)$entrada['target_id'] : null;
        $by = trim((string)($entrada['by'] ?? ''));
        $reason = trim((string)($entrada['reason'] ?? ''));
        if (!in_array($scope, ['global', 'agent', 'connector'], true) || !is_bool($entrada['active'] ?? null)
            || $by === '' || $reason === '') {
            responder(['status' => 'error', 'reason' => 'scope, active, by e reason são obrigatórios'], 1);
        }
        if ($scope !== 'global') {
            $tabela = $scope === 'agent' ? 'agents' : 'connectors';
            $stmt = $pdo->prepare("SELECT COUNT(*) FROM {$tabela} WHERE id = ?");
            $stmt->execute([$targetId]);
            if ($targetId === null || (int)$stmt->fetchColumn() === 0) {
                responder(['status' => 'error', 'reason' => 'alvo do kill switch não existe'], 1);
            }
        } else {
            $targetId = null;
        }
        if ($entrada['active']) {
            KillSwitch::activate($scope, $targetId, $by, $reason);
        } else {
            KillSwitch::deactivate($scope, $targetId, $by, $reason);
        }
        responder(['status' => 'ok', 'scope' => $scope, 'target_id' => $targetId, 'active' => $entrada['active']]);
    }

    responder(['status' => 'error', 'reason' => 'op desconhecida'], 1);
} catch (\Throwable $e) {
    // Mensagem do kernel (ex.: "já decidido") é útil; detalhe de PDO/SQL não sai daqui.
    $msg = $e instanceof \PDOException ? 'erro de banco no kernel' : $e->getMessage();
    error_log('[admin_ge] ' . get_class($e) . ': ' . $e->getMessage());
    responder(['status' => 'error', 'reason' => $msg], 1);
}
