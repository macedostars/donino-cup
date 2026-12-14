<?php
// ============================================================
// CONECTORES.PHP — implementações reais, aguardando credencial + fio
// ============================================================
// Todas as 11 funções abaixo (WhatsApp, Instagram, TikTok, YouTube,
// Facebook, LinkedIn, X, Hotmart, Eduzz, Kiwify, Monetizze) têm código
// real de chamada às APIs — não são mais stubs. Nenhuma foi testada
// contra uma API de verdade (não há credencial real disponível neste
// ambiente); confiança por conector documentada no comentário de cada
// função. Até a credencial ser colada no config.php, todas retornam
// "não configurado", sem quebrar nada e sem fingir que funcionam.
//
// Como ativar um conector, quando tiver a credencial:
// 1. Cola a credencial no config.php (linha indicada em cada bloco abaixo)
// 2. Testa a função correspondente contra a API real
// 3. Confirma que o fio no polaris.php (ação correspondente) já existe —
//    se não existir, essa é uma etapa separada, não coberta por este arquivo.
// ============================================================

// As portas de estado. Este arquivo é um ponto de entrada por si só — a
// MercadoPago chama /api/conectores.php direto, sem passar pelo
// polaris.php — então precisa das portas tanto quanto ele. Enquanto tinha
// cópias próprias do jeito antigo, a correção do gasto duplo valia na
// SAÍDA do dinheiro e não valia na ENTRADA, que é justamente aqui.
// Um require de irmão que não existe mata o PHP antes de qualquer saída:
// o navegador recebe 500 com ZERO byte, sem uma palavra do que faltou.
// Foi assim que o cadastro caiu depois de um upload em que o estado.php
// da RAIZ do site ficou pra trás (ele vai em DOIS lugares: raiz e api/).
//
// A checagem fica ANTES do require, e o require continua literal de
// propósito: o montador do pacote lê justamente essa linha pra fechar o
// fecho de dependências. Esconder o caminho numa variável cegaria a
// trava que existe pra impedir este mesmo erro.
if (!file_exists(__DIR__ . '/estado.php')) {
    http_response_code(500);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['error' => 'Falta o arquivo estado.php na pasta "' . basename(__DIR__) . '" do site. Ele vai em DOIS lugares no pacote: a raiz e api/ — suba a cópia da raiz.'], JSON_UNESCAPED_UNICODE);
    exit;
}
require_once __DIR__ . '/estado.php';

// Mesmo resolvedor de api/core/identidade.php e polaris.php — primeiro
// candidato é o caminho de sempre (deploy na raiz), segundo cobre um
// deploy em pasta separada (ex.: starspolaris.com/3.0/), que soma mais
// 1 nível a essa mesma conta.
$polarisConectoresConfigCandidatos = [
    __DIR__ . '/../polaris-secrets/config.php',
    __DIR__ . '/../../polaris-secrets/config.php',
    __DIR__ . '/../../../polaris-secrets/config.php',
];
$polarisConectoresConfigEncontrado = null;
foreach ($polarisConectoresConfigCandidatos as $polarisConectoresConfigCandidato) {
    if (file_exists($polarisConectoresConfigCandidato)) { $polarisConectoresConfigEncontrado = $polarisConectoresConfigCandidato; break; }
}
if ($polarisConectoresConfigEncontrado === null) {
    http_response_code(500);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['error' => 'Configuração não encontrada.']);
    exit;
}
require_once $polarisConectoresConfigEncontrado;
// Guardado com !defined() porque este arquivo às vezes já roda incluído
// de dentro do polaris.php (modo POLARIS_CONECTORES_SO_FUNCOES), que já
// define essa mesma constante antes de incluir este arquivo — definir de
// novo sem checar geraria aviso de "constante já definida".
if (!defined('POLARIS_SECRETS_DIR')) {
    define('POLARIS_SECRETS_DIR', dirname($polarisConectoresConfigEncontrado));
}

// ------------------------------------------------------------
// LOG DE WEBHOOK — metadado, nunca o corpo.
//
// Achado de segurança real, corrigido na outra linha do projeto e
// trazido pra cá na unificação: este arquivo gravava o corpo CRU do
// webhook. Payload da Meta (WhatsApp/Instagram/Facebook) traz nome,
// telefone e o texto da mensagem de uma pessoa de verdade — tudo isso ia
// em claro pra um arquivo que nunca rotacionava. Fica fora do
// public_html, então não era baixável pela web; ainda assim é dado
// pessoal acumulando sem prazo, em backup e ao alcance do suporte da
// hospedagem.
//
// O caminho aqui NÃO é o da origem. Lá era __DIR__ . '/../../polaris-secrets',
// dois níveis fixos — que funciona na raiz e quebra calado na instalação
// /3.0/, onde o segredo fica três níveis acima. POLARIS_SECRETS_DIR já
// resolve as duas profundidades, e é o que este projeto usa em todo o
// resto. Portada a lógica, não o caminho.
if (!defined('WEBHOOK_LOG_FILE'))        define('WEBHOOK_LOG_FILE', POLARIS_SECRETS_DIR . '/webhook-recebido.log');
if (!defined('WEBHOOK_LOG_MAX_BYTES'))   define('WEBHOOK_LOG_MAX_BYTES', 512 * 1024);
if (!defined('WEBHOOK_LOG_MAX_LINHAS'))  define('WEBHOOK_LOG_MAX_LINHAS', 1000);
function polaris_webhook_log_append($linha) {
    if (file_exists(WEBHOOK_LOG_FILE) && @filesize(WEBHOOK_LOG_FILE) > WEBHOOK_LOG_MAX_BYTES) {
        $linhasAtuais = @file(WEBHOOK_LOG_FILE, FILE_IGNORE_NEW_LINES) ?: [];
        $linhasMantidas = array_slice($linhasAtuais, -WEBHOOK_LOG_MAX_LINHAS);
        @file_put_contents(WEBHOOK_LOG_FILE, implode("\n", $linhasMantidas) . "\n", LOCK_EX);
    }
    @file_put_contents(WEBHOOK_LOG_FILE, date('c') . ' | ' . $linha . "\n", FILE_APPEND | LOCK_EX);
}

header('Content-Type: application/json; charset=utf-8');

function polaris_conector_configurado($constante) {
    return defined($constante) && trim(constant($constante)) !== '' && strpos(constant($constante), 'COLE_') !== 0;
}

// ------------------------------------------------------------
// Duplicado de propósito (não erro de cópia): estas 3 peças também
// existem em polaris.php, mas o webhook da MercadoPago chega direto
// aqui, sem passar pelo dispatch de ações (nem tem X-Polaris-Token —
// quem chama é a MercadoPago, não uma pessoa logada). "require polaris.php"
// daqui dispararia toda a checagem de HTTPS/token dele, que não se
// aplica a um webhook. Mesma estrutura de dado (planos-usuarios.json,
// saldos-extra.json) que polaris.php usa — se um dos dois lados mudar
// de formato, o outro precisa mudar junto.
// ------------------------------------------------------------
if (!function_exists('polaris_ler_planos_usuarios')) {
    define('PLANOS_DEFINICAO_WEBHOOK', [
        'free' => true, 'pro' => true, 'plus' => true, 'premium' => true,
    ]);
    function polaris_ler_planos_usuarios() {
        return polaris_json_ler(POLARIS_SECRETS_DIR . '/planos-usuarios.json');
    }
    function polaris_atualizar_plano_usuario($slug, $novoPlano) {
        if (!array_key_exists($novoPlano, PLANOS_DEFINICAO_WEBHOOK)) return false;
        polaris_json_transacao(POLARIS_SECRETS_DIR . '/planos-usuarios.json',
            function ($planos) use ($slug, $novoPlano) {
                $planos[$slug] = $novoPlano;
                return [$planos, null];
            });

        // LIBERAR O ACESSO, NÃO SÓ O PLANO.
        // Esta metade faltava aqui, e só aqui. Quem compra direto pela
        // /planos.html sem ter conta nasce com status 'pendente_pagamento'
        // (checkout_self_service.php) — e a resolução de token no
        // polaris.php SÓ aceita 'aprovado'. A cópia desta função que vive
        // no polaris.php faz as duas coisas; esta fazia só a primeira.
        //
        // E é esta que roda no pagamento: o webhook da MercadoPago chega
        // direto neste arquivo, sem carregar o polaris.php (ver o
        // comentário do bloco acima), então function_exists() é false e a
        // definição que vale é esta. O resultado era o pior possível: o
        // dinheiro entrava, o plano era gravado, a tela de retorno lia
        // planos-usuarios.json e dizia "confirmado" — e a pessoa era
        // recusada no login com "Seu acesso ainda não foi aprovado".
        //
        // Pra quem já tinha conta (upgrade), o status já é 'aprovado' e
        // isto é um no-op silencioso. Transação em vez de ler-gravar solto
        // porque webhook pode chegar em paralelo.
        polaris_json_transacao(POLARIS_SECRETS_DIR . '/pre-cadastros.json',
            function ($precadastros) use ($slug) {
                foreach ($precadastros as &$pc) {
                    if (($pc['slug'] ?? null) === $slug && ($pc['status'] ?? '') === 'pendente_pagamento') {
                        $pc['status'] = 'aprovado';
                        $pc['aprovado_em'] = time();
                    }
                }
                unset($pc);
                return [$precadastros, null];
            });

        return true;
    }
    // Este é o crédito de dinheiro do webhook. Ler-somar-gravar solto aqui
    // significava que dois pagamentos aprovados quase juntos podiam
    // creditar um só — e a correção feita no polaris.php não alcançava
    // esta cópia.
    // Cópia morta: estado.php (incluído na linha 40) define a canônica, que
    // já grava a linha do extrato. Fica atrás da guarda como marca de onde
    // ela morava — uma cópia ligada ao extrato e outra solta seria pior que
    // nenhuma: o extrato mostraria consumo sem a recarga que o financiou.
    if (!function_exists('polaris_adicionar_saldo_extra')) {
    function polaris_adicionar_saldo_extra($slug, $valor) {
        [, $novoSaldo] = polaris_json_transacao(POLARIS_SECRETS_DIR . '/saldos-extra.json',
            function ($saldos) use ($slug, $valor) {
                $saldos[$slug] = round(($saldos[$slug] ?? 0) + $valor, 4);
                return [$saldos, $saldos[$slug]];
            });
        return $novoSaldo;
    }
    }
    // Mesma trilha de ver_auditoria (polaris.php) — duplicada aqui pelo
    // mesmo motivo das 3 funções acima. 'quemSlug' aqui nunca é uma
    // pessoa logada, é sempre 'webhook-mercadopago'.
    function polaris_registrar_auditoria($quemSlug, $acao, $detalhe = '', $nivelConfirmacao = 'token') {
        $entrada = [
            'quem' => $quemSlug, 'acao' => $acao, 'detalhe' => $detalhe,
            'nivel_confirmacao' => $nivelConfirmacao, 'ts' => time(),
            'ip' => $_SERVER['REMOTE_ADDR'] ?? 'desconhecido',
        ];
        polaris_json_transacao(POLARIS_SECRETS_DIR . '/auditoria.json',
            function ($log) use ($entrada) {
                $log[] = $entrada;
                return [array_slice($log, -1000), null];
            });
    }
}

// Fundo de Infra: reserva automática de FUNDO_INFRA_PERCENTUAL de todo
// pagamento aprovado (mesma trava de idempotência do resto do webhook —
// só é chamada quando polaris_mp_ja_processado_ou_marca() já confirmou
// 'novo', nunca em reenvio). polaris.php só LÊ esse arquivo (KPI Fundo
// de Infra, dashboard_executivo); quem escreve é sempre este webhook.
if (!defined('FUNDO_INFRA_PERCENTUAL')) { define('FUNDO_INFRA_PERCENTUAL', 0.30); }
function polaris_fundo_infra_reservar($valorReservado) {
    $arq = POLARIS_SECRETS_DIR . '/fundo-infra.json';
    $fp = @fopen($arq, 'c+');
    if (!$fp) return null;
    if (!flock($fp, LOCK_EX)) { fclose($fp); return null; }
    $conteudo = stream_get_contents($fp);
    $dados = $conteudo ? (json_decode($conteudo, true) ?: []) : [];
    if (!is_array($dados)) $dados = [];
    $dados['disponivel'] = round(($dados['disponivel'] ?? 0) + $valorReservado, 2);
    ftruncate($fp, 0);
    rewind($fp);
    fwrite($fp, json_encode($dados));
    fflush($fp);
    flock($fp, LOCK_UN);
    fclose($fp);
    return $dados['disponivel'];
}

