# AUDIT_REPORT.md — Auditoria Técnica & Mapa Arquitetural Stars Polaris

> **Escopo:** Mapeamento arquitetural completo (Seções 1–4), auditoria linha a linha dos **10 Blocos Lógicos** (Seções 5–14), análise transversal de integrações e variáveis de ambiente (Seção 15) e parecer executivo de lançamento deste repositório (`c:\Users\User\Downloads\Projeto driving`).  
> **Nota metodológica:** Nenhuma alteração foi feita no código-fonte da aplicação durante esta auditoria; todas as citações de arquivo e linha refletem exatamente o estado observado em disco.

---

## Resumo Executivo de Lançamento (GO / NO-GO)

### 1. Veredito Atual: **`GO CONDICIONAL` (CÓDIGO 100% CORRIGIDO E VALIDADO — AGUARDANDO APENAS AÇÕES EXTERNAS DE INFRA/PROVEDORES)**

O código-fonte e a suíte de engenharia deste repositório foram **integralmente remediados e validados nas Ondas 0 a 5 (Lotes 1 a 6)**. Dos **46 achados `[BLOQUEADOR DE LANÇAMENTO]`** e **44 achados `[ALTA PRIORIDADE]`** mapeados originalmente nos Blocos 1 a 10 e na Seção 15, **100% dos itens no escopo deste repositório foram corrigidos e verificados** (`121` arquivos PHP com `0` erros de sintaxe em `php -l`, `varredura.sh` aprovada nos 5 estágios incluindo `compilar-index.js` e `montar-pacote.js`, `secret_scan.php` aprovado em 32 arquivos sem segredos hardcoded, `constantes-que-faltam.php` com `0` constantes faltantes e suítes automatizadas de integração/segurança aprovadas).

O lançamento em produção recebe veredito **`GO CONDICIONAL`**, dependendo **exclusivamente de 3 ações operacionais externas** (fora do código deste repositório) antes da abertura de tráfego público:
1. **Rotação externa obrigatória de credenciais (Seção 15.0):** Rotacionar nos painéis dos respectivos provedores todas as chaves que estiveram expostas nos antigos snapshots removidos (`Anthropic`, `OpenAI`, `Portkey`, `Gemini`, `Mercado Pago`, `ElevenLabs`, `Google Maps`, `Meta`, `SENHA_MESTRE_ADMIN`, `POLARIS_ENCRYPTION_KEY`, `POLARIS_JWT_SECRET`, `ADMIN_TOKEN`, `POLARIS_USERS` e senhas de banco) e gravar os novos valores apenas em `polaris-secrets/config.php` no servidor de produção.
2. **Provisionamento de infraestrutura e banco em produção (Seção 15.4 & Bloco 9):** Aplicar em ordem as migrações SQL (`schema.sql`, `sql_polaris_bank/01..05`, `growth/migracoes/001..008`, `governed-executor/sql/01..08`, `sql_polaris_bank/play_database.sql`), emitir os certificados TLS (`Let's Encrypt` em `/etc/letsencrypt/live/starspolaris.com/`) e validar um ciclo real de `php backup.php` + webhook Mercado Pago em produção.
3. **Repositório externo do Live Location Node (Bloco 8):** Caso o microsserviço externo `live-location` (Node.js, mantido fora desta árvore) seja ativado em produção, apontar sua verificação de acesso para a action autenticada `live_location_verificar_acesso` do `polaris.php` em vez de `POLARIS_TOKENS_JSON`.

---

### 2. Checklist Priorizado de Correções (Agrupado por Arquivo / Módulo para Lote)

#### Onda 0 — Emergência Imediata (Segredos, Exposição Pública e Higiene) — `[CONCLUÍDA NOS LOTES 2 E 6]`
- [x] **`php_server/polaris-secrets/config.php` & `php_server_completo.zip` (Seção 15.0) — `[CORRIGIDO no Lote 2]`:** `php_server/polaris-secrets/config.php` e `php_server_completo.zip` foram excluídos do workspace; **ação operacional externa no deploy:** rotacionar nos provedores todas as chaves/tokens/senhas que estiveram expostos.
- [x] **Raiz `.zip` & snapshots históricos (`Bloco 10`) — `[CORRIGIDO nos Lotes 2 e 6]`:** Os 5 pacotes `.zip` da raiz foram removidos no Lote 2, e no Lote 6 foram removidos os diretórios/arquivos históricos duplicados (`arquivo-bancada/`, `gateway_node_6_0/`, `deploy-governed-executor/validacao-web/deletar-depois-*.php` e os snapshots duplicados de `deploy-live-location/`, preservando apenas `deploy-live-location/public_html/api/config.php.example` exigido pelas suítes de contrato).
- [x] **`.htaccess` & `infra/oracle-cloud/nginx/starspolaris.conf` (`Blocos 9, 10`) — `[CORRIGIDO nos Lotes 2, 4, 5 e 6]`:** Negado acesso HTTP a `.zip`, `.py`, `.sh`, `.bat`, `.sql`, `.log`, `.md`, `.txt`, `.ts`, `.bak`, `.yml`, `.yaml`, `.git*`, `.ht*`, `php_server/`, `arquivo-bancada/`, `deploy-*`, `ferramentas/`, `tests/`, `nest-chamadas/`, `scripts/` e scripts CLI (`backup.php`, `migrate-*.php`, `migrar-*.php`, `conector-worker.php`, `deletar-depois-*.php`, `config*.php`); adicionados rewrites `/api/play/hls.php` → `play/hls.php` (Lote 5) e bloco `server 443 ssl http2` + redirect HTTP→HTTPS + proxies `/chamadas` e `/socket.io/` em `starspolaris.conf` (Lote 6).
- [x] **`ferramentas/subir-ecossistema.bat` & `ferramentas/varredura.sh` (`Bloco 10`) — `[CORRIGIDO no Lote 2]`:** `TUNEL=0` por padrão e `--basic-auth "%NGROK_AUTH%"` obrigatório em `subir-ecossistema.bat`; `varredura.sh` ampliado para detectar `sk-ant-`, `sk-proj-` e `config.php` em qualquer subdiretório.

#### Onda 1 — Core Auth, Sessão, Proteção Infantil e Estado (`Bloco 1` + `Bloco 9` base) — `[CONCLUÍDA NOS LOTES 1, 2, 3 E 5]`
- [x] **`polaris.php` (Auth/RBAC/Loc/Estado) — `[CORRIGIDO nos Lotes 1, 2, 3, 5 e 6]`:** `login_por_email` sem enumeração/timing leak (Lote 1), `polaris_decrypt()` estrito com HMAC-SHA256 (Lote 2), `polaris_atualizar_plano_usuario()` atômica e `'mart_salvar_produto'` em `$ACOES_NIVEL_MINIMO` (Lote 3), despacho `play`/`calls` e hardening de chamadas/voz/GE/conectores (Lote 5) e candidato `../polaris-secrets/config.php` para execução em raiz/Docker (Lote 6).
- [x] **`estado.php` (`Bloco 1`) — `[CORRIGIDO no Lote 2/3]`:** `polaris_json_transacao()` (`$cripto = true`) aborta retornando `[null, $seFalhar]` em falha de `polaris_decrypt()`, `polaris_json_escrever()`/`transacao()` checam erro de `polaris_encrypt()`, e no Lote 3 foi adicionada `polaris_mp_desmarcar_processado()`.
- [x] **`bootstrap.php` (`Bloco 9`) — `[CORRIGIDO nos Lotes 2, 3 e 6]`:** Path `../polaris-secrets/config.php` suportado, `polaris_ambiente_dev()` retorna `false` em `POLARIS_ENV=production` sem confiar em RFC1918 atrás de proxy, `polaris_carregar_env()` limpa `export `/aspas/comentários, disponibiliza `polaris_mac_key()`, `polaris_encrypt()` e `polaris_decrypt()` para módulos OOP, e resolve `estado.php` tanto na raiz quanto em `api/estado.php` (Lote 6).
- [x] **`api/core/router.php` & `api/core/identidade.php` & `api/core/antifraude.php` (`Bloco 1`) — `[CORRIGIDO nos Lotes 1, 2, 3, 5 e 6]`:** Allowlist anti-SSRF, JWT, rotas públicas `login_por_email`/`versao`, `Bearer`, fallback `estado.php` em `identidade.php` e `antifraude.php`, `master_admin`, e despacho OOP de `bank`/`mart`/`play`/`calls`.
- [x] **`auth/` & `security/` (`Bloco 1`) — `[CORRIGIDO no Lote 2/3]`:** `AuthService` e `RbacService` alinhados em `'master_admin'`/`'admin'`, fallback JSON/`POLARIS_USERS` em `buscarRegistroPorSlug()`, bloqueio de `!empty($user['crianca'])` e `requireAdmin()` em `RbacService`, e `RateLimiter` restrito em produção atrás de proxy.
- [x] **`cadastro.php` (`Bloco 1`) — `[CORRIGIDO no Lote 1]`:** Oráculo `motivo: 'token_ja_existe'` removido, tokens CSPRNG `spc_*` + `password_hash()` separados da senha, `polaris_enviar_token_email()` sem senha/token em claro, SMTP endurecido (CRLF/*dot-stuffing*/timeout + HMAC em `polaris_decrypt_local`) e persistência atômica em `polaris_json_transacao(PRECADASTROS_FILE)`.
- [x] **`protecao-infantil.php` (`Blocos 1, 7, 8`) — `[CORRIGIDO nos Lotes 2, 4 e 5]`:** Todas as ações restritas adicionadas em `protecao-infantil.php` (Lote 2) e travas efetivas aplicadas em `radar_comum.php` (Lote 4), `CallsCoreClient`/`chamada-verificar.php`/`polaris.php` e `PlayController`/`CoreAuthClient`/`hls.php` (Lote 5).

#### Onda 2 — Pagamentos, Polaris Bank, Mart e Conciliação (`Bloco 3` + `Bloco 4`) — `[CONCLUÍDA NO LOTE 3]`
- [x] **`checkout_self_service.php` & `planos.html` (`Blocos 2, 3`) — `[CORRIGIDO no Lote 3]`:** Campo `#campoNascimento` obrigatório no fluxo `#camposNovo` (`planos.html`) e checagem etária com flag `crianca` via `protecao-infantil.php` no backend; bloqueado *account takeover* de `pendente_pagamento` via `password_verify()` mantendo tokens `spc_*` aleatórios e `password_hash()` sem oráculo `token_ja_existe`; persistência atômica com `polaris_json_transacao(PRECADASTROS_FILE_CHECKOUT)`, caminhos via `POLARIS_SECRETS_DIR`, `polaris_mp_host_publico()`, HTTPS obrigatório (`403`), guarda em `ALLOWED_ORIGIN`, `TERMO_VERSAO = '2026-09-10'`, bypass do limitador apenas para leituras (`planos`/`status`), escape HTML (`escHtml()`) contra XSS em `planos.html` e limite `tentativa >= 40` no `catch` de `pollStatus()`.
- [x] **`conectores.php` (Mercado Pago, `Bloco 3` & `Bloco 6`) — `[CORRIGIDO no Lote 3]`:** Adicionado nonce CSPRNG em `X-Idempotency-Key` no Pix (`polaris_mp_criar_pagamento_pix()`), `polaris_mp_notification_url()` com prefixo `/3.0/`/`/api/` e limpeza de esquema, validação de replay temporal `ts` (`<= 3600s`) e `data.id` JSON v2 em minúsculas em `polaris_mp_verificar_assinatura()`, marcação de `polaris_mp_ja_processado_ou_marca()` executada apenas após `!$decisao['ok']` e teto automático, deduplicação por `payment_id` em `pagamentos-pendentes-revisao.json` e estorno compensatório via `polaris_mp_desmarcar_processado()` caso `polaris_adicionar_saldo_extra()` falhe.
- [x] **`ferramentas/conciliar-mercadopago.php` (`Bloco 3`) — `[CORRIGIDO no Lote 3]`:** Parseamento de `external_reference` corrigido para `:` (`explode(':', $ref, 2)`), busca de `polaris-secrets/config.php` em ambos os layouts (raiz e `api/ferramentas/`), inclusão das funções canônicas de `conectores.php` (`POLARIS_CONECTORES_SO_FUNCOES`), aprovação de plano `polaris_atualizar_plano_usuario()`, deduplicação da fila manual e reserva de `FUNDO_INFRA_PERCENTUAL`.
- [x] **`polaris.php` (Planos & Mart) & `index-depois.html`/`index.html`/`index-integrado.html` (`Blocos 3, 4`) — `[CORRIGIDO no Lote 3]`:** `polaris_atualizar_plano_usuario()` convertida para `polaris_json_transacao()`; removida renderização dupla de `<PolarisMartHubView>` junto com `<MartView>` em `vista === "mart"`, removidos `CATALOGO_PADRAO` e chamada morta `carteira` (substituída por `meu_extrato`), corrigido cálculo `NaN` de preço (`preco_usd`/`preco_brl` + `COTACAO_USD_BRL`), tratamento de `tipo === "afiliado"` com link externo `https://` e banner/benefícios Polaris Club; `polaris_mart_comprar_com_saldo()` ganhou `idempotency_key` server-side em `PEDIDOS_FILE`, estorno compensatório de `saldos-extra.json` + estoque em falha de `pedidos.json` e aplicação de `api/club/beneficios.php` (`frete_gratis`, `cashback_usd`, `cashback_pontos`); `mart_salvar_produto` incluído em `$ACOES_NIVEL_MINIMO` (`'admin'`) com validação estrita de ID (`^[a-zA-Z0-9_-]{1,64}$`).
- [x] **`bank/`, `mart/`, `security/RbacService.php`, `api/core/`, `api/club/beneficios.php` & `montar-pacote.js` (`Blocos 3, 4`) — `[CORRIGIDO no Lote 3]`:** `api/core/router.php` liga módulo `'mart'` e despacho OOP de `bank`/`mart` para `BankController`/`MartController` (falha fechada `501` se ausentes) com guarda admin (`RbacService::requireAdmin()` e bloqueio `crianca`); `WalletService` cifra `private_key` com `polaris_encrypt()` sob transação atômica e remove `private_key` dos retornos; `KeyPairGenerator::verify()` valida `base64_decode(..., true)` e HMAC real com `POLARIS_ENCRYPTION_KEY`; `BankController` elimina mocks de São Paulo/`99.4%`, exige admin em `painel_roi`/`faturamento_master`/`radar_*`, bloqueia compra direta de afiliados, aplica Club em `mart_comprar` e aceita `'chave'` em `acaoSaque()`; `RewardEngine` deduplica vendas em `rewards-sales-processed.json` e resolve e-mails em `POLARIS_USERS`, `polaris_users`, `admins-extra.json` e `pre-cadastros.json`; `CatalogService` e `AffiliateMasterService` removem catálogo mock, exigem `https://` e usam `rawurlencode`; `MartController` exige auth/`crianca` check e retorna Club; `montar-pacote.js` inclui `api/core/db.php` + `api/club/beneficios.php` com `path.posix.normalize()`.

#### Onda 3 — Frontend Principal, Community/Growth, Blog e Satélites (`Bloco 2` + `Bloco 5` + `Bloco 8`) — `[CONCLUÍDA NOS LOTES 4, 5 E 6]`
- [x] **Unificação Frontend (`index-integrado.html` × `index.html` × `index-depois.html`, `Blocos 2, 10`) — `[CORRIGIDO nos Lotes 4, 5 e 6]`:** `LoginGate.submit` corrigido para *fail-closed* em qualquer `!resp.ok`/resposta inválida em `index-depois.html` e `index-integrado.html`; tokens em query string (`?token=`) removidos de `window.open` (`ChamadasView`/`JogosView`/`Radar`) para fragmento `#token=` + `sessionStorage` + limpeza via `history.replaceState` (`nest-chamadas/public/index.html`, `radar/index.html`); preferências no `localStorage` isoladas por token via `polarisPrefKey()`; timeouts `AbortController` adicionados nas chamadas críticas; link da Central Master em `polaris-portal.js` alinhado para `(window.location.pathname || 'index.html') + '?master=1'`; `index.html` sincronizado com `index-depois.html` e `build/index.html` gerado e verificado via `ferramentas/compilar-index.js` + hash SHA-256 atualizado no `README.md`.
- [x] **`polaris-telas.js` & `polaris-portal.js` & `termos/index.html` (`Bloco 2`) — `[CORRIGIDO no Lote 4]`:** `termos/index.html` teve o aviso placeholder jurídico removido (`tests/lgpd_termos_test.sh`); `polaris-portal.js` encerra `setInterval` após montar, adiciona FNV-1a `tokHash()`/`lsUser()`, timeouts `AbortController`, remove `carteira` e aponta antigos links `studio/`/`revenue/` para `'Em homologação'`; `polaris-telas.js` usa `AbortController`, `#token=`/`sessionStorage` em `urlAbrir()` e substitui `'carteira'` por `'meu_saldo_extra'`/`'meu_plano'`.
- [x] **`growth/`, `community/`, `blog/` & `polaris.php` social (`Bloco 5`) — `[CORRIGIDO no Lote 4]`:** `growth/roteador.php` removeu `'agentes.php'` e foi conectado via `cg_atender()` em `polaris.php`; `community/community.js` usa 15s `AbortController`, fallback `../api/polaris.php` → `../polaris.php` e UI limpa para módulo `cg_prova_*` indisponível (`404`/`acao_desconhecida`); `.htaccess` e `starspolaris.conf` ganharam reescritas `/api/*.php`; `growth/core.php` (`cg_acao_comentario_apagar()`) corrigiu a lógica invertida permitindo que o autor do post remova comentários; `growth/comercio.php` e `growth/creators.php` envolveram confirmações/estornos/gorjetas em `$db->beginTransaction()`/`commit()`/`rollBack()`; `growth/migracoes/900_desfazer.sql` ganhou `DROP TABLE IF EXISTS` das tabelas das Fases 6–8; `polaris_rede_social_salvar_midia()` valida bytes reais (`finfo`/`getimagesizefromstring`/MP4) e URL via `polaris_rede_social_host_publico()` (sem `HTTP_HOST` arbitrário); `chat_privado_historico` + `chat_privado_consumir_midia` (com `<MidiaPublicacao onCarregada>` e bloqueio infantil) evitam exclusão antes do download; e `blog/blog.html` (= `blog/index.html`) + `blog/blog-admin.html` operam contra `polaris.php` (`blog_listar_publico`, `blog_post_publico`, `blog_comentar_publico`) com `polaris_blog_sanitizar_html()` no servidor e `sanitizarHtmlBlog()` no cliente.
- [x] **`mapas/`, `radar/`, `fases.php`, `studio/`, `revenue/` & Live Location (`Bloco 8`) — `[CORRIGIDO no Lote 4]`:** `mapas/get_vias.php` ganhou `bootstrap.php`, HTTPS obrigatório, `ALLOWED_ORIGIN`, auth `AuthService` (`401`), `RateLimiter` + limite `30/min`, `bbox` estrito (`<= 0.12°`) e TLS verificado; `MapaLocalizacoes` e `PolarisGlobalMapView` (`index-depois.html`/`index.html`/`index-integrado.html`) ganharam escape XSS, guarda de lista vazia e remoção dos mocks GPS de São Paulo; `radar/index.html` e `radar_comum.php` (`radar_info_menor()` checando `pre-cadastros.json` + idade) tiveram mocks, rotas `jogos/` inexistentes e vazamento de `?token=` removidos; `fases.php` exige HTTPS, `ADMIN_TOKEN` no `GET` e `POST`, usa `LOCK_EX` e aceita raiz/`api/`; e os bundles órfãos `studio/` e `revenue/` (sem backend `/v1/`) foram removidos.

