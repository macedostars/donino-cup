#!/usr/bin/env bash
# Ferramentas no app: enviar mensagem, planilha, biblioteca e Steam.
#
# Sete ações do backend (enviar_email, enviar_discord, enviar_telegram,
# ler_planilha, escrever_planilha, ver_biblioteca, ver_steam_perfil) só se
# alcançavam por curl ou pela conversa. Cada uma depende de um conector que a
# pessoa liga em "+" → Conectores, e a tela precisa dizer o que falta em vez
# de deixar o envio falhar.
#
# Quatro camadas:
#  1. o item, o título e as sete chamadas;
#  2. as travas: mandar mensagem só no "Enviar"; escrever na planilha exige
#     marcar que o conteúdo das células será substituído;
#  3. a lógica da tela (texto → linhas da planilha, largura das barras do
#     Steam), extraída do index-integrado.html e executada no Node;
#  4. o polaris.php real, no que não depende de serviço externo: o que
#     ver_meus_conectores devolve (só QUAIS, nunca a credencial), as
#     mensagens de "falta conectar", as validações de e-mail e mensagem
#     vazia, a biblioteca e a recusa a quem não pode.
#
# Uso: bash tests/ferramentas_app_test.sh

source "$(dirname "${BASH_SOURCE[0]}")/lib.sh"
RAIZ="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
FONTE="$RAIZ/index-integrado.html"
VIEW="$(sed -n '/^function FerramentasView/,/^}/p' "$FONTE")"

echo "=== O item, o título e as chamadas ==="
check "o item está no grupo Operação"             "1" "$(grep -cE '\{ grupo: "operacao", Icon: [A-Za-z]+, nome: "Ferramentas"' "$FONTE")"
check "o item abre a vista 'ferramentas'"         "1" "$(grep -c 'nome: "Ferramentas".*setVista("ferramentas")' "$FONTE")"
check "a vista tem título e grupo no cabeçalho"   "1" "$(grep -c '^  ferramentas: *\["Operação", *"Ferramentas"\],' "$FONTE")"
check "a vista é desenhada"                       "1" "$(grep -c 'vista === "ferramentas" && <FerramentasView' "$FONTE")"
for a in ler_planilha escrever_planilha ver_biblioteca ver_steam_perfil ver_meus_conectores; do
  check "a tela chama $a" "1" "$(echo "$VIEW" | grep -c "acao: \"$a\"")"
done
for a in enviar_email enviar_discord enviar_telegram; do
  check "$a é chamado pela tabela de canais" "1" "$(grep -c "acao: \"$a\" }" "$FONTE")"
  check "$a saiu da lista de ações sem tela"  "0" "$(grep -c "^$a\$" "$RAIZ/tests/acoes-sem-tela.txt")"
done
for a in ler_planilha escrever_planilha ver_biblioteca ver_steam_perfil; do
  check "$a saiu da lista de ações sem tela"  "0" "$(grep -c "^$a\$" "$RAIZ/tests/acoes-sem-tela.txt")"
done
check "lê o erro do servidor (não engole)"       "1" "$(echo "$VIEW" | grep -c 'return polarisJson(resp)')"

echo ""
echo "=== As travas ==="
check "mandar mensagem só acontece no submit de 'Enviar'" "1" "$(echo "$VIEW" | grep -c 'const enviar = async (ev) => {')"
check "o formulário de envio chama enviar"        "1" "$(echo "$VIEW" | grep -c '<form onSubmit={enviar}')"
check "o botão de enviar trava enquanto envia"    "1" "$(echo "$VIEW" | grep 'type="submit" disabled={enviando}' | wc -l | tr -d ' ')"
check "escrever na planilha exige o aceite"       "1" "$(echo "$VIEW" | sed -n '/const escreverPlanilha = async/,/^  };/p' | grep -c 'if (!cienteEsc)')"
check "o aceite vem ANTES da chamada de rede"     "sim" "$(echo "$VIEW" | sed -n '/const escreverPlanilha = async/,/^  };/p' | awk '/if \(!cienteEsc\)/{a=NR} /acao: "escrever_planilha"/{b=NR} END{print (a>0 && b>a) ? "sim" : "nao"}')"
check "depois de escrever, o aceite é desmarcado" "1" "$(echo "$VIEW" | sed -n '/const escreverPlanilha = async/,/^  };/p' | grep -c 'setCienteEsc(false)')"
check "canal sem conector mostra o que falta (não deixa enviar)" "1" "$(echo "$VIEW" | grep -c '!ligado(c.conector) ? faltaConectar(c.nome)')"
check "e a mensagem é a do próprio sistema"       "1" "$(echo "$VIEW" | grep -c 'Conecta o {nome} primeiro em "+" → Conectores.')"

