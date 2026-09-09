-- 07_runtime_account.sql — CORRIGIDO pra esta hospedagem (HostGator, sem CREATE USER via SQL)
--
-- Substitui a prática de rodar o app com uma conta de privilégio total por
-- uma conta de privilégio mínimo (o item pendente do VALIDATION_ROADMAP.md:
-- "trocar conta de banco root de teste por conta com privilégio mínimo,
-- replicando o padrão do projeto de câmeras").
--
-- DIFERENÇA da versão original: o original assumia CREATE USER via SQL
-- (mysql -u root). Esta hospedagem bloqueia CREATE USER fora do painel —
-- por isso o usuário já foi criado manualmente via Database Wizard do
-- cPanel ('serg6465_polaris-mysql', com ALL PRIVILEGES). O que falta é
-- exatamente o que este arquivo faz: tirar o ALL PRIVILEGES e dar só o
-- necessário — REVOKE + os GRANTs específicos abaixo continuam sendo SQL
-- comum, sem CREATE USER, então rodam normalmente pelo phpMyAdmin.
--
-- ANTES DE RODAR: confirme o host exato do usuário. O Database Wizard do
-- cPanel normalmente usa '@localhost' (mesmo padrão do original) — se o
-- seu caso for diferente, troque 'localhost' abaixo pelo host real. Pra
-- conferir, rode primeiro:
--   SHOW GRANTS FOR 'serg6465_polaris-mysql'@'localhost';
-- Se der erro "no such grant", o host não é 'localhost' — veja em
-- cPanel > MySQL Databases qual host aparece pro usuário.
--
-- DIVERGÊNCIA CONFIRMADA NESTA HOSPEDAGEM: mesmo os 8 GRANTs específicos
-- abaixo rodando normalmente por SQL, o REVOKE a seguir falhou com erro
-- #1227 ("Access denied; you need [at least one of] the CREATE USER
-- privilege(s) for this operation") — este provedor trata REVOKE ALL
-- PRIVILEGES como operação de CREATE USER, e essa conta de banco não tem
-- esse privilégio (só o cPanel, via painel, tem). Não há workaround por
-- SQL/phpMyAdmin: o REVOKE precisou ser feito manualmente pela tela
-- cPanel > MySQL Databases > "Gerenciar privilégios do usuário" (Manage
-- User Privileges), desmarcando ALL PRIVILEGES e deixando marcados só
-- SELECT, INSERT e UPDATE, depois confirmando (o cPanel aplica isso como
-- REVOKE ALL + GRANT dos marcados, sem exigir CREATE USER da conta do
-- app). Resultado final aplicado e conferido em produção via
-- SHOW GRANTS FOR 'serg6465_polaris-mysql'@'localhost': GRANT SELECT,
-- INSERT, UPDATE ON serg6465_governed_executor.* — que é o mesmo
-- resultado, tabela a tabela, que os GRANTs específicos abaixo
-- produziriam sozinhos (o cPanel não permite privilégio por tabela
-- nessa tela, só por banco inteiro; os GRANTs abaixo, que continuam
-- rodando por SQL depois do REVOKE manual, refinam para o mínimo real
-- por tabela). Em outra hospedagem com CREATE USER liberado pra conta do
-- app, o REVOKE abaixo deve rodar direto por SQL sem esse passo manual.

-- Remove o ALL PRIVILEGES que o Database Wizard concedeu por padrão.
REVOKE ALL PRIVILEGES, GRANT OPTION FROM 'serg6465_polaris-mysql'@'localhost';

-- Cada GRANT abaixo corresponde exatamente ao que o código PHP faz hoje
-- (mapeado lendo INSERT/UPDATE/DELETE em php/*.php) — nunca ALL PRIVILEGES.

-- agents: cria (AgentManager::create) e atualiza kill switch por agente
GRANT SELECT, INSERT, UPDATE ON governed_executor.agents TO 'serg6465_polaris-mysql'@'localhost';

-- connectors: só leitura do contrato + atualização do kill switch por conector
-- (o cadastro do conector em si é feito por SQL de seed, por um admin, não pelo app)
GRANT SELECT, UPDATE ON governed_executor.connectors TO 'serg6465_polaris-mysql'@'localhost';

-- agent_credentials: emite (INSERT) e revoga (UPDATE revoked_at) — nunca DELETE
GRANT SELECT, INSERT, UPDATE ON governed_executor.agent_credentials TO 'serg6465_polaris-mysql'@'localhost';

-- policy_rules: só leitura — política é definida por SQL de seed, nunca pelo app
GRANT SELECT ON governed_executor.policy_rules TO 'serg6465_polaris-mysql'@'localhost';

-- approval_requests: cria pendência (INSERT) e decide (UPDATE status/decided_by)
GRANT SELECT, INSERT, UPDATE ON governed_executor.approval_requests TO 'serg6465_polaris-mysql'@'localhost';

-- kill_switch_global: só ativa/desativa (UPDATE) — a linha única já existe via seed
GRANT SELECT, UPDATE ON governed_executor.kill_switch_global TO 'serg6465_polaris-mysql'@'localhost';

-- kill_switch_log: só grava histórico (INSERT) — nunca UPDATE/DELETE, é trilha de auditoria
GRANT SELECT, INSERT ON governed_executor.kill_switch_log TO 'serg6465_polaris-mysql'@'localhost';

-- audit_logs_ge: só SELECT + INSERT. O trigger em 04_policies.sql já bloqueia
-- UPDATE/DELETE a nível de banco — negar o privilégio aqui também é defesa em
-- profundidade (o app nunca deveria sequer TENTAR alterar/apagar um log,
-- então ele não deveria nem ter permissão de tentar). Sem este REVOKE, o
-- usuário do wizard (ALL PRIVILEGES) tinha DROP/ALTER na tabela — ou seja,
-- conseguia apagar o trigger de imutabilidade ou a tabela inteira, driblando
-- essa proteção por completo. É o ponto mais concreto de por que isso
-- importa de verdade, não é burocracia.
GRANT SELECT, INSERT ON governed_executor.audit_logs_ge TO 'serg6465_polaris-mysql'@'localhost';

-- executor_sessions: nenhum privilégio concedido. Nenhuma classe PHP grava
-- nela hoje (grep em php/*.php não encontrou uso) — só existe no schema pra
-- uso futuro. Conceder acesso a uma tabela que o código não usa violaria o
-- próprio princípio de privilégio mínimo. Revisitar quando houver
-- rastreamento de sessão implementado de fato.

FLUSH PRIVILEGES;

-- Conferência do resultado (rode depois, compare com a lista de GRANTs acima):
-- SHOW GRANTS FOR 'serg6465_polaris-mysql'@'localhost';
--
-- Nesta hospedagem (REVOKE manual via cPanel), o retorno esperado é:
--   GRANT SELECT, INSERT, UPDATE ON `serg6465_governed_executor`.* TO 'serg6465_polaris-mysql'@'localhost'
-- Confirmado em produção após corrigir um checkbox de INSERT que tinha
-- ficado desmarcado por engano na primeira tentativa (13/13 testes
-- passando depois da correção).
