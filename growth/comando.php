<?php
declare(strict_types=1);

/**
 * COMANDO (Growth fase 9) — painel de comando do admin com números REAIS, lidos do banco na hora.
 * Não guarda nada: cada chamada consulta as tabelas cg_*. Os alertas são derivados dos mesmos números.
 * Somente admin; criança já é barrada em cg_pessoa_atual.
 */

/** Contagem agrupada por estado de uma tabela. Nome da tabela e coluna vêm do código, nunca do usuário. */
function cg_comando_por_estado(string $tabela, string $coluna = 'estado', string $onde = '1=1'): array
{
    $st = cg_db()->query("SELECT {$coluna} AS chave, COUNT(*) AS n FROM {$tabela} WHERE {$onde} GROUP BY {$coluna}");
    $saida = [];
    foreach ($st->fetchAll() as $r) $saida[(string)$r['chave']] = (int)$r['n'];
    return $saida;
}

function cg_comando_um(string $sql): float
{
    return (float) cg_db()->query($sql)->fetchColumn();
}

function cg_acao_comando_resumo(CgPessoa $p, array $b): array
{
    if (!$p->admin) throw new CgErro('Só o admin vê o comando.', 'sem_permissao', 403);
    $db = cg_db();

    $conteudos = cg_comando_por_estado('cg_conteudos');
    $denuncias = cg_comando_por_estado('cg_denuncias');
    $entregas = cg_comando_por_estado('cg_entregas');
    $pedidos = cg_comando_por_estado('cg_pedidos');
    $criadores = cg_comando_por_estado('cg_criadores', 'ativo');
    $assinaturas = cg_comando_por_estado('cg_assinaturas_criador');
    $gorjetas = cg_comando_por_estado('cg_gorjetas');
    $missoes = cg_comando_por_estado('cg_diretor_missoes');
    $etapas = cg_comando_por_estado('cg_diretor_etapas');
    $distribuicoes = cg_comando_por_estado('cg_distribuicoes');
    $leads = cg_comando_por_estado('cg_leads');
    $paginas = cg_comando_por_estado('cg_paginas');
    $grupos = cg_comando_por_estado('cg_grupos');

    $receita = [];
    foreach ($db->query("SELECT origem_tipo, estado, COUNT(*) n, SUM(bruto_centavos) b, SUM(comissao_centavos) c, SUM(liquido_centavos) l
                         FROM cg_receita GROUP BY origem_tipo, estado")->fetchAll() as $r) {
        $receita[$r['origem_tipo']][$r['estado']] = ['quantidade' => (int)$r['n'], 'bruto_usd' => round((int)$r['b'] / 100, 2),
            'comissao_usd' => round((int)$r['c'] / 100, 2), 'liquido_usd' => round((int)$r['l'] / 100, 2)];
    }
    $apuradas = 0; $estornadas = 0; $bruto = 0.0; $comissao = 0.0;
    foreach ($receita as $porEstado) {
        foreach ($porEstado as $estado => $v) {
            if ($estado === 'apurada') { $apuradas += $v['quantidade']; $bruto += $v['bruto_usd']; $comissao += $v['comissao_usd']; }
            else $estornadas += $v['quantidade'];
        }
    }

    $pagoMart = cg_comando_um("SELECT COALESCE(SUM(valor_usd),0) FROM cg_pedidos WHERE estado IN ('pago','enviado','concluido')");
    $mensalAtiva = cg_comando_um("SELECT COALESCE(SUM(valor_usd),0) FROM cg_assinaturas_criador WHERE estado = 'ativa'");
    $gorjetasConf = cg_comando_um("SELECT COALESCE(SUM(valor_usd),0) FROM cg_gorjetas WHERE estado = 'confirmada'");
    $eventos24h = (int) cg_comando_um("SELECT COUNT(*) FROM cg_eventos WHERE ocorrido_em >= UTC_TIMESTAMP() - INTERVAL 24 HOUR");
    $pedidosAntigos = (int) cg_comando_um("SELECT COUNT(*) FROM cg_pedidos WHERE estado = 'aguardando_pagamento' AND criado_em < UTC_TIMESTAMP() - INTERVAL 48 HOUR");

    $n = static fn(array $a, string $k): int => (int)($a[$k] ?? 0);
    $alertas = [];
    $add = static function (string $nivel, string $titulo, int $qtd, string $onde) use (&$alertas) {
        if ($qtd > 0) $alertas[] = ['nivel' => $nivel, 'titulo' => $titulo, 'quantidade' => $qtd, 'onde' => $onde];
    };
    $add('critico', 'Entregas ao Revenue Engine que falharam de vez', $n($entregas, 'falhou'), 'Entrega de eventos: reenviar ou corrigir o segredo');
    $add('atencao', 'Denúncias aguardando decisão', $n($denuncias, 'pendente'), 'Moderação');
    $add('atencao', 'Distribuições com erro de envio ao Stars Polaris Studio', $n($distribuicoes, 'erro_envio'), 'Distribuição: reenviar com a mesma chave');
    $add('atencao', 'Missões do Director aguardando aprovação', $n($missoes, 'aguardando_aprovacao'), 'Growth Director');
    $add('atencao', 'Etapas do Director aguardando aprovação', $n($etapas, 'aguardando_aprovacao'), 'Growth Director: decidir a etapa');
    $add('atencao', 'Pedidos sem pagamento há mais de 48 horas', $pedidosAntigos, 'Mart: confirmar ou cancelar');

    return [
        'ok' => true,
        'atualizado_em' => gmdate('Y-m-d H:i:s'),
        'comunidade' => ['conteudos_publicados' => $n($conteudos, 'publicado'), 'em_moderacao' => $n($conteudos, 'em_moderacao'),
            'denuncias_pendentes' => $n($denuncias, 'pendente'), 'paginas_ativas' => $n($paginas, 'ativa'), 'grupos_ativos' => $n($grupos, 'ativo'),
            'eventos_ultimas_24h' => $eventos24h],
        'mart' => ['pedidos_aguardando' => $n($pedidos, 'aguardando_pagamento'), 'pedidos_pagos' => $n($pedidos, 'pago'),
            'pedidos_enviados' => $n($pedidos, 'enviado'), 'pedidos_concluidos' => $n($pedidos, 'concluido'),
            'pedidos_reembolsados' => $n($pedidos, 'reembolsado'), 'valor_pago_usd' => round($pagoMart, 2)],
        'criadores' => ['criadores_ativos' => $n($criadores, '1'), 'assinaturas_ativas' => $n($assinaturas, 'ativa'),
            'assinaturas_aguardando' => $n($assinaturas, 'aguardando_pagamento'), 'receita_mensal_ativa_usd' => round($mensalAtiva, 2),
            'gorjetas_confirmadas' => $n($gorjetas, 'confirmada'), 'gorjetas_confirmadas_usd' => round($gorjetasConf, 2),
            'gorjetas_aguardando' => $n($gorjetas, 'aguardando_pagamento')],
        'receita' => ['apuradas' => $apuradas, 'estornadas' => $estornadas, 'bruto_apurado_usd' => round($bruto, 2),
            'comissao_apurada_usd' => round($comissao, 2), 'por_origem' => $receita],
        'entrega' => ['pendentes' => $n($entregas, 'pendente'), 'entregues' => $n($entregas, 'entregue'), 'falharam' => $n($entregas, 'falhou')],
        'director' => ['missoes_em_andamento' => $n($missoes, 'em_andamento'), 'missoes_aguardando' => $n($missoes, 'aguardando_aprovacao'),
            'missoes_concluidas' => $n($missoes, 'concluida'), 'missoes_falharam' => $n($missoes, 'falhou')],
        'distribuicao' => ['publicadas' => $n($distribuicoes, 'publicada'), 'agendadas' => $n($distribuicoes, 'agendada'),
            'aguardando_aprovacao' => $n($distribuicoes, 'aguardando_aprovacao'), 'com_erro' => $n($distribuicoes, 'erro_envio') + $n($distribuicoes, 'falhou')],
        'leads' => ['novos' => $n($leads, 'novo'), 'contatados' => $n($leads, 'contatado'), 'convertidos' => $n($leads, 'convertido')],
        'alertas' => $alertas,
    ];
}