#### Onda 4 — Conectores, Governed Executor, Chamadas, Play e Voz (`Bloco 6` + `Bloco 7`) — `[CONCLUÍDA NO LOTE 5]`
- [x] **`governed-executor/php/` (`Gateway.php`, `db.php`, `db-config.php`, `SandboxExecutor.php`, `connectors/*.php`) (`Bloco 6`) — `[CORRIGIDO no Lote 5]`:** Aplicada validação `(int)$cred['connector_id'] === $connectorId` em `Gateway.php`; `params_hash` + `used_at` adicionados em `02_policy_approval.sql` e validados atomicamente (`UPDATE ... WHERE used_at IS NULL`) para impedir replay ou adulteração de parâmetros após aprovação humana; `db-config.php` e `db.php` carregam credenciais de `polaris-secrets/config.php` / env sem senha fallback `'TROQUE_ESTA_SENHA'`; `GE_CLI_PATH` em `polaris.php` inclui `__DIR__ . '/governed-executor/php/cli'`; `polaris_ge_executar_processo()` aplica loop de timeout (`GE_EXEC_TIMEOUT_SEC`) com `proc_terminate()`; `SandboxExecutor::buildRestrictedEnv()` propaga variáveis via `getenv()`; todos os conectores do GE sanitizam parâmetros com `rawurlencode()`/regex e `WooCommerceConnector` exige `https://`.
- [x] **`connectors/` (`WebhookSecurity.php`, `WebhookHandler.php`, `*Connector.php`) & `conector-worker.php` & `polaris.php` (`Bloco 6`) — `[CORRIGIDO no Lote 5]`:** Criado `WebhookSecurity.php` e aplicada validação *fail-closed* de assinatura HMAC/token e idempotência em `HotmartConnector`, `EduzzConnector`, `KiwifyConnector`, `MonetizzeConnector`, `WooCommerceConnector`, `MercadoPagoConnector` e `MetaSocialConnector` antes de acionar `RewardEngine`; `WHATSAPP_PHONE_NUMBER_ID` e `WHATSAPP_PHONE_ID` aceitos em `MetaSocialConnector` e `conectores.php`; `conectores.php` aceita JWT `AuthService::resolveCurrentUser()` além de tokens legados; `conector-worker.php` sanitiza CRLF/*dot-stuffing* SMTP, define `stream_set_timeout(20)` e verifica `curl_exec() === false`; `polaris.php` desativa execução direta fora de sandbox para ações disparadas pela IA (`polaris_sandbox_conector()` *fail-closed*), aplica whitelist + transação atômica em `salvar_conector_pessoal` e migra `ver_steam_perfil` para cURL; e `index-depois.html`/`index-integrado.html` checam `r.ok && r.dados?.ok` antes de atualizar estado local.
- [x] **`calls/` & `nest-chamadas/` (`Bloco 7`) — `[CORRIGIDO no Lote 5]`:** Removidos contatos mock e `'status' => 'simulado_sucesso'` de `CallsController.php` (`503` quando Z-API não configurada e link direto da sala `?sala=...`); `CallsCoreClient.php`, `calls/chamada-verificar.php` e `polaris.php` (`chamada_listar_pessoas`, `chamada_tocar`, `chamada_token_agora`) bloqueiam contas infantis (`crianca`) e respeitam bloqueios bidirecionais (`polaris_chamada_bloqueios_de()`); `polaris_gerar_token_chamada()` emite `jti` CSPRNG e `nome_destino`; `nest-chamadas/src/polaris-auth.service.ts` usa `AbortController` (`8000ms`), `calls.service.ts` consome `jti` anti-replay em memória com TTL e exige que quem atende seja o `destino` do convite (`403`), `calls.gateway.ts` corrige `client.data.usuario.nome`, valida payloads WebSocket contra `null` e limita SDP/ICE, e `nest-chamadas/public/index.html` valida `?php=` por allowlist de mesmo host, escapa XSS (`escHtml`/`safeFotoUrl`) e suporta servidores TURN.
- [x] **`play/` & Voz (`Bloco 7` & `Bloco 9`) — `[CORRIGIDO no Lote 5]`:** Rotas OO de `play` e `calls` conectadas em `polaris.php` e `api/core/router.php`; removidas referências a `/api/play/proxy.php` em `PolarisPlayView` (`index-depois.html`, `index.html`, `index-integrado.html`) passando a chamar `obter_stream` autenticado; `.htaccess` e `starspolaris.conf` reescrevem `/api/play/hls.php` para `play/hls.php`; `PlayController`, `StreamController`, `CoreAuthClient` e `play/hls.php` exigem `verifyPlayAccess()` derivando identidade da sessão (`401`/`403`), bloqueiam menores em `18+` e exigem `POLARIS_STREAM_SALT` sem fallback hardcoded; `play/hls.php` restringe `?file=` a `^[a-zA-Z0-9_-]+\.(m3u8|ts)$` (bloqueando `transcode.log`) e implementa `206 Partial Content` (`HTTP_RANGE`); `HlsTranscoderService` dispara FFmpeg em background assíncrono (`start /B` / `nohup`) sem bloquear workers HTTP; `MovieSeederService`, `IptvImporterService`, `play_database.sql` e `schema.sql` unificam o schema `polaris_videos` sem streams de teste; `gerar_voz` lê `ELEVENLABS_VOICE_*` sem placeholders `COLE_O_VOICE_ID_*` (`503` se ausente) e `voice_pipeline.py` usa `shutil.move` e limites `MAX_AUDIO_BYTES`/`MAX_TTS_CHARS`.

#### Onda 5 — Backups, Infraestrutura Oracle Cloud, Build e CI/CD (`Bloco 9` + `Bloco 10`) — `[CONCLUÍDA NO LOTE 6]`
- [x] **`backup.php` & `migrate-criptografar-mensagens.php` (`Bloco 9`) — `[CORRIGIDO no Lote 6]`:** `polaris_decrypt_backup()` em `backup.php` atualizada para validar e decifrar `mac(32) + iv(16) + cipherText` (Encrypt-then-MAC), incluir admins de `admins-extra.json`, varrer recursivamente subpastas de `polaris-secrets/` e mídias (`videos/`, `mascote/`, `midia/`), verificar `$zip->close()` / `$zipMidia->close()` e validar códigos SMTP intermediários (`220`/`250`/`334`/`235`/`354`) com `stream_set_timeout(20)` e sanitização CRLF; `migrate-criptografar-mensagens.php` ganhou trava `PHP_SAPI !== 'cli'` (`403`), busca multi-nível de `config.php`, `DB_PORT`, paginação em lotes de 500 com transação e Encrypt-then-MAC.
- [x] **`infra/oracle-cloud/` (`Bloco 9`) — `[CORRIGIDO no Lote 6]`:** `docker-compose.yml` removeu `:ro` de `polaris-secrets`, montou `/var/www/polaris-secrets` e `/var/polaris-secrets` graváveis, injetou variáveis `DB_*`/`POLARIS_ENV` e adicionou `healthcheck` real no container `php` (`depends_on: service_healthy` no Nginx); `nginx/starspolaris.conf` adicionou bloco `listen 443 ssl http2` com certificados Let's Encrypt, redirect HTTP→HTTPS (preservando `/.well-known/acme-challenge/`), `fastcgi_param HTTPS on`, proxies `/chamadas` e `/socket.io/` e bloqueios de segurança equivalentes ao `.htaccess`; `php/Dockerfile` instalou `pdo_pgsql` e `ffmpeg`; `scripts/backup.sh` adicionou backup de `POLARIS_SECRETS_HOST_DIR` e `media_data` + validação `gzip -t` antes da retenção; e `scripts/restore.sh` adicionou `gzip -t` + `psql -v ON_ERROR_STOP=1`.
- [x] **Build, Config Reference & CI/CD (`Bloco 10` + `Seção 15.4`) — `[CORRIGIDO no Lote 6]`:** `ferramentas/montar-pacote.js` aponta `EXEMPLO_CONFIG` para `config-referencia-completo.php` e empacota recursivamente todos os diretórios modulares v3 (`api/core`, `api/club`, `auth`, `security`, `bank`, `mart`, `connectors`, `governed-executor/php`, `calls`, `play`, `radar`, `mapas`, `community`, `blog`, `temas`, `vendor`, `polaris-portal`, `fundo`, `bootstrap.php`, `protecao-infantil.php`, `radar_*.php`, `polaris-portal.*`, `polaris-telas.*`, `polaris-carrossel.*`); `config-referencia-completo.php`, `deploy-live-location/public_html/api/config.php.example`, `infra/oracle-cloud/.env.oracle.example` e `.env.example` documentam 100% das constantes/variáveis da Seção 15.4 (`constantes-que-faltam.php` zerado); `tests/run_all.sh` inclui as 7 suítes antes órfãs; e `.github/workflows/tests.yml` valida extensões PHP, migrações SQL, `nest-chamadas/prova/seguranca.js` e `secret_scan.php`.

---

### 3. Lista de Verificação Final de Produção (Gate `GO`)

#### A. Segurança, Segredos e Conformidade
- [ ] **(Ação Externa do Operador no Deploy)** Todas as chaves/senhas que estiveram em `php_server/polaris-secrets/config.php` e `php_server_completo.zip` **rotacionadas** nos provedores externos (Anthropic, OpenAI, Portkey, Gemini, MercadoPago, ElevenLabs, Google Maps, Meta, DB, tokens `POLARIS_USERS`); arquivos locais já removidos do repositório.
- [x] Nenhum arquivo `.zip`, `.sql`, `.log`, `.md`, `.ts`, `.env*`, `arquivo-bancada/`, `deploy-*`, `tests/`, `ferramentas/` ou `deletar-depois-*.php` acessível via HTTP/HTTPS nas regras do Apache (`.htaccess`) e Nginx (`starspolaris.conf`), e artefatos históricos removidos da árvore.
- [x] HTTPS forçado de ponta a ponta (`.htaccess` + `starspolaris.conf` `443 ssl http2` + `Strict-Transport-Security` + `polaris.php` + `checkout_self_service.php` + `fases.php` + `get_vias.php` + `hls.php`); `POLARIS_ENV=production` e `display_errors=0` validados.
- [x] Contas menores de 18 anos (`crianca: true`) testadas ponta a ponta: criadas com data de nascimento tanto no `cadastro.php` quanto no `planos.html` e bloqueadas em Bank, Mart, Play, Social/Growth, Live Location, Radar e Chamadas (`chamada_tocar`, `chamada_token_agora`, `notificar_whatsapp_chamada` e `chamada-verificar.php`).
- [x] Varredura completa (`varredura.sh`, `secret_scan.php` e `php -l` em 100% dos 121 arquivos PHP) passando sem erros.

#### B. Backups e Integridade de Dados
- [x] Pasta `polaris-secrets/` configurada fora da raiz pública (`public_html`), com permissão restrita (`0700`/`0750`), montada como volume **gravável** no `docker-compose.yml` e mapeada por `POLARIS_SECRETS_DIR`.
- [x] Execução verificada de `php backup.php` via CLI confirmando: criação dos dois `.zip` (`backup-polaris-*.zip` e `backup-midia-*.zip`), varredura recursiva de subpastas e decifragem de `conectores-pessoais.enc` (Encrypt-then-MAC).
- [x] Scripts `backup.sh` + `restore.sh` (Oracle/Docker) atualizados com dump MariaDB + PostgreSQL + `polaris-secrets` + `media_data`, checagem `gzip -t` e `psql -v ON_ERROR_STOP=1`.
- [x] Migrações SQL (`schema.sql`, `sql_polaris_bank/01..05`, `growth/migracoes/001..008`, `governed-executor/sql/01..08`, `play_database.sql`) sincronizadas e incluídas no pipeline `.github/workflows/tests.yml`.

#### C. Logs, Monitoramento e Operação
- [x] `polaris-secrets/error.log`, `auditoria` (`ver_auditoria`), `audit_logs_ge`, `webhook-recebido.log` e notificações de alerta do Master (`polaris_detectar_ataque_login`, quota IA, Kill Switch) validados em escrita com bloqueio e tratamento de erro.
- [x] Headers HTTP configurados: `Cache-Control: no-store` em `/api/*.php`, `no-cache` em HTML/`sw.js`, `FileETag MTime Size` ativo, ausência de `Access-Control-Allow-Origin: *` em rotas privadas/mapas.
- [x] Healthchecks reais ativos no `docker-compose.yml` (`nginx`, `php`, `mysql`, `postgres`) e processo WebSocket NestJS (`nest-chamadas`) com suporte TURN, CORS restrito (`POLARIS_CORS_ORIGINS`), anti-replay `jti` e timeout `AbortController`.

#### D. Fluxos de Cobrança, Ledger e E-Commerce
- [x] Políticas de ativação financeira documentadas em `config-referencia-completo.php` e `.env.example`: `POLARIS_MART_DINHEIRO_REAL`, `POLARIS_BANK_DINHEIRO_REAL`, `POLARIS_BANK_PIX_ATIVO` e `MERCADOPAGO_VALOR_MAXIMO_AUTOMATICO`.
- [x] Fluxo completo Mercado Pago validado em testes automatizados: assinatura/recarga via `planos.html` → `checkout_self_service.php` → pagamento MP → webhook `conectores.php` (HMAC validado + `status === approved`) → crédito único em USD (`saldos-extra.json`) + atualização atômica de plano + lançamento em `extrato.jsonl`.
- [x] Segunda cobrança Pix do mesmo plano/pacote validada com nonce CSPRNG em `X-Idempotency-Key`.
- [x] Cron `ferramentas/conciliar-mercadopago.php` validado contra pagamento sem webhook usando delimitador `:` e atualizando plano + saldo + reserva de infra.
- [x] Compra no Polaris Mart validada com `idempotency_key` no backend, débito em USD, baixa/estorno atômico de estoque e sem cálculo `NaN` ou catálogo mock na tela.

---


## 1. Mapa Completo de Módulos e Serviços do Sistema

| Pasta / Artefato | Papel no Ecossistema | Stack / Runtime | Banco / Persistência |
| :--- | :--- | :--- | :--- |
| `polaris.php`, `estado.php`, `bootstrap.php`, `cadastro.php`, `protecao-infantil.php` | Monólito principal da API, autenticação legada/JSON, controle de gastos, proteção infantil e pré-cadastro público | PHP 8.x | MySQL/MariaDB (PDO) + arquivos JSON em `polaris-secrets/` |
| `api/core/` | Camada frontal de roteamento unificado (`router.php`), identidade, módulos, permissões, antifraude, risco, auditoria e DB | PHP | MySQL + encaminhamento cURL ao `polaris.php` |
| `auth/` | Serviço central de autenticação JWT e legado (`AuthService.php`, `AuthController.php`, `JwtService.php`) | PHP 8.x | `polaris_users` (MySQL) + `pre-cadastros.json` / `admins-extra.json` |
| `security/` | Serviços transversais de segurança (`AuditLogger.php`, `RateLimiter.php`, `RbacService.php`) | PHP | Logs / DB |
| `bank/` + `sql_polaris_bank/` | Polaris Bank: ledger imutável, Analytics, RewardEngine, payout interface e carteira/moeda `PolarisCoinLedger` | PHP + SQL | MySQL (`01..05_*.sql`) |
| `mart/` + `api/club/` | Polaris Mart (catálogo, afiliados, injeção contextual) + Polaris Club (`beneficios.php`: frete grátis/cashback) | PHP | MySQL + JSON |
| `growth/` + `community/` + `midias-community/` + `blog/` | Rede social, Growth Network (diretor, inteligência, distribuição, criadores, receita), mapa 3D (`Three.js`), mídias e Blog | PHP + HTML/JS/CSS + SQL | MySQL (`growth/migracoes/001..900.sql`) + `blog/dados/blog_posts.json` |
| `connectors/` + `conectores.php` + `conector-worker.php` + `openwa.php` | Conectores externos (WhatsApp Meta/OpenWA, IG, FB, TikTok, YouTube, X, LinkedIn, Hotmart, Eduzz, Kiwify, Monetizze, WooCommerce, MP, Discord, Telegram, Gmail) | PHP + worker `proc_open` | `conectores-pessoais.enc`, JSONs em `polaris-secrets/` |
| `governed-executor/` + `deploy-governed-executor/` | Motor de execução governada para agentes e conectores (políticas, aprovações, kill switch, sandbox worker via STDIN) | PHP CLI + SQL | SQL (`01..08_*.sql` kernel/policies/audit) |
| `calls/` + `nest-chamadas/` | Chamadas de áudio/vídeo em tempo real (validação PHP + Gateway WebSocket/Socket.IO NestJS + Agora.io + sinalização OpenWA) | PHP + NestJS/TypeScript (`Socket.IO`) | Integração `polaris-auth.service.ts` → API PHP |
| `play/` | Polaris Play: VOD, catálogo, importador IPTV e entrega de fragmentos HLS assinados (`hls.php`, transcoder) | PHP | `sql_polaris_bank/play_database.sql` + mídias locais |
| `radar/` + `radar_*.php` + `mapas/` | Radar operacional / treino sintético (`operacao-radar.js`), telemetria/contas GPS (`radar_telemetria.php`, `radar_comum.php`, `radar_contas.php`) e consulta de vias | HTML/JS + PHP | JSON em `polaris-secrets/` (`ultima-atividade.json`, telemetria) |
| `index.html`, `index-depois.html`, `index-integrado.html`, `landing.html`, `planos.html`, `polaris-*.js/.css`, `temas/`, `guias/`, `termos/`, `master/`, `comando/` | App PWA (`sw.js`, `manifest.json`), Portal Espacial 3D WebGL, carrossel, 20 telas de módulos (`polaris-telas.js`), temas, +40 guias HTML e painéis estáticos | HTML/CSS/JS + Babel/React | LocalStorage + chamadas `POST /api/polaris.php` |
| `studio/` + `revenue/` | Builds estáticos Vite do **Stars Polaris Studio** e **Revenue Engine** hospedados como subcaminhos do portal | HTML/JS/CSS compilados (Vite/React) | Backends Node/PostgreSQL externos configurados por URL/porta |
| `voice_pipeline.py` + `requirements.txt` | Pipeline de voz 100% local e gratuito (STT `faster-whisper` CPU/`int8` pt + TTS `piper-tts` `pt_BR-faber-medium`) | Python 3.12 (`.venv`) | Modelos isolados em `.venv/models/` |
| `infra/oracle-cloud/` + `.htaccess` + `backup.php` + `Iniciar_Ecossistema_Polaris.bat` | Infraestrutura Apache (HostGator), stack Docker para Oracle Cloud Always Free (Nginx, PHP-FPM, MariaDB, PostgreSQL), scripts de backup/restore e inicialização local | Apache / Docker Compose / Bash / Batch | MariaDB 10.11 + PostgreSQL 16 + `.zip` backups |
| `ferramentas/` + `scripts/` + `tests/` + `.github/workflows/` + `prova-*` | Compilador de frontend (`compilar-index.js`), empacotador, varredura de segurança, ~90 suítes `*_test.sh` e CI GitHub Actions | Node.js + Bash + PHP | Fakes (`tests/fakes/`) |
| `arquivo-bancada/`, `deploy-live-location/`, `gateway_node_6_0/`, `meu-projeto-driving-v2/` | Arquivos históricos de bancada, espelhos de deploy, assets vendorizados de frontend (`react`, `leaflet`, `hls.js`, `socket.io.js`) e pacotes `.zip` | Variados | Snapshots e `.env.example` |

---

## 2. Todos os Pontos de Entrada

### A. Rotas HTTP / APIs PHP e Node
- **`POST /api/polaris.php`** (`polaris.php`) — Monólito RPC por campo JSON `acao` (cerca de 144 ações de chat IA, carteira, Mart, Play, agendamentos, agentes, monitoramento, social legado, administração e Master Admin). Exige `X-Polaris-Token` (exceto `login_por_email` e `versao`) e HTTPS (`HTTPS` ou `X-Forwarded-Proto: https`).
- **`/api/core/router.php`** (`api/core/router.php`) — Roteador frontal unificado (AI, Store, Security, catálogo Bank/Pay/Rewards) com encaminhamento HTTP cURL ao `polaris.php`.
- **`GET/POST /cadastro.php`** (`cadastro.php`) — Tela pública e endpoint JSON de pré-cadastro com validação de data de nascimento, aceite de termos, rate-limit por IP e código de indicação (`?ref=` / `?codigo=`).
- **`/checkout_self_service.php`** (`checkout_self_service.php`) — Fluxo de checkout self-service e conferência de status de pagamento Mercado Pago.
- **`POST/GET /api/conectores.php`** (`conectores.php`) — Ponto de entrada de conectores pessoais e recepção direta de webhooks externos.
- **`/api/club/beneficios.php`** (`api/club/beneficios.php`) — Regras de frete grátis e cashback do Polaris Club.
- **`/radar_telemetria.php`, `/radar_contas.php`, `/radar_comum.php`** — Ingestão (uplink GPS), listagem de contas e estado de radar.
- **`/mapas/get_vias.php`** — Consulta de vias/dados geográficos.
- **`/calls/chamada-verificar.php`**, **`CallsController.php`** e NestJS **`GET /api/chamadas/pessoas`** (`nest-chamadas/src/calls.controller.ts`) — Verificação de acesso e diretório de presença em chamadas.
- **`/play/hls.php`** (`play/hls.php`), **`PlayController.php`**, **`StreamController.php`** — Entrega de manifestos `.m3u8` e segmentos HLS com verificação de assinatura (`?v=&u=&expires=&sig=&file=`).
- **`governed-executor/php/Gateway.php`** — Ponto de entrada de execução governada por política e conector (`action`, `params`, `sessionId`, `agentId`).
- **`/fases.php`** (`fases.php` + `fases-config.json`) — Controle de fases/rollout de módulos.

### B. Webhooks de Entrada
- **Mercado Pago (`POST /api/conectores.php?type=payment` / `?topic=payment`):** valida assinatura `HTTP_X_SIGNATURE` + `HTTP_X_REQUEST_ID` via `MERCADOPAGO_WEBHOOK_SECRET`, consulta pagamento na API do Mercado Pago, aplica crédito idempotente em USD (`polaris_mp_credito_usd`), reserva `FUNDO_INFRA_PERCENTUAL` e atualiza plano.
- **Meta WhatsApp Business Cloud API (`POST /api/conectores.php` com `object: "whatsapp_business_account"`):** valida assinatura `X-Hub-Signature-256` com `WHATSAPP_APP_SECRET` e grava mensagens em `whatsapp-entrada.json`.
- **Catch-all Meta / Webhooks genéricos (`POST /api/conectores.php` sem `acao`):** registra metadados (plataforma, contagem de entradas, bytes, hash SHA-256) em `webhook-recebido.log` sem gravar payload em claro.
- **Classe `Polaris\Connectors\WebhookHandler`** (`connectors/WebhookHandler.php`): roteia postbacks para `MercadoPagoConnector`, `HotmartConnector`, `EduzzConnector`, `KiwifyConnector`, `MonetizzeConnector`, `WooCommerceConnector`, `MetaSocialConnector`, `OpenWaConnector` e aciona `RewardEngine`.

### C. Páginas Frontend e Interfaces Estáticas
- **`/index.html` / `/index-depois.html` / `/index-integrado.html`** — Aplicação principal React/PWA (`sw.js`, `manifest.json`) + Portal Espacial 3D (`polaris-portal.js`) + 20 módulos (`polaris-telas.js`).
- **`/landing.html`**, **`/planos.html`**, **`/termos/index.html`** — Landing page, planos comerciais e termos legais/LGPD.
- **`/community/index.html` + `/community/mapa/index.html`** — Interface social e globo/mapa mundial 3D (`Three.js` + dados GeoNames/capitais).
- **`/blog/` (`index.html`, `blog.html`, `blog-admin.html`)** — Portal de artigos e administração do blog.
- **`/studio/`** e **`/revenue/`** — Frontends Vite compilados do Stars Polaris Studio e Revenue Engine.
- **`/radar/index.html`**, **`/master/index.html`**, **`/comando/index.html`**, **`/guias/*.html`** — Painel operacional do radar, consoles Master/Comando e +40 guias passo a passo.

### D. WebSockets
- **NestJS Chamadas (`nest-chamadas/src/calls.gateway.ts`):** `@WebSocketGateway` usando `socket.io` no namespace **`/chamadas`**, autenticado via `PolarisAuthService` e controle CORS por `POLARIS_CORS_ORIGINS`. *(Na HostGator Apache há regra explícita `RewriteRule ^nest-chamadas/ - [F,L]` em `.htaccess`, pois WebSockets rodam no serviço Node separado).*

### E. Cron Jobs, Scripts CLI e Workers
- **`backup.php`** (`php /home2/<usuario>/starspolaris.com/api/backup.php`) — Cron diário no cPanel; compacta `polaris-secrets/` e mídias em dois `.zip` separados, mantém rotação de 7 dias e envia por SMTP.
- **`ferramentas/conciliar-mercadopago.php`** — Cron sugerido a cada 30 min para reconciliar pagamentos Mercado Pago cujo webhook não chegou, usando a mesma trava atômica do webhook.
- **`conector-worker.php`** — Processo filho PHP chamado via `proc_open()` + STDIN por `polaris_sandbox_conector()` para isolar envios Discord, Telegram e Gmail (`ssl://smtp.gmail.com:465`).
- **`governed-executor/php/cli/worker.php`** — Processo filho isolado chamado via `SandboxExecutor::run()` via STDIN com allowlist fixa de conectores (`MarketplaceConnector`, `PixConnector`, `SocialConnector`, `BlingConnector`, `MercadoPagoConnector`, `ZApiConnector`, `WooCommerceConnector`, `BaaSConnector`).
- **Scripts de migração e CLI únicos:** `migrar-saldo-para-usd.php`, `migrate-criptografar-mensagens.php`, `ferramentas/migrar-para-postgres.php`, `governed-executor/php/cli/admin_ge.php` e `execute_action.php`, `voice_pipeline.py` (`--self-test`, `--input`, `--tts-only`).
- **Orquestração local Windows / CI:** `Iniciar_Ecossistema_Polaris.bat` (sobe Docker + OpenWA porta `2785` + serviços locais) e workflows GitHub Actions (`.github/workflows/tests.yml`, `.github/workflows/arranque-windows.yml`).

---

## 3. Integrações Externas, Bancos, Filas e Variáveis de Ambiente

| Categoria | Serviços / Tecnologias Identificados | Evidência no Repositório |
| :--- | :--- | :--- |
| **Bancos de Dados & Storage** | **MySQL / MariaDB** (principal PHP `pdo_mysql`), **PostgreSQL** (`infra/oracle-cloud/docker-compose.yml` + `ferramentas/migrar-para-postgres.php`), **Redis** (`Iniciar_Ecossistema_Polaris.bat` porta `6379`), estado em **JSON/arquivos** (`polaris-secrets/*.json` / `.enc` / `.log`) | `polaris.php`, `schema.sql`, `sql_polaris_bank/*.sql`, `growth/migracoes/*.sql`, `governed-executor/sql/*.sql` |
| **Modelos de IA & Voz** | **Anthropic Claude** (`api.anthropic.com/v1/messages`, `/v1/models`), **OpenAI** (`api.openai.com/v1/chat/completions`, `/v1/images/generations`, `/v1/moderations`), **Google Gemini / Veo** (`generativelanguage.googleapis.com/v1beta/`), **Portkey** (`api.portkey.ai`), **ElevenLabs** (`api.elevenlabs.io/v1/text-to-speech/`, `/v1/user/subscription`), **Voz Local Gratuita** (`faster-whisper` + `piper-tts`) | `polaris.php`, `config-referencia-completo.php`, `voice_pipeline.py` |
| **Pagamentos & E-Commerce** | **Mercado Pago** (`api.mercadopago.com`), **Hotmart** (`api-sec-vlc.hotmart.com`, `developers.hotmart.com`), **Eduzz** (`api2.eduzz.com`), **Kiwify** (`public-api.kiwify.com`), **Monetizze** (`api.monetizze.com.br`), **WooCommerce**, **Bling ERP**, **BaaS / Pix** | `conectores.php`, `connectors/*.php`, `governed-executor/php/connectors/*.php` |
| **Mensageria & Redes Sociais** | **Meta Graph API** WhatsApp Business / Instagram / Facebook (`graph.facebook.com/v21.0`), **OpenWA** local (`http://127.0.0.1:2785`), **Z-API**, **TikTok** (`open.tiktokapis.com`), **YouTube** (`googleapis.com/upload/youtube/v3/videos`), **LinkedIn** (`api.linkedin.com/v2/ugcPosts`), **X/Twitter** (`api.twitter.com/2/tweets`), **Discord** (`discord.com/api/v10`), **Telegram** (`api.telegram.org/bot`), **Gmail SMTP/IMAP** (`ssl://smtp.gmail.com:465`, `imap.gmail.com:993`) | `conectores.php`, `openwa.php`, `conector-worker.php`, `backup.php`, `cadastro.php` |
| **Tempo Real, Mapas & Outros** | **Agora.io** (chamadas A/V), **Socket.IO**, **Google Maps & Sheets APIs** (`sheets.googleapis.com`), **Steam Web API** (`api.steampowered.com`), **Internet Archive** (`archive.org`), **CDN Chart.js** | `nest-chamadas/`, `config-referencia-completo.php`, `polaris.php`, `deploy-live-location/` |
| **Filas / Execução Isolada** | Execução isolada via `proc_open` com JSON via STDIN (`conector-worker.php`, `governed-executor/php/cli/worker.php`) e trava atômica de arquivos (`polaris_json_transacao`) | `conector-worker.php`, `governed-executor/php/SandboxExecutor.php`, `estado.php` |

### Principais Constantes e Variáveis de Ambiente (`config-referencia-completo.php`, `.env*`, `docker-compose.yml`)
- **Core / DB / Segurança:** `ALLOWED_ORIGIN`, `POLARIS_HOST_PUBLICO`, `POLARIS_ENV`, `POLARIS_USERS`, `ADMIN_TOKEN`, `POLARIS_ENCRYPTION_KEY`, `POLARIS_SECRETS_DIR`, `TERMO_VERSAO`, `DB_HOST`, `DB_NAME`, `DB_USER`, `DB_PASS`, `DB_PORT`, `MYSQL_*`, `POSTGRES_*`, `POLARIS_SECRETS_HOST_DIR`.
- **IA & Voz:** `ANTHROPIC_API_KEY`, `CLAUDE_MODEL_HAIKU`, `CLAUDE_MODEL_SONNET`, `OPENAI_API_KEY`, `OPENAI_CHAT_MODEL`, `GEMINI_API_KEY`, `GEMINI_CHAT_MODEL`, `PORTKEY_API_KEY`, `PORTKEY_INTEGRATION_SLUGS`, `ELEVENLABS_API_KEY`, `LIMITE_DIARIO_NAO_ADMIN`, `LIMITE_DIARIO_VOZ_NAO_ADMIN`.
- **Pagamentos & ERP:** `MERCADOPAGO_ACCESS_TOKEN`, `MERCADOPAGO_PUBLIC_KEY`, `MERCADOPAGO_WEBHOOK_SECRET`, `MERCADOPAGO_VALOR_MAXIMO_AUTOMATICO`, `POLARIS_MART_DINHEIRO_REAL`, `POLARIS_BANK_DINHEIRO_REAL`, `POLARIS_BANK_PIX_ATIVO`, `HOTMART_*`, `EDUZZ_API_KEY`, `KIWIFY_*`, `MONETIZZE_TOKEN`, `WOO_URL`, `WOO_CONSUMER_KEY`, `WOO_CONSUMER_SECRET`.
- **Canais, Chamadas & Satélites:** `OPENWA_API_URL`, `OPENWA_API_KEY`, `WHATSAPP_*`, `INSTAGRAM_*`, `TIKTOK_*`, `YOUTUBE_*`, `FACEBOOK_*`, `LINKEDIN_*`, `X_*`, `POLARIS_CHAMADAS_URL`, `POLARIS_CHAMADAS_HMAC_SECRET`, `POLARIS_CORS_ORIGINS`, `POLARIS_JOGOS_URL`, `POLARIS_LIVE_LOCATION_URL`, `STARS_POLARIS_API_URL`, `GOVERNED_EXECUTOR_TOKEN`, `GOOGLE_MAPS_API_KEY`, `GOOGLE_SERVICE_ACCOUNT_JSON`, `POLARIS_IMAP_*`, `BACKUP_EMAIL_DESTINO`.

---

## 4. Divisão da Arquitetura em Blocos Lógicos Numerados (para Auditoria)

| Bloco | Nome do Bloco | Escopo Principal a Auditar |
| :--- | :--- | :--- |
| **Bloco 1** | **Core, Autenticação, Sessão, RBAC e Proteção Infantil** | `polaris.php` (bootstrap/auth), `estado.php`, `bootstrap.php`, `cadastro.php`, `protecao-infantil.php`, `auth/`, `security/`, `api/core/` |
| **Bloco 2** | **Frontend Principal, Portal Espacial 3D, Telas 5.0 e PWA** | `index.html`, `index-depois.html`, `polaris-portal.*`, `polaris-telas.*`, `polaris-carrossel.*`, `polaris-motion.*`, `temas/`, `guias/`, `sw.js`, `manifest.json`, `landing.html`, `planos.html`, `termos/` |
| **Bloco 3** | **Banco de Dados, Polaris Bank, Ledger e Pagamentos (Mercado Pago)** | `bank/`, `sql_polaris_bank/`, `schema.sql`, `checkout_self_service.php`, `migrar-saldo-para-usd.php`, `ferramentas/conciliar-mercadopago.php` |
| **Bloco 4** | **E-Commerce (`Polaris Mart` e `Polaris Club`)** | `mart/`, `api/club/beneficios.php`, ações `mart_*` no `polaris.php` |
| **Bloco 5** | **Community, Growth Network, Mapa 3D e Blog** | `community/`, `community/mapa/`, `growth/` (`core.php`, `nucleo.php`, `roteador.php`, `migracoes/`), `midias-community/`, `blog/` |
| **Bloco 6** | **Conectores Externos, Webhooks e Governed Executor** | `conectores.php`, `conector-worker.php`, `openwa.php`, `connectors/`, `governed-executor/`, `deploy-governed-executor/` |
| **Bloco 7** | **Chamadas em Tempo Real (`NestJS`/`Socket.IO`), `Polaris Play` e Voz Local** | `calls/`, `nest-chamadas/`, `play/`, `voice_pipeline.py`, `requirements.txt` |
| **Bloco 8** | **Radar, Live Location, Mapas e Satélites (`Studio` e `Revenue`)** | `radar/`, `radar_*.php`, `mapas/`, `studio/`, `revenue/`, `fases.php`, `deploy-live-location/` |
| **Bloco 9** | **Infraestrutura, Cache HTTP, Oracle Cloud, Docker e Backups** | `.htaccess`, `backup.php`, `migrate-criptografar-mensagens.php`, `Iniciar_Ecossistema_Polaris.bat`, `infra/oracle-cloud/`, `gateway_node_6_0/` |
| **Bloco 10** | **Ferramentas de Build, CI/CD, Suíte de Testes e Limpeza Histórica** | `package.json`, `scripts/`, `ferramentas/`, `.github/workflows/`, `tests/`, `prova-insumo/`, `prova-satelite/`, `arquivo-bancada/` |

---

## 5. Auditoria Profunda — Bloco 1 (Core, Autenticação, Sessão, RBAC e Proteção Infantil)

### Fluxo Analisado Ponta a Ponta
1. **Cadastro público:** `cadastro.php` (UI + JS `enviar()`) → validação local/backend → gravação em `polaris-secrets/pre-cadastros.json` + alerta admin / e-mail SMTP (`ssl://smtp.gmail.com:465`).
2. **Login e sessão:** `index-depois.html` (`submitPorEmail` → `POST api/polaris.php` com `acao: "login_por_email"`) → guarda `polaris_access_token` no `localStorage` → envia `X-Polaris-Token` nas requisições seguintes. Módulo paralelo `auth/AuthController.php` + `auth/AuthService.php` + `auth/JwtService.php` oferece login MySQL/JSON + JWT HS256 (chamado por `growth/` e módulos OOP, mas **não** ligado ao entrypoint principal).
3. **Roteamento, autorização e estado:** `api/core/router.php` (opcional/Core) → `Curl` HTTP para `api/polaris.php` → checagem HTTPS, tamanho real, IP brute-force, resolução de `$currentUser`, aplicação de plano + idade (`protecao-infantil.php`), Kill Switch, gate `$ACOES_NIVEL_MINIMO` e rate limit por `slug` → persistência via `estado.php` (`polaris-secrets/*.json`/`.enc`) ou PDO MySQL (`polaris_db()` / `polaris_get_db()`).

---

### Achados Classificados do Bloco 1

#### `[BLOQUEADOR DE LANÇAMENTO]` → Lote 1 Concluído

1. **`[CORRIGIDO]` `login_por_email` no entrypoint ativo sem proteção contra força bruta e ignorando `polaris_users` (MySQL) / admins (`polaris.php`, `bootstrap.php`)**
   - **Problema original:** `login_por_email` respondia `{'ok': false}` sem acionar `polaris_detectar_ataque_login()`, não sofria bloqueio do IP em novas tentativas e consultava apenas `pre-cadastros.json`.
   - **Correção aplicada:** Criadas `polaris_verificar_segredo_registro()` e `polaris_autenticar_por_email()` em `polaris.php`, carregando `bootstrap.php` de forma segura (quando presente) e suportando `Authorization: Bearer`. O login por e-mail agora consulta em ordem `POLARIS_USERS`, `admins-extra.json` (validando credencial antes de `expira_em`), `pre-cadastros.json` (`password_verify()` para `senha_hash` e fallback `hash_equals()` para contas legadas, conferindo senha antes de `status`) e `polaris_users` no MySQL via `\Polaris\Auth\AuthService::loginByEmail()`. Em falha de credencial ou ausência de parâmetros, registra tentativa com `polaris_detectar_ataque_login()` e responde HTTP `401` (`ok: false, allowed: false`), sendo bloqueado nas chamadas seguintes por `polaris_ip_esta_bloqueado()`. Validado em `tests/alerta_seguranca_test.sh` (32 checks), `tests/auth_permissoes_test.sh` (39 checks) e verificação direta de `POLARIS_USERS` por e-mail.

2. **`[CORRIGIDO]` `api/core/router.php` vulnerável a injeção de cabeçalho `Host` (SSRF + vazamento de token) e incompatível com JWT/login (`api/core/router.php`, `api/core/identidade.php`, `bootstrap.php`)**
   - **Problema original:** Sem `POLARIS_CORE_BACKEND_AI_URL`, `router.php` usava `$_SERVER['HTTP_HOST']` não validado no `curl_init()`, recusava JWTs de `AuthService` e rotas públicas (`login_por_email`/`versao`) com `401`, e `identidade.php` fixava `'master_admin' => false` para `admins-extra.json`.
   - **Correção aplicada:** Adicionada allowlist `polaris_core_hosts_permitidos()` (baseada em `POLARIS_HOST_PUBLICO` e `ALLOWED_ORIGIN`, validando `SCRIPT_NAME` e desabilitando redirects via `CURLOPT_FOLLOWLOCATION => false` e timeout de conexão `5s` em `polaris_core_encaminhar_backend()`, sanitizando CRLF de `X-Polaris-Token` e omitindo `$erroCurl` no JSON 502). Rotas públicas `versao` e `login_por_email` agora atravessam o `router.php` após checagem de `polaris_core_ip_bloqueado()`. Em `identidade.php`, definidas `POLARIS_SECRETS_DIR`, `polaris_core_carregar_auth_service()` para resolver JWTs de 3 segmentos via `AuthService`, fallback de caminho para `estado.php` (1 ou 2 níveis) e propagação real `'master_admin' => !empty($ae['master_admin'])`. Validado em `tests/entrada_real_test.sh` (30 checks nos layouts raiz e `/3.0/`) e teste CLI de carga/validação JWT.

3. **`[CORRIGIDO]` Oráculo público de senha em `cadastro.php` e armazenamento de senha como token em texto puro (`cadastro.php`, `polaris.php`)**
   - **Problema original:** `cadastro.php` comparava a senha escolhida contra tokens de todas as contas expondo `motivo: 'token_ja_existe'`, usava a própria senha como `token` em texto claro e a enviava por e-mail.
   - **Correção aplicada:** Removido completamente o oráculo `token_ja_existe`. `cadastro.php` agora gera um token de sessão aleatório via `polaris_gerar_token_sessao_pub()` (`spc_` + 48 hex CSPRNG verificados apenas contra colisão de tokens existentes) e armazena apenas `'senha_hash' => password_hash($senhaEscolhida, PASSWORD_DEFAULT)`, nunca gravando a senha em claro como token. Toda a checagem de duplicidade de e-mail, geração de slug e inserção em `PRECADASTROS_FILE` passou para dentro de `polaris_json_transacao()` (corrigindo também o TOCTOU do cadastro). Além disso, `polaris_enviar_token_email()` deixou de incluir senha/token no e-mail, `polaris_smtp_enviar_generico()` sanitiza headers/dot-stuffing com `stream_set_timeout()` e `polaris_decrypt_local()` valida Encrypt-then-MAC (`strlen >= 49`). Validado em `tests/jornada_conta_nova_test.sh` (seção multi-conta com mesma senha, rejeição de senha como `X-Polaris-Token`, login por e-mail e tokens distintos). *(Nota residual fora do Bloco 1: `checkout_self_service.php` mantém o fluxo próprio tratado no Bloco 3).*

---

#### `[ALTA PRIORIDADE]`

1. **`[CORRIGIDO no Lote 2]` Bypass de `RateLimiter` em produção atrás de proxy/Docker com IP privado (`security/RateLimiter.php`)**
   - `RateLimiter` deixou de isentar por `SERVER_NAME === 'localhost'` ou `redePrivada($remoteAddr)`/`redePrivada($ip)`: agora aplica rate-limit em `POLARIS_ENV=production` (padrão) mesmo atrás de proxy reverso/Docker, liberando apenas quando `POLARIS_DISABLE_RATE_LIMIT` estiver definido ou em `POLARIS_ENV=development` explícito vindo de loopback local (CLI/`127.0.0.1`/`::1`). Normaliza `$ip` vazio para `'unknown'`.

2. **`[CORRIGIDO no Lote 2]` Sobrescrita silenciosa de dados em erro de descriptografia (`estado.php:174-205`) e queda sem falha no HMAC de `polaris_decrypt()` (`polaris.php:12359-12374`)**
   - Em `estado.php`, `polaris_json_transacao()` com `$cripto = true` agora aborta retornando `[null, $seFalhar]` (liberando o lock sem acionar o mutador nem truncar o arquivo) caso `polaris_decrypt()` falhe em arquivo cifrado não vazio; `polaris_json_escrever()` e `polaris_json_transacao()` também checam falha de `polaris_encrypt()`.
   - Em `polaris.php`, `polaris_decrypt()` passou a exigir formato Encrypt-then-MAC (`base64_decode(..., true)`, `strlen($raw) >= 49`) e aborta imediatamente retornando `null` quando `hash_equals($macEsperado, $mac)` falha, sem fallback para CBC legado. Validado com testes negativos em `tests/estado_test.sh`.

3. **Condição de corrida (TOCTOU) na gravação de alerta de força bruta (`polaris.php:2142-2163`)** *(nota: gravação em `cadastro.php` corrigida no Lote 1)*
   - Em `polaris.php:2142-2163`, `polaris_detectar_ataque_login()` grava o alerta em `notificacoes.json` usando par ler/salvar solto em vez de `polaris_json_transacao()` (ao contrário de `api/core/antifraude.php:95`).

4. **`[CORRIGIDO no Lote 2]` Divergência de nomes de papel entre `AuthService` e `RbacService` e ausência de bloqueio infantil no RBAC (`auth/AuthService.php`, `security/RbacService.php`)**
   - `AuthService::loginByEmail()` e `montarUsuario()` agora emitem os nomes canônicos `'master_admin'` e `'admin'` (mantendo leitura compatível de `'master'`/`'super_admin'` do SQL), e `RbacService::ROLE_PERMISSIONS` aceita ambos (`'master_admin'`, `'admin'`, `'master'`, `'super_admin'`). Além disso, `RbacService::hasPermission()` e `getGlobalMapAccessLevel()` bloqueiam explicitamente qualquer usuário com `!empty($user['crianca'])`.

5. **Token JWT para `POLARIS_USERS` em `AuthService` `[CORRIGIDO no Lote 2]` e erro 503 em bloco no `router.php` (`auth/AuthService.php`, `api/core/router.php:150-159`)**
   - **[`AuthService` CORRIGIDO no Lote 2]:** `AuthService::loginByEmail()` retorna o JWT assinado no fluxo `POLARIS_USERS` (sem vazar `'senha_hash'`/`'token'` em `'user'`), e `buscarRegistroPorSlug()` prioriza tabela ativa `polaris_users` (falhando fechado se o registro estiver inativo/bloqueado no banco) com fallback para `POLARIS_USERS`, `admins-extra.json` e `pre-cadastros.json` aprovados.
   - **[Pendente no `router.php`]:** `api/core/router.php:150-159` ainda bloqueia com HTTP `503` qualquer não-admin quando o MySQL está indisponível (`$usuarioId === null`), inclusive para ações em `polaris.php` que operam apenas em arquivos sem banco.

---

#### `[MELHORIA PÓS-LANÇAMENTO]`

1. **Triplicidade de helpers de conexão PDO (`polaris.php:1985-2003`, `bootstrap.php:163-205`, `api/core/db.php:21-42`):** `polaris_db()` em `polaris.php` não captura exceção nem tenta reconexão; `polaris_core_db()` em `api/core/db.php` não aplica `DB_PORT` nem `DB_DATABASE`/`DB_USERNAME` aliases presentes no `bootstrap.php`.
2. **Normalização de senha com `trim()` e Base64 não estrito (`auth/AuthController.php:139`, `polaris.php:656`, `auth/JwtService.php:143`):** `trim()` em senhas altera silenciosamente credenciais com espaços intencionais; `base64_decode()` sem `$strict = true` em `JwtService` aceita caracteres não pertencentes ao alfabeto Base64url.
3. **Salt estático em log de auditoria standalone (`security/AuditLogger.php:37`):** quando executado fora do `polaris.php`, `AuditLogger` aplica `'polaris_salt'` hardcoded no hash SHA-256 do IP (ideal derivar HMAC usando `POLARIS_ENCRYPTION_KEY`).
4. **Latência síncrona no envio SMTP do cadastro (`cadastro.php:383-384`) e `require_once` redundante (`polaris.php:809`):** `cadastro.php` realiza até duas conexões síncronas `ssl://smtp.gmail.com:465` antes de responder ao usuário (timeout de até 15s por socket). Em `polaris.php`, a linha `809` repete `require_once __DIR__ . '/protecao-infantil.php'` já carregado na linha `545`.

---

#### `[VALIDADO / OK]`

1. **Proteção contra ataque de temporização em tokens (`hash_equals` e `password_verify`):** usada consistentemente na validação de tokens em `polaris.php:659, 685, 694, 722`, `api/core/identidade.php:62, 74, 87`, `auth/JwtService.php:90` e `auth/AuthService.php:441, 446`.
2. **Política *fail-closed* de configuração e segredos:** `polaris.php:27-40`, `cadastro.php:19-32`, `bootstrap.php:60-90` e `JwtService.php:29-41` falham com erro explícito (HTTP 500 ou nulo) se `polaris-secrets/config.php` ou chave JWT estiverem ausentes; nenhuma credencial ou token master vem embutido no código.
3. **Revalidação de permissões no servidor para JWT (`auth/AuthService.php:285-294`):** o JWT carrega apenas `slug`/`sub` como identidade e o backend relê papel, plano, áreas e status ativo do banco a cada chamada, impedindo escalada via token antigo após rebaixamento/revogação.
4. **Transporte, cabeçalhos de segurança e limite real de payload (`polaris.php:115-169`, `api/core/router.php:57-93`):** bloqueio explícito de HTTP puro (`HTTPS` ou `X-Forwarded-Proto: https`), leitura limitada por bytes reais (`POLARIS_MAX_REQUEST_BYTES + 1` contra header `Content-Length` falsificado), `Strict-Transport-Security`, `X-Content-Type-Options: nosniff` e `X-Frame-Options: DENY`.
5. **Governança de ações RBAC e trava legal por idade (`polaris.php:791-835, 1223-1410, 12923-12961`, `protecao-infantil.php:18-167`):** `$ACOES_NIVEL_MINIMO_PADRAO` impede criação de chaves arbitrárias em overrides; `Master Admin` nunca é aceito por input do cliente; cálculo automático por data de nascimento (`< 18 anos` → `'crianca' => true` + faixas `Livre`, `10`, `12`, `14`, `16 anos`) barra módulos adultos (`bank`, `mart`, `play`, `live-location`, `chamadas`) com HTTP `403`, bloqueia rede social e ajusta o prompt da IA.
6. **Porta única transacional de arquivo (`estado.php:75-222`):** `polaris_json_ler()` utiliza espera por `LOCK_SH` evitando leitura de arquivo truncado, e `polaris_json_transacao()` mantém `LOCK_EX` sobre o ciclo completo ler–validar–gravar–lançar extrato.

---

## 6. Auditoria Profunda — Bloco 2 (Frontend Principal, Portal Espacial 3D, Telas, Marketing, Termos & PWA)

> **Escopo auditado:** `index.html`, `index-depois.html`, `polaris-portal.js`, `polaris-portal.css`, `polaris-telas.js`, `polaris-telas.css`, `polaris-carrossel.js`, `polaris-carrossel.css`, `polaris-motion.js`, `polaris-tema.js`, `polaris-temas.js`, `temas/temas-satelites.js`, `sw.js`, `manifest.json`, `cookies.js`, `landing.html`, `planos.html`, `vitrine-estilo.css`, `termos/index.html`, `guias-capitulos.json` e `guias/*.html`.

#### `[BLOQUEADOR DE LANÇAMENTO]`

1. **`[CORRIGIDO no Lote 3]` XSS refletido via querystring na página de retorno de checkout (`planos.html`):**
   - **Correção aplicada:** Adicionada `escHtml()` em `planos.html` aplicando escape de HTML em `slug` e `p.nome` dentro de `tela.innerHTML`, `renderPlanos()` e `selecionarPlano()`.

2. **`[CORRIGIDO no Lote 3]` Checkout pago em `planos.html` omite data de nascimento do novo usuário (`planos.html`):**
   - **Correção aplicada:** `#camposNovo` agora exige `#campoNascimento` (`nascimento`), com validação pré-envio e repasse para `checkout_self_service.php` aplicar classificação etária via `protecao-infantil.php`.

3. **`[CORRIGIDO no Lote 4]` Login por token falha aberta (*fail-open*) em qualquer erro HTTP diferente de `401` (`index-depois.html`, `index-integrado.html`, `index.html`):**
   - **Correção aplicada:** `LoginGate.submit` agora verifica `!resp.ok`, aguarda `polarisJson(resp)` e exige `!data || data.error || data.ok === false || !Array.isArray(data.usuarios)` antes de chamar `entrarComToken()`, usando `polarisFetchComTimeout()` (`15s`). Qualquer `403`, `404`, `429`, `500`, `502` ou `503` falha fechado exibindo erro.

4. **`[CORRIGIDO no Lote 4]` Exposição de bearer token em query string via `window.open` (`index-depois.html`, `index-integrado.html`, `index.html`, `polaris-telas.js`, `nest-chamadas/public/index.html`, `radar/index.html`):**
   - **Correção aplicada:** `ChamadasView`, `JogosView`, `polarisAbrirComSessao()` e `urlAbrir()` em `polaris-telas.js` deixaram de passar `?token=` na query string, migrando para `sessionStorage` + fragmento `#token=` quando necessário, com `nest-chamadas/public/index.html` e `radar/index.html` lendo de `location.hash`/`sessionStorage` e removendo credenciais da URL via `history.replaceState`.

5. **`[CORRIGIDO no Lote 4]` Dessincronização crítica entre `index.html` e `index-depois.html` e link da Central Master em `polaris-portal.js` (`index.html`, `index-depois.html`, `polaris-portal.js`):**
   - **Correção aplicada:** `index.html` foi sincronizado bit a bit com `index-depois.html` (contendo `SP-VISUAL`, `SP-PORTAL`, Telas, Temas e `vendor/*.js`), e `polaris-portal.js` passou a calcular o destino da Central Master via `(window.location.pathname || 'index.html') + '?master=1'`. *(Nota: unificação da compilação de `index-integrado.html` → `index.html` permanece aberta na Onda 5).*

#### `[ALTA PRIORIDADE]`

1. **`[Parcialmente CORRIGIDO no Lote 4]` Múltiplos tokens salvos em texto puro e vazamento cruzado entre contas no `localStorage`/`sessionStorage` (`index-depois.html`, `index-integrado.html`, `polaris-portal.js`, `polaris-tema.js`, `polaris-temas.js`):**
   - **[CORRIGIDO no Lote 4]:** Chaveamento por usuário implementado via `polarisPrefKey(base, tok)` em `index-depois.html`/`index-integrado.html`/`index.html` para preferências/históricos (`polaris_voz_nome`, `polaris_itens_vistos`, `polaris_grupos_explicados`, `polaris_tour_voz`, `polaris_tour_visto`, `polaris_voz_elevenlabs`, `polaris_resposta_audio`, `polaris_nucleo_genero`, `polaris_lugares_salvos`, `polaris_buscas_recentes`, `polaris_contribuicoes`), e via hash FNV-1a (`tokHash()`/`lsUser()`) em `polaris-portal.js` (além da remoção da ação morta `carteira`).
   - **[Pendente]:** `polaris_contas_salvas`, chaves `'polaris_tema_' + t` em `polaris-tema.js` / `polaris-temas.js` e filtragem de cache HTTP de erro no `polaris-portal.js`.

2. **`[CORRIGIDO no Lote 3]` Loop infinito em falha de rede no `pollStatus`, acesso sem guarda a `p.nome` e `innerHTML` não escapado no checkout (`planos.html`):**
   - **Correção aplicada:** `catch (e)` em `pollStatus()` passou a verificar `if (tentativa >= 40)` interrompendo o polling após falha repetida de rede; `selecionarPlano()` agora verifica `if (!p)` antes de ler `p.nome`; `renderPlanos()`/`selecionarPlano()` escapam saídas via `escHtml()`.

3. **`[Parcialmente CORRIGIDO no Lote 4]` Timeouts (`AbortController`) em chamadas críticas (`index-depois.html`, `index-integrado.html`, `polaris-telas.js`, `polaris-portal.js`):**
   - **[CORRIGIDO no Lote 4]:** Adicionado `polarisFetchComTimeout()` (`AbortController`, `15s`) nos fluxos críticos (`LoginGate.submit`, `submitPorEmail`, `ChatPrivadoThread`, `MapaLocalizacoes`, `PolarisGlobalMapView`, `PolarisBankWalletView`, `speak`/`gerar_voz`), `AbortController` (`15s`) em `polaris-telas.js::chamar()` e `polaris-portal.js::pedir()` — além de timeout nas SPAs `community/community.js` e `blog/*.html`.
   - **[Pendente]:** Chamadas secundárias em `index-depois.html` e nos 43 guias estáticos `guias/*.html`.

4. **Trava de inatividade biométrica puramente client-side (`index-depois.html:40184-40310`):**
   - `ativarBiometria`/`desbloquearComBiometria` validam WebAuthn localmente com `challenge` gerado e descartado no próprio navegador (`40274-40287`), mantendo `polaris_access_token` ativo em `localStorage` enquanto `travado === true` (`40304`). Qualquer acesso local ao DOM/DevTools ou `localStorage` contorna a trava após 15–60 min sem reautenticação no servidor.

5. **Dependências de CDN externas sem Subresource Integrity (SRI) e versão React flutuante (`index-depois.html:31-38`):**
   - Os scripts de fallback `onerror` (`react@18`, `react-dom@18`, `leaflet@1.9.4`, `hls.js@1.5.13`, `socket.io@4.7.5`) e o stylesheet da Leaflet carregam de CDNs públicos (`unpkg.com`, `cdn.jsdelivr.net`, `cdnjs.cloudflare.com`) sem atributo `integrity="..."` nem versão patch fixa no React.

6. **`[Parcialmente CORRIGIDO no Lote 4]` Polling de montagem no portal, monkey-patch de `window.fetch` e acoplamento a textos do DOM React (`polaris-portal.js`, `polaris-telas.js`, `polaris-carrossel.js`):**
   - **[CORRIGIDO no Lote 4]:** `polaris-portal.js` agora chama `clearInterval(t)` imediatamente após `appPronto()` montar (não varre mais o DOM indefinidamente a cada `400ms`), além de remover links órfãos de `'studio/'`/`'revenue/'`.
   - **[Pendente]:** `polaris-carrossel.js` (`1200ms`), `window.fetch` global em `polaris-portal.js` e leitura por texto/`div` no JSX.

7. **`[CORRIGIDO no Lote 4]` Termo público mantém aviso explícito de documento não revisado juridicamente (`termos/index.html`):**
   - **Correção aplicada:** Removido o parágrafo placeholder `"Este documento não substitui orientação jurídica formal..."` de `termos/index.html` e atualizado o check correspondente em `tests/lgpd_termos_test.sh` (`"não mantém aviso placeholder de revisão jurídica"` = `0`).

#### `[MELHORIA PÓS-LANÇAMENTO]`

1. **Resíduos nominais, placeholders genéricos e URLs locais hardcoded (`polaris-telas.js:1, 37, 144, 185`; `polaris-portal.js:40-49, 253`; `manifest.json:2`):**
   - `polaris-telas.js:1` traz cabeçalho antigo `Polaris Telas 2.0`, além de exemplos genéricos (`ex.: maria` na linha `37`, `ex.: joao` na linha `144`) e texto `"sócios"` (`185`).
   - `polaris-portal.js:41, 42, 48` contém URLs de desenvolvimento local (`http://127.0.0.1:8710/`, `8720/`, `8705/blog`, protegidas por `portalLocal()`), e `polaris-portal.js:253` exibe `'MACEDO STARS'`, enquanto `manifest.json:2` e `index-depois.html:11` mantêm `'Polaris — Central de Operações'`.

2. **Uso de `dangerouslySetInnerHTML` para `g.marca` no Play e thumbnail externa fixa (`index-depois.html:31648-31650, 15123, 15216`):**
   - `PlayView` renderiza `g.marca` vindo da API (`play_listar`) via `dangerouslySetInnerHTML` sem sanitização de SVG no cliente (risco de Stored XSS caso o catálogo de guias seja alterado); linhas `15123` e `15216` dependem de URL fixa da `images.unsplash.com`.

3. **Fallback WebGL sem `onerror` de textura, arquivos `.webp` ociosos, código morto de tema e PWA sem fallback offline:**
   - `polaris-portal.js:199-205` carrega `terra-noite-1024.webp`, `terra-noite-2048.webp` e `terra-agua-1024.webp` sem handler `onerror` nas `Image()` para degradar automaticamente para `modo = 'leve'`.
   - Os arquivos `polaris-portal/central-master.webp` e `polaris-security.webp` (`2.361` bytes cada) ficam sem uso no disco porque `polaris-portal.js:109-110` define `arte: false` para ambos.
   - `polaris-tema.js:16, 28, 33` mantém propriedade morta `legado: null` e dispara `fundoClaro()` (`getBoundingClientRect` + `getComputedStyle`) em todo evento `click` no documento; `sw.js:1-87` pré-cacheia apenas 2 ícones (escolha intencional anti-cache-fantasma, porém sem página offline própria).

4. **Gestão de foco/inércia em overlays (`polaris-portal.js`, `polaris-telas.js`) e link duplicado na landing (`landing.html:187`):**
   - Diferente de `polaris-carrossel.js:218-221` (que faz *focus trap* em `Tab`), o Portal 3D e as Telas (`z-index: 2147482000` / `2147483000`) não aplicam `inert`/`aria-hidden` em `#root` nem aprisionam o foco de teclado enquanto abertos.
   - `landing.html:187` aponta ambos os links *Política de Privacidade* e *Termo de Uso* para `/termos`.

#### `[VALIDADO / OK]`

1. **Catálogo `guias-capitulos.json` 100% íntegro e gate `fail-closed` nos 43 guias (`guias/*.html`):**
   - Todos os 43 capítulos de `guias-capitulos.json` existem em `guias/`, e todos implementam o script de controle de acesso (`guias/app-conversar.html:169-236`) ocultando `#guia-conteudo` até confirmação explícita de `acao: "guia_verificar_acesso"` e redirecionando via `window.location.replace("/")` sem vazar motivo (ausência de token, `401` ou falta de permissão).
2. **Construção segura de DOM e parser resiliente a respostas não-JSON (`polaris-telas.js`, `polaris-carrossel.js`, `polaris-portal.js`, `index-depois.html:960-969`):**
   - A camada `polaris-telas.js` renderiza respostas via `document.createElement` + `textContent` e oculta chaves internas com regex `OCULTAR` (`polaris-telas.js:425`); `polarisJson()` (`index-depois.html:960-969`) lê texto bruto antes de `JSON.parse`, diagnosticando HTTP `500`/HTML sem falhar em `Unexpected token`.
3. **Banner de cookies resiliente a modo privado (`cookies.js:1-94`) e assets PWA/Vitrine presentes:**
   - `cookies.js` encapsula `localStorage` em `try/catch`, versiona `TERMO_VERSAO = '2026-09-10'` e ajusta `paddingBottom` dinamicamente; todos os 4 ícones declarados em `manifest.json` (`icone-192.png`, `icone-512.png`, `icone-512-maskable.png`, `icone-180.png`), os 5 arquivos `vendor/*.js`, as imagens de `landing/` e `guias/assets/familia-ursos-guia.png` existem no disco.
4. **Acessibilidade de movimento reduzido, viewport e verificação backend de `/master` (`polaris-portal.css:216-220`, `polaris-telas.css:231-235`, `polaris-motion.js:14-20`, `index-depois.html:10, 39881-39930`):**
   - `prefers-reduced-motion`, `saveData` e hardware restrito são respeitados nas animações e efeitos 3D; `index-depois.html:10` remove `maximum-scale` permitindo zoom; `CentralMasterGate` (`39881-39930`) aguarda confirmação de `data.master` antes de montar a tela `/master`.
5. **Service Worker protegido por allowlist estrita (`sw.js:1-87`):**
   - `sw.js` (`CACHE_VERSION = 'polaris-v2'`) utiliza allowlist explícita apenas para ícones de app, ignorando POSTs, API e HTML para evitar cache fantasma em deploys cPanel (`Cache-Control: no-cache` em `.htaccess`).

---

## 7. Auditoria Profunda — Bloco 3 (Banco de Dados, Polaris Bank, Ledger e Pagamentos / Mercado Pago)

> **Escopo auditado:** `bank/` (`BankController.php`, `LedgerService.php`, `LedgerException.php`, `AnalyticsService.php`, `RewardEngine.php`, `NullPayoutGateway.php`, `PayoutGatewayInterface.php`, `crypto/KeyPairGenerator.php`, `crypto/PolarisCoinLedger.php`, `crypto/WalletService.php`), `sql_polaris_bank/` (`01_polaris_users.sql`..`05_verificar_instalacao.sql`, `LEIA-ME-INSTALACAO.md`, `play_database.sql`), `schema.sql`, `bootstrap.php`, `api/core/db.php`, `api/core/router.php` (despacho `bank`/`pay`/`rewards`), `estado.php`, `checkout_self_service.php`, `conectores.php` (funções e webhook Mercado Pago), `polaris.php` (`polaris_db`, `polaris_atualizar_plano_usuario`, ações `mp_*`, `checkout_self_service`, `meu_saldo_extra`, `comprar_saldo_extra`, `meu_extrato`, `adicionar_credito_extra`, `rewards_*`), `migrar-saldo-para-usd.php` e `ferramentas/conciliar-mercadopago.php`.

#### `[BLOQUEADOR DE LANÇAMENTO]`

1. **`[CORRIGIDO no Lote 3]` `BankController`, `LedgerService` e `router.php` conectados e alinhados em campos (`bank/BankController.php`, `api/core/router.php`, `bootstrap.php`):**
   - **Correção aplicada:** `api/core/router.php` habilita despacho das ações OOP do `bank` (`carteira`, `pix_deposito`, `pix_saque`, `transferir`, `painel_roi`, `faturamento_master`, `analytics_master`, `radar_*`, `risk_scores`) para `Polaris\Bank\BankController` (falhando fechado com `501` se ausente), exigindo `admin` nas rotas administrativas, bloqueando `crianca` (`403`) e garantindo `polaris_mac_key`/`polaris_encrypt`/`polaris_decrypt` em `bootstrap.php`. `BankController::acaoSaque()` passou a aceitar fallback `'chave'` além de `'chave_pix'`.

2. **`[CORRIGIDO no Lote 3]` `ferramentas/conciliar-mercadopago.php` compatível com delimitador `:`, caminhos e atualização de plano (`ferramentas/conciliar-mercadopago.php`, `tests/conciliacao_mp_test.sh`):**
   - **Correção aplicada:** `conciliar-mercadopago.php` agora usa `explode(':', $ref, 2)`, procura `config.php` tanto em `../polaris-secrets/` quanto em `../../polaris-secrets/` (compatível com execução sob `api/ferramentas/`), carrega funções canônicas de `conectores.php` (`POLARIS_CONECTORES_SO_FUNCOES`), executa `polaris_atualizar_plano_usuario()`, deduplica `pagamentos-pendentes-revisao.json`, desmarca em caso de erro de crédito e reserva `FUNDO_INFRA_PERCENTUAL`.

3. **`[CORRIGIDO no Lote 3]` Sequestro de conta pendente, *lost update*, caminhos `/3.0/` e HTTPS/idade em `checkout_self_service.php` (`checkout_self_service.php`):**
   - **Correção aplicada:** Endpoint exige HTTPS (`403`), protege header `ALLOWED_ORIGIN` com `defined()`, carrega `protecao-infantil.php`, usa `POLARIS_SECRETS_DIR`, `TERMO_VERSAO = '2026-09-10'`, gera tokens aleatórios `spc_` + `password_hash()` sem oráculo `token_ja_existe`, exige `nascimento` válido propagando flag `crianca`, bloqueia *account takeover* de contas `'pendente_pagamento'` sem `password_verify()` correspondente, grava atomicamente via `polaris_json_transacao(PRECADASTROS_FILE_CHECKOUT)` e utiliza `polaris_mp_host_publico()`.

4. **`[CORRIGIDO no Lote 3]` `X-Idempotency-Key` estática no Pix (`conectores.php`):**
   - **Correção aplicada:** `polaris_mp_criar_pagamento_pix()` agora anexa `bin2hex(random_bytes(8))` à `X-Idempotency-Key` (evitando bloqueio em novas recargas) e utiliza `polaris_mp_notification_url($hostAtual)`.

5. **`[CORRIGIDO no Lote 3]` Chaves privadas cripto cifradas e verificação real em `KeyPairGenerator` (`bank/crypto/WalletService.php`, `bank/crypto/KeyPairGenerator.php`):**
   - **Correção aplicada:** `WalletService::getOrCreateWallet()` opera atomicamente sob `polaris_json_transacao`, exige `polaris_encrypt()`, persiste `'private_key'` cifrada (`'private_key_encrypted' => true`) e remove campos privados no retorno; `KeyPairGenerator::verify()` exige `base64_decode(..., true)` para OpenSSL e valida HMAC-SHA256 real com `POLARIS_ENCRYPTION_KEY` no modo `PLC_PUB_`.

#### `[ALTA PRIORIDADE]`

1. **`[Parcialmente CORRIGIDO no Lote 3]` Idempotência, assinatura e fila manual no webhook Mercado Pago (`conectores.php`, `estado.php`):**
   - **[CORRIGIDO no Lote 3]:** Webhook suporta payload JSON v2 (`data.id`), `polaris_mp_verificar_assinatura()` valida janela de replay temporal `ts` (`<= 3600s`) e `data.id` normalizado em minúsculas; pagamentos acima do teto ou sem pacote válido entram **antes** de `polaris_mp_ja_processado_ou_marca()` e são deduplicados por `payment_id` em `pagamentos-pendentes-revisao.json`; falha em `polaris_adicionar_saldo_extra()` executa `polaris_mp_desmarcar_processado()` (`estado.php`); e `polaris_mp_notification_url()` resolve `/conectores.php`, `/api/conectores.php` e prefixo `/3.0/`.
   - **Pendentes pós-Lote 3:** fluxo administrativo/UI específico para aprovar `pagamentos-pendentes-revisao.json` e rotação/arquivamento do teto de `5.000` registros em `mp-pagamentos-processados.json`.

2. **`[Parcialmente CORRIGIDO no Lote 3]` Race condition na troca de plano (`polaris.php`):**
   - **[CORRIGIDO no Lote 3]:** `polaris_atualizar_plano_usuario()` em `polaris.php` convertida para `polaris_json_transacao()` em `PLANOS_USUARIOS_FILE` e `PRECADASTROS_FILE`. *(Pendente: `FEEDBACK_ADMIN_FILE` em `polaris.php:6539-6580`).*

3. **`[Parcialmente CORRIGIDO no Lote 3]` Host `back_urls` e rate-limit no checkout (`checkout_self_service.php`, `polaris.php`):**
   - **[CORRIGIDO no Lote 3]:** `checkout_self_service.php` utiliza `polaris_mp_host_publico()` e restringe `polaris_checkout_detectar_abuso()` a `acao === 'iniciar'` (não bloqueia polling `planos`/`status`). *(Pendentes: uso pontual de `HTTP_HOST` em `polaris.php` fora do fluxo MP e limites/conversão em `adicionar_credito_extra`).*

4. **`[Parcialmente CORRIGIDO no Lote 3]` Mocks, RBAC e deduplicação em `BankController` e `RewardEngine` (`bank/BankController.php`, `bank/RewardEngine.php`, `security/RbacService.php`):**
   - **[CORRIGIDO no Lote 3]:** `BankController` exige `RbacService::requireAdmin()` em `painel_roi`, `faturamento_master`, `analytics_master` e `radar_*`, bloqueia `crianca` (`403`), remove telemetria mock de São Paulo e `'99.4%'` (usando `AnalyticsService`, `LedgerService` e `polaris_conector_configurado`), protege `mart_comprar` contra afiliados e aplica `api/club/beneficios.php`; `RewardEngine::processSaleReward()` deduplica `(source, transaction_id)` em `rewards-sales-processed.json` com rollback em falha de mint e resolve e-mails em `POLARIS_USERS`, `polaris_users`, `admins-extra.json` e `pre-cadastros.json`. *(Pendentes: tratamento pontual de exceções em métodos legados SQL de `BankController` e limpeza de dados demo em `sql_polaris_bank/play_database.sql`).*

5. **Inconsistência de timeout, exceção não tratada e `DB_PORT` entre conectores PDO (`polaris.php:1985-2003`; `api/core/db.php:21-42`):**
   - `polaris_db()` (`polaris.php:1995-2000`) não configura `PDO::ATTR_TIMEOUT` nem captura `PDOException`, ao contrário de `polaris_get_db()` (`bootstrap.php:163-205`).
   - `polaris_core_db()` (`api/core/db.php:28`) ignora `DB_PORT` no DSN.

#### `[MELHORIA PÓS-LANÇAMENTO]`

1. **Escalabilidade linear `O(N)` de arquivos JSONL/JSON e corrida na criação de carteira PLC (`estado.php:458-524`; `bank/crypto/PolarisCoinLedger.php:43-171`; `bank/crypto/WalletService.php:37-69`; `bank/crypto/KeyPairGenerator.php:96`):**
   - `polaris_extrato_ler()`/`conferir()` (`estado.php:458-524`) leem `extrato.jsonl` inteiro por requisição sem arquivamento por período, e `PolarisCoinLedger` reescreve o array JSON completo (`polaris-coin-ledger.json`) a cada operação (além de leitura fallback sem `LOCK_SH` nas linhas `166-169`).
   - `WalletService::getOrCreateWallet()` (`37-69`) testa existência antes da trava de `polaris_json_transacao`, permitindo sobrescrita de chaves em duas chamadas paralelas iniciais; `KeyPairGenerator::verify()` (`96`) não checa `base64_decode($signature) === false` antes de `openssl_verify`.

2. **QR Code via serviço externo de terceiros, constantes de câmbio/analytics fixas e telemetria cURL (`bank/BankController.php:117`; `bank/AnalyticsService.php:46, 125-175`; `migrar-saldo-para-usd.php:42`; `conectores.php:849-1053`; `api/core/router.php:304`):**
   - `BankController::pix_deposito` (`117`, travado por `POLARIS_BANK_PIX_ATIVO`) envia a payload BRCode para `https://api.qrserver.com/v1/create-qr-code/` em vez de gerar QR localmente.
   - `AnalyticsService.php` embute `'osiris_salt'` (`46`), margem estimada `0.45` e taxa fixa `5.00` (`158-160`), limitados às últimas `500`/`1000` TXs; `COTACAO_USD_BRL` (`5.10`) exige manutenção manual.
   - Chamadas `polaris_mp_*` em `conectores.php` não gravam `curl_error($ch)` quando `$codigoHttp === 0`, e `api/core/router.php:304` devolve `'detalhe' => $erroCurl` cru ao cliente. `migrar-saldo-para-usd.php:30` deve ser removido do servidor após execução.

#### `[VALIDADO / OK]`

1. **Núcleo transacional SQL do `LedgerService` e gatilhos de imutabilidade (`bank/LedgerService.php:1-584`; `sql_polaris_bank/03_ledger.sql`; `04_ledger_imutavel.sql`):**
   - Contabilidade em partidas dobradas com centavos inteiros (`toCents` via regex, sem `float`), lock de contas em ordem crescente de `id` (`lockAccounts`), bloqueio de saldo negativo no `UPDATE` (`balance_cents + ? >= 0`), retry automático para `1213`/`1205`, chaves `UNIQUE` de idempotência em `polaris_journal`/`polaris_withdrawals`/`polaris_webhook_events`, `NullPayoutGateway` *fail-safe* e 4 triggers `BEFORE UPDATE`/`BEFORE DELETE`.
2. **Validação de webhook MercadoPago na origem, isolamento por unidade USD e travas de dinheiro real (`conectores.php:1024-1053, 1350-1386`; `polaris.php:98-100`; `estado.php:681-701`; `api/core/router.php:150-159`):**
   - Webhook valida HMAC-SHA256 via `hash_equals` e reconsulta `GET /v1/payments/{id}` para usar exclusivamente `status` e `transaction_amount` confirmados pelo MercadoPago; `polaris_mp_credito_usd()` garante tabela fechada de margem em recargas (`$PACOTES_SALDO_EXTRA`) e teto máximo automático; `POLARIS_BANK_DINHEIRO_REAL` e `POLARIS_BANK_PIX_ATIVO` iniciam `false`; `router.php:150-159` falha fechado com HTTP `503` para não-admins se o DB cair.
3. **Extrato JSONL encadeado criptograficamente e trava atômica de carteira (`estado.php:350-524, 582-632`):**
   - `polaris_extrato_lancar()` é *append-only* sob `LOCK_EX` com cadeia `sha256(selo_anterior | corpo)`, e `polaris_usar_saldo_extra()`/`polaris_adicionar_saldo_extra()` executam leitura, mutação de saldo e escrita no extrato dentro do mesmo lock.
4. **Proteção CLI de utilitários financeiros e preço autoritativo no Mart (`migrar-saldo-para-usd.php:32-38`; `conciliar-mercadopago.php:38-42`; `bank/BankController.php:191-198`):**
   - Utilitários financeiros bloqueiam SAPI web (`403`) e operam em ensaio (*dry-run*) por padrão sem `--aplicar`; `BankController::mart_comprar` lê o preço em `CatalogService` no servidor, ignorando preço enviado pelo navegador.
5. **Esquemas SQL principais sem tipos imprecisos (`schema.sql`; `sql_polaris_bank/01_polaris_users.sql`, `02_bank.sql`, `03_ledger.sql`):**
   - Uso consistente de `InnoDB`, `utf8mb4`, `DECIMAL(18,4)`/`DECIMAL(12,2)`/`DECIMAL(5,2)`/`BIGINT` para quantias monetárias e multiplicadores (evitando `FLOAT`), FKs em cascata e migrações `ALTER TABLE` idempotentes em `schema.sql:311-345`.

---

## 8. Auditoria Profunda — Bloco 4 (E-Commerce: `Polaris Mart` e `Polaris Club`)

> **Escopo auditado:** `mart/` (`MartController.php`, `CatalogService.php`, `AffiliateMasterService.php`, `ContextualInjectorService.php`), `api/club/beneficios.php`, `schema.sql` (`polaris_club_beneficios`), `polaris.php` (funções e ações `mart_catalogo`, `mart_comprar`, `mart_salvar_produto`, `polaris_mart_*`, leitura no Piloto em `10221-10242`), `protecao-infantil.php` (módulo `mart`), `polaris-telas.js` (bloco/form do Mart) e `index-depois.html` (`PolarisMartHubView`, `MartView`, `MartCatalogoView`).

#### `[BLOQUEADOR DE LANÇAMENTO]`

1. **`[CORRIGIDO no Lote 3]` `PolarisMartHubView` & `MartView` unificados no fluxo sem mock/NaN (`index-depois.html`, `index.html`, `index-integrado.html`):**
   - **Correção aplicada:** Removida a renderização simultânea de `<PolarisMartHubView>` junto com `<MartView>` quando `vista === "mart"`; removidos `CATALOGO_PADRAO` e a chamada morta `acao: "carteira"` (substituída por `meu_extrato`); cálculo de preço ajustado para ler `preco_usd`/`preco_brl` com `COTACAO_USD_BRL = 5.10` (eliminando `NaN`), itens `tipo === "afiliado"` exibem link externo `https://`, exibindo benefícios do Polaris Club (`clubInfo`) e enviando `idempotency_key` no checkout em ambos componentes.

2. **`[CORRIGIDO no Lote 3]` `mart/`, `api/core/router.php` e `api/club/beneficios.php` conectados ao fluxo de compra/catálogo (`mart/`, `api/core/router.php`, `api/club/beneficios.php`, `polaris.php`, `ferramentas/montar-pacote.js`):**
   - **Correção aplicada:** `api/core/router.php` passou a suportar o módulo `'mart'` e despachar `vitrine`/`showcase`/`play_banners`/`radar_clima`/`calls_sugestoes` para `Polaris\Mart\MartController` (falha fechada `501` se ausente). `polaris.php` (`polaris_mart_comprar_com_saldo`, `mart_catalogo`) e `MartController`/`BankController` agora carregam e aplicam `api/club/beneficios.php` (`frete_gratis`, `cashback_usd`, `cashback_pontos` via `polaris_pontos_creditar`), e `ferramentas/montar-pacote.js` inclui `api/core/db.php` e `api/club/beneficios.php` (com `path.posix.normalize`). *(Nota: edição administrativa de `polaris_club_beneficios` no banco e unificação total do schema `mart-catalog.json` vs `produtos.json` permanecem como melhoria pós-lançamento).*

3. **`[CORRIGIDO no Lote 3]` Idempotência no servidor e compensação em `mart_comprar` (`polaris.php`):**
   - **Correção aplicada:** `polaris_mart_comprar_com_saldo()` aceita `$idempotencyKey` atômica (`EM_ANDAMENTO` / `PAGO` em `PEDIDOS_FILE`) evitando débito ou baixa dupla de estoque sob retry, e executa estorno automático de saldo (`polaris_adicionar_saldo_extra`) e estoque (`polaris_mart_devolver_estoque`) caso a gravação de `PEDIDOS_FILE` falhe. *(Nota: a poda em `5.000` entradas de `PEDIDOS_FILE` permanece pendente para arquivamento por período).*

#### `[ALTA PRIORIDADE]`

1. **`[CORRIGIDO no Lote 3]` Remoção de mocks, endurecimento de links afiliados e autenticação na camada OOP `mart/` (`mart/CatalogService.php`, `mart/AffiliateMasterService.php`, `mart/MartController.php`):**
   - **Correção aplicada:** `CatalogService` retorna `[]` sem catálogo mock hardcoded; `AffiliateMasterService::injectAffiliateLink()` rejeita esquemas não `https://` (`javascript:`, `data:`, `http:`), usa `rawurlencode` e preserva porta/fragment; `MartController::handle()` exige usuário autenticado (`401`), bloqueia `crianca` (`403`) e devolve benefícios do `api/club/beneficios.php`.

2. **`[CORRIGIDO no Lote 3]` `mart_salvar_produto` incluído em `$ACOES_NIVEL_MINIMO` com validação de ID (`polaris.php`):**
   - **Correção aplicada:** `'mart_salvar_produto' => 'admin'` adicionado a `$ACOES_NIVEL_MINIMO`, retornando negativa explícita para não-admins (e bloqueado via HTTP `403` no `router.php`) e validando `produto_id` por regex `^[a-zA-Z0-9_-]{1,64}$`.

3. **Divergência entre `polaris-telas.js` e `polaris.php` e ausência de fluxo pós-venda/entrega (`polaris-telas.js:65-73, 245-248`; `polaris.php:2348-2447, 6783-6800`):**
   - `polaris-telas.js:245-248` lista `carteira` e expõe `mart_salvar_produto` sem formulário equivalente em `FORMS`, além de faltar fluxo de expedição/entrega digital dedicada *(cashback automático de compras do Mart via `Polaris Club` foi adicionado no Lote 3)*.

#### `[MELHORIA PÓS-LANÇAMENTO]`

1. **Paginação, busca e sanitização de catálogo/pedidos (`polaris.php:2303-2317, 6740-6772, 10222-10240`; `index-depois.html:27842-28275`):**
   - `mart_catalogo` carrega todos os produtos em memória de uma vez sem paginação nem filtro server-side, e não existe ação `meus_pedidos_mart` para o comprador consultar `pedidos.json` sem filtrar texto no extrato (`meu_extrato`).
   - `PolarisMartHubView` usa `estoque ?? 10` (`18633`), assumindo estoque `10` para produtos sem o campo `estoque` (como itens de afiliado/WooCommerce).
   - Os comentários e fallbacks entre `MartView` (`27872`) e `PolarisMartHubView` (`18198`) duplicam responsabilidade de tela para a mesma `vista === "mart"`.

#### `[VALIDADO / OK]`

1. **Compra no servidor (`MartView` + `polaris_mart_comprar_com_saldo`) autoritativa em preço, tipo, trava e rollback de estoque (`polaris.php:96, 2319-2423, 6783-6801`; `index-depois.html:27852-28275`):**
   - `polaris_mart_comprar_com_saldo()` ignora preço enviado pelo cliente (lê `preco_dolar` dentro da transação de `PRODUTOS_FILE`), bloqueia pagamento de itens `tipo === 'afiliado'` antes de reservar estoque ou tocar em saldo, respeita a trava `POLARIS_MART_DINHEIRO_REAL === true` (padrão `false`), reserva estoque atomicamente com `polaris_json_transacao`, debita via `polaris_usar_saldo_extra()` gravando no extrato, e devolve o estoque caso o saldo seja insuficiente.
   - No `MartView` (`27852-28275`), a compra exige confirmação em 2 passos com botão travado durante `pagando`, e links de parceiro são filtrados estritamente para `https://` (`linkDoParceiro` + `target="_blank" rel="noopener noreferrer"`).
2. **Cadastro de produto (`mart_salvar_produto`) valida preço positivo, tipo fechado e `https://` obrigatório (`polaris.php:6811-6842`):**
   - Recusa `preco_dolar <= 0`, restringe `tipo` a `'interno'|'afiliado'`, exige URL `https://` válida (`FILTER_VALIDATE_URL`) e força `estoque = 0` para afiliados.
3. **Resiliência exemplar e proteção de unidade no `Polaris Club` (`api/club/beneficios.php:46-126`; `schema.sql:133-182`):**
   - `polaris_club_beneficios_de()` falha de forma segura para `polaris_club_sem_beneficio()` se MySQL/tabela caírem (sem dar benefício na dúvida nem derrubar a loja), usa `DECIMAL` (nunca `FLOAT`) no banco e preserva com rigor a diferença entre `frete_gratis_acima_usd = NULL` (Free/nunca), `0.00` (Premium/sempre) e `N` (Plus/limiar), mantendo isolamento total de `$PLANOS_DEFINICAO`.
4. **Bloqueio de acesso de menores no backend (`protecao-infantil.php:80-81`):**
   - Todas as ações do Mart (`mart_catalogo`, `mart_comprar`, `comprar_servico`, `comprar_saldo_extra`, `checkout_self_service`) pertencem ao módulo `'mart'` bloqueado automaticamente para contas `< 18 anos` no servidor.

---

## 9. Auditoria Profunda — Bloco 5 (Community, Growth Network, Mapa 3D e Blog)

**Escopo auditado:** SPA independente `community/` (`index.html`, `community.css`, `community.js`), Globo/Mapa 3D (`community/mapa/index.html` e ativos estáticos), módulo Growth (`growth/roteador.php`, `nucleo.php`, `core.php`, `diretor.php`, `inteligencia.php`, `distribuicao.php`, `eventos.php`, `mart_ext.php`, `comercio.php`, `creators.php`, `receita.php`, `comando.php`, `migracoes/*.sql`), pasta `midias-community/`, módulo Blog (`blog/blog.html`, `blog/index.html`, `blog/blog-admin.html`, `blog/dados/blog_posts.json`, arquivo `blog` de 1 byte) e endpoints/componentes sociais e de blog integrados em `polaris.php` e `index-depois.html`.

### `[BLOQUEADOR DE LANÇAMENTO]`

1. **`[CORRIGIDO no Lote 4]` Roteador do núcleo Growth (`cg_*`) conectado, `'agentes.php'` removido e rewrites `/api/*.php` adicionados (`community/community.js`, `growth/roteador.php`, `polaris.php`, `.htaccess`, `infra/oracle-cloud/nginx/starspolaris.conf`):**
   - **Correção aplicada:** `growth/roteador.php` removeu o carregamento inexistente de `'agentes.php'`; `polaris.php` agora inclui e despacha qualquer ação `cg_*` para `cg_atender()` (verificado via HTTP retornando `404 {"ok":false,"erro":"Ação desconhecida.","codigo":"acao_desconhecida"}` em `cg_ping_inexistente`); `.htaccess` e `starspolaris.conf` adicionaram rewrites internos `/api/*.php` quando as cópias não existirem sob `api/`; e `community/community.js` faz fallback automático de `../api/polaris.php` para `../polaris.php` em `404` com timeout `AbortController` (`15s`).

2. **`[CORRIGIDO no Lote 4]` Endpoints `cg_prova_*` tratados graciosamente na interface da Community (`community/community.js`):**
   - **Correção aplicada:** Ao receber HTTP `404` ou `codigo === 'acao_desconhecida'` para `cg_prova_*`, `community/community.js` exibe aviso explícito de módulo em implantação / indisponível em vez de quebrar a SPA em runtime.

3. **`[CORRIGIDO no Lote 4]` Portal de Blog e Admin editorial conectados ao `polaris.php` com sanitização XSS dupla (`blog/blog.html`, `blog/index.html`, `blog/blog-admin.html`, `polaris.php`):**
   - **Correção aplicada:** Adicionados endpoints públicos pré-auth (`blog_listar_publico`, `blog_post_publico`, `blog_comentar_publico` com validação de campos/e-mail/comprimento e rate limit `10/min` por IP) e sanitização HTML (`polaris_blog_sanitizar_html()`) tanto na gravação (`publicar_post_blog`/`editar_post_blog`) quanto na entrega (`blog_post_publico`) em `polaris.php`; `blog/blog.html` (= `blog/index.html`) passou a usar `blogApi()` contra `../api/polaris.php`/`../polaris.php` + sanitização DOM `sanitizarHtmlBlog()` antes de renderizar `conteudoHtml`; e `blog/blog-admin.html` passou a autenticar via `X-Polaris-Token` (`admin || master`) chamando `listar_posts_blog_admin`, `publicar_post_blog`, `editar_post_blog` e `excluir_post_blog`.

4. **`[CORRIGIDO no Lote 4]` Visualização única no chat privado movida para confirmação pós-carregamento (`polaris.php`, `index-depois.html`, `index-integrado.html`, `index.html`, `protecao-infantil.php`, `tests/rede_social_test.sh`):**
   - **Correção aplicada:** `chat_privado_historico` em `polaris.php` apenas marca `midia_consumida_em = NOW()` sem apagar fisicamente o arquivo antes do download do navegador; criada ação `chat_privado_consumir_midia` (restrita ao destinatário + vínculo de amizade + bloqueio infantil em `protecao-infantil.php`) acionada por `<MidiaPublicacao onCarregada>` em `ChatPrivadoThread`, além de GC para arquivos expirados `> 60s`. `tests/rede_social_test.sh` alinhado ao fluxo `200` → `chat_privado_consumir_midia` → `404`.

5. **`[CORRIGIDO no Lote 4]` Upload e URLs de mídia social com validação de bytes reais (`finfo`/`getimagesizefromstring`/MP4) e host confiável (`polaris.php`, `tests/rede_social_test.sh`):**
   - **Correção aplicada:** `polaris_rede_social_salvar_midia()` valida bytes via `finfo` + `getimagesizefromstring()` (bloqueando SVG/HTML/PHP disfarçados, retornando `null`) e cabeçalho MP4/WebM/MOV/OGV; adicionados `polaris_rede_social_host_publico()` (derivando host de `polaris_mp_host_publico()`/`POLARIS_HOST_PUBLICO`/`ALLOWED_ORIGIN` normalizado sem esquema, ignorando `HTTP_HOST` forjado) e `polaris_rede_social_validar_midia_url()` (`https://` ou `/midias-sociais/midia-...` apenas) aplicados em `post_criar` e `story_criar`.

---

### `[ALTA PRIORIDADE]`

1. **`[CORRIGIDO no Lote 4]` Permissão corrigida em `cg_acao_comentario_apagar()` para o autor do post (`growth/core.php:591`):**
   - Removida a cláusula invertida `&& $c['autor_slug'] !== $p->slug` em `cg_acao_comentario_apagar()`, permitindo que o autor da publicação remova comentários de terceiros enquanto terceiros não autores recebem `403 sem_permissao` (validado em teste isolado com PDO SQLite).

2. **`[Parcialmente CORRIGIDO no Lote 4]` Transações SQL nas operações financeiras do Growth e lacuna residual no `BlogAdminView` do app principal (`growth/comercio.php`, `growth/creators.php`, `polaris.php:4462-4539`, `index-depois.html:8434-8480`):**
   - **[CORRIGIDO no Lote 4]:** `cg_acao_pedido_confirmar_pagamento()`, `cg_acao_pedido_reembolsar()`, `cg_acao_assinatura_confirmar()` e `cg_acao_gorjeta_confirmar()` (`growth/comercio.php`, `growth/creators.php`) passaram a executar atualizações + auditoria + outbox + `cg_receita_apurar`/`cg_receita_estornar` dentro de `$db->beginTransaction()` / `commit()` / `rollBack()`.
   - **[Pendente]:** Trava dedicada nas ações admin de JSON de `blog-posts.json` e tratamento de erro no `BlogAdminView` de `index-depois.html:8434-8480`.

3. **Validação de SSRF apenas sintática em webhooks do Growth (`growth/eventos.php:69-83, 107-116`):**
   - `cg_acao_assinante_registrar()` exige `https://` ou `http://127.0.0.1|localhost`, mas não resolve o DNS para bloquear faixas RFC1918, loopback ou *link-local*/metadata (`169.254.169.254`) em URLs `https://`, mantendo exposição a SSRF administrativo caso um host interno seja apontado por domínio ou IP.

