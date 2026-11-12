<?php
declare(strict_types=1);

/**
 * POLARIS GROWTH DIRECTOR (Fase 2) — orquestra os agentes QUE JÁ EXISTEM. Não cria agente novo.
 *
 * Roda dentro do polaris.legacy.php (gancho aditivo das ações `cgd_`), DEPOIS da trava de nível, do limite por minuto
 * e do kill switch originais, para poder chamar o executor ORIGINAL dos agentes (polaris_agente_executar), que já
 * tem a trava anti-duplicidade, o log do agente e o registro da última execução. Regras herdadas, não reinventadas:
 *   - executar agente do app é coisa do Master (mesma regra da ação original agentes_executar);
 *   - quem vê o Director é quem tem acesso a agentes (polaris_agentes_acesso: Master ou admin com departamento liberado);
 *   - nada sai para o mundo sem um humano aprovar (publicação na Community, distribuição, resposta a lead).
 */

require_once __DIR__ . '/nucleo.php';
require_once __DIR__ . '/core.php';
require_once __DIR__ . '/distribuicao.php';

const CG_DIRETOR_MAX_PASSOS = 8;     // etapas avançadas por chamada
const CG_DIRETOR_MAX_TENTATIVAS = 3;

/** Papéis do plano → quem executa. Todos os agentes citados existem hoje (app ou Stars Polaris Studio). */
function cg_diretor_papeis(): array
{
    return [
        'verificar_produto'     => ['nome' => 'Conferir produto no Polaris Mart', 'executor_tipo' => 'mart', 'executor_id' => 'mart.catalogo', 'departamento' => 'vendas'],
        'pesquisa_concorrencia' => ['nome' => 'Pesquisa de concorrentes', 'executor_tipo' => 'app_agente', 'executor_id' => 'radar-concorrentes', 'departamento' => 'marketing'],
        'analise_funil'         => ['nome' => 'Ganchos e funil', 'executor_tipo' => 'app_agente', 'executor_id' => 'analisador-funil', 'departamento' => 'conteudo'],
        'peca_visual'           => ['nome' => 'Peça visual da campanha', 'executor_tipo' => 'vs_agente', 'executor_id' => 'designer', 'departamento' => 'conteudo'],
        'post_community'        => ['nome' => 'Publicação na Community', 'executor_tipo' => 'community', 'executor_id' => 'community.publicar', 'departamento' => 'marketing'],
        'distribuicao_externa'  => ['nome' => 'Distribuição nas redes externas', 'executor_tipo' => 'vs_agente', 'executor_id' => 'publicacao', 'departamento' => 'marketing'],
        'acompanhar'            => ['nome' => 'Acompanhar o resultado', 'executor_tipo' => 'community', 'executor_id' => 'community.metricas', 'departamento' => 'marketing'],
    ];
}

/** Modelos de missão: sequência de papéis; [papel, opcional, exige_aprovacao]. */
function cg_diretor_modelos(): array
{
    return [
        'lancamento_produto' => ['nome' => 'Lançar um produto do Mart', 'exige' => ['produto_id'], 'etapas' => [
            ['verificar_produto', false, false], ['pesquisa_concorrencia', true, false], ['analise_funil', true, false],
            ['peca_visual', true, false], ['post_community', false, true], ['distribuicao_externa', true, true], ['acompanhar', false, false]]],
        'engajamento_comunidade' => ['nome' => 'Engajar a comunidade', 'exige' => ['texto'], 'etapas' => [
            ['pesquisa_concorrencia', true, false], ['analise_funil', true, false], ['post_community', false, true], ['acompanhar', false, false]]],
    ];
}

/** Acesso ao Director = acesso a agentes (regra original). */
function cg_diretor_acesso(CgPessoa $p): array
{
    if (!function_exists('polaris_agentes_acesso')) throw new CgErro('O registro de agentes do Polaris não está disponível.', 'sem_agentes', 503);
    $a = polaris_agentes_acesso($p->slug, $p->master);
    if (!$a['deps']) throw new CgErro('Você não tem acesso aos agentes. Peça ao Master para liberar um departamento.', 'sem_permissao', 403);
    return $a;
}

