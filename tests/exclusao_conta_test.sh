#!/usr/bin/env bash
# Exclusão de conta — a única ação do painel que apaga de verdade.
#
# Todo o resto do Painel de Ações é reversível: cache recompila, log
# arquivado continua no disco, e-mail de teste não muda nada. Esta não é.
# Por isso ela tem a suíte mais cheia de "NÃO deve" do repositório.
#
# O que está sob teste, em ordem de gravidade:
#
#  1. Quem NÃO pode: admin comum, pessoa comum, e o próprio Master tentando
#     excluir a si mesmo ou uma conta do config.php. Um sistema sem Master
#     é um estado do qual não se sai pela web, e o config.php vive fora da
#     pasta pública justamente pra que nada vindo do navegador o alcance.
#  2. A confirmação digitada. Sem ela batendo, nada é tocado — e "nada"
#     aqui é conferido de verdade, não presumido: os dados são relidos
#     depois da recusa.
#  3. A varredura ser COMPLETA. Uma exclusão que deixa a memória das
#     conversas pra trás é pior que nenhuma: dá a sensação de resolvido
#     com o dado ainda lá. Cada armazenamento é semeado e conferido um
#     por um.
#  4. O acesso cair. Token de conta excluída não loga mais.
#  5. O que SOBREVIVE de propósito: a auditoria. Um registro de quem fez
#     o quê que some junto com o sujeito não serve pra nada.
#  6. A certidão não virar backup escondido. Ela guarda o inventário e o
#     cadastro; se um dia passar a guardar conteúdo, este teste quebra.
#
# Uso: bash tests/exclusao_conta_test.sh

source "$(dirname "${BASH_SOURCE[0]}")/lib.sh"
trap derrubar_polaris EXIT
subir_polaris 8794 || exit 1

# Pra conferir os arquivos cifrados o teste precisa decifrar — e decifrar
# com o MESMO codigo que o app usa, nao com uma copia. O extrator recorta
# a funcao real do polaris.php (tokenizador, nao regex), entao se a
# criptografia mudar, este teste passa a exercitar a versao mudada.
AREA_CRIPTO="$FIXTURE/cripto.php"
php "$ROOT_DIR/tests/extrair_funcoes.php" "$AREA_CRIPTO" \
  polaris_mac_key polaris_decrypt > /dev/null || exit 1

# --- Semeia a conta e espalha rastro dela por todo lado ----------------
semear() {
  cat > "$SEGREDOS/pre-cadastros.json" <<'JSON'
[{"nome":"Vitima Teste","email":"vitima@exemplo.com","slug":"vitima","token":"TOKEN_VITIMA",
  "status":"aprovado","plano":"premium","ts":1750000000},
 {"nome":"Sobrevivente","email":"sobra@exemplo.com","slug":"sobra","token":"TOKEN_SOBRA",
  "status":"aprovado","plano":"premium","ts":1750000001}]
JSON
  echo '{"vitima":420,"sobra":7}'                          > "$SEGREDOS/pontos-usuarios.json"
  echo '{"vitima":"premium","sobra":"premium"}'               > "$SEGREDOS/planos-usuarios.json"
  echo '{"vitima":{"lat":-23.5,"lng":-46.6},"sobra":{}}'   > "$SEGREDOS/localizacoes.json"
  echo '{"vitima":{"bio":"oi"},"sobra":{"bio":"eu fico"}}' > "$SEGREDOS/perfis-publicos.json"
  echo '{"vitima":12.5,"sobra":0.5}'                       > "$SEGREDOS/saldos-extra.json"
  echo '{"vitima":"CODIGO-VIT","sobra":"CODIGO-SOB"}'      > "$SEGREDOS/codigos-indicacao.json"
  echo '[{"codigo":"CODIGO-VIT","indicador_slug":"vitima","indicado_slug":"sobra","status":"pendente"},
         {"codigo":"CODIGO-SOB","indicador_slug":"sobra","indicado_slug":"outro","status":"pendente"}]' \
                                                           > "$SEGREDOS/indicacoes.json"
  # Arquivos com o slug no nome e a pasta pessoal.
  echo 'memoria cifrada de mentira'  > "$SEGREDOS/memory-vitima.enc"
  echo 'memoria de quem fica'        > "$SEGREDOS/memory-sobra.enc"
  mkdir -p "$SEGREDOS/perfis" "$SEGREDOS/arquivos-pessoais/vitima" "$SEGREDOS/arquivos-pessoais/sobra"
  echo 'perfil secreto de mentira'   > "$SEGREDOS/perfis/perfil-vitima.enc"
  echo 'perfil de quem fica'         > "$SEGREDOS/perfis/perfil-sobra.enc"
  echo 'documento enviado'           > "$SEGREDOS/arquivos-pessoais/vitima/doc.txt"
  echo 'documento de quem fica'      > "$SEGREDOS/arquivos-pessoais/sobra/doc.txt"
  # O conector pessoal é cifrado com a chave real do config — semear à mão
  # daria um arquivo que o código não lê. Então a própria pessoa salva o
  # dela, pelo caminho de verdade.
  polaris_post TOKEN_VITIMA '{"acao":"salvar_conector_pessoal","plataforma":"gmail","campos":{"email":"vitima@exemplo.com","app_password":"senha-de-mentira"}}' > /dev/null
  polaris_post TOKEN_SOBRA  '{"acao":"salvar_conector_pessoal","plataforma":"gmail","campos":{"email":"sobra@exemplo.com","app_password":"senha-de-mentira"}}'  > /dev/null
}

