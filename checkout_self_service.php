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

header('Access-Control-Allow-Origin: ' . ALLOWED_ORIGIN);
header('Access-Control-Allow-Methods: POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') { http_response_code(204); exit; }
if ($_SERVER['REQUEST_METHOD'] !== 'POST') { http_response_code(405); exit; }

header('Content-Type: application/json; charset=utf-8');

define('PRECADASTROS_FILE_CHECKOUT', __DIR__ . '/../../polaris-secrets/pre-cadastros.json');
define('PLANOS_USUARIOS_FILE_CHECKOUT', __DIR__ . '/../../polaris-secrets/planos-usuarios.json');
define('REVISAO_MANUAL_FILE_CHECKOUT', __DIR__ . '/../../polaris-secrets/pagamentos-pendentes-revisao.json');
define('AUDITORIA_FILE_CHECKOUT', __DIR__ . '/../../polaris-secrets/auditoria.json');
define('TENTATIVAS_CHECKOUT_FILE', __DIR__ . '/../../polaris-secrets/tentativas-checkout.json');
define('NOTIFICACOES_FILE_CHECKOUT', __DIR__ . '/../../polaris-secrets/notificacoes.json');
// Mesma versão de referência de cadastro.php/polaris.php — se o Termo
// mudar de versão, atualiza nos 3 lugares.
if (!defined('TERMO_VERSAO')) { define('TERMO_VERSAO', '2026-08-04'); }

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

// Resolve um token pra slug — MESMA cadeia de prioridade que polaris.php
// usa pra "quem está pedindo isso": sócio fixo (POLARIS_USERS) -> admin
// extra -> pré-cadastro aprovado. Copiada (não incluída) de propósito —
// incluir polaris.php aqui rodaria a exigência de POST+token dele por
// cima deste fluxo público, que não faz sentido pros dois casos daqui.
// O token de acesso é a PRÓPRIA senha que a pessoa escolhe (mínimo de 6
// caracteres) e é ele que autentica cada chamada da API, no cabeçalho
// X-Polaris-Token. Nada conferia se essa senha já era o token de outra
// pessoa — e a resolução de token no polaris.php aceita a PRIMEIRA que
// casar. Duas contas com "123456" e a segunda pessoa entrava na conta da
// primeira: histórico, memória, tudo. Senha comum colide o tempo todo.
//
// Confere as três origens de token que a resolução do polaris.php também
// percorre: os sócios do config.php, os admins criados pelo Master, e os
// pré-cadastros — estes em QUALQUER status, porque um
// 'pendente_pagamento' vira 'aprovado' assim que o pagamento confirma.
// $emailDono deixa a própria pessoa reescolher a mesma senha ao retomar
// um cadastro abandonado, sem colidir consigo mesma.
function polaris_checkout_token_ja_em_uso($token, $emailDono = null) {
    if ($token === '' || $token === null) return false;
    if (defined('POLARIS_USERS')) {
        foreach (POLARIS_USERS as $tok => $_info) {
            if (hash_equals((string) $tok, (string) $token)) return true;
        }
    }
    $arqAdmins = __DIR__ . '/../../polaris-secrets' . '/admins-extra.json';
    if (file_exists($arqAdmins)) {
        foreach (polaris_json_ler($arqAdmins) as $ae) {
            if (hash_equals((string) ($ae['token'] ?? ''), (string) $token)) return true;
        }
    }
    foreach (polaris_checkout_ler_precadastros() as $pc) {
        if ($emailDono !== null && strcasecmp($pc['email'] ?? '', $emailDono) === 0) continue;
        if (hash_equals((string) ($pc['token'] ?? ''), (string) $token)) return true;
    }
    return false;
}

