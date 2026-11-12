/* STARS POLARIS — ACABAMENTO PARA TODOS OS TEMAS (Etapa 7) · escopo
   Marca no <html> qual tema e qual modo o app está usando, com a MESMA regra do app (tema/modo salvos por conta,
   migração do antigo "dark"/"light", padrão Gelo Polar/lua):
     html.sp-acab  +  sp-t-<tema>  +  sp-m-<lua|sol>
   O acabamento de cada tema (polaris-premium-temas.css) só existe sob essas classes. Gelo Polar/lua continua com o
   acabamento das etapas 1–6 (html.sp-premium, ligado por polaris-tema.js); este arquivo não mexe nessa classe.
   Carregar no <head>, sem defer, depois de polaris-tema.js. Não faz nada em páginas sem #root. */
(function () {
  'use strict';
  if (window.PolarisTemas) return;
  var root = document.documentElement;
  var VALIDOS = ['claro', 'gelo_polar', 'estelar_dourada', 'aurora', 'neon_synth', 'holograma', 'vermelho_igneo'];
  function ler() {
    try {
      var tk = localStorage.getItem('polaris_access_token') || '';
      var tema = localStorage.getItem('polaris_tema_' + tk), modo = localStorage.getItem('polaris_modo_' + tk), antigo = localStorage.getItem('polaris_theme');
      if (VALIDOS.indexOf(tema) < 0) tema = antigo ? 'claro' : 'gelo_polar';
      if (modo !== 'sol' && modo !== 'lua') modo = antigo === 'light' ? 'sol' : 'lua';
      return { tema: tema, modo: modo };
    } catch (e) { return { tema: 'gelo_polar', modo: 'lua' }; }
  }
  var atual = '';
  function aplicar() {
    if (!document.getElementById('root') && document.readyState !== 'loading') return;
    var k = ler(), chave = k.tema + '|' + k.modo; if (chave === atual) return; atual = chave;
    var cl = root.className.split(/\s+/).filter(function (c) { return c && !/^sp-(t|m)-/.test(c); });
    cl.push('sp-acab', 'sp-t-' + k.tema, 'sp-m-' + k.modo); root.className = cl.join(' ');
  }
  aplicar();
  [400, 1500, 3500].forEach(function (ms) { setTimeout(aplicar, ms); });
  document.addEventListener('click', function () { setTimeout(aplicar, 250); }, true); // troca de tema nos Ajustes
  window.addEventListener('storage', aplicar); document.addEventListener('visibilitychange', aplicar);
  window.PolarisTemas = { reavaliar: function () { atual = ''; aplicar(); }, atual: function () { return ler(); } };
})();
