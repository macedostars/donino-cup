<?php
declare(strict_types=1);

/**
 * DROPSHIPPING (Growth fase 6b, 22/11/2026) — hub de fornecedores, importação em 1 clique para o Mart e fila de envio.
 *
 * Loja única: quem importa é o admin, para o catálogo do próprio Mart. Só origem BRASIL é importável.
 *
 *   fornecedor ──sincronização──▶ drop_hub_products/variants ──"Importar"──▶ produtos.json (rascunho) + extensão + vínculo
 *        ▲                                                                         │ "Publicar" (com margem mínima)
 *        └──── drop_fulfillment_orders ◀── pedido PAGO (comercio.php) ◀──── comprador (com endereço)
 *
 * Fontes do formato da CJ: documentação oficial (developers.cjdropshipping.com), lida em 22/11/2026:
 *   token  POST /authentication/getAccessToken {apiKey} · refresh POST /authentication/refreshAccessToken · QPS 1
 *   busca  GET  /product/listV2?countryCode=BR (só produtos com estoque no país) · detalhe GET /product/query?pid&countryCode
 *   frete  POST /logistic/freightCalculate · avaliações GET /product/productComments
 *   pedido POST /shopping/order/createOrderV2 (payType 2 = saldo CJ, 3 = só cria; isSandbox 1 = sem cobrança nem envio)
 *          GET  /shopping/order/getOrderDetail?orderId (aceita o nosso orderNumber) · status CREATED…SHIPPED/DELIVERED/CANCELLED
 *
 * Regras de dinheiro:
 *   - nada vai ao fornecedor sem o pedido estar PAGO; a chave única por pedido impede envio duplo, e o orderNumber
 *     enviado à CJ é derivado do pedido (se a CJ disser que já existe, recuperamos o pedido de lá, nunca criamos outro);
 *   - com DROP_ENVIO_AUTOMATICO desligado (padrão), cada envio espera o admin aprovar;
 *   - pagar a CJ com o saldo de lá (payType 2) só com DROP_CJ_PAGAR_COM_SALDO = true; senão o pedido é criado e o
 *     admin paga no painel da CJ. DROP_CJ_SANDBOX = true usa o sandbox da CJ (nada é cobrado nem enviado);
 *   - publicar exige preço >= DROP_MARGEM_MINIMA × (custo + frete); quando o custo sobe e a margem cai, o produto
 *     sai da venda sozinho (fornecedor marcado inativo na extensão do Mart).
 *
 * A chave da CJ fica no config.php (DROP_CJ_API_KEY); o banco guarda só o NOME da constante.
 */

const CG_DROP_UFS = ['AC','AL','AP','AM','BA','CE','DF','ES','GO','MA','MT','MS','MG','PA','PB','PR','PE','PI','RJ','RN','RS','RO','RR','SC','SP','SE','TO'];
const CG_DROP_FILA_ATIVA = ['sem_endereco', 'aguardando_aprovacao', 'pronto', 'enviado_ao_fornecedor', 'em_transito', 'cancelamento_pendente'];
const CG_DROP_TENTATIVAS_MAX = 5;

function cg_drop_cfg(string $nome, $padrao) { return defined($nome) ? constant($nome) : $padrao; }
/** Modo global (25/11/2026): produto só com estoque fora do Brasil entra no hub como "Internacional", com a origem
 *  e o prazo reais. Desligado (false), volta a ser só Brasil. Produto com estoque no Brasil vem sempre primeiro. */
function cg_drop_internacional(): bool { return cg_drop_cfg('DROP_PERMITIR_INTERNACIONAL', true) !== false; }
function cg_drop_margem_min(): float { return max(1.5, (float) cg_drop_cfg('DROP_MARGEM_MINIMA', 2.2)); }
function cg_drop_envio_automatico(): bool { return cg_drop_cfg('DROP_ENVIO_AUTOMATICO', false) === true; }
function cg_drop_cotacao(): float { $c = (float) cg_drop_cfg('COTACAO_USD_BRL', 5.10); return $c > 0 ? $c : 5.10; }
function cg_drop_exigir_admin(CgPessoa $p): void { if (!$p->admin) throw new CgErro('Só o admin cuida do dropshipping.', 'sem_permissao', 403); }

/** Preço sugerido em centavos: margem × (custo + frete), arredondado para cima no ",90". */
function cg_drop_preco_sugerido(int $custo, int $frete, ?float $mult = null): int
{
    $base = (int) ceil(round(($custo + $frete) * ($mult ?? cg_drop_margem_min()), 4));
    $dolares = intdiv($base, 100);
    if ($base % 100 > 90) $dolares++;
    return $dolares * 100 + 90;
}

/** Centavos de dólar a partir de um valor ("11.85", 11.85). */
function cg_drop_centavos($v): int { return (int) round(((float) str_replace(',', '.', (string) $v)) * 100); }

/* ===================== ENDEREÇO (LGPD) ===================== */

function cg_drop_cpf_valido(string $cpf): bool
{
    if (!preg_match('/^\d{11}$/', $cpf) || preg_match('/^(\d)\1{10}$/', $cpf)) return false;
    for ($t = 9; $t < 11; $t++) {
        $s = 0; for ($i = 0; $i < $t; $i++) $s += (int) $cpf[$i] * (($t + 1) - $i);
        if ((int) $cpf[$t] !== ((10 * $s) % 11) % 10) return false;
    }
    return true;
}

/** Valida e normaliza o endereço de entrega. Lança CgErro com a frase para a pessoa. */
function cg_drop_validar_entrega($e): array
{
    if (!is_array($e)) throw new CgErro('Informe o endereço de entrega.', 'entrega_obrigatoria');
    $so = fn($v) => preg_replace('/\D+/', '', (string) $v) ?? '';
    $cpf = $so($e['cpf'] ?? ''); $cep = $so($e['cep'] ?? ''); $tel = $so($e['telefone'] ?? '');
    if (!cg_drop_cpf_valido($cpf)) throw new CgErro('CPF inválido. O fornecedor precisa dele para emitir a nota.', 'cpf_invalido');
    if (strlen($cep) !== 8) throw new CgErro('CEP precisa ter 8 números.', 'cep_invalido');
    if (strlen($tel) < 10 || strlen($tel) > 11) throw new CgErro('Telefone com DDD, só números (10 ou 11 dígitos).', 'telefone_invalido');
    $uf = strtoupper(trim((string) ($e['uf'] ?? '')));
    if (!in_array($uf, CG_DROP_UFS, true)) throw new CgErro('Estado (UF) inválido.', 'uf_invalida');
    return [
        'nome' => cg_texto($e['nome'] ?? null, 80, true, 'nome de quem recebe'),
        'cpf' => $cpf, 'telefone' => $tel, 'cep' => $cep,
        'logradouro' => cg_texto($e['logradouro'] ?? null, 120, true, 'rua'),
        'numero' => cg_texto($e['numero'] ?? null, 20, true, 'número'),
        'complemento' => cg_texto($e['complemento'] ?? null, 80, false, 'complemento'),
        'bairro' => cg_texto($e['bairro'] ?? null, 80, true, 'bairro'),
        'cidade' => cg_texto($e['cidade'] ?? null, 80, true, 'cidade'),
        'uf' => $uf,
    ];
}

