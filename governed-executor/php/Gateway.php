<?php
declare(strict_types=1);

require_once __DIR__ . '/db.php';
require_once __DIR__ . '/AuditLogger.php';
require_once __DIR__ . '/PolicyEngine.php';
require_once __DIR__ . '/KillSwitch.php';
require_once __DIR__ . '/ConnectorInterface.php';
require_once __DIR__ . '/connectors/MarketplaceConnector.php';
require_once __DIR__ . '/connectors/PixConnector.php';
require_once __DIR__ . '/connectors/SocialConnector.php';
require_once __DIR__ . '/connectors/BlingConnector.php';
require_once __DIR__ . '/connectors/MercadoPagoConnector.php';
require_once __DIR__ . '/connectors/ZApiConnector.php';
require_once __DIR__ . '/connectors/WooCommerceConnector.php';
require_once __DIR__ . '/connectors/BaaSConnector.php'; // MOLDE — Polaris Ledger, provedor ainda não escolhido

/**
 * Gateway — ponto único de entrada. NENHUM conector deve ser chamado
 * diretamente pelo código do agente; tudo passa por aqui.
 *
 * Ordem de verificação (cada etapa pode negar; nenhuma etapa é pulada):
 *   1. Credencial válida, não expirada, não revogada.
 *   2. Kill switch (global > agente > conector).
 *   3. Ação declarada no contrato do conector (allowed/forbidden).
 *   4. Política de risco (fail-closed: ação desconhecida = alto risco).
 *   5. Se requer aprovação: existe approval_request aprovado para esta
 *      sessão+ação? Se não, cria pending e NEGA a execução agora.
 *   6. Modo test/live: em modo test, o próprio conector deve simular,
 *      nunca produzir efeito externo real — Gateway apenas repassa o modo.
 *   7. Executa dentro de try/catch (sandbox lógico) e loga resultado,
 *      sucesso ou falha, sempre.
 */
