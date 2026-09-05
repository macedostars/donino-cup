# Decisões de arquitetura — governança do stack real

Registro das decisões de arquitetura tomadas para o Governed Executor,
com o que foi de fato implementado e testado para cada uma.

## 1. Governed Executor é o gateway central para o stack real

**Decisão:** o Governed Executor é o único caminho para os 4 conectores
de risco de negócio — `bling_erp`, `mercado_pago`, `zapi_whatsapp`,
`woocommerce`. O sandbox próprio do Polaris (`proc_open`) continua
existindo, mas só para os conectores pessoais/sociais de menor risco
(Gmail, Discord, Telegram) — não faz sentido duplicar governança que o
GE já resolve melhor (kill switch, aprovação, política, auditoria
imutável) para os conectores que realmente movem dinheiro, estoque e
nota fiscal.

**Status: IMPLEMENTADO.** A função `polaris_ge_execute()` existe no
`polaris.php` e chama `execute_action.php` via STDIN (não mais por
argumento de linha de comando — argumento expõe token/parâmetros via
`ps aux` pra qualquer outro usuário do mesmo servidor compartilhado).
Testado ponta a ponta contra banco real, incluindo captura de `ps aux`
durante a execução pra confirmar que nada vaza.

O `SandboxExecutor.php` (isolamento de processo — `open_basedir`,
`disable_functions`, `ulimit`, ambiente restrito por prefixo de env
var) está reconectado no `Gateway::execute()` e cobre também os 4
conectores reais do stack (`BlingConnector`, `MercadoPagoConnector`,
`ZApiConnector`, `WooCommerceConnector`) e o molde `BaaSConnector` —
não só os 3 conectores-molde originais.

## 2. Conectores reescritos para o stack real

**Decisão:** substituir os conectores-molde (Mercado Livre, Pix
genérico, WhatsApp Business Cloud, Instagram Graph) por conectores que
correspondem ao que a operação usa de fato.

**Implementado:** `BlingConnector.php`, `MercadoPagoConnector.php`,
`ZApiConnector.php`, `WooCommerceConnector.php` — cada um com ações e
risco mapeados (ver `docs/CONNECTOR_MATRIX.md`), registrados em
`Gateway::classFor()` e com contrato/política aplicados via
`sql/06_seed_connectors_stack_real.sql`. Testados via `Gateway::execute()`
real em `mode=test` (9 chamadas, todas passando pelas 7 camadas do
Gateway). Os conectores-molde originais foram mantidos como referência
de padrão para quando outro provedor entrar no stack.

## 3. Conta de banco com privilégio mínimo

**Decisão:** trocar a prática de rodar contra `root` por uma conta
`ge_app` com GRANT só no que o código realmente usa.

**Implementado:** `sql/07_runtime_account.sql` — grants tabela por
tabela, mapeados lendo todo INSERT/UPDATE/DELETE do código PHP (nenhum
`ALL PRIVILEGES`). `audit_logs_ge` e `kill_switch_log` só têm
SELECT+INSERT (nunca UPDATE/DELETE, reforçando o que o trigger de
imutabilidade já impõe). A suíte de 13 testes de integração e a
verificação de kill switch (8/8) passam usando essa conta restrita,
nunca root.

## 4. Backend do Polaris — versão única de produção

**Decisão:** manter um único arquivo de produção para o backend do
Polaris, incorporando todas as correções de segurança e a ponte com o
Governed Executor.

**Motivo:** evita divergência entre versões — fail-closed nos
conectores pessoais, memória criptografada com verificação de
integridade (HMAC), hierarquia de Master Admin, correção de
concorrência no limitador de requisições, e a ponte para o Governed
Executor coexistem no mesmo arquivo, validado por diff linha a linha
antes de cada substituição em produção.

**Pendência antes do deploy:** ajustar `GE_CLI_PATH` para o caminho
real no servidor de produção (fora da pasta pública, ao lado das
demais pastas de segredo do Polaris) e configurar as env vars
`GE_DB_*` no ambiente do servidor.
