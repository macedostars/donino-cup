#!/usr/bin/env bash
# O carimbo de plano no registro de custo.
#
# POR QUE ISTO EXISTE
# O cost.json sempre guardou dinheiro por pessoa e por provedor, e nunca
# em QUE PLANO a pessoa estava naquele dia. Sem esse campo, olhar pra trás
# em 90 dias dá gasto por slug e nenhuma forma honesta de dizer "a mediana
# do Pro foi X" — porque plano muda, e o plano de hoje não era o de ontem.
#
# E O QUE NÃO DÁ PRA CONSERTAR DEPOIS
# Dia gravado sem o carimbo não tem como ser recarimbado. Por isso o campo
# entra antes da primeira pessoa usar o produto, e por isso ele tem teste:
# um dia perdido é perdido pra sempre.
#
# O teste roda as funções RECORTADAS do polaris.php pelo tokenizador — o
# código exercitado é o que está no arquivo de verdade, não uma cópia.
#
# Uso: bash tests/custo_por_plano_test.sh
set -uo pipefail
source "$(dirname "${BASH_SOURCE[0]}")/lib.sh"

RAIZ="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
PHP="$RAIZ/polaris.php"
AREA="$(mktemp -d)"
trap 'rm -rf "$AREA"' EXIT

php "$RAIZ/tests/extrair_funcoes.php" "$AREA/funcoes.php" \
    polaris_json_transacao polaris_registrar_custo polaris_plano_no_momento || exit 1

# A base do teste. polaris_todos_usuarios() é substituída por uma versão
# que lê um arquivo — é assim que o teste consegue TROCAR o plano da
# pessoa entre um lançamento e outro, que é o cenário inteiro.
cat > "$AREA/base.php" <<'PHP'
<?php
define('COST_FILE', __DIR__ . '/cost.json');
function polaris_log_error($m) {}
function polaris_estado_log($m) {}
function polaris_todos_usuarios() {
    $f = __DIR__ . '/quem.json';
    return file_exists($f) ? json_decode(file_get_contents($f), true) : [];
}
require __DIR__ . '/funcoes.php';
PHP

cat > "$AREA/lancar.php" <<'PHP'
<?php
require __DIR__ . '/base.php';
polaris_registrar_custo($argv[1], (float) $argv[2], $argv[3]);
PHP

quem() { printf '%s' "$1" > "$AREA/quem.json"; }
carimbo() {
  php -r '$d = json_decode(file_get_contents($argv[1]), true);
          $hoje = date("Y-m-d");
          echo $d[$hoje]["plano_do_usuario"][$argv[2]] ?? "AUSENTE";' "$AREA/cost.json" "$1"
}
gasto() {
  php -r '$d = json_decode(file_get_contents($argv[1]), true);
          $hoje = date("Y-m-d");
          echo round($d[$hoje]["por_usuario"][$argv[2]] ?? 0, 4);' "$AREA/cost.json" "$1"
}

echo "=== O plano fica gravado junto com o dinheiro ==="
quem '[{"slug":"maria","plano":"plus"}]'
php "$AREA/lancar.php" maria 0.03 anthropic
check "gravou o gasto"                        "0.03"  "$(gasto maria)"
check "e carimbou o plano da pessoa"          "plus"  "$(carimbo maria)"

echo ""
echo "=== Cada pessoa leva o SEU plano, não o da última que gastou ==="
quem '[{"slug":"maria","plano":"plus"},{"slug":"joao","plano":"pro"}]'
php "$AREA/lancar.php" joao 0.01 anthropic
check "joão entrou como pro"                  "pro"   "$(carimbo joao)"
check "e maria continuou plus"                "plus"  "$(carimbo maria)"

echo ""
echo "=== Admin não vira 'premium' — vira 'admin' ==="
# Admin não tem plano de verdade: tem acesso sem teto. Se ele entrasse
# como premium, a mediana do Premium mentiria pra sempre, e justamente
# pra cima, porque admin é quem mais usa o sistema.
quem '[{"slug":"chefe","plano":"premium","admin":true}]'
php "$AREA/lancar.php" chefe 0.50 anthropic
check "o admin é marcado como admin"          "admin" "$(carimbo chefe)"

echo ""
echo "=== Quem não está em lugar nenhum cai no padrão documentado ==="
quem '[]'
php "$AREA/lancar.php" fantasma 0.01 openai
check "slug desconhecido vira pro"            "pro"   "$(carimbo fantasma)"

echo ""
echo "=== Dia que já existia, gravado ANTES do carimbo, não quebra ==="
# O caso do dia da subida: o cost.json do servidor já tem o dia de hoje
# começado, sem a chave nova. O que este bloco prova é que o dinheiro que
# já estava lá SOBREVIVE e passa a ser carimbado dali em diante.
#
# Nota sobre o que ele NÃO prova, porque eu já me enganei aqui: eu tinha
# posto um isset() no polaris.php dizendo que evitava um 500 neste
# cenário. Tirei a linha pra provar a regressão e o teste passou igual —
# a linha não fazia nada. Em PHP, atribuir a um índice inexistente cria o
# array em silêncio; aviso de índice sai na LEITURA. A linha saiu.
php -r '$h = date("Y-m-d");
        file_put_contents($argv[1], json_encode([$h => [
          "total" => 1.5,
          "por_usuario" => ["antigo" => 1.5],
          "por_usuario_provedor" => ["antigo" => ["anthropic" => 1.5]],
        ]]));' "$AREA/cost.json"
quem '[{"slug":"antigo","plano":"premium"}]'
SAIDA="$(php "$AREA/lancar.php" antigo 0.02 anthropic 2>&1)"
check "não imprimiu aviso de PHP nenhum"      ""          "$SAIDA"
check "somou no que já existia"               "1.52"      "$(gasto antigo)"
check "e carimbou a partir de agora"          "premium"   "$(carimbo antigo)"

echo ""
echo "=== O carimbo é resolvido DENTRO, não passado por quem chama ==="
# Parâmetro que o chamador precisa lembrar de passar é uma segunda lista,
# e segunda lista apodrece: são sete pontos de chamada hoje e vai ter um
# oitavo. Esta conferência trava o desenho, não só o comportamento.
check "polaris_registrar_custo tem 3 parâmetros" "1" \
  "$(grep -c 'function polaris_registrar_custo(\$userSlug, \$valor, \$provedor)' "$PHP")"
check "e resolve o plano por conta própria"      "1" \
  "$(grep -c 'polaris_plano_no_momento(\$userSlug)' "$PHP")"
check "o resolvedor tem cache estático"          "1" \
  "$(awk '/^function polaris_plano_no_momento/,/^}/' "$PHP" | grep -c 'static \$cache')"

resumo "Custo carimbado por plano"
