#!/usr/bin/env bash
# Núcleo de governança do polaris.php: kill switch, modo teste/produção e
# trilha de auditoria.
#
# É o freio de emergência do sistema inteiro e não tinha um teste sequer.
# Governança sem rede é pior que governança nenhuma: dá a sensação de
# controle sem a garantia.
#
# O check que mais importa está em "A saída de emergência": com o kill
# switch LIGADO, o Master Admin precisa continuar conseguindo DESLIGAR.
# Se essa exceção quebrar, o sistema tranca sozinho e ninguém destranca —
# nem pelo painel, nem pela API. Só editando arquivo no servidor.
#
# Uso: bash tests/governanca_test.sh

source "$(dirname "${BASH_SOURCE[0]}")/lib.sh"
trap derrubar_polaris EXIT
subir_polaris 8783 || exit 1

ks_desligar_no_arquivo() { rm -f "$SEGREDOS/kill-switch.json"; }
ks_ativo_no_arquivo() {
  php -r '$f=$argv[1]; $d=file_exists($f)?json_decode(file_get_contents($f),true):[];
          echo !empty($d["ativo"]) ? "sim" : "nao";' "$SEGREDOS/kill-switch.json"
}
auditoria_tem() {
  php -r '$f=$argv[1]; $log=file_exists($f)?json_decode(file_get_contents($f),true):[];
          $achou="nao"; foreach ((array)$log as $l) {
            if (($l["acao"] ?? "") === $argv[2]) $achou="sim"; }
          echo $achou;' "$SEGREDOS/auditoria.json" "$1"
}

echo "=== Kill switch desligado: operação normal ==="
ks_desligar_no_arquivo
check "estado inicial é desligado" "nao" "$(ks_ativo_no_arquivo)"
check "master consulta o status" "false" \
  "$(polaris_post 'TOKEN_MASTER' '{"acao":"master_kill_switch_status"}' | campo ativo)"
check "pessoa comum é atendida normalmente (não recebe 503)" "200" \
  "$(polaris_status 'TOKEN_COMUM' '{"acao":"rewards_resgatar","pontos":0}')"

echo ""
echo "=== Só o Master liga o freio ==="
ks_desligar_no_arquivo
polaris_post 'TOKEN_COMUM' '{"acao":"master_kill_switch_ativar","motivo":"tentativa indevida"}' > /dev/null
check "pessoa comum NÃO consegue ligar" "nao" "$(ks_ativo_no_arquivo)"
polaris_post 'TOKEN_ADMIN' '{"acao":"master_kill_switch_ativar","motivo":"tentativa indevida"}' > /dev/null
check "admin comum NÃO consegue ligar" "nao" "$(ks_ativo_no_arquivo)"

RESP="$(polaris_post 'TOKEN_MASTER' '{"acao":"master_kill_switch_ativar","motivo":"manutenção do teste"}')"
check "master liga" "true" "$(echo "$RESP" | campo ok)"
check "arquivo registra o estado ligado" "sim" "$(ks_ativo_no_arquivo)"

echo ""
echo "=== Com o freio ligado, ninguém passa ==="
check "pessoa comum -> 503" "503" "$(polaris_status 'TOKEN_COMUM' '{"acao":"rewards_resgatar","pontos":100}')"
check "admin comum -> 503" "503" "$(polaris_status 'TOKEN_ADMIN' '{"acao":"ver_auditoria"}')"
check "o próprio master -> 503 em ação comum" "503" \
  "$(polaris_status 'TOKEN_MASTER' '{"acao":"saldos_apis"}')"
check "a resposta informa o motivo" "manutenção do teste" \
  "$(polaris_post 'TOKEN_COMUM' '{"acao":"qualquer"}' | campo motivo)"

# Prova que o bloqueio é real, não só o código HTTP: uma ação de dinheiro
# não pode ter efeito nenhum enquanto o freio está ligado.
echo '{"comum":500}' > "$SEGREDOS/pontos-usuarios.json"
rm -f "$SEGREDOS/saldos-extra.json"
polaris_post 'TOKEN_COMUM' '{"acao":"rewards_resgatar","pontos":500}' > /dev/null
check "resgate bloqueado não consumiu pontos" "500" \
  "$(php -r '$f=$argv[1]; $d=json_decode(file_get_contents($f),true); echo (int)($d["comum"] ?? 0);' "$SEGREDOS/pontos-usuarios.json")"
