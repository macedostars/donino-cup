# Guia do executor — aplicar as mudanças de 18/11/2026

Para quem vai revisar, juntar e implantar. Siga na ordem e confira cada resultado esperado antes do passo
seguinte. O que mudou e por quê está em `REVENUE_ECOSYSTEM_1_3.md`.

## 0. Regras

- **Não mude o que está correto.** Nada aqui pede alteração de código. Se um teste falhar, pare e reporte: não
  ajuste o teste para passar.
- **Travas de dinheiro ficam como estão: desligadas.**
  - `POLARIS_MART_DINHEIRO_REAL`
  - `POLARIS_BANK_DINHEIRO_REAL`
  - `POLARIS_BANK_PIX_ATIVO`
  - `POLARIS_PERMITIR_SIMULACAO`
  - Ligar qualquer uma é decisão do dono (seção 6).
- **Nenhum segredo vai para o repositório.** Chaves só no `config.php` de produção e em `/etc/polaris/*.env`.
- Faça backup antes de cada passo que toca produção: arquivos do site, pasta `polaris-secrets` e `mysqldump`.

## 1. Revisar e juntar as branches

| Ordem | Repositório | Branch | Juntar em |
|---|---|---|---|
| 1 | Polaris-backend-v2 | `correcoes-seguranca-margem-2026-11` | `main` |
| 2 | Polaris-live-location | `organiza-studio-revenue-2026-11` | `main` |
| 3 | Polaris-live-location | `ccr-24545f95-086dq3` (recorrência, e-mail, vídeos) | `main` |
| 4 | Polaris-backend-v2 | PR #44, `ccr-24545f95-086dq3` (dropshipping, 22/11/2026) | `main` (já juntado) |
| 5 | Polaris-backend-v2 | PR do Pix do pedido, `ccr-24545f95-086dq3` (22/11/2026) | `main` |

**Commits do backend:**

| Commit | O que faz |
|---|---|
| 064e5a6 | Pagamento de plano não vira saldo de uso |
| adb1f95 | Kernel do Governed Executor fora do pacote |
| 19ab150 | 8 suítes acompanham mudanças intencionais |
| 717d16f | Entrada no Studio e no Revenue Engine + ponte do Bank com trava |
| 578b658 | Comércio autônomo completo |
| último | Este guia, o 1.3 e a tabela do `LEIA-AGENTES.md` |

**Commits do live-location:**

| Commit | O que faz |
|---|---|
| 31ef50a | Traz Studio e Revenue Engine com histórico (só adições) |
| 7f45dac | Comissão no reembolso parcial; preço da recorrência |
| 25b4a54 | Docs da integração |
| 9fcd159 | Material de implantação |
| 00f3f2c | Rascunhos jurídicos |
| 2976cc8 | Botão de arrependimento |
| bb83098 | README do Growth |

## 2. Conferir antes de juntar

Backend (precisa de MariaDB descartável na 3307 com `schema.sql`, como a rede social):

```sh
npm run build                         # gera build/index.html, que o teste do painel compara
bash tests/run_all.sh                 # esperado: 124 suítes, 124 passam (123 sem o PR #44)
bash tests/comercio_autonomo_test.sh  # esperado: 58 ok + 35 ok, PASS
bash tests/dropshipping_test.sh       # esperado: 100 ok e depois 43 ok (Pix do pedido), 0 falhas, PASS
```

Qualquer falha: pare. ("Versão e data de build" e "Contraste dos temas" foram decididas em 18/11/2026: o front
oficial é o `index.html` do commit 3538137 e a paleta medida fica como está; ver `REVENUE_ECOSYSTEM_1_3.md`.)

Live-location (PostgreSQL descartável nas portas 5433 e 5436, autenticação trust):

```sh
cd growth-network/revenue-engine && npm ci && npm test   # 84/84 com a branch 3 (75/75 sem ela); o bank.test precisa de RV_MONO_ESTADO=<backend>/estado.php
cd ../visual-studio && npm ci && npm test                # 114/114
cd ../revenue-engine && npm run e2e                      # 15/15 etapas no navegador
```

## 3. Subir o site (Polaris)

1. Monte o pacote: `node ferramentas/montar-pacote.js 3.0 /tmp/pacote`. A ferramenta recusa fechar se faltar
   dependência ou se houver constante sem documentação; não contorne.
2. Envie a pasta `pacote/` para a hospedagem, do jeito de sempre. O `config.php` de produção **não** está no pacote e
   não deve ser trocado.
