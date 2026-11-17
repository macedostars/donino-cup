#!/usr/bin/env bash
# Estado em arquivo: ida-e-volta pelas portas, e a corrida no limitador de
# login.
#
# Duas coisas que os outros testes não cobriam:
#
# 1. Os três domínios CIFRADOS (contatos, sobre-mim, conectores pessoais)
#    passaram a entrar pelas mesmas portas dos domínios em texto puro. Se
#    a cifra tivesse sido ligada no lado errado, o arquivo continuaria
#    sendo gravado e lido — só que ilegível pra quem lê e legível pra quem
#    não deveria. Nada quebra na cara: o dado some devagar. Por isso o
#    teste confere a ida-e-volta E que o arquivo no disco não é texto.
#
# 2. O contador de tentativas de login. É o caso em que a corrida importa
#    mais e ninguém testa, porque o cenário é justamente o ataque: com
#    ler-e-gravar solto, dez tentativas simultâneas contavam menos de dez,
#    e o bloqueio dos 5 erros chegava tarde ou não chegava.
#
# Como os testes de concorrência do dinheiro, este roda PROCESSOS PHP
# paralelos de verdade. O servidor embutido do PHP é single-threaded e
# daria falso verde.

set -uo pipefail
FAILED=0
CHECKS=0
check() {
  local label="$1" esperado="$2" obtido="$3"
  CHECKS=$((CHECKS + 1))
  if [ "$esperado" != "$obtido" ]; then
    FAILED=$((FAILED + 1)); echo "FALHA: ${label} (esperado='${esperado}' obtido='${obtido}')"
  else echo "  ok  - ${label}"; fi
}

ROOT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
AREA="$(mktemp -d)"
trap 'rm -rf "$AREA"' EXIT

php "$ROOT_DIR/tests/extrair_funcoes.php" "$AREA/funcoes.php" \
    polaris_json_ler polaris_json_escrever polaris_json_transacao \
    polaris_encrypt polaris_decrypt polaris_mac_key \
    polaris_ler_notificacoes polaris_salvar_notificacoes \
    polaris_detectar_ataque_login polaris_ip_esta_bloqueado \
    polaris_ler_contatos_pessoais polaris_salvar_contatos_pessoais \
    polaris_registrar_custo polaris_plano_no_momento || exit 1
# polaris_plano_no_momento entrou em 15/09 junto com o carimbo de plano no
# cost.json: polaris_registrar_custo passou a chamá-la. Sem ela recortada
# aqui, os 20 processos morriam com função indefinida e o teste acusava
# "perdeu parcela" — que é exatamente o defeito que esta suíte existe pra
# pegar. O teste estava certo: faltava mesmo uma peça pra somar.

cat > "$AREA/base.php" <<'PHP'
<?php
define('POLARIS_ENCRYPTION_KEY', '01234567890123456789012345678901');
define('CONTATOS_FILE',          __DIR__ . '/contatos.json');
define('T_SIMPLES', __DIR__ . '/simples.json');
define('T_AUSENTE', __DIR__ . '/nao-existe.json');
define('T_TORTO',   __DIR__ . '/torto.json');
define('T_LIXO',    __DIR__ . '/lixo.json');
define('TENTATIVAS_LOGIN_FILE',  __DIR__ . '/tentativas.json');
define('NOTIFICACOES_FILE',      __DIR__ . '/notificacoes.json');
define('COST_FILE',              __DIR__ . '/custos.json');
function polaris_log_error($m) {}   // silencioso no teste
function polaris_estado_log($m) {}  // idem, usado pelas portas em estado.php
require __DIR__ . '/funcoes.php';
PHP

# ----------------------------------------------------------------------
echo "=== Porta em texto puro: o que entra é o que sai ==="
R="$(php -r '
require $argv[1];
$alvo = T_SIMPLES;
$dados = ["a" => 1, "b" => ["c" => "acentuação é ç", "d" => [1,2,3]]];
polaris_json_escrever($alvo, $dados);
echo (polaris_json_ler($alvo) === $dados) ? "IGUAL" : "DIFERENTE";
' "$AREA/base.php" 2>&1)"
check "estrutura aninhada com acento volta idêntica" "IGUAL" "$R"