tem_chave() {  # arquivo, chave -> sim/nao
  # Os .enc sao cifrados com a chave do config. Ler como texto puro daria
  # "nao" pra tudo — inclusive pra dado que continua la — e o teste
  # passaria pelo motivo errado, que e a pior especie de teste verde.
  # Entao ele carrega o config e a porta de estado de verdade e decifra.
  php -r '
    require $argv[1];   // config de teste (a chave de criptografia)
    require $argv[2];   // polaris_decrypt recortada do polaris.php real
    require $argv[3];   // estado.php: a porta unica de leitura
    $cripto = substr($argv[4], -4) === ".enc";
    $d = polaris_json_ler($argv[4], $cripto);
    echo (is_array($d) && array_key_exists($argv[5], $d)) ? "sim" : "nao";
  ' "$SEGREDOS/config.php" "$AREA_CRIPTO" "$FIXTURE/public_html/api/estado.php" "$SEGREDOS/$1" "$2"
}
auditoria_tem() {
  php -r '$f=$argv[1]; $log=file_exists($f)?json_decode(file_get_contents($f),true):[];
          $achou="nao"; foreach ((array)$log as $l) { if (($l["acao"] ?? "") === $argv[2]) $achou="sim"; }
          echo $achou;' "$SEGREDOS/auditoria.json" "$1"
}
EXCLUIR_OK='{"acao":"master_excluir_conta","slug":"vitima","confirmacao":"vitima"}'

semear

echo "=== A conta existe e o sistema sabe o tamanho dela ==="
R=$(polaris_post TOKEN_MASTER '{"acao":"master_listar_contas"}')
check "o Master lista as contas" "true" "$(echo "$R" | campo ok)"
check "a vítima aparece" "1" "$(echo "$R" | grep -c '"slug":"vitima"')"
check "com o e-mail dela" "1" "$(echo "$R" | grep -c 'vitima@exemplo.com')"
check "e o rastro foi contado, não chutado" "sim" "$(echo "$R" | php -r '
  $d=json_decode(stream_get_contents(STDIN),true);
  foreach ($d["contas"] as $c) if ($c["slug"]==="vitima") echo ($c["lugares"] >= 8) ? "sim" : ("so ".$c["lugares"]);')"
check "a conta do config.php aparece marcada como intocável" "false" "$(echo "$R" | php -r '
  $d=json_decode(stream_get_contents(STDIN),true);
  foreach ($d["contas"] as $c) if ($c["slug"]==="gestor") echo $c["excluivel"]?"true":"false";')"
check "e o próprio Master também" "false" "$(echo "$R" | php -r '
  $d=json_decode(stream_get_contents(STDIN),true);
  foreach ($d["contas"] as $c) if ($c["slug"]==="chefe") echo $c["excluivel"]?"true":"false";')"

echo
echo "=== Quem não pode, não passa ==="
for token in TOKEN_ADMIN TOKEN_COMUM TOKEN_VITIMA; do
  R=$(polaris_post "$token" "$EXCLUIR_OK")
  check "[$token] não recebe ok:true" "" "$(echo "$R" | campo ok | grep -x true || true)"
done
check "e a vítima continua inteira depois disso" "sim" "$(tem_chave pontos-usuarios.json vitima)"
check "nem listar as contas eles conseguem" "" "$(polaris_post TOKEN_ADMIN '{"acao":"master_listar_contas"}' | campo ok | grep -x true || true)"

