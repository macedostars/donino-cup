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
const { execFileSync } = require('child_process');

// A raiz pode vir por variável de ambiente pra que uma CÓPIA deste
// montador (o teste faz uma, sem uma dependência, pra provar que a
// recusa funciona) continue olhando o repositório de verdade, e não a
// pasta temporária onde a cópia está.
const RAIZ = process.env.POLARIS_RAIZ ? path.resolve(process.env.POLARIS_RAIZ) : path.resolve(__dirname, '..');
const versao = process.argv[2];
const saida = process.argv[3];
if (!versao || !saida) { console.error('uso: node ferramentas/montar-pacote.js <versao> <pasta-saida>'); process.exit(1); }

// Declarada AQUI, antes da lista de conteudo, e nao junto da conferencia la
// embaixo: const nao e icada, entao usar o nome antes da linha que o cria e
// ReferenceError na hora de carregar o modulo. Foi o que aconteceu — mesmo
// erro do $nomeUsuarioAtual no PHP, linguagem diferente, causa idêntica.
const EXEMPLO_CONFIG = 'config-referencia-completo.php';

// --- O que vai no pacote: origem no repositório -> destino no servidor ---
const CONTEUDO = [
  // RAIZ E 3.0, como o .htaccess. O funil aponta pra RAIZ: o "Entrar no
  // Polaris" do planos.html (pos-compra) e o atalho /master vao os dois
  // pra '/index.html'. Enquanto este destino dizia so '3.0/', quem
  // comprava caia no index.html ANTIGO da raiz — sem o preco na tela, sem
  // a versao no rodape, sem as correcoes deste pacote. O arquivo e o
  // mesmo nos dois lugares; o que faltava era a instrucao de subir nos dois.
  ['index.html',                       'index.html',                       'raiz E 3.0'],
  ['urso-mascote.png',                 'urso-mascote.png',                 '3.0/'],
  ['manifest.json',                    'manifest.json',                    '3.0/'],
  ['sw.js',                            'sw.js',                            '3.0/'],
  ['icone-180.png',                    'icone-180.png',                    '3.0/'],
  ['icone-192.png',                    'icone-192.png',                    '3.0/'],
  ['icone-512.png',                    'icone-512.png',                    '3.0/'],
  ['icone-512-maskable.png',           'icone-512-maskable.png',           '3.0/'],
  ['videos/starspolaris-abertura.mp4', 'videos/starspolaris-abertura.mp4', '3.0/videos/'],
  ['polaris.php',                      'api/polaris.php',                  'raiz E 3.0'],
  ['bootstrap.php',                    'bootstrap.php',                    'raiz E 3.0'],
  ['bootstrap.php',                    'api/bootstrap.php',                'raiz E 3.0'],
  // Bancada consolidada (12/11): proteção infantil e o módulo Growth são
  // exigidos pelo polaris.php (gancho cg_* e checagem de criança). O Growth
  // entra inteiro: o roteador despacha para qualquer arquivo dele.
  ['protecao-infantil.php',            'protecao-infantil.php',            'raiz E 3.0'],
  ['protecao-infantil.php',            'api/protecao-infantil.php',        'raiz E 3.0'],
  ['radar_comum.php',                  'radar_comum.php',                  'raiz E 3.0'],
  ['radar_contas.php',                 'radar_contas.php',                 'raiz E 3.0'],
  ['radar_telemetria.php',             'radar_telemetria.php',             'raiz E 3.0'],
  ['radar_comum.php',                  'api/radar_comum.php',              'raiz E 3.0'],
  ['radar_contas.php',                 'api/radar_contas.php',             'raiz E 3.0'],
  ['radar_telemetria.php',             'api/radar_telemetria.php',         'raiz E 3.0'],
  ['polaris-portal.js',                'polaris-portal.js',                'raiz E 3.0'],
  ['polaris-portal.css',               'polaris-portal.css',               'raiz E 3.0'],
  ['polaris-telas.js',                 'polaris-telas.js',                 'raiz E 3.0'],
  ['polaris-telas.css',                'polaris-telas.css',                'raiz E 3.0'],
  ['polaris-carrossel.js',             'polaris-carrossel.js',             'raiz E 3.0'],
  ['polaris-carrossel.css',            'polaris-carrossel.css',            'raiz E 3.0'],
  ['fundo/galaxia-fundo.mp4',          'fundo/galaxia-fundo.mp4',          'raiz E 3.0'],
  ['growth/comando.php', 'api/growth/comando.php', 'raiz E 3.0'],
  ['growth/comercio.php', 'api/growth/comercio.php', 'raiz E 3.0'],
  ['growth/core.php', 'api/growth/core.php', 'raiz E 3.0'],
  ['growth/creators.php', 'api/growth/creators.php', 'raiz E 3.0'],
  ['growth/diretor.php', 'api/growth/diretor.php', 'raiz E 3.0'],
  ['growth/distribuicao.php', 'api/growth/distribuicao.php', 'raiz E 3.0'],
  ['growth/dropshipping.php', 'api/growth/dropshipping.php', 'raiz E 3.0'],
  ['growth/eventos.php', 'api/growth/eventos.php', 'raiz E 3.0'],
  ['growth/inteligencia.php', 'api/growth/inteligencia.php', 'raiz E 3.0'],
  ['growth/mart_ext.php', 'api/growth/mart_ext.php', 'raiz E 3.0'],
  ['growth/nucleo.php', 'api/growth/nucleo.php', 'raiz E 3.0'],
  ['growth/pagamento_pix.php', 'api/growth/pagamento_pix.php', 'raiz E 3.0'],
  ['growth/receita.php', 'api/growth/receita.php', 'raiz E 3.0'],
  ['growth/roteador.php', 'api/growth/roteador.php', 'raiz E 3.0'],
  ['estado.php',                       'api/estado.php',                   'raiz E 3.0'],
  ['api/core/db.php',                  'api/core/db.php',                  'raiz E 3.0'],
  ['api/club/beneficios.php',          'api/club/beneficios.php',          'raiz E 3.0'],
  ['conectores.php',                   'api/conectores.php',               'raiz E 3.0'],
  // migrar-saldo-para-usd.php NAO entra no pacote (decisao do dono, 12/11).
  // E uma migracao de saldo de uma vez so, que divide todos os valores por
  // 5,10 sem distinguir saldo antigo de credito ja em dolar. Fica no
  // repositorio e so vai ao servidor por passagem separada, com decisao.
  // O MODELO do config, nunca o config de verdade. Ele não tem nenhuma
  // chave dentro: é a lista comentada do que o código espera, pra quem
  // sobe conferir o que já tem e o que falta. Vai junto porque config
  // montado de memória sai incompleto, e a falta só aparece na hora em
  // que o recurso não responde.
  [EXEMPLO_CONFIG, 'config.php.example', 'polaris-secrets/ — só de referência, NÃO substitui o seu config.php'],
  // Dependência de TEMPO DE EXECUÇÃO, não de require: o polaris.php roda
  // este arquivo com proc_open, num sandbox (open_basedir, disable_functions,
  // allow_url_fopen=0, ulimit). Faltando ele, polaris_sandbox_conector()
  // devolve null e o chamador CAI NO CAMINHO DIRETO — a ação do conector
  // roda sem o sandbox, em silêncio. O fallback existe pra hospedagem sem
  // proc_open; worker ausente é indistinguível disso.
  ['conector-worker.php',              'api/conector-worker.php',          'raiz E 3.0'],
  ['openwa.php',                       'api/openwa.php',                   'raiz E 3.0'],
  // O próprio polaris.php declara 'api/fases.php' como ARQUIVO PRINCIPAL
  // no painel de diagnóstico (lista tamanho e data de cada um pra conferir
  // se produção bate com o deploy). Declarado principal e nunca enviado: o
  // diagnóstico reportaria 'existe: false' pra sempre. Resolve o config nas
  // duas profundidades — conferido, e coberto por profundidade_config_test.
  ['fases.php',                        'api/fases.php',                    'raiz E 3.0'],
  // Cron do dropshipping (22/11/2026). Fica em ferramentas/ do pacote, ao lado de api/, e acha o api/bootstrap.php
  // e o polaris-secrets sozinho. Pela web responde 403: só roda por linha de comando.
  ['ferramentas/sincronizar-dropshipping.php', 'ferramentas/sincronizar-dropshipping.php', 'raiz E 3.0'],
  // Os guias entram logo abaixo, VARRIDOS DA PASTA — ver GUIAS_DA_PASTA.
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
  // O MESMO estado.php, uma segunda vez, agora ao lado do cadastro.php.
  // Não é engano: cadastro.php mora na RAIZ do site (não em api/) e faz
  //     require_once __DIR__ . '/estado.php'
  // — ou seja, procura o arquivo NA PRÓPRIA PASTA. O pacote entregava
  // estado.php só dentro de api/, a conferência de dependência dava por
  // satisfeita ("está no pacote"), e o cadastro morria com fatal error no
  // servidor. Presença não é o mesmo que POSIÇÃO, e era só presença que
  // estava sendo conferida.
  ['estado.php',                       'estado.php',                       'raiz do site'],
  ['checkout_self_service.php',        'api/checkout_self_service.php',    'raiz E 3.0'],
  // Entrada no Visual Studio e no Revenue Engine (fichas assinadas) e a ponte
  // do Bank com o Revenue Engine, chamada servidor a servidor (18/11/2026).
  ['studio-ficha.php',                 'api/studio-ficha.php',             'raiz E 3.0'],
  // Vídeo de divulgação de produto (Mart → Visual Studio): o polaris.php faz require_once dele.
  ['studio-mart.php',                  'api/studio-mart.php',              'raiz E 3.0'],
  // Agente de vendas (versão segura): polaris.php faz require_once dele.
  ['agentes-vendas.php',               'api/agentes-vendas.php',           'raiz E 3.0'],
  ['mart-vitrine.php',                 'api/mart-vitrine.php',             'raiz E 3.0'],
  ['revenue-ficha.php',                'api/revenue-ficha.php',            'raiz E 3.0'],
  ['revenue-bank.php',                 'api/revenue-bank.php',             'raiz E 3.0'],
  ['termos/index.html',                'termos/index.html',                'raiz do site, pasta termos/'],
  // A PORTA DE ENTRADA do funil. A landing aprovada existia so num zip de
  // materiais, fora de todo repositorio: o funil ia de planos.html pra
  // frente e a pagina que traz a pessoa ate ele nao subia em lugar nenhum.
  // As quatro imagens estavam embutidas em base64 (2,7 MB de HTML, com
  // fotos de 539-722px exibidas a 100-150px); viraram arquivo no tamanho
  // em que aparecem — a pagina inteira passou a 150 KB.
  ['landing.html',                     'landing.html',                     'raiz do site'],
  ['landing/logo.png',                 'landing/logo.png',                 'raiz do site, pasta landing/'],
  ['landing/urso-hero.png',            'landing/urso-hero.png',            'raiz do site, pasta landing/'],
  ['landing/urso-seguranca.png',       'landing/urso-seguranca.png',       'raiz do site, pasta landing/'],
  ['landing/urso-suporte.png',         'landing/urso-suporte.png',         'raiz do site, pasta landing/'],
  // A barra de consentimento de cookies, compartilhada pelas TRES paginas do
  // funil (planos, cadastro, landing). Uma fonte so: tres copias de uma
  // declaracao de privacidade divergem, e basta uma ficar pra tras numa
  // mudanca de termo pra registrar consentimento que nao corresponde ao
  // texto que a pessoa leu.
  ['cookies.css',                      'cookies.css',                      'raiz do site'],
  ['cookies.js',                       'cookies.js',                       'raiz do site'],
  ['.htaccess',                        'htaccess.txt',                     'raiz E 3.0, renomeado'],
];
// O guia dos agentes (LEIA-AGENTES.md) NAO vai no pacote: nenhum .md sai no zip (regra que nasceu de uma
// chave que vazou num .md servido pelo Apache; tests/openwa_test.sh a guarda). Ele e entregue AO LADO do zip.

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

