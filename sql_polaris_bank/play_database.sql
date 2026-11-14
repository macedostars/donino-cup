-- ============================================================
-- STARS POLARIS 3.0 · MÓDULO POLARIS PLAY (CINEMA & VOD)
-- Tabela de Vídeos, Séries, Transmissões e Afiliados Contextuais
-- ============================================================

CREATE TABLE IF NOT EXISTS `polaris_videos` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `slug` VARCHAR(120) NOT NULL UNIQUE,
    `titulo` VARCHAR(255) NOT NULL,
    `categoria` VARCHAR(100) DEFAULT 'Filmes',
    `thumbnail` VARCHAR(255) NULL,
    `manifesto_url` VARCHAR(255) NULL,
    `link_afiliado_contextual` VARCHAR(255) NULL,
    `afiliado_tag` VARCHAR(100) DEFAULT 'Recomendado Master • Ganhe Cashback PLC',
    `afiliado_titulo` VARCHAR(255) DEFAULT 'Acesso Exclusivo Polaris VIP',
    `afiliado_cta` VARCHAR(100) DEFAULT 'Garantir Acesso ↗',
    `status` ENUM('pending', 'processing', 'ready', 'error') DEFAULT 'ready',
    `duracao_segundos` INT DEFAULT 0,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX `idx_polaris_videos_slug` (`slug`),
    INDEX `idx_polaris_videos_status` (`status`),
    INDEX `idx_polaris_videos_categoria` (`categoria`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Filmes e Séries de Demonstração Iniciais (Atualizados pelo MediaScannerService)
INSERT INTO `polaris_videos` 
(`slug`, `titulo`, `categoria`, `thumbnail`, `manifesto_url`, `link_afiliado_contextual`, `afiliado_tag`, `afiliado_titulo`, `status`, `duracao_segundos`) 
VALUES
('starspolaris-abertura', 'STARS POLARIS 3.0: O Despertar do Ecossistema', 'Filmes', 'icone-512.png', '/videos/hls/starspolaris-abertura/playlist.m3u8', 'https://polarisecommerce.com/checkout?ref=master_abertura', 'Patrocínio Oficial • Cashback +50 PLC', 'Kit Aceleração Comercial Macedo Stars', 'ready', 7200),
('matrix-reloaded-2026', 'Matrix Operacional: Conexão Neural Polaris', 'Filmes', 'icone-512.png', '/videos/hls/matrix-reloaded-2026/playlist.m3u8', 'https://polarisecommerce.com/checkout?ref=master_matrix', 'Desconto Exclusivo 40% • Cupom MATRIX2026', 'Servidores Dedicados com Criptografia Quântica', 'ready', 8100),
('sentinel-serie-ep1', 'Sentinel Premium: Episódio 1 - O Algoritmo de Arbitragem', 'Séries', 'icone-512.png', '/videos/hls/sentinel-serie-ep1/playlist.m3u8', 'https://polarisecommerce.com/checkout?ref=master_sentinel_ep1', 'Acesso Restrito • Master Admin', 'Licença de Governança Governed Executor', 'ready', 3600),
('sentinel-serie-ep2', 'Sentinel Premium: Episódio 2 - Multiplataforma em Ação', 'Séries', 'icone-512.png', '/videos/hls/sentinel-serie-ep2/playlist.m3u8', 'https://polarisecommerce.com/checkout?ref=master_sentinel_ep2', 'Alta Conversão • +30 PLC', 'Integração Automática Bling ERP e Kiwify', 'ready', 3420),
('masterclass-osiris-global', 'Masterclass OSIRIS: Defesa Climática e CFTV', 'Masterclasses', 'icone-512.png', '/videos/hls/masterclass-osiris-global/playlist.m3u8', 'https://polarisecommerce.com/checkout?ref=master_osiris', 'Tecnologia Militar • Radar Satélite', 'Equipamento de Câmeras NVR com Inteligência Artificial', 'ready', 5400)
ON DUPLICATE KEY UPDATE 
`titulo`=VALUES(`titulo`),
`categoria`=VALUES(`categoria`),
`link_afiliado_contextual`=VALUES(`link_afiliado_contextual`),
`status`=VALUES(`status`);
