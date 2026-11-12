/* STARS POLARIS — DESIGN SYSTEM PREMIUM · ESCOPO DO TEMA
   Liga a classe html.sp-premium só quando o app está no tema padrão (Gelo Polar) em modo noite.
   No modo dia e nos outros temas a classe fica desligada e o app é exatamente o de hoje.
   Carregar no <head>, sem defer, para a classe existir antes da primeira pintura.
   Em páginas sem #root (jogos, radar, simulador) a classe é sempre ligada. */
(function () {
  'use strict';
  if (window.PolarisTema) return;
  var root = document.documentElement;
  function chavesTema() {
    try { var t = localStorage.getItem('polaris_access_token') || '', antigo = localStorage.getItem('polaris_theme');
      var tema = localStorage.getItem('polaris_tema_' + t), modo = localStorage.getItem('polaris_modo_' + t);
      // mesma regra do app: sem tema salvo, quem tinha o "dark"/"light" antigo cai no tema Claro; sem modo salvo, "light" = dia
      if (['claro', 'gelo_polar', 'estelar_dourada', 'aurora', 'neon_synth', 'holograma', 'vermelho_igneo'].indexOf(tema) < 0) tema = antigo ? 'claro' : 'gelo_polar';
      if (modo !== 'sol' && modo !== 'lua') modo = antigo === 'light' ? 'sol' : 'lua';
      return { tema: tema, modo: modo, legado: null }; }
    catch (e) { return { tema: 'gelo_polar', modo: 'lua' }; }
  }
  function fundoClaro() { /* confirmação visual: algum painel opaco e claro cobre a tela (modo dia, inclusive o antigo "light") */
    var r = document.getElementById('root'); if (!r) return false; var achou = false;
    r.querySelectorAll(':scope > div, :scope > div > div').forEach(function (e) {
      var b = e.getBoundingClientRect(); if (b.width < innerWidth * 0.95 || b.height < innerHeight * 0.9) return;
      var m = getComputedStyle(e).backgroundColor.match(/[\d.]+/g); if (!m || (m[3] !== undefined && parseFloat(m[3]) < 0.95)) return;
      if (0.2126 * m[0] + 0.7152 * m[1] + 0.0722 * m[2] > 150) achou = true; });
    return achou;
  }
  function escopo() {
    var k = chavesTema(); var ligado = !document.getElementById('root') || (k.tema === 'gelo_polar' && k.modo !== 'sol' && k.legado !== 'light' && !fundoClaro());
    root.classList.toggle('sp-premium', ligado);
  }
  escopo();
  [400, 1500, 3500].forEach(function (ms) { setTimeout(escopo, ms); });
  document.addEventListener('click', function () { setTimeout(escopo, 250); }, true);
  window.addEventListener('storage', escopo); document.addEventListener('visibilitychange', escopo);
  window.PolarisTema = { reavaliar: escopo };
})();