/** Situação real de cada executor (lida do registro original dos agentes; VS só quando estiver conectado). */
function cg_diretor_situacao_executores(): array
{
    $app = function_exists('polaris_agentes_carregar') ? polaris_agentes_carregar() : [];
    $vsLigado = cg_diretor_vs_ligado();
    $r = [];
    foreach (cg_diretor_papeis() as $papel => $d) {
        $s = ['papel' => $papel] + $d;
        if ($d['executor_tipo'] === 'app_agente') {
            $ag = $app[$d['executor_id']] ?? null;
            $s['situacao'] = !$ag ? 'inexistente' : (empty($ag['implementado']) ? 'planejado' : 'disponivel');
            $s['agente_nome'] = $ag['nome'] ?? $d['executor_id']; $s['status_original'] = $ag['status'] ?? null;
            $s['ultima_execucao'] = $ag['ultima_execucao'] ?? null;
        } elseif ($d['executor_tipo'] === 'vs_agente') {
            $s['situacao'] = $vsLigado ? 'disponivel' : 'nao_conectado';
            $s['agente_nome'] = 'Stars Polaris Studio · ' . $d['executor_id'];
        } else { $s['situacao'] = 'disponivel'; $s['agente_nome'] = $d['nome']; }
        $r[] = $s;
    }
    return $r;
}

/** O Stars Polaris Studio só conta como ligado quando o dono configurar o endereço e a chave da integração (Fase 5). */
function cg_diretor_vs_ligado(): bool { return cg_vs_config() !== null; }

function cg_diretor_missao(string $id): ?array
{
    $s = cg_db()->prepare("SELECT * FROM cg_diretor_missoes WHERE missao_id = ?"); $s->execute([$id]);
    $m = $s->fetch(); if (!$m) return null; $m['alvo'] = $m['alvo'] ? json_decode($m['alvo'], true) : []; return $m;
}
function cg_diretor_etapas(string $missaoId): array
{
    $s = cg_db()->prepare("SELECT * FROM cg_diretor_etapas WHERE missao_id = ? ORDER BY ordem"); $s->execute([$missaoId]);
    return array_map(function ($e) { $e['saida'] = $e['saida'] ? json_decode($e['saida'], true) : null; return $e; }, $s->fetchAll());
}
function cg_diretor_pode_ver(array $m, CgPessoa $p): bool { return $p->master || $m['criado_por'] === $p->slug; }

function cg_diretor_saida(array $m): array
{
    $papeis = cg_diretor_papeis();
    $et = array_map(fn($e) => ['etapa_id' => $e['etapa_id'], 'ordem' => (int)$e['ordem'], 'papel' => $e['papel'], 'nome' => $papeis[$e['papel']]['nome'] ?? $e['papel'],
        'executor_tipo' => $e['executor_tipo'], 'executor_id' => $e['executor_id'], 'opcional' => (bool)$e['opcional'], 'exige_aprovacao' => (bool)$e['exige_aprovacao'],
        'estado' => $e['estado'], 'saida' => $e['saida'], 'motivo' => $e['motivo'], 'tentativas' => (int)$e['tentativas'], 'unidades_uso' => (int)$e['unidades_uso'],
        'decidido_por' => $e['decidido_por'], 'terminado_em' => $e['terminado_em']], cg_diretor_etapas($m['missao_id']));
    return ['missao_id' => $m['missao_id'], 'modelo' => $m['modelo'], 'titulo' => $m['titulo'], 'alvo' => $m['alvo'], 'estado' => $m['estado'],
        'criado_por' => cg_pessoa_publica($m['criado_por']), 'execucoes' => (int)$m['execucoes'], 'limite_execucoes' => (int)$m['limite_execucoes'],
        'unidades_uso' => (int)$m['unidades_uso'], 'campanha_id' => $m['campanha_id'], 'criado_em' => $m['criado_em'], 'atualizado_em' => $m['atualizado_em'], 'etapas' => $et];
}

/* ===================== AÇÕES ===================== */

function cg_diretor_catalogo(CgPessoa $p, array $b): array
{
    $a = cg_diretor_acesso($p);
    $modelos = [];
    foreach (cg_diretor_modelos() as $id => $mo) $modelos[] = ['id' => $id, 'nome' => $mo['nome'], 'exige' => $mo['exige'], 'etapas' => array_map(fn($e) => $e[0], $mo['etapas'])];
    return ['ok' => true, 'executores' => cg_diretor_situacao_executores(), 'modelos' => $modelos, 'pode_executar_agentes' => $p->master, 'pode_aprovar' => $a['aprovar'], 'departamentos' => $a['deps']];
}

