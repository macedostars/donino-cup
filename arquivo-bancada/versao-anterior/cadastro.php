<?php
// ============================================================
// CADASTRO.PHP — Cadastro público (sem token, qualquer um acessa)
// ============================================================
// Grava o pedido já como "aprovado" — o acesso fica ativo assim que a
// pessoa aceita o Termo, sem precisar de aprovação manual do admin.
// Entra automaticamente no plano Free (limite diário baixo, sem
// imagem/vídeo/conectores — ver $PLANOS_DEFINICAO em polaris.php) e
// nunca como admin. O admin continua sendo avisado por e-mail de cada
// cadastro novo, só que agora como informação, não como aprovação
// pendente. A ação 'aprovar_precadastro' continua existindo pra
// qualquer entrada que ainda esteja 'pendente' por outro motivo.
// ============================================================

// Mesmo resolvedor de polaris.php/conectores.php/api/core/identidade.php
// — primeiro candidato é o caminho de sempre (deploy na raiz), segundo
// cobre um deploy em pasta separada (ex.: starspolaris.com/3.0/), que
// soma mais 1 nível a essa mesma conta.
$polarisCadastroConfigCandidatos = [
    __DIR__ . '/../polaris-secrets/config.php',
    __DIR__ . '/../../polaris-secrets/config.php',
];
$polarisCadastroConfigEncontrado = null;
foreach ($polarisCadastroConfigCandidatos as $polarisCadastroConfigCandidato) {
    if (file_exists($polarisCadastroConfigCandidato)) { $polarisCadastroConfigEncontrado = $polarisCadastroConfigCandidato; break; }
}
if ($polarisCadastroConfigEncontrado === null) {
    http_response_code(500);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['error' => 'Configuração não encontrada.']);
    exit;
}
require_once $polarisCadastroConfigEncontrado;
// As portas de estado. Este arquivo é ponto de entrada próprio — a página
// pública de cadastro bate aqui direto — e grava em quatro arquivos que o
// polaris.php também grava.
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
// Mesma pasta que config.php resolveu acima — usado por todo o resto
// deste arquivo em vez de repetir '__DIR__ . /../polaris-secrets' com a
// profundidade fixa de sempre (o mesmo problema de deploy em pasta
// separada se aplicaria a cada uma dessas linhas individualmente).
define('POLARIS_SECRETS_DIR_CADASTRO', dirname($polarisCadastroConfigEncontrado));

header('Access-Control-Allow-Origin: ' . ALLOWED_ORIGIN);
header('Access-Control-Allow-Methods: GET, POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') { exit; }

// Guardas: estas três constantes também são definidas no polaris.php e no
// checkout_self_service.php, sempre protegidas. Aqui estavam nuas — hoje
// não dá erro porque cadastro.php é entrada isolada, mas é exatamente a
// forma que quebra no dia em que dois arquivos passarem a ser carregados
// juntos, que é o que aconteceu ao juntar as linhagens.
if (!defined('PRECADASTROS_FILE')) define('PRECADASTROS_FILE', POLARIS_SECRETS_DIR_CADASTRO . '/pre-cadastros.json');
// Mesma versão de referência usada na Parte 3 (página /termos e checkbox
// de aceite) — se o Termo mudar de versão, atualiza aqui também.
if (!defined('TERMO_VERSAO')) define('TERMO_VERSAO', '2026-09-10');

