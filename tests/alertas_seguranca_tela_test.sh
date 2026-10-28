#!/usr/bin/env bash
# Alertas de segurança na Central Master — a tela que faltava.
#
# Em 20/10/2026 o aviso de força bruta saiu do sino de todo mundo (ele traz
# o IP de quem tentou, dado de terceiro). A ação ver_alertas_seguranca foi
# criada para o dono lê-los, e nenhuma tela a chamava: o alerta sumiu do
# sino e não aparecia em lugar nenhum. O backend é coberto por
# alerta_seguranca_test.sh; esta suíte cobre o que faltava, a ponta da tela.
#
# Três camadas:
#  1. a aba existe na Central e chama a ação certa (e a ação saiu da lista
#     de ações sem tela);
#  2. a lógica da tela (de onde sai o IP, quem é reincidente), extraída do
#     próprio index-integrado.html e executada no Node — inclusive o cartão
#     antigo, gravado antes de existir a marca "origem";
#  3. o que o servidor entrega à tela: só o Master, só alertas, mais recente
#     primeiro, com os campos que a tela lê.
#
# Uso: bash tests/alertas_seguranca_tela_test.sh

source "$(dirname "${BASH_SOURCE[0]}")/lib.sh"
RAIZ="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
FONTE="$RAIZ/index-integrado.html"

echo "=== A aba existe e chama a ação ==="
check "a aba está registrada na Central Master" "1" "$(grep -c 'key: "alertasSeguranca"' "$FONTE")"
# Dentro da própria tela: o Painel (leitura) também conta os alertas.
check "a tela chama ver_alertas_seguranca"      "1" "$(sed -n '/^function AlertasSegurancaView/,/^}/p' "$FONTE" | grep -c 'acao: "ver_alertas_seguranca"')"
check "a ação saiu da lista de ações sem tela"  "0" "$(grep -c '^ver_alertas_seguranca$' "$RAIZ/tests/acoes-sem-tela.txt")"
check "a tela lê o erro do servidor (não engole)" "1" "$(sed -n '/^function AlertasSegurancaView/,/^}/p' "$FONTE" | grep -c 'polarisJson(resp)')"

echo ""
echo "=== A lógica da tela, extraída do próprio arquivo ==="
SAIDA="$(FONTE="$FONTE" node - <<'JS'
const fs = require('fs');
const src = fs.readFileSync(process.env.FONTE, 'utf8');
const i = src.indexOf('function ipDoAlerta(alerta) {');
const f = src.indexOf('function AlertasSegurancaView', i);
if (i < 0 || f < 0) { console.log('SEM_LOGICA'); process.exit(0); }
const { ipDoAlerta, resumirAlertasSeguranca } = new Function(src.slice(i, f) + '\nreturn { ipDoAlerta, resumirAlertasSeguranca };')();
const novo = { id: 'n1', origem: 'bruteforce:203.0.113.7', mensagem: 'O IP 203.0.113.7 errou o token 10 vezes.' };
const antigo = { id: 'n0', mensagem: 'O IP 198.51.100.23 errou o token 5 vezes em menos de 5 minutos.' };
const sem = { id: 'x', mensagem: 'Sem endereço nenhum.' };
console.log('novo=' + ipDoAlerta(novo));
console.log('antigo=' + ipDoAlerta(antigo));
console.log('sem=' + ipDoAlerta(sem));
console.log('vazio=' + ipDoAlerta(null));
console.log('origemVazia=' + ipDoAlerta({ origem: 'bruteforce:', mensagem: 'O IP 192.0.2.9 tentou.' }));
const r = resumirAlertasSeguranca([novo, { ...novo, id: 'n3' }, antigo]);
console.log('resumo=' + JSON.stringify([r.total, r.ips, r.porIp['203.0.113.7'], r.porIp['198.51.100.23']]));
console.log('resumoVazio=' + JSON.stringify(resumirAlertasSeguranca([])));
console.log('resumoNull=' + JSON.stringify(resumirAlertasSeguranca(null)));
JS
)"
check "a lógica existe no arquivo"                     "sim" "$(echo "$SAIDA" | grep -q SEM_LOGICA && echo nao || echo sim)"
check "IP vem da origem 'bruteforce:<ip>'"             "novo=203.0.113.7" "$(echo "$SAIDA" | grep '^novo=')"
check "cartão antigo (sem origem): IP lido da mensagem" "antigo=198.51.100.23" "$(echo "$SAIDA" | grep '^antigo=')"
check "sem IP em lugar nenhum: 'desconhecido'"         "sem=desconhecido" "$(echo "$SAIDA" | grep '^sem=')"
check "alerta nulo não quebra"                         "vazio=desconhecido" "$(echo "$SAIDA" | grep '^vazio=')"
check "origem vazia cai na mensagem"                   "origemVazia=192.0.2.9" "$(echo "$SAIDA" | grep '^origemVazia=')"
check "resumo: 3 alertas, 2 IPs, o primeiro reincidente" 'resumo=[3,2,2,1]' "$(echo "$SAIDA" | grep '^resumo=')"
check "resumo de lista vazia"                          'resumoVazio={"total":0,"ips":0,"porIp":{}}' "$(echo "$SAIDA" | grep '^resumoVazio=')"
check "resumo de nulo"                                 'resumoNull={"total":0,"ips":0,"porIp":{}}' "$(echo "$SAIDA" | grep '^resumoNull=')"

