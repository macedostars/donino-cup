// Monta o pacote de implantação — e se recusa a fechar se faltar dependência.
//
// POR QUE ESTE ARQUIVO EXISTE
// O pacote v12 foi montado à mão, arquivo por arquivo. Ele levava o
// polaris.php e NÃO levava o estado.php, que o polaris.php exige na linha
// 54, antes de qualquer outra coisa. Na 3.0 não deu em nada — o estado.php
// já estava lá de um pacote anterior. Na raiz, que rodava o polaris.php
// antigo (que não precisava dele), a API morreu no segundo em que o upload
// terminou:
//
//   PHP Fatal error: Failed opening required '.../api/estado.php'
//   in .../api/polaris.php on line 54
//
// Lista feita à mão esquece. Este montador lê os require do próprio código
// e fecha a conta sozinho.
//
// A REGRA
// Todo arquivo de que o pacote depende tem que estar em UM dos dois lugares:
//   - VAI NO PACOTE  (lista CONTEUDO abaixo), ou
//   - JÁ NO SERVIDOR (lista JA_NO_SERVIDOR, que vira checklist no LEIA)
// Nenhum pode ficar de fora dos dois. É exatamente essa terceira
// possibilidade — nem enviado, nem declarado — que derrubou a raiz.
//
// Uso: node ferramentas/montar-pacote.js <versão> <pasta-de-saída>

const fs = require('fs');
const path = require('path');

// A raiz pode vir por variável de ambiente pra que uma CÓPIA deste
// montador (o teste faz uma, sem uma dependência, pra provar que a
// recusa funciona) continue olhando o repositório de verdade, e não a
// pasta temporária onde a cópia está.
const RAIZ = process.env.POLARIS_RAIZ ? path.resolve(process.env.POLARIS_RAIZ) : path.resolve(__dirname, '..');
const versao = process.argv[2];
const saida = process.argv[3];
if (!versao || !saida) { console.error('uso: node ferramentas/montar-pacote.js <versao> <pasta-saida>'); process.exit(1); }

// --- O que vai no pacote: origem no repositório -> destino no servidor ---
const CONTEUDO = [
  ['index.html',                       'index.html',                       '3.0/'],
  ['urso-mascote.png',                 'urso-mascote.png',                 '3.0/'],
  ['manifest.json',                    'manifest.json',                    '3.0/'],
  ['sw.js',                            'sw.js',                            '3.0/'],
  ['icone-180.png',                    'icone-180.png',                    '3.0/'],
  ['icone-192.png',                    'icone-192.png',                    '3.0/'],
  ['icone-512.png',                    'icone-512.png',                    '3.0/'],
  ['icone-512-maskable.png',           'icone-512-maskable.png',           '3.0/'],
  ['videos/starspolaris-abertura.mp4', 'videos/starspolaris-abertura.mp4', '3.0/videos/'],
  ['polaris.php',                      'api/polaris.php',                  '3.0/api/'],
  ['estado.php',                       'api/estado.php',                   '3.0/api/'],
  ['conectores.php',                   'api/conectores.php',               '3.0/api/'],
  // Dependência de TEMPO DE EXECUÇÃO, não de require: o polaris.php roda
  // este arquivo com proc_open, num sandbox (open_basedir, disable_functions,
  // allow_url_fopen=0, ulimit). Faltando ele, polaris_sandbox_conector()
  // devolve null e o chamador CAI NO CAMINHO DIRETO — a ação do conector
  // roda sem o sandbox, em silêncio. O fallback existe pra hospedagem sem
  // proc_open; worker ausente é indistinguível disso.
  ['conector-worker.php',              'api/conector-worker.php',          '3.0/api/'],
  // O próprio polaris.php declara 'api/fases.php' como ARQUIVO PRINCIPAL
  // no painel de diagnóstico (lista tamanho e data de cada um pra conferir
  // se produção bate com o deploy). Declarado principal e nunca enviado: o
  // diagnóstico reportaria 'existe: false' pra sempre. Resolve o config nas
  // duas profundidades — conferido, e coberto por profundidade_config_test.
  ['fases.php',                        'api/fases.php',                    '3.0/api/'],
  ['guias/app-guia-completo.html',     'guias/app-guia-completo.html',     'raiz do site'],
  // O atalho /master. O código cita master/index.html em três lugares e o
  // arquivo não existia nesta linha do projeto — /master dava 404. Veio da
  // outra linha na unificação; é um redirecionador de 1,4 KB, não um app.
  ['master/index.html',                'master/index.html',                'raiz do site, pasta master/'],
  // O FUNIL DE VENDA. Estes quatro existiam no repositório e ficavam de
  // fora de todo pacote: a cada implantação o app subia e a porta de
  // entrada do cliente não. O estado deles no servidor era desconhecido.
  // cadastro.php mora na RAIZ do site (procura o config 1 ou 2 níveis
  // acima); checkout_self_service.php mora em api/ (2 ou 3 níveis) — ver
  // tests/profundidade_config_test.sh, que já cobra essa diferença.
  ['planos.html',                      'planos.html',                      'raiz do site'],
  ['cadastro.php',                     'cadastro.php',                     'raiz do site'],
  ['checkout_self_service.php',        'api/checkout_self_service.php',    '3.0/api/'],
  ['termos/index.html',                'termos/index.html',                'raiz do site, pasta termos/'],
  ['.htaccess',                        'htaccess.txt',                     'raiz E 3.0, renomeado'],
];