final class Gateway
{
    public static function execute(
        string $bearerToken,
        string $connectorName,
        string $action,
        array $params,
        string $sessionId
    ): array {
        $pdo = DB::conn();
        $tokenHash = hash('sha256', $bearerToken);

        // --- 1. credencial ---
        $stmt = $pdo->prepare(
            'SELECT ac.*, a.id AS agent_id, a.name AS agent_name
             FROM agent_credentials ac
             JOIN agents a ON a.id = ac.agent_id
             WHERE ac.token_hash = ? AND ac.revoked_at IS NULL AND ac.expires_at > NOW()
             LIMIT 1'
        );
        $stmt->execute([$tokenHash]);
        $cred = $stmt->fetch();

        if (!$cred) {
            // não há agent_id confiável aqui — loga com agent_id 0 (sentinela) não é ideal,
            // então registramos só via error_log; a ausência de audit_logs_ge pra token
            // inválido é aceitável pois não há identidade a atribuir.
            error_log("[Gateway] credencial inválida/expirada para ação $action em $connectorName");
            return ['status' => 'denied', 'reason' => 'invalid_or_expired_credential'];
        }

        $agentId = (int)$cred['agent_id'];

        // --- conector ---
        $stmt = $pdo->prepare('SELECT * FROM connectors WHERE name = ? LIMIT 1');
        $stmt->execute([$connectorName]);
        $connector = $stmt->fetch();

        if (!$connector) {
            AuditLogger::log($sessionId, $agentId, null, $action, json_encode($params),
                'connector_not_found', 'gateway', 'n/a', null, 'blocked', 'conector desconhecido');
            return ['status' => 'denied', 'reason' => 'unknown_connector'];
        }
        $connectorId = (int)$connector['id'];

        // --- 2. credencial pertence a ESTE conector ---
        if ((int)$cred['connector_id'] !== $connectorId) {
            AuditLogger::log($sessionId, $agentId, $connectorId, $action, json_encode($params),
                'credential_connector_mismatch', 'gateway', 'n/a', null, 'blocked', 'credencial emitida para outro conector');
            return ['status' => 'denied', 'reason' => 'credential_connector_mismatch'];
        }

        // --- 3. kill switch ---
        if (KillSwitch::isBlocked($agentId, $connectorId)) {
            AuditLogger::log($sessionId, $agentId, $connectorId, $action, json_encode($params),
                'kill_switch_active', 'gateway', 'n/a', null, 'blocked', null);
            return ['status' => 'denied', 'reason' => 'kill_switch_active'];
        }

        // --- 4. contrato declarado ---
        if (!PolicyEngine::isActionDeclared($connector, $action)) {
            AuditLogger::log($sessionId, $agentId, $connectorId, $action, json_encode($params),
                'action_not_declared', 'gateway', 'n/a', null, 'blocked', 'ação fora do contrato do conector');
            return ['status' => 'denied', 'reason' => 'action_not_in_connector_contract'];
        }

        // --- escopo da credencial (scope declarado na emissão do token) ---
        $scope = json_decode($cred['scope'], true) ?: [];
        if (!in_array($action, $scope, true)) {
            AuditLogger::log($sessionId, $agentId, $connectorId, $action, json_encode($params),
                'action_outside_credential_scope', 'gateway', 'n/a', null, 'blocked', null);
            return ['status' => 'denied', 'reason' => 'action_outside_credential_scope'];
        }

        // --- 5. política de risco ---
        $policy = PolicyEngine::evaluate($connectorId, $action);
        if ($policy['blocked']) {
            AuditLogger::log($sessionId, $agentId, $connectorId, $action, json_encode($params),
                'policy_blocked', 'gateway', 'n/a', null, 'blocked', null);
            return ['status' => 'denied', 'reason' => 'blocked_by_policy'];
        }

        $mode = $cred['mode']; // 'test' ou 'live'

        // --- 6. aprovação (vinculada aos parâmetros + consumo único atômico) ---
        if ($policy['requires_approval']) {
            $paramsHash = self::hashParams($params);
            $stmt = $pdo->prepare(
                "SELECT id, params_summary FROM approval_requests
                 WHERE session_id = ? AND agent_id = ? AND connector_id = ? AND action = ?
                   AND status = 'approved'
                 ORDER BY id ASC"
            );
            $stmt->execute([$sessionId, $agentId, $connectorId, $action]);
            $aprovadas = $stmt->fetchAll();

            $approvedId = null;
            foreach ($aprovadas as $row) {
                $rowParams = json_decode((string)($row['params_summary'] ?? '[]'), true);
                if (!is_array($rowParams)) {
                    $rowParams = [];
                }
                if (hash_equals($paramsHash, self::hashParams($rowParams))) {
                    $approvedId = (int)$row['id'];
                    break;
                }
            }

            if ($approvedId === null) {
                $stmt = $pdo->prepare(
                    'INSERT INTO approval_requests (session_id, agent_id, connector_id, action, params_summary, risk_level, mode)
                     VALUES (?, ?, ?, ?, ?, ?, ?)'
                );
                $stmt->execute([$sessionId, $agentId, $connectorId, $action, json_encode($params), $policy['risk_level'], $mode]);
                $requestId = (int)$pdo->lastInsertId();

                AuditLogger::log($sessionId, $agentId, $connectorId, $action, json_encode($params),
                    $policy['decision'], 'gateway', 'pending', null, 'blocked', null);

                return ['status' => 'pending_approval', 'approval_request_id' => $requestId];
            }

            try {
                $stmtConsume = $pdo->prepare(
                    "UPDATE approval_requests SET status = 'consumed', consumed_at = NOW()
                     WHERE id = ? AND status = 'approved'"
                );
                $stmtConsume->execute([$approvedId]);
            } catch (\PDOException $eConsume) {
                $stmtConsume = $pdo->prepare(
                    "UPDATE approval_requests
                     SET status = 'expired',
                         decision_reason = SUBSTRING(CONCAT(COALESCE(decision_reason, ''), ' [consumed]'), 1, 500)
                     WHERE id = ? AND status = 'approved'"
                );
                $stmtConsume->execute([$approvedId]);
            }

            if ($stmtConsume->rowCount() !== 1) {
                AuditLogger::log($sessionId, $agentId, $connectorId, $action, json_encode($params),
                    'approval_already_consumed', 'gateway', 'blocked', null, 'blocked', 'aprovação já consumida');
                return ['status' => 'denied', 'reason' => 'approval_already_consumed'];
            }
        }

        // --- 6+7. execução isolada — processo separado, ambiente restrito
        // por prefixo de env var, open_basedir, disable_functions e ulimit
        // (ver SandboxExecutor.php). Nunca instancia o conector direto
        // aqui — isso rodaria sem isolamento, no mesmo processo que o
        // resto do Gateway. ---
        $connectorClass = self::classFor($connectorName);
        if (!class_exists($connectorClass)) {
            AuditLogger::log($sessionId, $agentId, $connectorId, $action, json_encode($params),
                $policy['decision'], 'gateway', $policy['requires_approval'] ? 'approved' : 'not_required',
                null, 'failure', 'connector class not implemented: ' . $connectorClass);
            return ['status' => 'error', 'reason' => 'connector_not_implemented'];
        }

        require_once __DIR__ . '/SandboxExecutor.php';
        $saidaSandbox = SandboxExecutor::run($connectorClass, $action, $params, $mode);

        if (empty($saidaSandbox['ok'])) {
            AuditLogger::log($sessionId, $agentId, $connectorId, $action, json_encode($params),
                $policy['decision'], $connectorClass, $policy['requires_approval'] ? 'approved' : 'not_required',
                null, 'failure', $saidaSandbox['error'] ?? 'falha no sandbox');

            return ['status' => 'error', 'reason' => $saidaSandbox['error'] ?? 'falha no sandbox'];
        }

        $result = $saidaSandbox['result'];

        AuditLogger::log($sessionId, $agentId, $connectorId, $action, json_encode($params),
            $policy['decision'], $connectorClass, $policy['requires_approval'] ? 'approved' : 'not_required',
            json_encode($result), 'success', null);

        return ['status' => 'success', 'result' => $result];
    }

