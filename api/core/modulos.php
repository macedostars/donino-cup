<?php
// api/core/modulos.php — catálogo dos módulos do ecossistema (rotas do
// pacote 3.0). 'business' fica de fora do catálogo ativo por enquanto:
// Fase 3 é um agregador que depende de Store+Pay+Bank terem dado real,
// nada pra rotear ainda.
define('POLARIS_CORE_MODULOS', [
    'ai'       => ['nome' => 'Polaris AI',       'risco_padrao' => 'normal', 'nivel_padrao_sem_registro' => 'execucao'],
    'store'    => ['nome' => 'Polaris Store',     'risco_padrao' => 'normal', 'nivel_padrao_sem_registro' => 'nenhum'],
    'mart'     => ['nome' => 'Polaris Mart',      'risco_padrao' => 'normal', 'nivel_padrao_sem_registro' => 'execucao'],
    'bank'     => ['nome' => 'Polaris Bank',      'risco_padrao' => 'alto',   'nivel_padrao_sem_registro' => 'nenhum'],
    'pay'      => ['nome' => 'Polaris Pay',       'risco_padrao' => 'alto',   'nivel_padrao_sem_registro' => 'nenhum'],
    'security' => ['nome' => 'Polaris Security',  'risco_padrao' => 'alto',   'nivel_padrao_sem_registro' => 'nenhum'],
    // 3.0-rewards: diferente de store/security/pay (ferramentas internas,
    // padrão 'nenhum' até o admin liberar pessoa a pessoa), Rewards é
    // recurso de todo usuário comum — gerar o próprio código de indicação,
    // ver o próprio saldo de pontos. Mesmo padrão de 'ai': 'execucao'
    // liberado pra todo mundo autenticado, sem exigir concessão manual.
    // As ações admin (creditar cashback, marcar indicação paga, listar
    // todo mundo) continuam com o bypass de admin de sempre.
    'rewards'  => ['nome' => 'Polaris Rewards',   'risco_padrao' => 'normal', 'nivel_padrao_sem_registro' => 'execucao'],
]);

function polaris_core_modulo_existe($moduloSlug) {
    return array_key_exists($moduloSlug, POLARIS_CORE_MODULOS);
}

// Idempotente — pode rodar em toda requisição sem custo relevante
// (INSERT IGNORE), garante que 'modulos' sempre reflita o catálogo acima
// mesmo se alguém rodar schema.sql de novo do zero.
function polaris_core_seed_modulos() {
    $pdo = polaris_core_db();
    if ($pdo === null) return;
    $stmt = $pdo->prepare(
        'INSERT IGNORE INTO modulos (modulo_slug, nome, risco_padrao) VALUES (:slug, :nome, :risco)'
    );
    foreach (POLARIS_CORE_MODULOS as $slug => $info) {
        $stmt->execute(['slug' => $slug, 'nome' => $info['nome'], 'risco' => $info['risco_padrao']]);
    }
}
