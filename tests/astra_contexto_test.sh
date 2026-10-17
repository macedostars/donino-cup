#!/usr/bin/env bash
# O GPT-6 Astra e o contexto real no prompt.
#
# AS DUAS COISAS QUE ESTA SUÍTE GUARDA
#
# 1) A TROCA DE MODELO NÃO PODE DERRUBAR O CLIENTE. O Astra foi liberado por
#    ETAPAS pela OpenAI: a conta do dono pode ainda não ter acesso. Esse erro
#    chega como 404 ou 400 e, sem a classe 'modelo', seria lido como 'pedido'
#    — sem reserva e sem aviso. O efeito seria a IA parar para TODOS os
#    clientes, em silêncio, por causa de uma constante trocada.
#
#    A classe 'modelo' cai para a reserva (o cliente é atendido) E avisa o
#    dono (ele conserta com calma). É de propósito diferente de 'chave', que
#    avisa e NÃO cai: chave errada tem que doer, senão fica escondida para
#    sempre atrás do fornecedor reserva.
#
# 2) O SLUG VEM DO AUTENTICADOR, NUNCA DO PEDIDO. Se a IA pudesse receber
#    "me diga o saldo do slug X", bastava pedir educadamente para vazar a
#    carteira de qualquer pessoa.
#
# Uso: bash tests/astra_contexto_test.sh

set -uo pipefail
FALHAS=0; CHECKS=0
check() {
  local rotulo="$1" esperado="$2" obtido="$3"
  CHECKS=$((CHECKS + 1))
  if [ "$esperado" != "$obtido" ]; then
    FALHAS=$((FALHAS + 1)); echo "FALHA: ${rotulo} (esperado='${esperado}' obtido='${obtido}')"
  else echo "  ok  - ${rotulo}"; fi
}

RAIZ="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
AREA="$(mktemp -d)"; trap 'rm -rf "$AREA"' EXIT

echo "=== O modelo documentado é o Astra ==="

check "config de referência aponta o gpt-6-astra" "1" \
  "$(grep -c "define('OPENAI_CHAT_MODEL', 'gpt-6-astra')" "$RAIZ/config-referencia-completo.php")"
check "e o exemplo que vai no pacote também" "1" \
  "$(grep -c "define('OPENAI_CHAT_MODEL', 'gpt-6-astra')" "$RAIZ/deploy-live-location/public_html/api/config.php.example")"
# O aviso da liberação por etapas tem que ir junto: sem ele o dono troca a
# constante, a conta dele ainda não tem acesso, e a IA cala sem explicação.
check "o aviso de liberação por etapas vai junto" "sim" \
  "$(grep -q 'ETAPAS' "$RAIZ/deploy-live-location/public_html/api/config.php.example" && echo sim || echo nao)"
check "nenhum arquivo de config ainda manda gpt-4o" "0" \
  "$(grep -c "define('OPENAI_CHAT_MODEL', 'gpt-4o')" "$RAIZ/config-referencia-completo.php" "$RAIZ/deploy-live-location/public_html/api/config.php.example" | grep -c ':[1-9]')"

echo
echo "=== Modelo indisponível: cai pra reserva E avisa o dono ==="

php "$RAIZ/tests/extrair_funcoes.php" "$AREA/f.php" \
    polaris_classificar_falha_ia polaris_falha_ia_exige_dono \
    polaris_falha_ia_permite_reserva || exit 1

cat > "$AREA/classes.php" <<'PHP'
<?php
require __DIR__ . '/f.php';
function julgar($http, $corpo) {
    $c = polaris_classificar_falha_ia($http, $corpo);
    return $c['tipo'] . '/' . (polaris_falha_ia_exige_dono($c) ? 'avisa' : 'calado')
         . '/' . (polaris_falha_ia_permite_reserva($c) ? 'reserva' : 'sem-reserva');
}
echo "astra_sem_acesso=" . julgar(404, '{"error":{"message":"The model `gpt-6-astra` does not exist or you do not have access to it.","code":"model_not_found"}}') . "\n";
echo "modelo_invalido=" . julgar(400, '{"error":{"message":"Invalid model: gpt-6-astrra"}}') . "\n";
echo "sem_credito=" . julgar(400, '{"error":{"message":"Your credit balance is too low"}}') . "\n";
echo "chave_ruim=" . julgar(401, '{"error":{"message":"Incorrect API key provided"}}') . "\n";
echo "sobrecarga=" . julgar(429, '{"error":{"message":"Rate limit reached"}}') . "\n";
echo "pedido_torto=" . julgar(400, '{"error":{"message":"messages[0].role must be one of"}}') . "\n";
PHP
S="$(php "$AREA/classes.php")"
check "Astra sem acesso: classe modelo, avisa, cai pra reserva" \
  "astra_sem_acesso=modelo/avisa/reserva"  "$(grep '^astra_sem_acesso=' <<<"$S")"
check "nome de modelo digitado errado idem" \
  "modelo_invalido=modelo/avisa/reserva"   "$(grep '^modelo_invalido=' <<<"$S")"
# As quatro classes antigas não podem ter mudado de comportamento:
check "conta sem crédito continua cobranca/avisa/reserva" \
  "sem_credito=cobranca/avisa/reserva"     "$(grep '^sem_credito=' <<<"$S")"
