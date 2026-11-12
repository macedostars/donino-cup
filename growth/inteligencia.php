<?php
declare(strict_types=1);

/**
 * GROWTH INTELLIGENCE (Fase 3) — leads, tendências e insights calculados SÓ com dados reais da Community e do Mart.
 * LGPD: contato só com consentimento explícito ("Tenho interesse"). Quem apenas curtiu/comentou/compartilhou uma oferta
 * vira sinal de engajamento (interação pública), sem permissão de contato. A pessoa pode retirar o consentimento.
 * Nada de dado privado: mensagens, amizades e publicações só-para-amigos não entram em nenhum cálculo daqui.
 */

const CG_PONTOS = ['interesse' => 10, 'curtida' => 1, 'comentario' => 3, 'compartilhamento' => 5];

function cg_lead_chave(string $pessoa, ?string $pagina, ?string $produto, string $dono): string
{
    return sha1($pessoa . '|' . ($pagina ?? '') . '|' . ($produto ?? '') . '|' . $dono);
}

/** Dono de um conteúdo para efeito de leads: a página (equipe) ou o autor. */
function cg_lead_dono(array $c): array { return [$c['pagina_id'] ?: null, $c['autor_slug']]; }

/** Quem pode ver os leads de uma página/autor. */
function cg_pode_ver_leads(CgPessoa $p, ?string $paginaId, string $donoSlug): bool
{
    if ($p->master) return true;
    if ($paginaId) return in_array(cg_papel_pagina($paginaId, $p->slug), ['dono', 'admin', 'editor'], true);
    return $donoSlug === $p->slug;
}

function cg_lead_saida(array $l, CgPessoa $p): array
{
    $prod = $l['produto_id'] ? cg_mart_produto($l['produto_id']) : null;
    return ['lead_id' => $l['lead_id'], 'pessoa' => cg_pessoa_publica($l['pessoa_slug']), 'pagina_id' => $l['pagina_id'], 'produto' => $prod ? ['produto_id' => $prod['produto_id'], 'nome' => $prod['nome']] : null,
            'campanha_id' => $l['campanha_id'], 'conteudo_id' => $l['conteudo_id'], 'origem' => $l['origem'], 'consentimento_contato' => (bool)$l['consentimento_contato'],
            'pode_contatar' => (bool)$l['consentimento_contato'], 'pontos' => (int)$l['pontos'], 'estado' => $l['estado'], 'criado_em' => $l['criado_em'], 'atualizado_em' => $l['atualizado_em']];
}

