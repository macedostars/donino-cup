<?php
// Stub do polaris.php para a bancada de segurança do nest-chamadas.
// Quatro pessoas com a área 'chamadas', mais dois tokens que demoram
// como a HostGator demora quando está longe: um inválido e um válido.
header('Content-Type: application/json');
$corpo = json_decode(file_get_contents('php://input'), true) ?: [];
$acao  = $corpo['acao'] ?? '';
$token = $_SERVER['HTTP_X_POLARIS_TOKEN'] ?? '';
$pessoas = [
  'token-ana'   => ['slug' => 'ana',   'nome' => 'Ana'],
  'token-bruno' => ['slug' => 'bruno', 'nome' => 'Bruno'],
  'token-carla' => ['slug' => 'carla', 'nome' => 'Carla'],
  'token-davi'  => ['slug' => 'davi',  'nome' => 'Davi'],
  'token-lento-valido' => ['slug' => 'elisa', 'nome' => 'Elisa'],
];
if ($token === 'token-lento-invalido' || $token === 'token-lento-valido') usleep(1200000); // 1,2 s
if (!isset($pessoas[$token])) { echo json_encode(['ok' => false, 'erro' => 'token invalido']); exit; }
$eu = $pessoas[$token];
if ($acao === 'chamada_listar_pessoas') {
  $outros = [];
  foreach ($pessoas as $p) if ($p['slug'] !== $eu['slug']) $outros[] = $p;
  echo json_encode(['ok' => true, 'pessoas' => $outros]); exit;
}
echo json_encode(['ok' => true, 'slug' => $eu['slug'], 'nome' => $eu['nome']]);
