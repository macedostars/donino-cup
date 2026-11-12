/* STARS POLARIS — CARROSSEL ESPACIAL 3D (Etapa 6 do acabamento premium) · parte em JavaScript
   O que faz:
   1) lê os módulos REAIS do menu do app (os mesmos botões da gaveta "Menu", já respeitando as permissões de cada pessoa);
   2) mostra esses módulos num carrossel 3D (cartão central em destaque, laterais em planos de profundidade, parallax, gloss e glow);
   3) ao escolher um módulo, aciona o MESMO botão do menu — a tela aberta é exatamente a de hoje.
   Não altera componentes, rotas, estados nem estilos do app: tudo vive fora de #root. Só atua com html.sp-premium (tema padrão noturno).
   Entradas: mouse (arrastar, roda, clique), toque (arrastar/deslizar, toque), teclado (← → Home End Enter Esc Tab), leitor de tela (diálogo + aviso ao vivo).
   Atalho de abertura: Alt+M. API: window.PolarisCarrossel.{abrir, fechar, ir, modulos}
   Ajustes (antes de carregar): window.PolarisCarrosselConfig = { aba:true, lado:'esquerda'|'direita', atalho:true } */
(function () {
  'use strict';
  if (window.PolarisCarrossel) return;
  var raiz = document.documentElement, doc = document;
  var cfg = Object.assign({ aba: true, lado: 'esquerda', atalho: true }, window.PolarisCarrosselConfig || {});
  var js = doc.currentScript, SRC = (js && js.src) || '', VER = SRC.indexOf('?') > -1 ? SRC.slice(SRC.indexOf('?')) : '';
  var BASE = (SRC ? SRC.replace(/[?#].*$/, '').replace(/[^\/]*$/, '') : '') + 'polaris-carrossel/';
  var COR = { 'painel': '#4fc3f7', 'nucleo': '#8ab4ff', 'polaris-bank': '#3ddc97', 'polaris-mart': '#ffb74d', 'polaris-play': '#ff6e8a', 'radar-stars-polaris': '#5eead4', 'area-de-jogos': '#a78bfa',
    'live-location': '#38bdf8', 'chamadas': '#60a5fa', 'polaris-community': '#f472b6', 'saldo': '#34d399', 'operacao': '#fbbf24', 'ajuda': '#fb923c', 'ajustes': '#94a3b8', 'negocio': '#d4b062',
    'pessoas': '#7dd3fc', 'sistema': '#6ee7b7', 'guias': '#c4b5fd' };
  var ARTE = {}; Object.keys(COR).forEach(function (k) { ARTE[k] = true; });
  var MAXROT = 24, GAP = 0.66, GAP2 = 0.30, K = 78, C = 15.5; // geometria e mola (amortecimento ≈ 0,9)

  /* ---------- utilidades ---------- */
  function slug(s) { return String(s).toLowerCase().normalize('NFD').replace(/[\u0300-\u036f]/g, '').replace(/[^a-z0-9]+/g, '-').replace(/^-|-$/g, ''); }
  function hsl(h) { var s = .62, l = .6, a = s * Math.min(l, 1 - l), f = function (n) { var k = (n + h / 30) % 12, v = l - a * Math.max(-1, Math.min(k - 3, 9 - k, 1)); return Math.round(v * 255); }; return [f(0), f(8), f(4)]; }
  function rgbDe(hex) { var m = /^#?([0-9a-f]{6})$/i.exec(hex); if (!m) return null; var n = parseInt(m[1], 16); return [(n >> 16) & 255, (n >> 8) & 255, n & 255]; }
  function corDe(s) { if (COR[s]) return rgbDe(COR[s]); var h = 0; for (var i = 0; i < s.length; i++) h = (h * 31 + s.charCodeAt(i)) % 360; return hsl(h); }
  function lim(v, a, b) { return v < a ? a : v > b ? b : v; }
  function el(tag, cls, attrs) { var e = doc.createElement(tag); if (cls) e.className = cls; if (attrs) for (var k in attrs) e.setAttribute(k, attrs[k]); return e; }
  var rm = window.matchMedia ? window.matchMedia('(prefers-reduced-motion: reduce)') : { matches: false };
  function reduzido() { return !!rm.matches || raiz.classList.contains('pm-reduzido') || raiz.classList.contains('pm-forcar-reduzido'); }
  function ligado() { return raiz.classList.contains('sp-premium') || raiz.classList.contains('sp-acab'); } // tema padrão noturno (etapa 6) ou qualquer tema (etapa 7)
  function economia() { return raiz.classList.contains('pm-economia'); }
  var SVG_GRADE = '<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 3 3 8l9 5 9-5-9-5Z"/><path d="m3 13 9 5 9-5"/></svg>';
  var SVG_X = '<svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><path d="M6 6l12 12M18 6 6 18"/></svg>';
  var SVG_E = '<svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m15 5-7 7 7 7"/></svg>';
  var SVG_D = '<svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m9 5 7 7-7 7"/></svg>';

  /* ---------- 1) módulos reais, lidos do menu do app ---------- */
  function gaveta() { return doc.querySelector('[role="dialog"][aria-label="Menu"]') || doc.querySelector('[aria-label="Menu"]'); }
  function itensMenu() {
    var g = gaveta(); if (!g) return [];
    var r = [];
    [].forEach.call(g.querySelectorAll('button'), function (b) {
      if (!b.querySelector('svg')) return;
      var caixa = [].filter.call(b.children, function (c) { return c.tagName === 'DIV' && c.children.length >= 2; })[0]; if (!caixa) return;
      var nome = (caixa.children[0].textContent || '').trim(), desc = (caixa.children[1].textContent || '').trim(); if (!nome) return;
      r.push({ nome: nome, desc: desc, slug: slug(nome), botao: b });
    });
    return r;
  }
  function lerModulos() { return itensMenu().map(function (m) { var s = m.slug; return { nome: m.nome, desc: m.desc, slug: s, cor: corDe(s), arte: !!ARTE[s] }; }); }
  function acharBotao(nome) { var l = itensMenu(); for (var i = 0; i < l.length; i++) if (l[i].nome === nome) return l[i].botao; return null; }

  /* ---------- estado ---------- */
  var aba = null, rz = null, palco, cena, trilho, chao, nomeEl, descEl, contEl, progEl, vozEl, avisoEl, btnAnt, btnProx, btnAbrir, btnFechar, luzes = [], estrelas;
  var mods = [], cards = [], assinatura = '', W = 280, Hh = 372;
  var pos = 0, alvo = 0, vel = 0, ativo = -1, aberto = false, rodando = false, ultT = 0, luzAtual = 0;
  var arrasta = false, mov = false, ptrId = null, x0 = 0, pos0 = 0, amostras = [], px = 0, py = 0, pxS = 0, pyS = 0, pontMouse = false;
  var focoAntes = null, acum = 0, ultRoda = 0, tFecha = 0, ro = null;
  var fundoVid = null; // vídeo de fundo opcional (ver PolarisCarrosselFundoVideo); desligado se não houver config ou se houver redução de movimento
  var leve = false, medido = false, quadros = [], quadrosIgnorar = 0; // qualidade adaptativa: se os quadros ficarem lentos, desliga os efeitos mais caros

  /* ---------- construção ---------- */
  function construir() {
    rz = el('div', 'sc-raiz', { role: 'dialog', 'aria-modal': 'true', 'aria-label': 'M\u00f3dulos do Stars Polaris' }); rz.hidden = true;
    if (window.PolarisCarrosselEstilo === 'vidro') rz.classList.add('sc-vidro'); // variante de vidro espelhado (opcional)
    var cfgVid = window.PolarisCarrosselFundoVideo;
    if (cfgVid && cfgVid.video && !rm.matches) {
      fundoVid = el('video', 'sc-fundo-video', { loop: '', playsinline: '', preload: 'auto', 'aria-hidden': 'true', tabindex: '-1' });
      fundoVid.muted = true; if (cfgVid.poster) fundoVid.poster = cfgVid.poster;
      if (cfgVid.webm) fundoVid.appendChild(el('source', null, { src: cfgVid.webm, type: 'video/webm' }));
      fundoVid.appendChild(el('source', null, { src: cfgVid.video, type: 'video/mp4' })); rz.appendChild(fundoVid); rz.classList.add('sc-com-video');
    }
    var fundo = el('div', 'sc-fundo'); estrelas = el('div', 'sc-estrelas'); luzes = [el('div', 'sc-luz'), el('div', 'sc-luz')];
    fundo.appendChild(luzes[0]); fundo.appendChild(luzes[1]); fundo.appendChild(estrelas); rz.appendChild(fundo);
    var cab = el('div', 'sc-cabeca'); var marca = el('span', 'sc-marca'); marca.innerHTML = 'Stars <b>Polaris</b> \u00b7 m\u00f3dulos'; contEl = el('span', 'sc-cont');
    btnFechar = el('button', 'sc-fechar', { type: 'button', 'aria-label': 'Fechar carrossel de m\u00f3dulos' }); btnFechar.innerHTML = SVG_X;
    cab.appendChild(marca); cab.appendChild(contEl); cab.appendChild(btnFechar); rz.appendChild(cab);
    palco = el('div', 'sc-palco', { tabindex: '0', role: 'group', 'aria-roledescription': 'carrossel', 'aria-label': 'M\u00f3dulos. Use as setas para navegar e Enter para abrir.' });
    cena = el('div', 'sc-cena'); trilho = el('div', 'sc-trilho'); chao = el('div', 'sc-chao'); cena.appendChild(chao); cena.appendChild(trilho); palco.appendChild(cena); rz.appendChild(palco);
    var info = el('div', 'sc-info'); nomeEl = el('h2', 'sc-nome'); descEl = el('p', 'sc-desc'); avisoEl = el('div', 'sc-aviso', { role: 'status' });
    var ac = el('div', 'sc-acoes'); btnAnt = el('button', 'sc-seta', { type: 'button', 'aria-label': 'M\u00f3dulo anterior' }); btnAnt.innerHTML = SVG_E;
    btnAbrir = el('button', 'sc-abrir', { type: 'button' }); btnAbrir.textContent = 'Abrir m\u00f3dulo'; btnProx = el('button', 'sc-seta', { type: 'button', 'aria-label': 'Pr\u00f3ximo m\u00f3dulo' }); btnProx.innerHTML = SVG_D;
    ac.appendChild(btnAnt); ac.appendChild(btnAbrir); ac.appendChild(btnProx); progEl = el('div', 'sc-prog', { 'aria-hidden': 'true' });
    var dica = el('p', 'sc-dica'); dica.innerHTML = '<span class="sc-so-pc">\u2190 \u2192 navegar \u00b7 Enter abrir \u00b7 Esc fechar \u00b7 </span>arraste ou deslize';
    info.appendChild(nomeEl); info.appendChild(descEl); info.appendChild(ac); info.appendChild(avisoEl); info.appendChild(progEl); info.appendChild(dica); rz.appendChild(info);
    vozEl = el('div', 'sc-voz', { 'aria-live': 'polite' }); rz.appendChild(vozEl);
    doc.body.appendChild(rz);
    btnFechar.addEventListener('click', function () { fechar(); });
    btnAnt.addEventListener('click', function () { ir(alvo - 1); }); btnProx.addEventListener('click', function () { ir(alvo + 1); });
    btnAbrir.addEventListener('click', function () { ativar(alvo); });
    palco.addEventListener('pointerdown', apontarBaixo); palco.addEventListener('pointermove', apontarMover); palco.addEventListener('pointerup', apontarCima); palco.addEventListener('pointercancel', apontarCancela);
    palco.addEventListener('pointerleave', function (e) { if (e.pointerType === 'mouse' && !arrasta) { px = 0; py = 0; iniciarLoop(); } });
    rz.addEventListener('wheel', roda, { passive: false });
    if (window.ResizeObserver) { ro = new ResizeObserver(function () { if (aberto) medir(); }); ro.observe(palco); } else window.addEventListener('resize', function () { if (aberto) medir(); });
  }

  function montarCartoes() {
    trilho.textContent = ''; progEl.textContent = ''; cards = [];
    mods.forEach(function (m, i) {
      var c = el('div', 'sc-cartao sc-fora', { role: 'group', 'aria-roledescription': 'item', 'aria-label': m.nome + ', ' + (i + 1) + ' de ' + mods.length, 'aria-hidden': 'true' });
      var rgb = m.cor.join(','); c.style.setProperty('--cor-rgb', rgb);
      var f = el('div', 'sc-flutua'), au = el('div', 'sc-aura'), mo = el('div', 'sc-moldura'), img = el('img', 'sc-img', { alt: '', draggable: 'false', decoding: 'async' });
      var bo = el('i', 'sc-bokeh'), so = el('i', 'sc-sombra'), gl = el('i', 'sc-gloss'), tx = el('div', 'sc-texto'), nu = el('span', 'sc-num'), nm = el('span', 'sc-nm'), bd = el('i', 'sc-borda');
      nu.textContent = ('0' + (i + 1)).slice(-2); nm.textContent = m.nome; tx.appendChild(nu); tx.appendChild(nm);
      mo.appendChild(img); mo.appendChild(bo); mo.appendChild(so); mo.appendChild(gl); mo.appendChild(tx); f.appendChild(au); f.appendChild(mo); f.appendChild(bd); c.appendChild(f); trilho.appendChild(c);
      cards.push({ el: c, img: img, m: m, fora: true, carregou: false, i: i });
      progEl.appendChild(el('i'));
    });
  }

  function carregar(c) { // carrega a imagem só quando o cartão chega perto da vista
    if (c.carregou) return; c.carregou = true;
    if (!c.m.arte) return;
    c.img.onload = function () { c.img.classList.add('sc-pronta'); }; c.img.onerror = function () { c.img.style.display = 'none'; };
    c.img.src = BASE + c.m.slug + '.webp' + VER;
  }

  function medir() {
    var pw = palco.clientWidth, ph = palco.clientHeight; if (!pw || !ph) return;
    W = Math.round(Math.max(150, Math.min(300, pw * 0.62, ph * 0.80 / 1.33))); Hh = Math.round(W * 1.33);
    rz.style.setProperty('--w', W + 'px'); rz.style.setProperty('--h', Hh + 'px'); desenhar();
  }

  /* ---------- 2) desenho (só transform e opacity, via variáveis CSS) ---------- */
  function desenhar() {
    var n = cards.length, eco = economia() || leve, L = eco ? 2.4 : 3.2, red = reduzido();
    for (var i = 0; i < n; i++) {
      var c = cards[i], d = i - pos, a = Math.abs(d);
      if (a > L) { if (!c.fora) { c.el.classList.add('sc-fora'); c.fora = true; } continue; }
      if (c.fora) { c.el.classList.remove('sc-fora'); c.fora = false; }
      carregar(c);
      var perto = a < 1.3; if (perto !== c.perto) { c.perto = perto; c.el.classList.toggle('sc-perto', perto); } // o brilho (glow) só existe perto do centro
      var sg = d < 0 ? -1 : 1, a1 = Math.min(a, 1), s1 = a1 * a1 * (3 - 2 * a1), resto = Math.max(0, Math.min(a, 3) - 1);
      var x = sg * (a1 * W * GAP + resto * W * GAP2), z = -(a1 * 130 + resto * 70), r = -sg * s1 * MAXROT, esc = 1.04 - 0.12 * a1 - 0.05 * resto;
      var op = lim(1 - (a - 2.3) * 1.25, 0, 1), so = Math.min(0.72, a * 0.34), ao = Math.max(0, 1 - a * 1.7), go = red ? 0 : 0.3 + 0.7 * ao;
      var centro = a < 0.6 && pontMouse && !red && !eco, ex = centro ? -pyS * 4 : 0, ey = centro ? pxS * 5 : 0;
      var pi = -d * W * 0.16 + (centro ? -pxS * 7 : 0), pb = -d * W * 0.09 + (centro ? -pxS * 12 : 0), pt = d * W * 0.05 + (centro ? pxS * 5 : 0), gl = -d * 55 + (centro ? pxS * 28 : 0) + 4;
      c.el.style.cssText = '--cor-rgb:' + c.m.cor.join(',') + ';--x:' + x.toFixed(1) + ';--z:' + z.toFixed(1) + ';--r:' + r.toFixed(2) + ';--s:' + esc.toFixed(3) + ';--o:' + op.toFixed(3) + ';--so:' + so.toFixed(3) +
        ';--ao:' + ao.toFixed(3) + ';--go:' + go.toFixed(3) + ';--ex:' + ex.toFixed(2) + ';--ey:' + ey.toFixed(2) + ';--pi:' + pi.toFixed(1) + ';--pb:' + pb.toFixed(1) + ';--pt:' + pt.toFixed(1) + ';--gl:' + gl.toFixed(1) + ';--w:' + W + 'px;--h:' + Hh + 'px';
    }
    rz.style.setProperty('--bx', (((n - 1) / 2 - pos) * 26).toFixed(1)); rz.style.setProperty('--bx2', ((-pos * 46) % 340).toFixed(1)); // luz: ±240px; estrelas: ladrilho de 340px se repete
    var ai = lim(Math.round(pos), 0, n - 1); if (ai !== ativo) mudouAtivo(ai);
  }

  function mudouAtivo(i) {
    if (ativo > -1 && cards[ativo]) { cards[ativo].el.classList.remove('sc-ativo'); cards[ativo].el.setAttribute('aria-hidden', 'true'); cards[ativo].el.removeAttribute('aria-current'); progEl.children[ativo].classList.remove('sc-ativo'); }
    ativo = i; var c = cards[i], m = mods[i]; if (!c) return;
    c.el.classList.add('sc-ativo'); c.el.setAttribute('aria-hidden', 'false'); c.el.setAttribute('aria-current', 'true'); progEl.children[i].classList.add('sc-ativo');
    nomeEl.textContent = m.nome; descEl.textContent = m.desc; contEl.textContent = ('0' + (i + 1)).slice(-2) + ' / ' + ('0' + mods.length).slice(-2); avisoEl.textContent = '';
    btnAbrir.setAttribute('aria-label', 'Abrir ' + m.nome); btnAnt.disabled = i === 0; btnProx.disabled = i === mods.length - 1;
    vozEl.textContent = m.nome + ', ' + (i + 1) + ' de ' + mods.length + '. ' + m.desc;
    var rgb = m.cor.join(','); rz.style.setProperty('--cor-rgb', rgb);
    var prox = luzes[1 - luzAtual], atu = luzes[luzAtual]; prox.style.setProperty('--cor-rgb', rgb); prox.classList.add('sc-on'); atu.classList.remove('sc-on'); luzAtual = 1 - luzAtual;
  }

  /* ---------- 3) animação: mola amortecida, só enquanto há movimento ---------- */
  function passo(t) {
    rodando = true; var bruto = t - ultT, dt = Math.min(0.05, Math.max(0.001, bruto / 1000)); ultT = t; if (!medido && !leve) amostrar(bruto);
    var mexe = false;
    if (!arrasta) {
      if (reduzido()) { pos = alvo; vel = 0; }
      else { var f = (alvo - pos) * K - vel * C; vel += f * dt; pos += vel * dt; if (Math.abs(alvo - pos) < 0.0006 && Math.abs(vel) < 0.004) { pos = alvo; vel = 0; } else mexe = true; }
    } else mexe = true;
    pxS += (px - pxS) * 0.14; pyS += (py - pyS) * 0.14; if (Math.abs(px - pxS) > 0.003 || Math.abs(py - pyS) > 0.003) mexe = true; else { pxS = px; pyS = py; }
    desenhar();
    if (mexe && aberto) requestAnimationFrame(passo); else rodando = false;
  }
  function amostrar(ms) { // só conta quadros de animação "de verdade" (depois de aquecer); decide uma única vez por sessão
    if (quadrosIgnorar > 0) { quadrosIgnorar--; return; } if (ms > 250) return; quadros.push(ms);
    if (quadros.length >= 45) { medido = true; quadros.sort(function (a, b) { return a - b; }); if (quadros[22] > 27) { leve = true; rz.classList.add('sc-leve'); } quadros = []; }
  }
  function iniciarLoop() { if (!aberto || rodando) return; rodando = true; ultT = performance.now(); requestAnimationFrame(passo); }
  function ir(i) { if (!aberto) return; alvo = lim(Math.round(i), 0, mods.length - 1); iniciarLoop(); }

  /* ---------- 4) entradas: mouse, toque, roda ---------- */
  function apontarBaixo(e) {
    if (e.button !== undefined && e.button !== 0 && e.pointerType === 'mouse') return;
    arrasta = true; mov = false; ptrId = e.pointerId; x0 = e.clientX; pos0 = pos; amostras = [[performance.now(), e.clientX]];
    try { palco.setPointerCapture(e.pointerId); } catch (x) { }
  }
  function apontarMover(e) {
    if (e.pointerType === 'mouse') { var r = palco.getBoundingClientRect(); px = lim(((e.clientX - r.left) / r.width - 0.5) * 2, -1, 1); py = lim(((e.clientY - r.top) / r.height - 0.5) * 2, -1, 1); pontMouse = true; }
    if (arrasta && e.pointerId === ptrId) {
      var dx = e.clientX - x0; if (!mov && Math.abs(dx) > 6) { mov = true; palco.classList.add('sc-arrasta'); }
      if (mov) {
        var p = pos0 - dx / (W * GAP), n = mods.length - 1; if (p < 0) p = p * 0.35; else if (p > n) p = n + (p - n) * 0.35; pos = p; vel = 0;
        var agora = performance.now(); amostras.push([agora, e.clientX]); while (amostras.length > 2 && agora - amostras[0][0] > 120) amostras.shift();
      }
    }
    iniciarLoop();
  }
  function apontarCima(e) {
    if (!arrasta || e.pointerId !== ptrId) return; arrasta = false; palco.classList.remove('sc-arrasta'); try { palco.releasePointerCapture(e.pointerId); } catch (x) { }
    if (mov) {
      var v = 0, a = amostras; if (a.length > 1) { var dtm = (a[a.length - 1][0] - a[0][0]) / 1000; if (dtm > 0) v = -(a[a.length - 1][1] - a[0][1]) / dtm / (W * GAP); }
      alvo = lim(Math.round(pos + lim(v, -6, 6) * 0.11), 0, mods.length - 1);
    } else { // toque/clique sem arrastar: cartão central abre, lateral vai para o centro
      var alvoEl = doc.elementFromPoint(e.clientX, e.clientY), cartao = alvoEl && alvoEl.closest && alvoEl.closest('.sc-cartao');
      if (cartao) { var idx = cards.map(function (c) { return c.el; }).indexOf(cartao); if (idx === alvo && Math.abs(pos - alvo) < 0.4) { ativar(idx); return; } if (idx > -1) alvo = idx; }
    }
    iniciarLoop();
  }
  function apontarCancela() { arrasta = false; mov = false; palco.classList.remove('sc-arrasta'); alvo = lim(Math.round(pos), 0, mods.length - 1); iniciarLoop(); }
  function roda(e) {
    e.preventDefault(); var agora = performance.now(); if (agora - ultRoda > 260) acum = 0;
    var dlt = Math.abs(e.deltaX) > Math.abs(e.deltaY) ? e.deltaX : e.deltaY; if (e.deltaMode === 1) dlt *= 32; acum += dlt; ultRoda = agora;
    if (Math.abs(acum) > 48 && agora - (roda.ult || 0) > 230) { roda.ult = agora; ir(alvo + (acum > 0 ? 1 : -1)); acum = 0; }
  }

  /* ---------- 5) teclado ---------- */
  function teclas(e) {
    if (!aberto) {
      if (cfg.atalho && e.altKey && !e.ctrlKey && !e.metaKey && e.code === 'KeyM') {
        var t = e.target, ed = t && (t.isContentEditable || /^(INPUT|TEXTAREA|SELECT)$/.test(t.tagName)); if (ed) return;
        if (ligado() && itensMenu().length) { e.preventDefault(); abrir(); }
      }
      return;
    }
    var k = e.key, tratou = true, foco = doc.activeElement, emBotao = foco && foco.tagName === 'BUTTON';
    if (k === 'ArrowLeft' || k === 'ArrowUp' || k === 'PageUp') ir(alvo - 1);
    else if (k === 'ArrowRight' || k === 'ArrowDown' || k === 'PageDown') ir(alvo + 1);
    else if (k === 'Home') ir(0); else if (k === 'End') ir(mods.length - 1);
    else if (k === 'Escape') fechar();
    else if ((k === 'Enter' || k === ' ') && !emBotao) ativar(alvo);
    else if (k === 'Tab') { // laço de foco dentro do diálogo
      var foc = [btnFechar, palco, btnAnt, btnAbrir, btnProx].filter(function (b) { return !b.disabled; }), p = foc.indexOf(foco);
      foc[p < 0 ? 0 : (p + (e.shiftKey ? -1 : 1) + foc.length) % foc.length].focus();
    } else tratou = false;
    if (tratou) e.preventDefault();
    e.stopImmediatePropagation(); // enquanto aberto, o app por baixo não recebe teclas (ex.: Ctrl+K)
  }

  /* ---------- 6) abrir, fechar, ativar ---------- */
  function abrir() {
    if (aberto || !ligado()) return false;
    var novos = lerModulos(); if (!novos.length) return false;
    var ass = novos.map(function (m) { return m.nome; }).join('|'); var antes = mods[alvo] && mods[alvo].nome;
    if (!rz) construir();
    mods = novos; if (ass !== assinatura) { assinatura = ass; montarCartoes(); var k = antes ? novos.map(function (m) { return m.nome; }).indexOf(antes) : -1; alvo = pos = k > -1 ? k : 0; }
    ativo = -1; vel = 0; pos = alvo; clearTimeout(tFecha); quadrosIgnorar = 10; focoAntes = doc.activeElement;
    if (fundoVid) { try { var pl = fundoVid.play(); if (pl && pl.catch) pl.catch(function () { }); } catch (x) { } }
    rz.hidden = false; rz.classList.add('sc-entra'); void rz.offsetWidth; aberto = true; medir();
    rz.classList.add('sc-aberto'); requestAnimationFrame(function () { rz.classList.remove('sc-entra'); }); palco.focus({ preventScroll: true }); iniciarLoop();
    if (aba) aba.setAttribute('aria-expanded', 'true'); return true;
  }
  function fechar(semFoco) {
    if (!aberto) return; aberto = false; arrasta = false; rz.classList.remove('sc-aberto'); if (fundoVid) { try { fundoVid.pause(); } catch (x) { } } if (aba) aba.setAttribute('aria-expanded', 'false');
    tFecha = setTimeout(function () { if (!aberto) { rz.hidden = true; avisoEl.textContent = ''; } }, reduzido() ? 140 : 300);
    atualizarAba(); // a aba volta a aparecer antes de receber o foco de volta
    if (!semFoco && focoAntes && focoAntes.focus && doc.contains(focoAntes)) { try { focoAntes.focus({ preventScroll: true }); } catch (x) { } }
  }
  function ativar(i) { // aciona o MESMO botão do menu do app
    var m = mods[i]; if (!m) return; var b = acharBotao(m.nome);
    if (!b) { avisoEl.textContent = 'Este m\u00f3dulo n\u00e3o est\u00e1 dispon\u00edvel agora.'; vozEl.textContent = avisoEl.textContent; return; }
    fechar(true); b.click();
  }

  /* ---------- 7) aba de abertura (borda da tela) ---------- */
  function montarAba() {
    if (!cfg.aba) return;
    aba = el('button', 'sc-aba' + (cfg.lado === 'direita' ? ' sc-dir' : ''), { type: 'button', 'aria-label': 'Abrir carrossel de m\u00f3dulos (Alt+M)', 'aria-haspopup': 'dialog', 'aria-expanded': 'false', title: 'M\u00f3dulos (Alt+M)' });
    aba.hidden = true; var s = el('span'); s.textContent = 'M\u00f3dulos'; aba.appendChild(s); aba.addEventListener('click', function () { abrir(); }); doc.body.appendChild(aba);
  }
  function atualizarAba() { if (!aba) return; var ok = ligado() && !aberto && itensMenu().length >= 3; aba.hidden = !ok; }

  function iniciar() {
    montarAba(); atualizarAba(); setInterval(function () { if (!doc.hidden) atualizarAba(); }, 1200);
    doc.addEventListener('keydown', teclas, true);
    doc.addEventListener('visibilitychange', function () { if (doc.hidden) { arrasta = false; } });
  }
  window.PolarisCarrossel = { qualidade: function () { return leve ? 'leve' : 'alta'; }, abrir: abrir, fechar: function () { fechar(); }, ir: ir, modulos: function () { return lerModulos().map(function (m) { return { nome: m.nome, descricao: m.desc }; }); }, versao: '1.0' };
  if (doc.body) iniciar(); else doc.addEventListener('DOMContentLoaded', iniciar);
})();