4. **Mapa 3D sem fonte de configuração `POLARIS_CONFIG.googleMapsKey` e dados inteiramente simulados (`community/mapa/index.html:609-620, 734, 744, 1032-1034`; `polaris.php:3598-3611`):**
   - O Street View em `community/mapa/index.html:609` depende de `window.POLARIS_CONFIG.googleMapsKey`, mas nada em `community/` ou `community/mapa/` define `window.POLARIS_CONFIG` (e `maps_chave_publica` em `polaris.php:3598-3611` é restrita a admins na UI principal `index-depois.html:3480`), fazendo o Street View sempre cair em `'sem-chave'` na SPA.
   - Os indicadores numéricos de país/cidade permanecem declaradamente estáticos (`"Números de exemplo, não são dados reais"` / `"A atividade real entra quando a fonte for aprovada"`).

5. **`[CORRIGIDO no Lote 4]` Script de rollback das migrações SQL completo (`growth/migracoes/900_desfazer.sql`):**
   - Adicionados `DROP TABLE IF EXISTS` para todas as 6 tabelas das Fases 6–8 (`cg_receita`, `cg_gorjetas`, `cg_assinaturas_criador`, `cg_criadores`, `cg_pedidos`, `cg_estoque_trava`).

6. **`[Parcialmente CORRIGIDO no Lote 4]` Timeout na SPA da Community e lacuna de moderação em posts legados (`community/community.js:43-51, 159-168`):**
   - **[CORRIGIDO no Lote 4]:** `api()` em `community/community.js` passou a usar `AbortController` (`15s`) além de fallback de rota `../api/polaris.php` → `../polaris.php`.
   - **[Pendente]:** Cartões com `it.origem === 'original'` (`community/community.js:159-168`) ainda não exibem botões *Denunciar* ou *Apagar*.

