-- COMMUNITY & GROWTH NETWORK — Fase 3: Growth Intelligence (leads, sinais de interesse). Aditiva: só tabelas novas.
CREATE TABLE IF NOT EXISTS cg_leads (
  lead_id VARCHAR(40) NOT NULL PRIMARY KEY,
  chave CHAR(40) NOT NULL UNIQUE,                   -- sha1(pessoa|pagina|produto): um lead por pessoa e oferta
  pessoa_slug VARCHAR(64) NOT NULL,
  pagina_id VARCHAR(40) NULL,                       -- página dona da oferta (NULL = oferta publicada por pessoa)
  dono_slug VARCHAR(64) NOT NULL,                   -- quem pode ver o lead (autor do conteúdo / equipe da página)
  produto_id VARCHAR(80) NULL,
  campanha_id VARCHAR(40) NULL,
  conteudo_id VARCHAR(40) NULL,                     -- conteúdo onde o interesse apareceu
  origem ENUM('interesse','engajamento') NOT NULL,  -- interesse = a pessoa clicou "Tenho interesse" (consentimento)
  consentimento_contato TINYINT(1) NOT NULL DEFAULT 0,
  pontos INT NOT NULL DEFAULT 0,
  estado ENUM('novo','contatado','convertido','descartado') NOT NULL DEFAULT 'novo',
  criado_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  atualizado_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  KEY idx_dono (dono_slug, estado), KEY idx_pagina (pagina_id, estado), KEY idx_pessoa (pessoa_slug)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
