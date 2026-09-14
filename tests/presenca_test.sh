#!/usr/bin/env bash
# "Quem está online agora" e o "visto por último".
#
# O painel do admin mostra, pra cada pessoa, se ela está online e — quando
# não está — quando foi vista pela última vez. Nada disso tinha teste, e
# foi por isso que a única forma de responder "quebrou?" foi abrir o
# código e conferir à mão.
#
# DECISÃO REVISTA EM 13/09/2026 — o registro antigo fica aqui de
# propósito, porque ele estava certo pelo raciocínio e errado pelo efeito.
#
# ERA: admin NÃO aparece na lista. "A lista existe pro admin acompanhar as
# PESSOAS dele, não a si mesmo. Num servidor onde só existem contas de
# admin, a lista vem vazia — e vazia não é quebrada." Este teste inclusive
# travava isso, com a frase "fixa a decisão pra ninguém 'consertar' isso
# como se fosse defeito".
#
# A trava funcionou: na revisão de hoje eu ia mudar exatamente isso
# achando que era bug, e o teste me barrou.
#
# MAS o dono do sistema reportou o efeito real: "sei que tem gente usando
# e não mostra". Medido na fixture — três pessoas usando ao mesmo tempo,
# ultima-atividade.json com as três gravadas, e a tela mostrando UMA.
# No ecossistema real quase todo o time é admin (sócio é admin; quem a
# Gestão de Admins cria é admin), então "vazia e correta" virou, na
# prática, um painel permanentemente vazio que parece quebrado.
#
# AGORA: a lista traz todo mundo, com 'admin' e 'eu' pra tela marcar quem
# é da equipe e quem é o próprio. Quem consulta é só o Master, que já vê
# todos em Gestão de Admins — esconder admin dele não protegia ninguém.
#
# Uso: bash tests/presenca_test.sh

source "$(dirname "${BASH_SOURCE[0]}")/lib.sh"
subir_polaris 8853 || { echo "FALHA: fixture não subiu"; exit 1; }
trap derrubar_polaris EXIT

campo_pessoa() {
  php -r '$d=json_decode(stream_get_contents(STDIN),true);
          foreach ($d["pessoas"] ?? [] as $p) if (($p["slug"] ?? "") === $argv[1]) {
            $v = $p[$argv[2]] ?? null;
            echo is_bool($v) ? ($v ? "true" : "false") : ($v === null ? "null" : $v); return; }
          echo "AUSENTE";' "$1" "$2"
}

echo "=== Qualquer chamada autenticada marca presença ==="
polaris_post TOKEN_COMUM '{"acao":"meu_plano"}' > /dev/null
check "o arquivo de atividade é criado" "sim" \
  "$([ -f "$SEGREDOS/ultima-atividade.json" ] && echo sim || echo nao)"
RESP="$(polaris_post TOKEN_ADMIN '{"acao":"ver_quem_esta_online"}')"
check "quem acabou de usar está online" "true" "$(echo "$RESP" | campo_pessoa comum online)"

echo ""
echo "=== Passados 5 minutos, sai do online e vira 'visto por último' ==="
php -r '$f=$argv[1]."/ultima-atividade.json"; $d=json_decode(file_get_contents($f),true);
        $d["comum"]=time()-7200; file_put_contents($f,json_encode($d));' "$SEGREDOS"
RESP2="$(polaris_post TOKEN_ADMIN '{"acao":"ver_quem_esta_online"}')"
check "não está mais online"        "false" "$(echo "$RESP2" | campo_pessoa comum online)"
TS="$(echo "$RESP2" | campo_pessoa comum ultima_atividade)"
check "mas guarda quando foi vista" "sim" \
  "$([ "$TS" != "null" ] && [ "$TS" != "AUSENTE" ] && [ "$TS" -gt 0 ] 2>/dev/null && echo sim || echo nao)"

