#!/usr/bin/env bash
# Os tetos de gasto, e o buraco que eles fecharam.
#
# O QUE ESTAVA ERRADO (medido em 14/09/2026)
# Existiam DOIS tetos diários por pessoa e só um morava em
# $PLANOS_DEFINICAO. O de voz era US$0,50/dia GLOBAL, pra todo mundo —
# inclusive o 'free'. Uma conta grátis podia consumir US$15/mês de voz
# premium: R$76,50 de custo pra quem paga R$0,00. Não foi decisão de
# ninguém; foi o campo não existir no plano e cair no padrão global.
#
# A REGRA JÁ EXISTIA, SÓ NÃO TINHA SIDO APLICADA AO TOTAL
# O comentário do próprio $PLANOS_DEFINICAO já fixava a faixa de 5x a 8x
# o custo típico, quando o premium caiu de 5,00 pra 2,20. Só que aquela
# conta olhou o teto de IA sozinho e ignorou a voz. Somando os dois, os
# três planos pagos estavam FORA da faixa que já tinha sido decidida.
#
# E FALTAVA O TETO DO MÊS
# Teto diário protege contra um pico, não contra trinta dias seguidos de
# uso alto. Medido: a margem de cada plano zerava com 22% a 34% do teto
# usado todo dia.
#
# Uso: bash tests/tetos_por_plano_test.sh
set -uo pipefail
source "$(dirname "${BASH_SOURCE[0]}")/lib.sh"

RAIZ="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
PHP="$RAIZ/polaris.php"
FONTE="$RAIZ/index-integrado.html"

# Lê um campo do $PLANOS_DEFINICAO rodando o PHP de verdade, em vez de
# conferir texto: grep em tabela mente quando alguém muda o espaçamento.
campo() {
  php -r '
    $c = file_get_contents($argv[1]);
    preg_match("/\\\$PLANOS_DEFINICAO = \[.*?\n\];/s", $c, $m);
    eval($m[0]);
    $v = $PLANOS_DEFINICAO[$argv[2]][$argv[3]] ?? "AUSENTE";
    echo is_bool($v) ? ($v ? "true" : "false") : $v;
  ' "$PHP" "$1" "$2"
}

echo "=== O teto de voz agora é do PLANO, não global ==="
for p in free pro plus premium; do
  V="$(campo "$p" limite_voz)"
  check "$p tem limite_voz próprio" "sim" "$([ "$V" != "AUSENTE" ] && echo sim || echo "NAO — cai no global de 0,50")"
done
# O buraco original, em número: o grátis herdava o mesmo teto de voz de
# quem paga R$ 139,90.
check "o grátis NÃO tem mais 0.50 de voz" "sim" \
  "$(php -r 'echo ($argv[1] == 0.50) ? "NAO — continua 0,50" : "sim";' "$(campo free limite_voz)")"

echo ""
echo "=== A hierarquia dos planos se mantém nos três tetos ==="
ordenado() {
  php -r '
    $v = array_slice($argv, 1);
    for ($i = 1; $i < count($v); $i++) { if ((float)$v[$i] <= (float)$v[$i-1]) { echo "quebrou em $i"; exit; } }
    echo "sim";
  ' "$@"
}
check "limite (IA) sobe de free a premium" "sim" \
  "$(ordenado "$(campo free limite)" "$(campo pro limite)" "$(campo plus limite)" "$(campo premium limite)")"
check "limite_voz sobe de free a premium"  "sim" \
  "$(ordenado "$(campo free limite_voz)" "$(campo pro limite_voz)" "$(campo plus limite_voz)" "$(campo premium limite_voz)")"
check "limite_mes sobe de free a premium"  "sim" \
  "$(ordenado "$(campo free limite_mes)" "$(campo pro limite_mes)" "$(campo plus limite_mes)" "$(campo premium limite_mes)")"

echo ""
echo "=== O teto do mês BARRA antes do diário x 30 ==="
# Se o mensal fosse maior que 30 dias cheios, ele não travaria nada — só
# existiria no papel. Esta é a conferência que impede o teto mensal de ser
# enfeite.
for p in free pro plus premium; do
  R="$(php -r '
    $dia = (float)$argv[1] + (float)$argv[2];
    $mes = (float)$argv[3];
    echo ($mes < $dia * 30) ? "sim" : sprintf("NAO (mes=%.2f, 30 dias=%.2f)", $mes, $dia * 30);
  ' "$(campo "$p" limite)" "$(campo "$p" limite_voz)" "$(campo "$p" limite_mes)")"
  check "$p: o mensal trava antes de 30 dias cheios" "sim" "$R"