function cg_diretor_missao_criar(CgPessoa $p, array $b): array
{
    cg_diretor_acesso($p); cg_limite($p, 'diretor_missao');
    $modelos = cg_diretor_modelos(); $mid = (string)($b['modelo'] ?? '');
    if (!isset($modelos[$mid])) throw new CgErro('Modelo de missão desconhecido.', 'modelo_invalido');
    $mo = $modelos[$mid]; $alvoIn = is_array($b['alvo'] ?? null) ? $b['alvo'] : [];
    $alvo = [];
    if (in_array('produto_id', $mo['exige'], true)) {
        $pid = (string)($alvoIn['produto_id'] ?? ''); if ($pid === '') throw new CgErro('Escolha o produto do Mart.', 'falta_produto');
        $alvo['produto_id'] = $pid;
    }
    if (in_array('texto', $mo['exige'], true)) $alvo['texto'] = cg_texto($alvoIn['texto'] ?? null, 2000, true, 'texto');
    if (!empty($alvoIn['pagina_id'])) {
        $pg = cg_pagina((string)$alvoIn['pagina_id']); if (!$pg) throw new CgErro('Página não encontrada.', 'nao_encontrado', 404);
        if (!in_array(cg_papel_pagina($pg['pagina_id'], $p->slug), ['dono', 'admin', 'editor'], true)) throw new CgErro('Você não faz parte da equipe dessa página.', 'sem_permissao', 403);
        $alvo['pagina_id'] = $pg['pagina_id'];
    }
    if (!empty($alvoIn['contas'])) {
        $contas = array_values(array_unique(array_map('strval', (array)$alvoIn['contas'])));
        foreach ($contas as $x) if (!preg_match('/^[0-9a-f-]{36}$/', $x)) throw new CgErro('Conta de rede inválida.', 'contas_invalidas');
        if (count($contas) > 8) throw new CgErro('No máximo 8 contas.', 'contas_invalidas');
        $alvo['contas'] = $contas;
    }
    $titulo = cg_texto($b['titulo'] ?? null, 160, false, 'titulo') ?: $mo['nome'];
    $limite = max(1, min(50, (int)($b['limite_execucoes'] ?? 20)));
    $id = cg_id('mi'); $db = cg_db();
    $db->beginTransaction();
    try {
        $db->prepare("INSERT INTO cg_diretor_missoes (missao_id, modelo, titulo, alvo, criado_por, limite_execucoes, campanha_id) VALUES (?,?,?,?,?,?,?)")
           ->execute([$id, $mid, $titulo, json_encode($alvo, JSON_UNESCAPED_UNICODE), $p->slug, $limite, $mid === 'lancamento_produto' ? cg_id('cp') : null]);
        $papeis = cg_diretor_papeis(); $ins = $db->prepare("INSERT INTO cg_diretor_etapas (etapa_id, missao_id, ordem, papel, executor_tipo, executor_id, departamento, opcional, exige_aprovacao) VALUES (?,?,?,?,?,?,?,?,?)");
        foreach ($mo['etapas'] as $i => [$papel, $opc, $aprov]) {
            $d = $papeis[$papel]; $ins->execute([cg_id('et'), $id, $i + 1, $papel, $d['executor_tipo'], $d['executor_id'], $d['departamento'], (int)$opc, (int)$aprov]);
        }
        $db->commit();
    } catch (\Throwable $e) { $db->rollBack(); throw $e; }
    $m = cg_diretor_missao($id);
    cg_auditar($p->slug, 'diretor_missao_criar', 'missao', $id, ['modelo' => $mid, 'alvo' => $alvo]);
    cg_evento('growth.mission.created', $p->slug, 'missao', $id, ['modelo' => $mid, 'alvo' => $alvo], "mission.created:$id", 1, 'growth-director');
    if ($m['campanha_id']) cg_evento('growth.campaign.created', $p->slug, 'campanha', $m['campanha_id'], ['missao_id' => $id, 'produto_id' => $alvo['produto_id'] ?? null, 'canal' => 'community'], "campaign.created:{$m['campanha_id']}", 1, 'growth-director');
    return ['ok' => true, 'missao' => cg_diretor_saida($m)];
}

function cg_diretor_missoes_listar(CgPessoa $p, array $b): array
{
    cg_diretor_acesso($p);
    $sql = "SELECT * FROM cg_diretor_missoes" . ($p->master ? '' : ' WHERE criado_por = ?') . " ORDER BY atualizado_em DESC LIMIT 50";
    $s = cg_db()->prepare($sql); $s->execute($p->master ? [] : [$p->slug]);
    return ['ok' => true, 'missoes' => array_map(function ($m) { $m['alvo'] = $m['alvo'] ? json_decode($m['alvo'], true) : []; return cg_diretor_saida($m); }, $s->fetchAll())];
}

function cg_diretor_missao_ver(CgPessoa $p, array $b): array
{
    cg_diretor_acesso($p);
    $m = cg_diretor_missao((string)($b['missao_id'] ?? '')); if (!$m || !cg_diretor_pode_ver($m, $p)) throw new CgErro('Missão não encontrada.', 'nao_encontrado', 404);
    return ['ok' => true, 'missao' => cg_diretor_saida($m)];
}

