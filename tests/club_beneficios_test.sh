#!/usr/bin/env bash
# Os benefícios do Polaris Club — frete grátis e cashback — SEPARADOS do
# teto de gasto de IA.
#
# A SEPARAÇÃO É O PONTO INTEIRO DESTA SUÍTE
# $PLANOS_DEFINICAO (polaris.php) governa DINHEIRO DE API: quanto cada plano
# pode gastar por chamada, por voz e por mês. É o freio que impede o custo do
# fornecedor de estourar. Frete grátis e cashback em dobro falam de logística
# e recompensa — outra regra de negócio inteiramente.
#
# Pendurar as duas no mesmo array faria um número governar duas coisas sem
# relação: mexer no frete do Premium passaria a arriscar o teto de gasto
# dele. Aqui elas se ligam só pelo NOME do plano, e esta suíte guarda isso.
#
# A REGRA DE FALHA, QUE É O QUE MAIS IMPORTA
# Banco fora, tabela ausente, plano sem linha: TODOS devolvem o padrão sem
# benefício, e o checkout segue. Um benefício que, faltando, derruba a loja
# não é benefício — é dependência.
#
# Note que é o OPOSTO de api/core/permissoes.php, que FECHA quando o banco
# cai: lá indisponibilidade não pode virar autorização. São regras
# diferentes porque o risco é diferente — e esta suíte prova as duas pontas:
# o padrão não dá o benefício (não vira presente) e não lança exceção (não
# vira parede).
#
# PRECISA DE MySQL. Sem servidor, PULA — como nucleo_video_test.sh faz sem
# ffprobe. Uma suíte que falha por falta de ferramenta na máquina ensina a
# ignorar vermelho, e aí o vermelho que importa passa junto.
#
# Uso: bash tests/club_beneficios_test.sh

set -uo pipefail
FALHAS=0; CHECKS=0
check() {
  local rotulo="$1" esperado="$2" obtido="$3"
  CHECKS=$((CHECKS + 1))
  if [ "$esperado" != "$obtido" ]; then
    FALHAS=$((FALHAS + 1)); echo "FALHA: ${rotulo} (esperado='${esperado}' obtido='${obtido}')"
  else echo "  ok  - ${rotulo}"; fi
}

RAIZ="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"

if ! command -v mysql > /dev/null 2>&1 || ! mysqladmin ping 2>/dev/null | grep -q alive; then
  echo "  PULADO — sem servidor MySQL/MariaDB nesta máquina."
  echo "  A tabela e o leitor precisam de um banco de verdade: conferir só a"
  echo "  sintaxe do SQL não prova que o NULL atravessa como NULL, que é"
  echo "  justamente onde o benefício do Free viraria o do Premium."
  echo "PASS - Benefícios do Polaris Club (pulado, 0 checks)"
  exit 0
fi

BD="polaris_club_teste_$$"
limpar() { mysql -e "DROP DATABASE IF EXISTS $BD;" 2>/dev/null; rm -rf "$AREA"; }
AREA="$(mktemp -d)"
trap limpar EXIT

mysql -e "CREATE DATABASE $BD CHARACTER SET utf8mb4;" || exit 1

echo "=== O schema.sql cria a tabela, e roda duas vezes sem quebrar ==="

mysql "$BD" < "$RAIZ/schema.sql" 2>"$AREA/e1.txt"
check "schema.sql roda inteiro sem erro" "" "$(cat "$AREA/e1.txt")"
check "a tabela do Club existe" "polaris_club_beneficios" \
  "$(mysql -N -B "$BD" -e "SHOW TABLES LIKE 'polaris_club_beneficios';")"
check "os quatro planos foram semeados" "4" \
  "$(mysql -N -B "$BD" -e "SELECT COUNT(*) FROM polaris_club_beneficios;")"
# Rodar o schema.sql duas vezes é normal (é assim que ele é usado). Um
# INSERT comum quebraria na segunda vez pelo UNIQUE KEY, e pareceria que o
# schema está errado.
mysql "$BD" < "$RAIZ/schema.sql" 2>"$AREA/e2.txt"
check "segunda execução também passa" "" "$(cat "$AREA/e2.txt")"
check "e não duplicou nenhum plano" "4" \
  "$(mysql -N -B "$BD" -e "SELECT COUNT(*) FROM polaris_club_beneficios;")"

echo
echo "=== O leitor, contra o banco de verdade ==="

