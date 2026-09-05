<?php
declare(strict_types=1);

require_once __DIR__ . '/db.php';

final class AgentManager
{
    public static function create(string $name, string $owner, string $purpose): int
    {
        $pdo = DB::conn();
        $stmt = $pdo->prepare('INSERT INTO agents (name, owner, purpose) VALUES (?, ?, ?)');
        $stmt->execute([$name, $owner, $purpose]);
        return (int)$pdo->lastInsertId();
    }

    /**
     * Emite credencial de curta duração para um agente acessar um conector,
     * com escopo explícito (lista de ações permitidas para ESTA credencial,
     * que pode ser um subconjunto do que o conector permite em geral).
     */
    public static function issueCredential(int $agentId, string $connectorName, array $scope, string $mode, ?int $ttlMinutesOverride = null): string
    {
        $pdo = DB::conn();
        $stmt = $pdo->prepare('SELECT id, token_lifetime_minutes FROM connectors WHERE name = ?');
        $stmt->execute([$connectorName]);
        $connector = $stmt->fetch();
        if (!$connector) {
            throw new \InvalidArgumentException("conector desconhecido: $connectorName");
        }

        $ttl = $ttlMinutesOverride ?? (int)$connector['token_lifetime_minutes'];
        $token = bin2hex(random_bytes(32));
        $tokenHash = hash('sha256', $token);

        $stmt = $pdo->prepare(
            'INSERT INTO agent_credentials (agent_id, connector_id, token_hash, scope, mode, expires_at)
             VALUES (?, ?, ?, ?, ?, DATE_ADD(NOW(), INTERVAL ? MINUTE))'
        );
        $stmt->execute([$agentId, $connector['id'], $tokenHash, json_encode($scope), $mode, $ttl]);

        return $token; // devolvido em texto plano SÓ nesta chamada — nunca fica recuperável depois
    }

    public static function revokeCredential(string $token): void
    {
        $pdo = DB::conn();
        $hash = hash('sha256', $token);
        $pdo->prepare('UPDATE agent_credentials SET revoked_at = NOW() WHERE token_hash = ?')->execute([$hash]);
    }
}