echo ""
echo "=== A lógica da tela, extraída do próprio arquivo ==="
SAIDA="$(FONTE="$FONTE" node - <<'JS'
const fs = require('fs');
const src = fs.readFileSync(process.env.FONTE, 'utf8');
const i = src.indexOf('function parsearValoresPlanilha(texto) {');
const f = src.indexOf('const CANAIS_ENVIO', i);
if (i < 0 || f < 0) { console.log('SEM_LOGICA'); process.exit(0); }
const { parsearValoresPlanilha: p, larguraBarraHoras: b } = new Function(src.slice(i, f) + '\nreturn { parsearValoresPlanilha, larguraBarraHoras };')();
console.log('ponto=' + JSON.stringify(p('Produto;Estoque\nCurso;12\n')));
console.log('tab=' + JSON.stringify(p('a\tb\nc\td')));
console.log('espacos=' + JSON.stringify(p('  a ;  b  ')));
console.log('windows=' + JSON.stringify(p('a;b\r\nc;d')));
console.log('vazias=' + JSON.stringify(p('\n\n  \na;b\n\n')));
console.log('virgulaFicaNoNumero=' + JSON.stringify(p('Curso;4,50')));
console.log('nulo=' + JSON.stringify(p(null)));
console.log('barraMax=' + b(1204.5, 1204.5) + ' metade=' + b(50, 100) + ' minimo=' + b(0.1, 1000) + ' zero=' + b(0, 100) + ' semMax=' + b(5, 0) + ' acima=' + b(200, 100) + ' lixo=' + b('x', 100));
JS
)"
check "a lógica existe no arquivo"            "sim" "$(echo "$SAIDA" | grep -q SEM_LOGICA && echo nao || echo sim)"
check "ponto e vírgula separa as células"     'ponto=[["Produto","Estoque"],["Curso","12"]]' "$(echo "$SAIDA" | grep '^ponto=')"
check "tab também (colar do Excel)"           'tab=[["a","b"],["c","d"]]' "$(echo "$SAIDA" | grep '^tab=')"
check "espaços sobrando saem"                 'espacos=[["a","b"]]' "$(echo "$SAIDA" | grep '^espacos=')"
check "fim de linha do Windows"               'windows=[["a","b"],["c","d"]]' "$(echo "$SAIDA" | grep '^windows=')"
check "linhas vazias são ignoradas"           'vazias=[["a","b"]]' "$(echo "$SAIDA" | grep '^vazias=')"
check "vírgula decimal não separa célula"     'virgulaFicaNoNumero=[["Curso","4,50"]]' "$(echo "$SAIDA" | grep '^virgulaFicaNoNumero=')"
check "texto nulo não quebra"                 'nulo=[]' "$(echo "$SAIDA" | grep '^nulo=')"
check "largura das barras do Steam"           'barraMax=100 metade=50 minimo=2 zero=0 semMax=0 acima=100 lixo=0' "$(echo "$SAIDA" | grep '^barraMax=')"

echo ""
echo "=== O servidor de verdade, no que não depende de serviço externo ==="
subir_polaris 8894 || { echo "FALHA: fixture não subiu"; exit 1; }
trap derrubar_polaris EXIT
pg() { rm -f "$SEGREDOS/rate-limit.json"; polaris_post "$1" "$2"; }