function cg_diretor_missao_cancelar(CgPessoa $p, array $b): array
{
    cg_diretor_acesso($p);
    $m = cg_diretor_missao((string)($b['missao_id'] ?? '')); if (!$m || !cg_diretor_pode_ver($m, $p)) throw new CgErro('Missão não encontrada.', 'nao_encontrado', 404);
    if (in_array($m['estado'], ['concluida', 'cancelada'], true)) throw new CgErro('Esta missão já terminou.', 'estado_invalido', 409);
    $db = cg_db();
    $db->prepare("UPDATE cg_diretor_missoes SET estado = 'cancelada' WHERE missao_id = ?")->execute([$m['missao_id']]);
    $db->prepare("UPDATE cg_diretor_etapas SET estado = 'pulada', motivo = 'Missão cancelada.' WHERE missao_id = ? AND estado IN ('pendente','aguardando_aprovacao')")->execute([$m['missao_id']]);
    cg_auditar($p->slug, 'diretor_missao_cancelar', 'missao', $m['missao_id']);
    cg_evento('growth.mission.cancelled', $p->slug, 'missao', $m['missao_id'], [], "mission.cancelled:{$m['missao_id']}", 1, 'growth-director');
    return ['ok' => true, 'missao' => cg_diretor_saida(cg_diretor_missao($m['missao_id']))];
}

/** Avança a missão: executa etapas pendentes em ordem até precisar de um humano, falhar ou terminar. */
function cg_diretor_missao_avancar(CgPessoa $p, array $b): array
{
    $acesso = cg_diretor_acesso($p); cg_limite($p, 'diretor_avancar');
    $m = cg_diretor_missao((string)($b['missao_id'] ?? '')); if (!$m || !cg_diretor_pode_ver($m, $p)) throw new CgErro('Missão não encontrada.', 'nao_encontrado', 404);
    if (in_array($m['estado'], ['concluida', 'cancelada', 'falhou'], true)) throw new CgErro('Esta missão já terminou.', 'estado_invalido', 409);
    $db = cg_db(); $passos = 0; $avisos = [];
    foreach (cg_diretor_etapas($m['missao_id']) as $e) {
        if (in_array($e['estado'], ['ok', 'pulada', 'recusada'], true)) continue;
        if ($e['estado'] === 'falhou' && $e['opcional']) continue;
        if ($e['estado'] === 'executando' && $e['iniciado_em'] && strtotime($e['iniciado_em'] . ' UTC') < time() - 600) {
            // execução interrompida (queda do servidor no meio): não fica travada para sempre; vira falha que pode ser repetida
            $db->prepare("UPDATE cg_diretor_etapas SET estado = 'falhou', motivo = 'Execução interrompida. Tente de novo.', terminado_em = UTC_TIMESTAMP() WHERE etapa_id = ? AND estado = 'executando'")->execute([$e['etapa_id']]);
            if ($e['opcional']) continue; break;
        }
        if (in_array($e['estado'], ['aguardando_aprovacao', 'falhou', 'executando'], true)) break;   // precisa de alguém (ou já está rodando)
        if (++$passos > CG_DIRETOR_MAX_PASSOS) break;
        // trava da etapa (duas abas clicando "avançar" ao mesmo tempo não executam o agente duas vezes)
        $trava = $db->prepare("UPDATE cg_diretor_etapas SET estado = 'executando', iniciado_em = UTC_TIMESTAMP(), tentativas = tentativas + 1 WHERE etapa_id = ? AND estado = 'pendente'");
        $trava->execute([$e['etapa_id']]); if ($trava->rowCount() === 0) break;
        try { $r = cg_diretor_executar_etapa($e, $m, $p, $acesso); }
        catch (CgErro $x) { $r = ['estado' => 'falhou', 'motivo' => $x->getMessage()]; }
        catch (\Throwable $x) { error_log('[growth-director] ' . $x->getMessage()); $r = ['estado' => 'falhou', 'motivo' => 'Falha inesperada nesta etapa (detalhe no log do servidor).']; }
        $estado = $r['estado']; $uso = (int)($r['unidades'] ?? 0);
        if ($estado === 'pendente') {   // devolvida sem executar (ex.: aguarda o Master) — não conta tentativa
            $db->prepare("UPDATE cg_diretor_etapas SET estado = 'pendente', tentativas = tentativas - 1, motivo = ? WHERE etapa_id = ?")->execute([$r['motivo'] ?? null, $e['etapa_id']]);
            $avisos[] = $r['motivo'] ?? ''; break;
        }
        $db->prepare("UPDATE cg_diretor_etapas SET estado = ?, saida = ?, motivo = ?, unidades_uso = unidades_uso + ?, terminado_em = IF(? IN ('ok','falhou','pulada'), UTC_TIMESTAMP(), NULL) WHERE etapa_id = ?")
           ->execute([$estado, isset($r['saida']) ? json_encode($r['saida'], JSON_UNESCAPED_UNICODE) : null, isset($r['motivo']) ? mb_substr((string)$r['motivo'], 0, 300) : null, $uso, $estado, $e['etapa_id']]);
        if ($uso) $db->prepare("UPDATE cg_diretor_missoes SET execucoes = execucoes + 1, unidades_uso = unidades_uso + ? WHERE missao_id = ?")->execute([$uso, $m['missao_id']]);
        cg_auditar($p->slug, 'diretor_etapa', 'etapa', $e['etapa_id'], ['papel' => $e['papel'], 'executor' => $e['executor_id'], 'estado' => $estado]);
        if (in_array($estado, ['ok', 'falhou'], true))
            cg_evento($estado === 'ok' ? 'growth.mission.step.completed' : 'growth.mission.step.failed', $p->slug, 'etapa', $e['etapa_id'],
                ['missao_id' => $m['missao_id'], 'papel' => $e['papel'], 'executor' => $e['executor_id'], 'motivo' => $r['motivo'] ?? null], "step.$estado:{$e['etapa_id']}:{$e['tentativas']}", 1, 'growth-director');
        if ($estado === 'falhou' && !$e['opcional']) break;
        if ($estado === 'aguardando_aprovacao') break;
        $m = cg_diretor_missao($m['missao_id']);
    }
    cg_diretor_recalcular_estado($m['missao_id'], $p->slug);
    return ['ok' => true, 'missao' => cg_diretor_saida(cg_diretor_missao($m['missao_id'])), 'avisos' => array_values(array_filter($avisos))];
}