// ------------------------------------------------------------- os guias
// O pacote levava UM guia: o app-guia-completo.html. A pasta tem 33, e o
// catálogo do backend (POLARIS_GUIAS, no config.php) aponta cada item do
// menu "Guias" pra /guias/<slug>.html. Trinta e dois deles nunca subiam —
// a pessoa clicava no guia e caía num 404. Foi o relato: "os guias não
// estão aparecendo completos".
//
// Varre a pasta em vez de manter lista. Lista escrita à mão foi
// exatamente o que falhou: quem acrescentou os 32 guias não voltou aqui
// pra registrar cada um, e nada avisou. O montador já deriva as
// dependências do próprio código; guia é conteúdo, e conteúdo novo tem
// que entrar sozinho.
const GUIAS_DA_PASTA = fs.existsSync(path.join(RAIZ, 'guias'))
  ? fs.readdirSync(path.join(RAIZ, 'guias')).filter((f) => f.endsWith('.html')).sort()
  : [];
for (const arq of GUIAS_DA_PASTA) {
  CONTEUDO.push([`guias/${arq}`, `guias/${arq}`, 'raiz do site, pasta guias/']);
}
// POLARIS PLAY: o arquivo de capítulos e os vídeos gravados.
//
// Mesma lição dos 32 guias que ficaram de fora: o polaris.php lê
// guias-capitulos.json pra montar a tela, e sem ele a área sobe e mostra
// zero capítulo em todos os guias — quebra silenciosa, do tipo que só
// aparece pra quem usa. O arquivo é gerado por ferramentas/gerar-capitulos.js
// e mora na raiz do site, ao lado do index.
if (fs.existsSync(path.join(RAIZ, 'guias-capitulos.json'))) {
  CONTEUDO.push(['guias-capitulos.json', 'guias-capitulos.json', 'raiz do site']);
}
// ACERVO EM DOMÍNIO PÚBLICO: o catálogo, mesma história.
//
// Gerado por ferramentas/gerar-acervo.js contra o archive.org, mora na
// raiz do site ao lado do index. Sem ele a tela sobe e diz que o acervo
// está vazio — que é o estado honesto quando não há catálogo, e é
// exatamente o que a tela deve dizer enquanto ninguém rodou o gerador.
if (fs.existsSync(path.join(RAIZ, 'acervo-publico.json'))) {
  CONTEUDO.push(['acervo-publico.json', 'acervo-publico.json', 'raiz do site']);
}
// Os vídeos. Varre a pasta, não mantém lista: gravar um vídeo novo é pôr
// o mp4 em videos/guias/ e o card deixa de dizer "só escrito" — quem
// gravou não precisa vir aqui registrar.
const VIDEOS_GUIAS = fs.existsSync(path.join(RAIZ, 'videos/guias'))
  ? fs.readdirSync(path.join(RAIZ, 'videos/guias')).filter((f) => f.endsWith('.mp4')).sort()
  : [];
