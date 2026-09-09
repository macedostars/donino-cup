-- 08_seed_connector_baas_molde.sql
-- Conector-MOLDE do futuro provedor BaaS (Polaris Ledger). Registrado
-- desativado por padrão (não aparece pro Gateway até você trocar
-- 'baas_provedor' pelo nome real depois de decidir o provedor).
--
-- Como usar depois de decidir o provedor:
--   1. Rode: UPDATE connectors SET name = 'celcoin' WHERE name = 'baas_provedor';
--      (ou 'dock', ou o nome que fizer sentido)
--   2. Ajuste os campos de BaaSConnector.php pra API real
--   3. Registre BAAS_BASE_URL, BAAS_CLIENT_ID, BAAS_CLIENT_SECRET,
--      BAAS_CONTA_ID no ge-env.php

INSERT INTO connectors (name, category, owner, purpose, allowed_actions, forbidden_actions, auth_method, token_lifetime_minutes, approval_level, logging_requirements, revocation_method, mode_supported) VALUES

('baas_provedor', 'finance', 'Sérgio Henrique', 'MOLDE — conta digital via BaaS (Polaris Ledger): saldo, extrato, cobrança e pagamento Pix, boleto. Provedor final ainda não escolhido.',
    JSON_ARRAY('consultar_saldo','consultar_extrato','consultar_transacao','criar_cobranca_pix','cancelar_cobranca','criar_boleto','pagar_pix'),
    JSON_ARRAY('alterar_titularidade_conta','excluir_conta','alterar_limite_sem_aprovacao'),
    'oauth2_client_credentials', 30, 'required', 'full', 'revoke_client_secret_at_provider_console', 'both')

ON DUPLICATE KEY UPDATE purpose = VALUES(purpose);

-- Regras de risco. pagar_pix é o único que tira dinheiro de verdade da
-- conta — por isso é 'high' + aprovação obrigatória, sem exceção, igual
-- ao padrão já usado em estornar_pagamento (Mercado Pago) e cancelar_nfe
-- (Bling). Ação não listada aqui = alto risco por padrão (fail-closed).
INSERT INTO policy_rules (connector_id, action, risk_level, requires_approval, blocked)
SELECT id, 'consultar_saldo', 'low', 0, 0 FROM connectors WHERE name='baas_provedor'
UNION ALL SELECT id, 'consultar_extrato', 'low', 0, 0 FROM connectors WHERE name='baas_provedor'
UNION ALL SELECT id, 'consultar_transacao', 'low', 0, 0 FROM connectors WHERE name='baas_provedor'
UNION ALL SELECT id, 'criar_cobranca_pix', 'medium', 1, 0 FROM connectors WHERE name='baas_provedor'
UNION ALL SELECT id, 'cancelar_cobranca', 'medium', 1, 0 FROM connectors WHERE name='baas_provedor'
UNION ALL SELECT id, 'criar_boleto', 'medium', 1, 0 FROM connectors WHERE name='baas_provedor'
UNION ALL SELECT id, 'pagar_pix', 'high', 1, 0 FROM connectors WHERE name='baas_provedor'

ON DUPLICATE KEY UPDATE risk_level = VALUES(risk_level);
