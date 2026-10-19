#!/usr/bin/env bash
# O acervo em domínio público — a prateleira que não depende de contrato.
#
# O QUE ESTA SUÍTE GUARDA
# O acervo é a primeira área do produto cujo conteúdo vem de fora: o
# catálogo é gerado contra o archive.org e o vídeo toca de lá. Isso traz
# três formas de errar que nenhuma outra área tinha, e são essas três que
# os testes daqui travam.
#
# 1. CATÁLOGO INVENTADO. O gerador não pode escrever título que o
#    archive.org não confirmou. Um identificador com uma letra trocada
#    vira aviso no terminal, nunca cartão quebrado no aplicativo.
#
# 2. REDE CAÍDA APAGANDO ACERVO BOM. Se o archive.org não responder, o
#    gerador para sem escrever. Gerador que zera catálogo numa oscilação
#    some com conteúdo do ar sem ninguém ter mexido em nada — e o dono do
#    produto descobre por reclamação, não por log.
#
# 3. PLAYER APONTANDO PRA FORA. A URL do vídeo vem de arquivo nosso, mas
#    confiar sem conferir foi exatamente o defeito do ?stream= que eu
#    apontei na especificação que chegou. O backend confere que a URL
#    começa em https://archive.org/ e descarta o resto.
set -uo pipefail
source "$(dirname "${BASH_SOURCE[0]}")/lib.sh"

RAIZ="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
FONTE="$RAIZ/index-integrado.html"
PHP="$RAIZ/polaris.php"
GER="$RAIZ/ferramentas/gerar-acervo.js"
CUR="$RAIZ/ferramentas/acervo-curadoria.js"

echo "=== A curadoria é humana, e cada título diz por que está lá ==="
check "acervo-curadoria.js existe"                   "1" \
  "$([ -f "$CUR" ] && echo 1 || echo 0)"
check "a curadoria carrega como módulo"              "1" \
  "$(node -e "require('$CUR')" >/dev/null 2>&1 && echo 1 || echo 0)"
# Motivo escrito não é papel: é o filtro que impede a lista de virar
# despejo de identificador. O gerador recusa entrada sem ele.
check "todo título tem o motivo escrito"             "0" \
  "$(node -e "
     const c = require('$CUR');
     console.log(c.filter((x) => !x.porque || !x.porque.trim()).length);
  ")"
check "todo slug está no formato [a-z0-9-]"          "0" \
  "$(node -e "
     const c = require('$CUR');
     console.log(c.filter((x) => !/^[a-z0-9-]+\$/.test(x.slug || '')).length);
  ")"
check "nenhum slug repetido"                         "1" \
  "$(node -e "
     const c = require('$CUR');
     const s = new Set(c.map((x) => x.slug));
     console.log(s.size === c.length ? 1 : 0);
  ")"

echo ""
echo "=== O gerador é um portão, não um copiador ==="
check "o gerador existe"                             "1" \
  "$([ -f "$GER" ] && echo 1 || echo 0)"
check "busca o metadata do archive.org"              "1" \
  "$(grep -c "archive.org/metadata/" "$GER")"
check "exige mediatype=movies"                       "1" \
  "$(grep -c "mediatype !== 'movies'" "$GER")"
check "exige um .mp4 tocável (escolherVideo)"        "1" \
  "$(grep -c "function escolherVideo" "$GER")"
check "recusa entrada sem o motivo escrito"          "1" \
  "$(grep -c "sem o motivo escrito" "$GER")"
# A trava mais cara desta suíte.
check "rede caída NÃO escreve arquivo"               "1" \
  "$(grep -c "NAO escrevi nada" "$GER")"
check "e sai com código próprio (2), não 0"          "1" \
  "$(grep -c "process.exit(2)" "$GER")"

echo ""
echo "=== E isso roda de verdade: sem archive.org, nada é escrito ==="
# Roda o gerador de uma raiz temporária, com a rede apontada pra um lugar
# que não responde. O arquivo bom fica intacto — que é o ponto inteiro.
AREA="$(mktemp -d)"
mkdir -p "$AREA/ferramentas"
cp "$GER" "$AREA/ferramentas/"
cp "$CUR" "$AREA/ferramentas/"
printf '[{"slug":"ja-existia","titulo":"catalogo bom","video":"https://archive.org/download/x/y.mp4","fonte":"https://archive.org/details/x"}]\n' > "$AREA/acervo-publico.json"
ANTES="$(cat "$AREA/acervo-publico.json")"
# A rede cai DENTRO do processo do gerador: antes de ele rodar, o fetch
# passa a falhar como falha sem rede ("fetch failed", causa ENOTFOUND).
# Antes isto apontava HTTPS_PROXY pra 203.0.113.1 — mas o fetch do Node
# ignora HTTPS_PROXY. Numa máquina sem internet a suíte passava; no CI,
# que tem internet, o gerador falava com o archive.org e reescrevia o
# catálogo. Agora o resultado não depende de a máquina ter saída.
cat > "$AREA/rede-caida.js" <<'JS'
globalThis.fetch = async () => {
  const causa = Object.assign(new Error('getaddrinfo ENOTFOUND archive.org'), { code: 'ENOTFOUND' });
  throw new TypeError('fetch failed', { cause: causa });
};
JS
(cd "$AREA" && node --require ./rede-caida.js ferramentas/gerar-acervo.js >/dev/null 2>&1)
SAIDA_GER=$?
check "o gerador recusou (saída 2)"                  "2" "$SAIDA_GER"
check "e o catálogo que existia ficou intacto"       "sim" \
  "$([ "$ANTES" = "$(cat "$AREA/acervo-publico.json")" ] && echo sim || echo "NAO — foi sobrescrito")"
