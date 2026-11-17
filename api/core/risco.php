<?php
// api/core/risco.php — decide, ação por ação, se exige confirmação por
// clique. O padrão de módulo (risco_padrao em modulos.php) é grosso
// demais sozinho: Security mistura leitura (status do kill switch,
// listar admins, ver auditoria — o painel admin chama isso sozinho ao
// carregar a tela, sem nunca mandar 'confirmado') com ação de verdade
// (ativar kill switch, revogar admin). Tratar o módulo inteiro como
// "risco alto" quebraria a tela de admin carregando status sozinha.
//
// Prioridade: ação em ACOES_RISCO_ALTO sempre exige, não importa o
// módulo; ação em ACOES_LEITURA_SEM_CONFIRMACAO nunca exige, mesmo
// dentro de um módulo 'alto'; qualquer outra ação cai no padrão do
// módulo (relevante pra Bank/Pay, Fase 2 seguinte — lá SIM toda ação é
// transação de verdade, o padrão de módulo já cobre certo).

define('POLARIS_CORE_ACOES_RISCO_ALTO', [
    'master_kill_switch_ativar',
    'master_kill_switch_desativar',
    'master_modo_definir',
    'master_criar_admin',
    'master_renovar_admin',
    'master_revogar_admin',
    // 3.0-rewards: 'rewards' é módulo 'normal' (a maioria das ações é só
    // consulta/geração de código — não faria sentido todo mundo confirmar
    // só pra ver o próprio saldo), mas resgate e crédito de pontos movem
    // valor de verdade — listadas aqui de propósito, não herdam o padrão
    // do módulo.
    'rewards_resgatar',
    'rewards_creditar_cashback',
    'rewards_marcar_indicacao_convertida',
    'mart_comprar',
    'mart_salvar_produto',
    'pix_deposito',
    'depositar_pix',
    'pix_saque',
    'sacar_pix',
    'pix_liquidar',
    'transferir',
    'transfer',
]);

define('POLARIS_CORE_ACOES_LEITURA_SEM_CONFIRMACAO', [
    'master_kill_switch_status',
    'master_modo_status',
    'master_listar_admins',
    'ver_auditoria',
    'ver_quem_esta_online',
    // 3.0-pay: só lista links já criados, não move dinheiro nenhum — sem
    // isso aqui, herdaria o padrão 'alto' do módulo pay e exigiria
    // confirmação só pra ABRIR a tela de listagem (mesmo bug já corrigido
    // pro Security com master_kill_switch_status/master_listar_admins).
    'mp_listar_links_pagamento',
    'mart_catalogo',
    'meu_extrato',
    'meu_saldo_extra',
    'carteira',
    'wallet',
    'comprovantes_listar',
]);

function polaris_core_exige_confirmacao($moduloSlug, $acaoSolicitada) {
    if (in_array($acaoSolicitada, POLARIS_CORE_ACOES_RISCO_ALTO, true)) return true;
    if (in_array($acaoSolicitada, POLARIS_CORE_ACOES_LEITURA_SEM_CONFIRMACAO, true)) return false;
    return (POLARIS_CORE_MODULOS[$moduloSlug]['risco_padrao'] ?? 'normal') === 'alto';
}