for (const arq of VIDEOS_GUIAS) {
  CONTEUDO.push([`videos/guias/${arq}`, `videos/guias/${arq}`, 'raiz do site, pasta videos/guias/']);
}

// E o que os guias pedem de imagem (a família de ursos do cabeçalho).
const ASSETS_GUIAS = fs.existsSync(path.join(RAIZ, 'guias/assets'))
  ? fs.readdirSync(path.join(RAIZ, 'guias/assets')).sort()
  : [];
for (const arq of ASSETS_GUIAS) {
  CONTEUDO.push([`guias/assets/${arq}`, `guias/assets/${arq}`, 'raiz do site, pasta guias/assets/']);
}

// -------------------------------------------- camada modular v3 e assets visuais
// Varre recursivamente cada diretório modular da arquitetura v3, adicionando
// apenas artefatos de runtime entregáveis (sem .md, .txt, .log, .sh, .bat, .ts).
const EXT_ENTREGAVEIS = new Set([
  '.php', '.html', '.htm', '.js', '.css', '.json', '.webmanifest',
  '.png', '.jpg', '.jpeg', '.webp', '.svg', '.gif', '.ico', '.mp4', '.webm', '.woff', '.woff2',
]);
const jaListados = new Set(CONTEUDO.map(([o, d]) => `${o}=>${d}`));
function adicionarPastaModular(pastaRel, dentroBase, destinoLabel) {
  const absBase = path.join(RAIZ, pastaRel);
  if (!fs.existsSync(absBase) || !fs.statSync(absBase).isDirectory()) return;
  const pilha = [absBase];
  const encontrados = [];
  while (pilha.length) {
    const atual = pilha.pop();
    for (const ent of fs.readdirSync(atual, { withFileTypes: true })) {
      if (ent.name.startsWith('.')) continue;
      const absItem = path.join(atual, ent.name);
      if (ent.isDirectory()) {
        if (ent.name === 'node_modules' || ent.name === 'tests' || ent.name === 'migracoes') continue;
        pilha.push(absItem);
      } else if (ent.isFile()) {
        const ext = path.extname(ent.name).toLowerCase();
        if (!EXT_ENTREGAVEIS.has(ext)) continue;
        const relOrigem = path.relative(RAIZ, absItem).split(path.sep).join('/');
        const relSub = path.relative(absBase, absItem).split(path.sep).join('/');
        const relDentro = dentroBase ? `${dentroBase}/${relSub}` : relSub;
        encontrados.push([relOrigem, relDentro, destinoLabel]);
      }
    }
  }
  encontrados.sort((a, b) => a[0].localeCompare(b[0]));
  for (const item of encontrados) {
    const chave = `${item[0]}=>${item[1]}`;
    if (!jaListados.has(chave)) {
      jaListados.add(chave);
      CONTEUDO.push(item);
    }
  }
}

for (const [pasta, dentro, rotulo] of [
  ['api/core',              'api/core',              'raiz E 3.0'],
  ['api/club',              'api/club',              'raiz E 3.0'],
  ['auth',                  'auth',                  'raiz E 3.0'],
  ['security',              'security',              'raiz E 3.0'],
  ['bank',                  'bank',                  'raiz E 3.0'],
  ['mart',                  'mart',                  'raiz E 3.0'],
  ['connectors',            'connectors',            'raiz E 3.0'],
  // governed-executor/php NÃO entra: o kernel mora fora do public_html (LEIA-GOVERNED-EXECUTOR.md).
  ['calls',                 'calls',                 'raiz E 3.0'],
  ['play',                  'play',                  'raiz E 3.0'],
  ['radar',                 'radar',                 'raiz E 3.0'],
  ['mapas',                 'mapas',                 'raiz E 3.0'],
  ['jogos',                 'jogos',                 'raiz E 3.0'],
  ['community',             'community',             'raiz E 3.0'],
  ['blog',                  'blog',                  'raiz E 3.0'],
  ['studio',                'studio',                'raiz E 3.0'],
  ['revenue',               'revenue',               'raiz E 3.0'],
  ['temas',                 'temas',                 'raiz E 3.0'],
  ['vendor',                'vendor',                'raiz E 3.0'],
  ['polaris-portal',        'polaris-portal',        'raiz E 3.0'],
  ['perfis-reais',          'perfis-reais',          'raiz E 3.0'],
]) {
  adicionarPastaModular(pasta, dentro, rotulo);
}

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
  // Devolve o caminho a partir da RAIZ: o require é sempre relativo à pasta
  // de quem o escreve (__DIR__), então growth/core.php que pede 'nucleo.php'
  // depende de growth/nucleo.php, e não de nucleo.php na raiz.
  return [...achados].map((n) => path.posix.join(path.posix.dirname(arqRel), n));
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

// A landing tem imagens proprias. Sem esta conferencia ela repetiria a
// historia do funil: a pagina sobe e o que ela pede fica pra tras — so
// que aqui o prejuizo aparece na primeira visita de um cliente.
function assetsDaLanding() {
  const arq = path.join(RAIZ, 'landing.html');
  if (!fs.existsSync(arq)) return [];
  const html = fs.readFileSync(arq, 'utf8');
  const re = /<img[^>]+src="([^"]+)"/g;
  const achados = new Set();
  let m; while ((m = re.exec(html)) !== null) achados.add(m[1]);
  return [...achados].sort();
}