// ------------------------------------------------------------
// Rastreamento de "último sucesso" por conector — usado pelo Painel de
// Diagnóstico (diagnostico_conectores, em polaris.php) pra mostrar quando
// cada plataforma respondeu com sucesso pela última vez, sem expor
// credencial nenhuma. Chamado a partir de postar_rede_social (polaris.php)
// e do webhook da MercadoPago (abaixo, neste arquivo) depois que a ação
// real já confirmou sucesso — nunca antes, nunca em caso de erro.
// ------------------------------------------------------------
function polaris_conector_registrar_sucesso($plataforma) {
    // Já estava correto à mão (segurava a trava no ciclo inteiro). Passa
    // pela porta pelo mesmo motivo dos outros: não sobrar exceção.
    polaris_json_transacao(POLARIS_SECRETS_DIR . '/conectores-ultimo-sucesso.json',
        function ($dados) use ($plataforma) {
            $dados[$plataforma] = time();
            return [$dados, null];
        });
}
function polaris_conector_ultimo_sucesso($plataforma) {
    $dados = polaris_json_ler(POLARIS_SECRETS_DIR . '/conectores-ultimo-sucesso.json');
    return $dados[$plataforma] ?? null;
}

// ------------------------------------------------------------
// IDEMPOTÊNCIA do webhook da MercadoPago: ela pode reenviar a mesma
// notificação (rede instável, timeout na resposta, etc) — sem isso, um
// reenvio credita o saldo/troca o plano DE NOVO pro mesmo pagamento.
// Usa o ID real do pagamento (confirmado via polaris_mp_buscar_pagamento,
// nunca o data_id cru da query string) como chave única, com lock de
// arquivo (flock) pra ficar seguro mesmo se dois reenvios chegarem quase
// juntos. Devolve: 'novo' (primeira vez, pode creditar), 'duplicado' (já
// processado, não credita de novo) ou 'erro' (não deu pra confirmar com
// segurança — trata como falha segura, NÃO credita).
// ------------------------------------------------------------
// Cópia morta: estado.php define a canônica.
if (!function_exists('polaris_mp_ja_processado_ou_marca')) {
function polaris_mp_ja_processado_ou_marca($paymentId) {
    $arq = POLARIS_SECRETS_DIR . '/mp-pagamentos-processados.json';
    $fp = @fopen($arq, 'c+');
    if (!$fp) return 'erro';
    if (!flock($fp, LOCK_EX)) { fclose($fp); return 'erro'; }
    $conteudo = stream_get_contents($fp);
    $processados = $conteudo ? (json_decode($conteudo, true) ?: []) : [];
    if (!is_array($processados)) $processados = [];

    if (isset($processados[$paymentId])) {
        flock($fp, LOCK_UN);
        fclose($fp);
        return 'duplicado';
    }

    $processados[$paymentId] = time();
    if (count($processados) > 5000) {
        asort($processados); // mais antigos primeiro
        $processados = array_slice($processados, -5000, null, true);
    }
    ftruncate($fp, 0);
    rewind($fp);
    fwrite($fp, json_encode($processados));
    fflush($fp);
    flock($fp, LOCK_UN);
    fclose($fp);
    return 'novo';
}
}

// Avisa o admin no mural de notificações (mesmo arquivo/formato que
// polaris.php usa) quando um pagamento aprovado vem com valor fora do
// esperado — trava automática, exige revisão manual antes de creditar.
function polaris_mp_notificar_admin_revisao($slug, $valor, $paymentId) {
    $aviso = [
        'id' => uniqid(),
        'titulo' => 'Pagamento MercadoPago retido pra revisão manual',
        'mensagem' => "Pagamento {$paymentId} de R\$ " . number_format($valor, 2, ',', '.') . " pra '{$slug}' passou do limite automático (MERCADOPAGO_VALOR_MAXIMO_AUTOMATICO) e NÃO foi creditado sozinho. Confira em polaris-secrets/pagamentos-pendentes-revisao.json e credite manualmente (adicionar_credito_extra) se for legítimo.",
        'tipo' => 'urgente',
        'ts' => time(),
        'lida_por' => [],
    ];
    // Este aviso é o único sinal de que um pagamento ficou retido. Sob a
    // trava para não se perder no meio de outro aviso simultâneo.
    polaris_json_transacao(POLARIS_SECRETS_DIR . '/notificacoes.json',
        function ($todas) use ($aviso) {
            $todas[] = $aviso;
            return [$todas, null];
        });
}

// ------------------------------------------------------------
// WHATSAPP BUSINESS (via Meta / Graph API)
// Credenciais esperadas no config.php:
//   define('WHATSAPP_TOKEN', '...');
//   define('WHATSAPP_PHONE_ID', '...');
//   define('WHATSAPP_VERIFY_TOKEN', '...'); // pra validar o webhook da Meta
// ------------------------------------------------------------
function polaris_conector_whatsapp_enviar($paraNumero, $mensagem) {
    $phoneIdWpp = polaris_conector_configurado('WHATSAPP_PHONE_ID')
        ? WHATSAPP_PHONE_ID
        : (polaris_conector_configurado('WHATSAPP_PHONE_NUMBER_ID') ? WHATSAPP_PHONE_NUMBER_ID : '');
    if (!polaris_conector_configurado('WHATSAPP_TOKEN') || $phoneIdWpp === '') {
        return ['ok' => false, 'erro' => 'WhatsApp Business ainda não configurado — adicione WHATSAPP_TOKEN e WHATSAPP_PHONE_ID no config.php'];
    }
    // WHATSAPP_API_BASE é opcional: só serve a um proxy ou a um servidor de teste. O padrão é a
    // Graph API de verdade; fora do laço local, só aceita https (o token viaja no cabeçalho).
    $baseWpp = defined('WHATSAPP_API_BASE') ? rtrim((string) WHATSAPP_API_BASE, '/') : 'https://graph.facebook.com/v21.0';
    if (stripos($baseWpp, 'https://') !== 0 && !preg_match('#^http://(127\.0\.0\.1|localhost)(:\d+)?(/|$)#i', $baseWpp)) {
        return ['ok' => false, 'erro' => 'WHATSAPP_API_BASE precisa começar com https:// (o token viaja no cabeçalho).'];
    }
    $ch = curl_init($baseWpp . '/' . rawurlencode((string)$phoneIdWpp) . '/messages');
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true, CURLOPT_POST => true,
        CURLOPT_CONNECTTIMEOUT => 10, CURLOPT_TIMEOUT => 20,
        CURLOPT_POSTFIELDS => json_encode(['messaging_product' => 'whatsapp', 'to' => $paraNumero, 'text' => ['body' => $mensagem]]),
        CURLOPT_HTTPHEADER => ['Content-Type: application/json', 'Authorization: Bearer ' . WHATSAPP_TOKEN],
    ]);
    $resposta = curl_exec($ch);
    curl_close($ch);
    if ($resposta === false) {
        return ['ok' => false, 'erro' => 'Falha de rede ao enviar mensagem pelo WhatsApp Business'];
    }
    $dadosResposta = json_decode((string)$resposta, true);
    if (empty($dadosResposta['messages'][0]['id'])) {
        return ['ok' => false, 'erro' => 'WhatsApp Business recusou o envio', 'detalhe' => $dadosResposta];
    }
    return ['ok' => true, 'resposta' => $dadosResposta];
}

// ------------------------------------------------------------
// INSTAGRAM (via Meta Graph API — Instagram Business)
// Credenciais esperadas no config.php:
//   define('INSTAGRAM_TOKEN', '...');
//   define('INSTAGRAM_BUSINESS_ID', '...');
// ------------------------------------------------------------
// Confiança: ALTA (Graph API da Meta, endpoint estável e documentado).
// Implementado, mas nunca chamado contra a API real (sem credencial pra testar).
function polaris_conector_instagram_postar($legendaTexto, $urlImagem) {
    if (!polaris_conector_configurado('INSTAGRAM_TOKEN') || !polaris_conector_configurado('INSTAGRAM_BUSINESS_ID')) {
        return ['ok' => false, 'erro' => 'Instagram ainda não configurado — adicione INSTAGRAM_TOKEN e INSTAGRAM_BUSINESS_ID no config.php'];
    }
    // Passo 1: cria o container de mídia
    $ch = curl_init("https://graph.facebook.com/v21.0/" . INSTAGRAM_BUSINESS_ID . "/media");
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true, CURLOPT_POST => true, CURLOPT_TIMEOUT => 30,
        CURLOPT_POSTFIELDS => http_build_query(['image_url' => $urlImagem, 'caption' => $legendaTexto, 'access_token' => INSTAGRAM_TOKEN]),
    ]);
    $respostaContainer = json_decode(curl_exec($ch), true);
    curl_close($ch);
    if (empty($respostaContainer['id'])) {
        return ['ok' => false, 'erro' => 'Falha ao criar o container de mídia no Instagram', 'detalhe' => $respostaContainer];
    }
    // Passo 2: publica o container criado
    $ch = curl_init("https://graph.facebook.com/v21.0/" . INSTAGRAM_BUSINESS_ID . "/media_publish");
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true, CURLOPT_POST => true, CURLOPT_TIMEOUT => 30,
        CURLOPT_POSTFIELDS => http_build_query(['creation_id' => $respostaContainer['id'], 'access_token' => INSTAGRAM_TOKEN]),
    ]);
    $respostaPublish = json_decode(curl_exec($ch), true);
    curl_close($ch);
    if (empty($respostaPublish['id'])) {
        return ['ok' => false, 'erro' => 'Container criado, mas falha ao publicar no Instagram', 'detalhe' => $respostaPublish];
    }
    return ['ok' => true, 'resposta' => $respostaPublish];
}

// ------------------------------------------------------------
// TIKTOK (via TikTok for Developers — Content Posting API)
// Credenciais esperadas no config.php:
//   define('TIKTOK_CLIENT_KEY', '...');
//   define('TIKTOK_CLIENT_SECRET', '...');
//   define('TIKTOK_ACCESS_TOKEN', '...'); // obtido via OAuth, expira e precisa renovar
// ------------------------------------------------------------
// Confiança: ALTA (Content Posting API oficial, fluxo PULL_FROM_URL documentado).
// O TikTok baixa o vídeo direto da urlVideo — não passa pelo nosso servidor.
// Implementado, mas nunca chamado contra a API real (sem credencial pra testar).
// Publicação por PULL_FROM_URL exige domínio verificado no TikTok Developer Portal.
function polaris_conector_tiktok_postar_video($urlVideo, $legenda) {
    if (!polaris_conector_configurado('TIKTOK_ACCESS_TOKEN')) {
        return ['ok' => false, 'erro' => 'TikTok ainda não configurado — adicione TIKTOK_CLIENT_KEY, TIKTOK_CLIENT_SECRET e TIKTOK_ACCESS_TOKEN no config.php'];
    }
    $ch = curl_init('https://open.tiktokapis.com/v2/post/publish/video/init/');
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true, CURLOPT_POST => true, CURLOPT_TIMEOUT => 30,
        CURLOPT_HTTPHEADER => ['Content-Type: application/json; charset=UTF-8', 'Authorization: Bearer ' . TIKTOK_ACCESS_TOKEN],
        CURLOPT_POSTFIELDS => json_encode([
            'post_info' => ['title' => $legenda, 'privacy_level' => 'SELF_ONLY', 'disable_duet' => false, 'disable_comment' => false, 'disable_stitch' => false],
            'source_info' => ['source' => 'PULL_FROM_URL', 'video_url' => $urlVideo],
        ]),
    ]);
    $resposta = json_decode(curl_exec($ch), true);
    curl_close($ch);
    if (empty($resposta['data']['publish_id'])) {
        return ['ok' => false, 'erro' => 'Falha ao iniciar publicação no TikTok', 'detalhe' => $resposta];
    }
    // privacy_level SELF_ONLY é proposital: TikTok exige "audit" da app antes de liberar
    // publicação pública automatizada — trocar pra PUBLIC_TO_EVERYONE só depois disso.
    return ['ok' => true, 'publish_id' => $resposta['data']['publish_id'], 'resposta' => $resposta];
}

// ------------------------------------------------------------
// YOUTUBE (via YouTube Data API v3 — mesma conta Google Cloud já em uso)
// Credenciais esperadas no config.php:
//   define('YOUTUBE_API_KEY', '...');
//   define('YOUTUBE_OAUTH_TOKEN', '...'); // upload de vídeo exige OAuth, não só API key
// ------------------------------------------------------------
// Confiança: ALTA (YouTube Data API v3, upload resumível documentado).
// Diferente dos outros conectores: a API do YouTube não aceita uma URL de vídeo
// direto, então este servidor baixa os bytes do vídeo antes de subir — cuidado
// com o tempo/memória em vídeos grandes num hosting compartilhado.
// Implementado, mas nunca chamado contra a API real (sem credencial pra testar).
function polaris_conector_url_externa_segura($url) {
    $u = trim((string)$url);
    if ($u === '' || !filter_var($u, FILTER_VALIDATE_URL)) return false;
    $p = parse_url($u);
    if (!is_array($p) || strtolower((string)($p['scheme'] ?? '')) !== 'https' || empty($p['host'])) return false;
    $host = strtolower((string)$p['host']);
    if ($host === 'localhost' || substr($host, -6) === '.local' || substr($host, -9) === '.internal') return false;
    if (filter_var($host, FILTER_VALIDATE_IP)) {
        return filter_var($host, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) !== false;
    }
    $ips = @gethostbynamel($host);
    if (!is_array($ips) || empty($ips)) return false;
    foreach ($ips as $ip) {
        if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) === false) {
            return false;
        }
    }
    return true;
}