3. **Banco de produção.**
   - Antes, confira se as tabelas do Growth já existem: `SHOW TABLES LIKE 'cg_%'`.
   - Se faltar alguma, aplique `growth/migracoes/001` a `010`, em ordem. Todas usam `CREATE TABLE IF NOT EXISTS`.
   - A `010_drop_midia.sql` (vídeos dos produtos do hub) é nova: aplique mesmo que as outras já existam. Confira com
     `SHOW TABLES LIKE 'drop_hub_midia'` (1). A pasta `midias-community/` precisa aceitar escrita (os vídeos vão em
     `midias-community/drop/`).
   - A `009_pedido_pix.sql` (Pix do pedido) é nova: aplique mesmo que as outras já existam. Confira com
     `SHOW TABLES LIKE 'cg_pedido_pix'` (1).
   - A `008_dropshipping.sql` (PR #44) é nova: aplique mesmo que as outras já existam. Confira depois com
     `SHOW TABLES LIKE 'drop_%'` (5 tabelas) e `SHOW TABLES LIKE 'cg_pedido_entrega'` (1).
   - **Nunca** rode `900_desfazer.sql` em produção.
4. Confira no ar:
   - o login funciona;
   - a Community abre (`/community/`);
   - "Meus pedidos" aparece no menu;
   - com a trava do Mart desligada, o pedido mostra "A equipe confirma o pagamento".

## 4. Subir o Studio e o Revenue Engine (opcional, quando o dono quiser)

Siga `growth-network/implantacao/LEIA.md` no Polaris-live-location. Em resumo:

1. `gerar-segredos.sh` → `instalar.sh` → systemd → nginx → `verificar.sh`. O resultado esperado é 7/7 em cada serviço.
2. No `config.php` do Polaris, acrescente as constantes que já estão documentadas no `config-referencia-completo.php`:
   - `VS_STUDIO_URL` e `VS_STUDIO_CHAVE_PRIVADA`;
   - `POLARIS_REVENUE_URL` e `POLARIS_REVENUE_CHAVE_PRIVADA`;
   - `POLARIS_VISUAL_STUDIO_URL`, `_CHAVE` e `_MARCA`: ligam o Studio às missões do Growth Director (peça visual e
     distribuição).
   - `POLARIS_REVENUE_SEGREDO` só se o dono for usar a ponte do Bank.
3. **Botão no app (decidido em 19/11/2026):** são os cartões "Stars Polaris Studio" e "Revenue Engine" da seção
   "Chegando ao ecossistema" do portal. Não há nada a fazer além das constantes do item 2.
   - **Com as constantes:** o admin toca no cartão e entra já logado.
   - **Conta comum:** continua vendo "Em homologação".
   - **Sem as constantes:** o cartão avisa "não configurado".
   - **Prova no navegador:** `tests/portal_entrada_ui.js`.
4. O Revenue Engine sobe em `RV_AMBIENTE=homologacao`. Produção só depois da liberação comercial (7 itens) e da
   revisão jurídica.

## 5. Ligar os agentes (quando o dono quiser)

`LEIA-AGENTES.md` tem a tabela do que cada um precisa.

1. Preencha no `config.php` só os que o dono quiser usar:
   - `POLARIS_AGENTES_DONO`
   - `POLARIS_AGENDA_ICS_URL`
   - `POLARIS_RADAR_CONCORRENTES`
   - `POLARIS_VIGIA_SERVICOS`
   - WhatsApp: `WHATSAPP_APP_SECRET`
2. Crie o usuário de serviço `agentes-cron` e a linha de cron de 1 minuto.
3. Ative cada agente no painel (Central → Agentes). Eles nascem pausados de propósito.
4. Confira com "Rodar agora": a resposta de cada um diz o que ainda falta.

## 5b. Depósito e saque Pix do Bank pelo Mercado Pago (19/11/2026)

Passo a passo em `BANK_PIX_MERCADOPAGO.md`, com o banco, a chave de assinatura, as travas, o cron e o roteiro do teste real com
valores mínimos.

**Não ligue `POLARIS_PERMITIR_SIMULACAO` junto.** Ela credita saldo sem pagamento.

## 5c. Dropshipping do Mart pela CJ (22/11/2026, PR #44)

Passo a passo completo e explicação em `DROPSHIPPING.md`. O que o executor faz:

1. **Banco**: aplique `growth/migracoes/008_dropshipping.sql` (seção 3, item 3). Só cria tabelas.
2. **Site**: suba o pacote como sempre. Ele já traz `ferramentas/sincronizar-dropshipping.php` (pela web responde
   403; só roda por linha de comando).
3. **config.php de produção**: acrescente **exatamente** isto. A chave quem entrega é o dono; se ele ainda não
   entregou, pare aqui e deixe o resto para quando ela vier.

   ```php
   define('DROP_CJ_API_KEY', 'CHAVE_QUE_O_DONO_ENTREGAR');
   define('DROP_CJ_SANDBOX', true);
   define('DROP_CJ_PAGAR_COM_SALDO', false);
   define('DROP_ENVIO_AUTOMATICO', false);
   define('DROP_MARGEM_MINIMA', 2.2);
   ```

4. **Cron** (cPanel → Tarefas Cron), apontando para a cópia do site principal (`public_html`):

   ```
   */10 * * * *  php ~/public_html/ferramentas/sincronizar-dropshipping.php fila
   17 */6 * * *  php ~/public_html/ferramentas/sincronizar-dropshipping.php catalogo
   ```

5. **Conferir** (com o admin logado na Community):
   - rode uma vez à mão: `php ~/public_html/ferramentas/sincronizar-dropshipping.php catalogo`. Esperado: um JSON com
     `"CJdropshipping"` e `"_mart"`. A saída "Migração 008_dropshipping.sql não aplicada" significa que o item 1
     não foi feito;
   - o menu **Fornecedores** aparece e o topo diz "CJ ligada em SANDBOX";
   - a lista "Produtos com estoque no Brasil" tem itens com o selo "Estoque Brasil";
   - **não** importe nem publique produto: escolher o que vender é do dono.
6. **Teste ponta a ponta no sandbox** (só quando o dono pedir): ele importa e publica um produto, faz um pedido com
   endereço, o pagamento é confirmado, ele clica em **Aprovar envio**. Esperado: a fila mostra "Com o fornecedor"
   e um número `CJ…`. No sandbox nada é cobrado nem enviado.

**Sem a chave da CJ** tudo isso fica inerte: a tela diz "CJ sem chave no config.php" e nada é buscado nem enviado.

## 5d. Pix do pedido do Mart, em reais (22/11/2026)

O comprador paga o pedido da Community com Pix do Mercado Pago, em reais pela `COTACAO_USD_BRL`. Usa o mesmo
`MERCADOPAGO_ACCESS_TOKEN`, o mesmo webhook assinado e o mesmo cron de conciliação do Bank: não há segredo novo.

1. **Banco**: aplique `growth/migracoes/009_pedido_pix.sql` (seção 3, item 3).
2. **Site**: suba o pacote. Nada a configurar além disso.
3. **Não ligue `POLARIS_MART_PIX_ATIVO`.** É decisão do dono (seção 6). Desligado, o pedido continua como hoje
   ("a equipe confirma o pagamento") e o preço já aparece em reais.
4. **Cron**: o mesmo `conciliar-mercadopago.php --aplicar` da seção 5b passa a pagar também o pedido cujo aviso se
   perdeu. Sem `--aplicar` ele só mostra (ensaio).
5. **Conferir**: na Community, a tela de compra mostra o preço em R$ e "Meus pedidos" lista o valor em R$. No app
   principal, o botão do produto de fornecedor abre a tela de pedido da Community.

Se aparecer **"Pix para devolver"** em Pedidos (admin): um Pix chegou para um pedido que já não esperava pagamento,
ou com valor diferente. O pedido não muda. Quem devolve é o dono, pelo painel do Mercado Pago; depois clica em
"Já devolvi".

## 6. Decisões que são do dono (não execute sem a ordem dele)

- Ligar qualquer trava de dinheiro real.
- Dropshipping:
  - entregar a chave da CJ;
  - trocar `DROP_CJ_SANDBOX` para `false` (produção);
  - ligar `DROP_ENVIO_AUTOMATICO` ou `DROP_CJ_PAGAR_COM_SALDO`;
  - mudar a margem mínima;
  - escolher, importar e publicar produtos.
- Ligar o Pix do pedido (`POLARIS_MART_PIX_ATIVO`) e devolver os Pix que caírem em revisão.
- Frases da tela do Bank (cartão VISA, patrimônio auditado, saque Pix).
- IPTV.
- Licença das fotos de perfil.
- Revisão jurídica dos termos do Polaris e dos rascunhos do Revenue Engine.
- Chaves pagas:
  - Anthropic (Estrategista e rascunhos);
  - Google/Veo (clipe por IA);
  - ElevenLabs ou OpenAI (voz);
  - apps das redes sociais.

## 7. O que já está pronto e não deve ser refeito

- **Vídeo de lançamento:** o montador do Studio produz sem chave de IA. Não troque o montador nem "conserte" a
  ausência de clipe por IA; ela é intencional até haver orçamento.
- **Pedidos da Community:** a mesma trava do `produtos.json` é usada pelo Mart e pela Community. Não separe; é o que
  impede vender a mesma unidade duas vezes.
- **Arrependimento:** é reembolso integral e não passa pela alçada do SuperAdmin. Não coloque aprovação no meio.
- **Dropshipping:**
  - o pedido vai à CJ com o número `polaris-<pedido>` de propósito: é o que impede pedido duplo. Não troque por um
    número aleatório;
  - a fila entra na mesma transação do pagamento. Não mova para depois do commit;
  - a compra rápida do Mart (`mart_comprar`) recusa produto de dropshipping de propósito: ela não pede endereço.
- **Pix do pedido:**
  - o pedido só vira pago com o pagamento CONSULTADO no Mercado Pago e no valor exato da cobrança. Não aceite o
    valor do aviso nem "arredonde" diferença: valor diferente vai para revisão de propósito;
  - pagamento de pedido cancelado não reabre o pedido: vai para revisão e é devolvido.
- **Reembolso ao saldo e estorno da ponte do Bank:** funcionam com a trava desligada. Não amarre à trava.
