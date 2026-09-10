#!/usr/bin/env bash
# O termo tem que dizer o que o código faz — e a versão tem que bater.
#
# A auditoria de 10/09 achou três buracos num serviço que é cobrado por
# assinatura: (1) localização em tempo real aparecia como UMA linha solta,
# sem consentimento, sem prazo, e o monitoramento de menor — que dispara
# WhatsApp pro responsável — não era citado em lugar nenhum; (2) nenhum
# prazo de guarda de nada, embora o código apague mensagem da lixeira em
# exatos 30 dias; (3) a seção de direitos listava direitos e NÃO dizia por
# onde pedir. Direito sem canal é texto decorativo.
#
# O pior era silencioso: cadastro.php grava termo_versao junto do aceite, e
# o único vínculo entre as duas versões era um comentário pedindo "atualiza
# aqui também". Comentário não segura nada. Se o termo mudasse sem a
# constante, todo mundo que aceitou o texto velho ficaria registrado como
# tendo aceitado o novo — um aceite que não corresponde a nada.
#
# Uso: bash tests/lgpd_termos_test.sh

source "$(dirname "${BASH_SOURCE[0]}")/lib.sh"
RAIZ="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
TERMO="$RAIZ/termos/index.html"
PLANOS="$RAIZ/planos.html"

# Presença, não contagem: há trechos que aparecem na cláusula e de novo na
# tabela de bases legais, e isso é correto — contar exato transformaria a
# repetição proposital em falha.
presente() { grep -qF "$2" "$1" && echo sim || echo nao; }

echo "=== A versão do termo e a do aceite são a mesma ==="
VERSAO_DOC=$(grep -o 'Versão de referência: <strong>[0-9/]*</strong>' "$TERMO" | grep -o '[0-9]\{2\}/[0-9]\{2\}/[0-9]\{4\}')
VERSAO_ISO=$(echo "$VERSAO_DOC" | awk -F/ '{print $3"-"$2"-"$1}')
VERSAO_CAD=$(grep -o "define('TERMO_VERSAO', '[^']*')" "$RAIZ/cadastro.php" | grep -o '[0-9-]\{10\}')
check "o documento declara uma versão" "sim" "$([ -n "$VERSAO_DOC" ] && echo sim || echo nao)"
check "cadastro.php grava a mesma"     "$VERSAO_ISO" "$VERSAO_CAD"
check "o banner de cookies usa a mesma" "$VERSAO_ISO" "$(grep -o "COOKIES_TERMO_VERSAO = '[^']*'" "$PLANOS" | grep -o '[0-9-]\{10\}')"

echo ""
echo "=== 1. Localização em tempo real: consentimento explícito ==="
check "tem seção própria"            "1" "$(grep -c 'Localização em tempo real</h3>' "$TERMO")"
check "diz que nada é coletado sem ligar" "1" "$(grep -c 'Nada de localização é coletado sem que você ligue' "$TERMO")"
check "diz como desligar"            "1" "$(grep -c '<strong>Como desligar:</strong>' "$TERMO")"
check "diz que não há histórico"     "1" "$(grep -c 'Não existe histórico de trajeto' "$TERMO")"
check "declara a base legal"         "sim" "$(presente "$TERMO" 'art. 7º, I')"
echo "  --- e o que o código realmente faz confere:"
# O backend guarda UMA posição por pessoa e sobrescreve. Se um dia passar a
# acumular histórico, o termo acima vira mentira — e é aqui que se descobre.
check "backend guarda só a última posição" "1" "$(grep -c 'todasLocalizacoes\[\$currentUserSlug\] = \[' "$RAIZ/polaris.php")"
check "e mostrar é restrito a admin"       "1" "$(grep -A2 "=== 'ver_localizacoes'" "$RAIZ/polaris.php" | grep -c 'currentUserIsAdmin')"

echo ""
echo "=== 1b. Monitoramento de menor (LGPD art. 14) ==="
check "tem seção própria"              "1" "$(grep -c 'Monitoramento de menor e área segura</h3>' "$TERMO")"
check "exige consentimento do responsável" "sim" "$(presente "$TERMO" 'Consentimento específico e destacado')"
check "cita o art. 14"                 "sim" "$(presente "$TERMO" 'art. 14')"
check "diz que não se aplica a adulto" "1" "$(grep -c 'modo de segurança <strong>nunca</strong>' "$TERMO")"
check "diz o que a mensagem contém"    "1" "$(grep -c 'nem coordenada, nem mapa, nem histórico' "$TERMO")"

echo ""
echo "=== 2. Retenção e descarte do histórico de conversas ==="
check "tem seção de prazos"          "1" "$(grep -c 'Por quanto tempo guardamos, e como descartamos</h2>' "$TERMO")"
check "declara os 30 dias"           "1" "$(grep -c '<td><strong>Histórico de conversas</strong></td>' "$TERMO")"
check "diz que é sem volta"          "1" "$(grep -c 'apagada de vez do arquivo criptografado, sem volta' "$TERMO")"
check "descreve o fim da conta"      "1" "$(grep -c 'Quando a conta é encerrada</h3>' "$TERMO")"
check "cita a certidão de exclusão"  "sim" "$(presente "$TERMO" 'certidão de exclusão')"
echo "  --- e o prazo escrito é o prazo implementado:"
# Prazo em documento jurídico que não bate com o código é a pior espécie de
# promessa. O código apaga em 30*86400 segundos, em dois lugares.
check "polaris.php apaga em 30 dias" "2" "$(grep -c 'time() - (30 \* 86400)' "$RAIZ/polaris.php")"

