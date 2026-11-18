<?php
// ============================================================
// CHECKOUT_SELF_SERVICE.PHP — Compra de plano pago sem admin, público
// (sem token, qualquer um acessa) — mesma ideia de cadastro.php, mas
// pra quem está COMPRANDO um plano pago, não se cadastrando de graça.
// ============================================================
// FLUXO (2 caminhos, mesma preferência de pagamento no fim dos dois):
//   'novo'      — pessoa sem conta ainda: mesma validação de
//                 cadastro.php (nome/e-mail/senha/termo), mas grava
//                 status 'pendente_pagamento' em vez de 'aprovado' —
//                 por isso ela NÃO consegue logar ainda (a resolução
//                 de token em polaris.php só aceita status 'aprovado').
//                 Só existe uma forma de sair de 'pendente_pagamento':
//                 o webhook real do MercadoPago (conectores.php)
//                 confirmando o pagamento e chamando
//                 polaris_atualizar_plano_usuario(), que agora também
//                 aprova esse cadastro (ver polaris.php). Nunca libera
//                 acesso antes disso — fail closed por construção, não
//                 por uma checagem extra que dá pra esquecer.
//   'existente' — pessoa que já tem conta (upgrade): identifica pelo
//                 token de acesso dela (mesma resolução de identidade
//                 que polaris.php usa pra qualquer pedido — sócio via
//                 POLARIS_USERS, admin extra, ou pré-cadastro aprovado),
//                 sem criar cadastro novo nenhum.
// Os dois caminhos terminam chamando a MESMA polaris_mp_criar_preferencia()
// que o admin já usa em 'mp_criar_link_pagamento' — não duplica a
// integração com o MercadoPago, só o jeito de descobrir o slug.
//
// 'status' (polling da tela de retorno em /planos.html): dado slug+
// plano, diz se já confirmou, se caiu em revisão manual (valor fora do
// esperado — MERCADOPAGO_VALOR_MAXIMO_AUTOMATICO) ou se ainda está
// esperando o webhook chegar. Nunca inventa "confirmado" sem checar o
// arquivo de planos de verdade.
// ============================================================

declare(strict_types=1);

// __DIR__ aqui = .../public_html/api (mesma pasta de polaris.php e
// conectores.php no servidor — precisa de polaris_mp_criar_preferencia()
// de conectores.php, por isso fica nessa profundidade, não na raiz
// como cadastro.php).
// Duas profundidades, mesmo padrão do polaris.php e do identidade.php: a
// instalação da raiz acha o config em ../../, a da pasta 3.0 em ../../../.
// Este arquivo tinha profundidade FIXA e por isso morria na 3.0 antes de
// executar uma linha sequer — o checkout inteiro ficava fora do ar lá, em
// silêncio, porque ninguém o testava.
$polarisCheckoutConfig = null;
foreach ([__DIR__ . '/../../polaris-secrets/config.php',
          __DIR__ . '/../../../polaris-secrets/config.php'] as $candidato) {
    if (file_exists($candidato)) { $polarisCheckoutConfig = $candidato; break; }
}
if ($polarisCheckoutConfig === null) {
    http_response_code(500);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['ok' => false, 'erro' => 'Configuração não encontrada.']);
    exit;
}
require_once($polarisCheckoutConfig);
if (!defined('POLARIS_SECRETS_DIR')) define('POLARIS_SECRETS_DIR', dirname($polarisCheckoutConfig));
foreach ([__DIR__ . '/protecao-infantil.php', __DIR__ . '/../protecao-infantil.php'] as $_piCheckoutArq) {
    if (file_exists($_piCheckoutArq)) { require_once $_piCheckoutArq; break; }
}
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

if (defined('ALLOWED_ORIGIN') && trim((string) ALLOWED_ORIGIN) !== '') {
    header('Access-Control-Allow-Origin: ' . ALLOWED_ORIGIN);
}
header('Access-Control-Allow-Methods: POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') { http_response_code(204); exit; }
if ($_SERVER['REQUEST_METHOD'] !== 'POST') { http_response_code(405); exit; }