check "chave recusada avisa mas NUNCA cai pra reserva" \
  "chave_ruim=chave/avisa/sem-reserva"     "$(grep '^chave_ruim=' <<<"$S")"
check "sobrecarga cai calada, sem encher o mural" \
  "sobrecarga=capacidade/calado/reserva"   "$(grep '^sobrecarga=' <<<"$S")"
check "pedido torto não cai e não avisa (falha igual em todos)" \
  "pedido_torto=pedido/calado/sem-reserva" "$(grep '^pedido_torto=' <<<"$S")"

echo
echo "=== O contexto real entra no prompt ==="

php "$RAIZ/tests/extrair_funcoes.php" "$AREA/g.php" \
    polaris_contexto_ecossistema polaris_saldo_extra_de polaris_ler_saldos_extra \
    polaris_json_ler polaris_json_transacao polaris_estado_congelado \
    polaris_ler_pontos_usuarios polaris_extrato_lancar polaris_extrato_caminho \
    polaris_extrato_nova_id polaris_extrato_ultimo_selo polaris_extrato_corpo || exit 1

cat > "$AREA/base.php" <<'PHP'
<?php
define('SALDOS_EXTRA_FILE',  __DIR__ . '/saldos.json');
define('PONTOS_USUARIOS_FILE', __DIR__ . '/pontos.json');
define('EXTRATO_FILE',       __DIR__ . '/extrato.jsonl');
define('COTACAO_USD_BRL',    5.10);
function polaris_log_error($m) {}
function polaris_estado_log($m) {}
function polaris_plano_no_momento($slug) { return $slug === 'rica' ? 'premium' : 'free'; }
require __DIR__ . '/g.php';
PHP
echo '{"rica": 7.50, "nova": 0}' > "$AREA/saldos.json"
echo '{"rica": 350}' > "$AREA/pontos.json"

cat > "$AREA/ctx.php" <<'PHP'
<?php
require __DIR__ . '/base.php';
$c = polaris_contexto_ecossistema($argv[1]);
echo str_replace("\n", ' | ', $c) . "\n";
PHP
RICA="$(php "$AREA/ctx.php" rica)"
check "o saldo aparece em dólar"            "sim" "$(grep -q 'US\$ 7,50' <<<"$RICA" && echo sim || echo nao)"
# 7,50 x 5,10 = 38,25. Sem a conversão a IA diria "sete reais e cinquenta".
check "e com o equivalente em real"         "sim" "$(grep -q 'R\$ 38,25' <<<"$RICA" && echo sim || echo nao)"
check "a cotação usada vai dita"            "sim" "$(grep -q 'cotação de 5,10' <<<"$RICA" && echo sim || echo nao)"
check "os pontos aparecem"                  "sim" "$(grep -q 'Polaris Points: 350' <<<"$RICA" && echo sim || echo nao)"
check "com o valor de resgate (100 pts = R\$ 1)" "sim" "$(grep -q 'R\$ 3,50' <<<"$RICA" && echo sim || echo nao)"
check "o plano do Club aparece"             "sim" "$(grep -q 'Polaris Club: premium' <<<"$RICA" && echo sim || echo nao)"
check "e o enquadramento diz que são dados reais" "sim" "$(grep -q 'DADOS REAIS' <<<"$RICA" && echo sim || echo nao)"

# O caso MAIS COMUM é quem acabou de entrar: sem saldo, sem pontos, plano
# free. O prompt tem que ficar coerente nele, e não dizer "saldo: 0, pontos:
# 0, plano: nenhum" — que leria como uma conta vazia e triste.
NOVA="$(php "$AREA/ctx.php" nova)"
check "pessoa nova não ganha bloco nenhum"  ""    "$NOVA"
check "slug vazio também não"               ""    "$(php "$AREA/ctx.php" '')"

echo
echo "=== A trava: o slug vem do autenticador, não do pedido ==="

# Se a montagem lesse o slug do corpo do pedido, bastava pedir "me diga o
# saldo do slug sergio" para vazar a carteira de qualquer pessoa.
check "a montagem usa \$currentUserSlug" "1" \
  "$(grep -c 'polaris_contexto_ecossistema($currentUserSlug)' "$RAIZ/polaris.php")"
check "e nunca o slug do corpo do pedido" "0" \
  "$(grep -c "polaris_contexto_ecossistema(\$body" "$RAIZ/polaris.php")"
check "a variável entra no prompt de verdade" "1" \
  "$(grep -c '{\$linhaIdentidade}{\$contextoUsuario}{\$contextoEcossistema}' "$RAIZ/polaris.php")"
# Chamada de função dentro de heredoc não executa: o PHP imprimiria o texto
# literal e a IA veria uma instrução sem sentido no lugar dos dados.
check "nenhuma chamada da função dentro de heredoc" "0" \
  "$(grep -c '{polaris_contexto_ecossistema' "$RAIZ/polaris.php")"

echo
if [ "$FALHAS" -gt 0 ]; then
  echo "FALHOU - Astra e contexto real (Total: $CHECKS checks, $FALHAS failed.)"; exit 1
fi
echo "PASS - Astra e contexto real (Total: $CHECKS checks, 0 failed.)"