function polaris_conector_youtube_upload($urlVideo, $titulo, $descricao) {
    if (!polaris_conector_configurado('YOUTUBE_OAUTH_TOKEN')) {
        return ['ok' => false, 'erro' => 'YouTube ainda não configurado — adicione YOUTUBE_API_KEY e YOUTUBE_OAUTH_TOKEN no config.php'];
    }
    if (!polaris_conector_url_externa_segura($urlVideo)) {
        return ['ok' => false, 'erro' => 'URL do vídeo inválida ou bloqueada por segurança (exige https:// público).'];
    }
    $arquivoTemp = tempnam(sys_get_temp_dir(), 'polaris_yt_');
    $fp = fopen($arquivoTemp, 'wb');
    $chBaixa = curl_init($urlVideo);
    curl_setopt_array($chBaixa, [CURLOPT_FILE => $fp, CURLOPT_FOLLOWLOCATION => false, CURLOPT_MAXREDIRS => 0, CURLOPT_CONNECTTIMEOUT => 10, CURLOPT_TIMEOUT => 120]);
    $baixouOk = curl_exec($chBaixa);
    $httpBaixa = (int)curl_getinfo($chBaixa, CURLINFO_HTTP_CODE);
    curl_close($chBaixa);
    fclose($fp);
    if (!$baixouOk || $httpBaixa < 200 || $httpBaixa >= 300 || filesize($arquivoTemp) === 0) {
        @unlink($arquivoTemp);
        return ['ok' => false, 'erro' => 'Falha ao baixar o vídeo de origem antes do upload pro YouTube'];
    }
    $tamanhoBytes = filesize($arquivoTemp);

    // Passo 1: abre a sessão de upload resumível, recebe a URL de sessão no header Location
    $chSessao = curl_init('https://www.googleapis.com/upload/youtube/v3/videos?uploadType=resumable&part=snippet,status');
    curl_setopt_array($chSessao, [
        CURLOPT_RETURNTRANSFER => true, CURLOPT_POST => true, CURLOPT_HEADER => true, CURLOPT_CONNECTTIMEOUT => 10, CURLOPT_TIMEOUT => 30,
        CURLOPT_HTTPHEADER => [
            'Authorization: Bearer ' . YOUTUBE_OAUTH_TOKEN,
            'Content-Type: application/json; charset=UTF-8',
            'X-Upload-Content-Length: ' . $tamanhoBytes,
            'X-Upload-Content-Type: video/*',
        ],
        CURLOPT_POSTFIELDS => json_encode([
            'snippet' => ['title' => $titulo, 'description' => $descricao],
            'status' => ['privacyStatus' => 'private'],
        ]),
    ]);
    $respostaSessao = curl_exec($chSessao);
    curl_close($chSessao);
    if (!is_string($respostaSessao) || !preg_match('/^Location:\s*(\S+)/mi', $respostaSessao, $m)) {
        @unlink($arquivoTemp);
        return ['ok' => false, 'erro' => 'Falha ao abrir sessão de upload resumível no YouTube', 'detalhe' => $respostaSessao];
    }
    $urlSessao = trim($m[1]);

    // Passo 2: envia os bytes do vídeo pra URL de sessão
    $fpUpload = fopen($arquivoTemp, 'rb');
    $chUpload = curl_init($urlSessao);
    curl_setopt_array($chUpload, [
        CURLOPT_RETURNTRANSFER => true, CURLOPT_PUT => true, CURLOPT_CONNECTTIMEOUT => 10, CURLOPT_TIMEOUT => 300,
        CURLOPT_INFILE => $fpUpload, CURLOPT_INFILESIZE => $tamanhoBytes,
        CURLOPT_HTTPHEADER => ['Content-Type: video/*'],
    ]);
    $respostaUpload = curl_exec($chUpload);
    curl_close($chUpload);
    if (is_resource($fpUpload)) {
        fclose($fpUpload);
    }
    @unlink($arquivoTemp);
    $dadosUpload = json_decode((string)$respostaUpload, true);
    if (empty($dadosUpload['id'])) {
        return ['ok' => false, 'erro' => 'Falha ao enviar os bytes do vídeo pro YouTube', 'detalhe' => $dadosUpload];
    }
    // privacyStatus 'private' é proposital — trocar pra 'public' é decisão de quem publica, não do conector.
    return ['ok' => true, 'video_id' => $dadosUpload['id'], 'resposta' => $dadosUpload];
}

// ------------------------------------------------------------
// FACEBOOK (via Meta Graph API — Página do Facebook)
// Credenciais esperadas no config.php:
//   define('FACEBOOK_PAGE_TOKEN', '...');
//   define('FACEBOOK_PAGE_ID', '...');
// ------------------------------------------------------------
function polaris_conector_facebook_postar($mensagem) {
    if (!polaris_conector_configurado('FACEBOOK_PAGE_TOKEN') || !polaris_conector_configurado('FACEBOOK_PAGE_ID')) {
        return ['ok' => false, 'erro' => 'Facebook ainda não configurado — adicione FACEBOOK_PAGE_TOKEN e FACEBOOK_PAGE_ID no config.php'];
    }
    $ch = curl_init("https://graph.facebook.com/v21.0/" . rawurlencode((string)FACEBOOK_PAGE_ID) . "/feed");
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true, CURLOPT_POST => true,
        CURLOPT_CONNECTTIMEOUT => 10, CURLOPT_TIMEOUT => 20,
        CURLOPT_POSTFIELDS => http_build_query(['message' => $mensagem, 'access_token' => FACEBOOK_PAGE_TOKEN]),
    ]);
    $resposta = curl_exec($ch);
    curl_close($ch);
    if ($resposta === false) {
        return ['ok' => false, 'erro' => 'Falha de rede ao publicar no Facebook'];
    }
    $dadosResposta = json_decode((string)$resposta, true);
    if (empty($dadosResposta['id'])) {
        return ['ok' => false, 'erro' => 'Facebook recusou a publicação', 'detalhe' => $dadosResposta];
    }
    return ['ok' => true, 'resposta' => $dadosResposta];
}

// ------------------------------------------------------------
// LINKEDIN (via LinkedIn Marketing API)
// Credenciais esperadas no config.php:
//   define('LINKEDIN_ACCESS_TOKEN', '...');
//   define('LINKEDIN_ORG_ID', '...');
// ------------------------------------------------------------
// Confiança: ALTA (UGC Posts API, endpoint estável e amplamente documentado).
// Publica em nome da organização (LINKEDIN_ORG_ID), não de um perfil pessoal.
// Implementado, mas nunca chamado contra a API real (sem credencial pra testar).
function polaris_conector_linkedin_postar($texto) {
    if (!polaris_conector_configurado('LINKEDIN_ACCESS_TOKEN') || !polaris_conector_configurado('LINKEDIN_ORG_ID')) {
        return ['ok' => false, 'erro' => 'LinkedIn ainda não configurado — adicione LINKEDIN_ACCESS_TOKEN e LINKEDIN_ORG_ID no config.php'];
    }
    $ch = curl_init('https://api.linkedin.com/v2/ugcPosts');
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true, CURLOPT_POST => true, CURLOPT_HEADER => true, CURLOPT_TIMEOUT => 30,
        CURLOPT_HTTPHEADER => [
            'Authorization: Bearer ' . LINKEDIN_ACCESS_TOKEN,
            'Content-Type: application/json',
            'X-Restli-Protocol-Version: 2.0.0',
        ],
        CURLOPT_POSTFIELDS => json_encode([
            'author' => 'urn:li:organization:' . LINKEDIN_ORG_ID,
            'lifecycleState' => 'PUBLISHED',
            'specificContent' => [
                'com.linkedin.ugc.ShareContent' => [
                    'shareCommentary' => ['text' => $texto],
                    'shareMediaCategory' => 'NONE',
                ],
            ],
            'visibility' => ['com.linkedin.ugc.MemberNetworkVisibility' => 'PUBLIC'],
        ]),
    ]);
    $respostaCompleta = curl_exec($ch);
    $codigoHttp = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    if ($codigoHttp !== 201) {
        return ['ok' => false, 'erro' => 'LinkedIn recusou a publicação (HTTP ' . $codigoHttp . ')', 'detalhe' => $respostaCompleta];
    }
    preg_match('/^x-restli-id:\s*(\S+)/mi', $respostaCompleta, $m);
    return ['ok' => true, 'post_id' => $m[1] ?? null];
}

// ------------------------------------------------------------
// X / TWITTER (via API v2)
// Credenciais esperadas no config.php:
//   define('X_API_KEY', '...');
//   define('X_API_SECRET', '...');
//   define('X_ACCESS_TOKEN', '...');
//   define('X_ACCESS_SECRET', '...');
// ------------------------------------------------------------
// Confiança: MÉDIA — a API v2 de postagem em si é estável, mas a assinatura
// OAuth 1.0a é feita na mão aqui (sem biblioteca), então qualquer detalhe fora
// do padrão (ex.: caracteres especiais no texto) merece teste real antes de
// confiar 100%. Implementada, mas nunca chamada contra a API real.
// Assina uma requisição OAuth 1.0a (User Context) pro padrão da X/Twitter.
// $parametrosExtras: parâmetros de query/form que entram na assinatura (não usado
// pra POST com corpo JSON, que é o caso de /2/tweets — só os oauth_* entram).
function polaris_x_oauth1_header($metodo, $url, $parametrosExtras = []) {
    $oauth = [
        'oauth_consumer_key' => X_API_KEY,
        'oauth_nonce' => bin2hex(random_bytes(16)),
        'oauth_signature_method' => 'HMAC-SHA1',
        'oauth_timestamp' => (string) time(),
        'oauth_token' => X_ACCESS_TOKEN,
        'oauth_version' => '1.0',
    ];
    $todosParametros = array_merge($oauth, $parametrosExtras);
    ksort($todosParametros);
    $paresCodificados = [];
    foreach ($todosParametros as $chave => $valor) {
        $paresCodificados[] = rawurlencode($chave) . '=' . rawurlencode($valor);
    }
    $stringBase = strtoupper($metodo) . '&' . rawurlencode($url) . '&' . rawurlencode(implode('&', $paresCodificados));
    $chaveAssinatura = rawurlencode(X_API_SECRET) . '&' . rawurlencode(X_ACCESS_SECRET);
    $oauth['oauth_signature'] = base64_encode(hash_hmac('sha1', $stringBase, $chaveAssinatura, true));
    $partesHeader = [];
    foreach ($oauth as $chave => $valor) {
        $partesHeader[] = rawurlencode($chave) . '="' . rawurlencode($valor) . '"';
    }
    return 'OAuth ' . implode(', ', $partesHeader);
}

function polaris_conector_x_postar($texto) {
    if (!polaris_conector_configurado('X_ACCESS_TOKEN') || !polaris_conector_configurado('X_API_KEY')) {
        return ['ok' => false, 'erro' => 'X (Twitter) ainda não configurado — adicione as 4 credenciais de API no config.php'];
    }
    $url = 'https://api.twitter.com/2/tweets';
    $cabecalhoAuth = polaris_x_oauth1_header('POST', $url);
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true, CURLOPT_POST => true, CURLOPT_TIMEOUT => 30,
        CURLOPT_HTTPHEADER => ['Content-Type: application/json', 'Authorization: ' . $cabecalhoAuth],
        CURLOPT_POSTFIELDS => json_encode(['text' => $texto]),
    ]);
    $resposta = json_decode(curl_exec($ch), true);
    curl_close($ch);
    if (empty($resposta['data']['id'])) {
        return ['ok' => false, 'erro' => 'X (Twitter) recusou a publicação', 'detalhe' => $resposta];
    }
    return ['ok' => true, 'tweet_id' => $resposta['data']['id'], 'resposta' => $resposta];
}

