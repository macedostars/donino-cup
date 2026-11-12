<?php
declare(strict_types=1);

/**
 * ENTREGA DE EVENTOS (Growth fase 8) — envia aos assinantes os eventos do outbox (cg_eventos / cg_entregas).
 *
 * Cada envio é assinado: X-Polaris-Assinatura: t=<unix>,v1=<hex hmac_sha256(segredo, t + "." + corpo)>.
 * Quem recebe confere a assinatura e a janela de ±300 s, e grava o evento_id para não processar duas vezes.
 * Falha: espera crescente (30 s, 60 s, 120 s ... até 1 h) e, após 8 tentativas, marca "falhou" para revisão.
 * O segredo fica no ambiente (nome guardado em cg_assinantes.segredo_ref), nunca no banco nem no código.
 */

const CG_ENTREGA_MAX_TENTATIVAS = 8;

/** Segredo do assinante, lido do ambiente (ou de constante) pelo nome guardado em segredo_ref. */
function cg_segredo_assinante(string $ref): ?string
{
    if (!preg_match('/^[A-Z][A-Z0-9_]{5,60}$/', $ref)) return null;
    $v = getenv($ref);
    if (is_string($v) && $v !== '') return $v;
    return defined($ref) ? (string) constant($ref) : null;
}

function cg_assinatura_envio(string $segredo, int $t, string $corpo): string
{
    return 't=' . $t . ',v1=' . hash_hmac('sha256', $t . '.' . $corpo, $segredo);
}

/** Envia as entregas pendentes que já podem sair. Devolve um resumo. */
function cg_entregar_pendentes(int $limite = 20): array
{
    $db = cg_db();
    $st = $db->prepare("SELECT e.evento_id, e.assinante_id, e.tentativas, a.url, a.segredo_ref,
            ev.tipo, ev.versao, ev.origem, ev.ocorrido_em, ev.sujeito_tipo, ev.sujeito_id, ev.contexto
        FROM cg_entregas e
        JOIN cg_eventos ev ON ev.evento_id = e.evento_id
        JOIN cg_assinantes a ON a.assinante_id = e.assinante_id
        WHERE e.estado = 'pendente' AND e.proxima_tentativa <= UTC_TIMESTAMP() AND a.ativo = 1
        ORDER BY e.proxima_tentativa LIMIT ?");
    $st->bindValue(1, $limite, PDO::PARAM_INT);
    $st->execute();
    $resumo = ['enviadas' => 0, 'falharam' => 0, 'recusadas' => 0, 'sem_segredo' => 0];
    foreach ($st->fetchAll() as $e) {
        $corpo = json_encode([
            'evento_id' => $e['evento_id'], 'tipo' => $e['tipo'], 'versao' => (int)$e['versao'], 'origem' => $e['origem'],
            'ocorrido_em' => $e['ocorrido_em'], 'sujeito_tipo' => $e['sujeito_tipo'], 'sujeito_id' => $e['sujeito_id'],
            'contexto' => json_decode((string)$e['contexto'], true) ?: new stdClass(),
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $segredo = cg_segredo_assinante((string)$e['segredo_ref']);
        if ($segredo === null) { cg_entrega_falhou($e, 'segredo do assinante não configurado'); $resumo['sem_segredo']++; continue; }
        [$codigo, $erro] = cg_post_assinado((string)$e['url'], $corpo, cg_assinatura_envio($segredo, time(), $corpo), (string)$e['tipo'], (string)$e['evento_id']);
        if ($codigo >= 200 && $codigo < 300) {
            $db->prepare("UPDATE cg_entregas SET estado = 'entregue', tentativas = tentativas + 1, entregue_em = UTC_TIMESTAMP(), ultimo_erro = NULL WHERE evento_id = ? AND assinante_id = ?")
               ->execute([$e['evento_id'], $e['assinante_id']]);
            $resumo['enviadas']++;
        } elseif ($codigo >= 400 && $codigo < 500 && $codigo !== 429) {
            // recusa definitiva do destinatário (assinatura, formato): não adianta repetir sem correção
            cg_entrega_falhou($e, "recusada: HTTP {$codigo}", true);
            $resumo['recusadas']++;
        } else {
            cg_entrega_falhou($e, $erro !== '' ? $erro : "HTTP {$codigo}");
            $resumo['falharam']++;
        }
    }
    return $resumo;
}

/** Envio HTTP real (cURL), com tempo limite curto. Devolve [código HTTP, erro de transporte ou ''] . */
function cg_post_assinado(string $url, string $corpo, string $assinatura, string $tipo, string $eventoId): array
{
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_POST => true, CURLOPT_POSTFIELDS => $corpo, CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT => 10, CURLOPT_CONNECTTIMEOUT => 5, CURLOPT_FOLLOWLOCATION => false,
        CURLOPT_HTTPHEADER => ['Content-Type: application/json', 'X-Polaris-Assinatura: ' . $assinatura,
            'X-Polaris-Evento-Tipo: ' . $tipo, 'X-Polaris-Evento-Id: ' . $eventoId],
    ]);
    curl_exec($ch);
    $codigo = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
    $erro = curl_error($ch);
    curl_close($ch);
    return [$codigo, $erro];
}

/** Marca uma tentativa que falhou: reagenda com espera crescente, ou desiste após o limite (ou se a recusa é definitiva). */
function cg_entrega_falhou(array $e, string $motivo, bool $definitiva = false): void
{
    $n = (int)$e['tentativas'] + 1;
    $desistir = $definitiva || $n >= CG_ENTREGA_MAX_TENTATIVAS;
    $espera = min(3600, 30 * (2 ** ($n - 1)));
    cg_db()->prepare("UPDATE cg_entregas SET estado = ?, tentativas = ?, proxima_tentativa = DATE_ADD(UTC_TIMESTAMP(), INTERVAL ? SECOND), ultimo_erro = ?
                      WHERE evento_id = ? AND assinante_id = ?")
        ->execute([$desistir ? 'falhou' : 'pendente', $n, $espera, substr($motivo, 0, 500), $e['evento_id'], $e['assinante_id']]);
}

/* ===================== AÇÕES (admin) ===================== */

function cg_acao_entregas_processar(CgPessoa $p, array $b): array
{
    if (!$p->admin) throw new CgErro('Só o admin dispara a entrega de eventos.', 'sem_permissao', 403);
    $limite = filter_var($b['limite'] ?? 20, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 100]]);
    if ($limite === false) throw new CgErro('Limite de 1 a 100.', 'limite_invalido');
    return ['ok' => true, 'resumo' => cg_entregar_pendentes($limite)];
}

