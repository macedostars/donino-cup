#!/usr/bin/env bash
# Toda constante que o código exige está descrita nos DOIS configs.
#
# O config.php de verdade vive fora do repositório (tem as chaves). O que
# diz ao dono do sistema o que colocar lá são dois arquivos, e por muito
# tempo esta suíte só olhava para um deles:
#
#   config-referencia-completo.php  — o checklist longo, fica no repositório
#   deploy-.../api/config.php.example — o que VAI NO PACOTE, o que ele abre
#
# Em 16/09 a conferência achou o buraco: esta suíte passava verde enquanto
# DOZE constantes lidas pelo código faltavam no exemplo que vai no pacote,
# porque nenhum teste olhava para ele. Guardar o arquivo errado é pior do
# que não guardar nenhum: dá a sensação de cobertura sem a cobertura.
#
# Agora a mesma régua vale para os dois, e o montar-pacote.js recusa fechar
# o zip se o exemplo ficar para trás.
#
# Esta lista era mantida na mão. Lista escrita na mão apodrece: na
# conferência de hoje, sete constantes que o código já consome não
# estavam descritas em lugar nenhum, entre elas a
# POLARIS_CHAMADAS_HMAC_SECRET, que precisa do MESMO valor no PHP e no
# serviço Node — sem ela, todo link de chamada por WhatsApp é recusado
# sem erro claro.
#
# É a mesma doença dos 33 guias que não subiam e do estado.php que não
# ia pra raiz. A cura é a mesma: parar de conferir na mão.
#
# O que NÃO entra na cobrança: constante que o próprio código define com
# um padrão útil (if (!defined(X)) define(X, valor_bom)). Essas são
# internas — caminhos de arquivo, limites — e poluiriam o config com
# coisa que ninguém precisa configurar.
#
# Uso: bash tests/config_documentado_test.sh

source "$(dirname "${BASH_SOURCE[0]}")/lib.sh"
RAIZ="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"

# A regra de "o que precisa estar descrito" mora num lugar só:
# ferramentas/constantes-que-faltam.php. O montar-pacote.js chama o MESMO
# arquivo. Duas cópias da mesma regra divergem no dia em que uma das duas
# esquecer um filtro — e foi exatamente isso que aconteceu quando a
# conferência do montador foi reescrita em JavaScript: sem o filtro de
# constante interna, ela recusou a montagem por 65 falsos positivos.
faltantes_de() { php "$RAIZ/ferramentas/constantes-que-faltam.php" "$RAIZ" "$1"; }

REF="$RAIZ/config-referencia-completo.php"
EXEMPLO="$RAIZ/deploy-live-location/public_html/api/config.php.example"

echo "=== Nenhuma constante exigida fica sem descrição ==="
check "todas no config de referência" "" "$(faltantes_de "$REF")"
# Este é o que vai no pacote. Se só um dos dois pudesse ser cobrado, seria
# este — é o arquivo que a pessoa abre do outro lado.
check "todas no exemplo do pacote"    "" "$(faltantes_de "$EXEMPLO")"

echo ""
echo "=== As que o deploy de hoje precisa ==="
# Conferidas uma a uma porque são as que, faltando, quebram um recurso
# inteiro em silêncio — e é este deploy que vai ao ar.
for c in POLARIS_CHAMADAS_URL POLARIS_CHAMADAS_HMAC_SECRET OPENWA_API_URL OPENWA_API_KEY \
         STARS_POLARIS_API_URL STARS_POLARIS_SERVICE_EMAIL STARS_POLARIS_SERVICE_SENHA; do
  check "$c na referência" "sim" "$(grep -q "$c" "$REF" && echo sim || echo nao)"
  check "$c no exemplo"    "sim" "$(grep -q "$c" "$EXEMPLO" && echo sim || echo nao)"
done

echo ""
echo "=== O segredo das chamadas é o mesmo dos dois lados ==="
# O PHP assina, o Node valida. Nomes iguais nos dois é o que permite ao
# dono copiar o mesmo valor sem traduzir nada.
# 3 no PHP: a leitura, a checagem de configurado e o comentário que
# explica a amarração com o Node.
check "o PHP usa esse nome"  "3" "$(grep -c 'POLARIS_CHAMADAS_HMAC_SECRET' "$RAIZ/polaris.php")"
check "o Node usa o mesmo"   "1" "$(grep -c 'POLARIS_CHAMADAS_HMAC_SECRET' "$RAIZ/nest-chamadas/src/calls.service.ts")"
check "e o config avisa disso" "1" "$(grep -c 'MESMO VALOR NOS DOIS LADOS' "$RAIZ/config-referencia-completo.php")"

echo ""
echo "=== Nenhum valor real vazou pro config de referência ==="
# Ele VAI pro repositório: é espelho documentado, não cofre.
# O exemplo é o que mais importa aqui: ele vai DENTRO do zip que sai desta
# máquina. Uma chave real nele viaja junto.
SEGREDO='owa_k1_[A-Za-z0-9]{16}|APP_USR-[A-Za-z0-9_-]{16}|sk-[A-Za-z0-9]{20}'
check "nenhuma chave na referência" "0" "$(grep -cE "$SEGREDO" "$REF")"
check "nenhuma chave no exemplo"    "0" "$(grep -cE "$SEGREDO" "$EXEMPLO")"

resumo "Config documentado"
