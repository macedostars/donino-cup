# STARS POLARIS — AUDITORIA GLOBAL DE PRODUTOS, MONETIZAÇÃO E ESTRATÉGIA COMERCIAL
## REVENUE ECOSYSTEM 1.0 — INVENTÁRIO, RENTABILIZAÇÃO E PLANO DE VENDAS

- **Empresa Proprietária:** Macedo Stars
- **Produto Principal:** Ecossistema Stars Polaris (`v3.0`)
- **Responsável Executivo:** Sérgio Henrique Macedo
- **Escopo Completo (Partes 1, 2 e 3 — Documento Consolidado):**
  0. **Sumário Executivo — Respostas Diretas às 7 Perguntas da Ordem Executiva**
  1. **Seção 1 — Inventário Completo do Ecossistema Real (22 Módulos, 11 Agentes, Conectores e Roadmap)**
  2. **Seção 9 — Auditoria Real de Operação Financeira e Cobrança**
  3. **Seção 5 — Mapa de Prontidão Comercial (Classificação A, B, C, D e E)**
  4. **Seção 3 — Ficha Comercial Obrigatória de Cada Produto (14 Pontos Obrigatórios — Fichas 01 a 24)**
  5. **Seção 4 — Matriz de Monetização por Produto (16 Modelos Comerciais Avaliados)**
  6. **Seção 6 — Estratégia de Planos, Empacotamento e Análise de Margem Híbrida**
  7. **Seção 7 — Estratégia de Vendas e Jornada Ponta a Ponta do Funil**
  8. **Seção 8 — Ecossistema de Cross-Sell e Monetização Cruzada entre Módulos**
  9. **Seção 10 — Ranking de Oportunidades de Receita (3 Grupos de Prioridade)**
  10. **Seção 11 & 12 — Plano de Execução Comercial em 4 Etapas e Governança Executiva**
- **Metodologia e Restrições Aplicadas:** Auditoria **100% somente leitura** sobre o código-fonte real do repositório (`c:\Users\User\Downloads\Projeto driving`). Nenhum arquivo de código, banco, preço, chave ou teste foi alterado, e nenhuma cobrança real foi ativada. Todas as afirmações citam arquivos, linhas, funções, tabelas SQL, telas e suítes de teste reais.

---

## 0. Sumário Executivo — Respostas Diretas às 7 Perguntas da Ordem Executiva

