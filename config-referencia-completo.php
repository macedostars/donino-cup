<?php
// ============================================================
// CONFIG.PHP DE REFERÊNCIA — TUDO que o código usa hoje, de verdade
// ============================================================
// NÃO SOBE ESSE ARQUIVO INTEIRO por cima do seu real — ele tem os
// dados reais (usuários, chaves). Use isso só como CHECKLIST: abre
// seu config.php de verdade no servidor lado a lado com este, e
// confirma que cada linha abaixo existe lá, com o valor real no
// lugar de "COLE_...".
//
// Atualizado em 11/08/2026 com uma varredura real no código (não de
// memória) — tokenizer do PHP sobre polaris.php, conectores.php,
// cadastro.php e fases.php, procurando toda define()/const real (sem
// contar comentário/docblock) e todo uso de identificador tipo-
// constante. Resultado: nenhuma constante usada no código ficou de
// fora deste arquivo — a lista abaixo é completa. Os 5 achados de
// constantes documentadas mas SEM nenhum uso real hoje estão
// marcados [NÃO USADA HOJE] no lugar de cada uma, com o motivo.
//
// Cada constante está marcada:
//   [OBRIGATÓRIA]           — sem isso, o sistema básico (login,
//                              conversa, histórico) quebra ou nunca
//                              funciona direito.
//   [ESPECÍFICA: <recurso>] — só usada dentro daquele recurso
//                              específico; sem ela, só aquele recurso
//                              falha (com erro claro), o resto do
//                              sistema continua normal.
//   [NÃO USADA HOJE]        — está documentada e não quebra nada se
//                              existir, mas nenhum código lê ela
//                              atualmente. Ver a explicação em cada
//                              caso.
// ============================================================

// --- IA principal (Anthropic/Claude) — [OBRIGATÓRIAS] ---
// ANTHROPIC_API_KEY: console.anthropic.com → API Keys. ALLOWED_ORIGIN:
// o domínio real do site (usado no header CORS de toda resposta).
// CLAUDE_MODEL_HAIKU/SONNET: os IDs de modelo atuais — confirme
// direto na documentação da Anthropic se algum dia trocar, nunca de
// memória (já causou bug real de voz nesta base).
define('ANTHROPIC_API_KEY', 'SUA_CHAVE_REAL_AQUI');
define('ALLOWED_ORIGIN', 'https://starspolaris.com');

// Host público do site, usado pelas back_urls e pelo notification_url da
// MercadoPago. OPCIONAL: sem esta linha, o host sai do ALLOWED_ORIGIN
// acima, que já é o domínio canônico. Só defina se o domínio do CORS e o
// domínio onde a MercadoPago precisa avisar forem diferentes.
// O que NÃO é mais usado aqui: $_SERVER['HTTP_HOST'] — ele é o que o
// navegador mandou. Se a pessoa entra por "www." e o canônico é sem
// "www.", a preferência nasce avisando o pagamento no host errado, e o
// webhook nunca chega: pagou e não liberou.
// define('POLARIS_HOST_PUBLICO', 'starspolaris.com');

// ------------------------------------------------------------
// CHAMADAS DE VÍDEO E VOZ — [ESPECÍFICA: só quem tem a área 'chamadas']
// ------------------------------------------------------------
// Serviço Node/NestJS separado (WebRTC + WebSocket). Mesmo motivo de
// Jogos e Live Location: a HostGator/PHP não sustenta WebSocket, então
// a sinalização roda fora daqui. A PERMISSÃO continua sendo deste
// polaris.php: o serviço confirma cada token de volta pela ação
// 'chamada_verificar_acesso', servidor-a-servidor.
// Quem vê o item: campo 'areas' => ['chamadas'] da pessoa em
// POLARIS_USERS/pré-cadastro. Sem a URL abaixo, o item não aparece
// pra ninguém (a ação 'chamadas_disponivel' devolve url nula).
// define('POLARIS_CHAMADAS_URL', 'https://SEU-SERVICO-DE-CHAMADAS.up.railway.app/');

// ------------------------------------------------------------
// VISUAL STUDIO e REVENUE ENGINE — entrada pelo Stars Polaris (ficha curta, assinada)
// ------------------------------------------------------------
// As ações studio_ficha e revenue_ficha assinam uma ficha de 2 minutos, de uso
// único, com Ed25519. A chave PRIVADA fica só aqui; cada serviço guarda só a
// chave PÚBLICA (VS_POLARIS_CHAVE_PUBLICA / RV_POLARIS_CHAVE_PUBLICA no ambiente
// dele). Sem estas constantes, a ação responde "não configurado".
// Gere cada par uma vez, na sua máquina:
//   php studio-ficha.php gerar-chaves      (Visual Studio)
//   php revenue-ficha.php gerar-chaves     (Revenue Engine)
// define('VS_STUDIO_URL', 'https://SEU-VISUAL-STUDIO/');
// Vídeo de divulgação de produto (Mart → Visual Studio), contrato em docs/CONTRATO-STUDIO-MART-COMMUNITY.md.
// Sem STUDIO_URL, STUDIO_TOKEN_SERVICO e STUDIO_SEGREDO_EVENTOS, a função fica "não configurada" e nada é chamado.
// define('STUDIO_URL', 'https://SEU-VISUAL-STUDIO');
// define('STUDIO_TOKEN_SERVICO', 'COLE_TOKEN_DE_SERVICO');     // mesmo valor configurado no Studio
// define('STUDIO_SEGREDO_EVENTOS', 'COLE_SEGREDO_HMAC');       // mesmo valor configurado no Studio
// define('STUDIO_TETO_MENSAL_USD', 10.0);                      // teto de custo de vídeo por mês
// define('VS_STUDIO_CHAVE_PRIVADA', 'COLE_A_CHAVE_PRIVADA_GERADA');
// define('POLARIS_REVENUE_URL', 'https://SEU-REVENUE-ENGINE/');
// define('POLARIS_REVENUE_CHAVE_PRIVADA', 'COLE_A_CHAVE_PRIVADA_GERADA');
//
// POLARIS_REVENUE_SEGREDO: segredo compartilhado (32+ caracteres) entre o
// Polaris e o Revenue Engine, que ASSINA (HMAC-SHA256) cada pedido
// servidor-a-servidor ao revenue-bank.php para debitar ou devolver saldo do
// Bank quando a pessoa paga uma fatura de empresa com o próprio saldo. Gere com
// `openssl rand -hex 32` e ponha o MESMO valor em RV_POLARIS_BANK_TOKEN no
// Revenue Engine. Com menos de 32 caracteres a ponte fica DESLIGADA (503).
// O DÉBITO ainda depende de POLARIS_BANK_DINHEIRO_REAL = true (seção das travas).
// define('POLARIS_REVENUE_SEGREDO', 'COLE_QUANDO_TIVER');

