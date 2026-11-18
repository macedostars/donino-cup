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
    // A LEITURA ESPERA A ESCRITA.
    //
    // O file_put_contents(LOCK_EX) de polaris_json_escrever() e o ftruncate
    // de polaris_json_transacao() deixam o arquivo vazio por um instante,
    // antes do conteúdo novo entrar. Quem lia sem trava pegava esse
    // instante e recebia [] — e nos 42 lugares que leem, mudam e regravam,
    // gravava de volta só a própria mudança, apagando todo o resto. Foi o
    // "Nunca entrou" em todas as contas: na bancada, 8 acessos simultâneos
    // apagaram 20 de 20 pessoas do ultima-atividade.json (18/10/2026).
    //
    // A espera é limitada a 2 s, e depois lê assim mesmo: uma leitura nunca
    // pode travar o pedido para sempre. Trava pedida com LOCK_NB em laço, e
    // não bloqueante, por isso.
    $fp = @fopen($caminho, 'r');
    if (!$fp) return [];
    $travou = false;
    for ($i = 0; $i < 200 && !($travou = flock($fp, LOCK_SH | LOCK_NB)); $i++) usleep(10000);
    $conteudo = stream_get_contents($fp);
    if ($travou) flock($fp, LOCK_UN);
    fclose($fp);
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
    if ($cripto) {
        $conteudo = polaris_encrypt($conteudo);
        if ($conteudo === false || $conteudo === null || $conteudo === '') {
            polaris_estado_log('polaris_json_escrever: polaris_encrypt falhou em ' . $caminho);
            return false;
        }
    }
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
function polaris_json_transacao($caminho, callable $mutador, $seFalhar = null, $flags = 0, $cripto = false, $extrato = null) {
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
    // O CONGELAMENTO PÓS-MIGRAÇÃO.
    //
    // O pedido era "bloqueie o uso dos arquivos JSON após a migração". Ao pé
    // da letra isso desliga o produto: o polaris.php lê 38 arquivos para
    // TUDO — mensagens, sessões, conversas — e nada disso foi reescrito para
    // ler do Postgres. Bloquear o uso apagaria o app do ar no mesmo segundo.
    //
    // O risco real que o pedido quer matar é outro e mais estreito: o saldo
    // mudar no arquivo DEPOIS de copiado para o banco, e as duas cópias
    // divergirem. Então o que congela é só o dinheiro, e só a ESCRITA.
    if (polaris_estado_congelado($caminho)) {
        polaris_estado_log('ESCRITA RECUSADA: ' . basename($caminho) . ' está congelado pós-migração');
        flock($fp, LOCK_UN);
        fclose($fp);
        return [null, $seFalhar];
    }

    $conteudo = stream_get_contents($fp);
    if ($cripto && $conteudo !== '') {
        $decifrado = polaris_decrypt($conteudo);
        if ($decifrado === null || $decifrado === false) {
            polaris_estado_log('polaris_json_transacao: falha ao descriptografar — operação abortada em ' . $caminho);
            flock($fp, LOCK_UN);
            fclose($fp);
            return [null, $seFalhar];
        }
        $conteudo = $decifrado;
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
        if ($cripto) {
            $saida = polaris_encrypt($saida);
            if ($saida === false || $saida === null || $saida === '') {
                polaris_estado_log('polaris_json_transacao: polaris_encrypt falhou em ' . $caminho);
                flock($fp, LOCK_UN);
                fclose($fp);
                return [null, $seFalhar];
            }
        }
        ftruncate($fp, 0);
        rewind($fp);
        fwrite($fp, $saida);
        fflush($fp);
    }

    // A LINHA DO EXTRATO, COM A TRAVA DO SALDO AINDA NA MÃO.
    //
    // Uma transação de verdade sobre dois arquivos não existe no sistema de
    // arquivos — o que existe é isto: enquanto esta trava não for solta,
    // NENHUM outro processo enxerga o saldo novo. Então o par (saldo novo,
    // linha gravada) aparece junto para quem estiver de fora.
    //
    // A ordem é saldo-depois-extrato, e não o contrário, de propósito: se o
    // processo morrer no meio, sobra dinheiro movido sem linha — que a
    // conferência ENXERGA, porque cada linha carrega saldo_antes e
    // saldo_depois. O contrário deixaria linha de dinheiro que nunca se moveu,
    // e essa mentira é indistinguível de um lançamento legítimo.
    //
    // O retorno do mutador vem junto mesmo quando NÃO houve gravação
    // ($novos === null, ex.: saldo insuficiente): é assim que nasce a linha
    // RECUSADO. Devolver null do $extrato significa "não lance nada".
    if (is_callable($extrato)) {
        $linha = $extrato($dados, $novos, $retorno, $novos !== null);
        if (is_array($linha)) polaris_extrato_lancar($linha);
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

// ============================================================
// POLARIS BANK — O EXTRATO
// ============================================================
// Um livro-caixa que só cresce. Nenhuma função deste sistema reescreve uma
// linha já gravada; a única escrita possível é acrescentar no fim.
//
// POR QUE JSONL E NÃO UMA TABELA
// A tabela vive no Postgres da Railway. O saldo vive num arquivo JSON no
// HostGator. Gravar a linha lá e o saldo aqui não é uma transação: são duas
// máquinas, e a rede entre elas pode cair EXATAMENTE entre as duas escritas.
// O extrato mora do lado do dinheiro.
//
// POR QUE UM ARQUIVO POR LINHA E NÃO UM JSON GRANDE
// O JSON grande obriga a ler tudo, decodificar tudo e regravar tudo a cada
// lançamento — o gargalo medido de 13,9 ms por MB que já nos mordeu no
// ranking. Acrescentar uma linha é sempre o mesmo custo.
//
// O QUE TORNA A LINHA IMUTÁVEL DE VERDADE
// Só "não reescrever" é combinado, não é garantia. Cada linha carrega um
// selo: sha256(selo da linha anterior + conteúdo desta). Trocar um valor no
// meio do arquivo quebra o selo daquela linha e o de todas as seguintes.
// Não impede a edição — torna a edição VISÍVEL, que é o que se pode ter num
// arquivo que o dono do servidor consegue abrir.

// O caminho não pode ser uma constante de topo. O conectores.php inclui este
// arquivo na linha 40 e só define POLARIS_SECRETS_DIR na 66 — uma constante
// avaliada agora nasceria com o caminho errado no webhook, que é justamente
// onde entra o dinheiro.
function polaris_extrato_caminho() {
    if (defined('EXTRATO_FILE')) return EXTRATO_FILE;
    if (defined('POLARIS_SECRETS_DIR')) return POLARIS_SECRETS_DIR . '/extrato.jsonl';
    polaris_estado_log('extrato: POLARIS_SECRETS_DIR não definido — lançamento perdido');
    return null;
}

function polaris_extrato_nova_id() {
    $b = random_bytes(16);
    $b[6] = chr((ord($b[6]) & 0x0f) | 0x40); // versão 4
    $b[8] = chr((ord($b[8]) & 0x3f) | 0x80); // variante RFC 4122
    return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($b), 4));
}