header('Content-Type: application/json; charset=utf-8');

$viaHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
    || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
if (!$viaHttps) {
    http_response_code(403);
    echo json_encode(['ok' => false, 'erro' => 'HTTPS obrigatório.']);
    exit;
}

define('PRECADASTROS_FILE_CHECKOUT', POLARIS_SECRETS_DIR . '/pre-cadastros.json');
define('PLANOS_USUARIOS_FILE_CHECKOUT', POLARIS_SECRETS_DIR . '/planos-usuarios.json');
define('REVISAO_MANUAL_FILE_CHECKOUT', POLARIS_SECRETS_DIR . '/pagamentos-pendentes-revisao.json');
define('AUDITORIA_FILE_CHECKOUT', POLARIS_SECRETS_DIR . '/auditoria.json');
define('TENTATIVAS_CHECKOUT_FILE', POLARIS_SECRETS_DIR . '/tentativas-checkout.json');
define('NOTIFICACOES_FILE_CHECKOUT', POLARIS_SECRETS_DIR . '/notificacoes.json');
// Mesma versão de referência de cadastro.php/polaris.php — se o Termo
// mudar de versão, atualiza nos 3 lugares.
if (!defined('TERMO_VERSAO')) { define('TERMO_VERSAO', '2026-09-10'); }

// Fonte da verdade de preço/permissão é $PLANOS_DEFINICAO/$PLANOS_PRECOS_BRL
// em polaris.php — duplicado aqui só porque este arquivo nunca inclui
// polaris.php (ele começa exigindo POST+token pra QUALQUER coisa, o que
// quebraria os dois fluxos públicos deste arquivo). Mesmo padrão que o
// scaffold original já apontava: mude os DOIS lugares juntos se o preço
// mudar. 'free' fica de fora de propósito — nunca é comprado aqui.
$PLANOS_DEFINICAO_CHECKOUT = [
    'pro'     => ['nome' => 'Pro',     'preco' => 39.90,  'imagem' => true,  'video' => false, 'conectores' => false],
    'plus'    => ['nome' => 'Plus',    'preco' => 84.90,  'imagem' => true,  'video' => true,  'conectores' => true],
    'premium' => ['nome' => 'Premium', 'preco' => 139.90, 'imagem' => true,  'video' => true,  'conectores' => true],
];
$ORDEM_PLANOS_CHECKOUT = ['free' => 0, 'pro' => 1, 'plus' => 2, 'premium' => 3];

function polaris_checkout_ler_precadastros() {
    return polaris_json_ler(PRECADASTROS_FILE_CHECKOUT);
}
function polaris_checkout_salvar_precadastros($dados) {
    return polaris_json_escrever(PRECADASTROS_FILE_CHECKOUT, $dados);
}
function polaris_checkout_ler_planos_usuarios() {
    return polaris_json_ler(PLANOS_USUARIOS_FILE_CHECKOUT);
}
function polaris_checkout_slug($nome) {
    $map = ['á'=>'a','à'=>'a','ã'=>'a','â'=>'a','é'=>'e','ê'=>'e','í'=>'i','ó'=>'o','ô'=>'o','õ'=>'o','ú'=>'u','ç'=>'c'];
    $s = strtr(mb_strtolower(trim($nome)), $map);
    $s = preg_replace('/[^a-z0-9]+/', '-', $s);
    return trim($s, '-') ?: 'pessoa';
}
function polaris_checkout_registrar_auditoria($quemSlug, $acao, $detalhe = '') {
    // Terceiro escritor da MESMA auditoria (os outros são polaris.php e
    // conectores.php). Três códigos diferentes gravando no mesmo arquivo é
    // exatamente por que a trava precisa ser a mesma para todos.
    $entrada = ['quem' => $quemSlug, 'acao' => $acao, 'detalhe' => $detalhe, 'nivel_confirmacao' => 'publico_sem_token', 'ts' => time(), 'ip' => $_SERVER['REMOTE_ADDR'] ?? 'desconhecido'];
    polaris_json_transacao(AUDITORIA_FILE_CHECKOUT, function ($log) use ($entrada) {
        $log[] = $entrada;
        return [array_slice($log, -1000), null];
    });
}

