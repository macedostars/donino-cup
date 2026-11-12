-- COMMUNITY & GROWTH NETWORK — Fase 7: criadores (assinatura e gorjeta). Aditiva: só tabelas cg_.
-- Nada aqui cobra nada: pedidos nascem "aguardando_pagamento" e só viram confirmados com confirmação de ADMIN.
-- A comissão da plataforma NÃO é gravada aqui; ela será aplicada quando o percentual for definido pelo dono.
CREATE TABLE IF NOT EXISTS cg_criadores (
  criador_slug VARCHAR(64) NOT NULL PRIMARY KEY,
  nome_exibicao VARCHAR(60) NOT NULL,
  descricao VARCHAR(300) NULL,
  preco_assinatura_usd DECIMAL(6,2) NOT NULL,       -- preço mensal da assinatura (1 a 99,99)
  ativo TINYINT(1) NOT NULL DEFAULT 1,              -- 0 = não aceita novas assinaturas nem gorjetas; as existentes continuam
  criado_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  atualizado_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS cg_assinaturas_criador (
  assinatura_id VARCHAR(40) NOT NULL PRIMARY KEY,
  assinante_slug VARCHAR(64) NOT NULL,
  criador_slug VARCHAR(64) NOT NULL,
  estado ENUM('aguardando_pagamento','ativa','cancelada','encerrada') NOT NULL DEFAULT 'aguardando_pagamento',
  valor_usd DECIMAL(6,2) NOT NULL,                  -- preço vigente no momento do pedido
  pagamento_ref VARCHAR(120) NULL,
  criado_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  atualizado_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uq_par (assinante_slug, criador_slug),  -- uma linha por par: repetir o clique não cria outra
  KEY idx_criador (criador_slug, estado)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS cg_gorjetas (
  gorjeta_id VARCHAR(40) NOT NULL PRIMARY KEY,
  chave VARCHAR(80) NOT NULL,                       -- idempotência por remetente
  remetente_slug VARCHAR(64) NOT NULL,
  criador_slug VARCHAR(64) NOT NULL,
  valor_usd DECIMAL(6,2) NOT NULL,                  -- 1 a 500
  mensagem VARCHAR(200) NULL,
  estado ENUM('aguardando_pagamento','confirmada','cancelada') NOT NULL DEFAULT 'aguardando_pagamento',
  pagamento_ref VARCHAR(120) NULL,
  criado_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  atualizado_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uq_chave (remetente_slug, chave),
  KEY idx_criador (criador_slug, estado)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
