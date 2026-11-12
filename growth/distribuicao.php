<?php
declare(strict_types=1);

/**
 * SOCIAL DISTRIBUTION (Fase 4) — leva um conteúdo da Community para Instagram, Facebook, TikTok, YouTube, LinkedIn,
 * Pinterest e X PELA Central de redes do Stars Polaris Studio (que já tem os logins oficiais/OAuth de cada rede, a fila sem
 * duplicidade, os direitos das peças, a aprovação humana e o botão de emergência). Nada de conector duplicado aqui.
 *
 * O Polaris só PEDE. Quem publica é o Studio, depois que um aprovador do Studio aprova (ou uma regra automática que o
 * dono criou). "Publicado" aqui só aparece quando a Central confirma, com o link do post na rede.
 *
 * Config (polaris-secrets/config.php), sem isso a distribuição aparece como "não conectada":
 *   POLARIS_VISUAL_STUDIO_URL   https://studio.exemplo.com
 *   POLARIS_VISUAL_STUDIO_CHAVE segredo HMAC da integração (o mesmo do VS_INTEGRACAO_COMMUNITY do Studio)
 *   POLARIS_VISUAL_STUDIO_MARCA id da marca no Studio (ex.: Stars Polaris)
 * WhatsApp: não é rede de publicação; envio a contatos continua pela ponte OpenWA existente, só com aprovação (agentes).
 */

function cg_vs_config(): ?array
{
    $url = defined('POLARIS_VISUAL_STUDIO_URL') ? rtrim((string)POLARIS_VISUAL_STUDIO_URL, '/') : '';
    $chave = defined('POLARIS_VISUAL_STUDIO_CHAVE') ? (string)POLARIS_VISUAL_STUDIO_CHAVE : '';
    $marca = defined('POLARIS_VISUAL_STUDIO_MARCA') ? (string)POLARIS_VISUAL_STUDIO_MARCA : '';
    if ($url === '' || strlen($chave) < 32 || !preg_match('/^[0-9a-f-]{36}$/', $marca)) return null;
    // só https (ou laço local, para a bancada)
    if (!preg_match('#^https://#', $url) && !preg_match('#^http://(127\.0\.0\.1|localhost)(:\d+)?$#', $url)) return null;
    return ['url' => $url, 'chave' => $chave, 'marca' => $marca];
}

/** Mesma assinatura que o Studio confere (rotas-integracao.ts): hex(hmac_sha256(segredo, t + "." + corpo)). */
function cg_vs_assinar(string $segredo, string $corpo, ?int $t = null): string
{
    $t = $t ?? time();
    return 't=' . $t . ',v1=' . hash_hmac('sha256', $t . '.' . $corpo, $segredo);
}

