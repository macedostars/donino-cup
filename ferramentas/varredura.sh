#!/usr/bin/env bash
# Varredura de saúde e segurança — leve, sem instalar nada.
#
# POR QUE NÃO É CodeQL
# O CodeQL não analisa PHP. As linguagens que ele cobre não incluem PHP, e
# o backend deste projeto é 7.700 linhas de PHP. O front é JSX embutido
# num .html, que o extrator de JavaScript também não lê. Ligar o CodeQL
# aqui daria uma marca verde bonita e zero análise — pior que não ter, por
# dar sensação de cobertura.
#
# O que substitui, e é honesto: o linter nativo do próprio PHP (php -l),
# mais uma varredura dirigida aos riscos QUE ESTE PROJETO JÁ TEVE.
#
# Uso: bash ferramentas/varredura.sh
set -uo pipefail
RAIZ="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
cd "$RAIZ"
FALHAS=0
falhou() { echo "  FALHA: $*"; FALHAS=$((FALHAS+1)); }
ok()     { echo "  ok  - $*"; }

echo "=== 1. Sintaxe de todo PHP (php -l) ==="
# Erro de sintaxe no polaris.php derruba a API inteira com 500 e corpo
# vazio — foi assim que a v12 caiu, e não havia nada que pegasse antes do
# upload. É a conferência mais barata e de maior retorno do arquivo.
#
# Sim, o tests/run_all.sh já roda php -l. A repetição é de propósito: os
# dois jobs do CI rodam em paralelo e em máquinas separadas, e o de saúde
# precisa reprovar sozinho mesmo que o de testes nem chegue a começar.
# Custa dois segundos.
N=0
while IFS= read -r arq; do
  N=$((N+1))
  SAIDA=$(php -l "$arq" 2>&1) || falhou "$arq — $(echo "$SAIDA" | head -1)"
done < <(find . -name "*.php" -not -path "./node_modules/*" -not -path "./.git/*")
[ "$FALHAS" -eq 0 ] && ok "$N arquivos PHP, nenhum erro de sintaxe"

echo ""
echo "=== 2. Nenhum segredo versionado ==="
# config.php guarda chaves reais e mora FORA da raiz web, em produção.
# Se um dia ele aparecer no repositório, é vazamento — e repositório
# privado não conserta chave exposta, só adia o estrago.
if git ls-files --error-unmatch config.php >/dev/null 2>&1; then
  falhou "config.php está versionado — ele guarda chaves reais"
else
  ok "config.php não está no repositório"
fi
# Padrões de credencial real em arquivo versionado. Os arquivos de teste
# usam chaves de brinquedo declaradas em tests/lib.sh, e ficam de fora.
VAZOU=$(git grep -InE "(APP_USR-[0-9]{6,}|sk_live_[A-Za-z0-9]{10,}|AIza[0-9A-Za-z_-]{30,}|-----BEGIN [A-Z ]*PRIVATE KEY-----)" -- . ':!tests/*' 2>/dev/null | head -5)
if [ -n "$VAZOU" ]; then falhou "possível credencial real versionada:"; echo "$VAZOU" | sed 's/^/      /'
else ok "nenhum padrão de credencial real encontrado"; fi

echo ""
echo "=== 3. Funções perigosas ==="
# Não é proibição: é inventário. eval/exec/system num código que recebe
# entrada de usuário é onde execução remota nasce. A conta tem que ser
# conhecida e não pode crescer sem alguém notar.
PERIGO=$(git grep -InE "(^|[^>[:alnum:]_])(eval|shell_exec|passthru|popen|proc_open|exec|system)[[:space:]]*\(" -- "*.php" 2>/dev/null | grep -vE "^[^:]+:[0-9]+:\s*(//|\*|#)" | wc -l | tr -d " ")
echo "  inventário: $PERIGO ocorrência(s) de eval/exec/system em PHP"
if [ "$PERIGO" -gt 0 ]; then git grep -InE "(^|[^>[:alnum:]_])(eval|shell_exec|passthru|popen|proc_open|exec|system)[[:space:]]*\(" -- "*.php" 2>/dev/null | grep -vE "^[^:]+:[0-9]+:\s*(//|\*|#)" | head -5 | sed "s/^/      /"; fi
# unserialize em entrada de usuário é a porta clássica de injeção de objeto
UNSER=$(git grep -InE "unserialize\s*\(\s*\\\$" -- "*.php" 2>/dev/null | wc -l | tr -d ' ')
if [ "$UNSER" -gt 0 ]; then falhou "unserialize() sobre variável — porta de injeção de objeto"; else ok "nenhum unserialize() sobre variável"; fi

echo ""
echo "=== 4. O compilado gera e passa nas travas ==="
# O compilar-index.js já se recusa a gravar se DOMContentLoaded sumir,
# se sobrar Babel, se o <script> ficar desbalanceado ou se aparecer
# caminho absoluto. Rodar aqui é o que impede que um commit que não
# compila chegue ao servidor — já derrubou o 3.0 uma vez.
if node ferramentas/compilar-index.js index-integrado.html /tmp/ci-index.html > /tmp/ci-compila.log 2>&1; then
  ok "index.html compila e passa nas travas do compilador"
else
  falhou "o compilado não passou: $(tail -2 /tmp/ci-compila.log | tr '\n' ' ')"
fi

echo ""
echo "=== 5. O pacote de implantação fecha ==="
# O montador se recusa a fechar se algum arquivo de que o pacote depende
# não estiver nem no zip nem declarado como já no servidor. Foi a falta
# do estado.php que derrubou a raiz na v12.
if node ferramentas/montar-pacote.js ci /tmp/ci-pacote > /tmp/ci-pacote.log 2>&1; then
  ok "pacote monta com todas as dependências cobertas"
else
  falhou "o pacote não fecha: $(grep -A3 RECUSADA /tmp/ci-pacote.log | tail -3 | tr '\n' ' ')"
fi
rm -rf /tmp/ci-pacote /tmp/ci-index.html

echo ""
if [ "$FALHAS" -eq 0 ]; then echo "VARREDURA OK — nenhuma falha"; exit 0
else echo "VARREDURA FALHOU — $FALHAS problema(s)"; exit 1; fi
