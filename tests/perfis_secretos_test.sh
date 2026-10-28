#!/usr/bin/env bash
# Gestão de Perfis Secretos — listar, ver e apagar.
#
# Esta suíte nasceu de um defeito de POSIÇÃO, não de lógica: as três ações
# moravam depois da porteira que exige 'messages' no corpo. Elas
# funcionavam só porque o frontend manda um array de mensagens junto em
# toda requisição. Chamadas de qualquer outro lugar — outro cliente, um
# script, o Core — devolviam 400 "corpo inválido" pra uma requisição
# perfeitamente válida, sem dizer o motivo.
#
# É o tipo de defeito que leitura não pega e teste pega: o código está
# certo, o lugar dele é que estava errado. Então o primeiro bloco aqui
# manda o corpo MÍNIMO de propósito, sem 'messages'. Se alguém mover essas
# ações pra baixo da porteira de novo, quebra aqui.
#
# Uso: bash tests/perfis_secretos_test.sh

source "$(dirname "${BASH_SOURCE[0]}")/lib.sh"
trap derrubar_polaris EXIT
subir_polaris 8795 || exit 1

# Perfil secreto é cifrado com a chave do config. Semear à mão daria um
# arquivo que o código não lê — então cifra com a função real, recortada
# do polaris.php pelo tokenizador.
AREA_CRIPTO="$FIXTURE/cripto.php"
php "$ROOT_DIR/tests/extrair_funcoes.php" "$AREA_CRIPTO" \
  polaris_mac_key polaris_encrypt polaris_decrypt > /dev/null || exit 1

semear_perfil() {  # slug, conteúdo
  mkdir -p "$SEGREDOS/perfis"
  # O config vem primeiro: é dele que sai POLARIS_ENCRYPTION_KEY.
  php -r 'require $argv[1]; require $argv[2]; file_put_contents($argv[3], polaris_encrypt($argv[4]));' \
    "$SEGREDOS/config.php" "$AREA_CRIPTO" "$SEGREDOS/perfis/perfil-$1.enc" "$2"
}
auditoria_tem() {
  php -r '$f=$argv[1]; $log=file_exists($f)?json_decode(file_get_contents($f),true):[];
          $achou="nao"; foreach ((array)$log as $l) { if (($l["acao"] ?? "") === $argv[2]) $achou="sim"; }
          echo $achou;' "$SEGREDOS/auditoria.json" "$1"
}

semear_perfil "sergio-henrique" "[2026-01-01 10:00] gosta de café forte"
semear_perfil "daniela"         "[2026-01-02 11:00] aniversário em março"

echo "=== Sem 'messages' no corpo: é ação administrativa, não conversa ==="
# O corpo mais curto que existe. Era exatamente ele que voltava 400.
R=$(polaris_post TOKEN_MASTER '{"acao":"listar_perfis_secretos"}')
check "listar responde JSON de verdade" "true" "$(echo "$R" | campo ok)"
check "não é o 400 de corpo inválido" "0" "$(echo "$R" | grep -c 'Corpo da requisi')"
check "com HTTP 200" "200" "$(polaris_status TOKEN_MASTER '{"acao":"listar_perfis_secretos"}')"
check "e os dois perfis aparecem" "2" "$(echo "$R" | php -r '$d=json_decode(stream_get_contents(STDIN),true); echo count($d["perfis"] ?? []);')"
check "com prévia do conteúdo decifrado" "1" "$(echo "$R" | php -r '$d=json_decode(stream_get_contents(STDIN),true);
  $n=0; foreach ($d["perfis"] ?? [] as $p) if (strpos($p["previa"] ?? "", "café forte") !== false) $n++; echo $n;')"

R=$(polaris_post TOKEN_MASTER '{"acao":"ver_perfil_secreto","slug":"daniela"}')
check "ver responde sem 'messages'" "true" "$(echo "$R" | campo ok)"
check "e devolve o conteúdo inteiro" "1" "$(echo "$R" | php -r '$d=json_decode(stream_get_contents(STDIN),true);
  echo strpos($d["conteudo"] ?? "", "aniversário em março") !== false ? 1 : 0;')"

