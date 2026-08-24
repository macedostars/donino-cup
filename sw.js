// Service Worker do StarsPolaris.
// ------------------------------------------------------------
// Este arquivo NUNCA existiu neste repositório até 2026-08-20 — confirmado
// via `git log --all --full-history -- "*sw.js"`, retornou vazio. O
// index-integrado.html já registrava `/sw.js` há tempo
// (navigator.serviceWorker.register), mas o arquivo real vivia só em
// produção, fora do controle de versão daqui.
//
// CAUSA RAIZ original (starspolaris-splash.mp4 404 fantasma): um Service
// Worker antigo guardava uma lista fixa de arquivos em cache (precache)
// que nunca incluía os vídeos novos.
//
// SEGUNDA CAUSA RAIZ (esta versão): a primeira correção ainda deixava
// QUALQUER arquivo não listado como mídia/API passar por
// "cache-first com fallback pra rede" — incluindo imagens de marca como
// urso-mascote.png. Isso parecia inofensivo (nunca tinha nada em cache
// pra esses arquivos, então sempre caía no fallback de rede) até alguém
// trocar o conteÚdo de uma dessas imagens: a chamada fetch() DENTRO do
// Service Worker não é coberta pelo "Disable cache" do DevTools nem
// sempre pelo "Clear site data" (são APIs diferentes do cache HTTP
// normal do navegador) — então essa "rede" podia devolver uma cópia
// antiga do cache HTTP comum, silenciosamente, sem nenhuma ferramenta
// normal de limpar cache conseguir alcançar.
//
// CORREÇÃO: modelo de LISTA DE PERMISSÃO, não mais lista de bloqueio. Só
// os arquivos em ARQUIVOS_PRECACHE (hoje: só os 2 ícones do PWA, que
// precisam funcionar offline e raramente mudam) passam pelo cache deste
// Service Worker. Absolutamente tudo mais — HTML, imagens de marca,
// mídia, API — passa direto pro navegador, sem nenhuma camada de cache
// própria no meio, sempre respeitando cache normal de HTTP/DevTools.
// ------------------------------------------------------------

const CACHE_VERSION = 'polaris-v2';

// Deploy de teste (3.0-core-ecossistema, pasta /3.0/): caminho absoluto
// fixo ('/icone-192.png') só funcionava servindo da raiz — calculado a
// partir de self.location aqui, vira automaticamente '/icone-192.png'
// na raiz ou '/3.0/icone-192.png' dentro de /3.0/, sem precisar hardcodar
// qual dos dois é este deploy (mesmo raciocínio do index-integrado.html).
const BASE_PATH = new URL('.', self.location).pathname;

// Só ícones pequenos e estáveis entram no precache — nunca vídeo, nunca
// a API (/api/*), nunca o HTML principal, nunca imagens de marca que
// podem ser trocadas (mascote, etc.).
const ARQUIVOS_PRECACHE = [
  BASE_PATH + 'icone-192.png',
  BASE_PATH + 'icone-180.png',
];

self.addEventListener('install', (evento) => {
  // skipWaiting: essa versão nova assume assim que instalar, sem
  // esperar todas as abas com a versão antiga fecharem — é isso que
  // deixa a correção valer pra quem já tinha o SW antigo instalado,
  // sem precisar fechar o navegador inteiro (só recarregar a página).
  self.skipWaiting();
  evento.waitUntil(
    caches.open(CACHE_VERSION).then((cache) => cache.addAll(ARQUIVOS_PRECACHE).catch(() => {}))
  );
});

self.addEventListener('activate', (evento) => {
  evento.waitUntil(
    Promise.all([
      // Apaga QUALQUER cache de versão anterior a este.
      caches.keys().then((chaves) =>
        Promise.all(chaves.filter((c) => c !== CACHE_VERSION).map((c) => caches.delete(c)))
      ),
      self.clients.claim(),
    ])
  );
});

self.addEventListener('fetch', (evento) => {
  const url = new URL(evento.request.url);

  // Lista de PERMISSÃO: só os arquivos explicitamente precacheados usam
  // cache-first. Tudo mais (inclusive imagens de marca, que podem ser
  // trocadas a qualquer momento) passa direto pro navegador, sem cache
  // próprio deste Service Worker.
  if (!ARQUIVOS_PRECACHE.includes(url.pathname)) {
    return;
  }

  evento.respondWith(
    caches.match(evento.request).then((respostaCache) => respostaCache || fetch(evento.request))
  );
});
