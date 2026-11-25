-- Desfaz a Community & Growth Network: apaga SOMENTE as tabelas cg_ (as originais não são tocadas).
-- Use apenas em homologação, depois de exportar o que precisar.
SET FOREIGN_KEY_CHECKS = 0;
DROP TABLE IF EXISTS drop_hub_midia;
DROP TABLE IF EXISTS cg_pedido_pix;
DROP TABLE IF EXISTS drop_fulfillment_orders, drop_store_links, drop_hub_variants, drop_hub_products, drop_suppliers, cg_pedido_entrega;
DROP TABLE IF EXISTS cg_receita;
DROP TABLE IF EXISTS cg_gorjetas;
DROP TABLE IF EXISTS cg_assinaturas_criador;
DROP TABLE IF EXISTS cg_criadores;
DROP TABLE IF EXISTS cg_pedidos;
DROP TABLE IF EXISTS cg_estoque_trava;
DROP TABLE IF EXISTS cg_distribuicoes;
DROP TABLE IF EXISTS cg_leads;
DROP TABLE IF EXISTS cg_diretor_etapas;
DROP TABLE IF EXISTS cg_diretor_missoes;
DROP TABLE IF EXISTS cg_entregas, cg_assinantes, cg_eventos_recebidos, cg_eventos, cg_eventos_presencas, cg_eventos_agenda,
  cg_comentarios, cg_curtidas, cg_conteudos, cg_seguidores, cg_grupo_membros, cg_grupos, cg_pagina_membros, cg_paginas,
  cg_notificacoes, cg_denuncias, cg_limites, cg_auditoria;
SET FOREIGN_KEY_CHECKS = 1;
