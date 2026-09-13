#!/usr/bin/env bash
# Toda constante que o código exige está descrita no config de referência.
#
# O config.php de verdade vive fora do repositório (tem as chaves). O que
# diz ao dono do sistema o que colocar lá é o config-referencia-completo.php
# — e essa lista era mantida na mão. Lista escrita na mão apodrece: na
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

FALTANDO="$(php -r '
$raiz = $argv[1];
$fontes = array_merge(glob("$raiz/*.php"), glob("$raiz/api/core/*.php"));
$todo = ""; $usadas = [];
foreach ($fontes as $f) {
    if (basename($f) === "config-referencia-completo.php") continue;
    $txt = file_get_contents($f);
    $todo .= "\n" . $txt;
    preg_match_all("/(?:defined\(.|constant\(.|polaris_conector_configurado\(.)([A-Z][A-Z0-9_]+)/", $txt, $m);
    foreach ($m[1] as $c) $usadas[$c] = true;
}
$ref = file_get_contents("$raiz/config-referencia-completo.php");
$faltam = [];
foreach (array_keys($usadas) as $c) {
    // interna: o proprio codigo define com padrao que NAO e placeholder
    if (preg_match("/if \(!defined\(.".$c.".\)\)\s*\{?\s*define\(.".$c.".,\s*(.+?)\);/", $todo, $mm)) {
        $v = $mm[1];
        if (strpos($v,"COLE_")===false && strpos($v,"SEU-")===false && strpos($v,"SEU_")===false) continue;
    }
    if (strpos($ref, $c) === false) $faltam[] = $c;
}
sort($faltam);
echo implode(" ", $faltam);
' "$RAIZ")"

echo "=== Nenhuma constante exigida fica sem descrição ==="
check "todas descritas no config de referência" "" "$FALTANDO"

echo ""
echo "=== As que o deploy de hoje precisa ==="
# Conferidas uma a uma porque são as que, faltando, quebram um recurso
# inteiro em silêncio — e é este deploy que vai ao ar.
for c in POLARIS_CHAMADAS_URL POLARIS_CHAMADAS_HMAC_SECRET OPENWA_API_URL OPENWA_API_KEY \
         STARS_POLARIS_API_URL STARS_POLARIS_SERVICE_EMAIL STARS_POLARIS_SERVICE_SENHA; do
  check "$c descrita" "sim" "$(grep -q "$c" "$RAIZ/config-referencia-completo.php" && echo sim || echo nao)"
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
check "nenhuma chave de verdade"  "0" \
  "$(grep -cE 'owa_k1_[A-Za-z0-9]{16}|APP_USR-[A-Za-z0-9_-]{16}|sk-[A-Za-z0-9]{20}' "$RAIZ/config-referencia-completo.php")"

resumo "Config documentado"