### Pergunta 1 — O que existe de verdade no código hoje versus o que é apenas promessa visual?
- **Evidência verificável:** O repositório possui **22 produtos/módulos funcionais** (`121` arquivos PHP com `0` erros de sintaxe, validados por `119` suítes em `tests/`), **11 agentes com executor real implementado** (`const AGENTES_COM_EXECUTOR` em [polaris.php](file:///c:/Users/User/Downloads/Projeto%20driving/polaris.php#L10379)), **43 guias interativos + acervo público** (`guias/*.html`, `acervo-publico.json`), **Kernel Governed Executor em MariaDB** ([governed-executor/php/Gateway.php](file:///c:/Users/User/Downloads/Projeto%20driving/governed-executor/php/Gateway.php)) e **funil de vendas/checkout Mercado Pago completo** ([landing.html](file:///c:/Users/User/Downloads/Projeto%20driving/landing.html), [planos.html](file:///c:/Users/User/Downloads/Projeto%20driving/planos.html), [checkout_self_service.php](file:///c:/Users/User/Downloads/Projeto%20driving/checkout_self_service.php), [conectores.php](file:///c:/Users/User/Downloads/Projeto%20driving/conectores.php)).
- **O que é externo ou futuro:** Em [polaris-portal.js](file:///c:/Users/User/Downloads/Projeto%20driving/polaris-portal.js#L48-L57), 4 itens são apenas cartões de roadmap futuro (**Classe E**: `Tender Intelligence`, `Polaris Music`, `Demanda Produzida`, `Máquinas Programadas`) e 4 itens dependem de servidores externos fora deste repositório (**Classe D**: `Stars Polaris Studio`, `Live Location Node`, `Servidor 3D de Jogos`, `VMS Stars-Polaris Câmeras`).

### Pergunta 2 — Quais produtos podem gerar receita IMEDIATAMENTE (inclusive sem depender de novas APIs pagas)?
- **Evidência verificável:** Existem **8 produtos Classe A** prontos para faturar imediatamente com **custo variável de API igual a R$ 0,00**:
  1. **Polaris Security (Vistoria CFTV 57 itens + Mapa Isométrico `previsto` × `final`)** ([polaris.php](file:///c:/Users/User/Downloads/Projeto%20driving/polaris.php#L1595-L1976)) — venda imediata de projetos, laudos LGPD e licenças para integradores;
  2. **Polaris Mart — Vitrine de Afiliados & Banners Contextuais** ([polaris.php](file:///c:/Users/User/Downloads/Projeto%20driving/polaris.php#L2560-L2568), [AffiliateMasterService.php](file:///c:/Users/User/Downloads/Projeto%20driving/mart/AffiliateMasterService.php), [ContextualInjectorService.php](file:///c:/Users/User/Downloads/Projeto%20driving/mart/ContextualInjectorService.php)) — comissões Hotmart, Kiwify, Eduzz, Monetizze e WooCommerce sem precisar ligar `POLARIS_MART_DINHEIRO_REAL`;
  3. **Suite de 8 Agentes Determinísticos + Livro Financeiro & Fechamento Mensal** ([polaris.php](file:///c:/Users/User/Downloads/Projeto%20driving/polaris.php#L10379-L12260)) — automação de comprovantes PDF, controle de pagamento por peça, fechamento mensal, análise de funil e radar de concorrentes (zero consumo de LLM);
  4. **Academia de 43 Guias Técnicos + Acervo de Sobrevivência/Defesa Civil** (`guias/*.html`, `acervo-publico.json`);
  5. **Stars Polaris Community + Growth Intelligence (Captura de Leads LGPD `cg_interesse`)** ([community/index.html](file:///c:/Users/User/Downloads/Projeto%20driving/community/index.html), [growth/inteligencia.php](file:///c:/Users/User/Downloads/Projeto%20driving/growth/inteligencia.php));
  6. **Polaris Blog (`/blog/`)** ([blog/index.html](file:///c:/Users/User/Downloads/Projeto%20driving/blog/index.html)) — atração orgânica SEO + publiposts/reviews afiliados;
  7. **Radar Stars Polaris (`/radar/`)** ([radar/index.html](file:///c:/Users/User/Downloads/Projeto%20driving/radar/index.html)) — utilidade diária + recomendações comerciais por clima (`radar_clima`);
  8. **Funil Self-Service (`planos.html` + `checkout_self_service.php` + códigos de convite `criar_codigo_convite`)**.

### Pergunta 3 — Como o dinheiro entra de verdade hoje e o que está travado por segurança?
- **Entrada real ativa:** O dinheiro real entra via **Mercado Pago** (Checkout Pro e Pix API `/v1/payments`) em [checkout_self_service.php](file:///c:/Users/User/Downloads/Projeto%20driving/checkout_self_service.php) e [conectores.php](file:///c:/Users/User/Downloads/Projeto%20driving/conectores.php#L1466-L1600), validado por assinatura HMAC (`X-Signature`), consulta ativa na API do Mercado Pago, trava de idempotência `LOCK_EX` (`mp-pagamentos-processados.json`), livro-caixa selado por SHA-256 (`extrato.jsonl`), reserva automática de **30% para o Fundo de Infra (`FUNDO_INFRA_PERCENTUAL`)** e rede de segurança via cron (`ferramentas/conciliar-mercadopago.php`).
- **Travas desligadas por padrão:**
  - `POLARIS_MART_DINHEIRO_REAL = false` ([polaris.php](file:///c:/Users/User/Downloads/Projeto%20driving/polaris.php#L97)): bloqueia compra de produtos próprios com saldo da carteira até decisão executiva;
  - `POLARIS_BANK_DINHEIRO_REAL = false` ([polaris.php](file:///c:/Users/User/Downloads/Projeto%20driving/polaris.php#L101)): bloqueia resgate de pontos (`rewards_resgatar`), saque Pix (`pix_saque`) e transferência de `PLC`;
  - `POLARIS_BANK_PIX_ATIVO = false` ([bank/BankController.php](file:///c:/Users/User/Downloads/Projeto%20driving/bank/BankController.php#L106)): mantém desligado o BRCode estático sem conciliação do `BankController` (toda cobrança Pix real deve usar `conectores.php`).

### Pergunta 4 — Os preços e limites atuais dão lucro ou prejuízo? Qual é o ponto de atenção financeiro?
- **No uso típico modelado (`$PLANOS_CUSTO_TIPICO_BRL` em [polaris.php](file:///c:/Users/User/Downloads/Projeto%20driving/polaris.php#L424-L438)):** Os 3 planos pagos operam com **~68% de margem bruta** (`3,0x` o custo típico: Pro cobra `R$ 39,90` p/ custo típico `R$ 12,75`; Plus cobra `R$ 84,90` p/ custo `R$ 28,05`; Premium cobra `R$ 139,90` p/ custo `R$ 45,90`), e as recargas avulsas (`$PACOTES_SALDO_EXTRA` em [estado.php](file:///c:/Users/User/Downloads/Projeto%20driving/estado.php#L308-L313)) operam com **63,2% a 66,7% de margem bruta**.
- **Dois pontos críticos identificados na auditoria (Seções 6 e 9):**
  1. **Crédito cumulativo no webhook de planos ([conectores.php](file:///c:/Users/User/Downloads/Projeto%20driving/conectores.php#L1570-L1587)):** Hoje, ao aprovar o pagamento de um plano (`Pro/Plus/Premium`), o webhook libera o plano **E também credita 100% do valor pago convertido em USD (`R$ / 5,10`) em `saldos-extra.json`**. Se `POLARIS_MART_DINHEIRO_REAL` for ligado sem separar saldo de assinatura de saldo de recarga, o assinante poderá usar o próprio valor da mensalidade para comprar mercadorias no Mart.
  2. **Ausência de expiração automática de 30 dias em `planos-usuarios.json` ([polaris.php](file:///c:/Users/User/Downloads/Projeto%20driving/polaris.php#L521-L545)):** O checkout cria pagamento único (`/checkout/preferences`) e grava o plano sem data de vencimento (`expira_em`). Enquanto o plano não expirar após 30 dias, o usuário continua com direito à franquia mensal (`limite_mes`) nos meses seguintes sem pagar nova mensalidade.

### Pergunta 5 — Como se comparam os planos do código atual com a tabela histórica da Macedo Stars?
- **Código atual (`polaris.php:407-428`):** `Free (R$ 0)` | `Pro (R$ 39,90)` | `Plus (R$ 84,90)` | `Premium (R$ 139,90)`.
- **Referência histórica/comercial:** `Free (R$ 0)` | `Start (R$ 49,90)` | `Pro (R$ 99,90)` | `Business (R$ 199,90)` | `Enterprise (Sob consulta)`.
- **Diagnóstico (Seção 6):** A tabela atual do código é excelente para **conversão B2C de entrada**, enquanto os tiers **Business (`R$ 199,90` a `R$ 497/mês`)** e **Enterprise (`R$ 997+/mês + Setup`)** devem ser posicionados como **camada B2B comercializada via Link Mercado Pago / Contrato**, entregando os módulos empresariais já prontos no código (`Polaris Security CFTV`, `Suite de 11 Agentes`, `Livro Financeiro`, `Governed Executor` e `Acessos Admin Departamentais`).

### Pergunta 6 — Como os módulos se ajudam a vender uns aos outros (Cross-Sell)?
- O código já possui **pontes nativas de cross-sell** implementadas (detalhadas na Seção 8):
  - `Blog` (público) → atrai tráfego SEO → converte em `/planos.html` e em links afiliados;
  - `Polaris Play`, `Radar` e `Chamadas` → injetam ofertas contextuais do `Polaris Mart` em tempo real via `ContextualInjectorService` (`play_banners`, `radar_clima`, `calls_sugestoes`);
  - `Community` → posts do tipo `'vitrine'` capturam leads com consentimento LGPD (`cg_interesse`) e abrem pedidos no `Autonomous Commerce` (`cg_pedido_criar`);
  - `Polaris Club` → dá frete grátis e cashback multiplicado (`1,5x` a `3,0x`) no `Mart` para quem faz upgrade de plano;
  - `Aviso de 70% de Teto` (`AVISO_TETO_PERCENTUAL`) no Chat IA → empurra para recarga instantânea Pix (`$PACOTES_SALDO_EXTRA`) ou upgrade do `Pro` para o `Plus` (que libera Vídeo e Conectores Pessoais).

### Pergunta 7 — Por onde começar na prática amanhã de manhã?
- Executar as **4 Etapas do Plano Comercial (Seção 11)**:
  - **Etapa 1 (Dias 1–7 — Caixa Rápido & Custo Zero de API):** Vender projetos/vistorias com `Polaris Security (CFTV)`, abastecer o `Polaris Mart` com produtos afiliados (`tipo = 'afiliado'`), publicar artigos no `Polaris Blog` e comercializar implantações B2B do `Livro Financeiro + 8 Agentes Determinísticos`.
  - **Etapa 2 (Dias 8–21 — Escala Self-Service B2C):** Rotacionar e inserir chaves de produção (`Mercado Pago`, `Anthropic`, `OpenAI`, `Gemini`) no `polaris-secrets/config.php`, ativar o cron de conciliação (`conciliar-mercadopago.php`) e abrir tráfego para `/landing.html` e `/planos.html`.
  - **Etapa 3 (Dias 22–45 — Ativação do Mart Interno, Play e Community):** Ajustar a regra de saldo cumulativo de planos antes de ligar `POLARIS_MART_DINHEIRO_REAL = true`, subir os vídeos `.mp4` dos 43 guias e ativar criadores/vitrines na `Community`.
  - **Etapa 4 (Dias 46–90 — Escala B2B, Governed Executor & Recorrência Automática):** Comercializar pacotes Enterprise com `Governed Executor` (Bling/WooCommerce/Z-API), adicionar controle de vencimento de 30 dias em `planos-usuarios.json` e publicar os satélites externos homologados.

---

## 1. Inventário Completo do Ecossistema Real

Abaixo está o mapeamento exaustivo de **todos os 23 produtos, módulos, motores, agentes, ferramentas e APIs** encontrados no código-fonte, divididos entre **(1.1) Produtos e Módulos do Ecossistema**, **(1.2) Catálogo dos 11 Agentes Autônomos e Sob Demanda**, **(1.3) Conectores Pessoais, Empresariais e Governed Executor** e **(1.4) Produtos Declarados como `"Em Breve"` / `"Em Homologação"` no Portal 3D**.

---

### 1.1 Produtos e Módulos do Ecossistema (Código Real no Repositório)

| # | Produto / Módulo | Camada / Arquivos Principais | Telas e Interfaces Reais | Persistência (JSON / SQL) | Ações / Endpoints Reais e Testes | Estado Técnico Real |
| :--- | :--- | :--- | :--- | :--- | :--- | :--- |
| **01** | **Polaris Original / Home & Portal Espacial 3D** | [index.html](file:///c:/Users/User/Downloads/Projeto%20driving/index.html), [index-depois.html](file:///c:/Users/User/Downloads/Projeto%20driving/index-depois.html), [index-integrado.html](file:///c:/Users/User/Downloads/Projeto%20driving/index-integrado.html), [polaris-portal.js](file:///c:/Users/User/Downloads/Projeto%20driving/polaris-portal.js#L1-L603), [polaris-telas.js](file:///c:/Users/User/Downloads/Projeto%20driving/polaris-telas.js#L1-L891), [polaris-carrossel.js](file:///c:/Users/User/Downloads/Projeto%20driving/polaris-carrossel.js), [landing.html](file:///c:/Users/User/Downloads/Projeto%20driving/landing.html) | `LoginGate`, `Portal Espacial 3D` (Globo WebGL NASA + anel de 20 módulos), `PolarisTelas` (22 formulários interativos), `Painel`, `MeuPerfilView`, `SobreMimView`, `VersiculoDoDia` | `polaris-secrets/perfis-publicos.json`, `sobre-mim.enc`, `versiculo-do-dia.json`, `notificacoes.json`, `ultima-atividade.json`, `avatares/` | `usuarios`, `versao`, `ver_quem_esta_online`, `meu_resumo_atividade`, `ver_notificacoes`, `marcar_notificacao_lida`, `salvar_meu_perfil`, `ver_perfis`, `salvar_sobre_mim`, `ver_sobre_mim`, `versiculo_do_dia`. Testes: [painel_glass_test.sh](file:///c:/Users/User/Downloads/Projeto%20driving/tests/painel_glass_test.sh), [versao_build_test.sh](file:///c:/Users/User/Downloads/Projeto%20driving/tests/versao_build_test.sh) | **100% Operacional.** Versiculo do dia usa banco próprio de 30 devocionais ACF ([polaris.php](file:///c:/Users/User/Downloads/Projeto%20driving/polaris.php#L6199-L6254)) sem depender de API externa. |
| **02** | **Polaris AI (Chat Multimodal, Memória, Visão, Documentos, Imagem e Vídeo)** | [polaris.php](file:///c:/Users/User/Downloads/Projeto%20driving/polaris.php#L6436-L6560), [polaris.php](file:///c:/Users/User/Downloads/Projeto%20driving/polaris.php#L8412-L8600), [polaris.php](file:///c:/Users/User/Downloads/Projeto%20driving/polaris.php#L13700-L14300), [api/core/router.php](file:///c:/Users/User/Downloads/Projeto%20driving/api/core/router.php) | Chat Principal React (`index.html`), Histórico por Tópico, Lixeira 30 dias, Gerador de Imagens (`DALL-E 3`), Gerador de Vídeos (`Veo 3.1`), Biblioteca Pessoal (`20 MB`/arq) | `memory-{slug}.enc` (AES-256 + HMAC), `cost.json`, `midias.json`, `videos.json`, `livros.json`, `arquivos-pessoais/{slug}/`; MySQL: `conversas`, `mensagens`, `task_tracking` ([schema.sql](file:///c:/Users/User/Downloads/Projeto%20driving/schema.sql#L1-L58)) | Chat principal (Anthropic Claude + fallback OpenAI GPT / Google Gemini + observabilidade Portkey), `historico`, `historico_conversas`, `ver_conversa`, `gerar_imagem`, `gerar_video`, `status_video`, `solicitar_livro`, `upload_arquivo_pessoal`. Testes: [insumo_ia_test.sh](file:///c:/Users/User/Downloads/Projeto%20driving/tests/insumo_ia_test.sh), [historico_privacidade_test.sh](file:///c:/Users/User/Downloads/Projeto%20driving/tests/historico_privacidade_test.sh) | **Operacional com chaves de API.** Possui classificação inteligente de falha de insumo (`polaris_classificar_falha_ia()`, [polaris.php](file:///c:/Users/User/Downloads/Projeto%20driving/polaris.php#L6488-L6541)) e fallback entre provedores. |
| **03** | **Polaris Voz (TTS ElevenLabs + Fallback Nativo + Pipeline Local)** | [polaris.php](file:///c:/Users/User/Downloads/Projeto%20driving/polaris.php#L8171-L8369), [voice_pipeline.py](file:///c:/Users/User/Downloads/Projeto%20driving/voice_pipeline.py#L1-L195) | Botão de voz no Chat, seletor de vozes (`lairjose`, `yuri`, `adriano`) e modelos (`flash`, `turbo`, `multilingue`), formulário `gerar_voz` em `polaris-telas.js` | `polaris-secrets/voz-cache/*.mp3` (cache MD5 de 17 frases fixas do sistema, custo zero em repetição), `cost.json` (provedor `'elevenlabs_voz'`) | `gerar_voz` ([polaris.php](file:///c:/Users/User/Downloads/Projeto%20driving/polaris.php#L8171)). Quando `ELEVENLABS_API_KEY` ou `ELEVENLABS_VOICE_ID_*` não estão configurados, retorna HTTP `503 voz_premium_nao_configurada` e o frontend usa `window.speechSynthesis` gratuitamente | **Híbrido Funcional.** Voz nativa do navegador funciona com custo zero; voz neural requer `ELEVENLABS_API_KEY` + IDs de voz no `config.php`. `voice_pipeline.py` (Faster-Whisper + Piper) é script Python local avulso. |
| **04** | **Polaris Security / Central de Monitoramento CFTV & Vistoria Técnica** | [polaris.php](file:///c:/Users/User/Downloads/Projeto%20driving/polaris.php#L1595-L2035) | Aba `Central de Monitoramento` (menu `Negócio` / cartão `Polaris Security` no Portal 3D): Checklist de 9 seções (57 itens), Editor de **Mapa Isométrico de Câmeras** (`previsto` × `final`, até 60 câmeras e 80 paredes) e botão de sincronização VMS | `polaris-secrets/monitoramento-status.json`, `monitoramento-mapa.json`, `stars-polaris-token.json` | `monitoramento_status`, `monitoramento_marcar`, `monitoramento_mapa_ler`, `monitoramento_mapa_salvar` (marca itens `1.8` e `8.1` automaticamente ao desenhar), `monitoramento_sincronizar` (consulta `/cameras` e `/recordings` no VMS externo `STARS_POLARIS_API_URL`). Teste: [mapa_isometrico_test.sh](file:///c:/Users/User/Downloads/Projeto%20driving/tests/mapa_isometrico_test.sh) | **Pronto para Uso Comercial (Consultoria/Implantação CFTV).** O checklist de 9 seções + Mapa Isométrico funcionam **100% sem API paga externa**; a sincronização automática com NVR/VMS (`STARS_POLARIS_API_URL`) é opcional. |
| **05** | **Polaris Live / Location & Mapa Global OSM** | [polaris.php](file:///c:/Users/User/Downloads/Projeto%20driving/polaris.php#L2972-L3051), [polaris.php](file:///c:/Users/User/Downloads/Projeto%20driving/polaris.php#L7350-L7425), [mapas/get_vias.php](file:///c:/Users/User/Downloads/Projeto%20driving/mapas/get_vias.php#L1-L162) | `MapaLocalizacoes` (Admin/Responsável legal), `PolarisGlobalMapView` (Leaflet + OpenStreetMap + Overpass API via `mapas/get_vias.php`), atalho para satélite `Live Location` | `polaris-secrets/localizacoes.json`, cache Overpass em `sys_get_temp_dir()/polaris_osm_cache` | `atualizar_localizacao`, `ver_localizacoes` (com regra LGPD art. 14: posição de criança só visível para o responsável ou Master), `live_location_disponivel`, `live_location_verificar_acesso`, `GET mapas/get_vias.php?bbox=...`. Teste: [protecao_infantil_test.sh](file:///c:/Users/User/Downloads/Projeto%20driving/tests/protecao_infantil_test.sh) | **Operacional no Core PHP/OSM.** O rastreamento nativo (`atualizar_localizacao`/`ver_localizacoes`) e o mapa viário (`mapas/get_vias.php`) funcionam hoje; o microsserviço Node externo de streaming WebSocket (`POLARIS_LIVE_LOCATION_URL`) reside fora deste repositório. |
| **06** | **Polaris Bank — Carteira USD, Extrato Selado SHA-256, Ledger BRL & Polaris Coin (PLC)** | [estado.php](file:///c:/Users/User/Downloads/Projeto%20driving/estado.php#L271-L741), [polaris.php](file:///c:/Users/User/Downloads/Projeto%20driving/polaris.php#L2410-L2958), [bank/BankController.php](file:///c:/Users/User/Downloads/Projeto%20driving/bank/BankController.php#L1-L610), [bank/LedgerService.php](file:///c:/Users/User/Downloads/Projeto%20driving/bank/LedgerService.php), [bank/RewardEngine.php](file:///c:/Users/User/Downloads/Projeto%20driving/bank/RewardEngine.php), [bank/crypto/WalletService.php](file:///c:/Users/User/Downloads/Projeto%20driving/bank/crypto/WalletService.php), [bank/crypto/PolarisCoinLedger.php](file:///c:/Users/User/Downloads/Projeto%20driving/bank/crypto/PolarisCoinLedger.php) | `Saldo → Meu plano / Recarga`, `Extrato Bancário`, `PolarisBankHubView` (`index.html`), formulários de Pix/Transferência/Resgate em `polaris-telas.js` | **Arquivos:** `saldos-extra.json` (USD), `extrato.jsonl` (cadeia de hashes SHA-256 imutável), `pontos-usuarios.json`, `codigos-indicacao.json`, `indicacoes.json`, `polaris-wallets.json` (`private_key` cifrada), `polaris-coin-ledger.json`. **MySQL (`sql_polaris_bank/`):** `polaris_wallets`, `polaris_ledger_accounts`, `polaris_ledger_journals`, `polaris_ledger_entries`, `polaris_withdrawals` | **Monólito:** `meu_saldo_extra`, `meu_extrato`, `comprar_saldo_extra`, `rewards_saldo`, `rewards_resgatar`, `rewards_gerar_codigo_indicacao`, `rewards_creditar_cashback`, `rewards_marcar_indicacao_convertida`. **OOP (`BankController`):** `carteira`, `pix_deposito`, `pix_saque`, `pix_liquidar`, `transferir`, `painel_roi`, `radar_stars_polaris`. Testes: [extrato_test.sh](file:///c:/Users/User/Downloads/Projeto%20driving/tests/extrato_test.sh), [saldo_extra_test.sh](file:///c:/Users/User/Downloads/Projeto%20driving/tests/saldo_extra_test.sh), [bank_ledger_test.sh](file:///c:/Users/User/Downloads/Projeto%20driving/tests/bank_ledger_test.sh), [plc_test.sh](file:///c:/Users/User/Downloads/Projeto%20driving/tests/plc_test.sh) | **Dupla Arquitetura Real:** (a) **Carteira USD + Extrato JSONL + Recarga Mercado Pago** está **100% pronta e ativa** para consumo de IA e compras no Mart; (b) **Saque Pix, Depósito BRCode estático e Transferência PLC** estão **travados por segurança** (`POLARIS_BANK_DINHEIRO_REAL = false`, `POLARIS_BANK_PIX_ATIVO = false`, `NullPayoutGateway`). |
| **07** | **Polaris Mart (Marketplace Próprio + Vitrine Afiliados + Extensão Dropshipping)** | [polaris.php](file:///c:/Users/User/Downloads/Projeto%20driving/polaris.php#L2453-L2740), [mart/MartController.php](file:///c:/Users/User/Downloads/Projeto%20driving/mart/MartController.php#L1-L80), [mart/CatalogService.php](file:///c:/Users/User/Downloads/Projeto%20driving/mart/CatalogService.php), [mart/AffiliateMasterService.php](file:///c:/Users/User/Downloads/Projeto%20driving/mart/AffiliateMasterService.php), [mart/ContextualInjectorService.php](file:///c:/Users/User/Downloads/Projeto%20driving/mart/ContextualInjectorService.php), [growth/mart_ext.php](file:///c:/Users/User/Downloads/Projeto%20driving/growth/mart_ext.php#L1-L189) | `MartView` / `PolarisMartHubView` (`index.html`), gestão de produtos pelo Admin, vitrines com galerias/variações na Community | `polaris-secrets/produtos.json`, `pedidos.json`, `growth-mart-extensao.json`; MySQL: `polaris_mart_products`, `polaris_mart_orders` | `mart_catalogo`, `mart_comprar`, `mart_meus_pedidos`, `mart_salvar_produto` (Admin), `cg_mart_ext_salvar`, `cg_mart_ext_ver`, `vitrine`, `play_banners`, `radar_clima`, `calls_sugestoes`. Testes: [mart_test.sh](file:///c:/Users/User/Downloads/Projeto%20driving/tests/mart_test.sh), [mart_afiliado_test.sh](file:///c:/Users/User/Downloads/Projeto%20driving/tests/mart_afiliado_test.sh), [mart_trava_test.sh](file:///c:/Users/User/Downloads/Projeto%20driving/tests/mart_trava_test.sh) | **Pronto no Código (com trava explícita).** Produtos `'afiliado'` redirecionam para link externo `https://` imediatamente (sem precisar da trava). Produtos `'interno'` comprados com saldo USD funcionam com reserva atômica, idempotência e estorno automático assim que `POLARIS_MART_DINHEIRO_REAL = true`. |
| **08** | **Polaris Club (Programa de Benefícios por Tier)** | [api/club/beneficios.php](file:///c:/Users/User/Downloads/Projeto%20driving/api/club/beneficios.php#L1-L126), [schema.sql](file:///c:/Users/User/Downloads/Projeto%20driving/schema.sql#L105-L135), [polaris.php](file:///c:/Users/User/Downloads/Projeto%20driving/polaris.php#L2657-L2686) | Banner de benefícios dentro do `MartView` (`index.html`) e retorno automático nos recibos de compra do Mart | Tabela MySQL `polaris_club_beneficios` (`free`: sem frete grátis, cashback `1.00x`; `pro`: frete grátis acima de `US$ 20`, cashback `1.50x`; `plus`: acima de `US$ 10`, cashback `2.00x`; `premium`: frete grátis sempre `US$ 0`, cashback `3.00x`) | `polaris_club_beneficios_de()`, `polaris_club_tem_frete_gratis()`, `polaris_club_cashback_usd()`. Teste: [club_beneficios_test.sh](file:///c:/Users/User/Downloads/Projeto%20driving/tests/club_beneficios_test.sh) | **100% Operacional.** Degrada com segurança (*fail-open* para benefício zero) se o MySQL estiver indisponível, nunca derrubando a loja. |
| **09** | **Stars Polaris Community (Rede Social Nativa + Grupos + Páginas + Chat Privado)** | [polaris.php](file:///c:/Users/User/Downloads/Projeto%20driving/polaris.php#L9450-L10360), [community/index.html](file:///c:/Users/User/Downloads/Projeto%20driving/community/index.html), [community/community.js](file:///c:/Users/User/Downloads/Projeto%20driving/community/community.js), [growth/core.php](file:///c:/Users/User/Downloads/Projeto%20driving/growth/core.php) | App Web dedicado em `/community/` + aba `Rede Social` e `Chat Privado` dentro do `index.html`, mais painel `Moderação` na Central Master | Tabelas MySQL (`schema.sql` + `growth/migracoes/001..008`): `amizades`, `publicacoes`, `curtidas`, `comentarios`, `mensagens_privadas`, `bloqueios`, `denuncias`, `cg_paginas`, `cg_pagina_membros`, `cg_grupos`, `cg_grupo_membros`, `cg_conteudos`, `cg_reacoes`, `cg_comentarios`, `cg_seguidores`, `cg_denuncias`, `cg_notificacoes` | Rede clássica (`publicacao_criar`, `feed_listar`, `chat_privado_enviar`, `chat_privado_consumir_midia`, `moderacao_listar`, `moderacao_decidir`) + Growth (`cg_feed`, `cg_publicar`, `cg_pagina_criar`, `cg_grupo_criar`, `cg_reagir`, `cg_comentar`, `cg_denunciar`, `cg_moderar`). Testes: [rede_social_test.sh](file:///c:/Users/User/Downloads/Projeto%20driving/tests/rede_social_test.sh), [moderacao_test.sh](file:///c:/Users/User/Downloads/Projeto%20driving/tests/moderacao_test.sh) | **100% Operacional (requer MySQL ativo).** Inclui mídia de visualização única no chat privado, validação real de bytes MIME e bloqueio integral para menores de 18 anos. |
| **10** | **Ghost Commerce / Growth Network (Intelligence, Director, Social Distribution & Creators)** | [growth/roteador.php](file:///c:/Users/User/Downloads/Projeto%20driving/growth/roteador.php), [growth/inteligencia.php](file:///c:/Users/User/Downloads/Projeto%20driving/growth/inteligencia.php), [growth/diretor.php](file:///c:/Users/User/Downloads/Projeto%20driving/growth/diretor.php), [growth/distribuicao.php](file:///c:/Users/User/Downloads/Projeto%20driving/growth/distribuicao.php), [growth/creators.php](file:///c:/Users/User/Downloads/Projeto%20driving/growth/creators.php), [growth/comando.php](file:///c:/Users/User/Downloads/Projeto%20driving/growth/comando.php) | Abas `Campanhas`, `Leads`, `Director`, `Distribuição`, `Criadores` e `Comando` em [community/index.html](file:///c:/Users/User/Downloads/Projeto%20driving/community/index.html) | Tabelas MySQL (`growth/migracoes/002..007`): `cg_campanhas`, `cg_leads`, `cg_diretor_missoes`, `cg_diretor_etapas`, `cg_distribuicoes`, `cg_criadores`, `cg_assinaturas_criador`, `cg_gorjetas` | `cg_interesse` (captura de lead com consentimento LGPD), `cg_leads_listar`, `cg_tendencias`, `cgd_missao_criar` (orquestra agentes reais em 7 etapas), `cg_distribuir`, `cg_criador_ativar`, `cg_assinatura_criar`, `cg_assinatura_confirmar`, `cg_gorjeta_enviar`, `cg_gorjeta_confirmar`, `cg_ganhos`, `cg_comando_resumo` | **Operacional no Banco MySQL com Confirmação Financeira Manual.** Assinaturas de criadores (`US$ 1,00` a `US$ 99,99`) e gorjetas (`US$ 1,00` a `US$ 500,00`) nascem `aguardando_pagamento` e exigem confirmação de Admin (`cg_assinatura_confirmar` / `cg_gorjeta_confirmar`). A distribuição externa (`cg_distribuir`) depende do serviço externo `POLARIS_VISUAL_STUDIO_URL`. |
| **11** | **Autonomous Commerce (Pedidos da Community & Reserva Concorrente de Estoque)** | [growth/comercio.php](file:///c:/Users/User/Downloads/Projeto%20driving/growth/comercio.php#L1-L250), [growth/mart_ext.php](file:///c:/Users/User/Downloads/Projeto%20driving/growth/mart_ext.php#L1-L189), [growth/migracoes/005_autonomous_commerce.sql](file:///c:/Users/User/Downloads/Projeto%20driving/growth/migracoes/005_autonomous_commerce.sql) | Vitrine e Checkout de Pedidos dentro de `/community/` (`community/community.js`), distinto do cartão `"Autonomous Commerce (Em construção)"` do Portal 3D | Tabelas MySQL: `cg_pedidos`, `cg_estoque_trava` + arquivo `growth-mart-extensao.json` | `cg_pedido_criar` (trava `SELECT ... FOR UPDATE` + retry anti-deadlock `40001`), `cg_pedidos_listar`, `cg_pedido_ver`, `cg_pedido_cancelar`, `cg_pedido_confirmar_pagamento` (exige Admin + `POLARIS_MART_DINHEIRO_REAL === true`), `cg_pedido_enviar`, `cg_pedido_concluir`, `cg_pedido_reembolsar`, `cg_estoque_livre` | **Operacional com Liquidação Manual por Admin.** Não debita cartão nem saldo automaticamente no ato do pedido: reserva o estoque no MySQL e aguarda `cg_pedido_confirmar_pagamento` pelo Admin com referência do pagamento. |
| **12** | **Revenue Engine (Apuração de Comissões + Outbox de Eventos Assinados HMAC)** | [growth/receita.php](file:///c:/Users/User/Downloads/Projeto%20driving/growth/receita.php#L1-L63), [growth/eventos.php](file:///c:/Users/User/Downloads/Projeto%20driving/growth/eventos.php#L1-L131), [growth/migracoes/007_revenue_integration.sql](file:///c:/Users/User/Downloads/Projeto%20driving/growth/migracoes/007_revenue_integration.sql) | Aba `Comando / Receita` em `/community/`; no Portal 3D (`polaris-portal.js:50`) o aplicativo standalone externo (`127.0.0.1:8720`) está listado como `"Em homologação"` (bundle órfão `revenue/` foi removido no Lote 4) | Tabelas MySQL: `cg_receita`, `cg_eventos`, `cg_assinantes`, `cg_entregas` | `cg_receita_apurar()`, `cg_receita_estornar()`, `cg_receita_do_favorecido()`, `cg_assinante_salvar`, `cg_entregar` / `cg_entregar_pendentes()` (envia webhooks `X-Polaris-Assinatura` com backoff exponencial até 8 tentativas) | **Motor Contábil Interno Operacional; Serviço Externo em Homologação.** Apura comissões (`12%` Mart parceiro, `10%` assinatura criador, `10%` gorjeta; `0%` em venda própria da plataforma) no MySQL, mas não executa split bancário automático. |
| **13** | **Polaris Blog (Portal Público de Conteúdo + Painel Editorial Admin)** | [polaris.php](file:///c:/Users/User/Downloads/Projeto%20driving/polaris.php#L6565-L6865), [blog/index.html](file:///c:/Users/User/Downloads/Projeto%20driving/blog/index.html), [blog/blog.html](file:///c:/Users/User/Downloads/Projeto%20driving/blog/blog.html), [blog/blog-admin.html](file:///c:/Users/User/Downloads/Projeto%20driving/blog/blog-admin.html) | Portal público `/blog/` (leitura aberta sem login + comentários moderados) e editor administrativo `/blog/blog-admin.html` + aba Blog no `index.html` | `polaris-secrets/blog-posts.json`, `blog-comentarios.json`, `tentativas-blog-publico.json` | Públicas (sem token, com rate-limit por IP): `blog_listar_publico`, `blog_post_publico`, `blog_comentar_publico`. Autenticadas/Admin: `blog_listar`, `blog_criar`, `blog_editar`, `blog_excluir`, `blog_comentarios_pendentes`, `blog_moderar_comentario`. Teste: [blog_test.sh](file:///c:/Users/User/Downloads/Projeto%20driving/tests/blog_test.sh) | **100% Pronto para Produção (Topo de Funil / SEO / Aquisição Orgânica).** Sanitização anti-XSS no servidor (`polaris_blog_sanitizar_html()`) e no cliente, sem depender de nenhuma API paga nem de banco SQL. |
| **14** | **Stars Polaris Studio (Integração Externa de Design & Distribuição Social)** | [growth/distribuicao.php](file:///c:/Users/User/Downloads/Projeto%20driving/growth/distribuicao.php#L19-L51), [growth/diretor.php](file:///c:/Users/User/Downloads/Projeto%20driving/growth/diretor.php#L79-L80), [polaris-portal.js](file:///c:/Users/User/Downloads/Projeto%20driving/polaris-portal.js#L49) | Cartão `"Stars Polaris Studio — Em homologação"` no Portal 3D (`polaris-portal.js:49`) | Chamadas HTTP assinadas (`X-Polaris-Assinatura`) para `POLARIS_VISUAL_STUDIO_URL` (`/v1/integracao/community/...`) | `cg_distribuicao_contas`, `cg_distribuir`, `cg_distribuicao_sincronizar` | **Serviço Externo Não Presente neste Repositório.** O bundle estático órfão `studio/` (cujo backend `:8710` não estava nesta árvore) foi removido no Lote 4; no código atual existe apenas o cliente HTTP em `growth/distribuicao.php`, que retorna `503 nao_conectado` enquanto `POLARIS_VISUAL_STUDIO_URL` não existir. |
| **15** | **Games Hub (Ponte de Jogos) & Radar Stars Polaris (Geolocalização Social, Clima e Missões)** | [polaris.php](file:///c:/Users/User/Downloads/Projeto%20driving/polaris.php#L7065-L7349), [radar/index.html](file:///c:/Users/User/Downloads/Projeto%20driving/radar/index.html), [radar_comum.php](file:///c:/Users/User/Downloads/Projeto%20driving/radar_comum.php), [radar_contas.php](file:///c:/Users/User/Downloads/Projeto%20driving/radar_contas.php), [radar_telemetria.php](file:///c:/Users/User/Downloads/Projeto%20driving/radar_telemetria.php), [fases.php](file:///c:/Users/User/Downloads/Projeto%20driving/fases.php) | `JogosView` (`index.html`), aplicativo `/radar/` (Check-in, Pessoas Próximas, Clima em tempo real Open-Meteo, Alertas Defesa Civil, Missões), editor `/fases.php` (Admin) | `polaris-secrets/radar-posicoes.json`, `radar-preferencias.json`, `radar-telemetria.json`, `fases_custom.json` | `jogos_disponiveis`, `jogo_verificar_acesso`, `radar/api/checkin.php`, `localizacao.php`, `preferencias.php`, `presenca.php`, `proximos.php`, `fases.php`. Testes: [jogos_test.sh](file:///c:/Users/User/Downloads/Projeto%20driving/tests/jogos_test.sh), [fases_test.sh](file:///c:/Users/User/Downloads/Projeto%20driving/tests/fases_test.sh) | **Radar 100% Operacional; Jogos é Ponte Satélite.** O Radar funciona integralmente no repositório (com bloqueio infantil `radar_info_menor()`). Já o servidor do jogo 3D (`POLARIS_JOGOS_URL`) é externo, usando `jogo_verificar_acesso` + `fases.php`. |
| **16** | **Polaris Play (Vídeo-Guias Nativos + Plataforma de Streaming HLS/IPTV)** | **Nativo (Vídeo-guias):** [polaris.php](file:///c:/Users/User/Downloads/Projeto%20driving/polaris.php#L7660-L7835), `guias/*.html`, `guias-capitulos.json`. **Módulo Streaming HLS/IPTV:** [play/PlayController.php](file:///c:/Users/User/Downloads/Projeto%20driving/play/PlayController.php), [play/StreamController.php](file:///c:/Users/User/Downloads/Projeto%20driving/play/StreamController.php), [play/hls.php](file:///c:/Users/User/Downloads/Projeto%20driving/play/hls.php), [play/HlsTranscoderService.php](file:///c:/Users/User/Downloads/Projeto%20driving/play/HlsTranscoderService.php), [play/services/MovieSeederService.php](file:///c:/Users/User/Downloads/Projeto%20driving/play/services/MovieSeederService.php), [play/services/IptvImporterService.php](file:///c:/Users/User/Downloads/Projeto%20driving/play/services/IptvImporterService.php) | `PlayView` (Vídeo-guias de passo a passo com capítulos clicáveis) e `PolarisPlayView` (Streaming HLS com vitrine contextual do Mart) em `index.html` | `polaris-secrets/play-progresso.json`, `guias-capitulos.json`, pasta `play_hls/`, tabela MySQL `polaris_videos` ([sql_polaris_bank/play_database.sql](file:///c:/Users/User/Downloads/Projeto%20driving/sql_polaris_bank/play_database.sql)) | **Vídeo-guias:** `play_listar`, `play_marcar`. **Streaming HLS:** `play_catalogo`, `obter_stream` (URL assinada HMAC com `POLARIS_STREAM_SALT`), `status_transcode`, `play_seeder`, `importar_iptv`, `play/hls.php` (HTTP `206 Range`). Teste: [play_test.sh](file:///c:/Users/User/Downloads/Projeto%20driving/tests/play_test.sh) | **Dupla Camada Operacional:** (a) Os **43 Guias Escritos + estrutura de Vídeo-Guias** funcionam imediatamente (basta subir os `.mp4` em `videos/guias/<slug>.mp4`); (b) O **Streaming HLS/IPTV** está com segurança e código prontos, exigindo MySQL (`polaris_videos`), `ffmpeg` e conteúdo licenciado. |
| **17** | **Chamadas em Tempo Real (WebRTC NestJS/Socket.IO + Agora.io + Toque WhatsApp)** | [polaris.php](file:///c:/Users/User/Downloads/Projeto%20driving/polaris.php#L7840-L8154), [calls/CallsController.php](file:///c:/Users/User/Downloads/Projeto%20driving/calls/CallsController.php), [calls/CallsCoreClient.php](file:///c:/Users/User/Downloads/Projeto%20driving/calls/CallsCoreClient.php), [calls/chamada-verificar.php](file:///c:/Users/User/Downloads/Projeto%20driving/calls/chamada-verificar.php), [nest-chamadas/src/](file:///c:/Users/User/Downloads/Projeto%20driving/nest-chamadas/src/calls.gateway.ts), [nest-chamadas/public/index.html](file:///c:/Users/User/Downloads/Projeto%20driving/nest-chamadas/public/index.html) | `ChamadasView` (`index.html`) e WebApp WebRTC em `nest-chamadas/public/index.html` (porta `:2705`, proxy `/chamadas` e `/socket.io/` no Nginx) | `polaris-secrets/ultima-atividade.json`, `contatos-pessoais.enc`, tabela MySQL `bloqueios` | `chamadas_disponivel`, `chamada_verificar_acesso`, `chamada_listar_pessoas`, `chamada_tocar` (gera `tokenChamada` com `jti` anti-replay + envia link direto via OpenWA), `chamada_token_agora`, `notificar_whatsapp_chamada`. Testes: [chamadas_test.sh](file:///c:/Users/User/Downloads/Projeto%20driving/tests/chamadas_test.sh), [chamada_gateway_test.sh](file:///c:/Users/User/Downloads/Projeto%20driving/tests/chamada_gateway_test.sh), [token_agora_test.sh](file:///c:/Users/User/Downloads/Projeto%20driving/tests/token_agora_test.sh) | **Pronto no Código (Requer Processo Node `:2705` + TURN em Produção).** Possui isolamento de salas, anti-replay `jti`, bloqueio infantil e bidirecional de usuários. |
| **18** | **Governed Executor (Kernel de Governança de Agentes e Conectores Críticos)** | [governed-executor/php/Gateway.php](file:///c:/Users/User/Downloads/Projeto%20driving/governed-executor/php/Gateway.php#L1-L240), `PolicyEngine.php`, `ApprovalManager.php`, `KillSwitch.php`, `AuditLogger.php`, `SandboxExecutor.php`, `connectors/*.php`, [polaris.php](file:///c:/Users/User/Downloads/Projeto%20driving/polaris.php#L5677-L5900) | Aba `Governança GE / Kill Switch / Aprovações` na Central Master (`index.html?master=1`) | Tabelas MariaDB/MySQL (`governed-executor/sql/01..08`): `agents`, `connectors`, `agent_credentials`, `policies`, `approval_requests`, `audit_logs_ge`, `kill_switch_state`, `kill_switch_log` | `ge_kill_switch_status`, `ge_kill_switch_toggle`, `ge_aprovacoes_pendentes`, `ge_aprovacao_decidir`, `cli/execute_action.php`, `cli/admin_ge.php`. Testes: [ge_aprovacao_test.sh](file:///c:/Users/User/Downloads/Projeto%20driving/tests/ge_aprovacao_test.sh), [GatewayIntegrationTest.php](file:///c:/Users/User/Downloads/Projeto%20driving/governed-executor/tests/GatewayIntegrationTest.php) | **Kernel 100% Operacional.** Impõe isolamento de credenciais por `connector_id`, aprovação humana de uso único vinculada a `params_hash`, kill switch em 3 níveis, triggers SQL imutáveis e execução em processo isolado `SandboxExecutor`. |
| **19** | **Hub de Conectores, Webhooks & Canal OpenWA (WhatsApp)** | [conectores.php](file:///c:/Users/User/Downloads/Projeto%20driving/conectores.php#L1-L1619), [conector-worker.php](file:///c:/Users/User/Downloads/Projeto%20driving/conector-worker.php#L1-L185), [openwa.php](file:///c:/Users/User/Downloads/Projeto%20driving/openwa.php#L1-L129), [connectors/WebhookHandler.php](file:///c:/Users/User/Downloads/Projeto%20driving/connectors/WebhookHandler.php), [connectors/WebhookSecurity.php](file:///c:/Users/User/Downloads/Projeto%20driving/connectors/WebhookSecurity.php) | Modal `+ → Conectores Pessoais` (usuário Plus/Premium) e painel `Conectores da Plataforma` (Admin) | `polaris-secrets/conectores-pessoais.enc`, `mp-pagamentos-processados.json`, `pagamentos-pendentes-revisao.json`, `whatsapp-entrada.json`, `webhook-recebido.log` | Pessoais: `salvar_conector_pessoal` (`gmail`, `discord`, `telegram`, `google_sheets`, `steam`, `spotify`), `enviar_email_pessoal`, `enviar_discord`, `enviar_telegram`, `ler_planilha`, `escrever_planilha`, `ver_steam_perfil`. Plataforma: Mercado Pago, WooCommerce, Meta/WhatsApp, OpenWA (`admin_openwa_testar_envio`), Hotmart, Eduzz, Kiwify, Monetizze. Testes: [openwa_test.sh](file:///c:/Users/User/Downloads/Projeto%20driving/tests/openwa_test.sh), [webhook_log_test.sh](file:///c:/Users/User/Downloads/Projeto%20driving/tests/webhook_log_test.sh) | **Pronto no Código.** Conectores pessoais rodam em sandbox `proc_open` (`conector-worker.php`) nos planos `plus` e `premium`; conectores de plataforma exigem chaves reais no `config.php`. |
| **20** | **Funil Self-Service de Vendas & Onboarding (`landing.html`, `planos.html`, `cadastro.php`, `checkout_self_service.php`)** | [landing.html](file:///c:/Users/User/Downloads/Projeto%20driving/landing.html), [planos.html](file:///c:/Users/User/Downloads/Projeto%20driving/planos.html), [cadastro.php](file:///c:/Users/User/Downloads/Projeto%20driving/cadastro.php#L1-L828), [checkout_self_service.php](file:///c:/Users/User/Downloads/Projeto%20driving/checkout_self_service.php#L1-L427), [termos/index.html](file:///c:/Users/User/Downloads/Projeto%20driving/termos/index.html), `cookies.js`/`cookies.css` | Landing comercial (`/landing.html`), página de vendas e upgrade (`/planos.html`), cadastro gratuito com aprovação ou código de convite (`/cadastro.php`), Termo LGPD (`/termos/`) | `polaris-secrets/pre-cadastros.json`, `codigos-convite.json`, `tentativas-cadastro.json`, `tentativas-checkout.json`, `planos-usuarios.json` | `GET/POST checkout_self_service.php` (`planos`, `status`, checkout `'novo'` e `'existente'`), `POST cadastro.php` (incluindo auto-aprovação com `codigo_convite` válido). Testes: [jornada_conta_nova_test.sh](file:///c:/Users/User/Downloads/Projeto%20driving/tests/jornada_conta_nova_test.sh), [lgpd_termos_test.sh](file:///c:/Users/User/Downloads/Projeto%20driving/tests/lgpd_termos_test.sh) | **100% Pronto para Produção e Conversão Imediata.** Possui emissão de token CSPRNG `spc_*`, hash de senha `password_hash()`, proteção infantil por data de nascimento, aceite LGPD versionado (`2026-09-10`) e integração direta com Mercado Pago. |
| **21** | **Central Master, Painel Glass, Livro Financeiro & Fechamento Mensal** | [polaris.php](file:///c:/Users/User/Downloads/Projeto%20driving/polaris.php#L3083-L4500), [polaris.php](file:///c:/Users/User/Downloads/Projeto%20driving/polaris.php#L11200-L12260), [master/index.html](file:///c:/Users/User/Downloads/Projeto%20driving/master/index.html) | `CentralMasterView` e `PainelGlassView` (`index.html?master=1` ou `/master/`): 18 áreas executivas (Kill Switch Global, Modo Teste/Produção, Saldos de API, Alertas de Segurança, Gestão de Admins, Pré-cadastros, Códigos de Convite, Livro de Lançamentos e Fechamento Mensal) | `polaris-secrets/kill-switch.json`, `modo-sistema.json`, `admins-extra.json`, `auditoria.json`, `financeiro-lancamentos.json` (centavos inteiros, até 20.000 lançamentos), `fechamentos-mensais.json`, `financeiro/AAAA-MM/` | `dashboard_executivo`, `ver_metricas`, `master_kill_switch_toggle`, `master_modo_toggle`, `master_criar_admin`, `aprovar_precadastro`, `criar_codigo_convite`, `financeiro_lancar`, `financeiro_remover`, `financeiro_listar`, `financeiro_fechar_mes`. Testes: [painel_glass_test.sh](file:///c:/Users/User/Downloads/Projeto%20driving/tests/painel_glass_test.sh), [livro_fechamento_test.sh](file:///c:/Users/User/Downloads/Projeto%20driving/tests/livro_fechamento_test.sh) | **100% Operacional (Zero Dependência de API Externa).** O Livro de Lançamentos (vendas, custos e pagamento por peça em centavos inteiros) e o Fechamento Mensal funcionam integralmente no servidor PHP. |
| **22** | **Biblioteca de 43 Guias Interativos + Acervo Público de Emergência / Sobrevivência** | [polaris.php](file:///c:/Users/User/Downloads/Projeto%20driving/polaris.php#L7780-L7855), [ferramentas/guias-conteudo.js](file:///c:/Users/User/Downloads/Projeto%20driving/ferramentas/guias-conteudo.js), [ferramentas/gerar-acervo.js](file:///c:/Users/User/Downloads/Projeto%20driving/ferramentas/gerar-acervo.js), `guias/*.html` (43 arquivos), `acervo-publico.json` | `GuiasView` e `AcervoView` (`index.html`): 43 guias técnicos passo a passo (com SVGs exclusivos e capítulos) + Acervo curado de manuais públicos (primeiros socorros, defesa civil, sobrevivência, mecânica, etc.) | `guias/*.html`, `guias-capitulos.json`, `acervo-publico.json`, `polaris-secrets/acervo-status.json` | `guias_disponiveis`, `play_listar`, `play_marcar`, `acervo_listar`, `acervo_marcar`. Testes: [guias_nao_genericos_test.sh](file:///c:/Users/User/Downloads/Projeto%20driving/tests/guias_nao_genericos_test.sh), [acervo_curadoria_test.sh](file:///c:/Users/User/Downloads/Projeto%20driving/tests/acervo_curadoria_test.sh) | **100% Pronto e Empacotado (Custo Zero de API).** Entrega valor tangível imediato a qualquer assinante desde o primeiro minuto de login, sem gastar tokens de IA. |

---

### 1.2 Catálogo Real dos 11 Agentes (`polaris_agentes_catalogo()` em `polaris.php:10379-10409`)

Todos os **11 agentes** registrados no código possuem executor implementado (`const AGENTES_COM_EXECUTOR` em [polaris.php](file:///c:/Users/User/Downloads/Projeto%20driving/polaris.php#L10379)), nascem no estado **`pausado`** por segurança e respeitam o teto de aprovações (`APROVACAO_ENVIOS_POR_HORA = 30`):

| ID do Agente | Nome e Departamento | Tipo / Gatilho | Dependência Externa Real | O que Executa de Verdade no Código (`polaris.php` + [LEIA-AGENTES.md](file:///c:/Users/User/Downloads/Projeto%20driving/LEIA-AGENTES.md)) |
| :--- | :--- | :--- | :--- | :--- |
| `email-triagem` | **Agente de E-mail** (`comunicacao`) | Proativo (`15 min`) | IMAP (`imap.gmail.com:993`, senha de app do dono em `conectores-pessoais.enc`) | Lê e-mails via `EXAMINE`/`BODY.PEEK` (somente leitura) e classifica por regras determinísticas (sem IA) em `caixa-triagem.json` (financeiro, clientes, fornecedores, B2G/licitações, marketplaces, pessoal, spam). |
| `whatsapp-triagem` | **Agente de WhatsApp** (`comunicacao`) | Proativo (`5 min`) | Webhook Meta (`WHATSAPP_APP_SECRET`) em `conectores.php` | Lê `whatsapp-entrada.json`, classifica mensagens e cria pedido de rascunho na fila humana de aprovação (`aprovacao = 'sempre'`; nunca envia sozinho). |
| `briefing-agenda` | **Briefing de Agenda** (`comunicacao`) | Proativo (`15 min`) | URL iCal secreta (`POLARIS_AGENDA_ICS_URL`, gratuita no Google Agenda) | Baixa e interpreta arquivo `.ics` (incluindo recorrências `RRULE`/`EXDATE`), cruza participantes com mensagens da triagem de e-mail, detecta conflitos nas próximas 48h e alerta o Master 30 min antes (**zero custo de IA**). |
| `piloto-do-dia` | **Piloto do Dia** (`producao`) | Proativo (Diário `08:00`) | Nenhuma obrigatória (lê arquivos locais e MySQL se disponível) | Consolida triagem de 24h, pedidos do Mart, itens com estoque baixo, status do Vigia, tarefas e denúncias pendentes (**zero custo de IA**). |
| `vigia-servicos` | **Vigia de Serviços** (`producao`) | Proativo (`5 min`) | URLs configuradas em `POLARIS_VIGIA_SERVICOS` / `STARS_POLARIS_API_URL` / `WOOCOMMERCE_URL` | Sonda disponibilidade HTTP das câmeras, loja e integrações; alerta o Master após 2 falhas consecutivas e quando o serviço volta (**zero custo de IA**). |
| `pos-reuniao` | **Pós-reunião / Ligação** (`comunicacao`) | Proativo (`240 min`) / Manual | `ANTHROPIC_API_KEY` | Recebe anotações/transcrição coladas (`<anotacoes>` escapadas), extrai resumo, decisões e até 12 tarefas estruturadas em JSON (teto de 10/hora e 500 registros). |
| `rascunho-estilo` | **Rascunho no Meu Estilo** (`comunicacao`) | Sob demanda (`voz` / painel) | IMAP Gmail (aprendizado) + `ANTHROPIC_API_KEY` (geração) | Aprende até 40 exemplos reais da pasta `[Gmail]/Sent Mail` e das edições na fila de aprovação; gera rascunho de resposta (teto 20/hora) que vai obrigatoriamente para aprovação humana. |
| `arquivador-comprovantes` | **Arquivador de Comprovantes** (`financeiro`) | Sob demanda | IMAP Gmail (`POLARIS_AGENTES_DONO`) | Varre as 50 mensagens mais recentes via `BODY.PEEK`, extrai anexos validados por assinatura `%PDF-` (até 8 MB), deduplica por hash e arquiva em `polaris-secrets/financeiro/AAAA-MM/<boleto|comprovante|nota-fiscal|outros>/` (**zero custo de IA**). |
| `fechamento-mensal` | **Fechamento Mensal** (`financeiro`) | Sob demanda | **Nenhuma** (100% interno) | Consolida `financeiro-lancamentos.json` (vendas − custos − pagamentos por peça em centavos inteiros) + contagem de comprovantes PDF arquivados do mês anterior e grava snapshot em `fechamentos-mensais.json` (**zero custo de IA ou API**). |
| `radar-concorrentes` | **Radar de Concorrentes** (`marketing`) | Sob demanda | **Nenhuma API paga** (apenas URLs públicas em `POLARIS_RADAR_CONCORRENTES`, até 20 sites) | Faz fetch HTTPS seguro (com proteção anti-SSRF) das páginas dos concorrentes, extrai `<title>`, meta description, primeiro `<h1>` e preços `R$`, comparando com o snapshot anterior (**zero custo de IA**). |
| `analisador-funil` | **Analisador de Ganchos e Funil** (`conteudo`) | Sob demanda | **Nenhuma** (100% interno) | Recebe CSV/TSV colado (`gancho, impressões, cliques, vendas, receita`), valida consistência matemática e classifica cada criativo (`"Atrai e vende"`, `"Atrai, mas não vende"`, `"Vende, mas poucos clicam"`, `"Fraco nos dois"`, `"Amostra pequena"`) (**zero custo de IA**). |

---

### 1.3 Conectores do Governed Executor e Webhooks de Afiliados

1. **Conectores do Governed Executor ([governed-executor/php/connectors/](file:///c:/Users/User/Downloads/Projeto%20driving/governed-executor/php/connectors/)):**
   - **Operacionais contra APIs reais documentadas (4):** `BlingConnector.php` (API v3 Bling ERP), `MercadoPagoConnector.php` (consulta/estorno/Pix MP), `WooCommerceConnector.php` (REST API v3 c/ HTTPS obrigatório), `ZApiConnector.php` (envio WhatsApp Z-API).
   - **Conectores-molde / secundários que exigem homologação de contrato específico (4):** `PixConnector.php` (mTLS PSP genérico), `BaaSConnector.php`, `MarketplaceConnector.php` (Mercado Livre / Shopee), `SocialConnector.php` (Meta Graph API).
2. **Conectores e Webhooks da Camada OO ([connectors/](file:///c:/Users/User/Downloads/Projeto%20driving/connectors/)):**
   - `HotmartConnector.php`, `EduzzConnector.php`, `KiwifyConnector.php`, `MonetizzeConnector.php`, `WooCommerceConnector.php`, `MercadoPagoConnector.php`, `MetaSocialConnector.php`, `OpenWaConnector.php` e `MediaConnectors.php`.
   - Protegidos por `WebhookSecurity.php` (validação *fail-closed* de HMAC/token + idempotência em `WebhookHandler.php`) para creditar recompensas em `RewardEngine`.

---

### 1.4 Itens Declarados como `"Em Breve"` / `"Em Homologação"` no Portal Espacial 3D (`polaris-portal.js:48-57`)

Conforme codificado explicitamente em [polaris-portal.js](file:///c:/Users/User/Downloads/Projeto%20driving/polaris-portal.js#L48-L57), o carrossel `"Em breve"` do Portal 3D exibe 8 cartões informativos:
1. **`Blog`** — Estado: **`No ar`** (`url: 'blog/'`) — **Implementado e funcional** ([blog/index.html](file:///c:/Users/User/Downloads/Projeto%20driving/blog/index.html)).
2. **`Stars Polaris Studio`** — Estado: **`Em homologação`** — No ar em produção **não abre nada**; apenas o cliente de integração HTTP existe em `growth/distribuicao.php`.
3. **`Revenue Engine`** — Estado: **`Em homologação`** — O painel standalone externo não existe no repositório; a apuração contábil interna existe em `growth/receita.php` + `growth/eventos.php`.
4. **`Autonomous Commerce`** — Estado: **`Em construção`** (no cartão do Portal 3D), embora o motor de pedidos e reserva de estoque da Community esteja implementado em [growth/comercio.php](file:///c:/Users/User/Downloads/Projeto%20driving/growth/comercio.php).
5. **`Tender Intelligence` (Licitações inteligentes)** — Estado: **`Em breve`** — **Não implementado** como módulo dedicado (existe apenas a categoria `'b2g'` na triagem de e-mail em `polaris.php`).
6. **`Polaris Music`** — Estado: **`Em breve`** — **Não implementado** (existe apenas conector pessoal de leitura/controle Spotify no `polaris.php`).
7. **`Demanda Produzida`** — Estado: **`Em breve`** — **Não implementado**.
8. **`Máquinas Programadas`** — Estado: **`Em breve`** — **Não implementado**.

---

## 9. Auditoria Real de Operação Financeira e Cobrança

Esta seção audita todos os parâmetros financeiros, travas de dinheiro real, fluxos de checkout, webhooks, conciliação, estornos, comissões e lacunas de ciclo de vida de assinatura encontrados no código-fonte.

---

### 9.1 Tabela Oficial de Planos, Custos e Tetos de Consumo (`$PLANOS_DEFINICAO`)

Definida em [polaris.php](file:///c:/Users/User/Downloads/Projeto%20driving/polaris.php#L407-L438) e espelhada para o checkout público em [checkout_self_service.php](file:///c:/Users/User/Downloads/Projeto%20driving/checkout_self_service.php#L115-L119) e para o webhook em [conectores.php](file:///c:/Users/User/Downloads/Projeto%20driving/conectores.php#L116):

| Plano (`slug`) | Preço de Venda (`$PLANOS_PRECOS_BRL`) | Custo Típico Modelado (`$PLANOS_CUSTO_TIPICO_BRL`) | Teto Diário IA (`limite` USD) | Teto Diário Voz (`limite_voz` USD) | Orçamento Mensal Máximo (`limite_mes` USD) | Recursos Liberados (`imagem` / `video` / `conectores`) | Benefícios Polaris Club ([schema.sql](file:///c:/Users/User/Downloads/Projeto%20driving/schema.sql#L120-L125)) |
| :--- | :---: | :---: | :---: | :---: | :---: | :---: | :--- |
| **`free`** | **R$ 0,00** *(não vendido no checkout)* | R$ 0,00 | `US$ 0,10/dia` | `US$ 0,05/dia` | **`US$ 4,00/mês`** (R$ 20,40) | `imagem: false`, `video: false`, `conectores: false` | Sem frete grátis (`null`), Cashback `1,00x` |
| **`pro`** | **R$ 39,90 / mês** | R$ 12,75 (`US$ 2,50`) | `US$ 0,50/dia` | `US$ 0,12/dia` | **`US$ 16,25/mês`** (R$ 82,87) | `imagem: true`, `video: false`, `conectores: false` | Frete grátis acima de `US$ 20,00`, Cashback `1,50x` |
| **`plus`** | **R$ 84,90 / mês** | R$ 28,05 (`US$ 5,50`) | `US$ 1,20/dia` | `US$ 0,25/dia` | **`US$ 35,75/mês`** (R$ 182,32) | `imagem: true`, `video: true`, `conectores: true` | Frete grátis acima de `US$ 10,00`, Cashback `2,00x` |
| **`premium`** | **R$ 139,90 / mês** | R$ 45,90 (`US$ 9,00`) | `US$ 1,60/dia` | `US$ 0,40/dia` | **`US$ 58,50/mês`** (R$ 298,35) | `imagem: true`, `video: true`, `conectores: true` | Frete grátis em qualquer pedido (`US$ 0,00`), Cashback `3,00x` |

**Observação Crítica de Margem no Webhook ([conectores.php](file:///c:/Users/User/Downloads/Projeto%20driving/conectores.php#L1569-L1587) & [estado.php](file:///c:/Users/User/Downloads/Projeto%20driving/estado.php#L257-L261) / `739-740`):**
- Quando um pagamento de **plano** (`external_reference = "slug:pro"`, `"slug:plus"`, `"slug:premium"`) é aprovado no Mercado Pago, `polaris_mp_credito_usd()` ([estado.php](file:///c:/Users/User/Downloads/Projeto%20driving/estado.php#L739-L740)) retorna `polaris_brl_para_usd($valorPago)` (`R$ / 5,10`) e o webhook executa **duas ações cumulativas** ([conectores.php](file:///c:/Users/User/Downloads/Projeto%20driving/conectores.php#L1570-L1587)):
  1. **Atualiza o plano** do usuário (`polaris_atualizar_plano_usuario($slugPagamento, $planoPagamento)`), liberando os tetos diários/mensais daquele plano; **E**
  2. **Credita também na carteira de saldo extra (`saldos-extra.json`)** o valor integral pago convertido pela cotação (`US$ 7,8235` no Pro, `US$ 16,6471` no Plus, `US$ 27,4314` no Premium).
- Como o `saldo_extra` pode ser gasto após estourar o teto do plano (ou no Polaris Mart se `POLARIS_MART_DINHEIRO_REAL` for ligado), esse comportamento entrega **o plano + 100% do valor pago em saldo extra de carteira**. Isso é intencional no código atual (conforme documentado em [estado.php](file:///c:/Users/User/Downloads/Projeto%20driving/estado.php#L257-L261) e testado em [tests/saldo_extra_test.sh](file:///c:/Users/User/Downloads/Projeto%20driving/tests/saldo_extra_test.sh#L216-L217)), mas deve ser considerado na precificação executiva antes de ligar o Mart com saldo real.

---

### 9.2 Pacotes de Saldo Extra (`$PACOTES_SALDO_EXTRA`), Câmbio (`COTACAO_USD_BRL`) e Custos Unitários de Mídia

1. **Cotação Interna Fixa ([estado.php](file:///c:/Users/User/Downloads/Projeto%20driving/estado.php#L271)):**
   - `COTACAO_USD_BRL = 5.10` (sobrescrevível em `polaris-secrets/config.php`).
2. **Tabela de Recargas Avulsas (`$PACOTES_SALDO_EXTRA` em [estado.php](file:///c:/Users/User/Downloads/Projeto%20driving/estado.php#L307-L314)):**
   - **`p20` ("Recarga pequena"):** Cobra **R$ 19,90** → Credita **US$ 1,30** na carteira (custo real de fornecedor a R$ 5,10 = **R$ 6,63**; margem bruta de **3,00x** / **66,7%**).
   - **`p50` ("Recarga média"):** Cobra **R$ 49,90** → Credita **US$ 3,50** na carteira (custo real de fornecedor a R$ 5,10 = **R$ 17,85**; margem bruta de **2,80x** / **64,2%**).
   - **`p100` ("Recarga grande"):** Cobra **R$ 99,90** → Credita **US$ 7,20** na carteira (custo real de fornecedor a R$ 5,10 = **R$ 36,72**; margem bruta de **2,72x** / **63,2%**).
   - **Proteção contra adulteração de valor ([estado.php](file:///c:/Users/User/Downloads/Projeto%20driving/estado.php#L321-L329), `729-737`):** `polaris_pacote_saldo_por_valor($valorPago)` exige casamento exato (tolerância de `R$ 0,011` para ponto flutuante) com `19.90`, `49.90` ou `99.90`. Qualquer recarga (`saldo:p20` etc.) cujo `transaction_amount` na API do Mercado Pago não bata com um dos 3 valores **não é creditada** e cai em `pagamentos-pendentes-revisao.json`.
3. **Custos Unitários Descontados do Orçamento / Carteira ([config-referencia-completo.php](file:///c:/Users/User/Downloads/Projeto%20driving/config-referencia-completo.php#L306-L314) & [polaris.php](file:///c:/Users/User/Downloads/Projeto%20driving/polaris.php#L13966-L14205)):**
   - Geração de Imagem (`IMAGE_GEN_COST_USD`): **`US$ 0,04`** por imagem.
   - Geração de Vídeo Lite (`VIDEO_GEN_COST_LITE_USD`): **`US$ 0,40`** por vídeo.
   - Geração de Vídeo Fast (`VIDEO_GEN_COST_FAST_USD`, padrão): **`US$ 0,80`** por vídeo.
   - Geração de Vídeo Padrão (`VIDEO_GEN_COST_USD`): **`US$ 3,20`** por vídeo.
   - Síntese de Voz ElevenLabs ([polaris.php](file:///c:/Users/User/Downloads/Projeto%20driving/polaris.php#L8225-L8229)): **`US$ 0,00009`/caractere** (`flash`/`turbo`) ou **`US$ 0,00018`/caractere** (`multilingue`).

---

### 9.3 Estado Exato das Travas Financeiras de Segurança (Sandbox vs. Dinheiro Real)

| Constante / Flag | Valor Padrão no Código | Onde é Verificada (Arquivo e Linha) | Efeito Exato Quando `false` (Padrão Atual) | Efeito Exato Quando `true` e Pré-Requisito para Ligar |
| :--- | :---: | :--- | :--- | :--- |
| **`POLARIS_MART_DINHEIRO_REAL`** | **`false`** | [polaris.php](file:///c:/Users/User/Downloads/Projeto%20driving/polaris.php#L97), [polaris.php](file:///c:/Users/User/Downloads/Projeto%20driving/polaris.php#L2573), [bank/BankController.php](file:///c:/Users/User/Downloads/Projeto%20driving/bank/BankController.php#L180), [growth/comercio.php](file:///c:/Users/User/Downloads/Projeto%20driving/growth/comercio.php#L169) | **Bloqueia** compras de produtos próprios (`tipo = 'interno'`) com saldo da carteira (`motivo: 'mart_desligado'`) e bloqueia `cg_acao_pedido_confirmar_pagamento` na Community (`503`). Produtos `'afiliado'` continuam funcionando normalmente (redirecionam para o parceiro). | Permite debitar `saldos-extra.json` (no monólito) ou `LedgerService` MySQL (no `BankController`) para comprar produtos do catálogo e permite confirmar pedidos na Community. |
| **`POLARIS_BANK_DINHEIRO_REAL`** | **`false`** | [polaris.php](file:///c:/Users/User/Downloads/Projeto%20driving/polaris.php#L101), [polaris.php](file:///c:/Users/User/Downloads/Projeto%20driving/polaris.php#L2864), [bank/BankController.php](file:///c:/Users/User/Downloads/Projeto%20driving/bank/BankController.php#L144), [bank/BankController.php](file:///c:/Users/User/Downloads/Projeto%20driving/bank/BankController.php#L264) | **Bloqueia** o resgate de Polaris Points por saldo (`rewards_resgatar` → `motivo: 'bank_desligado'`), **bloqueia** saques Pix (`pix_saque` → `503`) e **bloqueia** transferências de PLC entre usuários (`transferir` → `503`). | Libera `rewards_resgatar`, `transferir` (PLC) e `pix_saque`. **Atenção:** mesmo com `true`, o saque Pix no `BankController` usa `NullPayoutGateway` ([bank/NullPayoutGateway.php](file:///c:/Users/User/Downloads/Projeto%20driving/bank/NullPayoutGateway.php)), portanto o saque apenas reserva o saldo com status `'requested'` sem enviar Pix bancário real até que um PSP de payout seja implementado. |
| **`POLARIS_BANK_PIX_ATIVO`** | **`false`** *(não definida)* | [bank/BankController.php](file:///c:/Users/User/Downloads/Projeto%20driving/bank/BankController.php#L106) | **Bloqueia** a action `pix_deposito` / `depositar_pix` do `BankController` com HTTP `503`. | **NÃO DEVE SER LIGADA.** Como documentado em `BankController.php:103-105`, essa rota específica gera um BRCode EMV estático para `contatostarspolaris@gmail.com` sem conciliação automática. Para Pix real, o sistema já possui a rota correta em `conectores.php` (`mp_criar_pagamento_pix` / `comprar_saldo_extra`), que fala com a API `/v1/payments` do Mercado Pago e concilia por webhook! |
| **`POLARIS_PERMITIR_SIMULACAO`** | **`false`** *(não definida)* | [bank/BankController.php](file:///c:/Users/User/Downloads/Projeto%20driving/bank/BankController.php#L154) | **Bloqueia** a action `pix_liquidar` / `liquidar_webhook_sim` com HTTP `403` mesmo para o Master Admin. | Deve permanecer **`false`** em produção (usada apenas por suítes de teste para simular crédito no `LedgerService`). |
| **`MERCADOPAGO_VALOR_MAXIMO_AUTOMATICO`** | **`500.00`** (R$ 500,00) | [conectores.php](file:///c:/Users/User/Downloads/Projeto%20driving/conectores.php#L201), [conectores.php](file:///c:/Users/User/Downloads/Projeto%20driving/conectores.php#L1524), [estado.php](file:///c:/Users/User/Downloads/Projeto%20driving/estado.php#L722) | Qualquer pagamento aprovado no Mercado Pago acima de **R$ 500,00** **não é creditado automaticamente**: entra em `pagamentos-pendentes-revisao.json` e dispara notificação urgente ao Admin. | Protege o caixa contra pagamentos atípicos ou erros de digitação em links avulsos; o Admin aprova na Central após conferir no painel do Mercado Pago. |
| **`FUNDO_INFRA_PERCENTUAL`** | **`0.30`** (30%) | [polaris.php](file:///c:/Users/User/Downloads/Projeto%20driving/polaris.php#L439), [conectores.php](file:///c:/Users/User/Downloads/Projeto%20driving/conectores.php#L202), [conectores.php](file:///c:/Users/User/Downloads/Projeto%20driving/conectores.php#L1588), [conciliar-mercadopago.php](file:///c:/Users/User/Downloads/Projeto%20driving/ferramentas/conciliar-mercadopago.php#L59) | A cada pagamento aprovado (via webhook ou conciliação), **30% do valor bruto em BRL** é registrado em `polaris-secrets/fundo-infra.json` (`disponivel`) e comparado com `polaris_fundo_infra_necessario()` no Dashboard Executivo do Master. | Reserva contábil automática para garantir o pagamento das faturas de API (Anthropic/OpenAI/ElevenLabs) dos assinantes ativos. |
| **Modo do Sistema (`modo-sistema.json`)** | **`production`** *(quando ausente)* | [polaris.php](file:///c:/Users/User/Downloads/Projeto%20driving/polaris.php#L140-L195), [polaris.php](file:///c:/Users/User/Downloads/Projeto%20driving/polaris.php#L5619) | Em `'production'`, chamadas de conectores executam de verdade no sandbox; se o Master alternar para `'test'` (`master_modo_toggle`), `polaris_sandbox_conector()` simula envios sem disparar e-mails/mensagens externas. | Controlado em tempo real pelo Master Admin na Central Master. |

---

### 9.4 Auditoria Ponta a Ponta do Fluxo de Cobrança Real (Mercado Pago, Checkout, Webhook e Conciliação)

1. **Funil Público Self-Service ([planos.html](file:///c:/Users/User/Downloads/Projeto%20driving/planos.html) → [checkout_self_service.php](file:///c:/Users/User/Downloads/Projeto%20driving/checkout_self_service.php)):**
   - **Caminho `'novo'` (cliente sem conta):** Valida nome, e-mail, senha (mín. 8 caracteres), confirmação de senha, data de nascimento (calculando idade e marcando `crianca: true` se `< 18`, bloqueando compra direta por menor sem responsável) e aceite do Termo LGPD (`TERMO_VERSAO = '2026-09-10'`). Grava o pré-cadastro em `pre-cadastros.json` com `status = 'pendente_pagamento'` (impedindo login antes do pagamento), token CSPRNG `spc_*` e `password_hash()`.
   - **Caminho `'existente'` (upgrade de quem já tem conta):** Resolve o usuário pelo token de acesso (`X-Polaris-Token`), impede recompra do mesmo plano ou downgrade por engano (`$ORDEM_PLANOS_CHECKOUT`, linhas `375-395`) e chama `polaris_mp_criar_preferencia()`.
   - **Criação da Preferência / Pix / Cartão ([conectores.php](file:///c:/Users/User/Downloads/Projeto%20driving/conectores.php#L800-L1020)):**
     - `polaris_mp_criar_preferencia()` cria o link Checkout Pro em `https://api.mercadopago.com/checkout/preferences` com `external_reference = "{$slug}:{$plano}"` e `notification_url = polaris_mp_notification_url()` (`https://<host>/api/conectores.php`).
     - `polaris_mp_criar_pagamento_pix()` gera cobrança Pix instantânea em `/v1/payments` com QR Code base64, código Copia e Cola e `X-Idempotency-Key` com nonce CSPRNG de 8 bytes (`pix-{$slug}-...-$nonce`), permitindo novas recargas do mesmo pacote sem colisão.
2. **Recebimento e Validação do Webhook ([conectores.php](file:///c:/Users/User/Downloads/Projeto%20driving/conectores.php#L1452-L1600)):**
   - Exige assinatura HMAC-SHA256 válida (`polaris_mp_verificar_assinatura()`, checando manifesto `id:{data.id};request-id:{x-request-id};ts:{ts};` com janela anti-replay de `3600s` e `MERCADOPAGO_WEBHOOK_SECRET`).
   - Nunca confia no payload do POST: consulta ativamente `GET https://api.mercadopago.com/v1/payments/{id}` com `MERCADOPAGO_ACCESS_TOKEN` (`polaris_mp_buscar_pagamento()`).
   - Só processa se `status === 'approved'`, valida `polaris_mp_credito_usd()`, aplica trava atômica `polaris_mp_ja_processado_ou_marca($paymentIdReal)` (`LOCK_EX`), credita `saldos-extra.json` + lança linha `ENTRADA` selada em `extrato.jsonl`, aprova o plano/cadastro em `polaris_atualizar_plano_usuario()` e reserva 30% em `fundo-infra.json`. Se a gravação de saldo falhar, reverte a marcação com `polaris_mp_desmarcar_processado($paymentIdReal)` e retorna HTTP `500` para reenvio do Mercado Pago.
3. **Rede de Segurança — Conciliação Automática por Cron ([ferramentas/conciliar-mercadopago.php](file:///c:/Users/User/Downloads/Projeto%20driving/ferramentas/conciliar-mercadopago.php#L1-L263)):**
   - Caso o webhook falhe por oscilação de rede, o script CLI `php ferramentas/conciliar-mercadopago.php --aplicar` busca os pagamentos aprovados nos últimos `N` dias em `/v1/payments/search`, confere no `extrato.jsonl` e em `mp-pagamentos-processados.json`, e executa exatamente a mesma regra (`polaris_mp_credito_usd()`, `polaris_adicionar_saldo_extra()`, `polaris_atualizar_plano_usuario()` e `FUNDO_INFRA_PERCENTUAL`).

---

### 9.5 Auditoria de Estornos, Comissões, Repasses e Ciclo de Inadimplência / Renovação

1. **Estornos e Reembolsos:**
   - **No Governed Executor:** `MercadoPagoConnector::refundPayment()` ([governed-executor/php/connectors/MercadoPagoConnector.php](file:///c:/Users/User/Downloads/Projeto%20driving/governed-executor/php/connectors/MercadoPagoConnector.php)) chama `POST /v1/payments/{id}/refunds`, classificado como risco alto (exige aprovação humana no GE).
   - **No Polaris Mart (monólito):** Se a gravação de `pedidos.json` falhar após o débito, `polaris_mart_comprar_com_saldo()` ([polaris.php](file:///c:/Users/User/Downloads/Projeto%20driving/polaris.php#L2719-L2733)) estorna automaticamente o saldo USD e devolve o estoque.
   - **No Autonomous Commerce (Community):** `cg_acao_pedido_reembolsar()` ([growth/comercio.php](file:///c:/Users/User/Downloads/Projeto%20driving/growth/comercio.php#L215-L235)) marca o pedido como `'reembolsado'`, libera o estoque reservado e chama `cg_receita_estornar()` no MySQL, mas **não executa estorno financeiro externo automático** (o Admin devolve pelo painel do Mercado Pago/banco e registra no sistema).
   - **No Webhook do Mercado Pago (`conectores.php`):** O webhook processa `status === 'approved'`; **não há handler automático para `status === 'refunded'` ou `'charged_back'`** que debite o saldo ou rebaixe o plano automaticamente para `'free'`. Se houver chargeback/estorno no Mercado Pago, o Admin deve revogar/alterar o plano pelo painel de Usuários.
2. **Comissões e Repasses (`growth/receita.php` & `bank/NullPayoutGateway.php`):**
   - `const CG_COMISSAO = ['mart_pedido' => 12.0, 'assinatura_criador' => 10.0, 'gorjeta' => 10.0]` ([growth/receita.php](file:///c:/Users/User/Downloads/Projeto%20driving/growth/receita.php#L14-L15)) apura centavos brutos, comissão da plataforma e líquido do criador na tabela `cg_receita`.
   - **Repasses (Payouts):** Não há split automático nem transferência Pix automática de saída (`BankController` injeta `NullPayoutGateway`, onde `isConfigured()` retorna `false`). Qualquer repasse a criadores ou saque Pix é liquidado manualmente pelo financeiro da Macedo Stars.
3. **Renovação Mensal e Inadimplência (Importante para Operação Comercial):**
   - As vendas de planos (`pro`, `plus`, `premium`) em `checkout_self_service.php` criam uma **Preferência de Pagamento avulsa (`/checkout/preferences`)** ou **Pix avulso (`/v1/payments`)**, e `planos-usuarios.json` grava `"slug": "pro"` **sem data de expiração (`expira_em`) e sem cobrança recorrente automática (`/preapproval`)**.
   - **Impacto prático:** O plano comprado permanece ativo até que um Admin altere o plano do usuário ou até que seja implementada uma rotina de vencimento de 30 dias sobre `planos-usuarios.json`. Por outro lado, o **orçamento mensal de consumo de IA/Voz (`limite_mes`)** protege o caixa em qualquer cenário, e a **recarga de saldo extra (`$PACOTES_SALDO_EXTRA`)** já funciona como compra avulsa repetível quantas vezes o cliente quiser.

---

## 5. Mapa de Prontidão Comercial — Classificação A, B, C, D e E

### Critérios Objetivos de Classificação
- **Classe A — Pronto para Comercialização Imediata (Sem novas APIs pagas):** Código completo, testado, seguro, empacotado pelo `montar-pacote.js` e capaz de operar/entregar valor hoje mesmo usando apenas o servidor PHP/MySQL e o Mercado Pago já estruturado.
- **Classe B — Comercializável Imediatamente com Configuração de Credenciais Externas:** Código 100% pronto e validado nas suítes, dependendo apenas de inserir as chaves de produção dos provedores (`Anthropic`, `OpenAI`, `Mercado Pago`, `ElevenLabs`, `Google Maps`, `Meta/OpenWA`) no `polaris-secrets/config.php` e rodar o SQL em produção.
- **Classe C — Funcional no Código, mas Precisa de Complementação Operacional/Técnica para Escala Comercial:** O módulo funciona no código, mas tem uma etapa manual (ex.: confirmação manual de pagamento pelo Admin na Community, ausência de expiração automática de 30 dias nos planos, ou `NullPayoutGateway` para saques).
- **Classe D — Demonstrativo / Em Homologação / Dependente de Serviço Externo Fora do Repositório:** A interface ou o cliente HTTP existe no repositório, mas o servidor/motor principal roda fora desta árvore (`Stars Polaris Studio`, `Live Location Node`, `Games Server 3D`, `Revenue Engine UI`).
- **Classe E — Não Implementado / Apenas Cartão `"Em Breve"`:** Citado apenas no array `EM_BREVE` do Portal 3D, sem backend nem frontend.

---

### 5.1 Tabela Geral de Classificação (A, B, C, D e E) com Evidência Técnica

| Produto / Módulo | Classe | Depende de API Paga de Terceiros? | Pode Gerar Receita Imediata? | Evidência Técnica Objetiva (Arquivos, Funções e Testes) |
| :--- | :---: | :---: | :---: | :--- |
| **1. Funil Self-Service de Assinaturas & Recargas (`landing.html` + `planos.html` + `checkout_self_service.php` + Webhook MP + Conciliação)** | **A / B** *(A no código; B exige apenas token Mercado Pago)* | **Não** (Mercado Pago cobra apenas % sobre venda aprovada) | **SIM (Imediata)** | [checkout_self_service.php](file:///c:/Users/User/Downloads/Projeto%20driving/checkout_self_service.php#L115-L427), [conectores.php](file:///c:/Users/User/Downloads/Projeto%20driving/conectores.php#L1466-L1600), [conciliar-mercadopago.php](file:///c:/Users/User/Downloads/Projeto%20driving/ferramentas/conciliar-mercadopago.php#L1-L263). Validado por [jornada_conta_nova_test.sh](file:///c:/Users/User/Downloads/Projeto%20driving/tests/jornada_conta_nova_test.sh) e [conciliacao_mp_test.sh](file:///c:/Users/User/Downloads/Projeto%20driving/tests/conciliacao_mp_test.sh). |
| **2. Polaris Mart — Vitrine de Produtos Afiliados (Hotmart, Eduzz, Kiwify, Monetizze, WooCommerce)** | **A** | **Não** (Custo zero de API) | **SIM (Imediata — Comissões de Afiliado)** | [polaris.php](file:///c:/Users/User/Downloads/Projeto%20driving/polaris.php#L2560-L2568), [mart/AffiliateMasterService.php](file:///c:/Users/User/Downloads/Projeto%20driving/mart/AffiliateMasterService.php), [connectors/WebhookHandler.php](file:///c:/Users/User/Downloads/Projeto%20driving/connectors/WebhookHandler.php). Não depende de `POLARIS_MART_DINHEIRO_REAL`: redireciona com `ref` da Macedo Stars e processa postbacks autenticados por HMAC (`WebhookSecurity.php`). Validado em [mart_afiliado_test.sh](file:///c:/Users/User/Downloads/Projeto%20driving/tests/mart_afiliado_test.sh). |
| **3. Polaris Security — Checklist de Vistoria CFTV (57 itens) + Mapa Isométrico de Instalação (`previsto` × `final`)** | **A** | **Não** (Custo zero de API) | **SIM (Imediata — Venda B2B / Projetos CFTV / Laudos)** | [polaris.php](file:///c:/Users/User/Downloads/Projeto%20driving/polaris.php#L1595-L1976). Ferramenta pronta para vender projetos, vistorias, laudos de conformidade LGPD e entregas técnicas de CFTV. Validado em [mapa_isometrico_test.sh](file:///c:/Users/User/Downloads/Projeto%20driving/tests/mapa_isometrico_test.sh). |
| **4. Biblioteca de 43 Guias Técnicos Passo a Passo + Acervo Público de Sobrevivência/Emergência + Devocional Diário** | **A** | **Não** (Custo zero de API) | **SIM (Imediata — Produto de Entrada / Retenção)** | `guias/*.html` (43 guias), `acervo-publico.json`, [polaris.php](file:///c:/Users/User/Downloads/Projeto%20driving/polaris.php#L6199-L6254), [polaris.php](file:///c:/Users/User/Downloads/Projeto%20driving/polaris.php#L7660-L7855). Validado em [play_test.sh](file:///c:/Users/User/Downloads/Projeto%20driving/tests/play_test.sh), [guias_nao_genericos_test.sh](file:///c:/Users/User/Downloads/Projeto%20driving/tests/guias_nao_genericos_test.sh) e [acervo_curadoria_test.sh](file:///c:/Users/User/Downloads/Projeto%20driving/tests/acervo_curadoria_test.sh). |
| **5. Agentes de Negócio Determinísticos (Sem Custo de IA): `fechamento-mensal`, `analisador-funil`, `radar-concorrentes`, `briefing-agenda`, `arquivador-comprovantes`, `email-triagem`, `piloto-do-dia`, `vigia-servicos`** | **A** | **Não** (Usam regras puras, iCal gratuito, HTTPS direto e IMAP Gmail gratuito) | **SIM (Imediata — Pacote B2B / Gestão Executiva)** | [polaris.php](file:///c:/Users/User/Downloads/Projeto%20driving/polaris.php#L10379-L12260), [LEIA-AGENTES.md](file:///c:/Users/User/Downloads/Projeto%20driving/LEIA-AGENTES.md#L1-L225). 8 dos 11 agentes **não consomem nenhum centavo de Anthropic/OpenAI**! Validados por [livro_fechamento_test.sh](file:///c:/Users/User/Downloads/Projeto%20driving/tests/livro_fechamento_test.sh), [analisador_funil_test.sh](file:///c:/Users/User/Downloads/Projeto%20driving/tests/analisador_funil_test.sh), [radar_concorrentes_test.sh](file:///c:/Users/User/Downloads/Projeto%20driving/tests/radar_concorrentes_test.sh), [briefing_agenda_test.sh](file:///c:/Users/User/Downloads/Projeto%20driving/tests/briefing_agenda_test.sh) e [arquivador_comprovantes_test.sh](file:///c:/Users/User/Downloads/Projeto%20driving/tests/arquivador_comprovantes_test.sh). |
| **6. Polaris Blog (`/blog/` + `/blog/blog-admin.html`)** | **A** | **Não** (Custo zero de API e sem SQL) | **SIM (Atração Orgânica / SEO para `planos.html`)** | [blog/index.html](file:///c:/Users/User/Downloads/Projeto%20driving/blog/index.html), [blog/blog-admin.html](file:///c:/Users/User/Downloads/Projeto%20driving/blog/blog-admin.html), [polaris.php](file:///c:/Users/User/Downloads/Projeto%20driving/polaris.php#L6565-L6865). Validado em [blog_test.sh](file:///c:/Users/User/Downloads/Projeto%20driving/tests/blog_test.sh). |
| **7. Stars Polaris Community + Growth Intelligence (Páginas, Grupos, Vitrines, Campanhas e Captura de Leads com Consentimento LGPD)** | **A** *(requer apenas MySQL local/servidor)* | **Não** (Custo zero de API externa) | **SIM (Imediata — Geração de Leads e Comunidade VIP)** | [community/index.html](file:///c:/Users/User/Downloads/Projeto%20driving/community/index.html), [growth/core.php](file:///c:/Users/User/Downloads/Projeto%20driving/growth/core.php), [growth/inteligencia.php](file:///c:/Users/User/Downloads/Projeto%20driving/growth/inteligencia.php), [polaris.php](file:///c:/Users/User/Downloads/Projeto%20driving/polaris.php#L9450-L10360). Validado em [rede_social_test.sh](file:///c:/Users/User/Downloads/Projeto%20driving/tests/rede_social_test.sh). |
| **8. Radar Stars Polaris + Mapa Viário OSM (`/radar/` + `mapas/get_vias.php`)** | **A** | **Não** (Usa Open-Meteo e Overpass OSM públicos e gratuitos) | **SIM (Diferencial Competitivo dos Planos Pagos)** | [radar/index.html](file:///c:/Users/User/Downloads/Projeto%20driving/radar/index.html), [radar_comum.php](file:///c:/Users/User/Downloads/Projeto%20driving/radar_comum.php), [mapas/get_vias.php](file:///c:/Users/User/Downloads/Projeto%20driving/mapas/get_vias.php). |
| **9. PolarisMart — Venda de Produtos Próprios (`tipo = 'interno'`) com Saldo da Carteira + Polaris Club** | **B** | **Não** (Usa saldo já creditado via Mercado Pago) | **SIM (Assim que `POLARIS_MART_DINHEIRO_REAL = true`)** | [polaris.php](file:///c:/Users/User/Downloads/Projeto%20driving/polaris.php#L2552-L2740), [api/club/beneficios.php](file:///c:/Users/User/Downloads/Projeto%20driving/api/club/beneficios.php). Reserva atômica de estoque, idempotência server-side e estorno automático validados em [mart_test.sh](file:///c:/Users/User/Downloads/Projeto%20driving/tests/mart_test.sh) e [club_beneficios_test.sh](file:///c:/Users/User/Downloads/Projeto%20driving/tests/club_beneficios_test.sh). |
| **10. Polaris AI (Chat Claude/GPT/Gemini, Visão, Geração de Imagem DALL-E 3 e Vídeo Veo 3.1) + Agentes com IA (`rascunho-estilo`, `pos-reuniao`)** | **B** | **Sim** (`ANTHROPIC_API_KEY`, `OPENAI_API_KEY`, `GEMINI_API_KEY`) | **SIM (Core dos Planos Pro R$ 39,90, Plus R$ 84,90, Premium R$ 139,90 e Recargas R$ 19,90–R$ 99,90)** | [polaris.php](file:///c:/Users/User/Downloads/Projeto%20driving/polaris.php#L6488-L6560), [polaris.php](file:///c:/Users/User/Downloads/Projeto%20driving/polaris.php#L13700-L14300). Protegido por tetos diários e mensais (`$PLANOS_DEFINICAO`), reserva de 30% no Fundo de Infra e alerta automático de saldo baixo nos fornecedores (`polaris_avisar_master_insumo()`). |
| **11. Polaris Voz Premium (ElevenLabs)** | **B** | **Sim** (`ELEVENLABS_API_KEY` + `ELEVENLABS_VOICE_ID_*`) | **SIM (Upsell nos Planos Pagos; fallback gratuito via navegador)** | [polaris.php](file:///c:/Users/User/Downloads/Projeto%20driving/polaris.php#L8171-L8369). Possui teto diário separado (`limite_voz`) e cache em disco para frases do sistema (`VOZ_CACHE_DIR`). Sem a chave, opera a custo zero com a voz nativa do navegador. |
| **12. Governed Executor + Conectores Pessoais (Gmail, Discord, Telegram, Sheets, Steam) + OpenWA** | **B** | **Opcional** (Gmail/Discord/Telegram/Steam são gratuitos; Z-API/Meta/Bling são do cliente/empresa) | **SIM (Diferencial dos Planos Plus R$ 84,90 e Premium R$ 139,90 + B2B)** | [governed-executor/php/Gateway.php](file:///c:/Users/User/Downloads/Projeto%20driving/governed-executor/php/Gateway.php), [conector-worker.php](file:///c:/Users/User/Downloads/Projeto%20driving/conector-worker.php), [openwa.php](file:///c:/Users/User/Downloads/Projeto%20driving/openwa.php). Validado em [ge_aprovacao_test.sh](file:///c:/Users/User/Downloads/Projeto%20driving/tests/ge_aprovacao_test.sh) e [openwa_test.sh](file:///c:/Users/User/Downloads/Projeto%20driving/tests/openwa_test.sh). |
| **13. Chamadas em Tempo Real (`nest-chamadas` WebRTC / Agora.io)** | **B** | **Opcional** (WebRTC P2P requer STUN/TURN; Agora.io requer `POLARIS_API_URL`) | **SIM (Add-on / Planos Pagos)** | [nest-chamadas/src/calls.gateway.ts](file:///c:/Users/User/Downloads/Projeto%20driving/nest-chamadas/src/calls.gateway.ts), [nest-chamadas/public/index.html](file:///c:/Users/User/Downloads/Projeto%20driving/nest-chamadas/public/index.html), [polaris.php](file:///c:/Users/User/Downloads/Projeto%20driving/polaris.php#L7890-L8154). Requer processo Node `:2705` ativo no servidor e servidor TURN para redes restritas. |
| **14. Polaris Play — Streaming HLS/IPTV (`play/`)** | **B / C** | **Não** (Usa `ffmpeg` local no servidor) | **SIM (Quando abastecido com vídeos próprios/licenciados)** | [play/PlayController.php](file:///c:/Users/User/Downloads/Projeto%20driving/play/PlayController.php), [play/StreamController.php](file:///c:/Users/User/Downloads/Projeto%20driving/play/StreamController.php), [play/hls.php](file:///c:/Users/User/Downloads/Projeto%20driving/play/hls.php). Código seguro e pronto; exige popular `polaris_videos` com acervo próprio da Macedo Stars. |
| **15. Autonomous Commerce (`growth/comercio.php`) + Creators (`growth/creators.php`) + Revenue Engine Interno (`growth/receita.php`)** | **C** | **Não** | **SIM (Operação Assistida por Admin)** | [growth/comercio.php](file:///c:/Users/User/Downloads/Projeto%20driving/growth/comercio.php#L165-L235), [growth/creators.php](file:///c:/Users/User/Downloads/Projeto%20driving/growth/creators.php#L192-L214), [growth/receita.php](file:///c:/Users/User/Downloads/Projeto%20driving/growth/receita.php#L18-L63). Pedidos, assinaturas de criadores e gorjetas funcionam no MySQL, mas exigem confirmação manual de pagamento pelo Admin (`cg_pedido_confirmar_pagamento`, `cg_assinatura_confirmar`, `cg_gorjeta_confirmar`) e repasse manual. |
| **16. Polaris Bank — Saque Pix (`pix_saque`), Depósito BRCode Estático (`pix_deposito`) e Transferência PLC (`transferir`)** | **C** | Depende de PSP Pix de Payout para saque automático | **Parcial** (Apenas resgate de pontos `rewards_resgatar` e transferência interna PLC quando `POLARIS_BANK_DINHEIRO_REAL = true`) | [bank/BankController.php](file:///c:/Users/User/Downloads/Projeto%20driving/bank/BankController.php#L101-L149), [bank/NullPayoutGateway.php](file:///c:/Users/User/Downloads/Projeto%20driving/bank/NullPayoutGateway.php). Saque Pix não deve ser prometido como automático até substituir `NullPayoutGateway` por integração real de payout bancário. |
| **17. Satélites Externos Fora Deste Repositório (`Stars Polaris Studio`, `Live Location Node`, `Servidor 3D Área de Jogos`, `VMS Stars-Polaris Câmeras`)** | **D** | Depende da hospedagem de cada serviço externo | **Apenas se os repositórios externos estiverem publicados** | [polaris-portal.js](file:///c:/Users/User/Downloads/Projeto%20driving/polaris-portal.js#L48-L57), [growth/distribuicao.php](file:///c:/Users/User/Downloads/Projeto%20driving/growth/distribuicao.php#L19-L28), [polaris.php](file:///c:/Users/User/Downloads/Projeto%20driving/polaris.php#L1807-L1815). As pontes de autenticação e API no PHP estão prontas, mas os serviços externos não fazem parte deste repositório. |
| **18. Cartões `"Em Breve"` do Portal 3D (`Tender Intelligence`, `Polaris Music`, `Demanda Produzida`, `Máquinas Programadas`)** | **E** | N/A | **NÃO (Apenas Roadmap Visual)** | [polaris-portal.js](file:///c:/Users/User/Downloads/Projeto%20driving/polaris-portal.js#L51-L55). Aparecem apenas como vitrine futura no Portal 3D (`estado: 'Em breve'`). |

---

### 5.2 Destaque Estratégico: O Que Pode Gerar Receita Imediatamente SEM Depender de Novas APIs Pagas

Mesmo antes de ligar créditos altos em provedores externos de IA/Voz (ou operando com custo zero de API de terceiros), a **Macedo Stars** já possui **6 frentes de receita imediata** 100% funcionais no código atual:

1. **Vitrine de Afiliados no Polaris Mart + Banners Contextuais (`CatalogService` + `AffiliateMasterService` + `ContextualInjectorService`):**
   - Cadastrar infoprodutos e produtos físicos parceiros (`tipo = 'afiliado'`, links `https://` Hotmart, Kiwify, Eduzz, Monetizze, WooCommerce) em `produtos.json` / `polaris_mart_products`.
   - **Custo de API:** **R$ 0,00**. Não exige nem mesmo ligar `POLARIS_MART_DINHEIRO_REAL`, pois o checkout ocorre na página da plataforma parceira com o código de afiliado da Macedo Stars e o webhook autenticado (`WebhookSecurity.php`) credita pontos/recompensas automaticamente.
2. **Venda B2B / Consultoria e Implantação com o Módulo Polaris Security (CFTV & Conformidade LGPD):**
   - Comercializar projetos de videomonitoramento, auditoria de segurança física e adequação LGPD utilizando o **Checklist Profissional de 9 Seções (57 itens)** + **Editor de Mapa Isométrico (`previsto` × `final`)** ([polaris.php](file:///c:/Users/User/Downloads/Projeto%20driving/polaris.php#L1595-L1976)) como entregável executivo ao cliente empresarial.
   - **Custo de API:** **R$ 0,00**.
3. **Suite Executiva de Agentes Determinísticos (Gestão Financeira, Funil e Inteligência Competitiva):**
   - Comercializar acesso administrativo/empresarial aos 8 agentes que rodam **100% sem custo de LLM**:
     - **Livro de Lançamentos + Fechamento Mensal + Arquivador de Comprovantes PDF** (organização financeira automática via Gmail IMAP gratuito);
     - **Radar de Concorrentes** (monitoramento automático de preços e títulos de até 20 concorrentes via HTTPS);
     - **Analisador de Ganchos e Funil** (diagnóstico matemático de criativos e conversão);
     - **Briefing de Agenda iCal** + **Piloto do Dia** + **Vigia de Serviços**.
   - **Custo de API:** **R$ 0,00**.
4. **Comunidade VIP, Vitrines, Páginas e Geração de Leads Qualificados (`Stars Polaris Community` + `Growth Intelligence`):**
   - Monetizar acesso a grupos fechados, páginas oficiais, vitrines de ofertas e captura de leads com consentimento LGPD (`cg_interesse`) + assinaturas de criadores (`cg_assinatura_criar`) e pedidos assistidos (`cg_pedido_criar`) liquidados via link/Pix Mercado Pago.
   - **Custo de API:** **R$ 0,00** (usa apenas o MySQL da própria hospedagem).
5. **Assinatura de Conteúdo Prático: 43 Guias Interativos + Vídeo-Guias (`PlayView`) + Acervo de Emergência/Sobrevivência + Radar:**
   - Todo o acervo de 43 guias passo a passo, capítulos interativos, vídeo-guias (`.mp4` próprios hospedados no servidor), manuais públicos curados e o **Radar Stars Polaris** (clima, alertas e proximidade) rodam com **custo marginal zero por usuário**.
6. **Planos de Assinatura (`Pro R$ 39,90`, `Plus R$ 84,90`, `Premium R$ 139,90`) e Recargas de Saldo (`R$ 19,90`, `R$ 49,90`, `R$ 99,90`) via Mercado Pago:**
   - O funil [landing.html](file:///c:/Users/User/Downloads/Projeto%20driving/landing.html) → [planos.html](file:///c:/Users/User/Downloads/Projeto%20driving/planos.html) → [checkout_self_service.php](file:///c:/Users/User/Downloads/Projeto%20driving/checkout_self_service.php) → [conectores.php](file:///c:/Users/User/Downloads/Projeto%20driving/conectores.php) já recebe Pix e Cartão automaticamente, retém **30% no Fundo de Infraestrutura (`FUNDO_INFRA_PERCENTUAL`)** para cobrir o consumo de IA dos próprios pagantes e bloqueia qualquer consumo acima dos tetos (`$PLANOS_DEFINICAO`).


---

## 3. Ficha Comercial Obrigatória de Cada Produto (14 Pontos Obrigatórios)

Abaixo estão as **Fichas Comerciais e Técnicas Completas (14 pontos obrigatórios)** para **cada um dos produtos, módulos, suites de agentes e itens inventariados na Seção 1**, baseadas exclusivamente nas evidências reais do código-fonte.

---

### Ficha 01 — Polaris Original / Home, Portal Espacial 3D & Design System (`PolarisTelas`)

- **(1) Nome comercial:** Stars Polaris Home & Portal Espacial 3D
- **(2) O que entrega ao cliente:** Um hub visual imersivo com Globo Terrestre 3D interativo em WebGL (texturas NASA em domínio público), anel orbital de acesso rápido aos 20 módulos do ecossistema, painel de presença em tempo real, notificações, perfil público com avatar, memória privada ("Sobre mim"), devocional diário e 22 formulários rápidos de ação (`PolarisTelas`).
- **(3) Público comprador:** Todos os assinantes pessoa física (planos Free, Pro, Plus, Premium), famílias (com controle parental nativo) e operadores B2B da Macedo Stars.
- **(4) Problema que resolve:** Elimina a dispersão de dezenas de ferramentas soltas (chat, banco, loja, segurança, comunidade, chamadas, radar, guias) unificando tudo em uma única interface responsiva e com proteção infantil automática no menu e no portal.
- **(5) Funcionalidades efetivamente implementadas (arquivos/funções):**
  - Globo 3D WebGL (`Terra()`) e campo estelar (`Ceu()`) com modos completo, leve e movimento reduzido em [polaris-portal.js](file:///c:/Users/User/Downloads/Projeto%20driving/polaris-portal.js#L177-L228).
  - Sistema de 20 módulos e 22 formulários conectados ao backend (`FORMS` e `MODULOS`) em [polaris-telas.js](file:///c:/Users/User/Downloads/Projeto%20driving/polaris-telas.js#L31-L550).
  - Aplicação automática de proteção infantil na UI (`aplicarPIMenu()`, `bloqueadoPI()`) sincronizada com `protecao_infantil_ver` em [polaris-portal.js](file:///c:/Users/User/Downloads/Projeto%20driving/polaris-portal.js#L94-L175).
  - Perfil público e upload de avatar (`salvar_meu_perfil`, `ver_perfis`), memória privada cifrada (`salvar_sobre_mim`, `ver_sobre_mim`) e devocional diário offline (`versiculo_do_dia`, 30 versículos ACF) em [polaris.php](file:///c:/Users/User/Downloads/Projeto%20driving/polaris.php#L6086-L6254).
- **(6) Funcionalidades testadas com evidências (`tests/*`):**
  - [tests/portal_espacial_test.sh](file:///c:/Users/User/Downloads/Projeto%20driving/tests/portal_espacial_test.sh), [tests/versao_build_test.sh](file:///c:/Users/User/Downloads/Projeto%20driving/tests/versao_build_test.sh), [tests/contraste_temas_test.sh](file:///c:/Users/User/Downloads/Projeto%20driving/tests/contraste_temas_test.sh), [tests/alvos_toque_test.sh](file:///c:/Users/User/Downloads/Projeto%20driving/tests/alvos_toque_test.sh), [tests/protecao_infantil_test.sh](file:///c:/Users/User/Downloads/Projeto%20driving/tests/protecao_infantil_test.sh).
- **(7) Funcionalidades parciais ou demonstrativas:**
  - Os 7 cartões do carrossel `"Em breve"` sem URL ativa (`Stars Polaris Studio`, `Revenue Engine`, `Autonomous Commerce`, `Tender Intelligence`, `Polaris Music`, `Demanda Produzida`, `Máquinas Programadas` em [polaris-portal.js](file:///c:/Users/User/Downloads/Projeto%20driving/polaris-portal.js#L48-L57)) são vitrines informativas e não abrem módulos em produção.
- **(8) Dependências técnicas e serviços externos:**
  - Apenas PHP 8+ e arquivos JSON em `polaris-secrets/`. Não depende de nenhuma API externa nem de MySQL para o carregamento do Portal, Perfil, Sobre Mim, Notificações e Versículo do Dia.
- **(9) Custo operacional estimado e custos variáveis:**
  - **Custo variável de API:** **US$ 0,00** (100% executado localmente no servidor e navegador WebGL).
  - **Custo de infra:** Incluso na hospedagem web padrão (~1,5 MB de assets estáticos cacheáveis).
- **(10) Modelo de monetização recomendado:** Porta de entrada (Freemium) e vitrine de upsell visual para os planos pagos (`Pro R$ 39,90`, `Plus R$ 84,90`, `Premium R$ 139,90`) e para licenciamento White-Label B2B.
- **(11) Como vender:** Demonstrar a experiência visual do Portal 3D em vídeos curtos (Reels/TikTok/YouTube) e na `landing.html`, posicionando o Stars Polaris como um "Sistema Operacional Pessoal e Empresarial".
- **(12) Como cobrar:** Embutido em todos os planos de assinatura e como taxa de setup em projetos White-Label.
- **(13) Potencial de receita recorrente:** **Alto (Indireto/Retenção)** — reduz churn e aumenta a conversão de módulos adicionais visíveis no anel orbital.
- **(14) O que falta para começar a comercializar:** **Nada (Classe A).** Já está 100% pronto, compilado e empacotado.

---

### Ficha 02 — Polaris AI (Chat Multimodal, Memória Cifrada, Visão, Documentos, Imagem DALL-E 3 & Vídeo Veo 3.1)

- **(1) Nome comercial:** Polaris AI — Assistente Multimodal com Memória Criptografada e Estúdio de Mídia
- **(2) O que entrega ao cliente:** Assistente de IA em português com memória persistente criptografada por usuário (`AES-256-CBC + HMAC-SHA256`), histórico navegável por tópicos com busca em texto decifrado, lixeira de 30 dias, análise de imagens/documentos, busca na web, geração de imagens (`DALL-E 3`), geração de vídeos (`Google Veo 3.1`), biblioteca pessoal privada (`até 20 MB/arquivo`) e contexto financeiro real da conta (`polaris_contexto_ecossistema()`).
- **(3) Público comprador:** Profissionais autônomos, criadores de conteúdo, estudantes, famílias (com modo infantil seguro e supervisão parental art. 14 LGPD) e pequenas empresas.
- **(4) Problema que resolve:** Substitui múltiplas assinaturas caras em dólar (ChatGPT Plus US$ 20, Claude Pro US$ 20, geradores de imagem/vídeo avulsos) por uma assinatura única em reais (`R$ 39,90` a `R$ 139,90`) com memória privada criptografada e recargas pré-pagas a partir de `R$ 19,90`.
- **(5) Funcionalidades efetivamente implementadas (arquivos/funções):**
  - Roteamento multi-provedor (Anthropic Claude + fallback automático para OpenAI / Gemini em falha de cobrança, capacidade, rede ou modelo) via `polaris_classificar_falha_ia()` e `polaris_falha_ia_permite_reserva()` em [polaris.php](file:///c:/Users/User/Downloads/Projeto%20driving/polaris.php#L6488-L6541).
  - Observabilidade opcional via Portkey (`polaris_llm_endpoint()`, `polaris_llm_headers()`, linhas `6444-6466`).
  - Memória contínua cifrada (`MEMORY_FILE`) e histórico por conversa em MySQL (`historico_conversas`, `ver_conversa`, `renomear_conversa`, `apagar_conversa`) em [polaris.php](file:///c:/Users/User/Downloads/Projeto%20driving/polaris.php#L8412-L8600).
  - Geração de imagem (`gerar_imagem`, descontando `IMAGE_GEN_COST_USD = 0.04`) e vídeo (`gerar_video` / `status_video`, descontando `VIDEO_GEN_COST_LITE_USD = 0.40`, `FAST = 0.80` ou `PADRAO = 3.20`) em [polaris.php](file:///c:/Users/User/Downloads/Projeto%20driving/polaris.php#L13950-L14300).
  - Cofre de arquivos pessoais (`upload_arquivo_pessoal`, `ver_meus_arquivos`, `baixar_arquivo_pessoal`, `remover_arquivo_pessoal`) em [polaris.php](file:///c:/Users/User/Downloads/Projeto%20driving/polaris.php#L6335-L6401).
- **(6) Funcionalidades testadas com evidências (`tests/*`):**
  - [tests/insumo_ia_test.sh](file:///c:/Users/User/Downloads/Projeto%20driving/tests/insumo_ia_test.sh), [tests/astra_contexto_test.sh](file:///c:/Users/User/Downloads/Projeto%20driving/tests/astra_contexto_test.sh), [tests/historico_privacidade_test.sh](file:///c:/Users/User/Downloads/Projeto%20driving/tests/historico_privacidade_test.sh), [tests/orcamento_mensal_test.sh](file:///c:/Users/User/Downloads/Projeto%20driving/tests/orcamento_mensal_test.sh), [tests/aviso_teto_test.sh](file:///c:/Users/User/Downloads/Projeto%20driving/tests/aviso_teto_test.sh), [tests/nome_no_prompt_test.sh](file:///c:/Users/User/Downloads/Projeto%20driving/tests/nome_no_prompt_test.sh).
- **(7) Funcionalidades parciais ou demonstrativas:** Nenhuma funcionalidade é mock; todas as chamadas batem nas APIs reais dos provedores configurados.
- **(8) Dependências técnicas e serviços externos:**
  - `ANTHROPIC_API_KEY` (principal), `OPENAI_API_KEY` (imagens DALL-E + reserva de texto), `GEMINI_API_KEY` (vídeos Veo 3.1 + reserva), `PORTKEY_API_KEY` (opcional) e banco MySQL (`conversas`, `mensagens`).
- **(9) Custo operacional estimado e custos variáveis:**
  - **Custo típico modelado (`$PLANOS_CUSTO_TIPICO_BRL`):** Pro = **R$ 12,75/mês** (`US$ 2,50`); Plus = **R$ 28,05/mês** (`US$ 5,50`); Premium = **R$ 45,90/mês** (`US$ 9,00`).
  - **Pior caso mensal (se o usuário consumir 100% de `limite_mes`):** Free = `US$ 4,00`; Pro = `US$ 16,25`; Plus = `US$ 35,75`; Premium = `US$ 58,50`.
  - **Custos unitários de mídia:** `US$ 0,04`/imagem e `US$ 0,40` a `US$ 3,20`/vídeo.
- **(10) Modelo de monetização recomendado:** Assinatura mensal escalonada (`Pro R$ 39,90`, `Plus R$ 84,90`, `Premium R$ 139,90`) + Pacotes de Recarga pré-pagos (`R$ 19,90`, `R$ 49,90`, `R$ 99,90`) para consumo extra de imagem e vídeo.
- **(11) Como vender:** Oferta direta em `/landing.html` e `/planos.html` destacando economia em relação a assinaturas em dólar, privacidade criptografada e controle familiar.
- **(12) Como cobrar:** Pix ou Cartão via Mercado Pago no `checkout_self_service.php` (para planos) e em `Saldo → Comprar Saldo Extra` (para recargas avulsas).
- **(13) Potencial de receita recorrente:** **Muito Alto (Produto Âncora B2C/B2B)** — gera tanto receita mensal de assinatura quanto recompras frequentes de créditos de mídia.
- **(14) O que falta para começar a comercializar:** **(Classe B)** Inserir as chaves rotacionadas de produção (`ANTHROPIC_API_KEY`, `OPENAI_API_KEY`, `GEMINI_API_KEY`) no `polaris-secrets/config.php` com saldo pré-carregado nos provedores.

---

### Ficha 03 — Polaris Voz (Síntese Neural ElevenLabs + Cache Inteligente + Fallback Nativo)

- **(1) Nome comercial:** Polaris Voz Neural
- **(2) O que entrega ao cliente:** Leitura em voz alta humanizada em português de qualquer resposta da IA ou texto digitado, com 3 timbres (`lairjose`, `yuri`, `adriano`), 3 modelos (`flash`, `turbo`, `multilingue`), cache perpétuo para frases do sistema e degradação transparente para a voz nativa do dispositivo quando o limite diário é atingido.
- **(3) Público comprador:** Assinantes em trânsito (motoristas, executivos), pessoas com deficiência visual ou dificuldade de leitura e usuários dos planos Pro, Plus e Premium.
- **(4) Problema que resolve:** Permite interagir com o assistente sem olhar para a tela, mantendo o custo de síntese neural estritamente controlado por um teto diário separado (`limite_voz`).
- **(5) Funcionalidades efetivamente implementadas (arquivos/funções):**
  - Handler `gerar_voz` em [polaris.php](file:///c:/Users/User/Downloads/Projeto%20driving/polaris.php#L8171-L8369): truncamento de segurança em 800 caracteres (`8182-8184`), resolução dinâmica de `ELEVENLABS_VOICE_ID_*` (`8188-8209`), cache MD5 em disco para 17 frases fixas (`VOZ_CACHE_DIR`, `8242-8276`) e contabilização separada no provedor `'elevenlabs_voz'` (`8355-8356`).
  - Pipeline Python offline `voice_pipeline.py` (`Faster-Whisper` STT + `Piper` TTS com limites `MAX_AUDIO_BYTES = 25 MB` e `MAX_TTS_CHARS = 5000`).
- **(6) Funcionalidades testadas com evidências (`tests/*`):**
  - [tests/orcamento_mensal_test.sh](file:///c:/Users/User/Downloads/Projeto%20driving/tests/orcamento_mensal_test.sh), [tests/aviso_teto_test.sh](file:///c:/Users/User/Downloads/Projeto%20driving/tests/aviso_teto_test.sh) e validação de retorno HTTP `503 voz_premium_nao_configurada` no Lote 5.
- **(7) Funcionalidades parciais ou demonstrativas:**
  - O script `voice_pipeline.py` (Whisper + Piper local) é um utilitário Python standalone e não está conectado via HTTP ao `polaris.php` (que usa ElevenLabs + fallback `window.speechSynthesis` do navegador).
- **(8) Dependências técnicas e serviços externos:**
  - Para voz gratuita: **Nenhuma** (usa `window.speechSynthesis` do navegador).
  - Para voz neural premium: `ELEVENLABS_API_KEY` e ao menos um `ELEVENLABS_VOICE_ID_*` (`LAIRJOSE`, `YURI` ou `ADRIANO`) em `polaris-secrets/config.php`.
- **(9) Custo operacional estimado e custos variáveis:**
  - Modelo `flash` / `turbo`: **`US$ 0,00009` por caractere** (~US$ 0,072 por resposta máxima de 800 caracteres).
  - Modelo `multilingue`: **`US$ 0,00018` por caractere**.
  - Teto diário por plano (`$PLANOS_DEFINICAO`): Free = `US$ 0,05/dia`; Pro = `US$ 0,12/dia`; Plus = `US$ 0,25/dia`; Premium = `US$ 0,40/dia`.
- **(10) Modelo de monetização recomendado:** Incluso com franquia diária crescente nos planos Pro/Plus/Premium (modelo `flash` nos planos de entrada e `multilingue` como diferencial exclusivo do plano Premium).
- **(11) Como vender:** Destacar o modo mãos-livres ("Converse com o Polaris dirigindo ou trabalhando") como benefício dos planos pagos.
- **(12) Como cobrar:** Embutido na mensalidade dos planos (com trava dura de teto diário e mensal para nunca gerar prejuízo).
- **(13) Potencial de receita recorrente:** **Médio-Alto** (forte argumento de retenção e diferenciação de tier).
- **(14) O que falta para começar a comercializar:** **(Classe A com voz nativa / Classe B com ElevenLabs)** Já funciona gratuitamente com a voz do navegador; para ativar a voz neural, basta definir `ELEVENLABS_API_KEY` e `ELEVENLABS_VOICE_ID_*` no `config.php`.

---

### Ficha 04 — Polaris Security / Central de Monitoramento CFTV & Vistoria Técnica

- **(1) Nome comercial:** Polaris Security — Gestão de Projetos CFTV, Vistoria Técnica e Conformidade LGPD
- **(2) O que entrega ao cliente:** Sistema completo de auditoria, planejamento e aceite técnico de instalações de câmeras/NVR: checklist estruturado em **9 seções e 57 itens auditáveis**, editor visual de **Mapa Isométrico de Câmeras em 2 camadas** (`previsto` na planta vs. `final` pós-obra, com coordenadas X/Y, altura 2m–8m, direção 0°–360°, abertura 20°–140° e paredes) e sincronização automática de status de câmeras e gravações com servidor VMS.
- **(3) Público comprador:** Integradores de segurança eletrônica, empresas de engenharia/monitoramento, condomínios, indústrias, varejo e clientes B2B/B2G da Macedo Stars.
- **(4) Problema que resolve:** Padroniza projetos de CFTV, evita pontos cegos e falhas de instalação (senhas padrão, NVR exposto sem VPN, falta de placa LGPD, divergência entre planta e obra) e gera prova documental rastreável para vistoria e aceite do cliente.
- **(5) Funcionalidades efetivamente implementadas (arquivos/funções):**
  - Checklist de 9 seções (`1_levantamento` a `9_aceite`, 57 itens) em `polaris_monitoramento_checklist()` ([polaris.php](file:///c:/Users/User/Downloads/Projeto%20driving/polaris.php#L1598-L1712)).
  - Leitura e marcação auditada (`monitoramento_status`, `monitoramento_marcar`) em [polaris.php](file:///c:/Users/User/Downloads/Projeto%20driving/polaris.php#L1724-L1788).
  - Editor de Mapa Isométrico (`monitoramento_mapa_ler`, `monitoramento_mapa_salvar`) que marca automaticamente os itens `1.8` (mapa previsto) e `8.1` (mapa final) ao salvar câmeras ([polaris.php](file:///c:/Users/User/Downloads/Projeto%20driving/polaris.php#L1914-L1976)).
  - Conector VMS (`polaris_stars_polaris_chamar()`, `monitoramento_sincronizar`) que autentica em `/auth/login`, consulta `/cameras` e `/recordings` e marca automaticamente os itens `9.1`, `6.2`, `9.2` e `6.4` ([polaris.php](file:///c:/Users/User/Downloads/Projeto%20driving/polaris.php#L1807-L2034)).
- **(6) Funcionalidades testadas com evidências (`tests/*`):**
  - [tests/mapa_isometrico_test.sh](file:///c:/Users/User/Downloads/Projeto%20driving/tests/mapa_isometrico_test.sh), [tests/config_documentado_test.sh](file:///c:/Users/User/Downloads/Projeto%20driving/tests/config_documentado_test.sh).
- **(7) Funcionalidades parciais ou demonstrativas:**
  - A sincronização automática (`monitoramento_sincronizar`) requer um servidor externo Stars-Polaris VMS acessível via `STARS_POLARIS_API_URL`; sem ele, todos os 57 itens e o Mapa Isométrico operam manualmente com 100% de funcionalidade.
- **(8) Dependências técnicas e serviços externos:**
  - **Nenhuma** para o Checklist e Mapa Isométrico (100% PHP + `monitoramento-status.json` e `monitoramento-mapa.json`).
  - Opcional: `STARS_POLARIS_API_URL`, `STARS_POLARIS_SERVICE_EMAIL`, `STARS_POLARIS_SERVICE_SENHA` para leitura automática de NVR/VMS.
- **(9) Custo operacional estimado e custos variáveis:**
  - **Custo variável de API:** **US$ 0,00**.
- **(10) Modelo de monetização recomendado:**
  1. **Venda de Projeto / Laudo de Vistoria Técnica CFTV** (cobrança por projeto ou por câmera mapeada);
  2. **Assinatura B2B de Gestão e Conformidade de Unidades** (mensalidade por unidade/planta monitorada);
  3. **Licenciamento para Integradores de Segurança Eletrônica** (acesso Admin por integrador).
- **(11) Como vender:** Abordagem consultiva B2B para empresas, condomínios e órgãos públicos, apresentando o Mapa Isométrico (`previsto` × `final`) e o relatório de 57 pontos de conformidade técnica e LGPD.
- **(12) Como cobrar:** Link de pagamento Mercado Pago (`mp_criar_link_pagamento`), Pix direto ou contrato B2B mensal.
- **(13) Potencial de receita recorrente:** **Alto (Ticket Médio B2B elevado e custo marginal zero).**
- **(14) O que falta para começar a comercializar:** **Nada (Classe A).** Pode ser vendido e operado hoje mesmo sem nenhuma API paga.

---

### Ficha 05 — Polaris Live / Location & Mapa Global Viário OSM (`mapas/get_vias.php`)

- **(1) Nome comercial:** Polaris Live Location & Mapa Tático Viário
- **(2) O que entrega ao cliente:** Localização de membros autorizados e proteção familiar (pais visualizam a última posição dos filhos menores de 18 anos com registro de auditoria LGPD art. 14), combinada com visualização cartográfica Leaflet + malha viária detalhada via OpenStreetMap/Overpass (`mapas/get_vias.php`).
- **(3) Público comprador:** Famílias (acompanhamento seguro de filhos menores) e operações de campo/equipes externas da Macedo Stars.
- **(4) Problema que resolve:** Oferece localização familiar e operacional integrada à mesma conta do assistente, com governança rígida de privacidade (admin comum não vê crianças de terceiros; toda leitura de posição de menor é gravada na auditoria).
- **(5) Funcionalidades efetivamente implementadas (arquivos/funções):**
  - Atualização e consulta de coordenadas (`atualizar_localizacao`, `ver_localizacoes` com filtro de responsável legal e log `ver_localizacao_crianca`) em [polaris.php](file:///c:/Users/User/Downloads/Projeto%20driving/polaris.php#L2991-L3051).
  - Proxy de malha viária autenticado e com cache em disco (`GET mapas/get_vias.php?bbox=...`, limite `30 req/min`, área máxima `0.12°`, TLS verificado) em [mapas/get_vias.php](file:///c:/Users/User/Downloads/Projeto%20driving/mapas/get_vias.php#L1-L162).
  - Verificador servidor-a-servidor para o satélite de tempo real (`live_location_disponivel`, `live_location_verificar_acesso`) em [polaris.php](file:///c:/Users/User/Downloads/Projeto%20driving/polaris.php#L7350-L7425).
- **(6) Funcionalidades testadas com evidências (`tests/*`):**
  - [tests/protecao_infantil_test.sh](file:///c:/Users/User/Downloads/Projeto%20driving/tests/protecao_infantil_test.sh), [tests/lgpd_termos_test.sh](file:///c:/Users/User/Downloads/Projeto%20driving/tests/lgpd_termos_test.sh).
- **(7) Funcionalidades parciais ou demonstrativas:**
  - O mapa nativo (`atualizar_localizacao`/`ver_localizacoes` + `mapas/get_vias.php`) guarda apenas a **última posição** em `localizacoes.json`. O streaming contínuo por WebSocket (`POLARIS_LIVE_LOCATION_URL`) depende de um microsserviço Node externo que não reside neste repositório.
- **(8) Dependências técnicas e serviços externos:**
  - Overpass API pública (`overpass-api.de`, gratuita) com cache em disco local. Opcional: `GOOGLE_MAPS_API_KEY` e servidor externo `POLARIS_LIVE_LOCATION_URL`.
- **(9) Custo operacional estimado e custos variáveis:**
  - **US$ 0,00** usando OpenStreetMap/Overpass com cache local.
- **(10) Modelo de monetização recomendado:** Benefício incluído em planos Familiares / Plus / Premium e add-on para gestão de equipes externas.
- **(11) Como vender:** Posicionar como "Segurança Familiar com Conformidade LGPD" (pais acompanham filhos menores com transparência e auditoria).
- **(12) Como cobrar:** Incluso na assinatura mensal dos planos pagos.
- **(13) Potencial de receita recorrente:** **Médio** (aumenta retenção familiar multi-usuário).
- **(14) O que falta para começar a comercializar:** **(Classe A para o mapa nativo)** O módulo interno já funciona; para usar o satélite WebSocket externo (`POLARIS_LIVE_LOCATION_URL`), é necessário publicar o repositório Node separado apontando para `live_location_verificar_acesso`.

---

### Ficha 06 — Polaris Bank (Carteira USD, Extrato Selado SHA-256, Rewards, Ledger BRL & Polaris Coin PLC)

- **(1) Nome comercial:** Polaris Bank & Polaris Rewards (Carteira Digital, Programa de Pontos e Cripto-Ledger Interno)
- **(2) O que entrega ao cliente:**
  1. **Carteira de Créditos em Dólar (`saldos-extra.json`)** com conversão transparente para Reais (`COTACAO_USD_BRL = 5.10`) e recarga via Pix/Cartão Mercado Pago;
  2. **Extrato Imutável Selado por Hash Encadeado (`extrato.jsonl`)** com conferência criptográfica de integridade (`polaris_extrato_conferir()`);
  3. **Programa Polaris Points & Member-Get-Member (`rewards_*`)** com código de indicação único por usuário (`500 pontos` por indicação convertida, `100 pontos = R$ 1,00`);
  4. **Ledger Contábil de Partidas Dobradas em BRL (`LedgerService` MySQL)** e **Carteira Cripto Interna Polaris Coin (`PLC`, `WalletService`)** com chaves privadas cifradas (`AES-256 + HMAC`).
- **(3) Público comprador:** Todos os usuários do ecossistema que recarregam créditos de IA/mídia, compram no Polaris Mart ou participam do programa de indicações e recompensas.
- **(4) Problema que resolve:** Permite pré-pagamento de uso avulso sem cartão internacional, garante rastreabilidade contábil à prova de adulteração silenciosa (`extrato.jsonl` + triggers/locks) e fideliza clientes via cashback e indicações.
- **(5) Funcionalidades efetivamente implementadas (arquivos/funções):**
  - Carteira e Extrato Selado: `polaris_saldo_extra_de()`, `polaris_usar_saldo_extra()`, `polaris_adicionar_saldo_extra()`, `polaris_extrato_lancar()`, `polaris_extrato_ler()`, `polaris_extrato_conferir()` em [estado.php](file:///c:/Users/User/Downloads/Projeto%20driving/estado.php#L370-L652).
  - Programa Rewards e Indicação: `polaris_pontos_creditar()`, `polaris_pontos_debitar()`, `rewards_gerar_codigo_indicacao`, `rewards_minhas_indicacoes`, `rewards_saldo`, `rewards_resgatar`, `rewards_creditar_cashback`, `rewards_marcar_indicacao_convertida` em [polaris.php](file:///c:/Users/User/Downloads/Projeto%20driving/polaris.php#L2760-L2958).
  - Camada OOP (`BankController`, `LedgerService`, `WalletService`, `PolarisCoinLedger`, `RewardEngine`) em [bank/BankController.php](file:///c:/Users/User/Downloads/Projeto%20driving/bank/BankController.php#L1-L610).
- **(6) Funcionalidades testadas com evidências (`tests/*`):**
  - [tests/extrato_test.sh](file:///c:/Users/User/Downloads/Projeto%20driving/tests/extrato_test.sh), [tests/saldo_extra_test.sh](file:///c:/Users/User/Downloads/Projeto%20driving/tests/saldo_extra_test.sh), [tests/concorrencia_dinheiro_test.sh](file:///c:/Users/User/Downloads/Projeto%20driving/tests/concorrencia_dinheiro_test.sh), [tests/bank_ledger_test.sh](file:///c:/Users/User/Downloads/Projeto%20driving/tests/bank_ledger_test.sh), [tests/bank_trava_test.sh](file:///c:/Users/User/Downloads/Projeto%20driving/tests/bank_trava_test.sh), [tests/plc_test.sh](file:///c:/Users/User/Downloads/Projeto%20driving/tests/plc_test.sh), [tests/rewards_test.sh](file:///c:/Users/User/Downloads/Projeto%20driving/tests/rewards_test.sh).
- **(7) Funcionalidades parciais ou demonstrativas:**
  - `pix_saque` (`BankController.php:141-148`) usa `NullPayoutGateway` (registra o pedido como `'requested'` e reserva o saldo no MySQL, mas não envia Pix bancário externo sozinho).
  - `pix_deposito` (`BankController.php:101-139`) gera BRCode estático sem conciliação e está permanentemente desligado por `POLARIS_BANK_PIX_ATIVO = false` (a recarga Pix real é feita via `conectores.php` no Mercado Pago).
- **(8) Dependências técnicas e serviços externos:**
  - Para Carteira USD + Extrato JSONL + Rewards: PHP + `MERCADOPAGO_ACCESS_TOKEN` e `MERCADOPAGO_WEBHOOK_SECRET`.
  - Para `LedgerService` BRL: MySQL com `sql_polaris_bank/01..05`.
- **(9) Custo operacional estimado e custos variáveis:**
  - Taxa de processamento do Mercado Pago (~0,99% no Pix a ~4,99% no cartão) sobre cada recarga recebida.
  - Margem bruta embutida nos pacotes de recarga (`$PACOTES_SALDO_EXTRA`): **63,2% a 66,7%** antes do consumo de API.
- **(10) Modelo de monetização recomendado:** Venda de créditos pré-pagos (`R$ 19,90`, `R$ 49,90`, `R$ 99,90`) com spread cambial/operacional (~2,8x sobre o custo de API) + float financeiro de saldos pré-carregados.
- **(11) Como vender:** Oferta in-app contextual sempre que o usuário atingir 70% ou 100% do teto diário (`AVISO_TETO_PERCENTUAL = 0.70`) ou quiser comprar itens no Polaris Mart.
- **(12) Como cobrar:** Pix imediato (QR Code na tela) ou link Checkout Pro via Mercado Pago.
- **(13) Potencial de receita recorrente:** **Muito Alto** (microtransações recorrentes de alto margem).
- **(14) O que falta para começar a comercializar:**
  - **Carteira USD + Recargas MP:** **Pronta (Classe A/B)** — requer apenas tokens de produção do Mercado Pago.
  - **Resgate de Pontos (`rewards_resgatar`) e Transferência PLC:** Definir `POLARIS_BANK_DINHEIRO_REAL = true` no `config.php` quando desejar liberar o resgate de pontos acumulados.

---

### Ficha 07 — Polaris Mart (Marketplace Oficial, Vitrine de Afiliados & Recomendações Contextuais)

- **(1) Nome comercial:** Polaris Mart — Marketplace Integrado & Hub de Afiliados
- **(2) O que entrega ao cliente:** Loja oficial dentro do aplicativo com duas modalidades nativas:
  1. **Produtos Próprios / Internos (`tipo = 'interno'`):** compra em 2 cliques usando o saldo da carteira `Polaris Bank`, sem sair do app, com controle de estoque atômico, idempotência, frete grátis/cashback do Polaris Club e extensões de galeria/variações/dropshipping (`growth/mart_ext.php`);
  2. **Produtos de Afiliados (`tipo = 'afiliado'`):** vitrine curada que redireciona para Hotmart, Kiwify, Eduzz, Monetizze ou WooCommerce com a tag de afiliado da Macedo Stars (`AffiliateMasterService`) e exibe banners contextuais no Polaris Play, Radar (por clima) e Chamadas (`ContextualInjectorService`).
- **(3) Público comprador:** Todos os usuários maiores de 18 anos do ecossistema Stars Polaris e parceiros/anunciantes que desejem expor produtos na vitrine.
- **(4) Problema que resolve:** Monetiza a audiência interna do aplicativo tanto por venda direta (sem fricção de digitar cartão novamente) quanto por comissões de afiliados contextualizadas pelo clima, vídeo assistido ou conversa.
- **(5) Funcionalidades efetivamente implementadas (arquivos/funções):**
  - Catálogo, reserva de estoque, devolução compensatória, compra com saldo e cadastro de produto Admin: `polaris_mart_catalogo()`, `polaris_mart_reservar_estoque()`, `polaris_mart_devolver_estoque()`, `polaris_mart_comprar_com_saldo()`, `mart_catalogo`, `mart_comprar`, `mart_meus_pedidos`, `mart_salvar_produto` em [polaris.php](file:///c:/Users/User/Downloads/Projeto%20driving/polaris.php#L2507-L2740).
  - Injeção de links mestres de afiliado (`AffiliateMasterService.php`) e recomendações contextuais (`ContextualInjectorService.php`: `getPlayOverlayBanners()`, `getRadarClimateRecommendations()`, `getCallsAiSuggestions()`) em [mart/MartController.php](file:///c:/Users/User/Downloads/Projeto%20driving/mart/MartController.php#L47-L78).
  - Galerias (até 8 fotos), variações (até 20) e modelo `dropshipping` em [growth/mart_ext.php](file:///c:/Users/User/Downloads/Projeto%20driving/growth/mart_ext.php#L1-L189).
- **(6) Funcionalidades testadas com evidências (`tests/*`):**
  - [tests/mart_test.sh](file:///c:/Users/User/Downloads/Projeto%20driving/tests/mart_test.sh), [tests/mart_afiliado_test.sh](file:///c:/Users/User/Downloads/Projeto%20driving/tests/mart_afiliado_test.sh), [tests/mart_trava_test.sh](file:///c:/Users/User/Downloads/Projeto%20driving/tests/mart_trava_test.sh).
- **(7) Funcionalidades parciais ou demonstrativas:**
  - Com `POLARIS_MART_DINHEIRO_REAL = false` (padrão atual), a compra de produtos `'interno'` com saldo está bloqueada por segurança (`motivo: 'mart_desligado'`), enquanto produtos `'afiliado'` já funcionam integralmente.
- **(8) Dependências técnicas e serviços externos:**
  - Nenhuma API paga. Usa `polaris-secrets/produtos.json` e `pedidos.json` (e opcionalmente MySQL `polaris_mart_products` + `HOTMART_MASTER_AFFILIATE_ID`, `KIWIFY_MASTER_AFFILIATE_ID`, `EDUZZ_MASTER_AFFILIATE_ID`, `MONETIZZE_MASTER_AFFILIATE_ID`, `WOO_MASTER_AFFILIATE_CODE`).
- **(9) Custo operacional estimado e custos variáveis:**
  - **Custo variável de API:** **US$ 0,00**.
  - Custo de cashback nas vendas internas: `1%` base × multiplicador do Polaris Club (`1,0x` a `3,0x`), pago em Polaris Points.
- **(10) Modelo de monetização recomendado:**
  1. **Comissão de Afiliado (CPA 20% a 80%)** em infoprodutos/e-commerce parceiros (imediato, sem estoque);
  2. **Venda Direta de Produtos Digitais, Mentorias, Licenças e Mercadorias Próprias** com saldo da carteira;
  3. **Patrocínio de Banners Contextuais** no Play e no Radar.
- **(11) Como vender:** Cadastrar ofertas reais pelo painel Admin (`mart_salvar_produto`) e ativar vitrines na Community e nos banners contextuais do Play/Radar.
- **(12) Como cobrar:** Produtos afiliados são cobrados pelo checkout da Hotmart/Kiwify/Eduzz/WooCommerce; produtos internos são debitados instantaneamente do saldo USD da carteira Polaris Bank.
- **(13) Potencial de receita recorrente:** **Alto** (comissões contínuas de afiliados + vendas de catálogo próprio).
- **(14) O que falta para começar a comercializar:**
  - **Para Afiliados (Classe A):** Nada no código — basta cadastrar os produtos com `tipo = 'afiliado'` e configurar os IDs de afiliado no `config.php`.
  - **Para Venda Direta com Saldo (Classe B):** Definir `POLARIS_MART_DINHEIRO_REAL = true` no `config.php` (e revisar se a compra de plano deve continuar creditando saldo extra cumulativo na carteira, conforme apontado na Seção 9.1).

---

### Ficha 08 — Polaris Club (Programa de Benefícios, Frete Grátis e Multiplicador de Cashback)

- **(1) Nome comercial:** Polaris Club — Programa de Fidelidade e Benefícios VIP
- **(2) O que entrega ao cliente:** Benefícios automáticos no Polaris Mart conforme o plano de assinatura ativo do usuário:
  - **Free:** Cashback `1,00x`, sem frete grátis;
  - **Pro (`R$ 39,90`):** Frete grátis em pedidos acima de `US$ 20,00` (~R$ 102,00) + Cashback **`1,50x`**;
  - **Plus (`R$ 84,90`):** Frete grátis em pedidos acima de `US$ 10,00` (~R$ 51,00) + Cashback **`2,00x`**;
  - **Premium (`R$ 139,90`):** **Frete grátis em qualquer pedido (`US$ 0,00`)** + Cashback **`3,00x`**.
- **(3) Público comprador:** Assinantes dos planos Pro, Plus e Premium.
- **(4) Problema que resolve:** Aumenta o valor percebido dos planos mais caros (Plus e Premium) mesmo nos meses em que o cliente usa menos IA, incentivando o upgrade de tier e a concentração de compras dentro do Polaris Mart.
- **(5) Funcionalidades efetivamente implementadas (arquivos/funções):**
  - `polaris_club_sem_beneficio()`, `polaris_club_beneficios_de()`, `polaris_club_tem_frete_gratis()`, `polaris_club_cashback_usd()` em [api/club/beneficios.php](file:///c:/Users/User/Downloads/Projeto%20driving/api/club/beneficios.php#L46-L126).
  - Tabela e seed oficial em [schema.sql](file:///c:/Users/User/Downloads/Projeto%20driving/schema.sql#L105-L135).
  - Integração direta no checkout de `polaris_mart_comprar_com_saldo()` ([polaris.php](file:///c:/Users/User/Downloads/Projeto%20driving/polaris.php#L2657-L2686)), `BankController::handle('mart_comprar')` e `MartController::handle()`.
- **(6) Funcionalidades testadas com evidências (`tests/*`):**
  - [tests/club_beneficios_test.sh](file:///c:/Users/User/Downloads/Projeto%20driving/tests/club_beneficios_test.sh).
- **(7) Funcionalidades parciais ou demonstrativas:** Nenhuma. Se o banco MySQL estiver indisponível, degrada com segurança para `polaris_club_sem_beneficio()` sem derrubar a compra.
- **(8) Dependências técnicas e serviços externos:** Tabela `polaris_club_beneficios` no MySQL (`schema.sql`).
- **(9) Custo operacional estimado e custos variáveis:**
  - Cashback de `1%` a `3%` sobre compras próprias no Mart (creditado em Polaris Points internos) + absorção de frete nos produtos físicos conforme a faixa do plano.
- **(10) Modelo de monetização recomendado:** Alavanca de retenção e upgrade para os planos `Pro (R$ 39,90)`, `Plus (R$ 84,90)` e `Premium (R$ 139,90)`.
- **(11) Como vender:** Destacar na página `/planos.html` e no banner superior do Polaris Mart ("Assinantes Premium têm Frete Grátis em tudo e Triplo Cashback").
- **(12) Como cobrar:** Incluso na assinatura mensal dos planos pagos.
- **(13) Potencial de receita recorrente:** **Alto (Aumento de LTV e ARPU dos assinantes).**
- **(14) O que falta para começar a comercializar:** **Nada no código (Classe A)** — apenas garantir que o `schema.sql` esteja aplicado no MySQL de produção.

---

### Ficha 09 — Stars Polaris Community (Rede Social, Páginas, Grupos, Chat Privado Efêmero & Moderação)

- **(1) Nome comercial:** Stars Polaris Community — Rede Social Privada e Comunidades de Negócios
- **(2) O que entrega ao cliente:** Uma rede social completa, livre de algoritmos predatórios e 100% vedada para menores de 18 anos, com:
  - Feed cronológico, publicações com foto/vídeo validados por assinatura real de bytes, curtidas, reações, comentários e compartilhamentos;
  - **Páginas Oficiais** (com papéis `dono`, `admin`, `editor`) e **Grupos** (públicos ou privados);
  - **Chat Privado entre Amigos** com suporte a **mídia de visualização única** (`chat_privado_consumir_midia`, apagada fisicamente do servidor após confirmação de leitura);
  - Bloqueio bidirecional entre usuários e **Central de Moderação** para o Master Admin.
- **(3) Público comprador:** Comunidades fechadas, mentorias, clubes de negócios, criadores de conteúdo e assinantes do ecossistema.
- **(4) Problema que resolve:** Permite que a Macedo Stars e seus criadores hospedem sua própria comunidade, grupos VIP e páginas de marca sem depender de grupos de WhatsApp limitados ou do alcance orgânico restrito de redes de terceiros.
- **(5) Funcionalidades efetivamente implementadas (arquivos/funções):**
  - Rede social clássica e chat privado em [polaris.php](file:///c:/Users/User/Downloads/Projeto%20driving/polaris.php#L9450-L10360) (`amizade_*`, `publicacao_*`, `comentario_*`, `chat_privado_*`, `usuario_bloquear`, `denunciar_conteudo`, `moderacao_listar`, `moderacao_decidir`).
  - Camada Community & Growth em [growth/core.php](file:///c:/Users/User/Downloads/Projeto%20driving/growth/core.php) e SPA dedicada em [community/index.html](file:///c:/Users/User/Downloads/Projeto%20driving/community/index.html) + [community/community.js](file:///c:/Users/User/Downloads/Projeto%20driving/community/community.js) (`cg_feed`, `cg_publicar`, `cg_pagina_criar`, `cg_grupo_criar`, `cg_reagir`, `cg_comentar`, `cg_denunciar`, `cg_moderar`).
- **(6) Funcionalidades testadas com evidências (`tests/*`):**
  - [tests/rede_social_test.sh](file:///c:/Users/User/Downloads/Projeto%20driving/tests/rede_social_test.sh), [tests/moderacao_test.sh](file:///c:/Users/User/Downloads/Projeto%20driving/tests/moderacao_test.sh), [tests/protecao_infantil_test.sh](file:///c:/Users/User/Downloads/Projeto%20driving/tests/protecao_infantil_test.sh).
- **(7) Funcionalidades parciais ou demonstrativas:**
  - O selo de verificação externa (`cg_prova_*` em `community.js`) exibe aviso limpo de recurso indisponível, pois o validador externo não faz parte do núcleo.
- **(8) Dependências técnicas e serviços externos:**
  - Banco MySQL (`schema.sql` + `growth/migracoes/001_community_core.sql`) e armazenamento em disco local (`midia/` e `midias-community/`). Zero dependência de API paga externa.
- **(9) Custo operacional estimado e custos variáveis:**
  - **Custo variável de API:** **US$ 0,00**.
  - **Custo de armazenamento:** Disco local para fotos/vídeos curtos (limitados a `8 MB`–`15 MB` por upload, com limpeza automática em mídias de visualização única).
- **(10) Modelo de monetização recomendado:**
  1. Acesso incluído nos planos pagos ou em comunidades de mentoria;
  2. Cobrança por criação de Páginas Comerciais / Grupos VIP patrocinados;
  3. Take-rate (`10%`) sobre assinaturas de criadores e gorjetas dentro da Community.
- **(11) Como vender:** Posicionar como "Comunidade Exclusiva Stars Polaris" onde membros interagem diretamente com especialistas, criadores e oportunidades de negócios.
- **(12) Como cobrar:** Via assinatura dos planos Stars Polaris ou assinatura de Criador (`cg_assinatura_criar`).
- **(13) Potencial de receita recorrente:** **Alto (Efeito de Rede e Retenção Comunitária).**
- **(14) O que falta para começar a comercializar:** **Nada no código (Classe A)** — requer apenas aplicar `schema.sql` e `growth/migracoes/001..008.sql` no MySQL de produção.

---

### Ficha 10 — Ghost Commerce / Growth Network (Growth Intelligence, Growth Director & Creators Economy)

- **(1) Nome comercial:** Polaris Growth Network — Motor de Leads LGPD, Orquestrador de Campanhas & Economia de Criadores
- **(2) O que entrega ao cliente:**
  1. **Growth Intelligence ([growth/inteligencia.php](file:///c:/Users/User/Downloads/Projeto%20driving/growth/inteligencia.php)):** Captura de leads qualificados com consentimento explícito LGPD (botão `"Tenho interesse"` → `cg_interesse`, atribuindo 10 pontos; curtida = 1, comentário = 3, compartilhamento = 5), painel de leads para donos de páginas/ofertas e revogação de consentimento a qualquer momento (`cg_interesse_retirar`);
  2. **Growth Director ([growth/diretor.php](file:///c:/Users/User/Downloads/Projeto%20driving/growth/diretor.php)):** Orquestrador de missões de marketing em até 7 etapas (`verificar_produto` → `pesquisa_concorrencia` → `analise_funil` → `peca_visual` → `post_community` → `distribuicao_externa` → `acompanhar`), acionando os agentes reais do sistema com travas de aprovação humana;
  3. **Creators Economy ([growth/creators.php](file:///c:/Users/User/Downloads/Projeto%20driving/growth/creators.php)):** Perfis de criadores com assinatura mensal (`US$ 1,00` a `US$ 99,99`) e gorjetas avulsas (`US$ 1,00` a `US$ 500,00`) com privacidade do remetente e painel de ganhos confirmados (`cg_ganhos`).
- **(3) Público comprador:** Criadores de conteúdo, infoprodutores, gestores de tráfego, agências de lançamento e marcas que vendem dentro da Stars Polaris Community.
- **(4) Problema que resolve:** Transforma interações sociais em leads rastreáveis dentro da lei (LGPD) e permite que criadores monetizem sua audiência com assinaturas e gorjetas sem sair do ecossistema.
- **(5) Funcionalidades efetivamente implementadas (arquivos/funções):**
  - Leads e tendências: `cg_acao_interesse()`, `cg_acao_interesse_retirar()`, `cg_acao_meus_interesses()`, `cg_acao_leads_listar()`, `cg_acao_lead_estado()`, `cg_acao_tendencias()` em [growth/inteligencia.php](file:///c:/Users/User/Downloads/Projeto%20driving/growth/inteligencia.php#L1-L218).
  - Orquestrador Director: `cg_diretor_papeis()`, `cg_diretor_modelos()`, `cgd_missao_criar`, `cgd_missao_avancar`, `cgd_etapa_decidir` em [growth/diretor.php](file:///c:/Users/User/Downloads/Projeto%20driving/growth/diretor.php#L1-L392).
  - Criadores, assinaturas e gorjetas: `cg_acao_criador_ativar()`, `cg_acao_ganhos()`, `cg_acao_assinatura_criar()`, `cg_acao_assinatura_confirmar()`, `cg_acao_gorjeta_enviar()`, `cg_acao_gorjeta_confirmar()` em [growth/creators.php](file:///c:/Users/User/Downloads/Projeto%20driving/growth/creators.php#L1-L307).
- **(6) Funcionalidades testadas com evidências (`tests/*`):**
  - Validado na suíte de integração HTTP e sintaxe (`varredura.sh`, `tests/tela_backend_test.sh` e testes transacionais do Lote 4).
- **(7) Funcionalidades parciais ou demonstrativas:**
  - **Confirmação financeira manual:** Assinaturas de criadores e gorjetas nascem com estado `'aguardando_pagamento'` e exigem que um Admin execute `cg_assinatura_confirmar` / `cg_gorjeta_confirmar` informando a `pagamento_ref` após conferir o recebimento.
  - **Etapas externas do Director (`peca_visual` e `distribuicao_externa`):** Dependem do serviço externo `Stars Polaris Studio` (`POLARIS_VISUAL_STUDIO_URL`); sem ele, são marcadas como opcionais/não conectadas, enquanto as outras 5 etapas rodam integralmente no servidor local.
- **(8) Dependências técnicas e serviços externos:**
  - MySQL com `growth/migracoes/001..008.sql`. Nenhuma API paga externa obrigatória.
- **(9) Custo operacional estimado e custos variáveis:**
  - **Custo variável de API:** **US$ 0,00** (todas as etapas internas do Director — `radar-concorrentes`, `analisador-funil`, `mart.catalogo`, `community.publicar` — são determinísticas e não gastam tokens de LLM).
- **(10) Modelo de monetização recomendado:**
  1. **Take-rate de `10%`** (`CG_COMISSAO['assinatura_criador'] = 10.0` e `CG_COMISSAO['gorjeta'] = 10.0`) sobre a receita dos criadores;
  2. **Venda de planos B2B / Creator Pro** com acesso ao painel de Leads e ao Growth Director.
- **(11) Como vender:** Atrair criadores e especialistas para hospedarem suas comunidades pagas dentro do Stars Polaris com taxa de plataforma de apenas 10%.
- **(12) Como cobrar:** Cobrança via Link de Pagamento / Pix do Mercado Pago com confirmação administrativa em `cg_assinatura_confirmar` / `cg_gorjeta_confirmar` (ou evolução futura para baixa automática no webhook).
- **(13) Potencial de receita recorrente:** **Alto** (participação percentual sobre todas as assinaturas de criadores).
- **(14) O que falta para começar a comercializar:** **(Classe A para Leads e Director interno / Classe C para Criadores)** Já pode operar hoje no modo assistido por Admin; para escala sem intervenção humana, basta conectar o webhook do Mercado Pago à função `cg_acao_assinatura_confirmar()`.

---

### Ficha 11 — Autonomous Commerce (`growth/comercio.php` & `growth/mart_ext.php`)

- **(1) Nome comercial:** Polaris Autonomous Commerce — Checkout Social com Reserva Concorrente e Dropshipping
- **(2) O que entrega ao cliente:** Sistema de pedidos integrado às vitrines da Community com suporte a variações de produto (tamanho, cor, voltagem com adicional de preço), dois modelos logísticos (`estoque` próprio e `dropshipping` via fornecedor homologado), trava anti-corrida no banco (`SELECT ... FOR UPDATE` + retry automático em deadlock InnoDB `40001`), chave de idempotência anti-duplo-clique e fluxo completo de pedido (`aguardando_pagamento` → `pago` → `enviado` → `concluido` / `reembolsado`).
- **(3) Público comprador:** Lojistas, operações de social commerce / dropshipping da Macedo Stars e compradores da Community.
- **(4) Problema que resolve:** Permite vender produtos físicos com variações e fornecedores de dropshipping diretamente dentro das publicações da rede social, garantindo que duas pessoas nunca comprem a última unidade ao mesmo tempo.
- **(5) Funcionalidades efetivamente implementadas (arquivos/funções):**
  - `cg_estoque_limite()`, `cg_estoque_reservado()`, `cg_acao_pedido_criar()`, `cg_acao_pedidos_listar()`, `cg_acao_pedido_ver()`, `cg_acao_pedido_cancelar()`, `cg_acao_pedido_confirmar_pagamento()`, `cg_acao_pedido_enviar()`, `cg_acao_pedido_concluir()`, `cg_acao_pedido_reembolsar()`, `cg_acao_estoque_livre()` em [growth/comercio.php](file:///c:/Users/User/Downloads/Projeto%20driving/growth/comercio.php#L24-L250).
  - Extensão de catálogo (`cg_mart_ext_ler()`, `cg_mart_ext_gravar()`, `cg_acao_mart_ext_salvar()`, `cg_acao_mart_ext_ver()`) em [growth/mart_ext.php](file:///c:/Users/User/Downloads/Projeto%20driving/growth/mart_ext.php#L24-L189).
- **(6) Funcionalidades testadas com evidências (`tests/*`):**
  - Verificado em sintaxe (`php -l`), transações SQL atômicas e migrações (`growth/migracoes/005_autonomous_commerce.sql`).
- **(7) Funcionalidades parciais ou demonstrativas:**
  - No Portal 3D (`polaris-portal.js:51`), o cartão isolado `"Autonomous Commerce"` está marcado como `"Em construção"`, mas o módulo real está implementado e acessível dentro de `/community/` (`growth/comercio.php`).
  - A confirmação do pagamento (`cg_acao_pedido_confirmar_pagamento`) é manual pelo Admin e exige `POLARIS_MART_DINHEIRO_REAL === true`.
- **(8) Dependências técnicas e serviços externos:**
  - MySQL (`cg_pedidos`, `cg_estoque_trava`), `produtos.json` do Polaris Mart e `POLARIS_MART_DINHEIRO_REAL = true`.
- **(9) Custo operacional estimado e custos variáveis:**
  - **Custo variável de API:** **US$ 0,00**.
- **(10) Modelo de monetização recomendado:** Margem direta de revenda/dropshipping nos produtos da Macedo Stars + comissão de **12%** (`CG_COMISSAO['mart_pedido'] = 12.0`) sobre vendas de lojistas parceiros.
- **(11) Como vender:** Publicar posts do tipo `'vitrine'` na Community vinculados a produtos com variações e fotos reais.
- **(12) Como cobrar:** Pedido gerado via `cg_pedido_criar` → pagamento via Pix/Link Mercado Pago → liberação pelo Admin em `cg_pedido_confirmar_pagamento`.
- **(13) Potencial de receita recorrente:** **Alto** para e-commerce social e dropshipping.
- **(14) O que falta para começar a comercializar:** **(Classe C)** Definir `POLARIS_MART_DINHEIRO_REAL = true`, aplicar as migrações `growth/migracoes/001..008.sql` e operar a confirmação de pagamento pelo painel de Comando da Community.

---

### Ficha 12 — Revenue Engine (`growth/receita.php`, `growth/eventos.php` & `growth/comando.php`)

- **(1) Nome comercial:** Polaris Revenue Engine — Motor de Apuração de Comissões, Split Contábil e Outbox de Eventos
- **(2) O que entrega ao cliente:** Contabilização automática em centavos de cada venda do Mart na Community, assinatura de criador ou gorjeta confirmada (`cg_receita_apurar()`), cálculo de comissão da plataforma (`12%` em pedidos de parceiros, `10%` em criadores, `0%` em vendas próprias), estorno contábil (`cg_receita_estornar()`), painel executivo de Comando em tempo real (`cg_acao_comando_resumo()`) e fila Outbox de webhooks assinados com HMAC-SHA256 (`X-Polaris-Assinatura`) e retentativa exponencial (`cg_entregar_pendentes()`).
- **(3) Público comprador:** Uso interno executivo da Macedo Stars e clientes Enterprise que contratem o ecossistema em modelo White-Label / B2B com ERP externo.
- **(4) Problema que resolve:** Garante que toda transação confirmada na plataforma tenha seu split contábil (bruto, comissão da plataforma e líquido do favorecido) gravado de forma idempotente no banco e sincronizado com sistemas financeiros externos via webhook assinado.
- **(5) Funcionalidades efetivamente implementadas (arquivos/funções):**
  - Apuração e estorno: `cg_receita_apurar()`, `cg_receita_estornar()`, `cg_receita_do_favorecido()` em [growth/receita.php](file:///c:/Users/User/Downloads/Projeto%20driving/growth/receita.php#L18-L63).
  - Outbox e entrega assinada: `cg_assinatura_envio()`, `cg_entregar_pendentes()`, `cg_post_assinado()`, `cg_acao_assinante_salvar()`, `cg_acao_entregar()` em [growth/eventos.php](file:///c:/Users/User/Downloads/Projeto%20driving/growth/eventos.php#L24-L131).
  - Painel de Comando: `cg_acao_comando_resumo()` em [growth/comando.php](file:///c:/Users/User/Downloads/Projeto%20driving/growth/comando.php#L24-L98).
- **(6) Funcionalidades testadas com evidências (`tests/*`):**
  - Verificado em sintaxe (`php -l`), transações SQL e migração `growth/migracoes/007_revenue_integration.sql`.
- **(7) Funcionalidades parciais ou demonstrativas:**
  - Os percentuais `CG_COMISSAO` trazem a constante `CG_COMISSAO_STATUS = 'sugerido: aguardando confirmação do dono'` ([growth/receita.php](file:///c:/Users/User/Downloads/Projeto%20driving/growth/receita.php#L15)).
  - O cartão `"Revenue Engine"` no Portal 3D (`polaris-portal.js:50`) refere-se a um micro-frontend externo na porta `:8720` (`"Em homologação"`), mas todo o motor de apuração e painel de Comando já funciona dentro de `/community/` (`growth/receita.php` + `growth/comando.php`).
- **(8) Dependências técnicas e serviços externos:**
  - MySQL (`cg_receita`, `cg_eventos`, `cg_assinantes`, `cg_entregas`).
- **(9) Custo operacional estimado e custos variáveis:**
  - **US$ 0,00**.
- **(10) Modelo de monetização recomendado:** Infraestrutura interna de captura de take-rate (`10%` a `12%`) da Macedo Stars.
- **(11) Como vender:** Parte integrante do pacote Enterprise / White-Label e da operação financeira da Community.
- **(12) Como cobrar:** Retenção automática do percentual de comissão apurado em `cg_receita` antes do repasse ao criador/parceiro.
- **(13) Potencial de receita recorrente:** **Alto (Viabilizador contábil de todas as comissões da Community).**
- **(14) O que falta para começar a comercializar:** **(Classe B/C)** Apenas confirmação executiva do dono sobre as alíquotas `12%`/`10%` em `growth/receita.php:14`.


---

### Ficha 13 — Polaris Blog (`/blog/` + `/blog/blog-admin.html`)

- **(1) Nome comercial:** Polaris Blog — Portal Editorial Público & Motor de Aquisição Orgânica (SEO)
- **(2) O que entrega ao cliente:** Portal público de artigos, novidades e estudos de caso (`/blog/`) com leitura aberta sem login, sistema de comentários moderados com rate-limit por IP e painel editorial administrativo (`/blog/blog-admin.html` e aba Blog no app principal) para criação, edição, exclusão e aprovação de comentários.
- **(3) Público comprador:** Visitantes orgânicos (topo de funil para conversão em assinantes) e anunciantes/parceiros em artigos patrocinados (publiposts e reviews de afiliados).
- **(4) Problema que resolve:** Atrai tráfego gratuito do Google e redes sociais sem depender de WordPress externo (que exige plugins e sofre ataques constantes), mantendo tudo no mesmo servidor e estilo visual da Macedo Stars.
- **(5) Funcionalidades efetivamente implementadas (arquivos/funções):**
  - Endpoints públicos: `blog_listar_publico`, `blog_post_publico`, `blog_comentar_publico` com rate-limit `polaris_blog_rate_limit_publico()` e sanitizador HTML `polaris_blog_sanitizar_html()` em [polaris.php](file:///c:/Users/User/Downloads/Projeto%20driving/polaris.php#L6565-L6865).
  - Endpoints autenticados/Admin: `blog_listar`, `blog_post`, `blog_criar`, `blog_editar`, `blog_excluir`, `blog_comentar`, `blog_comentarios_pendentes`, `blog_moderar_comentario`.
  - Frontends: [blog/index.html](file:///c:/Users/User/Downloads/Projeto%20driving/blog/index.html) (= [blog/blog.html](file:///c:/Users/User/Downloads/Projeto%20driving/blog/blog.html)) e [blog/blog-admin.html](file:///c:/Users/User/Downloads/Projeto%20driving/blog/blog-admin.html).
- **(6) Funcionalidades testadas com evidências (`tests/*`):**
  - [tests/blog_test.sh](file:///c:/Users/User/Downloads/Projeto%20driving/tests/blog_test.sh).
- **(7) Funcionalidades parciais ou demonstrativas:** Nenhuma. Está 100% funcional, público no Portal 3D (`estado: 'No ar'`, `url: 'blog/'`) e protegido contra XSS.
- **(8) Dependências técnicas e serviços externos:**
  - **Nenhuma.** Armazena em `polaris-secrets/blog-posts.json` e `blog-comentarios.json` (sem MySQL e sem API externa).
- **(9) Custo operacional estimado e custos variáveis:**
  - **US$ 0,00**.
- **(10) Modelo de monetização recomendado:**
  1. **Canal de aquisição gratuita (SEO/Conteúdo)** com CTAs diretos para `/planos.html`;
  2. **Artigos patrocinados (Publiposts) e Reviews com Links de Afiliado** da Macedo Stars.
- **(11) Como vender:** Publicar artigos semanais sobre produtividade com IA, segurança residencial/empresarial (CFTV), sobrevivência/preparação e negócios digitais, inserindo links para `/planos.html` e produtos do Polaris Mart.
- **(12) Como cobrar:** Conversão direta na página `/planos.html` ou venda de espaço editorial patrocinado via link Mercado Pago.
- **(13) Potencial de receita recorrente:** **Médio-Alto (Reduz o CAC — Custo de Aquisição de Clientes — de todo o ecossistema).**
- **(14) O que falta para começar a comercializar:** **Nada (Classe A).** Já está 100% pronto e no ar.

---

### Ficha 14 — Stars Polaris Studio (Ponte de Integração Externa de Design & Distribuição Social)

- **(1) Nome comercial:** Stars Polaris Studio — Central de Criação e Distribuição Multicanal *(Serviço Externo em Homologação)*
- **(2) O que entrega ao cliente:** No código deste repositório, entrega o **cliente conector assinado (`growth/distribuicao.php`)** que envia publicações públicas da Community para serem distribuídas em até 8 contas externas (Instagram, Facebook, TikTok, YouTube, LinkedIn, Pinterest e X) através do serviço externo `Stars Polaris Studio`.
- **(3) Público comprador:** Equipe de marketing da Macedo Stars e clientes B2B de gestão de redes sociais.
- **(4) Problema que resolve:** Centraliza a distribuição multicanal com assinatura HMAC (`X-Polaris-Assinatura`), aprovação humana e verificação de licença de mídia.
- **(5) Funcionalidades efetivamente implementadas (arquivos/funções):**
  - `cg_vs_config()`, `cg_vs_assinar()`, `cg_vs_pedido()`, `cg_pode_distribuir()`, `cg_acao_distribuicao_contas()`, `cg_acao_distribuir()`, `cg_acao_distribuicoes_listar()`, `cg_acao_distribuicao_sincronizar()` em [growth/distribuicao.php](file:///c:/Users/User/Downloads/Projeto%20driving/growth/distribuicao.php#L19-L189).
- **(6) Funcionalidades testadas com evidências (`tests/*`):**
  - Verificado em sintaxe (`php -l`) e migração `growth/migracoes/003_social_distribution.sql`.
- **(7) Funcionalidades parciais ou demonstrativas:**
  - **Importante:** O servidor externo `Stars Polaris Studio` (que rodava localmente na porta `:8710`) **não faz parte deste repositório**, e o cartão no Portal 3D (`polaris-portal.js:49`) está marcado como `"Em homologação"`. Sem `POLARIS_VISUAL_STUDIO_URL`, `POLARIS_VISUAL_STUDIO_CHAVE` e `POLARIS_VISUAL_STUDIO_MARCA`, o módulo retorna HTTP `503 nao_conectado`.
- **(8) Dependências técnicas e serviços externos:**
  - Requer o serviço externo `Stars Polaris Studio` hospedado e configurado em `POLARIS_VISUAL_STUDIO_URL` + MySQL (`cg_distribuicoes`).
- **(9) Custo operacional estimado e custos variáveis:**
  - Depende da infraestrutura onde o serviço externo Studio for hospedado.
- **(10) Modelo de monetização recomendado:** Não comercializar isoladamente até que o serviço externo `Stars Polaris Studio` seja publicado em produção; quando publicado, vender como plano **Agency / Marketing B2B**.
- **(11) Como vender:** Atualmente manter apenas como roadmap `"Em homologação"`.
- **(12) Como cobrar:** Futuro add-on B2B mensal por marca gerenciada (`POLARIS_VISUAL_STUDIO_MARCA`).
- **(13) Potencial de receita recorrente:** **Médio-Alto (Pós-homologação do servidor externo).**
- **(14) O que falta para começar a comercializar:** **(Classe D)** Hospedar o backend do `Stars Polaris Studio` e configurar `POLARIS_VISUAL_STUDIO_URL`, `POLARIS_VISUAL_STUDIO_CHAVE` e `POLARIS_VISUAL_STUDIO_MARCA` no `config.php`.

---

### Ficha 15 — Games Hub (`jogos_*`, `fases.php`) & Radar Stars Polaris (`/radar/`)

- **(1) Nome comercial:** Radar Stars Polaris & Games Hub (Geolocalização Social, Clima em Tempo Real, Alertas e Jogos)
- **(2) O que entrega ao cliente:**
  1. **Radar Stars Polaris (`/radar/`):** Aplicativo tático de geolocalização social com Check-in de presença, descoberta de membros próximos com controle de privacidade (`radar-preferencias.json`), condições meteorológicas em tempo real (Open-Meteo), alertas climáticos/Defesa Civil, recomendações de produtos por clima (`radar_clima` do Polaris Mart) e missões interativas;
  2. **Games Hub (`JogosView` + `fases.php`):** Porta de entrada autenticada (`jogos_disponiveis`, `jogo_verificar_acesso`) e editor administrativo de fases customizadas (`fases.php` → `fases_custom.json`) para o jogo de direção/simulação.
- **(3) Público comprador:** Assinantes adultos (o Radar bloqueia menores de 18 anos em `radar_info_menor()`) e entusiastas de simulação/comunidade automotiva.
- **(4) Problema que resolve:** Conecta membros da comunidade no mundo físico com informações úteis de clima/alertas em tempo real e oferece entretenimento integrado ao ecossistema.
- **(5) Funcionalidades efetivamente implementadas (arquivos/funções):**
  - Radar completo: [radar/index.html](file:///c:/Users/User/Downloads/Projeto%20driving/radar/index.html), [radar_comum.php](file:///c:/Users/User/Downloads/Projeto%20driving/radar_comum.php), [radar_contas.php](file:///c:/Users/User/Downloads/Projeto%20driving/radar_contas.php), [radar_telemetria.php](file:///c:/Users/User/Downloads/Projeto%20driving/radar_telemetria.php), `radar/api/checkin.php`, `localizacao.php`, `preferencias.php`, `presenca.php`, `proximos.php`.
  - Ponte de Jogos e Editor de Fases: `jogos_disponiveis`, `jogo_verificar_acesso` em [polaris.php](file:///c:/Users/User/Downloads/Projeto%20driving/polaris.php#L7065-L7349) e CRUD autenticado com `ADMIN_TOKEN` + `LOCK_EX` em [fases.php](file:///c:/Users/User/Downloads/Projeto%20driving/fases.php#L1-L165).
- **(6) Funcionalidades testadas com evidências (`tests/*`):**
  - [tests/jogos_test.sh](file:///c:/Users/User/Downloads/Projeto%20driving/tests/jogos_test.sh), [tests/fases_test.sh](file:///c:/Users/User/Downloads/Projeto%20driving/tests/fases_test.sh), [tests/protecao_infantil_test.sh](file:///c:/Users/User/Downloads/Projeto%20driving/tests/protecao_infantil_test.sh).
- **(7) Funcionalidades parciais ou demonstrativas:**
  - O **Radar Stars Polaris (`/radar/`)** é **100% completo e autossuficiente** neste repositório.
  - O **Games Hub (`JogosView`)** é uma ponte satélite que abre `POLARIS_JOGOS_URL` (repositório Node externo do simulador de direção).
- **(8) Dependências técnicas e serviços externos:**
  - Para o Radar: **Nenhuma API paga** (usa Open-Meteo gratuito e arquivos JSON locais).
  - Para o Jogo externo: `POLARIS_JOGOS_URL` apontando para o servidor do simulador.
- **(9) Custo operacional estimado e custos variáveis:**
  - **US$ 0,00** para o Radar Stars Polaris.
- **(10) Modelo de monetização recomendado:**
  1. Acesso ao Radar incluído nos planos pagos (`Pro`, `Plus`, `Premium`);
  2. **Ofertas Contextuais por Clima (`radar_clima` no Polaris Mart):** exibe produtos afiliados/próprios conforme chuva, calor ou frio na localização do usuário;
  3. Acesso VIP ao simulador de direção (`area = 'jogos'`) como add-on ou benefício de plano.
- **(11) Como vender:** Destacar o Radar como rede de apoio e utilidade diária para motoristas, viajantes e membros da comunidade.
- **(12) Como cobrar:** Incluso nos planos pagos + comissões sobre vendas geradas pelas recomendações climáticas do Radar.
- **(13) Potencial de receita recorrente:** **Médio-Alto (Forte engajamento diário e gatilho contextual de vendas).**
- **(14) O que falta para começar a comercializar:**
  - **Radar Stars Polaris (Classe A):** **Nada.** Pronto para uso imediato.
  - **Simulador de Jogos (Classe D):** Configurar `POLARIS_JOGOS_URL` quando o servidor externo do jogo estiver publicado.

---

### Ficha 16 — Polaris Play (Vídeo-Guias Passo a Passo + Plataforma de Streaming HLS/IPTV)

- **(1) Nome comercial:** Polaris Play — Academia de Vídeo-Guias & Streaming HLS com Vitrine Contextual
- **(2) O que entrega ao cliente:** Duas experiências complementares de vídeo:
  1. **Play de Vídeo-Guias (`PlayView` em `index.html` + `polaris.php:7660-7835`):** Vídeos passo a passo para cada um dos 43 guias práticos, com capítulos clicáveis (`guias-capitulos.json`), marcação de progresso individual por usuário (`play-progresso.json`, teto de 200 itens) e controle de permissão por área;
  2. **Streaming HLS & Canais (`PolarisPlayView` + `play/*.php`):** Player HLS (`hls.js`) com URLs assinadas por HMAC-SHA256 (`POLARIS_STREAM_SALT` + expiração de 4h), suporte a `206 Partial Content` (`Range` para iOS/Safari), transcodificação assíncrona via `ffmpeg` (`HlsTranscoderService`), bloqueio automático de menores em conteúdos `18+` e **banners de compra contextual (`play_banners`)** sobre o player.
- **(3) Público comprador:** Assinantes dos planos pagos, alunos de treinamentos/mentorias da Macedo Stars e produtores que queiram hospedar cursos com vitrine de vendas integrada ao player.
- **(4) Problema que resolve:** Permite entregar cursos em vídeo, tutoriais práticos e transmissões HLS dentro do próprio ecossistema sem pagar plataformas caras de área de membros (ou taxas por aluno ativo), exibindo ofertas clicáveis do Polaris Mart durante o vídeo.
- **(5) Funcionalidades efetivamente implementadas (arquivos/funções):**
  - Vídeo-guias nativos: `play_listar`, `play_marcar` em [polaris.php](file:///c:/Users/User/Downloads/Projeto%20driving/polaris.php#L7660-L7835) + `guias-capitulos.json`.
  - Streaming HLS/IPTV: `PlayController::handle()` (`play_catalogo`, `listar_videos`, `obter_stream`, `status_transcode`, `play_seeder`, `importar_iptv`) em [play/PlayController.php](file:///c:/Users/User/Downloads/Projeto%20driving/play/PlayController.php#L1-L195), `StreamController::serveStream()` em [play/StreamController.php](file:///c:/Users/User/Downloads/Projeto%20driving/play/StreamController.php#L1-L230), [play/hls.php](file:///c:/Users/User/Downloads/Projeto%20driving/play/hls.php#L1-L55) e [play/HlsTranscoderService.php](file:///c:/Users/User/Downloads/Projeto%20driving/play/HlsTranscoderService.php#L1-L135).
- **(6) Funcionalidades testadas com evidências (`tests/*`):**
  - [tests/play_test.sh](file:///c:/Users/User/Downloads/Projeto%20driving/tests/play_test.sh) (25 checks aprovados) + testes HTTP de assinatura HMAC, bloqueio `transcode.log` (`403`) e byte-range `206` no Lote 5.
- **(7) Funcionalidades parciais ou demonstrativas:**
  - Os 43 capítulos e a estrutura de vídeo-guias estão 100% prontos, mas os arquivos de vídeo `.mp4` (`videos/guias/<slug>.mp4`) precisam ser gravados e enviados ao servidor (quando não há `.mp4` para um guia, `play_listar` devolve `video_url: null` honestamente e a tela exibe apenas os passos escritos).
  - Na camada HLS (`polaris_videos`), os streams públicos de teste foram removidos no Lote 5; o catálogo aguarda inserção de vídeos próprios ou licenciados pela Macedo Stars.
- **(8) Dependências técnicas e serviços externos:**
  - Para Vídeo-Guias: Apenas subir arquivos `.mp4` em `videos/guias/`.
  - Para Streaming HLS: MySQL (`sql_polaris_bank/play_database.sql`), constante `POLARIS_STREAM_SALT` e binário `ffmpeg` (já incluído no `infra/oracle-cloud/php/Dockerfile`).
- **(9) Custo operacional estimado e custos variáveis:**
  - **Custo variável de API:** **US$ 0,00** (servido diretamente pelo PHP/Nginx local ou CDN Cloudflare gratuita na frente).
- **(10) Modelo de monetização recomendado:**
  1. **Incluso nos Planos Pagos** como Academia Stars Polaris;
  2. **Venda de Cursos/Treinamentos Próprios** desbloqueados por permissão;
  3. **Conversão Contextual (`play_banners`):** venda de produtos próprios ou afiliados exibidos em overlay durante o vídeo.
- **(11) Como vender:** Posicionar como "Academia Visual Stars Polaris — Aprenda na prática com vídeo-guias capitulados e cursos exclusivos".
- **(12) Como cobrar:** Assinatura mensal ou venda avulsa de acesso via Mercado Pago / Polaris Mart.
- **(13) Potencial de receita recorrente:** **Alto (Educação + Infoprodutos + Conversão em Vídeo).**
- **(14) O que falta para começar a comercializar:** **(Classe A para o motor / Classe B para o acervo de vídeo)** Gravar/subir os arquivos `.mp4` dos guias em `videos/guias/` e/ou cadastrar vídeos próprios na tabela `polaris_videos`.

---

### Ficha 17 — Chamadas em Tempo Real (`nest-chamadas` WebRTC/Socket.IO + Agora.io + Toque WhatsApp)

- **(1) Nome comercial:** Polaris Calls — Videoconferência Privada Criptografada com Toque Inteligente no WhatsApp
- **(2) O que entrega ao cliente:** Chamadas de voz e vídeo ponto-a-ponto (WebRTC via gateway NestJS/Socket.IO na porta `:2705` ou via Agora.io em modo satélite), diretório ao vivo de membros online (`chamada_listar_pessoas`), botão de **Toque no WhatsApp (`chamada_tocar`)** que envia ao destinatário um link assinado de uso único (`?sala=...&t=...`) para entrar direto na chamada com 1 toque, e sugestões contextuais de produtos por assunto (`calls_sugestoes`).
- **(3) Público comprador:** Consultores, mentores, atendimento VIP de suporte da Macedo Stars, equipes corporativas e assinantes com a área `'chamadas'` liberada (100% bloqueado para menores de 18 anos).
- **(4) Problema que resolve:** Permite realizar atendimentos de suporte VIP, consultorias fechadas e chamadas entre membros sem expor o número de telefone pessoal e com convite instantâneo no WhatsApp.
- **(5) Funcionalidades efetivamente implementadas (arquivos/funções):**
  - PHP Core: `polaris_gerar_token_chamada()` (com `jti` CSPRNG e expiração de 300s), `polaris_chamada_bloqueios_de()`, `chamadas_disponivel`, `chamada_verificar_acesso`, `chamada_token_agora`, `chamada_listar_pessoas`, `chamada_tocar` em [polaris.php](file:///c:/Users/User/Downloads/Projeto%20driving/polaris.php#L7840-L8154), mais [calls/CallsController.php](file:///c:/Users/User/Downloads/Projeto%20driving/calls/CallsController.php), [calls/CallsCoreClient.php](file:///c:/Users/User/Downloads/Projeto%20driving/calls/CallsCoreClient.php) e [calls/chamada-verificar.php](file:///c:/Users/User/Downloads/Projeto%20driving/calls/chamada-verificar.php).
  - Gateway NestJS/Socket.IO: [nest-chamadas/src/calls.gateway.ts](file:///c:/Users/User/Downloads/Projeto%20driving/nest-chamadas/src/calls.gateway.ts), [nest-chamadas/src/calls.service.ts](file:///c:/Users/User/Downloads/Projeto%20driving/nest-chamadas/src/calls.service.ts), [nest-chamadas/src/polaris-auth.service.ts](file:///c:/Users/User/Downloads/Projeto%20driving/nest-chamadas/src/polaris-auth.service.ts) e cliente WebRTC [nest-chamadas/public/index.html](file:///c:/Users/User/Downloads/Projeto%20driving/nest-chamadas/public/index.html).
- **(6) Funcionalidades testadas com evidências (`tests/*`):**
  - [tests/chamadas_test.sh](file:///c:/Users/User/Downloads/Projeto%20driving/tests/chamadas_test.sh), [tests/chamadas_diretorio_test.sh](file:///c:/Users/User/Downloads/Projeto%20driving/tests/chamadas_diretorio_test.sh), [tests/chamadas_toque_test.sh](file:///c:/Users/User/Downloads/Projeto%20driving/tests/chamadas_toque_test.sh), [tests/chamada_gateway_test.sh](file:///c:/Users/User/Downloads/Projeto%20driving/tests/chamada_gateway_test.sh), [tests/token_agora_test.sh](file:///c:/Users/User/Downloads/Projeto%20driving/tests/token_agora_test.sh) e [nest-chamadas/prova/seguranca.js](file:///c:/Users/User/Downloads/Projeto%20driving/nest-chamadas/prova/seguranca.js).
- **(7) Funcionalidades parciais ou demonstrativas:**
  - O servidor WebRTC (`nest-chamadas`) guarda a presença em memória de processo único (adequado para 1 instância Node por servidor).
- **(8) Dependências técnicas e serviços externos:**
  - Processo Node.js (`nest-chamadas` na porta `:2705`, já mapeado no Nginx `starspolaris.conf`), `POLARIS_CHAMADAS_HMAC_SECRET`, servidor TURN (ex.: Coturn na própria VPS Oracle) para travessia de NAT simétrico/4G, e opcionalmente OpenWA (`:2785`) para envio do toque no WhatsApp ou `POLARIS_API_URL` para Agora.io.
- **(9) Custo operacional estimado e custos variáveis:**
  - **WebRTC próprio (`nest-chamadas`):** **US$ 0,00 de API** (P2P direto entre navegadores; tráfego passa pelo servidor apenas quando exige relay TURN).
  - **Modo Agora.io (`chamada_token_agora`):** 10.000 minutos/mês gratuitos na Agora.io; acima disso ~US$ 0,99 a US$ 3,99 por 1.000 minutos.
- **(10) Modelo de monetização recomendado:**
  1. **Canal de Suporte VIP / Consultoria Individual paga por sessão** (cliente compra sessão no Polaris Mart e recebe liberação da área `'chamadas'`);
  2. **Benefício exclusivo dos planos Plus (`R$ 84,90`) e Premium (`R$ 139,90`)**.
- **(11) Como vender:** Ofertar "Linha Direta de Vídeo com Especialistas / Suporte VIP com Toque no WhatsApp".
- **(12) Como cobrar:** Incluso nos planos superiores ou vendido como pacote de mentoria/atendimento no Polaris Mart.
- **(13) Potencial de receita recorrente:** **Médio-Alto (Alto valor percebido em mentorias e B2B).**
- **(14) O que falta para começar a comercializar:** **(Classe B)** Manter o daemon `nest-chamadas` rodando na VPS Oracle (via PM2/Docker) com `POLARIS_CHAMADAS_HMAC_SECRET` configurado no `.env` e no `config.php`.

---

### Ficha 18 — Governed Executor (Kernel de Governança de Agentes e Conectores Críticos)

- **(1) Nome comercial:** Polaris Governed Executor — Kernel de Governança, Aprovação Humana e Kill Switch para IA Empresarial
- **(2) O que entrega ao cliente:** Um motor de segurança corporativa para execução de ações sensíveis por agentes de IA (ERP Bling, Mercado Pago, WooCommerce, WhatsApp Z-API, Pix):
  - **Isolamento de Credenciais:** agentes nunca veem a chave real da API; usam `credential_ref` validado estritamente contra `connector_id`;
  - **Motor de Políticas (`PolicyEngine`):** classifica cada ação como risco baixo, médio ou alto (*fail-closed*: qualquer ação não mapeada é tratada como risco alto);
  - **Aprovação Humana Criptografada (`ApprovalManager`):** ações de risco alto geram pedido pendente com hash SHA-256 dos parâmetros (`params_hash`) e consumo atômico de uso único (`used_at`);
  - **Kill Switch Triplo (`KillSwitch`):** desligamento instantâneo Global, por Agente ou por Conector;
  - **Auditoria Imutável (`AuditLogger` + Triggers SQL):** tabela `audit_logs_ge` protegida por triggers no MariaDB que proíbem `UPDATE` e `DELETE`;
  - **Execução em Processo Isolado (`SandboxExecutor`):** subprocesso PHP com `open_basedir`, `disable_functions`, `allow_url_fopen=0` e timeout rígido.
- **(3) Público comprador:** Empresas B2B, escritórios contábeis/jurídicos, operações de e-commerce e clientes Enterprise que desejam automação por IA mas exigem trava humana antes de movimentar dinheiro, estoque ou enviar mensagens a clientes.
- **(4) Problema que resolve:** Resolve o maior obstáculo para adoção de IA em empresas: o medo de um agente alucinar e fazer um estorno indevido, alterar preços no ERP ou disparar mensagens erradas sem supervisão.
- **(5) Funcionalidades efetivamente implementadas (arquivos/funções):**
  - Kernel completo em [governed-executor/php/](file:///c:/Users/User/Downloads/Projeto%20driving/governed-executor/php/Gateway.php): `Gateway.php`, `PolicyEngine.php`, `ApprovalManager.php`, `KillSwitch.php`, `AuditLogger.php`, `AgentManager.php`, `SandboxExecutor.php`, `cli/execute_action.php`, `cli/admin_ge.php`, `cli/worker.php`.
  - Schema SQL com triggers de imutabilidade e usuário de privilégio mínimo `ge_app` em `governed-executor/sql/01..08.sql`.
  - Ponte e painel na Central Master em [polaris.php](file:///c:/Users/User/Downloads/Projeto%20driving/polaris.php#L5677-L5900) (`ge_kill_switch_status`, `ge_kill_switch_toggle`, `ge_aprovacoes_pendentes`, `ge_aprovacao_decidir`).
- **(6) Funcionalidades testadas com evidências (`tests/*`):**
  - [tests/ge_aprovacao_test.sh](file:///c:/Users/User/Downloads/Projeto%20driving/tests/ge_aprovacao_test.sh), [governed-executor/tests/GatewayIntegrationTest.php](file:///c:/Users/User/Downloads/Projeto%20driving/governed-executor/tests/GatewayIntegrationTest.php), [governed-executor/php/tools/verify_kill_switch.php](file:///c:/Users/User/Downloads/Projeto%20driving/governed-executor/php/tools/verify_kill_switch.php), [governed-executor/php/tools/secret_scan.php](file:///c:/Users/User/Downloads/Projeto%20driving/governed-executor/php/tools/secret_scan.php).
- **(7) Funcionalidades parciais ou demonstrativas:**
  - Os 4 conectores principais (`BlingConnector`, `MercadoPagoConnector`, `WooCommerceConnector`, `ZApiConnector`) têm contrato real implementado; os 4 conectores secundários (`PixConnector`, `BaaSConnector`, `MarketplaceConnector`, `SocialConnector`) são conectores-molde que exigem parametrização do PSP/marketplace específico antes de uso real.
- **(8) Dependências técnicas e serviços externos:**
  - MariaDB/MySQL com `governed-executor/sql/01..08.sql`, função `proc_open` habilitada no PHP e chaves `GE_DB_*` + `POLARIS_ENCRYPTION_KEY` no `config.php`.
- **(9) Custo operacional estimado e custos variáveis:**
  - **Custo variável de API do Kernel:** **US$ 0,00** (100% PHP + MariaDB local).
- **(10) Modelo de monetização recomendado:**
  1. **Licenciamento B2B / Implantação Enterprise** (Setup fee de implantação + mensalidade por empresa/agente governado);
  2. **Diferencial técnico exclusivo da oferta corporativa da Macedo Stars**.
- **(11) Como vender:** Demonstrar ao vivo para diretores/empresários uma ação financeira sendo bloqueada pelo `PolicyEngine`, aparecendo na fila de aprovação da Central Master, sendo aprovada por humano e registrada no log imutável SQL.
- **(12) Como cobrar:** Contrato B2B (Implantação R$ 1.500–R$ 5.000 + recorrência mensal R$ 297–R$ 997/mês) via link Mercado Pago ou Pix corporativo.
- **(13) Potencial de receita recorrente:** **Muito Alto no segmento B2B.**
- **(14) O que falta para começar a comercializar:** **(Classe B)** Aplicar os scripts `governed-executor/sql/01..08.sql` no banco de produção e cadastrar as credenciais do cliente via `cli/admin_ge.php`.

---

### Ficha 19 — Hub de Conectores Pessoais, Webhooks & Canal OpenWA

- **(1) Nome comercial:** Polaris Connectors — Hub de Integrações Pessoais e Empresariais em Sandbox
- **(2) O que entrega ao cliente:**
  1. **Conectores Pessoais (para assinantes Plus e Premium):** integração da própria conta do usuário com **Gmail** (envio SMTP TLS), **Discord** (webhook/bot), **Telegram** (bot pessoal), **Google Sheets** (leitura e escrita de planilhas), **Steam** (perfil e biblioteca de jogos) e **Spotify**, com credenciais cifradas (`conectores-pessoais.enc`) e execução em sandbox isolado (`conector-worker.php`);
  2. **Conectores da Plataforma (para a Macedo Stars / B2B):** **Mercado Pago**, **WooCommerce**, **Meta (WhatsApp Cloud API / Instagram / Facebook)**, **OpenWA** (`openwa.php` na porta `:2785`) e webhooks autenticados de **Hotmart, Eduzz, Kiwify e Monetizze**.
- **(3) Público comprador:** Assinantes dos planos `Plus (R$ 84,90)` e `Premium (R$ 139,90)` (únicos planos com `'conectores' => true` em `$PLANOS_DEFINICAO`) e empresas B2B.
- **(4) Problema que resolve:** Permite que o assistente Polaris execute tarefas reais no mundo externo (mandar e-mail, avisar no Telegram/Discord, preencher planilha no Google Sheets, consultar pedidos na loja WooCommerce) com isolamento de segurança.
- **(5) Funcionalidades efetivamente implementadas (arquivos/funções):**
  - Conectores pessoais e sandbox: `salvar_conector_pessoal`, `remover_conector_pessoal`, `ver_meus_conectores`, `polaris_sandbox_conector()`, `polaris_gmail_enviar`, `enviar_discord`, `enviar_telegram`, `ler_planilha`, `escrever_planilha`, `ver_steam_perfil` em [polaris.php](file:///c:/Users/User/Downloads/Projeto%20driving/polaris.php#L5180-L6025) e [conector-worker.php](file:///c:/Users/User/Downloads/Projeto%20driving/conector-worker.php#L1-L185).
  - Conectores da plataforma e webhooks: [conectores.php](file:///c:/Users/User/Downloads/Projeto%20driving/conectores.php#L1-L1619), [openwa.php](file:///c:/Users/User/Downloads/Projeto%20driving/openwa.php#L1-L129), [connectors/WebhookHandler.php](file:///c:/Users/User/Downloads/Projeto%20driving/connectors/WebhookHandler.php) e [connectors/WebhookSecurity.php](file:///c:/Users/User/Downloads/Projeto%20driving/connectors/WebhookSecurity.php).
- **(6) Funcionalidades testadas com evidências (`tests/*`):**
  - [tests/openwa_test.sh](file:///c:/Users/User/Downloads/Projeto%20driving/tests/openwa_test.sh), [tests/webhook_log_test.sh](file:///c:/Users/User/Downloads/Projeto%20driving/tests/webhook_log_test.sh), [tests/planilha_validacao_test.sh](file:///c:/Users/User/Downloads/Projeto%20driving/tests/planilha_validacao_test.sh), [tests/modo_teste_producao_test.sh](file:///c:/Users/User/Downloads/Projeto%20driving/tests/modo_teste_producao_test.sh).
- **(7) Funcionalidades parciais ou demonstrativas:**
  - O envio pelo X (Twitter) em `conectores.php` requer OAuth 1.0a não implementado por completo, enquanto Gmail, Discord, Telegram, Google Sheets, Steam, Mercado Pago, WooCommerce, Meta WhatsApp e OpenWA estão completos.
- **(8) Dependências técnicas e serviços externos:**
  - `proc_open` ativo no PHP para o sandbox `conector-worker.php`; credenciais de cada conector fornecidas pelo próprio usuário (conectores pessoais) ou no `config.php` (conectores de plataforma).
- **(9) Custo operacional estimado e custos variáveis:**
  - **US$ 0,00 para a Macedo Stars** nos conectores pessoais (Gmail, Discord, Telegram, Steam usam as credenciais gratuitas do próprio cliente).
- **(10) Modelo de monetização recomendado:** **Gatilho principal de upgrade do plano Pro (`R$ 39,90`, sem conectores) para o plano Plus (`R$ 84,90`, com conectores) e Premium (`R$ 139,90`)** — um salto de **+R$ 45,00/mês** de receita com custo adicional de API igual a zero!
- **(11) Como vender:** Mostrar na página de planos e dentro do modal `+ → Conectores` que a automação de Gmail, Telegram, Discord e Planilhas é liberada imediatamente no plano Plus.
- **(12) Como cobrar:** Upgrade automático em `/planos.html` via `checkout_self_service.php`.
- **(13) Potencial de receita recorrente:** **Altíssimo (Principal alavanca de expansão de ticket médio de R$ 39,90 para R$ 84,90).**
- **(14) O que falta para começar a comercializar:** **Nada para Gmail/Discord/Telegram/Steam (Classe A).** Para Google Sheets, basta configurar a conta de serviço (`GOOGLE_SERVICE_ACCOUNT_JSON`) se desejar oferecer planilha compartilhada.

---

### Ficha 20 — Funil Self-Service de Vendas, Checkout & Onboarding (`landing.html`, `planos.html`, `cadastro.php`, `checkout_self_service.php`)

- **(1) Nome comercial:** Motor de Vendas Self-Service, Onboarding por Convite & Conformidade LGPD
- **(2) O que entrega ao cliente:**
  - **Landing Page Comercial (`/landing.html`):** apresentação de alto impacto com mascote, benefícios, prova de segurança e CTAs;
  - **Página de Planos e Checkout Self-Service (`/planos.html` + `checkout_self_service.php`):** compra sem intervenção humana para novos clientes e upgrades para clientes existentes, com polling automático de confirmação a cada 3 segundos;
  - **Cadastro Gratuito e Sistema de Convites VIP (`/cadastro.php`):** pré-cadastro moderado ou **liberação instantânea com código de convite (`criar_codigo_convite`)** que já atribui o plano e os usos definidos pelo Admin;
  - **Termo de Uso, Privacidade LGPD (inclusive art. 14 para menores) e Barra Unificada de Cookies (`/termos/`, `cookies.js`, `cookies.css`)**.
- **(3) Público comprador:** Todo o tráfego frio e morno (visitantes de anúncios, redes sociais, indicações de membros e leitores do Blog).
- **(4) Problema que resolve:** Permite vender e ativar contas 24 horas por dia, 7 dias por semana, sem depender de atendimento manual no WhatsApp para liberar o acesso após o pagamento.
- **(5) Funcionalidades efetivamente implementadas (arquivos/funções):**
  - [landing.html](file:///c:/Users/User/Downloads/Projeto%20driving/landing.html), [planos.html](file:///c:/Users/User/Downloads/Projeto%20driving/planos.html), [cadastro.php](file:///c:/Users/User/Downloads/Projeto%20driving/cadastro.php#L1-L828), [checkout_self_service.php](file:///c:/Users/User/Downloads/Projeto%20driving/checkout_self_service.php#L1-L427), [termos/index.html](file:///c:/Users/User/Downloads/Projeto%20driving/termos/index.html), [cookies.js](file:///c:/Users/User/Downloads/Projeto%20driving/cookies.js), [cookies.css](file:///c:/Users/User/Downloads/Projeto%20driving/cookies.css).
- **(6) Funcionalidades testadas com evidências (`tests/*`):**
  - [tests/jornada_conta_nova_test.sh](file:///c:/Users/User/Downloads/Projeto%20driving/tests/jornada_conta_nova_test.sh), [tests/lgpd_termos_test.sh](file:///c:/Users/User/Downloads/Projeto%20driving/tests/lgpd_termos_test.sh), [tests/exclusao_conta_test.sh](file:///c:/Users/User/Downloads/Projeto%20driving/tests/exclusao_conta_test.sh), [tests/pacote_test.sh](file:///c:/Users/User/Downloads/Projeto%20driving/tests/pacote_test.sh).
- **(7) Funcionalidades parciais ou demonstrativas:** Nenhuma. Todo o fluxo é real e transacional.
- **(8) Dependências técnicas e serviços externos:**
  - `MERCADOPAGO_ACCESS_TOKEN` e `MERCADOPAGO_WEBHOOK_SECRET` no `config.php` (e opcionalmente SMTP Gmail do Admin para envio de e-mail de boas-vindas em `cadastro.php`).
- **(9) Custo operacional estimado e custos variáveis:**
  - **US$ 0,00** de fixo; apenas taxa transacional do Mercado Pago sobre vendas aprovadas.
- **(10) Modelo de monetização recomendado:** Motor central de conversão para Assinaturas (`Pro`, `Plus`, `Premium`) e Vendas por Convite Pré-Pago (vender códigos de convite em lotes para empresas/escolas).
- **(11) Como vender:** Tráfego direto para `https://starspolaris.com/landing.html` e `https://starspolaris.com/planos.html`.
- **(12) Como cobrar:** Checkout Pro (Pix, Cartão de Crédito, Saldo MP) integrado ao `checkout_self_service.php`.
- **(13) Potencial de receita recorrente:** **Máximo (É a caixa registradora automática do ecossistema).**
- **(14) O que falta para começar a comercializar:** **(Classe A/B)** Configurar `MERCADOPAGO_ACCESS_TOKEN` e `MERCADOPAGO_WEBHOOK_SECRET` de produção no `config.php`.

---

### Ficha 21 — Central Master, Painel Glass, Livro Financeiro & Fechamento Mensal

- **(1) Nome comercial:** Polaris Master Command & Livro Financeiro Empresarial
- **(2) O que entrega ao cliente:**
  1. **Painel em Vidro (`PainelGlassView`) e Central Master (`18 abas`):** monitoramento em tempo real de presença, métricas, gastos de API por provedor, saldos remanescentes nos fornecedores (`saldos_apis`), Fundo de Infraestrutura (`R$ disponível` vs. `R$ necessário`), alertas de força bruta, Kill Switch Global, alternância Modo Teste/Produção, gestão de administradores temporários (`admins-extra.json` com validade em dias) e auditoria completa;
  2. **Livro de Lançamentos e Fechamento Mensal (`financeiro_*` em `polaris.php:11200-11650`):** controle financeiro empresarial em centavos inteiros (vendas, custos e **pagamento por peça produzida** calculado automaticamente pelo servidor `quantidade × valor_unitario`), histórico imutável com estorno justificado e fotografia mensal consolidada (`fechamentos-mensais.json`).
- **(3) Público comprador:** Uso executivo da Macedo Stars e **clientes B2B (confecções, oficinas, pequenas indústrias e prestadores de serviço)** que precisam controlar produção por peça, custos, vendas e comprovantes PDF.
- **(4) Problema que resolve:** Dá visibilidade total de margem e segurança da operação em uma única tela e resolve o controle de pagamento por peça/facção e fechamento mensal sem planilhas frágeis.
- **(5) Funcionalidades efetivamente implementadas (arquivos/funções):**
  - Painel e Governança Master: `dashboard_executivo`, `ver_metricas`, `saldos_apis`, `historico_gastos`, `ver_alertas_seguranca`, `master_kill_switch_toggle`, `master_modo_toggle`, `master_criar_admin`, `master_renovar_admin`, `master_revogar_admin` em [polaris.php](file:///c:/Users/User/Downloads/Projeto%20driving/polaris.php#L3083-L4500).
  - Livro Financeiro e Fechamento Mensal: `financeiro_lancar`, `financeiro_remover`, `financeiro_listar`, `financeiro_fechar_mes`, `financeiro_fechamentos_listar` em [polaris.php](file:///c:/Users/User/Downloads/Projeto%20driving/polaris.php#L11200-L11650).
- **(6) Funcionalidades testadas com evidências (`tests/*`):**
  - [tests/painel_glass_test.sh](file:///c:/Users/User/Downloads/Projeto%20driving/tests/painel_glass_test.sh) (39 checks aprovados), [tests/livro_fechamento_test.sh](file:///c:/Users/User/Downloads/Projeto%20driving/tests/livro_fechamento_test.sh), [tests/auth_permissoes_test.sh](file:///c:/Users/User/Downloads/Projeto%20driving/tests/auth_permissoes_test.sh).
- **(7) Funcionalidades parciais ou demonstrativas:** Nenhuma. Todas as 14 fontes do Painel Glass e o Livro Financeiro leem e gravam dados reais sem estimativas nem números simulados (`Math.random` é proibido por teste em `painel_glass_test.sh:65`).
- **(8) Dependências técnicas e serviços externos:**
  - **Nenhuma.** Roda 100% em PHP sobre arquivos JSON transacionais (`flock LOCK_EX`).
- **(9) Custo operacional estimado e custos variáveis:**
  - **US$ 0,00**.
- **(10) Modelo de monetização recomendado:**
  1. **Gestão interna da Macedo Stars** (proteção de margem);
  2. **Venda como ERP Leve / Sistema de Controle de Produção por Peça e Fechamento Mensal** em implantações B2B dedicadas.
- **(11) Como vender:** Para donos de confecções, oficinas e pequenas fábricas: "Controle cada peça produzida, arquive boletos/NFs do e-mail automaticamente e feche o mês com 1 clique".
- **(12) Como cobrar:** Licença de implantação B2B + assinatura mensal de suporte/hospedagem.
- **(13) Potencial de receita recorrente:** **Alto no nicho B2B industrial/confecção.**
- **(14) O que falta para começar a comercializar:** **Nada (Classe A).** 100% pronto e validado.

---

### Ficha 22 — Biblioteca de 43 Guias Técnicos Passo a Passo + Acervo Público de Emergência / Sobrevivência

- **(1) Nome comercial:** Academia Prática Stars Polaris — 43 Guias Técnicos & Biblioteca de Sobrevivência e Defesa Civil
- **(2) O que entrega ao cliente:**
  1. **43 Guias Técnicos Interativos (`guias/*.html`):** tutoriais práticos ilustrados com SVGs exclusivos (`guias-marcas.js`) e passos estruturados (`guias-conteudo.js` / `guias-capitulos.json`), cobrindo uso profissional de IA, segurança digital, finanças, negócios e ferramentas do ecossistema;
  2. **Acervo Público Curado (`acervo-publico.json`):** biblioteca organizada de manuais oficiais e de domínio público sobre primeiros socorros, defesa civil, sobrevivência, mecânica, saúde e preparação familiar, com marcação de leitura por usuário (`acervo-status.json`).
- **(3) Público comprador:** Todos os assinantes (especialmente público geral, famílias e iniciantes em tecnologia/preparação).
- **(4) Problema que resolve:** Muitos usuários pagam por uma IA e não sabem o que perguntar ("síndrome da tela em branco"). Os 43 guias e o Acervo entregam utilidade prática imediata, organizada e visual desde o primeiro acesso.
- **(5) Funcionalidades efetivamente implementadas (arquivos/funções):**
  - 43 páginas em `guias/*.html`, gerador e validador em [ferramentas/gerar-guias.js](file:///c:/Users/User/Downloads/Projeto%20driving/ferramentas/gerar-guias.js), [ferramentas/guias-conteudo.js](file:///c:/Users/User/Downloads/Projeto%20driving/ferramentas/guias-conteudo.js), [ferramentas/guias-marcas.js](file:///c:/Users/User/Downloads/Projeto%20driving/ferramentas/guias-marcas.js) e [ferramentas/gerar-acervo.js](file:///c:/Users/User/Downloads/Projeto%20driving/ferramentas/gerar-acervo.js).
  - Endpoints `guias_disponiveis`, `play_listar`, `play_marcar`, `acervo_listar`, `acervo_marcar` em [polaris.php](file:///c:/Users/User/Downloads/Projeto%20driving/polaris.php#L7660-L7855).
- **(6) Funcionalidades testadas com evidências (`tests/*`):**
  - [tests/guias_nao_genericos_test.sh](file:///c:/Users/User/Downloads/Projeto%20driving/tests/guias_nao_genericos_test.sh), [tests/acervo_curadoria_test.sh](file:///c:/Users/User/Downloads/Projeto%20driving/tests/acervo_curadoria_test.sh), [tests/play_test.sh](file:///c:/Users/User/Downloads/Projeto%20driving/tests/play_test.sh).
- **(7) Funcionalidades parciais ou demonstrativas:** Nenhuma nos guias escritos e no acervo (100% completos e empacotados pelo `montar-pacote.js`).
- **(8) Dependências técnicas e serviços externos:**
  - **Nenhuma em produção.** Os 43 guias e o `acervo-publico.json` são servidos localmente.
- **(9) Custo operacional estimado e custos variáveis:**
  - **US$ 0,00**.
- **(10) Modelo de monetização recomendado:**
  1. **Infoproduto de Entrada (Low-Ticket R$ 19,90 a R$ 39,90)** ou bônus irresistível na assinatura `Pro (R$ 39,90)`;
  2. **Isca Digital (Lead Magnet)** liberando 3 guias gratuitos para converter no plano pago.
- **(11) Como vender:** Anunciar "Acesso imediato a 43 Guias Práticos de IA, Negócios e Segurança + Manual Completo de Emergência e Sobrevivência".
- **(12) Como cobrar:** Incluso nos planos pagos ou vendido como acesso por área (`'guias'`) via código de convite / Mercado Pago.
- **(13) Potencial de receita recorrente:** **Alto (Custo zero de entrega = 100% de margem líquida).**
- **(14) O que falta para começar a comercializar:** **Nada (Classe A).** Já está 100% pronto e incluído no pacote de deploy.

---

### Ficha 23 — Suite de 11 Agentes Autônomos e Sob Demanda (`polaris.php:10358-12260`)

- **(1) Nome comercial:** Polaris Autonomous Workforce — Equipe de 11 Agentes de Operação, Finanças, Marketing e Comunicação
- **(2) O que entrega ao cliente:** Uma equipe digital dividida em 6 departamentos (`Comunicação`, `Produção/Técnica`, `Financeiro`, `Marketing`, `Conteúdo`, `Vendas`), com fila única de aprovação humana em 2 cliques e permissões granulares por departamento:
  - **8 Agentes Determinísticos (Custo Zero de IA):**
    1. `email-triagem` (triagem IMAP Gmail a cada 15 min em 7 categorias, inclusive `B2G/licitações`);
    2. `briefing-agenda` (leitura iCal a cada 15 min, cruzamento com e-mails dos participantes e alerta de conflitos);
    3. `piloto-do-dia` (briefing diário às 08:00 com pedidos, estoque baixo, serviços e pendências);
    4. `vigia-servicos` (monitoramento HTTP a cada 5 min com alerta de queda e retorno);
    5. `arquivador-comprovantes` (extração e organização automática de anexos `%PDF-` de boletos, comprovantes e notas fiscais do Gmail por `AAAA-MM/tipo/`);
    6. `fechamento-mensal` (consolidação contábil do mês anterior a partir do Livro Financeiro);
    7. `radar-concorrentes` (monitoramento HTTPS de mudanças de preços `R$`, títulos e H1 em até 20 concorrentes);
    8. `analisador-funil` (diagnóstico matemático de CTR e conversão de criativos/ganchos colados em CSV/TSV);
  - **1 Agente de Webhook com Aprovação Humana (Custo Zero de IA na triagem):**
    9. `whatsapp-triagem` (classifica mensagens recebidas no webhook Meta e prepara pedido na fila de aprovação);
  - **2 Agentes com IA Anthropic Claude (Com Teto de Custo por Hora):**
    10. `rascunho-estilo` (aprende com até 40 e-mails reais enviados pelo dono e gera respostas no mesmo tom, teto de 20/hora, sempre exigindo aprovação humana antes do envio);
    11. `pos-reuniao` (transforma anotações de reunião em resumo, decisões e até 12 tarefas com responsável e prazo, teto de 10/hora).
- **(3) Público comprador:** Empresários, gestores de e-commerce, prestadores de serviço B2B, agências de marketing e operação própria da Macedo Stars.
- **(4) Problema que resolve:** Automatiza rotinas repetitivas de backoffice (separar boletos/NFs no e-mail, vigiar se o site ou câmera caiu, monitorar preços de concorrentes, diagnosticar anúncios ruins, preparar ata de reunião e responder clientes no estilo do dono) sem risco de envio descontrolado.
- **(5) Funcionalidades efetivamente implementadas (arquivos/funções):**
  - Catálogo, agendamento, fila de aprovações, permissões por departamento e executores dos 11 agentes em [polaris.php](file:///c:/Users/User/Downloads/Projeto%20driving/polaris.php#L10358-L12260) (`agentes_listar`, `agentes_alternar`, `agentes_executar`, `agentes_executar_vencidos`, `aprovacoes_listar`, `aprovacoes_decidir`, `agentes_permissoes_*`, `triagem_*`, `estilo_*`, `comprovantes_*`, `funil_*`, `radar_concorrentes_*`, `agenda_*`, `reunioes_*`). Documentado em [LEIA-AGENTES.md](file:///c:/Users/User/Downloads/Projeto%20driving/LEIA-AGENTES.md#L1-L237).
- **(6) Funcionalidades testadas com evidências (`tests/*`):**
  - **11 suítes dedicadas:** [tests/agentes_registro_test.sh](file:///c:/Users/User/Downloads/Projeto%20driving/tests/agentes_registro_test.sh), [tests/agentes_triagem_test.sh](file:///c:/Users/User/Downloads/Projeto%20driving/tests/agentes_triagem_test.sh), [tests/agentes_vigia_piloto_test.sh](file:///c:/Users/User/Downloads/Projeto%20driving/tests/agentes_vigia_piloto_test.sh), [tests/aprovacoes_fila_test.sh](file:///c:/Users/User/Downloads/Projeto%20driving/tests/aprovacoes_fila_test.sh), [tests/rascunho_estilo_test.sh](file:///c:/Users/User/Downloads/Projeto%20driving/tests/rascunho_estilo_test.sh), [tests/arquivador_comprovantes_test.sh](file:///c:/Users/User/Downloads/Projeto%20driving/tests/arquivador_comprovantes_test.sh), [tests/livro_fechamento_test.sh](file:///c:/Users/User/Downloads/Projeto%20driving/tests/livro_fechamento_test.sh), [tests/analisador_funil_test.sh](file:///c:/Users/User/Downloads/Projeto%20driving/tests/analisador_funil_test.sh), [tests/radar_concorrentes_test.sh](file:///c:/Users/User/Downloads/Projeto%20driving/tests/radar_concorrentes_test.sh), [tests/briefing_agenda_test.sh](file:///c:/Users/User/Downloads/Projeto%20driving/tests/briefing_agenda_test.sh), [tests/pos_reuniao_test.sh](file:///c:/Users/User/Downloads/Projeto%20driving/tests/pos_reuniao_test.sh).
- **(7) Funcionalidades parciais ou demonstrativas:**
  - Conforme documentado honestamente em [LEIA-AGENTES.md](file:///c:/Users/User/Downloads/Projeto%20driving/LEIA-AGENTES.md#L46-L50), Make.com e Bling no `vigia-servicos` só são sondados se o operador configurar suas URLs em `POLARIS_VIGIA_SERVICOS` (caso contrário aparecem como `"Sem integração"`, nunca como falso `"No ar"`).
- **(8) Dependências técnicas e serviços externos:**
  - Para `fechamento-mensal`, `analisador-funil`, `piloto-do-dia`: **Zero dependências externas**.
  - Para `radar-concorrentes` e `briefing-agenda`: Apenas URLs HTTPS em `POLARIS_RADAR_CONCORRENTES` e `POLARIS_AGENDA_ICS_URL`.
  - Para `email-triagem` e `arquivador-comprovantes`: Senha de app do Gmail conectada pelo dono (`POLARIS_AGENTES_DONO`).
  - Para `rascunho-estilo` e `pos-reuniao`: `ANTHROPIC_API_KEY`.
  - Para execução proativa automática: 1 linha de cron no cPanel/servidor (`agentes_executar_vencidos` a cada minuto).
- **(9) Custo operacional estimado e custos variáveis:**
  - **US$ 0,00** para 9 dos 11 agentes.
  - ~US$ 0,003 a US$ 0,01 por rascunho/ata nos 2 agentes que usam Claude (limitados a 20/h e 10/h).
- **(10) Modelo de monetização recomendado:**
  1. **Implantação B2B "Backoffice Autônomo Stars Polaris"** (Setup R$ 997 a R$ 2.997 + mensalidade R$ 197 a R$ 497/mês por empresa);
  2. **Diferencial exclusivo para venda de acessos Admin departamentais** (`master_criar_admin` + `agentes_permissoes_salvar`).
- **(11) Como vender:** Vender como "Funcionários Digitais Supervisionados": mostrar na prática o Arquivador salvando todos os boletos/NFs do mês em pastas organizadas, o Radar detectando mudança de preço no concorrente e o Analisador de Funil apontando qual anúncio pausar.
- **(12) Como cobrar:** Assinatura B2B ou pacote de implantação via Mercado Pago.
- **(13) Potencial de receita recorrente:** **Altíssimo (Substitui horas de assistente administrativo/financeiro com custo de servidor praticamente zero).**
- **(14) O que falta para começar a comercializar:** **Nada no código (Classe A para os 8 agentes determinísticos; Classe B para os 2 agentes com Claude).** Basta configurar a linha do cron (`LEIA-AGENTES.md:57`) e ativar os agentes desejados no painel.

---

### Ficha 24 — Produtos de Roadmap Declarados como `"Em Breve"` no Portal 3D (`Tender Intelligence`, `Polaris Music`, `Demanda Produzida`, `Máquinas Programadas`)

- **(1) Nome comercial:** Módulos de Expansão Futura (`Tender Intelligence`, `Polaris Music`, `Demanda Produzida`, `Máquinas Programadas`)
- **(2) O que entrega ao cliente:** Atualmente exibem apenas cartões de expectativa (`estado: 'Em breve'`) na faixa inferior do Portal 3D ([polaris-portal.js](file:///c:/Users/User/Downloads/Projeto%20driving/polaris-portal.js#L52-L55)). *(Nota: para licitações existe hoje apenas a regra de classificação `'b2g'` no agente `email-triagem`, e para música existe apenas o conector pessoal Spotify em `polaris.php`).*
- **(3) Público comprador:** Futuro público B2G (licitações), indústria/automação e entretenimento.
- **(4) Problema que resolve:** Sinaliza visão de longo prazo do ecossistema, mas **não deve ser vendido como funcionalidade entregue hoje**.
- **(5) Funcionalidades efetivamente implementadas (arquivos/funções):** Apenas entradas estáticas no array `EM_BREVE` em [polaris-portal.js](file:///c:/Users/User/Downloads/Projeto%20driving/polaris-portal.js#L52-L55).
- **(6) Funcionalidades testadas com evidências (`tests/*`):** [tests/portal_espacial_test.sh](file:///c:/Users/User/Downloads/Projeto%20driving/tests/portal_espacial_test.sh) verifica que cartões `"Em breve"` não abrem links quebrados.
- **(7) Funcionalidades parciais ou demonstrativas:** **100% demonstrativos (Vitrine de Roadmap — Classe E).**
- **(8) Dependências técnicas e serviços externos:** Não aplicável no estado atual.
- **(9) Custo operacional estimado e custos variáveis:** **US$ 0,00**.
- **(10) Modelo de monetização recomendado:** **Não comercializar até implementação real.** Caso deseje validar demanda antes de construir, usar página de lista de espera (captura de interesse via `cg_interesse` na Community).
- **(11) Como vender:** Apresentar exclusivamente como visão futura de roadmap, nunca como item contratual atual.
- **(12) Como cobrar:** Não cobrar.
- **(13) Potencial de receita recorrente:** Futuro (especialmente `Tender Intelligence` para o mercado B2G de licitações).
- **(14) O que falta para começar a comercializar:** **(Classe E)** Desenvolvimento completo de backend e frontend.

---

## 4. Matriz de Monetização por Produto (Avaliação dos 16 Modelos Comerciais)

A tabela abaixo cruza **cada produto/módulo real do ecossistema** com os **16 modelos de monetização solicitados**, classificando cada combinação como:
- **`[PRONTO]`** — Suportado diretamente pelo código atual hoje;
- **`[CONFIG]`** — Suportado pelo código mediante ativação de flag/credencial ou configuração de catálogo no painel Admin;
- **`[OPERACIONAL]`** — Viável comercialmente hoje por contrato/link Mercado Pago + liberação Admin (`criar_codigo_convite` ou `master_criar_admin`);
- **`[N/A]`** — Modelo não aplicável à natureza daquele módulo.

### 4.1 Matriz Consolidada (Parte 1: Modelos 1 a 8)

| Produto / Módulo | 1. Assinatura Mensal/Anual | 2. Venda Avulsa / Licença | 3. Por Usuário (Seat) | 4. Por Unidade / Câmera / Dispositivo | 5. Por Uso (Pay-as-you-go) | 6. Créditos Pré-Pagos | 7. Pacotes (Bundles) | 8. Comissão sobre Vendas (Take-Rate) |
| :--- | :---: | :---: | :---: | :---: | :---: | :---: | :---: | :---: |
| **01. Polaris Home & Portal 3D** | `[PRONTO]` *(Free/Pro/Plus/Premium)* | `[OPERACIONAL]` | `[PRONTO]` | `[N/A]` | `[N/A]` | `[N/A]` | `[PRONTO]` | `[N/A]` |
| **02. Polaris AI (Chat, Imagem, Vídeo)** | `[PRONTO]` *(`R$ 39,90` a `R$ 139,90`)* | `[N/A]` | `[PRONTO]` | `[N/A]` | `[PRONTO]` *(desconta USD por img/vídeo)* | `[PRONTO]` *(`$PACOTES_SALDO_EXTRA`)* | `[PRONTO]` *(`p20`/`p50`/`p100`)* | `[N/A]` |
| **03. Polaris Voz (ElevenLabs / Nativa)** | `[PRONTO]` *(franquia `limite_voz`/dia)* | `[N/A]` | `[PRONTO]` | `[N/A]` | `[CONFIG]` *(dentro do teto)* | `[N/A]` *(não usa saldo extra por design)* | `[PRONTO]` *(incluso nos tiers)* | `[N/A]` |
| **04. Polaris Security (CFTV & Mapa Isométrico)** | `[OPERACIONAL]` *(gestão mensal)* | `[PRONTO]` *(laudo/vistoria avulsa)* | `[PRONTO]` *(via `admins-extra`)* | **`[PRONTO]`** *(até 60 câmeras/planta)* | `[N/A]` | `[N/A]` | `[OPERACIONAL]` *(Projeto + Vistoria)* | `[N/A]` |
| **05. Polaris Live Location & Mapa OSM** | `[PRONTO]` *(planos pagos/família)* | `[N/A]` | `[PRONTO]` *(membros da família)* | `[OPERACIONAL]` *(por celular/equipe)* | `[N/A]` | `[N/A]` | `[PRONTO]` *(Pacote Família)* | `[N/A]` |
| **06. Polaris Bank & Rewards** | `[N/A]` | `[N/A]` | `[N/A]` | `[N/A]` | `[PRONTO]` *(consumo carteira)* | **`[PRONTO]`** *(`R$ 19,90` / `49,90` / `99,90`)* | **`[PRONTO]`** *(spread ~2,8x)* | `[N/A]` |
| **07. Polaris Mart (Loja & Afiliados)** | `[N/A]` | **`[PRONTO]`** *(produtos catálogo)* | `[N/A]` | `[N/A]` | `[N/A]` | **`[CONFIG]`** *(compra c/ saldo)* | `[PRONTO]` *(kits no catálogo)* | **`[PRONTO]`** *(afiliados)* |
| **08. Polaris Club (Benefícios)** | **`[PRONTO]`** *(retém Pro/Plus/Premium)* | `[N/A]` | `[PRONTO]` | `[N/A]` | `[N/A]` | `[N/A]` | `[PRONTO]` *(Club + IA + Guias)* | `[N/A]` |
| **09. Stars Polaris Community** | `[PRONTO]` *(comunidade fechada)* | `[OPERACIONAL]` *(acesso vitalício)* | `[PRONTO]` | `[N/A]` | `[N/A]` | `[N/A]` | `[PRONTO]` | `[PRONTO]` *(via Creators)* |
| **10. Growth Network & Creators** | **`[PRONTO]`** *(`cg_assinatura_criar`)* | **`[PRONTO]`** *(`cg_gorjeta_enviar`)* | `[PRONTO]` | `[N/A]` | `[N/A]` | `[N/A]` | `[OPERACIONAL]` | **`[PRONTO]`** *(`10%` criadores)* |
| **11. Autonomous Commerce (Community)** | `[N/A]` | **`[CONFIG]`** *(`cg_pedido_criar`)* | `[N/A]` | `[N/A]` | `[N/A]` | `[N/A]` | `[PRONTO]` *(variações)* | **`[PRONTO]`** *(`12%` lojistas)* |
| **12. Revenue Engine (Interno)** | `[N/A]` | `[N/A]` | `[N/A]` | `[N/A]` | `[N/A]` | `[N/A]` | `[N/A]` | **`[PRONTO]`** *(apura 10%–12%)* |
| **13. Polaris Blog (`/blog/`)** | `[N/A]` *(topo de funil aberto)* | `[OPERACIONAL]` *(publipost avulso)* | `[N/A]` | `[N/A]` | `[N/A]` | `[N/A]` | `[OPERACIONAL]` *(Post + Banner)* | `[PRONTO]` *(links afiliados)* |
| **15. Radar Stars Polaris (`/radar/`)** | `[PRONTO]` *(incluso nos planos)* | `[N/A]` | `[PRONTO]` | `[N/A]` | `[N/A]` | `[N/A]` | `[PRONTO]` | `[PRONTO]` *(via `radar_clima`)* |
| **16. Polaris Play (Vídeo-Guias & HLS)** | `[PRONTO]` *(acesso por área)* | `[OPERACIONAL]` *(cursos avulsos)* | `[PRONTO]` | `[N/A]` | `[N/A]` | `[N/A]` | `[PRONTO]` *(Guias + Vídeos)* | `[PRONTO]` *(via `play_banners`)* |
| **17. Chamadas em Tempo Real** | `[PRONTO]` *(área `'chamadas'`)* | `[OPERACIONAL]` *(sessão mentoria)* | `[PRONTO]` | `[N/A]` | `[N/A]` | `[N/A]` | `[PRONTO]` *(Plano Plus/Premium)* | `[PRONTO]` *(via `calls_sugestoes`)* |
| **18. Governed Executor (GE)** | `[OPERACIONAL]` *(licença B2B mensal)* | `[OPERACIONAL]` *(licença perpétua)* | `[PRONTO]` *(por agente/admin)* | `[N/A]` | `[N/A]` | `[N/A]` | `[OPERACIONAL]` *(GE + Agentes)* | `[N/A]` |
| **19. Conectores Pessoais & OpenWA** | **`[PRONTO]`** *(exclusivo Plus/Premium)* | `[N/A]` | `[PRONTO]` | `[N/A]` | `[N/A]` | `[N/A]` | `[PRONTO]` *(Plano Plus R$ 84,90)* | `[N/A]` |
| **20. Funil Self-Service & Convites** | **`[PRONTO]`** *(`checkout_self_service`)* | **`[PRONTO]`** *(links e convites)* | `[PRONTO]` | `[N/A]` | `[N/A]` | **`[PRONTO]`** | **`[PRONTO]`** | `[N/A]` |
| **21. Central Master & Livro Financeiro** | `[OPERACIONAL]` *(SaaS B2B)* | `[OPERACIONAL]` *(implantação)* | `[PRONTO]` *(`admins-extra`)* | `[N/A]` | `[N/A]` | `[N/A]` | `[OPERACIONAL]` *(ERP + Agentes)* | `[N/A]` |
| **22. 43 Guias & Acervo Público** | **`[PRONTO]`** *(retenção/entrada)* | `[OPERACIONAL]` *(acesso área `guias`)* | `[PRONTO]` | `[N/A]` | `[N/A]` | `[N/A]` | **`[PRONTO]`** | `[N/A]` |
| **23. Suite de 11 Agentes** | `[OPERACIONAL]` *(mensalidade B2B)* | `[OPERACIONAL]` *(setup por agente)* | `[PRONTO]` *(por depto liberado)* | `[N/A]` | `[N/A]` | `[N/A]` | **`[OPERACIONAL]`** *(Pacotes Depto)* | `[N/A]` |

---

### 4.2 Matriz Consolidada (Parte 2: Modelos 9 a 16)

| Produto / Módulo | 9. Taxa por Transação | 10. Marketplace (Lojista/Vitrine) | 11. Serviços Premium (Add-ons VIP) | 12. White-Label / Licenciamento B2B | 13. Revendedores / Parceiros (MGM) | 14. Publicidade / Patrocínios | 15. Afiliados (CPA / Rev-Share) | 16. Implantação / Configuração (Setup Fee) |
| :--- | :---: | :---: | :---: | :---: | :---: | :---: | :---: | :---: |
| **01. Polaris Home & Portal 3D** | `[N/A]` | `[N/A]` | `[PRONTO]` | **`[PRONTO]`** *(temas/cores customizáveis)* | `[PRONTO]` *(`rewards_indicacao`)* | `[N/A]` | `[PRONTO]` | **`[OPERACIONAL]`** |
| **02. Polaris AI (Chat, Imagem, Vídeo)** | `[N/A]` | `[N/A]` | `[PRONTO]` *(Veo 3.1 Padrão)* | `[OPERACIONAL]` *(c/ chaves do cliente)* | `[PRONTO]` *(`500 pts`/indicação)* | `[N/A]` | `[PRONTO]` | `[OPERACIONAL]` *(prompt custom)* |
| **03. Polaris Voz (ElevenLabs / Nativa)** | `[N/A]` | `[N/A]` | **`[CONFIG]`** *(voz `multilingue` VIP)* | `[CONFIG]` *(voz clonada da marca)* | `[N/A]` | `[N/A]` | `[N/A]` | `[CONFIG]` *(setup de Voice ID)* |
| **04. Polaris Security (CFTV & Mapa Isométrico)** | `[N/A]` | `[N/A]` | **`[PRONTO]`** *(Auditoria LGPD CFTV)* | **`[PRONTO]`** *(p/ empresas de segurança)* | `[OPERACIONAL]` *(parceria integradores)* | `[N/A]` | `[N/A]` | **`[PRONTO]`** *(setup planta/NVR)* |
| **05. Polaris Live Location & Mapa OSM** | `[N/A]` | `[N/A]` | `[PRONTO]` | `[OPERACIONAL]` *(frotas/equipes)* | `[N/A]` | `[N/A]` | `[N/A]` | `[OPERACIONAL]` |
| **06. Polaris Bank & Rewards** | `[PRONTO]` *(spread embutido)* | `[N/A]` | `[N/A]` | `[OPERACIONAL]` | **`[PRONTO]`** *(código indicação MGM)* | `[N/A]` | **`[PRONTO]`** *(`RewardEngine`)* | `[N/A]` |
| **07. Polaris Mart (Loja & Afiliados)** | `[N/A]` | **`[PRONTO]`** *(`produtos.json`)* | `[PRONTO]` | `[OPERACIONAL]` | `[PRONTO]` | **`[PRONTO]`** *(`ContextualInjector`)* | **`[PRONTO]`** *(Hotmart/Kiwify/Eduzz/Woo)* | `[OPERACIONAL]` *(cadastro vitrine)* |
| **08. Polaris Club (Benefícios)** | `[N/A]` | `[PRONTO]` *(frete/cashback)* | **`[PRONTO]`** *(Tier Premium `3x`)* | `[PRONTO]` | `[PRONTO]` | `[N/A]` | `[N/A]` | `[N/A]` |
| **09. Stars Polaris Community** | `[N/A]` | **`[PRONTO]`** *(posts tipo `vitrine`)* | `[PRONTO]` *(Páginas/Grupos VIP)* | **`[PRONTO]`** *(comunidade própria)* | `[PRONTO]` | **`[PRONTO]`** *(posts patrocinados)* | `[PRONTO]` | **`[OPERACIONAL]`** |
| **10. Growth Network & Creators** | **`[PRONTO]`** *(`10%` s/ gorjeta)* | `[PRONTO]` *(campanhas)* | `[PRONTO]` *(Growth Director)* | `[OPERACIONAL]` | `[PRONTO]` *(captura `cg_leads`)* | `[PRONTO]` *(campanhas)* | `[PRONTO]` | `[OPERACIONAL]` |
| **11. Autonomous Commerce (Community)** | **`[PRONTO]`** *(`12%` s/ pedido)* | **`[PRONTO]`** *(estoque + dropshipping)* | `[N/A]` | `[OPERACIONAL]` | `[PRONTO]` *(fornecedores drop)* | `[N/A]` | `[PRONTO]` | `[OPERACIONAL]` *(onboarding lojista)* |
| **12. Revenue Engine (Interno)** | **`[PRONTO]`** *(`cg_receita`)* | `[PRONTO]` | `[N/A]` | `[PRONTO]` *(webhooks `cg_entregas`)* | `[N/A]` | `[N/A]` | `[N/A]` | `[OPERACIONAL]` |
| **13. Polaris Blog (`/blog/`)** | `[N/A]` | `[N/A]` | `[N/A]` | `[PRONTO]` | `[N/A]` | **`[PRONTO]`** *(publiposts/banners)* | **`[PRONTO]`** *(artigos review)* | `[N/A]` |
| **15. Radar Stars Polaris (`/radar/`)** | `[N/A]` | `[PRONTO]` *(ofertas por clima)* | `[PRONTO]` | `[OPERACIONAL]` | `[N/A]` | **`[PRONTO]`** *(`radar_clima`)* | **`[PRONTO]`** *(`radar_clima`)* | `[N/A]` |
| **16. Polaris Play (Vídeo-Guias & HLS)** | `[N/A]` | `[PRONTO]` *(overlay de produtos)* | `[PRONTO]` *(cursos fechados)* | `[PRONTO]` *(academia corporativa)* | `[N/A]` | **`[PRONTO]`** *(`play_banners`)* | **`[PRONTO]`** *(`play_banners`)* | `[OPERACIONAL]` *(produção/upload)* |
| **17. Chamadas em Tempo Real** | `[N/A]` | `[N/A]` | **`[PRONTO]`** *(Mentoria 1-a-1)* | `[OPERACIONAL]` | `[N/A]` | **`[PRONTO]`** *(`calls_sugestoes`)* | **`[PRONTO]`** *(`calls_sugestoes`)* | `[OPERACIONAL]` |
| **18. Governed Executor (GE)** | `[N/A]` | `[N/A]` | **`[PRONTO]`** *(Governança IA)* | **`[PRONTO]`** *(diferencial B2B)* | `[N/A]` | `[N/A]` | `[N/A]` | **`[PRONTO]`** *(alto ticket B2B)* |
| **19. Conectores Pessoais & OpenWA** | `[N/A]` | `[N/A]` | **`[PRONTO]`** *(Planos Plus/Premium)* | `[OPERACIONAL]` | `[N/A]` | `[N/A]` | `[N/A]` | **`[OPERACIONAL]`** *(setup Z-API/Woo/Bling)* |
| **20. Funil Self-Service & Convites** | `[N/A]` | `[N/A]` | `[N/A]` | `[PRONTO]` | **`[PRONTO]`** *(lotes de `codigo_convite`)* | `[N/A]` | `[N/A]` | `[N/A]` |
| **21. Central Master & Livro Financeiro** | `[N/A]` | `[N/A]` | `[PRONTO]` *(acesso Admin temporal)* | **`[PRONTO]`** *(gestão multi-admin)* | `[OPERACIONAL]` | `[N/A]` | `[N/A]` | **`[PRONTO]`** *(implantação financeira)* |
| **22. 43 Guias & Acervo Público** | `[N/A]` | `[N/A]` | `[PRONTO]` | **`[PRONTO]`** *(treinamento equipe)* | `[PRONTO]` *(bônus de indicação)* | `[N/A]` | `[N/A]` | `[N/A]` |
| **23. Suite de 11 Agentes** | `[N/A]` | `[N/A]` | **`[PRONTO]`** *(Agentes por Depto)* | **`[PRONTO]`** *(Backoffice B2B)* | `[OPERACIONAL]` | `[N/A]` | `[N/A]` | **`[PRONTO]`** *(Setup R$ 997–R$ 2.997)* |


---

## 6. Estratégia de Planos, Empacotamento e Análise de Margem Híbrida

---

### 6.1 Comparativo Direto: Planos no Código Atual vs. Referência Histórica Comercial

No código-fonte atual ([polaris.php](file:///c:/Users/User/Downloads/Projeto%20driving/polaris.php#L407-L438), [checkout_self_service.php](file:///c:/Users/User/Downloads/Projeto%20driving/checkout_self_service.php#L115-L119) e [planos.html](file:///c:/Users/User/Downloads/Projeto%20driving/planos.html)), a grade de assinatura foi consolidada em **4 tiers técnicos** (`free`, `pro`, `plus`, `premium`), enquanto a referência comercial histórica trabalhava com **5 faixas** (`Free R$ 0`, `Start R$ 49,90`, `Pro R$ 99,90`, `Business R$ 199,90`, `Enterprise Personalizado`).

| Eixo de Comparação | Referência Histórica Comercial | Estado Atual Codificado (`$PLANOS_DEFINICAO`) | Equivalência Prática & Recomendação Executiva |
| :--- | :--- | :--- | :--- |
| **Tier 0 (Entrada Gratuita)** | **Free — R$ 0,00** | **`free` — R$ 0,00** (`limite` US$ 0,10/dia, `limite_voz` US$ 0,05/dia, `limite_mes` US$ 4,00/mês; sem imagem, sem vídeo, sem conectores) | Mantido para pré-cadastros aprovados manualmente em `/cadastro.php`. Serve como degustação controlada. |
| **Tier 1 (Individual Inicial)** | **Start — R$ 49,90/mês** | **`pro` — R$ 39,90/mês** (`limite` US$ 0,50/dia, `limite_voz` US$ 0,12/dia, `limite_mes` US$ 16,25/mês; libera **Imagem**, sem Vídeo e sem Conectores; Club `1,5x`) | O plano `pro` atual (`R$ 39,90`) cumpre exatamente o papel do antigo `Start`, com preço psicologicamente mais agressivo abaixo de R$ 40 para conversão rápida B2C. |
| **Tier 2 (Individual Completo)** | **Pro — R$ 99,90/mês** | **`plus` — R$ 84,90/mês** (`limite` US$ 1,20/dia, `limite_voz` US$ 0,25/dia, `limite_mes` US$ 35,75/mês; libera **Imagem + Vídeo + Conectores Pessoais**; Club `2,0x`) | O plano `plus` atual (`R$ 84,90`) equivale ao antigo `Pro` (`R$ 99,90`), sendo o ponto de inflexão onde entram **Vídeo Veo 3.1** e **Conectores Pessoais** (Gmail, Telegram, Discord, Sheets, Steam). |
| **Tier 3 (Heavy User / VIP)** | *(Intermediário entre Pro e Business)* | **`premium` — R$ 139,90/mês** (`limite` US$ 1,60/dia, `limite_voz` US$ 0,40/dia, `limite_mes` US$ 58,50/mês; libera tudo + **Frete Grátis Total US$ 0** e **Cashback 3,0x** no Polaris Club) | Excelente ancoragem B2C para heavy users e compradores frequentes do Polaris Mart. |
| **Tier 4 (Pequenas Empresas)** | **Business — R$ 199,90/mês** *(ou R$ 297–R$ 497/mês)* | **Operacional via Papel `admin` (`admins-extra.json`) + Permissões de Agentes (`agentes-permissoes.json`)** | Não está listado no `/planos.html` público (que é B2C), mas **existe tecnicamente no código** através da criação de contas Admin departamentais (`master_criar_admin` em `polaris.php:3091`) que liberam `Polaris Security (CFTV)`, `Livro Financeiro` e `Agentes por Departamento`. |
| **Tier 5 (Corporativo / B2G)** | **Enterprise — Personalizado** *(Sob consulta / Setup + Mensalidade)* | **Operacional via Instalação Dedicada / Docker Oracle Cloud + `Governed Executor` + White-Label** | Comercializado por proposta executiva usando o pacote gerado por `ferramentas/montar-pacote.js` ou stack `infra/oracle-cloud/docker-compose.yml` com `Governed Executor` (Bling, WooCommerce, Mercado Pago, Z-API) e aprovação humana auditada. |

---

### 6.2 Tabela Completa de Empacotamento Recomendado (B2C + B2B + Add-ons)

Esta matriz organiza o que cada plano entrega usando **exatamente o que já existe no código**, sem exigir alterações para começar a vender:

| Recurso / Módulo do Ecossistema | **Free** (`R$ 0`) | **Pro** (`R$ 39,90/mês`) *(Antigo Start)* | **Plus** (`R$ 84,90/mês`) *(Antigo Pro)* | **Premium** (`R$ 139,90/mês`) *(VIP B2C)* | **Business B2B** (`R$ 199,90` a `R$ 497/mês`) *(Via Link MP + Admin)* | **Enterprise / White-Label** (`Setup R$ 2.500+` e `R$ 997+/mês`) |
| :--- | :---: | :---: | :---: | :---: | :---: | :---: |
| **Usuários incluídos (Seats)** | 1 (com aprovação) | 1 titular (+ perfil filho opcional) | 1 titular (+ até 2 perfis filhos) | 1 titular (+ família) | Até 3 gestores (`admins-extra`) | Ilimitado (instância dedicada) |
| **Portal Espacial 3D, Perfil, Sobre Mim & Devocional** | Sim | Sim | Sim | Sim | Sim | Sim (Customizado c/ marca do cliente) |
| **43 Guias Técnicos Passo a Passo + Acervo Sobrevivência** | 3 guias degustação | **Todos os 43 Guias + Acervo** | **Todos os 43 Guias + Acervo** | **Todos os 43 Guias + Acervo** | **Todos os 43 Guias + Acervo** | **Academia Corporativa Própria** |
| **Polaris AI — Chat Multimodal & Memória Cifrada** | Teto `US$ 0,10/dia` (`US$ 4/mês`) | Teto `US$ 0,50/dia` (`US$ 16,25/mês`) | Teto `US$ 1,20/dia` (`US$ 35,75/mês`) | Teto `US$ 1,60/dia` (`US$ 58,50/mês`) | Sem trava de tier (ou chave própria) | Chave de API própria da empresa (`BYOK`) |
| **Polaris Voz Neural (ElevenLabs) + Fallback Nativo** | Teto `US$ 0,05/dia` (`flash`) | Teto `US$ 0,12/dia` (`flash`) | Teto `US$ 0,25/dia` (`flash`/`turbo`) | Teto `US$ 0,40/dia` (`multilingue` HD) | Incluso | Voz exclusiva configurável (`ELEVENLABS_VOICE_ID_*`) |
| **Geração de Imagens (`DALL-E 3` — US$ 0,04/img)** | Bloqueado | **Liberado** | **Liberado** | **Liberado** | **Liberado** | **Liberado** |
| **Geração de Vídeos (`Veo 3.1` — US$ 0,40 a US$ 3,20/vídeo)** | Bloqueado | Bloqueado *(ou via Recarga)* | **Liberado** | **Liberado** | **Liberado** | **Liberado** |
| **Conectores Pessoais em Sandbox (`Gmail`, `Telegram`, `Discord`, `Sheets`, `Steam`)** | Bloqueado | Bloqueado | **Liberado** | **Liberado** | **Liberado** | **Liberado** |
| **Polaris Club (Benefícios no Polaris Mart)** | Cashback `1,0x` / Sem frete grátis | Frete grátis `> US$ 20` / Cashback **`1,5x`** | Frete grátis `> US$ 10` / Cashback **`2,0x`** | **Frete Grátis Sempre (`US$ 0`)** / Cashback **`3,0x`** | Cashback **`3,0x`** | Catálogo próprio no Mart |
| **Stars Polaris Community & Radar Stars Polaris** | Leitura | Completo (Postar, Grupos, Radar) | Completo + Criação de Páginas | Completo + Destaque Criador | Páginas Comerciais + Captura de Leads (`cg_leads`) | Comunidade White-Label própria |
| **Polaris Play (Vídeo-Guias + Streaming HLS)** | Bloqueado | Vídeo-Guias (`PlayView`) | Vídeo-Guias + Streaming HLS | Vídeo-Guias + Streaming HLS + Cursos VIP | Incluso | Hospedagem de treinamentos internos |
| **Polaris Calls (Vídeo WebRTC + Toque WhatsApp)** | Bloqueado | Sob convite de suporte | **Área `'chamadas'` Liberada** | **Área `'chamadas'` + Prioridade Suporte** | **Salas de Atendimento da Equipe** | Gateway `nest-chamadas` dedicado |
| **Polaris Security (Checklist CFTV 57 itens + Mapa Isométrico)** | Bloqueado | Bloqueado | Bloqueado | Bloqueado | **Liberado (Até 60 câmeras por planta)** | **Liberado + Integração NVR/VMS (`STARS_POLARIS_API_URL`)** |
| **Livro Financeiro (Pagamento por Peça + Fechamento Mensal)** | Bloqueado | Bloqueado | Bloqueado | Bloqueado | **Liberado (Até 20.000 lançamentos)** | **Liberado + Exportação / Outbox** |
| **Suite de 11 Agentes (`email`, `arquivador PDF`, `funil`, `concorrentes`, `agenda`, `piloto`, `vigia`, `reunião`, `estilo`)** | Bloqueado | Bloqueado | Bloqueado | Bloqueado | **Liberado por Departamento Contratado** | **Todos os 11 Agentes Ativos** |
| **Governed Executor (`Bling`, `WooCommerce`, `Mercado Pago`, `Z-API` c/ aprovação humana e triggers SQL)** | Bloqueado | Bloqueado | Bloqueado | Bloqueado | Add-on opcional | **Incluso com Auditoria Imutável SQL** |

---

### 6.3 Add-ons Avulsos e Créditos Pré-Pagos (Modelo Híbrido)

1. **Pacotes de Recarga de Saldo Extra (`$PACOTES_SALDO_EXTRA` em [estado.php](file:///c:/Users/User/Downloads/Projeto%20driving/estado.php#L308-L313)):**
   - **Recarga Pequena (`p20`):** **R$ 19,90** → entrega **US$ 1,30** (equivale a **32 imagens DALL-E** ou **3 vídeos Veo Lite** ou **1 vídeo Veo Fast + 12 imagens**).
   - **Recarga Média (`p50`):** **R$ 49,90** → entrega **US$ 3,50** (equivale a **87 imagens DALL-E** ou **4 vídeos Veo Fast + 7 imagens**).
   - **Recarga Grande (`p100`):** **R$ 99,90** → entrega **US$ 7,20** (equivale a **180 imagens DALL-E** ou **9 vídeos Veo Fast** ou **2 vídeos Veo Padrão + 20 imagens**).
2. **Add-ons B2B / Serviços Avulsos (cobrados via `mp_criar_link_pagamento`):**
   - **Laudo Técnico CFTV & Mapa Isométrico Polaris Security:** R$ 490 a R$ 2.500 por vistoria/planta;
   - **Sessão de Mentoria / Consultoria Individual no Polaris Calls:** R$ 197 a R$ 497 por sessão;
   - **Lote de Códigos de Convite Corporativos (`criar_codigo_convite`):** venda de pacotes de 10, 50 ou 100 acessos pré-pagos para empresas ou turmas de alunos.

---

### 6.4 Análise Matemática de Margem: Uso Típico vs. Teto Máximo vs. Efeito Cumulativo do Webhook

Abaixo está a contabilidade real exata de cada plano em Reais (`COTACAO_USD_BRL = 5.10`), descontando a reserva de 30% do Fundo de Infra (`FUNDO_INFRA_PERCENTUAL = 0.30`):

| Plano / Pacote | Receita Bruta (BRL) | Reserva Fundo Infra (30%) | Custo Típico Modelado (`$PLANOS_CUSTO_TIPICO_BRL`) | **Lucro Bruto no Uso Típico** (Margem %) | Teto Máximo Mensal Permitido (`limite_mes` em BRL) | Exposição em Caso de Uso 100% do Teto Todo Mês |
| :--- | :---: | :---: | :---: | :---: | :---: | :---: |
| **Plano `Pro`** | **R$ 39,90** | R$ 11,97 | **R$ 12,75** (`US$ 2,50`) | **+R$ 27,15 (68,0%)** | R$ 82,87 (`US$ 16,25`) | Até `-R$ 42,97` se o usuário atingir o teto máximo por 30 dias seguidos |
| **Plano `Plus`** | **R$ 84,90** | R$ 25,47 | **R$ 28,05** (`US$ 5,50`) | **+R$ 56,85 (67,0%)** | R$ 182,32 (`US$ 35,75`) | Até `-R$ 97,42` se o usuário atingir o teto máximo por 30 dias seguidos |
| **Plano `Premium`** | **R$ 139,90** | R$ 41,97 | **R$ 45,90** (`US$ 9,00`) | **+R$ 94,00 (67,2%)** | R$ 298,35 (`US$ 58,50`) | Até `-R$ 158,45` se o usuário atingir o teto máximo por 30 dias seguidos |
| **Recarga `p20`** | **R$ 19,90** | R$ 5,97 | **R$ 6,63** (`US$ 1,30` fixo) | **+R$ 13,27 (66,7% GARANTIDA)** | **R$ 6,63 (`US$ 1,30` cravado)** | **Risco Zero (Margem mínima garantida de +66,7%)** |
| **Recarga `p50`** | **R$ 49,90** | R$ 14,97 | **R$ 17,85** (`US$ 3,50` fixo) | **+R$ 32,05 (64,2% GARANTIDA)** | **R$ 17,85 (`US$ 3,50` cravado)** | **Risco Zero (Margem mínima garantida de +64,2%)** |
| **Recarga `p100`** | **R$ 99,90** | R$ 29,97 | **R$ 36,72** (`US$ 7,20` fixo) | **+R$ 63,18 (63,2% GARANTIDA)** | **R$ 36,72 (`US$ 7,20` cravado)** | **Risco Zero (Margem mínima garantida de +63,2%)** |

**Conclusão Financeira Fundamental para o Executivo:**
1. **As Recargas Avulsas (`p20`, `p50`, `p100`) têm Lucro Garantido por Construção:** Como o cliente paga `R$ 19,90` e recebe exatamente `US$ 1,30` (que custa no máximo `R$ 6,63` em API), **100% das recargas geram entre 63,2% e 66,7% de margem bruta positiva**, sem nenhuma possibilidade de uso acima do valor creditado.
2. **Nos Planos Mensais (`Pro`, `Plus`, `Premium`):** O lucro de ~67%–68% ocorre enquanto a média da carteira de assinantes permanecer próxima do uso típico (`US$ 2,50` a `US$ 9,00`/mês). Se desejar eliminar completamente o risco de um usuário heavy user dar prejuízo em um mês atípico (por exemplo, gerando dezenas de vídeos `Veo 3.1` de `US$ 0,80` dentro da franquia do plano), a recomendação técnica futura é que **geração de vídeo (`Veo 3.1`) consuma exclusivamente do `saldo_extra` (recargas `p20`/`p50`/`p100`)** ou que `limite_mes` seja alinhado ao valor líquido da mensalidade em dólar (`US$ 5,00` no Pro, `US$ 11,00` no Plus e `US$ 18,00` no Premium).

---

## 7. Estratégia de Vendas e Jornada Completa do Funil

---

### 7.1 Canais de Venda e Conversão: O Que Já Existe vs. O Que Falta

| Etapa / Canal | O Que Já Existe Pronto no Código | O Que Falta Configurar / Criar Operacionalmente |
| :--- | :--- | :--- |
| **1. Topo de Funil (Atração Orgânica e Paga)** | - [landing.html](file:///c:/Users/User/Downloads/Projeto%20driving/landing.html) (Landing page responsiva com mascote, prova de segurança e CTAs)<br>- [blog/index.html](file:///c:/Users/User/Downloads/Projeto%20driving/blog/index.html) (Portal público de artigos SEO sem exigir login)<br>- Sistema de código de indicação Member-Get-Member (`rewards_gerar_codigo_indicacao` em `polaris.php:2836`) | - Publicar os primeiros 10 artigos estratégicos no `/blog/blog-admin.html`;<br>- Criar criativos de tráfego pago/orgânico mostrando o Portal 3D, os 43 Guias e o Polaris Security;<br>- Passar a performance dos criativos no agente `analisador-funil`. |
| **2. Meio de Funil (Degustação e Captura de Leads)** | - [cadastro.php](file:///c:/Users/User/Downloads/Projeto%20driving/cadastro.php) (Pré-cadastro gratuito ou entrada imediata com `codigo_convite`)<br>- Botão `"Tenho interesse"` nas vitrines da Community (`cg_interesse` em `growth/inteligencia.php:38`, gravando lead com consentimento LGPD em `cg_leads`) | - Criar códigos de convite promocionais (`criar_codigo_convite`) para parceiros/influenciadores com franquia controlada;<br>- Ativar páginas oficiais e posts de vitrine na Community. |
| **3. Fundo de Funil (Checkout e Pagamento)** | - [planos.html](file:///c:/Users/User/Downloads/Projeto%20driving/planos.html) + [checkout_self_service.php](file:///c:/Users/User/Downloads/Projeto%20driving/checkout_self_service.php) (Fluxos `'novo'` e `'existente'` com validação etária e LGPD)<br>- Geração de Pix instantâneo (`mp_criar_pagamento_pix`) e Link de Pagamento (`mp_criar_link_pagamento`) em `conectores.php`<br>- Webhook assinado HMAC + Conciliação CLI (`conciliar-mercadopago.php`) | - Inserir `MERCADOPAGO_ACCESS_TOKEN` e `MERCADOPAGO_WEBHOOK_SECRET` de produção no `config.php`;<br>- Configurar o cron de 30 em 30 min para `php ferramentas/conciliar-mercadopago.php --aplicar`. |
| **4. Ativação e Onboarding** | - Liberação automática de `pendente_pagamento` → `aprovado` no instante em que o webhook confirma o pagamento (`polaris_atualizar_plano_usuario()` em `polaris.php:521-545`)<br>- Polling automático na tela `/planos.html` (`pollStatus()`)<br>- Portal 3D + 43 Guias práticos + Vídeo de abertura do mascote | - Conectar o Gmail do Admin em `Conectores → Gmail` para que o `cadastro.php` envie também por e-mail o token de acesso de quem se cadastrar. |
| **5. Expansão de Receita (Upsell / Cross-Sell In-App)** | - Aviso automático ao atingir 70% do teto (`AVISO_TETO_PERCENTUAL = 0.70`)<br>- Modal de Recarga Pix em `Saldo → Meu plano`<br>- Cadeados visuais de upgrade para Vídeo, Conectores e módulos exclusivos<br>- Banners contextuais `ContextualInjectorService` no Play, Radar e Chamadas | - Abastecer `produtos.json` (`mart_salvar_produto`) com ofertas afiliadas e produtos próprios reais. |
| **6. Retenção e Renovação Mensal** | - Memória criptografada acumulativa (`memory-{slug}.enc`) que aumenta o custo de troca do usuário<br>- Benefícios progressivos do `Polaris Club` (`1,5x`, `2,0x`, `3,0x`)<br>- Controle de orçamento mensal `limite_mes` | - **Lacuna operacional a suprir na Etapa 4:** Implementar controle de validade de 30 dias (`expira_em`) em `planos-usuarios.json` ou assinatura recorrente (`/preapproval`) no Mercado Pago, pois hoje o pagamento único ativa o plano sem data de expiração automática. |

---

### 7.2 Diagrama da Jornada Completa do Cliente (Código Real Ponta a Ponta)

```mermaid
flowchart TD
    A["1. Descoberta: Blog Público (/blog/), Indicação (MGM) ou Redes Sociais"] --> B["2. Conversão: Landing (/landing.html) ou Planos (/planos.html)"]
    B -->|Cadastro Grátis / Convite| C["cadastro.php -> pre-cadastros.json"]
    B -->|Compra Plano Pro / Plus / Premium| D["checkout_self_service.php -> status: pendente_pagamento"]
    D --> E["Mercado Pago (Checkout Pro / Pix / Cartão)"]
    E -->|Webhook HMAC ou Cron Conciliação| F["conectores.php / conciliar-mercadopago.php"]
    F --> G["polaris_atualizar_plano_usuario() + 30% Fundo Infra"]
    C --> H["3. Primeiro Acesso: LoginGate -> Portal Espacial 3D"]
    G --> H
    H --> I["4. Engajamento Diário: Polaris AI + 43 Guias + Radar + Community"]
    I -->|Atingiu 70% do teto ou quer Mídia/Conectores| J["5. Upsell: Recarga Pix (R$ 19,90 / 49,90 / 99,90) ou Upgrade Plus/Premium"]
    I -->|Viu Oferta no Play / Radar / Community| K["6. Cross-Sell: Polaris Mart (Afiliados / Produtos Internos) + Polaris Club"]
```

---

## 8. Ecossistema de Cross-Sell e Monetização Cruzada entre Módulos

O diferencial competitivo do **Stars Polaris** é que os módulos não são ilhas isoladas — o código já contém **7 engrenagens reais de monetização cruzada**:

1. **`Polaris Blog` → `Funil de Planos` & `Polaris Mart Afiliados`:**
   - Leitores chegam gratuitamente aos artigos públicos de `/blog/` (`blog_listar_publico` / `blog_post_publico`), onde CTAs levam para `/planos.html` (conversão em assinatura) ou para reviews de produtos afiliados cadastrados no `Polaris Mart`.
2. **`Polaris Play` + `Radar Stars Polaris` + `Polaris Calls` → `ContextualInjectorService` → `Polaris Mart`:**
   - Em [mart/ContextualInjectorService.php](file:///c:/Users/User/Downloads/Projeto%20driving/mart/ContextualInjectorService.php) e [mart/MartController.php](file:///c:/Users/User/Downloads/Projeto%20driving/mart/MartController.php#L55-L74):
     - Quem assiste a um vídeo no **Polaris Play** recebe `play_banners` com produtos relacionados à categoria do vídeo e já com o código de afiliado da Macedo Stars (`AffiliateMasterService`);
     - Quem abre o **Radar Stars Polaris** recebe `radar_clima` com recomendações baseadas na temperatura e condição meteorológica real da sua cidade;
     - Quem realiza **Chamadas** recebe `calls_sugestoes` alinhadas ao tópico da conversa.
3. **`Polaris Club` ↔ `Planos Pagos` ↔ `Polaris Mart` ↔ `Polaris Rewards`:**
   - O usuário do plano `Pro` vê no topo do `MartView` que o plano `Plus` dá frete grátis acima de `US$ 10` + dobro de cashback (`2,0x`) e o `Premium` dá **frete grátis em qualquer valor (`US$ 0`) + triplo de cashback (`3,0x`)** ([api/club/beneficios.php](file:///c:/Users/User/Downloads/Projeto%20driving/api/club/beneficios.php)).
   - O cashback é creditado imediatamente em **Polaris Points** (`polaris_pontos_creditar()` em `polaris.php:2735-2737`), que por sua vez podem ser resgatados como saldo extra de IA (`rewards_resgatar`), fechando o ciclo de retenção.
4. **`Agentes de Marketing` (`radar-concorrentes` + `analisador-funil`) → `Growth Director` → `Community` → `Autonomous Commerce` → `Revenue Engine`:**
   - Em [growth/diretor.php](file:///c:/Users/User/Downloads/Projeto%20driving/growth/diretor.php#L23-L46), uma missão `lancamento_produto` executa em sequência:
     1. Confere o produto no **Polaris Mart** (`verificar_produto`);
     2. Aciona o agente **Radar de Concorrentes** (`pesquisa_concorrencia`);
     3. Aciona o agente **Analisador de Funil** (`analise_funil`);
     4. Publica a oferta como vitrine na **Stars Polaris Community** (`post_community`, mediante aprovação humana);
     5. Quando os membros clicam em `"Tenho interesse"`, o **Growth Intelligence** captura o lead com consentimento LGPD (`cg_interesse` em `growth/inteligencia.php:38`);
     6. Quando compram na vitrine, o **Autonomous Commerce** reserva o estoque (`cg_pedido_criar` em `growth/comercio.php:63`) e, na confirmação do pagamento, o **Revenue Engine** apura a receita e a comissão automaticamente (`cg_receita_apurar()` em `growth/receita.php:18`).
5. **`Conectores Pessoais` → Upgrade de `Pro (R$ 39,90)` para `Plus (R$ 84,90)`:**
   - Em `$PLANOS_DEFINICAO` (`polaris.php:408-411`), `'conectores'` é `false` no `free` e no `pro`, e vira `true` no `plus` e no `premium`. Todo usuário que deseja conectar seu Gmail, Telegram, Discord, Google Sheets ou Steam tem um incentivo imediato e concreto para fazer upgrade de `R$ 39,90` para `R$ 84,90`.
6. **`Polaris Security (CFTV)` + `Livro Financeiro` + `Governed Executor` → Pacote Empresarial B2B:**
   - Empresas que contratam a Macedo Stars para vistoria/projeto de câmeras (`Polaris Security`) conhecem na mesma interface a **Central de Agentes** (triagem de e-mail, arquivador de boletos/NFs em PDF, fechamento mensal e governança GE), convertendo um serviço técnico pontual em uma assinatura SaaS B2B recorrente.

---

## 10. Ranking de Oportunidades de Receita (3 Grupos de Prioridade)

---

### Grupo 1 — Começar a Vender PRIMEIRO (Retorno Imediato, Código Classe A/B, Risco Zero de Caixa)

| Posição | Produto / Oferta Comercial | Classe | Custo Variável de API | Ticket Sugerido | Por Que Vender Primeiro (Evidência Técnica) |
| :---: | :--- | :---: | :---: | :---: | :--- |
| **1º** | **Polaris Mart — Vitrine de Afiliados + Banners Contextuais (`AffiliateMasterService`)** | **A** | **R$ 0,00** | Comissões de **R$ 30 a R$ 500+** por venda | Não exige ligar `POLARIS_MART_DINHEIRO_REAL`, não exige estoque e não tem risco de chargeback para a Macedo Stars. Funciona hoje em `polaris.php:2560-2568`. |
| **2º** | **Polaris Security — Projetos, Laudos LGPD e Vistoria CFTV com Mapa Isométrico** | **A** | **R$ 0,00** | **R$ 490 a R$ 2.500** por planta/vistoria + **R$ 199,90/mês** | 100% pronto em `polaris.php:1595-1976`. Entrega documento visual tangível (`previsto` × `final` + 57 itens de aceite) de altíssimo valor percebido para condomínios, lojas e indústrias. |
| **3º** | **Pacote B2B "Backoffice Autônomo": Livro Financeiro (Peças) + Fechamento Mensal + 8 Agentes Determinísticos** | **A** | **R$ 0,00** | Setup **R$ 997** + **R$ 199,90 a R$ 397/mês** | Os 8 agentes determinísticos (`arquivador-comprovantes`, `fechamento-mensal`, `analisador-funil`, `radar-concorrentes`, `briefing-agenda`, `email-triagem`, `piloto-do-dia`, `vigia-servicos`) e o Livro Financeiro não gastam 1 centavo de API paga. |
| **4º** | **Assinaturas B2C (`Pro R$ 39,90`, `Plus R$ 84,90`, `Premium R$ 139,90`) + Recargas Pix (`R$ 19,90` a `R$ 99,90`)** | **A / B** | Coberto pelo Fundo de Infra (30%) | **R$ 39,90 a R$ 139,90/mês** + recargas | O funil `/landing.html` → `/planos.html` → `checkout_self_service.php` → webhook `conectores.php` + `conciliar-mercadopago.php` já está 100% pronto e validado. |
| **5º** | **Academia Prática: 43 Guias Técnicos + Acervo de Emergência/Sobrevivência + Radar + Blog** | **A** | **R$ 0,00** | Incluso nos planos ou acesso avulso **R$ 29,90** | Já empacotado pelo `montar-pacote.js`, com 43 guias ilustrados prontos e custo marginal zero. |

---

### Grupo 2 — Preparar para Vender em SEGUIDA (Alta Alavancagem com Configuração Rápida — Classe B/C)

| Posição | Produto / Oferta Comercial | Classe | O Que Precisa Preparar Antes de Vender | Potencial Comercial |
| :---: | :--- | :---: | :--- | :--- |
| **6º** | **Governed Executor Enterprise (Automação Governada para Bling ERP, WooCommerce, Mercado Pago e Z-API)** | **B** | Aplicar `governed-executor/sql/01..08.sql` no banco de produção e configurar as credenciais do cliente via `cli/admin_ge.php`. | **Altíssimo Ticket B2B** (Implantação R$ 1.500–R$ 5.000 + R$ 497–R$ 997/mês). |
| **7º** | **Polaris Mart — Venda de Produtos Próprios/Digitais com Saldo da Carteira + Polaris Club** | **B** | Cadastrar produtos próprios em `produtos.json`, revisar o crédito cumulativo de planos no webhook (`conectores.php:1570`) e mudar `POLARIS_MART_DINHEIRO_REAL` para `true`. | **Alto** (Checkout em 2 cliques sem fricção + fidelização pelo Polaris Club). |
| **8º** | **Stars Polaris Community + Growth Network (Páginas VIP, Captura de Leads `cg_interesse`, Criadores e Autonomous Commerce)** | **A / C** | Aplicar `growth/migracoes/001..008.sql` no MySQL e definir rotina operacional do Admin para confirmar pagamentos (`cg_pedido_confirmar_pagamento` / `cg_assinatura_confirmar`). | **Alto** (Take-rate de `10%` sobre criadores e `12%` sobre pedidos sociais). |
| **9º** | **Polaris Play (Vídeo-Guias `.mp4` e Cursos em Streaming HLS) + Polaris Calls (Mentoria 1-a-1 por Vídeo)** | **B** | Subir os arquivos `.mp4` em `videos/guias/<slug>.mp4`, popular `polaris_videos` e manter o processo `nest-chamadas` (`:2705`) ativo na VPS Oracle. | **Alto** (Venda de treinamentos, mentorias VIP e conversão pelos `play_banners`). |
| **10º** | **Polaris Voz Neural (ElevenLabs) + Agentes com IA (`rascunho-estilo` e `pos-reuniao`)** | **B** | Configurar `ELEVENLABS_API_KEY` + `ELEVENLABS_VOICE_ID_*` e `ANTHROPIC_API_KEY` no `config.php`. | **Médio-Alto** (Forte diferencial de retenção e produtividade executiva). |

---

### Grupo 3 — Investir DEPOIS (Dependentes de Repositórios Externos Classe D ou Desenvolvimento Futuro Classe E)

| Posição | Produto / Item | Classe | Motivo Técnico para Deixar para a Fase Posterior |
| :---: | :--- | :---: | :--- |
| **11º** | **Renovação Automática por Assinatura Recorrente (`/preapproval` Mercado Pago) e Expiração Automática de 30 Dias** | **C** | Para o primeiro mês de vendas, o Checkout Pro/Pix atual já recebe o 1º pagamento integralmente; você tem 30 dias até o vencimento da primeira safra de clientes para adicionar o campo `expira_em` em `planos-usuarios.json`. |
| **12º** | **Saque Pix Automático no Polaris Bank (`PayoutGatewayInterface`)** | **C** | Hoje usa `NullPayoutGateway` e está desligado (`POLARIS_BANK_DINHEIRO_REAL = false`). Só faz sentido ativar quando houver volume relevante de repasses a criadores/afiliados internos que justifique conta PSP com API de payout mTLS. |
| **13º** | **Satélites Externos (`Stars Polaris Studio`, `Live Location Node`, `Servidor 3D Área de Jogos`, `VMS Stars-Polaris Câmeras`)** | **D** | Seus servidores principais vivem fora deste repositório. Devem ser ativados somente quando seus respectivos serviços estiverem hospedados e homologados. |
| **14º** | **Itens de Roadmap `"Em Breve"` (`Tender Intelligence`, `Polaris Music`, `Demanda Produzida`, `Máquinas Programadas`)** | **E** | Ainda não possuem código de backend nem frontend; manter apenas como visão futura até que as Etapas 1 a 3 estejam faturando. |

---

## 11. Plano de Execução Comercial em 4 Etapas (Passo a Passo Acionável)

---

### Etapa 1 — Monetização Imediata a Custo Zero de API (Dias 1 a 7)

- **Objetivo:** Gerar as primeiras receitas reais usando os módulos **Classe A** que já estão 100% prontos e não consomem créditos de provedores externos de IA.
- **Responsáveis:**
  - **Executivo / Comercial:** Sérgio Henrique Macedo (Macedo Stars)
  - **Operação / Admin do Sistema:** Master Admin no painel Stars Polaris
- **Dependências:** Servidor PHP no ar com `polaris-secrets/config.php` contendo `MERCADOPAGO_ACCESS_TOKEN` e `MERCADOPAGO_WEBHOOK_SECRET` (chaves novas rotacionadas).
- **Entregáveis Práticos:**
  1. **Vitrine Afiliada Ativa no Polaris Mart:** Cadastrar pelo menos 10 produtos campeões (`tipo = 'afiliado'`, com URLs `https://` Hotmart/Kiwify/Eduzz/WooCommerce) via ação `mart_salvar_produto` e configurar `HOTMART_MASTER_AFFILIATE_ID`, `KIWIFY_MASTER_AFFILIATE_ID`, `EDUZZ_MASTER_AFFILIATE_ID`, `MONETIZZE_MASTER_AFFILIATE_ID` no `config.php`.
  2. **Oferta B2B Polaris Security (CFTV):** Apresentar a 5 clientes empresariais/condomínios a vistoria de 57 pontos + Mapa Isométrico (`previsto` × `final`), cobrando via `mp_criar_link_pagamento`.
  3. **Oferta B2B "Backoffice Autônomo":** Configurar e demonstrar o **Livro de Lançamentos + Fechamento Mensal** e os agentes determinísticos (`arquivador-comprovantes`, `radar-concorrentes`, `analisador-funil`, `briefing-agenda`).
  4. **Topo de Funil no Polaris Blog:** Publicar 5 artigos em `/blog/blog-admin.html` com links diretos para `/planos.html` e para os produtos afiliados do Mart.
- **Critério Objetivo de Conclusão:**
  - `produtos.json` com >= 10 produtos afiliados ativos;
  - `/blog/` com >= 5 artigos publicados;
  - Teste real de R$ 5,00 via Pix no Mercado Pago confirmado pelo webhook em `extrato.jsonl` (`polaris_extrato_conferir()` retornando `selo_ok: true` e `saldo_ok: true`).

---

### Etapa 2 — Ativação Comercial Completa do Funil Self-Service B2C (Dias 8 a 21)

- **Objetivo:** Escalar a venda automática 24/7 dos planos `Pro (R$ 39,90)`, `Plus (R$ 84,90)` e `Premium (R$ 139,90)` e dos pacotes de recarga (`R$ 19,90`, `R$ 49,90`, `R$ 99,90`).
- **Responsáveis:** Sérgio Henrique Macedo (Estratégia/Tráfego) + Operador Técnico (Deploy/Cron).
- **Dependências:** Chaves rotacionadas de produção (`ANTHROPIC_API_KEY`, `OPENAI_API_KEY`, `GEMINI_API_KEY`, `ELEVENLABS_API_KEY`) inseridas no `polaris-secrets/config.php` e saldo inicial depositado na Anthropic/OpenAI.
- **Entregáveis Práticos:**
  1. **Deploy do Pacote Consolidado:** Gerar o pacote oficial com `node ferramentas/montar-pacote.js` e publicar na hospedagem/VPS com `.htaccess` / `starspolaris.conf` ativos.
  2. **Ativação dos Crons de Segurança Financeira e Agentes:**
     - Cron de conciliação Mercado Pago a cada 30 min: `php ferramentas/conciliar-mercadopago.php --aplicar`;
     - Cron de backup diário: `php backup.php`;
     - Cron de agentes a cada 1 min: `{"acao":"agentes_executar_vencidos"}`.
  3. **Abertura de Tráfego e Programa de Indicação (MGM):** Divulgar `/landing.html` e `/planos.html` e incentivar os primeiros assinantes a compartilharem seu código gerado em `rewards_gerar_codigo_indicacao` (`500 pontos` por indicação convertida).
- **Critério Objetivo de Conclusão:**
  - Primeiros assinantes pagantes cadastrados e aprovados automaticamente via `checkout_self_service.php` sem intervenção manual;
  - Painel Executivo (`dashboard_executivo` / `PainelGlassView`) exibindo `Fundo de Infra Disponível >= Fundo de Infra Necessário`.

---

### Etapa 3 — Expansão de Ecossistema: Mart Próprio, Community, Creators e Play (Dias 22 a 45)

- **Objetivo:** Ligar as vendas de produtos próprios com saldo da carteira, ativar a economia de criadores/leads na Community e abastecer o acervo de vídeos do Polaris Play.
- **Responsáveis:** Sérgio Henrique Macedo + Curadoria de Conteúdo/Comunidade.
- **Dependências:** Tabelas MySQL (`schema.sql`, `sql_polaris_bank/01..05.sql`, `sql_polaris_bank/play_database.sql`, `growth/migracoes/001..008.sql`) aplicadas em produção.
- **Entregáveis Práticos:**
  1. **Ativação de Vendas Próprias no Polaris Mart:** Definir se o pagamento de assinatura continuará creditando saldo extra cumulativo ou apenas liberando o plano; em seguida, ativar `define('POLARIS_MART_DINHEIRO_REAL', true);` e `define('POLARIS_BANK_DINHEIRO_REAL', true);` (para permitir resgate de Polaris Points `rewards_resgatar`).
  2. **Abastecimento do Polaris Play:** Subir os vídeos `.mp4` dos guias em `videos/guias/<slug>.mp4` e cadastrar os vídeos/cursos da Macedo Stars em `polaris_videos` com banners contextuais (`play_banners`).
  3. **Lançamento de Vitrines e Criadores na Community:** Criar as Páginas Oficiais em `/community/`, lançar a primeira campanha via `Growth Director` (`cgd_missao_criar`), capturar leads via `cg_interesse` e abrir perfis de criadores parceiros (`cg_criador_ativar`, retendo `10%` de comissão em `cg_receita`).
- **Critério Objetivo de Conclusão:**
  - Primeira compra de produto `'interno'` liquidada com saldo da carteira e recibo do `Polaris Club` emitido;
  - Primeiros leads com consentimento LGPD registrados em `cg_leads` e primeiras receitas apuradas em `cg_receita`.

---

### Etapa 4 — Crescimento B2B, Governed Executor, White-Label e Automação de Renovação (Dias 46 a 90)

- **Objetivo:** Escalar contratos corporativos de alto ticket (`Business` e `Enterprise`), automatizar a expiração/renovação de 30 dias das assinaturas e conectar satélites externos homologados.
- **Responsáveis:** Sérgio Henrique Macedo + Engenharia de Implantação B2B.
- **Dependências:** Banco do `Governed Executor` (`governed-executor/sql/01..08.sql`) e container/processo `nest-chamadas` (`:2705`) ativos na VPS Oracle Cloud (`infra/oracle-cloud/docker-compose.yml`).
- **Entregáveis Práticos:**
  1. **Oferta Corporativa Governed Executor + Chamadas VIP:** Comercializar implantações B2B integrando o assistente Polaris ao **Bling ERP**, **WooCommerce**, **Mercado Pago** e **Z-API WhatsApp** do cliente empresarial, sob proteção do `PolicyEngine`, aprovação humana de uso único e `KillSwitch`.
  2. **Controle Automático de Renovação Mensal (30 dias):** Adicionar verificação de validade (`expira_em` de 30 dias) em `planos-usuarios.json` (ou integração `/preapproval` do Mercado Pago) antes do vencimento da primeira safra de assinantes da Etapa 2, enviando aviso automático de renovação via `openwa.php` / e-mail.
  3. **Homologação Opcional dos Satélites Externos (Classe D):** Quando os repositórios externos (`Stars Polaris Studio`, `Live Location Node`, `Servidor de Jogos`) estiverem prontos, apontar `POLARIS_VISUAL_STUDIO_URL`, `POLARIS_LIVE_LOCATION_URL` e `POLARIS_JOGOS_URL` no `config.php`.
- **Critério Objetivo de Conclusão:**
  - Primeiros contratos B2B/Enterprise ativos rodando com `Governed Executor` e auditoria `audit_logs_ge`;
  - Ciclo de renovação de 30 dias operando automaticamente com retenção positiva e caixa protegido pelo Fundo de Infraestrutura.

---

## 12. Governança Executiva e Regras de Ouro de Proteção do Caixa

Para garantir que o crescimento comercial do **Stars Polaris** seja **100% lucrativo e seguro desde o Dia 1**, a operação deve manter as seguintes 5 travas de governança que já estão construídas no código:

1. **Nunca desligar a reserva de 30% do Fundo de Infraestrutura (`FUNDO_INFRA_PERCENTUAL = 0.30`):** Acompanhar semanalmente na Central Master (`dashboard_executivo`) se `Fundo de Infra Disponível >= Fundo de Infra Necessário`.
2. **Manter o teto de aprovação automática do Mercado Pago (`MERCADOPAGO_VALOR_MAXIMO_AUTOMATICO = 500.00`):** Qualquer pagamento acima de R$ 500,00 cai em revisão manual (`pagamentos-pendentes-revisao.json`), impedindo fraudes ou erros de valor.
3. **Manter `POLARIS_BANK_PIX_ATIVO = false` e `POLARIS_PERMITIR_SIMULACAO = false` em produção:** Toda cobrança Pix real deve passar exclusivamente pelo conector oficial do Mercado Pago (`conectores.php`), que possui assinatura HMAC, consulta na API e conciliação automática.
4. **Verificar diariamente o selo criptográfico do livro-caixa (`polaris_extrato_conferir()`):** Qualquer divergência entre `extrato.jsonl` e `saldos-extra.json` é acusada imediatamente pelo encadeamento SHA-256.
5. **Vender primeiro o que tem Custo Variável Zero (Classe A):** Usar o `Polaris Security (CFTV)`, a `Vitrine de Afiliados do Mart`, os `43 Guias + Acervo`, o `Livro Financeiro` e os `8 Agentes Determinísticos` como geradores de caixa puro (margem próxima de 100%) para financiar a expansão de tráfego dos planos de IA.
