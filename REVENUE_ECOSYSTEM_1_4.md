# REVENUE ECOSYSTEM 1.4 — o que mudou desde a 1.3

Data: 23/11/2026. Base: `main` @ 732e3ca (Polaris-backend-v2) e o site no ar, conferido de fora em 23/11. Este
documento **não substitui** a 1.0 nem a 1.3: registra só o que mudou. Mesma régua de classificação da 1.0 (A a E) e
mesma regra da 1.3: **sobe de letra só com evidência de código e teste**, e A exige pagamento real comprovado.

## 1. Resposta curta

- **Mudou, e mais do que da 1.2 para a 1.3.** O que estava "na branch" na 1.3 está agora no `main` e **no ar**. Os
  arquivos novos foram conferidos no site em 23/11; banco, config e cron não foram vistos.
- **Três caminhos de dinheiro novos**, todos no ar e atrás de travas desligadas:
  - depósito e saque Pix do Bank;
  - Pix do pedido do Mart;
  - dropshipping com fornecedor brasileiro.
- **Classificação 1.4:** A 0 · B 15 · C 15 · D 1 · E 2 (33 itens; a 1.3 tinha 32). Quatro mudanças:

| Produto | 1.3 | 1.4 | Motivo |
|---|---|---|---|
| **Autonomous Commerce** | C | **B** | A etapa manual que o deixava em C acabou: o pedido é pago por Pix e confirmado sozinho, consultando o Mercado Pago (webhook, tela e conciliação). Falta só ligar `POLARIS_MART_PIX_ATIVO` e aplicar a migração 009 |
| **Polaris Bank** | D | **B** | Ganhou provedor de pagamento: depósito e saque Pix pelo Mercado Pago, saque assinado e conciliação. Desde 23/11 o "Depositar" das duas telas do Bank gera a cobrança Pix e avisa quando o saldo sobe (provado no navegador). Falta só ligar as travas. A tela ainda promete cartão VISA e "patrimônio auditado" (risco, seção 3) |
| **Governed Executor** | C | **B** | A 1.3 dizia "volta a B quando a branch entrar no `main`". Entrou: kernel fora do pacote do site |
| **Dropshipping (novo item)** | — | **B** | Hub da CJ só com estoque no Brasil, importação em 1 clique, margem mínima 2,2×, endereço com LGPD, fila de envio e rastreio. Falta a chave da CJ e o primeiro pedido no sandbox: **a integração real com a CJ ainda não foi provada** |

- **Pagamento real comprovado: continua zero.** Por isso nada chega a A.

## 2. Novidades desde a 1.3

**Polaris Bank — Pix pelo Mercado Pago (19/11, PR #43)**
- Depósito: cada depósito é uma cobrança Pix do Mercado Pago com o dono na referência; o saldo só sobe com o
  pagamento aprovado e consultado na API, uma vez só, e nunca acima do teto automático.
- Saque: assinado (Ed25519), com chave de idempotência; baixa ou estorno pela consulta, nunca pelo aviso; timeout
  não estorna; reenvio não cria um segundo Pix.
- O botão "Sacar" do app passou a chegar ao Bank (antes caía na conversa com a IA).
- 48 verificações. Travas: `POLARIS_BANK_PIX_ATIVO` e `POLARIS_BANK_DINHEIRO_REAL`.

**Dropshipping no Mart (22/11, PR #44)**
- Hub de fornecedores:
  - CJdropshipping (API 2.0), só com estoque no Brasil;
  - filtros de nota, estoque e frete;
  - ranking "melhores para vender".
- Feed nacional: XML no padrão Google Merchant, ou JSON.
- "Importar para meu Mart" cria rascunho com fotos e variações. Publicar abaixo de 2,2 × (custo + frete) é recusado;
  se o custo subir, o produto sai da venda sozinho.
- Pedido:
  - pede endereço com CPF; o endereço é apagado 30 dias depois da entrega;
  - a fila de envio entra na mesma transação do pagamento;
  - o envio espera a aprovação do admin, por padrão;
  - cada pedido vira uma ordem só na CJ, mesmo com a resposta perdida;
  - o rastreio da CJ leva o pedido a "enviado".
- 100 verificações, com mutações.

**Pix do pedido e preços em reais (22/11, PR #45)**
- O pedido da Community é pago com Pix do Mercado Pago, em reais pela cotação; o valor fica congelado na cobrança.
- Confirma sozinho pelo webhook assinado, pela tela ou pela conciliação, com idempotência. Valor diferente ou
  pagamento de pedido cancelado vai para "Pix para devolver", sem mexer no pedido.
- Pedido de fornecedor pago por Pix entra direto na fila de envio.
- Community em reais. No app, o produto de fornecedor mostra o estoque do fornecedor e abre a tela de pedido.
- 43 verificações.

**Outros**
- Portal: os cartões do Studio e do Revenue Engine entram pela ficha assinada (19/11).
- Vídeos dos 43 guias com o urso apresentando (19/11).
- Implantação do Studio e do Revenue Engine em servidor grátis da Oracle, com passo a passo (homologação; 19/11).

**Testes:** 124 suítes, 124 passam (22/11, na bancada e no CI). Eram 122 na 1.3.

## 3. Riscos da 1.3: situação agora

| Risco | Situação 1.4 |
|---|---|
| Tela do Bank promete VISA, patrimônio auditado, saque Pix | **Em parte resolvido:** o saque Pix agora existe de verdade (atrás da trava). Cartão VISA e "patrimônio auditado" continuam na tela. Decisão do dono |
| Branches fora do `main` | **Resolvido:** tudo juntado (PRs #42 a #45) e implantado |
| IPTV com lista pública | Igual |
| Fotos de pessoas reais sem licença | Igual |
| Termos sem revisão jurídica | Igual. Somam-se agora termos de entrega, troca e devolução do dropshipping |
| Comentário do Blog sem moderação prévia | Igual |
| `POLARIS_PERMITIR_SIMULACAO` | Igual: manter desligada. Ligada, credita saldo sem pagamento, agora com Pix real no mesmo sistema |
| **Novo:** `index.html` do ar diferente do repositório | O site tem mudanças que não estão em nenhum repositório (controle de admin, categoria "Início", arquivos de 21/11). Precisam voltar ao repositório antes da próxima implantação |
| **Novo:** integração real com a CJ não provada | Testada contra uma CJ simulada a partir da documentação oficial. O primeiro pedido no sandbox prova |
| **Novo:** nota fiscal do dropshipping | No dropshipping, quem vende ao cliente é a Macedo Stars. Confirmar com o contador como emitir a nota |

## 4. O que tira o ecossistema do "zero comprovado"

1. Ligar `POLARIS_MART_PIX_ATIVO` e fazer uma venda pequena por Pix. É o caminho mais curto para a primeira receita
   comprovada e para o primeiro A.
2. Pedido de teste no sandbox da CJ, depois em produção.
3. Confirmar no painel do Mercado Pago os pagamentos de planos já aprovados (pendência desde a 1.0).
4. ~~Ligar o botão "Depositar" da tela do Bank à cobrança Pix~~ — feito em 23/11 (o Bank subiu para B).

## 5. O que não foi verificado

- Banco de produção (migrações 008 e 009), `config.php` e cron: o executor informou que subiu tudo do `main`; os
  arquivos foram conferidos de fora, o resto não.
- Qualquer transação real: Pix, saque, pedido na CJ.
- Studio e Revenue Engine no ar.