function polaris_ler_precadastros_pub() {
    return polaris_json_ler(PRECADASTROS_FILE);
}
function polaris_salvar_precadastros_pub($dados) {
    return polaris_json_escrever(PRECADASTROS_FILE, $dados);
}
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
function polaris_token_ja_em_uso_pub($token, $emailDono = null) {
    if ($token === '' || $token === null) return false;
    if (defined('POLARIS_USERS')) {
        foreach (POLARIS_USERS as $tok => $_info) {
            if (hash_equals((string) $tok, (string) $token)) return true;
        }
    }
    $arqAdmins = POLARIS_SECRETS_DIR_CADASTRO . '/admins-extra.json';
    if (file_exists($arqAdmins)) {
        foreach (polaris_json_ler($arqAdmins) as $ae) {
            if (hash_equals((string) ($ae['token'] ?? ''), (string) $token)) return true;
        }
    }
    foreach (polaris_ler_precadastros_pub() as $pc) {
        if ($emailDono !== null && strcasecmp($pc['email'] ?? '', $emailDono) === 0) continue;
        if (hash_equals((string) ($pc['token'] ?? ''), (string) $token)) return true;
    }
    return false;
}

function polaris_slug_pub($nome) {
    $map = ['á'=>'a','à'=>'a','ã'=>'a','â'=>'a','é'=>'e','ê'=>'e','í'=>'i','ó'=>'o','ô'=>'o','õ'=>'o','ú'=>'u','ç'=>'c'];
    $s = strtr(mb_strtolower(trim($nome)), $map);
    $s = preg_replace('/[^a-z0-9]+/', '-', $s);
    return trim($s, '-') ?: 'pessoa';
}

// --- Detecção de cadastro em massa (mesmo IP mandando muito pedido) —
// avisa no mural de notificações do Polaris, com o IP pra rastrear.
// Reaproveita o mesmo arquivo de notificações do polaris.php. ---
if (!defined('NOTIFICACOES_FILE')) define('NOTIFICACOES_FILE', POLARIS_SECRETS_DIR_CADASTRO . '/notificacoes.json');
define('TENTATIVAS_CADASTRO_FILE', POLARIS_SECRETS_DIR_CADASTRO . '/tentativas-cadastro.json');
function polaris_detectar_ataque_cadastro() {
    $ip = $_SERVER['REMOTE_ADDR'] ?? 'desconhecido';
    $agora = time();
    $janela = 600; // 10 minutos
    $limite = 5;

    // Mesmo motivo do contador de força bruta: spam em massa chega
    // simultâneo, que é o único momento em que este contador importa.
    [, $tentativasDoIp] = polaris_json_transacao(TENTATIVAS_CADASTRO_FILE,
        function ($tentativas) use ($ip, $agora, $janela) {
            foreach ($tentativas as $ipSalvo => $lista) {
                $tentativas[$ipSalvo] = array_values(array_filter($lista, fn($ts) => $agora - $ts < $janela));
                if (empty($tentativas[$ipSalvo])) unset($tentativas[$ipSalvo]);
            }
            $tentativas[$ip][] = $agora;
            return [$tentativas, count($tentativas[$ip])];
        }, 0);

    if ($tentativasDoIp === $limite) {
        $avisoCad = [
            'id' => uniqid(),
            'titulo' => 'Possível spam no cadastro',
            'mensagem' => "O IP {$ip} tentou se pré-cadastrar {$limite} vezes em menos de 10 minutos. Vale conferir os pedidos pendentes e, se for spam, bloquear esse IP no cPanel (IP Blocker).",
            'tipo' => 'urgente',
            'ts' => $agora,
            'lida_por' => [],
        ];
        polaris_json_transacao(NOTIFICACOES_FILE, function ($todas) use ($avisoCad) {
            $todas[] = $avisoCad;
            return [$todas, null];
        });
    }
    return $tentativasDoIp > $limite; // true = já passou muito do limite, bloqueia
}

// --- Envia o token por e-mail pra pessoa, na hora do cadastro — usa o
// Gmail que o ADMIN já conectou (Painel → Conectores → Gmail). Se o
// admin ainda não conectou o Gmail dele, essa função simplesmente não
// envia nada (silencioso) — o token continua salvo no arquivo, só não
// sai automático até o Gmail estar conectado. ---
function polaris_decrypt_local($encoded) {
    $raw = base64_decode($encoded);
    if ($raw === false || strlen($raw) < 17) return null;
    $iv = substr($raw, 0, 16);
    $cipherText = substr($raw, 16);
    $plain = openssl_decrypt($cipherText, 'aes-256-cbc', POLARIS_ENCRYPTION_KEY, 0, $iv);
    return $plain === false ? null : $plain;
}

