#!/usr/bin/env bash
# Entrada no Visual Studio e no Revenue Engine pelo Stars Polaris, e a ponte
# do Bank com o Revenue Engine (revenue-bank.php). 18/11/2026.
#
# O que tem que valer:
#   - studio_ficha / revenue_ficha só respondem com link depois de configurar;
#   - a ficha é assinada com Ed25519, para o serviço certo, vale 2 minutos e
#     não carrega a ficha de acesso do app (que, do pré-cadastro, é a senha);
#   - conta infantil não entra;
#   - a ponte do Bank exige o segredo e a assinatura HMAC; o DÉBITO depende de
#     POLARIS_BANK_DINHEIRO_REAL; o ESTORNO funciona mesmo com a trava
#     desligada; repetir um débito não cobra de novo; estorno nunca passa do
#     débito.
#
# Uso: bash tests/entrada_satelites_test.sh
set -uo pipefail
source "$(dirname "${BASH_SOURCE[0]}")/lib.sh"
RAIZ="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"

subir_polaris 8941 || { echo "FALHA: fixture não subiu"; exit 1; }
trap derrubar_polaris EXIT
CFG="$SEGREDOS/config.php"
p() { rm -f "$SEGREDOS/rate-limit.json"; polaris_post "$1" "$2"; }

# conta infantil para o teste de bloqueio
php -r '$f=$argv[1]; $c=file_get_contents($f);
  $c=str_replace("\x27TOKEN_COMUM\x27  => [\x27slug\x27 => \x27comum\x27,  \x27nome\x27 => \x27Comum\x27,  \x27admin\x27 => false],",
    "\x27TOKEN_COMUM\x27  => [\x27slug\x27 => \x27comum\x27,  \x27nome\x27 => \x27Comum\x27,  \x27admin\x27 => false],\n    \x27TOKEN_FILHO\x27  => [\x27slug\x27 => \x27filho\x27,  \x27nome\x27 => \x27Filho\x27,  \x27admin\x27 => false, \x27crianca\x27 => true],", $c);
  file_put_contents($f, $c);' "$CFG"
check "a fixture tem a conta infantil" "1" "$(grep -c "TOKEN_FILHO" "$CFG")"

echo "=== Sem configuração: não entrega link nenhum ==="
check "studio_ficha sem config"  "Visual Studio não configurado."  "$(p TOKEN_COMUM '{"acao":"studio_ficha"}' | campo erro)"
check "revenue_ficha sem config" "Revenue Engine não configurado." "$(p TOKEN_COMUM '{"acao":"revenue_ficha"}' | campo erro)"

# Dois pares Ed25519 de teste, gerados agora (nada fica gravado no repositório).
read -r VS_PRIV VS_PUB RV_PRIV RV_PUB <<<"$(php -r 'foreach ([1,2] as $_) { $k = sodium_crypto_sign_keypair(); echo base64_encode(sodium_crypto_sign_secretkey($k)), " ", base64_encode(sodium_crypto_sign_publickey($k)), " "; }')"
cat >> "$CFG" <<PHP
define('VS_STUDIO_URL', 'https://studio.exemplo.test/');
define('VS_STUDIO_CHAVE_PRIVADA', '${VS_PRIV}');
define('POLARIS_REVENUE_URL', 'https://revenue.exemplo.test');
define('POLARIS_REVENUE_CHAVE_PRIVADA', '${RV_PRIV}');
PHP

# Confere uma ficha: devolve "prefixo|iss|aud|sub|validade|assinatura_ok"
conferir() {
  php -r '
    $url = $argv[1]; $pub = base64_decode($argv[2]); $pref = $argv[3];
    $i = strpos($url, "#ficha="); if ($i === false) { echo "sem-ficha"; exit; }
    $f = substr($url, $i + 7); $p = explode(".", $f);
    if (count($p) !== 3) { echo "formato"; exit; }
    $dec = function ($s) { return base64_decode(strtr($s, "-_", "+/") . str_repeat("=", (4 - strlen($s) % 4) % 4)); };
    $j = json_decode($dec($p[1]), true);
    $ok = sodium_crypto_sign_verify_detached($dec($p[2]), $p[0] . "." . $p[1], $pub) ? "assinada" : "assinatura-ruim";
    echo implode("|", [$p[0], $j["iss"] ?? "", $j["aud"] ?? "", $j["sub"] ?? "", ($j["exp"] ?? 0) - ($j["iat"] ?? 0), $ok]);
  ' "$1" "$2" "$3"
}

