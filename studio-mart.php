<?php
declare(strict_types=1);
/**
 * Polaris → Stars Polaris Visual Studio: vídeo de divulgação de produto do Mart.
 *
 * Contrato: docs/CONTRATO-STUDIO-MART-COMMUNITY.md (seções 3, 4 e 5).
 *
 * O Polaris decide e o Studio executa. Aqui ficam:
 *   - pedir vídeo (admin), consultar estado e decidir (aprovar, reprovar, nova versão);
 *   - receber os eventos do Studio, conferindo a assinatura HMAC antes de tocar em qualquer dado;
 *   - o teto mensal de custo, conferido antes de qualquer chamada paga.
 *
 * Nada aqui é publicado sozinho: só aprovação de admin grava o vídeo na ficha do produto.
 * Sem STUDIO_URL configurada, tudo responde "não configurado" e nada é chamado.
 */

const STUDIO_MART_ARQ_PEDIDOS = 'studio-videos.json';
const STUDIO_MART_TOLERANCIA_S = 300;
const STUDIO_MART_ESTADOS = ['na_fila', 'roteiro', 'bloqueado_regra', 'previa', 'gerando_video',
    'aguardando_aprovacao', 'aprovado', 'reprovado', 'erro', 'cancelado'];
const STUDIO_MART_ESTADOS_ABERTOS = ['na_fila', 'roteiro', 'previa', 'gerando_video', 'aguardando_aprovacao'];
// Custo de referência por clipe de 8 s (US$), igual ao do monólito (config-referencia-completo.php).
const STUDIO_MART_CLIPE_USD = ['rascunho' => 0.40, 'final' => 3.20];
const STUDIO_MART_PREVIA_USD = 0.05;

function polaris_studio_mart_config(): ?array
{
    $url = defined('STUDIO_URL') ? trim((string) STUDIO_URL) : '';
    $tok = defined('STUDIO_TOKEN_SERVICO') ? trim((string) STUDIO_TOKEN_SERVICO) : '';
    $seg = defined('STUDIO_SEGREDO_EVENTOS') ? trim((string) STUDIO_SEGREDO_EVENTOS) : '';
    if ($url === '' || $tok === '' || $seg === '') return null;
    $teto = defined('STUDIO_TETO_MENSAL_USD') ? (float) STUDIO_TETO_MENSAL_USD : 10.0;
    return ['url' => rtrim($url, '/'), 'token' => $tok, 'segredo' => $seg, 'teto_usd' => max(0.0, $teto)];
}

function polaris_studio_mart_arquivo(): string
{
    return (defined('POLARIS_SECRETS_DIR') ? POLARIS_SECRETS_DIR : sys_get_temp_dir()) . '/' . STUDIO_MART_ARQ_PEDIDOS;
}

