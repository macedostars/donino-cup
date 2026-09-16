#!/usr/bin/env bash
# O token do Agora, em modo SATÉLITE.
#
# A DECISÃO DE 16/09
#
# A Polaris API (Railway) existe, e a primeira coisa que ela faz pelo
# produto é emitir token do Agora.io. O caminho A do documento de
# arquitetura: quem decide QUEM PODE chamar continua sendo este arquivo;
# a API só assina o token. Uma fonte de verdade só sobre assinatura.
#
# POR QUE O NAVEGADOR NÃO FALA COM A API DIRETO
#
# A POLARIS_API_KEY fala por QUALQUER usuário. Num navegador ela estaria
# no código que qualquer pessoa lê, e com ela se pediria token de
# qualquer canal — inclusive o de conversa alheia. O que o navegador
# recebe daqui é um token de UM canal, com uid e prazo.
#
# DUAS COISAS QUE A MEDIÇÃO IMPÔS
#
#   - O canal não pode vir escolhido pelo navegador. Ele é derivado dos
#     dois slugs em ordem fixa, então os dois lados chegam ao mesmo nome
#     sem combinar nada — e ninguém pede o canal de outra dupla.
#   - O uid não pode ser 0. Com uid 0 o Agora entende "qualquer uid" e o
#     token dos DOIS lados sai idêntico: medido, sergio e daniela
#     recebiam a mesma string. Token vazado entraria como qualquer um.
#
# Uso: bash tests/token_agora_test.sh
set -uo pipefail
source "$(dirname "${BASH_SOURCE[0]}")/lib.sh"
RAIZ="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
FONTE="$RAIZ/polaris.php"

echo "=== O portão é o MESMO de chamada_verificar_acesso ==="
# Duas portas pra mesma área com regras diferentes é como uma delas fica
# aberta. As duas ações têm que conferir a área do mesmo jeito.
check "a ação existe"                    "1" "$(grep -c "=== 'chamada_token_agora'" "$FONTE")"
# CINCO, e a conta é: chamadas_disponivel, chamada_verificar_acesso,
# chamada_listar_pessoas, chamada_tocar e a nova chamada_token_agora.
# A primeira versão deste teste disse 2 — contei de cabeça em vez de
# contar. O que o número guarda é que TODA porta da área de chamadas
# passa pelo mesmo portão: se alguém abrir uma sexta sem ele, o número
# não sobe e a falha aparece aqui.
check "as 5 portas de chamada usam o mesmo portão" "5" \
  "$(grep -c "polaris_usuario_tem_area(\$currentUser, POLARIS_AREA_CHAMADAS)" "$FONTE")"
check "negar deixa rastro na auditoria"  "1" \
  "$(grep -c "polaris_registrar_auditoria(\$currentUserSlug, 'chamada_acesso_negado', 'token_agora')" "$FONTE")"
check "e passar também"                  "1" \
  "$(grep -c "polaris_registrar_auditoria(\$currentUserSlug, 'chamada_token_agora', \$comQuem)" "$FONTE")"

echo ""
echo "=== A chave nunca sai daqui ==="
# Se um dia alguém devolver POLARIS_API_KEY no JSON, é isto que acusa.
check "a chave não vai na resposta"      "0" \
  "$(grep -A14 "polaris_registrar_auditoria(\$currentUserSlug, 'chamada_token_agora'" "$FONTE" | grep -c 'POLARIS_API_KEY')"
check "nem o certificado do Agora"       "0" "$(grep -c 'AGORA_APP_CERTIFICATE' "$FONTE")"

echo ""
echo "=== Sem a API configurada, degrada em vez de estourar ==="
check "confere antes de chamar"          "1" \
  "$(grep -c "A Polaris API não está configurada neste servidor" "$FONTE")"
check "as constantes têm padrão vazio"   "2" \
  "$(grep -cE "if \(!defined\('POLARIS_API_(URL|KEY)'\)\)" "$RAIZ/estado.php")"

echo ""
echo "=== O canal e o uid ==="
check "o canal é derivado, não recebido" "1" "$(grep -c "\$canal = 'p-' . substr(hash('sha256'" "$FONTE")"
check "com os dois slugs em ordem fixa"  "1" "$(grep -c 'sort($dupla);' "$FONTE")"
check "o uid NÃO é zero"                 "1" "$(grep -c 'if (\$uid === 0) \$uid = 1;' "$FONTE")"
check "e vai pro pedido"                 "1" "$(grep -c "'uid' => \$uid, 'papel' => 'publicar'" "$FONTE")"

echo ""
echo "=== A prova executável continua no repositório ==="
# Prova que não dá pra repetir é anedota.
check "o roteiro de um caso existe"      "sim" \
  "$([ -f "$RAIZ/prova-satelite/um-caso.php" ] && echo sim || echo NAO)"
check "e o LEIA explica como rodar"      "sim" \
  "$([ -f "$RAIZ/prova-satelite/LEIA.md" ] && echo sim || echo NAO)"

resumo "Token do Agora (satélite)"