done

echo ""
echo "=== E o total fica dentro da faixa de 5x a 8x já decidida ==="
# A faixa não é minha: está escrita no comentário do próprio
# $PLANOS_DEFINICAO desde que o premium caiu de 5,00 pra 2,20. O que mudou
# é que agora ela é aplicada ao TOTAL (IA + voz), não só à IA.
faixa() {
  php -r '
    $x = (float)$argv[1] / (float)$argv[2];
    printf("%.1fx%s", $x, ($x >= 5.0 && $x <= 8.0) ? "" : " FORA DA FAIXA");
  ' "$1" "$2"
}
for par in pro:2.50 plus:5.50 premium:9.00; do
  nome="${par%%:*}"; tipico="${par##*:}"
  R="$(faixa "$(campo "$nome" limite_mes)" "$tipico")"
  check "$nome dentro de 5x-8x do típico" "sim" \
    "$(case "$R" in *FORA*) echo "NAO — $R";; *) echo sim;; esac)"
done

echo ""
echo "=== A trava do mês roda de verdade, não só existe escrita ==="
check "soma o mês por prefixo de data"     "1" \
  "$(awk '/^function polaris_gasto_mes\(/,/^}/' "$PHP" | grep -c "strpos((string) \$dia, \$prefixo) !== 0")"
# O teto DIÁRIO está copiado em QUATRO portas deste arquivo: conversa,
# imagem, vídeo e voz. Quando o teto mensal nasceu, ele guardava só a
# conversa — e vídeo custa US$0,80 a US$3,20 POR GERAÇÃO, ou seja, a porta
# deixada aberta era a mais cara de todas. Esta conferência é o que impede
# isso de voltar: a trava do mês tem que estar nas quatro.
check "a trava do mês está nas 4 portas"   "4" \
  "$(grep -c 'polaris_teto_mes_estourado(\$currentUserSlug' "$PHP")"
check "e o cálculo do mês mora numa função só" "1" \
  "$(grep -c '^function polaris_gasto_mes(' "$PHP")"
# Na conversa, o mês barra antes do dia: quem estourou o mês não passa só
# porque o dia de hoje ainda está no começo. Medido DENTRO do bloco, não
# no arquivo inteiro — no arquivo inteiro a primeira ocorrência de
# "limite de uso de hoje" é do catálogo de frases da voz, e a conferência
# passava a medir a coisa errada. (Aconteceu: foi assim que este teste
# falhou pela primeira vez, com o código certo.)
check "no chat, o mês barra antes do dia"  "sim" \
  "$(awk '/Limite diário de gasto por usuário não-admin/,/Geração de imagem/' "$PHP" | php -r '
     $c = stream_get_contents(STDIN);
     $mes = strpos($c, "limite de uso deste mês");
     $dia = strpos($c, "limite de uso de hoje");
     echo ($mes !== false && $dia !== false && $mes < $dia) ? "sim" : "NAO";
   ')"
check "o saldo extra ainda salva quem tem" "2" \
  "$(awk '/Limite diário de gasto por usuário não-admin/,/Geração de imagem/' "$PHP" | grep -c 'polaris_usar_saldo_extra')"

echo ""
echo "=== O aviso de 70% existe, viaja e é desenhado ==="
# Aviso calculado e nunca mostrado é trabalho vazio. As três pontas são
# conferidas: o cálculo, o campo na resposta, e o desenho na tela.
check "o percentual é constante, não número solto" "1" \
  "$(grep -c "define('AVISO_TETO_PERCENTUAL', 0.70)" "$PHP")"
check "avisa pelo teto mais perto de estourar"     "1" \
  "$(grep -c 'pctMes >= AVISO_TETO_PERCENTUAL && \$pctMes >= \$pctDia' "$PHP")"
check "e o aviso vai como campo próprio"           "1" \
  "$(grep -c "'aviso_teto' => \$avisoTetoParaResposta" "$PHP")"
check "a tela lê o campo"                          "1" \
  "$(grep -c 'data.aviso_teto' "$FONTE")"
check "e desenha acima de onde se digita"          "1" \
  "$(grep -c '{avisoTeto && (' "$FONTE")"
check "no compilado também"                        "1" \
  "$([ "$(grep -c 'aviso_teto' "$RAIZ/index.html")" -gt 0 ] && echo 1 || echo 0)"

resumo "Tetos por plano"