// ------------------------------------------------------------
// OPENWA — canal de WhatsApp PRÓPRIO da plataforma
// ------------------------------------------------------------
// NÃO confundir com o conector 'whatsapp' de conectores.php: aquele é o
// WhatsApp Business Cloud API da Meta, por usuário. Este é um número da
// própria Stars Polaris, via OpenWA rodando como serviço Node separado.
// Usado pelo toque de chamada (avisa quem está sendo chamado) e pelo
// teste em Cobranças -> "Testar WhatsApp".
// A CHAVE É SEGREDO: gere no próprio OpenWA e cole SÓ aqui. Se ela já
// apareceu em algum lugar (chat, arquivo .md, print), gere outra —
// chave que circulou não volta a ser secreta.
// define('OPENWA_API_URL', 'http://127.0.0.1:2785');
// define('OPENWA_API_KEY', 'COLE_A_SUA_AQUI');

// ------------------------------------------------------------
// AGENTES (Central Master > Agentes) — veja LEIA-AGENTES.md
// ------------------------------------------------------------
// Quem tem o Gmail conectado (Conectores > Gmail): o agente de e-mail lê a
// caixa de entrada dessa pessoa, só leitura.
// define('POLARIS_AGENTES_DONO', 'seu-slug');
// Gmail por IMAP já é o padrão (imap.gmail.com:993, TLS). Só mexa nestas três
// para outro provedor de e-mail:
// define('POLARIS_IMAP_HOST', 'imap.gmail.com');
// define('POLARIS_IMAP_PORT', 993);
// define('POLARIS_IMAP_SSL', true);
// Segredo do app na Meta (WhatsApp Cloud API): é com ele que o webhook de
// mensagens recebidas é conferido (X-Hub-Signature-256). Sem ele, o webhook
// recusa tudo (falha segura) e o agente de WhatsApp não recebe nada.
// define('WHATSAPP_APP_SECRET', 'COLE_O_SEGREDO_DO_APP_DA_META');
// Resposta do WhatsApp (envio das respostas aprovadas): só mexa se for passar por um proxy.
// O padrão é a Graph API da Meta. Fora do laço local exige https (o token vai no cabeçalho).
// define('WHATSAPP_API_BASE', 'https://graph.facebook.com/v21.0');
// Pasta de e-mails enviados de onde o agente "Rascunho no meu estilo" aprende o seu jeito
// de escrever (somente leitura). O padrão serve ao Gmail em inglês; em português costuma
// ser '[Gmail]/E-mails enviados'.
// define('POLARIS_IMAP_PASTA_ENVIADOS', '[Gmail]/Sent Mail');
// Rascunho no meu estilo: o texto da mensagem recebida e alguns e-mails seus enviados vão para
// a API da Anthropic (ANTHROPIC_API_KEY). Só mexa na base se for passar por um proxy; fora do
// laço local exige https (a chave vai no cabeçalho).
// define('POLARIS_AGENTES_LLM_BASE', 'https://api.anthropic.com');
// Radar de concorrentes: as páginas que o agente lê (nome => endereço). Só https; o agente compara
// com a leitura anterior e diz o que mudou (título, descrição, H1, preços em R$). Até 20 páginas.
// Endereço interno (rede privada, localhost) é recusado. Não ponha endereço com senha ou token.
// define('POLARIS_RADAR_CONCORRENTES', [
//     'Loja Exemplo' => 'https://www.lojaexemplo.com.br/produto/camera-ip',
// ]);
// Briefing de agenda: o endereço SECRETO em formato iCal do seu Google Agenda (Configurações do calendário →
// "Endereço secreto no formato iCal"). Só leitura; quem tem o endereço lê a agenda, então não o compartilhe.
// POLARIS_AGENDA_FUSO (opcional) é o fuso dos horários sem fuso próprio; o padrão é America/Sao_Paulo.
// define('POLARIS_AGENDA_ICS_URL', 'https://calendar.google.com/calendar/ical/SEU_EMAIL/private-XXXX/basic.ics');
// define('POLARIS_AGENDA_FUSO', 'America/Sao_Paulo');
// Opcional: acrescenta palavras e domínios às regras de triagem
// (categorias: financeiro, clientes, fornecedores, licitacoes, marketplaces, pessoal, spam).
// define('POLARIS_TRIAGEM_REGRAS', ['financeiro' => ['palavras' => ['seu termo'], 'dominios' => ['seubanco.com.br']]]);
// Vigia de serviços: Make.com e Bling NÃO têm integração no código, então entram por
// uma URL que responda quando o serviço está de pé (Bling API: uma rota autenticada
// devolve 401 e isso conta como "respondeu"). Sem isto aparecem como "Sem integração".
// A loja (WOO_*) e as câmeras (STARS_POLARIS_*) usam as credenciais que já existem.
// define('POLARIS_VIGIA_SERVICOS', [
//     'make'  => ['url' => 'https://SEU-WEBHOOK-DO-MAKE', 'aceita' => [200, 204, 401, 403, 405]],
//     'bling' => ['url' => 'https://www.bling.com.br/Api/v3/situacoes/modulos', 'aceita' => [200, 401, 403]],
// ]);

// ------------------------------------------------------------
// STARS POLARIS API — leitura do estado real do monitoramento
// ------------------------------------------------------------
// Usada por 'monitoramento_sincronizar' pra marcar sozinha os itens do
// checklist que dá pra confirmar (câmeras ativas, gravação). Conta de
// SERVIÇO, não a sua conta pessoal — se vazar, revogue essa e crie
// outra sem mexer no seu acesso.
// define('STARS_POLARIS_API_URL', 'https://SEU-ENDERECO/api');
// define('STARS_POLARIS_SERVICE_EMAIL', 'servico@seu-dominio');
// define('STARS_POLARIS_SERVICE_SENHA', 'COLE_A_SENHA_DE_SERVICO');

// --- SEGREDO COMPARTILHADO DAS CHAMADAS — [OBRIGATÓRIA se usar Chamadas]
// O PHP assina um token curto (HMAC-SHA256) amarrado à sala quando manda
// o toque por WhatsApp; o serviço Node valida a assinatura antes de
// deixar alguém entrar pelo link. É O MESMO VALOR NOS DOIS LADOS:
//   aqui  -> define('POLARIS_CHAMADAS_HMAC_SECRET', '...')
//   Node  -> variável de ambiente POLARIS_CHAMADAS_HMAC_SECRET
// Valores diferentes = todo link do WhatsApp é recusado, sem erro claro
// (a validação simplesmente não bate). Gere com algo longo e aleatório:
//   php -r "echo bin2hex(random_bytes(32));"
// define('POLARIS_CHAMADAS_HMAC_SECRET', 'COLE_O_MESMO_VALOR_DOS_DOIS_LADOS');

