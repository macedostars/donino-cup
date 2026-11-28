<?php
declare(strict_types=1);

/**
 * COMMUNITY CORE (Fase 1) — ações `cg_*`.
 * Páginas empresariais/creator, grupos e comunidades temáticas, seguidores, conteúdo novo (texto, imagem, galeria, vídeo,
 * evento, vitrine do Mart, compartilhamento), curtidas/comentários do conteúdo novo, feed inteligente que une o conteúdo
 * ORIGINAL (tabela publicacoes, só leitura) ao novo, busca, eventos, patrocínio com aprovação, notificações unificadas,
 * denúncias e moderação. Toda regra de visibilidade é aplicada aqui, no servidor.
 */

/* ===================== utilidades de permissão ===================== */

function cg_pagina(string $idOuSlug): ?array
{
    $st = cg_db()->prepare("SELECT * FROM cg_paginas WHERE (pagina_id = ? OR slug = ?) AND estado <> 'removida'");
    $st->execute([$idOuSlug, $idOuSlug]); $r = $st->fetch();
    return $r ?: null;
}

function cg_papel_pagina(string $paginaId, string $slug): ?string
{
    $st = cg_db()->prepare("SELECT papel FROM cg_pagina_membros WHERE pagina_id = ? AND pessoa_slug = ?");
    $st->execute([$paginaId, $slug]); $r = $st->fetchColumn();
    return $r === false ? null : (string)$r;
}

function cg_grupo(string $idOuSlug): ?array
{
    $st = cg_db()->prepare("SELECT * FROM cg_grupos WHERE (grupo_id = ? OR slug = ?) AND estado <> 'removido'");
    $st->execute([$idOuSlug, $idOuSlug]); $r = $st->fetch();
    return $r ?: null;
}

function cg_membro_grupo(string $grupoId, string $slug): ?array
{
    $st = cg_db()->prepare("SELECT papel, estado FROM cg_grupo_membros WHERE grupo_id = ? AND pessoa_slug = ?");
    $st->execute([$grupoId, $slug]); $r = $st->fetch();
    return $r ?: null;
}

function cg_ativo_no_grupo(string $grupoId, string $slug): bool
{
    $m = cg_membro_grupo($grupoId, $slug);
    return $m !== null && $m['estado'] === 'ativo';
}

function cg_segue(string $seguidor, string $tipo, string $alvo): bool
{
    $st = cg_db()->prepare("SELECT 1 FROM cg_seguidores WHERE seguidor_slug = ? AND alvo_tipo = ? AND alvo_id = ?");
    $st->execute([$seguidor, $tipo, $alvo]);
    return (bool)$st->fetchColumn();
}

/** pode ver este conteúdo novo? (regra única, usada no feed, na leitura, no compartilhar, no comentar e no curtir) */
function cg_pode_ver(array $c, CgPessoa $p): bool
{
    if ($c['estado'] === 'removido') return $p->admin;
    if ($c['estado'] === 'em_moderacao' && $c['autor_slug'] !== $p->slug && !$p->admin) return false;
    if ($c['autor_slug'] === $p->slug || $p->admin) return true;
    if (in_array($c['autor_slug'], cg_bloqueados_com($p->slug), true)) return false;
    if ($c['destino'] === 'grupo') {
        $g = cg_grupo((string)$c['destino_id']);
        if (!$g || $g['estado'] !== 'ativo') return false;
        return $g['privacidade'] === 'publico' || cg_ativo_no_grupo($g['grupo_id'], $p->slug);
    }
    switch ($c['visibilidade']) {
        case 'publico': return true;
        case 'seguidores': return cg_segue($p->slug, 'pessoa', $c['autor_slug']) || in_array($p->slug, cg_amigos($c['autor_slug']), true);
        case 'amigos': return in_array($p->slug, cg_amigos($c['autor_slug']), true);
        default: return false;
    }
}

function cg_conteudo(string $id): ?array
{
    $st = cg_db()->prepare("SELECT * FROM cg_conteudos WHERE conteudo_id = ?");
    $st->execute([$id]); $r = $st->fetch();
    return $r ?: null;
}

function cg_original(string $publicacaoId): ?array
{
    $st = cg_db()->prepare("SELECT * FROM publicacoes WHERE publicacao_id = ? AND (expira_em IS NULL OR expira_em > NOW())");
    $st->execute([$publicacaoId]); $r = $st->fetch();
    return $r ?: null;
}

/** a publicação ORIGINAL segue a regra original: só o autor e os amigos dele a veem */
function cg_pode_ver_original(array $o, CgPessoa $p): bool
{
    if ($o['autor_slug'] === $p->slug) return true;
    if (in_array($o['autor_slug'], cg_bloqueados_com($p->slug), true)) return false;
    return in_array($p->slug, cg_amigos($o['autor_slug']), true);
}

/* ===================== saída (o que a tela recebe) ===================== */

function cg_saida_pagina(array $pg, ?CgPessoa $p = null): array
{
    $db = cg_db();
    $n = $db->prepare("SELECT COUNT(*) FROM cg_seguidores WHERE alvo_tipo = 'pagina' AND alvo_id = ?"); $n->execute([$pg['pagina_id']]);
    $r = ['pagina_id' => $pg['pagina_id'], 'slug' => $pg['slug'], 'nome' => $pg['nome'], 'tipo' => $pg['tipo'], 'categoria' => $pg['categoria'],
          'descricao' => $pg['descricao'], 'site' => $pg['site'], 'avatar_url' => $pg['avatar_url'], 'capa_url' => $pg['capa_url'],
          'verificada' => (bool)$pg['verificada'], 'estado' => $pg['estado'], 'seguidores' => (int)$n->fetchColumn(), 'criado_em' => $pg['criado_em']];
    if ($p) { $r['eu_sigo'] = cg_segue($p->slug, 'pagina', $pg['pagina_id']); $r['meu_papel'] = cg_papel_pagina($pg['pagina_id'], $p->slug); }
    return $r;
}

function cg_saida_grupo(array $g, ?CgPessoa $p = null): array
{
    $n = cg_db()->prepare("SELECT COUNT(*) FROM cg_grupo_membros WHERE grupo_id = ? AND estado = 'ativo'"); $n->execute([$g['grupo_id']]);
    $r = ['grupo_id' => $g['grupo_id'], 'slug' => $g['slug'], 'nome' => $g['nome'], 'descricao' => $g['descricao'], 'tema' => $g['tema'],
          'privacidade' => $g['privacidade'], 'membros' => (int)$n->fetchColumn(), 'estado' => $g['estado'], 'criado_em' => $g['criado_em']];
    if ($p) { $m = cg_membro_grupo($g['grupo_id'], $p->slug); $r['meu_papel'] = $m['papel'] ?? null; $r['minha_situacao'] = $m['estado'] ?? null; }
    return $r;
}

function cg_saida_conteudo(array $c, CgPessoa $p, int $profundidade = 0): array
{
    $db = cg_db();
    $cur = $db->prepare("SELECT COUNT(*) total, SUM(pessoa_slug = ?) minha FROM cg_curtidas WHERE conteudo_id = ?"); $cur->execute([$p->slug, $c['conteudo_id']]); $k = $cur->fetch();
    $com = $db->prepare("SELECT COUNT(*) FROM cg_comentarios WHERE conteudo_id = ? AND estado = 'publicado'"); $com->execute([$c['conteudo_id']]);
    $sha = $db->prepare("SELECT COUNT(*) FROM cg_conteudos WHERE compartilha_origem = 'cg' AND compartilha_id = ? AND estado = 'publicado'"); $sha->execute([$c['conteudo_id']]);
    $item = ['origem' => 'cg', 'id' => $c['conteudo_id'], 'tipo' => $c['tipo'], 'texto' => $c['texto'],
             'midias' => json_decode((string)($c['midias'] ?? '[]'), true) ?: [], 'autor' => cg_pessoa_publica($c['autor_slug']),
             'destino' => $c['destino'], 'visibilidade' => $c['visibilidade'], 'estado' => $c['estado'],
             'patrocinado' => $c['patrocinio'] === 'aprovado', 'patrocinio' => $c['patrocinio'], 'campanha_id' => $c['campanha_id'],
             'curtidas' => (int)$k['total'], 'eu_curti' => (bool)$k['minha'], 'comentarios' => (int)$com->fetchColumn(), 'compartilhamentos' => (int)$sha->fetchColumn(),
             'criado_em' => $c['criado_em'], 'pode_apagar' => cg_pode_apagar($c, $p)];
    if (!empty($c['pagina_id'])) { $pg = cg_pagina($c['pagina_id']); $item['pagina'] = $pg ? ['pagina_id' => $pg['pagina_id'], 'slug' => $pg['slug'], 'nome' => $pg['nome'], 'verificada' => (bool)$pg['verificada'], 'avatar_url' => $pg['avatar_url']] : null; }
    if ($c['destino'] === 'grupo') { $g = cg_grupo((string)$c['destino_id']); $item['grupo'] = $g ? ['grupo_id' => $g['grupo_id'], 'slug' => $g['slug'], 'nome' => $g['nome']] : null; }
    $ids = json_decode((string)($c['produto_ids'] ?? '[]'), true) ?: [];
    if ($ids) { $item['produtos'] = []; foreach ($ids as $pid) { $prod = cg_mart_produto((string)$pid); $item['produtos'][] = $prod ?: ['produto_id' => (string)$pid, 'indisponivel' => true]; } }
    if ($c['tipo'] === 'evento') {
        $ev = $db->prepare("SELECT * FROM cg_eventos_agenda WHERE conteudo_id = ?"); $ev->execute([$c['conteudo_id']]); $e = $ev->fetch();
        if ($e) {
            $pr = $db->prepare("SELECT resposta, COUNT(*) n FROM cg_eventos_presencas WHERE conteudo_id = ? GROUP BY resposta"); $pr->execute([$c['conteudo_id']]);
            $cont = ['vou' => 0, 'talvez' => 0, 'nao' => 0]; foreach ($pr->fetchAll() as $l) $cont[$l['resposta']] = (int)$l['n'];
            $mi = $db->prepare("SELECT resposta FROM cg_eventos_presencas WHERE conteudo_id = ? AND pessoa_slug = ?"); $mi->execute([$c['conteudo_id'], $p->slug]);
            $item['evento'] = ['titulo' => $e['titulo'], 'inicio' => $e['inicio'], 'fim' => $e['fim'], 'local' => $e['local_texto'], 'link' => $e['link'],
                               'pago' => (bool)$e['pago'], 'presencas' => $cont, 'minha_resposta' => $mi->fetchColumn() ?: null];
        }
    }
    if ($c['tipo'] === 'compartilhamento' && $profundidade === 0) {
        $item['compartilhado'] = null;
        if ($c['compartilha_origem'] === 'cg') { $o = cg_conteudo((string)$c['compartilha_id']); if ($o && cg_pode_ver($o, $p)) $item['compartilhado'] = cg_saida_conteudo($o, $p, 1); }
        elseif ($c['compartilha_origem'] === 'original') { $o = cg_original((string)$c['compartilha_id']); if ($o && cg_pode_ver_original($o, $p)) $item['compartilhado'] = cg_saida_original($o, $p); }
        if ($item['compartilhado'] === null) $item['compartilhado'] = ['indisponivel' => true, 'aviso' => 'Este conteúdo não está mais disponível para você.'];
    }
    return $item;
}