// --- Rate limit (mesmo padrão de cadastro.php: 5 tentativas / 10min por IP) ---
function polaris_checkout_detectar_abuso() {
    $ip = $_SERVER['REMOTE_ADDR'] ?? 'desconhecido';
    $agora = time();
    $janela = 600;
    $limite = 8; // um pouco mais folgado que o cadastro puro — inclui o polling de status

    [, $tentativasDoIp] = polaris_json_transacao(TENTATIVAS_CHECKOUT_FILE,
        function ($tentativas) use ($ip, $agora, $janela) {
            foreach ($tentativas as $ipSalvo => $lista) {
                $tentativas[$ipSalvo] = array_values(array_filter($lista, fn($ts) => $agora - $ts < $janela));
                if (empty($tentativas[$ipSalvo])) unset($tentativas[$ipSalvo]);
            }
            $tentativas[$ip][] = $agora;
            return [$tentativas, count($tentativas[$ip])];
        }, 0);
    return $tentativasDoIp > $limite;
}

function polaris_checkout_gerar_token_sessao(array $precadastrosAtuais = []): string {
    $tokensUsados = [];
    if (defined('POLARIS_USERS')) {
        foreach (POLARIS_USERS as $tok => $_info) {
            $tokensUsados[(string) $tok] = true;
        }
    }
    $arqAdmins = POLARIS_SECRETS_DIR . '/admins-extra.json';
    if (file_exists($arqAdmins)) {
        foreach (polaris_json_ler($arqAdmins) as $ae) {
            if (!empty($ae['token'])) $tokensUsados[(string) $ae['token']] = true;
        }
    }
    foreach ($precadastrosAtuais as $pc) {
        if (!empty($pc['token'])) $tokensUsados[(string) $pc['token']] = true;
    }
    for ($i = 0; $i < 8; $i++) {
        $candidato = 'spc_' . bin2hex(random_bytes(24));
        if (!isset($tokensUsados[$candidato])) return $candidato;
    }
    throw new RuntimeException('Falha ao gerar token único de sessão.');
}

function polaris_checkout_resolver_slug_por_token($token) {
    if (!$token) return null;
    if (defined('POLARIS_USERS')) {
        foreach (POLARIS_USERS as $tok => $info) {
            if (hash_equals((string) $tok, $token)) return $info['slug'] ?? null;
        }
    }
    $arqAdminsExtra = POLARIS_SECRETS_DIR . '/admins-extra.json';
    if (file_exists($arqAdminsExtra)) {
        $adminsExtra = polaris_json_ler($arqAdminsExtra);
        foreach ($adminsExtra as $ae) {
            if (($ae['status'] ?? 'ativo') === 'ativo' && hash_equals((string) $ae['token'], $token)) {
                if (!empty($ae['expira_em']) && strtotime($ae['expira_em']) < time()) return null;
                return $ae['slug'] ?? null;
            }
        }
    }
    foreach (polaris_checkout_ler_precadastros() as $pc) {
        if (($pc['status'] ?? '') === 'aprovado' && hash_equals((string) ($pc['token'] ?? ''), $token)) {
            return $pc['slug'] ?? null;
        }
    }
    return null;
}

// Plano efetivo de um slug — mesma sobreposição que polaris.php aplica
// (planos-usuarios.json vence sobre o plano de nascimento do cadastro).
function polaris_checkout_plano_efetivo($slug) {
    $planosAlterados = polaris_checkout_ler_planos_usuarios();
    if (isset($planosAlterados[$slug])) return $planosAlterados[$slug];
    foreach (polaris_checkout_ler_precadastros() as $pc) {
        if (($pc['slug'] ?? null) === $slug) return $pc['plano'] ?? 'free';
    }
    return 'free';
}