// --- WOOCOMMERCE — [ESPECÍFICA: só se vender por loja WooCommerce]
// Conector de RISCO: só roda através do Governed Executor, nunca direto.
// As chaves saem em WooCommerce → Configurações → Avançado → REST API.
// define('WOO_URL', 'https://sualoja.com.br');
// define('WOO_CONSUMER_KEY', 'ck_...');
// define('WOO_CONSUMER_SECRET', 'cs_...');
// define('WOO_TIMEOUT_SEGUNDOS', 20);   // opcional

// --- VERSÃO DO TERMO DE USO — [OPCIONAL]
// O cadastro.php e o checkout gravam, junto do aceite, QUAL versão a
// pessoa aceitou. Sem esta linha o código usa a data embutida nele. Só
// mexa aqui se publicar um Termo novo em /termos/ e quiser que os
// aceites a partir de então apontem pra versão nova.
// define('TERMO_VERSAO', '2026-09-10');

// --- BASE DA API DA MERCADOPAGO — [OPCIONAL, quase nunca]
// Existe pra apontar pra um mock em teste. Produção nunca precisa: sem
// esta linha vai em https://api.mercadopago.com, que é o certo.
// define('MERCADOPAGO_API_BASE', 'https://api.mercadopago.com');

// --- ENDEREÇO INTERNO DO MOTOR DE IA — [OPCIONAL, quase nunca]
// O api/core/router.php é a porta que o navegador chama; ele repassa
// pro polaris.php. Normalmente calcula esse endereço sozinho a partir
// do host da requisição, e é isso que faz o mesmo arquivo servir tanto
// a raiz quanto a /3.0/ sem editar nada.
// Só defina se o cálculo automático não servir (proxy interno, domínio
// diferente pra API). Errar aqui derruba o chat inteiro com o site no ar.
// define('POLARIS_CORE_BACKEND_AI_URL', 'https://starspolaris.com/api/polaris.php');
define('CLAUDE_MODEL_HAIKU', 'claude-haiku-4-5-20251001');
define('CLAUDE_MODEL_SONNET', 'claude-sonnet-5');

// --- Usuários — [OBRIGATÓRIA] ---
// Sem isso, ninguém consegue logar. Exemplo abaixo — os seus têm os
// campos reais de cada sócio/pessoa.
define('POLARIS_USERS', [
    'TOKEN_AQUI' => [
        'slug' => 'sergio', 'nome' => 'Sérgio Henrique', 'admin' => true,
    ],
    // Daniela, Luiz, Bruno, Nilton — cada um com slug/nome/admin(false)/
    // plano/imagem/video/idade/crianca/responsavel conforme o caso, e
    // opcionalmente 'areas' => ['bling', 'producao', 'jogos'] — as áreas
    // dela, tanto pra guias passo a passo (POLARIS_GUIAS abaixo) quanto
    // pra Área de Jogos (POLARIS_JOGOS_URL abaixo) — é o MESMO campo pras
    // duas coisas. Quem é 'admin' => true já vê/acessa tudo, não precisa
    // de 'areas'.
]);

// --- Guias passo a passo (starspolaris.com/guias/*.html) — [ESPECÍFICA:
// só quem tem a área liberada vê o item no menu] ---
// Catálogo de quais guias existem e qual área cada um exige. A
// permissão de quem vê cada item é o campo 'areas' de cada pessoa em
// POLARIS_USERS/pré-cadastro acima — não existe sistema de permissão
// separado, é o mesmo. Chave do array é o "slug" do guia: mesmo nome
// do arquivo em /guias/, sem ".html" — é o que a própria página do
// guia manda pro backend pra se identificar (ver
// /guias/paleta-1-gelo-polar.html, o template base).
//
// 'area': OPCIONAL — deixa de fora (ou 'area' => null) pra um guia/
// recurso GERAL, aberto a todo mundo (não fica escondido atrás de uma
// área que ninguém tem). Só declara 'area' quando o guia for mesmo
// específico de um processo de negócio (Bling, produção, etc).
//
// 'resumo': OPCIONAL — texto curto (1-3 frases, linguagem simples) usado
// pelo Assistente de Dúvidas do próprio app dentro do chat (ver
// polaris_manual_app_contexto() no polaris.php): só entra no contexto
// da conversa quando o item NÃO tem 'area' (recurso geral) — guias de
// área ficam de fora desse contexto de propósito, pra não vazar
// processo de negócio pra qualquer pessoa. Sem 'resumo', o item
// continua funcionando normalmente como guia passo a passo, só não
// alimenta o assistente de dúvidas.
define('POLARIS_GUIAS', [
    'bling-nota-fiscal' => ['titulo' => 'Emitir nota fiscal no Bling', 'area' => 'bling', 'url' => '/guias/bling-nota-fiscal.html'],
    'producao-corte'    => ['titulo' => 'Processo de corte na produção', 'area' => 'producao', 'url' => '/guias/producao-corte.html'],
    // Exemplo de recurso GERAL (sem 'area'), com 'resumo' alimentando o
    // Assistente de Dúvidas — placeholder só de formato, aguardando a
    // lista real da Tarefa 1 ser aprovada antes de publicar:
    // 'app-historico-conversas' => ['titulo' => 'Ver o histórico de conversas', 'url' => '/guias/app-historico-conversas.html', 'resumo' => 'Explicação curta de como usar, em linguagem simples.'],
    // Guia completo do app — SEM 'area', de propósito: é o mapa de tudo
    // que existe e a explicação do Ctrl+K, então tem que aparecer pra
    // todo mundo. Guia sem 'area' passa em polaris_usuario_tem_area()
    // como recurso geral (a função trata string vazia como liberada).
    'app-guia-completo' => ['titulo' => 'Guia completo do Polaris', 'url' => '/guias/app-guia-completo.html'],

    // adiciona uma linha nova aqui pra cada guia novo publicado em /guias/
]);

// --- Área de Jogos — [ESPECÍFICA: só quem tem a área 'jogos' vê o item
// no menu] ---
// Endereço do serviço Node separado (jogo multiplayer unificado: Mundo
// Simulado + Mundo Real/GPS), depois do deploy (Railway/Render/etc).
// Quem tem a área 'jogos' (ver POLARIS_USERS acima) recebe esta URL no
// menu; o próprio serviço confirma token+permissão de novo, direto com
// este polaris.php, antes de deixar qualquer jogo abrir — ver ação
// 'jogo_verificar_acesso'.
define('POLARIS_JOGOS_URL', 'https://SEU-SERVICO-DE-JOGOS.up.railway.app/jogos/');

