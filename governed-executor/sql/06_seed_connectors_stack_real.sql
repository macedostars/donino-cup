-- 06_seed_connectors_stack_real.sql
-- Conectores do STACK REAL em uso na Macedo Stars / Stars Polaris, em vez
-- dos conectores-molde (Mercado Livre, Pix genérico, WhatsApp Business Cloud,
-- Instagram Graph) que vieram no pacote original — nenhum deles corresponde
-- ao que a operação usa hoje (WooCommerce, Mercado Pago, Bling, Z-API).
-- Os conectores-molde continuam no banco (05_seed_connectors.sql), servindo
-- de referência de padrão para quando outro provedor entrar.

INSERT INTO connectors (name, category, owner, purpose, allowed_actions, forbidden_actions, auth_method, token_lifetime_minutes, approval_level, logging_requirements, revocation_method, mode_supported) VALUES

('bling_erp', 'finance', 'Sérgio Henrique', 'Consultar pedidos/estoque e emitir/baixar/cancelar NF-e no Bling (plano Cavalo) — fiscal/ERP',
    JSON_ARRAY('consultar_pedido','consultar_estoque','listar_nfe','emitir_nfe','baixar_pedido','ajustar_estoque','cancelar_nfe'),
    JSON_ARRAY('excluir_produto','alterar_dados_cadastrais_empresa'),
    'oauth2_refresh_token', 60, 'required', 'full', 'revoke_at_bling_console', 'both'),

('mercado_pago', 'finance', 'Sérgio Henrique', 'Consultar pagamentos, criar preferência de checkout e estornar pagamento (Mercado Pago PJ)',
    JSON_ARRAY('consultar_pagamento','listar_pagamentos','criar_preferencia','estornar_pagamento'),
    JSON_ARRAY('alterar_conta_bancaria_recebimento','alterar_dados_conta'),
    'bearer_access_token', 30, 'required', 'full', 'revoke_token_at_mp_console', 'both'),

('zapi_whatsapp', 'social', 'Sérgio Henrique', 'Ler conversas e enviar mensagens via Z-API (atendimento WhatsApp)',
    JSON_ARRAY('ler_conversa','enviar_mensagem','enviar_mensagem_template'),
    JSON_ARRAY('desconectar_instancia','alterar_configuracao_instancia'),
    'client_token_z_api', 60, 'required', 'full', 'revoke_client_token_z_api_console', 'both'),

('woocommerce', 'commerce', 'Sérgio Henrique', 'Consultar pedidos, atualizar estoque/preço e criar cupom na loja WooCommerce',
    JSON_ARRAY('listar_pedidos','consultar_pedido','atualizar_estoque','atualizar_preco','criar_cupom'),
    JSON_ARRAY('excluir_produto','alterar_metodo_pagamento_loja'),
    'consumer_key_secret', 60, 'required', 'full', 'revoke_rest_api_key_wp_admin', 'both')

ON DUPLICATE KEY UPDATE purpose = VALUES(purpose);

-- Regras de política. Ação não listada aqui = alto risco por padrão
-- (fail-closed no PolicyEngine).
INSERT INTO policy_rules (connector_id, action, risk_level, requires_approval, blocked)
SELECT id, 'consultar_pedido', 'low', 0, 0 FROM connectors WHERE name='bling_erp'
UNION ALL SELECT id, 'consultar_estoque', 'low', 0, 0 FROM connectors WHERE name='bling_erp'
UNION ALL SELECT id, 'listar_nfe', 'low', 0, 0 FROM connectors WHERE name='bling_erp'
UNION ALL SELECT id, 'baixar_pedido', 'medium', 1, 0 FROM connectors WHERE name='bling_erp'
UNION ALL SELECT id, 'emitir_nfe', 'high', 1, 0 FROM connectors WHERE name='bling_erp'
UNION ALL SELECT id, 'ajustar_estoque', 'high', 1, 0 FROM connectors WHERE name='bling_erp'
UNION ALL SELECT id, 'cancelar_nfe', 'high', 1, 1 FROM connectors WHERE name='bling_erp'

UNION ALL SELECT id, 'consultar_pagamento', 'low', 0, 0 FROM connectors WHERE name='mercado_pago'
UNION ALL SELECT id, 'listar_pagamentos', 'low', 0, 0 FROM connectors WHERE name='mercado_pago'
UNION ALL SELECT id, 'criar_preferencia', 'medium', 1, 0 FROM connectors WHERE name='mercado_pago'
UNION ALL SELECT id, 'estornar_pagamento', 'high', 1, 0 FROM connectors WHERE name='mercado_pago'

UNION ALL SELECT id, 'ler_conversa', 'low', 0, 0 FROM connectors WHERE name='zapi_whatsapp'
UNION ALL SELECT id, 'enviar_mensagem', 'medium', 1, 0 FROM connectors WHERE name='zapi_whatsapp'
UNION ALL SELECT id, 'enviar_mensagem_template', 'high', 1, 0 FROM connectors WHERE name='zapi_whatsapp'

UNION ALL SELECT id, 'listar_pedidos', 'low', 0, 0 FROM connectors WHERE name='woocommerce'
UNION ALL SELECT id, 'consultar_pedido', 'low', 0, 0 FROM connectors WHERE name='woocommerce'
UNION ALL SELECT id, 'atualizar_estoque', 'medium', 1, 0 FROM connectors WHERE name='woocommerce'
UNION ALL SELECT id, 'atualizar_preco', 'high', 1, 0 FROM connectors WHERE name='woocommerce'
UNION ALL SELECT id, 'criar_cupom', 'medium', 1, 0 FROM connectors WHERE name='woocommerce'

ON DUPLICATE KEY UPDATE risk_level = VALUES(risk_level);
