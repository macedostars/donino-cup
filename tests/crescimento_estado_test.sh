#!/usr/bin/env bash
# Crescimento do estado — medido RODANDO, não lendo o código.
#
# POR QUE ESTA SUÍTE EXISTE, E É UMA HISTÓRIA DE ERRO MEU
#
# Eu publiquei um documento dizendo que midias.json e mencoes.json
# cresciam sem limite e chegariam a 136 MB em cinco anos. Os dois TÊM
# poda — 300 e 200 — e nunca passam de dezenas de KB. O erro veio de
# procurar "array_slice" perto da linha de escrita com expressão
# regular: nesses dois o slice está na linha ANTERIOR, fora da janela
# que eu olhei.
#
# E o erro acontece nos dois sentidos: a mesma varredura deu NENHUMA
# para notificacoes.json, que tem poda desde 13/09 — lá o slice está
# dentro dos argumentos da escrita, com um limite que é constante e não
# número literal.
#
# A conclusão é que nenhuma leitura de código responde essa pergunta com
# segurança. Só uma coisa responde: fazer o append de verdade milhares de
# vezes e olhar o tamanho do arquivo. Se platôa, tem poda. Se sobe em
# linha reta, não tem. É isso que esta suíte faz, com as funções reais
# recortadas do polaris.php.
#
# Uso: bash tests/crescimento_estado_test.sh

source "$(dirname "${BASH_SOURCE[0]}")/lib.sh"
RAIZ="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
TMP="$(mktemp -d)"
trap 'rm -rf "$TMP"' EXIT

php "$RAIZ/tests/extrair_funcoes.php" "$TMP/f.php" \
  polaris_json_ler polaris_json_escrever polaris_json_transacao polaris_estado_log \
  polaris_salvar_notificacoes polaris_registrar_midia \
  polaris_ler_ranking polaris_salvar_ranking > /dev/null 2>&1

cat > "$TMP/medir.php" <<'PHPEOF'
<?php
$dir = sys_get_temp_dir() . '/cresc-' . getmypid(); @mkdir($dir);
define('POLARIS_SECRETS_DIR', $dir);
require $argv[1];
define('NOTIFICACOES_FILE', POLARIS_SECRETS_DIR . '/notificacoes.json');
define('MIDIAS_FILE',       POLARIS_SECRETS_DIR . '/midias.json');
define('RANKING_FILE',      POLARIS_SECRETS_DIR . '/ranking-desempenho.json');
define('NOTIFICACOES_LIMITE', 400);

$alvo = $argv[2];
$ap = [
  'notificacoes' => fn($i) => polaris_salvar_notificacoes(array_merge(
      polaris_json_ler(NOTIFICACOES_FILE), [['id'=>"n$i",'texto'=>str_repeat('x',90),'ts'=>1,'lida_por'=>[]]])),
  'midias' => fn($i) => polaris_registrar_midia('p'.($i%50), 'imagem', 'gerou', "a$i.png"),
  // Uma pessoa só, de propósito: é assim que se vê a poda POR PESSOA.
  'ranking_uma_pessoa' => fn($i) => polaris_salvar_ranking(array_merge_recursive(
      polaris_ler_ranking(), ['p1' => [['titulo'=>"t$i",'valor'=>'1','ts'=>1]]])),
  // Cinquenta pessoas: o arquivo cresce com gente, não com tempo.
  'ranking_muitas' => fn($i) => polaris_salvar_ranking(array_merge_recursive(
      polaris_ler_ranking(), ['p'.($i%50) => [['titulo'=>"t$i",'valor'=>'1','ts'=>1]]])),
][$alvo];

$arqs = ['notificacoes'=>NOTIFICACOES_FILE,'midias'=>MIDIAS_FILE,
         'ranking_uma_pessoa'=>RANKING_FILE,'ranking_muitas'=>RANKING_FILE];
$arq = $arqs[$alvo];
@unlink($arq);
$m = [];
// clearstatcache antes de cada filesize: o PHP guarda o resultado de stat
// por caminho, e sem limpar, filesize() devolve o PRIMEIRO tamanho para
// sempre — fazia o ranking de 50 pessoas (que cresce de 22 KB para 113 KB)
// ser lido como PLATOOU. É medição, não o produto: a poda por pessoa está
// correta.
for ($i = 1; $i <= 3000; $i++) { $ap($i); if ($i === 600 || $i === 3000) { clearstatcache(true, $arq); $m[$i] = @filesize($arq) ?: 0; } }
array_map('unlink', glob("$dir/*")); @rmdir($dir);
// "platôa" = cinco vezes mais appends não fizeram o arquivo passar de
// 5% maior. Folga de 5% porque o conteúdo de cada registro varia.
echo ($m[3000] <= $m[600] * 1.05 ? 'PLATOOU' : 'CRESCEU'), ' ', $m[600], ' ', $m[3000], "\n";
PHPEOF

medir() { php "$TMP/medir.php" "$TMP/f.php" "$1" 2>/dev/null; }

echo "=== Os arquivos de uso frequente param de crescer ==="
for CASO in notificacoes midias ranking_uma_pessoa; do
  R="$(medir "$CASO")"
  echo "  ($CASO: 600 appends = $(echo $R | cut -d' ' -f2) bytes · 3.000 appends = $(echo $R | cut -d' ' -f3) bytes)"
  check "$CASO platôa" "PLATOOU" "$(echo $R | cut -d' ' -f1)"
done

echo ""
echo "=== E o ranking cresce com GENTE, não com tempo ==="
# A poda é por pessoa: cinquenta pessoas enchendo o histórico delas fazem
# o arquivo crescer, e isso é certo. O que não pode é uma pessoa sozinha
# empurrar o arquivo pra sempre — esse é o caso acima.
R="$(medir ranking_muitas)"
echo "  (50 pessoas: 600 appends = $(echo $R | cut -d' ' -f2) bytes · 3.000 = $(echo $R | cut -d' ' -f3) bytes)"
check "com 50 pessoas ele cresce mesmo" "CRESCEU" "$(echo $R | cut -d' ' -f1)"

echo ""
echo "=== O teto por pessoa está declarado, não escondido num número solto ==="
check "RANKING_LIMITE_POR_PESSOA existe" "1" \
  "$(grep -c "define('RANKING_LIMITE_POR_PESSOA', 200)" "$RAIZ/polaris.php")"
# Mesmo motivo de NOTIFICACOES_LIMITE: o extrator recorta função, não
# define() — sem o padrão de leitura com defined(), a função quebra fora
# do polaris.php e a suíte inteira cai com "Undefined constant".
check "e a função lê com defensiva" "1" \
  "$(grep -c "defined('RANKING_LIMITE_POR_PESSOA') ? RANKING_LIMITE_POR_PESSOA : 200" "$RAIZ/polaris.php")"

resumo "Crescimento do estado"