// --- Live Location — [ESPECÍFICA: só quem tem a área 'live-location' vê
// o item no menu] ---
// Mesmíssimo mecanismo da Área de Jogos acima, área diferente. É o
// serviço Node do mapa ao vivo, que roda FORA desta hospedagem pela
// mesma razão que o jogo: a HostGator não sustenta WebSocket, e o mapa
// ao vivo é WebSocket por definição.
//
// Sem esta constante o item não aparece no menu de ninguém, mesmo pra
// quem tem a área liberada — a ação 'live_location_disponivel' devolve
// liberado:true com url:null, e o painel filtra item sem URL. Foi
// exatamente esse o sintoma de "o Live Location só tem no Stars Polaris,
// não no 3.0" quando a constante existia num config e não no outro.
//
// Lembrando que as duas instalações (raiz e 3.0) leem o MESMO config.php:
// definir aqui vale pras duas de uma vez.
define('POLARIS_LIVE_LOCATION_URL', 'https://SEU-SERVICO-LIVE-LOCATION.up.railway.app/');

// --- Segurança / memória — [OBRIGATÓRIAS] ---
// POLARIS_ENCRYPTION_KEY: criptografa o histórico de conversa salvo em
// disco — usada em praticamente toda mensagem trocada, gere uma vez e
// nunca troque (trocar invalida todo histórico já criptografado).
// LIMITE_DIARIO_NAO_ADMIN: teto padrão (USD/dia) pra quem não tem
// 'limite' próprio no plano — vale pra qualquer pessoa não-admin que
// mandar mensagem, então precisa existir mesmo que o valor real de
// cada plano venha de $PLANOS_DEFINICAO (polaris.php).
define('POLARIS_ENCRYPTION_KEY', 'SUA_CHAVE_DE_CRIPTOGRAFIA_AQUI');
define('LIMITE_DIARIO_NAO_ADMIN', 0.50);

// --- Recurso "código" — [ESPECÍFICA: comando de voz "código"] ---
// Senha falada que libera esse recurso específico — sem ela, só esse
// comando de voz não funciona, resto do sistema normal.
define('POLARIS_SENHA_CODIGO', 'sua senha falada do recurso código');

// --- Banco de dados MySQL (schema.sql) — [OBRIGATÓRIAS pras Partes 1-3] ---
// Histórico de conversas navegável, rastreamento de tarefa (Painel de
// tarefas) e aceite de termo no cadastro dependem de conexão real com
// esse banco. Rode schema.sql uma vez antes de subir esta versão do
// polaris.php (via phpMyAdmin ou linha de comando).
define('DB_HOST', 'localhost');
define('DB_NAME', 'serg6465_Polaris');
define('DB_USER', 'COLE_SEU_USUARIO_MYSQL_AQUI');
define('DB_PASS', 'COLE_SUA_SENHA_MYSQL_AQUI');
// DB_PORT é OPCIONAL — não defina esta linha na hospedagem de verdade.
// Sem ela, usa a porta padrão do MySQL (3306), que é o caso de sempre
// num cPanel/HostGator comum. Só existe pra bancada de teste: a suíte
// da rede social sobe o próprio MariaDB descartável numa porta
// diferente, porque a suíte do Governed Executor já usa a 3306 pra ela
// mesma — sem isso as duas colidiam quando a bateria inteira roda
// junto. Descomente só se souber que o seu MySQL está numa porta
// não-padrão.
// define('DB_PORT', 3306);

// --- Geração de imagem (OpenAI) — [ESPECÍFICA: gerar imagem + moderação] ---
// OPENAI_API_KEY tem DOIS usos: gera a imagem em si (plano Pro+), E
// modera todo pedido de imagem/vídeo (bloqueia conteúdo sexual) ANTES
// de gastar — sem essa chave, os dois quebram juntos, não só a
// geração. console.anthropic.com não serve aqui — é
// platform.openai.com → API Keys.
define('OPENAI_API_KEY', 'COLE_SUA_CHAVE_OPENAI_AQUI');
define('IMAGE_GEN_COST_USD', 0.04);

// --- Geração de vídeo (Google Veo / Gemini) — [ESPECÍFICA: gerar vídeo] ---
// aistudio.google.com ou console.cloud.google.com, conforme como você
// configurou o acesso à API do Gemini/Veo.
define('GEMINI_API_KEY', 'COLE_SUA_CHAVE_GEMINI_AQUI');
define('VIDEO_GEN_COST_USD', 3.20);       // Veo 3.1 Padrão
define('VIDEO_GEN_COST_FAST_USD', 0.80);  // Veo 3.1 Fast (padrão do sistema)
define('VIDEO_GEN_COST_LITE_USD', 0.40);  // Veo 3.1 Lite

// --- Modelos alternativos de texto — [ESPECÍFICA: escolher IA, Premium/admin] ---
// Só usadas se a pessoa (Premium ou admin) escolher GPT ou Gemini em
// vez do Claude padrão numa conversa. Confirme se o nome do modelo
// ainda é o atual antes de confiar de memória.
define('OPENAI_CHAT_MODEL', 'gpt-6-astra');      // lançado 03/09/2026. Liberacao por ETAPAS: confirme o acesso da sua conta antes de subir
define('GEMINI_CHAT_MODEL', 'gemini-2.0-flash'); // confirme se ainda é o atual

// --- Portkey — [OPCIONAL: observabilidade + resolve o bug da voz se
// a conta tiver "block_inline_config" ativado] ---
// Sem PORTKEY_API_KEY definida (ou vazia), o comportamento é o de
// sempre: chamada direta a cada provedor. Defina só quando tiver a
// conta criada em portkey.ai.
define('PORTKEY_API_KEY', ''); // 'COLE_QUANDO_TIVER' quando a conta existir

// PORTKEY_INTEGRATION_SLUGS: obrigatório preencher pra Anthropic SE a
// conta Portkey tiver "block_inline_config" ativado (app.portkey.ai →
// configurações do workspace) — sem isso, a Portkey rejeita o nome de
// provider cru com "inline_provider_blocked" e a voz volta a falhar.
// Pra cada provedor: app.portkey.ai → Integrations → criar integração
// (cola a chave real da Anthropic/OpenAI/Google lá dentro) → copia o
// slug dela → cola abaixo. Provedor sem slug aqui manda o nome cru —
// se block_inline_config estiver ativo, esse provedor continua
// quebrado até a integração dele existir também.
define('PORTKEY_INTEGRATION_SLUGS', [
    'anthropic' => 'COLE_O_SLUG_DA_INTEGRACAO_ANTHROPIC_AQUI',
    'openai' => '',
    'google' => '',
]);

