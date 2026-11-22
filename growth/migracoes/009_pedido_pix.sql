-- Growth fase 6c — Pix do Mercado Pago no pedido do Mart (22/11/2026).
-- ADITIVO: só cria uma tabela. Cada linha é UMA cobrança Pix gerada para um pedido, com o valor em reais
-- CONGELADO na hora da cobrança (o pedido é em dólar; a cotação pode mudar depois). O pedido só vira "pago"
-- quando o pagamento, CONSULTADO na API do Mercado Pago, está aprovado e bate com este valor.
CREATE TABLE IF NOT EXISTS cg_pedido_pix (
  id INT AUTO_INCREMENT PRIMARY KEY,
  pedido_id VARCHAR(40) NOT NULL,
  referencia VARCHAR(80) NOT NULL,                  -- external_reference enviada ao Mercado Pago: cgped:<pedido>:<aleatório>
  payment_id VARCHAR(40) NOT NULL,                  -- id do pagamento no Mercado Pago
  valor_centavos_brl BIGINT NOT NULL,
  cotacao DECIMAL(10,4) NOT NULL,                   -- US$ → R$ usada no cálculo
  qr_code TEXT NOT NULL,                            -- Pix copia e cola
  qr_base64 MEDIUMTEXT NULL,                        -- imagem do QR (PNG em base64)
  expira_em VARCHAR(40) NULL,                       -- como o Mercado Pago devolve
  estado ENUM('pendente','pago','expirado','revisao','cancelado') NOT NULL DEFAULT 'pendente',
  motivo VARCHAR(300) NULL,                         -- por que foi para revisão (pago depois de cancelado, valor diferente)
  criado_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  atualizado_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uq_payment (payment_id),
  UNIQUE KEY uq_referencia (referencia),
  KEY idx_pedido (pedido_id, estado)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
