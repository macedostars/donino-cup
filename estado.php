<?php
// estado.php — a porta única de estado em arquivo, compartilhada por
// TODOS os pontos de entrada.
//
// Por que este arquivo existe: as três funções abaixo moravam dentro do
// polaris.php. Só que o polaris.php não é o único programa que grava
// estado — o webhook da MercadoPago entra por conectores.php, o cadastro
// por cadastro.php, o checkout por checkout_self_service.php, e todo o
// tráfego do painel passa antes por api/core/. Cada um desses tinha a sua
// própria cópia do jeito antigo de ler e gravar.
//
// O efeito disso não era teórico: a correção do gasto duplo valia na saída
// do dinheiro (polaris.php) e não valia na entrada (o webhook creditando
// saldo). A trava de arquivo do PHP é CONSULTIVA — só funciona se todos os
// escritores pedirem. Um escritor com o código antigo anula a proteção de
// todos os outros.
//
// Então: quem grava estado inclui este arquivo. Não existe segunda cópia.
//
// As guardas de function_exists() são necessárias porque conectores.php é
// incluído pelo polaris.php em algumas ações E acessado direto pela
// MercadoPago em outras — nos dois casos o require acontece, e sem a
// guarda a segunda vez seria erro fatal.


// Registro de falha das portas. Usa polaris_estado_log() quando ele existe
// E a constante de caminho dele já foi definida; senão cai no error_log()
// do próprio PHP.
//
// Esta cautela não é exagero: eu já quebrei este sistema exatamente aqui.
// As portas chamavam polaris_log_error() direto, essa função usa
// ERROR_LOG_FILE, e três chamadas às portas rodam no topo do polaris.php
// ANTES da linha que definia essa constante. Em PHP 8 constante indefinida
// é Error fatal — uma falha pequena de disco virava tela branca.
if (!function_exists('polaris_estado_log')) {
    function polaris_estado_log($mensagem) {
        if (function_exists('polaris_log_error') && defined('ERROR_LOG_FILE')) {
            polaris_log_error($mensagem);
            return;
        }
        error_log('[polaris-estado] ' . $mensagem);
    }
}

