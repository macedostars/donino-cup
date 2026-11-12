#!/usr/bin/env bash
# Polaris Mart: produto de afiliado não se compra com saldo.
#
# O MODELO DE NEGÓCIO, E POR QUE ELE PRECISA DE DOIS TIPOS
#
# O Mart passa a vender produtos de AFILIADO: o catálogo mostra, a pessoa
# clica, e a compra acontece na loja do parceiro, com o link de afiliação
# da Macedo Stars. O dinheiro nunca entra no Polaris nessa venda — entra
# como comissão, depois, pela plataforma do parceiro.
#
# Isso é diferente do que o Mart fazia: produto INTERNO, com estoque, pago
# debitando o saldo da carteira. Os dois precisam conviver, porque os dois
# existem.
#
# O RISCO QUE ESTA SUÍTE FECHA
#
# Sem distinguir os dois, um produto de afiliado cai no caminho de compra
# com saldo. Como ele não tem estoque, a reserva falha e a pessoa lê
# "Estoque insuficiente" — mensagem errada para a situação, que faz o dono
# do catálogo ir cadastrar estoque de um produto que não é dele. Pior: se
# alguém cadastrar estoque "para destravar", o sistema passa a debitar a
# carteira do cliente por um produto que será entregue (e cobrado) pelo
# parceiro. O cliente paga duas vezes.
#
# A trava certa é o TIPO, conferido antes de qualquer coisa — antes do
# estoque, antes do dinheiro.
#
# Uso: bash tests/mart_afiliado_test.sh

source "$(dirname "${BASH_SOURCE[0]}")/lib.sh"

RAIZ="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
AREA="$(mktemp -d)"; trap 'rm -rf "$AREA"' EXIT

php "$RAIZ/tests/extrair_funcoes.php" "$AREA/funcoes.php" \
    polaris_json_transacao polaris_json_ler polaris_estado_congelado \
    polaris_usar_saldo_extra polaris_adicionar_saldo_extra \
    polaris_saldo_extra_de polaris_ler_saldos_extra \
    polaris_extrato_lancar polaris_extrato_caminho polaris_extrato_nova_id \
    polaris_extrato_ultimo_selo polaris_extrato_corpo polaris_extrato_ler \
    polaris_extrato_conferir \
    polaris_mart_catalogo polaris_mart_reservar_estoque \
    polaris_mart_devolver_estoque polaris_mart_comprar_com_saldo || exit 1

cat > "$AREA/base.php" <<'PHP'
<?php
define('SALDOS_EXTRA_FILE', __DIR__ . '/saldos.json');
define('EXTRATO_FILE',      __DIR__ . '/extrato.jsonl');
define('PRODUTOS_FILE',     __DIR__ . '/produtos.json');
define('PEDIDOS_FILE',      __DIR__ . '/pedidos.json');
define('COTACAO_USD_BRL',   5.10);
define('POLARIS_MART_DINHEIRO_REAL', true); // o caminho de compra é testado ligado
function polaris_log_error($m) {}
function polaris_estado_log($m) {}
require __DIR__ . '/funcoes.php';
PHP

semear() {
  cat > "$AREA/produtos.json" <<'JSON'
{
  "camiseta": {
    "nome": "Camiseta Polaris", "preco_dolar": 12.00, "estoque": 5, "ativo": true
  },
  "curso-ia": {
    "nome": "Curso de IA do parceiro", "preco_dolar": 97.00, "estoque": 0, "ativo": true,
    "tipo": "afiliado", "url_afiliado": "https://parceiro.exemplo/curso?ref=macedostars"
  },
  "curso-com-estoque": {
    "nome": "Afiliado que alguem deu estoque", "preco_dolar": 50.00, "estoque": 99, "ativo": true,
    "tipo": "afiliado", "url_afiliado": "https://parceiro.exemplo/outro?ref=macedostars"
  }
}
JSON
  rm -f "$AREA/saldos.json" "$AREA/extrato.jsonl" "$AREA/pedidos.json"
}

echo ""
echo "=== O produto de afiliado não se compra com saldo ==="

semear
cat > "$AREA/t1.php" <<'PHP'
<?php
require __DIR__ . '/base.php';
polaris_adicionar_saldo_extra('ana', 500.00, 'Recarga', null, 'teste');
$r = polaris_mart_comprar_com_saldo('ana', 'curso-ia', 1);
echo json_encode([
  'ok'     => $r['ok'] ?? null,
  'erro'   => $r['erro'] ?? '',
  'motivo' => $r['motivo'] ?? '',
  'url'    => $r['url_afiliado'] ?? '',
  'saldo'  => polaris_saldo_extra_de('ana'),
  // Só as linhas de SAÍDA: a recarga acima grava uma ENTRADA legítima, e
  // contá-la aqui mediria o teste, não o código.
  'saidas' => count(polaris_extrato_ler(['usuario_id' => 'ana', 'tipo' => 'SAIDA'])),
]);
PHP
R1="$(php "$AREA/t1.php")"
campo() { php -r '$d=json_decode($argv[1],true); $v=$d[$argv[2]] ?? ""; echo is_bool($v)?($v?"true":"false"):$v;' "$1" "$2"; }