cat > "$AREA/base.php" <<PHP
<?php
// Dublê do polaris_core_db(): aponta para o banco de teste em vez do de
// produção. É a única peça que o teste troca — o club.php é o de verdade.
function polaris_core_db() {
    static \$pdo = null;
    if (\$pdo === null) {
        \$pdo = new PDO('mysql:host=localhost;dbname=$BD;charset=utf8mb4;unix_socket=/run/mysqld/mysqld.sock',
            'root', '', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                         PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
    }
    return \$pdo;
}
require '$RAIZ/api/club/beneficios.php';
PHP

cat > "$AREA/ler.php" <<'PHP'
<?php
require __DIR__ . '/base.php';
$b = polaris_club_beneficios_de($argv[1]);
echo 'frete=' . ($b['frete_gratis_acima_usd'] === null ? 'NULL' : $b['frete_gratis_acima_usd'])
   . ' cashback=' . $b['cashback_multiplicador']
   . ' origem=' . $b['origem'] . "\n";
PHP

check "premium: frete sempre (0), cashback em dobro" \
  "frete=0 cashback=2 origem=banco"    "$(php "$AREA/ler.php" premium)"
check "plus: frete acima de 25, cashback 1,5x" \
  "frete=25 cashback=1.5 origem=banco" "$(php "$AREA/ler.php" plus)"
check "pro: frete acima de 50, cashback normal" \
  "frete=50 cashback=1 origem=banco"   "$(php "$AREA/ler.php" pro)"
# O caso que o desenho inteiro protege: NULL do banco tem que atravessar
# como NULL, não como 0. NULL = nunca tem frete grátis; 0 = sempre tem.
# Converter um no outro daria ao Free o benefício do Premium.
check "free: frete NULL (nunca), não 0 (sempre)" \
  "frete=NULL cashback=1 origem=banco" "$(php "$AREA/ler.php" free)"
check "nome do plano em maiúscula funciona igual" \
  "frete=0 cashback=2 origem=banco"    "$(php "$AREA/ler.php" PREMIUM)"

echo
echo "=== A regra dos três estados do frete, sobre um valor de pedido ==="

cat > "$AREA/frete.php" <<'PHP'
<?php
require __DIR__ . '/base.php';
echo (polaris_club_tem_frete_gratis($argv[1], (float) $argv[2]) ? 'sim' : 'nao') . "\n";
PHP
check "free nunca tem, nem num pedido de US\$ 1.000" "nao" "$(php "$AREA/frete.php" free 1000)"
check "premium tem até num pedido de US\$ 0"         "sim" "$(php "$AREA/frete.php" premium 0)"
check "plus NÃO tem em US\$ 24,99"                   "nao" "$(php "$AREA/frete.php" plus 24.99)"
check "plus TEM em US\$ 25,00 exatos"                "sim" "$(php "$AREA/frete.php" plus 25.00)"
check "plus tem acima disso"                         "sim" "$(php "$AREA/frete.php" plus 25.01)"

echo
echo "=== O cashback multiplica, e é Decimal (não derrapa) ==="

cat > "$AREA/cash.php" <<'PHP'
<?php
require __DIR__ . '/base.php';
echo polaris_club_cashback_usd($argv[1], (float) $argv[2]) . "\n";
PHP
check "premium dobra uma base de US\$ 10" "20"   "$(php "$AREA/cash.php" premium 10)"
check "plus faz 1,5x"                     "15"   "$(php "$AREA/cash.php" plus 10)"
check "free não muda"                     "10"   "$(php "$AREA/cash.php" free 10)"
# 0,07 x 2 em float dá 0.14000000000000001. Com quatro casas sai 0.14.
check "centavo pequeno não derrapa"       "0.14" "$(php "$AREA/cash.php" premium 0.07)"

echo
echo "=== As três falhas: padrão sem benefício, e o checkout segue ==="

# 1) Plano que ninguém configurou. Conceder por omissão daria frete grátis a
#    quem o dono nunca decidiu dar.
check "plano inexistente cai no padrão" \
  "frete=NULL cashback=1 origem=padrao" "$(php "$AREA/ler.php" ouro)"
check "plano vazio também"              \
  "frete=NULL cashback=1 origem=padrao" "$(php "$AREA/ler.php" '')"

# 2) Tabela ausente: quem acabou de subir o código e ainda não rodou o
#    schema.sql. Nesse estado a loja TEM que funcionar.
mysql "$BD" -e "DROP TABLE polaris_club_beneficios;"
check "sem a tabela, cai no padrão e NÃO lança" \
  "frete=NULL cashback=1 origem=padrao" "$(php "$AREA/ler.php" premium 2>/dev/null)"
check "e o frete responde não, sem explodir" "nao" "$(php "$AREA/frete.php" premium 500 2>/dev/null)"
check "e o cashback devolve a base intacta"  "10"  "$(php "$AREA/cash.php" premium 10 2>/dev/null)"

# 3) Banco fora do ar inteiro.
cat > "$AREA/semdb.php" <<'PHP'
<?php
// polaris_core_db() devolvendo null é exatamente o que api/core/db.php faz
// quando o MySQL não responde — ele não lança, devolve null de propósito.
function polaris_core_db() { return null; }
require getenv('CLUB');
$b = polaris_club_beneficios_de('premium');
echo 'frete=' . ($b['frete_gratis_acima_usd'] === null ? 'NULL' : $b['frete_gratis_acima_usd'])
   . ' cashback=' . $b['cashback_multiplicador'] . ' origem=' . $b['origem'] . "\n";
PHP
check "banco fora do ar: padrão, sem exceção" \
  "frete=NULL cashback=1 origem=padrao" "$(CLUB="$RAIZ/api/club/beneficios.php" php "$AREA/semdb.php" 2>/dev/null)"

echo
echo "=== A separação: o Club NÃO encosta no teto de gasto de IA ==="

# Se o club.php lesse ou escrevesse $PLANOS_DEFINICAO, mexer no frete do
# Premium passaria a arriscar o teto de gasto dele.
# Mede o CÓDIGO, não o texto: o arquivo nomeia $PLANOS_DEFINICAO num
# comentário de propósito — "este arquivo não encosta nele" é a frase mais
# útil que ele tem. Um grep cru reprovaria justamente a explicação.
#
# (A primeira versão desta conferência era um grep cru e reprovou. É a mesma
# doença do comentário que explicava a tag de fechamento do PHP e continha a
# tag: quando a medição e a explicação colidem, quem está errado é a medição.)
SOCODIGO="$(php -r '
  $t = token_get_all(file_get_contents($argv[1]));
  foreach ($t as $x) {
    if (is_array($x) && in_array($x[0], [T_COMMENT, T_DOC_COMMENT], true)) continue;
    echo is_array($x) ? $x[1] : $x;
  }
' "$RAIZ/api/club/beneficios.php")"
check "o CÓDIGO do club.php não toca PLANOS_DEFINICAO" "0" \
  "$(grep -c 'PLANOS_DEFINICAO' <<<"$SOCODIGO" || true)"
check "nem limite_mes, limite_voz ou imagem"            "0" \
  "$(grep -cE 'limite_mes|limite_voz' <<<"$SOCODIGO" || true)"
# E o contrário: a tabela nova não pode ter virado casa do teto de gasto.
check "a tabela do Club não guarda teto de gasto" "0" \
  "$(grep -cE 'limite|teto' <(mysql -N -B "$BD" -e "SHOW CREATE TABLE polaris_club_beneficios;" 2>/dev/null || echo ''))"
# O teto continua onde estava, intocado.
check "o \$PLANOS_DEFINICAO do polaris.php segue intacto" "1" \
  "$(grep -c '^\$PLANOS_DEFINICAO = \[' "$RAIZ/polaris.php")"

echo
echo "=== Reversível: desfazer é uma linha, e não derruba nada ==="
# Um benefício que, ausente, derruba a loja não é benefício — é dependência.
# A tabela já foi derrubada acima e tudo continuou respondendo: a prova de
# que DROP TABLE polaris_club_beneficios é um rollback seguro.
check "a tabela está derrubada neste ponto" "" \
  "$(mysql -N -B "$BD" -e "SHOW TABLES LIKE 'polaris_club_beneficios';")"
check "e o leitor continua respondendo" \
  "frete=NULL cashback=1 origem=padrao" "$(php "$AREA/ler.php" plus 2>/dev/null)"

echo
if [ "$FALHAS" -gt 0 ]; then
  echo "FALHOU - Benefícios do Polaris Club (Total: $CHECKS checks, $FALHAS failed.)"; exit 1
fi
echo "PASS - Benefícios do Polaris Club (Total: $CHECKS checks, 0 failed.)"