// --- Voz premium ElevenLabs — [OPCIONAL: sem isso, a voz cai sozinha pro
// TTS nativo do navegador — fallback já implementado, nada quebra] ---
// Sem ELEVENLABS_API_KEY definida (ou vazia), a ação 'gerar_voz' devolve
// 503 na hora e o frontend já sabe cair pro speechSynthesis nativo,
// silenciosamente — a pessoa continua ouvindo o Polaris, só numa voz
// diferente. 3 passos pra ativar de verdade:
//   1. Criar conta em elevenlabs.io, gerar uma chave de API.
//   2. Colar ela abaixo.
//   3. Pegar o voice_id real de cada voz (Lairjose/Yuri/Adriano) em
//      app.elevenlabs.io → Voices → cada voz → "Voice ID", e colar nos 3
//      valores de $VOZES_ELEVENLABS_MAPA dentro de polaris.php (ação
//      'gerar_voz') — não é constante de config.php, fica hardcoded no
//      código mesmo, junto com o resto do mapeamento de vozes.
// Modelo: padrão de sistema é 'flash' (eleven_flash_v2_5) — metade do
// custo do 'multilingue' (eleven_multilingual_v2), latência menor,
// qualidade suficiente pro uso diário. Configurável por pessoa via campo
// 'voz_modelo' em POLARIS_USERS acima ('flash'/'turbo'/'multilingue') —
// sem esse campo, usa o padrão flash. Mapa de modelo -> model_id real e
// custo-por-caractere de cada um também fica hardcoded dentro de
// polaris.php (ação 'gerar_voz'), mesmo motivo do mapa de vozes.
// Custo: cobra por caractere convertido (não por segundo de áudio) —
// confirme o valor real por caractere no plano contratado antes de
// confiar nas estimativas que já estão no código (flash/turbo
// 0,00009/caractere, multilíngue 0,00018/caractere — referência inicial).
// Cache: as frases fixas do sistema (aviso de limite, recurso não
// liberado, confirmação de vídeo iniciado etc. — catálogo dentro da
// própria ação 'gerar_voz') têm o áudio gerado uma vez e reaproveitado
// (polaris-secrets/voz-cache/) — não chama a API de novo pra elas.
// Conversa real da IA nunca entra nesse cache (cada resposta é diferente).
define('ELEVENLABS_API_KEY', ''); // 'COLE_QUANDO_TIVER' quando a conta existir

// Teto diário de gasto com voz premium, por pessoa não-admin — SEPARADO
// de LIMITE_DIARIO_NAO_ADMIN (mídia/chat): voz é assinatura+uso, mídia é
// só uso, não competem pelo mesmo limite. Atingiu o teto: 'gerar_voz'
// nega com HTTP 429 (fail closed) e o frontend cai pro TTS nativo
// sozinho, sem saldo extra de escape (perder a voz premium não impede
// continuar a conversa). Sem essa constante definida, o código já usa
// 0.50 como padrão — só precisa adicionar se quiser outro valor. Pessoa
// específica pode ter teto próprio via campo 'limite_voz' em
// POLARIS_USERS (mesmo padrão do 'limite' geral).
define('LIMITE_DIARIO_VOZ_NAO_ADMIN', 0.50);

// --- Painel de Fases (fases.php) — [ESPECÍFICA: ativação gradual de
// features por ambiente, via fases-config.json] ---
// ADMIN_TOKEN: token PRÓPRIO desse painel, header X-Admin-Token — não
// é nenhum token de POLARIS_USERS. Sem ele, GET continua funcionando
// (só leitura), mas POST (alterar uma fase) sempre nega — fail
// closed, não fail open.
define('ADMIN_TOKEN', 'COLE_UM_TOKEN_SO_SEU_AQUI');
// POLARIS_ENV [NÃO USADA HOJE]: documentada desde que fases.php foi
// escrito, com a intenção de diferenciar staging/produção — mas
// nenhum código lê essa constante atualmente. A distinção real de
// ambiente já vive inteira dentro de cada item de fases-config.json
// (campos 'status_staging'/'status_producao' por fase), não numa
// flag global. Inofensiva se deixada aqui, mas hoje não muda nada.
define('POLARIS_ENV', 'producao');

// --- Governed Executor (ponte pros 4 conectores de risco de negócio:
// bling_erp, mercado_pago, zapi_whatsapp, woocommerce) — [ESPECÍFICA] ---
// SEM EFEITO enquanto o kernel de governança (repositório separado)
// não existir neste servidor em GE_CLI_PATH (ver polaris.php); a ação
// 'executar_conector_risco' já checa isso e nega de forma clara nesse
// caso, mesmo com o token abaixo preenchido.
define('GOVERNED_EXECUTOR_TOKEN', 'COLE_QUANDO_TIVER');

// --- Bíblia (versículo do dia) — [NÃO USADA HOJE] ---
// BIBLE_API_TOKEN nunca é lida em nenhum lugar do código atual — a
// ação 'versiculo_do_dia' usa a API pública "A Bíblia Digital"
// (abibliadigital.com.br), sem autenticação, e funciona 100% sem essa
// constante. Deixada documentada como reserva pra caso a API pública
// exija chave no futuro (ou você troque de provedor) — hoje é inerte.
define('BIBLE_API_TOKEN', 'COLE_QUANDO_TIVER');

// --- Google Sheets — [ESPECÍFICA: conector pessoal de planilha] ---
// JSON inteiro de uma conta de serviço do Google Cloud (não é login
// OAuth por pessoa) — cada pessoa só compartilha a própria planilha
// com o e-mail dessa conta de serviço. Configura uma vez pro sistema
// inteiro.
define('GOOGLE_SERVICE_ACCOUNT_JSON', 'COLE_QUANDO_TIVER');

