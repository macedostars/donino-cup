#!/usr/bin/env bash
# Painel de Ações do Master: limpar OPcache, arquivar o log de erros e
# enviar e-mail de teste.
#
# O Diagnóstico é só leitura de propósito. Estas três ESCREVEM, então
# precisam de rede embaixo. O que mais importa aqui:
#
#  1. Só o Master passa. Admin comum e pessoa comum não.
#  2. Nada de fatal: quando o recurso não existe (OPcache desligado no
#     servidor de teste, Gmail não conectado), a resposta é JSON com erro
#     claro — nunca 500 de corpo vazio, que foi o defeito que deixou o
#     3.0 mudo por dois dias.
#  3. Com o kill switch LIGADO, as duas de manutenção continuam passando
#     e o e-mail de teste NÃO. Essa é a exceção que eu ampliei de
#     propósito: é com o sistema derrubado que você sobe um arquivo
#     corrigido e precisa limpar o cache pra ele valer. Se essa linha
#     quebrar, o Master fica sem ferramenta justamente na emergência.
#
# Uso: bash tests/painel_acoes_test.sh

source "$(dirname "${BASH_SOURCE[0]}")/lib.sh"
trap derrubar_polaris EXIT
subir_polaris 8791 || exit 1

ks_desligar() { rm -f "$SEGREDOS/kill-switch.json"; }
auditoria_tem() {
  php -r '$f=$argv[1]; $log=file_exists($f)?json_decode(file_get_contents($f),true):[];
          $achou="nao"; foreach ((array)$log as $l) {
            if (($l["acao"] ?? "") === $argv[2]) $achou="sim"; }
          echo $achou;' "$SEGREDOS/auditoria.json" "$1"
}

ACOES='master_manutencao_opcache master_manutencao_arquivar_log master_manutencao_email_teste'

echo "=== Só o Master abre estas portas ==="
for acao in $ACOES; do
  for token in TOKEN_ADMIN TOKEN_COMUM; do
    R=$(polaris_post "$token" "{\"acao\":\"$acao\"}")
    # O handler só existe atrás de $currentUserIsMasterAdmin. Sem ele, a
    # requisição escorre para o fluxo de chat e nunca devolve ok:true —
    # é isso que garantimos: não-Master nunca vê sucesso desta ação.
    check "[$token] não recebe ok:true em $acao" "" "$(echo "$R" | campo ok | grep -x true || true)"
  done
done

echo
echo "=== Arquivar o log: renomeia, não apaga ==="
printf '[2026-01-01] erro antigo de mentira\n' > "$SEGREDOS/error.log"
ANTES=$(ls "$SEGREDOS" | grep -c '^error\.log$')
check "existe um error.log antes" "1" "$ANTES"

R=$(polaris_post TOKEN_MASTER '{"acao":"master_manutencao_arquivar_log"}')
check "o Master consegue arquivar" "true" "$(echo "$R" | campo ok)"
check "e a resposta lista o que arquivou" "1" "$(echo "$R" | grep -c 'error.log-')"
check "o error.log saiu do lugar" "0" "$(ls "$SEGREDOS" | grep -c '^error\.log$')"
check "e o conteúdo continua existindo, com data no nome" "1" "$(ls "$SEGREDOS" | grep -c '^error\.log-')"
check "nada foi perdido no caminho" "1" "$(grep -c 'erro antigo de mentira' "$SEGREDOS"/error.log-* 2>/dev/null || echo 0)"
check "ficou na auditoria" "sim" "$(auditoria_tem manutencao_log_arquivado)"

echo
echo "=== Os TRÊS logs, não só o do aplicativo ==="
# Essa era a lacuna da primeira versão: o botão pegava só o error.log da
# pasta de segredos. Os avisos de runtime do PHP (define duplicado, por
# exemplo) não vão pra lá — o PHP escreve num arquivo "error_log" dentro
# da pasta de CADA script que roda. Era onde a enxurrada estava caindo.
rm -f "$SEGREDOS"/error.log-*
printf '[app] erro do aplicativo\n'        > "$SEGREDOS/error.log"
printf '[php] warning na pasta da api\n'   > "$FIXTURE/public_html/api/error_log"
printf '[php] warning na pasta do site\n'  > "$FIXTURE/public_html/error_log"