/** Registra (ou atualiza, pelo nome) um assinante do outbox. A URL precisa ser https, ou http só em endereço local. */
function cg_acao_assinante_registrar(CgPessoa $p, array $b): array
{
    if (!$p->admin) throw new CgErro('Só o admin registra assinantes.', 'sem_permissao', 403);
    $nome = cg_texto($b['nome'] ?? null, 80, true, 'nome do assinante');
    $url = (string)($b['url'] ?? '');
    $partes = parse_url($url);
    $local = in_array($partes['host'] ?? '', ['127.0.0.1', 'localhost'], true);
    if (!$partes || !in_array($partes['scheme'] ?? '', ['https', 'http'], true) || (($partes['scheme'] ?? '') === 'http' && !$local)) {
        throw new CgErro('Endereço inválido: use https (ou http só em endereço local).', 'url_invalida');
    }
    $ref = (string)($b['segredo_ref'] ?? '');
    if (!preg_match('/^[A-Z][A-Z0-9_]{5,60}$/', $ref)) throw new CgErro('Nome do segredo inválido.', 'segredo_invalido');
    $tipos = $b['tipos'] ?? null;
    if (!is_array($tipos) || $tipos === [] || count($tipos) > 10) throw new CgErro('Informe de 1 a 10 tipos de evento.', 'tipos_invalidos');
    foreach ($tipos as $t) if (!is_string($t) || !preg_match('/^[a-z][a-z0-9_.]{1,60}(\.\*)?$|^\*$/', $t)) throw new CgErro('Tipo de evento inválido.', 'tipos_invalidos');
    $db = cg_db();
    $busca = $db->prepare("SELECT assinante_id FROM cg_assinantes WHERE nome = ?");
    $busca->execute([$nome]);
    $id = $busca->fetchColumn() ?: cg_id('as_');
    $db->prepare("INSERT INTO cg_assinantes (assinante_id, nome, url, segredo_ref, tipos, ativo) VALUES (?,?,?,?,?,1)
                  ON DUPLICATE KEY UPDATE url = VALUES(url), segredo_ref = VALUES(segredo_ref), tipos = VALUES(tipos), ativo = 1")
       ->execute([$id, $nome, $url, $ref, json_encode(array_values($tipos))]);
    cg_auditar($p->slug, 'assinante_registrar', 'assinante', $id, ['nome' => $nome]);
    return ['ok' => true, 'assinante_id' => $id];
}
