#!/usr/bin/env bash
# O insumo: quando a conta do FORNECEDOR acaba.
#
# O QUE ACONTECEU EM 16/09/2026
#
# A conta da Anthropic zerou e o primeiro a descobrir foi um usuário,
# olhando "Your credit balance is too low to access the Anthropic API" em
# inglês numa caixa vermelha. O produto SABIA — e fazia uma coisa só:
# escrever uma linha no error.log, que só ajuda quem vai olhar. A função
# de avisar o Master já existia e era usada em três lugares, nenhum aqui.
#
# E dois dos três sítios que chamam a Anthropic nem conferiam o código
# HTTP: liam ['content'][0]['text'] ?? '' e seguiam com string vazia. Com
# a conta seca, "gerar documento" respondia "Tenta descrever de um jeito
# mais específico" — o produto culpando o cliente pelo insumo do dono.
#
# A CLASSIFICAÇÃO É O CORAÇÃO DISTO
#
# O erro que derrubou tudo foi um 400, e 400 normalmente significa "seu
# pedido está errado" — cair pra outro fornecedor nesse caso queima
# dinheiro em dois lugares em vez de um. O que distingue é o MOTIVO no
# corpo, não o código. Por isso o teste abaixo executa o classificador de
# verdade, com corpos reais, em vez de conferir se a função existe.
#
# Uso: bash tests/insumo_ia_test.sh
set -uo pipefail
source "$(dirname "${BASH_SOURCE[0]}")/lib.sh"
RAIZ="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"

# O classificador é recortado do polaris.php e executado — não relido. Um
# teste que confere o texto do código passa mesmo com a lógica invertida.
cat > /tmp/classificador.php <<'PHP'
<?php
$fonte = file_get_contents($argv[1]);
foreach (['polaris_classificar_falha_ia', 'polaris_falha_ia_exige_dono', 'polaris_falha_ia_permite_reserva'] as $fn) {
    if (!preg_match('/\nfunction ' . $fn . '\(.*?\n\}/s', $fonte, $m)) {
        fwrite(STDERR, "não achei $fn\n"); exit(1);
    }
    eval($m[0]);
}
[$http, $corpo] = [(int) $argv[2], $argv[3]];
$c = polaris_classificar_falha_ia($http, $corpo);
echo $c['tipo'] . ' ' . (polaris_falha_ia_exige_dono($c) ? 'avisa' : '-') . ' ' . (polaris_falha_ia_permite_reserva($c) ? 'reserva' : '-');
PHP
classificar() { php /tmp/classificador.php "$RAIZ/polaris.php" "$1" "$2"; }

echo "=== A tabela de decisão, executada ==="
# O caso real de 16/09: 400 com o motivo dentro do corpo.
check "400 sem crédito = cobrança, avisa e cai" "cobranca avisa reserva" \
  "$(classificar 400 '{"error":{"message":"Your credit balance is too low to access the Anthropic API."}}')"
check "402 = cobrança"                          "cobranca avisa reserva" \
  "$(classificar 402 '{"error":{"message":"payment required"}}')"
check "quota da OpenAI = cobrança"              "cobranca avisa reserva" \
  "$(classificar 429 '{"error":{"code":"insufficient_quota"}}')"
# Chave recusada NUNCA cai: cair esconderia uma chave errada pra sempre.
check "401 = chave, avisa e NAO cai"            "chave avisa -" \
  "$(classificar 401 '{"error":{"message":"invalid x-api-key"}}')"
check "403 = chave, avisa e NAO cai"            "chave avisa -" \
  "$(classificar 403 '{"error":{"message":"forbidden"}}')"
# Sobrecarga passa sozinha: cai, mas não vira aviso — aviso a cada pico
# viraria ruído, e aviso que vira ruído é aviso que ninguém lê.
check "429 comum = capacidade, cai sem avisar"  "capacidade - reserva" \
  "$(classificar 429 '{"error":{"message":"rate limit exceeded"}}')"
