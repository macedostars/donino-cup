-- COMMUNITY & GROWTH NETWORK — Fase 4: distribuição externa PELA Central de redes do Visual Studio. Aditiva.
CREATE TABLE IF NOT EXISTS cg_distribuicoes (
  distribuicao_id VARCHAR(40) NOT NULL PRIMARY KEY,   -- também é a chave de idempotência enviada ao Studio
  conteudo_id VARCHAR(40) NOT NULL,
  pedido_por VARCHAR(64) NOT NULL,
  marca_id CHAR(36) NOT NULL,
  contas JSON NOT NULL,
  recursos JSON NULL,                                   -- peças da biblioteca do Studio (com licença)
  texto TEXT NOT NULL,
  agendada_para DATETIME NOT NULL,
  estado ENUM('enviando','aguardando_aprovacao','agendada','publicada','parcial','falhou','cancelada','erro_envio') NOT NULL DEFAULT 'enviando',
  publicacoes JSON NULL,                                -- estado de cada post na Central (rede, estado, url, erro)
  erro VARCHAR(300) NULL,
  tentativas INT NOT NULL DEFAULT 0,
  consultado_em DATETIME NULL,
  criado_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  atualizado_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  KEY idx_conteudo (conteudo_id), KEY idx_estado (estado, atualizado_em)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
