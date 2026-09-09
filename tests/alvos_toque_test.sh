#!/usr/bin/env bash
# Alvo de toque: 44px é o piso, não a meta.
#
# A Apple pede 44pt, o Android 48dp. A medição em navegador, em seis
# larguras, achou 23 dos 30 controles abaixo disso — o menor com 15px de
# altura, e era o "SAIR": ação destrutiva no menor alvo do aplicativo.
# Erro de toque em botão destrutivo vira pedido de reembolso.
#
# Também trava a correção do cabeçalho. Em 360px os dois grupos do topo
# somavam mais que a largura e o da direita transbordava 3px pra fora da
# janela. Aumentar os botões para 44px, sem corrigir isso antes, PIORA o
# transbordo — por isso as duas coisas moram na mesma suíte.
#
# Uso: bash tests/alvos_toque_test.sh

source "$(dirname "${BASH_SOURCE[0]}")/lib.sh"
FONTE="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)/index-integrado.html"

echo "=== Existe uma constante única, não números soltos ==="
check "ALVO declarado"            "1" "$(grep -c '^const ALVO = 44;' "$FONTE")"
check "nenhum botão de ícone 36px" "0" "$(grep -c 'width: 36, height: 36' "$FONTE")"

echo ""
echo "=== O cabeçalho cabe em 360px ==="
TOPO=$(sed -n "$(grep -n 'polaris-topo-seguro" style=' "$FONTE" | cut -d: -f1),+3p" "$FONTE")
# O lado esquerdo precisa poder encolher: sem minWidth:0 um item de flex
# nunca fica menor que o próprio conteúdo, e é isso que empurra pra fora.
# A primeira tentativa foi deixar o lado esquerdo encolher. Cabia, e
# cortava "POLARIS" pela metade — trocar rolagem lateral por nome de marca
# picotado é piorar. Com botões de 44px o conteúdo não cabe em uma linha a
# 360px, então o cabeçalho quebra a linha.
check "cabeçalho quebra a linha"           "1" "$(echo "$TOPO" | grep -c 'flexWrap: "wrap"')"
check "grupo de ícones vai pra direita"    "1" "$(grep -c 'flexShrink: 0, marginLeft: "auto" }}' "$FONTE")"
# A marca nunca ganha reticências. Só o rótulo pode ser cortado.
check "a marca não é truncada"             "0" "$(grep -c 'polaris-titulo-premium" style={{ fontSize: 26, fontWeight: 700, overflow' "$FONTE")"
check "rótulo do topo usa reticências"     "1" "$(grep -c -e '0.28em.*textOverflow' "$FONTE")"

echo ""
echo "=== Os controles que a medição apontou por nome ==="
# SAIR e VOLTAR moram no topo da gaveta e eram 41x15.
check "SAIR/VOLTAR com alvo mínimo" "2" "$(grep -c 'letterSpacing: "0.05em", minHeight: ALVO, minWidth: ALVO' "$FONTE")"
# A porta do núcleo era 195x32.
CHAMADA=$(sed -n "$(grep -n 'onClick={() => setChamadaAberta(true)}' "$FONTE" | cut -d: -f1),+6p" "$FONTE")
check "botão da Chamada com alvo mínimo" "1" "$(echo "$CHAMADA" | grep -c 'minHeight: ALVO')"

echo ""
echo "=== Nada de altura fixa pequena em pílula ==="
# Os balões e interruptores tinham 5-6px de padding vertical e 26px de
# altura final. Agora a altura vem do minHeight, não do padding.
check "sem padding '6px 12px' em pílula" "0" "$(grep -c 'padding: "6px 12px", borderRadius: T.raio.pill' "$FONTE")"
check "sem padding '6px 11px' em pílula" "0" "$(grep -c 'padding: "6px 11px", borderRadius: T.raio.pill' "$FONTE")"
check "sem padding '5px 11px' em pílula" "0" "$(grep -c 'padding: "5px 11px", borderRadius: T.raio.pill' "$FONTE")"

resumo "Alvos de toque e cabeçalho"