R="$(php -r 'require $argv[1]; echo json_encode(polaris_json_ler(T_AUSENTE));' "$AREA/base.php" 2>&1)"
check "arquivo inexistente devolve lista vazia, não erro" "[]" "$R"

# Isto é mudança de comportamento: antes o `?: []` deixaria passar a
# string crua se o arquivo tivesse JSON válido que não fosse array.
echo '"sou uma string"' > "$AREA/torto.json"
R="$(php -r 'require $argv[1]; echo json_encode(polaris_json_ler(T_TORTO));' "$AREA/base.php" 2>&1)"
check "JSON válido que não é array vira lista vazia" "[]" "$R"

printf 'isto não é json' > "$AREA/lixo.json"
R="$(php -r 'require $argv[1]; echo json_encode(polaris_json_ler(T_LIXO));' "$AREA/base.php" 2>&1)"
check "arquivo corrompido não derruba a leitura" "[]" "$R"

# ----------------------------------------------------------------------
echo ""
echo "=== Porta cifrada: ida-e-volta, e o disco fica ilegível ==="
R="$(php -r '
require $argv[1];
$dados = ["sergio" => ["telefone" => "+55 11 90000-0000", "nota" => "cliente"]];
polaris_salvar_contatos_pessoais($dados);
echo (polaris_ler_contatos_pessoais() === $dados) ? "IGUAL" : "DIFERENTE";
' "$AREA/base.php" 2>&1)"
check "contato cifrado volta idêntico" "IGUAL" "$R"

# A prova que importa: o telefone não pode estar legível no arquivo.
if grep -q "90000-0000" "$AREA/contatos.json" 2>/dev/null; then
  VAZOU="sim"; else VAZOU="nao"; fi
check "o dado NÃO aparece em texto puro no disco" "nao" "$VAZOU"

R="$(php -r '
require $argv[1];
file_put_contents(CONTATOS_FILE, "cifra-invalida-qualquer-coisa");
echo json_encode(polaris_ler_contatos_pessoais());
' "$AREA/base.php" 2>&1)"
check "cifra inválida devolve vazio em vez de estourar" "[]" "$R"

R="$(php -r '
require $argv[1];
$enc = polaris_encrypt("segredo-real");
$raw = base64_decode($enc, true);
$raw[0] = chr(ord($raw[0]) ^ 0xFF);
$adulterado = base64_encode($raw);
echo polaris_decrypt($adulterado) === null ? "NULL" : "DECIFROU";
' "$AREA/base.php" 2>&1)"
check "HMAC adulterado aborta polaris_decrypt retornando null" "NULL" "$R"

R="$(php -r '
require $argv[1];
$arqEnc = dirname($argv[1]) . "/preservado.enc";
$orig = ["manter" => "sim"];
polaris_json_escrever($arqEnc, $orig, 0, true);
$gravouCorrompido = file_get_contents($arqEnc);
$rawCor = base64_decode($gravouCorrompido, true);
$rawCor[0] = chr(ord($rawCor[0]) ^ 0xFF);
$adulteradoEnc = base64_encode($rawCor);
file_put_contents($arqEnc, $adulteradoEnc);
$chamouMutador = 0;
[$n, $ret] = polaris_json_transacao($arqEnc, function ($d) use (&$chamouMutador) {
    $chamouMutador++;
    return [["sobrescreveu" => true], "ok"];
}, "ABORTADO", 0, true);
$depois = file_get_contents($arqEnc);
echo ($n === null && $ret === "ABORTADO" && $chamouMutador === 0 && $depois === $adulteradoEnc) ? "PRESERVADO" : "SOBRESCREVEU";
' "$AREA/base.php" 2>&1)"
check "falha ao decifrar aborta polaris_json_transacao sem sobrescrever" "PRESERVADO" "$R"