echo ""
echo "=== Quem nunca entrou aparece, com a data em branco ==="
# Some da lista seria pior: o admin não saberia que a conta existe e nunca
# foi usada. A tela escreve "Nunca entrou" quando este campo vem nulo
# ("nunca usou" até 14/09 — o texto virou frase junto com o resto do
# estado, ver cartao_pessoa_test.sh).
rm -f "$SEGREDOS/ultima-atividade.json"
RESP3="$(polaris_post TOKEN_ADMIN '{"acao":"ver_quem_esta_online"}')"
check "continua na lista"            "false" "$(echo "$RESP3" | campo_pessoa comum online)"
check "sem data de última atividade" "null"  "$(echo "$RESP3" | campo_pessoa comum ultima_atividade)"
FONTE="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)/index-integrado.html"
check "a tela escreve 'Nunca entrou'" "1" "$(grep -c 'if (!ts) return "Nunca entrou"' "$FONTE")"

echo ""
echo "=== Quem usa o app APARECE — equipe inclusive (decisão de 13/09) ==="
RAIZ_P="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
for t in TOKEN_COMUM TOKEN_ADMIN TOKEN_MASTER; do
  polaris_post "$t" '{"acao":"meu_plano"}' > /dev/null
done
LISTA="$(polaris_post TOKEN_MASTER '{"acao":"ver_quem_esta_online"}')"
na_lista() { echo "$LISTA" | php -r '$d=json_decode(stream_get_contents(STDIN),true);
  foreach ($d["pessoas"] ?? [] as $p) if ($p["slug"]===$argv[1]) { echo empty($p[$argv[2]])?"nao":"sim"; return; } echo "AUSENTE";' "$1" "$2"; }

check "o assinante aparece online" "sim" "$(na_lista comum online)"
check "o admin TAMBÉM aparece"     "sim" "$(na_lista gestor online)"
check "e o próprio master"         "sim" "$(na_lista chefe online)"
# O filtro antigo não pode voltar sem que alguém leia o cabeçalho deste
# arquivo — é literalmente a linha que sumiu.
# Medido pelo COMPORTAMENTO, não por grep da linha antiga: o comentário
# que explica a revisão fala dela, e grep casa comentário — armadilha que
# já me pegou três vezes nesta sessão.
check "nenhum admin sumiu da lista" "3" \
  "$(echo "$LISTA" | php -r '$d=json_decode(stream_get_contents(STDIN),true); echo count($d["pessoas"] ?? []);')"

echo "  --- e a tela distingue quem é quem"
check "gestor vem marcado como equipe" "sim" "$(na_lista gestor admin)"
check "comum NÃO vem como equipe"      "nao" "$(na_lista comum admin)"
check "o master se reconhece"          "sim" "$(na_lista chefe eu)"
check "e não marca o outro como 'eu'"  "nao" "$(na_lista comum eu)"
check "a tela desenha o selo"          "1"   "$(grep -c "p.admin && !p.eu" "$RAIZ_P/index-integrado.html")"

echo ""
echo "=== Tela e backend concordam sobre quem pode ver ==="
# A tela só chamava se fosse Master; o backend aceitava admin comum.
# Divergência que não dava erro — só deixava aberto um caminho que
# ninguém usava. Agora os dois cobram Master.
# Divergência conhecida, deixada de propósito: o backend aceita admin,
# a tela só pede se for Master. Não foi apertada aqui porque mudar
# permissão no meio de um conserto de outra coisa é como o filtro que
# escondia admin nasceu.
check "admin ainda é aceito pelo backend" "3" \
  "$(polaris_post TOKEN_ADMIN '{"acao":"ver_quem_esta_online"}' | php -r '$d=json_decode(stream_get_contents(STDIN),true); echo count($d["pessoas"] ?? []);')"
# 2 ocorrências: o carregar() da presença e o de outra consulta master.
check "e a tela só pede se for master" "2" "$(grep -c "if (!souMasterAdmin) return;" "$RAIZ_P/index-integrado.html")"

echo ""
echo "=== Usuário comum não enxerga a lista ==="
check "recusado pela permissão" "false" \
  "$(polaris_post TOKEN_COMUM '{"acao":"ver_quem_esta_online"}' | campo ok)"

resumo "Quem está online e visto por último"