function polaris_studio_mart_responder(array $corpo, int $status = 200): void
{
    if (PHP_SAPI !== 'cli') {
        http_response_code($status);
        header('Content-Type: application/json; charset=utf-8');
    }
    echo json_encode($corpo, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
}

/** Chamada ao Studio. Devolve [status, array|null]. Nunca lança: falha de rede vira status 0. */
function polaris_studio_mart_http(string $metodo, string $caminho, ?array $corpo = null, ?string $idempotencia = null): array
{
    $cfg = polaris_studio_mart_config();
    if ($cfg === null) return [0, ['erro' => ['codigo' => 'nao_configurado', 'mensagem' => 'Visual Studio não configurado neste servidor.']]];
    $cab = ['Authorization: Bearer ' . $cfg['token'], 'Accept: application/json'];
    if ($corpo !== null) $cab[] = 'Content-Type: application/json';
    if ($idempotencia !== null) $cab[] = 'Idempotency-Key: ' . $idempotencia;
    $ch = curl_init($cfg['url'] . '/api/integracao/v1' . $caminho);
    curl_setopt_array($ch, [
        CURLOPT_CUSTOMREQUEST => $metodo,
        CURLOPT_HTTPHEADER => $cab,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT => 25,
        CURLOPT_CONNECTTIMEOUT => 8,
        CURLOPT_POSTFIELDS => $corpo !== null ? json_encode($corpo, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) : null,
    ]);
    $resp = curl_exec($ch);
    $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    if ($resp === false) return [0, ['erro' => ['codigo' => 'indisponivel', 'mensagem' => 'Visual Studio não respondeu. Tente de novo daqui a pouco.']]];
    $dados = json_decode((string) $resp, true);
    return [$status, is_array($dados) ? $dados : null];
}

/** Lê o pedido do Visual Studio e grava na loja de pedidos do Polaris. Devolve o registro. */
function polaris_studio_mart_guardar_pedido(string $pedidoId, array $dados): ?array
{
    [, $registro] = polaris_json_transacao(polaris_studio_mart_arquivo(), function ($lista) use ($pedidoId, $dados) {
        if (!isset($lista[$pedidoId])) return [null, null];
        $atual = $lista[$pedidoId];
        foreach (['estado', 'direitos', 'versoes', 'roteiro', 'custo_usd', 'erro'] as $campo) {
            if (array_key_exists($campo, $dados)) $atual[$campo] = $dados[$campo];
        }
        $atual['atualizado_em'] = gmdate('Y-m-d\TH:i:s\Z');
        $lista[$pedidoId] = $atual;
        return [$lista, $atual];
    }, []);
    return is_array($registro) ? $registro : null;
}

/** Espelha o estado no produto do Mart (campo video_divulgacao). Só aprovação grava vídeo na ficha. */
function polaris_studio_mart_atualizar_produto(string $produtoId, array $campos): bool
{
    [, $ok] = polaris_json_transacao(PRODUTOS_FILE, function ($cat) use ($produtoId, $campos) {
        if (!isset($cat[$produtoId])) return [null, false];
        $atual = is_array($cat[$produtoId]['video_divulgacao'] ?? null) ? $cat[$produtoId]['video_divulgacao'] : [];
        $cat[$produtoId]['video_divulgacao'] = array_merge($atual, $campos);
        return [$cat, true];
    }, []);
    return (bool) $ok;
}

/** Gasto do mês em US$: custo já registrado + estimativa máxima dos pedidos ainda em andamento. */
function polaris_studio_mart_gasto_mes(): float
{
    $arq = polaris_studio_mart_arquivo();
    $lista = is_file($arq) ? (json_decode((string) file_get_contents($arq), true) ?: []) : [];
    $mes = gmdate('Y-m');
    $total = 0.0;
    foreach ($lista as $p) {
        if (strpos((string) ($p['criado_em'] ?? ''), $mes) !== 0) continue;
        $total += (float) ($p['custo_usd'] ?? 0);
        if (in_array($p['estado'] ?? '', STUDIO_MART_ESTADOS_ABERTOS, true)) $total += (float) ($p['estimativa_max_usd'] ?? 0);
    }
    return round($total, 4);
}

function polaris_studio_mart_pedir(array $body, string $quem, bool $souAdmin): void
{
    if (!$souAdmin) { polaris_studio_mart_responder(['ok' => false, 'erro' => 'Só o admin pede vídeo de produto.'], 403); return; }
    $cfg = polaris_studio_mart_config();
    if ($cfg === null) { polaris_studio_mart_responder(['ok' => false, 'erro' => 'O Visual Studio ainda não está configurado neste servidor.']); return; }

    $id = trim((string) ($body['produto_id'] ?? ''));
    if (!preg_match('/^[a-zA-Z0-9_-]{1,64}$/', $id)) { polaris_studio_mart_responder(['ok' => false, 'erro' => 'Produto inválido.']); return; }
    $produto = polaris_mart_catalogo(true)[$id] ?? null;
    if (!$produto) { polaris_studio_mart_responder(['ok' => false, 'erro' => 'Produto não existe.']); return; }
    if (empty($produto['ativo'])) { polaris_studio_mart_responder(['ok' => false, 'erro' => 'Produto inativo não tem vídeo de divulgação.']); return; }
    $tipo = (string) ($produto['tipo'] ?? 'interno');
    if ($tipo === 'afiliado') { polaris_studio_mart_responder(['ok' => false, 'erro' => 'Produto de afiliado não é vendido aqui, então não recebe vídeo.']); return; }

    // Fotos: só da galeria do produto (extensão do Mart), no máximo 3.
    $extArq = (defined('POLARIS_SECRETS_DIR') ? POLARIS_SECRETS_DIR : sys_get_temp_dir()) . '/growth-mart-extensao.json';
    $ext = is_file($extArq) ? (json_decode((string) file_get_contents($extArq), true) ?: []) : [];
    $fotos = array_values(array_filter((array) ($ext[$id]['galeria'] ?? []), 'is_string'));
    $fotos = array_slice($fotos, 0, 3);
    if (!$fotos) { polaris_studio_mart_responder(['ok' => false, 'erro' => 'O produto precisa de pelo menos uma foto na galeria.']); return; }

    $formato = (string) ($body['formato'] ?? '9:16');
    if (!in_array($formato, ['9:16', '16:9'], true)) { polaris_studio_mart_responder(['ok' => false, 'erro' => 'Formato: 9:16 ou 16:9.']); return; }
    $duracao = (int) ($body['duracao_total_s'] ?? 16);
    if ($duracao < 4 || $duracao > 24) { polaris_studio_mart_responder(['ok' => false, 'erro' => 'Duração: de 4 a 24 segundos.']); return; }
    $cenas = (int) ($body['cenas'] ?? 2);
    if ($cenas < 1 || $cenas > 3) { polaris_studio_mart_responder(['ok' => false, 'erro' => 'Cenas: de 1 a 3.']); return; }
    $qualidade = (string) ($body['qualidade'] ?? 'rascunho');
    if (!isset(STUDIO_MART_CLIPE_USD[$qualidade])) { polaris_studio_mart_responder(['ok' => false, 'erro' => 'Qualidade: rascunho ou final.']); return; }

    // Teto mensal: conferido ANTES de qualquer chamada paga.
    $clipes = (int) ceil($duracao / 8);
    $estimativaMax = round($clipes * STUDIO_MART_CLIPE_USD[$qualidade] + STUDIO_MART_PREVIA_USD, 2);
    $gasto = polaris_studio_mart_gasto_mes();
    $restante = round($cfg['teto_usd'] - $gasto, 2);
    if ($estimativaMax > $restante) {
        polaris_studio_mart_responder(['ok' => false, 'erro' => 'Este vídeo pode custar até US$ ' . number_format($estimativaMax, 2, '.', '')
            . ' e o teto deste mês deixa US$ ' . number_format(max(0, $restante), 2, '.', '') . '. Aumente o teto ou espere o próximo mês.'], 402);
        return;
    }

    $pedidoPor = substr(preg_replace('/[^a-zA-Z0-9_.-]/', '', $quem), 0, 64);
    $payload = [
        'origem' => ['sistema' => 'polaris', 'recurso' => 'mart', 'produto_id' => $id, 'pedido_por' => $pedidoPor],
        'marca' => ['id' => 'marca-mart', 'nome' => 'Polaris Mart', 'tom_de_voz' => 'direto, sem exagero'],
        'produto' => [
            'nome' => (string) ($produto['nome'] ?? $id),
            'descricao' => (string) ($produto['descricao'] ?? ''),
            'tipo' => $tipo,
            'preco' => ['moeda' => 'USD', 'valor' => (float) ($produto['preco_dolar'] ?? 0)],
            'prazo_entrega' => null,
            'imagens' => array_map(fn($u) => ['url' => $u], $fotos),
        ],
        'video' => ['formato' => $formato, 'duracao_total_s' => $duracao, 'cenas' => $cenas, 'qualidade' => $qualidade, 'idioma' => 'pt-BR', 'narracao' => !empty($body['narracao'])],
        'destinos' => ['mart'],
        'orcamento' => ['teto_usd' => max(0.01, $restante)],
    ];
    $chaveIdem = bin2hex(random_bytes(16));
    [$status, $resp] = polaris_studio_mart_http('POST', '/pedidos-video', $payload, $chaveIdem);
    if ($status !== 202 || empty($resp['pedido_id'])) {
        $msg = $resp['erro']['mensagem'] ?? 'O Visual Studio recusou o pedido.';
        polaris_studio_mart_responder(['ok' => false, 'erro' => $msg, 'codigo' => $resp['erro']['codigo'] ?? null], $status >= 400 ? $status : 502);
        return;
    }

    $pedidoId = (string) $resp['pedido_id'];
    $registro = [
        'pedido_id' => $pedidoId, 'produto_id' => $id, 'estado' => (string) ($resp['estado'] ?? 'na_fila'),
        'criado_por' => $pedidoPor, 'criado_em' => gmdate('Y-m-d\TH:i:s\Z'), 'atualizado_em' => gmdate('Y-m-d\TH:i:s\Z'),
        'estimativa_max_usd' => $estimativaMax, 'custo_usd' => 0.0, 'versoes' => [], 'direitos' => null, 'roteiro' => null,
        'erro' => null,
    ];
    polaris_json_transacao(polaris_studio_mart_arquivo(), function ($lista) use ($pedidoId, $registro) {
        $lista[$pedidoId] = $registro;
        return [$lista, true];
    }, []);
    polaris_studio_mart_atualizar_produto($id, ['pedido_id' => $pedidoId, 'estado' => $registro['estado'], 'pedido_em' => $registro['criado_em']]);
    polaris_registrar_auditoria($quem, 'mart_pedir_video', "Produto '{$id}', vídeo {$formato} de {$duracao} s, qualidade {$qualidade}, teto estimado US$ "
        . number_format($estimativaMax, 2, '.', ''), 'token');
    polaris_studio_mart_responder(['ok' => true, 'pedido_id' => $pedidoId, 'estado' => $registro['estado'], 'estimativa_max_usd' => $estimativaMax]);
}

function polaris_studio_mart_status(array $body, bool $souAdmin): void
{
    if (!$souAdmin) { polaris_studio_mart_responder(['ok' => false, 'erro' => 'Só o admin vê o estado do vídeo.'], 403); return; }
    $pedidoId = (string) ($body['pedido_id'] ?? '');
    if (!preg_match('/^[a-zA-Z0-9_-]{1,80}$/', $pedidoId)) { polaris_studio_mart_responder(['ok' => false, 'erro' => 'Pedido inválido.']); return; }
    [$status, $resp] = polaris_studio_mart_http('GET', '/pedidos-video/' . rawurlencode($pedidoId));
    if ($status !== 200 || !is_array($resp)) {
        polaris_studio_mart_responder(['ok' => false, 'erro' => $resp['erro']['mensagem'] ?? 'Não consegui ler o pedido.'], $status >= 400 ? $status : 502);
        return;
    }
    $atualizado = polaris_studio_mart_guardar_pedido($pedidoId, [
        'estado' => (string) ($resp['estado'] ?? ''), 'direitos' => $resp['direitos'] ?? null,
        'versoes' => $resp['versoes'] ?? [], 'roteiro' => $resp['roteiro'] ?? null,
        'custo_usd' => array_sum(array_map(fn($v) => (float) ($v['custo_usd'] ?? 0), $resp['versoes'] ?? [])),
        'erro' => $resp['erro'] ?? null,
    ]);
    if (!$atualizado) { polaris_studio_mart_responder(['ok' => false, 'erro' => 'Pedido não encontrado no Polaris.'], 404); return; }
    polaris_studio_mart_responder(['ok' => true, 'pedido' => $atualizado]);
}

function polaris_studio_mart_decidir(array $body, string $quem, bool $souAdmin): void
{
    if (!$souAdmin) { polaris_studio_mart_responder(['ok' => false, 'erro' => 'Só o admin aprova vídeo de produto.'], 403); return; }
    $pedidoId = (string) ($body['pedido_id'] ?? '');
    if (!preg_match('/^[a-zA-Z0-9_-]{1,80}$/', $pedidoId)) { polaris_studio_mart_responder(['ok' => false, 'erro' => 'Pedido inválido.']); return; }
    $decisao = (string) ($body['decisao'] ?? '');
    if (!in_array($decisao, ['aprovar', 'reprovar', 'nova_versao'], true)) { polaris_studio_mart_responder(['ok' => false, 'erro' => 'Decisão: aprovar, reprovar ou nova_versao.']); return; }

    $lista = is_file(polaris_studio_mart_arquivo()) ? (json_decode((string) file_get_contents(polaris_studio_mart_arquivo()), true) ?: []) : [];
    $registro = $lista[$pedidoId] ?? null;
    if (!$registro) { polaris_studio_mart_responder(['ok' => false, 'erro' => 'Pedido não encontrado.'], 404); return; }

    $corpo = ['decisao' => $decisao, 'decidido_por' => substr(preg_replace('/[^a-zA-Z0-9_.-]/', '', $quem), 0, 64)];
    $versaoId = (string) ($body['versao_id'] ?? '');
    $versao = null;
    foreach ((array) ($registro['versoes'] ?? []) as $v) { if (($v['versao_id'] ?? '') === $versaoId) $versao = $v; }
    if ($decisao === 'aprovar') {
        // Só aprova versão existente e com direitos liberados (contrato 3.2 e 3.3).
        if (!$versao) { polaris_studio_mart_responder(['ok' => false, 'erro' => 'Escolha a versão do vídeo para aprovar.']); return; }
        if (($registro['direitos']['status'] ?? '') !== 'ok') { polaris_studio_mart_responder(['ok' => false, 'erro' => 'Os direitos deste vídeo ainda não estão liberados.']); return; }
        $corpo['versao_id'] = $versaoId;
    } elseif ($decisao === 'reprovar') {
        $corpo['motivo'] = substr(trim((string) ($body['motivo'] ?? '')), 0, 300);
    } else {
        $corpo['instrucao'] = substr(trim((string) ($body['instrucao'] ?? '')), 0, 500);
        if ($corpo['instrucao'] === '') { polaris_studio_mart_responder(['ok' => false, 'erro' => 'Escreva o que mudar na nova versão.']); return; }
    }

    [$status, $resp] = polaris_studio_mart_http('POST', '/pedidos-video/' . rawurlencode($pedidoId) . '/decisao', $corpo);
    if ($status < 200 || $status >= 300) {
        polaris_studio_mart_responder(['ok' => false, 'erro' => $resp['erro']['mensagem'] ?? 'O Visual Studio não aceitou a decisão.'], $status >= 400 ? $status : 502);
        return;
    }
    $novoEstado = $decisao === 'aprovar' ? 'aprovado' : ($decisao === 'reprovar' ? 'reprovado' : 'roteiro');
    polaris_studio_mart_guardar_pedido($pedidoId, ['estado' => $novoEstado]);
    if ($decisao === 'aprovar') {
        polaris_studio_mart_atualizar_produto((string) $registro['produto_id'], [
            'estado' => 'aprovado', 'versao_id' => $versaoId, 'video_url' => (string) ($versao['video_url'] ?? ''),
            'miniatura_url' => (string) ($versao['miniatura_url'] ?? ''), 'duracao_s' => (int) ($versao['duracao_s'] ?? 0),
            'formato' => (string) ($versao['formato'] ?? ''), 'aprovado_por' => $corpo['decidido_por'],
            'aprovado_em' => gmdate('Y-m-d\TH:i:s\Z'), 'custo_usd' => (float) ($versao['custo_usd'] ?? 0),
        ]);
    } else {
        polaris_studio_mart_atualizar_produto((string) $registro['produto_id'], ['estado' => $novoEstado]);
    }
    polaris_registrar_auditoria($quem, 'mart_video_' . $decisao, "Produto '{$registro['produto_id']}', pedido {$pedidoId}", 'token');
    polaris_studio_mart_responder(['ok' => true, 'estado' => $novoEstado]);
}

/** Confere "t=<unix>,v1=<hmac>" sobre "t.corpo_bruto". Recusa assinatura errada ou com mais de 300 s. */
function polaris_studio_mart_assinatura_valida(string $bruto, string $cabecalho, string $segredo, int $agora): bool
{
    $t = null; $v1 = null;
    foreach (explode(',', $cabecalho) as $parte) {
        $kv = explode('=', trim($parte), 2);
        if (count($kv) !== 2) continue;
        if ($kv[0] === 't') $t = $kv[1];
        if ($kv[0] === 'v1') $v1 = $kv[1];
    }
    if ($t === null || $v1 === null || $t === '' || !ctype_digit($t)) return false;
    if (abs($agora - (int) $t) > STUDIO_MART_TOLERANCIA_S) return false;
    $esperada = hash_hmac('sha256', $t . '.' . $bruto, $segredo);
    return hash_equals($esperada, $v1);
}

/** Entrada pública do webhook (?acao=studio_video_evento). Só aceita evento com assinatura válida. */
function polaris_studio_mart_receber_evento(): void
{
    $cfg = polaris_studio_mart_config();
    if ($cfg === null) { polaris_studio_mart_responder(['ok' => false, 'erro' => 'não configurado'], 503); return; }
    $bruto = (string) file_get_contents('php://input');
    if (strlen($bruto) > 65536) { polaris_studio_mart_responder(['ok' => false, 'erro' => 'corpo grande demais'], 413); return; }
    if (!polaris_studio_mart_assinatura_valida($bruto, (string) ($_SERVER['HTTP_X_STUDIO_ASSINATURA'] ?? ''), $cfg['segredo'], time())) {
        polaris_studio_mart_responder(['ok' => false, 'erro' => 'assinatura inválida'], 401); return;
    }

    $ev = json_decode($bruto, true);
    if (!is_array($ev) || empty($ev['pedido_id']) || empty($ev['evento'])) { polaris_studio_mart_responder(['ok' => false, 'erro' => 'evento mal formado'], 422); return; }
    $pedidoId = (string) $ev['pedido_id'];
    if (!preg_match('/^[a-zA-Z0-9_-]{1,80}$/', $pedidoId)) { polaris_studio_mart_responder(['ok' => false, 'erro' => 'pedido inválido'], 422); return; }
    $estado = (string) ($ev['estado'] ?? '');
    if ($estado !== '' && !in_array($estado, STUDIO_MART_ESTADOS, true)) { polaris_studio_mart_responder(['ok' => false, 'erro' => 'estado desconhecido'], 422); return; }

    $registro = polaris_studio_mart_guardar_pedido($pedidoId, $estado !== '' ? ['estado' => $estado] : []);
    if ($registro === null) { polaris_studio_mart_responder(['ok' => false, 'erro' => 'pedido desconhecido'], 404); return; }
    // Espelha no produto só o que não sobrescreve decisão humana: aprovação só vem pelo admin.
    if ($estado !== '' && $estado !== 'aprovado') {
        polaris_studio_mart_atualizar_produto((string) $registro['produto_id'], ['estado' => $estado]);
    }
    polaris_studio_mart_responder(['ok' => true]);
}