echo
echo "=== Ver e listar também ficam na auditoria (decisão do dono, 27/10) ==="
# A prévia decifrada vai pra tela do Master, e a regra dele é que toda
# visualização fique registrada. Só 'apagar' registrava: ler o perfil de
# alguém não deixava rastro nenhum.
check "listar ficou na auditoria" "sim" "$(auditoria_tem listar_perfis_secretos)"
check "ver ficou na auditoria"    "sim" "$(auditoria_tem ver_perfil_secreto)"
check "a auditoria de 'ver' diz QUAL perfil" "1" "$(php -r '$log=json_decode(file_get_contents($argv[1]),true);
  foreach ((array)$log as $l) { if (($l["acao"] ?? "") === "ver_perfil_secreto" && strpos($l["detalhe"] ?? json_encode($l), "daniela") !== false) { echo 1; exit; } } echo 0;' "$SEGREDOS/auditoria.json")"
# Só trechos ASCII: o JSON do log escapa acento, e procurar 'café' nunca
# acharia um vazamento.
check "mas o conteúdo do perfil NÃO vai pro log" "0" "$(php -r '$f=$argv[1]; $t=file_exists($f)?file_get_contents($f):"";
  echo substr_count($t,"gosta de")+substr_count($t,"anivers");' "$SEGREDOS/auditoria.json")"

echo
echo "=== Quem não é Master não vê nada ==="
for token in TOKEN_ADMIN TOKEN_COMUM; do
  for acao in listar_perfis_secretos ver_perfil_secreto apagar_perfil_secreto; do
    R=$(polaris_post "$token" "{\"acao\":\"$acao\",\"slug\":\"daniela\"}")
    check "[$token] não recebe ok:true em $acao" "" "$(echo "$R" | campo ok | grep -x true || true)"
  done
done
check "e nenhum perfil foi apagado nisso" "2" "$(ls "$SEGREDOS/perfis" | grep -c '^perfil-')"

echo
echo "=== O slug não escapa da pasta de perfis ==="
# ver_ e apagar_ recebem o slug DIRETO do corpo. Sem saneamento, um
# "../alguma-coisa" montava caminho fora de PROFILES_DIR. É ação de
# Master, então o alcance era pequeno — mas pequeno não é nenhum.
echo 'arquivo que não é perfil' > "$SEGREDOS/perfil-intruso.enc"
for slug in '../perfil-intruso' '../../perfil-intruso' '..%2Fperfil-intruso'; do
  R=$(polaris_post TOKEN_MASTER "{\"acao\":\"ver_perfil_secreto\",\"slug\":\"$slug\"}")
  check "ver '$slug' é recusado" "false" "$(echo "$R" | campo ok)"
  R=$(polaris_post TOKEN_MASTER "{\"acao\":\"apagar_perfil_secreto\",\"slug\":\"$slug\"}")
  check "apagar '$slug' é recusado" "false" "$(echo "$R" | campo ok)"
done
check "e o arquivo de fora continua intacto" "1" "$([ -f "$SEGREDOS/perfil-intruso.enc" ] && echo 1 || echo 0)"

echo
echo "=== Apagar de verdade ==="
R=$(polaris_post TOKEN_MASTER '{"acao":"apagar_perfil_secreto","slug":"daniela"}')
check "responde ok:true" "true" "$(echo "$R" | campo ok)"
check "o arquivo sumiu" "0" "$(ls "$SEGREDOS/perfis" | grep -c '^perfil-daniela.enc$')"
check "o outro perfil ficou" "1" "$(ls "$SEGREDOS/perfis" | grep -c '^perfil-sergio-henrique.enc$')"
check "e ficou na auditoria" "sim" "$(auditoria_tem apagar_perfil_secreto)"

echo
echo "=== Perfil que não existe: recusa clara, não erro fatal ==="
R=$(polaris_post TOKEN_MASTER '{"acao":"ver_perfil_secreto","slug":"ninguem"}')
check "responde ok:false" "false" "$(echo "$R" | campo ok)"
check "dizendo que não encontrou" "1" "$(echo "$R" | campo erro | grep -c 'não encontrado')"
check "com HTTP 200, não 500" "200" "$(polaris_status TOKEN_MASTER '{"acao":"apagar_perfil_secreto","slug":"ninguem"}')"
R=$(polaris_post TOKEN_MASTER '{"acao":"ver_perfil_secreto","slug":""}')
check "slug vazio também é recusado" "false" "$(echo "$R" | campo ok)"

echo
echo "=== Pasta de perfis inexistente: lista vazia, não quebra ==="
rm -rf "$SEGREDOS/perfis"
R=$(polaris_post TOKEN_MASTER '{"acao":"listar_perfis_secretos"}')
check "responde ok:true" "true" "$(echo "$R" | campo ok)"
check "com lista vazia" "0" "$(echo "$R" | php -r '$d=json_decode(stream_get_contents(STDIN),true); echo count($d["perfis"] ?? []);')"

resumo "Gestão de Perfis Secretos"