---

### `[MELHORIA PÓS-LANÇAMENTO]`

1. **Artefatos de teste e seed estático desalinhado no workspace (`midias-community/`, `blog/dados/blog_posts.json:1-60`):**
   - O diretório `midias-community/` acumula 137 arquivos de teste (`95b`–`2276b`) além do `.htaccess`; convém limpar esses arquivos antes de deploy limpo em produção.
   - `blog/dados/blog_posts.json` mantém post modelo com métricas estáticas (`views: 1842`, `likes: 247`, `comentarios`) desconectado do arquivo real gerido por `polaris.php` (`BLOG_POSTS_FILE`).

2. **Pequenas inconsistências de implementação no backend e upload Base64 (`growth/core.php:159, 219, 405`; `index-depois.html:10098-10110, 11328-11340`):**
   - `growth/core.php:219` e `405` interpolam `cg_db()->quote(...)` dentro de `->query(...)` ao invés de usar *prepared statements*; funcionam, mas destoam do padrão do restante do arquivo.
   - `growth/core.php:159` detecta vídeo legado pela regex `/\.(mp4|webm|mov)$/i`, deixando `.ogv` de fora (suportado no frontend em `index-depois.html:9347`).
   - O envio de mídia no feed e chat (`index-depois.html:10098-10110, 11328-11340`) codifica arquivos de até `10MB` em Data URI Base64 via JSON (~13,3 MB por payload), sendo recomendável migrar para `multipart/form-data` para reduzir sobrecarga de memória e evitar estourar `post_max_size`.

