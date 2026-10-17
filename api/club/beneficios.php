<?php
// api/club/beneficios.php — os benefícios do Polaris Club.
//
// POR QUE AQUI E NÃO EM api/core/
// Foi onde este arquivo nasceu, e a suíte entrada_real_test.sh reprovou:
// ela prende api/core/ em exatamente oito arquivos. O número não é
// burocracia — é o contrato de que o Core é INFRAESTRUTURA (router,
// permissões, identidade, antifraude, risco, módulos, auditoria, banco) e
// continua existindo, dormente, enquanto o monolito manda.
//
// Frete grátis e cashback são regra de NEGÓCIO da loja. Entrar no Core
// misturaria as duas camadas, e a próxima pessoa a ler api/core/ passaria a
// encontrar lógica de produto onde esperava encanamento. O teste viu isso
// antes de mim.
//
// O QUE ESTE ARQUIVO NÃO FAZ, E É O MAIS IMPORTANTE
// Não encosta em $PLANOS_DEFINICAO. Aquele array governa DINHEIRO DE API —
// quanto cada plano pode gastar por chamada, por voz e por mês — e é o freio
// que impede o custo do fornecedor de estourar. Frete grátis e cashback são
// outra regra de negócio: falam de logística e recompensa, não de teto de
// consumo. As duas ficam ligadas só pelo NOME do plano.
//
// A REGRA DE FALHA, QUE DECIDE O DESENHO INTEIRO
// Banco indisponível, tabela ausente, plano sem linha: TODOS devolvem o
// padrão sem benefício, e o checkout segue. Um benefício que, faltando,
// derruba a loja não é benefício — é dependência. O oposto (erro fatal, ou
// conceder o benefício "na dúvida") seria pior nas duas pontas: a primeira
// tira a loja do ar, a segunda dá frete grátis a todo mundo quando o banco
// pisca.
//
// Note a diferença de permissoes.php, que FECHA quando o banco cai: lá a
// indisponibilidade não pode virar autorização. Aqui ela não pode virar
// nem presente nem parede. São regras diferentes porque o risco é diferente.

// O polaris_core_db() mora em api/core/db.php. O require é condicional
// porque os pontos de entrada que já carregaram o Core (o router) não
// devem carregá-lo duas vezes, e os que não carregaram precisam dele.
if (!function_exists('polaris_core_db') && is_file(__DIR__ . '/../core/db.php')) {
    require_once __DIR__ . '/../core/db.php';
}

// O padrão sem benefício. Uma função e não uma constante porque array
// constante em PHP 7.4 não aceita todas as formas, e porque assim o valor é
// novo a cada chamada — ninguém consegue alterar o padrão por acidente
// mexendo no array que recebeu.
function polaris_club_sem_beneficio($plano = 'free') {
    return [
        'plano' => $plano,
        'frete_gratis_acima_usd' => null,   // null = nunca tem frete grátis
        'cashback_multiplicador' => 1.00,   // 1.00 = cashback normal
        'rotulo' => null,
        'origem' => 'padrao',               // de onde veio: padrao | banco
    ];
}

// Os benefícios de um plano. Devolve sempre um array com as mesmas chaves —
// o chamador nunca precisa testar se veio null.
function polaris_club_beneficios_de($plano) {
    $plano = strtolower(trim((string) $plano));
    if ($plano === '') return polaris_club_sem_beneficio('free');

    // Cache por requisição. A tabela tem quatro linhas e é lida no checkout,
    // que já pergunta o plano mais de uma vez na mesma requisição.
    static $cache = [];
    if (isset($cache[$plano])) return $cache[$plano];

    $pdo = function_exists('polaris_core_db') ? polaris_core_db() : null;
    if ($pdo === null) {
        // Banco fora. Não é erro do cliente e não derruba a compra.
        return $cache[$plano] = polaris_club_sem_beneficio($plano);
    }

    try {
        $st = $pdo->prepare(
            'SELECT plano, frete_gratis_acima_usd, cashback_multiplicador, rotulo
               FROM polaris_club_beneficios
              WHERE plano = ? AND ativo = 1
              LIMIT 1'
        );
        $st->execute([$plano]);
        $linha = $st->fetch();
    } catch (Throwable $e) {
        // Tabela ainda não criada (o schema.sql não rodou) cai aqui. É o
        // estado de quem acabou de subir o código e ainda não tocou no
        // banco — e nesse estado a loja tem que funcionar.
        error_log('polaris_club_beneficios_de: ' . $e->getMessage());
        return $cache[$plano] = polaris_club_sem_beneficio($plano);
    }

    if (!$linha) {
        // Plano sem linha na tabela: um plano novo que ninguém configurou
        // ainda. Sem benefício é o lado certo — conceder por omissão daria
        // frete grátis a quem o dono nunca decidiu dar.
        return $cache[$plano] = polaris_club_sem_beneficio($plano);
    }

    return $cache[$plano] = [
        'plano' => (string) $linha['plano'],
        // O NULL do banco atravessa como null, e não como 0. São estados
        // diferentes: null é "nunca tem frete grátis", 0 é "sempre tem".
        // Converter um no outro inverteria o benefício do plano Free no do
        // Premium — o erro mais caro possível nesta tabela.
        'frete_gratis_acima_usd' => $linha['frete_gratis_acima_usd'] === null
            ? null : (float) $linha['frete_gratis_acima_usd'],
        'cashback_multiplicador' => (float) $linha['cashback_multiplicador'],
        'rotulo' => $linha['rotulo'] !== null ? (string) $linha['rotulo'] : null,
        'origem' => 'banco',
    ];
}

// O pedido tem frete grátis? Responde sobre um VALOR de pedido, porque é
// disso que a pergunta trata — e deixar a comparação para o chamador
// significaria a regra dos três estados (null/0/N) sendo reimplementada em
// cada tela que mostra frete.
function polaris_club_tem_frete_gratis($plano, $totalPedidoUsd) {
    $b = polaris_club_beneficios_de($plano);
    if ($b['frete_gratis_acima_usd'] === null) return false;
    return (float) $totalPedidoUsd >= (float) $b['frete_gratis_acima_usd'];
}

// Quanto de cashback este pedido gera, já com o multiplicador do Club.
// $baseUsd é o cashback que o pedido geraria no plano normal.
function polaris_club_cashback_usd($plano, $baseUsd) {
    $b = polaris_club_beneficios_de($plano);
    return round(((float) $baseUsd) * (float) $b['cashback_multiplicador'], 4);
}
