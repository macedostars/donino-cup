-- Esquema somente (sem dados de teste). Rode no banco do cPanel antes de usar o módulo.

CREATE TABLE IF NOT EXISTS `polaris_users` (
  `id`           INT UNSIGNED    NOT NULL AUTO_INCREMENT,
  `slug`         VARCHAR(80)     NOT NULL UNIQUE,
  `nome`         VARCHAR(120)    NOT NULL,
  `email`        VARCHAR(200)    NOT NULL UNIQUE,
  `senha_hash`   VARCHAR(255)    NOT NULL COMMENT 'bcrypt/argon2 via password_hash()',
  `token`        VARCHAR(255)    NULL UNIQUE COMMENT 'Token clássico do Polaris',
  `role`         ENUM('master','super_admin','user_premium','user_plus','user_pro','user_free')
                                 NOT NULL DEFAULT 'user_free',
  `admin`        TINYINT(1)      NOT NULL DEFAULT 0,
  `master_admin` TINYINT(1)      NOT NULL DEFAULT 0,
  `plano`        VARCHAR(30)     NOT NULL DEFAULT 'free',
  `status`       ENUM('ativo','inativo','bloqueado') NOT NULL DEFAULT 'ativo',
  `areas`        JSON                     NULL COMMENT 'Array de áreas liberadas',
  `criado_em`    DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `atualizado_em` DATETIME       NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  INDEX `idx_email` (`email`),
  INDEX `idx_slug`  (`slug`),
  INDEX `idx_role`  (`role`),
  INDEX `idx_token` (`token`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
