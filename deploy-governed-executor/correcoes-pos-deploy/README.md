# correcoes-pos-deploy/ — 2 bugs achados depois do go-live real

Achados ao preparar o plano de liberar `mode=live` por conector — a ponte
polaris.php↔Governed Executor nunca tinha sido testada de ponta a ponta
antes disso (só cada lado isolado). Os dois são anteriores a esta
correção, não introduzidos por ela.

## Bug 2a — chave errada no payload (`acao` em vez de `action`)

**Onde:** `polaris.php`, função `polaris_ge_execute()` (~linha 3349).
**Já corrigido no `polaris.php` deste repositório** (commit já
identificado no branch `claude/guias-permissao-starspolaris-x1czo9`) —
não precisa de arquivo separado aqui, já está no `polaris.php` que você
sobe em `public_html/api/`.

**O que causava:** `execute_action.php` (lado do Governed Executor)
sempre esperou a chave `'action'`. `polaris.php` mandava `'acao'`. Toda
chamada real falhava na validação de entrada, antes de sequer chegar em
`Gateway::execute()` — confirmado reproduzindo os dois payloads (o
antigo e o corrigido) contra o `execute_action.php` real, localmente:
payload antigo → `"payload inválido no STDIN"`, exit 1; payload
corrigido → resposta `success` normal.

## Bug 2b — `Gateway::execute()` não conferia se o token pertencia ao conector pedido

**Arquivo:** `Gateway.php` (deste pacote — substitui
`governed-executor/php/Gateway.php` no servidor).

**O que causava:** um token emitido pra um conector (ex.: `bling_erp`)
podia executar ação em OUTRO conector (ex.: `mercado_pago`), desde que
o nome da ação existisse no contrato dos dois — não havia nenhuma
checagem cruzando `agent_credentials.connector_id` com o conector da
chamada. Falha de autorização real, confirmada com um teste isolado
localmente (token emitido pra `bling_erp` conseguia rodar ação em
`mercadolivre` antes do fix; negado com `credential_connector_mismatch`
depois).

**Correção:** nova checagem logo depois de resolver o conector da
chamada (virou o passo 2 da ordem de verificação, documentada no
docblock do próprio arquivo) — nega com `status: denied, reason:
credential_connector_mismatch` se `cred['connector_id']` não bater com
o conector pedido.

## Como aplicar no servidor

Só este arquivo precisa subir — não precisa re-subir o pacote inteiro
nem rodar as migrations de novo:

1. Gerenciador de Arquivos → `governed-executor/php/Gateway.php`.
2. Substitua pelo `Gateway.php` desta pasta (mesmo nome, mesmo lugar).
3. Re-rode o validador de integração (o mesmo processo do go-live:
   suba de novo um `deletar-depois-ge-integration-test.php` temporário,
   confirme 13/13, delete de novo) — garante que a troca do arquivo não
   quebrou nada que já estava passando.

## Evidência de que a correção não quebrou nada

Rodado localmente, num MariaDB isolado (não é o banco de produção),
com o `Gateway.php` já corrigido: os 13 testes de
`GatewayIntegrationTest.php` continuam passando 13/13 (nenhum deles
depende do comportamento que foi corrigido, porque todos usam o mesmo
conector do início ao fim). Mais um teste isolado, feito só pra provar
o bug 2b especificamente, confirmou a negação com o motivo certo. E um
teste ponta a ponta reproduzindo a chamada real que `polaris.php` faz
hoje (`polaris_ge_execute()` → `execute_action.php` → `Gateway::execute()`
→ `BlingConnector` em modo `test`) devolveu `status: success` com a
simulação esperada.