function polaris_checkout_resolver_slug_por_token($token) {
    if (!$token) return null;
    if (defined('POLARIS_USERS')) {
        foreach (POLARIS_USERS as $tok => $info) {
            if (hash_equals((string) $tok, $token)) return $info['slug'] ?? null;
        }
    }
    $arqAdminsExtra = __DIR__ . '/../../polaris-secrets/admins-extra.json';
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
        if (($pc['status'] ?? '') === 'aprovado' && hash_equals((string) $pc['token'], $token)) {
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

if (polaris_checkout_detectar_abuso()) {
    echo json_encode(['ok' => false, 'erro' => 'Muitas tentativas recentes desse local. Tenta de novo mais tarde.']);
    exit;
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
        echo json_encode(['ok' => false, 'erro' => 'Não encontramos essa conta. Confere se o token de acesso está certo.']);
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
    $termoAceitoNovo = !empty($body['termo_aceito']);

    if (mb_strlen($nomeNovo) < 2) { echo json_encode(['ok' => false, 'erro' => 'Nome muito curto.']); exit; }
    if (!filter_var($emailNovo, FILTER_VALIDATE_EMAIL)) { echo json_encode(['ok' => false, 'erro' => 'E-mail inválido.']); exit; }
    if (mb_strlen($senhaNovo) < 6) { echo json_encode(['ok' => false, 'erro' => 'A senha precisa ter pelo menos 6 caracteres.']); exit; }
    if (!$termoAceitoNovo) { echo json_encode(['ok' => false, 'erro' => 'Você precisa aceitar o Termo de Uso, Coleta de Dados e Aceite de Permissões pra continuar.']); exit; }

    // Mesma trava do cadastro grátis: senha repetida é conta compartilhada
    // sem ninguém pedir. Aqui dói ainda mais — esta é a porta de quem paga.
    if (polaris_checkout_token_ja_em_uso($senhaNovo, $emailNovo)) {
        echo json_encode(['ok' => false, 'erro' => 'Essa senha já está em uso por outra conta. Escolhe outra, por favor.', 'campo' => 'senha', 'motivo' => 'token_ja_existe']);
        exit;
    }

    $todosPrecadastros = polaris_checkout_ler_precadastros();
    $entradaExistenteIdx = null;
    foreach ($todosPrecadastros as $i => $existente) {
        if (strcasecmp($existente['email'], $emailNovo) === 0) { $entradaExistenteIdx = $i; break; }
    }

    if ($entradaExistenteIdx !== null) {
        $entradaExistente = $todosPrecadastros[$entradaExistenteIdx];
        if (($entradaExistente['status'] ?? '') === 'pendente_pagamento') {
            // Tentativa anterior abandonada (não pagou) — reaproveita o
            // mesmo cadastro em vez de bloquear, atualiza o plano se
            // ela escolheu outro dessa vez, e a senha se ela digitou de
            // novo (pode ter esquecido a que tinha escolhido antes).
            $todosPrecadastros[$entradaExistenteIdx]['plano'] = $planoEscolhido;
            $todosPrecadastros[$entradaExistenteIdx]['token'] = $senhaNovo;
            polaris_checkout_salvar_precadastros($todosPrecadastros);
            $slugParaCobrar = $entradaExistente['slug'];
        } else {
            echo json_encode(['ok' => false, 'erro' => 'Você já tem cadastro com esse e-mail. Escolhe "Já tenho conta" e entra com seu token pra fazer upgrade.']);
            exit;
        }
    } else {
        $slugBase = polaris_checkout_slug($nomeNovo);
        $slugNovo = $slugBase;
        $sufixo = 2;
        $slugsExistentes = array_column($todosPrecadastros, 'slug');
        while (in_array($slugNovo, $slugsExistentes)) {
            $slugNovo = $slugBase . '-' . $sufixo;
            $sufixo++;
        }
        $todosPrecadastros[] = [
            'nome' => $nomeNovo,
            'email' => $emailNovo,
            'slug' => $slugNovo,
            'token' => $senhaNovo,
            // Diferença chave pro cadastro grátis (cadastro.php): aqui
            // NUNCA nasce 'aprovado'. Só o webhook do MercadoPago libera,
            // depois de confirmar o pagamento de verdade.
            'status' => 'pendente_pagamento',
            'plano' => $planoEscolhido,
            'ts' => time(),
            'termo_aceito_em' => time(),
            'termo_versao' => TERMO_VERSAO,
        ];
        polaris_checkout_salvar_precadastros($todosPrecadastros);
        $slugParaCobrar = $slugNovo;
    }
} else {
    echo json_encode(['ok' => false, 'erro' => 'Informe "modo": "novo" ou "existente".']);
    exit;
}

if (!defined('POLARIS_CONECTORES_SO_FUNCOES')) define('POLARIS_CONECTORES_SO_FUNCOES', true);
require_once __DIR__ . '/conectores.php';

$precoEscolhido = $PLANOS_DEFINICAO_CHECKOUT[$planoEscolhido]['preco'];
$hostCheckout = $_SERVER['HTTP_HOST'] ?? 'starspolaris.com';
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
