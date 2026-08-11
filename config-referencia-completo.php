<?php
// ============================================================
// CONFIG.PHP DE REFERÊNCIA — TUDO que precisa existir
// ============================================================
// NÃO SOBE ESSE ARQUIVO INTEIRO por cima do seu real — ele tem os
// dados reais (usuários, chaves). Use isso só como CHECKLIST: abre
// seu config.php de verdade no servidor e confirma que cada linha
// abaixo existe lá, com o valor real no lugar de "COLE_...".
// ============================================================

// --- IA principal (Anthropic/Claude) ---
define('ANTHROPIC_API_KEY', 'SUA_CHAVE_REAL_AQUI');
define('ALLOWED_ORIGIN', 'https://starspolaris.com');
define('CLAUDE_MODEL_HAIKU', 'claude-haiku-4-5-20251001');
define('CLAUDE_MODEL_SONNET', 'claude-sonnet-5');

// --- Usuários (exemplo — os seus têm os campos reais) ---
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

// --- GUIAS PASSO A PASSO (starspolaris.com/guias/*.html) — catálogo de
// quais guias existem e qual área cada um exige. A permissão de quem vê
// cada item é o campo 'areas' de cada pessoa em POLARIS_USERS/pré-cadastro
// acima — não existe sistema de permissão separado, é o mesmo. Chave do
// array é o "slug" do guia: mesmo nome do arquivo em /guias/, sem
// ".html" — é o que a própria página do guia manda pro backend pra se
// identificar (ver /guias/paleta-1-gelo-polar.html, o template base).
define('POLARIS_GUIAS', [
    'bling-nota-fiscal' => ['titulo' => 'Emitir nota fiscal no Bling', 'area' => 'bling', 'url' => '/guias/bling-nota-fiscal.html'],
    'producao-corte'    => ['titulo' => 'Processo de corte na produção', 'area' => 'producao', 'url' => '/guias/producao-corte.html'],
    // adiciona uma linha nova aqui pra cada guia novo publicado em /guias/
]);

// --- ÁREA DE JOGOS — endereço do serviço Node separado (jogo multiplayer
// unificado: Mundo Simulado + Mundo Real/GPS), depois do deploy (Railway/
// Render/etc). Quem tem a área 'jogos' (ver POLARIS_USERS acima) recebe
// esta URL no menu; o próprio serviço confirma token+permissão de novo,
// direto com este polaris.php, antes de deixar qualquer jogo abrir —
// ver ação 'jogo_verificar_acesso'. ---
define('POLARIS_JOGOS_URL', 'https://SEU-SERVICO-DE-JOGOS.up.railway.app/jogos/');

// --- Segurança / memória ---
define('POLARIS_ENCRYPTION_KEY', 'SUA_CHAVE_DE_CRIPTOGRAFIA_AQUI');
define('POLARIS_SENHA_CODIGO', 'sua senha falada do recurso código');
define('LIMITE_DIARIO_NAO_ADMIN', 0.50);

// --- Banco de dados MySQL (schema.sql) — histórico de conversas e
// rastreamento de tarefa. Rode schema.sql uma vez no banco antes de subir
// esta versão do polaris.php (via phpMyAdmin ou linha de comando). ---
define('DB_HOST', 'localhost');
define('DB_NAME', 'serg6465_Polaris');
define('DB_USER', 'COLE_SEU_USUARIO_MYSQL_AQUI');
define('DB_PASS', 'COLE_SUA_SENHA_MYSQL_AQUI');

// --- Geração de imagem (OpenAI) ---
define('OPENAI_API_KEY', 'COLE_SUA_CHAVE_OPENAI_AQUI');
define('IMAGE_GEN_COST_USD', 0.04);

// --- Geração de vídeo (Google Veo / Gemini) ---
define('GEMINI_API_KEY', 'COLE_SUA_CHAVE_GEMINI_AQUI');
define('VIDEO_GEN_COST_USD', 3.20);       // Veo 3.1 Padrão
define('VIDEO_GEN_COST_FAST_USD', 0.80);  // Veo 3.1 Fast (padrão do sistema)
define('VIDEO_GEN_COST_LITE_USD', 0.40);  // Veo 3.1 Lite

// --- Modelos alternativos de texto (Premium/admin escolhem) ---
define('OPENAI_CHAT_MODEL', 'gpt-4o');           // confirme se ainda é o atual
define('GEMINI_CHAT_MODEL', 'gemini-2.0-flash'); // confirme se ainda é o atual

// --- Portkey (opcional — observabilidade das chamadas de IA) ---
// Sem essa constante definida (ou vazia), o comportamento é o de sempre:
// chamada direta a cada provedor. Defina só quando tiver a conta criada em
// portkey.ai — nenhum outro código precisa mudar quando isso acontecer.
define('PORTKEY_API_KEY', ''); // 'COLE_QUANDO_TIVER' quando a conta existir

// --- Portkey — integrações salvas (obrigatório SE a conta tiver
// "block_inline_config" ativado nas configurações do workspace, em
// app.portkey.ai). Com isso ativado, a Portkey rejeita nome de provider
// cru ('anthropic') com o erro "inline_provider_blocked" e exige uma
// integração salva referenciada por slug. Pra cada provedor que você quer
// que passe pela Portkey: app.portkey.ai → Integrations → criar uma
// integração pro provedor (cole a chave real da Anthropic/OpenAI/Google
// lá dentro) → copie o slug dela (aparece na URL/detalhe da integração) →
// cole abaixo. Provedor sem slug aqui volta a mandar o nome cru — se
// block_inline_config estiver ativo, esse provedor especificamente
// continua quebrado até você criar a integração dele também.
define('PORTKEY_INTEGRATION_SLUGS', [
    'anthropic' => 'COLE_O_SLUG_DA_INTEGRACAO_ANTHROPIC_AQUI',
    'openai' => '',
    'google' => '',
]);

