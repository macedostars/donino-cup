<?php
// O "OpenAI" de mentira: aceita POST, como a de verdade. O python -m
// http.server da primeira tentativa só responde GET, então a reserva
// voltava vazia e parecia defeito do código — era defeito da bancada.
header('Content-Type: application/json');
echo json_encode(['choices' => [['message' => ['content' => 'Aqui quem fala e o reserva.']]]]);