/** Estado da missão a partir das etapas. */
function cg_diretor_recalcular_estado(string $missaoId, string $ator): void
{
    $m = cg_diretor_missao($missaoId); if (!$m || $m['estado'] === 'cancelada') return;
    $et = cg_diretor_etapas($missaoId); $novo = 'em_andamento';
    if (array_filter($et, fn($e) => $e['estado'] === 'falhou' && !$e['opcional'])) $novo = 'falhou';
    elseif (array_filter($et, fn($e) => $e['estado'] === 'recusada' && !$e['opcional'])) $novo = 'falhou';
    elseif (array_filter($et, fn($e) => $e['estado'] === 'aguardando_aprovacao')) $novo = 'aguardando_aprovacao';
    elseif (!array_filter($et, fn($e) => in_array($e['estado'], ['pendente', 'executando'], true))) $novo = 'concluida';
    if ($novo === $m['estado']) return;
    cg_db()->prepare("UPDATE cg_diretor_missoes SET estado = ? WHERE missao_id = ?")->execute([$novo, $missaoId]);
    if (in_array($novo, ['concluida', 'falhou'], true))
        cg_evento('growth.mission.' . ($novo === 'concluida' ? 'completed' : 'failed'), $ator, 'missao', $missaoId, ['modelo' => $m['modelo']], "mission.$novo:$missaoId", 1, 'growth-director');
}