// --- Conectores de redes sociais — [ESPECÍFICA, uma por plataforma —
// preencher só quando for ligar aquela rede] ---
define('WHATSAPP_TOKEN', 'COLE_QUANDO_TIVER');       // developers.facebook.com (Meta) — WhatsApp Business
define('WHATSAPP_PHONE_ID', 'COLE_QUANDO_TIVER');
define('WHATSAPP_VERIFY_TOKEN', 'COLE_QUANDO_TIVER'); // você mesmo escolhe — só pra Meta confirmar o webhook
define('INSTAGRAM_TOKEN', 'COLE_QUANDO_TIVER');       // developers.facebook.com (Meta) — Instagram Graph API
define('INSTAGRAM_BUSINESS_ID', 'COLE_QUANDO_TIVER');
// TIKTOK_CLIENT_KEY/SECRET [NÃO USADAS HOJE]: developers.tiktok.com —
// documentadas porque o fluxo OAuth completo normalmente pede as
// duas, mas o código atual (polaris_conector_tiktok_postar_video) só
// lê TIKTOK_ACCESS_TOKEN pra chamar a API — as duas abaixo não são
// referenciadas em nenhum lugar hoje. Deixadas aqui como lembrete de
// que o fluxo de obtenção do access token real (fora deste código)
// provavelmente vai precisar delas, mesmo que o polaris.php não leia.
define('TIKTOK_CLIENT_KEY', 'COLE_QUANDO_TIVER');
define('TIKTOK_CLIENT_SECRET', 'COLE_QUANDO_TIVER');
define('TIKTOK_ACCESS_TOKEN', 'COLE_QUANDO_TIVER');   // developers.tiktok.com — esta É lida de verdade
// YOUTUBE_API_KEY [NÃO USADA HOJE]: mesma situação do TikTok acima —
// polaris_conector_youtube_upload só lê YOUTUBE_OAUTH_TOKEN pra
// autenticar o upload; a API Key não é referenciada no código.
define('YOUTUBE_API_KEY', 'COLE_QUANDO_TIVER');
define('YOUTUBE_OAUTH_TOKEN', 'COLE_QUANDO_TIVER');   // console.cloud.google.com — esta É lida de verdade
define('FACEBOOK_PAGE_TOKEN', 'COLE_QUANDO_TIVER');   // developers.facebook.com (Meta) — Facebook Page
define('FACEBOOK_PAGE_ID', 'COLE_QUANDO_TIVER');
define('LINKEDIN_ACCESS_TOKEN', 'COLE_QUANDO_TIVER'); // developer.linkedin.com
define('LINKEDIN_ORG_ID', 'COLE_QUANDO_TIVER');
define('X_API_KEY', 'COLE_QUANDO_TIVER');             // developer.x.com (antigo Twitter)
define('X_API_SECRET', 'COLE_QUANDO_TIVER');
define('X_ACCESS_TOKEN', 'COLE_QUANDO_TIVER');
define('X_ACCESS_SECRET', 'COLE_QUANDO_TIVER');

// --- Backup automático — [ESPECÍFICA: aviso de backup + aviso de
// novo cadastro pro admin] ---
define('BACKUP_EMAIL_DESTINO', 'COLE_SEU_EMAIL_AQUI');

// --- Monetização / afiliados — [ESPECÍFICA: "Vendas por plataforma"] ---
// Cada uma no painel de desenvolvedor/API da própria plataforma.
define('HOTMART_CLIENT_ID', 'COLE_QUANDO_TIVER');
define('HOTMART_CLIENT_SECRET', 'COLE_QUANDO_TIVER');
define('HOTMART_BASIC_TOKEN', 'COLE_QUANDO_TIVER');
define('EDUZZ_API_KEY', 'COLE_QUANDO_TIVER');
define('KIWIFY_CLIENT_ID', 'COLE_QUANDO_TIVER');
define('KIWIFY_CLIENT_SECRET', 'COLE_QUANDO_TIVER');
define('MONETIZZE_TOKEN', 'COLE_QUANDO_TIVER');

// --- MercadoPago (cobrança real — Checkout Pro) — [ESPECÍFICA, mas
// central pro modelo de cobrança dos planos pagos] ---
// MERCADOPAGO_ACCESS_TOKEN: painel MercadoPago → Suas integrações →
// credenciais de PRODUÇÃO (Access Token, não a Public Key).
// MERCADOPAGO_WEBHOOK_SECRET: mesmo painel → Webhooks → "Chave
// secreta" — usada só pra confirmar que a notificação que chegou é da
// MercadoPago de verdade, nunca sai daqui.
define('MERCADOPAGO_ACCESS_TOKEN', 'COLE_QUANDO_TIVER');
define('MERCADOPAGO_WEBHOOK_SECRET', 'COLE_QUANDO_TIVER');

// --- TRAVAS DO DINHEIRO REAL: todas DESLIGADAS por padrão (ausentes = desligadas).
// Ligar só com decisão sobre preço, conciliação e provedor. Descomente e troque
// por true apenas nessa decisão.
// POLARIS_MART_DINHEIRO_REAL: compra no Mart com saldo (polaris.php e Bank).
// define('POLARIS_MART_DINHEIRO_REAL', false);
// POLARIS_MART_PIX_ATIVO: o comprador paga o PEDIDO do Mart com Pix do Mercado Pago, em reais pela COTACAO_USD_BRL
//   (growth/pagamento_pix.php, 22/11/2026). Usa o mesmo MERCADOPAGO_ACCESS_TOKEN e o mesmo webhook assinado.
//   O pedido só vira pago com o pagamento consultado e no valor exato; o resto vai para revisão do admin.
//   Independe de POLARIS_MART_DINHEIRO_REAL (que liga pagar com o saldo). Aplique growth/migracoes/009 antes.
// define('POLARIS_MART_PIX_ATIVO', false);
// POLARIS_BANK_DINHEIRO_REAL: transferência e saque Pix do Bank.
// define('POLARIS_BANK_DINHEIRO_REAL', false);
// POLARIS_BANK_PIX_ATIVO: depósito Pix do Bank por cobrança do Mercado Pago (19/11/2026). O saldo só
// sobe quando o pagamento aprovado é consultado na API (webhook ou ferramentas/conciliar-mercadopago.php).
// define('POLARIS_BANK_PIX_ATIVO', false);

// --- Saque Pix do Bank pelo Mercado Pago (Payouts) — [ESPECÍFICA] — 19/11/2026 ---
// Passo a passo completo: BANK_PIX_MERCADOPAGO.md. Usa o mesmo MERCADOPAGO_ACCESS_TOKEN.
// MERCADOPAGO_PAYOUT_CHAVE_PRIVADA: chave Ed25519 que assina cada saque (obrigatória em produção).
//   Gere com: php ferramentas/gerar-chave-saque.php — ele mostra a pública (mande ao time de
//   integrações do Mercado Pago) e a privada (cole SÓ aqui). Aceita Base64 ou PEM.
// MERCADOPAGO_PAYOUT_TESTE: true = ambiente de teste do Mercado Pago (cabeçalho X-test-token, sem
//   assinatura e sem dinheiro de verdade). Para dinheiro real, deixe false ou apague a linha.
// Sem a chave (e sem o modo de teste), o saque fica registrado com o valor reservado e não é enviado.
// define('MERCADOPAGO_PAYOUT_CHAVE_PRIVADA', 'COLE_QUANDO_TIVER');
// define('MERCADOPAGO_PAYOUT_TESTE', false);

