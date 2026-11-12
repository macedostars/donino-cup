-- COMMUNITY & GROWTH NETWORK — Fase 6: comércio autônomo (pedidos do Mart). Aditiva: só tabelas cg_.
-- Estoque: a reserva vive aqui (soma dos pedidos ativos). O estoque original do Mart NÃO é alterado.
CREATE TABLE IF NOT EXISTS cg_estoque_trava (
  produto_id VARCHAR(80) NOT NULL PRIMARY KEY,
  atualizado_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS cg_pedidos (
  pedido_id VARCHAR(40) NOT NULL PRIMARY KEY,
  chave VARCHAR(80) NOT NULL,                       -- idempotência: a mesma chave do mesmo comprador devolve o mesmo pedido
  comprador_slug VARCHAR(64) NOT NULL,
  produto_id VARCHAR(80) NOT NULL,
  variacao_id VARCHAR(30) NULL,
  quantidade INT NOT NULL,
  valor_usd DECIMAL(12,2) NOT NULL,                 -- valor cobrado em dólar (o Revenue Engine converte, fase 8)
  modelo_entrega VARCHAR(20) NOT NULL,
  estado ENUM('aguardando_pagamento','pago','enviado','concluido','cancelado','reembolsado') NOT NULL DEFAULT 'aguardando_pagamento',
  pagamento_ref VARCHAR(120) NULL,                  -- referência do pagamento confirmado (vazio até confirmar)
  motivo VARCHAR(300) NULL,
  criado_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  atualizado_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uq_chave (comprador_slug, chave),
  KEY idx_produto (produto_id, estado),
  KEY idx_comprador (comprador_slug, criado_em)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
