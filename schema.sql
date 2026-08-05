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
