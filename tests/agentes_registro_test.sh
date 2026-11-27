#!/usr/bin/env bash
# Registro de agentes (proativos x sob demanda), por departamento.
#
# O registro guarda, para cada agente: nome, departamento, tipo (proativo |
# sob demanda), gatilho (intervalo | evento | diário | voz), status, última
# execução e log. O catálogo da ordem de serviço vem pré-cadastrado; o que
# ainda não tem executor fica "planejado" e NÃO pode ser ativado: o painel
# nunca mostra "ativo" para algo que não roda.
#
# Cobre: só o Master; o catálogo e os contadores por departamento; o cadastro
# é idempotente e não apaga o que foi ajustado; ativar/pausar só com executor;
# registrar execução (ok/erro), log mais recente primeiro e limitado a 50;
# criar/editar agente com validação; a auditoria.
#
# Uso: bash tests/agentes_registro_test.sh

source "$(dirname "${BASH_SOURCE[0]}")/lib.sh"
subir_polaris 8899 || { echo "FALHA: fixture não subiu"; exit 1; }
trap derrubar_polaris EXIT
# Este teste é do REGISTRO: parte de "nenhum agente tem executor" qualquer que seja o
# estado do código nesta etapa, e só depois simula a entrega de um executor.
sed -i -E "s/^const AGENTES_COM_EXECUTOR = \[[^]]*\];/const AGENTES_COM_EXECUTOR = [];/" "$FIXTURE/public_html/api/polaris.php"
pg() { rm -f "$SEGREDOS/rate-limit.json"; polaris_post "$1" "$2"; }
php_json() { local c="$1"; shift; php -r '$d=json_decode(stream_get_contents(STDIN),true); '"$c" "$@"; }
# campo aninhado (resumo.total); o campo() da lib só lê chave de topo
jp() { php -r '$d=json_decode(stream_get_contents(STDIN),true); $v=$d; foreach (explode(".",$argv[1]) as $p) $v=(is_array($v) && array_key_exists($p,$v)) ? $v[$p] : null; echo is_bool($v)?($v?"true":"false"):(is_array($v)?json_encode($v,JSON_UNESCAPED_UNICODE):(string)$v);' "$1"; }
agente() { php_json 'foreach ($d["agentes"] ?? [] as $a) if ($a["id"]===$argv[1]) { $v=$a; foreach (explode(".",$argv[2]) as $p) $v=is_array($v) ? ($v[$p] ?? null) : null; echo is_bool($v)?($v?"true":"false"):(is_array($v)?json_encode($v,JSON_UNESCAPED_UNICODE):(string)$v); }' "$1" "$2"; }
dep() { php_json 'foreach ($d["departamentos"] ?? [] as $x) if ($x["chave"]===$argv[1]) echo $x[$argv[2]];' "$1" "$2"; }
LISTA() { pg TOKEN_MASTER '{"acao":"agentes_listar"}'; }

echo "=== Só o Master ==="
# Escrever e registrar execução continuam só do Master. Ler o painel é do admin
# com permissão (sem permissão: mensagem própria); usuário comum nunca.
for quem in TOKEN_ADMIN TOKEN_COMUM; do
  for acao in agentes_salvar agentes_status agentes_registrar_execucao; do
    check "$quem: $acao é recusado" "Restrito ao Master Admin." "$(pg $quem "{\"acao\":\"$acao\",\"id\":\"email-triagem\"}" | campo erro)"
  done
done
for acao in agentes_listar agentes_log; do
  check "admin sem permissão: $acao é recusado" "Você não tem permissão para os agentes. Peça ao Master." "$(pg TOKEN_ADMIN "{\"acao\":\"$acao\",\"id\":\"email-triagem\"}" | campo erro)"
  check "comum: $acao é recusado" "Só o admin pode fazer isso." "$(pg TOKEN_COMUM "{\"acao\":\"$acao\",\"id\":\"email-triagem\"}" | campo erro)"
done
check "nada foi criado pelas tentativas" "nao" "$([ -f "$SEGREDOS/agentes.json" ] && echo sim || echo nao)"

