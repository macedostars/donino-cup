# Go-Live Checklist — Governed Executor

Cada item abaixo foi executado neste ambiente contra MariaDB real, não é
lista teórica. Status final: **8/8 verificados**.

| # | Item | Como verificar | Status | Evidência |
|---|---|---|---|---|
| 1 | Segredo nunca hardcoded | `php php/tools/secret_scan.php` | ✅ PASS | 21 arquivos escaneados, 0 achado |
| 2 | Escopo mínimo por agente | `tests/GatewayIntegrationTest.php`, teste 4 | ✅ PASS | ação fora do escopo da credencial → `denied` |
| 3 | Todo agente novo nasce em `mode=test` | Revisão de código: `AgentManager::issueCredential()` exige `$mode` explícito, sem default para `live` | ✅ PASS | parâmetro obrigatório, sem valor padrão |
| 4 | Aprovação permanente pra risco alto | `tests/GatewayIntegrationTest.php`, testes 2-3 | ✅ PASS | `update_price` fica `pending_approval` até decisão explícita |
| 5 | Revisão periódica de credenciais | `php php/tools/list_credentials.php` | ✅ PASS | lista credenciais ativas com dono/escopo/expiração |
| 6 | Kill switch testado nos 3 escopos | `php php/tools/verify_kill_switch.php` | ✅ PASS | 8/8 — global, agente e conector bloqueiam e desbloqueiam corretamente, sem deixar nada travado |
| 7 | Auditoria imutável | `tests/GatewayIntegrationTest.php`, teste 11 + tentativa real de `DELETE` como root | ✅ PASS | banco recusou `UPDATE` e `DELETE` em `audit_logs_ge` |
| 8 | Separação de funções (ninguém aprova a própria ação) | `ApprovalManager::decide(..., enforceSeparationOfDuties: true)` | ✅ PASS (opcional) | bloqueia quando `decidedBy` = dono do agente; desligado por padrão (operação solo) |

## Antes de cada conector entrar em `live` (checklist por conector)

- [ ] Credencial real do provedor configurada como env var no servidor (nunca em código, nunca em chat)
- [ ] `php php/tools/secret_scan.php` rodado depois de configurar — deve continuar PASS
- [ ] Primeira execução real de cada ação de risco alto aprovada manualmente por você, uma vez, observando o resultado antes de liberar o agente pra rodar sozinho
- [ ] Confirmar em `docs/CONNECTOR_MATRIX.md` que `allowed_actions` do conector cobre só o que o agente realmente precisa
- [ ] Rodar `tests/GatewayIntegrationTest.php` de novo depois de qualquer mudança de schema ou código

## Rotina recomendada (periódica, não só no go-live)

- **Semanal:** `php php/tools/list_credentials.php` — revogar o que não está em uso
- **Antes de qualquer deploy:** `php php/tools/secret_scan.php` + suíte de testes completa
- **Mensal ou após incidente:** `php php/tools/verify_kill_switch.php` — confirmar que o botão de emergência ainda funciona

## Quando ligar `enforceSeparationOfDuties`

Hoje desligado porque há 1 operador. Ligue (`enforceSeparationOfDuties: true`
em toda chamada de `ApprovalManager::decide()`) assim que outra pessoa além
de você começar a aprovar ações — nesse momento, quem criou o agente não
deve mais poder aprovar sozinho as ações dele.

## Conteúdo coberto por esta revisão

- `php/ApprovalManager.php` — adicionado suporte a separação de funções (retrocompatível, desligado por padrão)
- `php/tools/secret_scan.php` — novo, testado
- `php/tools/list_credentials.php` — novo, testado
- `php/tools/verify_kill_switch.php` — novo, testado (8/8)
- Suíte de integração original (`tests/GatewayIntegrationTest.php`) re-executada após as mudanças — 13/13, nada quebrou
