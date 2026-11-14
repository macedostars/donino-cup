-- Polaris Bank · Ledger de partidas dobradas (valores em CENTAVOS, inteiros)
-- MySQL 5.7+/8 ou MariaDB 10.3+, InnoDB. Só esquema: nenhum dado de teste, nenhum saldo.
-- NÃO FOI EXECUTADO por quem escreveu. Rode primeiro em um banco de teste.
--
-- Convenção: a soma de TODAS as contas é sempre 0.
--   user:<slug>              saldo do cliente (positivo = dinheiro do cliente; nunca fica negativo)
--   sys:psp_clearing         dinheiro mantido no PSP (fica negativo na mesma medida)
--   sys:withdrawals_pending  saques pedidos e ainda não pagos
--   sys:revenue_mart         receita de compras no Polaris Mart

CREATE TABLE IF NOT EXISTS polaris_accounts (
  id            BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  code          VARCHAR(130)    NOT NULL,
  kind          ENUM('user','psp_clearing','withdrawals_pending','revenue') NOT NULL,
  user_slug     VARCHAR(120)    NULL,
  balance_cents BIGINT          NOT NULL DEFAULT 0,
  created_at    DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at    DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_account_code (code),
  UNIQUE KEY uq_account_user (user_slug)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Um registro por evento de negócio. A chave de idempotência UNIQUE impede lançar duas vezes.
CREATE TABLE IF NOT EXISTS polaris_journal (
  id               BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  idempotency_key  VARCHAR(200)    NOT NULL,
  kind             VARCHAR(40)     NOT NULL,
  description      VARCHAR(255)    NULL,
  meta             TEXT            NULL,
  created_at       DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_journal_idem (idempotency_key),
  KEY idx_journal_kind (kind)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Linhas do lançamento: valor com sinal (+ crédito na conta, - débito). Nunca editar nem apagar.
CREATE TABLE IF NOT EXISTS polaris_journal_lines (
  id            BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  journal_id    BIGINT UNSIGNED NOT NULL,
  account_id    BIGINT UNSIGNED NOT NULL,
  amount_cents  BIGINT          NOT NULL,
  PRIMARY KEY (id),
  KEY idx_line_journal (journal_id),
  KEY idx_line_account (account_id),
  CONSTRAINT fk_line_journal FOREIGN KEY (journal_id) REFERENCES polaris_journal (id),
  CONSTRAINT fk_line_account FOREIGN KEY (account_id) REFERENCES polaris_accounts (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Saques Pix. status: requested -> processing -> paid | failed (failed devolve o saldo por estorno).
CREATE TABLE IF NOT EXISTS polaris_withdrawals (
  id               BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  user_slug        VARCHAR(120)    NOT NULL,
  amount_cents     BIGINT          NOT NULL,
  pix_key          VARCHAR(150)    NOT NULL,
  pix_key_type     VARCHAR(20)     NOT NULL,
  status           ENUM('requested','processing','paid','failed') NOT NULL DEFAULT 'requested',
  journal_id       BIGINT UNSIGNED NOT NULL,
  idempotency_key  VARCHAR(200)    NOT NULL,
  psp_ref          VARCHAR(120)    NULL,
  failure_reason   VARCHAR(255)    NULL,
  created_at       DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at       DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_wd_idem (idempotency_key),
  KEY idx_wd_user_created (user_slug, created_at),
  KEY idx_wd_status (status),
  CONSTRAINT fk_wd_journal FOREIGN KEY (journal_id) REFERENCES polaris_journal (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Eventos de webhook já recebidos: (provedor, id do evento) UNIQUE = reentrega não processa de novo.
CREATE TABLE IF NOT EXISTS polaris_webhook_events (
  id           BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  provider     VARCHAR(40)     NOT NULL,
  event_id     VARCHAR(160)    NOT NULL,
  payload      MEDIUMTEXT      NULL,
  received_at  DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_webhook_event (provider, event_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Contas de sistema (o serviço também as cria sob demanda; aqui só garante que existam).
INSERT IGNORE INTO polaris_accounts (code, kind) VALUES
  ('sys:psp_clearing',        'psp_clearing'),
  ('sys:withdrawals_pending', 'withdrawals_pending'),
  ('sys:revenue_mart',        'revenue');

-- Conferência (rode depois de qualquer teste; os três resultados devem ser 0 / vazios):
--   SELECT COALESCE(SUM(amount_cents),0) FROM polaris_journal_lines;
--   SELECT journal_id, SUM(amount_cents) s FROM polaris_journal_lines GROUP BY journal_id HAVING s <> 0;
--   SELECT a.code, a.balance_cents, COALESCE(SUM(l.amount_cents),0) soma
--     FROM polaris_accounts a LEFT JOIN polaris_journal_lines l ON l.account_id = a.id
--     GROUP BY a.id HAVING a.balance_cents <> soma;
