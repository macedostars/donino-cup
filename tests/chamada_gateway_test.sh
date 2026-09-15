#!/usr/bin/env bash
# O gateway de chamadas, e o defeito que o TypeScript aprovou.
#
# O QUE ACONTECEU (15/09/2026)
# A chamada de vídeo nunca tinha sido rodada ponta a ponta. Na primeira
# execução com dois navegadores reais, o toque não chegava: quem ligava
# ficava em "chamando…" para sempre e o outro lado não via nada.
#
# A causa: @WebSocketGateway({ namespace: '/chamadas' }) faz o Nest
# injetar um Namespace em @WebSocketServer(), não um Server. E no
# socket.io v4 isso muda o significado de .sockets:
#
#   Server.sockets     -> o Namespace padrão  (logo .sockets.sockets = Map)
#   Namespace.sockets  -> JÁ é o Map          (logo .sockets.sockets = undefined)
#
# O código chamava this.server.sockets.sockets.get(...) em três lugares.
# Em produção isso estoura TypeError, o Nest engole no WsExceptionsHandler,
# e o evento simplesmente não sai — sem erro na tela, sem log no cliente.
#
# POR QUE ISTO É UM TESTE E NÃO SÓ UM CONSERTO
# O campo estava DECLARADO como Server. O TypeScript aprovava, porque o
# tipo dizia uma coisa e o tempo de execução entregava outra. Compilava
# limpo, passava em revisão, e não funcionava. O conserto troca o tipo
# pelo verdadeiro — e é isso que esta suíte protege, porque é o tipo, não
# a linha de acesso, que impede o defeito de renascer.
#
# Uso: bash tests/chamada_gateway_test.sh
set -uo pipefail
source "$(dirname "${BASH_SOURCE[0]}")/lib.sh"

RAIZ="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
GW="$RAIZ/nest-chamadas/src/calls.gateway.ts"

echo "=== O tipo diz a verdade sobre o que o Nest injeta ==="
# Comentário é descartado ANTES de contar, em todo este arquivo. A
# primeira versão não descartava, e a única falha que ela achou foi o
# comentário que EXPLICA o defeito — ele cita `.sockets.sockets` de
# propósito. Segunda vez nesta sessão que um medidor acusa a própria
# explicação; virou hábito descartar comentário na origem.
sem_comentario() { grep -vE "^[[:space:]]*(//|\*|/\*)" "$1"; }
LIMPO="$(sem_comentario "$GW")"
check "o gateway declara namespace próprio" "1" \
  "$(printf '%s' "$LIMPO" | grep -cF "namespace: '/chamadas'")"
# Esta é a conferência que importa. Com Namespace declarado,
# '.sockets.sockets' vira erro de compilação — o compilador volta a ser
# uma defesa em vez de um carimbo.
check "e o servidor é tipado como Namespace" "1" \
  "$(grep -c '^  server: Namespace;' "$GW")"
check "não como Server, que era a mentira"   "0" \
  "$(grep -c '^  server: Server;' "$GW")"
check "Namespace está importado"             "1" \
  "$(grep -cE "^import \{.*Namespace.*\} from 'socket.io';" "$GW")"

echo ""
echo "=== E nenhum acesso com um nível a mais ==="
check "nenhum '.sockets.sockets'"            "0" \
  "$(printf '%s' "$LIMPO" | grep -c 'this.server.sockets.sockets')"
# Os três lugares que tinham o erro: reentrada por link de toque, o
# 'chamar' e o 'aceitar'. Os três têm que estar na forma certa.
check "os três acessos usam um nível só"     "3" \
  "$(printf '%s' "$LIMPO" | grep -c 'this.server.sockets.get(')"

echo ""
echo "=== A prova ponta a ponta continua no repositório ==="
# Prova que não dá pra repetir é anedota. O roteiro, o stub e o bootstrap
# ficam versionados junto do serviço.
P="$RAIZ/nest-chamadas/prova"
check "o roteiro dos dois navegadores existe" "sim" "$([ -f "$P/chamada-e2e.js" ] && echo sim || echo NAO)"
check "o stub do polaris.php existe"          "sim" "$([ -f "$P/stub-polaris.php" ] && echo sim || echo NAO)"
check "o bootstrap de prova existe"           "sim" "$([ -f "$P/main-de-prova.ts" ] && echo sim || echo NAO)"
check "e o LEIA explica como rodar"           "sim" "$([ -f "$P/LEIA.md" ] && echo sim || echo NAO)"
# A prova mede getStats(), não "apareceu vídeo": um <video> preto também
# apareceria. O que distingue é byte crescendo.
# Duas: a leitura dentro de getStats e a comparação entre as duas
# medições. Contei uma de cabeça. Terceira contagem que erro por
# estimativa nesta sessão — o teste corrige, que é o trabalho dele.
check "a prova mede bytes de vídeo"           "2" \
  "$(grep -c 'bytesVideoRecebidos' "$P/chamada-e2e.js")"
check "e confere que eles CRESCEM"            "2" \
  "$(grep -c 'bytesCresceram' "$P/chamada-e2e.js")"
check "e lê o pixel do vídeo remoto"          "1" \
  "$(grep -c 'coresDistintas' "$P/chamada-e2e.js")"

echo ""
echo "=== O que a prova declara NÃO cobrir ==="
# Prova que não diz onde termina vira promessa falsa. Estes três limites
# estão escritos no LEIA de propósito.
check "diz que rede real não foi exercitada"  "1" \
  "$(grep -c 'STUN/TURN' "$P/LEIA.md")"
check "diz que o toque por WhatsApp é stub"   "1" \
  "$(grep -c 'O canal OpenWA foi respondido pelo stub' "$P/LEIA.md")"
check "e que o áudio não foi contado"         "1" \
  "$(grep -c 'não foi contado' "$P/LEIA.md")"

echo ""
echo "=== O defeito que continua aberto está registrado ==="
# Achado na mesma execução e NÃO corrigido: o controller devolve a lista
# do PHP sem consultar quem está conectado, então a tela diz "Offline"
# para todo mundo, sempre. Não trava a chamada — é indicador mentindo.
check "o LEIA registra o 'Offline' de todos" "1" \
  "$(grep -c 'Offline. para todo mundo, sempre' "$P/LEIA.md")"
check "e diz onde o conserto moraria"        "1" \
  "$(grep -c 'CallsService' "$P/LEIA.md")"
# Enquanto não for consertado, o controller segue sem consultar presença.
# Se alguém consertar, esta linha falha — e aí é só atualizar o LEIA.
check "o controller ainda não consulta presença" "0" \
  "$(grep -c 'presentes' "$RAIZ/nest-chamadas/src/calls.controller.ts")"

resumo "Gateway de chamadas"
