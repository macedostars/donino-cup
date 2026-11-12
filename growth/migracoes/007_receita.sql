-- COMMUNITY & GROWTH NETWORK — Fase 8: receita apurada e enviada ao Revenue Engine. Aditiva: só tabela cg_.
-- Uma linha por venda ou repasse confirmado por admin. Estorno muda o estado; a linha nunca é apagada.
CREATE TABLE IF NOT EXISTS cg_receita (
  receita_id VARCHAR(40) NOT NULL PRIMARY KEY,
  origem_tipo ENUM('mart_pedido','assinatura_criador','gorjeta') NOT NULL,
  origem_id VARCHAR(40) NOT NULL,
  modulo VARCHAR(40) NOT NULL DEFAULT 'community',
  favorecido VARCHAR(64) NOT NULL,                  -- criador que recebe, ou 'plataforma' (venda própria)
  bruto_centavos BIGINT NOT NULL,
  percentual DECIMAL(5,2) NOT NULL,                 -- comissão da plataforma aplicada (0 em venda própria)
  comissao_centavos BIGINT NOT NULL,
  liquido_centavos BIGINT NOT NULL,
  estado ENUM('apurada','estornada') NOT NULL DEFAULT 'apurada',
  criado_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  estornado_em DATETIME NULL,
  UNIQUE KEY uq_origem (origem_tipo, origem_id),
  KEY idx_favorecido (favorecido, estado)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
