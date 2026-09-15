#!/usr/bin/env bash
# O nome do dono no PROMPT DE SISTEMA.
#
# POR QUE ESTE TESTE É SEPARADO DO nome_do_dono_test.sh
# Lá o assunto é texto de tela: tirar o nome é troca de palavra. Aqui o
# nome NÃO é enfeite — ele é o que separa três níveis de acesso. Até
# 15/09/2026 o prompt do assinante comum dizia, com estas palavras:
#
#   "diga com naturalidade que isso é uma informação que só o Sérgio
#    pode fornecer"
#
# Isso é instrução direta pro Polaris falar o nome do dono em voz alta
# pra qualquer assinante. E tirar a palavra deixando o resto produziria
# "uma pessoa autorizada por a usar o Polaris" — frase quebrada e regra
# desmontada. A troca certa é pelo PAPEL: "o fundador".
#
# O QUE ESTE TESTE GARANTE
# 1. O nome só aparece no ramo de quem já sabe quem ele é: ele mesmo.
# 2. As regras de acesso continuam inteiras — o que mudou foi o
#    substantivo, não o que cada nível pode ver.
# 3. O rótulo do histórico leva o nome de QUEM FALA. Ele era fixo em
#    "- Sérgio:" e valia pra todo mundo: o texto de um assinante voltava
#    ao modelo carimbado com o nome do dono. Além de vazar, mentia.
#
# Uso: bash tests/nome_no_prompt_test.sh
set -uo pipefail
source "$(dirname "${BASH_SOURCE[0]}")/lib.sh"

RAIZ="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
PHP="$RAIZ/polaris.php"
NOME='Sérgio'

# Os três ramos de identidade, isolados um a um. Medir no arquivo inteiro
# não serve: o nome PODE existir no ramo do dono, e uma busca larga não
# sabe distinguir "está no lugar certo" de "vazou".
# Âncora na COLUNA 0. O bloco de identidade está no nível de topo; há
# outro `if ($currentUserIsMasterAdmin)` INDENTADO, dentro do dashboard
# executivo, que vem ANTES no arquivo. Sem o ^, o awk pegava aquele e a
# conferência media o bloco errado — foi assim que este teste falhou na
# primeira execução, com o código já certo. É a terceira vez que esta
# mesma família de erro aparece: o medidor achando a primeira ocorrência
# em vez da do bloco certo.
ramo() { awk "/^$1/,/^} elseif|^} else|^}$/" "$PHP" | head -"${2:-6}"; }

echo "=== O nome só existe no ramo de quem já sabe quem ele é ==="
check "o ramo do Master Admin mantém o nome" "1" \
  "$(ramo 'if \(\$currentUserIsMasterAdmin\) \{' 8 | grep -c "falando com ${NOME} Henrique")"
check "o ramo do admin comum NÃO tem o nome"  "0" \
  "$(ramo '} elseif \(\$currentUserIsAdmin\) \{' 8 | grep -v '^[[:space:]]*//' | grep -c "${NOME}")"
check "o ramo do assinante NÃO tem o nome"    "0" \
  "$(awk '/uma pessoa autorizada pelo fundador/{print; exit}' "$PHP" | grep -c "${NOME}")"

echo ""
echo "=== E o corpo do prompt, que é o MESMO pra todo mundo ==="
# Esta é a conferência que mais importa: o systemPrompt é montado uma vez
# e serve os três níveis. Nome no corpo comum = nome pra qualquer um.
CORPO="$(awk '/^\$systemPrompt = <<<PROMPT/,/^PROMPT;/' "$PHP")"
check "o corpo comum não nomeia o dono"       "0" \
  "$(printf '%s' "$CORPO" | grep -c "${NOME}")"
check "ele fala do papel"                     "1" \
  "$(printf '%s' "$CORPO" | grep -c 'do fundador e CEO da Macedo Stars')"
check "o bloco de fatos virou QUEM É O FUNDADOR" "1" \
  "$(printf '%s' "$CORPO" | grep -c 'QUEM É O FUNDADOR')"
# O nome entra por uma variável que só é preenchida pro dono.
check "a linha do nome é condicional ao dono" "1" \
  "$(grep -c '\$linhaNomeDoFundador = \$currentUserIsMasterAdmin ?' "$PHP")"
check "e o corpo só a interpola"              "1" \
  "$(printf '%s' "$CORPO" | grep -c '{\$linhaNomeDoFundador}')"

echo ""
echo "=== As regras de acesso sobreviveram inteiras ==="
# O risco de trocar palavra dentro de regra é apagar a regra junto. Cada
# uma destas é uma proteção que existia ANTES e tem que continuar.
check "o admin comum continua não sendo o fundador" "1" \
  "$(grep -c 'autorizado pelo fundador (mas NÃO é o fundador)' "$PHP")"
check "o assinante continua barrado do financeiro" "1" \
  "$(grep -c 'só o fundador pode fornecer' "$PHP")"
check "e agora há proibição explícita de dizer o nome" "1" \
  "$(grep -c 'NUNCA diga o nome do fundador' "$PHP")"
check "o sigilo da quinta linha continua de pé"    "1" \
  "$(grep -c 'DNL Luxury — informação sigilosa' "$PHP")"

echo ""
echo "=== O histórico leva o nome de QUEM FALA ==="
# Rodado de verdade: extrai a função do arquivo e executa. Grep aqui
# provaria que o texto mudou, não que o comportamento mudou.
SAIDA="$(php -r '
  $src = file_get_contents($argv[1]);
  preg_match("/function polaris_memory_to_text.*?\n}/s", $src, $m);
  eval($m[0]);
  $h = [["role"=>"user","content"=>"oi"],["role"=>"assistant","content"=>"olá"]];
  echo (strpos(polaris_memory_to_text($h, "Maria"), "- Maria: oi") !== false) ? "ok" : "NAO";
' "$PHP")"
check "com Maria falando, o rótulo diz Maria" "ok" "$SAIDA"
check "o rótulo não é mais fixo no nome do dono" "0" \
  "$(grep -c '"- Sérgio: "' "$PHP")"
check "e quem chama passa o nome de quem fala"   "1" \
  "$(grep -c 'polaris_memory_to_text(polaris_read_memory(), \$nomeUsuarioAtual' "$PHP")"
# A ordem importa: variável em PHP não é elevada como função. A primeira
# versão desta mudança lia $nomeUsuarioAtual três linhas ANTES de ele
# existir — não estourava, só devolvia 'Pessoa' calado, com um warning.
LINHA_NOME="$(grep -n '^\$nomeUsuarioAtual = ' "$PHP" | head -1 | cut -d: -f1)"
LINHA_USO="$(grep -n '^\$memoryText = polaris_memory_to_text' "$PHP" | head -1 | cut -d: -f1)"
check "o nome é definido ANTES de ser usado" "sim" \
  "$([ "$LINHA_NOME" -lt "$LINHA_USO" ] && echo sim || echo "NAO (definido em $LINHA_NOME, usado em $LINHA_USO)")"

resumo "Nome no prompt de sistema"