// --- Dropshipping do Mart (CJdropshipping + feeds nacionais) — [ESPECÍFICA] — 22/11/2026 ---
// Passo a passo completo: DROPSHIPPING.md. Aplique growth/migracoes/008_dropshipping.sql antes.
// DROP_CJ_API_KEY: chave da API da CJ (painel da CJ > Authorization > API). Fica SÓ aqui; o banco guarda
//   apenas o nome desta constante. Sem ela, o hub da CJ fica desligado.
// DROP_CJ_SANDBOX: true = pedidos vão ao sandbox da CJ (nada é cobrado nem enviado). Comece com true.
// DROP_CJ_PAGAR_COM_SALDO: true = o pedido na CJ é pago com o saldo da sua conta CJ (payType 2).
//   false (padrão) = o pedido é criado e você paga no painel da CJ.
// DROP_ENVIO_AUTOMATICO: true = pedido pago vai ao fornecedor sozinho. false (padrão) = espera você aprovar
//   no painel Fornecedores da Community.
// DROP_MARGEM_MINIMA: preço mínimo = margem × (custo + frete). Padrão 2.2 (nunca abaixo de 1.5).
// DROP_CJ_PALAVRAS: palavras buscadas na CJ ('' = lista de tendência). DROP_SINC_LIMITE: produtos
//   conferidos por rodada do cron (padrão 40; a CJ aceita 1 chamada por segundo).
// DROP_ESTOQUE_MINIMO: estoque mínimo no Brasil para entrar na busca (padrão 20).
// DROP_NOTA_MINIMA: nota média mínima com 5+ avaliações (padrão 4.0). DROP_PRECO_MAXIMO_USD: teto do
//   preço sugerido (padrão 200). COTACAO_USD_BRL converte o preço dos feeds em reais.
// define('DROP_CJ_API_KEY', 'COLE_QUANDO_TIVER');
// define('DROP_CJ_SANDBOX', true);
// define('DROP_CJ_PAGAR_COM_SALDO', false);
// define('DROP_ENVIO_AUTOMATICO', false);
// define('DROP_MARGEM_MINIMA', 2.2);
// define('DROP_CJ_PALAVRAS', ['', 'pet', 'kitchen gadget', 'phone holder', 'led light', 'organizer']);
// define('DROP_SINC_LIMITE', 40);
// define('DROP_ESTOQUE_MINIMO', 20);
// define('DROP_NOTA_MINIMA', 4.0);
// define('DROP_CJ_API_BASE', 'https://developers.cjdropshipping.com/api2.0/v1');
// define('DROP_SINC_LIMITE_TELA', 8);
// DROP_PERMITIR_INTERNACIONAL: true (padrão desde 25/11/2026) = produto só com estoque fora do Brasil entra no hub como
//   "Internacional (CN)", com prazo real do frete e aviso de imposto de importação ao cliente; os do Brasil vêm primeiro.
//   false = só estoque no Brasil.
// define('DROP_PERMITIR_INTERNACIONAL', true);
// define('DROP_SINC_PALAVRAS_TELA', 3);   // palavras buscadas pelo botão "Sincronizar agora"
// DROP_VIDEO_MAX_MB: vídeos da CJ (só os gratuitos ou comprados) são baixados para midias-community/drop/ ao importar;
//   acima deste tamanho o vídeo é ignorado. Precisa da migração 010 (selo/filtro de vídeo no hub).
// define('DROP_VIDEO_MAX_MB', 30);
// define('DROP_SINC_PRAZO_TELA_S', 20);   // segundos do botão; abaixo do corte da hospedagem (o cron não tem prazo)
// define('DROP_PRECO_MAXIMO_USD', 200);
// define('DROP_CJ_INTERVALO_MS', 1100);  // a CJ aceita 1 chamada por segundo; não diminua em produção

// MERCADOPAGO_PUBLIC_KEY: mesma tela das credenciais, campo "Public Key".
// É a única das três que PODE aparecer no navegador — a MercadoPago a
// publica no HTML de quem usa o SDK dela, e ela não cobra nada sozinha.
// Serve pro formulário de cartão cifrar o número no navegador da pessoa e
// devolver um token de uso único; é esse token que chega no nosso PHP.
// Sem ela, a aba "Cartão" em Cobranças diz que falta configurar e não
// monta formulário nenhum — de propósito, porque sem cifrar no navegador
// o número teria que passar por aqui, que é o que o desenho evita.
//
// Cuidado que vale escrever: ACCESS_TOKEN e PUBLIC_KEY são parecidos e
// fazem coisas opostas. O ACCESS_TOKEN cobra de verdade e NUNCA pode ir
// pro navegador. Trocar um pelo outro aqui é o erro caro deste arquivo.
define('MERCADOPAGO_PUBLIC_KEY', 'COLE_QUANDO_TIVER');

// --- Mapa de localizações — [ESPECÍFICA: sem ela o mapa fica desligado] ---
// Chave do Google Maps JavaScript API. Estava fixa dentro do index até
// 08/09/2026; agora vem daqui, e a ausência dela é um estado válido:
// a tela de Localização cai numa LISTA com nome, horário e link pro
// Google Maps comum (que não usa chave). Nada quebra, nada some.
//
// Chave de Maps é pública por natureza — ela vai na URL do script que o
// navegador carrega, e não há como escondê-la. O que impede outra pessoa
// de usá-la na fatura da SUA conta não é sigilo, é a restrição no Google
// Cloud Console -> Credenciais -> esta chave:
//
//   Restrições de aplicativo: "Referenciadores HTTP (sites)"
//     starspolaris.com/*  e  *.starspolaris.com/*
//   Restrições de API: só "Maps JavaScript API"
//
// Sem essas duas, quem ler o código-fonte da página usa a chave à
// vontade. Com elas, a chave só funciona a partir do seu domínio.
//
// Se for reativar depois de ter ficado desrestrita: gere uma chave NOVA
// e já restrita, em vez de reaproveitar a antiga. Sai mais barato que
// descobrir a fatura depois.
define('GOOGLE_MAPS_API_KEY', 'COLE_QUANDO_TIVER');
// Limite de sanidade do webhook: pagamento aprovado com valor ACIMA
// disso não credita sozinho — fica retido em
// pagamentos-pendentes-revisao.json e vira notificação urgente pro
// admin, exigindo aprovação manual. Protege contra bug no link de
// pagamento gerado ou fraude. Sem essa constante definida, o código já
// usa 500.00 como padrão — só precisa adicionar se quiser outro valor.
define('MERCADOPAGO_VALOR_MAXIMO_AUTOMATICO', 500.00);