function cg_saida_original(array $o, CgPessoa $p): array
{
    $db = cg_db();
    $cur = $db->prepare("SELECT COUNT(*) total, SUM(autor_slug = ?) minha FROM curtidas WHERE publicacao_id = ?"); $cur->execute([$p->slug, $o['publicacao_id']]); $k = $cur->fetch();
    $com = $db->prepare("SELECT COUNT(*) FROM comentarios WHERE publicacao_id = ?"); $com->execute([$o['publicacao_id']]);
    $midia = $o['midia_url'] ? [['url' => $o['midia_url'], 'tipo' => preg_match('/\.(mp4|webm|mov)$/i', $o['midia_url']) ? 'video' : 'imagem', 'origem' => 'enviada']] : [];
    return ['origem' => 'original', 'id' => $o['publicacao_id'], 'tipo' => $o['tipo'] === 'story' ? 'historia' : ($midia ? 'imagem' : 'texto'),
            'texto' => $o['texto'], 'midias' => $midia, 'autor' => cg_pessoa_publica($o['autor_slug']), 'destino' => 'perfil', 'visibilidade' => 'amigos',
            'curtidas' => (int)$k['total'], 'eu_curti' => (bool)$k['minha'], 'comentarios' => (int)$com->fetchColumn(), 'compartilhamentos' => 0,
            // últimos comentários (só leitura da tabela original; criar continua pela ação original comentario_criar)
            'lista_comentarios' => (function () use ($db, $o, $p) { $s = $db->prepare("SELECT id, autor_slug, texto, criado_em FROM comentarios WHERE publicacao_id = ? ORDER BY criado_em ASC, id ASC LIMIT 50"); $s->execute([$o['publicacao_id']]);
                $bloq = cg_bloqueados_com($p->slug);
                return array_values(array_map(fn($c) => ['id' => (string)$c['id'], 'autor' => cg_pessoa_publica($c['autor_slug']), 'texto' => $c['texto'], 'criado_em' => $c['criado_em']],
                    array_filter($s->fetchAll(), fn($c) => !in_array($c['autor_slug'], $bloq, true)))); })(),
            'criado_em' => $o['criado_em'], 'expira_em' => $o['expira_em'], 'patrocinado' => false,
            // interações em publicação original usam as ações ORIGINAIS (curtida_alternar, comentario_criar…)
            'acoes_originais' => true];
}

function cg_pode_apagar(array $c, CgPessoa $p): bool
{
    if ($p->admin || $c['autor_slug'] === $p->slug) return true;
    if (!empty($c['pagina_id']) && in_array(cg_papel_pagina($c['pagina_id'], $p->slug), ['dono', 'admin'], true)) return true;
    if ($c['destino'] === 'grupo') { $m = cg_membro_grupo((string)$c['destino_id'], $p->slug); if ($m && $m['estado'] === 'ativo' && in_array($m['papel'], ['dono', 'moderador'], true)) return true; }
    return false;
}

/* ===================== PERFIS E SEGUIDORES ===================== */

function cg_acao_perfil_ver(CgPessoa $p, array $b): array
{
    $slug = (string)($b['slug'] ?? $p->slug);
    if (!cg_existe_pessoa($slug)) throw new CgErro('Pessoa não encontrada.', 'nao_encontrado', 404);
    if ($slug !== $p->slug && in_array($slug, cg_bloqueados_com($p->slug), true)) throw new CgErro('Pessoa não encontrada.', 'nao_encontrado', 404);
    $db = cg_db();
    $q = fn(string $sql, array $a) => (function () use ($db, $sql, $a) { $s = $db->prepare($sql); $s->execute($a); return (int)$s->fetchColumn(); })();
    $amigos = cg_amigos($slug);
    $paginas = $db->prepare("SELECT p.* FROM cg_paginas p JOIN cg_pagina_membros m ON m.pagina_id = p.pagina_id WHERE m.pessoa_slug = ? AND p.estado = 'ativa'");
    $paginas->execute([$slug]);
    return ['ok' => true, 'perfil' => cg_pessoa_publica($slug) + [
        'seguidores' => $q("SELECT COUNT(*) FROM cg_seguidores WHERE alvo_tipo = 'pessoa' AND alvo_id = ?", [$slug]),
        'seguindo' => $q("SELECT COUNT(*) FROM cg_seguidores WHERE seguidor_slug = ?", [$slug]),
        'amigos' => count($amigos),
        'publicacoes' => $q("SELECT COUNT(*) FROM cg_conteudos WHERE autor_slug = ? AND estado = 'publicado'", [$slug]) + $q("SELECT COUNT(*) FROM publicacoes WHERE autor_slug = ?", [$slug]),
        'eu_sigo' => $slug !== $p->slug && cg_segue($p->slug, 'pessoa', $slug),
        'somos_amigos' => in_array($p->slug, $amigos, true), 'sou_eu' => $slug === $p->slug,
        'paginas' => array_map(fn($pg) => cg_saida_pagina($pg), $paginas->fetchAll()),
    ]];
}

function cg_acao_seguir(CgPessoa $p, array $b): array
{
    $tipo = cg_enum($b['alvo_tipo'] ?? null, ['pessoa', 'pagina'], 'pessoa', 'alvo_tipo');
    $alvo = (string)($b['alvo_id'] ?? '');
    cg_limite($p, 'seguir');
    if ($tipo === 'pessoa') {
        if ($alvo === $p->slug) throw new CgErro('Você não pode seguir você mesmo.', 'invalido');
        if (!cg_existe_pessoa($alvo) || in_array($alvo, cg_bloqueados_com($p->slug), true)) throw new CgErro('Pessoa não encontrada.', 'nao_encontrado', 404);
    } else {
        $pg = cg_pagina($alvo); if (!$pg || $pg['estado'] !== 'ativa') throw new CgErro('Página não encontrada.', 'nao_encontrado', 404); $alvo = $pg['pagina_id'];
    }
    $st = cg_db()->prepare("INSERT IGNORE INTO cg_seguidores (seguidor_slug, alvo_tipo, alvo_id) VALUES (?,?,?)");
    $st->execute([$p->slug, $tipo, $alvo]);
    if ($st->rowCount() > 0) {
        if ($tipo === 'pessoa') cg_notificar($alvo, 'novo_seguidor', $p->slug, 'pessoa', $p->slug);
        else foreach (cg_db()->query("SELECT pessoa_slug FROM cg_pagina_membros WHERE pagina_id = " . cg_db()->quote($alvo) . " AND papel IN ('dono','admin')")->fetchAll() as $m) cg_notificar($m['pessoa_slug'], 'novo_seguidor_pagina', $p->slug, 'pagina', $alvo);
        cg_evento('community.follow.created', $p->slug, $tipo, $alvo, ['alvo_tipo' => $tipo, 'alvo_id' => $alvo], "follow:{$p->slug}:{$tipo}:{$alvo}:" . gmdate('YmdHis'));
    }
    return ['ok' => true, 'seguindo' => true];
}

function cg_acao_deixar_de_seguir(CgPessoa $p, array $b): array
{
    $tipo = cg_enum($b['alvo_tipo'] ?? null, ['pessoa', 'pagina'], 'pessoa', 'alvo_tipo');
    $alvo = (string)($b['alvo_id'] ?? '');
    if ($tipo === 'pagina' && ($pg = cg_pagina($alvo))) $alvo = $pg['pagina_id'];
    cg_db()->prepare("DELETE FROM cg_seguidores WHERE seguidor_slug = ? AND alvo_tipo = ? AND alvo_id = ?")->execute([$p->slug, $tipo, $alvo]);
    return ['ok' => true, 'seguindo' => false];
}