// ------------------------------------------------------------
// HOTMART (via API oficial — vendas, comissões de afiliado)
// Credenciais esperadas no config.php:
//   define('HOTMART_CLIENT_ID', '...');
//   define('HOTMART_CLIENT_SECRET', '...');
//   define('HOTMART_BASIC_TOKEN', '...'); // Client Basic, gerado junto no painel de credenciais da Hotmart
// Pega em: Ferramentas > Credenciais de acesso, dentro do painel da Hotmart
// ------------------------------------------------------------
function polaris_hotmart_token() {
    if (!polaris_conector_configurado('HOTMART_CLIENT_ID') || !polaris_conector_configurado('HOTMART_CLIENT_SECRET')) {
        return null;
    }
    $ch = curl_init('https://api-sec-vlc.hotmart.com/security/oauth/token?grant_type=client_credentials&client_id=' . urlencode(HOTMART_CLIENT_ID) . '&client_secret=' . urlencode(HOTMART_CLIENT_SECRET));
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true, CURLOPT_POST => true,
        CURLOPT_HTTPHEADER => ['Authorization: Basic ' . (polaris_conector_configurado('HOTMART_BASIC_TOKEN') ? HOTMART_BASIC_TOKEN : '')],
        CURLOPT_TIMEOUT => 15,
    ]);
    $resp = curl_exec($ch);
    curl_close($ch);
    $dados = json_decode($resp, true);
    return $dados['access_token'] ?? null;
}

function polaris_hotmart_vendas($dataInicio, $dataFim) {
    $token = polaris_hotmart_token();
    if (!$token) {
        return ['ok' => false, 'erro' => 'Hotmart ainda não configurado — adicione HOTMART_CLIENT_ID, HOTMART_CLIENT_SECRET e HOTMART_BASIC_TOKEN no config.php'];
    }
    $ch = curl_init('https://developers.hotmart.com/payments/api/v1/sales/history?start_date=' . urlencode($dataInicio) . '&end_date=' . urlencode($dataFim));
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HTTPHEADER => ['Authorization: Bearer ' . $token],
        CURLOPT_TIMEOUT => 15,
    ]);
    $resp = curl_exec($ch);
    curl_close($ch);
    return ['ok' => true, 'vendas' => json_decode($resp, true)];
}

// ------------------------------------------------------------
// EDUZZ (via API oficial)
// Credenciais esperadas no config.php:
//   define('EDUZZ_API_KEY', '...'); // pego no painel Eduzz > Integrações > API
// ------------------------------------------------------------
// Confiança: MÉDIA/BAIXA — API da Eduzz (MyEduzz) é menos padronizada e muda
// endpoint/formato com mais frequência que Meta/Google/LinkedIn. O endpoint e
// os parâmetros abaixo seguem a documentação pública mais recente conhecida,
// mas PRECISAM ser confirmados contra a conta real antes de confiar no resultado
// — nunca testado contra a API de verdade.
function polaris_eduzz_vendas() {
    if (!polaris_conector_configurado('EDUZZ_API_KEY')) {
        return ['ok' => false, 'erro' => 'Eduzz ainda não configurado — adicione EDUZZ_API_KEY no config.php'];
    }
    $ch = curl_init('https://api2.eduzz.com/sale');
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 20,
        CURLOPT_HTTPHEADER => ['Authorization: Bearer ' . EDUZZ_API_KEY, 'Content-Type: application/json'],
    ]);
    $resposta = curl_exec($ch);
    $codigoHttp = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    if ($codigoHttp !== 200) {
        return ['ok' => false, 'erro' => 'Eduzz recusou a consulta (HTTP ' . $codigoHttp . ') — confirme o endpoint atual na documentação da conta antes de insistir', 'detalhe' => $resposta];
    }
    return ['ok' => true, 'vendas' => json_decode($resposta, true)];
}

// ------------------------------------------------------------
// KIWIFY (via API oficial)
// Credenciais esperadas no config.php:
//   define('KIWIFY_CLIENT_ID', '...');
//   define('KIWIFY_CLIENT_SECRET', '...');
// ------------------------------------------------------------
// Confiança: MÉDIA/BAIXA — API pública da Kiwify usa OAuth2 client_credentials
// (token de curta duração, precisa renovar a cada chamada ou cachear com
// expiração). Endpoint e formato seguem a documentação pública mais recente
// conhecida, mas nunca testados contra a API de verdade — confirme o
// account-id exigido no header antes de confiar no resultado.
function polaris_kiwify_vendas() {
    if (!polaris_conector_configurado('KIWIFY_CLIENT_ID') || !polaris_conector_configurado('KIWIFY_CLIENT_SECRET')) {
        return ['ok' => false, 'erro' => 'Kiwify ainda não configurado — adicione KIWIFY_CLIENT_ID e KIWIFY_CLIENT_SECRET no config.php'];
    }
    $chToken = curl_init('https://public-api.kiwify.com/v1/oauth/token');
    curl_setopt_array($chToken, [
        CURLOPT_RETURNTRANSFER => true, CURLOPT_POST => true, CURLOPT_TIMEOUT => 15,
        CURLOPT_HTTPHEADER => ['Content-Type: application/x-www-form-urlencoded'],
        CURLOPT_POSTFIELDS => http_build_query([
            'grant_type' => 'client_credentials',
            'client_id' => KIWIFY_CLIENT_ID,
            'client_secret' => KIWIFY_CLIENT_SECRET,
        ]),
    ]);
    $dadosToken = json_decode(curl_exec($chToken), true);
    curl_close($chToken);
    $token = $dadosToken['access_token'] ?? null;
    if (!$token) {
        return ['ok' => false, 'erro' => 'Kiwify recusou a autenticação — confirme client_id/client_secret', 'detalhe' => $dadosToken];
    }
    $ch = curl_init('https://public-api.kiwify.com/v1/sales');
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 20,
        CURLOPT_HTTPHEADER => ['Authorization: Bearer ' . $token],
    ]);
    $resposta = curl_exec($ch);
    $codigoHttp = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    if ($codigoHttp !== 200) {
        return ['ok' => false, 'erro' => 'Kiwify recusou a consulta (HTTP ' . $codigoHttp . ') — confirme o endpoint atual na documentação da conta antes de insistir', 'detalhe' => $resposta];
    }
    return ['ok' => true, 'vendas' => json_decode($resposta, true)];
}

// ------------------------------------------------------------
// MONETIZZE (via API oficial)
// Credenciais esperadas no config.php:
//   define('MONETIZZE_TOKEN', '...');
// ------------------------------------------------------------
// Confiança: BAIXA — a API da Monetizze é a menos padronizada dos 3 novos
// conectores de venda (autenticação simples por token na query string, sem
// OAuth). Endpoint e parâmetros de data seguem a documentação pública mais
// recente conhecida, mas o formato muda com pouco aviso — trate o retorno
// como não confiável até validar contra uma conta real.
function polaris_monetizze_vendas() {
    if (!polaris_conector_configurado('MONETIZZE_TOKEN')) {
        return ['ok' => false, 'erro' => 'Monetizze ainda não configurado — adicione MONETIZZE_TOKEN no config.php'];
    }
    $dataFim = date('Y-m-d');
    $dataInicio = date('Y-m-d', strtotime('-30 days'));
    $ch = curl_init('https://api.monetizze.com.br/2.1/venda/vendas?' . http_build_query([
        'token' => MONETIZZE_TOKEN,
        'data_inicio' => $dataInicio,
        'data_fim' => $dataFim,
    ]));
    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 20]);
    $resposta = curl_exec($ch);
    $codigoHttp = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    if ($codigoHttp !== 200) {
        return ['ok' => false, 'erro' => 'Monetizze recusou a consulta (HTTP ' . $codigoHttp . ') — confirme o endpoint atual na documentação da conta antes de insistir', 'detalhe' => $resposta];
    }
    return ['ok' => true, 'vendas' => json_decode($resposta, true)];
}

// ------------------------------------------------------------
// MERCADOPAGO — Checkout Pro (cobrança real). Diferente dos conectores
// acima (que só leem dados de fora), este DÁ dinheiro real pro sistema —
// o webhook mais abaixo credita saldo e atualiza plano de verdade.
// Credenciais esperadas no config.php:
//   define('MERCADOPAGO_ACCESS_TOKEN', '...');
//   define('MERCADOPAGO_WEBHOOK_SECRET', '...');
// Confiança: ALTA na chamada de criar preferência (API REST simples,
// documentada). MÉDIA na verificação de assinatura do webhook — a
// fórmula do manifesto (id/request-id/ts) segue a documentação pública
// mais recente conhecida, mas nunca foi validada contra uma notificação
// real da MercadoPago (sem conta configurada neste ambiente pra testar).
// Testado neste round: geração de preferência (formato do payload),
// verificação de assinatura (aceita assinatura válida, rejeita
// adulterada) e o fluxo completo do webhook contra uma API da
// MercadoPago simulada localmente — não contra a API real.
// ------------------------------------------------------------

// Base da API — sobrepõe definindo MERCADOPAGO_API_BASE em config.php se
// precisar apontar pra um mock/sandbox em teste; produção nunca precisa
// disso (cai no valor real por padrão). Mesmo padrão de override usado em
// api/core/router.php (POLARIS_CORE_BACKEND_AI_URL).
if (!defined('MERCADOPAGO_API_BASE')) { define('MERCADOPAGO_API_BASE', 'https://api.mercadopago.com'); }

// --- Host público do site (para back_urls e notification_url). ---
// ANTES isto era $_SERVER['HTTP_HOST'] direto, e isso quebra de dois
// jeitos que só aparecem em produção:
//   1. HTTP_HOST é o que o NAVEGADOR mandou. Se a pessoa entrou por
//      "www.starspolaris.com" e o certificado/redirecionamento canônico
//      é "starspolaris.com" (ou vice-versa), a preferência nasce com
//      back_urls apontando pra um host que redireciona — e o retorno
//      depois do pagamento cai numa página que não confirma nada.
//   2. Pior: notification_url segue o MESMO host. Host errado = o
//      webhook da MercadoPago nunca chega aqui = pagou e não liberou.
//      É exatamente a classe de falha que já custou um cliente preso
//      em 'pendente_pagamento'.
// Agora a ordem é: constante explícita > ALLOWED_ORIGIN (que o config.php
// já obriga a ter, e que JÁ é o domínio canônico usado no CORS) >
// HTTP_HOST > último recurso fixo. Só cai em HTTP_HOST se o config.php
// não disser qual é o domínio.
function polaris_mp_host_publico() {
    if (defined('POLARIS_HOST_PUBLICO') && trim(POLARIS_HOST_PUBLICO) !== '') {
        return trim(POLARIS_HOST_PUBLICO);
    }
    if (defined('ALLOWED_ORIGIN') && trim(ALLOWED_ORIGIN) !== '') {
        $hostOrigem = parse_url(trim(ALLOWED_ORIGIN), PHP_URL_HOST);
        if (is_string($hostOrigem) && $hostOrigem !== '') return $hostOrigem;
    }
    return $_SERVER['HTTP_HOST'] ?? 'starspolaris.com';
}

function polaris_mp_notification_url($hostAtual) {
    $hostLimpo = rtrim((string) preg_replace('#^https?://#i', '', trim((string) $hostAtual)), '/');
    $script = (string) ($_SERVER['SCRIPT_NAME'] ?? '');
    $prefixo = '';
    if (preg_match('#^(/[A-Za-z0-9._-]+)(?=/api/(?:polaris|conectores|checkout_self_service|core/router)\.php$)#', $script, $m)) {
        $prefixo = $m[1];
    }
    $caminho = (basename(__DIR__) === 'api' || file_exists(__DIR__ . '/api/conectores.php'))
        ? $prefixo . '/api/conectores.php'
        : '/conectores.php';
    return 'https://' . $hostLimpo . $caminho;
}

// --- Qual ambiente da MercadoPago a credencial deste config.php abre. ---
// Token que começa com "TEST-" é credencial de TESTE. A MercadoPago
// devolve DOIS links pra toda preferência: init_point (produção) e
// sandbox_init_point (teste). Uma preferência criada com credencial de
// TESTE só abre no link de SANDBOX — abrir o init_point de produção dá
// exatamente o sintoma "a página vai pra lugar nenhum", porque aquela
// preferência não existe no ambiente de produção.
// Nunca devolve o token, só o rótulo do ambiente.
function polaris_mp_ambiente() {
    if (!polaris_conector_configurado('MERCADOPAGO_ACCESS_TOKEN')) return 'nao_configurado';
    return strpos(MERCADOPAGO_ACCESS_TOKEN, 'TEST-') === 0 ? 'teste' : 'producao';
}

