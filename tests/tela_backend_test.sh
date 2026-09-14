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
echo "=== O acesso direto: uma implementação, dois lugares ==="
# HISTÓRIA. A tela mandava 'criar_acesso_direto' e o backend só atende
# 'admin_criar_acesso_direto'. O botão nunca funcionou, sem erro visível:
# a requisição escorria pro fluxo de chat e voltava 400. Dependia de qual
# das DUAS telas a pessoa abrisse — uma já usava o nome certo.
#
# Corrigido o nome, sobrou o problema de fundo: eram dois formulários
# para a mesma coisa, cada um com METADE dos campos, e o backend cobrindo
# a metade que faltava com um padrão calado.
#   tela dedicada      nome + email  -> plano virava 'pro' sozinho
#   atalho do painel   nome + plano  -> email virava nao-informado@...
# Quem usava a primeira dava um plano pago sem escolher; quem usava a
# segunda criava alguém impossível de contatar.
#
# ESTA TRAVA MUDOU DE LADO. Ela exigia DOIS pontos chamando a ação, o que
# registrava a duplicata como se fosse o certo. Agora exige UM: um
# formulário, com os três campos, usado em dois lugares.
check "só UM ponto chama a ação"                    "1" \
  "$(grep -c 'JSON.stringify({ acao: \"admin_criar_acesso_direto\"' index-integrado.html)"
check "e ele manda os TRÊS campos"                  "1" \
  "$(grep -c 'acao: \"admin_criar_acesso_direto\", nome, email, plano' index-integrado.html)"
check "o formulário existe uma vez"                 "1" \
  "$(grep -c 'function FormularioAcessoDireto' index-integrado.html)"
check "e é usado nos dois lugares"                  "2" \
  "$(grep -c '<FormularioAcessoDireto' index-integrado.html)"
# Estado de código removido que fica pra trás é a próxima pessoa achando
# que ainda serve pra alguma coisa.
check "nenhum estado órfão do formulário antigo"    "0" \
  "$(grep -c 'const \[nomeAcessoDireto\|const \[planoAcessoDireto\|const \[tokenGeradoDireto' index-integrado.html)"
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
# Esta linha fixava o número 3. Bastou o mapa isométrico nascer com duas
# ações novas pra ela acusar falha num acerto — de novo a conta medindo
# o passado em vez da regra. A regra é: toda ação de monitoramento que o
# backend atende tem que ser chamada por alguma tela. Foi exatamente por
# faltar isso que a Central inteira passou meses pronta e sem porta.
MONIT_ORFA=""
for A in $(grep -oE "acaoSolicitada === 'monitoramento_[a-z_]+'" polaris.php | sed "s/.*'\(.*\)'/\1/" | sort -u); do
  grep -q "acao: \"$A\"" "$FONTE" || MONIT_ORFA="$MONIT_ORFA $A"
done
check "toda ação de monitoramento tem tela" "" "$(echo $MONIT_ORFA)"
check "e são mais que as três do começo" "sim" \
  "$([ "$(grep -c "acaoSolicitada === 'monitoramento_" polaris.php)" -ge 5 ] && echo sim || echo nao)"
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
echo "--- e o cartão, agora que existe, existe do jeito seguro ---"
# O desenho inteiro do cartão depende de UMA propriedade: o número nunca
# chega ao nosso PHP. Quem desenha os campos é a MercadoPago, dentro de
# iframes dela, e o que volta é um token de uso único. Estes checks
# guardam isso — se alguém "simplificar" um dia fazendo um input de
# número de cartão, quebra aqui antes de ir pro ar.
check "a tela chama mp_criar_pagamento_cartao" "sim" "$(grep -q 'acao: \"mp_criar_pagamento_cartao\"' "$FONTE" && echo sim || echo nao)"
check "e o SDK da MercadoPago é carregado" "sim" "$(grep -q 'sdk.mercadopago.com/js/v2' "$FONTE" && echo sim || echo nao)"
check "via Card Payment Brick, não formulário nosso" "sim" "$(grep -q "bricks().create(\"cardPayment\"" "$FONTE" && echo sim || echo nao)"