function cg_acao_seguidores_listar(CgPessoa $p, array $b): array
{
    $tipo = cg_enum($b['alvo_tipo'] ?? null, ['pessoa', 'pagina'], 'pessoa', 'alvo_tipo');
    $alvo = (string)($b['alvo_id'] ?? $p->slug);
    if ($tipo === 'pagina' && ($pg = cg_pagina($alvo))) $alvo = $pg['pagina_id'];
    $bloq = cg_bloqueados_com($p->slug);
    $st = cg_db()->prepare("SELECT seguidor_slug FROM cg_seguidores WHERE alvo_tipo = ? AND alvo_id = ? ORDER BY criado_em DESC LIMIT 200");
    $st->execute([$tipo, $alvo]);
    $lista = array_values(array_filter(array_column($st->fetchAll(), 'seguidor_slug'), fn($s) => !in_array($s, $bloq, true) && cg_existe_pessoa($s)));
    return ['ok' => true, 'seguidores' => array_map('cg_pessoa_publica', $lista)];
}

/* ===================== PÁGINAS (empresa, creator, marca) ===================== */

function cg_acao_pagina_criar(CgPessoa $p, array $b): array
{
    cg_limite($p, 'pagina_criar');
    $nome = cg_texto($b['nome'] ?? null, 120, true, 'nome');
    $tipo = cg_enum($b['tipo'] ?? null, ['empresa', 'creator', 'marca', 'instituicao'], 'empresa', 'tipo');
    $site = cg_texto($b['site'] ?? null, 255, false, 'site');
    if ($site !== null && (stripos($site, 'https://') !== 0 || !filter_var($site, FILTER_VALIDATE_URL))) throw new CgErro('O site precisa começar com https://', 'site_invalido');
    $db = cg_db();
    $base = cg_slugify((string)($b['slug'] ?? $nome)); $slug = $base; $i = 1;
    while (true) { $s = $db->prepare("SELECT 1 FROM cg_paginas WHERE slug = ?"); $s->execute([$slug]); if (!$s->fetchColumn()) break; $slug = $base . '-' . (++$i); }
    $id = cg_id('pg');
    $db->beginTransaction();
    try {
        $db->prepare("INSERT INTO cg_paginas (pagina_id, slug, nome, tipo, categoria, descricao, site, dono_slug) VALUES (?,?,?,?,?,?,?,?)")
           ->execute([$id, $slug, $nome, $tipo, cg_texto($b['categoria'] ?? null, 60, false, 'categoria'), cg_texto($b['descricao'] ?? null, 2000, false, 'descrição'), $site, $p->slug]);
        $db->prepare("INSERT INTO cg_pagina_membros (pagina_id, pessoa_slug, papel) VALUES (?,?, 'dono')")->execute([$id, $p->slug]);
        foreach (['avatar' => 'avatar_url', 'capa' => 'capa_url'] as $campo => $coluna) {
            if (!empty($b[$campo])) { $m = cg_salvar_midia((string)$b[$campo]); if ($m['tipo'] !== 'imagem') throw new CgErro('Avatar e capa precisam ser imagens.', 'midia_tipo'); $db->prepare("UPDATE cg_paginas SET {$coluna} = ? WHERE pagina_id = ?")->execute([$m['url'], $id]); }
        }
        cg_evento('community.page.created', $p->slug, 'pagina', $id, ['tipo' => $tipo, 'slug' => $slug], "page.created:{$id}");
        cg_auditar($p->slug, 'pagina_criar', 'pagina', $id, ['nome' => $nome, 'tipo' => $tipo]);
        $db->commit();
    } catch (\Throwable $e) { $db->rollBack(); throw $e; }
    return ['ok' => true, 'pagina' => cg_saida_pagina(cg_pagina($id), $p)];
}

function cg_exigir_papel_pagina(array $pg, CgPessoa $p, array $papeis): void
{
    if ($p->admin) return;
    if (!in_array(cg_papel_pagina($pg['pagina_id'], $p->slug), $papeis, true)) throw new CgErro('Você não tem permissão nesta página.', 'sem_permissao', 403);
}

function cg_acao_pagina_editar(CgPessoa $p, array $b): array
{
    $pg = cg_pagina((string)($b['pagina'] ?? '')); if (!$pg) throw new CgErro('Página não encontrada.', 'nao_encontrado', 404);
    cg_exigir_papel_pagina($pg, $p, ['dono', 'admin']);
    $sets = []; $vals = [];
    foreach (['nome' => 120, 'categoria' => 60, 'descricao' => 2000] as $campo => $max) if (array_key_exists($campo, $b)) { $sets[] = "{$campo} = ?"; $vals[] = cg_texto($b[$campo], $max, $campo === 'nome', $campo); }
    if (array_key_exists('site', $b)) { $site = cg_texto($b['site'], 255, false, 'site'); if ($site !== null && (stripos($site, 'https://') !== 0 || !filter_var($site, FILTER_VALIDATE_URL))) throw new CgErro('O site precisa começar com https://', 'site_invalido'); $sets[] = 'site = ?'; $vals[] = $site; }
    foreach (['avatar' => 'avatar_url', 'capa' => 'capa_url'] as $campo => $coluna) if (!empty($b[$campo])) { $m = cg_salvar_midia((string)$b[$campo]); if ($m['tipo'] !== 'imagem') throw new CgErro('Avatar e capa precisam ser imagens.', 'midia_tipo'); $sets[] = "{$coluna} = ?"; $vals[] = $m['url']; }
    if ($sets) { $vals[] = $pg['pagina_id']; cg_db()->prepare("UPDATE cg_paginas SET " . implode(', ', $sets) . " WHERE pagina_id = ?")->execute($vals); cg_auditar($p->slug, 'pagina_editar', 'pagina', $pg['pagina_id']); }
    return ['ok' => true, 'pagina' => cg_saida_pagina(cg_pagina($pg['pagina_id']), $p)];
}

function cg_acao_pagina_ver(CgPessoa $p, array $b): array
{
    $pg = cg_pagina((string)($b['pagina'] ?? '')); if (!$pg || ($pg['estado'] !== 'ativa' && !$p->admin)) throw new CgErro('Página não encontrada.', 'nao_encontrado', 404);
    $st = cg_db()->prepare("SELECT * FROM cg_conteudos WHERE pagina_id = ? AND estado = 'publicado' ORDER BY criado_em DESC LIMIT 30");
    $st->execute([$pg['pagina_id']]);
    $posts = []; foreach ($st->fetchAll() as $c) if (cg_pode_ver($c, $p)) $posts[] = cg_saida_conteudo($c, $p);
    $eq = cg_db()->prepare("SELECT pessoa_slug, papel FROM cg_pagina_membros WHERE pagina_id = ?"); $eq->execute([$pg['pagina_id']]);
    $saida = cg_saida_pagina($pg, $p);
    if ($saida['meu_papel'] || $p->admin) $saida['equipe'] = array_map(fn($m) => cg_pessoa_publica($m['pessoa_slug']) + ['papel' => $m['papel']], $eq->fetchAll());
    return ['ok' => true, 'pagina' => $saida, 'publicacoes' => $posts];
}

function cg_acao_paginas_listar(CgPessoa $p, array $b): array
{
    $db = cg_db();
    if (!empty($b['minhas'])) {
        $st = $db->prepare("SELECT p.* FROM cg_paginas p JOIN cg_pagina_membros m ON m.pagina_id = p.pagina_id WHERE m.pessoa_slug = ? AND p.estado <> 'removida' ORDER BY p.nome");
        $st->execute([$p->slug]);
    } else {
        $tipo = isset($b['tipo']) ? cg_enum($b['tipo'], ['empresa', 'creator', 'marca', 'instituicao'], 'empresa', 'tipo') : null;
        $st = $db->prepare("SELECT * FROM cg_paginas WHERE estado = 'ativa'" . ($tipo ? " AND tipo = ?" : '') . " ORDER BY verificada DESC, criado_em DESC LIMIT 60");
        $st->execute($tipo ? [$tipo] : []);
    }
    return ['ok' => true, 'paginas' => array_map(fn($pg) => cg_saida_pagina($pg, $p), $st->fetchAll())];
}

function cg_acao_pagina_equipe(CgPessoa $p, array $b): array
{
    $pg = cg_pagina((string)($b['pagina'] ?? '')); if (!$pg) throw new CgErro('Página não encontrada.', 'nao_encontrado', 404);
    cg_exigir_papel_pagina($pg, $p, ['dono']);
    $pessoa = (string)($b['pessoa'] ?? ''); if (!cg_existe_pessoa($pessoa)) throw new CgErro('Pessoa não encontrada.', 'nao_encontrado', 404);
    if ($pessoa === $pg['dono_slug']) throw new CgErro('O papel do dono não muda por aqui.', 'invalido');
    $papel = (string)($b['papel'] ?? '');
    if ($papel === 'remover') cg_db()->prepare("DELETE FROM cg_pagina_membros WHERE pagina_id = ? AND pessoa_slug = ?")->execute([$pg['pagina_id'], $pessoa]);
    else { $papel = cg_enum($papel, ['admin', 'editor'], 'editor', 'papel'); cg_db()->prepare("INSERT INTO cg_pagina_membros (pagina_id, pessoa_slug, papel) VALUES (?,?,?) ON DUPLICATE KEY UPDATE papel = VALUES(papel)")->execute([$pg['pagina_id'], $pessoa, $papel]); cg_notificar($pessoa, 'equipe_pagina', $p->slug, 'pagina', $pg['pagina_id']); }
    cg_auditar($p->slug, 'pagina_equipe', 'pagina', $pg['pagina_id'], ['pessoa' => $pessoa, 'papel' => $papel]);
    return cg_acao_pagina_ver($p, ['pagina' => $pg['pagina_id']]);
}

