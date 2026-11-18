#!/usr/bin/env bash
# Chamadas e OpenWA — o que o raio-X do pacote v28-COMPLETO achou.
#
# O recurso de chamadas foi construído fora desta linha de trabalho e
# voltou como pacote pronto. O código estava bom; o que faltava eram as
# pontas soltas — e todas da mesma família: coisa que EXISTE de um lado
# e ninguém chama do outro.
#
#   1. SEGREDO NO PACOTE. Um LEIA-OPENWA.md com a chave da API do
#      WhatsApp em texto simples ia junto no zip. O pacote inteiro é
#      copiado pro public_html e o Apache serve .md igual serve .html:
#      bastava abrir SEU-SITE/LEIA-OPENWA.md pra ler a chave.
#   2. TOQUE ÓRFÃO. 'chamada_tocar' existia no polaris.php e ninguém
#      chamava — nem o app, nem o Node, nem a página de chamada. Quem
#      não estivesse com a tela aberta nunca sabia que foi chamado.
#   3. CAMINHO MORTO VIVO. O Node ainda tinha
#      dispararNotificacaoChamada() dependendo de um whatsappClient que
#      nunca foi conectado — respondia 'chamada_sinalizada' sem enviar.
#   4. openwa.php não declarado no montador: o pacote só fechava na mão.
#
# Uso: bash tests/chamadas_openwa_test.sh

source "$(dirname "${BASH_SOURCE[0]}")/lib.sh"
RAIZ="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
FONTE="$RAIZ/index-integrado.html"
PAGINA="$RAIZ/nest-chamadas/public/index.html"

echo "=== 1. Segredo nunca sai no pacote ==="
# 2: a definição da lista e o laço que a usa. Uma só significaria lista
# escrita e nunca consultada.
check "o montador tem a trava de segredo" "2" "$(grep -c 'PADROES_DE_SEGREDO' "$RAIZ/ferramentas/montar-pacote.js")"
check "e ela cobre a chave do OpenWA"      "1" "$(grep -c 'owa_k1_' "$RAIZ/ferramentas/montar-pacote.js")"

# Prova de fogo: planta uma chave num arquivo QUE VAI no pacote e exige
# recusa. Sem isto, a trava poderia estar escrita e não ligada.
CLONE="$(mktemp -d)"; cp -r "$RAIZ"/. "$CLONE/" 2>/dev/null
printf '\n// owa_k1_0123456789abcdef0123456789abcdef0123456789abcdef0123456789ab\n' >> "$CLONE/cookies.js"
SAIDA="$(mktemp -d)"
LOG="$(POLARIS_RAIZ="$CLONE" node "$CLONE/ferramentas/montar-pacote.js" teste "$SAIDA" 2>&1)"
check "com chave plantada, o montador RECUSA" "1" "$?"
check "e diz qual arquivo"                    "1" "$(echo "$LOG" | grep -c 'cookies.js')"
check "e manda gerar chave nova"              "1" "$(echo "$LOG" | grep -c 'GERE UMA CHAVE NOVA')"
# A mensagem NÃO pode repetir o segredo: um log de build com a chave
# dentro é o mesmo vazamento por outro caminho.
check "sem repetir a chave no erro"           "0" "$(echo "$LOG" | grep -c 'owa_k1_0123')"
rm -rf "$CLONE" "$SAIDA"

echo ""
echo "=== E o .htaccess nega o que não é pra servir ==="
for ext in md txt ts log sql; do
  check ".$ext negado" "1" "$(grep -c "md|txt|ts|log|sql" "$RAIZ/.htaccess")"
done
check "a pasta do serviço Node é bloqueada" "1" "$(grep -c 'nest-chamadas/ - \[F,L\]' "$RAIZ/.htaccess")"
check "e a chave saiu do próprio LEIA"      "0" "$(grep -c 'owa_k1_' "$RAIZ/LEIA-OPENWA.md")"
# Medido no pacote MONTADO, não grepando o nome no montador: o nome
# aparece lá no comentário que explica o caso, e grep de nome casa
# comentário — foi assim que a primeira versão deste teste passou a
# reprovar uma coisa certa.
SAIDA3="$(mktemp -d)"
node "$RAIZ/ferramentas/montar-pacote.js" teste "$SAIDA3" > /dev/null 2>&1
check "nenhum .md sai no pacote"  "0" "$(find "$SAIDA3/pacote" -name '*.md' -not -name 'LEIA-COMO-SUBIR*' | wc -l)"
check "nem o LEIA-OPENWA"         "nao" "$([ -f "$SAIDA3/pacote/LEIA-OPENWA.md" ] && echo sim || echo nao)"
check "nem a pasta do serviço Node" "nao" "$([ -d "$SAIDA3/pacote/nest-chamadas" ] && echo sim || echo nao)"
rm -rf "$SAIDA3"

