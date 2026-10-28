#!/usr/bin/env bash
# Moderação da rede social: um cartão por ALVO, e remover só abre com motivo.
#
# Medido no navegador: duas pessoas denunciaram o mesmo post e a fila mostrou
# DOIS cartões idênticos, cada um com seu campo de motivo e seus botões — e
# decidir um encerra os dois no servidor. Quem modera via duplicado e não
# sabia que mexer em um mexia no outro. Agora a fila agrupa por alvo (mesmo
# tipo + mesmo id), mostra quem denunciou e por quê, e decide uma vez.
#
# E "Remover do ar" abria a confirmação destrutiva ("Não tem volta") sem motivo
# nenhum, e só depois do segundo clique avisava que faltava o motivo. Agora o
# aviso vem antes de abrir a confirmação.
#
# Uso: bash tests/moderacao_agrupar_test.sh

source "$(dirname "${BASH_SOURCE[0]}")/lib.sh"
RAIZ="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
FONTE="$RAIZ/index-integrado.html"
VIEW="$(sed -n '/^function ModeracaoSocialView/,/^}/p' "$FONTE")"

echo "=== A tela usa o agrupamento ==="
check "a função existe no arquivo"        "1" "$(grep -c '^function agruparDenuncias(' "$FONTE")"
check "a tela agrupa a lista do servidor" "1" "$(echo "$VIEW" | grep -c 'agruparDenuncias(dados.denuncias)')"
check "a tela mostra cada denúncia do grupo" "1" "$(echo "$VIEW" | grep -c 'g.denuncias.map(')"

echo ""
echo "=== Remover só abre a confirmação com motivo ==="
check "o botão chama a checagem, não abre direto" "1" "$(echo "$VIEW" | grep -c 'onClick={() => pedirRemocao(d)}')"
check "ninguém mais abre a confirmação sem checar" "1" "$(echo "$VIEW" | grep -c 'setConfirmando(d.id)')"
PEDIR="$(echo "$VIEW" | awk '/const pedirRemocao/ {f=1} f {print} f && /^  };$/ {exit}')"
check "pedirRemocao checa o motivo antes de abrir" "sim" "$(echo "$PEDIR" | awk '/motivo.length < 3/ {a=NR} /setConfirmando\(d.id\)/ {b=NR} END {print (a && b && a < b) ? "sim" : "nao"}')"
check "e diz o que falta, sem abrir nada" "1" "$(echo "$PEDIR" | grep -c 'Diga o motivo da decisão')"

echo ""
echo "=== A lógica do agrupamento, extraída do próprio arquivo ==="
SAIDA="$(FONTE="$FONTE" node - <<'JS'
const fs = require('fs');
const src = fs.readFileSync(process.env.FONTE, 'utf8');
const i = src.indexOf('function agruparDenuncias(lista) {');
const f = src.indexOf('function acoesDaDenuncia(d) {', i);
if (i < 0 || f < 0) { console.log('SEM_LOGICA'); process.exit(0); }
const { agruparDenuncias: g } = new Function(src.slice(i, f) + '\nreturn { agruparDenuncias };')();
const d = (id, tipo, alvo, quem, status = 'pendente') => ({ id, tipo_alvo: tipo, alvo_id: alvo, denunciante_slug: quem, motivo: 'm' + id, criado_em: '2026-10-28 03:0' + id + ':00', status, alvo: { existe: true } });
const j = (x) => JSON.stringify(x);
// dois denunciaram o mesmo post (mais recente primeiro: 3, 2) e um outro post (1)
const a = g([d(3, 'publicacao', 'P1', 'carla'), d(2, 'publicacao', 'P1', 'bruno'), d(1, 'publicacao', 'P2', 'carla')]);
console.log('qtd=' + a.length);
console.log('primeiro=' + j([a[0].id, a[0].denuncias.map((x) => x.denunciante_slug)]));
console.log('segundo=' + j([a[1].id, a[1].denuncias.length]));
// mesmo id de alvo, tipos diferentes: não se misturam
console.log('tipos=' + g([d(2, 'publicacao', 'X', 'a'), d(1, 'comentario', 'X', 'b')]).length);
// grupo misto: a pendente representa (é com ela que se decide)
const m = g([d(5, 'publicacao', 'P', 'a', 'analisada'), d(4, 'publicacao', 'P', 'b', 'pendente')]);
console.log('misto=' + j([m.length, m[0].id, m[0].status, m[0].denuncias.length]));
// ordem: pela denúncia mais recente de cada alvo (a lista já vem assim)
console.log('ordem=' + j(g([d(9, 'pessoa', 'z', 'a'), d(8, 'publicacao', 'P', 'a'), d(7, 'pessoa', 'z', 'b')]).map((x) => x.alvo_id)));
// cada denúncia do grupo traz o que a tela mostra
console.log('campos=' + j(Object.keys(a[0].denuncias[0]).sort()));
console.log('vazia=' + j([g([]).length, g(null).length, g(undefined).length]));
JS
)"
check "a lógica existe no arquivo"        "sim" "$(echo "$SAIDA" | grep -q SEM_LOGICA && echo nao || echo sim)"
check "3 denúncias em 2 alvos viram 2 cartões" "qtd=2" "$(echo "$SAIDA" | grep '^qtd=')"
check "o post denunciado duas vezes junta quem denunciou" 'primeiro=[3,["carla","bruno"]]' "$(echo "$SAIDA" | grep '^primeiro=')"
check "o outro post fica sozinho"         'segundo=[1,1]' "$(echo "$SAIDA" | grep '^segundo=')"
check "mesmo id de alvo em tipos diferentes não se mistura" "tipos=2" "$(echo "$SAIDA" | grep '^tipos=')"
check "grupo misto: a pendente representa" 'misto=[1,4,"pendente",2]' "$(echo "$SAIDA" | grep '^misto=')"
check "a ordem é a da denúncia mais recente de cada alvo" 'ordem=["z","P"]' "$(echo "$SAIDA" | grep '^ordem=')"
check "cada denúncia do grupo traz id, quem, motivo, hora e status" 'campos=["criado_em","denunciante_slug","id","motivo","status"]' "$(echo "$SAIDA" | grep '^campos=')"
check "lista vazia ou nula não quebra"    'vazia=[0,0,0]' "$(echo "$SAIDA" | grep '^vazia=')"

resumo "Moderação: um cartão por alvo"
