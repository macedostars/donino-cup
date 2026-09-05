# Governed Executor — Arquitetura

## 1. Visão geral

Kernel de governança único para agentes de IA que precisam agir sobre
sistemas externos (marketplaces, bancos, redes sociais, dispositivos). Todo
conector passa pelo mesmo Gateway; nenhuma ação chega a um sistema externo
sem passar pelas 7 camadas de verificação abaixo.

## 2. Fluxo de execução (fail-closed em cada etapa)

```
Agente de automação
      │
      ▼
[1] Credencial válida? (não expirada, não revogada)
      │ não → nega, loga
      ▼ sim
[2] Kill switch ativo? (global > agente > conector)
      │ sim → nega, loga
      ▼ não
[3] Ação declarada no contrato do conector? (allowed_actions, não em forbidden_actions)
      │ não → nega, loga
      ▼ sim
[3b] Ação dentro do escopo desta credencial específica?
      │ não → nega, loga
      ▼ sim
[4] Política de risco (fail-closed: ação sem regra = alto risco)
      │ blocked=1 → nega, loga (permanente, não contorna)
      ▼
[5] Requer aprovação?
      │ sim, sem approval_request aprovado nesta sessão → cria pending, nega, loga
      ▼ não requer OU já aprovado
[6] Modo test/live repassado ao conector (test nunca produz efeito externo real)
      ▼
[7] Executa em try/catch — loga sucesso, falha ou erro, sempre
```

Nenhum branch do Gateway retorna sem chamar `AuditLogger::log()` (exceto
credencial inválida, onde não há identidade de agente confiável para
atribuir o log — registrado via error_log do servidor).

## 3. Componentes

| Componente | Arquivo | Responsabilidade |
|---|---|---|
| Gateway | `php/Gateway.php` | Orquestra as 7 camadas, ponto único de entrada |
| PolicyEngine | `php/PolicyEngine.php` | Classifica risco, decide se exige aprovação |
| KillSwitch | `php/KillSwitch.php` | Bloqueio instantâneo (global/agente/conector) |
| AuditLogger | `php/AuditLogger.php` | Grava log imutável de cada tentativa |
| AgentManager | `php/AgentManager.php` | Cria agentes, emite/revoga credenciais |
| ApprovalManager | `php/ApprovalManager.php` | Lista e decide aprovações pendentes |
| Connectors | `php/connectors/*.php` | Implementação real de cada integração |

## 4. Banco de dados

- `agents` — identidade, dono, propósito, kill switch por agente
- `connectors` — contrato declarado (ações permitidas/proibidas, auth, aprovação)
- `agent_credentials` — token curto, escopo específico, modo test/live
- `policy_rules` — risco por ação, aprovação obrigatória, bloqueio
- `approval_requests` — fila de aprovação com trilha de decisão
- `kill_switch_global` / `kill_switch_log` — estado e histórico de ativação
- `executor_sessions` / `audit_logs_ge` — sessão e log imutável (trigger bloqueia UPDATE/DELETE)

## 5. Modo test vs live

A separação é reforçada em dois lugares independentes:
1. A credencial (`agent_credentials.mode`) é fixada na emissão — um agente
   com credencial `test` não tem como forçar `live` numa chamada.
2. Cada conector recebe o `mode` como parâmetro e é responsável por nunca
   fazer chamada HTTP real quando `mode === 'test'` — isso é verificado
   nos testes de integração via inspeção do payload `simulated: true`.

## 6. Status de validação

- 13 arquivos PHP, 100% sem erro de sintaxe (`php -l`)
- Schema SQL (5 arquivos) aplicado sem erro em MariaDB 10.11 real
- 13/13 testes de integração passando contra banco real, cobrindo:
  execução direta de baixo risco, bloqueio por falta de aprovação,
  execução pós-aprovação, escopo de credencial, bloqueio de política em
  duas camadas, contrato de conector, revogação de credencial, kill switch,
  fail-closed para ação desconhecida, e imutabilidade do audit log
- CLI testado via linha de comando real, incluindo o fluxo de aprovação pendente

## 7. O que NÃO está implementado (honestidade de escopo)

- Chamadas HTTP reais aos provedores (Mercado Livre, PSP Pix, Meta Graph API)
  não foram testadas contra as APIs de produção — exigem credenciais reais
  que este ambiente não possui. O código segue a documentação pública de
  cada API, mas "não testado ao vivo" é diferente de "testado".
- Shopee e Magalu (mencionados no pedido original) não têm conector
  implementado — só Mercado Livre, como exemplo do padrão a replicar.
- Vídeo, filme, rádio/áudio e dispositivos inteligentes: sem conector.
  Ver `docs/CONNECTOR_MATRIX.md` para o contrato que qualquer novo
  conector desses domínios deve seguir.
- Segundo fator de autenticação de transação PIX (exigido por praticamente
  todo PSP para envio de valores) não está implementado — é responsabilidade
  do PSP escolhido, fora do escopo deste kernel.
