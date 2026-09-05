<?php
declare(strict_types=1);

/**
 * list_credentials.php — item 5 do checklist: revisão periódica.
 * Lista toda credencial ativa (não expirada, não revogada), com escopo e
 * modo, pra você revisar manualmente e revogar o que não estiver em uso.
 *
 * Uso: php php/tools/list_credentials.php
 */

require_once __DIR__ . '/../db.php';

$pdo = DB::conn();
$rows = $pdo->query(
    "SELECT ac.id, a.name AS agent_name, a.owner, c.name AS connector, ac.scope, ac.mode,
            ac.expires_at, ac.created_at
     FROM agent_credentials ac
     JOIN agents a ON a.id = ac.agent_id
     JOIN connectors c ON c.id = ac.connector_id
     WHERE ac.revoked_at IS NULL AND ac.expires_at > NOW()
     ORDER BY ac.expires_at ASC"
)->fetchAll();

if (empty($rows)) {
    echo "Nenhuma credencial ativa no momento.\n";
    exit(0);
}

printf("%-5s %-20s %-15s %-18s %-6s %-30s %-20s\n", 'ID', 'Agente', 'Dono', 'Conector', 'Modo', 'Escopo', 'Expira em');
echo str_repeat('-', 120) . "\n";
foreach ($rows as $r) {
    $scope = implode(',', json_decode($r['scope'], true) ?: []);
    printf("%-5d %-20s %-15s %-18s %-6s %-30s %-20s\n",
        $r['id'], $r['agent_name'], $r['owner'], $r['connector'], $r['mode'], $scope, $r['expires_at']);
}

echo "\nPra revogar uma credencial: use AgentManager::revokeCredential(\$token) com o token original,\n";
echo "ou, se só tiver o ID, rode: UPDATE agent_credentials SET revoked_at = NOW() WHERE id = <ID>;\n";
