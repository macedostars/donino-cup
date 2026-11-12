<?php
declare(strict_types=1);

/**
 * [GET]  posições que a pessoa que pergunta pode ver (ver regras em radar_comum.php).
 * [POST] uplink do GPS do aparelho. A identidade vem do token; "slug" no corpo é ignorado.
 */

require_once __DIR__ . '/radar_comum.php';

radar_cors();
radar_exigir_https();
$usuario = radar_usuario_ou_401();
$metodo = $_SERVER['REQUEST_METHOD'] ?? 'GET';

if ($metodo === 'POST') {
    $in = radar_corpo();

    $lat = filter_var($in['lat'] ?? null, FILTER_VALIDATE_FLOAT);
    $lng = filter_var($in['lng'] ?? null, FILTER_VALIDATE_FLOAT);
    if ($lat === false || $lng === false || $lat === null || $lng === null
        || !is_finite($lat) || !is_finite($lng)
        || $lat < -90.0 || $lat > 90.0 || $lng < -180.0 || $lng > 180.0) {
        radar_responder(400, ['ok' => false, 'error' => 'Coordenadas lat/lng inválidas']);
    }

    $num = static function ($v, float $min, float $max, float $padrao): float {
        $f = filter_var($v, FILTER_VALIDATE_FLOAT);
        return ($f === false || $f === null || !is_finite($f)) ? $padrao : max($min, min($max, (float)$f));
    };

    $slug = (string)$usuario['slug'];            // SEMPRE o do token
    $menor = radar_info_menor($slug);
    $agora = time();
    $papel = !empty($usuario['master_admin']) ? 'Master Admin' : (!empty($usuario['admin']) ? 'Administrador' : 'Membro');
    $ignorado = false;

    radar_atualizar_telemetria(function (array $dados) use (&$ignorado, $slug, $usuario, $menor, $papel, $lat, $lng, $in, $num, $agora): array {
        if (isset($dados[$slug]) && ($agora - (int)($dados[$slug]['timestamp'] ?? 0)) < RADAR_INTERVALO_MIN) {
            $ignorado = true;                     // rajada: mantém a anterior
            return $dados;
        }
        // limpeza: o que é velho sai, e o arquivo nunca passa de RADAR_MAX_REGISTROS
        foreach ($dados as $k => $v) {
            if (($agora - (int)($v['timestamp'] ?? 0)) > RADAR_GUARDA_SEGUNDOS) {
                unset($dados[$k]);
            }
        }
        $dados[$slug] = [
            'slug' => $slug,
            'nome' => radar_texto_seguro((string)($usuario['nome'] ?? $slug), 80),
            'cargo' => $papel,
            'is_master' => !empty($usuario['master_admin']),
            'crianca' => $menor['crianca'],
            'responsavel' => $menor['responsavel'],
            'lat' => (float)$lat,
            'lng' => (float)$lng,
            'accuracy' => $num($in['accuracy'] ?? null, 0.0, 100000.0, 5.0),
            'speed' => $num($in['speed'] ?? null, 0.0, 350.0, 0.0),
            'heading' => fmod($num($in['heading'] ?? null, 0.0, 360.0, 0.0), 360.0),
            'altitude' => $num($in['altitude'] ?? null, -500.0, 10000.0, 0.0),
            'dispositivo' => radar_texto_seguro((string)($in['dispositivo'] ?? ($_SERVER['HTTP_USER_AGENT'] ?? 'Aparelho')), 100),
            'timestamp' => $agora,
            'atualizado_em' => date('Y-m-d H:i:s', $agora),
            'fonte' => 'gps_aparelho_real',
        ];
        if (count($dados) > RADAR_MAX_REGISTROS) {
            uasort($dados, static fn($a, $b) => ((int)($b['timestamp'] ?? 0)) <=> ((int)($a['timestamp'] ?? 0)));
            $dados = array_slice($dados, 0, RADAR_MAX_REGISTROS, true);
        }
        return $dados;
    });

    radar_responder(200, [
        'ok' => true,
        'mensagem' => $ignorado ? 'Posição anterior mantida (envio muito rápido)' : 'Posição do aparelho atualizada com sucesso',
        'lat' => (float)$lat,
        'lng' => (float)$lng,
        'timestamp' => $agora,
    ]);
}

if ($metodo !== 'GET') {
    radar_responder(405, ['ok' => false, 'error' => 'Método não permitido.']);
}
radar_responder(200, radar_montar_lista($usuario));