function cg_acao_pagina_verificar(CgPessoa $p, array $b): array
{
    if (!$p->admin) throw new CgErro('Só a administração verifica páginas.', 'sem_permissao', 403);
    $pg = cg_pagina((string)($b['pagina'] ?? '')); if (!$pg) throw new CgErro('Página não encontrada.', 'nao_encontrado', 404);
    $v = !empty($b['verificada']) ? 1 : 0;
    cg_db()->prepare("UPDATE cg_paginas SET verificada = ? WHERE pagina_id = ?")->execute([$v, $pg['pagina_id']]);
    cg_auditar($p->slug, 'pagina_verificar', 'pagina', $pg['pagina_id'], ['verificada' => (bool)$v]);
    if ($v) cg_notificar($pg['dono_slug'], 'pagina_verificada', $p->slug, 'pagina', $pg['pagina_id']);
    return ['ok' => true, 'pagina' => cg_saida_pagina(cg_pagina($pg['pagina_id']), $p)];
}

/* ===================== GRUPOS E COMUNIDADES TEMÁTICAS ===================== */

function cg_acao_grupo_criar(CgPessoa $p, array $b): array
{
    cg_limite($p, 'grupo_criar');
    $nome = cg_texto($b['nome'] ?? null, 120, true, 'nome');
    $priv = cg_enum($b['privacidade'] ?? null, ['publico', 'privado'], 'publico', 'privacidade');
    $db = cg_db(); $base = cg_slugify($nome); $slug = $base; $i = 1;
    while (true) { $s = $db->prepare("SELECT 1 FROM cg_grupos WHERE slug = ?"); $s->execute([$slug]); if (!$s->fetchColumn()) break; $slug = $base . '-' . (++$i); }
    $id = cg_id('gr');
    $db->beginTransaction();
    try {
        $db->prepare("INSERT INTO cg_grupos (grupo_id, slug, nome, descricao, tema, privacidade, dono_slug) VALUES (?,?,?,?,?,?,?)")
           ->execute([$id, $slug, $nome, cg_texto($b['descricao'] ?? null, 2000, false, 'descrição'), cg_texto($b['tema'] ?? null, 60, false, 'tema'), $priv, $p->slug]);
        $db->prepare("INSERT INTO cg_grupo_membros (grupo_id, pessoa_slug, papel, estado) VALUES (?,?, 'dono', 'ativo')")->execute([$id, $p->slug]);
        cg_evento('community.group.created', $p->slug, 'grupo', $id, ['privacidade' => $priv, 'tema' => $b['tema'] ?? null], "group.created:{$id}");
        cg_auditar($p->slug, 'grupo_criar', 'grupo', $id, ['nome' => $nome]);
        $db->commit();
    } catch (\Throwable $e) { $db->rollBack(); throw $e; }
    return ['ok' => true, 'grupo' => cg_saida_grupo(cg_grupo($id), $p)];
}

function cg_acao_grupos_listar(CgPessoa $p, array $b): array
{
    $db = cg_db();
    if (!empty($b['meus'])) {
        $st = $db->prepare("SELECT g.* FROM cg_grupos g JOIN cg_grupo_membros m ON m.grupo_id = g.grupo_id WHERE m.pessoa_slug = ? AND m.estado IN ('ativo','pendente') AND g.estado = 'ativo' ORDER BY g.nome");
        $st->execute([$p->slug]);
    } else {
        $tema = cg_texto($b['tema'] ?? null, 60);
        $st = $db->prepare("SELECT * FROM cg_grupos WHERE estado = 'ativo'" . ($tema ? " AND tema = ?" : '') . " ORDER BY criado_em DESC LIMIT 60");
        $st->execute($tema ? [$tema] : []);
    }
    $temas = $db->query("SELECT tema, COUNT(*) n FROM cg_grupos WHERE estado = 'ativo' AND tema IS NOT NULL GROUP BY tema ORDER BY n DESC LIMIT 20")->fetchAll();
    return ['ok' => true, 'grupos' => array_map(fn($g) => cg_saida_grupo($g, $p), $st->fetchAll()), 'temas' => $temas];
}

function cg_acao_grupo_ver(CgPessoa $p, array $b): array
{
    $g = cg_grupo((string)($b['grupo'] ?? '')); if (!$g || ($g['estado'] !== 'ativo' && !$p->admin)) throw new CgErro('Grupo não encontrado.', 'nao_encontrado', 404);
    $saida = cg_saida_grupo($g, $p); $posts = [];
    $podeVer = $g['privacidade'] === 'publico' || cg_ativo_no_grupo($g['grupo_id'], $p->slug) || $p->admin;
    if ($podeVer) {
        $st = cg_db()->prepare("SELECT * FROM cg_conteudos WHERE destino = 'grupo' AND destino_id = ? AND estado = 'publicado' ORDER BY criado_em DESC LIMIT 40");
        $st->execute([$g['grupo_id']]);
        foreach ($st->fetchAll() as $c) if (cg_pode_ver($c, $p)) $posts[] = cg_saida_conteudo($c, $p);
    }
    $m = cg_membro_grupo($g['grupo_id'], $p->slug);
    if (($m && $m['estado'] === 'ativo' && in_array($m['papel'], ['dono', 'moderador'], true)) || $p->admin) {
        $pend = cg_db()->prepare("SELECT pessoa_slug FROM cg_grupo_membros WHERE grupo_id = ? AND estado = 'pendente'"); $pend->execute([$g['grupo_id']]);
        $saida['pedidos_pendentes'] = array_map('cg_pessoa_publica', array_column($pend->fetchAll(), 'pessoa_slug'));
    }
    return ['ok' => true, 'grupo' => $saida, 'conteudo_visivel' => $podeVer, 'publicacoes' => $posts];
}

function cg_acao_grupo_entrar(CgPessoa $p, array $b): array
{
    $g = cg_grupo((string)($b['grupo'] ?? '')); if (!$g || $g['estado'] !== 'ativo') throw new CgErro('Grupo não encontrado.', 'nao_encontrado', 404);
    $m = cg_membro_grupo($g['grupo_id'], $p->slug);
    if ($m && $m['estado'] === 'banido') throw new CgErro('Você não pode entrar neste grupo.', 'banido', 403);
    if ($m) return ['ok' => true, 'situacao' => $m['estado']];
    $estado = $g['privacidade'] === 'publico' ? 'ativo' : 'pendente';
    cg_db()->prepare("INSERT INTO cg_grupo_membros (grupo_id, pessoa_slug, papel, estado) VALUES (?,?, 'membro', ?)")->execute([$g['grupo_id'], $p->slug, $estado]);
    if ($estado === 'pendente') foreach (cg_db()->query("SELECT pessoa_slug FROM cg_grupo_membros WHERE grupo_id = " . cg_db()->quote($g['grupo_id']) . " AND papel IN ('dono','moderador') AND estado = 'ativo'")->fetchAll() as $mod) cg_notificar($mod['pessoa_slug'], 'pedido_grupo', $p->slug, 'grupo', $g['grupo_id']);
    else cg_evento('community.group.joined', $p->slug, 'grupo', $g['grupo_id'], [], "group.joined:{$g['grupo_id']}:{$p->slug}");
    return ['ok' => true, 'situacao' => $estado];
}

function cg_acao_grupo_sair(CgPessoa $p, array $b): array
{
    $g = cg_grupo((string)($b['grupo'] ?? '')); if (!$g) throw new CgErro('Grupo não encontrado.', 'nao_encontrado', 404);
    if ($g['dono_slug'] === $p->slug) throw new CgErro('O dono não sai do grupo; passe a posse antes.', 'invalido');
    cg_db()->prepare("DELETE FROM cg_grupo_membros WHERE grupo_id = ? AND pessoa_slug = ? AND estado <> 'banido'")->execute([$g['grupo_id'], $p->slug]);
    return ['ok' => true];
}

