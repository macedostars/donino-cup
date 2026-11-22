-- Growth fase 6b — Dropshipping: hub de fornecedores, importação para o Mart e fila de envio ao fornecedor (22/11/2026).
-- ADITIVO: só cria tabelas novas. O catálogo do Mart (produtos.json) e a extensão (growth-mart-extensao.json)
-- continuam como são; o vínculo de um produto do Mart com o fornecedor fica em drop_store_links.
-- Valores em CENTAVOS DE DÓLAR (o Mart vende em dólar; o custo da CJ também é em dólar).

CREATE TABLE IF NOT EXISTS drop_suppliers (
  id INT AUTO_INCREMENT PRIMARY KEY,
  nome VARCHAR(80) NOT NULL,
  api_type ENUM('cjdropshipping','xml_feed','json_feed') NOT NULL,
  base_url VARCHAR(300) NULL,                       -- endereço do feed (https); na CJ fica vazio (usa DROP_CJ_API_BASE)
  credencial_ref VARCHAR(60) NULL,                  -- NOME da constante do config.php com a chave (a chave nunca fica no banco)
  frete_padrao_centavos INT NOT NULL DEFAULT 0,     -- frete estimado por unidade quando o fornecedor não informa (feeds)
  prazo_dias INT NOT NULL DEFAULT 7,
  status ENUM('ativo','pausado') NOT NULL DEFAULT 'ativo',
  ultima_sincronizacao DATETIME NULL,
  ultimo_resultado VARCHAR(300) NULL,
  criado_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_nome (nome)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS drop_hub_products (
  id INT AUTO_INCREMENT PRIMARY KEY,
  supplier_id INT NOT NULL,
  external_product_id VARCHAR(80) NOT NULL,
  titulo VARCHAR(200) NOT NULL,
  descricao TEXT NULL,
  images_json TEXT NOT NULL,                        -- lista de URLs https
  custo_centavos BIGINT NOT NULL,                   -- menor custo entre as variações com estoque no Brasil
  frete_centavos BIGINT NOT NULL DEFAULT 0,         -- frete BR→BR estimado por unidade
  preco_sugerido_centavos BIGINT NOT NULL,          -- >= margem mínima × (custo + frete)
  categoria VARCHAR(120) NULL,
  shipping_origin CHAR(2) NOT NULL,                 -- 'BR' no lançamento (só origem Brasil é importável)
  prazo_dias INT NULL,
  estoque_total INT NOT NULL DEFAULT 0,
  nota_media DECIMAL(3,2) NULL,                     -- média das avaliações, quando o fornecedor informa
  avaliacoes INT NOT NULL DEFAULT 0,
  trend_score DECIMAL(6,2) NOT NULL DEFAULT 0,      -- 0 a 100: demanda (listagens), estoque, prazo e margem
  ativo TINYINT(1) NOT NULL DEFAULT 1,              -- 0 = sumiu do fornecedor, sem estoque no Brasil ou margem impossível
  motivo_inativo VARCHAR(200) NULL,
  criado_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  sincronizado_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_externo (supplier_id, external_product_id),
  KEY idx_vitrine (ativo, shipping_origin, trend_score)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS drop_hub_variants (
  id INT AUTO_INCREMENT PRIMARY KEY,
  hub_product_id INT NOT NULL,
  external_sku_id VARCHAR(80) NOT NULL,             -- na CJ: vid
  sku VARCHAR(80) NULL,
  attributes_json VARCHAR(500) NOT NULL,            -- ex.: {"opcao":"Black-XL"}
  custo_centavos BIGINT NOT NULL,
  stock_quantity INT NOT NULL DEFAULT 0,            -- estoque no Brasil
  imagem VARCHAR(400) NULL,
  sincronizado_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_var (hub_product_id, external_sku_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- Vínculo produto do Mart ↔ produto/variação do hub. Uma linha por variação importada (variacao_id NULL quando o
-- produto não tem variações). loja_id fica para o dia em que houver mais de uma loja (hoje é sempre NULL).
CREATE TABLE IF NOT EXISTS drop_store_links (
  id INT AUTO_INCREMENT PRIMARY KEY,
  produto_id VARCHAR(80) NOT NULL,
  variacao_id VARCHAR(30) NULL,
  hub_product_id INT NOT NULL,
  external_sku_id VARCHAR(80) NOT NULL,
  loja_id VARCHAR(40) NULL,
  importado_por VARCHAR(64) NOT NULL,
  importado_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_produto_var (produto_id, variacao_id),
  KEY idx_hub (hub_product_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- Fila de envio ao fornecedor: uma ordem por pedido pago com produto de dropshipping. A chave única em pedido_id
-- impede que o mesmo pedido vá duas vezes ao fornecedor.
CREATE TABLE IF NOT EXISTS drop_fulfillment_orders (
  id INT AUTO_INCREMENT PRIMARY KEY,
  pedido_id VARCHAR(40) NOT NULL,
  supplier_id INT NOT NULL,
  external_sku_id VARCHAR(80) NOT NULL,
  quantidade INT NOT NULL,
  estado ENUM('sem_endereco','aguardando_aprovacao','pronto','enviado_ao_fornecedor','em_transito','entregue','falhou','cancelado','cancelamento_pendente')
    NOT NULL DEFAULT 'aguardando_aprovacao',
  external_order_id VARCHAR(80) NULL,
  rastreio VARCHAR(80) NULL,
  transportadora VARCHAR(80) NULL,
  custo_real_centavos BIGINT NULL,                  -- o que o fornecedor cobrou (produto + frete)
  tentativas INT NOT NULL DEFAULT 0,
  ultimo_erro VARCHAR(300) NULL,
  aprovado_por VARCHAR(64) NULL,
  criado_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  atualizado_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uq_pedido (pedido_id),
  KEY idx_estado (estado, atualizado_em)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- Endereço de entrega de um pedido (dado pessoal, LGPD): visto só pelo comprador e pelo admin, enviado só ao
-- fornecedor daquele pedido e APAGADO depois de apagar_apos (a rotina do cron apaga).
CREATE TABLE IF NOT EXISTS cg_pedido_entrega (
  pedido_id VARCHAR(40) NOT NULL PRIMARY KEY,
  nome VARCHAR(80) NOT NULL,
  cpf CHAR(11) NOT NULL,
  telefone VARCHAR(20) NOT NULL,
  cep CHAR(8) NOT NULL,
  logradouro VARCHAR(120) NOT NULL,
  numero VARCHAR(20) NOT NULL,
  complemento VARCHAR(80) NULL,
  bairro VARCHAR(80) NOT NULL,
  cidade VARCHAR(80) NOT NULL,
  uf CHAR(2) NOT NULL,
  apagar_apos DATETIME NOT NULL,
  criado_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
