-- 01_kernel_identity.sql
-- Kernel de governança — identidade de agente e conectores.
-- Requer MySQL 8.0+/MariaDB 10.6+. InnoDB, utf8mb4.

CREATE TABLE IF NOT EXISTS agents (
    id                BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    name              VARCHAR(120) NOT NULL,
    owner             VARCHAR(120) NOT NULL,
    purpose           VARCHAR(255) NOT NULL,
    is_active         TINYINT(1) NOT NULL DEFAULT 1,
    kill_switch_active TINYINT(1) NOT NULL DEFAULT 0,
    created_at        DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS connectors (
    id                    BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    name                  VARCHAR(80) NOT NULL UNIQUE,
    category              ENUM('commerce','finance','social','media','device','analytics') NOT NULL,
    owner                 VARCHAR(120) NOT NULL,
    purpose               VARCHAR(255) NOT NULL,
    allowed_actions       JSON NOT NULL,
    forbidden_actions     JSON NOT NULL,
    auth_method           VARCHAR(60) NOT NULL,
    token_lifetime_minutes SMALLINT UNSIGNED NOT NULL DEFAULT 60,
    approval_level        ENUM('none','required') NOT NULL DEFAULT 'required',
    logging_requirements  VARCHAR(255) NOT NULL DEFAULT 'full',
    revocation_method     VARCHAR(120) NOT NULL,
    mode_supported        ENUM('test','live','both') NOT NULL DEFAULT 'both',
    kill_switch_active    TINYINT(1) NOT NULL DEFAULT 0,
    created_at            DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Credenciais de agente por conector: curta duração, escopo declarado, revogáveis.
-- Nunca compartilhadas entre agentes (1 credencial = 1 agente + 1 conector).
CREATE TABLE IF NOT EXISTS agent_credentials (
    id            BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    agent_id      BIGINT UNSIGNED NOT NULL,
    connector_id  BIGINT UNSIGNED NOT NULL,
    token_hash    CHAR(64) NOT NULL UNIQUE,
    scope         JSON NOT NULL,
    mode          ENUM('test','live') NOT NULL DEFAULT 'test',
    expires_at    DATETIME NOT NULL,
    revoked_at    DATETIME NULL,
    created_at    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_ac_agent FOREIGN KEY (agent_id) REFERENCES agents(id) ON DELETE CASCADE,
    CONSTRAINT fk_ac_connector FOREIGN KEY (connector_id) REFERENCES connectors(id) ON DELETE CASCADE,
    INDEX idx_ac_expires (expires_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
