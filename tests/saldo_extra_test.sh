#!/usr/bin/env bash
# A carteira de saldo extra, e a unidade que quase virou prejuízo.
#
# O DEFEITO (medido por execução em 15/09/2026)
# O saldo extra nascia em REAL e morria em DÓLAR:
#   entrada: webhook credita transaction_amount, que a MercadoPago
#            devolve em BRL. E o resgate de pontos idem, com o próprio
#            comentário dizendo "reais".
#   saída:   polaris_usar_saldo_extra($slug, IMAGE_GEN_COST_USD) e
#            VIDEO_GEN_COST_FAST_USD — está no nome.
#   entre os dois: NADA. Nenhuma constante de câmbio, nenhuma conversão.
#
# Uma unidade nascia valendo R$ 1,00 e morria valendo US$ 1,00. Fator
# 5,1x. O Premium de R$ 139,90 liberava R$ 713 de custo real — e ainda
# ALÉM do plano, porque o webhook credita saldo E atualiza o plano na
# mesma aprovação.
#
# Descoberto ao tentar CONSTRUIR a compra de saldo extra. Construir a
# loja primeiro teria industrializado o vazamento.
#
# Uso: bash tests/saldo_extra_test.sh
set -uo pipefail
source "$(dirname "${BASH_SOURCE[0]}")/lib.sh"

RAIZ="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
PHP="$RAIZ/polaris.php"
CON="$RAIZ/conectores.php"
EST="$RAIZ/estado.php"
FONTE="$RAIZ/index-integrado.html"

