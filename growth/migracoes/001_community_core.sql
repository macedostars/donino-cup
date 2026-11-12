-- STARS POLARIS COMMUNITY & GROWTH NETWORK — Fase 1 (Community Core)
-- Migração NÃO destrutiva: só cria tabelas novas com prefixo cg_. Nenhuma tabela original é alterada.
-- Pode rodar mais de uma vez (IF NOT EXISTS). Remover tudo: 900_desfazer.sql (apaga só tabelas cg_).

CREATE TABLE IF NOT EXISTS cg_paginas (
  id INT AUTO_INCREMENT PRIMARY KEY,
  pagina_id VARCHAR(40) NOT NULL UNIQUE,
  slug VARCHAR(60) NOT NULL UNIQUE,
  nome VARCHAR(120) NOT NULL,
  tipo ENUM('empresa','creator','marca','instituicao') NOT NULL DEFAULT 'empresa',
  categoria VARCHAR(60) NULL,
  descricao TEXT NULL,
  site VARCHAR(255) NULL,
  avatar_url VARCHAR(500) NULL,
  capa_url VARCHAR(500) NULL,
  dono_slug VARCHAR(64) NOT NULL,
  verificada TINYINT(1) NOT NULL DEFAULT 0,
  estado ENUM('ativa','suspensa','removida') NOT NULL DEFAULT 'ativa',
  criado_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  atualizado_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  KEY idx_dono (dono_slug), KEY idx_tipo (tipo, estado)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS cg_pagina_membros (
  pagina_id VARCHAR(40) NOT NULL,
  pessoa_slug VARCHAR(64) NOT NULL,
  papel ENUM('dono','admin','editor') NOT NULL DEFAULT 'editor',
  criado_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (pagina_id, pessoa_slug),
  CONSTRAINT fk_cg_pm_pagina FOREIGN KEY (pagina_id) REFERENCES cg_paginas(pagina_id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS cg_grupos (
  id INT AUTO_INCREMENT PRIMARY KEY,
  grupo_id VARCHAR(40) NOT NULL UNIQUE,
  slug VARCHAR(60) NOT NULL UNIQUE,
  nome VARCHAR(120) NOT NULL,
  descricao TEXT NULL,
  tema VARCHAR(60) NULL,
  privacidade ENUM('publico','privado') NOT NULL DEFAULT 'publico',
  dono_slug VARCHAR(64) NOT NULL,
  estado ENUM('ativo','suspenso','removido') NOT NULL DEFAULT 'ativo',
  criado_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_tema (tema, estado)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS cg_grupo_membros (
  grupo_id VARCHAR(40) NOT NULL,
  pessoa_slug VARCHAR(64) NOT NULL,
  papel ENUM('dono','moderador','membro') NOT NULL DEFAULT 'membro',
  estado ENUM('ativo','pendente','banido') NOT NULL DEFAULT 'ativo',
  criado_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (grupo_id, pessoa_slug),
  KEY idx_pessoa (pessoa_slug, estado),
  CONSTRAINT fk_cg_gm_grupo FOREIGN KEY (grupo_id) REFERENCES cg_grupos(grupo_id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS cg_seguidores (
  seguidor_slug VARCHAR(64) NOT NULL,
  alvo_tipo ENUM('pessoa','pagina') NOT NULL,
  alvo_id VARCHAR(64) NOT NULL,
  criado_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (seguidor_slug, alvo_tipo, alvo_id),
  KEY idx_alvo (alvo_tipo, alvo_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- Conteúdo novo (o original continua em `publicacoes`, intocado).
CREATE TABLE IF NOT EXISTS cg_conteudos (
  id INT AUTO_INCREMENT PRIMARY KEY,
  conteudo_id VARCHAR(40) NOT NULL UNIQUE,
  autor_slug VARCHAR(64) NOT NULL,
  pagina_id VARCHAR(40) NULL,                       -- publicado "como" uma página
  destino ENUM('perfil','pagina','grupo') NOT NULL DEFAULT 'perfil',
  destino_id VARCHAR(64) NULL,                      -- pagina_id ou grupo_id
  visibilidade ENUM('publico','seguidores','amigos','grupo') NOT NULL DEFAULT 'publico',
  tipo ENUM('texto','imagem','galeria','video','evento','vitrine','compartilhamento') NOT NULL DEFAULT 'texto',
  texto TEXT NULL,
  midias JSON NULL,                                  -- [{url, tipo:'imagem'|'video', origem:'enviada'|'ia'|'mart'}]
  produto_ids JSON NULL,                             -- ids do Polaris Mart (vitrine)
  compartilha_origem ENUM('original','cg') NULL,
  compartilha_id VARCHAR(64) NULL,
  patrocinio ENUM('nenhum','aguardando','aprovado','recusado','encerrado') NOT NULL DEFAULT 'nenhum',
  campanha_id VARCHAR(64) NULL,
  estado ENUM('publicado','removido','em_moderacao') NOT NULL DEFAULT 'publicado',
  criado_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  atualizado_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  KEY idx_autor (autor_slug, criado_em), KEY idx_destino (destino, destino_id, criado_em),
  KEY idx_vis (visibilidade, estado, criado_em), KEY idx_patrocinio (patrocinio, estado)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS cg_curtidas (
  conteudo_id VARCHAR(40) NOT NULL,
  pessoa_slug VARCHAR(64) NOT NULL,
  criado_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (conteudo_id, pessoa_slug),
  CONSTRAINT fk_cg_curtida FOREIGN KEY (conteudo_id) REFERENCES cg_conteudos(conteudo_id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS cg_comentarios (
  id INT AUTO_INCREMENT PRIMARY KEY,
  comentario_id VARCHAR(40) NOT NULL UNIQUE,
  conteudo_id VARCHAR(40) NOT NULL,
  autor_slug VARCHAR(64) NOT NULL,
  texto TEXT NOT NULL,
  estado ENUM('publicado','removido') NOT NULL DEFAULT 'publicado',
  criado_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_conteudo (conteudo_id, criado_em),
  CONSTRAINT fk_cg_comentario FOREIGN KEY (conteudo_id) REFERENCES cg_conteudos(conteudo_id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS cg_eventos_agenda (
  conteudo_id VARCHAR(40) NOT NULL PRIMARY KEY,
  titulo VARCHAR(160) NOT NULL,
  inicio DATETIME NOT NULL,
  fim DATETIME NULL,
  local_texto VARCHAR(255) NULL,
  link VARCHAR(500) NULL,
  pago TINYINT(1) NOT NULL DEFAULT 0,               -- cobrança só pela Fase 8 (Revenue Engine)
  CONSTRAINT fk_cg_evento FOREIGN KEY (conteudo_id) REFERENCES cg_conteudos(conteudo_id) ON DELETE CASCADE,
  KEY idx_inicio (inicio)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS cg_eventos_presencas (
  conteudo_id VARCHAR(40) NOT NULL,
  pessoa_slug VARCHAR(64) NOT NULL,
  resposta ENUM('vou','talvez','nao') NOT NULL,
  atualizado_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (conteudo_id, pessoa_slug),
  CONSTRAINT fk_cg_presenca FOREIGN KEY (conteudo_id) REFERENCES cg_eventos_agenda(conteudo_id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- Notificações dos tipos novos (o enum de notificacoes_sociais é fechado; a leitura une as duas).
CREATE TABLE IF NOT EXISTS cg_notificacoes (
  id INT AUTO_INCREMENT PRIMARY KEY,
  destinatario_slug VARCHAR(64) NOT NULL,
  tipo VARCHAR(40) NOT NULL,
  ator_slug VARCHAR(64) NOT NULL,
  alvo_tipo VARCHAR(20) NULL,
  alvo_id VARCHAR(64) NULL,
  criado_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  lida_em DATETIME NULL,
  KEY idx_dest (destinatario_slug, lida_em, criado_em)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS cg_denuncias (
  id INT AUTO_INCREMENT PRIMARY KEY,
  denuncia_id VARCHAR(40) NOT NULL UNIQUE,
  denunciante_slug VARCHAR(64) NOT NULL,
  alvo_tipo ENUM('conteudo','comentario','pagina','grupo') NOT NULL,
  alvo_id VARCHAR(64) NOT NULL,
  motivo VARCHAR(500) NOT NULL,
  estado ENUM('pendente','procedente','improcedente') NOT NULL DEFAULT 'pendente',
  decidido_por VARCHAR(64) NULL,
  decidido_em DATETIME NULL,
  criado_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_uma_por_pessoa (denunciante_slug, alvo_tipo, alvo_id),
  KEY idx_estado (estado, criado_em)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- Limite de frequência por pessoa e ação (anti-spam).
CREATE TABLE IF NOT EXISTS cg_limites (
  pessoa_slug VARCHAR(64) NOT NULL,
  acao VARCHAR(40) NOT NULL,
  janela_inicio DATETIME NOT NULL,
  contagem INT NOT NULL DEFAULT 0,
  PRIMARY KEY (pessoa_slug, acao, janela_inicio)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- EVENTOS DE DOMÍNIO VERSIONADOS (outbox). Identificador único, origem, data, versão, contexto autorizado.
CREATE TABLE IF NOT EXISTS cg_eventos (
  evento_id CHAR(36) NOT NULL PRIMARY KEY,
  tipo VARCHAR(80) NOT NULL,
  versao SMALLINT NOT NULL DEFAULT 1,
  origem VARCHAR(40) NOT NULL DEFAULT 'community',
  ocorrido_em DATETIME(3) NOT NULL,
  ator_slug VARCHAR(64) NULL,
  sujeito_tipo VARCHAR(30) NULL,
  sujeito_id VARCHAR(64) NULL,
  chave_idempotencia VARCHAR(120) NULL UNIQUE,      -- o mesmo fato nunca vira dois eventos
  contexto JSON NOT NULL,
  KEY idx_tipo (tipo, ocorrido_em)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS cg_assinantes (
  assinante_id VARCHAR(40) NOT NULL PRIMARY KEY,
  nome VARCHAR(80) NOT NULL,
  url VARCHAR(500) NOT NULL,
  segredo_hash VARCHAR(255) NULL,                   -- o segredo HMAC fica no config (nunca no banco em claro)
  segredo_ref VARCHAR(80) NOT NULL,                 -- nome da constante/variável de ambiente com o segredo
  tipos JSON NOT NULL,                              -- ["community.*","mart.product.*"]
  ativo TINYINT(1) NOT NULL DEFAULT 1,
  criado_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS cg_entregas (
  evento_id CHAR(36) NOT NULL,
  assinante_id VARCHAR(40) NOT NULL,
  estado ENUM('pendente','entregue','falhou','descartado') NOT NULL DEFAULT 'pendente',
  tentativas INT NOT NULL DEFAULT 0,
  proxima_tentativa DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  ultimo_erro VARCHAR(500) NULL,
  entregue_em DATETIME NULL,
  PRIMARY KEY (evento_id, assinante_id),
  KEY idx_fila (estado, proxima_tentativa),
  CONSTRAINT fk_cg_entrega_evento FOREIGN KEY (evento_id) REFERENCES cg_eventos(evento_id) ON DELETE CASCADE,
  CONSTRAINT fk_cg_entrega_assinante FOREIGN KEY (assinante_id) REFERENCES cg_assinantes(assinante_id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- Eventos recebidos de outros módulos (consumo idempotente).
CREATE TABLE IF NOT EXISTS cg_eventos_recebidos (
  evento_id CHAR(36) NOT NULL PRIMARY KEY,
  tipo VARCHAR(80) NOT NULL,
  origem VARCHAR(40) NOT NULL,
  recebido_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  resultado VARCHAR(40) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- Auditoria própria do módulo (append-only por convenção; nunca é atualizada).
CREATE TABLE IF NOT EXISTS cg_auditoria (
  id BIGINT AUTO_INCREMENT PRIMARY KEY,
  ator_slug VARCHAR(64) NOT NULL,
  acao VARCHAR(60) NOT NULL,
  alvo_tipo VARCHAR(30) NULL,
  alvo_id VARCHAR(64) NULL,
  detalhe JSON NULL,
  criado_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_ator (ator_slug, criado_em), KEY idx_acao (acao, criado_em)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
