#!/usr/bin/env bash
# Piloto do dia e Vigia de serviços no painel de Agentes (Central Master).
#
# O que a tela promete e o teste guarda: lê o resumo e o estado (não dispara
# nada), mostra "sem fonte" em vez de zero fingido, e cada estado do vigia tem
# rótulo e cor próprios, de modo que "não configurado" nunca parece "no ar".
#
# Uso: bash tests/agentes_piloto_vigia_tela_test.sh

source "$(dirname "${BASH_SOURCE[0]}")/lib.sh"
RAIZ="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
FONTE="$RAIZ/index-integrado.html"
PILOTO="$(sed -n '/^function PilotoDoDia/,/^}/p' "$FONTE")"
VIGIA="$(sed -n '/^function VigiaServicos/,/^}/p' "$FONTE")"
VIEW="$(sed -n '/^function AgentesView/,/^}/p' "$FONTE")"

check "o piloto chama piloto_ver"                  "1" "$(echo "$PILOTO" | grep -c 'acao: "piloto_ver"')"
check "o vigia chama vigia_ver"                    "1" "$(echo "$VIGIA" | grep -c 'acao: "vigia_ver"')"
check "os dois estão no painel"                    "1|1" "$(echo "$VIEW" | grep -c '<PilotoDoDia ')|$(echo "$VIEW" | grep -c '<VigiaServicos ')"
check "rodar um agente recarrega piloto, vigia e caixa" "3" "$(echo "$VIEW" | grep -E '<(PilotoDoDia|VigiaServicos|CaixaTriagem) ' | grep -c 'versao={versaoCaixa}')"
check "leem o erro do servidor (não engolem)"      "2" "$(echo "$PILOTO"$'\n'"$VIGIA" | grep -c '.then(polarisJson)')"
check "nenhum dos dois dispara ação (só leitura)"  "0" "$(echo "$PILOTO"$'\n'"$VIGIA" | grep -cE 'acao: "(agentes_executar|agentes_status|agentes_salvar)')"
check "o piloto diz 'sem fonte' (não finge zero)"  "1" "$(echo "$PILOTO" | grep -c 'sem fonte de dados')"
check "piloto que ainda não rodou diz como rodar"  "1" "$(echo "$PILOTO" | grep -c 'O piloto ainda não rodou')"
check "as 5 situações do vigia têm rótulo"         "5" "$(sed -n '/^const VIGIA_ESTADO/p' "$FONTE" | grep -oE '(ok|degradado|fora|nao_configurado|sem_dados): \[' | wc -l | tr -d ' ')"
check "'Sem integração' é diferente de 'No ar'"    "sim" "$(sed -n '/^const VIGIA_ESTADO/p' "$FONTE" | grep -q 'nao_configurado: \["Sem integração", "faint"\]' && sed -n '/^const VIGIA_ESTADO/p' "$FONTE" | grep -q 'ok: \["No ar", "successDot"\]' && echo sim || echo nao)"
check "os estados que o servidor produz são todos conhecidos da tela" "degradado,fora,nao_configurado,ok" "$(grep -oE "'estado' => '(ok|degradado|fora|nao_configurado)'" "$RAIZ/polaris.php" | grep -oE "(ok|degradado|fora|nao_configurado)'$" | tr -d "'" | sort -u | paste -sd, -)"
check "texto de terceiros/serviço quebra linha"    "sim" "$(echo "$PILOTO"$'\n'"$VIGIA" | grep -c 'overflowWrap: "anywhere"' | awk '{print ($1>=2) ? "sim" : "nao"}')"

resumo "Piloto e Vigia na Central"