// --- O que NÃO vai (pesado demais) e portanto tem que já estar lá ---
// Vira checklist no LEIA. Declarar aqui é uma decisão consciente; não
// declarar e não enviar é o erro que este montador existe pra impedir.
const JA_NO_SERVIDOR = [
  'videos/starspolaris-chat-bg.mp4',
  'mascote/',
];

// Os três vídeos do mascote foram recomprimidos (metade do tamanho) e vão
// junto mesmo com a pasta mascote/ declarada como "já no servidor", porque
// o que está lá pode ser a versão antiga. Continuam indo até haver certeza
// de que a versão nova subiu — mandar de novo custa upload; não mandar
// custa um núcleo quebrado, que é o erro caro. Quem já subiu a v15 pode
// pular esses três arquivos: o LEIA diz isso. O quarto (nucleo-polaris.mp4)
// não é referenciado por nada e por isso não vai.
const EXTRAS_DESTA_VEZ = [
  ['mascote/nucleo-abertura-video.mp4', 'mascote/nucleo-abertura-video.mp4', '3.0/mascote/'],
  ['mascote/nucleo-masculino.mp4',      'mascote/nucleo-masculino.mp4',      '3.0/mascote/'],
  ['mascote/nucleo-feminino.mp4',       'mascote/nucleo-feminino.mp4',       '3.0/mascote/'],
];
CONTEUDO.push(...EXTRAS_DESTA_VEZ);