// O selo da última linha, sem ler o arquivo inteiro. Lê só a cauda: o custo
// de acrescentar não pode crescer com o tamanho do livro.
function polaris_extrato_ultimo_selo($fp) {
    $fim = ftell($fp);
    if ($fim <= 0) return '';
    $janela = min(8192, $fim);
    fseek($fp, -$janela, SEEK_END);
    $cauda = fread($fp, $janela);
    $linhas = array_values(array_filter(explode("\n", (string) $cauda), 'strlen'));
    if (!$linhas) return '';
    // Se a janela cortou a primeira linha ao meio, ela sai do filtro por
    // json_decode devolver null — a ÚLTIMA linha nunca é a cortada.
    $ultima = json_decode(end($linhas), true);
    return is_array($ultima) ? (string) ($ultima['selo'] ?? '') : '';
}

// O corpo que o selo cobre. Ordem fixa das chaves: json_encode respeita a
// ordem de inserção, então montar o array em ordem diferente geraria selo
// diferente para o mesmo lançamento.
function polaris_extrato_corpo(array $l) {
    return json_encode([
        $l['id'], $l['usuario_id'], $l['tipo'], $l['valor'], $l['status'],
        $l['descricao'], $l['external_reference'], $l['criado_em'],
        $l['saldo_antes'], $l['saldo_depois'], $l['afeta_saldo'], $l['origem'],
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
}

function polaris_extrato_lancar(array $mov) {
    // Dentro da função, e não em variável global, de propósito: o recortador
    // de funções dos testes (tests/extrair_funcoes.php) leva funções, não
    // variáveis de topo. Com 'global', a função chegava lá com a lista nula
    // e in_array($tipo, null) vira TypeError no PHP 8 — um teste morrendo por
    // causa do andaime, não do código.
    $TIPOS  = ['ENTRADA', 'SAIDA', 'CUSTO'];
    $STATUS = ['PENDENTE', 'APROVADO', 'RECUSADO'];
    $caminho = polaris_extrato_caminho();
    if ($caminho === null) return null;

    $tipo   = strtoupper((string) ($mov['tipo'] ?? ''));
    $status = strtoupper((string) ($mov['status'] ?? 'APROVADO'));
    if (!in_array($tipo, $TIPOS, true)) {
        polaris_estado_log('extrato: tipo inválido "' . $tipo . '" — lançamento recusado');
        return null;
    }
    if (!in_array($status, $STATUS, true)) $status = 'APROVADO';

    $agora = time();
    $linha = [
        'id'                 => polaris_extrato_nova_id(),
        'usuario_id'         => (string) ($mov['usuario_id'] ?? ''),
        'tipo'               => $tipo,
        // Sempre positivo. O sinal mora no tipo, não no número: valor
        // negativo com tipo SAIDA daria crédito numa soma ingênua.
        'valor'              => round(abs((float) ($mov['valor'] ?? 0)), 4),
        'status'             => $status,
        'descricao'          => (string) ($mov['descricao'] ?? ''),
        'external_reference' => isset($mov['external_reference']) && $mov['external_reference'] !== ''
                                ? (string) $mov['external_reference'] : null,
        'criado_em'          => gmdate('c', $agora),
        'saldo_antes'        => isset($mov['saldo_antes'])  ? round((float) $mov['saldo_antes'], 4)  : null,
        'saldo_depois'       => isset($mov['saldo_depois']) ? round((float) $mov['saldo_depois'], 4) : null,
        // Falso para CUSTO: registrar_custo contabiliza o que a API cobrou do
        // DONO, não dinheiro que saiu da carteira do cliente. Sem esta marca
        // o extrato nunca fecharia com o saldo.
        'afeta_saldo'        => (bool) ($mov['afeta_saldo'] ?? ($tipo !== 'CUSTO')),
        'origem'             => (string) ($mov['origem'] ?? 'desconhecida'),
        'ts'                 => $agora,
    ];

    $fp = @fopen($caminho, 'a+');
    if (!$fp) {
        polaris_estado_log('extrato: não consegui abrir ' . $caminho);
        return null;
    }
    if (!flock($fp, LOCK_EX)) {
        fclose($fp);
        polaris_estado_log('extrato: não consegui travar ' . $caminho);
        return null;
    }
    fseek($fp, 0, SEEK_END);
    $anterior = polaris_extrato_ultimo_selo($fp);
    $linha['selo_anterior'] = $anterior;
    $linha['selo'] = hash('sha256', $anterior . '|' . polaris_extrato_corpo($linha));

    fseek($fp, 0, SEEK_END);
    fwrite($fp, json_encode($linha, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . "\n");
    fflush($fp);
    flock($fp, LOCK_UN);
    fclose($fp);
    return $linha;
}

// Leitura. $filtros aceita usuario_id, tipo, status, external_reference,
// desde (timestamp) e limite (padrão 200, do mais novo para o mais velho).
function polaris_extrato_ler(array $filtros = []) {
    $caminho = polaris_extrato_caminho();
    if ($caminho === null || !is_file($caminho)) return [];
    $limite = max(1, min(5000, (int) ($filtros['limite'] ?? 200)));
    $fp = @fopen($caminho, 'r');
    if (!$fp) return [];
    flock($fp, LOCK_SH);
    $achados = [];
    while (($l = fgets($fp)) !== false) {
        $r = json_decode(trim($l), true);
        if (!is_array($r)) continue;
        if (isset($filtros['usuario_id']) && $r['usuario_id'] !== $filtros['usuario_id']) continue;
        if (isset($filtros['tipo']) && $r['tipo'] !== $filtros['tipo']) continue;
        if (isset($filtros['status']) && $r['status'] !== $filtros['status']) continue;
        if (isset($filtros['external_reference']) && (string) ($r['external_reference'] ?? '') !== (string) $filtros['external_reference']) continue;
        if (isset($filtros['desde']) && (int) ($r['ts'] ?? 0) < (int) $filtros['desde']) continue;
        $achados[] = $r;
    }
    flock($fp, LOCK_UN);
    fclose($fp);
    return array_slice(array_reverse($achados), 0, $limite);
}

// A conferência. Duas perguntas separadas, porque falham por motivos
// diferentes:
//   1) o encadeamento de selos está intacto? (alguém editou o arquivo)
//   2) o último saldo_depois bate com o saldo que a carteira mostra hoje?
//      (algum lançamento se perdeu, ou alguém mexeu no saldo por fora)
function polaris_extrato_conferir($slug = null) {
    $caminho = polaris_extrato_caminho();
    $r = ['linhas' => 0, 'selo_ok' => true, 'quebra_na_linha' => null, 'saldo_ok' => null,
          'saldo_extrato' => null, 'saldo_carteira' => null];
    if ($caminho === null || !is_file($caminho)) return $r;
    $fp = @fopen($caminho, 'r');
    if (!$fp) return $r;
    flock($fp, LOCK_SH);
    $esperado = '';
    $n = 0;
    $ultimoDepois = null;
    while (($l = fgets($fp)) !== false) {
        $linha = json_decode(trim($l), true);
        if (!is_array($linha)) continue;
        $n++;
        $calculado = hash('sha256', $esperado . '|' . polaris_extrato_corpo($linha));
        if ($r['selo_ok'] && $calculado !== ($linha['selo'] ?? '')) {
            $r['selo_ok'] = false;
            $r['quebra_na_linha'] = $n;
        }
        $esperado = (string) ($linha['selo'] ?? '');
        if ($slug !== null && $linha['usuario_id'] === $slug
            && !empty($linha['afeta_saldo']) && $linha['status'] === 'APROVADO'
            && $linha['saldo_depois'] !== null) {
            $ultimoDepois = (float) $linha['saldo_depois'];
        }
    }
    flock($fp, LOCK_UN);
    fclose($fp);
    $r['linhas'] = $n;
    if ($slug !== null && function_exists('polaris_saldo_extra_de')) {
        $carteira = round((float) polaris_saldo_extra_de($slug), 4);
        $r['saldo_extrato']  = $ultimoDepois;
        $r['saldo_carteira'] = $carteira;
        // Sem nenhum lançamento, carteira zerada é coerência, não erro.
        $r['saldo_ok'] = $ultimoDepois === null ? ($carteira == 0) : (abs($ultimoDepois - $carteira) < 0.0001);
    }
    return $r;
}

// O congelamento vale só para os arquivos de dinheiro, e só quando a
// sentinela existe. Sem a sentinela esta função responde false para tudo —
// que é o estado normal, e é o estado em que o sistema fica até alguém
// decidir, à mão, que a migração foi conferida e está boa.
function polaris_estado_congelado($caminho) {
    static $sentinela = null;
    if ($sentinela === null) {
        $dir = defined('POLARIS_SECRETS_DIR') ? POLARIS_SECRETS_DIR : null;
        $sentinela = ($dir && is_file($dir . '/CONGELADO-POS-MIGRACAO')) ? true : false;
    }
    if (!$sentinela) return false;

    // A lista é curta e explícita de propósito. Um congelamento que pegasse
    // arquivo por padrão apagaria o app do ar na primeira vez que alguém
    // criasse um estado novo e esquecesse de tirá-lo da lista.
    $congelados = ['saldos-extra.json', 'planos-usuarios.json', 'pontos-usuarios.json'];
    return in_array(basename($caminho), $congelados, true);
}

// ============================================================
// A CARTEIRA — UMA DEFINIÇÃO SÓ
// ============================================================
// Estas funções moravam em polaris.php E em conectores.php, em cópias que
// precisavam ser corrigidas juntas e nunca eram. A prova de que isso custa
// caro está no comentário da própria cópia do webhook: "a correção feita no
// polaris.php não alcançava esta cópia".
//
// O ganho imediato: ferramentas/conciliar-mercadopago.php consegue creditar
// dinheiro incluindo só o estado.php. Antes, para creditar, um script de
// linha de comando teria que incluir o conectores.php inteiro — um front
// controller, que atende webhook. Rodar um front controller pelo cron para
// aproveitar uma função dele é o tipo de coisa que funciona por um ano e
// depois credita um pagamento porque uma variável de ambiente mudou.

// O caminho, resolvido na hora e não em constante: polaris.php define
// SALDOS_EXTRA_FILE depois de incluir este arquivo, e conectores.php nunca
// define — usa o literal. Os dois chegam no mesmo lugar por aqui.
function polaris_arquivo_saldos() {
    if (defined('SALDOS_EXTRA_FILE')) return SALDOS_EXTRA_FILE;
    if (defined('POLARIS_SECRETS_DIR')) return POLARIS_SECRETS_DIR . '/saldos-extra.json';
    polaris_estado_log('carteira: POLARIS_SECRETS_DIR não definido');
    return null;
}

if (!function_exists('polaris_ler_saldos_extra')) {
function polaris_ler_saldos_extra() {
    return polaris_json_ler(polaris_arquivo_saldos());
}
function polaris_saldo_extra_de($slug) {
    $saldos = polaris_ler_saldos_extra();
    return $saldos[$slug] ?? 0;
}

// Tenta gastar do saldo extra — só desconta se tiver o suficiente. Devolve
// true/false. Conferência e desconto acontecem dentro da MESMA trava: duas
// chamadas simultâneas nunca gastam o mesmo saldo duas vezes.
function polaris_usar_saldo_extra($slug, $valor, $descricao = 'Consumo Polaris', $externalRef = null, $origem = 'polaris') {
    [, $ok] = polaris_json_transacao(polaris_arquivo_saldos(), function ($saldos) use ($slug, $valor) {
        $atual = $saldos[$slug] ?? 0;
        if ($atual < $valor) return [null, false];
        $saldos[$slug] = round($atual - $valor, 4);
        return [$saldos, true];
    }, false, 0, false, // não conseguiu travar => não gasta e não libera
    // A linha do extrato, com a trava do saldo ainda fechada. Recebe o mapa
    // ANTES e DEPOIS, então saldo_antes e saldo_depois são os valores reais
    // daquele instante — não uma releitura posterior, que já poderia estar
    // alterada por outro processo.
    function ($antes, $depois, $retorno, $gravou) use ($slug, $valor, $descricao, $externalRef, $origem) {
        return [
            'usuario_id' => $slug, 'tipo' => 'SAIDA', 'valor' => $valor,
            // Saldo insuficiente não é silêncio: vira uma linha RECUSADO. É
            // assim que se responde "por que a compra não passou" três
            // semanas depois, sem depender de log que já rodou.
            'status' => $gravou ? 'APROVADO' : 'RECUSADO',
            'descricao' => $descricao, 'external_reference' => $externalRef,
            'saldo_antes'  => $antes[$slug] ?? 0,
            'saldo_depois' => $gravou ? ($depois[$slug] ?? 0) : ($antes[$slug] ?? 0),
            'afeta_saldo' => $gravou, 'origem' => $origem,
        ];
    });
    return $ok === true;
}

function polaris_adicionar_saldo_extra($slug, $valor, $descricao = 'Crédito Polaris', $externalRef = null, $origem = 'polaris') {
    [, $novoSaldo] = polaris_json_transacao(polaris_arquivo_saldos(), function ($saldos) use ($slug, $valor) {
        $saldos[$slug] = round(($saldos[$slug] ?? 0) + $valor, 4);
        return [$saldos, $saldos[$slug]];
    }, null, 0, false, // null sinaliza falha; o erro já foi pro log
    function ($antes, $depois, $retorno, $gravou) use ($slug, $valor, $descricao, $externalRef, $origem) {
        // Crédito que não gravou é falha de trava, não recusa de negócio. A
        // linha RECUSADO aqui é o rastro de um crédito que o cliente pagou e
        // não recebeu — exatamente o caso que a conciliação caça.
        if (!$gravou) {
            return ['usuario_id' => $slug, 'tipo' => 'ENTRADA', 'valor' => $valor,
                    'status' => 'RECUSADO', 'descricao' => $descricao . ' (falha ao gravar)',
                    'external_reference' => $externalRef, 'afeta_saldo' => false, 'origem' => $origem];
        }
        return [
            'usuario_id' => $slug, 'tipo' => 'ENTRADA', 'valor' => $valor, 'status' => 'APROVADO',
            'descricao' => $descricao, 'external_reference' => $externalRef,
            'saldo_antes' => $antes[$slug] ?? 0, 'saldo_depois' => $depois[$slug] ?? 0,
            'afeta_saldo' => true, 'origem' => $origem,
        ];
    });
    return $novoSaldo;
}
}

if (!function_exists('polaris_mp_ja_processado_ou_marca')) {
// A trava de idempotência da MercadoPago. Ler-e-marcar acontece dentro da
// MESMA trava: o webhook e a conciliação podem chegar no mesmo pagamento no
// mesmo segundo, e exatamente um dos dois recebe 'novo'.
function polaris_mp_ja_processado_ou_marca($paymentId) {
    $arq = POLARIS_SECRETS_DIR . '/mp-pagamentos-processados.json';
    $fp = @fopen($arq, 'c+');
    if (!$fp) return 'erro';
    if (!flock($fp, LOCK_EX)) { fclose($fp); return 'erro'; }
    $conteudo = stream_get_contents($fp);
    $processados = $conteudo ? (json_decode($conteudo, true) ?: []) : [];
    if (!is_array($processados)) $processados = [];
    if (isset($processados[$paymentId])) {
        flock($fp, LOCK_UN); fclose($fp);
        return 'duplicado';
    }
    $processados[$paymentId] = time();
    if (count($processados) > 5000) {
        asort($processados);
        $processados = array_slice($processados, -5000, null, true);
    }
    ftruncate($fp, 0); rewind($fp);
    fwrite($fp, json_encode($processados)); fflush($fp);
    flock($fp, LOCK_UN); fclose($fp);
    return 'novo';
}
}

if (!function_exists('polaris_mp_desmarcar_processado')) {
// Usado exclusivamente para rollback quando a marcação preventiva ocorreu,
// mas a etapa subsequente (crédito de saldo/plano) falhou antes de persistir.
function polaris_mp_desmarcar_processado($paymentId) {
    $arq = POLARIS_SECRETS_DIR . '/mp-pagamentos-processados.json';
    $fp = @fopen($arq, 'c+');
    if (!$fp) return false;
    if (!flock($fp, LOCK_EX)) { fclose($fp); return false; }
    $conteudo = stream_get_contents($fp);
    $processados = $conteudo ? (json_decode($conteudo, true) ?: []) : [];
    if (is_array($processados) && isset($processados[$paymentId])) {
        unset($processados[$paymentId]);
        ftruncate($fp, 0); rewind($fp);
        fwrite($fp, json_encode($processados)); fflush($fp);
    }
    flock($fp, LOCK_UN); fclose($fp);
    return true;
}
}

// ============================================================
// QUANTO CREDITAR POR UM PAGAMENTO — A REGRA, NUM LUGAR SÓ
// ============================================================
// Esta função nasceu no dia em que a conciliação precisou decidir o mesmo
// que o webhook decide. Copiar a regra para lá teria criado duas versões
// dela, e duas versões de uma regra de dinheiro sempre divergem — é só
// questão de qual delas alguém esquece de atualizar quando o preço de um
// pacote mudar. A partir daí, o webhook credita um valor e a conciliação
// credita outro pelo mesmo pagamento.
//
// AS DUAS PERGUNTAS QUE ELA RESPONDE, NESTA ORDEM:
//   1. O valor está dentro do razoável? Acima do teto não credita sozinho —
//      vai para revisão manual. Pagamento estranho parado é problema de uma
//      pessoa; pagamento estranho creditado é problema do caixa.
//   2. É recarga ou pagamento de plano? Recarga tem preço de TABELA, com
//      margem: o crédito é o que $PACOTES_SALDO_EXTRA declara, casado com o
//      valor que a MercadoPago confirmou ter recebido. Nunca uma conversão
//      do valor pago — isso daria break-even. E nunca um número mandado
//      pelo cliente. Valor que não casa com pacote nenhum NÃO credita.
function polaris_mp_credito_usd($planoPagamento, $valorPago) {
    $teto = (defined('MERCADOPAGO_VALOR_MAXIMO_AUTOMATICO') && MERCADOPAGO_VALOR_MAXIMO_AUTOMATICO > 0)
        ? (float) MERCADOPAGO_VALOR_MAXIMO_AUTOMATICO : 500.0;
    if ((float) $valorPago > $teto) {
        return ['ok' => false, 'usd' => 0.0, 'tipo' => 'revisao', 'pacote' => null,
                'motivo' => 'valor acima do teto automático de R$ ' . number_format($teto, 2, ',', '.')];
    }

    if (strpos((string) $planoPagamento, 'saldo:') === 0) {
        [$idPacote, $pacote] = polaris_pacote_saldo_por_valor($valorPago);
        if ($pacote === null) {
            return ['ok' => false, 'usd' => 0.0, 'tipo' => 'recarga', 'pacote' => null,
                    'motivo' => 'marcado como recarga mas o valor não casa com nenhum pacote da tabela'];
        }
        return ['ok' => true, 'usd' => (float) $pacote['usd'], 'tipo' => 'recarga',
                'pacote' => $idPacote, 'motivo' => ''];
    }

    // PAGAMENTO DE PLANO NÃO VIRA SALDO DE USO (18/11/2026).
    // Antes, a mesma aprovação liberava o plano E creditava o valor pago,
    // convertido em dólar, na carteira de uso avulso: quem pagava R$ 39,90
    // no Pro levava o plano (com o teto mensal dele) e mais US$ 7,82 para
    // gastar em imagem, vídeo e voz. O plano já é o que a pessoa comprou;
    // o saldo de uso só entra por recarga ou por cobrança avulsa.
    // Continua passando por polaris_adicionar_saldo_extra, com US$ 0: é a
    // linha do extrato com o ID do pagamento que impede a conciliação de
    // processar o mesmo pagamento duas vezes. Nome que não é plano pagável
    // (inclusive 'free') não libera nada sozinho: vai para revisão manual.
    $plano = trim((string) $planoPagamento);
    if ($plano !== '') {
        if (!in_array($plano, polaris_planos_pagaveis(), true)) {
            return ['ok' => false, 'usd' => 0.0, 'tipo' => 'revisao', 'pacote' => null,
                    'motivo' => "plano '{$plano}' desconhecido: não libera nada sozinho"];
        }
        return ['ok' => true, 'usd' => 0.0, 'tipo' => 'plano', 'pacote' => null, 'motivo' => ''];
    }

    // Cobrança avulsa (sem plano nem pacote, ex.: link ou checkout de itens
    // criado pelo admin): o valor pago vira saldo de uso, como antes.
    return ['ok' => true, 'usd' => polaris_brl_para_usd($valorPago), 'tipo' => 'avulso',
            'pacote' => null, 'motivo' => ''];
}

// Os planos que se pagam. Fica aqui, e não em polaris.php, porque o webhook
// (conectores.php) e a conciliação não carregam o polaris.php. Tem que
// bater com as chaves de $PLANOS_PRECOS_BRL: tests/conciliacao_mp_test.sh
// falha se as duas listas divergirem.
function polaris_planos_pagaveis() {
    return ['pro', 'plus', 'premium'];
}