/** Executa UMA etapa delegando ao executor existente. Devolve ['estado', 'saida'?, 'motivo'?, 'unidades'?]. */
function cg_diretor_executar_etapa(array $e, array $m, CgPessoa $p, array $acesso): array
{
    if ($e['departamento'] && !in_array($e['departamento'], $acesso['deps'], true))
        return ['estado' => 'pendente', 'motivo' => 'Esta etapa é do departamento ' . $e['departamento'] . ', que não está liberado para você.'];
    switch ($e['executor_tipo']) {
        case 'mart':
            $prod = cg_mart_produto((string)($m['alvo']['produto_id'] ?? ''));
            if (!$prod) return ['estado' => 'falhou', 'motivo' => 'Produto não encontrado ou inativo no Polaris Mart.'];
            if (empty($prod['disponivel'])) return ['estado' => 'falhou', 'motivo' => 'Produto sem estoque no Polaris Mart.'];
            return ['estado' => 'ok', 'saida' => ['produto_id' => $prod['produto_id'], 'nome' => $prod['nome'], 'preco_dolar' => $prod['preco_dolar'], 'tipo' => $prod['tipo'], 'disponivel' => true]];

        case 'app_agente':
            if (!$p->master) return ['estado' => 'pendente', 'motivo' => 'Executar agentes do Polaris é do Master Admin (regra original). A missão espera o Master avançar.'];
            if ((int)$m['execucoes'] >= (int)$m['limite_execucoes']) return ['estado' => 'falhou', 'motivo' => 'Limite de execuções desta missão atingido.'];
            if (!function_exists('polaris_agente_executar')) return ['estado' => 'falhou', 'motivo' => 'Executor original dos agentes indisponível.'];
            $ag = polaris_agentes_carregar()[$e['executor_id']] ?? null;
            if (!$ag) return ['estado' => 'falhou', 'motivo' => 'Agente ' . $e['executor_id'] . ' não existe neste Polaris.'];
            if (empty($ag['implementado'])) return ['estado' => 'falhou', 'motivo' => 'O agente ' . ($ag['nome'] ?? $e['executor_id']) . ' ainda não tem executor.'];
            [$ok, $resumo] = polaris_agente_executar($e['executor_id']);   // executor ORIGINAL: trava, log e última execução do próprio agente
            return ['estado' => $ok ? 'ok' : 'falhou', 'saida' => ['agente' => $e['executor_id'], 'resumo' => mb_substr((string)$resumo, 0, 1500)], 'motivo' => $ok ? null : mb_substr((string)$resumo, 0, 300), 'unidades' => 1];

        case 'vs_agente':
            if (!cg_diretor_vs_ligado()) return ['estado' => $e['opcional'] ? 'pulada' : 'falhou', 'motivo' => 'O Stars Polaris Studio ainda não está ligado a este Polaris (configuração do dono).'];
            if ($e['executor_id'] === 'publicacao') {
                if (empty($m['alvo']['contas'])) return ['estado' => 'pulada', 'motivo' => 'Nenhuma conta de rede escolhida para esta missão.'];
                if (!cg_diretor_conteudo_publicado($e['missao_id'])) return ['estado' => 'falhou', 'motivo' => 'Não há publicação da missão para distribuir.'];
                return ['estado' => 'aguardando_aprovacao', 'saida' => ['contas' => $m['alvo']['contas']], 'motivo' => 'Pronto para pedir a distribuição. Exige aprovação aqui e, depois, do aprovador no Stars Polaris Studio.'];
            }
            return ['estado' => $e['opcional'] ? 'pulada' : 'falhou', 'motivo' => 'Peça visual automática pelo Studio ainda não ligada a missões (use uma peça da biblioteca do Studio).'];

        case 'community':
            if ($e['executor_id'] === 'community.publicar') {
                $texto = cg_diretor_rascunho($m, $e['missao_id']);
                $rascunho = ['destino' => !empty($m['alvo']['pagina_id']) ? 'pagina' : 'perfil', 'destino_id' => $m['alvo']['pagina_id'] ?? null, 'texto' => $texto,
                             'tipo' => !empty($m['alvo']['produto_id']) ? 'vitrine' : 'texto', 'produto_ids' => !empty($m['alvo']['produto_id']) ? [$m['alvo']['produto_id']] : []];
                return ['estado' => 'aguardando_aprovacao', 'saida' => ['rascunho' => $rascunho], 'motivo' => 'Rascunho pronto. Publicar exige aprovação humana.'];
            }
            if ($e['executor_id'] === 'community.metricas') {
                $cid = cg_diretor_conteudo_publicado($m['missao_id']);
                if (!$cid) return ['estado' => 'falhou', 'motivo' => 'Nenhuma publicação desta missão para acompanhar.'];
                return ['estado' => 'ok', 'saida' => cg_diretor_metricas($cid)];
            }
    }
    return ['estado' => 'falhou', 'motivo' => 'Executor desconhecido.'];
}

/** Rascunho sem IA: monta o texto a partir de dados reais (produto do Mart, resumo dos agentes). Quem aprova pode editar. */
function cg_diretor_rascunho(array $m, string $missaoId): string
{
    if (!empty($m['alvo']['texto'])) return (string)$m['alvo']['texto'];
    $prod = null;
    foreach (cg_diretor_etapas($missaoId) as $x) if ($x['papel'] === 'verificar_produto' && $x['estado'] === 'ok') $prod = $x['saida'];
    if (!$prod) return '';
    return 'Novidade no Polaris Mart: ' . $prod['nome'] . '. Por US$ ' . number_format((float)$prod['preco_dolar'], 2, ',', '.') . '. Veja na vitrine abaixo.';
}
function cg_diretor_conteudo_publicado(string $missaoId): ?string
{
    foreach (cg_diretor_etapas($missaoId) as $x) if ($x['papel'] === 'post_community' && $x['estado'] === 'ok') return $x['saida']['conteudo_id'] ?? null;
    return null;
}
function cg_diretor_metricas(string $conteudoId): array
{
    $db = cg_db(); $n = fn($sql) => (function () use ($db, $sql, $conteudoId) { $s = $db->prepare($sql); $s->execute([$conteudoId]); return (int)$s->fetchColumn(); })();
    return ['conteudo_id' => $conteudoId, 'curtidas' => $n("SELECT COUNT(*) FROM cg_curtidas WHERE conteudo_id = ?"),
            'comentarios' => $n("SELECT COUNT(*) FROM cg_comentarios WHERE conteudo_id = ? AND estado = 'publicado'"),
            'compartilhamentos' => $n("SELECT COUNT(*) FROM cg_conteudos WHERE compartilha_origem = 'cg' AND compartilha_id = ? AND estado = 'publicado'"), 'medido_em' => cg_agora()];
}