echo "=== Visual Studio: ficha assinada, curta, só para o Studio ==="
R="$(p TOKEN_COMUM '{"acao":"studio_ficha"}')"
URL="$(echo "$R" | campo url)"
check "responde ok"                         "true" "$(echo "$R" | campo ok)"
check "abre a rota /entrar do Studio"       "sim"  "$(case "$URL" in https://studio.exemplo.test/entrar\#ficha=*) echo sim;; *) echo nao;; esac)"
check "ficha vsf1, do Polaris, para o Studio, da pessoa, 120 s, assinada" \
  "vsf1|stars-polaris|stars-polaris-visual-studio|comum|120|assinada" "$(conferir "$URL" "$VS_PUB" vsf1)"
check "a chave do Revenue Engine NÃO valida a ficha do Studio" "assinatura-ruim" "$(conferir "$URL" "$RV_PUB" vsf1 | cut -d'|' -f6)"
check "a ficha de acesso do app não sai no link" "0" "$(printf '%s' "$URL" | grep -c 'TOKEN_COMUM')"
URL2="$(p TOKEN_COMUM '{"acao":"studio_ficha"}' | campo url)"
check "cada pedido gera uma ficha diferente (uso único)" "sim" "$([ "$URL" != "$URL2" ] && echo sim || echo nao)"

echo "=== Revenue Engine: mesma regra, outro destino ==="
URLR="$(p TOKEN_COMUM '{"acao":"revenue_ficha"}' | campo url)"
check "abre a rota /entrar do Revenue Engine" "sim" "$(case "$URLR" in https://revenue.exemplo.test/entrar\#ficha=*) echo sim;; *) echo nao;; esac)"
check "ficha rvf1, para o Revenue Engine, assinada" \
  "rvf1|stars-polaris|polaris-revenue-engine|comum|120|assinada" "$(conferir "$URLR" "$RV_PUB" rvf1)"

echo "=== Conta infantil não entra ==="
check "Studio recusa criança"  "O Visual Studio não está disponível para contas infantis."  "$(p TOKEN_FILHO '{"acao":"studio_ficha"}' | campo erro)"
check "Revenue recusa criança" "O Revenue Engine não está disponível para contas infantis." "$(p TOKEN_FILHO '{"acao":"revenue_ficha"}' | campo erro)"
check "e não recebe link"      ""     "$(p TOKEN_FILHO '{"acao":"studio_ficha"}' | campo url)"

echo "=== Chave mal configurada: erro claro, sem link ==="
sed -i "s|define('VS_STUDIO_CHAVE_PRIVADA', '${VS_PRIV}');|define('VS_STUDIO_CHAVE_PRIVADA', 'nao-e-chave');|" "$CFG"
R="$(p TOKEN_COMUM '{"acao":"studio_ficha"}')"
check "chave inválida não derruba o app"  "false" "$(echo "$R" | campo ok)"
check "e explica"                          "Visual Studio com configuração inválida. Avise o administrador." "$(echo "$R" | campo erro)"

echo ""
echo "=== Ponte do Bank (revenue-bank.php) ==="
PONTE="$BASE/api/revenue-bank.php"
echo '{"comum": 10}' > "$SEGREDOS/saldos-extra.json"
saldo() { php -r '$s=json_decode(file_get_contents($argv[1]),true); echo $s["comum"] ?? "nenhum";' "$SEGREDOS/saldos-extra.json"; }
ponte() { # $1 corpo  [$2 segredo]  -> "HTTP corpo"
  local corpo="$1" seg="${2:-$SEGREDO}" ts; ts="$(date +%s)"
  local ass; ass="$(php -r 'echo hash_hmac("sha256", $argv[1] . "." . $argv[2], $argv[3]);' "$ts" "$corpo" "$seg")"
  curl -s -w ' %{http_code}' -X POST "$PONTE" -H "X-Revenue-Ts: $ts" -H "X-Revenue-Assinatura: $ass" -d "$corpo"
}
COB="11111111-2222-3333-4444-555555555555"; REE="66666666-7777-8888-9999-000000000000"; REE2="66666666-7777-8888-9999-000000000001"
SEGREDO="curto"
check "sem segredo de 32+ caracteres: desligada (503)" "503" "$(ponte '{"acao":"consultar","pessoa":"comum","referencia":"rv:'$COB'"}' | awk '{print $NF}')"

SEGREDO="$(php -r 'echo bin2hex(random_bytes(32));')"
echo "define('POLARIS_REVENUE_SEGREDO', '${SEGREDO}');" >> "$CFG"
check "assinatura errada: 401" "401" "$(ponte '{"acao":"consultar","pessoa":"comum","referencia":"rv:'$COB'"}' "outro-segredo-qualquer-com-mais-de-32-chars" | awk '{print $NF}')"

