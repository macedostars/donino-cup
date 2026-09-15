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
check "o webhook converte antes de creditar" "1" \
  "$(grep -c 'polaris_brl_para_usd(\$valorPago)' "$CON")"
check "e credita o valor convertido"         "1" \
  "$(grep -c 'polaris_adicionar_saldo_extra(\$slugPagamento, \$creditoUsd)' "$CON")"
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
check "o script vai no pacote"                    "1" \
  "$(grep -c "\['migrar-saldo-para-usd.php'," "$PAC")"
check "e vai FORA do webroot, junto do config"    "1" \
  "$(grep -c "polaris-secrets/ (FORA do site) — rode e apague" "$PAC")"
check "o LEIA tem a seção da migração"            "1" \
  "$(grep -c "ANTES DE TUDO: a migracao do saldo extra" "$PAC")"
check "manda fazer o ensaio antes de aplicar"     "1" \
  "$(grep -c 'rode o ENSAIO primeiro' "$PAC")"
check "e manda apagar o script depois"            "1" \
  "$(grep -c 'Apague o script do servidor' "$PAC")"
check "a conferência final olha a moeda na tela"  "1" \
  "$(grep -c 'O saldo extra fala em dolar' "$PAC")"

resumo "Saldo extra"