/** Humano decide uma etapa que espera aprovação. Aprovar a publicação publica DE VERDADE pela ação da Community, em nome de quem aprovou. */
function cg_diretor_etapa_decidir(CgPessoa $p, array $b): array
{
    $acesso = cg_diretor_acesso($p);
    $s = cg_db()->prepare("SELECT * FROM cg_diretor_etapas WHERE etapa_id = ?"); $s->execute([(string)($b['etapa_id'] ?? '')]); $e = $s->fetch();
    if (!$e) throw new CgErro('Etapa não encontrada.', 'nao_encontrado', 404);
    $m = cg_diretor_missao($e['missao_id']); if (!$m || !cg_diretor_pode_ver($m, $p)) throw new CgErro('Etapa não encontrada.', 'nao_encontrado', 404);
    if ($e['estado'] !== 'aguardando_aprovacao') throw new CgErro('Esta etapa não está esperando aprovação.', 'estado_invalido', 409);
    if (!$acesso['aprovar'] || ($e['departamento'] && !in_array($e['departamento'], $acesso['deps'], true))) throw new CgErro('Você não pode aprovar neste departamento.', 'sem_permissao', 403);
    $aprovar = ($b['aprovar'] ?? false) === true; $db = cg_db();
    // trava: só uma decisão vale
    $t = $db->prepare("UPDATE cg_diretor_etapas SET estado = 'executando', decidido_por = ? WHERE etapa_id = ? AND estado = 'aguardando_aprovacao'"); $t->execute([$p->slug, $e['etapa_id']]);
    if ($t->rowCount() === 0) throw new CgErro('Outra pessoa já decidiu esta etapa.', 'estado_invalido', 409);
    $saida = $e['saida'] ? json_decode($e['saida'], true) : [];
    if (!$aprovar) {
        $db->prepare("UPDATE cg_diretor_etapas SET estado = 'recusada', motivo = ?, terminado_em = UTC_TIMESTAMP() WHERE etapa_id = ?")->execute([mb_substr('Recusada: ' . (string)($b['motivo'] ?? ''), 0, 300), $e['etapa_id']]);
    } else {
        try {
            if ($e['executor_id'] === 'community.publicar') {
                $r = $saida['rascunho'] ?? [];
                if (isset($b['texto'])) $r['texto'] = (string)$b['texto'];                     // quem aprova pode ajustar o texto
                $pub = cg_acao_publicar($p, $r);                                               // ação REAL da Community (limites, permissões de página, eventos)
                $saida['conteudo_id'] = $pub['conteudo']['id']; $saida['publicado_por'] = $p->slug;
                $db->prepare("UPDATE cg_conteudos SET campanha_id = ? WHERE conteudo_id = ?")->execute([$m['campanha_id'], $saida['conteudo_id']]);
                $estado = 'ok'; $motivo = null;
            } elseif ($e['executor_id'] === 'publicacao') {
                $cid = cg_diretor_conteudo_publicado($m['missao_id']);
                $r = cg_acao_distribuir($p, ['id' => $cid, 'contas' => $saida['contas'] ?? [], 'somente_texto' => true]);   // ação REAL da distribuição
                $saida['distribuicao_id'] = $r['distribuicao']['distribuicao_id']; $saida['estado_studio'] = $r['distribuicao']['estado'];
                $estado = in_array($r['distribuicao']['estado'], ['falhou', 'erro_envio'], true) ? 'falhou' : 'ok';
                $motivo = $estado === 'ok' ? 'Pedido entregue ao Stars Polaris Studio; sai na rede quando o aprovador do Studio aprovar.' : ($r['distribuicao']['erro'] ?? 'O Studio não aceitou o pedido.');
            } else { $estado = 'pulada'; $motivo = 'Aprovado, mas o executor (' . $e['executor_id'] . ') ainda não está ligado.'; }
        } catch (CgErro $x) {
            $db->prepare("UPDATE cg_diretor_etapas SET estado = 'aguardando_aprovacao', decidido_por = NULL WHERE etapa_id = ?")->execute([$e['etapa_id']]);
            throw $x;
        }
        $db->prepare("UPDATE cg_diretor_etapas SET estado = ?, saida = ?, motivo = ?, terminado_em = UTC_TIMESTAMP() WHERE etapa_id = ?")
           ->execute([$estado, json_encode($saida, JSON_UNESCAPED_UNICODE), $motivo, $e['etapa_id']]);
    }
    cg_auditar($p->slug, 'diretor_etapa_decidir', 'etapa', $e['etapa_id'], ['aprovar' => $aprovar, 'papel' => $e['papel']]);
    cg_evento($aprovar ? 'growth.mission.step.approved' : 'growth.mission.step.rejected', $p->slug, 'etapa', $e['etapa_id'], ['missao_id' => $m['missao_id'], 'papel' => $e['papel'], 'conteudo_id' => $saida['conteudo_id'] ?? null], "step.decided:{$e['etapa_id']}", 1, 'growth-director');
    cg_diretor_recalcular_estado($m['missao_id'], $p->slug);
    return ['ok' => true, 'missao' => cg_diretor_saida(cg_diretor_missao($m['missao_id']))];
}