// --- Ordem dos cérebros reserva e Polaris API (Agora.io) — [OPCIONAIS] ---
// define('POLARIS_IA_RESERVA', 'gpt,gemini');
// define('POLARIS_API_URL', 'https://SEU-SERVICO.up.railway.app');
// define('POLARIS_API_KEY', 'COLE_O_MESMO_VALOR_DO_RAILWAY');

// --- Módulos Modulares v3 (Auth JWT, Play, Calls, Mart, Bank, Webhooks & GE) ---
// POLARIS_JWT_SECRET: segredo HMAC-SHA256 (>= 32 caracteres) para assinar tokens JWT no AuthService.
define('POLARIS_JWT_SECRET', 'COLE_SEGREDO_JWT_LONGO_E_ALEATORIO_AQUI');

// Aliases de banco de dados lidos por bootstrap.php / AuthService / Bank / Mart / Play
// (podem repetir os mesmos valores de DB_NAME, DB_USER e DB_PASS acima):
// define('DB_DATABASE', 'serg6465_Polaris');
// define('DB_USERNAME', 'COLE_SEU_USUARIO_MYSQL_AQUI');
// define('DB_PASSWORD', 'COLE_SUA_SENHA_MYSQL_AQUI');

// Chamadas em tempo real (NestJS / Socket.IO): origens CORS e URL de callback para polaris.php
// define('POLARIS_CORS_ORIGINS', 'https://starspolaris.com,https://www.starspolaris.com');
// define('POLARIS_PHP_URL', 'https://starspolaris.com/api/polaris.php');

// Polaris Play (transcodificação HLS assíncrona via FFmpeg)
// define('FFMPEG_BINARY_PATH', 'ffmpeg');

// Vozes ElevenLabs (IDs reais configurados por constante ou variável de ambiente)
// define('ELEVENLABS_VOICE_ID_LAIRJOSE', 'COLE_VOICE_ID_LAIRJOSE');
// define('ELEVENLABS_VOICE_ID_YURI', 'COLE_VOICE_ID_YURI');
// define('ELEVENLABS_VOICE_ID_ADRIANO', 'COLE_VOICE_ID_ADRIANO');

// WhatsApp Cloud API (alias aceito pelos conectores OO e Governed Executor)
// define('WHATSAPP_PHONE_NUMBER_ID', 'COLE_QUANDO_TIVER');

// Códigos de afiliado mestre do Polaris Mart (AffiliateMasterService)
// define('HOTMART_MASTER_AFFILIATE_ID', 'COLE_QUANDO_TIVER');
// define('EDUZZ_MASTER_AFFILIATE_ID', 'COLE_QUANDO_TIVER');
// define('KIWIFY_MASTER_AFFILIATE_ID', 'COLE_QUANDO_TIVER');
// define('MONETIZZE_MASTER_AFFILIATE_ID', 'COLE_QUANDO_TIVER');
// define('WOO_MASTER_AFFILIATE_CODE', 'COLE_QUANDO_TIVER');

// Segredos de verificação HMAC/token dos Webhooks OO (connectors/WebhookHandler.php)
// define('HOTMART_WEBHOOK_TOKEN', 'COLE_QUANDO_TIVER');
// define('EDUZZ_WEBHOOK_SECRET', 'COLE_QUANDO_TIVER');
// define('KIWIFY_WEBHOOK_SECRET', 'COLE_QUANDO_TIVER');
// define('MONETIZZE_WEBHOOK_SECRET', 'COLE_QUANDO_TIVER');
// define('WOOCOMMERCE_WEBHOOK_SECRET', 'COLE_QUANDO_TIVER');

// Saldos iniciais opcionais de conta no Polaris Bank (padrão 0.00 em produção)
// define('POLARIS_BANK_SALDO_INICIAL_BRL', 0.00);
// define('POLARIS_BANK_SALDO_INICIAL_PLC', 0.00);

// Governed Executor (banco isolado do kernel de políticas e auditoria)
// define('GE_DB_HOST', '127.0.0.1');
// define('GE_DB_PORT', 3306);
// define('GE_DB_NAME', 'governed_executor');
// define('GE_DB_USER', 'ge_app');
// define('GE_DB_PASSWORD', 'COLE_SENHA_FORTE_GE_DB');

// Flags exclusivas de bancada de testes locais (NUNCA ativar em produção)
// define('POLARIS_PERMITIR_SIMULACAO', false);
// define('POLARIS_DISABLE_RATE_LIMIT', false);

// ============================================================
// NÃO SÃO CONSTANTES DE config.php — documentado aqui só pra você
// achar fácil, mas NÃO precisa (e não deve) adicionar nada disso no
// seu config.php real. Vivem direto no código (polaris.php/
// conectores.php), versionadas junto com cada deploy, justamente pra
// não precisar reconfigurar o servidor toda vez que o preço ou o
// percentual mudar.
// ============================================================
// - $PLANOS_DEFINICAO (polaris.php, perto do topo): limite diário e
//   recursos (imagem/vídeo/conectores) de cada tier — free/pro/plus/
//   premium.
// - $PLANOS_PRECOS_BRL (polaris.php): preço de venda fechado por tier
//   (hoje R$39,90/84,90/139,90) — usado por 'meu_plano' e como padrão
//   em 'mp_criar_link_pagamento'.
// - $PLANOS_CUSTO_TIPICO_BRL (polaris.php): custo típico modelado por
//   tier, em BRL — base do cálculo de "necessário" do KPI Fundo de
//   Infra.
// - FUNDO_INFRA_PERCENTUAL (polaris.php e conectores.php, guardado com
//   defined() pra não colidir): fração de todo pagamento aprovado
//   reservada automaticamente pro Fundo de Infra — hoje 30% (0.30).
// - NOTIFICACOES_LIMITE (polaris.php, guardado com defined() dentro da
//   própria polaris_salvar_notificacoes): quantos avisos o mural guarda
//   antes de descartar os mais antigos — hoje 400. Não estava aqui e a
//   trava desta seção pegou, que é pra isso que ela existe.
//   O número saiu de medição com 200 pessoas, não de gosto:
//     limite 200  -> 0,27 MB e  2,7 ms por aviso novo
//     limite 400  -> 0,56 MB e  5,5 ms   <- escolhido
//     limite 1000 -> 1,40 MB e 15,2 ms
//     SEM PODA    -> 10,9 MB  e 150,2 ms  <- como era
//   Cada aviso guarda 'lida_por' (um slug por pessoa que abriu), então
//   o arquivo crescia avisos x leitores, e toda notificação nova lê o
//   arquivo inteiro e grava tudo de volta. Se um dia o mural precisar
//   guardar mais, mexer aqui é seguro — só custa milissegundo por aviso.
