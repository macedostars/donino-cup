<?php
declare(strict_types=1);

/**
 * Roteador do módulo Community & Growth Network. Chamado pelo gateway (api/polaris.php) quando a ação começa com `cg_`.
 * Cada ação é uma função cg_acao_<nome>(CgPessoa, array $corpo): array. Nada aqui toca ações fora do prefixo cg_.
 */

require_once __DIR__ . '/nucleo.php';
require_once __DIR__ . '/core.php';
foreach (['inteligencia.php', 'distribuicao.php', 'comercio.php', 'mart_ext.php', 'creators.php', 'receita.php', 'comando.php', 'eventos.php', 'dropshipping.php', 'pagamento_pix.php'] as $extra) {
    if (is_file(__DIR__ . '/' . $extra)) require_once __DIR__ . '/' . $extra;   // fases seguintes, quando existirem
}

function cg_atender(string $acao, array $corpo): void
{
    try {
        if (!preg_match('/^cg_[a-z_]{2,40}$/', $acao)) throw new CgErro('Ação desconhecida.', 'acao_desconhecida', 404);
        $nome = substr($acao, 3);
        if ($nome === 'info') { cg_json_saida(['ok' => true, 'modulo' => 'community-growth', 'versao' => CG_VERSAO]); return; }
        $funcao = 'cg_acao_' . $nome;
        if (!function_exists($funcao)) throw new CgErro('Ação desconhecida.', 'acao_desconhecida', 404);
        // O botão de emergência do Polaris (kill-switch.json) vale também para este módulo.
        cg_exigir_sistema_ligado();
        $pessoa = cg_pessoa_atual();
        cg_limite($pessoa, 'geral');
        cg_json_saida($funcao($pessoa, $corpo));
    } catch (CgErro $e) {
        cg_json_saida(['ok' => false, 'erro' => $e->getMessage(), 'codigo' => $e->codigo], $e->http);
    } catch (\Throwable $e) {
        // detalhe técnico só no log do servidor; a pessoa recebe uma frase útil
        error_log('[community-growth] ' . $acao . ': ' . $e->getMessage() . ' @ ' . $e->getFile() . ':' . $e->getLine());
        cg_json_saida(['ok' => false, 'erro' => 'Não consegui concluir agora. Tente de novo em instantes.', 'codigo' => 'erro_interno'], 500);
    }
}