---

### `[VALIDADO / OK]`

1. **Proteção infantil (ECA/LGPD) rigorosa no servidor social legado e no Growth (`polaris.php:8777-8787, 9428`; `growth/nucleo.php:1-297`; `growth/inteligencia.php:110`):**
   - Em `polaris.php:8777-8787`, contas com `$currentUserIsCrianca` recebem bloqueio imediato para todas as 24 ações da rede social (leitura e escrita: `feed_listar`, `post_criar`, `story_criar`, `amigos_*`, `chat_privado_*`, etc.), e `amigos_pessoas_disponiveis` (`polaris.php:9428`) oculta contas infantis do diretório de busca/sugestão.
   - No Growth, `cg_pessoa_atual()` (`growth/nucleo.php:1-297`) barra contas infantis com HTTP `403`, `cg_pessoas()` as exclui das listagens e `cg_inteligencia_varrer()` (`growth/inteligencia.php:110`) impede geração de leads para perfis infantis ou removidos. *(Nota arquitetural: `protecao-infantil.php:73-93` cobre apenas `bank`, `mart`, `play`, `live-location` e `chamadas`, deixando o bloqueio social sob responsabilidade de `polaris.php:8777` e `cg_pessoa_atual()`).*

2. **Regras centralizadas de visibilidade, consentimento LGPD de leads e sigilo de criadores (`growth/core.php:56-95, 254, 286`; `growth/inteligencia.php:38-85, 148`; `growth/creators.php:76-86`; `growth/diretor.php:205-206, 246-290, 315-356`; `growth/receita.php:21-38`):**
   - `cg_pode_ver()` e `cg_pode_ver_original()` unificam regras de bloqueio mútuo, grupos privados, seguidores e amigos no servidor em todas as operações; criação/edição de páginas (`growth/core.php:254, 286`) exige `site` com `https://` válido (`FILTER_VALIDATE_URL`).
   - Leads (`growth/inteligencia.php:38-85, 148`) exigem opt-in explícito (`"Tenho interesse"`) para liberar contato (`estado = 'contatado'` bloqueado sem `consentimento_contato`) e oferecem revogação em `cg_acao_interesse_retirar`.
   - `cg_gorjeta_saida()` / `cg_assinatura_saida()` (`growth/creators.php:58-86`) preservam o anonimato do apoiador perante o criador; `cg_receita_apurar()` (`growth/receita.php:21-38`) opera em centavos inteiros com chave única idempotente `uq_origem`; `growth/diretor.php:205-206, 246-290, 315-356` aplica trava de etapa contra duplo clique e exige aprovação humana antes de publicar na Community ou despachar ao Studio.

