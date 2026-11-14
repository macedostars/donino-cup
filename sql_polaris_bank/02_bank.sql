-- Esquema somente (sem dados de teste). Rode no banco do cPanel antes de usar o módulo.

CREATE TABLE IF NOT EXISTS polaris_wallets (
        id INT AUTO_INCREMENT PRIMARY KEY,
        user_slug VARCHAR(120) NOT NULL UNIQUE,
        email VARCHAR(190) NULL,
        address VARCHAR(100) NOT NULL UNIQUE,
        balance_brl DECIMAL(12,2) DEFAULT 0.00,
        balance_plc DECIMAL(16,6) DEFAULT 0.000000,
        chave_pix_padrao VARCHAR(150) NULL,
        created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
        updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS polaris_wallet_transactions (
        id INT AUTO_INCREMENT PRIMARY KEY,
        user_slug VARCHAR(120) NOT NULL,
        tipo VARCHAR(50) NOT NULL,
        valor DECIMAL(12,2) NOT NULL,
        descricao VARCHAR(255) NOT NULL,
        status VARCHAR(50) DEFAULT 'concluido',
        tx_hash VARCHAR(100) NULL,
        detalhes TEXT NULL,
        created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
        INDEX idx_user_slug (user_slug),
        INDEX idx_tipo (tipo)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS polaris_mart_orders (
        id INT AUTO_INCREMENT PRIMARY KEY,
        user_slug VARCHAR(120) NOT NULL,
        servico_id VARCHAR(100) NOT NULL,
        servico_nome VARCHAR(255) NOT NULL,
        valor_brl DECIMAL(12,2) NOT NULL,
        status VARCHAR(50) DEFAULT 'ativo',
        tx_hash VARCHAR(100) NULL,
        created_at DATETIME DEFAULT CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