/** Tentar de novo uma etapa que falhou (até 3 tentativas). */
function cg_diretor_etapa_repetir(CgPessoa $p, array $b): array
{
    cg_diretor_acesso($p);
    $s = cg_db()->prepare("SELECT * FROM cg_diretor_etapas WHERE etapa_id = ?"); $s->execute([(string)($b['etapa_id'] ?? '')]); $e = $s->fetch();
    if (!$e) throw new CgErro('Etapa não encontrada.', 'nao_encontrado', 404);
    $m = cg_diretor_missao($e['missao_id']); if (!$m || !cg_diretor_pode_ver($m, $p)) throw new CgErro('Etapa não encontrada.', 'nao_encontrado', 404);
    if ($e['estado'] !== 'falhou') throw new CgErro('Só dá para repetir uma etapa que falhou.', 'estado_invalido', 409);
    if ((int)$e['tentativas'] >= CG_DIRETOR_MAX_TENTATIVAS) throw new CgErro('Esta etapa já foi tentada ' . CG_DIRETOR_MAX_TENTATIVAS . ' vezes.', 'tentativas', 409);
    cg_db()->prepare("UPDATE cg_diretor_etapas SET estado = 'pendente', motivo = NULL WHERE etapa_id = ?")->execute([$e['etapa_id']]);
    if ($m['estado'] === 'falhou') cg_db()->prepare("UPDATE cg_diretor_missoes SET estado = 'em_andamento' WHERE missao_id = ?")->execute([$m['missao_id']]);
    cg_auditar($p->slug, 'diretor_etapa_repetir', 'etapa', $e['etapa_id']);
    return cg_diretor_missao_avancar($p, ['missao_id' => $m['missao_id']]);
}

/** Ponto de entrada chamado pelo gancho do polaris.legacy.php para ações `cgd_*`. */
function cg_diretor_atender(string $acao, $corpo): void
{
    $corpo = is_array($corpo) ? $corpo : [];
    $mapa = ['cgd_catalogo' => 'cg_diretor_catalogo', 'cgd_missao_criar' => 'cg_diretor_missao_criar', 'cgd_missoes_listar' => 'cg_diretor_missoes_listar',
             'cgd_missao_ver' => 'cg_diretor_missao_ver', 'cgd_missao_avancar' => 'cg_diretor_missao_avancar', 'cgd_missao_cancelar' => 'cg_diretor_missao_cancelar',
             'cgd_etapa_decidir' => 'cg_diretor_etapa_decidir', 'cgd_etapa_repetir' => 'cg_diretor_etapa_repetir'];
    try {
        if (!isset($mapa[$acao])) throw new CgErro('Ação desconhecida.', 'acao_desconhecida', 404);
        cg_exigir_sistema_ligado();
        $p = cg_pessoa_atual(); cg_limite($p, 'geral');
        cg_json_saida(($mapa[$acao])($p, $corpo));
    } catch (CgErro $e) {
        cg_json_saida(['ok' => false, 'erro' => $e->getMessage(), 'codigo' => $e->codigo], $e->http);
    } catch (\Throwable $e) {
        error_log('[growth-director] ' . $acao . ': ' . $e->getMessage() . ' @ ' . $e->getFile() . ':' . $e->getLine());
        cg_json_saida(['ok' => false, 'erro' => 'Não consegui concluir agora. Tente de novo em instantes.', 'codigo' => 'erro_interno'], 500);
    }
}
