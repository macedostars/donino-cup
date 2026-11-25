<?php
declare(strict_types=1);

/**
 * MART ESTENDIDO (Growth fase 5) — galerias, variações, fornecedor e dropshipping, chaveados pelo produto_id.
 *
 * ADITIVO e NÃO-INVASIVO: o catálogo original (PRODUTOS_FILE, ações mart_*) não é lido para escrita nem alterado.
 * Todos os dados de extensão vivem em POLARIS_SECRETS_DIR/growth-mart-extensao.json, indexados por produto_id.
 * Produto que não existe no catálogo original não recebe extensão (o id é conferido a cada escrita).
 *
 * Regras:
 *   - só admin (ou Master) grava a extensão; a leitura segue as mesmas regras de produto público do Mart
 *     (produto inativo ou inexistente não aparece);
 *   - modelo_entrega: 'estoque' (usa o estoque do Mart e as variações) ou 'dropshipping' (o fornecedor envia);
 *     'afiliado' continua sendo o tipo original do produto e não muda aqui;
 *   - galeria: até 8 imagens, só de midias-community/ ou https (validação de caminho, sem caminho para fora da pasta);
 *   - fornecedor: nome, prazo e site opcional. Sem contato pessoal (LGPD): nada de e-mail ou telefone de fornecedor.
 */

const CG_MART_GALERIA_MAX = 8;
const CG_MART_VARIACOES_MAX = 20;
const CG_MART_MODELOS = ['estoque', 'dropshipping'];

function cg_mart_ext_arquivo(): string
{
    return (defined('POLARIS_SECRETS_DIR') ? POLARIS_SECRETS_DIR : sys_get_temp_dir()) . '/growth-mart-extensao.json';
}

/** Lê a extensão inteira (indexada por produto_id) com trava de leitura. */
function cg_mart_ext_ler(): array
{
    $arq = cg_mart_ext_arquivo();
    if (!is_file($arq)) return [];
    $fp = fopen($arq, 'r'); if (!$fp) return [];
    flock($fp, LOCK_SH); $txt = stream_get_contents($fp); flock($fp, LOCK_UN); fclose($fp);
    $j = json_decode((string)$txt, true);
    return is_array($j) ? $j : [];
}

/** Grava a extensão com trava exclusiva e escrita atômica (arquivo temporário + rename). */
function cg_mart_ext_gravar(callable $alterar): void
{
    $arq = cg_mart_ext_arquivo();
    $fp = fopen($arq . '.lock', 'c'); if (!$fp) throw new CgErro('Não consegui gravar agora.', 'sem_arquivo', 500);
    flock($fp, LOCK_EX);
    try {
        $dados = is_file($arq) ? (json_decode((string)file_get_contents($arq), true) ?: []) : [];
        $novo = $alterar(is_array($dados) ? $dados : []);
        $tmp = $arq . '.tmp.' . bin2hex(random_bytes(4));
        file_put_contents($tmp, json_encode($novo, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT));
        rename($tmp, $arq);
    } finally { flock($fp, LOCK_UN); fclose($fp); }
}

/** Produto do catálogo ORIGINAL (só leitura), ou null. Inativo conta como inexistente. */
function cg_mart_original(string $id): ?array
{
    $p = cg_mart_catalogo()[$id] ?? null;
    if (!is_array($p) || (isset($p['ativo']) && !$p['ativo'])) return null;
    return $p;
}

/** Galeria: só caminhos internos da Community ou https. Devolve a lista limpa ou lança erro. */
function cg_mart_validar_galeria($lista): array
{
    if (!is_array($lista)) throw new CgErro('A galeria precisa ser uma lista de imagens.', 'galeria_invalida');
    if (count($lista) > CG_MART_GALERIA_MAX) throw new CgErro('No máximo ' . CG_MART_GALERIA_MAX . ' imagens na galeria.', 'galeria_invalida');
    $out = [];
    foreach ($lista as $u) {
        $u = trim((string)$u);
        $interno = (bool)preg_match('#^midias-community/[A-Za-z0-9._/-]+\.(webp|jpe?g|png|gif)$#i', $u) && strpos($u, '..') === false;
        $https = (bool)preg_match('#^https://[^\s]{4,400}$#', $u);
        if (!$interno && !$https) throw new CgErro('Imagem inválida na galeria (use um arquivo da Community ou um endereço https).', 'galeria_invalida');
        $out[] = $u;
    }
    return $out;
}

