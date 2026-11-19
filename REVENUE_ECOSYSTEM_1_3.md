# REVENUE ECOSYSTEM 1.3 — o que mudou desde a 1.2

Data: 18/11/2026. Base: auditoria 1.2 do `main` @ 3538137. Este documento **não substitui** o `REVENUE_ECOSYSTEM_1_0.md`
nem a 1.2; registra só o que mudou e onde está. Nada foi publicado em produção, nenhum pagamento real foi feito e
nenhuma trava de dinheiro foi ligada.

**Onde estão as mudanças (aguardando revisão, fora do `main`):**

| Repositório | Branch | Commits |
|---|---|---|
| Polaris-backend-v2 | `correcoes-seguranca-margem-2026-11` | 064e5a6 · adb1f95 · 19ab150 · 717d16f · 578b658 (+ este documento) |
| Polaris-live-location | `organiza-studio-revenue-2026-11` | 31ef50a · 7f45dac · 25b4a54 · 9fcd159 · 00f3f2c · 2976cc8 · bb83098 |
| Polaris-live-location | `ccr-24545f95-086dq3` (19/11) | 27ec156 recorrência + e-mail · 2b97312 skill de vídeo · 7faf169 e 654ac77 vídeos da loja |

Como aplicar: `GUIA_DO_EXECUTOR.md`, nesta mesma pasta.

## 1. Resposta curta

- **Mudou, sim.** Dos 11 riscos da 1.2, 3 foram resolvidos na branch (margem do plano, kernel no site, testes
  desatualizados) e 1 foi encaminhado (telas do Studio e do Revenue Engine sem servidor → material de implantação
  testado). Os outros 7 continuam com o dono.
- **Classificação 1.3:** A 0 · B 11 · C 17 · D 2 · E 2 (32 itens). Única mudança de letra: **Autonomous Commerce
  E → C**. O resto melhorou dentro da mesma letra, porque a régua da 1.0 pede pagamento real comprovado para subir,
  e pagamento real comprovado **continua zero**.
- **Suíte do backend na branch:** 122 suítes, **122 passam**. Na 1.2: 120 suítes, 109 passavam.

## 2. Riscos da 1.2: situação agora

| Risco da 1.2 | Situação 1.3 | Onde |
|---|---|---|
| Plano vira saldo de uso avulso (margem) | **Resolvido na branch.** Pagamento de plano credita US$ 0; nome de plano desconhecido vai para revisão; avulso segue convertendo | 064e5a6 · `tests/conciliacao_mp_test.sh` 30 verificações |
| Kernel do Governed Executor no site | **Resolvido na branch.** Fora do pacote; teste do executor 21/21 | adb1f95 |
| 8 suítes desatualizadas | **Resolvido.** Cada uma acompanha a mudança intencional, sem perder verificação | 19ab150 |
| Telas do Studio e do Revenue Engine sem servidor | **Encaminhado.** Servidores trazidos para a branch; material de implantação testado do zero (instalador, systemd, nginx, verificador); entrada pelo Polaris aplicada | 31ef50a · 717d16f · 9fcd159 |
| Tela do Bank promete VISA, patrimônio auditado, saque Pix | Igual. Decisão do dono | — |
| IPTV com lista pública | Igual. Decisão do dono | — |
| Fotos de pessoas reais sem licença | Igual | — |
| Termos sem revisão jurídica registrada | Igual no Polaris. Revenue Engine ganhou rascunhos para o advogado | 00f3f2c |
| Front oficial diferente do hash | **Decidido (18/11):** o oficial é o `index.html` atual (commit 3538137), idêntico ao `index-integrado.html` compilado; README com o hash novo `3aa89618…`. O hash antigo era de 12/11, de antes de três commits intencionais | branch |
| Comentário do Blog sem moderação prévia | Igual | — |
| `POLARIS_PERMITIR_SIMULACAO` | Igual: manter desligada | — |

## 3. Novidades (o que passou a existir)

**Revenue Engine**
- Botão **"Desistir da contratação"** (CDC art. 49): 7 dias, devolução integral, sem alçada, um reembolso só por
  cobrança. 6 testes; navegador 15/15 (2976cc8).
