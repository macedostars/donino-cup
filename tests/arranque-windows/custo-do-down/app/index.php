<?php
// 200 so quando o banco aceita conexao: e o "subiu de verdade" que o .bat
// antigo nunca media. Com ?gravar=1, grava uma marca; sem, diz se ela
// continua la depois do arranque.
mysqli_report(MYSQLI_REPORT_OFF);
$db = @new mysqli('db', 'root', 'bancada-nao-e-segredo', 'polaris');
if ($db->connect_errno) { http_response_code(503); exit('banco ainda nao'); }
$db->query('CREATE TABLE IF NOT EXISTS marca (id INT PRIMARY KEY, txt VARCHAR(40))');
if (isset($_GET['gravar'])) { $db->query("REPLACE INTO marca VALUES (1, 'antes do arranque')"); }
$r = $db->query('SELECT txt FROM marca WHERE id = 1');
$linha = $r ? $r->fetch_row() : null;
header('Content-Type: text/plain');
echo $linha ? 'marca:' . $linha[0] : 'marca:nenhuma';
