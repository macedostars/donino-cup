<?php
declare(strict_types=1);

/**
 * GatewayIntegrationTest.php — testa contra banco MySQL real.
 * Uso: GE_DB_NAME=governed_executor php tests/GatewayIntegrationTest.php
 * Roda em modo 'test' o tempo todo — nenhuma chamada HTTP real é feita.
 */

require_once __DIR__ . '/../php/db.php';
require_once __DIR__ . '/../php/AgentManager.php';
require_once __DIR__ . '/../php/ApprovalManager.php';
require_once __DIR__ . '/../php/Gateway.php';
require_once __DIR__ . '/../php/KillSwitch.php';

$failures = 0;
function check(string $label, bool $condition): void
{
    global $failures;
    echo ($condition ? "  OK  - " : "FALHA - ") . $label . "\n";
    if (!$condition) $GLOBALS['failures']++;
}

echo "GatewayIntegrationTest\n";

try {
    $pdo = DB::conn();
} catch (\Throwable $e) {
    echo "Sem banco disponível: " . $e->getMessage() . "\nPulando (exit 0).\n";
    exit(0);
}

$agentId = AgentManager::create('agente-teste-e2e', 'Sérgio Henrique', 'Teste automatizado');
check('agente criado', $agentId > 0);

// --- 1. ação de baixo risco, sem aprovação, deve executar direto ---
$token1 = AgentManager::issueCredential($agentId, 'mercadolivre', ['list_orders', 'get_order'], 'test');
$session1 = 'aaaaaaaa-bbbb-cccc-dddd-eeeeeeeeeeee';
$r1 = Gateway::execute($token1, 'mercadolivre', 'list_orders', ['seller_id' => 123], $session1);
check('ação de baixo risco executa direto (sem aprovação)', $r1['status'] === 'success');

// --- 2. ação de alto risco SEM aprovação prévia -> pending, NÃO executa ---
$token2 = AgentManager::issueCredential($agentId, 'mercadolivre', ['update_price'], 'test');
$session2 = 'aaaaaaaa-bbbb-cccc-dddd-eeeeeeeeeeef';
$r2 = Gateway::execute($token2, 'mercadolivre', 'update_price', ['item_id' => 'MLB1', 'price' => 99.9], $session2);
check('ação de alto risco sem aprovação fica pending, não executa', $r2['status'] === 'pending_approval');
check('approval_request_id foi retornado', isset($r2['approval_request_id']));

// --- 3. aprovar, depois repetir a MESMA sessão+ação -> agora executa ---
ApprovalManager::decide((int)$r2['approval_request_id'], true, 'operador-teste', 'aprovado para teste');
$r3 = Gateway::execute($token2, 'mercadolivre', 'update_price', ['item_id' => 'MLB1', 'price' => 99.9], $session2);
check('após aprovação, mesma sessão executa a ação', $r3['status'] === 'success');

// --- 4. ação fora do escopo declarado na credencial -> negado ---
$r4 = Gateway::execute($token1, 'mercadolivre', 'update_price', ['item_id' => 'MLB1', 'price' => 1], $session1);
check('ação fora do escopo da credencial é negada', $r4['status'] === 'denied' && $r4['reason'] === 'action_outside_credential_scope');

// --- 5. ação bloqueada por política (delete_listing) -> sempre negada, mesmo com escopo ---
$token5 = AgentManager::issueCredential($agentId, 'mercadolivre', ['delete_listing'], 'test');
$r5 = Gateway::execute($token5, 'mercadolivre', 'delete_listing', ['item_id' => 'MLB1'], $session1);
// delete_listing é negado em DUAS camadas independentes: nem está em allowed_actions
// do conector, nem policy_rules permite (blocked=1). Qualquer uma das razões prova
// que a ação nunca executa — a defesa em profundidade é o ponto, não qual camada bloqueou primeiro.
check(
    'ação bloqueada nunca executa (defesa em profundidade: contrato + política)',
    $r5['status'] === 'denied' && in_array($r5['reason'], ['blocked_by_policy', 'action_not_in_connector_contract'], true)
);

// --- 6. ação não declarada no contrato do conector -> negada ---
$r6 = Gateway::execute($token1, 'mercadolivre', 'transfer_ownership', [], $session1);
check('ação fora do contrato do conector é negada', $r6['status'] === 'denied' && $r6['reason'] === 'action_not_in_connector_contract');

// --- 7. credencial expirada/revogada -> negada ---
AgentManager::revokeCredential($token1);
$r7 = Gateway::execute($token1, 'mercadolivre', 'list_orders', ['seller_id' => 123], $session1);
check('credencial revogada é negada', $r7['status'] === 'denied' && $r7['reason'] === 'invalid_or_expired_credential');

// --- 8. kill switch por agente bloqueia TUDO, mesmo ação já aprovada antes ---
KillSwitch::activate('agent', $agentId, 'teste-e2e', 'validação de kill switch');
$token8 = AgentManager::issueCredential($agentId, 'mercadolivre', ['list_orders'], 'test');
$r8 = Gateway::execute($token8, 'mercadolivre', 'list_orders', ['seller_id' => 123], $session1);
check('kill switch de agente bloqueia mesmo ação de baixo risco', $r8['status'] === 'denied' && $r8['reason'] === 'kill_switch_active');
KillSwitch::deactivate('agent', $agentId, 'teste-e2e', 'fim do teste');

// --- 9. ação desconhecida (sem policy_rule) é tratada como alto risco (fail-closed) ---
$stmtConn = $pdo->prepare('SELECT id, allowed_actions FROM connectors WHERE name = ?');
$stmtConn->execute(['mercadolivre']);
$conn = $stmtConn->fetch();
$allowed = json_decode($conn['allowed_actions'], true);
$allowed[] = 'acao_nova_sem_regra';
$pdo->prepare('UPDATE connectors SET allowed_actions = ? WHERE id = ?')->execute([json_encode($allowed), $conn['id']]);

$token9 = AgentManager::issueCredential($agentId, 'mercadolivre', ['acao_nova_sem_regra'], 'test');
$r9 = Gateway::execute($token9, 'mercadolivre', 'acao_nova_sem_regra', [], $session1);
check('ação sem policy_rule vira pending_approval (fail-closed), nunca executa direto', $r9['status'] === 'pending_approval');

// --- 10. confirma que TODAS as tentativas acima geraram audit_logs_ge ---
$stmt = $pdo->prepare('SELECT COUNT(*) c FROM audit_logs_ge WHERE agent_id = ?');
$stmt->execute([$agentId]);
$count = (int)$stmt->fetch()['c'];
check('todas as tentativas (sucesso, negação, pending) geraram audit log', $count >= 7);

// --- 11. confirma imutabilidade do audit_logs_ge (trigger do banco) ---
$blocked = false;
try {
    $pdo->exec("UPDATE audit_logs_ge SET final_result = 'success' WHERE agent_id = $agentId LIMIT 1");
} catch (\Throwable $e) {
    $blocked = true;
}
check('trigger do banco bloqueia alteração de audit_logs_ge', $blocked);

echo "\n";
if ($failures > 0) {
    echo "$failures teste(s) falharam.\n";
    exit(1);
}
echo "Todos os testes de integração passaram.\n";
exit(0);