// Cria uma preferência de pagamento (Checkout Pro) — devolve a URL pra
// redirecionar a pessoa. $externalReference é o que volta no webhook
// depois do pagamento — formato usado neste projeto: "slug:plano".
// $backUrls (opcional): sobrepõe os 3 destinos padrão (success/failure/
// pending) — usado pelo checkout self-service (landing /planos e o
// upgrade de dentro do chat) pra devolver a pessoa pra uma tela que
// sabe confirmar o pagamento, em vez da "/" genérica. Sem isso, mantém
// o comportamento de sempre (usado por mp_criar_link_pagamento, admin).
// Sem restringir 'payment_methods', a página hospedada da MercadoPago já
// oferece Pix + cartão + boleto igual, todos numa página só — é o que
// vira "checkout único" (Fase 2, 3.0-pay, mp_criar_checkout_unico).
function polaris_mp_criar_preferencia($externalReference, $valorReais, $descricao, $backUrls = null, $itens = null, $dataExpiracao = null) {
    if (!polaris_conector_configurado('MERCADOPAGO_ACCESS_TOKEN')) {
        return ['ok' => false, 'erro' => 'MercadoPago ainda não configurado — adicione MERCADOPAGO_ACCESS_TOKEN no config.php'];
    }
    $hostAtual = polaris_mp_host_publico();
    $corpoPreferencia = [
        'items' => $itens ?: [['title' => $descricao, 'quantity' => 1, 'unit_price' => (float) $valorReais, 'currency_id' => 'BRL']],
        'external_reference' => $externalReference,
        'notification_url' => polaris_mp_notification_url($hostAtual),
        'back_urls' => $backUrls ?: [
            'success' => 'https://' . $hostAtual . '/',
            'failure' => 'https://' . $hostAtual . '/',
            'pending' => 'https://' . $hostAtual . '/',
        ],
        'auto_return' => 'approved',
    ];
    // Expiração (Fase 2, 3.0-pay — "links de pagamento avulsos... com
    // expiração"): usa o suporte nativo da própria MercadoPago em vez de
    // controlar isso na mão — depois desse prazo, a MercadoPago recusa o
    // pagamento sozinha, sem depender de nada rodando do nosso lado.
    if ($dataExpiracao !== null) {
        $corpoPreferencia['expires'] = true;
        $corpoPreferencia['expiration_date_to'] = $dataExpiracao;
    }
    $ch = curl_init(MERCADOPAGO_API_BASE . '/checkout/preferences');
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true, CURLOPT_POST => true, CURLOPT_TIMEOUT => 20,
        CURLOPT_HTTPHEADER => ['Content-Type: application/json', 'Authorization: Bearer ' . MERCADOPAGO_ACCESS_TOKEN],
        CURLOPT_POSTFIELDS => json_encode($corpoPreferencia),
    ]);
    $resposta = curl_exec($ch);
    $codigoHttp = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    $dados = json_decode($resposta, true);
    if ($codigoHttp !== 201 || empty($dados['init_point'])) {
        return ['ok' => false, 'erro' => 'MercadoPago recusou a criação da preferência (HTTP ' . $codigoHttp . ')', 'detalhe' => $dados];
    }
    // Escolhe o link do MESMO ambiente da credencial que criou a
    // preferência (veja polaris_mp_ambiente). Antes daqui saía sempre
    // init_point; com credencial de teste isso entrega um link de
    // produção pra uma preferência que só existe no sandbox — a página
    // abre e não leva a lugar nenhum.
    $ambiente = polaris_mp_ambiente();
    $linkSandbox = $dados['sandbox_init_point'] ?? null;
    $urlEscolhida = ($ambiente === 'teste' && $linkSandbox) ? $linkSandbox : $dados['init_point'];
    return [
        'ok' => true,
        'url_pagamento' => $urlEscolhida,
        // Mantidos os dois com o nome que a própria MercadoPago usa: quando
        // algo não abrir, dá pra comparar link com ambiente sem adivinhar.
        'init_point' => $dados['init_point'],
        'sandbox_init_point' => $linkSandbox,
        'ambiente' => $ambiente,
        'preference_id' => $dados['id'] ?? null,
    ];
}

// --- Consulta uma preferência já criada (diagnóstico). ---
// Quando um link de pagamento "não vai a lugar nenhum", a resposta está
// aqui: a própria MercadoPago diz em qual conta a preferência nasceu, se
// expirou, e pra onde ela devolve a pessoa depois. Só leitura — nunca
// cria nem cobra nada. Devolve os campos que importam; o token nunca sai
// desta função.
function polaris_mp_consultar_preferencia($preferenceId) {
    if (!polaris_conector_configurado('MERCADOPAGO_ACCESS_TOKEN')) {
        return ['ok' => false, 'erro' => 'MercadoPago ainda não configurado — adicione MERCADOPAGO_ACCESS_TOKEN no config.php'];
    }
    $preferenceId = trim((string) $preferenceId);
    if ($preferenceId === '') {
        return ['ok' => false, 'erro' => 'Informe o preference_id (ou o link inteiro do checkout).'];
    }
    $ch = curl_init(MERCADOPAGO_API_BASE . '/checkout/preferences/' . urlencode($preferenceId));
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 20,
        CURLOPT_HTTPHEADER => ['Authorization: Bearer ' . MERCADOPAGO_ACCESS_TOKEN],
    ]);
    $resposta = curl_exec($ch);
    $codigoHttp = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    $dados = json_decode($resposta, true);
    if ($codigoHttp === 404) {
        return [
            'ok' => false,
            'erro' => 'A MercadoPago não encontrou essa preferência NA CONTA DESTE config.php (HTTP 404). '
                    . 'Isso acontece quando o link foi criado com outra credencial (outra conta, ou credencial de '
                    . 'teste e você está consultando com a de produção) — o link continua existindo, mas não é desta conta.',
            'ambiente_desta_credencial' => polaris_mp_ambiente(),
        ];
    }
    if ($codigoHttp !== 200 || !is_array($dados)) {
        return ['ok' => false, 'erro' => 'MercadoPago recusou a consulta da preferência (HTTP ' . $codigoHttp . ')', 'detalhe' => $dados];
    }
    return ['ok' => true, 'preferencia' => $dados, 'ambiente_desta_credencial' => polaris_mp_ambiente()];
}

// --- Pix dinâmico (Fase 2, 3.0-pay): cobrança direta via Payments API
// (payment_method_id=pix), sem redirecionar pra fora do app — devolve o
// QR code (imagem base64 + "copia e cola") pra mostrar na hora. Mesmo
// $externalReference "slug:plano" que polaris_mp_criar_preferencia usa —
// o webhook em conectores.php já credita qualquer pagamento aprovado
// buscando o Payment pelo ID (polaris_mp_buscar_pagamento), sem se
// importar com qual método pagou; nenhuma mudança de webhook precisou
// pra isso funcionar. NÃO TESTADO contra a API real (sem credencial
// configurada neste ambiente) — mesma confiança MÉDIA documentada nas
// outras funções deste arquivo até alguém confirmar contra uma conta
// real. $planoOuVazio pode ser '' pra um pagamento avulso que só credita
// saldo, sem mudar plano nenhum (mesma regra do webhook).
function polaris_mp_criar_pagamento_pix($slug, $planoOuVazio, $valorReais, $descricao, $emailPagador) {
    return polaris_mp_criar_cobranca_pix($slug . ':' . $planoOuVazio, $valorReais, $descricao, $emailPagador);
}

// A cobrança Pix com a referência pronta. O depósito do Polaris Bank usa "pbank:<slug>:<aleatório>"
// (19/11/2026); recarga e plano continuam "slug:plano", pela função de cima.
function polaris_mp_criar_cobranca_pix($externalReference, $valorReais, $descricao, $emailPagador) {
    if (!polaris_conector_configurado('MERCADOPAGO_ACCESS_TOKEN')) {
        return ['ok' => false, 'erro' => 'MercadoPago ainda não configurado — adicione MERCADOPAGO_ACCESS_TOKEN no config.php'];
    }
    $hostAtual = polaris_mp_host_publico();
    $ch = curl_init(MERCADOPAGO_API_BASE . '/v1/payments');
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true, CURLOPT_POST => true, CURLOPT_TIMEOUT => 20,
        CURLOPT_HTTPHEADER => [
            'Content-Type: application/json',
            'Authorization: Bearer ' . MERCADOPAGO_ACCESS_TOKEN,
            // Chave de idempotência do LADO DA CRIAÇÃO (evita cobrar 2x se
            // a chamada for reenviada por retry de rede) — diferente da
            // idempotência do webhook (polaris_mp_ja_processado_ou_marca),
            // que é do lado da CONFIRMAÇÃO. As duas se complementam.
            'X-Idempotency-Key: pix-' . str_replace(':', '-', (string) $externalReference) . '-' . round($valorReais * 100) . '-' . bin2hex(random_bytes(8)),
        ],
        CURLOPT_POSTFIELDS => json_encode([
            'transaction_amount' => (float) $valorReais,
            'description' => $descricao,
            'payment_method_id' => 'pix',
            'external_reference' => (string) $externalReference,
            'notification_url' => polaris_mp_notification_url($hostAtual),
            'payer' => ['email' => $emailPagador],
        ]),
    ]);
    $resposta = curl_exec($ch);
    $codigoHttp = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    $dados = json_decode($resposta, true);
    $transacao = $dados['point_of_interaction']['transaction_data'] ?? null;
    if ($codigoHttp !== 201 || empty($transacao['qr_code'])) {
        return ['ok' => false, 'erro' => 'MercadoPago recusou a criação do Pix (HTTP ' . $codigoHttp . ')', 'detalhe' => $dados];
    }
    return [
        'ok' => true,
        'payment_id' => $dados['id'] ?? null,
        'qr_code_copia_cola' => $transacao['qr_code'],
        'qr_code_base64' => $transacao['qr_code_base64'] ?? null,
        'expira_em' => $dados['date_of_expiration'] ?? null,
    ];
}

// --- Cartão via checkout transparente (Fase 2, 3.0-pay): $tokenCartao
// vem SEMPRE do SDK JS da MercadoPago rodando no navegador da pessoa —
// o número/CVV do cartão nunca passa por este servidor, só o token
// (é assim que fica fora do escopo PCI de quem hospeda o app). Mesma
// observação de confiança do Pix acima: lógica segue a documentação
// pública, nunca testada contra uma cobrança real.
function polaris_mp_criar_pagamento_cartao($slug, $planoOuVazio, $valorReais, $descricao, $tokenCartao, $metodoPagamento, $parcelas, $emailPagador) {
    if (!polaris_conector_configurado('MERCADOPAGO_ACCESS_TOKEN')) {
        return ['ok' => false, 'erro' => 'MercadoPago ainda não configurado — adicione MERCADOPAGO_ACCESS_TOKEN no config.php'];
    }
    $hostAtual = polaris_mp_host_publico();
    $ch = curl_init(MERCADOPAGO_API_BASE . '/v1/payments');
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true, CURLOPT_POST => true, CURLOPT_TIMEOUT => 20,
        CURLOPT_HTTPHEADER => [
            'Content-Type: application/json',
            'Authorization: Bearer ' . MERCADOPAGO_ACCESS_TOKEN,
            'X-Idempotency-Key: cartao-' . $slug . '-' . $tokenCartao,
        ],
        CURLOPT_POSTFIELDS => json_encode([
            'transaction_amount' => (float) $valorReais,
            'description' => $descricao,
            'token' => $tokenCartao,
            'installments' => max(1, (int) $parcelas),
            'payment_method_id' => $metodoPagamento,
            'external_reference' => $slug . ':' . $planoOuVazio,
            'notification_url' => polaris_mp_notification_url($hostAtual),
            'payer' => ['email' => $emailPagador],
        ]),
    ]);
    $resposta = curl_exec($ch);
    $codigoHttp = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    $dados = json_decode($resposta, true);
    if (!in_array($codigoHttp, [200, 201], true) || empty($dados['id'])) {
        return ['ok' => false, 'erro' => 'MercadoPago recusou a cobrança (HTTP ' . $codigoHttp . ')', 'detalhe' => $dados];
    }
    // 'status' pode vir 'approved' (crédito à vista, comum) ou 'in_process'
    // (alguns débito/análise antifraude da própria MercadoPago) — o
    // webhook é sempre quem credita de verdade (só no 'approved' real),
    // isso aqui só devolve o status pra tela mostrar "processando" ou
    // "aprovado" na hora, nunca credita nada direto por conta própria.
    return ['ok' => true, 'payment_id' => $dados['id'], 'status' => $dados['status'] ?? 'desconhecido'];
}