check "a compra é recusada"                         "false"   "$(campo "$R1" ok)"
check "e o motivo é o tipo, não o estoque"          "afiliado" "$(campo "$R1" motivo)"
check "a mensagem não fala em estoque"              "sim"     "$(php -r '$e=$argv[1]; echo stripos($e,"estoque")===false?"sim":"nao";' "$(campo "$R1" erro)")"
check "a resposta traz a URL do parceiro"           "https://parceiro.exemplo/curso?ref=macedostars" "$(campo "$R1" url)"
check "o saldo fica intacto"                        "500"     "$(campo "$R1" saldo)"
check "e nenhuma linha de saída foi gravada"        "0"       "$(campo "$R1" saidas)"

echo ""
echo "=== Nem quando alguém cadastra estoque para 'destravar' ==="
# Este é o caso perigoso: produto de afiliado COM estoque. Sem a trava por
# tipo, a reserva passaria e a carteira seria debitada por algo que o
# parceiro vai cobrar de novo.
cat > "$AREA/t2.php" <<'PHP'
<?php
require __DIR__ . '/base.php';
polaris_adicionar_saldo_extra('bruno', 500.00, 'Recarga', null, 'teste');
$antesEstoque = polaris_mart_catalogo()['curso-com-estoque']['estoque'];
$r = polaris_mart_comprar_com_saldo('bruno', 'curso-com-estoque', 1);
$depoisEstoque = polaris_mart_catalogo()['curso-com-estoque']['estoque'];
echo json_encode([
  'ok' => $r['ok'] ?? null, 'motivo' => $r['motivo'] ?? '',
  'saldo' => polaris_saldo_extra_de('bruno'),
  'estoque_antes' => $antesEstoque, 'estoque_depois' => $depoisEstoque,
]);
PHP
R2="$(php "$AREA/t2.php")"
check "mesmo com estoque, a compra é recusada"      "false"    "$(campo "$R2" ok)"
check "pelo tipo"                                   "afiliado" "$(campo "$R2" motivo)"
check "o saldo fica intacto"                        "500"      "$(campo "$R2" saldo)"
check "e o estoque nem foi tocado"                  "99"       "$(campo "$R2" estoque_depois)"

echo ""
echo "=== O produto interno continua funcionando igual ==="
# Guarda de regressão: a mudança não pode ter quebrado o caminho que já existia.
semear
cat > "$AREA/t3.php" <<'PHP'
<?php
require __DIR__ . '/base.php';
polaris_adicionar_saldo_extra('carla', 100.00, 'Recarga', null, 'teste');
$r = polaris_mart_comprar_com_saldo('carla', 'camiseta', 2);
echo json_encode([
  'ok' => $r['ok'] ?? null, 'total' => $r['total_usd'] ?? 0,
  'saldo' => polaris_saldo_extra_de('carla'),
  'estoque' => polaris_mart_catalogo()['camiseta']['estoque'],
]);
PHP
R3="$(php "$AREA/t3.php")"
check "a compra interna passa"                      "true"  "$(campo "$R3" ok)"
check "cobra 2 x US\$ 12,00"                        "24"    "$(campo "$R3" total)"
check "debita do saldo"                             "76"    "$(campo "$R3" saldo)"
check "e baixa o estoque"                           "3"     "$(campo "$R3" estoque)"

echo ""
echo "=== O catálogo entrega o que a tela precisa para decidir o botão ==="
# A tela tem de saber, sem adivinhar, se desenha "Comprar com saldo" ou
# "Ver na loja do parceiro". Isso é um campo, não uma heurística de estoque.
cat > "$AREA/t4.php" <<'PHP'
<?php
require __DIR__ . '/base.php';
$c = polaris_mart_catalogo();
echo json_encode([
  'tipo_interno'  => $c['camiseta']['tipo'] ?? 'interno',
  'tipo_afiliado' => $c['curso-ia']['tipo'] ?? '',
  'url_afiliado'  => $c['curso-ia']['url_afiliado'] ?? '',
  'afiliado_listado_sem_estoque' => isset($c['curso-ia']) ? 'sim' : 'nao',
]);
PHP
R4="$(php "$AREA/t4.php")"
check "o produto interno é 'interno'"               "interno"  "$(campo "$R4" tipo_interno)"
check "o de afiliado é 'afiliado'"                  "afiliado" "$(campo "$R4" tipo_afiliado)"
check "e traz a URL do parceiro"                    "https://parceiro.exemplo/curso?ref=macedostars" "$(campo "$R4" url_afiliado)"
check "afiliado aparece no catálogo sem estoque"    "sim"      "$(campo "$R4" afiliado_listado_sem_estoque)"

resumo "Polaris Mart com afiliados"