/** Pedido assinado ao Studio. Devolve [status HTTP (0 = sem resposta), json]. */
function cg_vs_pedido(array $cfg, string $metodo, string $caminho, ?array $corpo = null): array
{
    $bruto = $corpo === null ? '' : json_encode($corpo, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    $assinado = $metodo === 'GET' ? $caminho : $bruto;
    $ch = curl_init($cfg['url'] . $caminho);
    curl_setopt_array($ch, [CURLOPT_CUSTOMREQUEST => $metodo, CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 15, CURLOPT_CONNECTTIMEOUT => 5,
        CURLOPT_FOLLOWLOCATION => false, CURLOPT_PROTOCOLS => CURLPROTO_HTTPS | CURLPROTO_HTTP,
        CURLOPT_HTTPHEADER => ['Content-Type: application/json', 'X-Polaris-Assinatura: ' . cg_vs_assinar($cfg['chave'], $assinado)]]);
    if ($metodo !== 'GET') curl_setopt($ch, CURLOPT_POSTFIELDS, $bruto);
    $resp = curl_exec($ch); $status = (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE); curl_close($ch);
    if ($resp === false) return [0, null];
    $j = json_decode((string)$resp, true);
    return [$status, is_array($j) ? $j : null];
}

/** Quem pode distribuir pelas contas da marca: Master, ou admin com o departamento Marketing liberado (regra dos agentes). */
function cg_pode_distribuir(CgPessoa $p): bool
{
    if ($p->master) return true;
    if (!$p->admin || !defined('POLARIS_SECRETS_DIR')) return false;
    $j = json_decode((string)@file_get_contents(POLARIS_SECRETS_DIR . '/agentes-permissoes.json'), true);
    return is_array($j) && in_array('marketing', (array)($j[$p->slug]['departamentos'] ?? []), true);
}
function cg_exigir_distribuidor(CgPessoa $p): array
{
    if (!cg_pode_distribuir($p)) throw new CgErro('Distribuir nas redes externas é do Master ou de quem tem o Marketing liberado.', 'sem_permissao', 403);
    $cfg = cg_vs_config(); if (!$cfg) throw new CgErro('A distribuição externa ainda não está ligada: o Stars Polaris Studio não foi configurado neste Polaris.', 'nao_conectado', 503);
    return $cfg;
}

function cg_acao_distribuicao_contas(CgPessoa $p, array $b): array
{
    $cfg = cg_exigir_distribuidor($p);
    [$s, $j] = cg_vs_pedido($cfg, 'GET', '/v1/integracao/community/contas');
    if ($s !== 200 || !is_array($j)) throw new CgErro($s === 0 ? 'O Stars Polaris Studio não respondeu.' : ('O Stars Polaris Studio recusou: ' . ($j['erro'] ?? "HTTP $s")), 'studio_indisponivel', 502);
    $contas = array_values(array_filter($j['contas'] ?? [], fn($c) => ($c['marca']['id'] ?? '') === $cfg['marca']));
    return ['ok' => true, 'contas' => $contas, 'marca_id' => $cfg['marca']];
}

/** Pede a distribuição. Idempotente: a chave enviada é o id da distribuição; reenviar não duplica post na rede. */
function cg_acao_distribuir(CgPessoa $p, array $b): array
{
    $cfg = cg_exigir_distribuidor($p); cg_limite($p, 'distribuir');
    $c = cg_conteudo((string)($b['id'] ?? ''));
    if (!$c || $c['estado'] !== 'publicado') throw new CgErro('Conteúdo não encontrado.', 'nao_encontrado', 404);
    if ($c['visibilidade'] !== 'publico' || $c['destino'] === 'grupo') throw new CgErro('Só conteúdo público sai da Community. Publicações de grupo, de amigos ou de seguidores ficam aqui.', 'nao_publico', 403);
    if (!$p->master && $c['autor_slug'] !== $p->slug && !($c['pagina_id'] && in_array(cg_papel_pagina($c['pagina_id'], $p->slug), ['dono', 'admin', 'editor'], true)))
        throw new CgErro('Você só distribui o que é seu ou da sua página.', 'sem_permissao', 403);
    $contas = is_array($b['contas'] ?? null) ? array_values(array_unique(array_map('strval', $b['contas']))) : [];
    if (!$contas || count($contas) > 8) throw new CgErro('Escolha de 1 a 8 contas.', 'contas_invalidas');
    foreach ($contas as $x) if (!preg_match('/^[0-9a-f-]{36}$/', $x)) throw new CgErro('Conta inválida.', 'contas_invalidas');
    // mídias: só peças da biblioteca do Studio vão junto (elas carregam licença); fotos enviadas aqui não têm licença registrada lá
    $midias = json_decode((string)($c['midias'] ?? '[]'), true) ?: [];
    $recursos = []; $semLicenca = 0;
    foreach ($midias as $m) { if (($m['origem'] ?? '') === 'visual_studio' && !empty($m['vs_asset_id'])) $recursos[] = (string)$m['vs_asset_id']; else $semLicenca++; }
    if ($semLicenca && ($b['somente_texto'] ?? false) !== true && !$recursos)
        throw new CgErro('As fotos/vídeos deste post foram enviados na Community e não estão na biblioteca do Stars Polaris Studio (sem licença registrada). Distribua só o texto ou use uma peça do Studio.', 'midia_sem_licenca', 409);
    if (($b['somente_texto'] ?? false) === true) $recursos = [];
    $texto = cg_texto($b['texto'] ?? $c['texto'] ?? '', 5000, false, 'texto') ?? '';
    if ($texto === '' && !$recursos) throw new CgErro('Nada para publicar: o post não tem texto nem peça do Studio.', 'vazio');
    $quando = isset($b['agendada_para']) ? strtotime((string)$b['agendada_para']) : time();   // padrão: assim que o aprovador do Studio aprovar
    if (!$quando || $quando < time() - 60) throw new CgErro('Data de publicação inválida.', 'data_invalida');
    $id = cg_id('ds'); $db = cg_db();
    $db->prepare("INSERT INTO cg_distribuicoes (distribuicao_id, conteudo_id, pedido_por, marca_id, contas, recursos, texto, agendada_para) VALUES (?,?,?,?,?,?,?,?)")
       ->execute([$id, $c['conteudo_id'], $p->slug, $cfg['marca'], json_encode($contas), json_encode($recursos), $texto, gmdate('Y-m-d H:i:s', $quando)]);
    cg_auditar($p->slug, 'distribuir', 'distribuicao', $id, ['conteudo' => $c['conteudo_id'], 'contas' => $contas]);
    cg_evento('social.distribution.requested', $p->slug, 'distribuicao', $id, ['conteudo_id' => $c['conteudo_id'], 'contas' => $contas, 'campanha_id' => $c['campanha_id']], "distribution.requested:$id", 1, 'social-distribution');
    return ['ok' => true, 'distribuicao' => cg_distribuicao_enviar($id)];
}

/** Envia (ou reenvia, com a MESMA chave) ao Studio e grava a resposta. */
function cg_distribuicao_enviar(string $id): array
{
    $cfg = cg_vs_config(); $d = cg_distribuicao($id);
    if (!$cfg) throw new CgErro('O Stars Polaris Studio não está configurado.', 'nao_conectado', 503);
    $recursos = json_decode((string)($d['recursos'] ?? '[]'), true) ?: [];
    $corpo = ['chave' => $id, 'marca' => $d['marca_id'], 'contas' => json_decode($d['contas'], true), 'recursos' => $recursos, 'texto' => $d['texto'],
              'agendada_para' => gmdate('c', strtotime($d['agendada_para'] . ' UTC')), 'origem' => ['sistema' => 'polaris-community', 'conteudo_id' => $d['conteudo_id']]];
    [$s, $j] = cg_vs_pedido($cfg, 'POST', '/v1/integracao/community/distribuir', $corpo);
    $db = cg_db();
    if ($s === 0 || $s >= 500) {   // sem resposta: pode ou não ter chegado; reenviar com a mesma chave é seguro
        $db->prepare("UPDATE cg_distribuicoes SET estado = 'erro_envio', erro = ?, tentativas = tentativas + 1 WHERE distribuicao_id = ?")->execute([$s === 0 ? 'O Stars Polaris Studio não respondeu.' : "Stars Polaris Studio com erro (HTTP $s).", $id]);
    } elseif ($s >= 400) {         // recusa clara (regra da Central): não adianta reenviar igual
        $db->prepare("UPDATE cg_distribuicoes SET estado = 'falhou', erro = ?, tentativas = tentativas + 1 WHERE distribuicao_id = ?")->execute([mb_substr((string)($j['erro'] ?? "HTTP $s"), 0, 300), $id]);
        cg_evento('social.distribution.failed', null, 'distribuicao', $id, ['motivo' => $j['erro'] ?? "HTTP $s", 'etapa' => 'pedido'], "distribution.failed:$id", 1, 'social-distribution');
    } else {
        cg_distribuicao_registrar($id, $j['publicacoes'] ?? []);
        $db->prepare("UPDATE cg_distribuicoes SET tentativas = tentativas + 1, erro = NULL WHERE distribuicao_id = ?")->execute([$id]);
    }
    return cg_distribuicao_saida(cg_distribuicao($id));
}

/** Estado agregado a partir dos posts da Central; eventos finais uma vez só. */
function cg_distribuicao_registrar(string $id, array $pubs): void
{
    $estados = array_map(fn($x) => (string)($x['estado'] ?? ''), $pubs);
    $pend = array_intersect($estados, ['aguardando_aprovacao', 'confirmar_envio', 'retida']);
    $vivos = array_intersect($estados, ['agendada', 'publicando', 'verificar']);
    $ok = array_keys($estados, 'publicada'); $ruins = array_merge(array_keys($estados, 'falhou'), array_keys($estados, 'cancelada'));
    $estado = $pend ? 'aguardando_aprovacao' : ($vivos ? 'agendada' : (count($ok) === count($estados) && $estados ? 'publicada' : ($ok ? 'parcial' : ($ruins ? (count(array_keys($estados, 'cancelada')) === count($estados) ? 'cancelada' : 'falhou') : 'agendada'))));
    $limpos = array_map(fn($x) => ['id' => $x['id'] ?? null, 'rede' => $x['rede'] ?? null, 'nome_rede' => $x['nome_rede'] ?? null, 'estado' => $x['estado'] ?? null,
        'url' => isset($x['url']) && preg_match('#^https://#', (string)$x['url']) ? $x['url'] : null, 'erro' => isset($x['erro']) ? mb_substr((string)$x['erro'], 0, 200) : null], $pubs);
    cg_db()->prepare("UPDATE cg_distribuicoes SET estado = ?, publicacoes = ?, consultado_em = UTC_TIMESTAMP() WHERE distribuicao_id = ?")->execute([$estado, json_encode($limpos, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE), $id]);
    if (in_array($estado, ['publicada', 'parcial'], true))
        cg_evento('social.distribution.completed', null, 'distribuicao', $id, ['parcial' => $estado === 'parcial', 'links' => array_values(array_filter(array_column($limpos, 'url')))], "distribution.completed:$id", 1, 'social-distribution');
    if ($estado === 'falhou' || ($estado === 'parcial' && $ruins))
        cg_evento('social.distribution.failed', null, 'distribuicao', $id, ['redes' => array_values(array_map(fn($i) => $limpos[$i]['rede'], $ruins)), 'etapa' => 'rede'], "distribution.failed:$id", 1, 'social-distribution');
}

function cg_distribuicao(string $id): ?array
{
    $s = cg_db()->prepare("SELECT * FROM cg_distribuicoes WHERE distribuicao_id = ?"); $s->execute([$id]); return $s->fetch() ?: null;
}
function cg_distribuicao_saida(array $d): array
{
    return ['distribuicao_id' => $d['distribuicao_id'], 'conteudo_id' => $d['conteudo_id'], 'estado' => $d['estado'], 'contas' => json_decode($d['contas'], true),
            'publicacoes' => $d['publicacoes'] ? json_decode($d['publicacoes'], true) : [], 'erro' => $d['erro'], 'tentativas' => (int)$d['tentativas'],
            'agendada_para' => $d['agendada_para'], 'consultado_em' => $d['consultado_em'], 'criado_em' => $d['criado_em'], 'pedido_por' => cg_pessoa_publica($d['pedido_por'])];
}

/** Consulta a Central e atualiza (o Studio é a fonte da verdade sobre o que saiu). */
function cg_acao_distribuicao_ver(CgPessoa $p, array $b): array
{
    $cfg = cg_exigir_distribuidor($p);
    $d = cg_distribuicao((string)($b['distribuicao_id'] ?? '')); if (!$d || (!$p->master && $d['pedido_por'] !== $p->slug)) throw new CgErro('Distribuição não encontrada.', 'nao_encontrado', 404);
    if (!in_array($d['estado'], ['erro_envio', 'falhou'], true) || $d['publicacoes']) {
        [$s, $j] = cg_vs_pedido($cfg, 'GET', '/v1/integracao/community/distribuir/' . rawurlencode($d['distribuicao_id']));
        if ($s === 200 && is_array($j)) cg_distribuicao_registrar($d['distribuicao_id'], $j['publicacoes'] ?? []);
    }
    return ['ok' => true, 'distribuicao' => cg_distribuicao_saida(cg_distribuicao($d['distribuicao_id']))];
}

/** Reenviar depois de "erro_envio" (Studio fora do ar). Mesma chave: o Studio devolve o que já tiver criado. */
function cg_acao_distribuicao_reenviar(CgPessoa $p, array $b): array
{
    cg_exigir_distribuidor($p); cg_limite($p, 'distribuir');
    $d = cg_distribuicao((string)($b['distribuicao_id'] ?? '')); if (!$d || (!$p->master && $d['pedido_por'] !== $p->slug)) throw new CgErro('Distribuição não encontrada.', 'nao_encontrado', 404);
    if ($d['estado'] !== 'erro_envio') throw new CgErro('Só reenvia o que não chegou ao Studio.', 'estado_invalido', 409);
    if ((int)$d['tentativas'] >= 5) throw new CgErro('Já foram 5 tentativas. Confira o Stars Polaris Studio.', 'tentativas', 409);
    cg_auditar($p->slug, 'distribuicao_reenviar', 'distribuicao', $d['distribuicao_id']);
    return ['ok' => true, 'distribuicao' => cg_distribuicao_enviar($d['distribuicao_id'])];
}

function cg_acao_distribuicoes_listar(CgPessoa $p, array $b): array
{
    if (!cg_pode_distribuir($p)) throw new CgErro('Sem acesso à distribuição.', 'sem_permissao', 403);
    $cid = (string)($b['conteudo_id'] ?? '');
    $sql = "SELECT * FROM cg_distribuicoes WHERE 1=1" . ($p->master ? '' : ' AND pedido_por = ?') . ($cid ? ' AND conteudo_id = ?' : '') . " ORDER BY criado_em DESC LIMIT 50";
    $a = []; if (!$p->master) $a[] = $p->slug; if ($cid) $a[] = $cid;
    $s = cg_db()->prepare($sql); $s->execute($a);
    return ['ok' => true, 'ligada' => cg_vs_config() !== null, 'distribuicoes' => array_map('cg_distribuicao_saida', $s->fetchAll())];
}
