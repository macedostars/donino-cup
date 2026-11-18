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
foreach ([__DIR__ . '/api/protecao-infantil.php', __DIR__ . '/protecao-infantil.php'] as $_piCadastroArq) {
    if (file_exists($_piCadastroArq)) { require_once $_piCadastroArq; break; }
}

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
if (!defined('PERFIS_PUBLICOS_FILE')) define('PERFIS_PUBLICOS_FILE', POLARIS_SECRETS_DIR_CADASTRO . '/perfis-publicos.json');
if (!defined('AVATARES_DIR')) define('AVATARES_DIR', __DIR__ . '/avatares');
// Mesma versão de referência usada na Parte 3 (página /termos e checkbox
// de aceite) — se o Termo mudar de versão, atualiza aqui também.
if (!defined('TERMO_VERSAO')) define('TERMO_VERSAO', '2026-09-10');

function polaris_ler_precadastros_pub() {
    return polaris_json_ler(PRECADASTROS_FILE);
}
function polaris_token_ja_em_uso_pub($token, array $precadastrosAtuais = null) {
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
    $listaPc = $precadastrosAtuais ?? polaris_ler_precadastros_pub();
    foreach ($listaPc as $pc) {
        if (hash_equals((string) ($pc['token'] ?? ''), (string) $token)) return true;
    }
    return false;
}

function polaris_gerar_token_sessao_pub(array $precadastrosAtuais = []): string {
    for ($i = 0; $i < 8; $i++) {
        $candidato = 'spc_' . bin2hex(random_bytes(24));
        if (!polaris_token_ja_em_uso_pub($candidato, $precadastrosAtuais)) {
            return $candidato;
        }
    }
    throw new RuntimeException('Falha ao gerar token único de sessão.');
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
    $raw = base64_decode((string)$encoded, true);
    if ($raw === false) return null;
    if (strlen($raw) >= 49) {
        $mac = substr($raw, 0, 32);
        $iv = substr($raw, 32, 16);
        $cipherText = substr($raw, 48);
        $macKey = hash_hmac('sha256', 'polaris-hmac-v1', POLARIS_ENCRYPTION_KEY, true);
        $macEsperado = hash_hmac('sha256', $iv . $cipherText, $macKey, true);
        if (!hash_equals($macEsperado, $mac)) return null;
        $plain = openssl_decrypt($cipherText, 'aes-256-cbc', POLARIS_ENCRYPTION_KEY, 0, $iv);
        return $plain === false ? null : $plain;
    }
    if (strlen($raw) >= 17) {
        $iv = substr($raw, 0, 16);
        $cipherText = substr($raw, 16);
        $plain = openssl_decrypt($cipherText, 'aes-256-cbc', POLARIS_ENCRYPTION_KEY, 0, $iv);
        return $plain === false ? null : $plain;
    }
    return null;
}

// Função genérica: manda um e-mail usando o Gmail que o ADMIN conectou.
// Reaproveitada tanto pra avisar a pessoa (confirmação) quanto pra avisar o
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

    $emailRemetente = str_replace(["\r", "\n"], '', trim((string)$credGmail['email']));
    $emailDestinoLimpo = str_replace(["\r", "\n"], '', trim((string)$emailDestino));
    $assuntoLimpo = str_replace(["\r", "\n"], ' ', (string)$assunto);
    if (!filter_var($emailRemetente, FILTER_VALIDATE_EMAIL) || !filter_var($emailDestinoLimpo, FILTER_VALIDATE_EMAIL)) {
        return false;
    }
    $senhaApp = str_replace(' ', '', (string)$credGmail['app_password']);

    $conexao = @stream_socket_client('ssl://smtp.gmail.com:465', $codErro, $msgErro, 15);
    if (!$conexao) return false;
    stream_set_timeout($conexao, 10);
    $ler = function () use ($conexao) { return fgets($conexao, 515); };
    $enviar = function ($cmd) use ($conexao) { fwrite($conexao, $cmd . "\r\n"); };
    $ler();
    $enviar('EHLO starspolaris.com'); $ler();
    $enviar('AUTH LOGIN'); $ler();
    $enviar(base64_encode($emailRemetente)); $ler();
    $enviar(base64_encode($senhaApp)); $respAuth = $ler();
    if (strpos((string)$respAuth, '235') !== 0) { fclose($conexao); return false; }

    $enviar("MAIL FROM:<{$emailRemetente}>"); $ler();
    $enviar("RCPT TO:<{$emailDestinoLimpo}>"); $ler();
    $enviar('DATA'); $ler();
    $corpoNormalizado = preg_replace('/^\./m', '..', str_replace(["\r\n", "\r"], "\n", (string)$corpoTexto));
    $corpoNormalizado = str_replace("\n", "\r\n", (string)$corpoNormalizado);
    $corpo = "Subject: =?UTF-8?B?" . base64_encode($assuntoLimpo) . "?=\r\n";
    $corpo .= "From: {$emailRemetente}\r\nTo: {$emailDestinoLimpo}\r\n";
    $corpo .= "MIME-Version: 1.0\r\nContent-Type: text/plain; charset=UTF-8\r\n\r\n";
    $corpo .= $corpoNormalizado . "\r\n.";
    $enviar($corpo);
    $ler();
    $enviar('QUIT');
    fclose($conexao);
    return true;
}