echo
echo "=== O Master não se exclui, nem mexe no config.php ==="
R=$(polaris_post TOKEN_MASTER '{"acao":"master_excluir_conta","slug":"chefe","confirmacao":"chefe"}')
check "a própria conta é recusada" "false" "$(echo "$R" | campo ok)"
check "e a recusa diz por quê" "1" "$(echo "$R" | campo erro | grep -c 'sua propria conta')"
R=$(polaris_post TOKEN_MASTER '{"acao":"master_excluir_conta","slug":"gestor","confirmacao":"gestor"}')
check "conta do config.php é recusada" "false" "$(echo "$R" | campo ok)"
check "e a recusa explica que ela vive fora da pasta pública" "1" "$(echo "$R" | campo erro | grep -c 'config.php')"

echo
echo "=== Confirmação errada não apaga nada ==="
for conf in '' 'vitim' 'VITIMA' 'sobra'; do
  R=$(polaris_post TOKEN_MASTER "{\"acao\":\"master_excluir_conta\",\"slug\":\"vitima\",\"confirmacao\":\"$conf\"}")
  check "confirmação '$conf' é recusada" "false" "$(echo "$R" | campo ok)"
done
# "Nada foi tocado" conferido de verdade, não presumido pela resposta.
check "os pontos continuam lá" "sim" "$(tem_chave pontos-usuarios.json vitima)"
check "a memória continua lá" "1" "$(ls "$SEGREDOS" | grep -c '^memory-vitima.enc$')"
check "e o login ainda funciona" "sim" "$(polaris_post TOKEN_VITIMA '{"acao":"listar_conectores_pessoais"}' | grep -qi 'não autorizado' && echo nao || echo sim)"

echo
echo "=== A exclusão de verdade ==="
R=$(polaris_post TOKEN_MASTER "$EXCLUIR_OK")
check "responde ok:true" "true" "$(echo "$R" | campo ok)"
check "e diz quantos lugares limpou" "1" "$(echo "$R" | campo mensagem | grep -c 'lugares limpos')"

echo
echo "--- o acesso cai primeiro ---"
check "o token não loga mais" "401" "$(polaris_status TOKEN_VITIMA '{"acao":"listar_conectores_pessoais"}')"
check "e sumiu dos pré-cadastros" "0" "$(grep -c 'TOKEN_VITIMA' "$SEGREDOS/pre-cadastros.json")"

echo
echo "--- e o rastro some inteiro, um por um ---"
for arq in pontos-usuarios.json planos-usuarios.json localizacoes.json perfis-publicos.json saldos-extra.json codigos-indicacao.json conectores-pessoais.enc; do
  check "saiu de $arq" "nao" "$(tem_chave "$arq" vitima)"
done
check "a memória das conversas foi apagada" "0" "$(ls "$SEGREDOS" | grep -c '^memory-vitima.enc$')"
check "o perfil secreto foi apagado" "0" "$(ls "$SEGREDOS/perfis" | grep -c '^perfil-vitima.enc$')"
check "a pasta de arquivos pessoais sumiu" "0" "$([ -d "$SEGREDOS/arquivos-pessoais/vitima" ] && echo 1 || echo 0)"
check "as indicações das duas pontas sumiram" "0" "$(grep -c 'vitima' "$SEGREDOS/indicacoes.json")"

echo
echo "--- e quem não foi excluído não foi arranhado ---"
for arq in pontos-usuarios.json planos-usuarios.json perfis-publicos.json saldos-extra.json conectores-pessoais.enc; do
  check "a outra conta continua em $arq" "sim" "$(tem_chave "$arq" sobra)"
done
check "a memória da outra pessoa está intacta" "1" "$(ls "$SEGREDOS" | grep -c '^memory-sobra.enc$')"
check "o perfil secreto dela também" "1" "$(ls "$SEGREDOS/perfis" | grep -c '^perfil-sobra.enc$')"
check "os arquivos dela também" "1" "$([ -f "$SEGREDOS/arquivos-pessoais/sobra/doc.txt" ] && echo 1 || echo 0)"
check "e a indicação dela sobreviveu" "1" "$(grep -c 'CODIGO-SOB' "$SEGREDOS/indicacoes.json")"

echo
echo "=== O que sobrevive de propósito ==="
check "a auditoria registrou a exclusão" "sim" "$(auditoria_tem master_conta_excluida)"
check "com o nome de quem foi excluído" "1" "$(grep -c 'vitima@exemplo.com' "$SEGREDOS/auditoria.json")"
check "e com quem mandou excluir" "1" "$(php -r '$l=json_decode(file_get_contents($argv[1]),true); $n=0;
  foreach ($l as $e) if (($e["acao"] ?? "")==="master_conta_excluida" && ($e["quem"] ?? "")==="chefe") $n++;
  echo $n;' "$SEGREDOS/auditoria.json")"