echo ""
echo "=== 2. O toque está ligado ==="
check "a página de chamada pede a sala ao PHP" "1" "$(grep -c 'acao: "chamada_tocar"' "$PAGINA")"
# O ponto todo: a sala tem que vir do PHP, porque é a ela que o HMAC do
# link do WhatsApp está amarrado. Sala inventada no navegador = token
# que não bate com sala nenhuma.
check "e NÃO inventa mais a sala no caminho normal" "0" \
  "$(grep -c 'salaAtual = "polaris_" + Date.now()' "$PAGINA")"
check "usa a sala que o PHP devolveu"          "1" "$(grep -c 'salaAtual = d.sala;' "$PAGINA")"
check "e só então emite no socket"             "2" "$(grep -c 'socket.emit("chamar"' "$PAGINA")"
check "destino ausente conta se avisou"        "1" "$(grep -c 'Avisei pelo WhatsApp' "$PAGINA")"
check "e conta quando NÃO deu pra avisar"      "1" "$(grep -c 'não tem telefone salvo' "$PAGINA")"
check "o app passa a URL do PHP junto"         "1" "$(grep -c 'php=" + encodeURIComponent(POLARIS_API_URL)' "$FONTE")"

echo ""
echo "=== 3. O caminho morto do Node saiu ==="
check "dispararNotificacaoChamada não existe mais" "0" \
  "$(grep -c '^  async dispararNotificacaoChamada' "$RAIZ/nest-chamadas/src/calls.service.ts")"
check "setWhatsappClient também não"               "0" \
  "$(grep -c '^  setWhatsappClient' "$RAIZ/nest-chamadas/src/calls.service.ts")"
check "nem o endpoint que dependia dele"           "0" \
  "$(grep -c '@Post(' "$RAIZ/nest-chamadas/src/calls.controller.ts")"
# E o que NÃO podia sair junto: quem entra pelo link do WhatsApp precisa
# do validador de HMAC.
check "validarTokenChamada FICOU"                  "1" \
  "$(grep -c '^  validarTokenChamada' "$RAIZ/nest-chamadas/src/calls.service.ts")"
check "e o gateway continua usando"                "1" \
  "$(grep -c 'validarTokenChamada' "$RAIZ/nest-chamadas/src/calls.gateway.ts")"