function cg_mart_validar_variacoes($lista): array
{
    if (!is_array($lista)) throw new CgErro('As variações precisam ser uma lista.', 'variacoes_invalidas');
    if (count($lista) > CG_MART_VARIACOES_MAX) throw new CgErro('No máximo ' . CG_MART_VARIACOES_MAX . ' variações.', 'variacoes_invalidas');
    $ids = []; $out = [];
    foreach ($lista as $v) {
        if (!is_array($v)) throw new CgErro('Variação inválida.', 'variacoes_invalidas');
        $id = strtolower(trim((string)($v['id'] ?? '')));
        if (!preg_match('/^[a-z0-9-]{1,30}$/', $id)) throw new CgErro('Id de variação inválido (use letras minúsculas, números e hífen).', 'variacoes_invalidas');
        if (in_array($id, $ids, true)) throw new CgErro('Id de variação repetido: ' . $id . '.', 'variacoes_invalidas');
        $ids[] = $id;
        $nome = cg_texto($v['nome'] ?? null, 60, true, 'nome da variação');
        $estoque = filter_var($v['estoque'] ?? 0, FILTER_VALIDATE_INT, ['options' => ['min_range' => 0, 'max_range' => 100000]]);
        if ($estoque === false) throw new CgErro('Estoque da variação ' . $nome . ' precisa ser um número de 0 a 100000.', 'variacoes_invalidas');
        $delta = (float)($v['preco_adicional_usd'] ?? 0);
        if ($delta < 0 || $delta > 999) throw new CgErro('Acréscimo de preço da variação precisa ficar entre 0 e 999 dólares.', 'variacoes_invalidas');
        $out[] = ['id' => $id, 'nome' => $nome, 'estoque' => (int)$estoque, 'preco_adicional_usd' => round($delta, 2)];
    }
    return $out;
}

function cg_mart_validar_fornecedor($f): ?array
{
    if ($f === null) return null;
    if (!is_array($f)) throw new CgErro('Fornecedor inválido.', 'fornecedor_invalido');
    $nome = cg_texto($f['nome'] ?? null, 80, true, 'nome do fornecedor');
    $prazo = filter_var($f['prazo_dias'] ?? 0, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 60]]);
    if ($prazo === false) throw new CgErro('Prazo do fornecedor precisa ser de 1 a 60 dias.', 'fornecedor_invalido');
    $site = trim((string)($f['site'] ?? ''));
    if ($site !== '' && !preg_match('#^https://[^\s]{4,200}$#', $site)) throw new CgErro('Site do fornecedor precisa ser um endereço https.', 'fornecedor_invalido');
    // contato pessoal de fornecedor não é guardado (LGPD): e-mail e telefone são recusados se vierem
    foreach (['email', 'telefone', 'whatsapp', 'contato'] as $proibido) if (array_key_exists($proibido, $f)) throw new CgErro('Não guardamos contato pessoal de fornecedor aqui. Use o site ou o canal da Central.', 'fornecedor_invalido');
    return ['nome' => $nome, 'prazo_dias' => (int)$prazo, 'site' => $site !== '' ? $site : null, 'ativo' => ($f['ativo'] ?? true) !== false];
}

/** Disponibilidade calculada a partir da extensão e do catálogo original (sem alterar o original). */
function cg_mart_disponibilidade(array $orig, ?array $ext): array
{
    $modelo = $ext['modelo_entrega'] ?? 'estoque';
    $vars = $ext['variacoes'] ?? [];
    $tipo = (string)($orig['tipo'] ?? 'interno');
    if ($tipo === 'afiliado') return ['disponivel' => true, 'motivo' => 'Loja parceira'];
    if ($modelo === 'dropshipping') {
        $ok = !empty($ext['fornecedor']['ativo']);
        return ['disponivel' => $ok, 'motivo' => $ok ? 'Enviado pelo fornecedor em ' . (int)$ext['fornecedor']['prazo_dias'] . ' dias' : 'Fornecedor indisponível'];
    }
    if ($vars) {
        $tem = (bool)array_filter($vars, fn($v) => (int)$v['estoque'] > 0);
        return ['disponivel' => $tem, 'motivo' => $tem ? 'Em estoque' : 'Sem estoque'];
    }
    $ok = (int)($orig['estoque'] ?? 0) > 0;
    return ['disponivel' => $ok, 'motivo' => $ok ? 'Em estoque' : 'Sem estoque'];
}

