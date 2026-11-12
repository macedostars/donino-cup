-- 07_runtime_account.sql
-- Substitui a prática de rodar o app como root por uma conta de privilégio
-- mínimo (o item pendente do VALIDATION_ROADMAP.md: "trocar conta de banco
-- root de teste por conta com privilégio mínimo, replicando o padrão do
-- projeto de câmeras").
--
-- Rode como root/admin do MySQL, uma vez, COM O BANCO DO GOVERNED EXECUTOR
-- SELECIONADO (USE serg6465_governed_executor;  — ou, no phpMyAdmin, entre no
-- banco antes de abrir a aba SQL). As tabelas abaixo vão SEM o nome do banco
-- na frente de propósito: assim o privilégio cai no banco que estiver
-- selecionado, e a mesma migration roda igual em produção e no banco limpo
-- da suíte de teste. Com o nome fixo, ela só rodava num banco chamado
-- "governed_executor" e quebrava em qualquer outro — era a causa das 11
-- falhas em cascata de tests/governed_executor_test.sh.
-- Depois aponte GE_DB_USER/GE_DB_PASSWORD (env vars lidas por php/config.php)
-- para este usuário em produção.

-- ANTES DE RODAR: troque SUBSTITUIR_POR_SENHA_FORTE por uma senha forte, só no seu painel. Não grave a senha real neste arquivo.
CREATE USER IF NOT EXISTS 'ge_app'@'localhost' IDENTIFIED BY 'SUBSTITUIR_POR_SENHA_FORTE';

-- Remove qualquer privilégio herdado de uma criação anterior (ex: o
-- GRANT ALL PRIVILEGES sugerido no README como atalho de desenvolvimento).
REVOKE ALL PRIVILEGES, GRANT OPTION FROM 'ge_app'@'localhost';

-- Cada GRANT abaixo corresponde exatamente ao que o código PHP faz hoje
-- (mapeado lendo INSERT/UPDATE/DELETE em php/*.php) — nunca ALL PRIVILEGES.

-- agents: cria (AgentManager::create) e atualiza kill switch por agente
GRANT SELECT, INSERT, UPDATE ON agents TO 'ge_app'@'localhost';

-- connectors: só leitura do contrato + atualização do kill switch por conector
-- (o cadastro do conector em si é feito por SQL de seed, por um admin, não pelo app)
GRANT SELECT, UPDATE ON connectors TO 'ge_app'@'localhost';

-- agent_credentials: emite (INSERT) e revoga (UPDATE revoked_at) — nunca DELETE
GRANT SELECT, INSERT, UPDATE ON agent_credentials TO 'ge_app'@'localhost';

-- policy_rules: só leitura — política é definida por SQL de seed, nunca pelo app
GRANT SELECT ON policy_rules TO 'ge_app'@'localhost';

-- approval_requests: cria pendência (INSERT) e decide (UPDATE status/decided_by)
GRANT SELECT, INSERT, UPDATE ON approval_requests TO 'ge_app'@'localhost';

-- kill_switch_global: só ativa/desativa (UPDATE) — a linha única já existe via seed
GRANT SELECT, UPDATE ON kill_switch_global TO 'ge_app'@'localhost';

-- kill_switch_log: só grava histórico (INSERT) — nunca UPDATE/DELETE, é trilha de auditoria
GRANT SELECT, INSERT ON kill_switch_log TO 'ge_app'@'localhost';

-- audit_logs_ge: só SELECT + INSERT. O trigger em 04_policies.sql já bloqueia
-- UPDATE/DELETE a nível de banco — negar o privilégio aqui também é defesa em
-- profundidade (o app nunca deveria sequer TENTAR alterar/apagar um log,
-- então ele não deveria nem ter permissão de tentar).
GRANT SELECT, INSERT ON audit_logs_ge TO 'ge_app'@'localhost';

-- executor_sessions: nenhum privilégio concedido. Nenhuma classe PHP grava
-- nela hoje (grep em php/*.php não encontrou uso) — só existe no schema pra
-- uso futuro. Conceder acesso a uma tabela que o código não usa violaria o
-- próprio princípio de privilégio mínimo. Revisitar quando houver
-- rastreamento de sessão implementado de fato.

FLUSH PRIVILEGES;

-- Conferência rápida do resultado:
-- SHOW GRANTS FOR 'ge_app'@'localhost';