/** "Tenho interesse": a própria pessoa autoriza o contato sobre aquela oferta. */
function cg_acao_interesse(CgPessoa $p, array $b): array
{
    cg_limite($p, 'interesse');
    $c = cg_conteudo((string)($b['id'] ?? ''));
    if (!$c || $c['estado'] !== 'publicado' || !cg_pode_ver($c, $p)) throw new CgErro('Conteúdo não encontrado.', 'nao_encontrado', 404);
    if ($c['autor_slug'] === $p->slug) throw new CgErro('Esta oferta é sua.', 'proprio');
    $ids = json_decode((string)($c['produto_ids'] ?? '[]'), true) ?: [];
    if ($c['tipo'] !== 'vitrine' && !$c['campanha_id']) throw new CgErro('Este conteúdo não é uma oferta.', 'nao_oferta');
    $produto = (string)($b['produto_id'] ?? ($ids[0] ?? ''));
    if ($produto !== '' && !in_array($produto, $ids, true)) throw new CgErro('Esse produto não está nesta oferta.', 'produto_invalido');
    [$pagina, $dono] = cg_lead_dono($c);
    $chave = cg_lead_chave($p->slug, $pagina, $produto ?: null, $dono); $db = cg_db();
    $ex = $db->prepare("SELECT * FROM cg_leads WHERE chave = ?"); $ex->execute([$chave]); $l = $ex->fetch();
    $novo = !$l || $l['origem'] !== 'interesse';
    if (!$l) {
        $id = cg_id('ld');
        $db->prepare("INSERT INTO cg_leads (lead_id, chave, pessoa_slug, pagina_id, dono_slug, produto_id, campanha_id, conteudo_id, origem, consentimento_contato, pontos) VALUES (?,?,?,?,?,?,?,?,'interesse',1,?)")
           ->execute([$id, $chave, $p->slug, $pagina, $dono, $produto ?: null, $c['campanha_id'], $c['conteudo_id'], CG_PONTOS['interesse']]);
    } else {
        $db->prepare("UPDATE cg_leads SET origem = 'interesse', consentimento_contato = 1, pontos = GREATEST(pontos, ?) + IF(origem = 'interesse', 0, ?), conteudo_id = COALESCE(conteudo_id, ?), campanha_id = COALESCE(campanha_id, ?),
                      estado = IF(estado = 'descartado', 'novo', estado) WHERE chave = ?")->execute([CG_PONTOS['interesse'], CG_PONTOS['interesse'], $c['conteudo_id'], $c['campanha_id'], $chave]);
    }
    $ex->execute([$chave]); $l = $ex->fetch();
    if ($novo) {
        foreach (cg_destinatarios_leads($pagina, $dono) as $d) cg_notificar($d, 'novo_lead', $p->slug, 'conteudo', $c['conteudo_id']);
        cg_auditar($p->slug, 'interesse', 'lead', $l['lead_id'], ['produto' => $produto, 'conteudo' => $c['conteudo_id']]);
        cg_evento('growth.lead.identified', $p->slug, 'lead', $l['lead_id'], ['origem' => 'interesse', 'consentimento' => true, 'pagina_id' => $pagina, 'produto_id' => $produto ?: null, 'campanha_id' => $c['campanha_id'], 'conteudo_id' => $c['conteudo_id']],
            "lead.identified:$chave:interesse", 1, 'growth-intelligence');
    }
    return ['ok' => true, 'lead' => ['lead_id' => $l['lead_id'], 'consentimento_contato' => true, 'produto_id' => $l['produto_id']]];
}

/** A pessoa retira o consentimento (LGPD). O lead deixa de poder ser contatado. */
function cg_acao_interesse_retirar(CgPessoa $p, array $b): array
{
    $st = cg_db()->prepare("UPDATE cg_leads SET consentimento_contato = 0, origem = 'engajamento' WHERE pessoa_slug = ? AND (lead_id = ? OR ? = '*')");
    $todos = ($b['todos'] ?? false) === true;
    $st->execute([$p->slug, (string)($b['lead_id'] ?? ''), $todos ? '*' : '']);
    cg_auditar($p->slug, 'interesse_retirar', 'lead', $todos ? '*' : (string)($b['lead_id'] ?? ''));
    return ['ok' => true, 'retirados' => $st->rowCount()];
}

/** Meus interesses (o que eu autorizei), para a pessoa conferir e retirar. */
function cg_acao_meus_interesses(CgPessoa $p, array $b): array
{
    $st = cg_db()->prepare("SELECT * FROM cg_leads WHERE pessoa_slug = ? AND consentimento_contato = 1 ORDER BY atualizado_em DESC LIMIT 100"); $st->execute([$p->slug]);
    return ['ok' => true, 'interesses' => array_map(fn($l) => ['lead_id' => $l['lead_id'], 'produto_id' => $l['produto_id'], 'pagina_id' => $l['pagina_id'], 'desde' => $l['criado_em']], $st->fetchAll())];
}

function cg_destinatarios_leads(?string $pagina, string $dono): array
{
    if (!$pagina) return [$dono];
    $st = cg_db()->prepare("SELECT pessoa_slug FROM cg_pagina_membros WHERE pagina_id = ? AND papel IN ('dono','admin')"); $st->execute([$pagina]);
    return $st->fetchAll(PDO::FETCH_COLUMN) ?: [$dono];
}

/** Recalcula os sinais de engajamento das ofertas (vitrine ou campanha) dos últimos 30 dias de um dono. Idempotente. */
function cg_inteligencia_varrer(?string $paginaId, ?string $donoSlug): int
{
    $db = cg_db();
    $onde = $paginaId ? 'c.pagina_id = ?' : 'c.pagina_id IS NULL AND c.autor_slug = ?';
    $arg = $paginaId ?: $donoSlug;
    $sql = "SELECT c.conteudo_id, c.autor_slug, c.pagina_id, c.campanha_id, c.produto_ids, x.pessoa, SUM(x.pts) pts FROM cg_conteudos c JOIN (
              SELECT conteudo_id, pessoa_slug pessoa, " . CG_PONTOS['curtida'] . " pts FROM cg_curtidas
              UNION ALL SELECT conteudo_id, autor_slug, " . CG_PONTOS['comentario'] . " FROM cg_comentarios WHERE estado = 'publicado'
              UNION ALL SELECT compartilha_id, autor_slug, " . CG_PONTOS['compartilhamento'] . " FROM cg_conteudos WHERE compartilha_origem = 'cg' AND estado = 'publicado'
            ) x ON x.conteudo_id = c.conteudo_id
            WHERE $onde AND c.estado = 'publicado' AND (c.tipo = 'vitrine' OR c.campanha_id IS NOT NULL) AND c.criado_em >= UTC_TIMESTAMP() - INTERVAL 30 DAY AND x.pessoa <> c.autor_slug
            GROUP BY c.conteudo_id, x.pessoa";
    $st = $db->prepare($sql); $st->execute([$arg]); $novos = 0;
    $pessoas = cg_pessoas();
    foreach ($st->fetchAll() as $r) {
        if (!isset($pessoas[$r['pessoa']])) continue;   // contas de criança e removidas nunca viram lead
        $ids = json_decode((string)($r['produto_ids'] ?? '[]'), true) ?: [];
        $produto = $ids[0] ?? null; [$pagina, $dono] = [$r['pagina_id'] ?: null, $r['autor_slug']];
        $chave = cg_lead_chave($r['pessoa'], $pagina, $produto, $dono);
        $ins = $db->prepare("INSERT IGNORE INTO cg_leads (lead_id, chave, pessoa_slug, pagina_id, dono_slug, produto_id, campanha_id, conteudo_id, origem, consentimento_contato, pontos) VALUES (?,?,?,?,?,?,?,?,'engajamento',0,?)");
        $id = cg_id('ld'); $ins->execute([$id, $chave, $r['pessoa'], $pagina, $dono, $produto, $r['campanha_id'], $r['conteudo_id'], (int)$r['pts']]);
        if ($ins->rowCount()) {
            $novos++;
            cg_evento('growth.lead.identified', null, 'lead', $id, ['origem' => 'engajamento', 'consentimento' => false, 'pagina_id' => $pagina, 'produto_id' => $produto, 'campanha_id' => $r['campanha_id'], 'conteudo_id' => $r['conteudo_id']],
                "lead.identified:$chave:engajamento", 1, 'growth-intelligence');
        } else {
            // pontos do engajamento acompanham a realidade (descurtir tira ponto); interesse explícito mantém o bônus
            $db->prepare("UPDATE cg_leads SET pontos = ? + IF(origem = 'interesse', " . CG_PONTOS['interesse'] . ", 0) WHERE chave = ?")->execute([(int)$r['pts'], $chave]);
        }
    }
    return $novos;
}

