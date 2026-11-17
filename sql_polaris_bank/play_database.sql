-- ============================================================
-- STARS POLARIS 3.0 · MÓDULO POLARIS PLAY (CINEMA & VOD)
-- Tabela de Vídeos, Séries, Transmissões e Afiliados Contextuais
-- ============================================================

CREATE TABLE IF NOT EXISTS `polaris_videos` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `slug` VARCHAR(120) NOT NULL UNIQUE,
    `titulo` VARCHAR(255) NOT NULL,
    `tipo` VARCHAR(50) DEFAULT 'filme',
    `categoria` VARCHAR(100) DEFAULT 'Filmes',
    `ano` INT DEFAULT 2026,
    `pais` VARCHAR(100) DEFAULT 'Brasil',
    `temporada` INT NULL,
    `episodio` INT NULL,
    `sinopse` TEXT NULL,
    `thumbnail` VARCHAR(255) NULL,
    `manifesto_url` VARCHAR(500) NULL,
    `espelhos_json` LONGTEXT NULL,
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

-- Títulos iniciais do catálogo (streams locais HLS servidos via play/hls.php assinado)
INSERT INTO `polaris_videos` 
(`slug`, `titulo`, `tipo`, `categoria`, `thumbnail`, `manifesto_url`, `link_afiliado_contextual`, `afiliado_tag`, `afiliado_titulo`, `status`, `duracao_segundos`) 
VALUES
('starspolaris-abertura', 'STARS POLARIS 3.0: O Despertar do Ecossistema', 'filme', 'Filmes', '/icone-512.png', '/videos/hls/starspolaris-abertura/playlist.m3u8', NULL, 'Stars Polaris 3.0', 'Planos e Recursos Oficiais Polaris', 'ready', 7200),
('matrix-reloaded-2026', 'Matrix Operacional: Conexão Neural Polaris', 'filme', 'Filmes', '/icone-512.png', '/videos/hls/matrix-reloaded-2026/playlist.m3u8', NULL, 'Stars Polaris 3.0', 'Arquitetura Multiplataforma', 'ready', 8100),
('sentinel-serie-ep1', 'Sentinel Premium: Episódio 1 - Governança Contínua', 'serie', 'Programas de TV', '/icone-512.png', '/videos/hls/sentinel-serie-ep1/playlist.m3u8', NULL, 'Governed Executor', 'Operação Auditável Polaris', 'ready', 3600),
('sentinel-serie-ep2', 'Sentinel Premium: Episódio 2 - Multiplataforma em Ação', 'serie', 'Programas de TV', '/icone-512.png', '/videos/hls/sentinel-serie-ep2/playlist.m3u8', NULL, 'Conectores Oficiais', 'Integrações de Produção', 'ready', 3420),
('masterclass-osiris-global', 'Masterclass OSIRIS: Defesa Climática e CFTV', 'filme', 'Masterclasses', '/icone-512.png', '/videos/hls/masterclass-osiris-global/playlist.m3u8', NULL, 'OSIRIS Global', 'Monitoramento e Telemetria', 'ready', 5400)
ON DUPLICATE KEY UPDATE 
`titulo`=VALUES(`titulo`),
`tipo`=VALUES(`tipo`),
`categoria`=VALUES(`categoria`),
`manifesto_url`=VALUES(`manifesto_url`),
`link_afiliado_contextual`=VALUES(`link_afiliado_contextual`),
`status`=VALUES(`status`);