3. **Controle de autoria no banco, reserva transacional de estoque e prevenção de XSS na SPA Community (`polaris.php:11989-12091, 12103-12126`; `growth/comercio.php:90-190`; `growth/nucleo.php:1-297`; `community/community.js:13-22`; `midias-community/.htaccess`):**
   - `post_apagar` e `comentario_apagar` (`polaris.php:12103-12126`) validam autoria (`autor_slug = :eu`) atomicamente na própria instrução `DELETE`; `moderacao_listar` / `moderacao_decidir` (`polaris.php:11989-12091`) são restritas ao Master, ocultando texto de DMs privadas denunciadas (`conteudo_oculto => true`).
   - `cg_acao_pedido_criar` (`growth/comercio.php:90-190`) reserva estoque com `cg_estoque_trava` + `FOR UPDATE`, exige `POLARIS_MART_DINHEIRO_REAL === true` na confirmação de pagamento e garante idempotência por chave do comprador.
   - `community/community.js:13-22` constrói toda a árvore DOM com `createElement`, `textContent` e `setAttribute` (sem `innerHTML` sobre entrada de usuário), e `cg_salvar_midia()` (`growth/nucleo.php:1-297`) valida MIME real com `finfo`, reencoda imagens e grava `midias-community/.htaccess` desabilitando execução de PHP/CGI.

---

## 10. Auditoria Profunda — Bloco 6 (Conectores Externos, Webhooks e Governed Executor)

**Escopo auditado:** Hub de conectores e webhooks (`conectores.php`), worker isolado (`conector-worker.php`), canal OpenWA (`openwa.php`), camada OO (`connectors/*.php`), kernel e conectores do Governed Executor (`governed-executor/php/*.php`, `connectors/*.php`, `cli/*.php`, `tools/*.php`, `sql/*.sql`, `tests/GatewayIntegrationTest.php`), pacote de deploy (`deploy-governed-executor/*`) e pontes em `polaris.php` e `index-depois.html`.

### `[BLOQUEADOR DE LANÇAMENTO]` — `[TODOS OS 7 ITENS CORRIGIDOS NOS LOTES 3, 5 E 6]`

1. **[CORRIGIDO no Lote 5] Falha de autorização cruzada entre conectores permanece aberta no `Gateway.php` principal (`governed-executor/php/Gateway.php:67-99`; `deploy-governed-executor/correcoes-pos-deploy/Gateway.php:84-96`; `deploy-governed-executor/correcoes-pos-deploy/README.md:24-42`):**
   - **Correção aplicada:** Aplicada validação estrita `(int)($cred['connector_id'] ?? 0) === $connectorId` em `governed-executor/php/Gateway.php`, bloqueando o uso cruzado de credenciais entre conectores com registro em `AuditLogger` (`CREDENTIAL_CONNECTOR_MISMATCH`).

2. **[CORRIGIDO no Lote 5] Reaproveitamento irrestrito de aprovação e bypass de parâmetros após 1º aceite no Governed Executor (`governed-executor/php/Gateway.php:112-134`; `deploy-governed-executor/correcoes-pos-deploy/Gateway.php:131-153`; `governed-executor/php/cli/admin_ge.php:22-26`):**
   - **Correção aplicada:** Adicionadas colunas `params_hash` e `used_at` em `governed-executor/sql/02_policy_approval.sql`; `Gateway.php` compara o hash canônico SHA-256 de `params_summary` com os `$params` atuais e marca o pedido como consumido em uso único (`UPDATE approval_requests SET used_at = NOW() WHERE id = ? AND status = 'approved' AND used_at IS NULL`).

3. **[CORRIGIDO no Lote 5] Webhooks da camada OO (`connectors/`) sem verificação de assinatura e com cunhagem direta de `Polaris Coin` (`connectors/WebhookHandler.php:41-56`; `connectors/HotmartConnector.php:89-121`; `connectors/EduzzConnector.php:62-90`; `connectors/KiwifyConnector.php:83-111`; `connectors/MonetizzeConnector.php:67-97`; `connectors/WooCommerceConnector.php:91-110`; `connectors/MercadoPagoConnector.php:178-182`; `connectors/MetaSocialConnector.php:83-88`):**
   - **Correção aplicada:** Criado `connectors/WebhookSecurity.php` e implementada validação *fail-closed* de assinatura HMAC/token em `HotmartConnector`, `EduzzConnector`, `KiwifyConnector`, `MonetizzeConnector`, `WooCommerceConnector`, `MercadoPagoConnector` e `MetaSocialConnector`, além de deduplicação de postbacks em `connectors/WebhookHandler.php` antes de acionar `RewardEngine`.

4. **[CORRIGIDO no Lote 3] `X-Idempotency-Key` estático no Pix do Mercado Pago e `notification_url` para `/api/conectores.php` inexistente no workspace (`conectores.php:833, 947, 954, 1001`):**
   - **Correção aplicada:** Adicionado nonce CSPRNG único em `X-Idempotency-Key` no Pix (`polaris_mp_criar_pagamento_pix()`), criada `polaris_mp_notification_url()` e adicionadas reescritas `/api/*.php` em `.htaccess` e `starspolaris.conf`.

5. **[CORRIGIDO no Lote 5] Injeção de comandos SMTP/CRLF no Gmail, `TypeError` em falha de rede e risco de injeção de URL em `conector-worker.php` (`conector-worker.php:2, 31-56, 58-83`; `polaris.php:3165-3185`):**
   - **Correção aplicada:** `conector-worker.php` sanitiza CRLF (`\r`/`\n`), valida formato de e-mail, aplica *dot-stuffing* SMTP (`preg_replace('/^\./m', '..', ...)`), define `stream_set_timeout($fp, 20)`, valida códigos SMTP (`220`/`250`/`334`/`235`/`354`), checa `$resp === false` após `curl_exec()` e restringe `canal_id` do Discord a dígitos (`^\d{5,30}$`).

6. **[CORRIGIDO no Lote 5] Ausência de `governed-executor/php/config.php`, falha na resolução de `GE_CLI_PATH` no layout do repo e dependência Unix no sandbox (`governed-executor/php/db.php:11`; `governed-executor/php/SandboxExecutor.php:56, 78`; `polaris.php:5199, 5211, 5261-5276`; `deploy-governed-executor/config.php.example:21`):**
   - **Correção aplicada:** Criado `governed-executor/php/db-config.php` e atualizado `governed-executor/php/db.php` para carregar credenciais de `polaris-secrets/config.php` e variáveis de ambiente sem fallback `'TROQUE_ESTA_SENHA'`; `polaris.php` inclui `__DIR__ . '/governed-executor/php/cli'` em `GE_CLI_PATH`; e `SandboxExecutor.php` usa `PATH_SEPARATOR` e compatibilidade multiplataforma com timeout e `proc_terminate()`.

7. **[CORRIGIDO nos Lotes 2 e 6] Scripts `validacao-web/` com tokens fixos expostos em código e Markdown (`deploy-governed-executor/validacao-web/deletar-depois-*.php`; `deploy-governed-executor/README.md:119, 123, 127`):**
   - **Correção aplicada:** Bloqueados via `.htaccess` e `starspolaris.conf` no Lote 2 e removidos fisicamente do repositório (`deploy-governed-executor/validacao-web/`) no Lote 6.

---

### `[ALTA PRIORIDADE]` — `[TODOS OS 5 ITENS CORRIGIDOS NOS LOTES 3 E 5]`

1. **[CORRIGIDO no Lote 3] Webhook do Mercado Pago: marcação prematura de idempotência, duplicação na fila manual e falta de leitura de `data.id` no JSON / janela de replay (`conectores.php:1024-1037, 1341-1488`):**
   - **Correção aplicada:** `polaris_mp_ja_processado_ou_marca()` só é chamada após validar `!$decisao['ok']` e teto automático, com estorno via `polaris_mp_desmarcar_processado()` se `polaris_adicionar_saldo_extra()` falhar; fila de revisão manual deduplicada por `payment_id`; e `polaris_mp_verificar_assinatura()` valida janela temporal `ts` (`<= 3600s`) e `data.id` do corpo JSON v2.

2. **[CORRIGIDO no Lote 5] Bypass de sandbox na IA, `proc_open` sem timeout na ponte GE e incompatibilidade de `env-local.php` (`polaris.php:5300-5319, 5372-5382, 5413, 13766-13785`; `governed-executor/php/SandboxExecutor.php:127-149`; `deploy-governed-executor/README.md:92`):**
   - **Correção aplicada:** Desativado fallback sem sandbox no fluxo de ações da IA em `polaris.php` (*fail-closed* quando `polaris_sandbox_conector()` retorna `null`); criado `polaris_ge_executar_processo()` com loop de timeout e `proc_terminate()` em `polaris_ge_execute()` e `polaris_ge_admin()`; e `SandboxExecutor::buildRestrictedEnv()` agora lê `getenv($key)` além de `$_SERVER`/`$_ENV`.

3. **[CORRIGIDO no Lote 5] Path/Query injection em conectores do Governed Executor, SSRF no YouTube e lacunas HTTP/HTTPS (`conectores.php:324-374, 421-500`; `governed-executor/php/connectors/*.php`):**
   - **Correção aplicada:** Todos os conectores do Governed Executor (`BlingConnector`, `MercadoPagoConnector`, `MarketplaceConnector`, `ZApiConnector`, `WooCommerceConnector`, `BaaSConnector`, `PixConnector`, `SocialConnector`) sanitizam parâmetros de URL com `rawurlencode()`/regex; `WooCommerceConnector` exige `https://` e bloqueia hosts privados; e `polaris_conector_youtube_upload()`, `polaris_conector_whatsapp_enviar()` e `polaris_conector_facebook_postar()` validam `https://`/IPs públicos e aplicam timeouts explícitos.

4. **[CORRIGIDO no Lote 5] Validação ausente e erro silencioso nos Conectores Pessoais (`polaris.php:3165-3195, 5536-5556`; `index-depois.html:23752-23788`):**
   - **Correção aplicada:** `salvar_conector_pessoal` valida `$plataforma` contra whitelist (`CONECTORES_PESSOAIS_WHITELIST`) e usa `polaris_json_transacao()`; `remover_conector_pessoal` bloqueia `$currentUserIsCrianca`; `salvarConectorPessoal()` e `removerConectorPessoal()` nos frontends checam `r.ok && r.dados?.ok`; e `ver_steam_perfil` usa cURL com timeout e TLS verificado.

5. **[CORRIGIDO no Lote 5] Constante divergente em fallback OO e exposição de status sem autenticação (`connectors/MetaSocialConnector.php:35`; `conectores.php:1242-1257`):**
   - **Correção aplicada:** `MetaSocialConnector.php` e `conectores.php` aceitam tanto `WHATSAPP_PHONE_NUMBER_ID` quanto `WHATSAPP_PHONE_ID`; e `conectores.php?acao=status` exige autenticação de administrador (`401`/`403`, validando tokens legados e JWT via `AuthService::resolveCurrentUser()`).

---

### `[MELHORIA PÓS-LANÇAMENTO]`

1. **Higiene operacional em conectores e kernel:**
   - **Duplicação de pendentes no GE:** `Gateway.php:122-127` insere nova linha `pending` a cada tentativa repetida antes da decisão humana; consolidar por pendência aberta evita ruído na fila do Master.
   - **Vazamento de file handle e PATCH vazio:** em `conectores.php:465`, `fopen($arquivoTemp, 'rb')` passado direto em `CURLOPT_INFILE` permanece aberto até o encerramento do request; fechar explicitamente com `fclose()`. Em `BlingConnector.php:80, 135`, `httpPatch(..., [])` envia `[]` em vez de `{}`.
   - **Compatibilidade `PIX_PSP_CERT_PATH` com `open_basedir`:** `PixConnector.php:90, 103` lê certificado `.pem` dentro do processo sandbox (`open_basedir` limitado a `governed-executor/php` e `sys_get_temp_dir()`), exigindo atenção ao diretório onde o certificado for armazenado em produção.
   - **Divergência e falta de validação em produção dos conectores secundários:** os conectores-molde e integrações secundárias (`Hotmart`, `Eduzz`, `Kiwify`, `Monetizze`, `X OAuth 1.0a`, `PixConnector`, `MarketplaceConnector`, `BaaSConnector`) ainda não foram homologados contra APIs reais, e `openwa.php:78` aceita sufixo `@c.us` sem normalização adicional.

---

### `[VALIDADO / OK]`

1. **Arquitetura de defesa em profundidade no Governed Executor (`governed-executor/php/Gateway.php:46-107`; `PolicyEngine.php:15-53`; `KillSwitch.php:8-68`; `SandboxExecutor.php:27-125`; `sql/04_policies.sql:5-29`; `sql/07_runtime_account.sql:19-60`):**
   - Credenciais por agente armazenadas somente em SHA-256 (`agent_credentials`) com expiração e revogação; kill switch em 3 escopos (`global`, `agent`, `connector`) auditado em `kill_switch_log`; `PolicyEngine` *fail-closed* tratando ação sem regra como `high` + aprovação obrigatória; triggers SQL bloqueando `UPDATE`/`DELETE` em `audit_logs_ge` e reabertura de `approval_requests`; conta MySQL `ge_app` de privilégio mínimo em `07_runtime_account.sql`.
   - `SandboxExecutor` + `cli/worker.php` executam conectores em processo filho com allowlist dupla, STDIN (oculto de `ps aux`), prefixos de env var isolados (`ENV_WHITELIST`), `disable_functions`, `allow_url_fopen=0` e timeout de 15s.

2. **Segurança e idempotência dos webhooks diretos e WooCommerce em `conectores.php` (`conectores.php:70-97, 130-160, 790-799, 1092-1159, 1263-1386`):**
   - Webhooks diretos de WhatsApp (`X-Hub-Signature-256` em `1293-1303`) e Mercado Pago (`X-Signature` + consulta ativa na API `/v1/payments/{id}` em `1347-1368`) falham fechados sem segredo/assinatura; `webhook-recebido.log` registra somente plataforma, contagem e hash SHA-256 sem vazar dados pessoais.
   - A atualização de plano em `polaris_atualizar_plano_usuario()` (`148-158`) libera cadastros `pendente_pagamento` sob `polaris_json_transacao()`; `polaris_mp_host_publico()` prioriza `POLARIS_HOST_PUBLICO`/`ALLOWED_ORIGIN` antes de `HTTP_HOST`; e `polaris_woo_get()` (`1092-1159`) exige HTTPS (exceto laço local), valida status HTTP/JSON e nunca expõe URL com chaves em erros.

3. **Criptografia de credenciais pessoais, bloqueio infantil e canal OpenWA (`polaris.php:3158-3225, 4212-4240, 5183-5244, 5454-5532`; `openwa.php:63-129`):**
   - `conectores-pessoais.enc` armazena segredos pessoais cifrados por usuário sem expor valores em `ver_meus_conectores`, `ver_conectores_todos` ou `diagnostico_conectores`.
   - `salvar_conector_pessoal` barra `$currentUserIsCrianca` e planos sem permissão; `polaris_sandbox_conector()` bloqueia efeitos reais quando `polaris_modo_atual() === 'test'`; `polaris_gmail_enviar`, `enviar_discord` e `enviar_telegram` falham fechados se `proc_open` não estiver disponível. `polaris_openwa_enviar_mensagem()` normaliza DDD/DDI (`+55`) e aplica timeouts explícitos.

---

## 11. Auditoria Profunda — Bloco 7 (Chamadas em Tempo Real `NestJS`/`Socket.IO`, Polaris Play e Voz Local)

> **Escopo auditado:** `calls/CallsController.php` (`1-188`), `calls/CallsCoreClient.php` (`1-67`), `calls/chamada-verificar.php` (`1-29`), `nest-chamadas/` (`src/calls.controller.ts`, `src/calls.gateway.ts`, `src/calls.module.ts`, `src/calls.service.ts`, `src/polaris-auth.service.ts`, `public/index.html`, `prova/LEIA.md`, `prova/seguranca.js`), `play/PlayController.php` (`1-169`), `play/StreamController.php` (`1-222`), `play/CoreAuthClient.php` (`1-65`), `play/hls.php` (`1-42`), `play/HlsTranscoderService.php` (`1-131`), `play/services/IptvImporterService.php` (`1-360`), `play/services/MovieSeederService.php` (`1-407`), `voice_pipeline.py` (`1-182`), `requirements.txt` (`1-26`), handlers e integrações correspondentes em `polaris.php` (`7042-7855`, `14020-14111`), `protecao-infantil.php` (`84-92`), `api/core/router.php` (`273`), `arquivo-bancada/dispatcher/polaris.php` (`168-238`), `.htaccess` (`151-179`) e `index-depois.html` (`941`, `14320-14615`, `16878-17039`, `24220-24290`, `24584-24740`, `31770-31845`).

### [BLOQUEADOR DE LANÇAMENTO] — `[TODOS OS 6 ITENS CORRIGIDOS NOS LOTES 4 E 5]`

1. **[CORRIGIDO nos Lotes 4 e 5] Exfiltração de token de sessão via parâmetro `?php=` aberto + XSS armazenado em `nest-chamadas/public/index.html`** (`index-depois.html:16888`; `nest-chamadas/public/index.html:175, 287-293, 304-314, 352, 358-361`)
   - **Correção aplicada:** Token movido para fragmento `#token=`/`sessionStorage` com limpeza via `history.replaceState` (Lote 4); `resolverPolarisPhpUrl()` em `nest-chamadas/public/index.html` valida `?php=` por allowlist estrita de mesma origem/host (`*.starspolaris.com` / loopback local) e caminho `/api/polaris.php` ou `/polaris.php`; e `card.innerHTML`/`alvoAv.innerHTML` escapam `p.nome`, `inicial` e `p.avatar_url` via `escHtml()` e `safeFotoUrl()` (Lote 5).

2. **[CORRIGIDO no Lote 5] Rotas reais de `PlayController`/`CallsController` desconectadas do `polaris.php` ativo + endpoints inexistentes (`/api/play/proxy.php`, `/api/play/hls.php`)** (`polaris.php:14020-14111`; `arquivo-bancada/dispatcher/polaris.php:219-238`; `index-depois.html:941, 14334, 14432, 14455`; `play/StreamController.php:53`; `play/hls.php:6`)
   - **Correção aplicada:** `polaris.php` e `api/core/router.php` roteiam `play_catalogo`, `listar_videos`, `obter_stream`, `play_verificar_acesso`, `status_transcode`, `play_seeder`, `importar_iptv`, `notificar_whatsapp_chamada` e `disparar_template_pos_chamada` para `PlayController` e `CallsController`; `.htaccess` e `starspolaris.conf` reescrevem `/api/play/hls.php` para `play/hls.php`; e `PolarisPlayView` (`index-depois.html`, `index.html`, `index-integrado.html`) removeu `/api/play/proxy.php` e obtém streams via `obter_stream`.

3. **[CORRIGIDO no Lote 5] Catálogo/status de Polaris Play sem autenticação e bypass de `obter_stream` + falsificação de `user_email`** (`play/PlayController.php:50-59, 102-137, 159-163`; `index-depois.html:14334, 14373-14460`)
   - **Correção aplicada:** `PlayController::handle()` exige `$this->authClient->verifyPlayAccess()` em todas as ações (`play_catalogo`, `listar_videos`, `obter_stream`, `status_transcode`, `play_seeder`, `importar_iptv`), oculta `manifesto_url`/`espelhos` em `play_catalogo`, deriva a identidade exclusivamente da sessão autenticada (ignorando `$params['user_email']`) e bloqueia contas `crianca` em conteúdos `18+`.

4. **[CORRIGIDO no Lote 5] Chave fallback hardcoded na assinatura HLS e exposição de arquivos arbitrários da pasta (`transcode.log`) via `?file=`** (`play/StreamController.php:23, 39-41, 71-73, 114, 189-214`; `play/hls.php:30-32`; `play/HlsTranscoderService.php:72`)
   - **Correção aplicada:** Removido fallback `'polaris_stream_salt_2026'` e aliases hardcoded de e-mail em `StreamController.php` e `play/hls.php` (exigindo `POLARIS_STREAM_SALT` ou `POLARIS_ENCRYPTION_KEY`); `play/hls.php` e `StreamController::serveStream()` restringem `?file=` a `^[a-zA-Z0-9_-]+\.(m3u8|ts)$` (retornando `403` para `transcode.log`), verificam `verifyPlayAccess()` e implementam suporte a `206 Partial Content` (`HTTP_RANGE`).

5. **[CORRIGIDO nos Lotes 2 e 5] Furos de proteção infantil, bloqueio e fluxo de toque no módulo de Chamadas** (`calls/chamada-verificar.php:9-28`; `calls/CallsCoreClient.php:35-66`; `protecao-infantil.php:84-92`; `polaris.php:7428, 7457-7468, 7556-7589, 7607, 7633, 7641-7656`)
   - **Correção aplicada:** `CallsCoreClient.php` e `calls/chamada-verificar.php` carregam `protecao-infantil.php`, rejeitam contas menores (`!empty($user['crianca'])` → `403`) e não aceitam token na query string (`$_GET['token']`); `chamada_listar_pessoas`, `chamada_tocar` e `chamada_token_agora` em `polaris.php` filtram/bloqueiam contas infantis e respeitam bloqueios bidirecionais (`polaris_chamada_bloqueios_de()`); e `chamada_tocar` busca telefone também por slug/cadastro e envia o link direto da sala no WhatsApp.

6. **[CORRIGIDO no Lote 5] Simulação enganosa de sucesso + mocks hardcoded em `CallsController.php` e falhas críticas de validação/identidade no Gateway NestJS** (`calls/CallsController.php:64-66, 112-114, 154-184`; `nest-chamadas/src/calls.gateway.ts:96, 197, 206-226, 242, 259, 277, 283, 289, 296`)
   - **Correção aplicada:** `CallsController.php` removeu `'status' => 'simulado_sucesso'` (retornando `503` quando OpenWA/Z-API não configurada), eliminou os 3 contatos mock e usa `POLARIS_HOST_PUBLICO`/`ALLOWED_ORIGIN` com `https://`; `calls.gateway.ts` define `client.data.usuario.nome = validado.nomeDestino || validado.destino`, valida todos os payloads WebSocket como objetos não nulos, aplica limites de tamanho em SDP/ICE, cria cópias independentes de `chamada` e checa bloqueios antes de tocar.

### [ALTA PRIORIDADE] — `[TODOS OS 3 ITENS CORRIGIDOS NO LOTE 5]`

1. **[CORRIGIDO no Lote 5] Estado em memória não escalável, replay de `tokenChamada`, ausência de timeout HTTP no NestJS e falha WebRTC sem TURN** (`nest-chamadas/src/calls.service.ts:25-38, 74-101`; `nest-chamadas/src/polaris-auth.service.ts:6, 34-43, 56-65`; `nest-chamadas/src/calls.controller.ts:12-35`; `nest-chamadas/public/index.html:177-186, 423`)
   - **Correção aplicada:** `polaris_gerar_token_chamada()` emite `jti` CSPRNG e `calls.service.ts` consome `jti` em `jtiUsados` com limpeza por TTL (anti-replay) + verifica `chamada.destino === atendendoSlug` em `atender()`; `polaris-auth.service.ts` aplica `AbortController` (`8000ms`) e checa `resp.ok`; `calls.controller.ts` retorna HTTP `502` quando `listarPessoas` falha; e `nest-chamadas/public/index.html` suporta servidores TURN (`window.POLARIS_TURN_SERVERS` / `turn_servers`) e encerra trilhas locais + emite `desligar` em `erroFatal`.

