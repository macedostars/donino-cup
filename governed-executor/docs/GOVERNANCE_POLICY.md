# Governance Policy

## Princípios (não negociáveis, embutidos no Gateway)

1. **Identidade única por agente** — `agents` table, 1 registro por agente,
   nunca reutilizado entre finalidades diferentes.
2. **Privilégio mínimo por conector** — cada `agent_credentials.scope` é um
   subconjunto explícito das ações que o conector permite; nunca "acesso total".
3. **Credenciais curtas e revogáveis** — TTL configurado por conector
   (`connectors.token_lifetime_minutes`), revogação imediata via
   `AgentManager::revokeCredential()`.
4. **Aprovação para ações sensíveis** — ver Approval Matrix.
5. **Auditoria completa** — todo campo exigido (identidade, sessão,
   timestamp, decisão, resultado) é gravado em `audit_logs_ge`, imutável.
6. **Separação test/live** — fixada na credencial na emissão, não alterável
   em runtime.
7. **Bloqueio por política** — `policy_rules.blocked = 1` nega
   permanentemente, independente de aprovação.
8. **Gateway central** — nenhum conector é chamado fora de `Gateway::execute()`.
9. **Sandbox de execução** — cada chamada de conector roda em try/catch;
   exceção não propaga side-effect parcial sem log.
10. **Kill switch e revogação** — 3 escopos (global, agente, conector),
    ativação imediata, log de quem ativou e por quê.

## Regra de fail-closed

Qualquer ação sem `policy_rules` correspondente é tratada como **risco
alto com aprovação obrigatória** — nunca como "permitida por omissão".
Validado em `tests/GatewayIntegrationTest.php`, teste 9.

## Nunca

- Nunca credencial compartilhada entre agentes.
- Nunca segredo hardcoded em código (todos via env var, ver `config.php`
  e cada `connectors/*.php`).
- Nunca ação sem dono, propósito e escopo declarados.
- Nunca ação live a partir de credencial de modo test.
- Nunca efeito colateral sem log correspondente.
- Nunca ferramenta usada fora da autoridade declarada no contrato do conector.
- Nunca ação sensível sem aprovação ou exceção de política explícita e
  registrada.
