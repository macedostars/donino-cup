#!/usr/bin/env bash
# Todo ponto de entrada precisa achar o polaris-secrets nas DUAS profundidades:
# na raiz (starspolaris.com/api/) sobe 2 níveis; num deploy em pasta separada
# (starspolaris.com/3.0/api/) sobe 3. Caminho fixo de 2 níveis faz o arquivo
# morrer calado fora da raiz — aconteceu com checkout_self_service.php,
# backup.php e fases.php, cada um descoberto por acaso, meses depois.
# Este teste é lexical de propósito: roda sem servidor e sem config real.
set -u
cd "$(dirname "$0")/.."
falhas=0
total=0

check() {
  total=$((total + 1))
  if [ "$2" = "$3" ]; then
    echo "  ok  - $1"
  else
    echo "FALHA: $1 (esperado='$2' obtido='$3')"
    falhas=$((falhas + 1))
  fi
}

echo "=== Cada entrada acha o config nas duas profundidades ==="

# Arquivos que ficam em api/ — sobem 2 (raiz) ou 3 (pasta separada) níveis
for arq in polaris.php conectores.php checkout_self_service.php backup.php fases.php; do
  raso=$(grep -c "__DIR__ \. '/\.\./\.\./polaris-secrets" "$arq" 2>/dev/null || true)
  fundo=$(grep -c "__DIR__ \. '/\.\./\.\./\.\./polaris-secrets" "$arq" 2>/dev/null || true)
  check "$arq procura 2 níveis acima" "sim" "$([ "$raso" -ge 1 ] && echo sim || echo nao)"
  check "$arq também procura 3 níveis acima" "sim" "$([ "$fundo" -ge 1 ] && echo sim || echo nao)"
done

# cadastro.php fica na RAIZ do site, não em api/ — sobe 1 ou 2 níveis
raso=$(grep -c "__DIR__ \. '/\.\./polaris-secrets" cadastro.php 2>/dev/null || true)
fundo=$(grep -c "__DIR__ \. '/\.\./\.\./polaris-secrets" cadastro.php 2>/dev/null || true)
check "cadastro.php procura 1 nível acima (fica na raiz do site)" "sim" "$([ "$raso" -ge 1 ] && echo sim || echo nao)"
check "cadastro.php também procura 2 níveis acima" "sim" "$([ "$fundo" -ge 1 ] && echo sim || echo nao)"

# O Core resolve pela própria função, que já cobre 4 profundidades
n=$(grep -c "polaris-secrets" api/core/identidade.php 2>/dev/null || true)
check "o Core resolve a pasta por função própria" "sim" "$([ "$n" -ge 1 ] && echo sim || echo nao)"

echo
echo "=== Nenhum caminho fixo de profundidade única sobrou ==="
for arq in polaris.php conectores.php checkout_self_service.php backup.php fases.php cadastro.php; do
  # um require direto com caminho literal, sem lista de candidatos, é o padrão ruim
  ruim=$(grep -cE "require(_once)?\(?\s*__DIR__ \. '/(\.\./)+polaris-secrets/config\.php'\s*\)?;" "$arq" 2>/dev/null || true)
  check "$arq não faz require direto de caminho fixo" "0" "$ruim"
done

echo
if [ "$falhas" -eq 0 ]; then
  echo "PASS - Profundidade do config em todas as entradas (Total: $total checks, 0 failed.)"
  exit 0
else
  echo "FALHOU - Profundidade do config (Total: $total checks, $falhas failed.)"
  exit 1
fi