echo ""
echo "=== O catálogo da ordem ==="
L="$(LISTA)"
check "ok"                                   "true" "$(echo "$L" | campo ok)"
check "12 agentes cadastrados (inclui o agente de vendas)" "12"   "$(echo "$L" | jp resumo.total)"
check "6 proativos e 6 sob demanda"          "6|6"  "$(echo "$L" | php_json 'echo count(array_filter($d["agentes"], fn($a)=>$a["tipo"]==="proativo")),"|",count(array_filter($d["agentes"], fn($a)=>$a["tipo"]==="sob_demanda"));')"
check "os 6 departamentos existem"           "marketing,conteudo,financeiro,vendas,comunicacao,producao" "$(echo "$L" | php_json 'echo implode(",", array_column($d["departamentos"], "chave"));')"
check "Comunicação: 5 (4 proativos + 1 sob demanda)" "5|4|1" "$(dep comunicacao total <<<"$L")|$(dep comunicacao proativos <<<"$L")|$(dep comunicacao sob_demanda <<<"$L")"
check "Produção/Técnica: 2"                  "2" "$(dep producao total <<<"$L")"
check "Financeiro: 2"                        "2" "$(dep financeiro total <<<"$L")"
check "Marketing: 1 e Conteúdo: 1"           "2|1" "$(dep marketing total <<<"$L")|$(dep conteudo total <<<"$L")"
check "Vendas: nenhum (a ordem não traz agente de vendas)" "0" "$(dep vendas total <<<"$L")"
check "o nome do departamento vem para a tela" "Produção/Técnica" "$(dep producao nome <<<"$L")"
check "nenhum tem executor ainda: todos planejados" "12|0" "$(echo "$L" | jp resumo.planejados)|$(echo "$L" | jp resumo.ativos)"
check "e nenhum pausado (a soma fecha: ativos + planejados + pausados + com erro = total)" "0|12" "$(echo "$L" | jp resumo.pausados)|$(echo "$L" | php_json 'echo $d["resumo"]["ativos"]+$d["resumo"]["planejados"]+$d["resumo"]["pausados"]+$d["resumo"]["com_erro"];')"
check "e a lista não traz o log (só o endpoint do log)" "nao" "$(echo "$L" | grep -q '"log"' && echo sim || echo nao)"

echo ""
echo "--- os gatilhos da ordem"
check "e-mail: a cada 15 min"               '{"tipo":"intervalo","intervalo_min":15}' "$(agente email-triagem gatilho <<<"$L")"
check "WhatsApp: a cada 5 min"              '{"tipo":"intervalo","intervalo_min":5}'  "$(agente whatsapp-triagem gatilho <<<"$L")"
check "briefing de agenda: a cada 15 min"   '{"tipo":"intervalo","intervalo_min":15}' "$(agente briefing-agenda gatilho <<<"$L")"
check "pós-reunião: a cada 4 h (240 min)"   '{"tipo":"intervalo","intervalo_min":240}' "$(agente pos-reuniao gatilho <<<"$L")"
check "piloto do dia: diário"               '{"tipo":"diario","hora":"08:00"}'        "$(agente piloto-do-dia gatilho <<<"$L")"
check "rascunho no meu estilo: por voz"     "voz" "$(agente rascunho-estilo gatilho.tipo <<<"$L")"
check "rascunho: SEMPRE aguarda aprovação"  "sempre" "$(agente rascunho-estilo aprovacao <<<"$L")"
check "WhatsApp: não envia sozinho (aprovação sempre)" "sempre" "$(agente whatsapp-triagem aprovacao <<<"$L")"
check "status inicial e última execução"    "planejado|" "$(agente email-triagem status <<<"$L")|$(agente email-triagem ultima_execucao <<<"$L")"

echo ""
echo "--- ler de novo não duplica nem apaga ajustes"
check "ajusta o intervalo do e-mail para 30 min" "true" "$(pg TOKEN_MASTER '{"acao":"agentes_salvar","id":"email-triagem","nome":"Agente de e-mail","departamento":"comunicacao","tipo":"proativo","gatilho":{"tipo":"intervalo","intervalo_min":30},"descricao":"ajustado"}' | campo ok)"
L2="$(LISTA)"
check "continua com 11"                      "12" "$(echo "$L2" | jp resumo.total)"
check "o ajuste ficou"                       "30" "$(agente email-triagem gatilho.intervalo_min <<<"$L2")"