- Reembolso parcial reduz a comissão na mesma proporção; renovação ajusta o preço da recorrência do cartão (7f45dac).
- Ponte com o Polaris Bank: débito atrás de `POLARIS_BANK_DINHEIRO_REAL`; estorno funciona com a trava desligada.
- **Recorrência do cartão de ponta a ponta (19/11, 27ec156):** o cliente cadastra o cartão em Planos
  (`POST /v1/cliente/assinatura/cartao`). Uma recorrência por assinatura, mesmo com dois cliques; cancelar ou reembolsar
  encerra a recorrência no Mercado Pago; o ciclo geral encerra as que ficaram para trás.
- **E-mail do arrependimento (27ec156):** confirmação do pedido e da conclusão do reembolso, por fila (`email_saida`)
  com novas tentativas. Variáveis `RV_EMAIL_SMTP_URL`, `RV_EMAIL_REMETENTE`, `RV_EMAIL_ATENDIMENTO`; sem elas o e-mail
  fica na fila e nada se perde.
- Suíte 84/84 (75 + 9 da recorrência e do e-mail).

**Visual Studio**
- Servidor na branch, 114/114 testes (campanha completa, vídeo, publicação com aprovação, isolamento por cliente).
- Entrada pelo Polaris (ficha assinada, conta infantil recusada).
- **Vídeo de lançamento produzido de verdade** pelo montador do Studio, sem chave de IA: 21 s, 1080p, 16:9 e 9:16,
  áudio em −13,8 LUFS, cerca de 50 s de render por formato.

**Comércio autônomo (Community · Growth fase 6)** — 578b658
- Prateleira única com o Mart: as duas lojas reservam com a mesma trava; o Mart desconta as reservas da Community na
  compra e na vitrine. Antes, a mesma unidade podia ser vendida duas vezes.
- Pagar o pedido com o saldo do Bank, atrás de `POLARIS_MART_DINHEIRO_REAL`. O reembolso devolve ao saldo.
- Telas: Comprar, Meus pedidos, Pedidos do admin; botão "Comprar" na vitrine e na busca.
- Testes no `run_all`: 58 + 35; navegador 13/13.

**Agentes**
- Os 11 agentes da Central têm executor e respondem. Tabela do `LEIA-AGENTES.md` corrigida (dizia que 7 eram
  "planejados").

## 4. Classificação 1.3

Mesmos critérios da ordem 1.0. "Branch" quer dizer que a melhora só vale depois que o executor juntar as branches.

| Produto | 1.2 | 1.3 | O que mudou |
|---|---|---|---|
| Polaris Original (planos) | B | B | Margem corrigida (branch) |
| Agentes inteligentes | C | C | 11 de 11 com executor; todos nascem pausados; faltam config e cron (seção 5) |
| Polaris Mart | C | C | Não vende mais a mesma unidade que a Community reservou (branch) |
| **Autonomous Commerce** | **E** | **C** | Era só documento; agora é o comércio da Community com telas, testes e pagamento atrás da trava (branch) |
| Ghost Commerce | E | E | — |
| Revenue Engine | B | B | Servidor na branch revisável, arrependimento, comissão, implantação testada; sem pagamento real |
| Community & Growth Network | C | C | Agora com suíte no `run_all`; missão de lançamento rodada (seção 5) |
| Visual Studio | C | C | Servidor na branch, 114/114, vídeo de lançamento real; falta subir o serviço e ligar ao Polaris |
| Governed Executor | C | C | Kernel fora do pacote na branch; volta a B quando a branch entrar no `main` |
| Demais 23 itens | — | igual à 1.2 | — |

**Total:** A 0 · B 11 · C 17 · D 2 · E 2.

## 5. Agentes, campanha e vídeo: estado verificado em 18/11/2026

Verificado no pacote do site montado a partir da branch, com o banco de teste. **Produção não foi vista** (sem acesso).

**Agentes da Central (11).** Cada um rodado uma vez com "Rodar agora", sem configuração:

