<?php
declare(strict_types=1);

require_once __DIR__ . '/db.php';

final class ApprovalManager
{
    public static function listPending(): array
    {
        $pdo = DB::conn();
        return $pdo->query(
            "SELECT ar.*, a.name AS agent_name, c.name AS connector_name
             FROM approval_requests ar
             JOIN agents a ON a.id = ar.agent_id
             JOIN connectors c ON c.id = ar.connector_id
             WHERE ar.status = 'pending'
             ORDER BY ar.requested_at ASC"
        )->fetchAll();
    }

    /**
     * $enforceSeparationOfDuties: se true, recusa aprovação quando quem decide
     * é o mesmo "owner" que criou o agente (ninguém aprova a própria ação).
     * Desligado por padrão porque hoje há 1 operador só; ligue assim que
     * houver mais de uma pessoa envolvida na operação (ver docs/GO_LIVE_CHECKLIST.md, item 8).
     */
    public static function decide(int $requestId, bool $approve, string $decidedBy, string $reason = '', bool $enforceSeparationOfDuties = false): void
    {
        $pdo = DB::conn();

        if ($enforceSeparationOfDuties) {
            $stmt = $pdo->prepare(
                'SELECT a.owner FROM approval_requests ar JOIN agents a ON a.id = ar.agent_id WHERE ar.id = ?'
            );
            $stmt->execute([$requestId]);
            $row = $stmt->fetch();
            if ($row && strcasecmp($row['owner'], $decidedBy) === 0) {
                throw new \RuntimeException('separação de funções ativa: quem criou o agente não pode aprovar a própria ação dele');
            }
        }

        $stmt = $pdo->prepare(
            "UPDATE approval_requests SET status = ?, decided_by = ?, decided_at = NOW(), decision_reason = ?
             WHERE id = ? AND status = 'pending'"
        );
        $stmt->execute([$approve ? 'approved' : 'rejected', $decidedBy, $reason, $requestId]);

        if ($stmt->rowCount() === 0) {
            throw new \RuntimeException('approval_request não encontrado ou já decidido');
        }
    }
}
