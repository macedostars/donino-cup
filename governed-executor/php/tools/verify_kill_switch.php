<?php
declare(strict_types=1);

/**
 * verify_kill_switch.php — item 6 do checklist: "kill switch testado antes
 * de precisar dele". Roda os 3 escopos (global, agente, conector), confirma
 * bloqueio e depois desativa tudo, sem deixar nada travado.
 *
 * Uso: php php/tools/verify_kill_switch.php
 */

require_once __DIR__ . '/../db.php';
require_once __DIR__ . '/../AgentManager.php';
require_once __DIR__ . '/../KillSwitch.php';
require_once __DIR__ . '/../Gateway.php';

$failures = 0;
function check(string $label, bool $condition): void
{
    global $failures;
    echo ($condition ? "  OK  - " : "FALHA - ") . $label . "\n";
    if (!$condition) $GLOBALS['failures']++;
}

echo "Verificação de Kill Switch\n";

$agentId = AgentManager::create('verify-killswitch-' . time(), 'sistema', 'verificação de go-live');
$token = AgentManager::issueCredential($agentId, 'mercadolivre', ['list_orders'], 'test');
$session = 'kkkkkkkk-1111-2222-3333-444444444444';

// baseline: sem kill switch, deve executar
$r0 = Gateway::execute($token, 'mercadolivre', 'list_orders', ['seller_id' => 1], $session);
check('baseline: sem kill switch ativo, ação executa', $r0['status'] === 'success');

// escopo global
KillSwitch::activate('global', null, 'verify-script', 'teste de verificação');
$r1 = Gateway::execute($token, 'mercadolivre', 'list_orders', ['seller_id' => 1], $session);
check('kill switch GLOBAL bloqueia', $r1['status'] === 'denied' && $r1['reason'] === 'kill_switch_active');
KillSwitch::deactivate('global', null, 'verify-script', 'fim do teste');
$r1b = Gateway::execute($token, 'mercadolivre', 'list_orders', ['seller_id' => 1], $session);
check('kill switch GLOBAL desativado, volta a executar', $r1b['status'] === 'success');

// escopo agente
KillSwitch::activate('agent', $agentId, 'verify-script', 'teste de verificação');
$r2 = Gateway::execute($token, 'mercadolivre', 'list_orders', ['seller_id' => 1], $session);
check('kill switch AGENTE bloqueia', $r2['status'] === 'denied' && $r2['reason'] === 'kill_switch_active');
KillSwitch::deactivate('agent', $agentId, 'verify-script', 'fim do teste');
$r2b = Gateway::execute($token, 'mercadolivre', 'list_orders', ['seller_id' => 1], $session);
check('kill switch AGENTE desativado, volta a executar', $r2b['status'] === 'success');

// escopo conector
$pdo = DB::conn();
$connId = (int)$pdo->query("SELECT id FROM connectors WHERE name='mercadolivre'")->fetch()['id'];
KillSwitch::activate('connector', $connId, 'verify-script', 'teste de verificação');
$r3 = Gateway::execute($token, 'mercadolivre', 'list_orders', ['seller_id' => 1], $session);
check('kill switch CONECTOR bloqueia', $r3['status'] === 'denied' && $r3['reason'] === 'kill_switch_active');
KillSwitch::deactivate('connector', $connId, 'verify-script', 'fim do teste');
$r3b = Gateway::execute($token, 'mercadolivre', 'list_orders', ['seller_id' => 1], $session);
check('kill switch CONECTOR desativado, volta a executar', $r3b['status'] === 'success');

// confirma que nada ficou travado ao final
$global = $pdo->query('SELECT active FROM kill_switch_global WHERE id=1')->fetch();
$agentRow = $pdo->prepare('SELECT kill_switch_active FROM agents WHERE id=?');
$agentRow->execute([$agentId]);
$agentState = $agentRow->fetch();
check('estado final: nada ficou travado', (int)$global['active'] === 0 && (int)$agentState['kill_switch_active'] === 0);

echo "\n";
if ($failures > 0) {
    echo "$failures verificação(ões) falharam.\n";
    exit(1);
}
echo "Kill switch verificado nos 3 escopos, sem deixar nada travado.\n";
exit(0);