function cg_acao_leads_listar(CgPessoa $p, array $b): array
{
    $pagina = (string)($b['pagina_id'] ?? '') ?: null;
    if ($pagina && !cg_pagina($pagina)) throw new CgErro('Página não encontrada.', 'nao_encontrado', 404);
    if (!cg_pode_ver_leads($p, $pagina, $p->slug)) throw new CgErro('Só a equipe da página vê os leads.', 'sem_permissao', 403);
    $novos = cg_inteligencia_varrer($pagina, $p->slug);
    $filtro = cg_enum($b['estado'] ?? null, ['todos', 'novo', 'contatado', 'convertido', 'descartado'], 'todos', 'estado');
    $sql = "SELECT * FROM cg_leads WHERE " . ($pagina ? 'pagina_id = ?' : 'pagina_id IS NULL AND dono_slug = ?') . ($filtro !== 'todos' ? ' AND estado = ?' : '') . " ORDER BY consentimento_contato DESC, pontos DESC, atualizado_em DESC LIMIT 200";
    $st = cg_db()->prepare($sql); $st->execute($filtro !== 'todos' ? [$pagina ?: $p->slug, $filtro] : [$pagina ?: $p->slug]);
    $leads = array_map(fn($l) => cg_lead_saida($l, $p), $st->fetchAll());
    $resumo = ['total' => count($leads), 'com_consentimento' => count(array_filter($leads, fn($l) => $l['consentimento_contato'])), 'novos_agora' => $novos];
    foreach (['novo', 'contatado', 'convertido', 'descartado'] as $e) $resumo[$e] = count(array_filter($leads, fn($l) => $l['estado'] === $e));
    return ['ok' => true, 'leads' => $leads, 'resumo' => $resumo];
}