/** Produto com extensão, pronto para a vitrine/tela (campos novos, nenhum campo original alterado). */
function cg_mart_completo(string $id, ?array $ext = null): ?array
{
    $orig = cg_mart_original($id); if (!$orig) return null;
    $ext = $ext ?? (cg_mart_ext_ler()[$id] ?? null);
    $disp = cg_mart_disponibilidade($orig, $ext);
    return [
        'produto_id' => $id,
        'nome' => (string)($orig['nome'] ?? $id),
        'descricao' => (string)($orig['descricao'] ?? ''),
        'preco_dolar' => (float)($orig['preco_dolar'] ?? 0),
        'tipo' => (string)($orig['tipo'] ?? 'interno'),
        'modelo_entrega' => $ext['modelo_entrega'] ?? 'estoque',
        'galeria' => $ext['galeria'] ?? [],
        // vídeo do produto (dropshipping): arquivo do próprio site, só de midias-community/
        'videos' => array_values(array_filter((array)($ext['videos'] ?? []), fn($v) => is_array($v) && preg_match('#^midias-community/[A-Za-z0-9._/-]+\.(mp4|webm)$#', (string)($v['url'] ?? '')) && strpos((string)$v['url'], '..') === false)),
        'variacoes' => $ext['variacoes'] ?? [],
        // 'internacional': a tela de compra avisa prazo do exterior e imposto de importação (dropshipping global)
        'fornecedor' => isset($ext['fornecedor']) ? ['nome' => $ext['fornecedor']['nome'], 'prazo_dias' => $ext['fornecedor']['prazo_dias'], 'site' => $ext['fornecedor']['site'],
            'internacional' => !empty($ext['fornecedor']['internacional'])] : null,
        'disponivel' => $disp['disponivel'],
        'disponibilidade' => $disp['motivo'],
    ];
}

/* ===================== AÇÕES ===================== */

/** Leitura: qualquer pessoa adulta com sessão vê o catálogo enriquecido (mesma visibilidade do Mart). */
function cg_acao_mart_ext_catalogo(CgPessoa $p, array $b): array
{
    $ext = cg_mart_ext_ler(); $out = [];
    foreach (array_keys(cg_mart_catalogo()) as $id) { $c = cg_mart_completo((string)$id, $ext[$id] ?? null); if ($c) $out[] = $c; }
    return ['ok' => true, 'produtos' => $out];
}

function cg_acao_mart_ext_ver(CgPessoa $p, array $b): array
{
    $id = (string)($b['produto_id'] ?? '');
    $c = cg_mart_completo($id); if (!$c) throw new CgErro('Produto não encontrado.', 'nao_encontrado', 404);
    // produto do hub de fornecedores: o pedido pede o endereço (o fornecedor envia direto ao comprador)
    $c['precisa_endereco'] = function_exists('cg_drop_instalado') && cg_drop_instalado(cg_db()) && cg_drop_produto_vinculado(cg_db(), $id);
    // a tela mostra em reais (a cobrança Pix é em reais); o pedido continua registrado em dólar
    $c['cotacao'] = function_exists('cg_cotacao') ? cg_cotacao() : (defined('COTACAO_USD_BRL') ? (float)COTACAO_USD_BRL : 5.10);
    $c['pix_ligado'] = function_exists('cg_pix_ligado') && cg_pix_ligado();
    return ['ok' => true, 'produto' => $c];
}

/** Escrita: só admin (ou Master). O produto precisa existir no catálogo original. */
function cg_acao_mart_ext_salvar(CgPessoa $p, array $b): array
{
    if (!$p->admin) throw new CgErro('Só o admin cadastra a extensão do Mart.', 'sem_permissao', 403);
    cg_limite($p, 'mart_ext');
    $id = (string)($b['produto_id'] ?? '');
    if (!cg_mart_original($id)) throw new CgErro('Produto não existe no Polaris Mart (ou está inativo). Cadastre-o no Mart primeiro.', 'nao_encontrado', 404);
    $modelo = (string)($b['modelo_entrega'] ?? 'estoque');
    if (!in_array($modelo, CG_MART_MODELOS, true)) throw new CgErro('Modelo de entrega inválido (use estoque ou dropshipping).', 'modelo_invalido');
    $galeria = cg_mart_validar_galeria($b['galeria'] ?? []);
    $variacoes = cg_mart_validar_variacoes($b['variacoes'] ?? []);
    $fornecedor = cg_mart_validar_fornecedor($b['fornecedor'] ?? null);
    if ($modelo === 'dropshipping' && !$fornecedor) throw new CgErro('Dropshipping precisa de um fornecedor.', 'fornecedor_obrigatorio');
    $registro = ['modelo_entrega' => $modelo, 'galeria' => $galeria, 'variacoes' => $variacoes, 'fornecedor' => $fornecedor, 'atualizado_por' => $p->slug, 'atualizado_em' => cg_agora()];
    cg_mart_ext_gravar(function (array $dados) use ($id, $registro) { $dados[$id] = $registro; return $dados; });
    cg_auditar($p->slug, 'mart_ext_salvar', 'produto', $id, ['modelo' => $modelo, 'galeria' => count($galeria), 'variacoes' => count($variacoes)]);
    cg_evento('mart.product.updated', $p->slug, 'produto', $id, ['modelo_entrega' => $modelo, 'variacoes' => count($variacoes), 'galeria' => count($galeria)], "mart.product.updated:$id:" . md5(json_encode($registro)), 1, 'mart');
    return ['ok' => true, 'produto' => cg_mart_completo($id)];
}
