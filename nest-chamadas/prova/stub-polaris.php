<?php
// Stub do polaris.php SÓ para esta prova. Ele existe para o
// polaris-auth.service.ts REAL ter contra quem validar — o serviço não
// foi tocado, só o POLARIS_PHP_URL aponta pra cá.
//
// Devolve o que o polaris.php de verdade devolveria para duas pessoas
// com a área 'chamadas' liberada.
header('Content-Type: application/json');
$corpo = json_decode(file_get_contents('php://input'), true) ?: [];
$acao = $corpo['acao'] ?? '';
$token = $corpo['token'] ?? ($_SERVER['HTTP_X_POLARIS_TOKEN'] ?? '');

$pessoas = [
  'token-ana'  => ['slug' => 'ana',  'nome' => 'Ana'],
  'token-bruno'=> ['slug' => 'bruno','nome' => 'Bruno'],
];
if (!isset($pessoas[$token])) { echo json_encode(['ok' => false, 'erro' => 'token invalido']); exit; }
$eu = $pessoas[$token];

// O toque por WhatsApp. No servidor real ele aciona o canal OpenWA; aqui
// devolve o que o polaris.php devolveria quando o WhatsApp NAO esta
// configurado: ok, com a sala, e toque_whatsapp false.
if ($acao === 'chamada_tocar') {
    echo json_encode([
        'ok' => true,
        'sala' => 'sala_' . $eu['slug'] . '_' . ($corpo['destino_slug'] ?? 'x'),
        'toque_whatsapp' => false,
    ]);
    exit;
}

if ($acao === 'chamada_listar_pessoas') {
    $outros = [];
    foreach ($pessoas as $p) if ($p['slug'] !== $eu['slug']) $outros[] = $p;
    echo json_encode(['ok' => true, 'pessoas' => $outros]);
    exit;
}
echo json_encode(['ok' => true, 'slug' => $eu['slug'], 'nome' => $eu['nome']]);