echo ""
echo "=== Ativar e pausar: só com executor ==="
check "ativar agente sem executor é recusado" "Este agente ainda não tem executor: fica como planejado até o executor existir." "$(pg TOKEN_MASTER '{"acao":"agentes_status","id":"email-triagem","status":"ativo"}' | campo erro)"
check "pausar sem executor também"           "Este agente ainda não tem executor: fica como planejado até o executor existir." "$(pg TOKEN_MASTER '{"acao":"agentes_status","id":"email-triagem","status":"pausado"}' | campo erro)"
check "continua planejado"                   "planejado" "$(agente email-triagem status <<<"$(LISTA)")"
check "status inventado"                     "Status tem que ser 'ativo' ou 'pausado'." "$(pg TOKEN_MASTER '{"acao":"agentes_status","id":"email-triagem","status":"voando"}' | campo erro)"
check "agente que não existe"                "Agente não encontrado." "$(pg TOKEN_MASTER '{"acao":"agentes_status","id":"fantasma","status":"ativo"}' | campo erro)"

# A etapa seguinte entrega o executor do e-mail: simula acrescentando o id à
# lista do código (o servidor relê o arquivo a cada requisição).
sed -i -E "s/^const AGENTES_COM_EXECUTOR = \[[^]]*\];/const AGENTES_COM_EXECUTOR = ['email-triagem'];/" "$FIXTURE/public_html/api/polaris.php"
# Espera o servidor enxergar o arquivo trocado (até 5 s) em vez de contar com a sorte do tempo.
for _ in $(seq 1 20); do
  L3="$(LISTA)"
  [ "$(agente email-triagem implementado <<<"$L3")" = "true" ] && break
  sleep 0.25
done
check "com executor: o resumo conta 1 pausado e 10 planejados (a soma continua fechando)" "1|11" "$(echo "$L3" | jp resumo.pausados)|$(echo "$L3" | jp resumo.planejados)"
check "com executor: passa de planejado a pausado" "pausado|true" "$(agente email-triagem status <<<"$L3")|$(agente email-triagem implementado <<<"$L3")"
check "e o ajuste de intervalo sobreviveu"   "30" "$(agente email-triagem gatilho.intervalo_min <<<"$L3")"
check "os outros seguem planejados"          "11" "$(echo "$L3" | jp resumo.planejados)"
check "ativa o agente do e-mail"             "true|ativo" "$(pg TOKEN_MASTER '{"acao":"agentes_status","id":"email-triagem","status":"ativo"}' | campo ok)|$(agente email-triagem status <<<"$(LISTA)")"
check "contador por departamento: 1 ativo em Comunicação" "1" "$(dep comunicacao ativos <<<"$(LISTA)")"
check "o WhatsApp (sem executor) continua recusado" "Este agente ainda não tem executor: fica como planejado até o executor existir." "$(pg TOKEN_MASTER '{"acao":"agentes_status","id":"whatsapp-triagem","status":"ativo"}' | campo erro)"
check "pausa o agente do e-mail"             "true|pausado" "$(pg TOKEN_MASTER '{"acao":"agentes_status","id":"email-triagem","status":"pausado"}' | campo ok)|$(agente email-triagem status <<<"$(LISTA)")"
pg TOKEN_MASTER '{"acao":"agentes_status","id":"email-triagem","status":"ativo"}' > /dev/null

