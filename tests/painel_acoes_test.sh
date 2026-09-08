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
echo "=== Limpar arquivados: ENSAIO não apaga nada ==="
# Arquivar nunca apaga — o efeito colateral é que os error.log-2026-...
# se acumulam pra sempre, e disco em hospedagem compartilhada tem cota.
# A limpeza é o par que faltava. Ensaio primeiro: sem 'confirmar' no
# corpo, o servidor conta e lista, e não toca em arquivo nenhum.
rm -f "$SEGREDOS"/error.log-* "$FIXTURE/public_html/api"/error_log-*
VELHO=$(date -d '90 days ago' +%Y-%m-%d-%H%M%S)
MEIO=$(date  -d '40 days ago' +%Y-%m-%d-%H%M%S)
NOVO=$(date  -d '2 days ago'  +%Y-%m-%d-%H%M%S)
printf 'log de 90 dias\n'  > "$SEGREDOS/error.log-$VELHO"
printf 'log de 40 dias\n'  > "$SEGREDOS/error.log-$MEIO"
printf 'log de 2 dias\n'   > "$SEGREDOS/error.log-$NOVO"
printf 'log da api\n'      > "$FIXTURE/public_html/api/error_log-$VELHO"
# Dois que NÃO podem ser tocados: o glob é frouxo, o filtro de data é que
# tem que segurar. Se algum dia alguém trocar o preg_match por um glob
# simples, estas duas linhas acusam.
printf 'não é data\n'      > "$SEGREDOS/error.log-backup-do-sergio"
printf 'log em uso agora\n' > "$SEGREDOS/error.log"

R=$(polaris_post TOKEN_MASTER '{"acao":"master_manutencao_limpar_arquivados","dias":30}')
check "o ensaio responde ok" "true" "$(echo "$R" | campo ok)"
check "e se identifica como ensaio" "true" "$(echo "$R" | campo ensaio)"
check "achou os 3 que passaram de 30 dias" "3" "$(echo "$R" | campo total)"
check "e diz que nada foi apagado ainda" "1" "$(echo "$R" | campo mensagem | grep -c 'Nada foi apagado')"
check "NENHUM arquivo saiu do disco" "6" "$(ls "$SEGREDOS" "$FIXTURE/public_html/api" | grep -c 'error.log\|error_log')"

echo
echo "=== O que NÃO tem data no nome nunca entra na lista ==="
check "o backup do Sérgio ficou de fora" "0" "$(echo "$R" | grep -c 'backup-do-sergio')"
check "e o log em uso também" "0" "$(echo "$R" | php -r '$d=json_decode(stream_get_contents(STDIN),true);
  $n=0; foreach ($d["candidatos"] ?? [] as $c) if ($c["arquivo"] === "error.log") $n++; echo $n;')"
check "o de 2 dias não entrou" "0" "$(echo "$R" | grep -c "$NOVO")"

echo
echo "=== O prazo tem piso: 1 dia vira 7, não apaga o de ontem ==="
R=$(polaris_post TOKEN_MASTER '{"acao":"master_manutencao_limpar_arquivados","dias":1}')
check "o servidor corrige pra 7" "7" "$(echo "$R" | campo dias)"
check "e o de 2 dias continua fora" "0" "$(echo "$R" | grep -c "$NOVO")"

echo
echo "=== Com 'confirmar': apaga o que passou, preserva o resto ==="
R=$(polaris_post TOKEN_MASTER '{"acao":"master_manutencao_limpar_arquivados","dias":30,"confirmar":true}')
check "responde ok:true" "true" "$(echo "$R" | campo ok)"
check "apagou os 3" "3" "$(echo "$R" | campo apagados)"
check "o de 90 dias sumiu" "0" "$(ls "$SEGREDOS" | grep -c -- "-$VELHO$")"
check "o de 40 dias sumiu" "0" "$(ls "$SEGREDOS" | grep -c -- "-$MEIO$")"
check "o da pasta api sumiu" "0" "$(ls "$FIXTURE/public_html/api" | grep -c -- "-$VELHO$")"
check "o de 2 dias FICOU" "1" "$(ls "$SEGREDOS" | grep -c -- "-$NOVO$")"
check "o backup sem data FICOU" "1" "$(ls "$SEGREDOS" | grep -c 'error.log-backup-do-sergio')"
check "e o log em uso FICOU" "1" "$(ls "$SEGREDOS" | grep -c '^error\.log$')"
check "ficou na auditoria" "sim" "$(auditoria_tem manutencao_arquivados_limpos)"

echo
echo "=== Rodar de novo: não sobrou nada, e isso não é erro ==="
R=$(polaris_post TOKEN_MASTER '{"acao":"master_manutencao_limpar_arquivados","dias":30}')
check "responde ok:true" "true" "$(echo "$R" | campo ok)"
check "com zero candidatos" "0" "$(echo "$R" | campo total)"
check "dizendo que não há o que limpar" "1" "$(echo "$R" | campo mensagem | grep -c 'Nada a limpar')"

echo
echo "=== Só o Master limpa ==="
for token in TOKEN_ADMIN TOKEN_COMUM; do
  R=$(polaris_post "$token" '{"acao":"master_manutencao_limpar_arquivados","dias":30,"confirmar":true}')
  check "[$token] não recebe ok:true" "" "$(echo "$R" | campo ok | grep -x true || true)"
done
rm -f "$SEGREDOS"/error.log-* "$SEGREDOS/error.log"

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