// Função genérica: manda um e-mail usando o Gmail que o ADMIN conectou.
// Reaproveitada tanto pra avisar a pessoa (token) quanto pra avisar o
// admin (novo pedido chegando).
function polaris_smtp_enviar_generico($assunto, $corpoTexto, $emailDestino) {
    $pastaSecrets = POLARIS_SECRETS_DIR_CADASTRO;
    $arquivoConectores = $pastaSecrets . '/conectores-pessoais.enc';
    if (!file_exists($arquivoConectores)) return false;

    $encoded = file_get_contents($arquivoConectores);
    $raw = polaris_decrypt_local($encoded);
    $todosConectores = $raw ? (json_decode($raw, true) ?: []) : [];

    $slugAdmin = null;
    foreach (POLARIS_USERS as $info) {
        if (!empty($info['admin'])) { $slugAdmin = $info['slug']; break; }
    }
    if (!$slugAdmin) return false;

    $credGmail = $todosConectores[$slugAdmin]['gmail'] ?? null;
    if (!$credGmail || empty($credGmail['email']) || empty($credGmail['app_password'])) return false;

    $emailRemetente = $credGmail['email'];
    $senhaApp = str_replace(' ', '', $credGmail['app_password']);

    $conexao = @stream_socket_client('ssl://smtp.gmail.com:465', $codErro, $msgErro, 15);
    if (!$conexao) return false;
    $ler = function () use ($conexao) { return fgets($conexao, 515); };
    $enviar = function ($cmd) use ($conexao) { fwrite($conexao, $cmd . "\r\n"); };
    $ler();
    $enviar('EHLO starspolaris.com'); $ler();
    $enviar('AUTH LOGIN'); $ler();
    $enviar(base64_encode($emailRemetente)); $ler();
    $enviar(base64_encode($senhaApp)); $respAuth = $ler();
    if (strpos($respAuth, '235') !== 0) { fclose($conexao); return false; }

    $enviar("MAIL FROM:<{$emailRemetente}>"); $ler();
    $enviar("RCPT TO:<{$emailDestino}>"); $ler();
    $enviar('DATA'); $ler();
    $corpo = "Subject: =?UTF-8?B?" . base64_encode($assunto) . "?=\r\n";
    $corpo .= "From: {$emailRemetente}\r\nTo: {$emailDestino}\r\n";
    $corpo .= "MIME-Version: 1.0\r\nContent-Type: text/plain; charset=UTF-8\r\n\r\n";
    $corpo .= $corpoTexto . "\r\n.";
    $enviar($corpo);
    $ler();
    $enviar('QUIT');
    fclose($conexao);
    return true;
}

function polaris_enviar_token_email($nomePessoa, $emailDestino, $token) {
    $corpo = "Oi, {$nomePessoa}!\n\nSeu acesso ao Polaris já está liberado. Guarda essa senha com carinho — é ela que você usa pra entrar:\n\n{$token}\n\nQualquer dúvida, é só chamar.";
    return polaris_smtp_enviar_generico('Seu acesso ao Polaris', $corpo, $emailDestino);
}

// Avisa o admin (campainha por e-mail) que chegou um pedido novo —
// manda pro BACKUP_EMAIL_DESTINO já configurado, ou pro próprio Gmail
// do admin se não tiver esse configurado.
function polaris_notificar_admin_novo_pedido($nomePessoa, $emailPessoa) {
    $destinoAviso = (defined('BACKUP_EMAIL_DESTINO') && strpos(BACKUP_EMAIL_DESTINO, 'COLE_') !== 0) ? BACKUP_EMAIL_DESTINO : null;
    if (!$destinoAviso) return false;
    $corpo = "Novo cadastro no Polaris (acesso já liberado automaticamente, plano Free):\n\nNome: {$nomePessoa}\nE-mail: {$emailPessoa}\n\nSe quiser revisar, revogar ou mudar o plano, entra no painel (Pessoas).";
    return polaris_smtp_enviar_generico('Novo cadastro — Polaris', $corpo, $destinoAviso);
}