function polaris_enviar_token_email($nomePessoa, $emailDestino, $naoUsado = '') {
    $corpo = "Olá, {$nomePessoa}!\n\nSeu acesso ao Stars Polaris já está liberado.\n\nPara entrar, acesse o portal com seu e-mail e a senha definida no cadastro.\n\nEm caso de dúvidas, utilize o canal de suporte dentro do portal.";
    return polaris_smtp_enviar_generico('Seu acesso ao Stars Polaris', $corpo, $emailDestino);
}

// Avisa o admin (campainha por e-mail) que chegou um pedido novo —
// manda pro BACKUP_EMAIL_DESTINO já configurado, ou pro próprio Gmail
// do admin se não tiver esse configurado.
function polaris_notificar_admin_novo_pedido($nomePessoa, $emailPessoa) {
    $destinoAviso = (defined('BACKUP_EMAIL_DESTINO') && strpos(BACKUP_EMAIL_DESTINO, 'COLE_') !== 0) ? BACKUP_EMAIL_DESTINO : null;
    if (!$destinoAviso) return false;
    $corpo = "Novo cadastro no Stars Polaris (acesso liberado automaticamente no plano Free):\n\nNome: {$nomePessoa}\nE-mail: {$emailPessoa}\n\nPara revisar, gerenciar plano ou revogar acesso, acesse o painel administrativo (Pessoas).";
    return polaris_smtp_enviar_generico('Novo cadastro — Stars Polaris', $corpo, $destinoAviso);
}