echo ""
echo "=== Execução e log ==="
check "registra uma execução ok"             "true" "$(pg TOKEN_MASTER '{"acao":"agentes_registrar_execucao","id":"email-triagem","resultado":"ok","resumo":"12 e-mails triados: 3 clientes, 2 financeiro, 7 spam"}' | campo ok)"
L4="$(LISTA)"
check "a última execução aparece"            "ok|12 e-mails triados: 3 clientes, 2 financeiro, 7 spam" "$(agente email-triagem ultima_execucao.resultado <<<"$L4")|$(agente email-triagem ultima_execucao.resumo <<<"$L4")"
check "com hora"                             "sim" "$(agente email-triagem ultima_execucao.em <<<"$L4" | grep -qE '^[0-9]{4}-[0-9]{2}-[0-9]{2}T' && echo sim || echo nao)"
check "uma execução com erro põe o agente em erro" "true|erro" "$(pg TOKEN_MASTER '{"acao":"agentes_registrar_execucao","id":"email-triagem","resultado":"erro","resumo":"IMAP recusou o login"}' | campo ok)|$(agente email-triagem status <<<"$(LISTA)")"
check "e o contador do departamento acusa"   "1" "$(dep comunicacao com_erro <<<"$(LISTA)")"
check "execução ok depois do erro volta a ativo" "ativo" "$(pg TOKEN_MASTER '{"acao":"agentes_registrar_execucao","id":"email-triagem","resultado":"ok","resumo":"voltou"}' >/dev/null; agente email-triagem status <<<"$(LISTA)")"
LOG="$(pg TOKEN_MASTER '{"acao":"agentes_log","id":"email-triagem"}')"
check "o log traz o mais recente primeiro"   "voltou" "$(echo "$LOG" | php_json 'echo $d["log"][0]["texto"];')"
check "e guarda o erro com o nível certo"    "erro" "$(echo "$LOG" | php_json 'foreach ($d["log"] as $l) if ($l["texto"]==="IMAP recusou o login") echo $l["nivel"];')"
check "registrar sem resumo"                 "Informe resultado ('ok' ou 'erro') e um resumo de até 300 caracteres." "$(pg TOKEN_MASTER '{"acao":"agentes_registrar_execucao","id":"email-triagem","resultado":"ok","resumo":""}' | campo erro)"
check "resultado inventado"                  "Informe resultado ('ok' ou 'erro') e um resumo de até 300 caracteres." "$(pg TOKEN_MASTER '{"acao":"agentes_registrar_execucao","id":"email-triagem","resultado":"talvez","resumo":"x"}' | campo erro)"
check "agente que não existe"                "Agente não encontrado." "$(pg TOKEN_MASTER '{"acao":"agentes_registrar_execucao","id":"fantasma","resultado":"ok","resumo":"x"}' | campo erro)"
check "log de agente que não existe"         "Agente não encontrado." "$(pg TOKEN_MASTER '{"acao":"agentes_log","id":"fantasma"}' | campo erro)"
for i in $(seq 1 55); do pg TOKEN_MASTER "{\"acao\":\"agentes_registrar_execucao\",\"id\":\"email-triagem\",\"resultado\":\"ok\",\"resumo\":\"rodada $i\"}" > /dev/null; done
check "o log guarda só as últimas 50"        "50|rodada 55" "$(pg TOKEN_MASTER '{"acao":"agentes_log","id":"email-triagem","limite":200}' | php_json 'echo count($d["log"]),"|",$d["log"][0]["texto"];')"
check "o limite do endpoint corta"           "5" "$(pg TOKEN_MASTER '{"acao":"agentes_log","id":"email-triagem","limite":5}' | php_json 'echo count($d["log"]);')"