// --- POST: processa o cadastro ---
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    header('Content-Type: application/json; charset=utf-8');

    if (polaris_detectar_ataque_cadastro()) {
        echo json_encode(['ok' => false, 'erro' => 'Muitas tentativas recentes desse local. Tenta de novo mais tarde.']);
        exit;
    }

    $body = json_decode(file_get_contents('php://input'), true);
    $nome = trim($body['nome'] ?? '');
    $email = trim($body['email'] ?? '');
    $senhaEscolhida = trim($body['senha'] ?? '');
    $termoAceito = !empty($body['termo_aceito']);

    if (mb_strlen($nome) < 2) {
        echo json_encode(['ok' => false, 'erro' => 'Nome muito curto.']);
        exit;
    }
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        echo json_encode(['ok' => false, 'erro' => 'E-mail inválido.']);
        exit;
    }
    if (mb_strlen($senhaEscolhida) < 6) {
        echo json_encode(['ok' => false, 'erro' => 'A senha precisa ter pelo menos 6 caracteres.']);
        exit;
    }
    // Cadastro não conclui sem o checkbox do Termo marcado — validado aqui
    // no backend, não só no formulário (o formulário é só conveniência,
    // quem garante de verdade é essa checagem). ---
    if (!$termoAceito) {
        echo json_encode(['ok' => false, 'erro' => 'Você precisa aceitar o Termo de Uso, Coleta de Dados e Aceite de Permissões pra concluir o cadastro.']);
        exit;
    }

    $todos = polaris_ler_precadastros_pub();

    // Já existe cadastro com esse e-mail? Não duplica.
    foreach ($todos as $existente) {
        if (strcasecmp($existente['email'], $email) === 0) {
            echo json_encode(['ok' => true, 'status' => $existente['status'], 'mensagem' => 'Você já tinha feito esse cadastro. Usa o usuário e a senha que você mesmo escolheu pra entrar.']);
            exit;
        }
    }

    // Token único. O slug já era conferido; o TOKEN, que é o que abre a
    // conta, não era.
    if (polaris_token_ja_em_uso_pub($senhaEscolhida, $email)) {
        echo json_encode(['ok' => false, 'erro' => 'Essa senha já está em uso por outra conta. Escolhe outra, por favor.', 'campo' => 'senha', 'motivo' => 'token_ja_existe']);
        exit;
    }

    // Slug único (evita colidir com nome repetido)
    $slugBase = polaris_slug_pub($nome);
    $slug = $slugBase;
    $sufixo = 2;
    $slugsExistentes = array_column($todos, 'slug');
    while (in_array($slug, $slugsExistentes)) {
        $slug = $slugBase . '-' . $sufixo;
        $sufixo++;
    }

    // A própria senha escolhida pela pessoa é o "token" — mais fácil de
    // lembrar que uma string aleatória, e não depende de e-mail chegar.
    $token = $senhaEscolhida;

    $todos[] = [
        'nome' => $nome,
        'email' => $email,
        'slug' => $slug,
        'token' => $token,
        // Acesso liberado direto, sem passar por aprovação manual —
        // quem entra por aqui sempre cai no plano Free (ver
        // polaris_todos_usuarios() e a resolução de $currentUser em
        // polaris.php, ambos usam 'plano' => $pc['plano'] ?? 'free'),
        // nunca como admin, e segue com o limite diário/proteções
        // normais de qualquer usuário comum.
        'status' => 'aprovado',
        'plano' => 'free',
        'ts' => time(),
        // Mesma versão usada na Parte 3 (checkbox de aceite de termo).
        'termo_aceito_em' => time(),
        'termo_versao' => TERMO_VERSAO,
    ];
    polaris_salvar_precadastros_pub($todos);

    // --- Indicação (Fase 2, 3.0-rewards — Member Get Member): código
    // opcional no cadastro. Silencioso de propósito se o código não
    // existir/for inválido — nunca bloqueia o cadastro por causa disso,
    // só não registra a indicação. A recompensa em pontos pro indicador
    // fica pendente de confirmação manual do admin (rewards_marcar_
    // indicacao_convertida), não creditada aqui — dedupe contra
    // indicação repetida já vem de graça da checagem de e-mail duplicado
    // acima (mesma pessoa não passa por aqui duas vezes). ---
    $codigoIndicacaoCadastro = trim($body['codigo_indicacao'] ?? '');
    if ($codigoIndicacaoCadastro !== '') {
        $codigosIndicacaoCadastro = polaris_json_ler(POLARIS_SECRETS_DIR_CADASTRO . '/codigos-indicacao.json');
        $slugIndicador = $codigosIndicacaoCadastro[$codigoIndicacaoCadastro] ?? null;
        if ($slugIndicador && $slugIndicador !== $slug) {
            $arqIndicacoes = POLARIS_SECRETS_DIR_CADASTRO . '/indicacoes.json';
            $novaIndicacao = [
                'codigo' => $codigoIndicacaoCadastro,
                'indicador_slug' => $slugIndicador,
                'indicado_slug' => $slug,
                'indicado_email' => $email,
                'status' => 'cadastro_confirmado',
                'criado_em' => date('Y-m-d H:i:s'),
                'convertida_em' => null,
                'recompensa_pontos' => null,
            ];
            polaris_json_transacao($arqIndicacoes, function ($todas) use ($novaIndicacao) {
                $todas[] = $novaIndicacao;
                return [$todas, null];
            });
        }
    }

    $emailFoiEnviado = polaris_enviar_token_email($nome, $email, $token);
    polaris_notificar_admin_novo_pedido($nome, $email);

    echo json_encode([
        'ok' => true,
        'status' => 'aprovado',
        'mensagem' => 'Cadastro concluído! Seu acesso já está liberado — use o nome de usuário e a senha que você escolheu pra entrar agora.' . ($emailFoiEnviado ? ' Também mandamos uma confirmação por e-mail.' : ''),
    ]);
    exit;
}

