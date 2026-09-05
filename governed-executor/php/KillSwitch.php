<?php
declare(strict_types=1);

require_once __DIR__ . '/db.php';

final class KillSwitch
{
    public static function isBlocked(int $agentId, int $connectorId): bool
    {
        $pdo = DB::conn();

        $global = $pdo->query('SELECT active FROM kill_switch_global WHERE id = 1')->fetch();
        if ($global && (int)$global['active'] === 1) {
            return true;
        }

        $stmt = $pdo->prepare('SELECT kill_switch_active FROM agents WHERE id = ?');
        $stmt->execute([$agentId]);
        $agent = $stmt->fetch();
        if ($agent && (int)$agent['kill_switch_active'] === 1) {
            return true;
        }

        $stmt = $pdo->prepare('SELECT kill_switch_active FROM connectors WHERE id = ?');
        $stmt->execute([$connectorId]);
        $connector = $stmt->fetch();
        if ($connector && (int)$connector['kill_switch_active'] === 1) {
            return true;
        }

        return false;
    }

    public static function activate(string $scope, ?int $targetId, string $activatedBy = 'operator', string $reason = ''): void
    {
        $pdo = DB::conn();

        if ($scope === 'global') {
            $pdo->exec('UPDATE kill_switch_global SET active = 1 WHERE id = 1');
        } elseif ($scope === 'agent') {
            $pdo->prepare('UPDATE agents SET kill_switch_active = 1 WHERE id = ?')->execute([$targetId]);
        } elseif ($scope === 'connector') {
            $pdo->prepare('UPDATE connectors SET kill_switch_active = 1 WHERE id = ?')->execute([$targetId]);
        } else {
            throw new InvalidArgumentException('scope inválido: ' . $scope);
        }

        $stmt = $pdo->prepare('INSERT INTO kill_switch_log (scope, target_id, active, activated_by, reason) VALUES (?, ?, 1, ?, ?)');
        $stmt->execute([$scope, $targetId, $activatedBy, $reason]);
    }

    public static function deactivate(string $scope, ?int $targetId, string $activatedBy = 'operator', string $reason = ''): void
    {
        $pdo = DB::conn();

        if ($scope === 'global') {
            $pdo->exec('UPDATE kill_switch_global SET active = 0 WHERE id = 1');
        } elseif ($scope === 'agent') {
            $pdo->prepare('UPDATE agents SET kill_switch_active = 0 WHERE id = ?')->execute([$targetId]);
        } elseif ($scope === 'connector') {
            $pdo->prepare('UPDATE connectors SET kill_switch_active = 0 WHERE id = ?')->execute([$targetId]);
        } else {
            throw new InvalidArgumentException('scope inválido: ' . $scope);
        }

        $stmt = $pdo->prepare('INSERT INTO kill_switch_log (scope, target_id, active, activated_by, reason) VALUES (?, ?, 0, ?, ?)');
        $stmt->execute([$scope, $targetId, $activatedBy, $reason]);
    }
}