// Confere se uma notificação de webhook realmente veio da MercadoPago —
// header x-signature no formato "ts=...,v1=..." + x-request-id, HMAC-SHA256
// sobre "id:{dataId};request-id:{requestId};ts:{ts};" com a chave secreta.
// Nunca processa um webhook sem essa confirmação passar.
function polaris_mp_verificar_assinatura($xSignature, $xRequestId, $dataId) {
    if (!polaris_conector_configurado('MERCADOPAGO_WEBHOOK_SECRET') || !$xSignature || !$dataId) return false;
    $partes = [];
    foreach (explode(',', $xSignature) as $par) {
        $par = explode('=', $par, 2);
        if (count($par) === 2) $partes[trim($par[0])] = trim($par[1]);
    }
    $ts = $partes['ts'] ?? null;
    $v1Recebido = $partes['v1'] ?? null;
    if (!$ts || !$v1Recebido || !ctype_digit((string) $ts)) return false;
    $tsSec = (int) $ts;
    if ($tsSec > 99999999999) $tsSec = (int) floor($tsSec / 1000);
    if (abs(time() - $tsSec) > 3600) return false;
    $dataIdNorm = strtolower(trim((string) $dataId));
    $manifesto = "id:{$dataIdNorm};request-id:{$xRequestId};ts:{$ts};";
    $v1Calculado = hash_hmac('sha256', $manifesto, MERCADOPAGO_WEBHOOK_SECRET);
    return hash_equals($v1Calculado, strtolower((string) $v1Recebido));
}

// Busca os detalhes reais do pagamento na API da MercadoPago — o webhook
// em si só avisa "algo mudou", nunca manda o valor/status, então sempre
// precisa dessa segunda chamada pra confirmar o que aconteceu de verdade.
function polaris_mp_buscar_pagamento($paymentId) {
    $ch = curl_init(MERCADOPAGO_API_BASE . '/v1/payments/' . urlencode($paymentId));
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 20,
        CURLOPT_HTTPHEADER => ['Authorization: Bearer ' . MERCADOPAGO_ACCESS_TOKEN],
    ]);
    $resposta = curl_exec($ch);
    $codigoHttp = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    if ($codigoHttp !== 200) return null;
    return json_decode($resposta, true);
}

// Pix de pedido do Mart (webhook, conciliação): carrega o módulo do Growth e confirma o pagamento JÁ consultado.
// null = não deu (sem módulo, sem banco, erro): quem chama responde 500 / tenta na próxima rodada.
function polaris_pedido_pix_confirmar($pagamento) {
    foreach ([__DIR__ . '/bootstrap.php', __DIR__ . '/../bootstrap.php'] as $_pxBoot) {
        if (is_file($_pxBoot)) { require_once $_pxBoot; break; }
    }
    $rot = __DIR__ . '/growth/roteador.php';
    if (!is_file($rot)) return null;
    require_once $rot;
    return function_exists('cg_pix_confirmar_de_fora') ? cg_pix_confirmar_de_fora($pagamento) : null;
}

// O ledger do Polaris Bank para quem chega por aqui (webhook, conciliação). null = sem banco: falha fechada.
function polaris_bank_ledger_mp() {
    foreach ([__DIR__ . '/bootstrap.php', __DIR__ . '/../bootstrap.php'] as $_bankBoot) {
        if (is_file($_bankBoot)) { require_once $_bankBoot; break; }
    }
    if (!class_exists('\\Polaris\\Bank\\LedgerService') || !function_exists('polaris_get_db')) return null;
    $pdo = polaris_get_db();
    return $pdo ? new \Polaris\Bank\LedgerService($pdo) : null;
}

// ============================================================
// WOOCOMMERCE — leitura da loja
// ============================================================
// DE ONDE VEIO A FORMA DESTA API: do código-fonte do servidor MCP
// wppoland/woocommerce-mcp (MIT), lido em 06/09/2026 no commit dd49144.
// Endereços, parâmetros aceitos e nomes de campo abaixo saíram de lá, não
// de memória. O que aquele projeto faz em TypeScript para um cliente MCP,
// isto faz em PHP direto — sem processo Node, sem nada novo no servidor.
//
// AUTENTICAÇÃO: consumer_key e consumer_secret vão na QUERY STRING, sobre
// HTTPS. É o esquema oficial da API REST do WooCommerce, e traz duas
// consequências que este arquivo trata:
//   1. http:// é RECUSADO aqui. A chave viajaria legível na rede.
//   2. a URL montada nunca entra em mensagem de erro nem em log, porque
//      levaria a chave junto.
//
// Gere as chaves em WooCommerce > Ajustes > Avançado > API REST > Adicionar
// chave, com permissão SOMENTE LEITURA. Nada aqui escreve na loja.
//
// No config.php do servidor:
//   define('WOO_URL', 'https://sualoja.com.br');
//   define('WOO_CONSUMER_KEY', 'ck_...');
//   define('WOO_CONSUMER_SECRET', 'cs_...');

function polaris_woo_configurado() {
    return polaris_conector_configurado('WOO_URL')
        && polaris_conector_configurado('WOO_CONSUMER_KEY')
        && polaris_conector_configurado('WOO_CONSUMER_SECRET');
}

// Chamada crua a um recurso da API. Devolve sempre o mesmo formato:
// ['ok' => bool, 'dados' => mixed|null, 'erro' => string|null, 'http' => int]
//
// Diferente de alguns conectores antigos deste arquivo, esta função NÃO
// devolve ok=true sem olhar o código HTTP. Uma loja que responde 401 por
// chave errada devolveria um corpo de erro que, tratado como sucesso,
// viraria indicador vazio no painel sem ninguém entender por quê.
function polaris_woo_get($recurso, array $params = [], $namespace = 'wc/v3') {
    if (!polaris_woo_configurado()) {
        return ['ok' => false, 'dados' => null, 'http' => 0,
                'erro' => 'WooCommerce ainda não configurado — adicione WOO_URL, WOO_CONSUMER_KEY e WOO_CONSUMER_SECRET no config.php'];
    }

    $base = rtrim(trim(WOO_URL), '/');
    // HTTPS obrigatório, com uma exceção só: o laço local (127.0.0.1 e
    // localhost). Ali o tráfego não chega a sair da máquina, então não há
    // rede onde a chave possa ser lida — e é o que permite testar este
    // cliente contra uma loja de mentira sem afrouxar a regra de verdade.
    $ehLocal = (bool) preg_match('#^http://(127\.0\.0\.1|localhost)(:\d+)?(/|$)#i', $base);
    if (stripos($base, 'https://') !== 0 && !$ehLocal) {
        return ['ok' => false, 'dados' => null, 'http' => 0,
                'erro' => 'WOO_URL precisa começar com https:// — a chave da API viaja na URL e em http:// iria legível pela rede'];
    }

    // Só o namespace público entra sem chave (posts do WordPress).
    if ($namespace === 'wc/v3') {
        $params['consumer_key'] = WOO_CONSUMER_KEY;
        $params['consumer_secret'] = WOO_CONSUMER_SECRET;
    }
    $params = array_filter($params, fn($v) => $v !== null && $v !== '');

    $url = $base . '/wp-json/' . $namespace . '/' . ltrim($recurso, '/')
         . '?' . http_build_query($params);

    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        // Lido com defined() em vez de exigir a constante: constante
        // indefinida em PHP 8 é Error fatal, e este arquivo já pagou esse
        // preço três vezes. O padrão vale se ninguém definir nada.
        CURLOPT_TIMEOUT        => defined('WOO_TIMEOUT_SEGUNDOS') ? (int) WOO_TIMEOUT_SEGUNDOS : 20,
        CURLOPT_CONNECTTIMEOUT => 10,
        CURLOPT_HTTPHEADER     => ['Accept: application/json'],
        CURLOPT_USERAGENT      => 'Polaris/1.0 (+starspolaris.com)',
    ]);
    $corpo = curl_exec($ch);
    $http  = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $erroRede = curl_error($ch);
    curl_close($ch);

    // A partir daqui a $url nunca mais é citada: ela contém a chave.
    if ($corpo === false) {
        return ['ok' => false, 'dados' => null, 'http' => 0,
                'erro' => 'Não consegui falar com a loja: ' . $erroRede];
    }

    $dados = json_decode($corpo, true);

    if ($http < 200 || $http >= 300) {
        $msg = is_array($dados) && isset($dados['message']) ? $dados['message'] : 'sem detalhe';
        $dica = '';
        if ($http === 401) $dica = ' (chave ou segredo recusados — confira em Ajustes > Avançado > API REST)';
        if ($http === 404) $dica = ' (endereço não encontrado — a loja tem a API REST ligada e links permanentes ativos?)';
        return ['ok' => false, 'dados' => null, 'http' => $http,
                'erro' => "A loja respondeu {$http}: {$msg}{$dica}"];
    }

    if (!is_array($dados)) {
        return ['ok' => false, 'dados' => null, 'http' => $http,
                'erro' => 'A loja respondeu ' . $http . ' mas o corpo não é JSON — confira se WOO_URL aponta para a loja e não para uma página de login ou cache'];
    }

    polaris_conector_registrar_sucesso('woocommerce');
    return ['ok' => true, 'dados' => $dados, 'erro' => null, 'http' => $http];
}

// --- Produtos ---------------------------------------------------------
// Campos devolvidos conferidos no código do MCP: id, name, sku, price,
// stock_status, permalink.
function polaris_woo_produtos($busca = null, $porPagina = 10, $status = null) {
    $porPagina = max(1, min(100, (int) $porPagina));
    $valid = ['any', 'draft', 'pending', 'private', 'publish'];
    if ($status !== null && !in_array($status, $valid, true)) {
        return ['ok' => false, 'dados' => null, 'http' => 0,
                'erro' => 'status inválido; aceita: ' . implode(', ', $valid)];
    }
    $r = polaris_woo_get('products', ['search' => $busca, 'per_page' => $porPagina, 'status' => $status]);
    if (!$r['ok']) return $r;
    $r['dados'] = array_map(fn($p) => [
        'id'           => $p['id']           ?? null,
        'nome'         => $p['name']         ?? null,
        'sku'          => $p['sku']          ?? null,
        'preco'        => $p['price']        ?? null,
        'estoque'      => $p['stock_status'] ?? null,
        'link'         => $p['permalink']    ?? null,
    ], $r['dados']);
    return $r;
}

function polaris_woo_produto($id) {
    $id = (int) $id;
    if ($id <= 0) return ['ok' => false, 'dados' => null, 'http' => 0, 'erro' => 'id de produto inválido'];
    return polaris_woo_get('products/' . $id);
}

// --- Pedidos ----------------------------------------------------------
// A lista de status saiu do enum do MCP. 'refunded' e 'cancelled' são o
// que torna a taxa de devolução calculável.
function polaris_woo_pedidos($porPagina = 10, $status = null) {
    $porPagina = max(1, min(100, (int) $porPagina));
    $valid = ['any', 'pending', 'processing', 'on-hold', 'completed', 'cancelled', 'refunded', 'failed'];
    if ($status !== null && !in_array($status, $valid, true)) {
        return ['ok' => false, 'dados' => null, 'http' => 0,
                'erro' => 'status inválido; aceita: ' . implode(', ', $valid)];
    }
    $r = polaris_woo_get('orders', [
        'per_page' => $porPagina, 'status' => $status,
        'orderby'  => 'date',     'order'  => 'desc',
    ]);
    if (!$r['ok']) return $r;
    $r['dados'] = array_map(fn($o) => [
        'id'      => $o['id']           ?? null,
        'numero'  => $o['number']       ?? null,
        'status'  => $o['status']       ?? null,
        'total'   => $o['total']        ?? null,
        'moeda'   => $o['currency']     ?? null,
        'data'    => $o['date_created'] ?? null,
        'cliente' => $o['billing']['email'] ?? null,
    ], $r['dados']);
    return $r;
}

// --- Relatório de vendas ---------------------------------------------
// É o que alimenta Vendas e Ticket médio do Dashboard Executivo.
function polaris_woo_relatorio_vendas($periodo = 'week') {
    $valid = ['week', 'month', 'last_month', 'year'];
    if (!in_array($periodo, $valid, true)) {
        return ['ok' => false, 'dados' => null, 'http' => 0,
                'erro' => 'periodo inválido; aceita: ' . implode(', ', $valid)];
    }
    return polaris_woo_get('reports/sales', ['period' => $periodo]);
}


