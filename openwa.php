<?php
// ============================================================
// OPENWA.PHP — canal de WhatsApp do próprio Stars Polaris (automação/
// comunicação da plataforma), via OpenWA — DIFERENTE do conector
// 'whatsapp' de conectores.php (que é o WhatsApp Business Cloud API
// oficial da Meta, conectado por cada usuário com a própria conta).
//
// Este canal é um único número de WhatsApp automatizado, controlado
// pelo próprio Stars Polaris, rodando como serviço Node separado
// (OpenWA, porta 2785 — NÃO confundir com o Node de Chamadas, porta
// 2705; são dois serviços distintos, cada um na sua porta, e este
// arquivo só fala com o 2785).
//
// Credenciais esperadas no config.php (NUNCA no código, NUNCA no .env
// do lado PHP — aqui não tem dotenv; segue o mesmo padrão de
// STARS_POLARIS_* e de todo o resto do projeto):
//   define('OPENWA_API_URL', 'http://127.0.0.1:2785');
//   define('OPENWA_API_KEY', 'COLE_QUANDO_TIVER');
//
// CONFIRMADO com a instância real (porta 2785):
//   Base: http://localhost:2785/api
//   Rota de envio de texto: POST /sendText
//   Autenticação: cabeçalho X-API-Key
//   Corpo: {"chatId": "5511999999999@c.us", "text": "mensagem"}
if (!defined('OPENWA_ENDPOINT_ENVIAR_TEXTO')) define('OPENWA_ENDPOINT_ENVIAR_TEXTO', '/sendText');
if (!defined('OPENWA_HEADER_API_KEY')) define('OPENWA_HEADER_API_KEY', 'X-API-Key');

if (!defined('OPENWA_API_URL')) define('OPENWA_API_URL', 'COLE_QUANDO_TIVER'); // ex.: http://localhost:2785/api
if (!defined('OPENWA_API_KEY')) define('OPENWA_API_KEY', 'COLE_QUANDO_TIVER');

// polaris_openwa_configurado() abaixo usa polaris_conector_configurado(),
// que mora em conectores.php. Carrega esse arquivo em MODO SÓ-FUNÇÕES (a
// flag ANTES do require) pra não disparar o dispatch de webhook do topo
// dele — mesmo idioma que o polaris.php usa em todo include de conectores.
// Sem isto, os dois caminhos que chamam o OpenWA (o teste admin e o toque
// do chamada_tocar) caíam em "função indefinida" num envio real.
if (!defined('POLARIS_CONECTORES_SO_FUNCOES')) define('POLARIS_CONECTORES_SO_FUNCOES', true);
require_once __DIR__ . '/conectores.php';

function polaris_openwa_configurado() {
    return polaris_conector_configurado('OPENWA_API_URL');
    // OPENWA_API_KEY é conferida à parte em polaris_openwa_enviar_mensagem
    // porque algumas instâncias do OpenWA rodam sem chave nenhuma (uso
    // só na rede local) — nesse caso a ausência de chave é válida, não
    // é "não configurado".
}

// DDI de quem não escreveu "+". A agenda do celular guarda "(51) 98765-4321",
// sem o 55 — e só tirar o que não é dígito dava 51987654321, que o WhatsApp
// lê como +51: o PERU, não Porto Alegre. O aviso ia pra um número de outro
// país (ou pra lugar nenhum). Constante e não "55" fixo: o produto vai
// expandir, e quem mudar de país muda uma linha no config.php.
if (!defined('OPENWA_DDI_PADRAO')) define('OPENWA_DDI_PADRAO', '55');

// Telefone em formato internacional, só dígitos (E.164 sem o "+").
//   "+1 415 555-1234"    -> 14155551234   ("+" = já é internacional)
//   "0055 51 98765-4321" -> 5551987654321 (00 = discagem internacional)
//   "(51) 98765-4321"    -> 5551987654321 (DDD + número: país padrão)
//   "051 98765-4321"     -> 5551987654321 (0 do interurbano sai)
//   "5551987654321"      -> 5551987654321 (já tem DDI: fica como está)
// Usada pelo OpenWA E pelo link wa.me do assistente — as duas pontas
// tinham o mesmo defeito, e duas cópias da regra divergiriam.
function polaris_telefone_internacional($numero) {
    $numero = trim((string)$numero);
    $digitos = preg_replace('/\D/', '', $numero);
    if ($digitos === '') return '';
    if (strpos($numero, '+') === 0) return $digitos;
    if (strpos($digitos, '00') === 0) return substr($digitos, 2);
    $digitos = ltrim($digitos, '0');
    if (strlen($digitos) === 10 || strlen($digitos) === 11) return OPENWA_DDI_PADRAO . $digitos;
    return $digitos;
}

// Normaliza número de telefone pro formato que o OpenWA espera
// (dígitos com DDI + sufixo @c.us).
function polaris_openwa_normalizar_numero($numero) {
    $numero = trim((string)$numero);
    if (substr($numero, -5) === '@c.us') return $numero;
    return polaris_telefone_internacional($numero) . '@c.us';
}

// Envia uma mensagem de texto pelo canal OpenWA do Stars Polaris.
// Retorna sempre ['ok' => bool, ...] — nunca lança exceção pra fora,
// mesmo padrão de polaris_conector_whatsapp_enviar() em conectores.php.
// $timeoutSegundos: o teste do admin pode esperar os 10 s de sempre; o
// toque da chamada não — a tela de chamada espera esta resposta pra
// começar a tocar (ver chamada_tocar no polaris.php).
function polaris_openwa_enviar_mensagem($paraNumero, $mensagem, $timeoutSegundos = 10) {
    if (!polaris_openwa_configurado()) {
        return ['ok' => false, 'erro' => 'OpenWA ainda não configurado — adicione OPENWA_API_URL no config.php.'];
    }

    $numeroFormatado = polaris_openwa_normalizar_numero($paraNumero);
    $url = rtrim(OPENWA_API_URL, '/') . OPENWA_ENDPOINT_ENVIAR_TEXTO;

    // Corpo confirmado contra a instância real (porta 2785).
    $corpo = [
        'chatId' => $numeroFormatado,
        'text' => $mensagem,
    ];

    $cabecalhos = ['Content-Type: application/json'];
    $temChave = defined('OPENWA_API_KEY') && trim(OPENWA_API_KEY) !== '' && strpos(OPENWA_API_KEY, 'COLE_') !== 0;
    if ($temChave) {
        $cabecalhos[] = OPENWA_HEADER_API_KEY . ': ' . OPENWA_API_KEY;
    }

    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => json_encode($corpo),
        CURLOPT_HTTPHEADER => $cabecalhos,
        CURLOPT_CONNECTTIMEOUT => min(3, $timeoutSegundos),
        CURLOPT_TIMEOUT => $timeoutSegundos,
    ]);
    $resposta = curl_exec($ch);
    $erroCurl = curl_error($ch);
    $codigo = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    if ($resposta === false) {
        return ['ok' => false, 'erro' => 'Falha de conexão com o OpenWA (porta 2785): ' . $erroCurl];
    }
    if ($codigo < 200 || $codigo >= 300) {
        return ['ok' => false, 'erro' => 'OpenWA respondeu HTTP ' . $codigo, 'resposta_bruta' => $resposta];
    }
    return ['ok' => true, 'resposta' => json_decode($resposta, true)];
}
