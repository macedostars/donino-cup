#!/usr/bin/env bash
# O script que sobe o ecossistema — as regras que não podem voltar a quebrar.
#
# POR QUE ISTO EXISTE
#
# Este arquivo passou meses fora do repositório, numa máquina só. Era a
# única descrição executável de como o ecossistema inteiro sobe, e se
# aquela máquina falhasse, ninguém reconstruiria a ordem de partida, as
# portas e as variáveis. Agora está versionado — e o que entra no
# repositório ganha teste, senão volta a apodrecer em silêncio.
#
# As conferências abaixo são os quatro defeitos que a versão anterior
# tinha, cada um medido no arquivo real. Não testam se o Windows sobe o
# Docker (isso só a máquina dele responde); testam que o script não
# voltou a mentir nem a se atropelar.
#
# Uso: bash tests/arranque_ecossistema_test.sh

source "$(dirname "${BASH_SOURCE[0]}")/lib.sh"

ROOT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
BAT="$ROOT_DIR/ferramentas/subir-ecossistema.bat"

# Corpo = tudo depois do bloco CAMINHOS. É onde caminho absoluto não pode
# aparecer: o bloco de cima existe justamente para concentrá-los.
corpo() { sed -n '/--- COMPORTAMENTO/,$p' "$BAT"; }

# Só as linhas de CÓDIGO. Comentário em .bat começa com REM ou ::
#
# Isto não é detalhe: a primeira versão deste teste procurava a palavra
# "OPERACIONAL" no arquivo inteiro e falhava — por causa do comentário que
# explica que a versão ANTIGA imprimia essa palavra. O teste acusava o seu
# próprio texto explicativo. É a terceira vez que esta armadilha aparece no
# projeto, e a saída é sempre a mesma: medir o código, não o que fala sobre
# ele.
codigo() { grep -viE '^[[:space:]]*(REM|::)' "$BAT"; }

echo ""
echo "=== O arquivo existe e é o que diz ser ==="
check "o script está versionado" "sim" "$([ -f "$BAT" ] && echo sim || echo nao)"
check "declara as quatro etapas" "4" "$(grep -cE '^echo \[[0-9]/4\]' "$BAT")"

echo ""
echo "=== Troca de máquina é editar o topo, e mais nada ==="
# A versão anterior tinha c:\Users\User\... escrito em quatro lugares do
# corpo. Fora daquela máquina, o script não rodava — e não dizia por quê.
check "nenhum caminho absoluto de disco no corpo" "0" \
  "$(corpo | grep -ciE '[a-z]:\\\\[a-z]' || true)"
check "nenhum nome de usuário fixo no arquivo" "0" \
  "$(grep -ciE '\\\\Users\\\\[A-Za-z]' "$BAT" || true)"
check "nenhum caminho começa com letra de disco" "0" \
  "$(grep -cE '^set "DIR_[A-Z]+=[A-Za-z]:' "$BAT" || true)"
check "os quatro caminhos saem de variável" "4" \
  "$(grep -cE '^set "DIR_[A-Z]+=%' "$BAT")"
check "confere os caminhos antes de começar" "sim" \
  "$(grep -q 'nao achei' "$BAT" && echo sim || echo nao)"

echo ""
echo "=== Um nome por coisa ==="
# POLARIS_API_URL quer dizer OUTRA coisa no PHP (a API do Railway), e aqui
# o .env é compartilhado com ele. Ver jogos/server/polaris-auth.js no
# repositório Polaris-live-location.
check "usa POLARIS_PHP_URL" "sim" \
  "$(grep -q 'POLARIS_PHP_URL=' "$BAT" && echo sim || echo nao)"
check "não grava POLARIS_API_URL no .env" "0" \
  "$(grep -c 'POLARIS_API_URL=' "$BAT" || true)"

echo ""
echo "=== Os dois consumidores do .env não se atropelam ==="
# O defeito: os passos 1 e 2 testavam "if not exist .env" na MESMA pasta.
# O passo 1 criava o arquivo, o passo 2 via que existia e pulava — então
# as três variáveis dos jogos nunca eram escritas, nunca.
check "o bloco dos jogos testa por VARIÁVEL, não por arquivo" "3" \
  "$(grep -c 'findstr /B /C:' "$BAT")"
check "e as três variáveis dos jogos estão cobertas" "sim" \
  "$(for v in POLARIS_PHP_URL PORT ALLOWED_ORIGINS; do grep -q "findstr /B /C:\"$v=\"" "$BAT" || { echo nao; exit; }; done; echo sim)"

echo ""
echo "=== Não declara vitória sem medir ==="
# A versão anterior imprimia "SISTEMA INTEGRADO OPERACIONAL" mesmo com
# tudo quebrado. Quem lê aquilo e acredita perde a tarde.
check "não há frase de sucesso incondicional" "0" \
  "$(codigo | grep -ciE 'OPERACIONAL|TUDO (PRONTO|OK)|SUCESSO' || true)"
check "cada porta é perguntada ao sistema" "6" \
  "$(grep -c '^call :conferir' "$BAT")"
check "a conferência distingue ok de fora do ar" "sim" \
  "$(grep -q 'FORA' "$BAT" && echo sim || echo nao)"

echo ""
echo "=== O que ele NÃO sobe está escrito ==="
# Jogos, chamadas e OpenWA sobem; o live-location não. Isso explica
# sozinho por que a chamada entre redes nunca foi exercitada.
check "diz que o live-location fica de fora" "sim" \
  "$(grep -qi 'live-location.*4000\|4000.*nao sobe\|nao sobe por aqui' "$BAT" && echo sim || echo nao)"

echo ""
echo "=== Os riscos ficam escritos onde a pessoa lê ==="
check "avisa sobre volume anônimo do banco" "sim" \
  "$(grep -qi 'volume NOMEADO' "$BAT" && echo sim || echo nao)"
check "avisa que o túnel é cifrado, não controlado" "sim" \
  "$(grep -qi 'nao e CONTROLADO' "$BAT" && echo sim || echo nao)"
# Cadeia longa COM letra e dígito misturados — uma fileira de traços de
# separador não é chave, e a primeira versão deste teste achava que era.
check "nenhuma chave ou senha de verdade no arquivo" "0" \
  "$(grep -ciE 'owa_k[0-9a-z_]{4,}|ngrok-free\.dev|[A-Za-z0-9_-]*[A-Za-z][A-Za-z0-9_-]*[0-9][A-Za-z0-9_-]{30,}' "$BAT" || true)"

resumo "Arranque do ecossistema"
