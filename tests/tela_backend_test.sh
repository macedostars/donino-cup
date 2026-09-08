#!/usr/bin/env bash
# Contrato entre a tela e o backend: toda ação que o frontend chama tem
# que existir do lado de cá.
#
# Esta suíte existe por causa de um erro meu, e é o tipo de erro que nada
# mais neste repositório pegava. Ao juntar as duas linhagens (raiz e 3.0)
# eu deixei cinco ações da raiz de fora — entre elas as duas do Live
# Location. O efeito não era um erro: era ausência. O painel pergunta
# 'live_location_disponivel' antes de desenhar o menu, não recebia
# resposta de handler nenhum, e o item simplesmente não aparecia. Nada
# quebrava, nada ia pro log de erro, nenhum teste falhava. A
# funcionalidade só não existia — e só foi descoberta porque uma pessoa
# olhou a tela e notou a falta.
#
# Teste estático de propósito: não sobe servidor, não precisa de token.
# A pergunta é de existência, não de comportamento — quem cobre o
# comportamento são as outras quinze suítes.
#
# Uso: bash tests/tela_backend_test.sh

source "$(dirname "${BASH_SOURCE[0]}")/lib.sh"
ROOT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
cd "$ROOT_DIR" || exit 1

FONTE="index-integrado.html"
TMP_DIR="$(mktemp -d)"
trap 'rm -rf "$TMP_DIR"' EXIT
TMP_BACK="$TMP_DIR/back.txt"; TMP_ORF="$TMP_DIR/orfas.txt"; TMP_BASE="$TMP_DIR/base.txt"
# Os pontos de entrada que atendem ação vinda da tela. Não é só o
# polaris.php: cadastro e checkout têm os seus, e o Core roteia os dele.
ATENDENTES="polaris.php cadastro.php checkout_self_service.php conectores.php"
[ -d api/core ] && ATENDENTES="$ATENDENTES $(ls api/core/*.php 2>/dev/null | tr '\n' ' ')"

echo "=== Toda ação chamada pela tela existe no backend ==="
# Só o que vai mesmo pro corpo de uma requisição. Sem o filtro por
# JSON.stringify, a extração pega também 'acao' usado como rótulo de
# estado da própria tela (setConfirmandoReclassificar({acao:"promover"}),
# por exemplo) e acusa órfã onde não há requisição nenhuma.
ACOES=$(grep 'JSON.stringify' "$FONTE" | grep -oE 'acao: "[a-z_0-9]+"' | sed 's/acao: "//;s/"//' | sort -u)
TOTAL=$(echo "$ACOES" | wc -l | tr -d ' ')
echo "  (${TOTAL} ações distintas chamadas por $FONTE)"

ORFAS=""
for acao in $ACOES; do
  if ! grep -qE "=== '${acao}'|'${acao}' *=>|\"${acao}\"" $ATENDENTES 2>/dev/null; then
    ORFAS="$ORFAS $acao"
  fi
done
check "nenhuma ação da tela ficou sem atendente" "" "$ORFAS"

echo
echo "=== As cinco que eu perdi na junção, nomeadas ==="
# Nomear cada uma em vez de confiar só na varredura acima: se um dia a
# extração por regex deixar de casar (mudou a forma de montar o corpo no
# frontend, por exemplo), a varredura passa vazia e não acusa nada. Estas
# linhas não dependem dela.
for acao in live_location_disponivel live_location_verificar_acesso \
            master_promover_admin master_rebaixar_admin master_restaurar_admin; do
  check "$acao tem handler" "1" "$(grep -c "=== '${acao}'" polaris.php)"
done
check "meu_resumo_atividade tem handler" "1" "$(grep -c "=== 'meu_resumo_atividade'" polaris.php)"

echo
echo "=== Promover admin tem efeito real, não só grava no arquivo ==="
# As duas metades vieram juntas da raiz. Sem a linha da autenticação, a
# promoção grava master_admin:true e a pessoa continua admin comum — um
# botão que responde "feito" e não faz nada.
check "a auth do admin extra lê master_admin" "1" "$(grep -c "if (!empty(\$ae\['master_admin'\])) { \$currentUser\['master_admin'\] = true; }" polaris.php)"