check "resgate bloqueado não creditou saldo" "0" \
  "$(php -r '$f=$argv[1]; $d=file_exists($f)?json_decode(file_get_contents($f),true):[]; echo (float)($d["comum"] ?? 0);' "$SEGREDOS/saldos-extra.json")"

echo ""
echo "=== A saída de emergência (o check que impede o sistema de trancar sozinho) ==="
check "master AINDA consulta o status com o freio ligado" "true" \
  "$(polaris_post 'TOKEN_MASTER' '{"acao":"master_kill_switch_status"}' | campo ok)"
check "master AINDA consegue DESLIGAR" "true" \
  "$(polaris_post 'TOKEN_MASTER' '{"acao":"master_kill_switch_desativar"}' | campo ok)"
check "o freio realmente desligou" "nao" "$(ks_ativo_no_arquivo)"
check "operação volta ao normal" "200" \
  "$(polaris_status 'TOKEN_COMUM' '{"acao":"rewards_resgatar","pontos":0}')"

# Contraprova: quem NÃO é master não pode destravar, nem com o freio ligado.
polaris_post 'TOKEN_MASTER' '{"acao":"master_kill_switch_ativar","motivo":"contraprova"}' > /dev/null
polaris_post 'TOKEN_ADMIN' '{"acao":"master_kill_switch_desativar"}' > /dev/null
check "admin comum não destrava" "sim" "$(ks_ativo_no_arquivo)"
polaris_post 'TOKEN_COMUM' '{"acao":"master_kill_switch_desativar"}' > /dev/null
check "pessoa comum não destrava" "sim" "$(ks_ativo_no_arquivo)"
polaris_post 'TOKEN_MASTER' '{"acao":"master_kill_switch_desativar"}' > /dev/null

echo ""
echo "=== Modo teste / produção ==="
rm -f "$SEGREDOS/modo.json"
check "padrão é 'live' (o Polaris já está no ar)" "live" \
  "$(polaris_post 'TOKEN_MASTER' '{"acao":"master_modo_status"}' | campo modo)"
check "master troca pra 'test'" "test" \
  "$(polaris_post 'TOKEN_MASTER' '{"acao":"master_modo_definir","modo":"test"}' | campo modo)"
check "a troca persiste" "test" \
  "$(polaris_post 'TOKEN_MASTER' '{"acao":"master_modo_status"}' | campo modo)"
check "valor estranho vira 'live', não quebra" "live" \
  "$(polaris_post 'TOKEN_MASTER' '{"acao":"master_modo_definir","modo":"qualquer_coisa"}' | campo modo)"

polaris_post 'TOKEN_MASTER' '{"acao":"master_modo_definir","modo":"test"}' > /dev/null
polaris_post 'TOKEN_ADMIN' '{"acao":"master_modo_definir","modo":"live"}' > /dev/null
check "admin comum não troca o modo" "test" \
  "$(polaris_post 'TOKEN_MASTER' '{"acao":"master_modo_status"}' | campo modo)"
polaris_post 'TOKEN_COMUM' '{"acao":"master_modo_definir","modo":"live"}' > /dev/null
check "pessoa comum não troca o modo" "test" \
  "$(polaris_post 'TOKEN_MASTER' '{"acao":"master_modo_status"}' | campo modo)"

echo ""
echo "=== Trilha de auditoria: o que dá valor probatório ==="
check "ligar o freio ficou registrado" "sim" "$(auditoria_tem kill_switch_ativado)"
check "desligar o freio ficou registrado" "sim" "$(auditoria_tem kill_switch_desativado)"
check "trocar o modo ficou registrado" "sim" "$(auditoria_tem modo_alterado)"
check "o registro guarda quem fez" "chefe" \
  "$(php -r '$f=$argv[1]; $log=json_decode(file_get_contents($f),true);
             foreach ((array)$log as $l) { if (($l["acao"] ?? "") === "kill_switch_ativado") { echo $l["quem"] ?? $l["slug"] ?? ""; return; } }' \
     "$SEGREDOS/auditoria.json")"

resumo "Governança do polaris.php (kill switch, modo, auditoria)"