| Agente | Resposta |
|---|---|
| E-mail, Rascunho no meu estilo, Arquivador | "Defina POLARIS_AGENTES_DONO" (e Gmail conectado) |
| WhatsApp | "Nenhuma mensagem nova" (precisa do webhook da Meta) |
| Briefing de agenda | "Defina POLARIS_AGENDA_ICS_URL" |
| Vigia de serviços | "4 sem integração" (`POLARIS_VIGIA_SERVICOS`) |
| Piloto do dia | Roda: resumo do dia, 1 seção sem fonte |
| Pós-reunião, Fechamento mensal | Rodam sobre o que estiver guardado |
| Radar de concorrentes | "Defina POLARIS_RADAR_CONCORRENTES" |
| Analisador de funil | "Cole a tabela de funil no painel" |

Para rodarem sozinhos: ativar no painel e criar o cron de 1 minuto (`LEIA-AGENTES.md`).

**Campanha.**
- **Growth Director, modelo "Lançar um produto do Mart", rodado de ponta a ponta:**
  - conferiu o produto;
  - pulou o que depende do Studio, com o motivo;
  - registrou o que falta ao radar e ao funil;
  - esperou aprovação humana;
  - **publicou sozinho na Community** "Novidade no Polaris Mart: Camiseta Polaris. Por US$ 12,50", com a vitrine.
- **Campanha completa do Studio** (plano, peças, teaser, aprovação, publicação, métricas): provada contra redes
  imitadas.
  - **Hoje:** publicar de verdade exige o Studio no ar e o app de cada rede (Meta, Google, TikTok, LinkedIn,
    Pinterest, X).
  - **Sem a chave da Anthropic:** o Estrategista fica indisponível e o calendário é montado por regra.

**Vídeo de lançamento.**
- **Já sai**, sem custo de IA: abertura com efeitos, cenas de foto e vídeo, legendas, trilha, encerramento com
  logotipo, nos formatos 16:9, 9:16 e 1:1.
- **Clipe gerado por IA (Veo) e voz paga (ElevenLabs/OpenAI):** prontos, mas desligados. Faltam a chave e o orçamento aprovado.
- **Vídeos da loja da Community (19/11)**, feitos fora do Studio com a skill Bang Motion, em
  `growth-network/lancamentos/` do Polaris-live-location:
  - 31 s, nos formatos 16:9 e 9:16;
  - uma versão com o urso mascote apresentando;
  - narração com voz sintética gratuita (Letícia-F123, RHVoice, CC BY-SA 4.0: exige crédito na legenda).
- **Trilha:** use trilha licenciada para redes (o Studio bloqueia trilha sem direito).

**Contraste dos temas (decidido em 18/11):** a medição real passa, 56 de 56 pares na AA. O teste esperava 4 usos do acento
como fundo e há 7, todos legítimos (botão principal, selo de pedido de plano, contador de não lidas, ponto de não lida e três
barras). A paleta não mudou; o teste passou a esperar 7 e ganhou a verificação que importa: texto sobre o acento só em
`T.onAccent` (provada: trocar a cor de um selo faz o teste falhar).

## 6. Achados novos

| Achado | Situação |
|---|---|
| Mart e Community vendiam a mesma unidade | Corrigido (578b658). Provado com a janela de corrida aberta à força: sem a trava, 2 unidades vendidas de 1 |
| Dois cliques em "pagar" podiam debitar duas vezes sem o `FOR UPDATE` | Coberto: com a janela aberta, sem a trava, US$ 30 saíram por um pedido de US$ 10; com ela, US$ 10 |
| Recorrência de cartão do Revenue Engine não é criada por nenhuma rota | **Resolvido (19/11, 27ec156):** rota, tela, encerramento e varredura; 9 testes |
| Botão vermelho cheio do Revenue Engine reprova contraste no tema escuro | Evitado no botão novo; o estilo continua lá, sem uso |
| Limite de 20 chamadas/min por pessoa no `polaris.php` | Observação: suficiente para uso normal da Community; só pesa em automação |
| Processos de teste que caem entre comandos nesta máquina | Irrelevante para produção; anotado porque derrubou a bancada uma vez |

## 7. O que não foi verificado

- O app no ar, o `config.php` de produção e se as migrações do Growth já existem no banco de produção.
- Envio real a qualquer rede social, Gmail, WhatsApp ou provedor de pagamento.
- Vídeo por IA e voz sintética com fornecedor real.