// --- POST: processa o cadastro ---
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    header('Content-Type: application/json; charset=utf-8');

    if (polaris_detectar_ataque_cadastro()) {
        echo json_encode(['ok' => false, 'erro' => 'Muitas tentativas recentes originadas deste endereço. Tente novamente mais tarde.']);
        exit;
    }

    $body = json_decode(file_get_contents('php://input'), true);
    $nome = trim($body['nome'] ?? '');
    $email = trim($body['email'] ?? '');
    $senhaEscolhida = trim($body['senha'] ?? '');
    $termoAceito = !empty($body['termo_aceito']);
    $nascimento = trim($body['nascimento'] ?? '');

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
    // Data de nascimento: obrigatória. É autodeclarada (não há conferência de documento),
    // então serve de base para o controle por idade, não como prova.
    $dataNasc = DateTimeImmutable::createFromFormat('!Y-m-d', $nascimento);
    if ($nascimento === '' || !$dataNasc || $dataNasc->format('Y-m-d') !== $nascimento) {
        echo json_encode(['ok' => false, 'erro' => 'Escolha sua data de nascimento no calendário.']);
        exit;
    }
    // tolerância de 1 dia por causa do fuso entre o navegador e o servidor
    if ($dataNasc > new DateTimeImmutable('tomorrow', new DateTimeZone('UTC')) || (int)$dataNasc->format('Y') < 1900) {
        echo json_encode(['ok' => false, 'erro' => 'Data de nascimento inválida.']);
        exit;
    }
    // Cadastro não conclui sem o checkbox do Termo marcado — validado aqui
    // no backend, não só no formulário (o formulário é só conveniência,
    // quem garante de verdade é essa checagem). ---
    if (!$termoAceito) {
        echo json_encode(['ok' => false, 'erro' => 'Você precisa aceitar os Termos de Uso, Coleta de Dados, Política de Privacidade e Aceite de Permissões para concluir o cadastro.']);
        exit;
    }

    // Calcula idade, faixa etária indicativa e trava legal (< 18 anos => 'crianca' => true)
    $perfilIdade = function_exists('polaris_pi_aplicar_idade')
        ? polaris_pi_aplicar_idade(['nascimento' => $nascimento])
        : ['nascimento' => $nascimento, 'crianca' => false];

    $senhaHash = password_hash($senhaEscolhida, PASSWORD_DEFAULT);
    $agoraCadastro = time();

    [$gravado, $resCadastro] = polaris_json_transacao(PRECADASTROS_FILE, function ($todos) use ($nome, $email, $senhaHash, $nascimento, $perfilIdade, $agoraCadastro) {
        foreach ($todos as $existente) {
            if (strcasecmp((string)($existente['email'] ?? ''), $email) === 0) {
                return [null, ['duplicado' => true, 'status' => $existente['status'] ?? 'aprovado']];
            }
        }

        $slugBase = polaris_slug_pub($nome);
        $slug = $slugBase;
        $sufixo = 2;
        $slugsExistentes = array_column($todos, 'slug');
        while (in_array($slug, $slugsExistentes, true)) {
            $slug = $slugBase . '-' . $sufixo;
            $sufixo++;
        }

        $token = polaris_gerar_token_sessao_pub($todos);

        $novoRegistro = [
            'nome' => $nome,
            'email' => $email,
            'slug' => $slug,
            'token' => $token,
            'senha_hash' => $senhaHash,
            'status' => 'aprovado',
            'plano' => 'free',
            'ts' => $agoraCadastro,
            'termo_aceito_em' => $agoraCadastro,
            'termo_versao' => TERMO_VERSAO,
            'nascimento' => $nascimento,
            'crianca' => !empty($perfilIdade['crianca']),
        ];
        if (isset($perfilIdade['idade'])) {
            $novoRegistro['idade'] = $perfilIdade['idade'];
            $novoRegistro['cg_idade_declarada'] = $perfilIdade['cg_idade_declarada'];
            $novoRegistro['faixa_etaria'] = $perfilIdade['faixa_etaria'];
        }
        $todos[] = $novoRegistro;
        return [$todos, ['duplicado' => false, 'slug' => $slug]];
    });

    if (!empty($resCadastro['duplicado'])) {
        echo json_encode(['ok' => true, 'status' => $resCadastro['status'], 'mensagem' => 'Você já tinha feito esse cadastro. Usa o seu e-mail e a senha que você mesmo escolheu pra entrar.']);
        exit;
    }
    if ($gravado === null || empty($resCadastro['slug'])) {
        http_response_code(500);
        echo json_encode(['ok' => false, 'erro' => 'Não foi possível concluir o cadastro agora. Tente novamente.']);
        exit;
    }
    $slug = $resCadastro['slug'];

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

    $emailFoiEnviado = polaris_enviar_token_email($nome, $email);
    polaris_notificar_admin_novo_pedido($nome, $email);

    // Salva foto de perfil real escolhida ou enviada no cadastro (opcional)
    $avatarSalvoUrl = null;
    $fotoBase64Cad = trim((string)($body['foto_base64'] ?? ''));
    $avatarPresetCad = basename(trim((string)($body['avatar_preset'] ?? '')));
    $arquivoAvatarNovo = null;
    if ($fotoBase64Cad !== '' && preg_match('/^data:image\/(\w+);base64,/', $fotoBase64Cad, $mCad)) {
        $extCad = strtolower($mCad[1]) === 'jpeg' ? 'jpg' : strtolower($mCad[1]);
        if (in_array($extCad, ['jpg', 'png', 'webp', 'gif'], true)) {
            $dadosCad = substr($fotoBase64Cad, strpos($fotoBase64Cad, ',') + 1);
            $bytesCad = base64_decode($dadosCad, true);
            if ($bytesCad && strlen($bytesCad) < 8 * 1024 * 1024) {
                if (!is_dir(AVATARES_DIR)) @mkdir(AVATARES_DIR, 0755, true);
                $nomeArqCad = 'avatar-' . $slug . '.' . $extCad;
                if (@file_put_contents(AVATARES_DIR . '/' . $nomeArqCad, $bytesCad) !== false) {
                    $arquivoAvatarNovo = $nomeArqCad;
                }
            }
        }
    } elseif ($avatarPresetCad !== '' && preg_match('/^perfil-[1-6]\.webp$/', $avatarPresetCad)) {
        $caminhoPreset = __DIR__ . '/perfis-reais/' . $avatarPresetCad;
        if (is_file($caminhoPreset)) {
            if (!is_dir(AVATARES_DIR)) @mkdir(AVATARES_DIR, 0755, true);
            $nomeArqCad = 'avatar-' . $slug . '.webp';
            if (@copy($caminhoPreset, AVATARES_DIR . '/' . $nomeArqCad)) {
                $arquivoAvatarNovo = $nomeArqCad;
            }
        }
    }
    if ($arquivoAvatarNovo !== null) {
        polaris_json_transacao(PERFIS_PUBLICOS_FILE, function ($todosPerfis) use ($slug, $arquivoAvatarNovo) {
            if (!is_array($todosPerfis)) $todosPerfis = [];
            $atual = isset($todosPerfis[$slug]) && is_array($todosPerfis[$slug]) ? $todosPerfis[$slug] : [];
            $atual['avatar'] = $arquivoAvatarNovo;
            $todosPerfis[$slug] = $atual;
            return [$todosPerfis, true];
        });
        $avatarSalvoUrl = '/avatares/' . $arquivoAvatarNovo;
    }

    $ehMenor = !empty($perfilIdade['crianca']);
    $faixaMsg = $ehMenor && !empty($perfilIdade['faixa_etaria'])
        ? ' Conta configurada com proteção infantil e classificação indicativa (' . $perfilIdade['faixa_etaria'] . ').'
        : '';

    echo json_encode([
        'ok' => true,
        'status' => 'aprovado',
        'avatar_url' => $avatarSalvoUrl,
        'idade' => $perfilIdade['idade'] ?? null,
        'faixa_etaria' => $perfilIdade['faixa_etaria'] ?? null,
        'protecao_infantil_ativa' => $ehMenor,
        'mensagem' => 'Cadastro concluído! Seu acesso já está liberado — use o seu e-mail e a senha que você escolheu pra entrar agora.' . $faixaMsg . ($emailFoiEnviado ? ' Também mandamos uma confirmação por e-mail.' : ''),
    ]);
    exit;
}

