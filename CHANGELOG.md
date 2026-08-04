# CHANGELOG — Polaris Backend

> Snapshot de referência: 03/08/2026 (repositório `Polaris-backend`, mantido intacto
> deliberadamente como ponto de partida documentado para comparação futura).
> Cada frente abaixo tem seu percentual estimado com base em recurso confirmado
> presente no código deste snapshot — não em relato solto.

## Núcleo do assistente — 90%
- [x] Voz (fala/ouve), modo de conversa contínua com wake word "Polaris"
- [x] Visão (análise de foto), busca real na web
- [x] Memória entre sessões, criptografada AES-256
- [x] Raciocínio por área (produção/marketing/financeiro/jurídico)
- [x] Roteamento automático de modelo (Haiku/Sonnet) por custo
- [x] Modo de ensino acessível (TDAH/autismo)
- [x] Modo dia/noite
- [x] PWA instalável (manifest, service worker, ícones do urso)
- [x] Sugestões de resposta rápida, botão de editar mensagem
- [ ] Suporte real a iOS/Safari
- [ ] Histórico de conversa navegável/pesquisável por tópico (em implementação — v2)

## Segurança / Governança — 85%
- [x] Token de acesso obrigatório por usuário
- [x] Master Admin (cria/renova/revoga admins, token expira)
- [x] Bloqueio de IP após força bruta
- [x] Modo teste/produção
- [x] Integridade criptográfica (HMAC) nos arquivos .enc
- [x] Limite de tamanho de requisição, rate limit por pessoa
- [x] Logout por inatividade / biometria WebAuthn opcional
- [x] Log de mídias e log de menções ao admin
- [ ] Câmeras de segurança física integradas ao módulo
- [ ] Auditoria de decisão + aprovação financeira por voz

## Multiusuário / Pessoas — 90%
- [x] Sistema multiusuário: token e memória própria por pessoa
- [x] Perfis secretos ("código [nome]") só pro admin
- [x] Modo infantil completo (moderação reforçada, faixa etária, responsável vê histórico)
- [x] Campo "Sobre mim" privado
- [x] Visualização de histórico de qualquer usuário pelo admin
- [x] Mapa único de localização de todos os usuários
- [x] "Meu desempenho" — ranking de evolução pessoal
- [x] Bloqueio de dados financeiros/pessoais do admin para não-admins
- [ ] Rede social interna entre usuários do Polaris
- [ ] Ranking/torneio de jogos competitivos

## Conectores de negócio — 60%
- [x] Bling, Mercado Pago, Z-API, WooCommerce (via Governed Executor)
- [x] Gmail (SMTP) e Google Sheets (API) — reais
- [x] Estrutura de conectores pessoais (WhatsApp, Instagram, TikTok, YouTube,
      Facebook, LinkedIn, X, Discord, Telegram, Steam) — aguardando credencial
- [ ] Make.com conectando pagamentos + ERP + mensageria
- [ ] IoT Tuya/SmartLife, câmeras Yoosee via ponte local

## Mídia gerada — 80%
- [x] Geração de imagem (DALL-E 3, fallback gpt-image-2 → gpt-image-1), moderação antes de gerar
- [x] Geração de vídeo (Google Veo 3.1) — 3 níveis de qualidade, assíncrono, moderado
- [x] Upload pessoal de arquivos legais ("Meus arquivos")
- [ ] Faturamento Google Cloud configurado (recarga mínima R$200) para liberar Veo de vez
- [ ] Critério de expansão de acesso para assinantes pagantes

## Proatividade / Inteligência de negócio — 15%
- [x] Estrutura planejada (camada "Proatividade" no roadmap de 6 fases)
- [ ] Alertas automáticos
- [ ] Briefing executivo diário
- [ ] Radar de licitações B2G (Comprasnet/PNCP)

## App mobile nativo — 20%
- [x] Projeto Android nativo (Kotlin: WebView + Acessibilidade + localização) — código entregue
- [ ] Compilação real (Android Studio) — tarefa em andamento (programa de candidatos)
- [ ] Versão iOS
- [ ] Versão Play Store (assinantes, Stripe, planos)

## Jurídico / PI / sucessão — 80%
- [x] Política de privacidade (assinantes) + aviso interno (sócios/colaboradores)
- [x] Adendo de privacidade infantil
- [x] Pacote de revisão jurídica organizado por área
- [x] Dossiê executivo visual (HTML + PDF) com dados de mercado e proteção de PI
- [ ] Validação com advogados externos antes de abrir a terceiros/investidores

## Produto / Licenciamento (Sentinel OS) — 10%
- [x] Visão declarada: multi-tenant, replicável
- [x] Decisão de manter o mesmo mascote urso em todo o ecossistema
- [ ] Arquitetura multi-tenant desenhada de fato
- [ ] Análise de valor de venda por frente, landing page responsiva

---

## Como ler este documento

Cada frente lista o que está **confirmado presente no código deste snapshot** — não o
que foi planejado ou relatado em conversa. O percentual é calculado sobre os itens
listados nesta versão; frentes novas que surgirem depois entram como nova seção,
não alteram o percentual retroativo das anteriores.

Este arquivo deve ser atualizado a cada snapshot novo (`Polaris-backend-v2`, `v3`...),
mantendo a versão anterior intacta para comparação histórica.
