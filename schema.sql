-- schema.sql — StarsPolaris (banco: serg6465_Polaris)
-- Executar via phpMyAdmin ou linha de comando

CREATE TABLE IF NOT EXISTS conversas (
    id INT AUTO_INCREMENT PRIMARY KEY,
    conversa_id VARCHAR(64) NOT NULL UNIQUE,
    usuario_slug VARCHAR(64) NOT NULL,
    titulo VARCHAR(255) DEFAULT NULL,
    criado_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    atualizado_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX idx_usuario (usuario_slug)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS mensagens (
    id INT AUTO_INCREMENT PRIMARY KEY,
    conversa_id VARCHAR(64) NOT NULL,
    papel ENUM('user','assistant') NOT NULL,
    conteudo MEDIUMTEXT NOT NULL,
    criado_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (conversa_id) REFERENCES conversas(conversa_id) ON DELETE CASCADE,
    INDEX idx_conversa (conversa_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS task_tracking (
    id INT AUTO_INCREMENT PRIMARY KEY,
    usuario_slug VARCHAR(64) NOT NULL,
    tarefa VARCHAR(255) NOT NULL,
    status ENUM('iniciada','pausada','concluida') NOT NULL DEFAULT 'iniciada',
    iniciado_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    pausado_em DATETIME DEFAULT NULL,
    concluido_em DATETIME DEFAULT NULL,
    tempo_total_segundos INT DEFAULT 0,
    INDEX idx_usuario (usuario_slug)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ============================================================
-- STARS POLARIS 3.0 — CORE (api/core/router.php), Fase 1
-- ============================================================
-- Migração aditiva: nenhuma tabela acima foi alterada. 'usuarios' é um
-- ESPELHO de identidade pro Core (permissao/auditoria/FK) — nunca guarda
-- token nem substitui POLARIS_USERS/pré-cadastro/admins-extra, que
-- continuam sendo a única fonte de autenticação real. Tokens atuais
-- (Sérgio/Daniela/Luiz/Bruno/Nilton) continuam válidos sem re-cadastro:
-- a linha em 'usuarios' é criada/atualizada sozinha na primeira
-- requisição de cada pessoa pelo router, não exige ação manual.

CREATE TABLE IF NOT EXISTS usuarios (
    id INT AUTO_INCREMENT PRIMARY KEY,
    usuario_slug VARCHAR(64) NOT NULL UNIQUE,
    nome VARCHAR(255) DEFAULT NULL,
    admin TINYINT(1) NOT NULL DEFAULT 0,
    master_admin TINYINT(1) NOT NULL DEFAULT 0,
    origem ENUM('polaris_users','admin_extra','pre_cadastro') NOT NULL DEFAULT 'polaris_users',
    criado_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    atualizado_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    ultimo_acesso_em DATETIME DEFAULT NULL,
    INDEX idx_admin (admin),
    INDEX idx_master (master_admin)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS modulos (
    id INT AUTO_INCREMENT PRIMARY KEY,
    modulo_slug VARCHAR(32) NOT NULL UNIQUE,
    nome VARCHAR(100) NOT NULL,
    ativo TINYINT(1) NOT NULL DEFAULT 1,
    risco_padrao ENUM('normal','alto') NOT NULL DEFAULT 'normal',
    criado_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- nenhum/leitura/execucao/admin, por pessoa e por módulo. Sem linha aqui
-- = cai no padrão do módulo (ver POLARIS_CORE_MODULOS em
-- api/core/modulos.php): 'ai' libera execucao pra não quebrar quem já
-- usa hoje; módulos novos ficam em 'nenhum' até o admin atribuir.
CREATE TABLE IF NOT EXISTS permissoes (
    id INT AUTO_INCREMENT PRIMARY KEY,
    usuario_id INT NOT NULL,
    modulo_slug VARCHAR(32) NOT NULL,
    nivel ENUM('nenhum','leitura','execucao','admin') NOT NULL DEFAULT 'nenhum',
    definido_por VARCHAR(64) DEFAULT NULL,
    atualizado_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uniq_usuario_modulo (usuario_id, modulo_slug),
    FOREIGN KEY (usuario_id) REFERENCES usuarios(id) ON DELETE CASCADE,
    INDEX idx_modulo (modulo_slug)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Log do próprio Core (roteamento/permissão) — separado do
-- polaris-secrets/auditoria.json que polaris.php já mantém pras ações
-- administrativas internas dele; este cobre toda requisição que passa
-- pelo router, aprovada ou não.
CREATE TABLE IF NOT EXISTS log_auditoria_core (
    id INT AUTO_INCREMENT PRIMARY KEY,
    usuario_slug VARCHAR(64) NOT NULL,
    modulo_slug VARCHAR(32) NOT NULL,
    acao VARCHAR(100) NOT NULL,
    nivel_permissao VARCHAR(16) DEFAULT NULL,
    confirmacao_exigida TINYINT(1) NOT NULL DEFAULT 0,
    confirmado TINYINT(1) NOT NULL DEFAULT 0,
    status VARCHAR(32) NOT NULL DEFAULT 'permitido',
    ip VARCHAR(45) DEFAULT NULL,
    criado_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_usuario (usuario_slug),
    INDEX idx_modulo (modulo_slug),
    INDEX idx_criado (criado_em)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