// ------------------------------------------------------------------ deps
// Só require/include com caminho literal em __DIR__ — que é como o
// projeto inteiro escreve. Comentários de linha saem antes, senão um
// require citado dentro de um comentário viraria dependência fantasma.
function dependenciasPhp(arqRel) {
  const abs = path.join(RAIZ, arqRel);
  if (!fs.existsSync(abs)) return [];
  const txt = fs.readFileSync(abs, 'utf8').replace(/^[ \t]*\/\/.*$/gm, '');
  const achados = new Set();
  // require/include — a dependência óbvia
  const reReq = /(?:require|include)(?:_once)?\s*(?:\(\s*)?__DIR__\s*\.\s*'\/([A-Za-z0-9_.\/-]+\.php)'/g;
  let m; while ((m = reReq.exec(txt)) !== null) achados.add(m[1]);
  // E a que NINGUÉM via: script executado em tempo de execução, por
  // proc_open/exec/shell_exec. O polaris.php roda o conector-worker.php
  // assim, dentro de um sandbox — e por não ser um require, ficava fora do
  // fecho. Faltando no servidor, o sandbox some sem ninguém notar.
  //
  // Casa por LINHA, e só onde há contexto de execução: a primeira versão
  // desta regra olhava qualquer __DIR__ . '/x.php' e passou a acusar os
  // candidatos de config ('../../polaris-secrets/config.php') como
  // dependência faltando. Precisão importa mais que abrangência aqui —
  // um montador que recusa por engano vira um montador que se desliga.
  const reExec = /(?:escapeshellarg|proc_open|shell_exec|passthru|popen|\bexec)\s*\([^\n]*__DIR__\s*\.\s*'\/([A-Za-z0-9_.\/-]+\.php)'/g;
  while ((m = reExec.exec(txt)) !== null) achados.add(m[1]);
  return [...achados];
}

function fechoPhp(sementes) {
  const vistos = new Set(), fila = [...sementes];
  while (fila.length) {
    const a = fila.shift();
    if (vistos.has(a)) continue;
    vistos.add(a);
    for (const d of dependenciasPhp(a)) if (!vistos.has(d)) fila.push(d);
  }
  return vistos;
}

// -------------------------------------------------------------- assets
// O que o app pede do próprio servidor. Caminho absoluto (com barra na
// frente) já é barrado pelo compilar-index.js; aqui é sobre existir.
function assetsDoApp() {
  const html = fs.readFileSync(path.join(RAIZ, 'index.html'), 'utf8');
  const re = /"((?:videos|mascote|guias)\/[A-Za-z0-9_.-]+|urso-mascote\.png|icone-\d+\.png|manifest\.json|sw\.js)"/g;
  const achados = new Set();
  let m; while ((m = re.exec(html)) !== null) achados.add(m[1]);
  return [...achados].sort();
}

// ------------------------------------------------------------ conferência
const enviados = new Set(CONTEUDO.map(([origem]) => origem));
const declarados = JA_NO_SERVIDOR;
const cobre = (alvo) =>
  enviados.has(alvo) || declarados.some((d) => d.endsWith('/') ? alvo.startsWith(d) : d === alvo);

const erros = [];

// 1) todo arquivo listado existe mesmo no repositório
for (const [origem] of CONTEUDO) {
  if (!fs.existsSync(path.join(RAIZ, origem))) erros.push(`arquivo listado nao existe no repositorio: ${origem}`);
}

// 2) o fecho de require de todo PHP enviado esta coberto
const phpEnviados = [...enviados].filter((f) => f.endsWith('.php'));
const fecho = fechoPhp(phpEnviados);
for (const dep of fecho) {
  if (!fs.existsSync(path.join(RAIZ, dep))) { erros.push(`dependencia PHP nao existe no repositorio: ${dep}`); continue; }
  if (!cobre(dep)) erros.push(`dependencia PHP nem enviada nem declarada: ${dep}  <- e o caso do estado.php`);
}

// 3) todo asset que o app pede esta coberto, e existe
for (const a of assetsDoApp()) {
  if (!fs.existsSync(path.join(RAIZ, a))) { erros.push(`asset pedido pelo app nao existe no repositorio: ${a}`); continue; }
  if (!cobre(a)) erros.push(`asset pedido pelo app nem enviado nem declarado: ${a}`);
}

if (erros.length) {
  console.error('MONTAGEM RECUSADA:\n  ' + erros.join('\n  '));
  process.exit(1);
}

// ---------------------------------------------------------------- montar
const destinoRaiz = path.join(saida, 'pacote');
fs.rmSync(saida, { recursive: true, force: true });
const linhas = [];
for (const [origem, dentroDoPacote] of CONTEUDO) {
  const alvo = path.join(destinoRaiz, dentroDoPacote);
  fs.mkdirSync(path.dirname(alvo), { recursive: true });
  fs.copyFileSync(path.join(RAIZ, origem), alvo);
  linhas.push([dentroDoPacote, fs.statSync(alvo).size]);
}
fs.writeFileSync(path.join(destinoRaiz, 'MANIFESTO.txt'),
  linhas.map(([f, n]) => f.padEnd(42) + String(n).padStart(9)).join('\n') + '\n');

console.log(`pacote ${versao} montado em ${destinoRaiz}`);
console.log('');
console.log('VAI NO PACOTE');
CONTEUDO.forEach(([origem, dentro, destino]) =>
  console.log('  ' + dentro.padEnd(36) + ' -> ' + destino.padEnd(24) + String(fs.statSync(path.join(RAIZ, origem)).size).padStart(9)));
console.log('');
console.log('JA NO SERVIDOR (checklist do LEIA, nao vai no zip)');
declarados.forEach((d) => console.log('  ' + d));
console.log('');
console.log('fecho de require conferido: ' + [...fecho].sort().join(', '));
console.log('assets do app conferidos:   ' + assetsDoApp().length + ' referencias, todas cobertas');
