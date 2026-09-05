# Audit Specification

## Campos obrigatórios (`audit_logs_ge`)

| Campo | Tipo | Descrição |
|---|---|---|
| session_id | CHAR(36) | Identifica a sessão de execução (1 execução do agente) |
| agent_id | BIGINT | Identidade do agente que tentou a ação |
| connector_id | BIGINT (nullable) | Conector alvo (nulo se conector nem existia) |
| action | VARCHAR(80) | Ação solicitada |
| input_summary | TEXT | Parâmetros da chamada (JSON) |
| policy_decision | VARCHAR(80) | Qual regra/decisão foi aplicada |
| tool_used | VARCHAR(80) | Classe/componente que processou (gateway ou conector) |
| approval_status | VARCHAR(20) | not_required / pending / approved |
| output_summary | TEXT (nullable) | Resultado resumido, se houve execução |
| final_result | ENUM | success / failure / blocked |
| error_detail | TEXT (nullable) | Mensagem de erro, se houve |
| created_at | DATETIME | Timestamp |

## Garantias

- **Imutável**: trigger de banco bloqueia `UPDATE` e `DELETE`, inclusive
  para a conta de aplicação e para root — validado neste ambiente
  (tentativa de `DELETE` como root foi recusada pelo banco).
- **Sem caminho silencioso**: toda chamada ao Gateway grava exatamente 1
  linha, seja qual for o desfecho (sucesso, negação, pending, erro).
- **Retenção**: indefinida. `audit_logs_ge` nunca é alvo de rotina de limpeza
  automática.

## O que ainda falta para produção

- Rotina de exportação/backup do audit log para armazenamento externo
  (WORM storage ou similar), para sobreviver a comprometimento do próprio banco.
- Alertas automáticos sobre padrões suspeitos (ex. muitas tentativas
  bloqueadas seguidas) — não implementado nesta entrega.