function cg_acao_grupo_membro(CgPessoa $p, array $b): array
{
    $g = cg_grupo((string)($b['grupo'] ?? '')); if (!$g) throw new CgErro('Grupo não encontrado.', 'nao_encontrado', 404);
    $eu = cg_membro_grupo($g['grupo_id'], $p->slug);
    $souMod = $eu && $eu['estado'] === 'ativo' && in_array($eu['papel'], ['dono', 'moderador'], true);
    if (!$souMod && !$p->admin) throw new CgErro('Só a moderação do grupo pode fazer isso.', 'sem_permissao', 403);
    $pessoa = (string)($b['pessoa'] ?? ''); $alvo = cg_membro_grupo($g['grupo_id'], $pessoa);
    if (!$alvo) throw new CgErro('Essa pessoa não está no grupo.', 'nao_encontrado', 404);
    if ($pessoa === $g['dono_slug']) throw new CgErro('O dono do grupo não pode ser alterado por aqui.', 'invalido');
    $op = cg_enum($b['operacao'] ?? null, ['aprovar', 'recusar', 'banir', 'moderador', 'membro'], 'aprovar', 'operacao');
    if (in_array($op, ['moderador', 'membro'], true) && $eu['papel'] !== 'dono' && !$p->admin) throw new CgErro('Só o dono escolhe moderadores.', 'sem_permissao', 403);
    $db = cg_db();
    switch ($op) {
        case 'aprovar': $db->prepare("UPDATE cg_grupo_membros SET estado = 'ativo' WHERE grupo_id = ? AND pessoa_slug = ?")->execute([$g['grupo_id'], $pessoa]); cg_notificar($pessoa, 'grupo_aprovado', $p->slug, 'grupo', $g['grupo_id']); cg_evento('community.group.joined', $pessoa, 'grupo', $g['grupo_id'], ['aprovado_por' => $p->slug], "group.joined:{$g['grupo_id']}:{$pessoa}"); break;
        case 'recusar': $db->prepare("DELETE FROM cg_grupo_membros WHERE grupo_id = ? AND pessoa_slug = ?")->execute([$g['grupo_id'], $pessoa]); break;
        case 'banir': $db->prepare("UPDATE cg_grupo_membros SET estado = 'banido', papel = 'membro' WHERE grupo_id = ? AND pessoa_slug = ?")->execute([$g['grupo_id'], $pessoa]); break;
        default: $db->prepare("UPDATE cg_grupo_membros SET papel = ? WHERE grupo_id = ? AND pessoa_slug = ?")->execute([$op, $g['grupo_id'], $pessoa]);
    }
    cg_auditar($p->slug, 'grupo_membro_' . $op, 'grupo', $g['grupo_id'], ['pessoa' => $pessoa]);
    return cg_acao_grupo_ver($p, ['grupo' => $g['grupo_id']]);
}

/* ===================== PUBLICAR ===================== */