echo "--- trava LIGADA (fixture de teste)"
R="$(ponte '{"acao":"debitar","pessoa":"comum","referencia":"rv:'$COB'","valor_usd":"2.5","descricao":"Fatura teste"}')"
check "débito aprovado"                 "aprovado" "$(echo "${R% *}" | campo estado)"
check "saiu da carteira"                "7.5"      "$(saldo)"
R="$(ponte '{"acao":"debitar","pessoa":"comum","referencia":"rv:'$COB'","valor_usd":"2.5"}')"
check "repetir o débito não cobra de novo" "true"  "$(echo "${R% *}" | campo repetido)"
check "saldo igual"                     "7.5"      "$(saldo)"
check "mesma referência com outro valor: 409" "409" "$(ponte '{"acao":"debitar","pessoa":"comum","referencia":"rv:'$COB'","valor_usd":"3"}' | awk '{print $NF}')"
R="$(ponte '{"acao":"estornar","pessoa":"comum","referencia":"rv-estorno:'$COB':'$REE'","valor_usd":"1"}')"
check "estorno parcial concluído"       "concluido" "$(echo "${R% *}" | campo estado)"
check "voltou à carteira"               "8.5"      "$(saldo)"
check "estorno acima do débito: 409"    "409"      "$(ponte '{"acao":"estornar","pessoa":"comum","referencia":"rv-estorno:'$COB':'$REE2'","valor_usd":"2"}' | awk '{print $NF}')"

echo "--- trava DESLIGADA (padrão de produção)"
sed -i "/POLARIS_BANK_DINHEIRO_REAL', true/d" "$CFG"
check "a fixture ficou sem a trava" "0" "$(grep -c "POLARIS_BANK_DINHEIRO_REAL" "$CFG")"
COB2="aaaaaaaa-2222-3333-4444-555555555555"
R="$(ponte '{"acao":"debitar","pessoa":"comum","referencia":"rv:'$COB2'","valor_usd":"1"}')"
check "débito recusado (503)"           "503"           "$(echo "$R" | awk '{print $NF}')"
check "com o motivo"                    "bank_desligado" "$(echo "${R% *}" | campo erro)"
check "nada saiu da carteira"           "8.5"           "$(saldo)"
R="$(ponte '{"acao":"estornar","pessoa":"comum","referencia":"rv-estorno:'$COB':'$REE2'","valor_usd":"1.5"}')"
check "mas o estorno de um débito antigo funciona" "concluido" "$(echo "${R% *}" | campo estado)"
check "e devolve o resto"               "10"            "$(saldo)"
R="$(ponte '{"acao":"consultar","pessoa":"comum","referencia":"rv:'$COB'"}')"
check "consulta funciona e soma os estornos" "2.5" "$(echo "${R% *}" | campo estornado_usd)"

echo ""
echo "=== No pacote e no config de referência ==="
for f in studio-ficha.php revenue-ficha.php revenue-bank.php; do
  check "$f vai no pacote" "1" "$(grep -cE "^ *\['$f', *'api/$f'" "$RAIZ/ferramentas/montar-pacote.js")"
done
for c in VS_STUDIO_URL VS_STUDIO_CHAVE_PRIVADA POLARIS_REVENUE_URL POLARIS_REVENUE_CHAVE_PRIVADA POLARIS_REVENUE_SEGREDO; do
  check "$c documentada" "sim" "$(grep -q "$c" "$RAIZ/config-referencia-completo.php" && echo sim || echo nao)"
done

echo "=== O portal entra pela ficha (cartões do Studio e do Revenue Engine, 19/11/2026) ==="
# A prova no navegador é tests/portal_entrada_ui.js (precisa de Playwright); aqui fica o que o CI enxerga.
PORTAL="$RAIZ/polaris-portal.js"
check "cartão do Studio usa studio_ficha"            "1" "$(grep -c "ficha: 'studio_ficha'" "$PORTAL")"
check "cartão do Revenue Engine usa revenue_ficha"   "1" "$(grep -c "ficha: 'revenue_ficha'" "$PORTAL")"
check "a ficha vem do backend, não da tela"          "1" "$(grep -c "pedir(x.ficha, {})" "$PORTAL")"
check "em homologação só admin entra"                "1" "$(grep -c "!!x.ficha && souAdmin()" "$PORTAL")"
check "no endereço local continua a tela local"      "1" "$(grep -c "return !portalLocal() && !!x.ficha" "$PORTAL")"
check "a aba nova não fica com o app (opener)"       "1" "$(grep -c "w.opener = null" "$PORTAL")"

resumo "Entrada no Studio e no Revenue Engine e ponte do Bank"
