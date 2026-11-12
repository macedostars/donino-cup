-- COMMUNITY & GROWTH NETWORK — Fase 2: Polaris Growth Director (orquestração dos agentes EXISTENTES)
-- Aditiva: só cria tabelas novas cg_diretor_*. Não toca agentes.json nem nenhuma tabela original.
CREATE TABLE IF NOT EXISTS cg_diretor_missoes (
  missao_id VARCHAR(40) NOT NULL PRIMARY KEY,
  modelo VARCHAR(40) NOT NULL,
  titulo VARCHAR(160) NOT NULL,
  alvo JSON NULL,                                   -- ex.: {"produto_id": "...", "pagina_id": "..."}
  estado ENUM('em_andamento','aguardando_aprovacao','concluida','falhou','cancelada') NOT NULL DEFAULT 'em_andamento',
  criado_por VARCHAR(64) NOT NULL,
  limite_execucoes INT NOT NULL DEFAULT 20,         -- teto de execuções de agentes desta missão
  execucoes INT NOT NULL DEFAULT 0,
  unidades_uso INT NOT NULL DEFAULT 0,              -- uso medido (convertido em créditos pelo Revenue Engine, Fase 8)
  campanha_id VARCHAR(40) NULL,
  criado_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  atualizado_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  KEY idx_estado (estado, atualizado_em), KEY idx_autor (criado_por)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS cg_diretor_etapas (
  etapa_id VARCHAR(40) NOT NULL PRIMARY KEY,
  missao_id VARCHAR(40) NOT NULL,
  ordem INT NOT NULL,
  papel VARCHAR(40) NOT NULL,                       -- papel no plano (pesquisa_concorrencia, post_community…)
  executor_tipo ENUM('app_agente','vs_agente','community','mart','humano') NOT NULL,
  executor_id VARCHAR(60) NOT NULL,                 -- id do agente existente (ex.: radar-concorrentes) ou da função interna
  departamento VARCHAR(30) NULL,
  opcional TINYINT(1) NOT NULL DEFAULT 0,
  exige_aprovacao TINYINT(1) NOT NULL DEFAULT 0,
  estado ENUM('pendente','executando','ok','falhou','aguardando_aprovacao','recusada','pulada') NOT NULL DEFAULT 'pendente',
  saida JSON NULL,
  motivo VARCHAR(300) NULL,
  tentativas INT NOT NULL DEFAULT 0,
  unidades_uso INT NOT NULL DEFAULT 0,
  decidido_por VARCHAR(64) NULL,
  iniciado_em DATETIME NULL, terminado_em DATETIME NULL,
  UNIQUE KEY uq_ordem (missao_id, ordem),
  KEY idx_estado (estado)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