function cg_acao_publicar(CgPessoa $p, array $b): array
{
    cg_limite($p, 'publicar');
    $db = cg_db();
    $destino = cg_enum($b['destino'] ?? null, ['perfil', 'pagina', 'grupo'], 'perfil', 'destino');
    $tipo = cg_enum($b['tipo'] ?? null, ['texto', 'imagem', 'galeria', 'video', 'evento', 'vitrine'], 'texto', 'tipo');
    $texto = cg_texto($b['texto'] ?? null, 5000, false, 'texto');
    $paginaId = null; $destinoId = null; $vis = 'publico';
    if ($destino === 'pagina') {
        $pg = cg_pagina((string)($b['destino_id'] ?? '')); if (!$pg || $pg['estado'] !== 'ativa') throw new CgErro('Página não encontrada.', 'nao_encontrado', 404);
        cg_exigir_papel_pagina($pg, $p, ['dono', 'admin', 'editor']); $paginaId = $pg['pagina_id']; $destinoId = $pg['pagina_id']; $vis = 'publico';
    } elseif ($destino === 'grupo') {
        $g = cg_grupo((string)($b['destino_id'] ?? '')); if (!$g || $g['estado'] !== 'ativo') throw new CgErro('Grupo não encontrado.', 'nao_encontrado', 404);
        if (!cg_ativo_no_grupo($g['grupo_id'], $p->slug)) throw new CgErro('Entre no grupo para publicar nele.', 'sem_permissao', 403);
        $destinoId = $g['grupo_id']; $vis = 'grupo';
    } else {
        $vis = cg_enum($b['visibilidade'] ?? null, ['publico', 'seguidores', 'amigos'], 'publico', 'visibilidade');
    }
    // mídias
    $entradas = $b['midias'] ?? []; if (!is_array($entradas)) $entradas = [];
    if (count($entradas) > CG_MIDIAS_POR_POST) throw new CgErro('No máximo ' . CG_MIDIAS_POR_POST . ' arquivos por publicação.', 'muitas_midias');
    $midias = [];
    foreach ($entradas as $e) {
        if (is_string($e)) $midias[] = cg_salvar_midia($e);
        elseif (is_array($e) && !empty($e['url']) && in_array($e['origem'] ?? '', ['mart', 'visual_studio'], true) && preg_match('#^(midias-community/|https://)#', (string)$e['url'])) {
            // mídia vinda do Mart ou do Stars Polaris Studio por referência (não reenviada); a origem fica registrada
            $midias[] = ['url' => (string)$e['url'], 'tipo' => ($e['tipo'] ?? 'imagem') === 'video' ? 'video' : 'imagem', 'origem' => (string)$e['origem']];
        } elseif (is_array($e) && !empty($e['data'])) $midias[] = cg_salvar_midia((string)$e['data'], (string)($e['origem'] ?? 'enviada'));
        else throw new CgErro('Mídia inválida.', 'midia_invalida');
    }
    $nVid = count(array_filter($midias, fn($m) => $m['tipo'] === 'video'));
    if ($tipo === 'imagem' && (count($midias) !== 1 || $nVid)) throw new CgErro('Publicação de imagem leva exatamente 1 imagem.', 'midia_quantidade');
    if ($tipo === 'galeria' && (count($midias) < 2 || $nVid)) throw new CgErro('Galeria precisa de 2 ou mais imagens.', 'midia_quantidade');
    if ($tipo === 'video' && $nVid !== 1) throw new CgErro('Publicação de vídeo leva exatamente 1 vídeo.', 'midia_quantidade');
    if ($tipo === 'texto' && $texto === null && !$midias) throw new CgErro('Escreva algo ou anexe uma mídia.', 'vazio');
    // vitrine (produtos do Polaris Mart existente)
    $produtos = [];
    if ($tipo === 'vitrine') {
        $ids = $b['produto_ids'] ?? []; if (!is_array($ids) || !$ids || count($ids) > 12) throw new CgErro('A vitrine leva de 1 a 12 produtos do Polaris Mart.', 'vitrine_invalida');
        foreach ($ids as $pid) { if (!cg_mart_produto((string)$pid)) throw new CgErro("Produto {$pid} não existe ou está inativo no Polaris Mart.", 'produto_invalido'); $produtos[] = (string)$pid; }
        if ($destino === 'perfil' && $vis === 'amigos') throw new CgErro('Vitrine é pública: publique no perfil público ou numa página.', 'vitrine_visibilidade');
    }
    $id = cg_id('ct');
    $patrocinio = !empty($b['patrocinado']) ? 'aguardando' : 'nenhum';
    if ($patrocinio === 'aguardando' && $destino !== 'pagina') throw new CgErro('Conteúdo patrocinado sai de uma página.', 'patrocinio_invalido');
    $db->beginTransaction();
    try {
        $db->prepare("INSERT INTO cg_conteudos (conteudo_id, autor_slug, pagina_id, destino, destino_id, visibilidade, tipo, texto, midias, produto_ids, patrocinio, campanha_id)
                      VALUES (?,?,?,?,?,?,?,?,?,?,?,?)")
           ->execute([$id, $p->slug, $paginaId, $destino, $destinoId, $vis, $tipo, $texto, $midias ? json_encode($midias) : null, $produtos ? json_encode($produtos) : null,
                      $patrocinio, cg_texto($b['campanha_id'] ?? null, 64)]);
        if ($tipo === 'evento') {
            $ev = is_array($b['evento'] ?? null) ? $b['evento'] : [];
            $inicio = strtotime((string)($ev['inicio'] ?? '')); if (!$inicio) throw new CgErro('Informe a data e a hora de início do evento.', 'evento_invalido');
            $fim = !empty($ev['fim']) ? strtotime((string)$ev['fim']) : null; if ($fim !== null && $fim < $inicio) throw new CgErro('O fim do evento é antes do início.', 'evento_invalido');
            $link = cg_texto($ev['link'] ?? null, 500); if ($link !== null && stripos($link, 'https://') !== 0) throw new CgErro('O link do evento precisa começar com https://', 'evento_invalido');
            $db->prepare("INSERT INTO cg_eventos_agenda (conteudo_id, titulo, inicio, fim, local_texto, link, pago) VALUES (?,?,?,?,?,?,?)")
               ->execute([$id, cg_texto($ev['titulo'] ?? null, 160, true, 'título do evento'), gmdate('Y-m-d H:i:s', $inicio), $fim ? gmdate('Y-m-d H:i:s', $fim) : null, cg_texto($ev['local'] ?? null, 255), $link, !empty($ev['pago']) ? 1 : 0]);
        }
        cg_evento('community.content.published', $p->slug, 'conteudo', $id,
                  ['tipo' => $tipo, 'destino' => $destino, 'destino_id' => $destinoId, 'visibilidade' => $vis, 'pagina_id' => $paginaId, 'produto_ids' => $produtos,
                   'midias' => count($midias), 'patrocinio_solicitado' => $patrocinio === 'aguardando'], "content.published:{$id}");
        if ($patrocinio === 'aguardando') cg_auditar($p->slug, 'patrocinio_solicitado', 'conteudo', $id, ['pagina_id' => $paginaId, 'campanha_id' => $b['campanha_id'] ?? null]);
        $db->commit();
    } catch (\Throwable $e) { $db->rollBack(); throw $e; }
    return ['ok' => true, 'conteudo' => cg_saida_conteudo(cg_conteudo($id), $p)];
}

function cg_acao_compartilhar(CgPessoa $p, array $b): array
{
    cg_limite($p, 'compartilhar');
    $origem = cg_enum($b['origem'] ?? null, ['cg', 'original'], 'cg', 'origem'); $alvo = (string)($b['id'] ?? '');
    if ($origem === 'cg') {
        $c = cg_conteudo($alvo); if (!$c || $c['estado'] !== 'publicado' || !cg_pode_ver($c, $p)) throw new CgErro('Conteúdo não encontrado.', 'nao_encontrado', 404);
        // só o que é público pode ser espalhado: conteúdo de grupo privado ou só para amigos não vaza por compartilhamento
        $publico = $c['visibilidade'] === 'publico' || ($c['destino'] === 'grupo' && ($g = cg_grupo((string)$c['destino_id'])) && $g['privacidade'] === 'publico');
        if (!$publico) throw new CgErro('Este conteúdo não é público e não pode ser compartilhado.', 'nao_publico', 403);
        $autor = $c['autor_slug'];
    } else {
        $o = cg_original($alvo); if (!$o || !cg_pode_ver_original($o, $p)) throw new CgErro('Publicação não encontrada.', 'nao_encontrado', 404);
        // publicação original é só para amigos: compartilhar só entre os mesmos amigos do autor (visibilidade 'amigos' do autor não é transitiva) → só o próprio autor pode tornar pública
        if ($o['autor_slug'] !== $p->slug) throw new CgErro('Publicações do feed de amigos só podem ser compartilhadas pelo próprio autor.', 'nao_publico', 403);
        $autor = $o['autor_slug'];
    }
    $vis = cg_enum($b['visibilidade'] ?? null, ['publico', 'seguidores', 'amigos'], 'publico', 'visibilidade');
    $id = cg_id('ct');
    cg_db()->prepare("INSERT INTO cg_conteudos (conteudo_id, autor_slug, destino, visibilidade, tipo, texto, compartilha_origem, compartilha_id) VALUES (?,?, 'perfil', ?, 'compartilhamento', ?, ?, ?)")
        ->execute([$id, $p->slug, $vis, cg_texto($b['texto'] ?? null, 1000), $origem, $alvo]);
    cg_notificar($autor, 'compartilhamento', $p->slug, 'conteudo', $id);
    cg_evento('community.content.shared', $p->slug, 'conteudo', $id, ['origem' => $origem, 'compartilhado_id' => $alvo, 'autor_original' => $autor], "content.shared:{$id}");
    return ['ok' => true, 'conteudo' => cg_saida_conteudo(cg_conteudo($id), $p)];
}

function cg_acao_conteudo_ver(CgPessoa $p, array $b): array
{
    $c = cg_conteudo((string)($b['id'] ?? '')); if (!$c || !cg_pode_ver($c, $p)) throw new CgErro('Conteúdo não encontrado.', 'nao_encontrado', 404);
    return ['ok' => true, 'conteudo' => cg_saida_conteudo($c, $p), 'comentarios' => cg_comentarios_de($c['conteudo_id'], $p)];
}

function cg_acao_conteudo_apagar(CgPessoa $p, array $b): array
{
    $c = cg_conteudo((string)($b['id'] ?? '')); if (!$c || $c['estado'] === 'removido') throw new CgErro('Conteúdo não encontrado.', 'nao_encontrado', 404);
    if (!cg_pode_apagar($c, $p)) throw new CgErro('Você não pode apagar este conteúdo.', 'sem_permissao', 403);
    cg_db()->prepare("UPDATE cg_conteudos SET estado = 'removido' WHERE conteudo_id = ?")->execute([$c['conteudo_id']]);
    cg_auditar($p->slug, 'conteudo_apagar', 'conteudo', $c['conteudo_id'], ['autor' => $c['autor_slug']]);
    cg_evento('community.content.removed', $p->slug, 'conteudo', $c['conteudo_id'], ['por' => $c['autor_slug'] === $p->slug ? 'autor' : 'moderacao'], "content.removed:{$c['conteudo_id']}");
    return ['ok' => true];
}

/* ===================== CURTIR, COMENTAR ===================== */

function cg_acao_curtir(CgPessoa $p, array $b): array
{
    cg_limite($p, 'curtir');
    $c = cg_conteudo((string)($b['id'] ?? '')); if (!$c || $c['estado'] !== 'publicado' || !cg_pode_ver($c, $p)) throw new CgErro('Conteúdo não encontrado.', 'nao_encontrado', 404);
    $db = cg_db();
    $del = $db->prepare("DELETE FROM cg_curtidas WHERE conteudo_id = ? AND pessoa_slug = ?"); $del->execute([$c['conteudo_id'], $p->slug]);
    $curti = false;
    if ($del->rowCount() === 0) { $db->prepare("INSERT IGNORE INTO cg_curtidas (conteudo_id, pessoa_slug) VALUES (?,?)")->execute([$c['conteudo_id'], $p->slug]); $curti = true; cg_notificar($c['autor_slug'], 'curtida_cg', $p->slug, 'conteudo', $c['conteudo_id']); }
    $n = $db->prepare("SELECT COUNT(*) FROM cg_curtidas WHERE conteudo_id = ?"); $n->execute([$c['conteudo_id']]);
    return ['ok' => true, 'eu_curti' => $curti, 'curtidas' => (int)$n->fetchColumn()];
}

function cg_comentarios_de(string $conteudoId, CgPessoa $p): array
{
    $bloq = cg_bloqueados_com($p->slug);
    $st = cg_db()->prepare("SELECT * FROM cg_comentarios WHERE conteudo_id = ? AND estado = 'publicado' ORDER BY criado_em ASC LIMIT 300");
    $st->execute([$conteudoId]); $r = [];
    foreach ($st->fetchAll() as $l) if (!in_array($l['autor_slug'], $bloq, true)) $r[] = ['id' => $l['comentario_id'], 'autor' => cg_pessoa_publica($l['autor_slug']), 'texto' => $l['texto'], 'criado_em' => $l['criado_em'], 'pode_apagar' => $l['autor_slug'] === $p->slug || $p->admin];
    return $r;
}

function cg_acao_comentar(CgPessoa $p, array $b): array
{
    cg_limite($p, 'comentar');
    $c = cg_conteudo((string)($b['id'] ?? '')); if (!$c || $c['estado'] !== 'publicado' || !cg_pode_ver($c, $p)) throw new CgErro('Conteúdo não encontrado.', 'nao_encontrado', 404);
    $texto = cg_texto($b['texto'] ?? null, 2000, true, 'comentário');
    $id = cg_id('cm');
    cg_db()->prepare("INSERT INTO cg_comentarios (comentario_id, conteudo_id, autor_slug, texto) VALUES (?,?,?,?)")->execute([$id, $c['conteudo_id'], $p->slug, $texto]);
    cg_notificar($c['autor_slug'], 'comentario_cg', $p->slug, 'conteudo', $c['conteudo_id']);
    cg_evento('community.comment.created', $p->slug, 'conteudo', $c['conteudo_id'], ['comentario_id' => $id], "comment.created:{$id}");
    return ['ok' => true, 'comentarios' => cg_comentarios_de($c['conteudo_id'], $p)];
}

function cg_acao_comentario_apagar(CgPessoa $p, array $b): array
{
    $st = cg_db()->prepare("SELECT * FROM cg_comentarios WHERE comentario_id = ?"); $st->execute([(string)($b['id'] ?? '')]); $cm = $st->fetch();
    if (!$cm || $cm['estado'] !== 'publicado') throw new CgErro('Comentário não encontrado.', 'nao_encontrado', 404);
    $c = cg_conteudo($cm['conteudo_id']);
    if ($cm['autor_slug'] !== $p->slug && !$p->admin && !($c && cg_pode_apagar($c, $p))) throw new CgErro('Você não pode apagar este comentário.', 'sem_permissao', 403);
    cg_db()->prepare("UPDATE cg_comentarios SET estado = 'removido' WHERE comentario_id = ?")->execute([$cm['comentario_id']]);
    cg_auditar($p->slug, 'comentario_apagar', 'comentario', $cm['comentario_id']);
    return ['ok' => true];
}

/* ===================== EVENTOS ===================== */

function cg_acao_evento_responder(CgPessoa $p, array $b): array
{
    $c = cg_conteudo((string)($b['id'] ?? '')); if (!$c || $c['tipo'] !== 'evento' || $c['estado'] !== 'publicado' || !cg_pode_ver($c, $p)) throw new CgErro('Evento não encontrado.', 'nao_encontrado', 404);
    $r = cg_enum($b['resposta'] ?? null, ['vou', 'talvez', 'nao'], 'vou', 'resposta');
    cg_db()->prepare("INSERT INTO cg_eventos_presencas (conteudo_id, pessoa_slug, resposta) VALUES (?,?,?) ON DUPLICATE KEY UPDATE resposta = VALUES(resposta)")->execute([$c['conteudo_id'], $p->slug, $r]);
    if ($r === 'vou') cg_notificar($c['autor_slug'], 'presenca_evento', $p->slug, 'conteudo', $c['conteudo_id']);
    cg_evento('community.event.rsvp', $p->slug, 'conteudo', $c['conteudo_id'], ['resposta' => $r], "event.rsvp:{$c['conteudo_id']}:{$p->slug}:{$r}");
    return ['ok' => true, 'conteudo' => cg_saida_conteudo(cg_conteudo($c['conteudo_id']), $p)];
}

function cg_acao_eventos_listar(CgPessoa $p, array $b): array
{
    $st = cg_db()->prepare("SELECT c.* FROM cg_conteudos c JOIN cg_eventos_agenda e ON e.conteudo_id = c.conteudo_id
                            WHERE c.estado = 'publicado' AND COALESCE(e.fim, e.inicio) >= ? ORDER BY e.inicio ASC LIMIT 100");
    $st->execute([gmdate('Y-m-d H:i:s', time() - 3600)]);
    $r = []; foreach ($st->fetchAll() as $c) if (cg_pode_ver($c, $p)) $r[] = cg_saida_conteudo($c, $p);
    return ['ok' => true, 'eventos' => $r];
}

/* ===================== FEED INTELIGENTE ===================== */

/**
 * Une o conteúdo ORIGINAL (publicacoes dos amigos — mesma regra do feed original) ao novo (pessoas e páginas seguidas,
 * grupos, perfil público dos amigos, descoberta "em alta"), com pontuação transparente: afinidade + engajamento + recência.
 * Cada item diz por que aparece (`motivo`). Patrocínio aprovado entra em posições fixas e vem marcado "Patrocinado".
 */
function cg_acao_feed(CgPessoa $p, array $b): array
{
    $db = cg_db(); $pagina = max(0, (int)($b['pagina'] ?? 0)); $desde = gmdate('Y-m-d H:i:s', time() - 30 * 86400);
    $amigos = cg_amigos($p->slug); $bloq = cg_bloqueados_com($p->slug);
    $seg = $db->prepare("SELECT alvo_tipo, alvo_id FROM cg_seguidores WHERE seguidor_slug = ?"); $seg->execute([$p->slug]);
    $pessoasSeg = []; $paginasSeg = []; foreach ($seg->fetchAll() as $s) { if ($s['alvo_tipo'] === 'pessoa') $pessoasSeg[] = $s['alvo_id']; else $paginasSeg[] = $s['alvo_id']; }
    $gm = $db->prepare("SELECT grupo_id FROM cg_grupo_membros WHERE pessoa_slug = ? AND estado = 'ativo'"); $gm->execute([$p->slug]); $grupos = array_column($gm->fetchAll(), 'grupo_id');
    $cand = []; // chave => [score, motivo, item-bruto, origem]
    $ph = fn(array $a) => implode(',', array_fill(0, max(1, count($a)), '?'));
    $pts = function (int $curt, int $com, int $sha, string $criado, float $afinidade): float {
        $horas = max(0, (time() - strtotime($criado . ' UTC')) / 3600);
        return $afinidade * 10 + log(1 + $curt + 2 * $com + 3 * $sha) * 4 + 20 * exp(-$horas / 24);
    };
    // 1) ORIGINAL: publicações dos amigos e minhas (regra do feed original)
    $autores = array_merge([$p->slug], $amigos);
    $so = $db->prepare("SELECT p.*, (SELECT COUNT(*) FROM curtidas c WHERE c.publicacao_id = p.publicacao_id) nc, (SELECT COUNT(*) FROM comentarios k WHERE k.publicacao_id = p.publicacao_id) nk
                        FROM publicacoes p WHERE p.autor_slug IN ({$ph($autores)}) AND p.tipo = 'post' AND p.criado_em >= ? AND (p.expira_em IS NULL OR p.expira_em > NOW()) ORDER BY p.criado_em DESC LIMIT 200");
    $so->execute(array_merge($autores, [$desde]));
    foreach ($so->fetchAll() as $o) { if (in_array($o['autor_slug'], $bloq, true)) continue; $af = $o['autor_slug'] === $p->slug ? 2 : 3;
        $cand['o:' . $o['publicacao_id']] = [$pts((int)$o['nc'], (int)$o['nk'], 0, $o['criado_em'], $af), $o['autor_slug'] === $p->slug ? 'Sua publicação' : 'Amigo', $o, 'original']; }
    // 2) NOVO: candidatos por fonte
    $fontes = [];
    if ($pessoasSeg) $fontes[] = ["c.destino = 'perfil' AND c.autor_slug IN ({$ph($pessoasSeg)})", $pessoasSeg, 2.0, 'Você segue'];
    if ($amigos) $fontes[] = ["c.destino = 'perfil' AND c.autor_slug IN ({$ph($amigos)})", $amigos, 3.0, 'Amigo'];
    if ($paginasSeg) $fontes[] = ["c.pagina_id IN ({$ph($paginasSeg)})", $paginasSeg, 1.5, 'Página que você segue'];
    if ($grupos) $fontes[] = ["c.destino = 'grupo' AND c.destino_id IN ({$ph($grupos)})", $grupos, 2.5, 'Grupo'];
    $fontes[] = ["c.autor_slug = ?", [$p->slug], 2.0, 'Sua publicação'];
    $fontes[] = ["c.visibilidade = 'publico' AND c.destino <> 'grupo'", [], 0.3, 'Em alta na Community'];
    foreach ($fontes as [$cond, $args, $af, $motivo]) {
        $sc = $db->prepare("SELECT c.*, (SELECT COUNT(*) FROM cg_curtidas x WHERE x.conteudo_id = c.conteudo_id) nc,
                                   (SELECT COUNT(*) FROM cg_comentarios y WHERE y.conteudo_id = c.conteudo_id AND y.estado = 'publicado') nk,
                                   (SELECT COUNT(*) FROM cg_conteudos z WHERE z.compartilha_origem = 'cg' AND z.compartilha_id = c.conteudo_id AND z.estado = 'publicado') ns
                            FROM cg_conteudos c WHERE c.estado = 'publicado' AND c.criado_em >= ? AND {$cond} ORDER BY c.criado_em DESC LIMIT 200");
        $sc->execute(array_merge([$desde], $args));
        foreach ($sc->fetchAll() as $c) {
            if (in_array($c['autor_slug'], $bloq, true) || !cg_pode_ver($c, $p)) continue;
            if ($c['patrocinio'] === 'aprovado') continue; // patrocinado entra só nas posições próprias
            $s = $pts((int)$c['nc'], (int)$c['nk'], (int)$c['ns'], $c['criado_em'], $af);
            $k = 'c:' . $c['conteudo_id'];
            if (!isset($cand[$k]) || $cand[$k][0] < $s) $cand[$k] = [$s, $motivo, $c, 'cg'];
        }
    }
    uasort($cand, fn($a, $b2) => $b2[0] <=> $a[0]);
    $lista = array_values($cand);
    // patrocinados aprovados: posições 3, 10, 17… (1 a cada 7), nunca repetidos
    $pat = $db->query("SELECT * FROM cg_conteudos WHERE patrocinio = 'aprovado' AND estado = 'publicado' ORDER BY atualizado_em DESC LIMIT 20")->fetchAll();
    $pat = array_values(array_filter($pat, fn($c) => !in_array($c['autor_slug'], $bloq, true) && cg_pode_ver($c, $p)));
    $final = []; $ip = 0;
    foreach ($lista as $i => $item) { if (count($final) % 7 === 2 && isset($pat[$ip])) { $final[] = [0, 'Patrocinado', $pat[$ip++], 'cg']; } $final[] = $item; }
    $fatia = array_slice($final, $pagina * CG_PAGINA_FEED, CG_PAGINA_FEED);
    $itens = [];
    foreach ($fatia as [$score, $motivo, $bruto, $origem]) {
        $it = $origem === 'original' ? cg_saida_original($bruto, $p) : cg_saida_conteudo($bruto, $p);
        $it['motivo'] = $motivo; $itens[] = $it;
    }
    return ['ok' => true, 'itens' => $itens, 'pagina' => $pagina, 'tem_mais' => count($final) > ($pagina + 1) * CG_PAGINA_FEED,
            'como_funciona' => 'Ordem por afinidade (amigos, quem você segue, seus grupos e páginas), engajamento e recência. Cada item diz por que aparece.'];
}

/* ===================== BUSCA ===================== */

function cg_acao_buscar(CgPessoa $p, array $b): array
{
    cg_limite($p, 'buscar');
    $q = cg_texto($b['q'] ?? null, 80, true, 'busca');
    if (mb_strlen($q) < 2) throw new CgErro('Digite pelo menos 2 letras.', 'curto');
    $tipos = is_array($b['tipos'] ?? null) ? $b['tipos'] : ['pessoas', 'paginas', 'grupos', 'publicacoes', 'produtos'];
    $like = '%' . str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $q) . '%'; $norm = mb_strtolower($q);
    $db = cg_db(); $bloq = cg_bloqueados_com($p->slug); $r = ['ok' => true, 'q' => $q];
    if (in_array('pessoas', $tipos, true)) {
        $r['pessoas'] = [];
        foreach (cg_pessoas() as $slug => $nome) if ($slug !== $p->slug && !in_array($slug, $bloq, true) && (str_contains(mb_strtolower($nome), $norm) || str_contains($slug, $norm))) { $r['pessoas'][] = ['slug' => $slug, 'nome' => $nome, 'eu_sigo' => cg_segue($p->slug, 'pessoa', $slug)]; if (count($r['pessoas']) >= 20) break; }
    }
    if (in_array('paginas', $tipos, true)) { $st = $db->prepare("SELECT * FROM cg_paginas WHERE estado = 'ativa' AND (nome LIKE ? OR categoria LIKE ? OR descricao LIKE ?) ORDER BY verificada DESC LIMIT 20"); $st->execute([$like, $like, $like]); $r['paginas'] = array_map(fn($x) => cg_saida_pagina($x, $p), $st->fetchAll()); }
    if (in_array('grupos', $tipos, true)) { $st = $db->prepare("SELECT * FROM cg_grupos WHERE estado = 'ativo' AND (nome LIKE ? OR tema LIKE ? OR descricao LIKE ?) LIMIT 20"); $st->execute([$like, $like, $like]); $r['grupos'] = array_map(fn($x) => cg_saida_grupo($x, $p), $st->fetchAll()); }
    if (in_array('publicacoes', $tipos, true)) {
        $st = $db->prepare("SELECT * FROM cg_conteudos WHERE estado = 'publicado' AND texto LIKE ? ORDER BY criado_em DESC LIMIT 60"); $st->execute([$like]);
        $r['publicacoes'] = []; foreach ($st->fetchAll() as $c) if (cg_pode_ver($c, $p)) { $r['publicacoes'][] = cg_saida_conteudo($c, $p); if (count($r['publicacoes']) >= 20) break; }
    }
    if (in_array('produtos', $tipos, true)) {
        $r['produtos'] = [];
        foreach (cg_mart_catalogo() as $id => $prod) { if (!is_array($prod) || (isset($prod['ativo']) && !$prod['ativo'])) continue;
            if (str_contains(mb_strtolower((string)($prod['nome'] ?? '') . ' ' . ($prod['descricao'] ?? '')), $norm)) { $pr = cg_mart_produto((string)$id); if ($pr && !empty($pr['disponivel'])) { $r['produtos'][] = $pr; if (count($r['produtos']) >= 20) break; } } }
    }
    return $r;
}

/* ===================== NOTIFICAÇÕES (unificadas) ===================== */

function cg_acao_notificacoes(CgPessoa $p, array $b): array
{
    $db = cg_db();
    $orig = $db->prepare("SELECT id, tipo, ator_slug, alvo_id, criado_em, lida_em FROM notificacoes_sociais WHERE destinatario_slug = ? ORDER BY criado_em DESC LIMIT 50"); $orig->execute([$p->slug]);
    $novas = $db->prepare("SELECT id, tipo, ator_slug, alvo_tipo, alvo_id, criado_em, lida_em FROM cg_notificacoes WHERE destinatario_slug = ? ORDER BY criado_em DESC LIMIT 50"); $novas->execute([$p->slug]);
    $r = [];
    foreach ($orig->fetchAll() as $n) $r[] = ['id' => 'o:' . $n['id'], 'origem' => 'original', 'tipo' => $n['tipo'], 'ator' => cg_pessoa_publica($n['ator_slug']), 'alvo_id' => $n['alvo_id'], 'criado_em' => $n['criado_em'], 'lida' => $n['lida_em'] !== null];
    foreach ($novas->fetchAll() as $n) $r[] = ['id' => 'c:' . $n['id'], 'origem' => 'cg', 'tipo' => $n['tipo'], 'ator' => cg_pessoa_publica($n['ator_slug']), 'alvo_tipo' => $n['alvo_tipo'], 'alvo_id' => $n['alvo_id'], 'criado_em' => $n['criado_em'], 'lida' => $n['lida_em'] !== null];
    usort($r, fn($a, $c) => strcmp($c['criado_em'], $a['criado_em']));
    $r = array_slice($r, 0, 60);
    return ['ok' => true, 'notificacoes' => $r, 'nao_lidas' => count(array_filter($r, fn($n) => !$n['lida']))];
}

function cg_acao_notificacoes_lidas(CgPessoa $p, array $b): array
{
    // só as notificações NOVAS são marcadas aqui; as originais seguem a ação original (notificacoes_sociais_marcar_lida)
    cg_db()->prepare("UPDATE cg_notificacoes SET lida_em = ? WHERE destinatario_slug = ? AND lida_em IS NULL")->execute([cg_agora(), $p->slug]);
    return ['ok' => true];
}

/* ===================== DENÚNCIA, MODERAÇÃO, PATROCÍNIO ===================== */

function cg_acao_denunciar(CgPessoa $p, array $b): array
{
    cg_limite($p, 'denunciar');
    $tipo = cg_enum($b['alvo_tipo'] ?? null, ['conteudo', 'comentario', 'pagina', 'grupo'], 'conteudo', 'alvo_tipo');
    $alvo = (string)($b['alvo_id'] ?? ''); $motivo = cg_texto($b['motivo'] ?? null, 500, true, 'motivo');
    $existe = match ($tipo) { 'conteudo' => (bool)cg_conteudo($alvo), 'pagina' => (bool)cg_pagina($alvo), 'grupo' => (bool)cg_grupo($alvo),
        'comentario' => (function () use ($alvo) { $s = cg_db()->prepare("SELECT 1 FROM cg_comentarios WHERE comentario_id = ?"); $s->execute([$alvo]); return (bool)$s->fetchColumn(); })() };
    if (!$existe) throw new CgErro('Não encontrei o que você quer denunciar.', 'nao_encontrado', 404);
    $id = cg_id('dn');
    $st = cg_db()->prepare("INSERT IGNORE INTO cg_denuncias (denuncia_id, denunciante_slug, alvo_tipo, alvo_id, motivo) VALUES (?,?,?,?,?)");
    $st->execute([$id, $p->slug, $tipo, $alvo, $motivo]);
    if ($st->rowCount() > 0) cg_evento('community.report.created', $p->slug, $tipo, $alvo, ['denuncia_id' => $id], "report:{$id}");
    return ['ok' => true, 'registrada' => true];
}

function cg_acao_moderacao_listar(CgPessoa $p, array $b): array
{
    if (!$p->admin) throw new CgErro('Só a administração vê a fila de moderação.', 'sem_permissao', 403);
    $db = cg_db();
    $d = $db->query("SELECT * FROM cg_denuncias WHERE estado = 'pendente' ORDER BY criado_em ASC LIMIT 100")->fetchAll();
    $pat = $db->query("SELECT * FROM cg_conteudos WHERE patrocinio = 'aguardando' AND estado = 'publicado' ORDER BY criado_em ASC LIMIT 100")->fetchAll();
    return ['ok' => true,
            'denuncias' => array_map(fn($x) => ['denuncia_id' => $x['denuncia_id'], 'alvo_tipo' => $x['alvo_tipo'], 'alvo_id' => $x['alvo_id'], 'motivo' => $x['motivo'], 'denunciante' => cg_pessoa_publica($x['denunciante_slug']), 'criado_em' => $x['criado_em']], $d),
            'patrocinios' => array_map(fn($c) => cg_saida_conteudo($c, $p), $pat)];
}

function cg_acao_moderacao_decidir(CgPessoa $p, array $b): array
{
    if (!$p->admin) throw new CgErro('Só a administração decide.', 'sem_permissao', 403);
    $db = cg_db();
    if (!empty($b['denuncia_id'])) {
        $st = $db->prepare("SELECT * FROM cg_denuncias WHERE denuncia_id = ? AND estado = 'pendente'"); $st->execute([(string)$b['denuncia_id']]); $d = $st->fetch();
        if (!$d) throw new CgErro('Denúncia não encontrada ou já decidida.', 'nao_encontrado', 404);
        $proc = !empty($b['procedente']);
        $db->beginTransaction();
        try {
            $db->prepare("UPDATE cg_denuncias SET estado = ?, decidido_por = ?, decidido_em = ? WHERE alvo_tipo = ? AND alvo_id = ? AND estado = 'pendente'")
               ->execute([$proc ? 'procedente' : 'improcedente', $p->slug, cg_agora(), $d['alvo_tipo'], $d['alvo_id']]);
            if ($proc) {
                match ($d['alvo_tipo']) {
                    'conteudo' => $db->prepare("UPDATE cg_conteudos SET estado = 'removido' WHERE conteudo_id = ?")->execute([$d['alvo_id']]),
                    'comentario' => $db->prepare("UPDATE cg_comentarios SET estado = 'removido' WHERE comentario_id = ?")->execute([$d['alvo_id']]),
                    'pagina' => $db->prepare("UPDATE cg_paginas SET estado = 'suspensa' WHERE pagina_id = ?")->execute([$d['alvo_id']]),
                    'grupo' => $db->prepare("UPDATE cg_grupos SET estado = 'suspenso' WHERE grupo_id = ?")->execute([$d['alvo_id']]),
                };
            }
            cg_auditar($p->slug, 'moderacao_' . ($proc ? 'procedente' : 'improcedente'), $d['alvo_tipo'], $d['alvo_id'], ['motivo_decisao' => $b['motivo'] ?? null]);
            $db->commit();
        } catch (\Throwable $e) { $db->rollBack(); throw $e; }
        return ['ok' => true];
    }
    if (!empty($b['patrocinio_id'])) {
        $c = cg_conteudo((string)$b['patrocinio_id']); if (!$c || $c['patrocinio'] !== 'aguardando') throw new CgErro('Pedido de patrocínio não encontrado.', 'nao_encontrado', 404);
        $ok = !empty($b['aprovar']);
        $db->prepare("UPDATE cg_conteudos SET patrocinio = ? WHERE conteudo_id = ?")->execute([$ok ? 'aprovado' : 'recusado', $c['conteudo_id']]);
        cg_auditar($p->slug, $ok ? 'patrocinio_aprovar' : 'patrocinio_recusar', 'conteudo', $c['conteudo_id'], ['campanha_id' => $c['campanha_id']]);
        cg_notificar($c['autor_slug'], $ok ? 'patrocinio_aprovado' : 'patrocinio_recusado', $p->slug, 'conteudo', $c['conteudo_id']);
        if ($ok) cg_evento('growth.sponsored.approved', $p->slug, 'conteudo', $c['conteudo_id'], ['pagina_id' => $c['pagina_id'], 'campanha_id' => $c['campanha_id']], "sponsored.approved:{$c['conteudo_id']}");
        return ['ok' => true];
    }
    throw new CgErro('Diga o que decidir: denuncia_id ou patrocinio_id.', 'invalido');
}
