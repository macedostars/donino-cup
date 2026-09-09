-- 03_audit_sessions.sql

CREATE TABLE IF NOT EXISTS executor_sessions (
    session_id  CHAR(36) PRIMARY KEY,
    agent_id    BIGINT UNSIGNED NOT NULL,
    mode        ENUM('test','live') NOT NULL,
    started_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    ended_at    DATETIME NULL,
    CONSTRAINT fk_es_agent FOREIGN KEY (agent_id) REFERENCES agents(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- audit_logs_ge é IMUTÁVEL (ver 04_policies.sql). Cobre os 11 campos exigidos:
-- agent identity, session ID, timestamp, input summary, policy decision,
-- connector, tool, approval status, output summary, final result, erro.
CREATE TABLE IF NOT EXISTS audit_logs_ge (
    id               BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    session_id       CHAR(36) NOT NULL,
    agent_id         BIGINT UNSIGNED NOT NULL,
    connector_id     BIGINT UNSIGNED NULL,
    action            VARCHAR(80) NOT NULL,
    input_summary     TEXT NOT NULL,
    policy_decision   VARCHAR(80) NOT NULL,
    tool_used         VARCHAR(80) NOT NULL,
    approval_status   VARCHAR(20) NOT NULL,
    output_summary    TEXT NULL,
    final_result      ENUM('success','failure','blocked') NOT NULL,
    error_detail      TEXT NULL,
    created_at        DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_alge_session (session_id),
    INDEX idx_alge_agent (agent_id),
    INDEX idx_alge_created (created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