echo "=== A cotação mora onde os DOIS lados a enxergam ==="
# O webhook entra por conectores.php, que NÃO inclui o polaris.php — ele
# tem cópia própria de polaris_adicionar_saldo_extra. Se a conversão
# morasse só no polaris.php, o caminho do defeito ficaria sem ela.
check "a cotação está no estado.php"        "1" \
  "$(grep -c "define('COTACAO_USD_BRL'" "$EST")"
check "e não duplicada no polaris.php"      "0" \
  "$(grep -c "define('COTACAO_USD_BRL'" "$PHP")"
check "nem no conectores.php"               "0" \
  "$(grep -c "define('COTACAO_USD_BRL'" "$CON")"
check "a conversão é função, não divisão solta" "1" \
  "$(grep -c '^function polaris_brl_para_usd' "$EST")"
# Cotação zero no config dividiria por zero. Falha segura: não credita.
check "cotação inválida não credita nada"   "1" \
  "$(grep -c 'if (\$cotacao <= 0) return 0.0;' "$EST")"

echo ""
echo "=== E ela roda de verdade, a partir do arquivo compartilhado ==="
SAIDA="$(php -r '
  define("POLARIS_SECRETS_DIR", sys_get_temp_dir() . "/polaris-teste-saldo");
  @mkdir(POLARIS_SECRETS_DIR, 0700, true);
  require_once $argv[1];
  // Ida e volta: 139,90 vira dolar e volta a ser 139,90 em real.
  $u = polaris_brl_para_usd(139.90);
  $volta = round($u * COTACAO_USD_BRL, 2);
  echo ($volta === 139.90 && $u < 30) ? "ok" : "NAO (u={$u}, volta={$volta})";
' "$EST")"
check "R\$ 139,90 vira dólar e volta inteiro" "ok" "$SAIDA"

echo ""
echo "=== As TRÊS entradas da carteira convertem ==="
# Se uma só esquecer, o vazamento volta por ela.
check "o webhook converte antes de creditar (regra única em estado.php)" "1" \
  "$(grep -c 'polaris_mp_credito_usd(\$planoPagamento, \$valorPago)' "$CON")"
check "e credita o valor convertido"         "1" \
  "$(grep -c '\$slugPagamento, \$creditoUsd' "$CON")"
check "o resgate de pontos converte"         "1" \
  "$(grep -c 'polaris_brl_para_usd(\$valorCreditadoReais)' "$PHP")"
# A auditoria tem que guardar as DUAS unidades: quem for conferir um
# pagamento daqui a seis meses precisa do real que entrou E do dólar que
# virou, senão não dá pra refazer a conta.
check "a auditoria registra real E dólar"    "1" \
  "$(grep -c 'na carteira, cotação' "$CON")"

echo ""
echo "=== A saída continua em dólar (era o lado que já estava certo) ==="
check "imagem desconta em USD"  "2" \
  "$(grep -c 'polaris_usar_saldo_extra(\$currentUserSlug, IMAGE_GEN_COST_USD)' "$PHP")"
check "vídeo desconta em USD"   "2" \
  "$(grep -c 'polaris_usar_saldo_extra(\$currentUserSlug, VIDEO_GEN_COST_FAST_USD)' "$PHP")"

echo ""
echo "=== A tela diz a unidade, em vez de deixar o \$ ambíguo ==="
# "$ 84,90" lia como real pra metade das pessoas. E o resgate de pontos
# rotulava DÓLAR como R$ — rótulo errado em número de dinheiro é pior
# que número ausente, porque a pessoa decide em cima dele.
check "o painel de admin diz US\$ e o equivalente" "1" \
  "$(grep -c 'Saldo extra: US\$ {u.saldo_extra.toFixed(2)}' "$FONTE")"
check "o resgate não rotula mais dólar como real" "0" \
  "$(grep -c 'Saldo extra agora: R\$ ' "$FONTE")"
check "a tela tem a cotação para converter"       "1" \
  "$(grep -c '^const COTACAO_USD_BRL = ' "$FONTE")"
# Duas cópias do mesmo número em arquivos diferentes divergem no dia em
# que alguém muda uma. Esta é a conferência que impede isso.
A="$(grep -oP "(?<=define\('COTACAO_USD_BRL', )[0-9.]+" "$EST")"
B="$(grep -oP '(?<=^const COTACAO_USD_BRL = )[0-9.]+' "$FONTE")"
check "servidor e tela usam a MESMA cotação" "sim" \
  "$([ "$A" = "$B" ] && echo sim || echo "NAO (estado.php=$A, tela=$B)")"

echo ""
echo "=== A migração do que já está gravado ==="
# O arquivo no servidor guarda números creditados como real. Mudar a
# unidade sem converter divide o saldo de quem já tem por 5,1 calado.
MIG="$RAIZ/ferramentas/migrar-saldo-para-usd.js"
check "a ferramenta de migração existe" "sim" "$([ -f "$MIG" ] && echo sim || echo NAO)"
TMP="$(mktemp -d)"
echo '{"joao": 84.90}' > "$TMP/s.json"
node "$MIG" "$TMP/s.json" >/dev/null 2>&1
check "sem --aplicar, NÃO escreve"      "84.9" \
  "$(php -r 'echo json_decode(file_get_contents($argv[1]), true)["joao"];' "$TMP/s.json")"
node "$MIG" "$TMP/s.json" --aplicar >/dev/null 2>&1
check "com --aplicar, converte"         "16.6471" \
  "$(php -r 'echo json_decode(file_get_contents($argv[1]), true)["joao"];' "$TMP/s.json")"
node "$MIG" "$TMP/s.json" --aplicar >/dev/null 2>&1
check "rodar DE NOVO não divide de novo" "16.6471" \
  "$(php -r 'echo json_decode(file_get_contents($argv[1]), true)["joao"];' "$TMP/s.json")"
check "e guarda cópia do original"       "1" \
  "$(ls "$TMP"/s.json.antes-da-migracao-* 2>/dev/null | wc -l)"
# Arquivo ausente significa "ninguém tem saldo". Criar um vazio só
# confundiria quem for conferir depois.
node "$MIG" "$TMP/nao-existe.json" >/dev/null 2>&1
check "arquivo ausente: não inventa nada" "0" \
  "$([ -f "$TMP/nao-existe.json" ] && echo 1 || echo 0)"
rm -rf "$TMP"

echo ""
echo "=== A migração roda ONDE o arquivo está ==="
# A primeira versão desta migração era só Node. O arquivo mora em
# polaris-secrets/ NO SERVIDOR, e cPanel compartilhado quase nunca tem
# Node — ferramenta que não roda onde o arquivo está não conserta nada.
PHPMIG="$RAIZ/migrar-saldo-para-usd.php"
check "existe a versão PHP, que roda no servidor" "sim" \
  "$([ -f "$PHPMIG" ] && echo sim || echo NAO)"
# Ele mexe em dinheiro. Pelo navegador não roda e não mostra saldo.
check "recusa rodar por HTTP"                     "1" \
  "$(grep -c "PHP_SAPI !== 'cli'" "$PHPMIG")"
check "e a cotação dela bate com a do servidor"   "sim" \
  "$([ "$(grep -oP "(?<=^const COTACAO = )[0-9.]+" "$PHPMIG" | tr -d ';')" = "$A" ] && echo sim || echo NAO)"

# Duas implementações da mesma conta divergem no dia em que alguém mexe
# numa só. Esta conferência roda as DUAS no mesmo arquivo e compara.
TMP2="$(mktemp -d)"
echo '{"joao": 84.90, "maria": 20.00}' > "$TMP2/n.json"
cp "$TMP2/n.json" "$TMP2/p.json"
node "$MIG" "$TMP2/n.json" --aplicar >/dev/null 2>&1
php "$PHPMIG" "$TMP2/p.json" --aplicar >/dev/null 2>&1
check "Node e PHP convertem IGUAL" "sim" \
  "$(php -r 'echo (json_decode(file_get_contents($argv[1]),true) == json_decode(file_get_contents($argv[2]),true)) ? "sim" : "NAO";' "$TMP2/n.json" "$TMP2/p.json")"
rm -rf "$TMP2"

echo ""
echo "=== E o pacote leva a migração junto com o código ==="
# Conserto que depende de alguém lembrar de rodar um script não é
# conserto: é armadilha com data marcada. O código deste pacote credita
# em dólar; o que já está gravado no servidor continua sendo real. Quem
# sobe sem migrar mantém o vazamento e não tem como saber disso.
PAC="$RAIZ/ferramentas/montar-pacote.js"
check "o script NÃO vai no pacote (decisão do dono)" "0" \
  "$(grep -c "\['migrar-saldo-para-usd.php'," "$PAC")"
check "o montador registra a exclusão e o motivo"     "1" \
  "$(grep -c "NAO entra no pacote (decisao do dono" "$PAC")"
check "o LEIA tem a seção da migração"                "1" \
  "$(grep -c "ANTES DE TUDO: a migracao do saldo extra" "$PAC")"
check "o LEIA não manda rodar o script (zero comandos)" "0" \
  "$(grep -c 'php migrar-saldo-para-usd.php' "$PAC")"
check "o LEIA avisa que o script não está no pacote"   "1" \
  "$(grep -c -F 'NAO inclui `migrar-saldo-para-usd.php`' "$PAC")"
check "a conferência final olha a moeda na tela"  "1" \
  "$(grep -c 'O saldo extra fala em dolar' "$PAC")"

echo ""
echo "=== A COMPRA: preço com margem, não break-even ==="
# polaris_brl_para_usd converte com fidelidade — e conversão fiel é
# break-even: R$ 19,90 vira US$ 3,90, que custa exatamente R$ 19,90 pra
# servir. Certo COMO CONVERSÃO, errado COMO PREÇO. Por isso cada pacote
# DECLARA quanto de dólar entrega, seguindo a regra de 3x que já estava
# escrita em $PLANOS_DEFINICAO.
check "a tabela de pacotes mora no estado.php" "1" \
  "$(grep -c 'PACOTES_SALDO_EXTRA = \[' "$EST")"
check "e não duplicada no polaris.php"         "0" \
  "$(grep -c 'PACOTES_SALDO_EXTRA = \[' "$PHP")"
MARGENS="$(php -r '
  define("POLARIS_SECRETS_DIR", sys_get_temp_dir() . "/polaris-teste-pac");
  @mkdir(POLARIS_SECRETS_DIR, 0700, true);
  require_once $argv[1];
  $fora = 0;
  foreach ($PACOTES_SALDO_EXTRA as $id => $p) {
    $mult = $p["brl"] / ($p["usd"] * COTACAO_USD_BRL);
    if ($mult < 2.5 || $mult > 3.5) $fora++;
  }
  echo $fora;
' "$EST")"
check "todo pacote fica entre 2,5x e 3,5x o custo" "0" "$MARGENS"

echo ""
echo "=== O crédito segue o que foi PAGO, nunca o que foi pedido ==="
# Esta é a trava que impede alguém pedir o pacote grande e pagar R$ 1.
# O casamento é entre a tabela e o transaction_amount que a própria
# MercadoPago confirmou ter recebido.
DECIDE="$(php -r '
  define("POLARIS_SECRETS_DIR", sys_get_temp_dir() . "/polaris-teste-pac2");
  @mkdir(POLARIS_SECRETS_DIR, 0700, true);
  require_once $argv[1];
  $r = [];
  foreach ([[19.90,"p20"], [99.90,"p100"], [1.00,"NENHUM"], [20.00,"NENHUM"]] as [$v,$esp]) {
    [$id,] = polaris_pacote_saldo_por_valor($v);
    $r[] = (($id ?: "NENHUM") === $esp) ? "ok" : "ERRO($v)";
  }
  echo implode(",", $r);
' "$EST")"
check "R\$19,90→p20, R\$99,90→p100, R\$1 e R\$20 não batem" "ok,ok,ok,ok" "$DECIDE"
check "o webhook recusa recarga sem pacote"     "1" \
  "$(grep -c 'mp_recarga_sem_pacote' "$CON")"
check "e credita o valor DECLARADO na tabela"   "1" \
  "$(grep -c '\$creditoUsd = (float) \$decisao\[.usd.\];' "$CON")"
check "compra de plano segue pela conversão (estado.php)" "1" \
  "$(grep -c 'polaris_brl_para_usd(\$valorPago)' "$RAIZ/estado.php")"
# 'saldo:<id>' no lugar do plano faz duas coisas: marca a recarga E
# garante que polaris_atualizar_plano_usuario recuse — ele confere contra
# a lista de planos válidos. Recarga nunca muda o plano de ninguém.
check "a marca da recarga não é um plano válido" "sim" \
  "$(php -r '
     preg_match("/\\\$PLANOS_DEFINICAO = \\[.*?\\n\\];/s", file_get_contents($argv[1]), $m);
     eval($m[0]);
     echo array_key_exists("saldo:p20", $PLANOS_DEFINICAO) ? "NAO" : "sim";
   ' "$PHP")"

echo ""
echo "=== A ação não move dinheiro — ela pede ==="
# A segurança aqui não é uma trava, é o desenho: comprar_saldo_extra cria
# uma cobrança que a pessoa vai pagar no banco. Não existe caminho em que
# falar com o Polaris debite algo. Por isso não precisa ser só-admin.
#
# O bloco é extraído UMA vez, e a primeira conferência é que ele não veio
# vazio. A versão anterior deste teste tinha o awk com aspas erradas: ele
# errava, devolvia nada, e os dois checks que esperavam ZERO passavam com
# o medidor quebrado. Passe falso é pior que falha — falha avisa.
BLOCO_COMPRA="$(awk "/=== 'comprar_saldo_extra'/,/^}$/" "$PHP")"
BLOCO_LEITURA="$(awk "/=== 'meu_saldo_extra'/,/^}$/" "$PHP")"
check "o medidor achou o bloco da compra"  "sim" \
  "$([ -n "$BLOCO_COMPRA" ] && echo sim || echo "NAO — o awk nao pegou nada")"
check "e o bloco da leitura"               "sim" \
  "$([ -n "$BLOCO_LEITURA" ] && echo sim || echo "NAO — o awk nao pegou nada")"
check "comprar_saldo_extra NÃO credita nada" "0" \
  "$(printf '%s' "$BLOCO_COMPRA" | grep -c 'polaris_adicionar_saldo_extra')"
check "ela só gera o Pix"                    "1" \
  "$(printf '%s' "$BLOCO_COMPRA" | grep -c 'polaris_mp_criar_pagamento_pix')"
check "e registra que não creditou"          "1" \
  "$(grep -c 'NAO creditou nada; quem credita e o webhook' "$PHP")"
check "meu_saldo_extra é leitura pura"       "0" \
  "$(printf '%s' "$BLOCO_LEITURA" | grep -cE 'adicionar_saldo_extra|usar_saldo_extra')"

echo "=== A tela oferece, e não mente sobre o que o QR significa ==="
check "os pacotes viram botão"                  "1" \
  "$(grep -c 'recarga.pacotes.map' "$FONTE")"
check "o QR diz que NÃO é confirmação"          "1" \
  "$(grep -c 'Esta tela não confirma nada' "$FONTE")"
check "e explica que o saldo entra sozinho"     "1" \
  "$(grep -c 'entra sozinho' "$FONTE")"
# A mensagem de limite mandava falar com o admin. Agora há um caminho de
# dois toques na própria tela — mandar esperar por outra pessoa virou
# instrução errada.
check "nenhuma mensagem manda pedir recarga ao admin" "0" \
  "$(grep -c 'admin pra recarregar' "$PHP")"
# Cinco, como o nome_do_dono_test já tinha medido: conversa (teto do
# mês), conversa (teto do dia), o catálogo de frases, imagem e vídeo.
# Contei três de cabeça. Segunda vez que erro esta mesma contagem.
check "e elas apontam pro caminho que existe"   "5" \
  "$(grep -c 'recarregar agora em Saldo → Meu plano\|recarrega agora em Saldo → Meu plano' "$PHP")"

resumo "Saldo extra"