R=$(polaris_post TOKEN_MASTER '{"acao":"master_manutencao_arquivar_log"}')
check "arquiva numa tacada só" "true" "$(echo "$R" | campo ok)"
check "e foram três, não um" "3" "$(echo "$R" | php -r '$d=json_decode(stream_get_contents(STDIN),true); echo count($d["arquivados"] ?? []);')"
check "o log do aplicativo saiu" "0" "$(ls "$SEGREDOS" | grep -c '^error\.log$')"
check "o da pasta api saiu" "0" "$(ls "$FIXTURE/public_html/api" | grep -c '^error_log$')"
check "o da pasta do site saiu" "0" "$(ls "$FIXTURE/public_html" | grep -c '^error_log$')"
check "e os três conteúdos continuam no disco" "3" "$(cat "$SEGREDOS"/error.log-* "$FIXTURE/public_html/api"/error_log-* "$FIXTURE/public_html"/error_log-* 2>/dev/null | grep -c 'erro do aplicativo\|warning na pasta')"

echo
echo "=== Nada para arquivar: diz isso, sem inventar arquivo ==="
rm -f "$SEGREDOS"/error.log-* "$FIXTURE/public_html/api"/error_log-* "$FIXTURE/public_html"/error_log-*
R=$(polaris_post TOKEN_MASTER '{"acao":"master_manutencao_arquivar_log"}')
# Mudou de propósito em relação à primeira versão: "não havia o que fazer"
# não é falha. Antes isso voltava ok:false, e um botão que responde erro
# quando está tudo certo ensina a ignorar a mensagem dele.
check "responde ok:true" "true" "$(echo "$R" | campo ok)"
check "e diz que já estava limpo" "1" "$(echo "$R" | campo mensagem | grep -c 'limpos')"
check "sem arquivar nada" "0" "$(echo "$R" | php -r '$d=json_decode(stream_get_contents(STDIN),true); echo count($d["arquivados"] ?? []);')"
check "com HTTP 200, não 500" "200" "$(polaris_status TOKEN_MASTER '{"acao":"master_manutencao_arquivar_log"}')"

echo
echo "=== Log vazio não vira lixo com data no nome ==="
: > "$SEGREDOS/error.log"
R=$(polaris_post TOKEN_MASTER '{"acao":"master_manutencao_arquivar_log"}')
check "zero bytes é ignorado" "0" "$(echo "$R" | php -r '$d=json_decode(stream_get_contents(STDIN),true); echo count($d["arquivados"] ?? []);')"
check "e o arquivo vazio fica onde está" "1" "$(ls "$SEGREDOS" | grep -c '^error\.log$')"
rm -f "$SEGREDOS/error.log"

echo
echo "=== OPcache desligado no servidor de teste: diz isso, não quebra ==="
R=$(polaris_post TOKEN_MASTER '{"acao":"master_manutencao_opcache"}')
check "devolve JSON válido" "1" "$(echo "$R" | php -r 'echo json_decode(stream_get_contents(STDIN),true)===null?0:1;')"
check "sem erro fatal na resposta" "0" "$(echo "$R" | grep -ci 'Fatal error' || true)"
check "com HTTP 200" "200" "$(polaris_status TOKEN_MASTER '{"acao":"master_manutencao_opcache"}')"

echo
echo "=== E-mail de teste sem Gmail conectado: erro nomeado ==="
R=$(polaris_post TOKEN_MASTER '{"acao":"master_manutencao_email_teste"}')
check "responde ok:false" "false" "$(echo "$R" | campo ok)"
check "e diz que falta conectar o Gmail" "1" "$(echo "$R" | campo erro | grep -ci 'gmail')"
check "com HTTP 200, não 500" "200" "$(polaris_status TOKEN_MASTER '{"acao":"master_manutencao_email_teste"}')"

echo
echo "=== A saída de emergência: kill switch LIGADO ==="
polaris_post TOKEN_MASTER '{"acao":"master_kill_switch_ativar","motivo":"teste do painel de ações"}' > /dev/null
check "o kill switch está mesmo ligado" "true" "$(echo "$(polaris_post TOKEN_MASTER '{"acao":"master_kill_switch_status"}')" | campo ativo)"
check "pessoa comum é barrada com 503" "503" "$(polaris_status TOKEN_COMUM '{"acao":"historico"}')"

printf '[2026-01-01] erro durante a emergência\n' > "$SEGREDOS/error.log"
check "Master ainda limpa o cache" "200" "$(polaris_status TOKEN_MASTER '{"acao":"master_manutencao_opcache"}')"
R=$(polaris_post TOKEN_MASTER '{"acao":"master_manutencao_arquivar_log"}')
check "Master ainda arquiva o log" "true" "$(echo "$R" | campo ok)"
check "e o e-mail de teste fica de fora — 503" "503" "$(polaris_status TOKEN_MASTER '{"acao":"master_manutencao_email_teste"}')"

polaris_post TOKEN_MASTER '{"acao":"master_kill_switch_desativar"}' > /dev/null
ks_desligar
check "e o Master continua conseguindo desligar tudo" "false" "$(echo "$(polaris_post TOKEN_MASTER '{"acao":"master_kill_switch_status"}')" | campo ativo)"

resumo "Painel de Ações do Master"