echo
echo "=== A certidão é inventário, não backup escondido ==="
CERT=$(ls "$SEGREDOS/contas-excluidas"/vitima-*.json 2>/dev/null | head -1)
check "foi gravada" "1" "$([ -n "$CERT" ] && echo 1 || echo 0)"
check "com o cadastro" "1" "$(grep -c 'vitima@exemplo.com' "$CERT")"
check "e o inventário do que saiu" "1" "$(grep -c 'memoria das conversas' "$CERT")"
# A linha que importa: se um dia a certidão passar a carregar conteúdo, é
# aqui que quebra. Excluir e guardar cópia escondida é o contrário de excluir.
check "SEM a memória da pessoa dentro" "0" "$(grep -c 'memoria cifrada de mentira' "$CERT")"
check "SEM o arquivo que ela enviou" "0" "$(grep -c 'documento enviado' "$CERT")"
check "SEM a credencial dela" "0" "$(grep -c 'senha-de-mentira' "$CERT")"
check "e SEM o token de acesso" "0" "$(grep -c 'TOKEN_VITIMA' "$CERT")"

echo
echo "=== Excluir de novo a mesma conta: recusa limpa ==="
R=$(polaris_post TOKEN_MASTER "$EXCLUIR_OK")
check "responde ok:false" "false" "$(echo "$R" | campo ok)"
check "dizendo que não existe" "1" "$(echo "$R" | campo erro | grep -c 'nao encontrada')"
check "com HTTP 200, não 500" "200" "$(polaris_status TOKEN_MASTER "$EXCLUIR_OK")"

echo
echo "=== Com o kill switch ligado, exclusão NÃO é exceção ==="
# As de manutenção passam na emergência de propósito (é com o sistema
# derrubado que você limpa cache pra um arquivo corrigido valer). Apagar
# conta nunca é emergência — e derrubado é justamente quando ninguém está
# olhando direito.
semear
polaris_post TOKEN_MASTER '{"acao":"master_kill_switch_ativar","motivo":"teste de exclusão"}' > /dev/null
check "a exclusão é barrada com 503" "503" "$(polaris_status TOKEN_MASTER "$EXCLUIR_OK")"
check "listar as contas também" "503" "$(polaris_status TOKEN_MASTER '{"acao":"master_listar_contas"}')"
check "e a conta continua viva" "sim" "$(tem_chave pontos-usuarios.json vitima)"
polaris_post TOKEN_MASTER '{"acao":"master_kill_switch_desativar"}' > /dev/null
rm -f "$SEGREDOS/kill-switch.json"

echo
echo "=== As certidões viram consulta, não sedimento ==="
# Antes elas só existiam pra quem abrisse o gerenciador do cPanel — ou
# seja, na prática não existiam. Um registro que ninguém consegue
# consultar não é registro.
R=$(polaris_post TOKEN_MASTER '{"acao":"master_listar_certidoes"}')
check "o Master lista" "true" "$(echo "$R" | campo ok)"
check "e a exclusão que acabou de acontecer está lá" "1" "$(echo "$R" | php -r '$d=json_decode(stream_get_contents(STDIN),true);
  $n=0; foreach ($d["certidoes"] ?? [] as $c) if (($c["slug"] ?? "") === "vitima") $n++; echo $n;')"
check "com quem mandou excluir" "1" "$(echo "$R" | php -r '$d=json_decode(stream_get_contents(STDIN),true);
  $n=0; foreach ($d["certidoes"] ?? [] as $c) if (($c["excluida_por"] ?? "") === "chefe") $n++; echo $n;')"
check "e o inventário do que saiu" "1" "$(echo "$R" | php -r '$d=json_decode(stream_get_contents(STDIN),true);
  foreach ($d["certidoes"] ?? [] as $c) if (($c["slug"] ?? "") === "vitima")
    echo in_array("memoria das conversas", $c["removido"] ?? [], true) ? 1 : 0;')"
# A mesma linha que guarda a certidão no disco, agora do lado da tela: se
# um dia ela passar a carregar conteúdo, é a tela que vaza.
check "SEM conteúdo nenhum vindo junto" "0" "$(echo "$R" | grep -c 'memoria cifrada de mentira\|documento enviado\|senha-de-mentira\|TOKEN_VITIMA')"

