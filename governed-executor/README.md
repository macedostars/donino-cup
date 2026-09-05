# Governed Executor — README

Kernel de governança para agentes de IA agirem sobre marketplaces, bancos,
redes sociais e outros sistemas externos, com identidade, RBAC-like scope,
aprovação, auditoria imutável e kill switch.

## Instalação

```bash
mysql -u root -e "CREATE DATABASE governed_executor CHARACTER SET utf8mb4;"
mysql -u root -e "CREATE USER 'ge_app'@'localhost' IDENTIFIED BY 'TROQUE_A_SENHA';"
mysql -u root -e "GRANT ALL PRIVILEGES ON governed_executor.* TO 'ge_app'@'localhost'; FLUSH PRIVILEGES;"

cd sql
for f in 01_kernel_identity.sql 02_policy_approval.sql 03_audit_sessions.sql 04_policies.sql 05_seed_connectors.sql; do
  mysql -u root governed_executor < "$f"
done
```

Configure as env vars (ou edite `php/config.php`):

```bash
export GE_DB_HOST=127.0.0.1
export GE_DB_NAME=governed_executor
export GE_DB_USER=ge_app
export GE_DB_PASSWORD=TROQUE_A_SENHA
```

## Criar um agente e emitir credencial (modo test, sem risco)

```bash
php -r '
require "php/db.php";
require "php/AgentManager.php";
$agentId = AgentManager::create("nome-do-agente", "seu-nome", "propósito");
$token = AgentManager::issueCredential($agentId, "mercadolivre", ["list_orders","get_order"], "test");
echo $token . PHP_EOL;
'
```

## Executar uma ação via CLI

```bash
php php/cli/execute_action.php <token> mercadolivre list_orders '{"seller_id":123}'
```

## Aprovar uma ação pendente

```bash
php -r '
require "php/db.php";
require "php/ApprovalManager.php";
print_r(ApprovalManager::listPending());
ApprovalManager::decide(<id_da_pending>, true, "seu-nome", "motivo da aprovação");
'
```

## Ativar o kill switch (emergência)

```bash
php -r '
require "php/db.php";
require "php/KillSwitch.php";
KillSwitch::activate("global", null, "seu-nome", "motivo da parada de emergência");
'
```

## Rodar os testes

```bash
php tests/GatewayIntegrationTest.php
```

## Ir para modo live

Ver `docs/VALIDATION_ROADMAP.md` — cada conector exige credenciais reais em
env vars específicas (nunca hardcoded) antes de emitir credencial com
`mode = 'live'`.