echo ""
echo "=== O que o servidor entrega à tela ==="
subir_polaris 8897 || { echo "FALHA: fixture não subiu"; exit 1; }
trap derrubar_polaris EXIT
cat > "$SEGREDOS/notificacoes.json" <<'JSON'
[
  {"id":"n0","titulo":"Possível ataque de força bruta","mensagem":"O IP 198.51.100.23 errou o token 5 vezes em menos de 5 minutos.","tipo":"urgente","ts":1756000000,"lida_por":[]},
  {"id":"n1","titulo":"Possível ataque de força bruta","mensagem":"O IP 203.0.113.7 errou o token 10 vezes em menos de 5 minutos.","tipo":"urgente","somente_master":true,"origem":"bruteforce:203.0.113.7","ts":1757000000,"lida_por":[]},
  {"id":"n2","titulo":"Aviso normal","mensagem":"Isso é pra todo mundo","tipo":"aviso","ts":1757000001,"lida_por":[]}
]
JSON
RESP="$(polaris_post TOKEN_MASTER '{"acao":"ver_alertas_seguranca"}')"
check "o Master recebe ok"                       "true" "$(echo "$RESP" | campo ok)"
check "só os dois alertas, o aviso normal não"   "2" "$(echo "$RESP" | php -r '$d=json_decode(stream_get_contents(STDIN),true); echo count($d["alertas"] ?? []);')"
check "mais recente primeiro (n1 antes de n0)"   "n1,n0" "$(echo "$RESP" | php -r '$d=json_decode(stream_get_contents(STDIN),true); echo implode(",", array_column($d["alertas"], "id"));')"
check "cada alerta traz os campos que a tela lê" "ok" "$(echo "$RESP" | php -r '$d=json_decode(stream_get_contents(STDIN),true); foreach ($d["alertas"] as $a) foreach (["id","titulo","mensagem","origem","ts"] as $k) if (!array_key_exists($k,$a)) { echo "falta $k"; exit; } echo "ok";')"
check "o ts vem em segundos (a tela multiplica por 1000)" "1757000000" "$(echo "$RESP" | php -r '$d=json_decode(stream_get_contents(STDIN),true); echo $d["alertas"][0]["ts"];')"
for quem in TOKEN_ADMIN TOKEN_COMUM; do
  CORPO="$(polaris_post "$quem" '{"acao":"ver_alertas_seguranca"}')"
  check "$quem é recusado" "1" "$(echo "$CORPO" | grep -c 'Restrito ao Master Admin')"
  check "$quem não recebe IP" "0" "$(echo "$CORPO" | grep -c '203.0.113.7\|198.51.100.23')"
done
echo '[]' > "$SEGREDOS/notificacoes.json"
check "sem alertas: lista vazia, não erro" "true|0" "$(polaris_post TOKEN_MASTER '{"acao":"ver_alertas_seguranca"}' | php -r '$d=json_decode(stream_get_contents(STDIN),true); echo var_export($d["ok"] ?? null, true)."|".count($d["alertas"] ?? [1]);' | sed 's/true/true/')"

resumo "Alertas de segurança na Central Master"