$corpoCheckout = file_get_contents('php://input');
$body = json_decode($corpoCheckout, true) ?? [];
$acaoCheckout = $body['acao'] ?? 'iniciar';

// --- 'planos': tabela de preços/recursos pra landing renderizar os cards
// sem hardcodar número nenhum no HTML. ---
if ($acaoCheckout === 'planos') {
    echo json_encode(['ok' => true, 'planos' => $PLANOS_DEFINICAO_CHECKOUT]);
    exit;
}

// --- 'status': polling da tela de retorno (planos.html?retorno=...) ---
if ($acaoCheckout === 'status') {
    $slugStatus = trim($body['slug'] ?? '');
    $planoStatus = trim($body['plano'] ?? '');
    if (!$slugStatus || !isset($PLANOS_DEFINICAO_CHECKOUT[$planoStatus])) {
        echo json_encode(['ok' => false, 'erro' => 'Parâmetros inválidos.']);
        exit;
    }
    $planoEfetivo = polaris_checkout_plano_efetivo($slugStatus);
    if (($ORDEM_PLANOS_CHECKOUT[$planoEfetivo] ?? 0) >= ($ORDEM_PLANOS_CHECKOUT[$planoStatus] ?? 0)) {
        echo json_encode(['ok' => true, 'situacao' => 'confirmado', 'plano' => $planoEfetivo]);
        exit;
    }
    $pendentesRevisao = polaris_json_ler(REVISAO_MANUAL_FILE_CHECKOUT);
    foreach ($pendentesRevisao as $pendente) {
        if (($pendente['slug'] ?? null) === $slugStatus) {
            echo json_encode(['ok' => true, 'situacao' => 'em_analise']);
            exit;
        }
    }
    echo json_encode(['ok' => true, 'situacao' => 'aguardando']);
    exit;
}

// --- 'iniciar' (padrão): cria a preferência de pagamento ---
if ($acaoCheckout !== 'iniciar') {
    echo json_encode(['ok' => false, 'erro' => 'Ação desconhecida.']);
    exit;
}

if (polaris_checkout_detectar_abuso()) {
    echo json_encode(['ok' => false, 'erro' => 'Muitas tentativas recentes originadas deste endereço. Tente novamente mais tarde.']);
    exit;
}

$modoCheckout = $body['modo'] ?? '';
$planoEscolhido = trim($body['plano'] ?? '');
if (!isset($PLANOS_DEFINICAO_CHECKOUT[$planoEscolhido])) {
    echo json_encode(['ok' => false, 'erro' => 'Plano inválido.', 'planos_validos' => array_keys($PLANOS_DEFINICAO_CHECKOUT)]);
    exit;
}

$slugParaCobrar = null;

