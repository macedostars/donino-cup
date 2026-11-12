/* STARS POLARIS — DESIGN SYSTEM PREMIUM · MOVIMENTO (parte em JavaScript)
   Faz só três coisas, todas opcionais e sem tocar na lógica do app:
   1) escolhe, de vez em quando, UM elemento visível para receber o reflexo luminoso (classe pm-brilho-on);
   2) dá um giro de 360° no ícone de botões de ação quando o usuário clica (classe pm-gira);
   3) inclina em 3D, seguindo o ponteiro, os elementos marcados (cartão Black Infinite, .pm-3d).
   (O escopo do tema fica em polaris-tema.js, que deve ser carregado antes.)
   Não faz nada com prefers-reduced-motion, com a aba escondida ou em aparelho fraco / economia de dados.
   Ajustes (opcional, antes de carregar): window.PolarisMotionConfig = { intervalo:[5000,9000], anguloMax:7 } */
(function () {
  'use strict';
  if (window.PolarisMotion) return;
  var cfg = Object.assign({ intervalo: [5000, 9000], duracaoBrilho: 1200, anguloMax: 7, recarga: 20000 }, window.PolarisMotionConfig || {});
  var root = document.documentElement;
  var rm = window.matchMedia ? window.matchMedia('(prefers-reduced-motion: reduce)') : { matches: false };
  var conn = navigator.connection || {};
  var fraco = conn.saveData === true || (navigator.hardwareConcurrency && navigator.hardwareConcurrency <= 2) || (navigator.deviceMemory && navigator.deviceMemory <= 2);
  function reduzido() { return !!rm.matches || root.classList.contains('pm-forcar-reduzido'); }
  function marcar() { root.classList.toggle('pm-reduzido', reduzido()); root.classList.toggle('pm-economia', !!fraco); }
  marcar();
  if (rm.addEventListener) rm.addEventListener('change', marcar); else if (rm.addListener) rm.addListener(marcar);

  /* ---------- 1) Brilho ocasional ---------- */
  var ALVOS = '.pm-brilho, #root .pb-btn-primary, #root .pb-nav-tab-active, #root .pc-tab-active, #root .pp-cat-active, #root .pb-virtual-card, #root button[style*="background: rgb(79, 195, 247)"], .card-btn, .game-card, .card-veiculo.selecionado, .card-veiculo.ativo, .briefing-btn';
  var vistoEm = new WeakMap(); var timer = null; var ligado = true;
  function visivel(e) {
    var r = e.getBoundingClientRect(); if (r.width < 24 || r.height < 14) return false;
    if (r.bottom < 0 || r.top > innerHeight || r.right < 0 || r.left > innerWidth) return false;
    var s = getComputedStyle(e); return s.visibility !== 'hidden' && s.display !== 'none' && parseFloat(s.opacity) > 0.5;
  }
  function sortear() {
    timer = null; if (!ligado) return agendar();
    if (!reduzido() && !fraco && !document.hidden) {
      var agora = Date.now(), lista = [];
      document.querySelectorAll(ALVOS).forEach(function (e) { if ((agora - (vistoEm.get(e) || 0)) > cfg.recarga && visivel(e)) lista.push(e); });
      if (lista.length) {
        var e = lista[Math.floor(Math.random() * lista.length)]; vistoEm.set(e, agora);
        e.classList.add('pm-brilho-on');
        setTimeout(function () { e.classList.remove('pm-brilho-on'); }, cfg.duracaoBrilho + 100);
      }
    }
    agendar();
  }
  function agendar() { var a = cfg.intervalo[0], b = cfg.intervalo[1]; timer = setTimeout(sortear, a + Math.random() * (b - a)); }
  agendar();

  /* ---------- 2) Giro de 360° no ícone clicado ---------- */
  var GIRO = 'button[style*="width: 44px"][style*="height: 44px"], [data-pm-giro]';
  var TITULO = /tema|claro|escuro|modo|config|ajust|atualiz|recarreg|sincron/i;
  document.addEventListener('click', function (ev) {
    if (reduzido()) return;
    var b = ev.target.closest && ev.target.closest(GIRO); if (!b) return;
    if (!b.hasAttribute('data-pm-giro') && !TITULO.test((b.getAttribute('aria-label') || '') + ' ' + (b.title || ''))) return;
    var ic = b.querySelector('svg, [data-pm-icone]'); if (!ic) return;
    ic.classList.remove('pm-gira'); void ic.getBoundingClientRect(); ic.classList.add('pm-gira');
    setTimeout(function () { ic.classList.remove('pm-gira'); }, 800);
  }, true);

  /* ---------- 3) Inclinação 3D seguindo o ponteiro ---------- */
  var TILT = '.pm-3d, #root .pb-virtual-card, .game-card, .card-veiculo';
  var atual = null, quadro = 0, px = 0, py = 0;
  function aplicar() {
    quadro = 0; if (!atual) return;
    var r = atual.getBoundingClientRect(), x = (px - r.left) / r.width - 0.5, y = (py - r.top) / r.height - 0.5, m = cfg.anguloMax;
    atual.style.setProperty('--pm-ry', (x * 2 * m).toFixed(2) + 'deg');
    atual.style.setProperty('--pm-rx', (-y * 2 * m).toFixed(2) + 'deg');
  }
  function soltar() { if (!atual) return; var e = atual; atual = null; e.classList.remove('pm-3d-ativo'); e.style.setProperty('--pm-rx', '0deg'); e.style.setProperty('--pm-ry', '0deg'); }
  document.addEventListener('pointermove', function (ev) {
    if (reduzido() || fraco) return;
    var e = ev.target.closest && ev.target.closest(TILT);
    if (ev.pointerType === 'touch' && ev.buttons === 0 && !atual) return;
    if (e !== atual) { soltar(); if (e) { atual = e; e.classList.add('pm-3d-ativo'); } }
    if (!atual) return; px = ev.clientX; py = ev.clientY; if (!quadro) quadro = requestAnimationFrame(aplicar);
  }, { passive: true });
  document.addEventListener('pointerdown', function (ev) {
    if (reduzido() || fraco || ev.pointerType !== 'touch') return;
    var e = ev.target.closest && ev.target.closest(TILT); if (!e) return; soltar(); atual = e; e.classList.add('pm-3d-ativo'); px = ev.clientX; py = ev.clientY; aplicar();
  }, { passive: true });
  ['pointerup', 'pointercancel'].forEach(function (n) { document.addEventListener(n, function (ev) { if (ev.pointerType === 'touch') soltar(); }, { passive: true }); });
  root.addEventListener('pointerleave', soltar); window.addEventListener('blur', soltar);
  document.addEventListener('visibilitychange', function () { if (document.hidden) soltar(); });

  /* Controle de fora (testes e telas que precisem pausar) */
  window.PolarisMotion = {
    pausar: function () { ligado = false; }, retomar: function () { ligado = true; },
    brilhar: function (e) { if (!e || reduzido() || fraco) return; e.classList.add('pm-brilho-on'); setTimeout(function () { e.classList.remove('pm-brilho-on'); }, cfg.duracaoBrilho + 100); },
    config: cfg
  };
})();