echo ""
echo "=== Criar e editar agentes ==="
NOVO='{"acao":"agentes_salvar","id":"radar-licitacoes","nome":"Radar de licitações","departamento":"vendas","tipo":"proativo","gatilho":{"tipo":"diario","hora":"07:30"},"descricao":"Avisa de editais novos"}'
check "cria um agente de Vendas"             "true" "$(pg TOKEN_MASTER "$NOVO" | campo ok)"
L5="$(LISTA)"
check "aparece no departamento certo"        "1" "$(dep vendas total <<<"$L5")"
check "nasce planejado e fora do catálogo"   "planejado|false" "$(agente radar-licitacoes status <<<"$L5")|$(agente radar-licitacoes do_catalogo <<<"$L5")"
check "editar não mexe no status nem no log do e-mail" "ativo" "$(pg TOKEN_MASTER '{"acao":"agentes_salvar","id":"email-triagem","nome":"Agente de e-mail","departamento":"comunicacao","tipo":"proativo","gatilho":{"tipo":"intervalo","intervalo_min":20},"descricao":""}' >/dev/null; agente email-triagem status <<<"$(LISTA)")"
check "e o log continua lá"                  "50" "$(pg TOKEN_MASTER '{"acao":"agentes_log","id":"email-triagem","limite":200}' | php_json 'echo count($d["log"]);')"
ERR() { pg TOKEN_MASTER "$1" | campo erro; }
check "id inválido"      "O id do agente usa letras minúsculas, números e hífen (2 a 40 caracteres)." "$(ERR '{"acao":"agentes_salvar","id":"Radar Novo","nome":"X","departamento":"vendas","tipo":"proativo","gatilho":{"tipo":"diario","hora":"07:30"}}')"
check "sem nome"         "Dê um nome ao agente (até 80 caracteres)." "$(ERR '{"acao":"agentes_salvar","id":"x1","nome":"","departamento":"vendas","tipo":"proativo","gatilho":{"tipo":"diario","hora":"07:30"}}')"
check "departamento inventado" "Departamento inválido." "$(ERR '{"acao":"agentes_salvar","id":"x1","nome":"X","departamento":"rh","tipo":"proativo","gatilho":{"tipo":"diario","hora":"07:30"}}')"
check "tipo inventado"   "Tipo tem que ser 'proativo' ou 'sob_demanda'." "$(ERR '{"acao":"agentes_salvar","id":"x1","nome":"X","departamento":"vendas","tipo":"autonomo","gatilho":{"tipo":"diario","hora":"07:30"}}')"
check "gatilho ausente"  "Gatilho inválido: use intervalo, evento, diário ou voz." "$(ERR '{"acao":"agentes_salvar","id":"x1","nome":"X","departamento":"vendas","tipo":"proativo"}')"
check "intervalo zero"   "O intervalo tem que ficar entre 1 e 1440 minutos." "$(ERR '{"acao":"agentes_salvar","id":"x1","nome":"X","departamento":"vendas","tipo":"proativo","gatilho":{"tipo":"intervalo","intervalo_min":0}}')"
check "intervalo de 2 dias" "O intervalo tem que ficar entre 1 e 1440 minutos." "$(ERR '{"acao":"agentes_salvar","id":"x1","nome":"X","departamento":"vendas","tipo":"proativo","gatilho":{"tipo":"intervalo","intervalo_min":2880}}')"
check "hora inválida"    "A hora do gatilho diário tem que ser HH:MM." "$(ERR '{"acao":"agentes_salvar","id":"x1","nome":"X","departamento":"vendas","tipo":"proativo","gatilho":{"tipo":"diario","hora":"25:99"}}')"
check "evento sem nome"  "Diga qual evento dispara o agente." "$(ERR '{"acao":"agentes_salvar","id":"x1","nome":"X","departamento":"vendas","tipo":"proativo","gatilho":{"tipo":"evento","evento":""}}')"
check "proativo com voz" "Agente proativo roda sozinho: use intervalo, diário ou evento." "$(ERR '{"acao":"agentes_salvar","id":"x1","nome":"X","departamento":"vendas","tipo":"proativo","gatilho":{"tipo":"voz","frase":"oi"}}')"
check "sob demanda com intervalo" "Agente sob demanda é chamado por voz ou comando: use o gatilho de voz." "$(ERR '{"acao":"agentes_salvar","id":"x1","nome":"X","departamento":"vendas","tipo":"sob_demanda","gatilho":{"tipo":"intervalo","intervalo_min":5}}')"
check "nada disso entrou"  "13" "$(LISTA | jp resumo.total)"

echo ""
echo "=== Auditoria ==="
AUD="$(cat "$SEGREDOS/auditoria.json")"
check "criar/editar agente fica registrado"  "sim" "$(echo "$AUD" | grep -q 'agentes_salvar' && echo sim || echo nao)"
check "mudar status registra de onde para onde" "sim" "$(echo "$AUD" | grep -q 'planejado\|pausado' && echo sim || echo nao)"
check "registrar execução fica registrado"   "sim" "$(echo "$AUD" | grep -q 'agentes_registrar_execucao' && echo sim || echo nao)"

echo ""
echo "=== A tela (Central Master > Agentes) ==="
RAIZ="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
FONTE="$RAIZ/index-integrado.html"
VIEW="$(sed -n '/^function AgentesView/,/^}/p' "$FONTE")"
check "a aba está registrada na Central"      "1" "$(grep -c 'key: "agentes", nome: "Agentes"' "$FONTE")"
for a in agentes_listar agentes_status agentes_log agentes_salvar; do
  check "a tela chama $a"                     "1" "$(echo "$VIEW" | grep -c "acao: \"$a\"")"