// --- GET: mostra o formulário público ---
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
<meta charset="UTF-8" />
<meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover" />
<title>Cadastro — Stars Polaris</title>
<link rel="stylesheet" href="/cookies.css" />
<script src="/cookies.js" defer></script>
<style>
  :root {
    color-scheme: dark;
    --sp-bg: #060a14;
    --sp-cyan: #67d4ec;
    --sp-gold: #f5c55b;
    --sp-text: #eef4ff;
    --sp-muted: #98a9ca;
    --sp-border: rgba(255,255,255,.14);
  }
  * { box-sizing: border-box; }
  html, body { margin: 0; min-height: 100%; background: var(--sp-bg); color: var(--sp-text);
    font-family: system-ui, -apple-system, "Segoe UI", Roboto, sans-serif; -webkit-font-smoothing: antialiased; }
  .sp-bg {
    position: fixed; inset: 0; z-index: 0; overflow: hidden; pointer-events: none;
    background:
      radial-gradient(960px 600px at 88% -8%, rgba(103,212,236,.22), transparent 62%),
      radial-gradient(820px 540px at -6% 108%, rgba(245,197,91,.16), transparent 60%),
      radial-gradient(600px 420px at 48% 45%, rgba(42,120,255,.10), transparent 70%),
      var(--sp-bg);
  }
  .sp-bg video { width: 100%; height: 100%; object-fit: cover; opacity: .22; filter: saturate(1.15) contrast(1.05); }
  .sp-shell {
    position: relative; z-index: 1; min-height: calc(100vh - 88px); max-width: 1080px; margin: 0 auto;
    padding: max(18px, env(safe-area-inset-top, 18px)) 20px max(20px, env(safe-area-inset-bottom, 20px));
    display: grid; grid-template-columns: 1.05fr 0.95fr; gap: 36px; align-items: center;
  }
  .sp-brand { display: flex; flex-direction: column; gap: 18px; }
  .sp-kicker {
    display: inline-flex; align-items: center; gap: 8px; width: fit-content;
    padding: 6px 13px; border-radius: 999px; font-size: 11px; font-weight: 700;
    letter-spacing: .16em; text-transform: uppercase; color: var(--sp-cyan);
    background: rgba(103,212,236,.10); border: 1px solid rgba(103,212,236,.32);
  }
  .sp-dot { width: 8px; height: 8px; border-radius: 50%; background: var(--sp-cyan); box-shadow: 0 0 12px var(--sp-cyan); animation: spSonar 2s infinite; }
  @keyframes spSonar { 0%{box-shadow:0 0 0 0 rgba(103,212,236,.7)} 70%{box-shadow:0 0 0 10px transparent} 100%{box-shadow:0 0 0 0 transparent} }
  .sp-brand h2 {
    margin: 0; font-size: clamp(1.9rem, 3.6vw, 2.75rem); line-height: 1.08; letter-spacing: -.03em;
    background: linear-gradient(125deg, #ffffff 18%, #b9ecff 65%, #f5c55b 100%);
    -webkit-background-clip: text; background-clip: text; color: transparent;
  }
  .sp-brand p { margin: 0; color: var(--sp-muted); font-size: 15px; line-height: 1.6; max-width: 44ch; }
  .sp-preview-grid { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: 10px; margin-top: 6px; }
  .sp-mini {
    position: relative; overflow: hidden; border-radius: 14px; border: 1px solid rgba(255,255,255,.12);
    background: rgba(255,255,255,.04); padding: 8px; backdrop-filter: blur(10px);
  }
  .sp-mini img { width: 100%; aspect-ratio: 16/10; object-fit: cover; border-radius: 9px; display: block; }
  .sp-mini span { display: block; margin-top: 6px; font-size: 11px; font-weight: 600; color: #dbeafe; text-align: center; }

  /* Card Glassora + Modo Espelho */
  .card {
    position: relative; overflow: hidden; width: 100%; max-width: 440px; justify-self: center;
    padding: 16px 20px 14px; border-radius: 24px;
    background: linear-gradient(155deg, rgba(255,255,255,.11) 0%, rgba(16,24,42,.72) 48%, rgba(255,255,255,.06) 100%);
    border: 1px solid rgba(103,212,236,.28);
    backdrop-filter: blur(20px); -webkit-backdrop-filter: blur(20px);
    box-shadow: inset 0 1px 0 rgba(255,255,255,.24), inset 0 -1px 0 rgba(103,212,236,.22), 0 28px 60px -24px rgba(0,0,0,.88);
  }
  .card::before {
    content: ""; position: absolute; top: -55%; left: -60%; width: 75%; height: 210%; pointer-events: none;
    background: linear-gradient(115deg, transparent 30%, rgba(255,255,255,.13) 48%, rgba(255,255,255,.03) 56%, transparent 70%);
    transform: rotate(14deg) translateX(-18%); transition: transform .5s ease, opacity .25s ease; opacity: .55;
  }
  .card:hover::before { transform: rotate(14deg) translateX(65%); opacity: .9; }
  .card::after {
    content: ""; position: absolute; inset: -40% -20%; pointer-events: none; opacity: 0; transition: opacity .22s ease;
    background: radial-gradient(circle at var(--mx,50%) var(--my,20%), rgba(103,212,236,.18), transparent 46%);
  }
  .card:hover::after { opacity: 1; }
  .card > * { position: relative; z-index: 1; }

  .sub { font-size: 11px; letter-spacing: .2em; color: var(--sp-cyan); text-transform: uppercase; font-weight: 700; margin-bottom: 2px; }
  h1 {
    font-size: 24px; letter-spacing: .04em; margin: 0 0 3px; font-weight: 800;
    background: linear-gradient(120deg, #ffffff 25%, var(--sp-cyan) 90%);
    -webkit-background-clip: text; background-clip: text; color: transparent;
  }
  .lead { color: var(--sp-muted); font-size: 13px; margin: 0 0 10px; line-height: 1.4; }
  input:not([type="checkbox"]) {
    width: 100%; background: rgba(6,10,20,.62); border: 1px solid var(--sp-border); border-radius: 11px;
    padding: 7px 12px; min-height: 36px; color: var(--sp-text); font-size: 13.5px; margin-bottom: 6px; outline: none;
    transition: border-color .16s, box-shadow .16s, background .16s;
  }
  input:not([type="checkbox"]):focus {
    border-color: var(--sp-cyan); background: rgba(6,10,20,.85);
    box-shadow: 0 0 0 3px rgba(103,212,236,.20);
  }
  button[type="button"]:not(.sp-avatar-op):not(.sp-avatar-limpar) {
    width: 100%; min-height: 44px; border: 1px solid rgba(103,212,236,.45); border-radius: 999px;
    background: linear-gradient(135deg, #67d4ec 0%, #3b82f6 55%, #f5c55b 120%);
    color: #050914; font-weight: 800; font-size: 14.5px; letter-spacing: .02em; cursor: pointer;
    box-shadow: 0 14px 30px -12px rgba(103,212,236,.6); transition: transform .12s, filter .16s;
  }
  button[type="button"]:not(.sp-avatar-op):not(.sp-avatar-limpar):hover { filter: brightness(1.07); }
  button[type="button"]:not(.sp-avatar-op):not(.sp-avatar-limpar):active { transform: scale(.985); }
  button[type="button"]:not(.sp-avatar-op):not(.sp-avatar-limpar)[disabled] { opacity: .6; cursor: wait; }

  .sp-avatar-box {
    margin-bottom: 8px; padding: 8px 10px; border-radius: 13px;
    background: rgba(6,10,20,.54); border: 1px solid rgba(255,255,255,.12);
  }
  .sp-avatar-topo { display: flex; align-items: center; gap: 10px; margin-bottom: 6px; }
  .sp-avatar-preview {
    width: 40px; height: 40px; border-radius: 999px; flex: none; overflow: hidden;
    background: rgba(16,24,42,.9) url('/perfis-reais/perfil-1.webp') center/cover;
    border: 2px solid rgba(103,212,236,.5); display: flex; align-items: center; justify-content: center;
    font-size: 16px; color: var(--sp-muted);
  }
  .sp-avatar-meta { min-width: 0; flex: 1; }
  .sp-avatar-meta strong { display: block; font-size: 11.5px; color: #dbeafe; font-weight: 700; }
  .sp-avatar-meta small { display: block; font-size: 10.5px; color: var(--sp-muted); margin-top: 1px; }
  .sp-avatar-acoes { display: flex; align-items: center; gap: 6px; flex-shrink: 0; }
  .sp-avatar-upload {
    display: inline-flex; align-items: center; min-height: 28px; padding: 0 9px; border-radius: 999px;
    background: rgba(103,212,236,.14); border: 1px solid rgba(103,212,236,.4);
    color: var(--sp-cyan); font-size: 11px; font-weight: 700; cursor: pointer;
  }
  .sp-avatar-upload:hover { background: rgba(103,212,236,.24); }
  .sp-avatar-limpar {
    background: none; border: 1px solid rgba(255,255,255,.16); color: var(--sp-muted);
    border-radius: 999px; min-height: 28px; padding: 0 8px; font-size: 10.5px; cursor: pointer; display: inline-flex; align-items: center;
  }
  .sp-avatar-grade { display: flex; align-items: center; gap: 6px; flex-wrap: wrap; }
  .sp-avatar-op {
    width: 32px; height: 32px; padding: 0; border-radius: 999px; overflow: hidden; cursor: pointer;
    border: 2px solid rgba(255,255,255,.16); background: #0d162a; flex: none;
    transition: transform .12s, border-color .15s, box-shadow .15s;
  }
  .sp-avatar-op img { width: 100%; height: 100%; object-fit: cover; display: block; }
  .sp-avatar-op:hover { transform: scale(1.06); border-color: rgba(103,212,236,.7); }
  .sp-avatar-op.ativo { border-color: var(--sp-cyan); box-shadow: 0 0 0 2px rgba(103,212,236,.32); }

  .campo-data { display: block; margin-bottom: 4px; }
  .campo-data > span { display: block; font-size: 11.5px; font-weight: 600; color: #cfe7ff; margin-bottom: 4px; letter-spacing: .04em; }
  .campo-data input[type="date"] { color-scheme: dark; margin-bottom: 3px; }
  .campo-data small { display: block; font-size: 11px; color: var(--sp-muted); line-height: 1.35; margin-bottom: 7px; }

  .termo-check { display: flex; align-items: flex-start; gap: 8px; font-size: 11px; color: var(--sp-muted); line-height: 1.38; margin-bottom: 10px; cursor: pointer; }
  .termo-check input { width: 16px; height: 16px; margin: 2px 0 0; flex-shrink: 0; accent-color: var(--sp-cyan); }
  .termo-check a { color: var(--sp-gold); text-decoration: underline; }

  #veioPorIndicacao {
    display: none; margin-bottom: 14px; padding: 11px 13px; border: 1px solid rgba(245,197,91,.45);
    border-radius: 12px; background: rgba(245,197,91,.10); color: var(--sp-text); font-size: 13px; line-height: 1.45;
  }
  #resultado { margin-top: 10px; font-size: 13px; line-height: 1.5; padding: 12px; border-radius: 12px; display: none; }
  #resultado.ok { background: rgba(52,211,153,.12); border: 1px solid rgba(52,211,153,.55); color: #d1fae5; display: block; }
  #resultado.erro { background: rgba(248,113,113,.12); border: 1px solid rgba(248,113,113,.55); color: #fecaca; display: block; }
  .token { font-family: ui-monospace, Menlo, monospace; word-break: break-all; background: rgba(6,10,20,.72); padding: 8px; border-radius: 8px; margin-top: 8px; display: block; }
  .sp-foot { margin-top: 9px; text-align: center; font-size: 12px; color: var(--sp-muted); }
  .sp-foot a { color: var(--sp-cyan); text-decoration: none; font-weight: 600; }

  @media (max-width: 860px) {
    .sp-shell { grid-template-columns: 1fr; gap: 20px; padding-top: 20px; }
    .sp-brand { text-align: center; align-items: center; }
    .sp-brand p { font-size: 14px; }
    .sp-preview-grid { width: 100%; max-width: 440px; }
  }
  @media (max-width: 480px) {
    .sp-shell { padding: 14px 14px 24px; }
    .card { padding: 22px 16px 20px; border-radius: 20px; }
    .sp-preview-grid { gap: 7px; }
    .sp-mini { padding: 6px; border-radius: 11px; }
    .sp-mini span { font-size: 10px; }
  }
  @media (prefers-reduced-motion: reduce) {
    .sp-bg video { display: none; }
    .sp-dot, .card::before, .card::after, button[type="button"] { animation: none !important; transition: none !important; }
  }
</style>
</head>
<body>
<div class="sp-bg" aria-hidden="true">
  <video autoplay muted loop playsinline preload="metadata">
    <source src="/fundo/galaxia-fundo.mp4" type="video/mp4" />
  </video>
</div>

<main class="sp-shell">
  <section class="sp-brand">
    <div class="sp-kicker"><span class="sp-dot"></span> Ecossistema Stars Polaris</div>
    <h2>Seu portal unificado de inteligência, finanças e comunidade.</h2>
    <p>Crie sua conta gratuita para acessar o Portal Espacial, Polaris Bank, Polaris Community, Polaris Play e muito mais — com liberação imediata no plano Free.</p>
    <div class="sp-preview-grid">
      <div class="sp-mini"><img src="/polaris-portal/nucleo.webp" alt="Núcleo Stars Polaris" /><span>Núcleo IA</span></div>
      <div class="sp-mini"><img src="/polaris-portal/polaris-bank.webp" alt="Polaris Bank" /><span>Polaris Bank</span></div>
      <div class="sp-mini"><img src="/polaris-portal/polaris-community.webp" alt="Polaris Community" /><span>Community</span></div>
    </div>
  </section>

  <div class="card" id="spCard">
    <div class="sub">Cadastro</div>
    <h1>STARS POLARIS</h1>
    <p class="lead">Preencha seus dados abaixo. Seu acesso é liberado na hora, no plano Free.</p>
    <!-- Quem chega por indicação vê que chegou por indicação. Sem isso o
         convite some no caminho e a pessoa que indicou nunca é creditada. -->
    <div id="veioPorIndicacao">
      Você chegou pelo convite de <strong id="quemIndicou">um membro verificado do Stars Polaris</strong>.
      Seu cadastro vincula a indicação automaticamente para crédito no programa.
    </div>
    <input id="nome" placeholder="Seu nome completo" autocomplete="name" />
    <input id="email" type="email" placeholder="Seu e-mail" autocomplete="email" />
    <input id="senha" type="password" placeholder="Crie uma senha de acesso (mín. 6 caracteres)" autocomplete="new-password" />
    <label class="campo-data">
      <span>Data de nascimento</span>
      <input id="nascimento" type="date" min="1900-01-01" autocomplete="bday" />
      <small>Usamos a data só para liberar recursos por idade. Escolha no calendário.</small>
    </label>
    <div class="sp-avatar-box">
      <div class="sp-avatar-topo">
        <div class="sp-avatar-preview" id="avatarPreviewCad"></div>
        <div class="sp-avatar-meta">
          <strong>Foto de perfil real</strong>
          <small id="avatarLegendaCad">Foto selecionada ou envie a sua</small>
        </div>
        <div class="sp-avatar-acoes">
          <label class="sp-avatar-upload">
            Enviar foto
            <input type="file" id="fotoUploadCad" accept="image/*" style="display:none" />
          </label>
          <button type="button" id="btnLimparAvatarCad" class="sp-avatar-limpar" onclick="limparFotoCad()">Limpar</button>
        </div>
      </div>
      <div class="sp-avatar-grade" aria-label="Escolher foto de perfil real">
        <button type="button" class="sp-avatar-op ativo" data-preset="perfil-1.webp" onclick="selecionarPresetCad(this)" title="Foto real 1"><img src="/perfis-reais/perfil-1.webp" alt="Opção de perfil 1" /></button>
        <button type="button" class="sp-avatar-op" data-preset="perfil-2.webp" onclick="selecionarPresetCad(this)" title="Foto real 2"><img src="/perfis-reais/perfil-2.webp" alt="Opção de perfil 2" /></button>
        <button type="button" class="sp-avatar-op" data-preset="perfil-3.webp" onclick="selecionarPresetCad(this)" title="Foto real 3"><img src="/perfis-reais/perfil-3.webp" alt="Opção de perfil 3" /></button>
        <button type="button" class="sp-avatar-op" data-preset="perfil-4.webp" onclick="selecionarPresetCad(this)" title="Foto real 4"><img src="/perfis-reais/perfil-4.webp" alt="Opção de perfil 4" /></button>
        <button type="button" class="sp-avatar-op" data-preset="perfil-5.webp" onclick="selecionarPresetCad(this)" title="Foto real 5"><img src="/perfis-reais/perfil-5.webp" alt="Opção de perfil 5" /></button>
        <button type="button" class="sp-avatar-op" data-preset="perfil-6.webp" onclick="selecionarPresetCad(this)" title="Foto real 6"><img src="/perfis-reais/perfil-6.webp" alt="Opção de perfil 6" /></button>
      </div>
    </div>
    <script>
      document.getElementById('nascimento').max = new Date(Date.now() - new Date().getTimezoneOffset() * 60000).toISOString().slice(0, 10);
      var spFotoBase64Cad = '';
      var spAvatarPresetCad = 'perfil-1.webp';
      function atualizarPreviewAvatarCad(srcUrl, legenda, mostrarLimpar) {
        var prev = document.getElementById('avatarPreviewCad');
        var leg = document.getElementById('avatarLegendaCad');
        var btnL = document.getElementById('btnLimparAvatarCad');
        if (prev) {
          prev.style.backgroundImage = srcUrl ? ('url("' + srcUrl + '")') : 'none';
          prev.textContent = srcUrl ? '' : '👤';
        }
        if (leg && legenda) leg.textContent = legenda;
        if (btnL) btnL.style.display = mostrarLimpar ? 'inline-flex' : 'none';
      }
      function selecionarPresetCad(btn) {
        spFotoBase64Cad = '';
        spAvatarPresetCad = btn.getAttribute('data-preset') || '';
        document.querySelectorAll('.sp-avatar-op').forEach(function(b){ b.classList.remove('ativo'); });
        btn.classList.add('ativo');
        atualizarPreviewAvatarCad('/perfis-reais/' + spAvatarPresetCad, 'Foto real selecionada', true);
      }
      function limparFotoCad() {
        spFotoBase64Cad = '';
        spAvatarPresetCad = '';
        document.querySelectorAll('.sp-avatar-op').forEach(function(b){ b.classList.remove('ativo'); });
        atualizarPreviewAvatarCad('', 'Opcional — escolha abaixo ou envie a sua', false);
      }
      (function(){
        var inp = document.getElementById('fotoUploadCad');
        if (inp) inp.addEventListener('change', function(){
          var f = inp.files && inp.files[0];
          if (!f) return;
          var rd = new FileReader();
          rd.onload = function(){
            spFotoBase64Cad = String(rd.result || '');
            spAvatarPresetCad = '';
            document.querySelectorAll('.sp-avatar-op').forEach(function(b){ b.classList.remove('ativo'); });
            atualizarPreviewAvatarCad(spFotoBase64Cad, 'Sua foto carregada ✓', true);
          };
          rd.readAsDataURL(f);
        });
        var c = document.getElementById('spCard');
        if (!c) return;
        c.addEventListener('pointermove', function(e){
          var r = c.getBoundingClientRect();
          if (!r.width || !r.height) return;
          c.style.setProperty('--mx', ((e.clientX - r.left) / r.width * 100).toFixed(1) + '%');
          c.style.setProperty('--my', ((e.clientY - r.top) / r.height * 100).toFixed(1) + '%');
        });
      })();
    </script>
    <label class="termo-check">
      <input type="checkbox" id="termoAceito" />
      <span>
        Li e aceito os Termos de Uso, Coleta de Dados, Política de Privacidade e Aceite de Permissões do Stars Polaris.
        Entendo que meus dados serão tratados conforme meu nível de acesso, com segurança
        criptográfica e trilha de auditoria completa.
        <a href="/termos" target="_blank" rel="noopener noreferrer">Ler os Termos de Uso, Privacidade e Aceite de Permissões</a>.
      </span>
    </label>
    <button type="button" id="btnCadastrar" onclick="enviar()">Fazer cadastro</button>
    <div id="resultado"></div>
    <div class="sp-foot">Já tem acesso? <a href="/">Entrar no Stars Polaris</a></div>
  </div>
</main>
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
  const botao = document.getElementById('btnCadastrar');
  const nome = document.getElementById('nome').value.trim();
  const email = document.getElementById('email').value.trim();
  const senha = document.getElementById('senha').value;
  const termoAceito = document.getElementById('termoAceito').checked;
  const nascimento = document.getElementById('nascimento').value;
  const div = document.getElementById('resultado');
  div.className = ''; div.style.display = '';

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
  if (!nascimento) {
    div.className = 'erro';
    div.textContent = 'Escolha sua data de nascimento no calendário.';
    botao.textContent = 'Fazer cadastro';
    botao.disabled = false;
    return;
  }
  // Cadastro não conclui sem o checkbox marcado — checagem de conveniência
  // aqui; quem garante de verdade é a validação no POST do servidor.
  if (!termoAceito) {
    div.className = 'erro';
    div.textContent = 'Você precisa aceitar os Termos de Uso, Coleta de Dados, Política de Privacidade e Aceite de Permissões para concluir o cadastro.';
    botao.textContent = 'Fazer cadastro';
    botao.disabled = false;
    return;
  }
  try {
    const resp = await fetch('cadastro.php', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({ nome: nome, email: email, senha: senha, termo_aceito: termoAceito, nascimento: nascimento,
                             foto_base64: spFotoBase64Cad || undefined, avatar_preset: spAvatarPresetCad || undefined,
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
    entrar.style.cssText = 'display:block;margin-top:14px;background:linear-gradient(135deg,#67d4ec 0%,#3b82f6 55%,#f5c55b 120%);color:#050914;'
      + 'text-align:center;padding:13px;border-radius:999px;font-weight:800;border:1px solid rgba(103,212,236,.45);'
      + 'text-decoration:none;min-height:46px;box-sizing:border-box;box-shadow:0 12px 26px -10px rgba(103,212,236,.55);';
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
