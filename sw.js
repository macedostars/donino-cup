// Service Worker do StarsPolaris.
// ------------------------------------------------------------
// Este arquivo NUNCA existiu neste repositório até agora — confirmado
// via `git log --all --full-history -- "*sw.js"`, retornou vazio. O
// index-integrado.html já registrava `/sw.js` há tempo
// (navigator.serviceWorker.register), mas o arquivo real vivia só em
// produção, fora do controle de versão daqui — por isso ninguém deste
// lado tinha visibilidade de qual era a estratégia de cache dele.
//
// CAUSA RAIZ do 404 fantasma em starspolaris-splash.mp4 (relatado com
// print real do Network, guia anônima): um Service Worker antigo,
// instalado no navegador da pessoa numa visita anterior, guardava uma
// lista fixa de arquivos em cache (precache) que nunca incluía os
// vídeos novos (splash/loading/chat-bg/núcleo) — eles não existiam
// ainda quando aquele SW antigo foi instalado. Ao interceptar o
// fetch desses vídeos nesta rodada, ele não achava no cache dele e
// não caía pra rede direito, resultando no 404 "fantasma" (o arquivo
// existe de verdade no servidor — confirmado por integridade e
// caminho exatos — só o SW antigo nunca soube disso).
//
// CORREÇÃO: 2 regras, pra essa classe de bug nunca mais acontecer,
// não só resolver o sintoma de hoje:
//   1. CACHE_VERSION abaixo — trocar esse número (mesmo que só +1) em
//      qualquer deploy futuro força a troca de identidade do cache;
//      o handler 'activate' apaga toda versão antiga automaticamente.
//   2. Vídeo/áudio NUNCA entra no precache, e o handler 'fetch' abaixo
//      deixa esse tipo de requisição passar direto pro navegador sem
//      interceptar — mídia é grande, muda com frequência, e cachear
//      isso num Service Worker é exatamente o que causou o bug.
// ------------------------------------------------------------

const CACHE_VERSION = 'polaris-v1';

// Só ícones pequenos e estáveis entram no precache — nunca vídeo, nunca
// a API (/api/*), nunca o HTML principal (sempre precisa vir fresco).
const ARQUIVOS_PRECACHE = [
  '/icone-192.png',
  '/icone-180.png',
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
      // Apaga QUALQUER cache de versão anterior a este — é isso que
      // limpa de vez a lista velha que não conhecia os vídeos novos.
      caches.keys().then((chaves) =>
        Promise.all(chaves.filter((c) => c !== CACHE_VERSION).map((c) => caches.delete(c)))
      ),
      self.clients.claim(),
    ])
  );
});

self.addEventListener('fetch', (evento) => {
  const url = new URL(evento.request.url);

  // Mídia (vídeo/áudio) e a API sempre direto pro navegador, sem
  // interceptar — nunca servidos nem gravados no cache deste SW.
  if (/\.(mp4|mp3|wav|webm|ogg)$/i.test(url.pathname) || url.pathname.startsWith('/api/')) {
    return;
  }

  // Resto (ícones, etc.): cache-first com fallback pra rede.
  evento.respondWith(
    caches.match(evento.request).then((respostaCache) => respostaCache || fetch(evento.request))
  );
});
