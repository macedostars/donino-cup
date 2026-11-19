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
bash tests/run_all.sh                 # esperado: 122 suítes, 122 passam
bash tests/comercio_autonomo_test.sh  # esperado: 58 ok + 35 ok, PASS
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
   - Se faltar alguma, aplique `growth/migracoes/001` a `007`, em ordem. Todas usam `CREATE TABLE IF NOT EXISTS`.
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

## 6. Decisões que são do dono (não execute sem a ordem dele)

- Ligar qualquer trava de dinheiro real.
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
- **Reembolso ao saldo e estorno da ponte do Bank:** funcionam com a trava desligada. Não amarre à trava.
