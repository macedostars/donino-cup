<?php
declare(strict_types=1);

require_once __DIR__ . '/db.php';

/**
 * AuditLogger — grava SEMPRE, mesmo em bloqueios e erros. Nenhum branch do
 * Gateway deve retornar sem antes chamar log(). Isso é o que torna
 * "nenhum efeito colateral oculto ou não logado" verdade, não promessa.
 */
final class AuditLogger
{
    public static function log(
        string $sessionId,
        int $agentId,
        ?int $connectorId,
        string $action,
        string $inputSummary,
        string $policyDecision,
        string $toolUsed,
        string $approvalStatus,
        ?string $outputSummary,
        string $finalResult, // success|failure|blocked
        ?string $errorDetail = null
    ): void {
        $pdo = DB::conn();
        $stmt = $pdo->prepare(
            'INSERT INTO audit_logs_ge
             (session_id, agent_id, connector_id, action, input_summary, policy_decision,
              tool_used, approval_status, output_summary, final_result, error_detail)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
        );
        $stmt->execute([
            $sessionId, $agentId, $connectorId, $action, $inputSummary, $policyDecision,
            $toolUsed, $approvalStatus, $outputSummary, $finalResult, $errorDetail,
        ]);
    }
}