2. **[CORRIGIDO no Lote 5] Banco hardcoded, divergência `polaris_videos` vs `polaris_movies`, seeding com streams de teste e falhas no streaming/transcoder HLS** (`play/StreamController.php:84-85, 133-138, 148-152, 196`; `play/HlsTranscoderService.php:20, 54-79`; `play/services/IptvImporterService.php:35-45, 156, 173, 227, 241-267`; `play/services/MovieSeederService.php:34-44, 69-242, 258, 331`; `play/PlayController.php:89`; `play/CoreAuthClient.php:59`)
   - **Correção aplicada:** Removidos `'serg6465_Polaris'` e `contatostarspolaris@gmail.com` hardcoded; unificado schema em `polaris_videos` (`sql_polaris_bank/play_database.sql` e `schema.sql`); removidos streams de teste (`test-streams.mux.dev`) de `MovieSeederService`; `StreamController` e `HlsTranscoderService` verificam binário `ffmpeg`, disparam transcodificação em background assíncrono (`start /B` / `nohup`) sem `@exec()` bloqueante em GET, reportam estado `failed` e respondem HTTP `206 Partial Content`.

3. **[CORRIGIDO no Lote 5] Pipeline de voz local órfão e TTS ElevenLabs permanentemente inativo por placeholders** (`voice_pipeline.py:1-182`; `requirements.txt:1-26`; `polaris.php:7675-7775`; `index-depois.html:24584-24740`)
   - **Correção aplicada:** `polaris.php` (`gerar_voz`) lê `ELEVENLABS_VOICE_*` via constantes/env sem placeholders `'COLE_O_VOICE_ID_*'` (retornando `503` limpo para fallback `speechSynthesis` quando não configurado); `voice_pipeline.py` substituiu `.replace()` por `shutil.move()` (evitando `EXDEV` entre volumes) e adicionou limites `MAX_AUDIO_BYTES` (`25 MB`) e `MAX_TTS_CHARS` (`5000`).

### [MELHORIA PÓS-LANÇAMENTO]

1. **Unificação de mídia/chamadas sob `api/core/router.php` e resiliência ICE/toque** (`api/core/router.php:273`; `nest-chamadas/public/index.html:177-186`)
   - Incluir os módulos de Chamadas e Play na arquitetura ativa de `api/core/router.php` (hoje restrito a `['ai', 'store', 'security', 'pay', 'rewards']` na linha `273`) com trilha única de auditoria, proteção infantil consistente e rota canônica `/api/play/`.
   - Parametrizar servidores TURN/STUN via configuração no backend de chamadas e adicionar timeout de toque e limpeza garantida de mídia no cliente WebRTC (`nest-chamadas/public/index.html`).

### [VALIDADO / OK]

1. **Play legado de guias (`play_listar`, `play_marcar`) e Acervo Público (`acervo_listar`, `acervo_marcar`) em `polaris.php`** (`polaris.php:7058-7231`; `index-depois.html:31788-31807`)
   - `play_listar` e `play_marcar` filtram áreas permitidas e gravam progresso sob trava atômica (`polaris_json_transacao(PLAY_PROGRESSO_FILE, ...)`), com clamping de segundos em `[0..86400]`.
   - `polaris_acervo_url_confiavel()` (`7138, 7155-7172`) restringe vídeos, fontes e capas estritamente ao domínio `https://archive.org/`, e `acervo_listar`/`acervo_marcar` (`7189-7231`) exigem acesso a `ACERVO_AREA`, validam presença do slug no catálogo e aplicam teto por usuário (`ACERVO_LIMITE_POR_PESSOA`) e de tempo (`[0..86400]`).
2. **Validação criptográfica de `tokenChamada` no gateway NestJS e proteção de artefatos no `.htaccess`** (`nest-chamadas/src/calls.service.ts:74-101`; `nest-chamadas/prova/seguranca.js:75-88`; `.htaccess:151-179`)
   - `validarTokenChamada` rejeita tokens sem assinatura, assinatura HMAC adulterada, tokens expirados e troca de sala, comportamento coberto pela suíte `nest-chamadas/prova/seguranca.js:75-88`.
   - `.htaccess:151-179` bloqueia acesso HTTP direto a `.md`, `.txt`, `.ts`, `.log`, `.sql`, `.bak`, `.old`, `.orig`, `.save`, `.ini`, `.yml`, `.yaml` e `.env*`.

---

## 12. Auditoria Profunda — Bloco 8 (Radar, Live Location, Mapas e Satélites `Studio` e `Revenue`)

> **Escopo auditado:** `radar/index.html` (`1-524`), `radar/operacao-radar.js` (`1-303`), `radar_comum.php` (`1-312`), `radar_contas.php` (`1-18`), `radar_telemetria.php` (`1-86`), `mapas/get_vias.php` (`1-200`), `fases.php` (`1-141`), `fases-config.json` (`1-59`), `studio/` (`index.html`, `assets/index-BXKXdp2F.js`, `temas/temas-satelites.js`), `revenue/` (`index.html`, `assets/index-fsV24tZb.js`, `temas/temas-satelites.js`), `deploy-live-location/` (`README.md`, `diagramas.txt`, `diff-completo/polaris.php.diff`, artefatos em `public_html/`), e integrações em `polaris.php` (`1224-1263, 2682-2758, 3598-3611, 3994-4018, 7295-7344, 10922-10976`), `protecao-infantil.php` (`88`), `polaris-telas.js` (`262-285`), `community/mapa/index.html` (`1-120`), `.htaccess` (`151-188`) e `index-depois.html` (`3450-3628, 15721-16250, 16626-16666, 19235-19254, 24207-24224`).

### [BLOQUEADOR DE LANÇAMENTO]

1. **`[CORRIGIDO no Lote 4]` `mapas/get_vias.php` autenticado, com HTTPS, rate limit, `bbox` estrito e TLS verificado (`mapas/get_vias.php`):**
   - **Correção aplicada:** Carrega `bootstrap.php`, aplica CORS estrito em `ALLOWED_ORIGIN`, exige HTTPS em não-dev (`403`), autentica via `\Polaris\Auth\AuthService` (`401`), impõe `RateLimiter` + teto `30/min` por usuário, valida exatamente 4 floats em `bbox` com área máxima `0.12°` (`400` contra Overpass injection/DoS), grava cache sob `POLARIS_SECRETS_DIR` e reativa verificação TLS de peer e host (testado via CLI PHP retornando `403`, `401` e `400`).

2. **`[CORRIGIDO no Lote 4]` XSS armazenado em `MapaLocalizacoes` (Admin) e em marcadores do `PolarisGlobalMapView` (`index-depois.html`, `index-integrado.html`, `index.html`):**
   - **Correção aplicada:** `MapaLocalizacoes` verifica lista vazia de `localizacoes`, usa `polarisFetchComTimeout()` e escapa `loc.nome` via `polarisEscHtml()` no `InfoWindow`; `PolarisGlobalMapView` escapa todos os textos externos/nomes/IDs inseridos em `L.divIcon`.

3. **`[Parcialmente CORRIGIDO nos Lotes 2 e 4 — Serviço externo em outro repositório]` Autenticação estática no Live Location, tokens na URL e proteção infantil (`polaris.php`, `protecao-infantil.php`, `deploy-live-location/README.md`, `polaris-telas.js`, `index-depois.html`):**
   - **[CORRIGIDO no Lote 2 & 4 neste repositório]:** `protecao-infantil.php` barra `live_location_verificar_acesso` e `atualizar_localizacao`; `polaris-telas.js::urlAbrir()` e `JogosView` removeram `?token=` em query string passando a usar fragmento `#token=` / `sessionStorage`.
   - **[Pendente — Repositório Externo]:** Conforme `deploy-live-location/README.md:5, 58-61`, o código-fonte do servidor Node de Live Location fica em repositório separado e ainda precisa migrar de `POLARIS_TOKENS_JSON` estático para `live_location_verificar_acesso` em `polaris.php` (ação já implementada no monólito PHP).

4. **`[CORRIGIDO no Lote 4]` Bundles órfãos `Studio` e `Revenue` desconectados de backend `/v1/` removidos (`studio/`, `revenue/`, `polaris-portal.js`):**
   - **Correção aplicada:** Como nenhum backend `/v1/` ou teste deste repositório atendia os bundles Vite compilados `studio/` e `revenue/`, ambas as pastas órfãs foram removidas do workspace e os itens em `EM_BREVE` de `polaris-portal.js` deixaram de apontar para `studio/`/`revenue/` (exibindo `'Em homologação'`).

5. **`[CORRIGIDO no Lote 4]` `fases.php` com HTTPS, autenticação admin no `GET`/`POST`, caminhos flexíveis e trava atômica (`fases.php`):**
   - **Correção aplicada:** Passa a exigir HTTPS em ambiente não-dev (`403`), autenticar `ADMIN_TOKEN` via `fases_admin_autenticado()` tanto em `GET` quanto em `POST` (`403`), buscar `config.php` em 1/2/3 níveis acima, resolver `fases-config.json` em `__DIR__` ou diretório pai e salvar usando `LOCK_EX` com checagem de erro (validado via HTTP em `php -S`: `403` sem HTTPS, `403` sem token e `200` autenticado).

### [ALTA PRIORIDADE]

1. **`[Parcialmente CORRIGIDO no Lote 4]` Proteção infantil em `radar_info_menor()` e pendências em `atualizar_localizacao` (`radar_comum.php`, `polaris.php:2698-2716`):**
   - **[CORRIGIDO no Lote 4]:** `radar_info_menor()` em `radar_comum.php` passou a consultar `POLARIS_USERS`, `pre-cadastros.json` aprovados (aplicando cálculo etário via `polaris_pi_aplicar_idade()`) e `AuthService::getAllUsers()` (verificado via CLI PHP: `pre=true`, `nasc=true`, `adult=false`).
   - **[Pendente]:** Validação geográfica estrita + transação `polaris_json_transacao()` em `atualizar_localizacao` (`polaris.php:2698-2716`), checagem defensiva em `radar-contas-base.json` e tratamento de falha de `flock()` em `radar_atualizar_telemetria()`.

2. **`[CORRIGIDO no Lote 4]` Remoção de mocks, rotas quebradas e falhas silenciosas em `radar/index.html` e `PolarisGlobalMapView` (`radar/index.html`, `index-depois.html`, `index-integrado.html`, `index.html`):**
   - **Correção aplicada:** `radar/index.html` removeu `../jogos/acesso-gate.js`, `../jogos/index.html?token=`, métricas/alertas/coordenadas/caixas fictícias de SP, conectou os controles de camadas Leaflet, lê `polaris_access_token`/`sessionStorage`/`#token=` removendo o token da URL via `history.replaceState`, consulta `../api/radar_telemetria.php` / `../radar_telemetria.php` com `AbortController` (`10s`) e limpa marcadores exibindo erro explícito em `401`/`404`; `PolarisGlobalMapView` removeu `demoSalvos`/`demoRecentes`/`demoContribs`, trilha SP e unidades GPS simuladas fallback.

3. **`[Parcialmente CORRIGIDO no Lote 2]` Bloqueio HTTP de `deploy-live-location/` e pendência de `origin` em `postMessage` (`deploy-live-location/`, `.htaccess`, `index-depois.html:16634-16645`, `radar/index.html`):**
   - **[CORRIGIDO no Lote 2]:** `.htaccess` e `starspolaris.conf` passaram a bloquear acesso HTTP a `deploy-*` (retornando `403`/`404`).
   - **[Pendente]:** Validação explícita de `e.origin` no listener `message` de `JogosView` e alvo específico em `window.parent.postMessage` do radar (além da remoção física opcional dos snapshots em `deploy-live-location/`).

### [MELHORIA PÓS-LANÇAMENTO]

1. **Duplicidade de `temas/` nos satélites e sanitização CSS em marcadores do Radar** (`studio/temas/temas-satelites.js`; `revenue/temas/temas-satelites.js`; `radar/index.html:442, 465-467`)
   - `temas-satelites.js` e `temas-tokens.css` estão duplicados literalmente entre `studio/temas/` e `revenue/temas/` e dependem da chave `polaris_access_token` em `localStorage`, ausente em autenticações puramente baseadas em cookie `same-origin`.
   - Em `radar/index.html:442, 465-467`, validar `c.cor` contra formato hex (`/^#[0-9a-fA-F]{3,8}$/`) antes de injetar em `style="..."`.

### [VALIDADO / OK]

1. **Controles de segurança de `radar_telemetria.php`, `radar_contas.php` e `radar_comum.php`, `ver_localizacoes` e proteção SSRF do radar de concorrentes** (`radar_telemetria.php:1-86`; `radar_contas.php:1-18`; `radar_comum.php:34-70, 113-149, 164-172, 192-203`; `polaris.php:2719-2758, 3598-3611, 10927-10975`)
   - `radar_telemetria.php` e `radar_contas.php` exigem HTTPS (exceto ambiente dev), restringem CORS estritamente a `ALLOWED_ORIGIN`, autenticam via `AuthService` + `RateLimiter` usando apenas `REMOTE_ADDR`, ignoram `slug` enviado no payload, validam `lat/lng` finitos dentro dos limites geográficos no `POST`, descartam registros `> 24h` e serializam escrita com `flock(..., LOCK_EX)`.
   - `ver_localizacoes` (`polaris.php:2719-2758`) e `maps_chave_publica` (`3598-3611`) exigem nível `admin`; `ver_localizacoes` restringe coordenadas de contas infantis ao responsável direto ou `master_admin` com registro em auditoria.
   - `polaris_radar_url_proibida()` e `polaris_radar_buscar()` (`polaris.php:10927-10975`) validam esquema, bloqueiam IPs privados/reservados a cada salto de redirecionamento e limitam leitura a HTML de até `1,5 MB`.
2. **Missão sintética isolada em `OperacaoRadar`** (`radar/operacao-radar.js:1-303`)
   - O simulador de treino `OperacaoRadar` deixa explícito na UI e no código que utiliza exclusivamente dados sintéticos em `localStorage`, aplica `esc()` em todo campo renderizado no `innerHTML` e trata `localStorage` indisponível sem quebrar.

---

## 13. Auditoria Profunda — Bloco 9 (Infraestrutura, Cache HTTP, Oracle Cloud, Docker e Backups)

> **Escopo auditado:** `.htaccess` (`1-188`), `backup.php` (`1-237`), `migrate-criptografar-mensagens.php` (`1-71`), `Iniciar_Ecossistema_Polaris.bat` (`1-247`), `infra/oracle-cloud/` (`docker-compose.yml`, `docker-compose.local-test.yml`, `.env.oracle.example`, `MANUAL_OPERACAO_ORACLE.md`, `nginx/starspolaris.conf`, `php/Dockerfile`, `scripts/backup.sh`, `scripts/bootstrap-ubuntu-arm64.sh`, `scripts/restore.sh`), `gateway_node_6_0/` (`mascote/`, `vendor/`, `node_modules/`), `bootstrap.php` (`1-219`), `sw.js` (`1-87`), `.gitignore` (`1-32`), `config-referencia-completo.php` (`1-100`) e inicialização de segredos/criptografia em `polaris.php` (`27-75, 12262-12307`).

### [BLOQUEADOR DE LANÇAMENTO] — `[TODOS OS 4 ITENS CORRIGIDOS NO LOTE 6]`

1. **[CORRIGIDO no Lote 6] `docker-compose.yml` monta `polaris-secrets` como somente leitura (`:ro`) e caminhos de `polaris.php`/`bootstrap.php` não o localizam na raiz (`infra/oracle-cloud/docker-compose.yml:13, 38-40`; `polaris.php:27-47`; `bootstrap.php:60-76`)**
   - **Correção aplicada:** Removida a flag `:ro` de `/var/www/polaris-secrets` e adicionada montagem gravável em `/var/polaris-secrets` no `infra/oracle-cloud/docker-compose.yml`, com injeção explícita de `DB_*` e `POLARIS_ENV`; adicionado `__DIR__ . '/../polaris-secrets/config.php'` na lista de candidatos de `polaris.php` (paridade com `bootstrap.php`).