// ------------------------------------------------- onde cada coisa ATERRISSA
// O servidor tem DUAS instalações do mesmo app: a da raiz do site e a de
// /3.0/. A terceira coluna do CONTEUDO diz em qual (ou nas duas) o arquivo
// entra; combinada com o caminho dentro do pacote, dá o endereço real.
//
//   ['cadastro.php', 'cadastro.php',     'raiz do site'] -> /cadastro.php
//   ['polaris.php',  'api/polaris.php',  'raiz E 3.0']   -> /api/polaris.php
//                                                        -> /3.0/api/polaris.php
function prefixosDoDestino(destino) {
  const d = destino.toLowerCase();
  const p = [];
  if (d.includes('raiz')) p.push('');
  if (d.includes('3.0')) p.push('3.0/');
  return p.length ? p : [''];
}

// Todo endereço em que cada arquivo do pacote vai existir no servidor.
const ENDERECOS = new Set();
for (const [, dentro, destino] of CONTEUDO) {
  for (const pre of prefixosDoDestino(destino)) ENDERECOS.add(pre + dentro);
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

// 2b) PRESENCA NAO E POSICAO.
// A conferencia (2) acima pergunta "este require esta no pacote?". Faltava
// a metade que importa: "esta na MESMA PASTA de quem o exige?". O require
// dos PHP deste projeto e sempre __DIR__ . '/x.php' — a PROPRIA pasta,
// nunca uma busca por caminho.
//
// Foi assim que o cadastro quebrou em producao: cadastro.php mora na raiz
// do site e exige estado.php ao lado; o pacote entregava estado.php so
// dentro de api/. A regra (2) deu por satisfeita — o arquivo estava no
// pacote — e o cadastro morreu com fatal error no primeiro visitante.
// Presenca sem posicao e uma conferencia que responde a pergunta errada.
for (const [origem, dentro, destino] of CONTEUDO) {
  if (!origem.endsWith('.php')) continue;
  const deps = dependenciasPhp(origem);
  if (!deps.length) continue;
  for (const pre of prefixosDoDestino(destino)) {
    const enderecoDele = pre + dentro;
    const pasta = enderecoDele.includes('/') ? enderecoDele.slice(0, enderecoDele.lastIndexOf('/') + 1) : '';
    for (const dep of deps) {
      // o nome como o require o escreve: relativo à pasta de quem exige
      const nome = path.posix.relative(path.posix.dirname(origem), dep);
      const precisa = path.posix.normalize(pasta + nome);
      if (!ENDERECOS.has(precisa)) {
        erros.push(`${enderecoDele} exige __DIR__/${nome} e o pacote nao entrega '${precisa}' — o arquivo existe no pacote, mas nao na pasta de quem o chama`);
      }
    }
  }
}

// 3) todo asset que o app pede esta coberto, e existe
for (const a of assetsDoApp()) {
  if (!fs.existsSync(path.join(RAIZ, a))) { erros.push(`asset pedido pelo app nao existe no repositorio: ${a}`); continue; }
  if (!cobre(a)) erros.push(`asset pedido pelo app nem enviado nem declarado: ${a}`);
}

// 3b) o mesmo pra landing — e ela nao pode ter link morto pro funil
for (const a of assetsDaLanding()) {
  if (!fs.existsSync(path.join(RAIZ, a))) { erros.push(`asset pedido pela landing nao existe no repositorio: ${a}`); continue; }
  if (!cobre(a)) erros.push(`asset pedido pela landing nem enviado nem declarado: ${a}`);
}
// 3e) TODO guia da pasta entra no pacote, e o que ele pede junto.
// A regra existe porque a lista escrita a mao ja falhou aqui: o pacote
// levava 1 dos 33 guias e nada avisava. Agora a varredura preenche
// sozinha, e esta conferencia garante que ela nao pare de preencher.
if (fs.existsSync(path.join(RAIZ, 'guias'))) {
  const naPasta = fs.readdirSync(path.join(RAIZ, 'guias')).filter((f) => f.endsWith('.html'));
  for (const g of naPasta) {
    if (!enviados.has(`guias/${g}`)) erros.push(`o guia guias/${g} existe na pasta e nao vai no pacote`);
  }
  // Cada guia pede a imagem do cabecalho por caminho absoluto.
  for (const g of naPasta) {
    const txt = fs.readFileSync(path.join(RAIZ, 'guias', g), 'utf8');
    const re = /(?:src|href)="\/(guias\/[A-Za-z0-9_.\/-]+)"/g;
    let m;
    while ((m = re.exec(txt)) !== null) {
      if (!enviados.has(m[1])) erros.push(`guias/${g} pede /${m[1]} e o pacote nao entrega esse arquivo`);
    }
  }
}

// 3d) LINK ABSOLUTO tem que ter alvo. Toda pagina do funil aponta pra
// caminhos como '/planos.html' e '/index.html'; se o pacote nao entrega
// aquele arquivo NA RAIZ do site, o cliente clica e cai num 404 — e o pior
// deles e o "Entrar no Polaris", que aparece depois de pagar.
const entregueNaRaiz = new Set(
  CONTEUDO.filter(([, , destino]) => /raiz/i.test(destino)).map(([, dentro]) => dentro)
);
for (const pagina of ['landing.html', 'planos.html', 'cadastro.php', 'master/index.html']) {
  const abs = path.join(RAIZ, pagina);
  if (!fs.existsSync(abs)) continue;
  const txt = fs.readFileSync(abs, 'utf8');
  const re = /(?:href|src)="\/([A-Za-z0-9_.\/-]*)"/g;
  let m;
  while ((m = re.exec(txt)) !== null) {
    const alvo = m[1].split('?')[0];
    if (alvo === '') continue;
    // pasta (ex.: 'termos') vale pelo index.html dela
    const candidatos = [alvo, alvo.replace(/\/$/, '') + '/index.html'];
    if (!candidatos.some((c) => entregueNaRaiz.has(c))) {
      erros.push(`${pagina} aponta pra /${alvo} e o pacote nao entrega esse arquivo na raiz do site`);
    }
  }
}

// 3c) toda pagina que pede /cookies.css ou /cookies.js tem que leva-los.
// A barra e o registro do consentimento: pagina que carrega o CSS e nao o JS
// mostra o aviso e nao grava a escolha — pior que nao ter aviso nenhum.
for (const pagina of ['planos.html', 'cadastro.php', 'landing.html']) {
  const abs = path.join(RAIZ, pagina);
  if (!fs.existsSync(abs)) continue;
  const txt = fs.readFileSync(abs, 'utf8');
  const pedeCss = txt.includes('href="/cookies.css"');
  const pedeJs = txt.includes('src="/cookies.js"');
  if (pedeCss !== pedeJs) erros.push(`${pagina} pede so metade da barra de cookies (css=${pedeCss}, js=${pedeJs}) — o aviso apareceria sem gravar a escolha`);
  if (pedeCss && !cobre('cookies.css')) erros.push(`${pagina} pede /cookies.css e ele nao vai no pacote`);
  if (pedeJs && !cobre('cookies.js')) erros.push(`${pagina} pede /cookies.js e ele nao vai no pacote`);
}

if (fs.existsSync(path.join(RAIZ, 'landing.html'))) {
  const htmlLanding = fs.readFileSync(path.join(RAIZ, 'landing.html'), 'utf8');
  if (/href="#"/.test(htmlLanding)) erros.push('landing.html tem link morto (href="#") — o CTA nao leva a lugar nenhum');
  for (const destino of ['/cadastro.php', '/planos.html', '/termos']) {
    if (!htmlLanding.includes(`href="${destino}"`)) erros.push(`landing.html nao aponta pro funil: falta ${destino}`);
  }
}

// --- Guarda 4: nenhum SEGREDO sai junto no pacote. ---
// O caso real: um LEIA-OPENWA.md foi pro pacote com a chave da API do
// WhatsApp escrita em texto simples. O pacote inteiro e copiado pro
// public_html, e o Apache serve .md igual serve .html — bastava abrir
// SEU-SITE/LEIA-OPENWA.md pra ler a chave.
//
// O .htaccess agora nega essas extensoes, mas isso e a SEGUNDA linha de
// defesa: depende do arquivo ter subido junto com o .htaccess certo, e
// depende do Apache. A primeira linha e o segredo nao entrar no pacote.
//
// So olha arquivo de TEXTO que o pacote entrega de verdade. Nao adianta
// varrer o repositorio inteiro: o que nao vai no zip nao chega ao site.
const PADROES_DE_SEGREDO = [
  [/\bowa_k1_[A-Za-z0-9]{16,}/, 'chave do OpenWA (owa_k1_...)'],
  [/\bAPP_USR-[A-Za-z0-9_-]{16,}/, 'token de producao da MercadoPago (APP_USR-...)'],
  [/\bTEST-[0-9]{6,}-[A-Za-z0-9]{6,}/, 'token de teste da MercadoPago (TEST-...)'],
  [/\bsk-[A-Za-z0-9]{20,}/, 'chave da OpenAI (sk-...)'],
  [/\bsk-ant-[A-Za-z0-9-]{20,}/, 'chave da Anthropic (sk-ant-...)'],
  [/\bAIza[A-Za-z0-9_-]{30,}/, 'chave do Google (AIza...)'],
  [/\bghp_[A-Za-z0-9]{20,}/, 'token do GitHub (ghp_...)'],
  [/\bxox[baprs]-[A-Za-z0-9-]{10,}/, 'token do Slack (xox...)'],
];
const EXT_TEXTO = ['.md', '.txt', '.php', '.js', '.html', '.css', '.json', '.ts'];
for (const [origem, dentroDoPacote] of CONTEUDO) {
  if (!EXT_TEXTO.includes(path.extname(origem).toLowerCase())) continue;
  const caminho = path.join(RAIZ, origem);
  if (!fs.existsSync(caminho)) continue;
  const txt = fs.readFileSync(caminho, 'utf8');
  for (const [padrao, oQueE] of PADROES_DE_SEGREDO) {
    const achado = txt.match(padrao);
    if (!achado) continue;
    // NUNCA imprime o valor — so onde esta e o que e. Um log de build
    // com a chave dentro seria o mesmo vazamento por outro caminho.
    const linha = txt.slice(0, achado.index).split('\n').length;
    erros.push(
      `${origem}:${linha} carrega o que parece ser uma ${oQueE} — o pacote inteiro vai pro public_html, `
      + `entao isso ficaria publico em SEU-SITE/${dentroDoPacote}. Tire do arquivo, deixe so no config.php, `
      + `e GERE UMA CHAVE NOVA: a que ja circulou nao volta a ser secreta.`
    );
  }
}

// ------------------------------------- o config de exemplo tem que estar inteiro
// O exemplo e o que a pessoa abre do outro lado pra montar o config.php de
// verdade. Se ele sair daqui faltando constante, o recurso correspondente
// simplesmente nao responde no servidor, sem erro e sem pista.
//
// A suite config_documentado_test.sh ja cobra isso, mas ela roda quando
// alguem lembra de rodar. O zip sai daqui sempre. Entao a mesma pergunta e
// feita no unico momento que nao da pra pular: o de fechar o pacote.
(function conferirConfigDeExemplo() {
  const caminhoExemplo = path.join(RAIZ, EXEMPLO_CONFIG);
  if (!fs.existsSync(caminhoExemplo)) {
    erros.push(`${EXEMPLO_CONFIG} nao existe — e ele vai no pacote`);
    return;
  }
  // A MESMA regra que a suite usa, no mesmo arquivo. Reescrever aqui em
  // JavaScript ja foi tentado: a copia esqueceu o filtro de constante
  // interna e recusou a montagem por 65 falsos positivos.
  const r = execFileSync('php', [
    path.join(RAIZ, 'ferramentas', 'constantes-que-faltam.php'), RAIZ, caminhoExemplo,
  ], { encoding: 'utf8' }).trim();
  if (r) {
    const faltam = r.split(/\s+/);
    erros.push(
      `${EXEMPLO_CONFIG} nao descreve ${faltam.length} constante(s) que o codigo le: ${faltam.join(', ')}. `
      + `Quem montar o config por ele monta incompleto, e a falta so aparece quando o recurso nao responde.`
    );
  }
})();

// As constantes que o LEIA manda preencher para ligar os agentes. A lista do roteiro e escrita a mao;
// esta conferencia garante que ela nao cita constante que o exemplo de config nao descreve.
const CONSTANTES_DOS_AGENTES = [
  'POLARIS_AGENTES_DONO', 'POLARIS_IMAP_HOST', 'POLARIS_IMAP_PORT', 'POLARIS_IMAP_SSL', 'POLARIS_IMAP_PASTA_ENVIADOS',
  'WHATSAPP_APP_SECRET', 'WHATSAPP_API_BASE', 'POLARIS_TRIAGEM_REGRAS', 'POLARIS_VIGIA_SERVICOS',
  'POLARIS_AGENTES_LLM_BASE', 'POLARIS_RADAR_CONCORRENTES', 'POLARIS_AGENDA_ICS_URL', 'POLARIS_AGENDA_FUSO',
];
(function conferirConstantesDosAgentes() {
  const caminhoExemplo = path.join(RAIZ, EXEMPLO_CONFIG);
  if (!fs.existsSync(caminhoExemplo)) return;
  const exemplo = fs.readFileSync(caminhoExemplo, 'utf8');
  for (const c of CONSTANTES_DOS_AGENTES) {
    if (!exemplo.includes(`'${c}'`)) erros.push(`o roteiro dos agentes manda preencher ${c}, mas ${EXEMPLO_CONFIG} nao a descreve`);
  }
})();

if (erros.length) {
  console.error('MONTAGEM RECUSADA:\n  ' + erros.join('\n  '));
  process.exit(1);
}

// ---------------------------------------------------------------- montar
const destinoRaiz = path.join(saida, 'pacote');
fs.rmSync(saida, { recursive: true, force: true });
const linhas = [];

// A DATA DE BUILD, CARIMBADA AQUI E NAO NA MAO.
// POLARIS_BUILD_DATE estava em '2026-07-30' seis semanas depois do dia
// 30/07 — porque era uma constante escrita a mao, que so muda se alguem
// lembrar. A tela de entrada agora mostra essa data; uma data errada ali e
// pior que data nenhuma, porque parece confirmacao de deploy. Quem sabe o
// dia em que o pacote foi fechado e o montador, entao e ele que escreve.
// O repositorio segue com a data da ultima edicao manual; so a COPIA que
// vai pro servidor recebe o carimbo.
const HOJE_ISO = new Date().toISOString().slice(0, 10);
const RE_BUILD_DATE = /(define\('POLARIS_BUILD_DATE',\s*')(\d{4}-\d{2}-\d{2})('\))/g;

function carimbarBuildDate(caminhoNoPacote) {
  const txt = fs.readFileSync(caminhoNoPacote, 'utf8');
  const quantos = (txt.match(RE_BUILD_DATE) || []).length;
  // Uma ocorrencia exata. Zero significa que a constante mudou de forma e o
  // carimbo passaria em silencio; mais de uma, que ha duas fontes de verdade.
  // Nos dois casos o montador recusa, como faz com dependencia faltando.
  if (quantos !== 1) {
    console.error(`MONTAGEM RECUSADA:\n  esperava 1 define de POLARIS_BUILD_DATE em polaris.php, achei ${quantos}`);
    process.exit(1);
  }
  fs.writeFileSync(caminhoNoPacote, txt.replace(RE_BUILD_DATE, `$1${HOJE_ISO}$3`));
}

for (const [origem, dentroDoPacote] of CONTEUDO) {
  const alvo = path.join(destinoRaiz, dentroDoPacote);
  fs.mkdirSync(path.dirname(alvo), { recursive: true });
  fs.copyFileSync(path.join(RAIZ, origem), alvo);
  if (origem === 'polaris.php') carimbarBuildDate(alvo);
  linhas.push([dentroDoPacote, fs.statSync(alvo).size]);
}
fs.writeFileSync(path.join(destinoRaiz, 'MANIFESTO.txt'),
  linhas.map(([f, n]) => f.padEnd(42) + String(n).padStart(9)).join('\n') + '\n');

// ---------------------------------------------------------------- o LEIA
// Ate aqui o pacote saia com o MANIFESTO (o que tem dentro) e nada sobre
// ONDE cada coisa vai — isso vivia na cabeca de quem montou. O montador ja
// sabe o destino de cada arquivo, porque e a terceira coluna do CONTEUDO;
// escrever isso num arquivo custa nada e e a diferenca entre subir com
// roteiro e subir de memoria.
const versaoPhp = (fs.readFileSync(path.join(RAIZ, 'polaris.php'), 'utf8')
  .match(/define\('POLARIS_VERSION',\s*'([^']+)'\)/) || [, '?'])[1];

const porDestino = new Map();
for (const [, dentro, destino] of CONTEUDO) {
  if (!porDestino.has(destino)) porDestino.set(destino, []);
  porDestino.get(destino).push(dentro);
}

const leia = [];
leia.push(`# Pacote ${versao} — como subir e como conferir`);
leia.push('');
leia.push(`Versao do polaris.php: **${versaoPhp}**  ·  build carimbado: **${HOJE_ISO}**`);
leia.push('');
leia.push('O rodape da tela de entrada mostra essas duas linhas. Se depois do');
leia.push(`upload ele nao disser \`${versaoPhp} · build ${HOJE_ISO}\`, o arquivo que subiu`);
leia.push('nao e este — confira antes de testar qualquer outra coisa.');
leia.push('');
leia.push('## 1. Onde vai cada arquivo');
leia.push('');
for (const [destino, arquivos] of porDestino) {
  leia.push(`**${destino}**`);
  leia.push('');
  for (const a of arquivos) leia.push(`- \`${a}\``);
  leia.push('');
}
leia.push('> **"raiz E 3.0" quer dizer o MESMO arquivo em DOIS lugares.** O pacote');
leia.push('> traz uma copia so; voce sobe ela duas vezes. `api/polaris.php` vai para');
leia.push('> `SEU-SITE/api/polaris.php` **e** para `SEU-SITE/3.0/api/polaris.php`.');
leia.push('> As duas instalacoes rodam de verdade: o funil (planos, cadastro) fala');
leia.push('> com a da RAIZ, o aplicativo em /3.0/ fala com a dele. Subir so numa');
leia.push('> deixa a outra com codigo velho — foi assim que o cadastro quebrou.');
leia.push('');
leia.push('> `estado.php` aparece duas vezes na lista de proposito: uma dentro de');
leia.push('> `api/` e outra solta na raiz do site. Nao e engano. O `cadastro.php`');
leia.push('> mora na raiz (nao em `api/`) e procura o `estado.php` NA PROPRIA PASTA.');
leia.push('> Sem essa copia, o cadastro morre com erro 500 no primeiro visitante.');
leia.push('');
leia.push('> `htaccess.txt` sobe renomeado para `.htaccess` (o ponto na frente some');
leia.push('> em muitos gerenciadores de arquivo, por isso ele viaja sem o ponto).');
leia.push('');
// --- Onde os videos dos guias vao. Esta nota existe porque o pacote
// entregava o guias-capitulos.json e nao dizia em lugar nenhum onde o mp4
// deve cair. Quem grava os videos e sobe o pacote sem saber disso ve a
// area continuar dizendo "so escrito" em todos, sem nenhum erro na tela
// pra explicar por que. A contagem e derivada da varredura, nao escrita a
// mao: pacote sem video nenhum diz isso, e o numero sobe sozinho conforme
// os mp4 forem sendo gravados. ---
leia.push('> **Os videos dos guias vao em `videos/guias/<slug>.mp4`.** O nome do');
leia.push('> arquivo tem que ser o slug do guia, igual ao que esta no');
leia.push('> `guias-capitulos.json` (exemplo: `app-conversar.mp4`). Ter video e o');
leia.push('> arquivo existir — nao ha segunda lista pra atualizar. Guia sem mp4');
leia.push('> aparece como "so escrito" e abre os passos em texto, que e o estado');
leia.push('> normal, nao erro.');
if (VIDEOS_GUIAS.length === 0) {
  leia.push('>');
  leia.push('> Este pacote nao leva nenhum video de guia — a pasta `videos/guias/`');
  leia.push('> esta vazia na origem. Todos os guias vao subir como "so escrito".');
} else {
  leia.push('>');
  leia.push(`> Este pacote leva ${VIDEOS_GUIAS.length} video(s) de guia: ` +
            VIDEOS_GUIAS.map((a) => `\`${a}\``).join(', ') + '.');
}
leia.push('');
// --- Acervo em dominio publico. Mesma razao da nota acima: o catalogo e
// gerado, e quem sobe o pacote sem saber disso ve a area dizer que esta
// vazia sem entender por que. A contagem sai do arquivo, nao de frase
// escrita a mao. ---
const ACERVO_ARQ = path.join(RAIZ, 'acervo-publico.json');
let acervoN = null;
if (fs.existsSync(ACERVO_ARQ)) {
  try { const a = JSON.parse(fs.readFileSync(ACERVO_ARQ, 'utf8')); acervoN = Array.isArray(a) ? a.length : null; }
  catch (e) { acervoN = null; }
}
leia.push('> **O acervo em dominio publico vem de `acervo-publico.json`**, gerado por');
leia.push('> `node ferramentas/gerar-acervo.js`. O gerador vai no archive.org, confere');
leia.push('> titulo por titulo e so escreve o que conseguiu confirmar — e se o');
leia.push('> archive.org nao responder ele NAO apaga o catalogo que ja existia.');
leia.push('> Sem o arquivo, a tela sobe dizendo que o acervo esta vazio, que e o');
leia.push('> estado honesto, nao erro.');
leia.push('>');
leia.push(acervoN === null
  ? '> Este pacote nao leva catalogo de acervo — rode o gerador de uma maquina com saida pra archive.org.'
  : `> Este pacote leva ${acervoN} titulo(s) no acervo.`);
leia.push('');
// --- A MIGRACAO DA MOEDA. Este bloco existe porque o conserto de 15/09
// mudou a UNIDADE de um arquivo que ja esta gravado no servidor, e
// conserto que depende de alguem lembrar de rodar um script nao e
// conserto: e uma armadilha com data marcada. ---
leia.push('## 2. ANTES DE TUDO: a migracao do saldo extra');
leia.push('');
leia.push('**So precisa fazer isto UMA VEZ, e so se voce ja subiu uma versao anterior a 15/09/2026.**');
leia.push('Se este e o primeiro pacote que voce sobe, pule para a secao 3.');
leia.push('');
leia.push('Ate 15/09 o saldo extra era CREDITADO em real (o webhook da MercadoPago');
leia.push('gravava o valor pago) e GASTO em dolar (e em dolar que a Anthropic e a');
leia.push('OpenAI cobram). Nao havia conversao entre os dois lados: uma unidade');
leia.push('nascia valendo R$ 1,00 e morria valendo US$ 1,00 — 5,1x a mais de uso');
leia.push('liberado do que entrou de dinheiro.');
leia.push('');
leia.push('O codigo deste pacote ja credita em dolar. Mas o que **ja esta gravado**');
leia.push('continua sendo numero de real sendo gasto como dolar. O vazamento');
leia.push('sobrevive nos saldos antigos ate esta passagem rodar.');
leia.push('');
leia.push('**Este pacote NAO inclui `migrar-saldo-para-usd.php`** (decisao do dono, 12/11).');
leia.push('Ele divide todos os saldos por 5,10 sem distinguir saldo antigo de credito');
leia.push('ja em dolar. Nada sobre saldo deve ser rodado sem decisao escrita do dono.');
leia.push('Nao suba script de saldo a partir deste zip.');
leia.push('');
leia.push('## 3. O que TEM que ja estar no servidor');
leia.push('');
leia.push('Nao vai no pacote por peso. Se algum destes faltar, o app sobe quebrado');
leia.push('e o erro nao aparece no upload — aparece na cara do usuario.');
leia.push('');
for (const d of declarados) leia.push(`- [ ] \`${d}\``);
leia.push('');
leia.push('## 3b. Os agentes (novo neste pacote)');
leia.push('');
leia.push('O pacote traz o painel **Central → Agentes** e 11 agentes. **Todos nascem PAUSADOS** e');
leia.push('nenhum envia mensagem sozinho: tudo que sairia para fora (WhatsApp, e-mail) passa pela');
leia.push('fila de **Aprovacoes**, que so quem tem permissao aprova. Ligar um agente e uma decisao sua,');
leia.push('um de cada vez, depois de preencher o que ele pede no `config.php`.');
leia.push('');
leia.push('Constantes novas do `config.php` (todas opcionais; sem elas o agente diz o que falta, em vez de');
leia.push('falhar em silencio). Estao todas descritas no `config.php.example`:');
leia.push('');
leia.push(CONSTANTES_DOS_AGENTES.map((c) => `\`${c}\``).join(', ') + '.');
leia.push('');
leia.push('O guia completo (o que cada agente le, os limites e o que NAO foi validado) esta em');
leia.push('`LEIA-AGENTES.md`, que vem AO LADO do zip e nao dentro dele (nenhum .md sai no pacote, de');
leia.push('proposito). Dois cuidados antes de ligar qualquer coisa:');
leia.push('');
leia.push('- `polaris-secrets/` tem que estar **fora** de `public_html`. E la que ficam os PDFs do');
leia.push('  financeiro, o livro de lancamentos, as anotacoes de reunioes e o briefing da agenda.');
leia.push('- Nada foi testado contra Gmail, WhatsApp/Meta, Google Agenda ou Anthropic reais (so contra');
leia.push('  servidores falsos). Ligue um agente por vez e acompanhe o log dele no painel.');
leia.push('');
leia.push('## 4. Conferencia, um teste por vez');
leia.push('');
leia.push('Cada item e uma coisa so, com um resultado observavel. Se um falhar,');
leia.push('pare nele: os de baixo dependem dos de cima.');
leia.push('');
const passos = [
  ['A API responde', 'Abra `SEU-SITE/api/polaris.php` no navegador.', 'Vem um JSON de erro pedindo HTTPS ou token — **nao** uma pagina em branco nem erro 500. Pagina em branco quase sempre e require faltando; olhe o log de erro do PHP.'],
  ['A versao certa subiu', 'Abra `SEU-SITE/index.html` e olhe o rodape, sem entrar.', `Deve dizer \`${versaoPhp} · build ${HOJE_ISO}\`. Data diferente = arquivo antigo no ar.`],
  ['A tela abre', 'Na mesma pagina, sem fazer login.', 'A tela de entrada aparece inteira. Se ficar em "Carregando…", abra o console do navegador — quase sempre e o index.html que nao subiu completo.'],
  ['Entrar funciona', 'Entre com o seu token.', 'Cai no Painel. Token errado tem que ser recusado pelo servidor, nao aceito pela tela.'],
  ['O saldo extra fala em dolar', 'Menu → Saldo → "Meu plano" → "Ver plano".', 'Se voce tem saldo, a linha diz `Saldo extra: US$ x,xx (cerca de R$ y,yy)` — com as DUAS moedas. So `R$` ali significa que o index.html antigo ficou no ar, e a conta que a pessoa faz na cabeca vai sair 5x errada.'],
  ['O preco aparece', 'Menu → busca (Ctrl K) → "Meu plano".', 'O plano atual mostra o valor em real logo abaixo do nome, e cada plano da lista mostra `R$ 39,90/mês`, `R$ 84,90/mês`, `R$ 139,90/mês`. O plano gratuito diz "Sem custo mensal" — nao um travessao.'],
  ['A landing abre', 'Abra `SEU-SITE/landing.html`.', 'As quatro imagens carregam (o urso no topo, o de seguranca, o de suporte e o simbolo do menu). Nenhum quadrado vazio.'],
  ['A landing leva ao funil', 'Na landing, clique em "Criar uma conta", volte, clique em "Assinar um plano", volte, clique em "Termo de Uso".', 'Levam a `/cadastro.php`, `/planos.html` e `/termos`. Nenhum recarrega a propria pagina — isso e o link morto voltando.'],
  ['O funil de compra abre', 'Em `/planos.html`, clique em "Comprar" num plano.', 'O overlay de checkout abre e pede os dados. (Ir ate o pagamento de verdade e o passo seguinte, com chave de producao.)'],
  ['O aviso de cookies aparece', 'Numa janela anonima, abra `SEU-SITE/landing.html`, depois `/planos.html`, depois `/cadastro.php`.', 'A barra sobe no rodape das TRES. Na landing ela e turquesa; nas outras duas, dourada — mesma barra, cada uma na paleta da sua pagina. Clique em "Aceitar Todos": ela some e nao volta ao recarregar. Nenhuma delas pode cobrir o botao principal da pagina.'],
  ['O termo abre e esta na versao nova', 'Abra `SEU-SITE/termos/`.', 'O subtitulo diz "Versao de referencia: 10/09/2026". Confira que a secao 10 traz o canal de contato e o e-mail do encarregado — e um pedido de titular chega por ali.'],
  ['O guia abre', 'Abra `SEU-SITE/guias/app-guia-completo.html`.', 'A pagina abre. Ela e citada de dentro do app.'],
  ['O atalho do master', 'Abra `SEU-SITE/master/`.', 'Redireciona. Antes deste pacote dava 404 nesta linha do projeto.'],
  ['O nucleo nao trava', 'Entre e abra a Chamada com o Polaris.', 'A capa de abertura sai sozinha. Se o video nao carregar, ela sai em 8 segundos assim mesmo — o que nao pode e a capa ficar para sempre.'],
  ['Nada estourou na largura', 'Abra o app no celular, retrato.', 'Nenhuma barra de rolagem horizontal, e da pra acertar todos os botoes com o dedo.'],
  ['Os agentes aparecem, todos pausados', 'Entre com o token MASTER, abra a Central (`SEU-SITE/index.html?master=1`) e va em Agentes.', 'Aparecem 11 agentes em 6 departamentos, todos com status "Pausado" (nenhum "Ativo" por conta propria) e nenhum com erro. Os cartoes do Piloto do dia e do Vigia ficam no topo.'],
  ['Um agente roda sem enviar nada', 'Em Agentes, no cartao do Piloto do dia, clique em "Rodar agora".', 'O resumo das ultimas 24 h aparece em segundos. Nada foi enviado a ninguem: nenhum agente envia mensagem sem passar pela fila de Aprovacoes.'],
  ['A permissao por departamento vale', 'Com um admin que NAO e Master e ainda sem liberacao, abra Agentes.', 'Recusa com "Voce nao tem permissao para os agentes. Peca ao Master." Depois de liberar um departamento em Permissoes (so o Master mexe), aparecem so os agentes daquele departamento.'],
  ['A pasta de dados dos agentes nao e publica', 'No gerenciador de arquivos, confira onde esta `polaris-secrets/`.', 'Fora de `public_html`. Nenhum dos arquivos de la (financeiro/, financeiro-lancamentos.json, reunioes.json, agenda-briefing.json, caixa-triagem.json) pode abrir por URL.'],
];
passos.forEach(([titulo, comoTestar, oQueEsperar], i) => {
  leia.push(`### ${i + 1}. ${titulo}`);
  leia.push('');
  leia.push(`**Como:** ${comoTestar}`);
  leia.push('');
  leia.push(`**Esperado:** ${oQueEsperar}`);
  leia.push('');
});
leia.push('## 5. O que este pacote NAO resolve');
leia.push('');
leia.push('- **Chaves reais.** O `config.php` fica fora do repositorio e fora do');
leia.push('  pacote, de proposito. Chave de Mercado Pago, senha de app do Gmail e');
leia.push('  afins se escrevem direto nele, no servidor.');
leia.push('- **O primeiro pagamento de verdade.** Nada aqui prova que a cobranca');
leia.push('  fecha ponta a ponta; so uma compra real prova.');
leia.push('- **Os agentes contra servicos reais.** Gmail (leitura IMAP), WhatsApp/Meta, Google Agenda e a');
leia.push('  IA da Anthropic so foram exercitados contra servidores falsos; a qualidade dos textos que a');
leia.push('  IA gera (rascunhos, resumos de reuniao) nao foi avaliada. Veja `LEIA-AGENTES.md`.');
leia.push('- **Os servicos Node** (Live Location e Jogos). Eles nao sobem por');
leia.push('  cPanel — rodam a parte e tem roteiro proprio, no LEIA-LIVE-LOCATION.md.');
leia.push('');
fs.writeFileSync(path.join(destinoRaiz, 'LEIA-COMO-SUBIR-E-TESTAR.md'), leia.join('\n'));

console.log(`pacote ${versao} montado em ${destinoRaiz}`);
console.log('');
console.log('VAI NO PACOTE');
CONTEUDO.forEach(([origem, dentro, destino]) =>
  console.log('  ' + dentro.padEnd(36) + ' -> ' + destino.padEnd(24) + String(fs.statSync(path.join(RAIZ, origem)).size).padStart(9)));
console.log('');
console.log('JA NO SERVIDOR (checklist do LEIA, nao vai no zip)');
declarados.forEach((d) => console.log('  ' + d));
console.log('');
console.log('POLARIS_BUILD_DATE carimbado no pacote: ' + HOJE_ISO + '  (aparece no rodape da tela de entrada)');
console.log('fecho de require conferido: ' + [...fecho].sort().join(', '));
console.log('assets do app conferidos:   ' + assetsDoApp().length + ' referencias, todas cobertas');