echo ""
echo "=== 4. openwa.php fecha o pacote sozinho ==="
MONT="$RAIZ/ferramentas/montar-pacote.js"
check "declarado no montador"     "1" "$(grep -c "\['openwa.php'," "$MONT")"
check "vai pra raiz E 3.0"        "1" "$(grep -A0 "\['openwa.php'," "$MONT" | grep -c 'raiz E 3.0')"
SAIDA2="$(mktemp -d)"
node "$MONT" teste "$SAIDA2" > /dev/null 2>&1
check "o montador fecha o pacote" "0" "$?"
check "e entrega o openwa.php"    "sim" "$([ -f "$SAIDA2/pacote/api/openwa.php" ] && echo sim || echo nao)"
rm -rf "$SAIDA2"

echo ""
echo "=== 5. O que o recurso exige está documentado ==="
REF="$RAIZ/config-referencia-completo.php"
for c in POLARIS_CHAMADAS_URL OPENWA_API_URL OPENWA_API_KEY STARS_POLARIS_API_URL STARS_POLARIS_SERVICE_SENHA; do
  check "$c no config de referência" "1" "$(grep -c "$c" "$REF" | head -1)"
done
# O Diagnóstico cobra essas constantes; se ele cobra e o config não
# documenta, a pessoa vê "faltando" sem ter onde descobrir o que é.
# O polaris.php lê a constante (liberação da tela e, desde 18/11, o link do
# toque por WhatsApp). O que importa é que ele a leia pelo defined(), para o
# config de referência ser cobrado; o número de usos pode crescer.
check "e o polaris.php lê a de chamadas pelo defined()" "sim" \
  "$(grep -q "defined('POLARIS_CHAMADAS_URL')" "$RAIZ/polaris.php" && echo sim || echo nao)"

echo ""
echo "=== 6. O fonte JSX tem o que o compilado tem ==="
# O trabalho voltou como index.html compilado. Sem portar pro fonte, a
# próxima compilação apagaria tudo — em silêncio.
for t in chamadasLiberado precisaChamadas monitoramento_sincronizar admin_openwa_testar_envio; do
  fonte="$(grep -c "$t" "$FONTE")"
  comp="$(grep -c "$t" "$RAIZ/index.html")"
  check "$t está no FONTE, não só no compilado" "sim" \
    "$([ "$fonte" -gt 0 ] && [ "$comp" -gt 0 ] && echo sim || echo nao)"
done

echo ""
echo "=== 7. A tela de chamada realmente APARECE ==="
# Achado que só surgiu abrindo a página num navegador de verdade: as
# telas são escondidas por seletor de ID (#tela-diretorio { display:none })
# e mostradas por classe (.ativo { display:flex }). ID tem especificidade
# maior que classe, SEMPRE — então mostrarTela() trocava a classe certinho
# e o navegador continuava aplicando o display:none.
#
# Resultado: a página de chamada abria PRETA pra todo mundo, em qualquer
# tela. Nenhuma revisão de código pegaria: o JS estava correto.
check "a regra .ativo repete o ID (empata especificidade)" "1" \
  "$(grep -c '#tela-diretorio.ativo,' "$PAGINA")"
check "e cobre as cinco telas"                             "5" \
  "$(grep -c '^#tela-.*\.ativo' "$PAGINA")"
check "a regra solta '.ativo { display: flex; }' saiu"     "0" \
  "$(grep -c '^  \.ativo { display: flex; }' "$PAGINA")"

# ---------------------------------------------------------------------
# 6. FOTO REAL NA CHAMADA. O avatar da pessoa já existia no perfil
#    público e a tela de chamada desenhava só a inicial do nome. Quem
#    recebia uma chamada via a letra "D" num quadrado, não a Daniela.
#
#    Duas pontas tinham que fechar: o PHP passar a URL da foto na
#    listagem, e a página usar. A URL é ABSOLUTA de propósito — o Node
#    das chamadas roda em outro domínio, caminho relativo lá quebra.
#    E vem null (não string vazia) quando a pessoa não tem foto, pra
#    página conseguir distinguir "sem foto" de "foto vazia" e cair na
#    inicial.
PHP="$RAIZ/polaris.php"
check "chamada_listar_pessoas devolve avatar_url"            "1" \
  "$(grep -c "'avatar_url' => \$arquivoAvatarChamada" "$PHP")"
check "a URL é absoluta (o Node roda em outro domínio)"      "1" \
  "$(grep -c "'https://' . \$hostAvatarChamada . '/avatares/'" "$PHP")"
check "o perfil sai do laço (1 leitura, não N)"              "1" \
  "$(grep -c 'perfisChamada = polaris_ler_perfis_publicos' "$PHP")"
check "e o host também sai do laço"                          "1" \
  "$(grep -c 'hostAvatarChamada = polaris_mp_host_publico' "$PHP")"
check "a página tem o desenhador de avatar"                   "1" \
  "$(grep -c 'function conteudoAvatar' "$PAGINA")"
check "com queda pra inicial se a foto não carregar"          "1" \
  "$(grep -c 'this.parentNode.textContent=this.dataset.ini' "$PAGINA")"
# Chamadas do desenhador, sem contar a linha que o define — grep não
# sabe a diferença entre declarar e usar, e já me enganou nesta sessão.
check "usada no cartão do diretório E na tela de chamando"    "2" \
  "$(grep 'conteudoAvatar(' "$PAGINA" | grep -vc 'function conteudoAvatar')"

# ---------------------------------------------------------------------
# 8. ALTO-FALANTE MUDO EM SILÊNCIO. O botão de falar chamava
#    speechSynthesis e, em aparelho sem nenhuma voz instalada (WebView
#    do Android, navegador recém-instalado), não acontecia NADA: sem
#    som, sem erro, sem aviso. O dono relatou exatamente isso — "tem um
#    botão de alto-falante do lado das mensagens que está sem função".
#    Não estava sem função: estava falhando calado, que é pior, porque
#    o bug fica indistinguível de recurso inacabado.
check "sem speechSynthesis, o app DIZ que não tem voz"       "1" \
  "$(grep -c 'if (!window.speechSynthesis) {' "$FONTE")"
check "lista de vozes vazia também é avisada"                "1" \
  "$(grep -c 'voices.length === 0' "$FONTE")"
check "e erro de fala que não seja interrupção aparece"      "1" \
  "$(grep -c 'motivo !== \"interrupted\" && motivo !== \"canceled\"' "$FONTE")"

resumo "Chamadas e OpenWA"