echo ""
echo "=== 3. Canal para exercer o direito de exclusão ==="
check "seção de direitos existe"     "1" "$(grep -c 'Seus direitos, e como exercê-los</h2>' "$TERMO")"
check "nomeia o canal, não só o direito" "1" "$(grep -c 'Canal para exercer qualquer um destes direitos' "$TERMO")"
check "aponta Suporte"               "1" "$(grep -c '<strong>Suporte</strong>' "$TERMO")"
check "aponta Falar com o admin"     "1" "$(grep -c '<strong>Falar com o admin</strong>' "$TERMO")"
check "declara prazo de resposta"    "1" "$(grep -c '<strong>15 dias</strong>' "$TERMO")"
check "aponta a ANPD"                "1" "$(grep -c 'gov.br/anpd' "$TERMO")"
echo "  --- e os dois canais citados existem mesmo no aplicativo:"
check "tela Suporte existe"          "1" "$(grep -c 'vista === "suporte" &&' "$RAIZ/index-integrado.html")"
check "tela Falar com o admin existe" "1" "$(grep -c 'nome: "Falar com o admin"' "$RAIZ/index-integrado.html")"

echo ""
echo "=== O resto do mínimo de um SaaS sob LGPD ==="
check "identifica o controlador"     "1" "$(grep -c 'Quem é o controlador dos dados</h2>' "$TERMO")"
check "identifica o encarregado"     "1" "$(grep -c 'Encarregado pelo tratamento de dados</h2>' "$TERMO")"
check "declara as bases legais"      "1" "$(grep -c 'Com que base legal cada dado é tratado</h2>' "$TERMO")"
check "declara transferência internacional" "1" "$(grep -c 'transferência internacional</h2>' "$TERMO")"
check "cita o art. 33"               "1" "$(grep -c 'art. 33' "$TERMO")"
check "declara portabilidade"        "1" "$(grep -c '<strong>Portabilidade</strong>' "$TERMO")"
check "declara revogação"            "1" "$(grep -c '<strong>Revogação do consentimento</strong>' "$TERMO")"
check "declara revisão de decisão automatizada" "1" "$(grep -c 'Revisão de decisão automatizada' "$TERMO")"
check "trata cookies"                "1" "$(grep -c 'Cookies e armazenamento local do navegador</h3>' "$TERMO")"
check "mantém o aviso de revisão jurídica" "1" "$(grep -c 'não substitui orientação jurídica formal' "$TERMO")"

echo ""
echo "=== A lista de quem recebe dado bate com quem o código chama ==="
# Termo que esquece um destinatário é termo incompleto. Estes quatro são
# chamados de dentro do polaris.php/conectores.php — conferido por URL.
for par in "api.anthropic.com:Anthropic" "api.openai.com:OpenAI" "api.mercadopago.com:Mercado Pago" "api.elevenlabs.io:ElevenLabs"; do
  host="${par%%:*}"; nome="${par#*:}"
  no_codigo=$(grep -l "$host" "$RAIZ/polaris.php" "$RAIZ/conectores.php" 2>/dev/null | head -1)
  if [ -n "$no_codigo" ]; then
    check "o código chama $nome, e o termo o cita" "sim" "$(grep -q "$nome" "$TERMO" && echo sim || echo nao)"
  fi
done

echo ""
echo "=== Banner de cookies no planos.html ==="
check "a barra existe"               "1" "$(grep -c 'id="barraCookies"' "$PLANOS")"
check 'botão "Aceitar Todos"'        "1" "$(grep -c '>Aceitar Todos<' "$PLANOS")"
check "link para os termos"          "1" "$(grep -c 'class="cookies"' "$PLANOS")"
check "aponta para /termos"          "2" "$(grep -o 'href="/termos"' "$PLANOS" | wc -l | tr -d ' ')"
check "salva no localStorage"        "1" "$(grep -c "localStorage.setItem(COOKIES_CHAVE" "$PLANOS")"
check "lê o que salvou"              "1" "$(grep -c "localStorage.getItem(COOKIES_CHAVE" "$PLANOS")"
echo "  --- e não quebra onde o localStorage não existe:"
# Janela anônima e webview restrita fazem localStorage LANÇAR, não devolver
# null. Sem try/catch, um aviso de cookies derruba a página de venda.
check "leitura protegida por try"    "1" "$(grep -c 'try { return JSON.parse(localStorage.getItem' "$PLANOS")"
check "escrita protegida por try"    "1" "$(grep -A2 'function responderCookies' "$PLANOS" | grep -c 'try {')"
echo "  --- e cabe na tela:"
check "empilha abaixo de 520px"      "1" "$(grep -c '@media (max-width: 520px)' "$PLANOS")"
# Em coluna, flex-basis vira ALTURA: sem este reset a barra ocupava 345px
# de um celular de 360px — quase metade da tela, para um aviso.
check "reset do flex-basis em coluna" "1" "$(grep -c '.cookies p { flex: 0 1 auto; }' "$PLANOS")"
check "alvo de toque de 44px"        "1" "$(grep -c 'min-height: 44px; padding: 12px 18px' "$PLANOS")"
check "fica abaixo do checkout"      "1" "$(grep -c 'z-index: 40;' "$PLANOS")"
check "respeita quem pediu menos movimento" "1" "$(grep -c 'prefers-reduced-motion: no-preference' "$PLANOS")"

echo ""
echo "=== E os dois sobem no pacote ==="
MONTADOR="$RAIZ/ferramentas/montar-pacote.js"
check "termos/index.html no montador" "1" "$(grep -c "'termos/index.html'," "$MONTADOR")"
check "planos.html no montador"       "1" "$(grep -c "\['planos.html'," "$MONTADOR")"

resumo "Termo LGPD e consentimento de cookies"