rm -rf "$AREA"

echo ""
echo "=== O backend não confia na própria URL sem conferir ==="
check "a trava de URL existe"                        "1" \
  "$(grep -c "function polaris_acervo_url_confiavel" "$PHP")"
check "e exige https://archive.org/"                 "1" \
  "$(grep -c "strpos(\$u, 'https://archive.org/') === 0" "$PHP")"
check "o catálogo descarta vídeo fora dali"          "1" \
  "$(grep -c "if (!polaris_acervo_url_confiavel(\$t\['video'\] ?? '')) continue;" "$PHP")"
check "e descarta título sem fonte pra atribuir"     "1" \
  "$(grep -c "if (!polaris_acervo_url_confiavel(\$t\['fonte'\] ?? '')) continue;" "$PHP")"
# A trava roda de verdade, não só existe escrita.
check "a trava recusa http:// e aceita archive.org"  "recusa-aceita" \
  "$(php -r "
     \$c = file_get_contents('$PHP');
     preg_match('/function polaris_acervo_url_confiavel.*?\n}/s', \$c, \$m);
     eval(\$m[0]);
     echo (polaris_acervo_url_confiavel('http://evil.example/x.mp4') ? 'aceita' : 'recusa');
     echo '-';
     echo (polaris_acervo_url_confiavel('https://archive.org/download/a/b.mp4') ? 'aceita' : 'recusa');
  ")"

echo ""
echo "=== As duas ações passam pela porta única e pela permissão ==="
check "acervo_listar existe"                         "1" \
  "$(grep -c "=== 'acervo_listar'" "$PHP")"
check "acervo_marcar existe"                         "1" \
  "$(grep -c "=== 'acervo_marcar'" "$PHP")"
# TRÊS, não duas: acervo_listar, acervo_marcar, e agora a contagem que
# viaja com guias_disponiveis para o menu saber se há título a mostrar.
# Essa terceira nasceu em 15/09, quando o Chrome mostrou que o Acervo
# ficava invisível no servidor real — o item dependia da lista de guias
# escritos, que vem do config e ainda não foi colado.
check "as três conferem a área"                     "3" \
  "$(grep -c "polaris_usuario_tem_area(\$currentUser, ACERVO_AREA)" "$PHP")"
# Área nova é área que alguém esquece de dar. Esta reusa a dos guias.
check "e a área é a mesma dos guias"                 "1" \
  "$(grep -c "define('ACERVO_AREA', 'guias')" "$PHP")"
