-- 05_seed_connectors.sql

INSERT INTO connectors (name, category, owner, purpose, allowed_actions, forbidden_actions, auth_method, token_lifetime_minutes, approval_level, logging_requirements, revocation_method, mode_supported) VALUES
('mercadolivre', 'commerce', 'Sérgio Henrique', 'Consultar e atualizar anúncios/pedidos no Mercado Livre',
    JSON_ARRAY('list_orders','get_order','update_price','answer_question'),
    JSON_ARRAY('delete_listing','change_bank_account'),
    'oauth2_refresh_token', 60, 'required', 'full', 'revoke_refresh_token_at_ml_console', 'both'),

('pix_transfer', 'finance', 'Sérgio Henrique', 'Consultar saldo e iniciar transferências PIX via PSP',
    JSON_ARRAY('check_balance','get_transaction','create_pix_charge','send_pix'),
    JSON_ARRAY('change_pix_keys','close_account'),
    'oauth2_client_credentials_mtls', 15, 'required', 'full', 'revoke_certificate_at_psp', 'both'),

('whatsapp_business', 'social', 'Sérgio Henrique', 'Enviar mensagens e templates via WhatsApp Business Cloud API',
    JSON_ARRAY('send_template_message','send_session_message','read_conversation'),
    JSON_ARRAY('broadcast_unsolicited','change_business_profile'),
    'bearer_system_user_token', 60, 'required', 'full', 'revoke_system_user_token_meta', 'both'),

('instagram_graph', 'social', 'Sérgio Henrique', 'Publicar conteúdo e ler métricas via Instagram Graph API',
    JSON_ARRAY('publish_post','read_insights','reply_comment'),
    JSON_ARRAY('delete_post','change_account_settings'),
    'bearer_long_lived_token', 60, 'required', 'full', 'revoke_token_meta_dev_console', 'both')
ON DUPLICATE KEY UPDATE purpose = VALUES(purpose);

-- Regras de política por conector. Ações não listadas aqui são tratadas como
-- alto risco por padrão (fail-closed) pelo PolicyEngine — ver php/PolicyEngine.php.
INSERT INTO policy_rules (connector_id, action, risk_level, requires_approval, blocked)
SELECT id, 'list_orders', 'low', 0, 0 FROM connectors WHERE name='mercadolivre'
UNION ALL SELECT id, 'get_order', 'low', 0, 0 FROM connectors WHERE name='mercadolivre'
UNION ALL SELECT id, 'answer_question', 'medium', 0, 0 FROM connectors WHERE name='mercadolivre'
UNION ALL SELECT id, 'update_price', 'high', 1, 0 FROM connectors WHERE name='mercadolivre'
UNION ALL SELECT id, 'delete_listing', 'high', 1, 1 FROM connectors WHERE name='mercadolivre'

UNION ALL SELECT id, 'check_balance', 'low', 0, 0 FROM connectors WHERE name='pix_transfer'
UNION ALL SELECT id, 'get_transaction', 'low', 0, 0 FROM connectors WHERE name='pix_transfer'
UNION ALL SELECT id, 'create_pix_charge', 'medium', 1, 0 FROM connectors WHERE name='pix_transfer'
UNION ALL SELECT id, 'send_pix', 'high', 1, 0 FROM connectors WHERE name='pix_transfer'
UNION ALL SELECT id, 'change_pix_keys', 'high', 1, 1 FROM connectors WHERE name='pix_transfer'

UNION ALL SELECT id, 'read_conversation', 'low', 0, 0 FROM connectors WHERE name='whatsapp_business'
UNION ALL SELECT id, 'send_session_message', 'medium', 1, 0 FROM connectors WHERE name='whatsapp_business'
UNION ALL SELECT id, 'send_template_message', 'high', 1, 0 FROM connectors WHERE name='whatsapp_business'
UNION ALL SELECT id, 'broadcast_unsolicited', 'high', 1, 1 FROM connectors WHERE name='whatsapp_business'

UNION ALL SELECT id, 'read_insights', 'low', 0, 0 FROM connectors WHERE name='instagram_graph'
UNION ALL SELECT id, 'reply_comment', 'medium', 1, 0 FROM connectors WHERE name='instagram_graph'
UNION ALL SELECT id, 'publish_post', 'high', 1, 0 FROM connectors WHERE name='instagram_graph'
UNION ALL SELECT id, 'delete_post', 'high', 1, 1 FROM connectors WHERE name='instagram_graph'
ON DUPLICATE KEY UPDATE risk_level = VALUES(risk_level);
