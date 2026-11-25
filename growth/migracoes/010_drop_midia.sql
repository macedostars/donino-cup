-- Growth fase 6d — vídeo dos produtos do dropshipping (25/11/2026). ADITIVO: só cria uma tabela.
-- tem_video vem da busca da CJ (isVideo): serve para o selo 🎬 e o filtro "Só com vídeo" na tela Fornecedores.
-- O vídeo em si é baixado só na importação e fica na pasta de mídias do site (midias-community/drop/); a extensão do
-- Mart guarda o caminho. A CJ pede que o vídeo seja servido do próprio site, não do link dela.
CREATE TABLE IF NOT EXISTS drop_hub_midia (
  hub_product_id INT NOT NULL PRIMARY KEY,
  tem_video TINYINT(1) NOT NULL DEFAULT 0,
  atualizado_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