// --- Painel de Fases (fases.php) — movido do repositório Stars-Polaris,
// onde estava por engano (é StarsPolaris, não câmeras/LGPD). Controla
// ativação gradual de features por ambiente (staging/produção) via
// fases-config.json na raiz do site. Sem essas duas constantes, GET
// continua funcionando (lê o config), mas POST (alterar uma fase)
// sempre nega — fail closed, não fail open. ---
define('POLARIS_ENV', 'producao'); // ou 'staging', conforme o ambiente real
define('ADMIN_TOKEN', 'COLE_UM_TOKEN_SO_SEU_AQUI'); // não é nenhum token de POLARIS_USERS — é exclusivo do fases.php, header X-Admin-Token

// --- Governed Executor (ponte pros 4 conectores de risco de negócio: bling_erp,
// mercado_pago, zapi_whatsapp, woocommerce) — SEM EFEITO enquanto o kernel de
// governança (repositório separado) não existir neste servidor em
// GE_CLI_PATH (ver polaris.php); a ação 'executar_conector_risco' já checa
// isso e nega de forma clara nesse caso, mesmo com o token abaixo preenchido. ---
define('GOVERNED_EXECUTOR_TOKEN', 'COLE_QUANDO_TIVER');

// --- Bíblia (versículo do dia) ---
define('BIBLE_API_TOKEN', 'COLE_QUANDO_TIVER'); // geralmente funciona sem, é fallback

// --- Google Sheets (conta de serviço, configurar 1x) ---
define('GOOGLE_SERVICE_ACCOUNT_JSON', 'COLE_QUANDO_TIVER'); // JSON inteiro da conta de serviço

// --- Conectores de redes sociais (preencher só quando conectar cada um) ---
define('WHATSAPP_TOKEN', 'COLE_QUANDO_TIVER');
define('WHATSAPP_PHONE_ID', 'COLE_QUANDO_TIVER');
define('WHATSAPP_VERIFY_TOKEN', 'COLE_QUANDO_TIVER');
define('INSTAGRAM_TOKEN', 'COLE_QUANDO_TIVER');
define('INSTAGRAM_BUSINESS_ID', 'COLE_QUANDO_TIVER');
define('TIKTOK_CLIENT_KEY', 'COLE_QUANDO_TIVER');
define('TIKTOK_CLIENT_SECRET', 'COLE_QUANDO_TIVER');
define('TIKTOK_ACCESS_TOKEN', 'COLE_QUANDO_TIVER');
define('YOUTUBE_API_KEY', 'COLE_QUANDO_TIVER');
define('YOUTUBE_OAUTH_TOKEN', 'COLE_QUANDO_TIVER');
define('FACEBOOK_PAGE_TOKEN', 'COLE_QUANDO_TIVER');
define('FACEBOOK_PAGE_ID', 'COLE_QUANDO_TIVER');
define('LINKEDIN_ACCESS_TOKEN', 'COLE_QUANDO_TIVER');
define('LINKEDIN_ORG_ID', 'COLE_QUANDO_TIVER');
define('X_API_KEY', 'COLE_QUANDO_TIVER');
define('X_API_SECRET', 'COLE_QUANDO_TIVER');
define('X_ACCESS_TOKEN', 'COLE_QUANDO_TIVER');
define('X_ACCESS_SECRET', 'COLE_QUANDO_TIVER');

// --- Backup automático ---
define('BACKUP_EMAIL_DESTINO', 'COLE_SEU_EMAIL_AQUI');

// --- Monetização / afiliados ---
define('HOTMART_CLIENT_ID', 'COLE_QUANDO_TIVER');
define('HOTMART_CLIENT_SECRET', 'COLE_QUANDO_TIVER');
define('HOTMART_BASIC_TOKEN', 'COLE_QUANDO_TIVER');
define('EDUZZ_API_KEY', 'COLE_QUANDO_TIVER');
define('KIWIFY_CLIENT_ID', 'COLE_QUANDO_TIVER');
define('KIWIFY_CLIENT_SECRET', 'COLE_QUANDO_TIVER');
define('MONETIZZE_TOKEN', 'COLE_QUANDO_TIVER');

// --- MercadoPago (cobrança real — Checkout Pro) ---
// MERCADOPAGO_ACCESS_TOKEN: painel MercadoPago > Suas integrações > credenciais
// de produção (Access Token, não a Public Key). MERCADOPAGO_WEBHOOK_SECRET:
// mesmo painel > Webhooks > "Chave secreta" — usada só pra confirmar que a
// notificação que chegou é da MercadoPago de verdade, nunca sai daqui.
define('MERCADOPAGO_ACCESS_TOKEN', 'COLE_QUANDO_TIVER');
define('MERCADOPAGO_WEBHOOK_SECRET', 'COLE_QUANDO_TIVER');
// Limite de sanidade do webhook: pagamento aprovado com valor ACIMA disso
// não credita sozinho — fica retido em pagamentos-pendentes-revisao.json
// e vira notificação urgente pro admin, exigindo aprovação manual
// (adicionar_credito_extra). Protege contra bug no link de pagamento
// gerado ou fraude. Sem essa constante definida, o código usa 500.00 como
// padrão — ajuste pro maior valor real que um plano/pacote seu pode custar.
define('MERCADOPAGO_VALOR_MAXIMO_AUTOMATICO', 500.00);