function cg_drop_gravar_entrega(PDO $db, string $pedidoId, array $e): void
{
    // fica até a entrega + 30 dias (a fila encurta o prazo quando entrega); 180 dias é o teto se nada acontecer
    $apagar = gmdate('Y-m-d H:i:s', time() + 180 * 86400);
    $db->prepare("INSERT INTO cg_pedido_entrega (pedido_id, nome, cpf, telefone, cep, logradouro, numero, complemento, bairro, cidade, uf, apagar_apos)
                  VALUES (?,?,?,?,?,?,?,?,?,?,?,?)
                  ON DUPLICATE KEY UPDATE nome=VALUES(nome), cpf=VALUES(cpf), telefone=VALUES(telefone), cep=VALUES(cep), logradouro=VALUES(logradouro),
                    numero=VALUES(numero), complemento=VALUES(complemento), bairro=VALUES(bairro), cidade=VALUES(cidade), uf=VALUES(uf)")
       ->execute([$pedidoId, $e['nome'], $e['cpf'], $e['telefone'], $e['cep'], $e['logradouro'], $e['numero'], $e['complemento'], $e['bairro'], $e['cidade'], $e['uf'], $apagar]);
}

function cg_drop_entrega(PDO $db, string $pedidoId): ?array
{
    $st = $db->prepare("SELECT * FROM cg_pedido_entrega WHERE pedido_id = ?"); $st->execute([$pedidoId]);
    $r = $st->fetch(); return $r ?: null;
}

/** A migração 008 foi aplicada? Sem ela o Mart e a Community seguem como antes (nada de dropshipping do hub). */
function cg_drop_instalado(PDO $db): bool
{
    static $sim = null;
    if ($sim === null) {
        try { $db->query("SELECT 1 FROM drop_store_links LIMIT 1"); $sim = true; } catch (\PDOException $e) { $sim = false; }
    }
    return $sim;
}

/** O produto do Mart está ligado a um produto do hub? (aí o pedido precisa de endereço) */
function cg_drop_vinculo(PDO $db, string $produtoId, ?string $variacaoId): ?array
{
    if (!cg_drop_instalado($db)) return null;
    $st = $db->prepare("SELECT l.*, h.supplier_id FROM drop_store_links l JOIN drop_hub_products h ON h.id = l.hub_product_id
                         WHERE l.produto_id = ? AND " . ($variacaoId === null ? 'l.variacao_id IS NULL' : 'l.variacao_id = ?'));
    $st->execute($variacaoId === null ? [$produtoId] : [$produtoId, $variacaoId]);
    $r = $st->fetch(); return $r ?: null;
}

function cg_drop_produto_vinculado(PDO $db, string $produtoId): bool
{
    $st = $db->prepare("SELECT 1 FROM drop_store_links WHERE produto_id = ? LIMIT 1"); $st->execute([$produtoId]);
    return (bool) $st->fetchColumn();
}

/* ===================== CLIENTE DA CJ ===================== */

final class CgDropCj
{
    /** @var callable(string,string,array,?string):array{0:int,1:string} */
    private $http;
    private static float $ultimaChamada = 0.0;

    public function __construct(private string $apiKey, private string $base, private int $intervaloMs = 1100, ?callable $http = null)
    {
        $this->base = rtrim($base, '/');
        $this->http = $http ?? [self::class, 'curl'];
    }

    /** Pela constante do config.php cujo NOME está no fornecedor (padrão DROP_CJ_API_KEY). null sem chave. */
    public static function doConfig(string $constante = 'DROP_CJ_API_KEY'): ?self
    {
        if (!preg_match('/^[A-Z][A-Z0-9_]{2,59}$/', $constante) || !defined($constante)) return null;
        $k = trim((string) constant($constante));
        if ($k === '' || str_starts_with($k, 'COLE_')) return null;
        return new self($k, (string) cg_drop_cfg('DROP_CJ_API_BASE', 'https://developers.cjdropshipping.com/api2.0/v1'), (int) cg_drop_cfg('DROP_CJ_INTERVALO_MS', 1100));
    }

    private static function arquivoToken(): string
    {
        return (defined('POLARIS_SECRETS_DIR') ? POLARIS_SECRETS_DIR : sys_get_temp_dir()) . '/drop-cj-token.json';
    }

    private function token(bool $renovar = false): string
    {
        $arq = self::arquivoToken();
        $t = is_file($arq) ? (json_decode((string) @file_get_contents($arq), true) ?: []) : [];
        $valido = !empty($t['access']) && ($t['chave'] ?? '') === hash('sha256', $this->apiKey) && (int) ($t['expira'] ?? 0) > time() + 86400;
        if ($valido && !$renovar) return (string) $t['access'];
        $d = null;
        if (!empty($t['refresh']) && ($t['chave'] ?? '') === hash('sha256', $this->apiKey)) {
            try { $d = $this->bruto('POST', '/authentication/refreshAccessToken', [], ['refreshToken' => $t['refresh']], null); } catch (\Throwable $e) { $d = null; }
        }
        if (!is_array($d) || empty($d['accessToken'])) {
            $d = $this->bruto('POST', '/authentication/getAccessToken', [], ['apiKey' => $this->apiKey], null);
        }
        if (!is_array($d) || empty($d['accessToken'])) throw new RuntimeException('CJ não devolveu o token de acesso.');
        $expira = strtotime((string) ($d['accessTokenExpiryDate'] ?? '')) ?: time() + 15 * 86400;
        $novo = ['access' => $d['accessToken'], 'refresh' => $d['refreshToken'] ?? ($t['refresh'] ?? ''), 'expira' => $expira, 'chave' => hash('sha256', $this->apiKey)];
        $tmp = $arq . '.tmp.' . bin2hex(random_bytes(4));
        file_put_contents($tmp, json_encode($novo)); @chmod($tmp, 0600); rename($tmp, $arq);
        return (string) $d['accessToken'];
    }

    /** Chamada crua: respeita 1 chamada/segundo e devolve 'data' quando dá certo. */
    private function bruto(string $metodo, string $caminho, array $query, ?array $corpo, ?string $token): mixed
    {
        $espera = self::$ultimaChamada + $this->intervaloMs / 1000 - microtime(true);
        if ($espera > 0) usleep((int) ($espera * 1e6));
        self::$ultimaChamada = microtime(true);
        $url = $this->base . $caminho . ($query ? '?' . http_build_query($query) : '');
        $cab = ['Content-Type: application/json'];
        if ($token !== null) $cab[] = 'CJ-Access-Token: ' . $token;
        [$codigo, $resp] = ($this->http)($metodo, $url, $cab, $corpo === null ? null : json_encode($corpo, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
        $j = json_decode($resp, true);
        // sucesso pela regra da CJ: HTTP 200 e (code 200 ou 0 ou ausente)
        if ($codigo === 200 && is_array($j) && (!array_key_exists('code', $j) || in_array((int) $j['code'], [200, 0], true))) return $j['data'] ?? null;
        $c = is_array($j) ? (int) ($j['code'] ?? 0) : 0;
        throw new CgDropCjErro('CJ: ' . (is_array($j) ? (string) ($j['message'] ?? 'erro') : 'sem resposta') . ' (HTTP ' . $codigo . ($c ? ", código $c" : '') . ')', $c, $codigo);
    }

    public function chamar(string $metodo, string $caminho, array $query = [], ?array $corpo = null): mixed
    {
        try {
            return $this->bruto($metodo, $caminho, $query, $corpo, $this->token());
        } catch (CgDropCjErro $e) {
            if ($e->codigoCj !== 1600001) throw $e;   // token vencido ou inválido: renova uma vez
            return $this->bruto($metodo, $caminho, $query, $corpo, $this->token(true));
        }
    }

    public function buscar(array $q): array
    {
        $d = $this->chamar('GET', '/product/listV2', $q);
        $itens = [];
        foreach ((array) ($d['content'] ?? []) as $bloco) {
            foreach ((array) ($bloco['productList'] ?? []) as $p) {
                if (is_array($p)) $itens[] = $p;
            }
        }
        if (!$itens && !empty($d['list']) && is_array($d['list'])) $itens = $d['list'];
        return $itens;
    }
    public function detalhe(string $pid, string $countryCode = ''): ?array
    {
        $p = ['pid' => $pid, 'features' => 'enable_inventory'];
        if ($countryCode !== '') $p['countryCode'] = $countryCode;
        $d = $this->chamar('GET', '/product/query', $p);
        return is_array($d) ? $d : null;
    }
    /** Estoque por variação quando product/query omite inventories[]: ['BR' => n, 'CN' => n, ...] por país. */
    public function estoqueVariante(string $vid): array
    {
        if ($vid === '') return [];
        $d = $this->chamar('GET', '/product/stock/queryByVid', ['vid' => $vid]);
        $lista = isset($d['inventories']) && is_array($d['inventories']) ? $d['inventories'] : (is_array($d) ? $d : []);
        $por = [];
        foreach ($lista as $inv) {
            if (!is_array($inv)) continue;
            $pais = strtoupper((string) ($inv['countryCode'] ?? '')) ?: 'CN';
            $por[$pais] = ($por[$pais] ?? 0) + (int) ($inv['totalInventoryNum'] ?? $inv['totalInventory'] ?? $inv['cjInventoryNum'] ?? 0);
        }
        return $por;
    }
    /** @deprecated use estoqueVariante(); mantido para quem ainda chama. */
    public function estoqueVarianteBr(string $vid): int
    {
        if ($vid === '') return 0;
        $d = $this->chamar('GET', '/product/stock/queryByVid', ['vid' => $vid]);
        $lista = isset($d['inventories']) && is_array($d['inventories']) ? $d['inventories'] : (is_array($d) ? $d : []);
        $somaBr = 0;
        $somaTotal = 0;
        foreach ($lista as $inv) {
            if (is_array($inv)) {
                $qtd = (int) ($inv['totalInventoryNum'] ?? $inv['totalInventory'] ?? $inv['cjInventoryNum'] ?? 0);
                if (strtoupper((string) ($inv['countryCode'] ?? '')) === 'BR') $somaBr += $qtd;
                $somaTotal += $qtd;
            }
        }
        return $somaBr > 0 ? $somaBr : $somaTotal;
    }
    /** Quantos produtos a CJ diz ter para esta busca (totalRecords), sem baixar a lista. Usado pelo diagnóstico. */
    public function contar(array $q): int { $d = $this->chamar('GET', '/product/listV2', $q + ['page' => 1, 'size' => 1]); return (int) ($d['totalRecords'] ?? 0); }
    /** Armazéns que a CJ lista para a conta: [['pais' => 'BR', 'nome' => 'Brazil Warehouse'], ...]. */
    public function armazens(): array
    {
        $d = $this->chamar('GET', '/product/globalWarehouseList');
        $out = [];
        foreach ((array) $d as $w) if (is_array($w)) $out[] = ['pais' => (string) ($w['countryCode'] ?? $w['valueEn'] ?? ''), 'nome' => (string) ($w['areaEn'] ?? $w['en'] ?? $w['nameEn'] ?? '')];
        return $out;
    }
    /** Vídeos do produto (product/queryVideosByProductId). A CJ pede que o vídeo seja baixado e servido do próprio site. */
    public function videos(string $pid): array { $d = $this->chamar('POST', '/product/queryVideosByProductId', [], ['productId' => $pid]); return is_array($d) ? array_values(array_filter($d, 'is_array')) : []; }
    public function base(): string { return $this->base; }
    public function avaliacoes(string $pid): array { $d = $this->chamar('GET', '/product/productComments', ['pid' => $pid, 'pageNum' => 1, 'pageSize' => 20]); return is_array($d) ? $d : []; }
    /** Opções de frete até o Brasil saindo do país do estoque (BR, CN…), da mais barata para a mais cara. Sem troca
     *  automática de origem: mandar do armazém errado é prazo e custo errados. */
    public function fretes(string $vid, int $qtd = 1, ?string $cep = null, ?string $cpf = null, string $startCountry = 'BR'): array
    {
        $corpo = ['startCountryCode' => $startCountry, 'endCountryCode' => 'BR', 'products' => [['vid' => $vid, 'quantity' => $qtd]]];
        if ($cep) $corpo['zip'] = $cep;
        if ($cpf) $corpo['taxId'] = $cpf;
        $l = (array) $this->chamar('POST', '/logistic/freightCalculate', [], $corpo);
        usort($l, fn($a, $b) => ((float) ($a['logisticPrice'] ?? 1e9)) <=> ((float) ($b['logisticPrice'] ?? 1e9)));
        return $l;
    }
    public function criarPedido(array $corpo): array { $d = $this->chamar('POST', '/shopping/order/createOrderV2', [], $corpo); return is_array($d) ? $d : []; }
    public function pedido(string $orderId): ?array { $d = $this->chamar('GET', '/shopping/order/getOrderDetail', ['orderId' => $orderId]); return is_array($d) ? $d : null; }

    /** @return array{0:int,1:string} */
    public static function curl(string $metodo, string $url, array $cab, ?string $corpo): array
    {
        $ch = curl_init($url);
        $op = [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 30, CURLOPT_CONNECTTIMEOUT => 10, CURLOPT_HTTPHEADER => $cab, CURLOPT_CUSTOMREQUEST => $metodo];
        if ($corpo !== null) $op[CURLOPT_POSTFIELDS] = $corpo;
        curl_setopt_array($ch, $op);
        $r = curl_exec($ch); $c = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE); curl_close($ch);
        return [$r === false ? 0 : $c, $r === false ? '' : (string) $r];
    }
}

final class CgDropCjErro extends RuntimeException
{
    public function __construct(string $m, public int $codigoCj = 0, public int $http = 0) { parent::__construct($m); }
}

/* ===================== FORNECEDORES ===================== */

/** Garante a linha do fornecedor CJ quando a chave está no config.php. */
function cg_drop_garantir_cj(PDO $db): ?array
{
    if (CgDropCj::doConfig() === null) return null;
    $db->prepare("INSERT IGNORE INTO drop_suppliers (nome, api_type, credencial_ref, prazo_dias) VALUES ('CJdropshipping', 'cjdropshipping', 'DROP_CJ_API_KEY', 7)")->execute();
    $st = $db->query("SELECT * FROM drop_suppliers WHERE api_type = 'cjdropshipping' ORDER BY id LIMIT 1");
    $r = $st->fetch(); return $r ?: null;
}

function cg_drop_fornecedor(PDO $db, int $id): ?array
{
    $st = $db->prepare("SELECT * FROM drop_suppliers WHERE id = ?"); $st->execute([$id]); $r = $st->fetch(); return $r ?: null;
}

/* ===================== SINCRONIZAÇÃO ===================== */

/** Pontuação 0–100: demanda (listagens), estoque no Brasil, prazo curto e preço competitivo. */
function cg_drop_pontuar(int $listagens, int $estoque, ?int $prazo, bool $competitivo): float
{
    $demanda = min(50.0, log10(1 + max(0, $listagens)) / log10(1 + 5000) * 50);
    $est = min(20.0, min($estoque, 500) / 500 * 20);
    $pz = $prazo === null ? 5.0 : max(0.0, 15 - max(0, $prazo - 2) * 2.5);
    return round($demanda + $est + $pz + ($competitivo ? 15 : 0), 2);
}

/**
 * Grava (UPSERT) um produto normalizado no hub e as variações. $n = [external_product_id, titulo, descricao, imagens[],
 * categoria, prazo_dias, nota_media, avaliacoes, listagens, frete_centavos, preco_mercado_centavos|null,
 * variantes => [[external_sku_id, sku, opcao, custo_centavos, estoque, imagem]]]. Devolve [id, 'gravado'|motivo].
 */
function cg_drop_gravar_hub(PDO $db, int $supplierId, array $n): array
{
    $vars = array_values(array_filter($n['variantes'], fn($v) => (int) $v['estoque'] > 0 && (int) $v['custo_centavos'] > 0));
    $motivo = null;
    $origem = strtoupper((string) ($n['origem'] ?? 'BR'));
    if (!empty($n['sem_frete'])) $motivo = 'sem frete da CJ para o Brasil';
    elseif (!$vars) $motivo = $origem === 'BR' ? 'sem estoque no Brasil' : 'sem estoque';
    $notaMin = (float) cg_drop_cfg('DROP_NOTA_MINIMA', 4.0);
    if (!$motivo && $n['nota_media'] !== null && (int) $n['avaliacoes'] >= 5 && (float) $n['nota_media'] < $notaMin) $motivo = 'avaliação baixa (' . $n['nota_media'] . ')';
    $custo = $vars ? min(array_map(fn($v) => (int) $v['custo_centavos'], $vars)) : 0;
    $estoque = array_sum(array_map(fn($v) => (int) $v['estoque'], $vars));
    $frete = (int) $n['frete_centavos'];
    $sugerido = $custo > 0 ? cg_drop_preco_sugerido($custo, $frete) : 0;
    $teto = (int) round(((float) cg_drop_cfg('DROP_PRECO_MAXIMO_USD', 200)) * 100);
    if (!$motivo && $sugerido > $teto) $motivo = 'preço sugerido acima do teto';
    $competitivo = $n['preco_mercado_centavos'] !== null && $sugerido <= (int) $n['preco_mercado_centavos'];
    $score = cg_drop_pontuar((int) $n['listagens'], $estoque, $n['prazo_dias'], $competitivo);
    if (!empty($n['tem_video'])) $score = min(100.0, $score + 10);   // produto com vídeo vende melhor: sobe no ranking
    $imgs = array_values(array_slice(array_filter((array) $n['imagens'], fn($u) => is_string($u) && preg_match('#^https://[^\s]{4,400}$#', $u)), 0, 8));
    if (!$motivo && !$imgs) $motivo = 'sem foto';

    $db->prepare("INSERT INTO drop_hub_products (supplier_id, external_product_id, titulo, descricao, images_json, custo_centavos, frete_centavos,
                    preco_sugerido_centavos, categoria, shipping_origin, prazo_dias, estoque_total, nota_media, avaliacoes, trend_score, ativo, motivo_inativo, sincronizado_em)
                  VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)
                  ON DUPLICATE KEY UPDATE titulo=VALUES(titulo), descricao=VALUES(descricao), images_json=VALUES(images_json), custo_centavos=VALUES(custo_centavos),
                    frete_centavos=VALUES(frete_centavos), preco_sugerido_centavos=VALUES(preco_sugerido_centavos), categoria=VALUES(categoria),
                    shipping_origin=VALUES(shipping_origin), prazo_dias=VALUES(prazo_dias), estoque_total=VALUES(estoque_total), nota_media=VALUES(nota_media), avaliacoes=VALUES(avaliacoes),
                    trend_score=VALUES(trend_score), ativo=VALUES(ativo), motivo_inativo=VALUES(motivo_inativo), sincronizado_em=VALUES(sincronizado_em)")
       ->execute([$supplierId, mb_substr((string) $n['external_product_id'], 0, 80), mb_substr(trim((string) $n['titulo']), 0, 200) ?: 'Produto',
                  mb_substr(trim(strip_tags((string) ($n['descricao'] ?? ''))), 0, 5000), json_encode($imgs, JSON_UNESCAPED_SLASHES), $custo, $frete, $sugerido,
                  $n['categoria'] !== null ? mb_substr((string) $n['categoria'], 0, 120) : null, substr($origem, 0, 2), $n['prazo_dias'], $estoque, $n['nota_media'], (int) $n['avaliacoes'],
                  $score, $motivo === null ? 1 : 0, $motivo, cg_agora()]);
    $st = $db->prepare("SELECT id FROM drop_hub_products WHERE supplier_id = ? AND external_product_id = ?");
    $st->execute([$supplierId, mb_substr((string) $n['external_product_id'], 0, 80)]);
    $hubId = (int) $st->fetchColumn();
    // variações: as que vieram são gravadas; as que sumiram ficam com estoque zero (o vínculo do Mart continua válido)
    $vistos = [];
    foreach ($n['variantes'] as $v) {
        $vistos[] = (string) $v['external_sku_id'];
        $db->prepare("INSERT INTO drop_hub_variants (hub_product_id, external_sku_id, sku, attributes_json, custo_centavos, stock_quantity, imagem, sincronizado_em)
                      VALUES (?,?,?,?,?,?,?,?)
                      ON DUPLICATE KEY UPDATE sku=VALUES(sku), attributes_json=VALUES(attributes_json), custo_centavos=VALUES(custo_centavos),
                        stock_quantity=VALUES(stock_quantity), imagem=VALUES(imagem), sincronizado_em=VALUES(sincronizado_em)")
           ->execute([$hubId, mb_substr((string) $v['external_sku_id'], 0, 80), $v['sku'] !== null ? mb_substr((string) $v['sku'], 0, 80) : null,
                      json_encode(['opcao' => mb_substr((string) ($v['opcao'] ?? ''), 0, 120)], JSON_UNESCAPED_UNICODE), (int) $v['custo_centavos'],
                      max(0, (int) $v['estoque']), (isset($v['imagem']) && preg_match('#^https://#', (string) $v['imagem'])) ? mb_substr((string) $v['imagem'], 0, 400) : null, cg_agora()]);
    }
    if ($vistos) {
        $in = implode(',', array_fill(0, count($vistos), '?'));
        $db->prepare("UPDATE drop_hub_variants SET stock_quantity = 0 WHERE hub_product_id = ? AND external_sku_id NOT IN ($in)")->execute(array_merge([$hubId], $vistos));
    }
    if (array_key_exists('tem_video', $n) && cg_drop_midia_instalada($db)) {
        $db->prepare("INSERT INTO drop_hub_midia (hub_product_id, tem_video) VALUES (?, ?) ON DUPLICATE KEY UPDATE tem_video = VALUES(tem_video)")
           ->execute([$hubId, $n['tem_video'] ? 1 : 0]);
    }
    return [$hubId, $motivo ?? 'gravado'];
}

/**
 * Decide a origem do produto pelo estoque das variações ('estoque_por_pais'): com estoque no Brasil em alguma
 * variação, o produto é "BR" e só o estoque do Brasil conta. Sem nenhum, e com o modo global ligado, é do país com
 * mais estoque (normalmente CN) e conta o estoque desse país. Grava 'estoque' e 'origem' em cada variação.
 */
function cg_drop_aplicar_origem(array $vars): array
{
    $temBr = false; $fora = [];
    foreach ($vars as $v) {
        foreach (($v['estoque_por_pais'] ?? []) as $pais => $q) {
            if ($q <= 0) continue;
            if ($pais === 'BR') $temBr = true; else $fora[$pais] = ($fora[$pais] ?? 0) + $q;
        }
    }
    arsort($fora);
    $origem = $temBr || !cg_drop_internacional() || !$fora ? 'BR' : (string) array_key_first($fora);
    foreach ($vars as $i => $v) { $vars[$i]['origem'] = $origem; $vars[$i]['estoque'] = (int) (($v['estoque_por_pais'] ?? [])[$origem] ?? 0); }
    return $vars;
}

/** Normaliza o detalhe da CJ (prioriza estoque BR; se armazém BR estiver vazio, usa catálogo global). */
function cg_drop_cj_normalizar(array $d, int $freteCentavos, ?float $nota, int $avaliacoes): array
{
    $vars = [];
    foreach ((array) ($d['variants'] ?? []) as $v) {
        $por = [];
        foreach ((array) ($v['inventories'] ?? []) as $inv) {
            $pais = strtoupper((string) ($inv['countryCode'] ?? '')) ?: 'CN';
            $por[$pais] = ($por[$pais] ?? 0) + (int) ($inv['totalInventory'] ?? $inv['totalInventoryNum'] ?? $inv['cjInventoryNum'] ?? 0);
        }
        if (!$por && !empty($v['variantStandardInventory'])) $por['CN'] = (int) $v['variantStandardInventory'];
        $vars[] = ['external_sku_id' => (string) ($v['vid'] ?? ''), 'sku' => $v['variantSku'] ?? null, 'opcao' => (string) ($v['variantKey'] ?? $v['variantNameEn'] ?? ''),
                   'custo_centavos' => cg_drop_centavos($v['variantSellPrice'] ?? 0), 'estoque_por_pais' => $por, 'imagem' => $v['variantImage'] ?? null];
    }
    $vars = cg_drop_aplicar_origem($vars);
    $imgs = $d['productImageSet'] ?? [];
    if (!is_array($imgs)) $imgs = json_decode((string) $imgs, true) ?: [];
    if (!empty($d['bigImage'])) array_unshift($imgs, (string) $d['bigImage']);
    $sug = (string) ($d['suggestSellPrice'] ?? '');
    $mercado = preg_match('/([\d.]+)\s*$/', $sug, $m) ? cg_drop_centavos($m[1]) : null;
    $prazo = isset($d['deliveryCycle']) && preg_match('/(\d+)\s*$/', (string) $d['deliveryCycle'], $pm) ? (int) $pm[1] : null;
    return ['external_product_id' => (string) $d['pid'], 'origem' => $vars ? $vars[0]['origem'] : 'BR', 'titulo' => (string) ($d['productNameEn'] ?? 'Produto'), 'descricao' => (string) ($d['description'] ?? ''),
            'imagens' => array_values(array_unique($imgs)), 'categoria' => $d['categoryName'] ?? null, 'prazo_dias' => $prazo ?: 18,
            'nota_media' => $nota, 'avaliacoes' => $avaliacoes, 'listagens' => (int) ($d['listedNum'] ?? 0), 'frete_centavos' => $freteCentavos,
            'preco_mercado_centavos' => $mercado ?: null, 'variantes' => $vars];
}

/**
 * Busca na CJ só produtos com estoque no BRASIL (countryCode=BR), dos mais listados para os menos, por palavra-chave
 * e pela lista de tendência. Detalha até DROP_SINC_LIMITE produtos por rodada (a CJ aceita 1 chamada/segundo).
 */
function cg_drop_sincronizar_cj(PDO $db, array $sup, CgDropCj $cj, array $op = []): array
{
    $palavras = (array) cg_drop_cfg('DROP_CJ_PALAVRAS', ['', 'phone holder', 'kitchen gadget', 'pet', 'led light', 'organizer', 'massager', 'car accessories', 'fitness', 'beauty tool']);
    $limite = (int) ($op['limite'] ?? cg_drop_cfg('DROP_SINC_LIMITE', 40));
    $estMin = (int) cg_drop_cfg('DROP_ESTOQUE_MINIMO', 20);
    // Prazo (segundos) para a rodada pelo botão da tela: a CJ aceita 1 chamada por segundo e a hospedagem corta a
    // requisição em cerca de 30 s. Passou do prazo, para de começar coisa nova e grava o que já conferiu; o resto
    // fica para o cron. Sem prazo (cron) segue até o fim.
    $inicio = microtime(true);
    $prazo = (float) ($op['prazo_s'] ?? 0);
    $estourou = fn() => $prazo > 0 && (microtime(true) - $inicio) > $prazo;
    if (!empty($op['max_palavras'])) $palavras = array_slice($palavras, 0, max(1, (int) $op['max_palavras']));
    $cand = [];
    $comVideo = [];   // produtos que a busca da CJ marca com vídeo (isVideo)
    $buscasOk = 0;
    $buscasFalhas = 0;
    $ultimoErroBusca = null;
    foreach ($palavras as $pal) {
        if ($estourou()) break;
        $q = ['page' => 1, 'size' => 20, 'countryCode' => 'BR', 'startWarehouseInventory' => $estMin, 'orderBy' => 1, 'sort' => 'desc'];
        if ($pal === '') $q['productFlag'] = 0; else $q['keyWord'] = (string) $pal;
        try {
            $listaBusca = $cj->buscar($q);
            $buscasOk++;
            foreach ($listaBusca as $it) { $id = (string) ($it['id'] ?? $it['pid'] ?? ''); if ($id !== '') { $cand[$id] = max($cand[$id] ?? 0, (int) ($it['listedNum'] ?? 0)); if (!empty($it['isVideo'])) $comVideo[$id] = true; } }
        } catch (\Throwable $e) {
            $ultimoErroBusca = $e;
            $buscasFalhas++;
            error_log('[dropshipping] busca "' . $pal . '": ' . $e->getMessage());
        }
    }
    if (!$cand && $buscasOk === 0 && $ultimoErroBusca !== null) {
        throw $ultimoErroBusca;
    }
    // Se as palavras-chave restritas com productFlag=0 e estoque >= 20 não acharam nada no armazém BR real, busca amplo em BR
    if (!$cand && $buscasOk > 0 && !$estourou()) {
        foreach ([['page' => 1, 'size' => 50, 'countryCode' => 'BR'], ['page' => 2, 'size' => 50, 'countryCode' => 'BR']] as $qAmpla) {
            try {
                foreach ($cj->buscar($qAmpla) as $it) {
                    $id = (string) ($it['id'] ?? $it['pid'] ?? '');
                    if ($id !== '') { $cand[$id] = max($cand[$id] ?? 0, (int) ($it['listedNum'] ?? 0)); if (!empty($it['isVideo'])) $comVideo[$id] = true; }
                }
            } catch (\Throwable $e) {
                error_log('[dropshipping] busca ampla BR: ' . $e->getMessage());
            }
        }
    }
    // Fallback: se o armazém BR está vazio na CJ (0 candidatos), busca catálogo global da CJ (tendências com frete para BR)
    if (!$cand && $buscasOk > 0 && !$estourou() && cg_drop_internacional()) {
        foreach ($palavras as $pal) {
            if ($estourou()) break;
            $qGlobal = ['page' => 1, 'size' => 20, 'startWarehouseInventory' => $estMin, 'orderBy' => 1, 'sort' => 'desc'];
            if ($pal === '') $qGlobal['productFlag'] = 0; else $qGlobal['keyWord'] = (string) $pal;
            try {
                foreach ($cj->buscar($qGlobal) as $it) {
                    $id = (string) ($it['id'] ?? $it['pid'] ?? '');
                    if ($id !== '') { $cand[$id] = max($cand[$id] ?? 0, (int) ($it['listedNum'] ?? 0)); if (!empty($it['isVideo'])) $comVideo[$id] = true; }
                }
            } catch (\Throwable $e) {
                error_log('[dropshipping] busca global "' . $pal . '": ' . $e->getMessage());
            }
        }
        if (!$cand && !$estourou()) {
            try {
                foreach ($cj->buscar(['page' => 1, 'size' => 50, 'orderBy' => 1, 'sort' => 'desc']) as $it) {
                    $id = (string) ($it['id'] ?? $it['pid'] ?? '');
                    if ($id !== '') { $cand[$id] = max($cand[$id] ?? 0, (int) ($it['listedNum'] ?? 0)); if (!empty($it['isVideo'])) $comVideo[$id] = true; }
                }
            } catch (\Throwable $e) {
                error_log('[dropshipping] busca ampla global: ' . $e->getMessage());
            }
        }
    }
    arsort($cand);
    // os que já estão no hub e foram vistos há menos de 12 h ficam para a próxima rodada
    $recentes = [];
    $st = $db->prepare("SELECT external_product_id FROM drop_hub_products WHERE supplier_id = ? AND sincronizado_em > ?");
    $st->execute([(int) $sup['id'], gmdate('Y-m-d H:i:s', time() - 12 * 3600)]);
    foreach ($st->fetchAll() as $r) $recentes[$r['external_product_id']] = true;
    $fila = array_slice(array_values(array_filter(array_keys($cand), fn($pid) => !isset($recentes[$pid]))), 0, $limite);
    // e os já importados que estão há mais de 24 h sem conferência entram antes (o que está à venda importa mais)
    $st = $db->prepare("SELECT DISTINCT h.external_product_id FROM drop_hub_products h JOIN drop_store_links l ON l.hub_product_id = h.id
                         WHERE h.supplier_id = ? AND h.sincronizado_em < ? LIMIT 20");
    $st->execute([(int) $sup['id'], gmdate('Y-m-d H:i:s', time() - 24 * 3600)]);
    $fila = array_values(array_unique(array_merge(array_column($st->fetchAll(), 'external_product_id'), $fila)));

    $res = ['candidatos' => count($cand), 'conferidos' => 0, 'gravados' => 0, 'inativos' => 0, 'erros' => 0,
            'buscas_ok' => $buscasOk, 'buscas_falhas' => $buscasFalhas, 'erro_busca' => $ultimoErroBusca ? $ultimoErroBusca->getMessage() : null,
            'ultimo_erro' => null, 'interrompido' => false, 'na_fila' => count($fila)];
    foreach ($fila as $pid) {
        if ($estourou()) { $res['interrompido'] = true; break; }
        try {
            $d = $cj->detalhe($pid);
            $res['conferidos']++;
            if (!$d) continue;
            $temInvEmbutido = false;
            foreach ((array) ($d['variants'] ?? []) as $vCheck) {
                if (array_key_exists('inventories', (array) $vCheck)) { $temInvEmbutido = true; break; }
            }
            $norm = cg_drop_cj_normalizar($d, 0, null, 0);
            if (!$temInvEmbutido && !empty($norm['variantes'])) {
                foreach ($norm['variantes'] as &$vRef) {
                    try { $vRef['estoque_por_pais'] = $cj->estoqueVariante((string) $vRef['external_sku_id']); } catch (\Throwable $e) {}
                }
                unset($vRef);
                $norm['variantes'] = cg_drop_aplicar_origem($norm['variantes']);
                $norm['origem'] = $norm['variantes'] ? $norm['variantes'][0]['origem'] : 'BR';
            }
            $comEstoque = array_values(array_filter($norm['variantes'], fn($v) => $v['estoque'] > 0));
            $frete = 0;
            if ($comEstoque) {
                usort($comEstoque, fn($a, $b) => $a['custo_centavos'] <=> $b['custo_centavos']);
                // frete saindo do país do estoque. Sem opção de frete, o produto fica fora: preço sobre frete
                // estimado pode ficar abaixo da margem mínima de verdade.
                $op1 = $cj->fretes($comEstoque[0]['external_sku_id'], 1, null, null, $norm['origem'] ?? 'BR')[0] ?? null;
                if ($op1 !== null) {
                    $frete = cg_drop_centavos($op1['logisticPrice'] ?? 0);
                    if (!empty($op1['logisticAging']) && preg_match('/(\d+)\s*$/', (string) $op1['logisticAging'], $am)) $norm['prazo_dias'] = (int) $am[1];
                } else {
                    $norm['sem_frete'] = true;
                }
                $av = $cj->avaliacoes($pid);
                $lista = (array) ($av['list'] ?? []);
                if ($lista) { $norm['nota_media'] = round(array_sum(array_map(fn($c) => (float) ($c['score'] ?? 0), $lista)) / count($lista), 2); $norm['avaliacoes'] = (int) ($av['total'] ?? count($lista)); }
            }
            $norm['frete_centavos'] = $frete;
            if (isset($comVideo[$pid]) || array_key_exists($pid, $cand)) $norm['tem_video'] = isset($comVideo[$pid]);
            [, $r] = cg_drop_gravar_hub($db, (int) $sup['id'], $norm);
            $r === 'gravado' ? $res['gravados']++ : $res['inativos']++;
        } catch (\Throwable $e) {
            $res['erros']++;
            $res['ultimo_erro'] = $e->getMessage();
            error_log('[dropshipping] produto ' . $pid . ': ' . $e->getMessage());
        }
    }
    return $res;
}

/** Feed de fornecedor nacional: XML no padrão Google Merchant (g:id, g:price "29.90 BRL", g:item_group_id) ou JSON. */
function cg_drop_feed_itens(string $conteudo, string $tipo): array
{
    $itens = [];
    if ($tipo === 'json_feed') {
        $j = json_decode($conteudo, true);
        foreach ((array) ($j['produtos'] ?? $j['items'] ?? $j) as $p) if (is_array($p)) $itens[] = $p;
        return $itens;
    }
    $antes = libxml_use_internal_errors(true);
    $x = simplexml_load_string($conteudo, 'SimpleXMLElement', LIBXML_NONET | LIBXML_NOCDATA);
    libxml_use_internal_errors($antes);
    if ($x === false) throw new RuntimeException('Feed XML inválido.');
    $nos = $x->channel->item ?? $x->entry ?? [];
    foreach ($nos as $it) {
        $g = $it->children('http://base.google.com/ns/1.0');
        $imgs = [(string) ($g->image_link ?? '')];
        foreach ($g->additional_image_link ?? [] as $a) $imgs[] = (string) $a;
        $itens[] = ['id' => (string) ($g->id ?? ''), 'grupo' => (string) ($g->item_group_id ?? ''), 'titulo' => (string) ($g->title ?? $it->title ?? ''),
                    'descricao' => (string) ($g->description ?? $it->description ?? ''), 'imagens' => array_values(array_filter($imgs)),
                    'preco' => (string) ($g->sale_price ?? '') ?: (string) ($g->price ?? ''), 'disponibilidade' => (string) ($g->availability ?? ''),
                    'estoque' => isset($g->quantity) ? (int) $g->quantity : null, 'categoria' => (string) ($g->product_type ?? $g->google_product_category ?? ''),
                    'opcao' => trim(implode(' ', array_filter([(string) ($g->color ?? ''), (string) ($g->size ?? '')])))];
    }
    return $itens;
}

/** Preço do feed em centavos de DÓLAR ("49.90 BRL" ou número em reais). */
function cg_drop_feed_preco($v): int
{
    $s = trim((string) $v);
    $brl = !preg_match('/USD/i', $s);
    $n = (float) str_replace(',', '.', preg_replace('/[^\d.,]/', '', $s) ?? '0');
    return (int) round(($brl ? $n / cg_drop_cotacao() : $n) * 100);
}

function cg_drop_sincronizar_feed(PDO $db, array $sup, ?callable $baixar = null): array
{
    $url = (string) $sup['base_url'];
    if (!preg_match('#^https://[^\s]{4,300}$#', $url)) throw new RuntimeException('Feed precisa de endereço https.');
    $baixar = $baixar ?? function (string $u): string {
        [$c, $r] = CgDropCj::curl('GET', $u, ['Accept: application/xml, application/json'], null);
        if ($c !== 200) throw new RuntimeException('Feed respondeu HTTP ' . $c);
        if (strlen($r) > 20 * 1024 * 1024) throw new RuntimeException('Feed maior que 20 MB.');
        return $r;
    };
    $itens = cg_drop_feed_itens($baixar($url), (string) $sup['api_type']);
    $grupos = [];
    foreach ($itens as $it) {
        $id = (string) ($it['id'] ?? ''); if ($id === '') continue;
        $g = (string) (($it['grupo'] ?? '') ?: $id);
        $disp = strtolower((string) ($it['disponibilidade'] ?? 'in stock'));
        $est = $it['estoque'] ?? null;
        $est = $est === null ? (in_array($disp, ['in stock', 'in_stock', 'disponivel', 'disponível'], true) ? 10 : 0) : (int) $est;
        $grupos[$g]['titulo'] ??= (string) ($it['titulo'] ?? 'Produto');
        $grupos[$g]['descricao'] ??= (string) ($it['descricao'] ?? '');
        $grupos[$g]['categoria'] ??= ($it['categoria'] ?? null) ?: null;
        $grupos[$g]['imagens'] = array_merge($grupos[$g]['imagens'] ?? [], (array) ($it['imagens'] ?? []));
        $grupos[$g]['variantes'][] = ['external_sku_id' => $id, 'sku' => $id, 'opcao' => (string) ($it['opcao'] ?? ''), 'custo_centavos' => cg_drop_feed_preco($it['preco'] ?? 0), 'estoque' => $est, 'imagem' => $it['imagens'][0] ?? null];
    }
    $res = ['candidatos' => count($grupos), 'conferidos' => 0, 'gravados' => 0, 'inativos' => 0, 'erros' => 0];
    $vistos = [];
    foreach ($grupos as $g => $p) {
        $res['conferidos']++; $vistos[] = (string) $g;
        [, $r] = cg_drop_gravar_hub($db, (int) $sup['id'], ['external_product_id' => (string) $g, 'titulo' => $p['titulo'], 'descricao' => $p['descricao'],
            'imagens' => array_values(array_unique($p['imagens'])), 'categoria' => $p['categoria'], 'prazo_dias' => (int) $sup['prazo_dias'], 'nota_media' => null,
            'avaliacoes' => 0, 'listagens' => 0, 'frete_centavos' => (int) $sup['frete_padrao_centavos'], 'preco_mercado_centavos' => null, 'variantes' => $p['variantes']]);
        $r === 'gravado' ? $res['gravados']++ : $res['inativos']++;
    }
    // o feed é a lista completa do fornecedor: o que saiu dele não está mais à venda
    if ($vistos) {
        $in = implode(',', array_fill(0, count($vistos), '?'));
        $st = $db->prepare("UPDATE drop_hub_products SET ativo = 0, motivo_inativo = 'saiu do feed do fornecedor' WHERE supplier_id = ? AND ativo = 1 AND external_product_id NOT IN ($in)");
        $st->execute(array_merge([(int) $sup['id']], $vistos));
        $res['inativos'] += $st->rowCount();
    }
    return $res;
}

/**
 * Leva o estado do hub para o que está à venda no Mart: estoque das variações e, quando o produto do hub ficou inativo
 * ou a margem do preço publicado caiu abaixo do mínimo, o fornecedor fica inativo na extensão (o produto para de vender).
 */
function cg_drop_propagar(PDO $db): array
{
    $links = $db->query("SELECT l.produto_id, l.variacao_id, l.external_sku_id, h.ativo, h.motivo_inativo, h.frete_centavos, h.shipping_origin, h.prazo_dias, v.custo_centavos, v.stock_quantity
                           FROM drop_store_links l JOIN drop_hub_products h ON h.id = l.hub_product_id
                           LEFT JOIN drop_hub_variants v ON v.hub_product_id = l.hub_product_id AND v.external_sku_id = l.external_sku_id")->fetchAll();
    if (!$links) return ['produtos' => 0, 'pausados' => 0];
    $porProduto = [];
    foreach ($links as $l) $porProduto[$l['produto_id']][] = $l;
    $cat = cg_drop_catalogo_bruto();
    $pausados = 0;
    cg_mart_ext_gravar(function (array $dados) use ($porProduto, $cat, &$pausados) {
        foreach ($porProduto as $pid => $ls) {
            if (!isset($dados[$pid])) continue;
            $preco = (int) round(((float) ($cat[$pid]['preco_dolar'] ?? 0)) * 100);
            $ok = true; $motivo = null;
            foreach ($ls as $l) {
                if (!(int) $l['ativo']) { $ok = false; $motivo = (string) $l['motivo_inativo']; }
                $precoVar = $preco;
                foreach ($dados[$pid]['variacoes'] ?? [] as $i => $v) {
                    if ($v['id'] === $l['variacao_id']) {
                        $dados[$pid]['variacoes'][$i]['estoque'] = max(0, (int) $l['stock_quantity']);
                        $precoVar = $preco + (int) round(((float) $v['preco_adicional_usd']) * 100);
                    }
                }
                $minimo = (int) ceil(round(((int) $l['custo_centavos'] + (int) $l['frete_centavos']) * cg_drop_margem_min(), 4));
                if ($l['custo_centavos'] !== null && $precoVar < $minimo) { $ok = false; $motivo = 'custo do fornecedor subiu: margem abaixo do mínimo'; }
            }
            // estoque do fornecedor para o produto sem variações (a vitrine do Mart mostra este número)
            $dados[$pid]['fornecedor']['estoque'] = max(0, min(array_map(fn($l) => (int) $l['stock_quantity'], $ls)));
            // origem e prazo seguem o hub (produto que era rotulado Brasil por engano passa a avisar "do exterior")
            $dados[$pid]['fornecedor']['origem'] = (string) $ls[0]['shipping_origin'];
            $dados[$pid]['fornecedor']['internacional'] = $ls[0]['shipping_origin'] !== 'BR';
            if (!empty($ls[0]['prazo_dias'])) $dados[$pid]['fornecedor']['prazo_dias'] = max(1, min(60, (int) $ls[0]['prazo_dias']));
            $antes = !empty($dados[$pid]['fornecedor']['ativo']);
            $dados[$pid]['fornecedor']['ativo'] = $ok;
            $dados[$pid]['fornecedor']['motivo_pausa'] = $ok ? null : $motivo;
            if ($antes && !$ok) $pausados++;
        }
        return $dados;
    });
    return ['produtos' => count($porProduto), 'pausados' => $pausados];
}

/** A frase que o admin lê na tela sobre a última rodada de um fornecedor: diz o que aconteceu, inclusive o motivo
 *  quando nada entrou (antes, "ok: 0 no hub" escondia busca vazia, erro da CJ e rodada cortada pelo tempo). */
function cg_drop_resumo_sinc(array $r): string
{
    $partes = [];
    $cand = (int) ($r['candidatos'] ?? 0);
    if ($cand === 0) {
        $partes[] = !empty($r['buscas_falhas']) && !empty($r['erro_busca'])
            ? 'a busca na CJ falhou: ' . mb_substr((string) $r['erro_busca'], 0, 160)
            : 'a CJ não devolveu nenhum produto com estoque no Brasil nesta busca';
    } else {
        $partes[] = "{$cand} encontrado(s), {$r['conferidos']} conferido(s): {$r['gravados']} no hub, {$r['inativos']} fora";
    }
    if (!empty($r['erros'])) $partes[] = "{$r['erros']} erro(s)" . (!empty($r['ultimo_erro']) ? ' (' . mb_substr((string) $r['ultimo_erro'], 0, 120) . ')' : '');
    if (!empty($r['interrompido'])) $partes[] = 'o tempo da tela acabou; o resto entra na próxima rodada do cron';
    if ($cand > 0 && !empty($r['buscas_falhas'])) $partes[] = "{$r['buscas_falhas']} busca(s) falharam";
    return 'ok: ' . implode(' · ', $partes);
}

/** Uma rodada completa: todos os fornecedores ativos, depois a propagação. Usada pelo cron e pelo botão do admin. */
function cg_drop_sincronizar_tudo(PDO $db, array $op = []): array
{
    cg_drop_garantir_cj($db);
    $saida = [];
    foreach ($db->query("SELECT * FROM drop_suppliers WHERE status = 'ativo' ORDER BY id")->fetchAll() as $sup) {
        try {
            if ($sup['api_type'] === 'cjdropshipping') {
                $cj = $op['cj'] ?? CgDropCj::doConfig((string) ($sup['credencial_ref'] ?: 'DROP_CJ_API_KEY'));
                if (!$cj) throw new RuntimeException('Chave da CJ ausente no config.php.');
                $r = cg_drop_sincronizar_cj($db, $sup, $cj, $op);
            } else {
                $r = cg_drop_sincronizar_feed($db, $sup, $op['baixar'] ?? null);
            }
            $txt = cg_drop_resumo_sinc($r);
        } catch (\Throwable $e) {
            $r = ['erro' => $e->getMessage()]; $txt = 'falhou: ' . mb_substr($e->getMessage(), 0, 250);
        }
        $db->prepare("UPDATE drop_suppliers SET ultima_sincronizacao = ?, ultimo_resultado = ? WHERE id = ?")->execute([cg_agora(), $txt, $sup['id']]);
        $saida[$sup['nome']] = $r;
    }
    $saida['_mart'] = cg_drop_propagar($db);
    return $saida;
}

/* ===================== CATÁLOGO DO MART (escrita) ===================== */

function cg_drop_arquivo_produtos(): string
{
    return defined('PRODUTOS_FILE') ? PRODUTOS_FILE : (defined('POLARIS_SECRETS_DIR') ? POLARIS_SECRETS_DIR . '/produtos.json' : '');
}

/** Lê o produtos.json agora (sem o cache estático de cg_mart_catalogo, que guarda a leitura do começo da chamada). */
function cg_drop_catalogo_bruto(): array
{
    $arq = cg_drop_arquivo_produtos();
    if ($arq === '' || !is_file($arq)) return [];
    $j = json_decode((string) file_get_contents($arq), true);
    return is_array($j) ? $j : [];
}

/**
 * Altera o produtos.json com a MESMA trava que o Mart e a Community usam para estoque (flock no próprio arquivo).
 * Escreve no mesmo arquivo travado, para quem estiver esperando a trava ler o conteúdo novo.
 */
function cg_drop_catalogo_alterar(callable $alterar)
{
    $arq = cg_drop_arquivo_produtos();
    if ($arq === '') throw new CgErro('Catálogo do Mart indisponível.', 'sem_catalogo', 503);
    $fp = @fopen($arq, 'c+');
    if (!$fp || !flock($fp, LOCK_EX)) { if ($fp) fclose($fp); throw new CgErro('Catálogo ocupado. Tente de novo.', 'catalogo_ocupado', 503); }
    try {
        rewind($fp);
        $cat = json_decode((string) stream_get_contents($fp), true);
        $cat = is_array($cat) ? $cat : [];
        [$novo, $ret] = $alterar($cat);
        if (is_array($novo)) {
            ftruncate($fp, 0); rewind($fp);
            fwrite($fp, json_encode($novo, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT));
            fflush($fp);
        }
        return $ret;
    } finally { flock($fp, LOCK_UN); fclose($fp); }
}

/* ===================== FILA DE ENVIO ===================== */

/** Chamado DENTRO da transação que marca o pedido como pago (comercio.php). Idempotente pela chave única do pedido. */
function cg_drop_enfileirar(PDO $db, array $pe): ?string
{
    if (($pe['modelo_entrega'] ?? '') !== 'dropshipping') return null;
    $link = cg_drop_vinculo($db, (string) $pe['produto_id'], $pe['variacao_id'] !== null ? (string) $pe['variacao_id'] : null);
    if (!$link) return null;   // dropshipping cadastrado à mão, sem fornecedor do hub: segue o fluxo manual de sempre
    $estado = !cg_drop_entrega($db, (string) $pe['pedido_id']) ? 'sem_endereco' : (cg_drop_envio_automatico() ? 'pronto' : 'aguardando_aprovacao');
    $db->prepare("INSERT IGNORE INTO drop_fulfillment_orders (pedido_id, supplier_id, external_sku_id, quantidade, estado) VALUES (?,?,?,?,?)")
       ->execute([$pe['pedido_id'], (int) $link['supplier_id'], $link['external_sku_id'], (int) $pe['quantidade'], $estado]);
    return $estado;
}

/** Reembolso ou cancelamento do pedido: o que ainda não foi ao fornecedor é cancelado; o que já foi pede ação no painel dele. */
function cg_drop_cancelar_fila(PDO $db, string $pedidoId): ?string
{
    $db->prepare("UPDATE drop_fulfillment_orders SET estado = 'cancelado' WHERE pedido_id = ? AND estado IN ('sem_endereco','aguardando_aprovacao','pronto','falhou')")->execute([$pedidoId]);
    $st = $db->prepare("UPDATE drop_fulfillment_orders SET estado = 'cancelamento_pendente', ultimo_erro = 'Pedido reembolsado: cancele no painel do fornecedor' WHERE pedido_id = ? AND estado = 'enviado_ao_fornecedor'");
    $st->execute([$pedidoId]);
    $db->prepare("UPDATE cg_pedido_entrega SET apagar_apos = LEAST(apagar_apos, ?) WHERE pedido_id = ?")->execute([gmdate('Y-m-d H:i:s', time() + 30 * 86400), $pedidoId]);
    return $st->rowCount() > 0 ? 'Este pedido já tinha ido ao fornecedor: cancele lá também.' : null;
}

function cg_drop_fila_ver(PDO $db, string $pedidoId): ?array
{
    $st = $db->prepare("SELECT * FROM drop_fulfillment_orders WHERE pedido_id = ?"); $st->execute([$pedidoId]); $r = $st->fetch(); return $r ?: null;
}

/** Manda uma ordem 'pronto' à CJ. Devolve o novo estado. Erro de rede/servidor: conta tentativa e tenta na próxima rodada. */
function cg_drop_enviar_cj(PDO $db, array $f, CgDropCj $cj): string
{
    $pe = cg_pedido_ver_interno((string) $f['pedido_id']);
    if (!$pe || $pe['estado'] !== 'pago') {
        $db->prepare("UPDATE drop_fulfillment_orders SET estado = 'cancelado', ultimo_erro = 'pedido não está pago' WHERE id = ?")->execute([$f['id']]);
        return 'cancelado';
    }
    $e = cg_drop_entrega($db, (string) $f['pedido_id']);
    if (!$e) { $db->prepare("UPDATE drop_fulfillment_orders SET estado = 'sem_endereco' WHERE id = ?")->execute([$f['id']]); return 'sem_endereco'; }
    $numero = 'polaris-' . $f['pedido_id'];
    try {
        $so = $db->prepare("SELECT h.shipping_origin FROM drop_hub_products h JOIN drop_hub_variants v ON v.hub_product_id = h.id WHERE v.external_sku_id = ? AND h.supplier_id = ? LIMIT 1");
        $so->execute([(string) $f['external_sku_id'], (int) $f['supplier_id']]);
        $origemPais = (string) ($so->fetchColumn() ?: 'BR');
        $frete = $cj->fretes((string) $f['external_sku_id'], (int) $f['quantidade'], $e['cep'], $e['cpf'], $origemPais)[0] ?? null;
        if ($frete === null) throw new RuntimeException('A CJ não tem frete para este CEP agora.');
        $corpo = [
            'orderNumber' => $numero, 'shippingCountryCode' => 'BR', 'shippingCountry' => 'Brazil', 'shippingProvince' => $e['uf'], 'shippingCity' => $e['cidade'],
            'shippingCounty' => $e['bairro'], 'shippingZip' => $e['cep'], 'shippingPhone' => $e['telefone'], 'shippingCustomerName' => $e['nome'],
            'shippingAddress' => $e['logradouro'] . ', ' . $e['numero'] . ' - ' . $e['bairro'], 'shippingAddress2' => (string) ($e['complemento'] ?? ''),
            'houseNumber' => $e['numero'], 'taxId' => $e['cpf'], 'consigneeID' => $e['cpf'], 'remark' => 'Polaris Mart ' . $f['pedido_id'],
            'logisticName' => (string) ($frete['logisticName'] ?? 'CJPacket Brazil Line'), 'fromCountryCode' => $origemPais,
            'payType' => cg_drop_cfg('DROP_CJ_PAGAR_COM_SALDO', false) === true ? 2 : 3,
            'isSandbox' => cg_drop_cfg('DROP_CJ_SANDBOX', false) === true ? 1 : 0,
            'products' => [['vid' => (string) $f['external_sku_id'], 'quantity' => (int) $f['quantidade'], 'storeLineItemId' => (string) $f['pedido_id']]],
        ];
        try {
            $r = $cj->criarPedido($corpo);
        } catch (CgDropCjErro $x) {
            // a CJ recusa orderNumber repetido: o pedido já foi criado numa tentativa anterior (resposta perdida). Busca lá.
            if (!preg_match('/exist|duplic|repeat/i', $x->getMessage())) throw $x;
            $r = $cj->pedido($numero) ?? [];
            if (empty($r['orderId'])) throw $x;
        }
        $orderId = (string) ($r['orderId'] ?? '');
        if ($orderId === '') throw new RuntimeException('A CJ aceitou sem devolver o número do pedido.');
        $custo = isset($r['orderAmount']) && $r['orderAmount'] !== '' ? cg_drop_centavos($r['orderAmount']) : null;
        $db->prepare("UPDATE drop_fulfillment_orders SET estado = 'enviado_ao_fornecedor', external_order_id = ?, custo_real_centavos = ?, transportadora = ?, ultimo_erro = NULL WHERE id = ?")
           ->execute([$orderId, $custo, (string) $frete['logisticName'], $f['id']]);
        cg_auditar('dropshipping', 'drop_pedido_fornecedor', 'pedido', (string) $f['pedido_id'], ['fornecedor' => 'CJ', 'order_id' => $orderId, 'sandbox' => $corpo['isSandbox'], 'pagou_com_saldo_cj' => $corpo['payType'] === 2]);
        return 'enviado_ao_fornecedor';
    } catch (\Throwable $x) {
        $t = (int) $f['tentativas'] + 1;
        $estado = $t >= CG_DROP_TENTATIVAS_MAX ? 'falhou' : 'pronto';
        $db->prepare("UPDATE drop_fulfillment_orders SET tentativas = ?, ultimo_erro = ?, estado = ? WHERE id = ?")->execute([$t, mb_substr($x->getMessage(), 0, 300), $estado, $f['id']]);
        return $estado;
    }
}

/** Pergunta à CJ como está um pedido já enviado e leva o pedido do Mart junto (rastreio, enviado, entregue). */
function cg_drop_acompanhar_cj(PDO $db, array $f, CgDropCj $cj): string
{
    $d = $cj->pedido((string) $f['external_order_id']);
    if (!$d) return (string) $f['estado'];
    $status = strtoupper((string) ($d['orderStatus'] ?? ''));
    $track = trim((string) ($d['trackNumber'] ?? ''));
    if ($status === 'CANCELLED') {
        $db->prepare("UPDATE drop_fulfillment_orders SET estado = 'cancelado', ultimo_erro = 'Cancelado no fornecedor: reembolse o cliente' WHERE id = ?")->execute([$f['id']]);
        cg_auditar('dropshipping', 'drop_cancelado_fornecedor', 'pedido', (string) $f['pedido_id']);
        return 'cancelado';
    }
    if (in_array($status, ['SHIPPED', 'DELIVERED'], true) && $f['estado'] !== 'cancelamento_pendente') {
        $novo = $status === 'DELIVERED' ? 'entregue' : 'em_transito';
        $db->prepare("UPDATE drop_fulfillment_orders SET estado = ?, rastreio = COALESCE(NULLIF(?, ''), rastreio), transportadora = COALESCE(NULLIF(?, ''), transportadora) WHERE id = ?")
           ->execute([$novo, $track, (string) ($d['logisticName'] ?? ''), $f['id']]);
        $st = $db->prepare("UPDATE cg_pedidos SET estado = 'enviado' WHERE pedido_id = ? AND estado = 'pago'"); $st->execute([$f['pedido_id']]);
        if ($st->rowCount()) {
            cg_auditar('dropshipping', 'pedido_enviado', 'pedido', (string) $f['pedido_id'], ['rastreio' => $track]);
            $pe = cg_pedido_ver_interno((string) $f['pedido_id']);
            if ($pe) cg_notificar((string) $pe['comprador_slug'], 'pedido_enviado', 'dropshipping', 'pedido', (string) $f['pedido_id']);
        }
        if ($novo === 'entregue') $db->prepare("UPDATE cg_pedido_entrega SET apagar_apos = LEAST(apagar_apos, ?) WHERE pedido_id = ?")->execute([gmdate('Y-m-d H:i:s', time() + 30 * 86400), $f['pedido_id']]);
        return $novo;
    }
    return (string) $f['estado'];
}

/** Uma rodada da fila: envia o que está pronto, acompanha o que já foi e apaga endereços vencidos. */
function cg_drop_processar_fila(PDO $db, ?CgDropCj $cj = null, int $limite = 30, ?int $soId = null): array
{
    $res = ['enviados' => 0, 'acompanhados' => 0, 'falhas' => 0, 'enderecos_apagados' => 0];
    $cj = $cj ?? CgDropCj::doConfig();
    $sql = "SELECT f.*, s.api_type FROM drop_fulfillment_orders f JOIN drop_suppliers s ON s.id = f.supplier_id
             WHERE f.estado IN ('pronto','enviado_ao_fornecedor','em_transito','cancelamento_pendente')" . ($soId ? ' AND f.id = ' . (int) $soId : '') . " ORDER BY f.id LIMIT " . max(1, $limite);
    foreach ($db->query($sql)->fetchAll() as $f) {
        if ($f['api_type'] !== 'cjdropshipping' || !$cj) continue;   // feed nacional: o admin faz o pedido e informa o rastreio
        try {
            if ($f['estado'] === 'pronto') {
                $e = cg_drop_enviar_cj($db, $f, $cj);
                $e === 'enviado_ao_fornecedor' ? $res['enviados']++ : $res['falhas']++;
            } elseif (!empty($f['external_order_id'])) {
                cg_drop_acompanhar_cj($db, $f, $cj); $res['acompanhados']++;
            }
        } catch (\Throwable $x) { $res['falhas']++; error_log('[dropshipping] fila ' . $f['id'] . ': ' . $x->getMessage()); }
    }
    $st = $db->prepare("DELETE FROM cg_pedido_entrega WHERE apagar_apos < ?"); $st->execute([cg_agora()]);
    $res['enderecos_apagados'] = $st->rowCount();
    return $res;
}

/* ===================== VÍDEO DO PRODUTO ===================== */

function cg_drop_midia_instalada(PDO $db): bool
{
    static $sim = null;
    if ($sim === null) { try { $db->query("SELECT 1 FROM drop_hub_midia LIMIT 1"); $sim = true; } catch (\PDOException $e) { $sim = false; } }
    return $sim;
}

/**
 * Escolhe um vídeo que PODEMOS usar: ativo (ON_STATE), gratuito (isFree "1") ou já comprado (isBuy), dentro do tamanho
 * e vindo da CJ (download-only-api.cjdropshipping.com, ou o endereço da API configurada, que é o da bancada nos testes).
 * Vídeo pago ou com direito de outro fica de fora.
 */
function cg_drop_escolher_video(array $lista, string $baseApi): ?array
{
    $max = (int) round(((float) cg_drop_cfg('DROP_VIDEO_MAX_MB', 30)) * 1048576);
    $hostApi = (string) parse_url($baseApi, PHP_URL_HOST);
    foreach ($lista as $v) {
        $url = (string) ($v['videoUrl'] ?? '');
        $host = (string) parse_url($url, PHP_URL_HOST);
        $daCj = (str_starts_with($url, 'https://') && ($host === 'cjdropshipping.com' || str_ends_with($host, '.cjdropshipping.com'))) || ($host !== '' && $host === $hostApi);
        $livre = (string) ($v['isFree'] ?? '') === '1' || ($v['isBuy'] ?? false) === true;
        $ativo = strtoupper((string) ($v['videoState'] ?? 'ON_STATE')) === 'ON_STATE';
        $tam = (int) ($v['videoSize'] ?? 0);
        if ($daCj && $livre && $ativo && ($tam === 0 || $tam <= $max)) return $v;
    }
    return null;
}

/** Baixa um arquivo da CJ com o Referer que o servidor de vídeo exige. @return array{0:int,1:string} */
function cg_drop_baixar_cj(string $url, int $max): array
{
    $ch = curl_init($url);
    $buf = '';
    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => false, CURLOPT_FOLLOWLOCATION => false, CURLOPT_TIMEOUT => 90, CURLOPT_CONNECTTIMEOUT => 10,
        CURLOPT_HTTPHEADER => ['Referer: https://developers.cjdropshipping.com/'],
        CURLOPT_WRITEFUNCTION => function ($c, $pedaco) use (&$buf, $max) { $buf .= $pedaco; return strlen($buf) > $max ? 0 : strlen($pedaco); }]);
    curl_exec($ch); $codigo = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE); curl_close($ch);
    if (strlen($buf) > $max) return [413, ''];
    return [$codigo, $buf];
}

/**
 * Busca o vídeo do produto na CJ e guarda no site (midias-community/drop/). Grava na extensão do Mart
 * ['videos' => [['url', 'capa', 'duracao']]]. Devolve a frase do resultado para a tela.
 */
function cg_drop_anexar_video(PDO $db, string $produtoId, CgDropCj $cj, ?callable $baixar = null): array
{
    $st = $db->prepare("SELECT h.external_product_id FROM drop_store_links l JOIN drop_hub_products h ON h.id = l.hub_product_id WHERE l.produto_id = ? LIMIT 1");
    $st->execute([$produtoId]);
    $pidCj = (string) $st->fetchColumn();
    if ($pidCj === '') return ['ok' => false, 'texto' => 'produto não veio do hub da CJ'];
    $v = cg_drop_escolher_video($cj->videos($pidCj), $cj->base());
    if (!$v) return ['ok' => false, 'texto' => 'a CJ não tem vídeo gratuito para este produto'];
    $max = (int) round(((float) cg_drop_cfg('DROP_VIDEO_MAX_MB', 30)) * 1048576);
    $baixar = $baixar ?? 'cg_drop_baixar_cj';
    [$codigo, $bytes] = $baixar((string) $v['videoUrl'], $max);
    if ($codigo !== 200 || $bytes === '') return ['ok' => false, 'texto' => 'não consegui baixar o vídeo da CJ (HTTP ' . $codigo . ')'];
    $mime = (string) (new finfo(FILEINFO_MIME_TYPE))->buffer($bytes);
    if (!in_array($mime, ['video/mp4', 'video/quicktime', 'video/webm'], true)) return ['ok' => false, 'texto' => 'o arquivo da CJ não é um vídeo'];
    [$dir, $pub] = cg_dir_midia();
    if (!is_dir($dir . '/drop')) @mkdir($dir . '/drop', 0755, true);
    $nome = preg_replace('/[^a-z0-9-]/', '', strtolower($produtoId)) . '-' . substr(hash('sha256', (string) $v['videoUrl']), 0, 8);
    if (@file_put_contents($dir . '/drop/' . $nome . '.mp4', $bytes) === false) return ['ok' => false, 'texto' => 'sem espaço ou permissão para gravar o vídeo no site'];
    $capa = null;
    if (!empty($v['coverURL'])) {
        [$cc, $cb] = $baixar((string) $v['coverURL'], 3 * 1048576);
        if ($cc === 200 && in_array((string) (new finfo(FILEINFO_MIME_TYPE))->buffer($cb), ['image/jpeg', 'image/png', 'image/webp'], true)
            && @file_put_contents($dir . '/drop/' . $nome . '.jpg', $cb) !== false) $capa = $pub . '/drop/' . $nome . '.jpg';
    }
    $video = ['url' => $pub . '/drop/' . $nome . '.mp4', 'capa' => $capa, 'duracao' => isset($v['duration']) ? round((float) $v['duration'], 1) : null];
    cg_mart_ext_gravar(function (array $dados) use ($produtoId, $video) {
        if (isset($dados[$produtoId])) $dados[$produtoId]['videos'] = [$video];
        return $dados;
    });
    return ['ok' => true, 'texto' => 'vídeo de ' . ($video['duracao'] ? $video['duracao'] . ' s ' : '') . 'guardado no site', 'video' => $video];
}

/** Admin: busca (de novo) o vídeo de um produto já importado. */
function cg_acao_drop_video_buscar(CgPessoa $p, array $b): array
{
    cg_drop_exigir_admin($p);
    cg_limite($p, 'drop');
    $db = cg_db();
    $pid = (string) ($b['produto_id'] ?? '');
    if (!cg_drop_produto_vinculado($db, $pid)) throw new CgErro('Este produto não veio do hub de fornecedores.', 'nao_encontrado', 404);
    $cj = CgDropCj::doConfig();
    if (!$cj) throw new CgErro('Chave da CJ ausente no config.php.', 'sem_cj', 409);
    if (function_exists('set_time_limit')) @set_time_limit(120);
    $r = cg_drop_anexar_video($db, $pid, $cj);
    cg_auditar($p->slug, 'drop_video_buscar', 'produto', $pid, ['resultado' => $r['texto']]);
    return ['ok' => true, 'video' => $r['video'] ?? null, 'texto' => $r['texto']];
}

/* ===================== AÇÕES (painel) ===================== */

function cg_drop_hub_saida(array $h, ?string $produtoId, bool $publicado): array
{
    $custo = (int) $h['custo_centavos']; $frete = (int) $h['frete_centavos']; $sug = (int) $h['preco_sugerido_centavos'];
    $imgs = json_decode((string) $h['images_json'], true) ?: [];
    return ['id' => (int) $h['id'], 'titulo' => $h['titulo'], 'imagem' => $imgs[0] ?? null, 'origem' => $h['shipping_origin'],
            'selo' => $h['shipping_origin'] === 'BR' ? 'Estoque Brasil' : 'Internacional (' . $h['shipping_origin'] . ')', 'internacional' => $h['shipping_origin'] !== 'BR', 'categoria' => $h['categoria'],
            'custo_usd' => $custo / 100, 'frete_usd' => $frete / 100, 'preco_sugerido_usd' => $sug / 100,
            'lucro_estimado_usd' => round(($sug - $custo - $frete) / 100, 2),
            'preco_sugerido_brl' => function_exists('cg_brl_centavos') ? cg_brl_centavos($sug / 100) / 100 : null, 'cotacao' => function_exists('cg_cotacao') ? cg_cotacao() : null, 'margem_x' => ($custo + $frete) > 0 ? round($sug / ($custo + $frete), 2) : null,
            'estoque' => (int) $h['estoque_total'], 'prazo_dias' => $h['prazo_dias'] !== null ? (int) $h['prazo_dias'] : null,
            'nota' => $h['nota_media'] !== null ? (float) $h['nota_media'] : null, 'avaliacoes' => (int) $h['avaliacoes'], 'trend_score' => (float) $h['trend_score'],
            'ativo' => (bool) $h['ativo'], 'motivo_inativo' => $h['motivo_inativo'], 'fornecedor' => $h['fornecedor'] ?? null, 'tem_video' => !empty($h['tem_video']),
            'importado_como' => $produtoId, 'publicado' => $publicado];
}

/** Vitrine de fornecedores: só ativos de origem Brasil, ordenados pelo melhor para vender. */
function cg_acao_drop_hub_listar(CgPessoa $p, array $b): array
{
    cg_drop_exigir_admin($p);
    $db = cg_db();
    $ordem = cg_enum($b['ordem'] ?? null, ['trend', 'lucro', 'margem', 'preco'], 'trend', 'ordem');
    $porOrdem = ['trend' => 'h.trend_score DESC', 'lucro' => '(h.preco_sugerido_centavos - h.custo_centavos - h.frete_centavos) DESC',
                 'margem' => 'h.preco_sugerido_centavos / GREATEST(1, h.custo_centavos + h.frete_centavos) DESC', 'preco' => 'h.preco_sugerido_centavos ASC'][$ordem];
    $busca = cg_texto($b['busca'] ?? null, 60, false, 'busca');
    $pagina = max(1, (int) ($b['pagina'] ?? 1));
    $midia = cg_drop_midia_instalada($db);
    $soVideo = $midia && ($b['so_video'] ?? false) === true;
    $sql = "SELECT h.*, s.nome AS fornecedor, " . ($midia ? 'm.tem_video' : '0 AS tem_video') . ", (SELECT l.produto_id FROM drop_store_links l WHERE l.hub_product_id = h.id LIMIT 1) AS produto_id
              FROM drop_hub_products h JOIN drop_suppliers s ON s.id = h.supplier_id" . ($midia ? ' LEFT JOIN drop_hub_midia m ON m.hub_product_id = h.id' : '') . "
             WHERE h.ativo = 1" . (cg_drop_internacional() ? '' : " AND h.shipping_origin = 'BR'") . ($soVideo ? ' AND m.tem_video = 1' : '') . " AND s.status = 'ativo'" . ($busca ? ' AND (h.titulo LIKE ? OR h.categoria LIKE ?)' : '') .
           " ORDER BY (h.shipping_origin = 'BR') DESC, $porOrdem LIMIT 30 OFFSET " . (($pagina - 1) * 30);
    $st = $db->prepare($sql); $st->execute($busca ? ['%' . $busca . '%', '%' . $busca . '%'] : []);
    $cat = cg_drop_catalogo_bruto();
    $itens = array_map(fn($h) => cg_drop_hub_saida($h, $h['produto_id'], $h['produto_id'] && !empty($cat[$h['produto_id']]['ativo'])), $st->fetchAll());
    return ['ok' => true, 'itens' => $itens, 'pagina' => $pagina, 'margem_minima' => cg_drop_margem_min()];
}

/** Importar para o Mart: cria o produto como RASCUNHO (inativo), com fotos, variações e o vínculo com o fornecedor. */
function cg_acao_drop_importar(CgPessoa $p, array $b): array
{
    cg_drop_exigir_admin($p);
    cg_limite($p, 'drop');
    $db = cg_db();
    $hubId = (int) ($b['hub_product_id'] ?? 0);
    $st = $db->prepare("SELECT h.*, s.nome AS fornecedor, s.api_type, s.prazo_dias AS prazo_fornecedor, s.status AS status_fornecedor FROM drop_hub_products h JOIN drop_suppliers s ON s.id = h.supplier_id WHERE h.id = ?");
    $st->execute([$hubId]); $h = $st->fetch();
    if (!$h) throw new CgErro('Produto do fornecedor não encontrado.', 'nao_encontrado', 404);
    if ($h['shipping_origin'] !== 'BR' && !cg_drop_internacional()) throw new CgErro('Só produtos com estoque no Brasil podem ser importados.', 'origem_nao_br', 409);
    if (!(int) $h['ativo'] || $h['status_fornecedor'] !== 'ativo') throw new CgErro('Este produto não está disponível no fornecedor agora.', 'indisponivel', 409);
    $ja = $db->prepare("SELECT produto_id FROM drop_store_links WHERE hub_product_id = ? LIMIT 1"); $ja->execute([$hubId]);
    if ($pid = $ja->fetchColumn()) return ['ok' => true, 'produto_id' => $pid, 'repetido' => true];

    $vs = $db->prepare("SELECT * FROM drop_hub_variants WHERE hub_product_id = ? AND stock_quantity > 0 ORDER BY custo_centavos, id LIMIT " . CG_MART_VARIACOES_MAX);
    $vs->execute([$hubId]); $vars = $vs->fetchAll();
    if (!$vars) throw new CgErro('O fornecedor ficou sem estoque deste produto.', 'sem_estoque', 409);
    $custoMin = (int) $h['custo_centavos'];
    $mult = cg_drop_margem_min();
    $preco = (int) $h['preco_sugerido_centavos'];
    $produtoId = 'drop-' . $hubId . '-' . substr(hash('sha256', $h['supplier_id'] . ':' . $h['external_product_id']), 0, 6);
    $nome = cg_texto($b['nome'] ?? null, 120, false, 'nome') ?? mb_substr((string) $h['titulo'], 0, 120);
    $imgs = array_slice(json_decode((string) $h['images_json'], true) ?: [], 0, CG_MART_GALERIA_MAX);
    $variacoes = [];
    if (count($vars) > 1) {
        foreach ($vars as $i => $v) {
            $op = (json_decode((string) $v['attributes_json'], true)['opcao'] ?? '') ?: ('Opção ' . ($i + 1));
            $variacoes[] = ['id' => 'v' . ($i + 1), 'nome' => mb_substr((string) $op, 0, 60), 'estoque' => (int) $v['stock_quantity'],
                            // a variação mais cara mantém a mesma margem: o acréscimo é a diferença de custo × a margem
                            'preco_adicional_usd' => round(min(999, (((int) $v['custo_centavos'] - $custoMin) * $mult) / 100), 2)];
        }
    }
    $db->beginTransaction();
    try {
        foreach ($vars as $i => $v) {
            $db->prepare("INSERT INTO drop_store_links (produto_id, variacao_id, hub_product_id, external_sku_id, importado_por) VALUES (?,?,?,?,?)")
               ->execute([$produtoId, $variacoes ? 'v' . ($i + 1) : null, $hubId, $v['external_sku_id'], $p->slug]);
            if (!$variacoes) break;
        }
        cg_drop_catalogo_alterar(function (array $cat) use ($produtoId, $nome, $preco, $h) {
            $cat[$produtoId] = ['nome' => $nome, 'preco_dolar' => round($preco / 100, 2), 'estoque' => 0, 'tipo' => 'interno', 'url_afiliado' => '',
                'descricao' => mb_substr(trim(preg_replace('/\s+/', ' ', strip_tags((string) $h['descricao'])) ?? ''), 0, 2000),
                'ativo' => false, 'origem' => 'dropshipping', 'atualizado_em' => gmdate('c')];
            return [$cat, true];
        });
        cg_mart_ext_gravar(function (array $dados) use ($produtoId, $imgs, $variacoes, $h, $p, $vars) {
            $dados[$produtoId] = ['modelo_entrega' => 'dropshipping', 'galeria' => $imgs, 'variacoes' => $variacoes,
                'fornecedor' => ['nome' => (string) $h['fornecedor'], 'prazo_dias' => max(1, min(60, (int) ($h['prazo_dias'] ?? $h['prazo_fornecedor'] ?? 7))), 'site' => null, 'ativo' => true, 'estoque' => (int) $vars[0]['stock_quantity'],
                    'origem' => (string) $h['shipping_origin'], 'internacional' => $h['shipping_origin'] !== 'BR'],
                'atualizado_por' => $p->slug, 'atualizado_em' => cg_agora()];
            return $dados;
        });
        $db->commit();
    } catch (\Throwable $e) {
        if ($db->inTransaction()) $db->rollBack();
        throw $e;
    }
    $video = null;
    if (($h['api_type'] ?? '') === 'cjdropshipping' && ($cjV = CgDropCj::doConfig())) {
        if (function_exists('set_time_limit')) @set_time_limit(120);
        try { $video = cg_drop_anexar_video($db, $produtoId, $cjV); } catch (\Throwable $e) { $video = ['ok' => false, 'texto' => 'vídeo: ' . mb_substr($e->getMessage(), 0, 120)]; }
    }
    cg_auditar($p->slug, 'drop_importar', 'produto', $produtoId, ['hub' => $hubId, 'preco_usd' => $preco / 100, 'variacoes' => count($variacoes), 'video' => $video['texto'] ?? null]);
    return ['ok' => true, 'produto_id' => $produtoId, 'repetido' => false, 'rascunho' => true, 'preco_sugerido_usd' => $preco / 100,
            'preco_minimo_usd' => round(cg_drop_preco_minimo($db, $produtoId) / 100, 2), 'video' => $video];
}

/** Menor preço base que respeita a margem mínima em TODAS as variações (custo + frete de cada uma). */
function cg_drop_preco_minimo(PDO $db, string $produtoId, ?array $variacoes = null): int
{
    $st = $db->prepare("SELECT l.variacao_id, v.custo_centavos, h.frete_centavos FROM drop_store_links l JOIN drop_hub_products h ON h.id = l.hub_product_id
                          LEFT JOIN drop_hub_variants v ON v.hub_product_id = l.hub_product_id AND v.external_sku_id = l.external_sku_id WHERE l.produto_id = ?");
    $st->execute([$produtoId]);
    $variacoes = $variacoes ?? (cg_mart_ext_ler()[$produtoId]['variacoes'] ?? []);
    $adic = []; foreach ($variacoes as $v) $adic[$v['id']] = (int) round(((float) $v['preco_adicional_usd']) * 100);
    $min = 0;
    foreach ($st->fetchAll() as $l) {
        $precisa = (int) ceil(round(((int) $l['custo_centavos'] + (int) $l['frete_centavos']) * cg_drop_margem_min(), 4)) - ($adic[$l['variacao_id']] ?? 0);
        $min = max($min, $precisa);
    }
    return $min;
}

/** Publicar (ou mudar preço): exige margem mínima sobre custo + frete. Despublicar: preco ausente e publicar=false. */
function cg_acao_drop_publicar(CgPessoa $p, array $b): array
{
    cg_drop_exigir_admin($p);
    cg_limite($p, 'drop');
    $db = cg_db();
    $pid = (string) ($b['produto_id'] ?? '');
    if (!cg_drop_produto_vinculado($db, $pid)) throw new CgErro('Este produto não veio do hub de fornecedores.', 'nao_encontrado', 404);
    $publicar = ($b['publicar'] ?? true) !== false;
    $nome = cg_texto($b['nome'] ?? null, 120, false, 'nome');
    $desc = cg_texto($b['descricao'] ?? null, 2000, false, 'descrição');
    $preco = isset($b['preco_usd']) ? (int) round(((float) $b['preco_usd']) * 100) : null;
    $minimo = cg_drop_preco_minimo($db, $pid);
    if ($publicar) {
        $atual = (int) round(((float) (cg_drop_catalogo_bruto()[$pid]['preco_dolar'] ?? 0)) * 100);
        $final = $preco ?? $atual;
        if ($final < $minimo) throw new CgErro('Preço abaixo da margem mínima. O menor preço para este produto é US$ ' . number_format($minimo / 100, 2, ',', '.') . '.', 'margem_baixa', 409);
        $ext = cg_mart_ext_ler()[$pid] ?? [];
        if (empty($ext['fornecedor']['ativo'])) throw new CgErro('O fornecedor pausou este produto' . (!empty($ext['fornecedor']['motivo_pausa']) ? ': ' . $ext['fornecedor']['motivo_pausa'] : '') . '.', 'fornecedor_pausado', 409);
    }
    cg_drop_catalogo_alterar(function (array $cat) use ($pid, $publicar, $preco, $nome, $desc) {
        if (!isset($cat[$pid])) throw new CgErro('Produto não encontrado no Mart.', 'nao_encontrado', 404);
        if ($preco !== null) $cat[$pid]['preco_dolar'] = round($preco / 100, 2);
        if ($nome !== null) $cat[$pid]['nome'] = $nome;
        if ($desc !== null) $cat[$pid]['descricao'] = $desc;
        $cat[$pid]['ativo'] = $publicar;
        $cat[$pid]['atualizado_em'] = gmdate('c');
        return [$cat, true];
    });
    $cat = cg_drop_catalogo_bruto();
    cg_auditar($p->slug, $publicar ? 'drop_publicar' : 'drop_despublicar', 'produto', $pid, ['preco_usd' => (float) ($cat[$pid]['preco_dolar'] ?? 0)]);
    return ['ok' => true, 'produto_id' => $pid, 'publicado' => $publicar, 'preco_usd' => (float) ($cat[$pid]['preco_dolar'] ?? 0), 'preco_minimo_usd' => round($minimo / 100, 2)];
}

/** Situação do módulo: fornecedores, última sincronização, travas e quantos itens há em cada ponto. */
function cg_acao_drop_status(CgPessoa $p, array $b): array
{
    cg_drop_exigir_admin($p);
    $db = cg_db();
    cg_drop_garantir_cj($db);
    $fila = [];
    foreach ($db->query("SELECT estado, COUNT(*) n FROM drop_fulfillment_orders GROUP BY estado")->fetchAll() as $r) $fila[$r['estado']] = (int) $r['n'];
    $sups = array_map(fn($s) => ['id' => (int) $s['id'], 'nome' => $s['nome'], 'tipo' => $s['api_type'], 'status' => $s['status'],
        'ultima_sincronizacao' => $s['ultima_sincronizacao'], 'ultimo_resultado' => $s['ultimo_resultado']], $db->query("SELECT * FROM drop_suppliers ORDER BY id")->fetchAll());
    return ['ok' => true, 'fornecedores' => $sups, 'fila' => $fila,
            'hub_ativos' => (int) $db->query("SELECT COUNT(*) FROM drop_hub_products WHERE ativo = 1" . (cg_drop_internacional() ? '' : " AND shipping_origin = 'BR'"))->fetchColumn(),
            'internacional' => cg_drop_internacional(),
            'cj_configurada' => CgDropCj::doConfig() !== null, 'cj_sandbox' => cg_drop_cfg('DROP_CJ_SANDBOX', false) === true,
            'envio_automatico' => cg_drop_envio_automatico(), 'pagar_com_saldo_cj' => cg_drop_cfg('DROP_CJ_PAGAR_COM_SALDO', false) === true,
            'margem_minima' => cg_drop_margem_min()];
}

/** Cadastra ou altera um fornecedor de feed nacional (XML no padrão Google Merchant, ou JSON). */
function cg_acao_drop_fornecedor_salvar(CgPessoa $p, array $b): array
{
    cg_drop_exigir_admin($p);
    $db = cg_db();
    $nome = cg_texto($b['nome'] ?? null, 80, true, 'nome do fornecedor');
    $tipo = cg_enum($b['tipo'] ?? null, ['xml_feed', 'json_feed'], 'xml_feed', 'tipo');
    $url = trim((string) ($b['url'] ?? ''));
    if (!preg_match('#^https://[^\s]{4,300}$#', $url)) throw new CgErro('O feed precisa de um endereço https.', 'url_invalida');
    $frete = (int) round(((float) ($b['frete_padrao_usd'] ?? 0)) * 100);
    $prazo = filter_var($b['prazo_dias'] ?? 7, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 60]]);
    if ($prazo === false || $frete < 0 || $frete > 10000) throw new CgErro('Prazo de 1 a 60 dias e frete de 0 a 100 dólares.', 'valor_invalido');
    $status = cg_enum($b['status'] ?? null, ['ativo', 'pausado'], 'ativo', 'status');
    $db->prepare("INSERT INTO drop_suppliers (nome, api_type, base_url, frete_padrao_centavos, prazo_dias, status) VALUES (?,?,?,?,?,?)
                  ON DUPLICATE KEY UPDATE api_type=VALUES(api_type), base_url=VALUES(base_url), frete_padrao_centavos=VALUES(frete_padrao_centavos), prazo_dias=VALUES(prazo_dias), status=VALUES(status)")
       ->execute([$nome, $tipo, $url, $frete, (int) $prazo, $status]);
    cg_auditar($p->slug, 'drop_fornecedor_salvar', 'fornecedor', $nome, ['tipo' => $tipo, 'status' => $status]);
    return cg_acao_drop_status($p, []);
}

/**
 * Diagnóstico da CJ (admin): poucas perguntas diretas, só contagens — nunca a chave nem o token. Serve para saber,
 * quando a sincronização traz 0, se a CJ tem mesmo produto com estoque no Brasil para esta conta e com qual filtro.
 */
function cg_acao_drop_diagnostico(CgPessoa $p, array $b): array
{
    cg_drop_exigir_admin($p);
    cg_limite($p, 'drop_sinc');
    $cj = CgDropCj::doConfig();
    if (!$cj) return ['ok' => true, 'cj_configurada' => false, 'linhas' => [['pergunta' => 'Chave da CJ no config.php', 'resposta' => 'ausente']]];
    if (function_exists('set_time_limit')) @set_time_limit(60);
    $linhas = [];
    $perg = function (string $pergunta, callable $f) use (&$linhas) {
        try { $linhas[] = ['pergunta' => $pergunta, 'resposta' => $f()]; }
        catch (\Throwable $e) { $linhas[] = ['pergunta' => $pergunta, 'resposta' => 'erro: ' . mb_substr($e->getMessage(), 0, 160)]; }
    };
    $perg('Armazéns que a CJ lista', function () use ($cj) {
        $a = $cj->armazens();
        return $a ? implode(', ', array_map(fn($w) => trim($w['pais'] . ' ' . $w['nome']), $a)) : 'nenhum';
    });
    $perg('Produtos na CJ (total)', fn() => (string) $cj->contar([]));
    $perg('Com estoque no Brasil (countryCode=BR)', fn() => (string) $cj->contar(['countryCode' => 'BR']));
    $perg('Brasil, busca de armazém global (isWarehouse)', fn() => (string) $cj->contar(['countryCode' => 'BR', 'isWarehouse' => 'true']));
    $perg('Brasil com estoque de 20 ou mais', fn() => (string) $cj->contar(['countryCode' => 'BR', 'startWarehouseInventory' => (int) cg_drop_cfg('DROP_ESTOQUE_MINIMO', 20)]));
    $perg('Brasil, em alta (productFlag=0)', fn() => (string) $cj->contar(['countryCode' => 'BR', 'productFlag' => 0]));
    cg_auditar($p->slug, 'drop_diagnostico', 'fornecedor', 'CJdropshipping');
    return ['ok' => true, 'cj_configurada' => true, 'sandbox' => cg_drop_cfg('DROP_CJ_SANDBOX', false) === true, 'linhas' => $linhas];
}

/** Roda a sincronização agora (limite menor que o do cron, para a tela não esperar demais). */
function cg_acao_drop_sincronizar(CgPessoa $p, array $b): array
{
    cg_drop_exigir_admin($p);
    cg_limite($p, 'drop_sinc');
    // pelo botão: poucas palavras, poucos produtos e um prazo abaixo do corte da hospedagem; o cron faz a rodada grande
    if (function_exists('set_time_limit')) @set_time_limit(120);
    $r = cg_drop_sincronizar_tudo(cg_db(), ['limite' => (int) cg_drop_cfg('DROP_SINC_LIMITE_TELA', 8),
        'max_palavras' => (int) cg_drop_cfg('DROP_SINC_PALAVRAS_TELA', 3), 'prazo_s' => (float) cg_drop_cfg('DROP_SINC_PRAZO_TELA_S', 20)]);
    $resumo = [];
    foreach (cg_db()->query("SELECT nome, ultimo_resultado FROM drop_suppliers WHERE status = 'ativo' ORDER BY id")->fetchAll() as $f) $resumo[] = $f['nome'] . ': ' . $f['ultimo_resultado'];
    return ['ok' => true, 'resultado' => $r, 'resumo' => $resumo];
}

function cg_drop_fila_saida(array $f): array
{
    return ['id' => (int) $f['id'], 'pedido_id' => $f['pedido_id'], 'estado' => $f['estado'], 'quantidade' => (int) $f['quantidade'],
            'produto' => $f['produto_nome'] ?? null, 'valor_usd' => isset($f['valor_usd']) ? (float) $f['valor_usd'] : null,
            'fornecedor' => $f['fornecedor'] ?? null, 'external_order_id' => $f['external_order_id'], 'rastreio' => $f['rastreio'],
            'transportadora' => $f['transportadora'], 'custo_real_usd' => $f['custo_real_centavos'] !== null ? (int) $f['custo_real_centavos'] / 100 : null,
            'tentativas' => (int) $f['tentativas'], 'ultimo_erro' => $f['ultimo_erro'], 'destino' => $f['cidade'] ? $f['cidade'] . '/' . $f['uf'] : null,
            'criado_em' => $f['criado_em']];
}

function cg_acao_drop_fila_listar(CgPessoa $p, array $b): array
{
    cg_drop_exigir_admin($p);
    $rows = cg_db()->query("SELECT f.*, s.nome AS fornecedor, pe.valor_usd, pe.produto_id, en.cidade, en.uf FROM drop_fulfillment_orders f
                              JOIN drop_suppliers s ON s.id = f.supplier_id JOIN cg_pedidos pe ON pe.pedido_id = f.pedido_id
                              LEFT JOIN cg_pedido_entrega en ON en.pedido_id = f.pedido_id ORDER BY f.id DESC LIMIT 100")->fetchAll();
    $cat = cg_mart_catalogo();
    foreach ($rows as &$r) $r['produto_nome'] = (string) ($cat[$r['produto_id']]['nome'] ?? $r['produto_id']);
    return ['ok' => true, 'fila' => array_map('cg_drop_fila_saida', $rows), 'envio_automatico' => cg_drop_envio_automatico()];
}

/** O admin aprova o envio: a ordem vai ao fornecedor agora (CJ) ou fica pronta para ele fazer o pedido (feed). */
function cg_acao_drop_fila_aprovar(CgPessoa $p, array $b): array
{
    cg_drop_exigir_admin($p);
    $db = cg_db();
    $id = (int) ($b['id'] ?? 0);
    $st = $db->prepare("UPDATE drop_fulfillment_orders SET estado = 'pronto', aprovado_por = ? WHERE id = ? AND estado IN ('aguardando_aprovacao','falhou')");
    $st->execute([$p->slug, $id]);
    if ($st->rowCount() === 0) throw new CgErro('Esta ordem não está esperando aprovação.', 'estado_invalido', 409);
    $db->prepare("UPDATE drop_fulfillment_orders SET tentativas = 0 WHERE id = ?")->execute([$id]);
    cg_auditar($p->slug, 'drop_aprovar_envio', 'fila', (string) $id);
    $r = cg_drop_processar_fila($db, null, 1, $id);
    $f = $db->prepare("SELECT f.*, NULL AS cidade, NULL AS uf FROM drop_fulfillment_orders f WHERE id = ?"); $f->execute([$id]);
    return ['ok' => true, 'ordem' => cg_drop_fila_saida($f->fetch()), 'rodada' => $r];
}

/** Fornecedor de feed (sem API de pedido): o admin fez o pedido lá e informa o número e o rastreio aqui. */
function cg_acao_drop_fila_marcar_enviado(CgPessoa $p, array $b): array
{
    cg_drop_exigir_admin($p);
    $db = cg_db();
    $id = (int) ($b['id'] ?? 0);
    $num = cg_texto($b['numero_pedido_fornecedor'] ?? null, 80, true, 'número do pedido no fornecedor');
    $track = cg_texto($b['rastreio'] ?? null, 80, false, 'rastreio');
    $st = $db->prepare("UPDATE drop_fulfillment_orders SET estado = ?, external_order_id = ?, rastreio = ? WHERE id = ? AND estado IN ('pronto','enviado_ao_fornecedor')");
    $st->execute([$track ? 'em_transito' : 'enviado_ao_fornecedor', $num, $track, $id]);
    if ($st->rowCount() === 0) throw new CgErro('Aprove a ordem antes de marcar o envio.', 'estado_invalido', 409);
    $f = $db->prepare("SELECT * FROM drop_fulfillment_orders WHERE id = ?"); $f->execute([$id]); $f = $f->fetch();
    if ($track) {
        $up = $db->prepare("UPDATE cg_pedidos SET estado = 'enviado' WHERE pedido_id = ? AND estado = 'pago'"); $up->execute([$f['pedido_id']]);
        if ($up->rowCount()) { $pe = cg_pedido_ver_interno((string) $f['pedido_id']); if ($pe) cg_notificar((string) $pe['comprador_slug'], 'pedido_enviado', $p->slug, 'pedido', (string) $f['pedido_id']); }
    }
    cg_auditar($p->slug, 'drop_marcar_enviado', 'fila', (string) $id, ['rastreio' => $track]);
    return ['ok' => true];
}

/** O comprador informa ou corrige o endereço, enquanto o pedido ainda não foi ao fornecedor. */
function cg_acao_pedido_entrega_salvar(CgPessoa $p, array $b): array
{
    $db = cg_db();
    $pe = cg_pedido_ver_interno((string) ($b['pedido_id'] ?? ''));
    if (!$pe || $pe['comprador_slug'] !== $p->slug) throw new CgErro('Pedido não encontrado.', 'nao_encontrado', 404);
    if (!in_array($pe['estado'], ['aguardando_pagamento', 'pago'], true)) throw new CgErro('Este pedido não aceita mais mudança de endereço.', 'estado_invalido', 409);
    $f = cg_drop_fila_ver($db, (string) $pe['pedido_id']);
    if ($f && !in_array($f['estado'], ['sem_endereco', 'aguardando_aprovacao', 'pronto'], true)) throw new CgErro('O pedido já foi ao fornecedor: fale com o suporte para mudar o endereço.', 'ja_enviado', 409);
    $e = cg_drop_validar_entrega($b['entrega'] ?? null);
    cg_drop_gravar_entrega($db, (string) $pe['pedido_id'], $e);
    if ($f && $f['estado'] === 'sem_endereco') {
        $db->prepare("UPDATE drop_fulfillment_orders SET estado = ? WHERE id = ? AND estado = 'sem_endereco'")->execute([cg_drop_envio_automatico() ? 'pronto' : 'aguardando_aprovacao', $f['id']]);
    }
    cg_auditar($p->slug, 'pedido_entrega', 'pedido', (string) $pe['pedido_id'], ['cidade' => $e['cidade'], 'uf' => $e['uf']]);
    return ['ok' => true, 'entrega' => ['cidade' => $e['cidade'], 'uf' => $e['uf'], 'cep' => $e['cep']]];
}

/** Envio do pedido para o comprador e para o admin: estado, rastreio e destino (sem o endereço completo). */
function cg_drop_envio_do_pedido(PDO $db, string $pedidoId): ?array
{
    if (!cg_drop_instalado($db)) return null;
    $f = cg_drop_fila_ver($db, $pedidoId);
    $e = cg_drop_entrega($db, $pedidoId);
    if (!$f && !$e) return null;
    return ['estado' => $f['estado'] ?? null, 'rastreio' => $f['rastreio'] ?? null, 'transportadora' => $f['transportadora'] ?? null,
            'destino' => $e ? $e['cidade'] . '/' . $e['uf'] : null, 'precisa_endereco' => !$e];
}