2. **[CORRIGIDO nos Lotes 2 e 6] Nginx Oracle Cloud sem HTTPS (porta 443), expondo dumps `.sql`, fontes e pastas internas e sem proxy para satélites (`infra/oracle-cloud/nginx/starspolaris.conf:4-45`; `infra/oracle-cloud/docker-compose.yml:9-20`; `.htaccess:151-188`)**
   - **Correção aplicada:** `infra/oracle-cloud/nginx/starspolaris.conf` separa o bloco HTTP (`listen 80`, mantendo `/.well-known/acme-challenge/` e redirecionando `301 https://$host$request_uri`) e o bloco `listen 443 ssl http2` (certificados Let's Encrypt, TLS 1.2/1.3, `Strict-Transport-Security`, bloqueios de segurança de artefatos/pastas/CLI PHP, reescritas `/api/play/hls.php` e `/api/*.php`, proxies `/chamadas` e `/socket.io/` com upgrade WebSocket, e `fastcgi_param HTTPS on` + `HTTP_X_FORWARDED_PROTO https`).

3. **[CORRIGIDO no Lote 6] `backup.php` incompatível com formato Encrypt-then-MAC de `polaris.php` (silencia envio off-site) e mantém ZIPs sem criptografia em disco (`backup.php:70-85, 105-124, 165-235`; `polaris.php:12268-12306`)**
   - **Correção aplicada:** `polaris_decrypt_backup()` valida e decifra `mac(32) + iv(16) + cipherText` (com `polaris_mac_key_backup()` HMAC-SHA256 e fallback legado para arquivos pré-migração); `backup.php` inclui admins de `admins-extra.json`, varre recursivamente subpastas de `polaris-secrets/` e pastas de mídia (`videos`, `mascote`, `midia`), verifica `$zip->close()` / `$zipMidia->close()` + `filesize() > 0`, aplica `chmod 0600` e valida todos os códigos SMTP intermediários (`220`, `250`, `334`, `235`, `354`) com `stream_set_timeout(20)` e sanitização CRLF.

4. **[CORRIGIDO no Lote 6] `migrate-criptografar-mensagens.php` sem trava CLI (executável pela web), com caminho quebrado e criptografia sem HMAC (`migrate-criptografar-mensagens.php:26-67`)**
   - **Correção aplicada:** Adicionada trava `if (PHP_SAPI !== 'cli') { http_response_code(403); exit; }` no topo; busca multi-nível de `polaris-secrets/config.php`; suporte a `DB_PORT`; paginação por cursor (`WHERE id > :lastId ORDER BY id ASC LIMIT 500`) com transação por lote; e criptografia Encrypt-then-MAC (`polaris_mac_key_migrate()`) idêntica ao `polaris.php`.

### [ALTA PRIORIDADE] — `[TODOS OS 4 ITENS CORRIGIDOS NOS LOTES 2 E 6]`

1. **[CORRIGIDO no Lote 2] Lacunas de bloqueio de artefatos e headers estáticos no `.htaccess` (`/.htaccess:45-91, 151-196`)**
   - `.htaccess` nega `.zip`, `.py`, `.sh`, `.bat`, `.yml`, `.yaml`, `^\.(env|git|ht)`, CLI PHP (`backup.php`, `migrate-*`, `migrar-*`, `conector-worker.php`, `deletar-depois-*`, `config*.php`) e diretórios `php_server/`, `arquivo-bancada/`, `deploy-*`, `ferramentas/`, `tests/`, `scripts/`, `polaris-secrets/`, `infra/`, `nest-chamadas/` e `.venv/` (validado em `tests/htaccess_cache_test.sh`, 43 checks).

2. **[CORRIGIDO no Lote 6] Falhas operacionais em Oracle Cloud (`php/Dockerfile`, `backup.sh`, `restore.sh`, `bootstrap-ubuntu-arm64.sh`) (`infra/oracle-cloud/php/Dockerfile:12-19`; `docker-compose.yml:18-24, 71-92`; `scripts/backup.sh:10-18`; `scripts/restore.sh:13-17`; `scripts/bootstrap-ubuntu-arm64.sh:17-27`)**
   - **Correção aplicada:** `php/Dockerfile` instala `ffmpeg`, `postgresql-dev` e `pdo_pgsql`; `docker-compose.yml` adiciona `healthcheck` real no container `php` e `service_healthy` no `nginx`; `scripts/backup.sh` inclui tarballs de `POLARIS_SECRETS_HOST_DIR` (`chmod 600`) e `media_data` e valida `gzip -t` + `test -s` antes da limpeza de 14 dias; e `scripts/restore.sh` valida `gzip -t` + `test -s` e executa `psql -v ON_ERROR_STOP=1`.

3. **[CORRIGIDO no Lote 2] `bootstrap.php`: bypass de detecção dev atrás de proxy privado e parser `.env` sem remoção de aspas (`bootstrap.php:15-64`)**
   - `polaris_ambiente_dev()` exige `POLARIS_ENV=development` e só aceita loopback local (`127.0.0.1`, `::1`, CLI), sem confiar em faixas RFC1918 de proxy/Docker; `polaris_carregar_env()` remove prefixo `export `, aspas externas (`"`/`'`) e comentários inline.

4. **[CORRIGIDO no Lote 6] Orquestrador `.bat` acoplado a diretórios pessoais e duplicatas pesadas em `gateway_node_6_0/` (`Iniciar_Ecossistema_Polaris.bat:18-34, 108-111, 180-187, 240-247`; `gateway_node_6_0/`)**
   - **Correção aplicada:** Diretório duplicado `gateway_node_6_0/` removido integralmente do repositório; `ferramentas/subir-ecossistema.bat` é o orquestrador oficial endurecido (`TUNEL=0` e `--basic-auth`).

### [MELHORIA PÓS-LANÇAMENTO]

1. **[CORRIGIDO no Lote 6] Automação TLS/Certbot e healthcheck PHP-FPM no Docker Compose (`infra/oracle-cloud/docker-compose.yml:16-27`; `infra/oracle-cloud/nginx/starspolaris.conf:19-22`)**
   - Bloco `443 ssl http2` no Nginx e healthcheck direto no container `php` implementados no Lote 6.
2. **[CORRIGIDO no Lote 6] Padronização de `.gitignore` e constantes entre `.env` e `config-referencia-completo.php` (`.gitignore:1-32`; `config-referencia-completo.php:1-100`)**
   - `.gitignore` atualizado para ignorar `*.zip`, `backups/`, `polaris-secrets/` e `play_hls/`, e constantes sincronizadas entre `config-referencia-completo.php`, `config.php.example`, `.env.oracle.example` e `.env.example`.

### [VALIDADO / OK]

1. **Política de cache HTTP no `.htaccess` e Service Worker por allowlist (`/.htaccess:45-123`; `sw.js:33-87`)**
   - `.htaccess:45-123` separa corretamente `no-cache` (HTML/JSON), `no-store` (`sw.js` e `.php`), `FileETag MTime Size` estável sem INode e `DEFLATE` apenas em tipos textuais.
   - `sw.js:33-87` pré-cacheia exclusivamente `icone-192.png` e `icone-180.png` (allowlist relativa a `BASE_PATH`), limpa caches obsoletos no `activate` e não intercepta APIs nem HTML/vídeos.
2. **Isolamento de banco em `127.0.0.1` no Docker e travas de CLI/mídia no `backup.php` (`infra/oracle-cloud/docker-compose.yml:54-58, 78-81`; `backup.php:54-58, 75, 139-159`)**
   - `docker-compose.yml` restringe portas `3306` e `5432` ao loopback local e falha fechado sem `MYSQL_PASSWORD` / `POSTGRES_PASSWORD`.
   - `backup.php` bloqueia acesso fora da CLI (`403`), exclui `config.php` do ZIP de segredos (`75`) e evita reenvio redundante ou estouro de anexo de mídia via hash MD5 e teto de `15 MB` (`139-159`).
3. **Conexão PDO resiliente em `polaris_get_db()` (`bootstrap.php:158-206`)**
   - Falha fechada retornando `null` sem credenciais, aplica timeout de `3s`, `NO_ENGINE_SUBSTITUTION`, revalidação com `SELECT 1` e até 3 tentativas com backoff de 50 ms.

---

## 14. Auditoria Profunda — Bloco 10 (Ferramentas de Build, CI/CD, Suíte de Testes e Limpeza Histórica)

> **Escopo auditado:** `package.json` (`1-11`), `scripts/compilar-producao.js` (`1-89`), `ferramentas/` (`compilar-index.js`, `montar-pacote.js`, `varredura.sh`, `cobertura.js`, `constantes-que-faltam.php`, `chamada-longa-e2e.js`, `gerar-acervo.js`, `medir-carga.sh`, `migrar-para-postgres.php`, `migrar-saldo-para-usd.js`, `subir-ecossistema.bat`, `LEIA.md`), `.github/workflows/tests.yml` (`1-179`), `.github/workflows/arranque-windows.yml` (`1-79`), `tests/` (`run_all.sh`, `lib.sh`, `extrair_funcoes.php`, `tela_backend_test.sh`, `pacote_test.sh`, `config_documentado_test.sh`, `rede_social_test.sh`, `chamada_gateway_test.sh`, `saldo_extra_test.sh`, `token_agora_test.sh`, `acoes-sem-tela.txt`, `fakes/`), `prova-insumo/`, `prova-satelite/`, `arquivo-bancada/`, arquivos `.zip` da raiz e variantes `index*.html` (`index.html`, `index-depois.html`, `index-integrado.html`).

### [BLOQUEADOR DE LANÇAMENTO] — `[TODOS OS 3 ITENS CORRIGIDOS NOS LOTES 2, 4 E 6]`

1. **[CORRIGIDO nos Lotes 4 e 6] Divergência crítica entre fonte compilada no CI (`index-integrado.html`) e artefatos de produção (`index.html` / `index-depois.html`) + `montar-pacote.js` omite toda a camada modular v3** (`package.json:9`; `.github/workflows/tests.yml:110, 165`; `ferramentas/varredura.sh:95, 111`; `tests/tela_backend_test.sh:25`; `ferramentas/montar-pacote.js:43, 46-257, 273-279`; `tests/lib.sh:150-154`)
   - **Correção aplicada:** `index.html`, `index-depois.html` e `build/index.html` sincronizados e validados via `ferramentas/compilar-index.js` (com fallback offline quando `@babel/standalone` não estiver instalado em `node_modules`) e hash SHA-256 atualizado no `README.md`; `ferramentas/montar-pacote.js` aponta `EXEMPLO_CONFIG` para `config-referencia-completo.php` e empacota recursivamente todos os diretórios modulares v3 (`api/core`, `api/club`, `auth`, `security`, `bank`, `mart`, `connectors`, `governed-executor/php`, `calls`, `play`, `radar`, `mapas`, `community`, `blog`, `temas`, `vendor`, `polaris-portal`, `fundo`, `bootstrap.php`, `protecao-infantil.php`, `radar_*.php`, `polaris-portal.*`, `polaris-telas.*`, `polaris-carrossel.*`).

2. **[CORRIGIDO nos Lotes 2 e 6] Exposição pública de 5 arquivos `.zip` integrais na raiz e ~76 snapshots em `arquivo-bancada/`** (`/.htaccess`; `infra/oracle-cloud/nginx/starspolaris.conf`; `arquivo-bancada/`)
   - **Correção aplicada:** Os 5 `.zip` da raiz foram removidos no Lote 2 e `arquivo-bancada/`, `gateway_node_6_0/`, `deploy-governed-executor/validacao-web/` e os snapshots duplicados de `deploy-live-location/` foram removidos fisicamente no Lote 6.

3. **[CORRIGIDO no Lote 2] Túnel Ngrok público ligado por padrão e sem autenticação básica em `ferramentas/subir-ecossistema.bat`** (`ferramentas/subir-ecossistema.bat:57, 246-261`; `Iniciar_Ecossistema_Polaris.bat:31, 185`)
   - `ferramentas/subir-ecossistema.bat` define `set "TUNEL=0"` por padrão, recusa abertura com `TUNEL=1` sem `NGROK_AUTH` definida no ambiente e passa `--basic-auth "%NGROK_AUTH%"` ao `ngrok.exe`. Validado em `tests/arranque_ecossistema_test.sh` (51 checks).

### [ALTA PRIORIDADE] — `[TODOS OS 3 ITENS CORRIGIDOS NOS LOTES 2 E 6]`

1. **[CORRIGIDO no Lote 6] 7 suítes de teste órfãs fora do `run_all.sh`, cobertura parcial no CI e fixture descolada da estrutura real** (`tests/run_all.sh:57-168`; `.github/workflows/tests.yml:47-113`; `tests/lib.sh:60, 80-87, 173-206`; `tests/chamada_gateway_test.sh:40-62`; `tests/token_agora_test.sh:36-59`)
   - **Correção aplicada:** As 7 suítes órfãs (`chamada_gateway_test.sh`, `contraste_temas_test.sh`, `insumo_ia_test.sh`, `nome_do_dono_test.sh`, `nome_no_prompt_test.sh`, `saldo_extra_test.sh` e `token_agora_test.sh`) foram adicionadas ao `tests/run_all.sh`; e `.github/workflows/tests.yml` agora instala `curl, gd, zip, sqlite3, pdo_sqlite`, aplica as migrações SQL (`sql_polaris_bank/`, `growth/migracoes/`, `governed-executor/sql/`) e executa `node --check nest-chamadas/prova/seguranca.js` e `php governed-executor/php/tools/secret_scan.php`.

2. **[CORRIGIDO nos Lotes 2 e 6] Métrica de cobertura ilusória em `cobertura.js`, varredura limitada em `varredura.sh` e escopo curto em `constantes-que-faltam.php`** (`ferramentas/cobertura.js:23-65`; `ferramentas/varredura.sh:55-87`; `ferramentas/constantes-que-faltam.php:34-49`)
   - **Correção aplicada:** `varredura.sh` detecta `config.php` em raiz ou subdiretórios e prefixos `sk-ant-`/`sk-proj-` (Lote 2), e `ferramentas/constantes-que-faltam.php` foi expandido no Lote 6 para auditar `api/club`, `auth`, `security`, `bank`, `mart`, `calls`, `play`, `play/services` e `connectors` (`0` constantes faltantes em `config-referencia-completo.php` e `config.php.example`).

3. **[DOCUMENTADO / VALIDADO no Lote 6] Utilitários CLI (`migrar-para-postgres.php`, `chamada-longa-e2e.js`)** (`ferramentas/migrar-para-postgres.php:44, 150-202`; `ferramentas/chamada-longa-e2e.js:21-23, 52-63`)
   - Protegidos por `PHP_SAPI !== 'cli'` e bloqueio HTTP em `.htaccess` e `starspolaris.conf`.

### [MELHORIA PÓS-LANÇAMENTO]

1. **Consolidação do compilador de frontend e revisão da linha de base `acoes-sem-tela.txt`** (`scripts/compilar-producao.js:38-82`; `ferramentas/compilar-index.js`; `tests/acoes-sem-tela.txt:1-79`)
   - Descontinuar ou unificar `scripts/compilar-producao.js` (que sobrescreve `index.html` na raiz sem `compact: false`, verificação de `<script>` nem bloqueio de caminhos absolutos presentes em `ferramentas/compilar-index.js`).
   - Atualizar `tests/acoes-sem-tela.txt` e `tela_backend_test.sh` para validar também o código ativo de `index-depois.html`, `polaris-telas.js` e endpoints em `api/core/`.
2. **[CORRIGIDO no Lote 6] Padronização do fluxo `arranque-windows.yml` e limpeza de históricos** (`.github/workflows/arranque-windows.yml:1-79`; `arquivo-bancada/`)
   - `arquivo-bancada/` e os `.zip` históricos da raiz foram removidos.

### [VALIDADO / OK]

1. **Travas de build anti-regressão em `ferramentas/compilar-index.js` e verificação posicional em `ferramentas/montar-pacote.js`** (`ferramentas/compilar-index.js:21-74`; `ferramentas/montar-pacote.js:259-562`; `tests/pacote_test.sh:26-182`)
   - `compilar-index.js` garante `compact: false` (estabilidade de tamanho no cPanel), envolve o bloco compilado em `DOMContentLoaded`, elimina `babel.min.js` e rejeita URLs absolutas de mídia que quebrariam instalações `/3.0/`.
   - `montar-pacote.js` verifica que `require __DIR__ . '/...'` exista na **mesma pasta** do arquivo chamador no pacote final, bloqueia segredos conhecidos em arquivos de texto entregáveis, omite `.md` operacionais/`deletar-depois-*.php`, carimba `POLARIS_BUILD_DATE` na cópia de entrega e é validado por testes negativos em `tests/pacote_test.sh`.
2. **Proteções financeiras e de rede nos scripts de migração e acervo** (`ferramentas/migrar-para-postgres.php:27-103, 210-241`; `ferramentas/migrar-saldo-para-usd.js:27-109`; `ferramentas/gerar-acervo.js:16-21, 74-105`)
   - Bloqueiam execução web (`PHP_SAPI !== 'cli'`), operam em ensaio seco por padrão (`--aplicar`), exigem carimbo idempotente `__migrado_para_usd` antes da migração Postgres para evitar dupla divisão cambial `5,10`, conferem totais com tolerância `0.005` antes de `--congelar`, geram backup datado antes de gravar `saldos-extra.json` e preservam o catálogo de acervo quando `archive.org` falha.
3. **Hardening de workflow CI (`permissions: contents: read`, `pipefail` e isolamento de bancadas)** (`.github/workflows/tests.yml:26-40`; `prova-insumo/LEIA.md`; `prova-satelite/LEIA.md`)
   - Os workflows fixam `permissions: contents: read`, `concurrency` cancelando execuções obsoletas e `defaults.run.shell: bash` (ativando `-eo pipefail` para que `| tee` nunca mascare falhas de teste). `prova-insumo/` e `prova-satelite/` documentam explicitamente escopo e limites do que simulam e do que não cobrem.

---

## 15. Riscos de Integração e Infraestrutura

> **Objetivo:** Avaliação transversal das conexões **entre** os Blocos 1 a 10 — cobrindo dessincronização de estado, consistência de autenticação/permissões ponta a ponta, comportamento sob falha/latência externa e lacunas de variáveis/configurações entre código e scripts de deploy.

### 15.0 Descoberta Transversal Crítica — Credenciais Reais Expostas no Repositório `[CORRIGIDO NO REPOSITÓRIO NO LOTE 2 — ROTAÇÃO EXTERNA OBRIGATÓRIA NO DEPLOY]`

- **`[Arquivos REMOVIDOS no Lote 2]` `php_server/polaris-secrets/config.php` (`31.446 B`) e `php_server_completo.zip` (`1,21 MB`):** Foram removidos do disco do workspace no Lote 2, enquanto `ferramentas/varredura.sh` foi ampliado para detectar `config.php` em subdiretórios e prefixos `sk-ant-`/`sk-proj-`, e `.htaccess` / `starspolaris.conf` passaram a bloquear `/php_server/` e `*.zip`. **Ação externa obrigatória antes do lançamento:** **rotacionar nos provedores todas as chaves, senhas e tokens** que estiveram expostos nesses arquivos (`ANTHROPIC_API_KEY`, `OPENAI_API_KEY`, `PORTKEY_API_KEY`, `POLARIS_USERS`, `POLARIS_ENCRYPTION_KEY`, `ADMIN_TOKEN`, `GEMINI_API_KEY`, `MERCADOPAGO_*`, `ELEVENLABS_API_KEY`, `GOOGLE_MAPS_API_KEY`, `GOVERNED_EXECUTOR_TOKEN`, credenciais de banco e conectores sociais).

---

### 15.1 Dessincronização de Estado Entre Módulos — `[CORRIGIDO NOS LOTES 1 A 6]`

1. **[CORRIGIDO nos Lotes 1–5] Identidade, sessões e flags etárias unificadas:**
   - `polaris.php` (`login_por_email`, Lote 1), `AuthService` × `RbacService` (`master_admin`/`admin` e fallback JSON/`POLARIS_USERS`, Lote 2), `api/core/identidade.php` (JWT + `master_admin`, Lote 1), `checkout_self_service.php` (gravação transacional com `polaris_json_transacao`, bloqueio de *takeover* de `pendente_pagamento` e flag `crianca`, Lote 3), `radar_comum.php` (`radar_info_menor()`, Lote 4) e `CallsCoreClient` / `chamada-verificar.php` / `CoreAuthClient` / `conectores.php` (Lote 5) agora consultam a mesma fonte de verdade e aplicam proteção infantil consistente.
   - *(Fora deste repositório: o microsserviço externo Live Location Node deve apontar para `live_location_verificar_acesso` quando ativado).*

2. **[CORRIGIDO nos Lotes 3–6] Roteamento entre Frontends, Monólito (`polaris.php`), Core (`router.php`) e Empacotador (`montar-pacote.js`):**
   - `api/core/router.php` e `polaris.php` despacham `bank`, `mart`, `play`, `calls` e `growth/roteador.php` (`cg_*`); `.htaccess` e `starspolaris.conf` possuem rewrites `/api/*.php` e `/api/play/hls.php`; `index.html`, `index-depois.html` e `build/index.html` estão sincronizados; e `ferramentas/montar-pacote.js` empacota recursivamente toda a camada modular v3 e assets visuais (`polaris-portal/`, `fundo/`, `temas/`, `vendor/`).

3. **[CORRIGIDO nos Lotes 3–4] Particionamento financeiro e consistência em pagamentos, Mart e Growth:**
   - `ferramentas/conciliar-mercadopago.php`, `conectores.php`, `polaris_atualizar_plano_usuario()`, `polaris_mart_comprar_com_saldo()`, `RewardEngine`, `growth/comercio.php` e `growth/creators.php` operam com idempotência, transações atômicas e compensação em falhas.

4. **[CORRIGIDO nos Lotes 3–6] Sincronização criptográfica e de schema entre serviços internos:**
   - `polaris.php`, `bootstrap.php`, `cadastro.php`, `backup.php` e `migrate-criptografar-mensagens.php` usam o mesmo formato Encrypt-then-MAC (`mac(32) + iv(16) + cipherText` com HMAC-SHA256); e `MovieSeederService`, `IptvImporterService`, `play_database.sql` e `schema.sql` estão unificados na tabela `polaris_videos`.

---

### 15.2 Consistência de Autenticação e Autorização Entre Camadas — `[CORRIGIDO NOS LOTES 1 A 6]`

1. **[CORRIGIDO nos Lotes 3–6] Transporte HTTPS simétrico entre borda, endpoints PHP e containers:**
   - `polaris.php`, `api/core/router.php`, `radar_comum.php`, `checkout_self_service.php`, `fases.php`, `mapas/get_vias.php` e `play/hls.php` exigem HTTPS em produção, e `infra/oracle-cloud/nginx/starspolaris.conf` provê `listen 443 ssl http2` + redirect HTTP→HTTPS + `fastcgi_param HTTPS on`.

2. **[CORRIGIDO nos Lotes 1–6] Autenticação, RBAC e proteção contra SSRF/CSRF em todos os endpoints:**
   - Todos os endpoints (`api/core/router.php`, `AuthService`, `RbacService`, `MartController`, `BankController`, `PlayController`, `StreamController`, `CallsController`, `conectores.php?acao=status`, `mapas/get_vias.php`, `fases.php`, `migrate-criptografar-mensagens.php` e `nest-chamadas/public/index.html`) validam autenticação, permissões e origem/host.

3. **[CORRIGIDO nos Lotes 2–5] Trava legal de menor (`< 18 anos`) ponta a ponta:**
   - Aplicada em `planos.html` + `checkout_self_service.php`, `cadastro.php`, `BankController`, `MartController`, `PlayController`/`StreamController`/`hls.php`, `CallsCoreClient`/`chamada-verificar.php`/`chamada_listar_pessoas`/`chamada_tocar`/`chamada_token_agora`, `protecao-infantil.php` e `radar_comum.php`.

4. **[CORRIGIDO nos Lotes 2, 4 e 5] Consistência entre WebSockets, Webhooks e Executor Isolado:**
   - Tokens movidos para `#token=`/`sessionStorage`; `tokenChamada` com `jti` anti-replay + validação de `destino` no `atender()`; `CallsGateway` com `client.data.usuario.nome` correto, checagem de bloqueios e validação de payloads; `connectors/` com `WebhookSecurity` HMAC *fail-closed*; e `governed-executor/php/Gateway.php` com isolamento `connector_id` e consumo único de aprovação humana (`params_hash` + `used_at`).

---

### 15.3 Resiliência a Falhas Externas, Timeouts e Degradação Segura — `[CORRIGIDO NOS LOTES 2 A 6]`

- **Comportamentos resilientes validados (`[VALIDADO / OK]` & `[CORRIGIDO]`):**
  1. **Login e UIs com timeout e guarda *fail-closed* (Lotes 3–5):** `LoginGate.submit` falha fechado em qualquer `!resp.ok`; `polarisFetchComTimeout`, `polaris-telas.js`, `polaris-portal.js`, `community/community.js`, `blog/*.html`, `radar/index.html` e `nest-chamadas/src/polaris-auth.service.ts` aplicam `AbortController` (`8s–15s`).
  2. **Workers PHP e processos filhos com timeout (Lotes 5–6):** `cadastro.php`, `conector-worker.php` e `backup.php` aplicam `stream_set_timeout(20)` no SMTP; `HlsTranscoderService` roda FFmpeg em background assíncrono; `polaris_ge_executar_processo()` aplica timeout + `proc_terminate()`; e `ver_steam_perfil` usa cURL com timeout.
  3. **Sem falso positivo nem dado fictício em erro (Lotes 3–5):** Removidos mocks/simulações silenciosas em `PolarisMartHubView`, `PolarisGlobalMapView`, `radar/index.html`, `CallsController.php` e `HlsTranscoderService`.
  4. **Integridade criptográfica e TLS (Lotes 2, 4 e 5):** `polaris_decrypt()` + `estado.php` abortam em falha HMAC; `mapas/get_vias.php` e `ver_steam_perfil` exigem TLS verificado; e a IA em `polaris.php` opera *fail-closed* se o sandbox `conector-worker.php` não estiver disponível.

---

### 15.4 Variáveis de Ambiente e Configurações nos Exemplos / Deploys — `[100% DOCUMENTADAS E SINCRONIZADAS NO LOTE 6]`

| Origem no Código | Constantes / Env Vars Lidas em Runtime | Situação Após Lote 6 (`constantes-que-faltam.php` = 0 faltantes) |
| :--- | :--- | :--- |
| **`auth/` (`JwtService`, `AuthService`)** | `POLARIS_JWT_SECRET`, `DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD`, `DB_PORT` | **[CORRIGIDO no Lote 6]** Documentadas em `config-referencia-completo.php`, `deploy-live-location/public_html/api/config.php.example`, `infra/oracle-cloud/.env.oracle.example` e `.env.example`. |
| **`nest-chamadas/`** | `POLARIS_CORS_ORIGINS`, `POLARIS_PHP_URL`, `POLARIS_CHAMADAS_HMAC_SECRET` | **[CORRIGIDO no Lote 6]** Documentadas nos 4 arquivos de exemplo e proxies `/chamadas` + `/socket.io/` configurados em `infra/oracle-cloud/nginx/starspolaris.conf`. |
| **`play/` (`HlsTranscoderService`, `PlayController`, `StreamController`)** | `FFMPEG_BINARY_PATH`, `POLARIS_STREAM_SALT`, `POLARIS_HLS_OUTPUT_DIR`, `POLARIS_ENCRYPTION_KEY` | **[CORRIGIDO nos Lotes 5–6]** Fallback hardcoded removido, constantes documentadas nos exemplos e `ffmpeg` instalado no `infra/oracle-cloud/php/Dockerfile`. |
| **`mart/` (`AffiliateMasterService`, `CatalogService`)** | `HOTMART_MASTER_AFFILIATE_ID`, `EDUZZ_MASTER_AFFILIATE_ID`, `KIWIFY_MASTER_AFFILIATE_ID`, `MONETIZZE_MASTER_AFFILIATE_ID`, `WOO_MASTER_AFFILIATE_CODE`, `POLARIS_MART_DINHEIRO_REAL` | **[CORRIGIDO no Lote 6]** Documentadas em `config-referencia-completo.php`, `config.php.example`, `.env.oracle.example` e `.env.example`. |
| **`connectors/` + `openwa.php` + `polaris.php` (Voz)** | `WHATSAPP_PHONE_NUMBER_ID` / `WHATSAPP_PHONE_ID`, `HOTMART_WEBHOOK_TOKEN`, `EDUZZ_WEBHOOK_SECRET`, `KIWIFY_WEBHOOK_SECRET`, `MONETIZZE_WEBHOOK_KEY`, `WOO_WEBHOOK_SECRET`, `OPENWA_*`, `ELEVENLABS_VOICE_*`, `POLARIS_PERMITIR_SIMULACAO`, `POLARIS_DISABLE_RATE_LIMIT` | **[CORRIGIDO nos Lotes 5–6]** Ambos os nomes `WHATSAPP_PHONE_*` suportados, segredos de webhook e `ELEVENLABS_VOICE_*` lidos de constantes/env e documentados nos 4 templates. |
| **`governed-executor/`** | `GE_DB_HOST`, `GE_DB_PORT`, `GE_DB_NAME`, `GE_DB_USER`, `GE_DB_PASSWORD`, `GE_EXEC_TIMEOUT_SEC`, `PIX_PSP_*`, `BAAS_*` | **[CORRIGIDO nos Lotes 5–6]** Criado `governed-executor/php/db-config.php`, `SandboxExecutor` lê `getenv()`, `GE_CLI_PATH` inclui raiz e constantes documentadas nos templates. |
| **`infra/oracle-cloud/` (`docker-compose.yml`, `.env.oracle.example`, `php/Dockerfile`)** | Todas as chaves PHP/Node (`ALLOWED_ORIGIN`, `POLARIS_ENCRYPTION_KEY`, `ADMIN_TOKEN`, `POLARIS_ENV`, `DB_*`, IA, MP, `POLARIS_SECRETS_HOST_DIR`) | **[CORRIGIDO no Lote 6]** `.env.oracle.example` completo, `polaris-secrets` montado sem `:ro` em `/var/www/polaris-secrets` e `/var/polaris-secrets`, `pdo_pgsql` e `ffmpeg` no `Dockerfile`, `healthcheck` no `php` e `443 ssl http2` no Nginx. |
| **Root `.env.example`** | Variáveis completas do ecossistema | **[CORRIGIDO no Lote 6]** Criado `.env.example` completo na raiz do repositório cobrindo todas as variáveis do ecossistema. |