    private static function classFor(string $connectorName): string
    {
        $map = [
            // Conectores-molde originais (não testados contra API real do provedor,
            // mantidos como referência de padrão — ver docs/CONNECTOR_MATRIX.md)
            'mercadolivre'      => 'MarketplaceConnector',
            'pix_transfer'      => 'PixConnector',
            'whatsapp_business' => 'SocialConnector',
            'instagram_graph'   => 'SocialConnector',
            // Conectores do stack real em uso na Macedo Stars / Stars Polaris
            'bling_erp'    => 'BlingConnector',
            'mercado_pago' => 'MercadoPagoConnector',
            'zapi_whatsapp' => 'ZApiConnector',
            'woocommerce'  => 'WooCommerceConnector',
            // MOLDE — vira o provedor real depois da escolha (ver 08_seed_connector_baas_molde.sql)
            'baas_provedor' => 'BaaSConnector',
        ];
        return $map[$connectorName] ?? 'UnknownConnector';
    }

    private static function hashParams(array $params): string
    {
        $canon = self::canonicalizeParams($params);
        $json = json_encode($canon, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        return hash('sha256', $json === false ? '{}' : $json);
    }

    private static function canonicalizeParams(mixed $val): mixed
    {
        if (!is_array($val)) {
            return $val;
        }
        $isAssoc = array_keys($val) !== range(0, count($val) - 1);
        if ($isAssoc) {
            ksort($val);
        }
        foreach ($val as $k => $v) {
            $val[$k] = self::canonicalizeParams($v);
        }
        return $val;
    }
}
