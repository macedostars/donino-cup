#!/usr/bin/env bash
# O nome do dono fica no CÓDIGO, nunca no texto que o usuário lê.
#
# POR QUE ISTO É UM TESTE E NÃO UMA DECISÃO DE UMA VEZ SÓ
# Em 15/09 havia 13 frases visíveis ao usuário nomeando o dono: mensagens
# de limite ("fala com o Sérgio pra recarregar"), o item de menu "Falar com
# o admin", o resumo de um guia. Todas trocadas pelo PAPEL — "o admin" —
# porque quem usa o produto não precisa saber o nome de quem o construiu,
# e porque o dia em que outra pessoa atender o suporte, o texto continua
# certo sem ninguém lembrar de mexer nele.
#
# Frase nova nasce a qualquer momento. Sem esta conferência, a décima
# quarta entra sem ninguém ver.
#
# O QUE ESTE TESTE NÃO PROÍBE
# 1. Comentário de código. A autoria mora lá de propósito — é a prova de
#    quem construiu, e o usuário nunca lê comentário.
# 2. O prompt de sistema. Lá o nome não é enfeite: ele é o que separa o
#    Master Admin de um admin comum e de um assinante. Tirar de lá muda
#    controle de acesso, não texto — e por isso é conferido por outra
#    régua, não por esta.
#
# Uso: bash tests/nome_do_dono_test.sh
set -uo pipefail
source "$(dirname "${BASH_SOURCE[0]}")/lib.sh"

RAIZ="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
NOME='Sérgio'

echo "=== Nenhuma frase que o usuário lê nomeia o dono ==="

# As mensagens de erro/limite do backend: o que vai dentro de 'reply' e
# 'erro' é lido por quem está do outro lado da tela.
check "nenhuma mensagem de 'reply' com o nome" "0" \
  "$(grep -c "'reply' => '[^']*${NOME}" "$RAIZ/polaris.php")"
check "nenhuma mensagem de 'erro' com o nome"  "0" \
  "$(grep -c "'erro' => '[^']*${NOME}" "$RAIZ/polaris.php")"
# A forma que mais apareceu, em todas as suas variações de preposição.
# Comentário é descartado ANTES de contar. A primeira versão deste teste
# não descartava, e a única falha que ele achou foi o comentário de autoria
# que eu tinha acabado de escrever — que cita a frase velha justamente pra
# explicar a troca. Medidor que acusa a própria explicação não mede nada.
sem_comentario() { grep -vE '^[[:space:]]*(//|\*|/\*)' "$1"; }
check "nenhum 'fala com o <nome>'"             "0" \
  "$(sem_comentario "$RAIZ/polaris.php" | grep -ciE "(com|pro|para) o ${NOME}")"

# A tela. Aqui a busca é mais larga de propósito: no JSX quase todo texto
# solto é texto visível.
echo ""
echo "=== E na tela também não ==="
check "nenhum 'com/pro/para o <nome>' no JSX" "0" \
  "$(grep -ciE "(com|pro|para) o ${NOME}" "$RAIZ/index-integrado.html")"
check "nem no compilado"                      "0" \
  "$(grep -ciE "(com|pro|para) o ${NOME}" "$RAIZ/index.html")"
# O catálogo de guias vira texto de tela pelo config do servidor.
check "nem no catálogo de guias"              "0" \
  "$(grep -ciE "(com|pro|para) o ${NOME}" "$RAIZ/POLARIS_GUIAS-para-o-config.php")"

echo ""
echo "=== Mas a autoria continua registrada no código ==="
# O contrário também é defeito: se alguém "limpar" o nome de todo lugar,
# a prova de autoria some junto. Ela tem que estar lá.
check "o cabeçalho do polaris.php credita o autor" "1" \
  "$(grep -c "^// Autoria: ${NOME} Henrique Macedo" "$RAIZ/polaris.php")"
check "e diz por que mora só no código"            "1" \
  "$(grep -c "nenhuma frase que o usuário lê nomeia o autor" "$RAIZ/polaris.php")"

echo ""
echo "=== O papel substituiu a pessoa, não sumiu ==="
# Trocar o nome por nada deixaria "fala com pra recarregar". A troca certa
# preserva a frase inteira — o usuário tem que continuar sabendo A QUEM
# recorrer.
# ESTA CONFERÊNCIA MUDOU DE ALVO EM 15/09, E O MOTIVO IMPORTA.
#
# Ela exigia que as cinco mensagens de limite mandassem "falar com o
# admin pra recarregar". Isso estava certo enquanto recarregar dependia
# mesmo de outra pessoa. Quando a compra de saldo extra entrou, passou a
# existir um caminho de dois toques na própria tela — e mandar a pessoa
# esperar por alguém virou instrução errada.
#
# O que este teste protege continua sendo o mesmo: que a troca do nome
# pelo papel não tenha apagado a saída. Antes a saída era "procure o
# admin"; agora é "recarregue aqui". O que não pode acontecer é a frase
# ficar sem saída nenhuma.
check "as mensagens de limite apontam uma saída" "5" \
  "$(grep -c 'recarregar agora em Saldo → Meu plano\|recarrega agora em Saldo → Meu plano' "$RAIZ/polaris.php")"
check "e nenhuma manda mais esperar pelo admin" "0" \
  "$(grep -c 'admin pra recarregar' "$RAIZ/polaris.php")"
check "e as de recurso bloqueado também"                "4" \
  "$(grep -c 'Fala com o admin se precisar desse recurso' "$RAIZ/polaris.php")"
check "o item de menu fala do papel"                    "1" \
  "$(grep -c 'mensagem direto pro admin' "$RAIZ/index-integrado.html")"

resumo "Nome do dono"
