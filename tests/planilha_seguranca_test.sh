#!/usr/bin/env bash
# Planilha: o que vai no caminho da API do Google é conferido antes.
#
# ler_planilha e escrever_planilha montavam a URL assim:
#   https://sheets.googleapis.com/v4/spreadsheets/{sheet_id}/values/{intervalo}
# com os dois pedaços vindos de fora, sem conferência. O cURL normaliza "../"
# no caminho, então o intervalo "../../OUTRO_ID/values/A1" virava uma chamada
# a OUTRA planilha. Toda pessoa compartilha a sua com a MESMA conta de
# serviço, então essa conta alcança a planilha de todo mundo: quem soubesse o
# ID de uma planilha alheia podia lê-la ou sobrescrevê-la.
#
# Esta suíte nunca fala com o Google. O que ela prova é que o pedido
# malformado é recusado ANTES de a conta de serviço ser consultada: com a
# conta de serviço não configurada (como no teste), um pedido válido chega
# ao aviso "ainda não foi configurada", e um inválido para antes, com a
# mensagem da validação.
#
# Uso: bash tests/planilha_seguranca_test.sh

source "$(dirname "${BASH_SOURCE[0]}")/lib.sh"
RAIZ="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"

subir_polaris 8892 || { echo "FALHA: fixture não subiu"; exit 1; }
trap derrubar_polaris EXIT
pg() { rm -f "$SEGREDOS/rate-limit.json"; polaris_post "$1" "$2"; }
ID_BOM="1AbCdEfGhIjKlMnOpQrStUvWxYz0123456789_-abc"

conectar() { # conectar <id da planilha>
  pg TOKEN_ADMIN "{\"acao\":\"salvar_conector_pessoal\",\"plataforma\":\"google_sheets\",\"campos\":{\"sheet_id\":\"$1\"}}" | campo ok
}
ler()      { pg TOKEN_ADMIN "{\"acao\":\"ler_planilha\",\"intervalo\":\"$1\"}" | campo erro; }
escrever() { pg TOKEN_ADMIN "{\"acao\":\"escrever_planilha\",\"intervalo\":\"$1\",\"valores\":$2}" | campo erro; }
NAO_CONF="A conta de serviço do Google Sheets ainda não foi configurada pelo admin."
INV_LER="Intervalo inválido. Use o formato A1:Z100 (ou Aba!A1:C9)."
INV_ESC="Intervalo inválido. Use o formato A1 ou A1:C9 (ou Aba!A1)."

echo "=== Sem planilha conectada nada muda ==="
check "ler sem conector: a mesma mensagem de sempre" "Você ainda não conectou uma planilha. Adicione o ID dela no conector \"Google Sheets\"." "$(ler 'A1:B2')"
check "escrever sem conector"                         "Você ainda não conectou uma planilha." "$(escrever 'A1' '[["x"]]')"

echo ""
echo "=== O ID da planilha ==="
check "conecta um ID bom" "true" "$(conectar "$ID_BOM")"
check "ID bom + intervalo bom chegam até a conta de serviço" "$NAO_CONF" "$(ler 'A1:B2')"
for ruim in "curto" "../../OUTRO/values/A1" "abc/def/ghi/jkl/mno/pqr/stu" "1AbCdEfGhIjKlMnOpQrStUvWx?x=1" "1AbCdEfGhIjKlMnOpQrStUv Wx"; do
  conectar "$ruim" > /dev/null
  check "ID ruim '${ruim:0:30}': ler recusa antes do Google"      "O ID da planilha no conector não parece válido. Copie de novo o ID da URL do Google Sheets." "$(ler 'A1')"
  check "ID ruim '${ruim:0:30}': escrever recusa antes do Google" "O ID da planilha no conector não parece válido. Copie de novo o ID da URL do Google Sheets." "$(escrever 'A1' '[["x"]]')"
done
conectar "$ID_BOM" > /dev/null

echo ""
echo "=== O intervalo: o que passa ==="
for bom in "A1" "A1:B2" "A1:Z100" "B:B" "A:C" "AA10:AB20" "Estoque!A1:C9" "Aba 2!B3" "Aba_1!A1"; do
  check "ler aceita '$bom'"      "$NAO_CONF" "$(ler "$bom")"
done
for bom in "A1" "A1:C9" "Estoque!A1"; do
  check "escrever aceita '$bom'" "$NAO_CONF" "$(escrever "$bom" '[["x",1,true,null]]')"
done

echo ""
echo "=== O intervalo: o que NÃO passa (nada chega ao Google) ==="
for ruim in "../../OUTRO_ID/values/A1" "../x" "A1/../../x" "A1?majorDimension=COLUMNS" "A1#frag" "A1:B2/values/C3" "A1%2F..%2F" "'Aba'!A1" "Aba!A1!B2" "A1:B2:C3" "1A" "" " " "A1 B2" "$(printf 'A%.0s' $(seq 1 70))" "Aba com nome muito longo para uma aba qualquer da planilha!A1"; do
  check "ler recusa '${ruim:0:34}'"      "$INV_LER" "$(ler "$ruim")"
  check "escrever recusa '${ruim:0:34}'" "$INV_ESC" "$(escrever "$ruim" '[["x"]]')"
done
check "intervalo que não é texto (lista)" "$INV_LER" "$(pg TOKEN_ADMIN '{"acao":"ler_planilha","intervalo":["A1"]}' | campo erro)"
check "intervalo que não é texto (número)" "$INV_LER" "$(pg TOKEN_ADMIN '{"acao":"ler_planilha","intervalo":5}' | campo erro)"

echo ""
echo "=== Os valores a escrever ==="
VAL="Valores inválidos: mande uma lista de linhas, cada uma com até 50 células de texto ou número."
check "valores bons passam"            "$NAO_CONF" "$(escrever 'A1' '[["a","b"],[1,2.5],[true,null]]')"
check "valores que não são lista"      "$VAL" "$(escrever 'A1' '"texto"')"
check "lista vazia"                    "$VAL" "$(escrever 'A1' '[]')"
check "linha que não é lista"          "$VAL" "$(escrever 'A1' '["a","b"]')"
check "célula que é objeto"            "$VAL" "$(escrever 'A1' '[[{"x":1}]]')"
check "célula que é lista"             "$VAL" "$(escrever 'A1' '[[["x"]]]')"
check "mais de 50 células por linha"   "$VAL" "$(escrever 'A1' "[[$(php -r 'echo implode(",", array_fill(0, 51, "1"));')]]")"
check "mais de 1000 linhas"            "$VAL" "$(escrever 'A1' "[$(php -r 'echo implode(",", array_fill(0, 1001, "[1]"));')]")"
check "célula de texto enorme"         "$VAL" "$(escrever 'A1' "[[\"$(php -r 'echo str_repeat("x", 2001);')\"]]")"

echo ""
echo "=== O código não montava a URL com variável solta ==="
check "nenhuma URL do Sheets interpola {\$intervalo} cru" "0" "$(grep -c 'spreadsheets/{\$sheetId}/values/{\$intervalo}' "$RAIZ/polaris.php")"
check "as duas chamadas (ler e escrever) usam rawurlencode" "2" "$(grep -c "rawurlencode(\$sheetId) . '/values/' . rawurlencode(\$intervalo)" "$RAIZ/polaris.php")"

resumo "Planilha: validação do caminho"