echo "--- quais conectores estão ligados (nunca as credenciais)"
check "sem conector nenhum: lista vazia" "0" "$(pg TOKEN_ADMIN '{"acao":"ver_meus_conectores"}' | php -r '$d=json_decode(stream_get_contents(STDIN),true); echo count($d["conectores"] ?? [1]);')"
pg TOKEN_ADMIN '{"acao":"salvar_conector_pessoal","plataforma":"telegram","campos":{"bot_token":"SEGREDO-DO-BOT-123","chat_id":"999"}}' > /dev/null
# steam_id no formato real (SteamID64, 17 dígitos): o servidor recusa ID curto
STEAM_RUIM="$(pg TOKEN_ADMIN '{"acao":"salvar_conector_pessoal","plataforma":"steam","campos":{"api_key":"CHAVE-STEAM-XYZ","steam_id":"7656"}}')"
pg TOKEN_ADMIN '{"acao":"salvar_conector_pessoal","plataforma":"steam","campos":{"api_key":"CHAVE-STEAM-XYZ","steam_id":"76561198000000001"}}' > /dev/null
R="$(pg TOKEN_ADMIN '{"acao":"ver_meus_conectores"}')"
check "steam_id curto demais é recusado"        "false" "$(echo "$STEAM_RUIM" | php -r '$d=json_decode(stream_get_contents(STDIN),true); echo var_export($d["ok"] ?? null, true);')"
check "telegram e steam aparecem como ligados"  "telegram,steam" "$(echo "$R" | php -r '$d=json_decode(stream_get_contents(STDIN),true); echo implode(",", array_keys($d["conectores"]));')"
check "e nenhuma credencial vai junto"          "0" "$(echo "$R" | grep -c 'SEGREDO-DO-BOT-123\|CHAVE-STEAM-XYZ')"
check "cada pessoa vê só os seus"               "0" "$(pg TOKEN_MASTER '{"acao":"ver_meus_conectores"}' | php -r '$d=json_decode(stream_get_contents(STDIN),true); echo count($d["conectores"] ?? [1]);')"

echo "--- o que cada envio responde sem conector"
check "Discord sem conector"   'Conecta o Discord primeiro em "+" → Conectores.'  "$(pg TOKEN_MASTER '{"acao":"enviar_discord","mensagem":"oi"}' | campo erro)"
check "Telegram sem conector"  'Conecta o Telegram primeiro em "+" → Conectores.' "$(pg TOKEN_MASTER '{"acao":"enviar_telegram","mensagem":"oi"}' | campo erro)"
check "e-mail sem conector"    'Você ainda não conectou o Gmail.'                 "$(pg TOKEN_MASTER '{"acao":"enviar_email","para":"a@b.com","corpo":"oi"}' | campo erro)"
check "Telegram ligado, mensagem vazia"  "Mensagem vazia." "$(pg TOKEN_ADMIN '{"acao":"enviar_telegram","mensagem":""}' | campo erro)"
check "e-mail com endereço inválido"     "Destinatário ou corpo do e-mail inválido." "$(pg TOKEN_MASTER '{"acao":"enviar_email","para":"nao-e-email","corpo":"oi"}' | campo erro)"
check "e-mail sem corpo"                 "Destinatário ou corpo do e-mail inválido." "$(pg TOKEN_MASTER '{"acao":"enviar_email","para":"a@b.com","corpo":""}' | campo erro)"

echo "--- planilha e Steam sem conector"
check "ler planilha sem conector"  "Você ainda não conectou uma planilha. Adicione o ID dela no conector \"Google Sheets\"." "$(pg TOKEN_MASTER '{"acao":"ler_planilha"}' | campo erro)"
check "escrever sem conector"      "Você ainda não conectou uma planilha." "$(pg TOKEN_MASTER '{"acao":"escrever_planilha","valores":[["x"]]}' | campo erro)"
check "Steam sem conector"         'Conecta a Steam primeiro em "+" → Conectores.' "$(pg TOKEN_MASTER '{"acao":"ver_steam_perfil"}' | campo erro)"

echo "--- biblioteca"
check "sem livros aprovados: lista vazia, não erro" "0" "$(pg TOKEN_COMUM '{"acao":"ver_biblioteca"}' | php -r '$d=json_decode(stream_get_contents(STDIN),true); echo count($d["livros"] ?? [1]);')"
cat > "$SEGREDOS/pedidos-livros.json" <<'JSON'
[{"id":"l1","titulo":"Dom Casmurro","status":"aprovado"},{"id":"l2","titulo":"O Alienista","status":"aprovado"},{"id":"l3","titulo":"Pedido ainda pendente","status":"pendente"},{"id":"l4","titulo":"Dom Casmurro","status":"aprovado"}]
JSON
LIV="$(pg TOKEN_COMUM '{"acao":"ver_biblioteca"}')"
check "só os aprovados, sem repetir título" "Dom Casmurro,O Alienista" "$(echo "$LIV" | php -r '$d=json_decode(stream_get_contents(STDIN),true); echo implode(",", $d["livros"]);')"
check "o pendente não aparece"               "0" "$(echo "$LIV" | grep -c 'Pedido ainda pendente')"

resumo "Ferramentas no app"