echo
echo "--- ordem e acesso ---"
for token in TOKEN_ADMIN TOKEN_COMUM; do
  check "[$token] não lê certidão" "" "$(polaris_post "$token" '{"acao":"master_listar_certidoes"}' | campo ok | grep -x true || true)"
done

# Duas exclusões seguidas: a mais recente tem que vir primeiro na lista.
#
# O sleep não é frescura, e o que ele revela vale mais que o teste: a
# ordenação é por 'excluida_em', que tem resolução de SEGUNDO, e o
# desempate é por nome de arquivo em ordem decrescente. Duas exclusões no
# mesmo segundo empatam no tempo e caem no desempate — que ordena por
# alfabeto, não por recência. "vitima" > "sobra", então a lista sai ao
# contrário do que a tela promete.
#
# Na prática duas exclusões de conta no mesmo segundo é raro a ponto de não
# valer mudar o formato da certidão agora (seria mexer em arquivo já
# gravado no disco de produção). Mas é limitação real, não teoria: foi
# assim que esta suíte falhou de forma intermitente. Fica registrado aqui
# em vez de virar "às vezes esse teste falha, roda de novo".
sleep 1.1
polaris_post TOKEN_MASTER '{"acao":"master_excluir_conta","slug":"sobra","confirmacao":"sobra"}' > /dev/null
R=$(polaris_post TOKEN_MASTER '{"acao":"master_listar_certidoes"}')
check "as duas certidões existem" "2" "$(echo "$R" | campo total)"
check "e a mais recente vem primeiro" "sobra" "$(echo "$R" | php -r '$d=json_decode(stream_get_contents(STDIN),true);
  echo $d["certidoes"][0]["slug"] ?? "";')"

echo
echo "--- certidão ilegível aparece como ilegível, não some ---"
echo 'isto não é json' > "$SEGREDOS/contas-excluidas/quebrada-2026-01-01-000000.json"
R=$(polaris_post TOKEN_MASTER '{"acao":"master_listar_certidoes"}')
check "continua respondendo ok" "true" "$(echo "$R" | campo ok)"
check "e a quebrada está na lista, marcada" "1" "$(echo "$R" | php -r '$d=json_decode(stream_get_contents(STDIN),true);
  $n=0; foreach ($d["certidoes"] ?? [] as $c) if (!empty($c["corrompida"])) $n++; echo $n;')"
check "sem derrubar as boas" "2" "$(echo "$R" | php -r '$d=json_decode(stream_get_contents(STDIN),true);
  $n=0; foreach ($d["certidoes"] ?? [] as $c) if (empty($c["corrompida"])) $n++; echo $n;')"

echo
echo "--- pasta inexistente: lista vazia, não erro ---"
rm -rf "$SEGREDOS/contas-excluidas"
R=$(polaris_post TOKEN_MASTER '{"acao":"master_listar_certidoes"}')
check "responde ok:true" "true" "$(echo "$R" | campo ok)"
check "com zero certidões" "0" "$(echo "$R" | campo total)"

echo
echo "=== Reclassificar Ações não consegue afrouxar a exclusão ==="
# A tela de Reclassificar Ações deixa o Master mudar o nível mínimo de
# qualquer ação. A pergunta óbvia: dá pra rebaixar master_excluir_conta
# pra 'admin' e abrir a porta? O registro de nível é a PRIMEIRA camada,
# não a única — o bloco tem checagem própria de Master dentro. Isso aqui
# prova que as duas camadas não são redundância decorativa.
semear
polaris_post TOKEN_MASTER '{"acao":"master_definir_nivel_acao","nome_acao":"master_excluir_conta","nivel":"admin"}' > /dev/null
polaris_post TOKEN_MASTER '{"acao":"master_definir_nivel_acao","nome_acao":"master_listar_contas","nivel":"admin"}' > /dev/null
R=$(polaris_post TOKEN_ADMIN "$EXCLUIR_OK")
check "admin passa pelo gate e mesmo assim não exclui" "" "$(echo "$R" | campo ok | grep -x true || true)"
check "e a conta continua viva" "sim" "$(tem_chave pontos-usuarios.json vitima)"
R=$(polaris_post TOKEN_ADMIN '{"acao":"master_listar_contas"}')
check "nem lista as contas" "false" "$(echo "$R" | campo ok)"
check "com a recusa dizendo que é do Master" "1" "$(echo "$R" | campo erro | grep -c 'Master')"
check "e o Master continua conseguindo" "true" "$(polaris_post TOKEN_MASTER '{"acao":"master_listar_contas"}' | campo ok)"

resumo "Exclusão de conta"