if ($modoCheckout === 'existente') {
    $tokenExistente = trim($body['token'] ?? '');
    $slugParaCobrar = polaris_checkout_resolver_slug_por_token($tokenExistente);
    if (!$slugParaCobrar) {
        echo json_encode(['ok' => false, 'erro' => 'Conta não localizada. Verifique se o token de acesso informado está correto.']);
        exit;
    }
    $planoAtualExistente = polaris_checkout_plano_efetivo($slugParaCobrar);
    if (($ORDEM_PLANOS_CHECKOUT[$planoAtualExistente] ?? 0) >= ($ORDEM_PLANOS_CHECKOUT[$planoEscolhido] ?? 0)) {
        echo json_encode(['ok' => false, 'erro' => 'Essa conta já está nesse plano ou superior.']);
        exit;
    }
} elseif ($modoCheckout === 'novo') {
    $nomeNovo = trim($body['nome'] ?? '');
    $emailNovo = trim($body['email'] ?? '');
    $senhaNovo = trim($body['senha'] ?? '');
    $nascimentoNovo = trim($body['nascimento'] ?? '');
    $termoAceitoNovo = !empty($body['termo_aceito']);

    if (mb_strlen($nomeNovo) < 2) { echo json_encode(['ok' => false, 'erro' => 'Nome muito curto.']); exit; }
    if (!filter_var($emailNovo, FILTER_VALIDATE_EMAIL)) { echo json_encode(['ok' => false, 'erro' => 'E-mail inválido.']); exit; }
    if (mb_strlen($senhaNovo) < 6) { echo json_encode(['ok' => false, 'erro' => 'A senha precisa ter pelo menos 6 caracteres.']); exit; }
    $dataNascCheckout = DateTimeImmutable::createFromFormat('!Y-m-d', $nascimentoNovo);
    if ($nascimentoNovo === '' || !$dataNascCheckout || $dataNascCheckout->format('Y-m-d') !== $nascimentoNovo) {
        echo json_encode(['ok' => false, 'erro' => 'Escolha sua data de nascimento no calendário.']);
        exit;
    }
    if ($dataNascCheckout > new DateTimeImmutable('tomorrow', new DateTimeZone('UTC')) || (int)$dataNascCheckout->format('Y') < 1900) {
        echo json_encode(['ok' => false, 'erro' => 'Data de nascimento inválida.']);
        exit;
    }
    if (!$termoAceitoNovo) { echo json_encode(['ok' => false, 'erro' => 'Você precisa aceitar os Termos de Uso, Coleta de Dados, Política de Privacidade e Aceite de Permissões para continuar.']); exit; }

    $perfilIdadeCheckout = function_exists('polaris_pi_aplicar_idade')
        ? polaris_pi_aplicar_idade(['nascimento' => $nascimentoNovo])
        : ['nascimento' => $nascimentoNovo, 'crianca' => false];
    $senhaHashNovo = password_hash($senhaNovo, PASSWORD_DEFAULT);
    $agoraCheckout = time();

    [$gravadoCheckout, $resTxCheckout] = polaris_json_transacao(PRECADASTROS_FILE_CHECKOUT, function ($todos) use (
        $nomeNovo, $emailNovo, $senhaNovo, $senhaHashNovo, $nascimentoNovo, $perfilIdadeCheckout, $planoEscolhido, $agoraCheckout
    ) {
        foreach ($todos as $i => $existente) {
            if (strcasecmp((string)($existente['email'] ?? ''), $emailNovo) === 0) {
                if (($existente['status'] ?? '') !== 'pendente_pagamento') {
                    return [null, ['ok' => false, 'erro' => 'Este e-mail já possui cadastro ativo. Selecione "Já tenho conta" e informe seu token de acesso para realizar o upgrade.']];
                }
                $senhaConfere = !empty($existente['senha_hash'])
                    ? password_verify($senhaNovo, (string)$existente['senha_hash'])
                    : (!empty($existente['token']) && hash_equals((string)$existente['token'], $senhaNovo));
                if (!$senhaConfere) {
                    return [null, ['ok' => false, 'erro' => 'Já existe uma assinatura pendente para este e-mail. Informe a mesma senha usada antes para retomar, ou entre com seu token em "Já tenho conta".']];
                }
                if (empty($existente['senha_hash'])) {
                    $todos[$i]['senha_hash'] = $senhaHashNovo;
                    $todos[$i]['token'] = polaris_checkout_gerar_token_sessao($todos);
                }
                $todos[$i]['plano'] = $planoEscolhido;
                $todos[$i]['nascimento'] = $nascimentoNovo;
                $todos[$i]['crianca'] = !empty($perfilIdadeCheckout['crianca']);
                if (isset($perfilIdadeCheckout['idade'])) {
                    $todos[$i]['idade'] = $perfilIdadeCheckout['idade'];
                    $todos[$i]['cg_idade_declarada'] = $perfilIdadeCheckout['cg_idade_declarada'];
                    $todos[$i]['faixa_etaria'] = $perfilIdadeCheckout['faixa_etaria'];
                }
                $todos[$i]['termo_aceito_em'] = $agoraCheckout;
                $todos[$i]['termo_versao'] = TERMO_VERSAO;
                return [$todos, ['ok' => true, 'slug' => $todos[$i]['slug']]];
            }
        }

        $slugBase = polaris_checkout_slug($nomeNovo);
        $slugNovo = $slugBase;
        $sufixo = 2;
        $slugsExistentes = array_column($todos, 'slug');
        while (in_array($slugNovo, $slugsExistentes, true)) {
            $slugNovo = $slugBase . '-' . $sufixo;
            $sufixo++;
        }
        $registro = [
            'nome' => $nomeNovo,
            'email' => $emailNovo,
            'slug' => $slugNovo,
            'token' => polaris_checkout_gerar_token_sessao($todos),
            'senha_hash' => $senhaHashNovo,
            'status' => 'pendente_pagamento',
            'plano' => $planoEscolhido,
            'ts' => $agoraCheckout,
            'termo_aceito_em' => $agoraCheckout,
            'termo_versao' => TERMO_VERSAO,
            'nascimento' => $nascimentoNovo,
            'crianca' => !empty($perfilIdadeCheckout['crianca']),
        ];
        if (isset($perfilIdadeCheckout['idade'])) {
            $registro['idade'] = $perfilIdadeCheckout['idade'];
            $registro['cg_idade_declarada'] = $perfilIdadeCheckout['cg_idade_declarada'];
            $registro['faixa_etaria'] = $perfilIdadeCheckout['faixa_etaria'];
        }
        $todos[] = $registro;
        return [$todos, ['ok' => true, 'slug' => $slugNovo]];
    }, ['ok' => false, 'erro' => 'Não foi possível iniciar o cadastro. Tente novamente.'], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);

    if (empty($resTxCheckout['ok']) || empty($resTxCheckout['slug'])) {
        echo json_encode(['ok' => false, 'erro' => $resTxCheckout['erro'] ?? 'Erro ao preparar pré-cadastro.']);
        exit;
    }
    if ($gravadoCheckout === null) {
        http_response_code(500);
        echo json_encode(['ok' => false, 'erro' => 'Falha ao salvar pré-cadastro.']);
        exit;
    }
    $slugParaCobrar = $resTxCheckout['slug'];
} else {
    echo json_encode(['ok' => false, 'erro' => 'Informe "modo": "novo" ou "existente".']);
    exit;
}