check "a gravação é transação com trava"             "1" \
  "$(grep -c "polaris_json_transacao(ACERVO_PROGRESSO_FILE" "$PHP")"
check "com teto por pessoa, lido com defensiva"      "1" \
  "$(grep -c "defined('ACERVO_LIMITE_POR_PESSOA') ? ACERVO_LIMITE_POR_PESSOA : 60" "$PHP")"

echo ""
echo "=== As constantes moram no bloco do topo ==="
# Constante NÃO é içada em PHP; função é. Uma define() no meio do arquivo
# quebra todo chamador acima dela — já custou um 500 nesta sessão, com o
# PERFIS_PUBLICOS_FILE. Estas ficam acima da primeira ação.
LINHA_CONST="$(grep -n "define('ACERVO_PUBLICO_FILE'" "$PHP" | cut -d: -f1)"
LINHA_USO="$(grep -n "=== 'acervo_listar'" "$PHP" | cut -d: -f1)"
check "ACERVO_PUBLICO_FILE é definida antes do uso"  "sim" \
  "$([ "$LINHA_CONST" -lt "$LINHA_USO" ] && echo sim || echo "NAO (const=$LINHA_CONST uso=$LINHA_USO)")"
check "o catálogo NÃO mora em polaris-secrets"       "1" \
  "$(grep -c "define('ACERVO_PUBLICO_FILE', __DIR__ . '/../acervo-publico.json')" "$PHP")"
check "mas o progresso mora, porque é de pessoa"     "1" \
  "$(grep -c "define('ACERVO_PROGRESSO_FILE', POLARIS_SECRETS_DIR" "$PHP")"

echo ""
echo "=== A tela diz de onde vem e o que a fonte declara ==="
check "AcervoView existe"                            "1" \
  "$(grep -c "^function AcervoView" "$FONTE")"
check "a vista está ligada"                          "1" \
  "$(grep -c 'vista === "acervo"' "$FONTE")"
check "a tela tem título e sobrenome"                "1" \
  "$(grep -c 'acervo:                \["Guias",    "Acervo em domínio público"\]' "$FONTE")"
check "o item mora no grupo guias"                   "1" \
  "$(grep -c 'grupo: "guias", Icon: IconMemoria, nome: "Acervo em domínio público"' "$FONTE")"
check "e não nasceu grupo novo pra ele"              "0" \
  "$(grep -c 'key: "acervo"' "$FONTE")"
# A atribuição no cartão, não no rodapé — rodapé é onde ela morre.
check "o Internet Archive é nomeado na tela"         "1" \
  "$(grep -c "Hospedado pelo Internet Archive, uma biblioteca pública" "$FONTE")"
check "e diz que o Polaris não guarda cópia"         "1" \
  "$(grep -c "O Polaris não guarda cópia deste filme" "$FONTE")"
check "sem declaração de licença, a tela fala"       "1" \
  "$(grep -c "A fonte não declara licença para esta obra" "$FONTE")"
check "acervo vazio tem texto próprio, não erro"     "1" \
  "$(grep -c "O acervo ainda está vazio" "$FONTE")"

echo ""
echo "=== Cada filme com a SUA capa — o defeito que já voltou duas vezes ==="
# Os 33 guias antigos abriam com a mesma foto. Os 43 cartões do Play
# nasceram com o mesmo ícone. Esta estante nasceu com o mesmo ícone
# também, e foi pego na revisão em Chrome. Numa prateleira de filme a
# capa é COMO a pessoa reconhece o que está vendo.
check "o gerador monta a capa de cada item"          "1" \
  "$(grep -c "archive.org/services/img/" "$GER")"
check "o backend passa a capa pela mesma trava"      "1" \
  "$(grep -c "polaris_acervo_url_confiavel(\$t\['capa'\] ?? '') ? (string) \$t\['capa'\] : ''" "$PHP")"
check "a tela desenha a capa"                        "1" \
  "$(grep -c "x.capa && (" "$FONTE")"
# O recuo tem que ser visível, e essa parte estava errada na primeira
# versão: escondia a imagem quebrada e não punha nada no lugar — o cartão
# ficava vazio. O ícone agora fica ATRÁS, sempre desenhado.
check "o ícone fica atrás, sempre desenhado"         "1" \
  "$(grep -c 'position: "absolute", inset: 0, display: "flex", alignItems: "center", justifyContent: "center" }}>' "$FONTE")"
check "e a imagem some sem levar o cartão junto"     "1" \
  "$(grep -c 'e.currentTarget.style.visibility = "hidden"' "$FONTE")"
check "capa quebrada NAO usa display:none"           "0" \
  "$(grep -c 'onError={(e) => { e.currentTarget.style.display = "none"; }}' "$FONTE")"
# Os tokens de tema do app são T.error e T.warn. T.danger e T.warning não
# existem: escrevê-los não quebra nada visível, a cor só não aplica — que
# é pior, porque passa despercebido. Aconteceu nesta tela.
check "nenhum T.danger inventado no arquivo"         "0" \
  "$(grep -c "T\.danger" "$FONTE")"
check "nenhum T.warning inventado no arquivo"        "0" \
  "$(grep -c "T\.warning" "$FONTE")"
check "e o compilado tem a tela"                     "1" \
  "$([ "$(grep -c 'AcervoView' "$RAIZ/index.html")" -gt 0 ] && echo 1 || echo 0)"

echo ""
echo "=== O pacote leva o catálogo, e o LEIA diz como enchê-lo ==="
PAC="$(mktemp -d)"
node "$RAIZ/ferramentas/montar-pacote.js" v2.9.0 "$PAC" >/dev/null 2>&1
LEIA_PAC="$PAC/pacote/LEIA-COMO-SUBIR-E-TESTAR.md"
check "o montador conhece o acervo-publico.json"     "1" \
  "$(grep -c "acervo-publico.json', 'acervo-publico.json'" "$RAIZ/ferramentas/montar-pacote.js")"
check "o LEIA diz qual comando enche o acervo"       "1" \
  "$(grep -c 'node ferramentas/gerar-acervo.js' "$LEIA_PAC")"
check "e avisa que rede caída não apaga catálogo"    "1" \
  "$(grep -c 'NAO apaga o catalogo que ja existia' "$LEIA_PAC")"
rm -rf "$PAC"

resumo "Acervo em domínio público"