# A linha que importa mais que todas as outras desta suíte.
CAMPOS_PROIBIDOS=$(grep -oiE 'numero_cartao|card_number|cardNumber|security_code|codigo_seguranca|"cvv"' "$FONTE" | sort -u | tr '\n' ' ')
check "nenhum campo de cartão cru sai da tela" "" "$CAMPOS_PROIBIDOS"

# Carregar 200KB de terceiro em toda visita, pra um formulário que só o
# admin usa, é desperdício — e o script fica no ar sem necessidade.
check "o SDK entra sob demanda, não no <head>" "0" "$(grep -c '<script[^>]*sdk.mercadopago.com' "$FONTE")"
check "e é injetado por código" "sim" "$(grep -q 'createElement(\"script\")' "$FONTE" && echo sim || echo nao)"

# Sem unmount, trocar de aba e voltar empilha um Brick sobre o outro: dois
# botões de pagar, e o de cima cobrando com o valor velho.
check "o Brick é desmontado ao sair" "sim" "$(grep -q 'controller.current.unmount' "$FONTE" && echo sim || echo nao)"

# A chave pública vem do servidor, não escrita no código: é da conta, não
# do projeto, e muda entre teste e produção.
check "a chave pública vem do servidor" "sim" "$(grep -q 'acao: \"mp_chave_publica\"' "$FONTE" && echo sim || echo nao)"
check "o backend serve a chave pública" "1" "$(grep -c "=== 'mp_chave_publica'" polaris.php)"
check "só pra admin" "1" "$(grep -c "mp_chave_publica. => .admin" polaris.php)"
check "e o Diagnóstico cobra a constante" "1" "$(grep -c "MERCADOPAGO_PUBLIC_KEY., .tag" polaris.php)"
check "o config de referência documenta ela" "1" "$(grep -c "define(.MERCADOPAGO_PUBLIC_KEY." config-referencia-completo.php)"

# O ACCESS_TOKEN cobra de verdade. Ele NUNCA pode chegar ao navegador —
# é o erro caro deste módulo, e o único que não dá pra desfazer depois.
check "o ACCESS_TOKEN nunca é servido pra tela" "0" "$(grep -c 'MERCADOPAGO_ACCESS_TOKEN' "$FONTE")"
check "nem aparece em resposta de ação nenhuma" "0" "$(grep -c "access_token. => MERCADOPAGO_ACCESS_TOKEN" polaris.php)"

echo
echo "=== O mapa é opcional, e desligado não quebra a tela ==="
# A chave do Google Maps estava fixa dentro do fonte. Saiu. Agora vem do
# servidor, e a ausência dela é um estado VÁLIDO — não um defeito.
#
# Isso importa mais do que parece: a tela de Localização só tinha o mapa.
# Tirar a chave sem alternativa deixaria ela em branco, e "não
# configurado" pareceria "não tem ninguém aqui".
check "a chave real saiu do fonte" "0" "$(grep -c 'AIzaSy' "$FONTE")"
check "e do arquivo compilado também" "0" "$(grep -c 'AIzaSy' index.html)"
check "a tela pede a chave ao servidor" "sim" "$(grep -q 'acao: \"maps_chave_publica\"' "$FONTE" && echo sim || echo nao)"
check "o backend serve a chave" "1" "$(grep -c "=== .maps_chave_publica." polaris.php)"
check "só pra admin" "1" "$(grep -c "maps_chave_publica. => .admin" polaris.php)"
check "e o Diagnóstico cobra a constante" "1" "$(grep -c "GOOGLE_MAPS_API_KEY., .tag" polaris.php)"
check "o config de referência documenta ela" "1" "$(grep -c "define(.GOOGLE_MAPS_API_KEY." config-referencia-completo.php)"

echo
echo "--- e a alternativa sem chave existe de verdade ---"
# O link do Google Maps comum (google.com/maps?q=lat,lng) abre no app da
# pessoa sem consumir cota nem exigir chave. É o que faz a lista valer.
check "a lista de fallback existe" "sim" "$(grep -q 'google.com/maps?q=' "$FONTE" && echo sim || echo nao)"
check "e diz por que o mapa está desligado" "sim" "$(grep -q 'O mapa está desligado' "$FONTE" && echo sim || echo nao)"

resumo "Contrato tela <-> backend"
