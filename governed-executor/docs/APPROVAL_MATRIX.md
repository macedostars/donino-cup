# Approval Matrix

| Risco | Exemplo de ação | Aprovação | Quem pode aprovar |
|---|---|---|---|
| Baixo | list_orders, check_balance, read_insights, read_conversation | Não | — (executa direto) |
| Médio | answer_question, create_pix_charge, send_session_message, reply_comment | Sim | Operador designado |
| Alto | update_price, send_pix, send_template_message, publish_post | Sim | Operador designado |
| Bloqueado (nunca) | delete_listing, change_pix_keys, close_account, broadcast_unsolicited, delete_post, change_account_settings | N/A | Ninguém — `policy_rules.blocked = 1`, mudar exige alteração de schema, não aprovação pontual |

## Fluxo de aprovação

1. Gateway cria `approval_requests` com status `pending` quando a política exige.
2. Operador consulta `ApprovalManager::listPending()`.
3. Operador decide via `ApprovalManager::decide($id, true|false, $decididoPor, $motivo)`.
4. Aprovação vale **apenas para a combinação exata** sessão + agente +
   conector + ação — não é um "sim" genérico reutilizável em outra chamada.
5. `approval_requests` decididos não podem voltar a `pending` (trigger do banco).
