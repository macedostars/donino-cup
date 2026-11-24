# Polaris Bank × Mercado Pago: depósito e saque Pix

Feito em 19/11/2026. Provado em `tests/saque_pix_mp_test.sh` (48 verificações) contra um Mercado Pago de mentira.
**Nenhum Pix real foi feito daqui.**

## O que faz

| | Como funciona |
|---|---|
| **Depósito** | `pix_deposito` cria uma cobrança Pix no Mercado Pago com o dono na referência (`pbank:<pessoa>:<aleatório>`). O saldo em reais sobe **só** quando o pagamento aprovado é consultado na API, pelo webhook ou pela conciliação. Credita uma vez só. Acima do teto automático (`MERCADOPAGO_VALOR_MAXIMO_AUTOMATICO`, padrão R$ 500), não credita: vai para revisão. |
| **Saque** | `pix_saque` reserva o valor e manda `POST /v1/payouts` (Pix para a chave da pessoa), **assinado com Ed25519**. A chave de idempotência é a do próprio saque, então reenviar nunca vira um segundo Pix. |
| **Baixa / estorno** | A decisão vem sempre de uma **consulta** nossa ao Mercado Pago. A notificação de saque chega sem assinatura, por isso só serve para dizer qual saque olhar. |
| | Creditado no destino: o saque fica **pago**. |
| | Erro, rejeitado, cancelado ou devolvido: o saque é **estornado** e o valor volta ao saldo. |
| | Recusa imediata (HTTP 400): estorna, porque nada saiu. |
| | Timeout ou erro 5xx: fica **em processamento** e a conciliação resolve. Nunca estorna às cegas. |
| **Tela** | Até hoje, `carteira` e `pix_saque` chegavam ao `polaris.php` e caíam na conversa com a IA ("Corpo da requisição inválido"). Agora chegam ao Bank. |

## Antes do primeiro Pix real (na ordem)

1. **Banco de produção.**
   - Confira: `SHOW TABLES LIKE 'polaris_%'`. Precisam existir `polaris_accounts`, `polaris_journal`, `polaris_journal_lines`, `polaris_withdrawals` e `polaris_webhook_events`.
   - Se faltar alguma, aplique `sql_polaris_bank/01` a `03`.
   - O `04` (ledger imutável) entra com o usuário administrador do banco.
2. **Chave de assinatura.**
   - Rode `php ferramentas/gerar-chave-saque.php`.
   - Mande a **pública** (PEM) ao time de integrações do Mercado Pago.
   - Cole a **privada** só no `config.php`, em `MERCADOPAGO_PAYOUT_CHAVE_PRIVADA`.
   - Sem a chave cadastrada lá, o Mercado Pago recusa o saque. O sistema estorna, porque nada saiu.
3. **Credenciais de produção.**
   - `MERCADOPAGO_ACCESS_TOKEN` de **produção**. É o mesmo das cobranças.
   - `MERCADOPAGO_WEBHOOK_SECRET` já configurado, porque o depósito usa o webhook assinado.
4. **Conta do Mercado Pago com saldo.** O saque sai do saldo da conta da empresa.
5. **Limites baixos para começar** (no `config.php`, em centavos):
   - `define('POLARIS_BANK_LIMITE_SAQUE_CENTS', 2000);`: R$ 20 por saque;
   - `define('POLARIS_BANK_LIMITE_DIARIO_CENTS', 5000);`: R$ 50 por dia.
6. **Travas:**
   - `define('POLARIS_BANK_PIX_ATIVO', true);` para o depósito;
   - `define('POLARIS_BANK_DINHEIRO_REAL', true);` para o saque.
   - **`POLARIS_PERMITIR_SIMULACAO` continua desligada.** Ligada, ela deixa o master creditar saldo sem pagamento nenhum (`pix_liquidar`). Com dinheiro real na conta, isso é saque de dinheiro que não entrou.
7. **Cron (a cada 5 minutos):**
   - `php ferramentas/conciliar-saques.php`
   - `php ferramentas/conciliar-mercadopago.php --aplicar` (já existia; agora também credita depósitos do Bank que o webhook perdeu).

Opcional: teste antes no ambiente de teste do Mercado Pago. Use `define('MERCADOPAGO_PAYOUT_TESTE', true);` com o Access Token **de teste**. Não precisa de assinatura e não move dinheiro.

## Roteiro do teste real (valores mínimos)

**Pela tela (desde 23/11/2026):** Bank → "Depositar com Pix" (telas do portal) ou "📥 Depositar" (tela do app). Digite o
valor, gere o Pix, pague no seu banco e fique na tela: ela avisa sozinha quando o saldo sobe. O QR estático antigo saiu.

**Por comando** (se preferir conferir a resposta crua). Troque `SEU_TOKEN` pelo seu token de acesso.

```sh
# 1) Depósito de R$ 5,00: gera o Pix copia e cola
curl -s https://starspolaris.com/api/polaris.php -H 'Content-Type: application/json' -H 'X-Polaris-Token: SEU_TOKEN' \
  -d '{"acao":"pix_deposito","valor":"5"}'
# pague o "pix_copia_cola" no seu banco; em segundos a tela do Bank mostra R$ 5,00

# 2) Saque de R$ 5,00 (mínimo) para a SUA chave: pela tela do Bank (Transferir) ou:
curl -s https://starspolaris.com/api/polaris.php -H 'Content-Type: application/json' -H 'X-Polaris-Token: SEU_TOKEN' \
  -d '{"acao":"pix_saque","valor":"5","chave":"seu@email.com","tipo_chave":"email","idempotency_key":"teste-real-1"}'
# resposta "processing"; o Pix chega na sua conta e o saque vira "paid" com a notificação ou o cron

# 3) Conferência (admin): leva saques em aberto ao fim e mostra o resumo
curl -s https://starspolaris.com/api/polaris.php -H 'Content-Type: application/json' -H 'X-Polaris-Token: SEU_TOKEN' \
  -d '{"acao":"pix_saque_conciliar"}'
```

**Confira em seguida:**
- o Pix chegou na sua conta e aparece no painel do Mercado Pago;
- o extrato do Bank mostra o depósito e o saque;
- `polaris_withdrawals` tem o saque como `paid`, com `psp_ref` no formato `POP…/TOP…`;
- a conciliação interna do ledger fecha (`reconcile()` com `ok: true`).

## Se algo der errado

| Sintoma | Causa provável |
|---|---|
| Saque `failed` com "invalid signature" | A chave pública ainda não foi cadastrada pelo Mercado Pago, ou a privada no `config.php` não é o par dela |
| Saque parado em `processing` | O Mercado Pago não respondeu. O cron resolve. Se continuar parado, olhe o saque no painel do Mercado Pago pela referência `pwd-<id>-…` |
| Depósito pago e saldo não subiu | Valor acima do teto (vai para revisão), ou o webhook não chegou (a conciliação credita na próxima rodada) |
| Tela do Bank mostra a "Carteira Base (sem Ledger SQL)" | As tabelas do item 1 não existem no banco de produção |