# ----------------------------------------------------------------------
echo ""
echo "=== Limitador de login: o contador tem que ser exato sob ataque ==="
cat > "$AREA/tentar.php" <<'PHP'
<?php
require __DIR__ . '/base.php';
$_SERVER['REMOTE_ADDR'] = '203.0.113.7';
usleep(random_int(0, 3000)); // espalha a largada, aumenta a chance de colisão
polaris_detectar_ataque_login();
PHP

RUINS=0
for r in 1 2 3; do
  rm -f "$AREA/tentativas.json" "$AREA/notificacoes.json"
  for i in $(seq 1 12); do ( php "$AREA/tentar.php" ) & done
  wait
  N="$(php -r '$d=json_decode(file_get_contents($argv[1]),true); echo count($d["203.0.113.7"] ?? []);' "$AREA/tentativas.json")"
  echo "    rodada ${r}: 12 tentativas simultâneas -> contador marcou ${N}"
  [ "$N" = "12" ] || RUINS=$((RUINS + 1))
done
check "nenhuma tentativa se perdeu (3 rodadas x 12 processos)" "0" "$RUINS"

# O bloqueio depende do contador. Se ele conta menos, o atacante segue.
R="$(php -r '
require $argv[1];
$_SERVER["REMOTE_ADDR"] = "203.0.113.7";
echo polaris_ip_esta_bloqueado() ? "BLOQUEADO" : "livre";
' "$AREA/base.php" 2>&1)"
check "IP que errou 12 vezes está bloqueado" "BLOQUEADO" "$R"

R="$(php -r '
require $argv[1];
$_SERVER["REMOTE_ADDR"] = "198.51.100.4";
echo polaris_ip_esta_bloqueado() ? "BLOQUEADO" : "livre";
' "$AREA/base.php" 2>&1)"
check "outro IP, que não errou nada, segue livre" "livre" "$R"

# O aviso dispara na igualdade exata com o limite. Sem a trava, um pulo de
# 4 pra 6 passava batido e o alerta nunca saía.
N="$(php -r '$d=json_decode(@file_get_contents($argv[1]),true) ?: []; echo count($d);' "$AREA/notificacoes.json")"
check "o alerta de força bruta saiu exatamente uma vez" "1" "$N"

# ----------------------------------------------------------------------
echo ""
echo "=== Gasto de API: somar não pode perder parcela ==="
# O total daqui alimenta o teto diário. Se ele contar menos que o gasto
# real, o teto deixa passar mais do que devia — e a conta da API é do dono
# do sistema, não do usuário.
cat > "$AREA/gastar_api.php" <<'PHP'
<?php
require __DIR__ . '/base.php';
usleep(random_int(0, 3000));
polaris_registrar_custo('comum', 0.01, 'anthropic');
PHP

RUINS=0
for r in 1 2 3; do
  rm -f "$AREA/custos.json"
  for i in $(seq 1 20); do ( php "$AREA/gastar_api.php" ) & done
  wait
  TOT="$(php -r '
    $d = json_decode(file_get_contents($argv[1]), true);
    $hoje = date("Y-m-d");
    printf("%.2f", $d[$hoje]["por_usuario"]["comum"] ?? 0);
  ' "$AREA/custos.json")"
  echo "    rodada ${r}: 20 chamadas de \$0,01 -> total registrado \$${TOT}"
  [ "$TOT" = "0.20" ] || RUINS=$((RUINS + 1))
done
check "20 gastos de \$0,01 somam exatamente \$0,20" "0" "$RUINS"

echo ""
if [ "$FAILED" -eq 0 ]; then
  echo "PASS - Estado em arquivo (Total: ${CHECKS} checks, 0 failed.)"; exit 0
else
  echo "FAIL - Estado em arquivo (Total: ${CHECKS} checks, ${FAILED} failed.)"; exit 1
fi