// --- GET: mostra o formulário público ---
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
<meta charset="UTF-8" />
<meta name="viewport" content="width=device-width, initial-scale=1.0" />
<title>Cadastro — Polaris</title>
<link rel="stylesheet" href="/cookies.css" />
<script src="/cookies.js" defer></script>
<style>
  body { margin:0; min-height:100vh; display:flex; align-items:center; justify-content:center;
    background:#0B0E14; color:#EDEAE3; font-family:-apple-system,BlinkMacSystemFont,'Segoe UI',sans-serif; padding:24px; }
  .card { width:100%; max-width:380px; }
  h1 { font-size:26px; letter-spacing:0.06em; margin:0 0 4px; }
  .sub { font-size:11px; letter-spacing:0.2em; color:#7A8394; text-transform:uppercase; margin-bottom:24px; }
  input { width:100%; box-sizing:border-box; background:#161B24; border:1px solid #2A3342; border-radius:8px;
    padding:12px 14px; color:#EDEAE3; font-size:14px; margin-bottom:10px; outline:none; }
  button { width:100%; background:#B8935A; border:none; border-radius:8px; padding:13px; color:#12151A;
    font-weight:600; font-size:14px; cursor:pointer; }
  .prazo { font-size:12px; color:#B8935A; background:rgba(184,147,90,0.1); border:1px solid rgba(184,147,90,0.3);
    border-radius:8px; padding:10px 12px; margin-bottom:16px; line-height:1.5; }
  #resultado { margin-top:16px; font-size:13px; line-height:1.6; padding:14px; border-radius:8px; display:none; }
  #resultado.ok { background:rgba(184,147,90,0.12); border:1px solid #B8935A; display:block; }
  #resultado.erro { background:rgba(193,68,60,0.12); border:1px solid #C1443C; color:#E38B84; display:block; }
  .token { font-family:monospace; word-break:break-all; background:#12151A; padding:8px; border-radius:6px; margin-top:8px; display:block; }
  .termo-check { display:flex; align-items:flex-start; gap:8px; font-size:11.5px; color:#8A8F98; line-height:1.5; margin-bottom:16px; }
  .termo-check input { width:auto; margin:2px 0 0; flex-shrink:0; }
  .termo-check a { color:#B8935A; }
</style>
</head>
<body>
<div class="card">
  <div class="sub">Cadastro</div>
  <h1>POLARIS</h1>
  <p style="color:#8A8F98; font-size:13px; margin-bottom:16px;">
    Preenche seus dados abaixo. Seu acesso é liberado na hora, no plano Free.
  </p>
  <!-- Quem chega por indicação vê que chegou por indicação. Sem isso o
       convite some no caminho e a pessoa que indicou nunca é creditada. -->
  <div id="veioPorIndicacao" style="display:none; margin-bottom:14px; padding:10px 12px;
       border:1px solid #B8935A; border-radius:8px; background:rgba(184,147,90,0.10);
       color:#EDEAE3; font-size:13px;">
    Você chegou pelo convite de <strong id="quemIndicou">alguém do StarsPolaris</strong>.
    Seu cadastro conta a indicação — não precisa fazer mais nada.
  </div>
  <input id="nome" placeholder="Seu nome completo" />
  <input id="email" type="email" placeholder="Seu e-mail" />
  <input id="senha" type="password" placeholder="Crie uma senha de acesso (mín. 6 caracteres)" />
  <label class="termo-check">
    <input type="checkbox" id="termoAceito" />
    <span>
      Li e aceito o Termo de Uso, Coleta de Dados e Aceite de Permissões do StarsPolaris.
      Entendo que meus dados serão processados conforme meu nível de acesso, com segurança
      criptografada e trilha de auditoria completa.
      <a href="/termos" target="_blank" rel="noopener noreferrer">Ler o Termo de Uso, Coleta de Dados e Aceite de Permissões</a>.
    </span>
  </label>
  <button type="button" onclick="enviar()">Fazer cadastro</button>
  <div id="resultado"></div>
</div>
<script>
// A PONTA QUE FALTAVA NO MEMBER-GET-MEMBER.
//
// O programa de indicação existia inteiro menos aqui: a pessoa gerava o
// código na tela de Recompensas, o cadastro.php sabia receber
// 'codigo_indicacao' e gravar em indicacoes.json, e o admin sabia
// confirmar a conversão e creditar os 500 pontos.
// Só que ESTE formulário nunca mandava o campo: tem nome, e-mail e
// senha, mais nada. Com isso indicacoes.json nunca era escrito,
// 'rewards_minhas_indicacoes' voltava sempre vazio, e
// 'rewards_marcar_indicacao_convertida' respondia "Indicação não
// encontrada" pra qualquer tentativa. Ninguém jamais ganhou um ponto
// de indicação — e nada no sistema acusava isso, porque cada peça
// sozinha funcionava.
//
// O link de convite fica starspolaris.com/cadastro.php?ref=CODIGO.
// Aceita 'ref' e 'codigo' porque link compartilhado por WhatsApp é
// recortado, reescrito e digitado de novo — não vale perder uma
// indicação por causa do nome do parâmetro.
function codigoIndicacaoDaUrl() {
  try {
    var q = new URLSearchParams(window.location.search);
    var c = (q.get('ref') || q.get('codigo') || '').trim().toUpperCase();
    // O gerador monta BASE-XXXX com hex: só letras, números e um hífen.
    return /^[A-Z0-9]{1,12}-[A-Z0-9]{2,8}$/.test(c) ? c : '';
  } catch (e) { return ''; }
}
(function avisarIndicacao() {
  var c = codigoIndicacaoDaUrl();
  if (!c) return;
  var caixa = document.getElementById('veioPorIndicacao');
  var quem = document.getElementById('quemIndicou');
  if (!caixa) return;
  // O código carrega o slug de quem indicou na primeira parte — dá pra
  // dizer o nome sem perguntar nada ao servidor antes do cadastro.
  if (quem) quem.textContent = c.split('-')[0];
  caixa.style.display = 'block';
})();
async function enviar() {
  const botao = document.querySelector('button');
  const nome = document.getElementById('nome').value.trim();
  const email = document.getElementById('email').value.trim();
  const senha = document.getElementById('senha').value;
  const termoAceito = document.getElementById('termoAceito').checked;
  const div = document.getElementById('resultado');
  div.className = ''; div.style.display = 'none';

  // Feedback IMEDIATO, antes de qualquer coisa de rede — se isso não
  // aparecer ao clicar, o problema é o clique não estar chegando aqui.
  botao.textContent = 'Enviando...';
  botao.disabled = true;

  if (nome.length < 2) {
    div.className = 'erro';
    div.textContent = 'Digita seu nome completo.';
    botao.textContent = 'Fazer cadastro';
    botao.disabled = false;
    return;
  }
  if (senha.length < 6) {
    div.className = 'erro';
    div.textContent = 'A senha precisa ter pelo menos 6 caracteres.';
    botao.textContent = 'Fazer cadastro';
    botao.disabled = false;
    return;
  }
  // Cadastro não conclui sem o checkbox marcado — checagem de conveniência
  // aqui; quem garante de verdade é a validação no POST do servidor.
  if (!termoAceito) {
    div.className = 'erro';
    div.textContent = 'Você precisa aceitar o Termo de Uso, Coleta de Dados e Aceite de Permissões pra concluir o cadastro.';
    botao.textContent = 'Fazer cadastro';
    botao.disabled = false;
    return;
  }
  try {
    const resp = await fetch('cadastro.php', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({ nome: nome, email: email, senha: senha, termo_aceito: termoAceito,
                             codigo_indicacao: codigoIndicacaoDaUrl() }),
    });
    const data = await resp.json();
    if (!data.ok) {
      div.className = 'erro';
      div.textContent = data.erro || 'Erro ao cadastrar.';
      botao.textContent = 'Fazer cadastro';
      botao.disabled = false;
      return;
    }
    div.className = 'ok';
    // A mensagem diz "use a senha que você escolheu pra entrar agora" — e
    // até aqui não havia onde clicar. A pessoa acabava de criar a conta e
    // ficava numa página sem saída, tendo que adivinhar o endereço do app.
    // É o último degrau do funil (landing -> planos -> cadastro -> app) e
    // era o único sem o degrau seguinte.
    div.textContent = '';
    var texto = document.createElement('div');
    texto.textContent = data.mensagem;
    div.appendChild(texto);
    var entrar = document.createElement('a');
    entrar.href = '/index.html';
    entrar.textContent = 'Entrar no Polaris →';
    entrar.style.cssText = 'display:block;margin-top:14px;background:#B8935A;color:#12151A;'
      + 'text-align:center;padding:13px;border-radius:8px;font-weight:600;'
      + 'text-decoration:none;min-height:44px;box-sizing:border-box;';
    div.appendChild(entrar);
    botao.textContent = 'Enviado ✓';
  } catch (e) {
    div.className = 'erro';
    div.textContent = 'Falha ao enviar: ' + e.message;
    botao.textContent = 'Fazer cadastro';
    botao.disabled = false;
  }
}
</script>
</body>
</html>