check "529 = capacidade"                        "capacidade - reserva" \
  "$(classificar 529 '{"error":{"type":"overloaded_error"}}')"
check "500 = capacidade"                        "capacidade - reserva" \
  "$(classificar 500 '{"error":{"message":"internal"}}')"
# 400 comum falha igual em todo fornecedor: não cai, não avisa.
check "400 comum = pedido, nao cai nem avisa"   "pedido - -" \
  "$(classificar 400 '{"error":{"message":"max_tokens must be a positive integer"}}')"

echo ""
echo "=== A ordem da reserva é configurável, e vazia desliga ==="
check "tem padrão no código"    "1" "$(grep -c "define('POLARIS_IA_RESERVA', 'gpt,gemini')" "$RAIZ/polaris.php")"
check "guardado por defined()"  "1" "$(grep -c "if (!defined('POLARIS_IA_RESERVA'))" "$RAIZ/polaris.php")"
check "e está no config de exemplo" "sim" \
  "$(grep -q 'POLARIS_IA_RESERVA' "$RAIZ/deploy-live-location/public_html/api/config.php.example" && echo sim || echo nao)"

echo ""
echo "=== Uma cópia de cada cérebro, não duas ==="
# As chamadas viviam coladas dentro do bloco de "escolher IA", que só
# Premium alcança. Agora servem a escolha E a reserva — duas cópias
# divergiriam no dia em que uma das duas ganhasse um ajuste.
check "um curl pro GPT"     "1" "$(grep -c 'api.openai.com/v1/chat/completions' "$RAIZ/polaris.php")"
check "um curl pro Gemini"  "1" "$(grep -c "generativelanguage.googleapis.com/v1beta/models/' . GEMINI_CHAT_MODEL" "$RAIZ/polaris.php")"
# Dois: a reserva automática e a escolha do Premium. É esse o ponto —
# as duas passaram a chamar a mesma função em vez de ter cada uma a sua.
check "os dois caminhos chamam a mesma função" "2" \
  "$(grep -c "? polaris_chamar_gpt(\$systemPrompt, \$messages)" "$RAIZ/polaris.php")"

echo ""
echo "=== Os QUATRO sítios que chamam a Anthropic conferem o HTTP ==="
# Dois deles liam ['content'][0]['text'] ?? '' sem olhar o código, e com a
# conta seca seguiam com string vazia.
# Era 3. Subiu para 4 com os agentes (rascunho no meu estilo e pós-reunião,
# polaris_agente_llm), que chamam a Anthropic por conta própria.
check "quatro chamadas à Anthropic" "4" "$(grep -c 'api.anthropic.com/v1/messages' "$RAIZ/polaris.php")"
# Os três sítios da Anthropic, pelos nomes exatos das variáveis deles. A
# primeira versão contou TODO curl_getinfo do arquivo e achou 9 — havia
# seis chamadas de outros assuntos (ElevenLabs, MercadoPago, diagnóstico)
# no meio. Contar por estimativa de novo.
check "o do documento confere"  "1" "$(grep -c 'httpDoc = curl_getinfo($chDoc, CURLINFO_HTTP_CODE)' "$RAIZ/polaris.php")"
check "o da extração confere"   "1" "$(grep -c 'httpExtr = curl_getinfo($chExtr, CURLINFO_HTTP_CODE)' "$RAIZ/polaris.php")"
check "o do chat já conferia"   "1" "$(grep -c '^\$httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);' "$RAIZ/polaris.php")"
# Recorte do sítio dos agentes: das 30 linhas depois do endpoint próprio
# (POLARIS_AGENTES_LLM_BASE), tem que sair o código HTTP e o classificador.
BLOCO_AG="$(grep -n "\$url = \$base . '/v1/messages';" "$RAIZ/polaris.php" | head -1 | cut -d: -f1)"
RECORTE_AG="$(sed -n "${BLOCO_AG:-1},$(( ${BLOCO_AG:-1} + 30 ))p" "$RAIZ/polaris.php")"
check "o dos agentes confere e classifica" "sim" \
  "$(printf '%s' "$RECORTE_AG" | grep -q 'curl_getinfo($ch, CURLINFO_HTTP_CODE)' && printf '%s' "$RECORTE_AG" | grep -q 'polaris_classificar_falha_ia($http' && echo sim || echo nao)"