echo
echo "=== O Live Location é area, não porta separada ==="
check "usa a mesma polaris_usuario_tem_area dos jogos" "2" "$(grep -c 'polaris_usuario_tem_area($currentUser, POLARIS_AREA_LIVE_LOCATION)' polaris.php)"
check "a constante da área existe" "1" "$(grep -c "define('POLARIS_AREA_LIVE_LOCATION'" polaris.php)"
check "e a URL aparece no Diagnóstico de configuração" "1" "$(grep -c "POLARIS_LIVE_LOCATION_URL', 'tag'" polaris.php)"

echo
echo "=== O acesso direto manda o nome que o backend atende ==="
# A tela mandava 'criar_acesso_direto' e o backend só atende
# 'admin_criar_acesso_direto'. O botão nunca funcionou — nem aqui nem na
# instalação da raiz, onde o mesmo par está em produção até hoje. Não dava
# erro visível: a requisição escorria pro fluxo de chat e voltava 400.
# São DOIS pontos que criam acesso direto (um manda 'email', outro manda
# 'plano'). Um já usava o nome certo; o outro não — o que explica por que
# ninguém percebeu antes: dependia de qual das duas telas a pessoa abrisse.
check "os dois pontos usam admin_criar_acesso_direto" "2" "$(grep -c 'JSON.stringify({ acao: \"admin_criar_acesso_direto\"' index-integrado.html)"
check "e não sobrou o nome antigo" "0" "$(grep -c 'acao: "criar_acesso_direto"' index-integrado.html)"

echo
echo "=== O sentido inverso: backend que nenhuma tela alcança ==="
# A varredura de cima pergunta "toda ação da tela tem atendente?". Esta
# pergunta o contrário: "todo atendente tem quem o chame?". São defeitos
# diferentes e nenhum dos dois dá erro visível.
#
# Foi assim que a Central de Monitoramento ficou meses invisível: backend
# completo, 9 seções, percentual por etapa, e nenhuma tela chamando. Não
# havia erro pra ninguém notar.
#
# Backend sem tela não é bug — às vezes é ponte pra outro servidor, às
# vezes é módulo esperando interface. Por isso a lista assumida vive em
# tests/acoes-sem-tela.txt e o teste só acusa quando ela MUDA. Escrever
# backend sem tela continua permitido; em silêncio, não.
BASE="tests/acoes-sem-tela.txt"
grep -oE "acao'\] \?\? ''\) === '[a-z_0-9]+'|acaoSolicitada === '[a-z_0-9]+'" polaris.php \
  | grep -oE "'[a-z_0-9]+'$" | tr -d "'" | sort -u > "$TMP_BACK"
: > "$TMP_ORF"
while read -r a; do
  grep -q "\"$a\"" "$FONTE" || echo "$a" >> "$TMP_ORF"
done < "$TMP_BACK"
grep -vE '^#|^$' "$BASE" | sort -u > "$TMP_BASE"

NOVAS=$(comm -23 "$TMP_ORF" "$TMP_BASE" | tr '\n' ' ')
SUMIRAM=$(comm -13 "$TMP_ORF" "$TMP_BASE" | tr '\n' ' ')
check "nenhum backend novo ficou sem tela" "" "$NOVAS"
# O outro lado importa igual: quando alguém CONSTRÓI a tela que faltava,
# a linha de base tem que encolher junto — senão ela vira ficção.
check "a linha de base não tem ação já atendida" "" "$SUMIRAM"
check "a Central de Monitoramento saiu da lista" "0" "$(grep -c '^monitoramento' "$TMP_ORF")"

echo
echo "=== A Central de Monitoramento está ligada nas duas pontas ==="
check "a tela chama monitoramento_status" "1" "$(grep -c 'acao: \"monitoramento_status\"' "$FONTE")"
check "e monitoramento_marcar" "1" "$(grep -c 'acao: \"monitoramento_marcar\"' "$FONTE")"
check "o backend atende as duas" "2" "$(grep -c "acaoSolicitada === 'monitoramento_" polaris.php)"
check "tem card no menu" "1" "$(grep -c 'setVista(\"monitoramento\")' "$FONTE")"
check "e a vista renderiza o componente" "1" "$(grep -c '<MonitoramentoView' "$FONTE")"

echo
echo "=== Recompensas: as 7 ações ligadas na tela ==="
# O comportamento do backend já é coberto por rewards_dinheiro_test.sh
# (19 checks) e pelo teste de concorrência. O que faltava era só isto:
# alguém chamando. É a ligação que este bloco guarda.
for acao in rewards_saldo rewards_gerar_codigo_indicacao rewards_minhas_indicacoes \
            rewards_resgatar rewards_creditar_cashback rewards_listar_todas_indicacoes \
            rewards_marcar_indicacao_convertida; do
  check "a tela chama $acao" "sim" "$(grep -q "acao: \"$acao\"" "$FONTE" && echo sim || echo nao)"
done
check "tem card no menu" "1" "$(grep -c 'setVista(\"recompensas\")' "$FONTE")"
check "e a vista renderiza o componente" "1" "$(grep -c '<RecompensasView' "$FONTE")"
# As três de admin só aparecem pra admin — o backend recusa de qualquer
# jeito, mas mostrar botão que sempre falha é desenho ruim.
check "a parte de admin é condicionada a souAdmin" "sim" "$(grep -q 'souAdmin && (' "$FONTE" && grep -q 'SÓ ADMIN' "$FONTE" && echo sim || echo nao)"

echo
echo "=== Cobranças: 3 das 4 do Mercado Pago ==="
for acao in mp_criar_link_pagamento mp_criar_pagamento_pix mp_criar_checkout_unico mp_listar_links_pagamento; do
  check "a tela chama $acao" "sim" "$(grep -q "acao: \"$acao\"" "$FONTE" && echo sim || echo nao)"
done
check "tem card no menu, só admin" "1" "$(grep -c 'setVista(\"cobrancas\")' "$FONTE")"
check "e a vista renderiza o componente" "1" "$(grep -c '<CobrancasView' "$FONTE")"

echo
echo "--- e o cartão continua FORA, de propósito ---"
# Não é esquecimento: o backend exige um token que só o SDK da MercadoPago
# gera no navegador, pra que o número do cartão nunca passe por este
# servidor. Um campo de cartão aqui significaria mandar o número pro nosso
# PHP. Se um dia alguém adicionar, tem que ser com o SDK carregado — e
# este par de checks obriga as duas coisas a andarem juntas.
SDK_CARREGADO=$(grep -c 'sdk.mercadopago.com' "$FONTE")
TELA_CARTAO=$(grep -c 'acao: "mp_criar_pagamento_cartao"' "$FONTE")
check "sem SDK carregado, não existe tela de cartão" "ok" "$([ "$SDK_CARREGADO" -gt 0 ] || [ "$TELA_CARTAO" -eq 0 ] && echo ok || echo "tela de cartao sem SDK")"
check "e a tela explica por que ele não está lá" "1" "$(grep -c 'Cartão não está aqui, e é de propósito' "$FONTE")"

resumo "Contrato tela <-> backend"