if (!function_exists('polaris_json_ler')) {

// ============================================================
// PORTA ÚNICA DE ESTADO EM ARQUIVO
// ============================================================
// Todo o estado do Polaris mora em arquivo JSON — 33 domínios. Até aqui
// cada um abria e gravava o seu por conta própria: dezoito pares de
// ler_/salvar_ mais umas quarenta aberturas soltas no meio dos
// tratadores, repetindo as mesmas quatro linhas, cada uma com a sua
// variação (com PRETTY_PRINT ou sem, cifrada ou não).
//
// Não é questão de estilo. É o que torna cara qualquer troca do
// armazenamento: levar esses arquivos para banco significaria mexer em
// dezoito lugares, e esquecer um seria fácil. Com as portas abaixo, a
// mesma troca é alteração em três funções, e todos os domínios herdam.
//
// São três, e só três:
//   polaris_json_ler()       leitura
//   polaris_json_escrever()  escrita
//   polaris_json_transacao() ciclo ler-conferir-gravar sob a mesma trava
//
// Os 33 domínios entram por aqui — 101 chamadas. Fora das portas ficaram
// só três lugares, e por bom motivo: o error.log e o log de acesso, que
// são texto puro com FILE_APPEND, e a gravação de avatar, que é binário.
// Nenhum dos três é estado JSON, nenhum vai pro banco.
//
// O detalhe todo está em MIGRACAO-ESTADO.md. O teste
// tests/porta_unica_test.sh guarda o que foi conquistado: se alguma
// função de domínio voltar a abrir arquivo por conta própria, ele acusa.

function polaris_json_ler($caminho, $cripto = false) {
    if (!file_exists($caminho)) return [];
    $conteudo = @file_get_contents($caminho);
    if ($conteudo === false || $conteudo === '') return [];
    if ($cripto) {
        $texto = polaris_decrypt($conteudo);
        if ($texto === null || $texto === false) {
            polaris_estado_log('polaris_json_ler: falha ao descriptografar — chave incorreta ou arquivo corrompido: ' . $caminho);
            return [];
        }
        $conteudo = $texto;
    }
    $dados = json_decode($conteudo, true);
    // Antes cada leitura fazia `?: []`, que devolveria a string crua se o
    // arquivo tivesse um JSON válido mas que não fosse array. Aqui não
    // passa: estado é sempre array, ou é array vazio.
    return is_array($dados) ? $dados : [];
}

function polaris_json_escrever($caminho, $dados, $flags = 0, $cripto = false) {
    $conteudo = json_encode($dados, $flags);
    if ($conteudo === false) {
        polaris_estado_log('polaris_json_escrever: json_encode falhou em ' . $caminho);
        return false;
    }
    if ($cripto) $conteudo = polaris_encrypt($conteudo);
    return @file_put_contents($caminho, $conteudo, LOCK_EX) !== false;
}

// ============================================================
// TRANSAÇÃO ATÔMICA EM ARQUIVO JSON DE ESTADO
// ============================================================
// Achado testando o resgate de pontos com 10 pedidos em paralelo: o par
// ler()/salvar() acima é seguro pra LEITURA e pra ESCRITA isoladas, mas
// NÃO pra um ciclo ler-conferir-gravar. O LOCK_EX do file_put_contents
// tranca só o instante da escrita — duas requisições conseguem ler o
// mesmo saldo, as duas passam na conferência de "tem o suficiente?", e as
// duas gravam. Na prova real, 500 pontos (R$ 5,00) viraram R$ 10,00.
//
// Isto aqui mantém o flock(LOCK_EX) durante o ciclo INTEIRO. Não é padrão
// novo: é exatamente o que polaris_mp_ja_processado_ou_marca() em
// conectores.php já fazia certo pro webhook do Mercado Pago — só estava
// aplicado num caminho só.
//
// $mutador recebe o array atual e devolve [novoArray|null, retorno].
// Devolver null no primeiro item significa "não grave nada" (ex.: saldo
// insuficiente) — o arquivo fica intacto.
//
// Falha ao abrir/travar devolve [null, $seFalhar], que cada chamador
// escolhe pra falhar no lado seguro: quem GASTA recebe false (não gasta e
// não libera), quem CREDITA registra erro em vez de sumir com o crédito.
function polaris_json_transacao($caminho, callable $mutador, $seFalhar = null, $flags = 0, $cripto = false) {
    $fp = @fopen($caminho, 'c+');
    if (!$fp) {
        polaris_estado_log('polaris_json_transacao: não consegui abrir ' . $caminho);
        return [null, $seFalhar];
    }
    if (!flock($fp, LOCK_EX)) {
        fclose($fp);
        polaris_estado_log('polaris_json_transacao: não consegui travar ' . $caminho);
        return [null, $seFalhar];
    }
    $conteudo = stream_get_contents($fp);
    if ($cripto && $conteudo !== '') {
        $conteudo = polaris_decrypt($conteudo);
        if ($conteudo === null || $conteudo === false) $conteudo = '';
    }
    $dados = $conteudo !== '' ? (json_decode($conteudo, true) ?: []) : [];
    if (!is_array($dados)) $dados = [];

    [$novos, $retorno] = $mutador($dados);

    if ($novos !== null) {
        $saida = json_encode($novos, $flags);
        if ($saida === false) {
            polaris_estado_log('polaris_json_transacao: json_encode falhou em ' . $caminho);
            flock($fp, LOCK_UN);
            fclose($fp);
            return [null, $seFalhar];
        }
        if ($cripto) $saida = polaris_encrypt($saida);
        ftruncate($fp, 0);
        rewind($fp);
        fwrite($fp, $saida);
        fflush($fp);
    }
    flock($fp, LOCK_UN);
    fclose($fp);
    return [$novos, $retorno];
}

}

// ============================================================
// A CARTEIRA GUARDA DÓLAR. Não é preferência: é a única unidade em que
// os dois lados fecham.
//
// O DEFEITO QUE ISTO CONSERTA (medido em 15/09/2026)
// O saldo extra nascia em real e morria em dólar. O webhook da
// MercadoPago creditava transaction_amount, que vem em BRL; o gasto
// descontava IMAGE_GEN_COST_USD e VIDEO_GEN_COST_FAST_USD, que estão em
// USD — está no nome. Entre os dois lados não havia conversão nenhuma:
// procurei constante de câmbio nos dois arquivos e não existia.
//
// Uma unidade nascia valendo R$ 1,00 e morria valendo US$ 1,00. Quem
// pagasse R$ 139,90 no Premium recebia o plano MAIS US$ 139,90 de uso
// avulso — R$ 713 de custo real, 5,1x o que entrou. E o webhook credita
// saldo E atualiza o plano na mesma aprovação, então isso valia pra
// toda assinatura, não só pra recarga.
//
// POR QUE DÓLAR E NÃO REAL
// Real é a moeda de quem paga; dólar é a moeda de quem cobra (Anthropic,
// OpenAI, ElevenLabs). O sistema de custo inteiro já fala USD —
// cost_today_usd, cost_month_usd, os tetos de $PLANOS_DEFINICAO. Guardar
// a carteira em real obrigaria a converter em TODA leitura de gasto, que
// são muitas; guardar em dólar converte uma vez, na entrada.
//
// A conversão na hora de MOSTRAR (dólar -> real) é da tela, não daqui.
if (!defined('COTACAO_USD_BRL')) { define('COTACAO_USD_BRL', 5.10); }

