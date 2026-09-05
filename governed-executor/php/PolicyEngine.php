<?php
declare(strict_types=1);

require_once __DIR__ . '/db.php';

/**
 * PolicyEngine — decide risco e necessidade de aprovação.
 *
 * PRINCÍPIO FAIL-CLOSED: qualquer ação sem regra explícita em policy_rules é
 * tratada como risco ALTO e exige aprovação. O padrão nunca é "permitir";
 * é "bloquear até haver uma regra que diga o contrário".
 */
final class PolicyEngine
{
    public static function evaluate(int $connectorId, string $action): array
    {
        $pdo = DB::conn();
        $stmt = $pdo->prepare(
            'SELECT risk_level, requires_approval, blocked FROM policy_rules
             WHERE connector_id = ? AND action = ? LIMIT 1'
        );
        $stmt->execute([$connectorId, $action]);
        $rule = $stmt->fetch();

        if (!$rule) {
            // fail-closed: ação desconhecida = alto risco, aprovação obrigatória, não bloqueada
            // por padrão (o operador ainda pode aprovar), mas NUNCA passa direto.
            return [
                'risk_level'        => 'high',
                'requires_approval' => true,
                'blocked'           => false,
                'decision'          => 'unmapped_action_treated_as_high_risk',
            ];
        }

        return [
            'risk_level'        => $rule['risk_level'],
            'requires_approval' => (bool)$rule['requires_approval'],
            'blocked'           => (bool)$rule['blocked'],
            'decision'          => 'matched_policy_rule',
        ];
    }

    /** Verifica também se a ação está em allowed_actions do conector (contrato declarado). */
    public static function isActionDeclared(array $connector, string $action): bool
    {
        $allowed = json_decode($connector['allowed_actions'], true) ?: [];
        $forbidden = json_decode($connector['forbidden_actions'], true) ?: [];
        if (in_array($action, $forbidden, true)) {
            return false;
        }
        return in_array($action, $allowed, true);
    }
}