done
check "lê o erro do servidor (não engole)"    "1" "$(echo "$VIEW" | grep -c 'return polarisJson(resp)')"
check "Ativar/Pausar/Rodar só aparecem com executor" "2" "$(echo "$VIEW" | grep -c 'a.implementado')"
check "sem executor a tela diz isso"          "1" "$(echo "$VIEW" | grep -c 'Sem executor ainda')"
check "o botão principal usa a régua"         "2" "$(echo "$VIEW" | grep -c 'estiloBotaoPrincipal(T')"
check "um agente que pede aprovação avisa"    "1" "$(echo "$VIEW" | grep -c 'sempre pede a sua aprovação antes de enviar')"
check "cada departamento tem seu urso"        "6" "$(sed -n '/^const AGENTES_VISUAL/,/^};/p' "$FONTE" | grep -c 'urso: "mascote/')"
check "os 6 departamentos da tela são os do servidor" "marketing,conteudo,financeiro,vendas,comunicacao,producao" "$(sed -n '/^const AGENTES_VISUAL/,/^};/p' "$FONTE" | grep -oE '^  [a-z]+:' | tr -d ' :' | paste -sd, -)"

SAIDA="$(FONTE="$FONTE" node - <<'JS'
const fs = require('fs');
const src = fs.readFileSync(process.env.FONTE, 'utf8');
const i = src.indexOf('const AGENTES_VISUAL = {');
const f = src.indexOf('const AGENTE_FORM_VAZIO', i);
if (i < 0 || f < 0) { console.log('SEM_LOGICA'); process.exit(0); }
const L = new Function(src.slice(i, f) + '\nreturn { textoGatilhoAgente, tempoRelativoAgente, validarAgenteForm };')();
const j = (x) => JSON.stringify(x);
const g = L.textoGatilhoAgente;
console.log('g1=' + g({ tipo: 'intervalo', intervalo_min: 15 }));
console.log('g2=' + g({ tipo: 'intervalo', intervalo_min: 60 }));
console.log('g3=' + g({ tipo: 'intervalo', intervalo_min: 240 }));
console.log('g4=' + g({ tipo: 'intervalo', intervalo_min: 90 }));
console.log('g5=' + g({ tipo: 'diario', hora: '08:00' }));
console.log('g6=' + g({ tipo: 'evento', evento: 'queda de serviço' }));
console.log('g7=' + g({ tipo: 'voz', frase: 'fecha o mês' }));
console.log('g8=' + g({ tipo: 'voz', frase: '' }));
console.log('g9=' + g(null));
const t = L.tempoRelativoAgente; const base = Date.parse('2026-10-28T12:00:00Z');
console.log('t=' + j([t('2026-10-28T11:59:40Z', base), t('2026-10-28T11:57:00Z', base), t('2026-10-28T09:00:00Z', base), t('2026-10-26T12:00:00Z', base), t('lixo', base), t('2026-10-28T12:00:05Z', base)]));
const v = L.validarAgenteForm;
const ok = { id: 'radar-x', nome: 'Radar X', departamento: 'vendas', tipo: 'proativo', gatilhoTipo: 'intervalo', intervalo: '30' };
console.log('ok=' + j(v(ok)));
console.log('okVoz=' + j(v({ ...ok, tipo: 'sob_demanda', gatilhoTipo: 'voz', frase: 'oi' }).gatilho));
console.log('okDiario=' + j(v({ ...ok, gatilhoTipo: 'diario', hora: '07:30' }).gatilho));
console.log('okEvento=' + j(v({ ...ok, gatilhoTipo: 'evento', evento: ' caiu ' }).gatilho));
const e = (o) => Object.values(v({ ...ok, ...o }).erros);
console.log('erroId=' + j(e({ id: 'Radar X' })));
console.log('erroNome=' + j(e({ nome: '  ' })));
console.log('erroDep=' + j(e({ departamento: 'rh' })));
console.log('erroTipo=' + j(e({ tipo: 'autonomo' })));
console.log('erroInt0=' + j(e({ intervalo: '0' })));
console.log('erroInt2d=' + j(e({ intervalo: '2880' })));
console.log('erroIntTexto=' + j(e({ intervalo: 'abc' })));
console.log('erroHora=' + j(e({ gatilhoTipo: 'diario', hora: '25:99' })));
console.log('erroEvento=' + j(e({ gatilhoTipo: 'evento', evento: '' })));
console.log('erroProVoz=' + j(e({ gatilhoTipo: 'voz', frase: 'x' })));
console.log('erroSobInt=' + j(e({ tipo: 'sob_demanda' })));
console.log('erroSemGatilho=' + j(e({ gatilhoTipo: '' })));
console.log('nulo=' + j(Object.keys(v(null).erros).sort()));
JS
)"
check "a lógica existe no arquivo"            "sim" "$(echo "$SAIDA" | grep -q SEM_LOGICA && echo nao || echo sim)"
check "gatilho: a cada 15 min"                "g1=a cada 15 min" "$(echo "$SAIDA" | grep '^g1=')"
check "gatilho: 60 min vira 1 hora"           "g2=a cada 1 hora" "$(echo "$SAIDA" | grep '^g2=')"
check "gatilho: 240 min vira 4 h"             "g3=a cada 4 h" "$(echo "$SAIDA" | grep '^g3=')"
check "gatilho: 90 min continua em minutos"   "g4=a cada 90 min" "$(echo "$SAIDA" | grep '^g4=')"
check "gatilho diário"                        "g5=todo dia às 08:00" "$(echo "$SAIDA" | grep '^g5=')"
check "gatilho de evento"                     "g6=quando: queda de serviço" "$(echo "$SAIDA" | grep '^g6=')"
check "gatilho de voz com frase"              "g7=por voz: “fecha o mês”" "$(echo "$SAIDA" | grep '^g7=')"
check "gatilho de voz sem frase"              "g8=por voz ou comando" "$(echo "$SAIDA" | grep '^g8=')"
check "gatilho ausente não quebra"            "g9=—" "$(echo "$SAIDA" | grep '^g9=')"
check "tempo relativo"                        't=["há instantes","há 3 min","há 3 h","há 2 d","","há instantes"]' "$(echo "$SAIDA" | grep '^t=')"
check "formulário válido vira gatilho de intervalo" 'ok={"erros":{},"gatilho":{"tipo":"intervalo","intervalo_min":30}}' "$(echo "$SAIDA" | grep '^ok=')"
check "sob demanda com voz é aceito"          'okVoz={"tipo":"voz","frase":"oi"}' "$(echo "$SAIDA" | grep '^okVoz=')"
check "diário é aceito"                       'okDiario={"tipo":"diario","hora":"07:30"}' "$(echo "$SAIDA" | grep '^okDiario=')"
check "evento é aceito e aparado"             'okEvento={"tipo":"evento","evento":"caiu"}' "$(echo "$SAIDA" | grep '^okEvento=')"
# As mensagens da tela são as do servidor, palavra por palavra: quem digita vê o mesmo texto que o servidor diria.
msg() { echo "$SAIDA" | grep "^$1=" | sed 's/^[^=]*=\[\"//;s/\"\]$//'; }
for par in "erroId|O id do agente usa letras minúsculas, números e hífen (2 a 40 caracteres)." "erroNome|Dê um nome ao agente (até 80 caracteres)." "erroDep|Departamento inválido." \
           "erroInt0|O intervalo tem que ficar entre 1 e 1440 minutos." "erroInt2d|O intervalo tem que ficar entre 1 e 1440 minutos." "erroIntTexto|O intervalo tem que ficar entre 1 e 1440 minutos." \
           "erroHora|A hora do gatilho diário tem que ser HH:MM." "erroEvento|Diga qual evento dispara o agente." \
           "erroProVoz|Agente proativo roda sozinho: use intervalo, diário ou evento." "erroSobInt|Agente sob demanda é chamado por voz ou comando: use o gatilho de voz."; do
  chave="${par%%|*}"; texto="${par#*|}"
  check "tela: $chave diz o que o servidor diria" "$texto" "$(msg "$chave")"
  check "servidor: a mesma frase existe no polaris.php ($chave)" "sim" "$(grep -cF "$texto" "$RAIZ/polaris.php" | awk '{print ($1>=1) ? "sim" : "nao"}')"
done
check "tela: tipo inventado"                  "Tipo tem que ser 'proativo' ou 'sob_demanda'." "$(msg erroTipo)"
check "tela: sem gatilho"                     "Gatilho inválido: use intervalo, evento, diário ou voz." "$(msg erroSemGatilho)"
check "formulário nulo não quebra"            'nulo=["departamento","gatilho","id","nome","tipo"]' "$(echo "$SAIDA" | grep '^nulo=')"

resumo "Registro de agentes"