// Converte reais em dólar para creditar na carteira. Existe como função,
// e não como divisão solta espalhada, porque ela é chamada de três
// lugares diferentes (webhook, resgate de pontos, crédito manual do
// admin) — e o dia em que a cotação virar consulta de API em vez de
// constante, muda um lugar só.
function polaris_brl_para_usd($valorReais) {
    $cotacao = (float) COTACAO_USD_BRL;
    if ($cotacao <= 0) return 0.0; // cotação inválida no config: não credita nada
    return round(((float) $valorReais) / $cotacao, 4);
}

// ============================================================
// PACOTES DE SALDO EXTRA — a tabela de preço da recarga.
// ============================================================
// Mora aqui pelo MESMO motivo da cotação logo acima: o webhook da
// MercadoPago entra por conectores.php, que não inclui o polaris.php. A
// tabela precisa ser lida pelos dois — o polaris.php pra oferecer, o
// conectores.php pra creditar.
//
// POR QUE O CRÉDITO É DECLARADO E NÃO DERIVADO DO VALOR PAGO
// polaris_brl_para_usd() converte com fidelidade: R$ 19,90 vira US$ 3,90,
// que custa exatamente R$ 19,90 pra servir. Margem zero. Isso está certo
// COMO CONVERSÃO e errado COMO PREÇO — conversão fiel é break-even, e
// break-even não é preço, é custo.
//
// A regra de preço do produto já estava escrita em $PLANOS_DEFINICAO:
// cobrar cerca de 3x o custo típico. Estes pacotes seguem a mesma régua,
// com desconto leve por volume, e por isso cada um DECLARA quanto de
// dólar entrega. O webhook credita o valor declarado aqui, nunca uma
// conta feita em cima do que chegou.
//
// E nunca, em hipótese nenhuma, credita valor mandado pelo cliente: ele
// casa o que a MercadoPago confirmou que recebeu (transaction_amount)
// com o preço desta tabela. Se não bater, não credita.
if (!isset($PACOTES_SALDO_EXTRA)) {
    $PACOTES_SALDO_EXTRA = [
        // id     preço em real   crédito em dólar   como explicar pra quem compra
        'p20'  => ['brl' => 19.90, 'usd' => 1.30, 'nome' => 'Recarga pequena'],
        'p50'  => ['brl' => 49.90, 'usd' => 3.50, 'nome' => 'Recarga média'],
        'p100' => ['brl' => 99.90, 'usd' => 7.20, 'nome' => 'Recarga grande'],
    ];
}

// Acha o pacote pelo VALOR QUE A MERCADOPAGO CONFIRMOU ter recebido.
// A tolerância de um centavo existe porque valor em ponto flutuante
// vindo de JSON não volta exatamente igual ao que saiu — comparar com
// === reprovaria um pagamento legítimo, e recusar dinheiro de quem pagou
// certo é pior defeito que aceitar um centavo de diferença.
function polaris_pacote_saldo_por_valor($valorReais) {
    global $PACOTES_SALDO_EXTRA;
    foreach ($PACOTES_SALDO_EXTRA as $id => $pac) {
        if (abs(((float) $valorReais) - $pac['brl']) < 0.011) {
            return [$id, $pac];
        }
    }
    return [null, null];
}

// --- A Polaris API (Railway) -----------------------------------------
// Em modo SATÉLITE ela é um emissor de token do Agora, e quem decide se
// a pessoa pode chamar é ESTE sistema. A chave fala por qualquer
// usuário, então ela nunca sai do servidor — o navegador recebe só o
// token de um canal.
//
// Vazias = o recurso não existe, e chamada_token_agora diz isso em vez
// de estourar.
if (!defined('POLARIS_API_URL')) { define('POLARIS_API_URL', ''); }
if (!defined('POLARIS_API_KEY')) { define('POLARIS_API_KEY', ''); }