if (!defined('POLARIS_CONECTORES_SO_FUNCOES')) define('POLARIS_CONECTORES_SO_FUNCOES', true);
require_once __DIR__ . '/conectores.php';

$precoEscolhido = $PLANOS_DEFINICAO_CHECKOUT[$planoEscolhido]['preco'];
$hostCheckout = polaris_mp_host_publico();
$resultadoPreferencia = polaris_mp_criar_preferencia(
    $slugParaCobrar . ':' . $planoEscolhido,
    $precoEscolhido,
    'StarsPolaris — plano ' . $PLANOS_DEFINICAO_CHECKOUT[$planoEscolhido]['nome'],
    [
        'success' => 'https://' . $hostCheckout . '/planos.html?retorno=1&slug=' . urlencode($slugParaCobrar) . '&plano=' . urlencode($planoEscolhido),
        'failure' => 'https://' . $hostCheckout . '/planos.html?retorno=falha',
        'pending' => 'https://' . $hostCheckout . '/planos.html?retorno=1&slug=' . urlencode($slugParaCobrar) . '&plano=' . urlencode($planoEscolhido),
    ]
);

polaris_checkout_registrar_auditoria($slugParaCobrar, 'checkout_self_service_publico_iniciado', "modo={$modoCheckout} plano={$planoEscolhido} valor={$precoEscolhido}");

if (empty($resultadoPreferencia['ok'])) {
    echo json_encode($resultadoPreferencia);
    exit;
}

echo json_encode([
    'ok' => true,
    'checkout_url' => $resultadoPreferencia['url_pagamento'],
    'slug' => $slugParaCobrar,
    'plano' => $planoEscolhido,
    'preco' => $precoEscolhido,
]);