check "e avisa o dono quando é falta de insumo" "1" \
  "$(grep -c "polaris_log_error('Erro API Anthropic no rascunho de estilo" "$RAIZ/polaris.php")"
# SEIS desde 16/09: os três sítios da Anthropic, um dentro de cada
# cérebro reserva, e o sexto na ação que pede token do Agora à Polaris
# API — porque a API no Railway também pode ficar sem crédito ou com a
# chave recusada, e o dono precisa saber disso pelo mesmo caminho.
#
# Era 5. Subiu com motivo escrito, que é a regra da casa pra linha de
# base: número que sobe sem explicação é número que ninguém revisou.
#
# OITO desde 18/11: + o dos agentes (a 4ª chamada à Anthropic, acima) e +
# a moderação das contas infantis (OpenAI moderations), que também pode
# ficar sem crédito e precisa avisar o dono pelo mesmo caminho.
check "oito usos do classificador" "8" \
  "$(grep -c 'polaris_classificar_falha_ia(' "$RAIZ/polaris.php" | awk '{print $1-1}')"

echo ""
echo "=== O cliente não lê mais inglês, nem leva a culpa ==="
# "Your credit balance is too low" chegava cru na tela. Quem lê aquilo não
# conclui "a conta do dono zerou", conclui "esse produto não funciona".
check "a mensagem diz que não é a conta dele" "1" \
  "$(grep -c 'não é nada com a sua conta' "$RAIZ/polaris.php")"
check "e o documento para de culpar o pedido" "1" \
  "$(grep -c 'não é nada com o seu pedido' "$RAIZ/polaris.php")"

echo ""
echo "=== A reserva se anuncia, nunca responde disfarçada ==="
check "o backend marca via_reserva"      "1" "$(grep -c "'via_reserva' => true" "$RAIZ/polaris.php")"
check "e diz o que ela não faz"          "1" \
  "$(grep -c 'Sem busca na web nem leitura de imagem' "$RAIZ/polaris.php")"
check "a tela mostra esse aviso"         "1" \
  "$(grep -c 'data.via_reserva && typeof data.aviso_reserva' "$RAIZ/index-integrado.html")"

echo ""
echo "=== O aviso ao Master tem freio ==="
# Conta seca falha em TODA mensagem. Sem freio, uma tarde encheria o mural
# com o mesmo aviso e empurraria pra fora tudo o mais — a poda é em 400.
check "intervalo definido"       "1" "$(grep -c "define('AVISO_INSUMO_INTERVALO', 900)" "$RAIZ/polaris.php")"
check "confere o mural antes"    "1" "$(grep -c "if (\$agora - (int) (\$n\['ts'\] ?? 0) < AVISO_INSUMO_INTERVALO) return false" "$RAIZ/polaris.php")"
# Já quebrou duas vezes por olhar uma janela de N linhas fixas depois da
# assinatura (14, depois 26) e a função crescer além dela — a mais recente
# foi o 'modelo' ganhar instrução própria em vez de cair no 'else' de
# 'chave'. Corta no '}' que fecha a função, não num número de linhas, pra
# não quebrar pela terceira vez na próxima mudança dentro dela.
check "e o aviso é só do Master" "1" \
  "$(awk '/^function polaris_avisar_master_insumo/,/^}/' "$RAIZ/polaris.php" | grep -c "'somente_master' => true")"

resumo "Insumo da IA"
