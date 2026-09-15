#!/usr/bin/env bash
# Recompensas: o programa existia inteiro e não pagava ninguém.
#
# A cadeia do Member-Get-Member tem cinco elos:
#
#   1. a pessoa gera o código        rewards_gerar_codigo_indicacao
#   2. alguém se cadastra com ele    cadastro.php grava em indicacoes.json
#   3. a pessoa vê a indicação       rewards_minhas_indicacoes
#   4. o admin confirma a conversão  rewards_marcar_indicacao_convertida
#   5. a pessoa resgata              rewards_resgatar -> saldo_extra
#
# Quatro dos cinco estavam prontos e testados. O elo 2 estava partido em
# um ponto só: o FORMULÁRIO de cadastro tinha nome, e-mail e senha e não
# tinha onde pôr o código — nem campo, nem leitura de URL. O cadastro.php
# sabia receber 'codigo_indicacao' desde sempre; ninguém nunca mandou.
#
# Consequência em cascata, e nada acusava: indicacoes.json nunca era
# escrito, 'rewards_minhas_indicacoes' voltava sempre vazio, e
# 'rewards_marcar_indicacao_convertida' respondia "Indicação não
# encontrada" pra qualquer tentativa. Ninguém jamais ganhou um ponto de
# indicação — com cada peça, sozinha, funcionando perfeitamente.
#
# Uso: bash tests/recompensas_test.sh

source "$(dirname "${BASH_SOURCE[0]}")/lib.sh"
RAIZ="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
PHP="$RAIZ/polaris.php"
CAD="$RAIZ/cadastro.php"
FONTE="$RAIZ/index-integrado.html"

echo "=== A economia está escrita, não subentendida ==="
check "100 pontos valem R\$ 1,00"                   "1" \
  "$(grep -c "define('REWARDS_PONTOS_POR_REAL', 100)" "$PHP")"
check "indicação convertida vale 500 pontos"        "1" \
  "$(grep -c "define('REWARDS_PONTOS_POR_INDICACAO', 500)" "$PHP")"
check "o resgate divide pela constante, não por 100 solto" "1" \
  "$(grep -c 'round(\$pontosResgatar / REWARDS_PONTOS_POR_REAL, 2)' "$PHP")"
# A variável virou $valorCreditadoUsd: agora existem DUAS grandezas, o
# real do prêmio e o dólar que entra na carteira, e um nome só pros dois
# era justamente como o defeito de moeda passou despercebido.
check "e vira saldo_extra, não dinheiro na conta"   "1" \
  "$(grep -c 'polaris_adicionar_saldo_extra(\$currentUserSlug, \$valorCreditadoUsd)' "$PHP")"

echo ""
echo "=== O elo que estava partido: o cadastro ==="
# A trava principal desta suíte. Sem ela o programa volta a existir no
# papel e não pagar ninguém.
check "o formulário lê o código da URL"             "1" \
  "$(grep -c 'function codigoIndicacaoDaUrl()' "$CAD")"
check "e MANDA o campo no cadastro"                 "1" \
  "$(grep -c 'codigo_indicacao: codigoIndicacaoDaUrl()' "$CAD")"
check "aceita ref E codigo (link viaja torto)"      "1" \
  "$(grep -c "q.get('ref') || q.get('codigo')" "$CAD")"
check "valida o formato antes de mandar"            "1" \
  "$(grep -c 'A-Z0-9]{1,12}-\[A-Z0-9]{2,8}' "$CAD")"
check "quem chega por convite vê que chegou"        "1" \
  "$(grep -c 'id="veioPorIndicacao"' "$CAD")"
check "o backend grava a indicação"                 "1" \
  "$(grep -c "'status' => 'cadastro_confirmado'" "$CAD")"

echo ""
echo "=== O que se compartilha é link, não código ==="
# Ninguém dita um código por WhatsApp. O link é que viaja.
check "a tela mostra o link pronto"                 "1" \
  "$(grep -c 'const linkConvite = window.location.origin' "$FONTE")"
# Uma cópia só: duas é como elas divergem.
check "e a URL é montada em UM lugar"               "1" \
  "$(grep -c '"/cadastro.php?ref=" + codigo' "$FONTE")"
check "o botão de copiar link não parece desligado" "0" \
  "$(grep -c 'botao(T.accent, false)' "$FONTE")"

echo ""
echo "=== Não paga duas vezes, e não paga a si mesmo ==="
check "indicação já convertida é recusada"          "1" \
  "$(grep -c 'Essa indicação já tinha sido confirmada antes' "$PHP")"
check "ninguém indica a si mesmo"                   "1" \
  "$(grep -c 'if (\$slugIndicador && \$slugIndicador !== \$slug)' "$CAD")"
check "resgate sem saldo é recusado"                "1" \
  "$(grep -c 'Saldo de pontos insuficiente' "$PHP")"
check "e cada movimento fica na auditoria"          "3" \
  "$(grep -cE "polaris_registrar_auditoria.*'rewards_" "$PHP")"

echo ""
echo "=== Crédito é sempre de admin, nunca automático ==="
# Decisão registrada no polaris.php: cashback automático depende do Store
# ter carrinho de verdade, que não tem. Não é esquecimento.
check "cashback exige admin"                        "1" \
  "$(grep -c 'Só o admin credita cashback' "$PHP")"
check "confirmar indicação exige admin"             "1" \
  "$(grep -c 'Só o admin confirma indicação' "$PHP")"
check "o porquê de ser manual está escrito"         "1" \
  "$(grep -c 'Cashback automático em compra real ainda depende do' "$PHP")"

resumo "Recompensas"