// ------------------------------------------------------------
// A PARTIR DAQUI: só roda quando conectores.php é acessado DIRETO
// (webhook chegando, ou o painel pedindo status). Se esse arquivo foi
// só INCLUÍDO de dentro do polaris.php (pra usar uma função, tipo
// Hotmart), pula tudo isso — as funções acima já estão disponíveis,
// só não queremos rodar de novo a parte de status/webhook por engano.
// ------------------------------------------------------------
if (!defined('POLARIS_CONECTORES_SO_FUNCOES')) {

// ------------------------------------------------------------
// STATUS: devolve quais conectores já têm credencial configurada —
// restrito a admin autenticado para não expor inventário de APIs.
// ------------------------------------------------------------
function polaris_conectores_autenticar_admin() {
    $token = trim((string)($_SERVER['HTTP_X_POLARIS_TOKEN'] ?? ($_SERVER['HTTP_X_ADMIN_TOKEN'] ?? '')));
    if ($token === '') {
        $authHeader = (string)($_SERVER['HTTP_AUTHORIZATION'] ?? ($_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ?? ''));
        if (stripos($authHeader, 'Bearer ') === 0) {
            $token = trim(substr($authHeader, 7));
        }
    }
    if ($token === '') {
        return [false, 401, 'Autenticação obrigatória.'];
    }
    if (defined('ADMIN_TOKEN') && ADMIN_TOKEN !== '' && hash_equals((string)ADMIN_TOKEN, $token)) {
        return [true, 200, ''];
    }
    if (defined('POLARIS_USERS') && is_array(POLARIS_USERS)) {
        foreach (POLARIS_USERS as $tokCfg => $infoCfg) {
            if (is_string($tokCfg) && $tokCfg !== '' && hash_equals($tokCfg, $token)) {
                $isAdm = !empty($infoCfg['admin']) || !empty($infoCfg['master_admin']) || in_array($infoCfg['role'] ?? '', ['admin', 'master_admin'], true);
                return [$isAdm, $isAdm ? 200 : 403, $isAdm ? '' : 'Acesso restrito a administradores.'];
            }
        }
    }
    $arqAdmins = POLARIS_SECRETS_DIR . '/admins-extra.json';
    if (is_file($arqAdmins)) {
        $extras = polaris_json_ler($arqAdmins);
        if (is_array($extras)) {
            $agora = time();
            foreach ($extras as $adm) {
                if (!empty($adm['revogado_em'])) continue;
                if (!empty($adm['expira_em']) && (int)$adm['expira_em'] <= $agora) continue;
                if (!empty($adm['token']) && hash_equals((string)$adm['token'], $token)) {
                    $isAdm = !empty($adm['admin']) || !empty($adm['master_admin']) || in_array($adm['role'] ?? '', ['admin', 'master_admin'], true);
                    return [$isAdm, $isAdm ? 200 : 403, $isAdm ? '' : 'Acesso restrito a administradores.'];
                }
            }
        }
    }
    foreach ([__DIR__ . '/bootstrap.php', __DIR__ . '/../bootstrap.php'] as $_connBoot) {
        if (is_file($_connBoot)) {
            require_once $_connBoot;
            break;
        }
    }
    if (class_exists('\\Polaris\\Auth\\AuthService')) {
        $authUser = (new \Polaris\Auth\AuthService())->resolveCurrentUser($token);
        if (is_array($authUser) && empty($authUser['crianca'])) {
            $isAdm = !empty($authUser['admin']) || !empty($authUser['master_admin']) || in_array($authUser['role'] ?? '', ['admin', 'master_admin'], true);
            return [$isAdm, $isAdm ? 200 : 403, $isAdm ? '' : 'Acesso restrito a administradores.'];
        }
    }
    return [false, 401, 'Token inválido ou expirado.'];
}

if (($_GET['acao'] ?? $_POST['acao'] ?? '') === 'status') {
    [$okAuthStatus, $codeStatus, $msgStatus] = polaris_conectores_autenticar_admin();
    if (!$okAuthStatus) {
        http_response_code($codeStatus);
        echo json_encode(['ok' => false, 'erro' => $msgStatus]);
        exit;
    }
    echo json_encode([
        'whatsapp'  => polaris_conector_configurado('WHATSAPP_TOKEN'),
        'instagram' => polaris_conector_configurado('INSTAGRAM_TOKEN'),
        'tiktok'    => polaris_conector_configurado('TIKTOK_ACCESS_TOKEN'),
        'youtube'   => polaris_conector_configurado('YOUTUBE_OAUTH_TOKEN'),
        'facebook'  => polaris_conector_configurado('FACEBOOK_PAGE_TOKEN'),
        'linkedin'  => polaris_conector_configurado('LINKEDIN_ACCESS_TOKEN'),
        'x'         => polaris_conector_configurado('X_ACCESS_TOKEN'),
        'hotmart'   => polaris_conector_configurado('HOTMART_CLIENT_ID'),
        'eduzz'     => polaris_conector_configurado('EDUZZ_API_KEY'),
        'kiwify'    => polaris_conector_configurado('KIWIFY_CLIENT_ID'),
        'monetizze' => polaris_conector_configurado('MONETIZZE_TOKEN'),
    ]);
    exit;
}

// ------------------------------------------------------------
// WEBHOOK: WhatsApp e Instagram/Facebook usam esse mesmo padrão da Meta
// pra receber mensagens (GET pra verificar, POST quando chega mensagem)
// ------------------------------------------------------------
if ($_SERVER['REQUEST_METHOD'] === 'GET' && isset($_GET['hub_mode'])) {
    if (($_GET['hub_mode'] ?? '') === 'subscribe'
        && polaris_conector_configurado('WHATSAPP_VERIFY_TOKEN')
        && is_string($_GET['hub_verify_token'] ?? null)
        && hash_equals((string)WHATSAPP_VERIFY_TOKEN, (string)$_GET['hub_verify_token'])) {
        if (!headers_sent()) {
            header('Content-Type: text/plain; charset=utf-8');
        }
        echo (string)($_GET['hub_challenge'] ?? '');
        exit;
    }
    http_response_code(403);
    exit;
}

// ------------------------------------------------------------
// WEBHOOK: MENSAGENS RECEBIDAS NO WHATSAPP (Meta Cloud API) — entrada do
// agente de WhatsApp. Formato documentado pela Meta:
//   {"object":"whatsapp_business_account","entry":[{"changes":[{"value":{
//      "contacts":[{"profile":{"name":"..."},"wa_id":"..."}],
//      "messages":[{"from":"5511...","id":"wamid...","timestamp":"...",
//                   "type":"text","text":{"body":"..."}}]}}]}]}
// FALHA SEGURA: sem WHATSAPP_APP_SECRET configurado ou com assinatura
// X-Hub-Signature-256 inválida, nada é guardado. A mensagem é conteúdo de
// terceiros: só vira texto numa caixa de entrada, nunca instrução.
// O que o agente faz com ela (triagem, rascunho) mora em polaris.php.
// ------------------------------------------------------------
if (!defined('WHATSAPP_ENTRADA_FILE')) define('WHATSAPP_ENTRADA_FILE', POLARIS_SECRETS_DIR . '/whatsapp-entrada.json');
$wppBruto = $_SERVER['REQUEST_METHOD'] === 'POST' ? (string) file_get_contents('php://input') : '';
$wppJson = $wppBruto !== '' ? json_decode($wppBruto, true) : null;
if (is_array($wppJson) && ($wppJson['object'] ?? '') === 'whatsapp_business_account') {
    // O mesmo registro de metadados que o webhook genérico (mais abaixo) sempre fez
    // para qualquer POST da Meta: plataforma, entradas, tamanho e hash — nunca o corpo.
    polaris_webhook_log_append('Webhook Meta recebido | plataforma=whatsapp_business_account | entradas=' . (is_array($wppJson['entry'] ?? null) ? count($wppJson['entry']) : 0) . ' | tamanho=' . strlen($wppBruto) . 'b | hash=' . substr(hash('sha256', $wppBruto), 0, 16));
    if (!polaris_conector_configurado('WHATSAPP_APP_SECRET')) {
        http_response_code(401);
        exit;
    }
    $wppAssinatura = $_SERVER['HTTP_X_HUB_SIGNATURE_256'] ?? '';
    $wppEsperada = 'sha256=' . hash_hmac('sha256', $wppBruto, WHATSAPP_APP_SECRET);
    if ($wppAssinatura === '' || !hash_equals($wppEsperada, $wppAssinatura)) {
        polaris_registrar_auditoria('webhook-whatsapp', 'whatsapp_assinatura_invalida', 'Mensagem recebida com assinatura ausente ou inválida — NÃO guardada.', 'webhook');
        http_response_code(401);
        exit;
    }
    $wppRecebidas = [];
    foreach (($wppJson['entry'] ?? []) as $wppEntry) {
        foreach (($wppEntry['changes'] ?? []) as $wppChange) {
            $wppValor = $wppChange['value'] ?? [];
            $wppNomes = [];
            foreach (($wppValor['contacts'] ?? []) as $wppC) $wppNomes[(string) ($wppC['wa_id'] ?? '')] = (string) ($wppC['profile']['name'] ?? '');
            foreach (($wppValor['messages'] ?? []) as $wppM) {
                $wppTipo = (string) ($wppM['type'] ?? 'text');
                $wppTexto = $wppTipo === 'text' ? (string) ($wppM['text']['body'] ?? '') : '[' . $wppTipo . ']';
                $wppRecebidas[] = [
                    'id' => (string) ($wppM['id'] ?? ''), 'de' => preg_replace('/\D/', '', (string) ($wppM['from'] ?? '')),
                    'nome' => mb_substr($wppNomes[(string) ($wppM['from'] ?? '')] ?? '', 0, 80),
                    'texto' => mb_substr($wppTexto, 0, 1000), 'tipo' => $wppTipo, 'ts' => (int) ($wppM['timestamp'] ?? 0),
                    'recebido_em' => date('c'), 'processado' => false,
                ];
            }
        }
    }
    $wppRecebidas = array_values(array_filter($wppRecebidas, fn($m) => $m['id'] !== '' && $m['de'] !== ''));
    if ($wppRecebidas) {
        polaris_json_transacao(WHATSAPP_ENTRADA_FILE, function ($caixa) use ($wppRecebidas) {
            $caixa = is_array($caixa) ? $caixa : [];
            $ids = array_column($caixa, 'id');
            foreach ($wppRecebidas as $m) { if (!in_array($m['id'], $ids, true)) $caixa[] = $m; }
            return [array_slice($caixa, -500), null];
        }, null);
    }
    polaris_webhook_log_append('WhatsApp entrada: ' . count($wppRecebidas) . ' mensagem(ns)');
    echo 'EVENT_RECEIVED';
    exit;
}

// ------------------------------------------------------------
// NOTIFICAÇÃO DE SAQUE PIX (Mercado Pago Payouts) — 19/11/2026.
// A URL vai no pedido de saque com ?polaris_payout=1. A notificação chega SEM assinatura, então o
// corpo só serve para saber QUAL saque olhar: a decisão sai de uma consulta nossa à API do Mercado
// Pago, pela referência guardada no saque. Quem forjar uma notificação só faz a gente perguntar.
// ------------------------------------------------------------
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_GET['polaris_payout'] ?? '') === '1') {
    $poCorpo = json_decode((string) file_get_contents('php://input'), true);
    $poRef = is_array($poCorpo) ? (string) ($poCorpo['external_reference'] ?? ($poCorpo['payout']['external_reference'] ?? '')) : '';
    $poLedger = polaris_bank_ledger_mp();
    if ($poLedger === null) {
        http_response_code(500); // o Mercado Pago tenta de novo
        echo json_encode(['ok' => false]);
        exit;
    }
    $poId = \Polaris\Bank\SaquesPix::idDaReferencia($poRef);
    $poStatus = 'ignorado';
    if ($poId > 0) {
        $poGw = \Polaris\Bank\MercadoPagoPayoutGateway::fromConfig(polaris_mp_notification_url(polaris_mp_host_publico()) . '?polaris_payout=1');
        if ($poGw !== null) {
            $poStatus = \Polaris\Bank\SaquesPix::conciliar($poLedger, $poGw, $poId);
        }
    }
    polaris_webhook_log_append('MP saque ' . substr($poRef, 0, 60) . ' | ' . $poStatus);
    echo json_encode(['ok' => true]);
    exit;
}