function cg_acao_lead_atualizar(CgPessoa $p, array $b): array
{
    $st = cg_db()->prepare("SELECT * FROM cg_leads WHERE lead_id = ?"); $st->execute([(string)($b['lead_id'] ?? '')]); $l = $st->fetch();
    if (!$l || !cg_pode_ver_leads($p, $l['pagina_id'], $l['dono_slug'])) throw new CgErro('Lead não encontrado.', 'nao_encontrado', 404);
    $estado = cg_enum($b['estado'] ?? null, ['novo', 'contatado', 'convertido', 'descartado'], $l['estado'], 'estado');
    if ($estado === 'contatado' && !$l['consentimento_contato']) throw new CgErro('Essa pessoa não autorizou contato. Só quem clicou em "Tenho interesse" pode ser contatado.', 'sem_consentimento', 403);
    cg_db()->prepare("UPDATE cg_leads SET estado = ? WHERE lead_id = ?")->execute([$estado, $l['lead_id']]);
    cg_auditar($p->slug, 'lead_atualizar', 'lead', $l['lead_id'], ['de' => $l['estado'], 'para' => $estado]);
    return ['ok' => true];
}

/** Tendências públicas: hashtags (7 dias × 7 anteriores), conteúdos em alta e produtos com mais interesse. */
function cg_acao_tendencias(CgPessoa $p, array $b): array
{
    $db = cg_db();
    $tags = function (string $de, string $ate) use ($db): array {
        $st = $db->prepare("SELECT texto FROM cg_conteudos WHERE estado = 'publicado' AND visibilidade = 'publico' AND criado_em >= UTC_TIMESTAMP() - INTERVAL $de DAY" . ($ate !== '0' ? " AND criado_em < UTC_TIMESTAMP() - INTERVAL $ate DAY" : '') . " AND texto LIKE '%#%' LIMIT 5000");
        $st->execute(); $n = [];
        foreach ($st->fetchAll(PDO::FETCH_COLUMN) as $t) {
            preg_match_all('/#([\p{L}\p{N}_]{2,40})/u', (string)$t, $mm);
            foreach (array_unique(array_map(fn($x) => mb_strtolower($x), $mm[1])) as $h) $n[$h] = ($n[$h] ?? 0) + 1;
        }
        return $n;
    };
    $agora = $tags('7', '0'); $antes = $tags('14', '7'); $lista = [];
    foreach ($agora as $h => $q) $lista[] = ['hashtag' => '#' . $h, 'publicacoes' => $q, 'semana_anterior' => $antes[$h] ?? 0, 'variacao' => $q - ($antes[$h] ?? 0)];
    usort($lista, fn($a, $b) => [$b['publicacoes'], $b['variacao']] <=> [$a['publicacoes'], $a['variacao']]);
    $alta = $db->query("SELECT c.*, (SELECT COUNT(*) FROM cg_curtidas k WHERE k.conteudo_id = c.conteudo_id) + 2 * (SELECT COUNT(*) FROM cg_comentarios m WHERE m.conteudo_id = c.conteudo_id AND m.estado = 'publicado') eng
                        FROM cg_conteudos c WHERE c.estado = 'publicado' AND c.visibilidade = 'publico' AND c.destino <> 'grupo' AND c.criado_em >= UTC_TIMESTAMP() - INTERVAL 7 DAY ORDER BY eng DESC, c.criado_em DESC LIMIT 30")->fetchAll();
    $bloq = cg_bloqueados_com($p->slug);
    $alta = array_values(array_filter($alta, fn($c) => $c['eng'] > 0 && !in_array($c['autor_slug'], $bloq, true) && cg_pode_ver($c, $p)));
    $prod = $db->query("SELECT produto_id, COUNT(*) n FROM cg_leads WHERE origem = 'interesse' AND produto_id IS NOT NULL AND criado_em >= UTC_TIMESTAMP() - INTERVAL 30 DAY GROUP BY produto_id ORDER BY n DESC LIMIT 10")->fetchAll();
    $prod = array_values(array_filter(array_map(function ($r) { $m = cg_mart_produto($r['produto_id']); return $m ? $m + ['interessados' => (int)$r['n']] : null; }, $prod)));
    return ['ok' => true, 'hashtags' => array_slice($lista, 0, 15), 'em_alta' => array_map(fn($c) => cg_saida_conteudo($c, $p) + ['engajamento' => (int)$c['eng']], array_slice($alta, 0, 8)), 'produtos_procurados' => $prod, 'calculado_em' => cg_agora()];
}

/** Insights de uma página (só a equipe): seguidores, alcance de engajamento, melhores horários, leads e produtos. */
function cg_acao_insights_pagina(CgPessoa $p, array $b): array
{
    $pg = cg_pagina((string)($b['pagina_id'] ?? '')); if (!$pg) throw new CgErro('Página não encontrada.', 'nao_encontrado', 404);
    if (!cg_pode_ver_leads($p, $pg['pagina_id'], $pg['dono_slug'])) throw new CgErro('Só a equipe da página vê os insights.', 'sem_permissao', 403);
    $db = cg_db(); $id = $pg['pagina_id'];
    $n = function (string $sql, array $a = []) use ($db) { $s = $db->prepare($sql); $s->execute($a); return (int)$s->fetchColumn(); };
    $seg = ['total' => $n("SELECT COUNT(*) FROM cg_seguidores WHERE alvo_tipo = 'pagina' AND alvo_id = ?", [$id]),
            'novos_7d' => $n("SELECT COUNT(*) FROM cg_seguidores WHERE alvo_tipo = 'pagina' AND alvo_id = ? AND criado_em >= UTC_TIMESTAMP() - INTERVAL 7 DAY", [$id]),
            'novos_30d' => $n("SELECT COUNT(*) FROM cg_seguidores WHERE alvo_tipo = 'pagina' AND alvo_id = ? AND criado_em >= UTC_TIMESTAMP() - INTERVAL 30 DAY", [$id])];
    $posts = $db->prepare("SELECT c.conteudo_id, c.tipo, LEFT(c.texto, 120) texto, c.criado_em,
              (SELECT COUNT(*) FROM cg_curtidas k WHERE k.conteudo_id = c.conteudo_id) curtidas,
              (SELECT COUNT(*) FROM cg_comentarios m WHERE m.conteudo_id = c.conteudo_id AND m.estado = 'publicado') comentarios,
              (SELECT COUNT(*) FROM cg_conteudos s WHERE s.compartilha_origem = 'cg' AND s.compartilha_id = c.conteudo_id AND s.estado = 'publicado') compartilhamentos
              FROM cg_conteudos c WHERE c.pagina_id = ? AND c.estado = 'publicado' AND c.criado_em >= UTC_TIMESTAMP() - INTERVAL 30 DAY ORDER BY c.criado_em DESC LIMIT 200");
    $posts->execute([$id]); $posts = $posts->fetchAll();
    foreach ($posts as &$x) { $x['engajamento'] = (int)$x['curtidas'] + 2 * (int)$x['comentarios'] + 3 * (int)$x['compartilhamentos']; } unset($x);
    $totalEng = array_sum(array_column($posts, 'engajamento'));
    usort($posts, fn($a, $b) => $b['engajamento'] <=> $a['engajamento']);
    // melhores horários: quando o público da página interage (horário de Brasília, UTC−3)
    $hor = $db->prepare("SELECT HOUR(x.criado_em - INTERVAL 3 HOUR) h, COUNT(*) n FROM (
              SELECT k.criado_em FROM cg_curtidas k JOIN cg_conteudos c ON c.conteudo_id = k.conteudo_id WHERE c.pagina_id = ?
              UNION ALL SELECT m.criado_em FROM cg_comentarios m JOIN cg_conteudos c ON c.conteudo_id = m.conteudo_id WHERE c.pagina_id = ? AND m.estado = 'publicado') x
              WHERE x.criado_em >= UTC_TIMESTAMP() - INTERVAL 30 DAY GROUP BY h ORDER BY n DESC LIMIT 3");
    $hor->execute([$id, $id]);
    cg_inteligencia_varrer($id, $pg['dono_slug']);
    $leads = $db->prepare("SELECT estado, consentimento_contato c, COUNT(*) n FROM cg_leads WHERE pagina_id = ? GROUP BY estado, consentimento_contato"); $leads->execute([$id]);
    $lr = ['total' => 0, 'com_consentimento' => 0, 'convertidos' => 0];
    foreach ($leads->fetchAll() as $r) { $lr['total'] += $r['n']; if ($r['c']) $lr['com_consentimento'] += $r['n']; if ($r['estado'] === 'convertido') $lr['convertidos'] += $r['n']; }
    $dicas = [];
    if (!$posts) $dicas[] = 'A página não publicou nos últimos 30 dias. Uma publicação por semana mantém os seguidores por perto.';
    if ($posts && $totalEng === 0) $dicas[] = 'As publicações ainda não tiveram interação. Vitrines com foto e preço costumam engajar mais que texto puro.';
    $melhores = $hor->fetchAll();
    if ($melhores) $dicas[] = 'Seu público mais interage por volta das ' . str_pad((string)$melhores[0]['h'], 2, '0', STR_PAD_LEFT) . 'h (horário de Brasília).';
    if ($lr['com_consentimento'] > 0) $dicas[] = $lr['com_consentimento'] . ' pessoa(s) pediram contato: responda pelos Leads.';
    return ['ok' => true, 'pagina' => cg_saida_pagina($pg), 'seguidores' => $seg,
            'publicacoes_30d' => count($posts), 'engajamento_30d' => $totalEng, 'engajamento_medio' => $posts ? round($totalEng / count($posts), 1) : 0,
            'top' => array_slice(array_map(fn($x) => ['conteudo_id' => $x['conteudo_id'], 'tipo' => $x['tipo'], 'texto' => $x['texto'], 'curtidas' => (int)$x['curtidas'], 'comentarios' => (int)$x['comentarios'], 'compartilhamentos' => (int)$x['compartilhamentos'], 'engajamento' => $x['engajamento']], $posts), 0, 5),
            'melhores_horarios' => array_map(fn($r) => ['hora' => (int)$r['h'], 'interacoes' => (int)$r['n']], $melhores), 'leads' => $lr, 'dicas' => $dicas, 'calculado_em' => cg_agora()];
}
