-- 02_policy_approval.sql

CREATE TABLE IF NOT EXISTS policy_rules (
    id                 BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    connector_id       BIGINT UNSIGNED NULL, -- NULL = regra global
    action             VARCHAR(80) NOT NULL,
    risk_level         ENUM('low','medium','high') NOT NULL,
    requires_approval  TINYINT(1) NOT NULL DEFAULT 0,
    blocked            TINYINT(1) NOT NULL DEFAULT 0, -- bloqueio de política, independente de risco
    created_at         DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_pr_connector FOREIGN KEY (connector_id) REFERENCES connectors(id) ON DELETE CASCADE,
    UNIQUE KEY uq_connector_action (connector_id, action)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS approval_requests (
    id             BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    session_id     CHAR(36) NOT NULL,
    agent_id       BIGINT UNSIGNED NOT NULL,
    connector_id   BIGINT UNSIGNED NOT NULL,
    action         VARCHAR(80) NOT NULL,
    params_summary TEXT NOT NULL,
    risk_level     ENUM('low','medium','high') NOT NULL,
    mode           ENUM('test','live') NOT NULL,
    status         ENUM('pending','approved','rejected','expired','consumed') NOT NULL DEFAULT 'pending',
    requested_at   DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    decided_by     VARCHAR(120) NULL,
    decided_at     DATETIME NULL,
    decision_reason VARCHAR(500) NULL,
    consumed_at    DATETIME NULL,
    CONSTRAINT fk_ar_agent FOREIGN KEY (agent_id) REFERENCES agents(id) ON DELETE CASCADE,
    CONSTRAINT fk_ar_connector FOREIGN KEY (connector_id) REFERENCES connectors(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Kill switch: global, por agente, ou por conector. Ativação instantânea nega
-- tudo dentro do escopo, mesmo requests já aprovados anteriormente.
CREATE TABLE IF NOT EXISTS kill_switch_log (
    id            BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    scope         ENUM('global','agent','connector') NOT NULL,
    target_id     BIGINT UNSIGNED NULL,
    active        TINYINT(1) NOT NULL,
    activated_by  VARCHAR(120) NOT NULL,
    reason        VARCHAR(500) NOT NULL,
    created_at    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Estado atual do kill switch global (linha única, id fixo = 1).
CREATE TABLE IF NOT EXISTS kill_switch_global (
    id      TINYINT UNSIGNED PRIMARY KEY DEFAULT 1,
    active  TINYINT(1) NOT NULL DEFAULT 0
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

INSERT INTO kill_switch_global (id, active) VALUES (1, 0)
ON DUPLICATE KEY UPDATE id = id;