// ------------------------------------------------------------
// WEBHOOK MERCADOPAGO — chega em POST com "type"/"topic" na query string
// (nunca vem 'acao'), formato bem diferente do webhook da Meta acima.
// Checa isso ANTES do catch-all genérico de baixo, senão cairia lá.
// ------------------------------------------------------------
$mpCorpoBruto = null;
$mpJsonCorpo = null;
$mpTopic = $_GET['type'] ?? $_GET['topic'] ?? '';
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $mpTopic === '') {
    $mpCorpoBruto = file_get_contents('php://input');
    $mpJsonCorpo = json_decode((string) $mpCorpoBruto, true);
    if (is_array($mpJsonCorpo)) {
        $mpTopic = (string) ($mpJsonCorpo['type'] ?? $mpJsonCorpo['topic'] ?? '');
    }
}
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $mpTopic === 'payment') {
    if ($mpJsonCorpo === null) {
        $mpCorpoBruto = file_get_contents('php://input');
        $mpJsonCorpo = json_decode((string) $mpCorpoBruto, true);
    }
    $mpDataId = (string) (
        $_GET['data_id']
        ?? ($_GET['data']['id'] ?? null)
        ?? $_GET['id']
        ?? (is_array($mpJsonCorpo) ? ($mpJsonCorpo['data']['id'] ?? $mpJsonCorpo['id'] ?? '') : '')
    );
    $mpXSignature = $_SERVER['HTTP_X_SIGNATURE'] ?? '';
    $mpXRequestId = $_SERVER['HTTP_X_REQUEST_ID'] ?? '';

    // Falha segura #1: assinatura ausente/inválida — nunca credita,
    // sempre registra a tentativa na auditoria (não só no log de
    // arquivo, que ninguém olha no dia a dia).
    if (!polaris_mp_verificar_assinatura($mpXSignature, $mpXRequestId, $mpDataId)) {
        polaris_webhook_log_append('MP assinatura inválida, ignorado | data_id=' . $mpDataId);
        polaris_registrar_auditoria('webhook-mercadopago', 'mp_assinatura_invalida', "Notificação de pagamento com assinatura ausente ou inválida, data_id={$mpDataId} — NÃO creditado.", 'webhook');
        http_response_code(401);
        exit;
    }

    $pagamento = polaris_mp_buscar_pagamento($mpDataId);
    polaris_webhook_log_append('MP payment ' . $mpDataId . ' | status=' . ($pagamento['status'] ?? '?'));

    // Falha segura #2: assinatura bateu, mas a API da MercadoPago não
    // devolveu um pagamento de verdade pra esse ID — nunca credita.
    // Responde 200 mesmo assim (não é erro nosso, é um ID que nunca vai
    // resolver — devolver erro só faria a MercadoPago insistir à toa).
    if (!$pagamento || empty($pagamento['id'])) {
        polaris_registrar_auditoria('webhook-mercadopago', 'mp_pagamento_nao_encontrado', "data_id={$mpDataId} — API da MercadoPago não devolveu o pagamento. NÃO creditado.", 'webhook');
        echo json_encode(['ok' => true]);
        exit;
    }

    // Pix de pedido do Mart ("cgped:..."): paga o pedido da Community (growth/pagamento_pix.php), em reais, só
    // quando o pagamento consultado bate com a cobrança gerada. Idempotente pelo id do pagamento.
    if (strncmp((string) ($pagamento['external_reference'] ?? ''), 'cgped:', 6) === 0) {
        $pxR = polaris_pedido_pix_confirmar($pagamento);
        if ($pxR === null) { http_response_code(500); echo json_encode(['ok' => false]); exit; }   // o Mercado Pago tenta de novo
        polaris_webhook_log_append('MP Pix de pedido ' . $pagamento['id'] . ' | ' . $pxR['acao']);
        echo json_encode(['ok' => true]);
        exit;
    }

    // Depósito do Polaris Bank (referência "pbank:..."): vai para o ledger em reais, não para o saldo
    // extra. O crédito é idempotente pelo id do pagamento (reenvio e conciliação não duplicam).
    if (strncmp((string) ($pagamento['external_reference'] ?? ''), 'pbank:', 6) === 0) {
        $bkLedger = polaris_bank_ledger_mp();
        if ($bkLedger === null) {
            http_response_code(500);
            echo json_encode(['ok' => false]);
            exit;
        }
        $bkTeto = (defined('MERCADOPAGO_VALOR_MAXIMO_AUTOMATICO') && MERCADOPAGO_VALOR_MAXIMO_AUTOMATICO > 0) ? (float) MERCADOPAGO_VALOR_MAXIMO_AUTOMATICO : 500.0;
        try {
            $bk = \Polaris\Bank\DepositoPixMercadoPago::creditar($bkLedger, $pagamento, $bkTeto);
        } catch (\Throwable $e) {
            polaris_registrar_auditoria('webhook-mercadopago', 'bank_deposito_falhou', 'Pagamento ' . $pagamento['id'] . ': ' . $e->getMessage(), 'webhook');
            http_response_code(500);
            echo json_encode(['ok' => false]);
            exit;
        }
        polaris_webhook_log_append('MP depósito Bank ' . $pagamento['id'] . ' | ' . $bk['acao']);
        if ($bk['acao'] === 'revisao' || $bk['acao'] === 'creditado') {
            polaris_registrar_auditoria('webhook-mercadopago', 'bank_deposito_' . $bk['acao'],
                'Pagamento ' . $pagamento['id'] . ' (R$ ' . number_format((float) ($pagamento['transaction_amount'] ?? 0), 2, ',', '.') . ')' . (isset($bk['motivo']) ? ': ' . $bk['motivo'] : ''), 'webhook');
        }
        echo json_encode(['ok' => true]);
        exit;
    }

    if (($pagamento['status'] ?? '') === 'approved') {
        $paymentIdReal = (string) $pagamento['id'];
        // external_reference sai daqui no formato "slug:plano", criado em
        // polaris_mp_criar_preferencia() — nunca confia em nada que não
        // seja isso + o valor que a própria MercadoPago confirma que
        // recebeu (transaction_amount), nunca um valor mandado pelo cliente.
        $partesRef = explode(':', $pagamento['external_reference'] ?? '', 2);
        $slugPagamento = $partesRef[0] ?? null;
        $planoPagamento = $partesRef[1] ?? null;
        $valorPago = (float) ($pagamento['transaction_amount'] ?? 0);

        // Falha segura #3: aprovado mas sem slug/valor utilizável — nunca credita.
        if (!$slugPagamento || $valorPago <= 0) {
            polaris_registrar_auditoria('webhook-mercadopago', 'mp_pagamento_malformado', "Pagamento {$paymentIdReal} aprovado mas sem slug/valor válido no external_reference ('" . ($pagamento['external_reference'] ?? '') . "') — NÃO creditado.", 'webhook');
            echo json_encode(['ok' => true]);
            exit;
        }

        // Decisão única (teto + casamento de pacote) ANTES da marcação de
        // idempotência: pagamento que vai para revisão manual não pode ser
        // marcado como processado, nem duplicado na fila de revisão em reenvios.
        $limiteMaxAutomatico = (defined('MERCADOPAGO_VALOR_MAXIMO_AUTOMATICO') && MERCADOPAGO_VALOR_MAXIMO_AUTOMATICO > 0)
            ? (float) MERCADOPAGO_VALOR_MAXIMO_AUTOMATICO : 500.0;
        $decisao = polaris_mp_credito_usd($planoPagamento, $valorPago);
        $ehRecarga = $decisao['tipo'] === 'recarga';
        $idPacotePago = $decisao['pacote'];

        if ($valorPago > $limiteMaxAutomatico || !$decisao['ok']) {
            $arqRevisao = POLARIS_SECRETS_DIR . '/pagamentos-pendentes-revisao.json';
            $motivoRev = $valorPago > $limiteMaxAutomatico ? 'valor_acima_teto_automatico' : ($decisao['motivo'] ?? 'revisao_manual');
            $novoPendente = ['payment_id' => $paymentIdReal, 'slug' => $slugPagamento, 'plano' => $planoPagamento, 'valor' => $valorPago, 'motivo' => $motivoRev, 'ts' => time()];
            [, $adicionouRevisao] = polaris_json_transacao($arqRevisao, function ($pendentes) use ($novoPendente, $paymentIdReal) {
                foreach ($pendentes as $pExistente) {
                    if ((string) ($pExistente['payment_id'] ?? '') === $paymentIdReal) {
                        return [null, false];
                    }
                }
                $pendentes[] = $novoPendente;
                return [$pendentes, true];
            }, false);
            if ($adicionouRevisao) {
                if ($valorPago > $limiteMaxAutomatico) {
                    polaris_registrar_auditoria('webhook-mercadopago', 'mp_pagamento_valor_suspeito', "Pagamento {$paymentIdReal} de R\$ " . number_format($valorPago, 2, ',', '.') . " pra '{$slugPagamento}' passou do limite automático (R\$ " . number_format($limiteMaxAutomatico, 2, ',', '.') . ") — NÃO creditado, aguardando aprovação manual.", 'webhook');
                } else {
                    polaris_registrar_auditoria('webhook-mercadopago', 'mp_recarga_sem_pacote',
                        "Pagamento {$paymentIdReal} marcado como recarga ('{$planoPagamento}') veio com R\$ " . number_format($valorPago, 2, ',', '.') . ", que nao bate com nenhum pacote da tabela — NAO creditado, aguardando conferencia manual.", 'webhook');
                }
                polaris_mp_notificar_admin_revisao($slugPagamento, $valorPago, $paymentIdReal);
            }
            echo json_encode(['ok' => true]);
            exit;
        }

        // Idempotência: só marca após validação de decisão positiva; trava com LOCK_EX.
        $statusIdempotencia = polaris_mp_ja_processado_ou_marca($paymentIdReal);
        if ($statusIdempotencia === 'duplicado') {
            polaris_webhook_log_append("MP payment {$paymentIdReal} | reenvio, já processado antes — ignorado");
            echo json_encode(['ok' => true]);
            exit;
        }
        if ($statusIdempotencia === 'erro') {
            polaris_registrar_auditoria('webhook-mercadopago', 'mp_idempotencia_falhou', "Pagamento {$paymentIdReal} — não foi possível travar/ler o arquivo de controle de idempotência. NÃO creditado por segurança; confira manualmente.", 'webhook');
            echo json_encode(['ok' => true]);
            exit;
        }

        $creditoUsd = (float) $decisao['usd'];
        $novoSaldoCreditado = polaris_adicionar_saldo_extra(
            $slugPagamento, $creditoUsd,
            $ehRecarga ? 'Recarga Pix via MP'
                : ($decisao['tipo'] === 'plano' ? "Pagamento do plano {$planoPagamento} (sem crédito de uso)" : 'Pagamento MercadoPago'),
            (string) $paymentIdReal,
            'webhook-mercadopago'
        );
        if ($novoSaldoCreditado === null) {
            if (function_exists('polaris_mp_desmarcar_processado')) {
                polaris_mp_desmarcar_processado($paymentIdReal);
            }
            polaris_registrar_auditoria('webhook-mercadopago', 'mp_credito_falhou', "Pagamento {$paymentIdReal} falhou ao gravar saldo em saldos-extra.json — marcação revertida para permitir reprocessamento.", 'webhook');
            http_response_code(500);
            echo json_encode(['ok' => false, 'erro' => 'Falha ao persistir crédito.']);
            exit;
        }
        if ($planoPagamento) {
            polaris_atualizar_plano_usuario($slugPagamento, $planoPagamento);
        }
        $valorReservadoFundoInfra = round($valorPago * FUNDO_INFRA_PERCENTUAL, 2);
        $totalFundoInfraAtual = polaris_fundo_infra_reservar($valorReservadoFundoInfra);
        polaris_conector_registrar_sucesso('mercadopago');
        polaris_registrar_auditoria(
            'webhook-mercadopago',
            'pagamento_automatico',
            "Pagamento MercadoPago {$paymentIdReal} aprovado: R\$ " . number_format($valorPago, 2, ',', '.') . " (" . ($ehRecarga ? "recarga {$idPacotePago}, US\$ " . number_format($creditoUsd, 2, ',', '.') . " de tabela" : ($decisao['tipo'] === 'plano' ? "plano, sem crédito de uso" : "US\$ " . number_format($creditoUsd, 2, ',', '.') . " na carteira, cotação " . COTACAO_USD_BRL)) . ") creditado pra '{$slugPagamento}'" . ($planoPagamento ? ", plano atualizado pra '{$planoPagamento}'" : '') . ". R\$ " . number_format($valorReservadoFundoInfra, 2, ',', '.') . ' reservado pro Fundo de Infra (total agora R$ ' . number_format($totalFundoInfraAtual ?? 0, 2, ',', '.') . ').',
            'webhook'
        );
    }
    echo json_encode(['ok' => true]);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && !isset($_POST['acao'])) {
    // Mensagem recebida via webhook (WhatsApp/Instagram/Facebook) — só
    // registra por enquanto, processamento real entra quando a credencial
    // estiver configurada e o fluxo for ligado ao polaris.php.
    // NUNCA grava o corpo em claro — ver polaris_webhook_log_append lá em
    // cima. Só o suficiente pra saber que algo chegou e correlacionar
    // depois: plataforma, quantas entradas, tamanho e um hash do corpo.
    $corpoWebhook = $mpCorpoBruto !== null ? $mpCorpoBruto : file_get_contents('php://input');
    $metaWebhook = json_decode($corpoWebhook, true);
    $plataformaWebhook = is_array($metaWebhook) ? (string) ($metaWebhook['object'] ?? 'desconhecido') : 'desconhecido';
    $qtdEntradasWebhook = (is_array($metaWebhook) && is_array($metaWebhook['entry'] ?? null)) ? count($metaWebhook['entry']) : 0;
    $hashWebhook = substr(hash('sha256', $corpoWebhook), 0, 16);
    polaris_webhook_log_append("Webhook Meta recebido | plataforma={$plataformaWebhook} | entradas={$qtdEntradasWebhook} | tamanho=" . strlen($corpoWebhook) . "b | hash={$hashWebhook}");
    echo json_encode(['ok' => true]);
    exit;
}

} // fim do if (!defined('POLARIS_CONECTORES_SO_FUNCOES'))
