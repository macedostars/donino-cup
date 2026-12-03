/* STARS POLARIS — PORTAL ESPACIAL 3D (primeira tela depois do login)
   Camada fora do #root: não altera componentes, rotas, estados, permissões nem o servidor do app.
   - Módulos = os grupos que o MENU DO APP desenhou para esta pessoa (mesmas permissões). Abrir um módulo aciona o MESMO botão do menu.
   - Indicadores = só respostas reais da API (as que o app já pediu são reaproveitadas; as demais são pedidas uma vez e guardadas 60 s).
   - Proteção infantil: segue a configuração do servidor (protecao_infantil_ver). 'restrito' esconde os módulos bloqueados da criança
     (no portal e no menu); 'visivel' mostra com cadeado. Nos dois, a criança não abre (e o servidor também recusa).
   - Terra 3D em WebGL próprio (textura noturna NASA, domínio público); modos completo / leve (CSS) / reduzido (parado).
   Desligar: window.PolarisPortalConfig = { ligado: false } antes deste arquivo, ou a pessoa marca "Abrir direto no chat".
   API: window.PolarisPortal.{abrir, fechar, modulos, estado} */
(function () {
  'use strict';
  if (window.PolarisPortal) return;
  var cfg = Object.assign({ ligado: true, emBreve: true }, window.PolarisPortalConfig || {});
  var doc = document, raiz = doc.documentElement;
  var js = doc.currentScript, SRC = (js && js.src) || '', VER = SRC.indexOf('?') > -1 ? SRC.slice(SRC.indexOf('?')) : '';
  var BASE = (SRC ? SRC.replace(/[?#].*$/, '').replace(/[^\/]*$/, '') : '') + 'polaris-portal/';
  var API = 'api/polaris.php';
  var CHAVE_DIRETO = 'polaris_portal_direto_chat', CHAVE_TRILHO = 'polaris_portal_trilho_aberto';

  /* ---------- utilidades ---------- */
  function slug(s) { return String(s).toLowerCase().normalize('NFD').replace(/[̀-ͯ]/g, '').replace(/[^a-z0-9]+/g, '-').replace(/^-|-$/g, ''); }
  // Foto de perfil quando a conta tem uma; sem foto (ou se a imagem falhar), a inicial do nome.
  function avatarEl(cls, foto, nome, attrs) {
    var inicial = String(nome || '?').trim().charAt(0).toUpperCase() || '?';
    var e = el('span', cls, Object.assign({ 'aria-hidden': 'true' }, attrs || {}), foto ? null : inicial);
    if (foto) {
      var img = el('img', null, { src: foto, alt: '', width: '100%', height: '100%' });
      img.style.cssText = 'width:100%;height:100%;object-fit:cover;border-radius:50%;display:block';
      img.onerror = function () { img.remove(); e.textContent = inicial; };
      e.style.padding = '0'; e.style.overflow = 'hidden'; e.appendChild(img);
    }
    return e;
  }
  function el(tag, cls, attrs, txt) { var e = doc.createElement(tag); if (cls) e.className = cls; if (attrs) for (var k in attrs) e.setAttribute(k, attrs[k]); if (txt != null) e.textContent = txt; return e; }
  function ls(k, v) { try { if (v === undefined) return localStorage.getItem(k); if (v === null) localStorage.removeItem(k); else localStorage.setItem(k, v); } catch (e) { return null; } }
  function token() { return ls('polaris_access_token') || ''; }
  function tokHash() {
    var t = token();
    if (!t) return '';
    var h = 2166136261;
    for (var i = 0; i < t.length; i++) { h ^= t.charCodeAt(i); h = Math.imul(h, 16777619); }
    return (h >>> 0).toString(16);
  }
  function lsUser(k, v) { var th = tokHash(); return ls(th ? (k + '_' + th) : k, v); }
  var rm = window.matchMedia ? window.matchMedia('(prefers-reduced-motion: reduce)') : { matches: false };
  function reduzido() { return !!rm.matches; }
  function fmtBRL(v) { try { return Number(v).toLocaleString('pt-BR', { style: 'currency', currency: 'BRL' }); } catch (e) { return 'R$ ' + v; } }
  function plural(n, um, varios) { return n + ' ' + (n === 1 ? um : varios); }
  var COR = { 'painel': '#4fc3f7', 'nucleo': '#8ab4ff', 'polaris-bank': '#2FE0C8', 'polaris-mart': '#FF9F1C', 'polaris-play': '#ff6e8a', 'radar-stars-polaris': '#5eead4',
    'area-de-jogos': '#a78bfa', 'live-location': '#38bdf8', 'chamadas': '#60a5fa', 'polaris-community': '#f472b6', 'saldo': '#34d399', 'operacao': '#fbbf24', 'ajuda': '#fb923c',
    'ajustes': '#94a3b8', 'negocio': '#F5B83D', 'pessoas': '#7dd3fc', 'sistema': '#6ee7b7', 'guias': '#c4b5fd', 'polaris-security': '#ff5c7a', 'central-master': '#F5B83D' };
  var ARTE = { 'painel': 1, 'nucleo': 1, 'polaris-bank': 1, 'polaris-mart': 1, 'polaris-play': 1, 'radar-stars-polaris': 1, 'area-de-jogos': 1, 'live-location': 1, 'chamadas': 1,
    'polaris-community': 1, 'saldo': 1, 'operacao': 1, 'ajuda': 1, 'ajustes': 1, 'negocio': 1, 'pessoas': 1, 'sistema': 1, 'guias': 1 };
  // grupo do menu -> módulo da proteção infantil (mesmas chaves de api/protecao-infantil.php)
  var MODULO_PI = { 'polaris-bank': 'bank', 'polaris-mart': 'mart', 'polaris-play': 'play', 'live-location': 'live-location', 'chamadas': 'chamadas' };
  var ITEM_PI = { 'Polaris Mart': 'mart', 'Extrato': 'bank' }; // itens DENTRO de grupos (Saldo) que pertencem a módulos bloqueados
  // Ecossistema que ainda não está no ar: aparece só como "Em breve" / "Em homologação" e não abre nada (decisão do dono, 03/11/2026).
  // Exceção só local (liberada em 10/11/2026): com `local`, o cartão abre a tela na própria máquina, e só quando o portal roda em 127.0.0.1 ou localhost.
  // Com `ficha` (19/11/2026): no ar, o cartão entra no serviço pela ficha assinada do backend (studio_ficha / revenue_ficha: 2 minutos,
  // uso único, conta infantil recusada). Enquanto está em homologação, só admin abre; os outros continuam vendo "ainda não está no ar".
  // Sem as constantes no config.php o backend responde "não configurado" e o cartão diz isso, sem quebrar nada.
  function portalLocal() { var h = window.location.hostname; return h === '127.0.0.1' || h === 'localhost'; }
  var EM_BREVE = [
    { nome: 'Stars Polaris Studio', frase: 'Crie. Produza. Inspire.', estado: 'Em homologação', cor: '#2A78FF', local: 'http://127.0.0.1:8710/', ficha: 'studio_ficha' },
    { nome: 'Revenue Engine', frase: 'Monetização inteligente', estado: 'Em homologação', cor: '#F5B83D', local: 'http://127.0.0.1:8720/', ficha: 'revenue_ficha' },
    { nome: 'Autonomous Commerce', frase: 'Comércio sem limites', estado: 'Em construção', cor: '#34E07A' },
    { nome: 'Tender Intelligence', frase: 'Licitações inteligentes', estado: 'Em breve', cor: '#9B6BFF' },
    { nome: 'Polaris Music', frase: 'Sua trilha sonora integrada', estado: 'Em breve', cor: '#c084fc' },
    { nome: 'Demanda Produzida', frase: 'Demanda em negócios', estado: 'Em breve', cor: '#5BE36B' },
    { nome: 'Máquinas Programadas', frase: 'Automação inteligente', estado: 'Em breve', cor: '#6AA8FF' },
    { nome: 'Blog', frase: 'Inove sem limites', estado: 'No ar', cor: '#B46BFF', url: 'blog/', local: 'http://127.0.0.1:8705/blog' }
  ];
  function rgb(hex) { var n = parseInt(String(hex).replace('#', ''), 16); return [(n >> 16) & 255, (n >> 8) & 255, n & 255].join(','); }

  /* ---------- 1) dados reais: reaproveita o que o app já pediu + pedidos próprios com cache curto ---------- */
  var dados = {}; // acao -> resposta (JSON)
  var CAPTURAR = { usuarios: 1, ver_notificacoes: 1, master_kill_switch_status: 1, jogos_disponiveis: 1, live_location_disponivel: 1, chamadas_disponivel: 1, guias_disponiveis: 1, meu_plano: 1, meu_resumo_atividade: 1, meu_saldo_extra: 1 };
  var fetchOriginal = window.fetch ? window.fetch.bind(window) : null;
  if (fetchOriginal) {
    window.fetch = function (url, op) {
      var p = fetchOriginal(url, op);
      try {
        if (op && op.body && typeof op.body === 'string' && String(url).indexOf('polaris.php') > -1) {
          var acao = (JSON.parse(op.body) || {}).acao;
          if (acao && CAPTURAR[acao]) p.then(function (r) { if (r && r.ok) r.clone().json().then(function (d) { dados[acao] = d; agendarAtualizacao(); }).catch(function () { }); }).catch(function () { });
        }
      } catch (e) { }
      return p; // a resposta entregue ao app é a original, intocada
    };
  }
  var emVoo = {};
  function pedir(acao, corpo) {
    if (dados[acao] && !corpo) return Promise.resolve(dados[acao]);
    var chave = 'pp:' + tokHash() + ':' + acao;
    if (!corpo) { try { var c = JSON.parse(sessionStorage.getItem(chave) || 'null'); if (c && Date.now() - c.t < 60000) { dados[acao] = c.d; return Promise.resolve(c.d); } } catch (e) { } }
    if (emVoo[acao] && !corpo) return emVoo[acao];
    var t0 = performance.now();
    var ctrl = typeof AbortController === 'function' ? new AbortController() : null;
    var timer = ctrl ? setTimeout(function () { ctrl.abort(); }, 15000) : null;
    var pr = (fetchOriginal || fetch)(API, { method: 'POST', headers: { 'Content-Type': 'application/json', 'X-Polaris-Token': token() }, body: JSON.stringify(Object.assign({ acao: acao }, corpo || {})), signal: ctrl ? ctrl.signal : undefined })
      .then(function (r) { if (timer) clearTimeout(timer); var ms = Math.round(performance.now() - t0); return r.json().catch(function () { return {}; }).then(function (d) { d = d || {}; d.__http = r.status; d.__ms = ms; return d; }); })
      .then(function (d) { if (!corpo) { dados[acao] = d; try { sessionStorage.setItem(chave, JSON.stringify({ t: Date.now(), d: d })); } catch (e) { } } delete emVoo[acao]; return d; })
      .catch(function () { if (timer) clearTimeout(timer); delete emVoo[acao]; return { __erro: true }; });
    if (!corpo) emVoo[acao] = pr;
    return pr;
  }
  function souAdmin() { var u = dados.usuarios; return !!(u && (u.admin || u.master)); }
  function souMaster() { var u = dados.usuarios; return !!(u && u.master); }
  function pi() { return dados.protecao_infantil_ver || null; }
  function souCrianca() { var p = pi(); return !!(p && p.sou_crianca); }
  function bloqueadoPI(chave) { var p = pi(); return !!(p && p.sou_crianca && chave && (p.bloqueados || []).indexOf(chave) > -1); }

  /* ---------- 2) módulos reais, lidos do menu do app ---------- */
  function gaveta() { return doc.querySelector('[role="dialog"][aria-label="Menu"]') || doc.querySelector('[aria-label="Menu"]'); }
  function botoesGrupo() {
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
  function modulos() {
    var lista = botoesGrupo().map(function (m) {
      var chave = MODULO_PI[m.slug] || null;
      return { nome: m.nome, desc: m.desc, slug: m.slug, cor: COR[m.slug] || '#8ab4ff', arte: !!ARTE[m.slug], chave: chave, travado: bloqueadoPI(chave), tipo: 'grupo' };
    });
    var p = pi();
    if (p && p.sou_crianca && p.modo !== 'visivel') lista = lista.filter(function (m) { return !m.travado; }); // 'restrito': a criança só vê o que é dela
    if (lista.some(function (m) { return m.slug === 'negocio'; })) // admin: Security abre a Central de Monitoramento que já existe (Negócio)
      lista.push({ nome: 'Polaris Security', desc: 'Central de Monitoramento — câmeras, NVR, rede e sistema de alarme', slug: 'polaris-security', cor: COR['polaris-security'], arte: false, tipo: 'item', grupo: 'Negócio', item: 'Central de Monitoramento', icone: 'escudo' });
    if (souMaster()) lista.push({ nome: 'Central Master', desc: '18 áreas de comando: diagnóstico, saldos de API, kill switch, agentes, auditoria', slug: 'central-master', cor: COR['central-master'], arte: false, tipo: 'url', url: (window.location.pathname || 'index.html') + '?master=1', icone: 'coroa' });
    return lista;
  }
  function esperar(ms) { return new Promise(function (r) { setTimeout(r, ms); }); }
  function abrirMenuApp() { var b = doc.querySelector('[aria-label="Abrir menu"]'); if (b) b.click(); return !!b; }
  function clicarItem(nomeItem) { // a folha do grupo é desenhada fora da gaveta: procura no documento (fora do portal)
    var alvo = null;
    [].some.call(doc.querySelectorAll('#root div, body > div:not(.pp-raiz) div'), function (d) {
      if (d.children.length > 2 || !d.firstChild || d.firstChild.nodeType !== 3) return false;
      if ((d.firstChild.textContent || '').trim() === nomeItem) { var pai = d.parentElement; var b = pai && pai.querySelector('button'); if (b) { alvo = b; return true; } }
      return false;
    });
    if (alvo) { alvo.click(); return true; } return false;
  }
  var DIRETO_NO_APP = { 'Polaris Mart': 'mart', 'Polaris Bank': 'bank', 'Polaris Community': 'comunidade', 'Polaris Play': 'play' };
  function abrirModulo(m) {
    if (!m) return;
    if (m.travado) { aviso('Este módulo não está disponível para contas de criança.'); return; }
    if (m.tipo === 'url') { location.href = m.url; return; }
    // Módulos que já têm tela própria no app abrem direto nela (25/11/2026; o Mart já abria assim desde f7f3f9d).
    // Antes abriam a tela genérica do portal, que mostrava uma segunda versão (antiga) do Bank e da Community.
    var direto = m.tipo !== 'item' && DIRETO_NO_APP[m.nome];
    if (direto && typeof window.abrirGrupoNoPainel === 'function') {
      aberto = false;
      if (rz) { rz.hidden = true; rz.classList.remove('pp-aberto'); }
      doc.documentElement.classList.remove('pp-portal-aberto');
      doc.body.classList.remove('pp-portal-aberto');
      var root = doc.getElementById('root'); if (root) root.removeAttribute('inert');
      if (aba) aba.hidden = false;
      try { fechar(true); } catch (e) {}
      window.abrirGrupoNoPainel(direto);
      return;
    }
    var telaAlvo = (m.tipo === 'item' && window.PolarisTelas && window.PolarisTelas.tem(m.nome)) ? m.nome : (m.tipo === 'item' ? m.grupo : m.nome);
    // Telas novas do portal: se o cartão já tem a sua tela, abre a tela nova (polaris-telas.js).
    if (window.PolarisTelas && window.PolarisTelas.tem(telaAlvo)) { window.PolarisTelas.abrir(telaAlvo, m.tipo === 'item' ? m.item : null); return; }
    var grupo = m.tipo === 'item' ? m.grupo : m.nome;
    var b = null; botoesGrupo().some(function (x) { if (x.nome === grupo) { b = x.botao; return true; } return false; });
    if (!b) { aviso('Este módulo não está disponível agora.'); return; }
    fechar(true);
    abrirMenuApp();
    esperar(260).then(function () {
      b.click(); if (m.tipo !== 'item') return;
      var n = 0; (function tenta() { if (clicarItem(m.item)) return; if (++n < 12) setTimeout(tenta, 200); else aviso('Abri ' + grupo + '. Toque em “' + m.item + '”.'); })();
    });
  }

  /* ---------- 3) proteção infantil no MENU do app (a vitrine da regra que o servidor aplica) ---------- */
  function aplicarPIMenu() {
    var p = pi(); if (!p || !p.sou_crianca) return;
    var restrito = p.modo !== 'visivel';
    botoesGrupo().forEach(function (m) {
      var chave = MODULO_PI[m.slug]; if (!chave) return;
      var trava = bloqueadoPI(chave);
      m.botao.classList.toggle('pp-pi-oculto', trava && restrito);
      m.botao.classList.toggle('pp-pi-travado', trava && !restrito);
      if (trava) m.botao.setAttribute('data-pp-pi', chave); else m.botao.removeAttribute('data-pp-pi');
    });
    var g = gaveta(); if (!g) return;
    [].forEach.call(g.querySelectorAll('div'), function (d) {
      if (!d.firstChild || d.firstChild.nodeType !== 3) return;
      var chave = ITEM_PI[(d.firstChild.textContent || '').trim()]; if (!chave || !bloqueadoPI(chave)) return;
      var linha = d.parentElement && d.parentElement.parentElement; var b = d.parentElement && d.parentElement.querySelector('button'); if (!linha || !b) return;
      linha.classList.toggle('pp-pi-oculto', restrito); linha.classList.toggle('pp-pi-travado', !restrito); b.setAttribute('data-pp-pi', chave);
    });
  }
  doc.addEventListener('click', function (e) {
    var b = e.target && e.target.closest && e.target.closest('[data-pp-pi]');
    if (!b || !souCrianca()) return;
    e.preventDefault(); e.stopPropagation(); aviso('Este módulo não está disponível para contas de criança.');
  }, true);

  /* ---------- 4) Terra 3D (WebGL próprio, sem biblioteca) ---------- */
  function Terra(canvas, ao) {
    var gl = canvas.getContext('webgl', { alpha: true, antialias: true, premultipliedAlpha: true, powerPreference: 'low-power' });
    if (!gl) return null;
    var vs = 'attribute vec3 p;attribute vec2 uv;uniform float rot,tilt,aspect;varying vec2 vUv;varying vec3 vN;void main(){float c=cos(rot),s=sin(rot);vec3 q=vec3(c*p.x+s*p.z,p.y,-s*p.x+c*p.z);float ct=cos(tilt),st=sin(tilt);q=vec3(q.x,ct*q.y-st*q.z,st*q.y+ct*q.z);vN=q;vUv=uv;gl_Position=vec4(q.x*0.92/max(aspect,1.0),q.y*0.92*min(aspect,1.0),-q.z*0.5,1.0);}';
    var fs = 'precision mediump float;uniform sampler2D noite,agua;uniform float t;varying vec2 vUv;varying vec3 vN;void main(){vec3 n=normalize(vN);vec3 base=texture2D(noite,vUv).rgb;float w=texture2D(agua,vUv).r;' +
      'float luz=pow(max(dot(n,normalize(vec3(-0.55,0.35,0.75))),0.0),1.0);vec3 cidade=base*vec3(1.35,1.12,0.85)*1.6;vec3 oceano=mix(vec3(0.01,0.03,0.08),vec3(0.02,0.07,0.16),luz)*w;' +
      'vec3 terra=mix(vec3(0.015,0.03,0.05),vec3(0.03,0.06,0.09),luz)*(1.0-w);float fres=pow(1.0-max(n.z,0.0),2.6);vec3 atm=vec3(0.28,0.62,1.0)*fres*1.15;' +
      'float spec=pow(max(dot(reflect(-normalize(vec3(-0.55,0.35,0.75)),n),vec3(0,0,1)),0.0),24.0)*w*0.35;vec3 cor=cidade+oceano+terra+atm+spec;gl_FragColor=vec4(cor,1.0);}';
    function sh(tipo, src) { var s = gl.createShader(tipo); gl.shaderSource(s, src); gl.compileShader(s); if (!gl.getShaderParameter(s, gl.COMPILE_STATUS)) throw new Error(gl.getShaderInfoLog(s)); return s; }
    var pg = gl.createProgram();
    try { gl.attachShader(pg, sh(gl.VERTEX_SHADER, vs)); gl.attachShader(pg, sh(gl.FRAGMENT_SHADER, fs)); gl.linkProgram(pg); if (!gl.getProgramParameter(pg, gl.LINK_STATUS)) return null; } catch (e) { return null; }
    gl.useProgram(pg);
    var LA = 48, LO = 96, pos = [], uv = [], idx = [];
    for (var i = 0; i <= LA; i++) { var th = i * Math.PI / LA, st = Math.sin(th), ct = Math.cos(th); for (var j = 0; j <= LO; j++) { var ph = j * 2 * Math.PI / LO; pos.push(-Math.cos(ph) * st, ct, Math.sin(ph) * st); uv.push(j / LO, i / LA); } }
    for (i = 0; i < LA; i++) for (j = 0; j < LO; j++) { var a = i * (LO + 1) + j, b2 = a + LO + 1; idx.push(a, b2, a + 1, b2, b2 + 1, a + 1); }
    function buf(dadosB, alvo, tipo) { var b = gl.createBuffer(); gl.bindBuffer(alvo, b); gl.bufferData(alvo, new tipo(dadosB), gl.STATIC_DRAW); return b; }
    var bp = buf(pos, gl.ARRAY_BUFFER, Float32Array), bu = buf(uv, gl.ARRAY_BUFFER, Float32Array); buf(idx, gl.ELEMENT_ARRAY_BUFFER, Uint16Array);
    var lp = gl.getAttribLocation(pg, 'p'), lu = gl.getAttribLocation(pg, 'uv');
    gl.bindBuffer(gl.ARRAY_BUFFER, bp); gl.enableVertexAttribArray(lp); gl.vertexAttribPointer(lp, 3, gl.FLOAT, false, 0, 0);
    gl.bindBuffer(gl.ARRAY_BUFFER, bu); gl.enableVertexAttribArray(lu); gl.vertexAttribPointer(lu, 2, gl.FLOAT, false, 0, 0);
    var uRot = gl.getUniformLocation(pg, 'rot'), uTilt = gl.getUniformLocation(pg, 'tilt'), uAsp = gl.getUniformLocation(pg, 'aspect'), uT = gl.getUniformLocation(pg, 't');
    gl.enable(gl.DEPTH_TEST); gl.depthFunc(gl.LEQUAL);
    var prontas = 0;
    function tex(unidade, url, nomeU) {
      var tx = gl.createTexture(); gl.activeTexture(gl.TEXTURE0 + unidade); gl.bindTexture(gl.TEXTURE_2D, tx);
      gl.texImage2D(gl.TEXTURE_2D, 0, gl.RGBA, 1, 1, 0, gl.RGBA, gl.UNSIGNED_BYTE, new Uint8Array([4, 8, 16, 255]));
      gl.uniform1i(gl.getUniformLocation(pg, nomeU), unidade);
      var im = new Image(); im.onload = function () { gl.activeTexture(gl.TEXTURE0 + unidade); gl.bindTexture(gl.TEXTURE_2D, tx); gl.texImage2D(gl.TEXTURE_2D, 0, gl.RGBA, gl.RGBA, gl.UNSIGNED_BYTE, im);
        gl.texParameteri(gl.TEXTURE_2D, gl.TEXTURE_MIN_FILTER, gl.LINEAR); gl.texParameteri(gl.TEXTURE_2D, gl.TEXTURE_MAG_FILTER, gl.LINEAR); gl.texParameteri(gl.TEXTURE_2D, gl.TEXTURE_WRAP_S, gl.CLAMP_TO_EDGE); gl.texParameteri(gl.TEXTURE_2D, gl.TEXTURE_WRAP_T, gl.CLAMP_TO_EDGE);
        prontas++; if (prontas === 2 && ao) ao(); desenhar(); };
      im.src = url;
    }
    var grande = Math.min(window.innerWidth, window.innerHeight) > 700 && (navigator.hardwareConcurrency || 4) > 4;
    tex(0, BASE + (grande ? 'terra-noite-2048.webp' : 'terra-noite-1024.webp') + VER, 'noite'); tex(1, BASE + 'terra-agua-1024.webp' + VER, 'agua');
    var rot = 1.9, tilt = 0.36, alvoRot = null, ultimo = 0, vivo = true;
    function tamanho() { var r = canvas.getBoundingClientRect(), d = Math.min(window.devicePixelRatio || 1, 2); var w = Math.max(1, Math.round(r.width * d)), h = Math.max(1, Math.round(r.height * d)); if (canvas.width !== w || canvas.height !== h) { canvas.width = w; canvas.height = h; } gl.viewport(0, 0, w, h); return w / h; }
    function desenhar() { var as = tamanho(); gl.clearColor(0, 0, 0, 0); gl.clear(gl.COLOR_BUFFER_BIT | gl.DEPTH_BUFFER_BIT); gl.uniform1f(uRot, rot); gl.uniform1f(uTilt, tilt); gl.uniform1f(uAsp, as); gl.uniform1f(uT, performance.now() / 1000); gl.drawElements(gl.TRIANGLES, idx.length, gl.UNSIGNED_SHORT, 0); }
    return {
      quadro: function (t, mover) { if (!vivo) return; var dt = ultimo ? Math.min(0.05, (t - ultimo) / 1000) : 0; ultimo = t; if (mover) rot += dt * 0.055; if (alvoRot != null) { rot += (alvoRot - rot) * Math.min(1, dt * 4); } desenhar(); },
      empurrar: function (dr) { rot += dr; },
      desenhar: desenhar,
      parar: function () { vivo = false; var e = gl.getExtension('WEBGL_lose_context'); if (e) e.loseContext(); }
    };
  }

  /* ---------- 5) céu (partículas) em canvas 2D ---------- */
  function Ceu(canvas) {
    var c = canvas.getContext('2d'), est = [], W = 0, H = 0;
    function gerar() { var r = canvas.getBoundingClientRect(), d = Math.min(window.devicePixelRatio || 1, 2); W = canvas.width = Math.round(r.width * d); H = canvas.height = Math.round(r.height * d); est = []; var n = Math.round(W * H / 5200); for (var i = 0; i < n; i++) { var z = Math.random() * 0.8 + 0.2; est.push({ x: Math.random() * W, y: Math.random() * H, r: Math.random() * 1.3 * d + 0.2, a: Math.random() * 0.7 + 0.15, f: Math.random() * 6.28, z: z, v: (4 + 14 * z) * d }); } }
    gerar();
    return { gerar: gerar, quadro: function (t, px, py) { c.clearRect(0, 0, W, H); for (var i = 0; i < est.length; i++) { var s = est[i], a = s.a * (0.65 + 0.35 * Math.sin(t / 900 + s.f)); c.globalAlpha = a; c.fillStyle = s.z > 0.85 ? '#cfe6ff' : '#ffffff'; c.beginPath(); c.arc((s.x + px * s.z * 14 + W) % W, ((s.y + t * s.v / 1000 + py * s.z * 10) % H + H) % H, s.r, 0, 6.283); c.fill(); } c.globalAlpha = 1; } };
  }

  /* ---------- 6) interface ---------- */
  var rz, ceuCv, terraCv, terra = null, ceu = null, anel, focoNome, focoDesc, focoInd, btnAbrirFoco, trilho, listaTrilho, painel, rodape, sino, perfilEl, avisoEl, vozEl, emBreveEl, piEl;
  var mods = [], cartoes = [], pos = 0, alvo = 0, vel = 0, aberto = false, rodando = false, modo = 'completo', focoAntes = null, arrasta = false, x0 = 0, pos0 = 0, mexeu = false, ptr = null, px = 0, py = 0, assinatura = '';
  var SVG = {
    estrela: '<svg viewBox="0 0 64 64" aria-hidden="true"><defs><linearGradient id="ppg" x1="0" y1="0" x2="1" y2="1"><stop offset="0" stop-color="#fff"/><stop offset=".45" stop-color="#a9c8ff"/><stop offset="1" stop-color="#5b7cff"/></linearGradient></defs><path d="M32 2 37 27 62 32 37 37 32 62 27 37 2 32 27 27Z" fill="url(#ppg)"/><path d="M32 14 34.5 29.5 50 32 34.5 34.5 32 50 29.5 34.5 14 32 29.5 29.5Z" fill="#fff" opacity=".85"/></svg>',
    ouro: '<svg viewBox="0 0 64 64" aria-hidden="true"><defs><linearGradient id="ppo" x1="0" y1="0" x2="1" y2="1"><stop offset="0" stop-color="#fff3c4"/><stop offset=".5" stop-color="#F5B83D"/><stop offset="1" stop-color="#a8701a"/></linearGradient></defs><path d="M32 4 36.5 27.5 60 32 36.5 36.5 32 60 27.5 36.5 4 32 27.5 27.5Z" fill="url(#ppo)"/></svg>',
    sino: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M6 8a6 6 0 1 1 12 0c0 7 3 9 3 9H3s3-2 3-9"/><path d="M10.3 21a1.94 1.94 0 0 0 3.4 0"/></svg>',
    chat: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"/></svg>',
    menu: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" aria-hidden="true"><path d="M4 6h16M4 12h16M4 18h16"/></svg>',
    trilho: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="3" y="4" width="18" height="16" rx="2"/><path d="M9 4v16"/></svg>',
    esq: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m15 5-7 7 7 7"/></svg>',
    dir: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m9 5 7 7-7 7"/></svg>',
    cadeado: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="4" y="11" width="16" height="10" rx="2"/><path d="M8 11V7a4 4 0 0 1 8 0v4"/></svg>',
    escudo: '<svg viewBox="0 0 64 64" fill="none" stroke="currentColor" stroke-width="3.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M32 6 52 14v16c0 13-8.5 22.5-20 28C20.5 52.5 12 43 12 30V14Z"/><circle cx="32" cy="29" r="7"/><path d="M32 22v-4M32 40v-4M25 29h-4M43 29h-4"/></svg>',
    coroa: '<svg viewBox="0 0 64 64" fill="none" stroke="currentColor" stroke-width="3.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M10 46 6 18l16 12 10-18 10 18 16-12-4 28Z"/><path d="M12 54h40"/></svg>',
    olho: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7S2 12 2 12Z"/><circle cx="12" cy="12" r="3"/></svg>'
  };

  function construir() {
    rz = el('div', 'pp-raiz', { role: 'dialog', 'aria-modal': 'true', 'aria-label': 'Portal Stars Polaris' }); rz.hidden = true;
    var fundo = el('div', 'pp-fundo', { 'aria-hidden': 'true' }); ceuCv = el('canvas', 'pp-ceu'); fundo.appendChild(el('div', 'pp-nebulosa')); fundo.appendChild(ceuCv); rz.appendChild(fundo);

    // cabeçalho: marca, busca, sino, perfil, Macedo Stars
    var cab = el('header', 'pp-cabeca');
    var marca = el('div', 'pp-marca'); var ic = el('span', 'pp-marca-ic'); ic.innerHTML = SVG.estrela; var txt = el('div', 'pp-marca-txt');
    txt.appendChild(el('span', 'pp-cromo', null, 'STARS POLARIS')); txt.appendChild(el('span', 'pp-sub', null, 'Seu ecossistema completo'));
    marca.appendChild(ic); marca.appendChild(txt); cab.appendChild(marca);
    var acoes = el('div', 'pp-cab-acoes');
    var busca = el('button', 'pp-busca', { type: 'button', 'aria-label': 'Buscar no app (Ctrl K)' }); busca.innerHTML = '<span>Buscar módulos, telas e guias</span><kbd>Ctrl K</kbd>';
    busca.addEventListener('click', function () { fechar(true); abrirMenuApp(); esperar(250).then(function () { var g = gaveta(); var b = g && [].filter.call(g.querySelectorAll('button'), function (x) { return /Buscar/.test(x.textContent || ''); })[0]; if (b) b.click(); }); });
    sino = el('button', 'pp-sino', { type: 'button', 'aria-label': 'Notificações' }); sino.innerHTML = SVG.sino + '<b class="pp-contagem" hidden></b>';
    sino.addEventListener('click', function () { var p = doc.querySelector('.pp-bloco-notif'); if (p) { p.scrollIntoView({ behavior: reduzido() ? 'auto' : 'smooth', block: 'center' }); p.classList.add('pp-pisca'); setTimeout(function () { p.classList.remove('pp-pisca'); }, 1200); } });
    perfilEl = el('div', 'pp-perfil');
    var ms = el('div', 'pp-macedo', { title: 'Macedo Stars' }); var mi = el('span', 'pp-macedo-ic'); mi.innerHTML = SVG.ouro; var mt = el('span', 'pp-macedo-txt'); mt.innerHTML = '<b>MACEDO STARS</b><small>Inovação · Tecnologia · Conexões</small>'; ms.appendChild(mi); ms.appendChild(mt);
    acoes.appendChild(busca); acoes.appendChild(sino); acoes.appendChild(perfilEl); acoes.appendChild(ms); cab.appendChild(acoes); rz.appendChild(cab);

    // trilho lateral retrátil (PC) / barra inferior (celular)
    trilho = el('nav', 'pp-trilho', { 'aria-label': 'Módulos' });
    var tTopo = el('button', 'pp-trilho-alterna', { type: 'button', 'aria-label': 'Mostrar nomes dos módulos', 'aria-expanded': 'false' }); tTopo.innerHTML = SVG.trilho + '<span>Módulos</span>';
    tTopo.addEventListener('click', function () { var ab = !trilho.classList.contains('pp-aberto'); trilho.classList.toggle('pp-aberto', ab); tTopo.setAttribute('aria-expanded', String(ab)); lsUser(CHAVE_TRILHO, ab ? '1' : '0'); });
    if (lsUser(CHAVE_TRILHO) === '1') { trilho.classList.add('pp-aberto'); tTopo.setAttribute('aria-expanded', 'true'); }
    listaTrilho = el('ul', 'pp-trilho-lista');
    var tBase = el('div', 'pp-trilho-base');
    var bChat = el('button', 'pp-tb', { type: 'button' }); bChat.innerHTML = SVG.chat + '<span>Falar com o Polaris</span>'; bChat.addEventListener('click', function () { fechar(); });
    var bMenu = el('button', 'pp-tb', { type: 'button' }); bMenu.innerHTML = SVG.menu + '<span>Menu completo</span>'; bMenu.addEventListener('click', function () { fechar(true); abrirMenuApp(); });
    var lDir = el('label', 'pp-direto'); var cDir = el('input', null, { type: 'checkbox', id: 'pp-direto-chat' }); cDir.checked = lsUser(CHAVE_DIRETO) === '1';
    cDir.addEventListener('change', function () { lsUser(CHAVE_DIRETO, cDir.checked ? '1' : null); aviso(cDir.checked ? 'Pronto: da próxima vez o app abre direto no chat. O portal continua na aba “Portal”.' : 'Pronto: o portal volta a ser a primeira tela.'); });
    lDir.appendChild(cDir); lDir.appendChild(el('span', null, null, 'Abrir direto no chat'));
    tBase.appendChild(bChat); tBase.appendChild(bMenu); tBase.appendChild(lDir);
    trilho.appendChild(tTopo); trilho.appendChild(listaTrilho); trilho.appendChild(tBase); rz.appendChild(trilho);

    // palco: Terra, órbitas e anel de cartões
    var palco = el('main', 'pp-palco');
    var cena = el('div', 'pp-cena', { tabindex: '0', role: 'group', 'aria-roledescription': 'carrossel', 'aria-label': 'Módulos em órbita. Setas para girar, Enter para abrir.' });
    var orbitas = el('div', 'pp-orbitas', { 'aria-hidden': 'true' }); orbitas.innerHTML = '<svg viewBox="0 0 1000 1000" preserveAspectRatio="none"><ellipse class="pp-o1" cx="500" cy="500" rx="470" ry="120"/><ellipse class="pp-o2" cx="500" cy="500" rx="400" ry="170" transform="rotate(-14 500 500)"/><ellipse class="pp-o3" cx="500" cy="500" rx="440" ry="88" transform="rotate(9 500 500)"/></svg>';
    var globo = el('div', 'pp-globo', { 'aria-hidden': 'true' }); terraCv = el('canvas', 'pp-terra'); var leve = el('div', 'pp-terra-leve'); leve.style.backgroundImage = 'url("' + BASE + 'terra-noite-1024.webp' + VER + '")';
    globo.appendChild(el('div', 'pp-halo')); globo.appendChild(leve); globo.appendChild(terraCv); globo.appendChild(el('div', 'pp-anel-luz'));
    anel = el('div', 'pp-anel');
    cena.appendChild(orbitas); cena.appendChild(globo); cena.appendChild(anel);
    var foco = el('section', 'pp-foco', { 'aria-live': 'polite' });
    focoNome = el('h2', 'pp-foco-nome'); focoDesc = el('p', 'pp-foco-desc'); focoInd = el('p', 'pp-foco-ind');
    var fAc = el('div', 'pp-foco-acoes');
    var bAnt = el('button', 'pp-seta', { type: 'button', 'aria-label': 'Módulo anterior' }); bAnt.innerHTML = SVG.esq;
    btnAbrirFoco = el('button', 'pp-abrir', { type: 'button' }, 'Abrir');
    var bProx = el('button', 'pp-seta', { type: 'button', 'aria-label': 'Próximo módulo' }); bProx.innerHTML = SVG.dir;
    bAnt.addEventListener('click', function () { ir(alvo - 1); }); bProx.addEventListener('click', function () { ir(alvo + 1); }); btnAbrirFoco.addEventListener('click', function () { abrirModulo(mods[modIdx(alvo)]); });
    fAc.appendChild(bAnt); fAc.appendChild(btnAbrirFoco); fAc.appendChild(bProx);
    var falar = el('button', 'pp-falar', { type: 'button' }); falar.innerHTML = SVG.chat + '<span>Falar com o Polaris</span>'; falar.addEventListener('click', function () { fechar(); });
    foco.appendChild(focoNome); foco.appendChild(focoDesc); foco.appendChild(focoInd); foco.appendChild(fAc); foco.appendChild(falar);
    palco.appendChild(cena); palco.appendChild(foco);
    emBreveEl = el('section', 'pp-embreve', { 'aria-label': 'Próximos módulos do ecossistema' });
    palco.appendChild(emBreveEl);
    rz.appendChild(palco);

    // painel "Seu ecossistema agora"
    painel = el('aside', 'pp-painel', { 'aria-label': 'Seu ecossistema agora' }); rz.appendChild(painel);
    // rodapé de indicadores reais
    rodape = el('footer', 'pp-rodape', { 'aria-label': 'Estado do sistema' }); rz.appendChild(rodape);
    // barra inferior do celular
    var barra = el('nav', 'pp-barra', { 'aria-label': 'Atalhos' });
    [['Portal', SVG.estrela, function () { cena.focus({ preventScroll: true }); rz.querySelector('.pp-palco').scrollIntoView({ block: 'start' }); }], ['Polaris', SVG.chat, function () { fechar(); }], ['Menu', SVG.menu, function () { fechar(true); abrirMenuApp(); }], ['Avisos', SVG.sino, function () { sino.click(); }]]
      .forEach(function (x) { var b = el('button', 'pp-barra-b', { type: 'button' }); b.innerHTML = x[1] + '<span>' + x[0] + '</span>'; b.addEventListener('click', x[2]); barra.appendChild(b); });
    rz.appendChild(barra);
    avisoEl = el('div', 'pp-aviso', { role: 'status' }); rz.appendChild(avisoEl);
    vozEl = el('div', 'pp-voz', { 'aria-live': 'polite' }); rz.appendChild(vozEl);
    doc.body.appendChild(rz);

    cena.addEventListener('pointerdown', function (e) { if (e.button !== 0) return; arrasta = true; mexeu = false; ptr = e.pointerId; x0 = e.clientX; pos0 = pos; vel = 0; });
    cena.addEventListener('pointermove', function (e) {
      var r = cena.getBoundingClientRect(); px = (e.clientX - r.left) / r.width - 0.5; py = (e.clientY - r.top) / r.height - 0.5;
      if (!arrasta || e.pointerId !== ptr) { iniciarLoop(); return; }
      var dx = e.clientX - x0; if (Math.abs(dx) > 6 && !mexeu) { mexeu = true; try { cena.setPointerCapture(ptr); } catch (x) { } }
      if (mexeu) { pos = pos0 - dx / Math.max(160, r.width * 0.28); alvo = pos; if (terra) terra.empurrar(-(e.movementX || 0) * 0.004); iniciarLoop(); }
    });
    function solta(e) { if (!arrasta) return; arrasta = false; if (mexeu) { alvo = Math.round(pos); iniciarLoop(); } }
    cena.addEventListener('pointerup', solta); cena.addEventListener('pointercancel', solta);
    cena.addEventListener('wheel', function (e) { if (Math.abs(e.deltaX) + Math.abs(e.deltaY) < 4) return; e.preventDefault(); var d = Math.abs(e.deltaX) > Math.abs(e.deltaY) ? e.deltaX : e.deltaY; ir(alvo + (d > 0 ? 1 : -1)); }, { passive: false });
    cena.addEventListener('keydown', function (e) {
      if (e.key === 'ArrowRight' || e.key === 'ArrowDown') { e.preventDefault(); ir(alvo + 1); }
      else if (e.key === 'ArrowLeft' || e.key === 'ArrowUp') { e.preventDefault(); ir(alvo - 1); }
      else if (e.key === 'Home') { e.preventDefault(); ir(0); } else if (e.key === 'End') { e.preventDefault(); ir(mods.length - 1); }
      else if (e.key === 'Enter' || e.key === ' ') { e.preventDefault(); abrirModulo(mods[modIdx(alvo)]); }
    });
    rz.addEventListener('keydown', function (e) { if (e.key === 'Escape') { e.preventDefault(); fechar(); } });
    window.addEventListener('resize', function () { if (aberto) { if (ceu) ceu.gerar(); desenharAnel(); } });
  }

  function modIdx(i) { var n = mods.length; return n ? ((Math.round(i) % n) + n) % n : 0; }

  function montarModulos() {
    var novos = modulos(); var ass = novos.map(function (m) { return m.nome + (m.travado ? '!' : ''); }).join('|');
    if (ass === assinatura) { mods = novos; atualizarIndicadoresCartoes(); return; }
    var antes = mods[modIdx(alvo)] && mods[modIdx(alvo)].nome; assinatura = ass; mods = novos;
    anel.textContent = ''; listaTrilho.textContent = ''; cartoes = [];
    mods.forEach(function (m, i) {
      var c = el('button', 'pp-cartao' + (m.travado ? ' pp-travado' : ''), { type: 'button', tabindex: '-1', 'aria-label': m.nome + (m.travado ? ' (bloqueado para conta de criança)' : '') });
      c.style.setProperty('--cor', rgb(m.cor));
      var vid = el('span', 'pp-vidro'); var art = el('span', 'pp-arte');
      if (m.arte) { var im = el('img', null, { alt: '', loading: 'lazy', decoding: 'async', draggable: 'false', src: BASE + m.slug + '.webp' + VER }); im.onerror = function () { im.remove(); art.classList.add('pp-sem-arte'); }; art.appendChild(im); }
      else { art.classList.add('pp-icone'); art.innerHTML = SVG[m.icone] || SVG.estrela; }
      var nm = el('span', 'pp-c-nome', null, m.nome); var ind = el('span', 'pp-c-ind');
      vid.appendChild(art); vid.appendChild(nm); vid.appendChild(ind); vid.appendChild(el('i', 'pp-brilho'));
      if (m.travado) { var t = el('span', 'pp-c-trava'); t.innerHTML = SVG.cadeado; vid.appendChild(t); }
      c.appendChild(vid); anel.appendChild(c);
      c.addEventListener('click', function () { if (mexeu) return; if (modIdx(alvo) === i) abrirModulo(m); else irPara(i); });
      cartoes.push({ el: c, ind: ind, m: m });
      var li = el('li'); var b = el('button', 'pp-t-item' + (m.travado ? ' pp-travado' : ''), { type: 'button', title: m.nome }); b.style.setProperty('--cor', rgb(m.cor));
      var mini = el('span', 'pp-t-mini'); if (m.arte) mini.style.backgroundImage = 'url("' + BASE + m.slug + '.webp' + VER + '")'; else mini.innerHTML = SVG[m.icone] || '';
      b.appendChild(mini); b.appendChild(el('span', 'pp-t-nome', null, m.nome)); if (m.travado) { var tt = el('span', 'pp-t-trava'); tt.innerHTML = SVG.cadeado; b.appendChild(tt); }
      b.addEventListener('click', function () { abrirModulo(m); }); li.appendChild(b); listaTrilho.appendChild(li);
    });
    var k = antes ? mods.map(function (m) { return m.nome; }).indexOf(antes) : -1;
    if (k > -1) { pos = alvo = k; } else { pos = alvo = 0; }
    desenharAnel(); atualizarFoco(); atualizarIndicadoresCartoes();
  }

  function irPara(i) { var n = mods.length, a = modIdx(alvo), d = i - a; if (d > n / 2) d -= n; if (d < -n / 2) d += n; ir(alvo + d); }
  function ir(i) { alvo = Math.round(i); if (reduzido()) { pos = alvo; desenharAnel(); atualizarFoco(); } else iniciarLoop(); }

  function desenharAnel() {
    var n = cartoes.length; if (!n) return;
    var r = anel.getBoundingClientRect(), W = r.width || 800, celular = W < 640;
    var gb = rz.querySelector('.pp-globo'), gR = gb ? gb.getBoundingClientRect().height / 2 : 160; // raio do globo na tela
    var cw = cartoes[0].el.offsetWidth || 128, Rx = celular ? Math.max(gR * 1.5, W * 0.62) : Math.max(gR * 1.5, W * 0.5 - cw * 0.55), Rz = 1, Ry = gR * (celular ? 1.0 : 1.02), passo = Math.max(2 * Math.PI / n, celular ? 0.6 : 0.4); // passo mínimo: os cartões não se amontoam; os de trás somem
    if (celular) { var sinMax = 0; for (var k = 1; k <= n / 2; k++) sinMax = Math.max(sinMax, Math.abs(Math.sin(k * passo))); if (sinMax > 0) Rx = Math.min(Rx, (W / 2 - cw * 0.6) / sinMax); } // no celular a órbita cabe na tela: nenhum cartão passa da borda
    for (var i = 0; i < n; i++) {
      var c = cartoes[i]; var d = i - pos; d = ((d % n) + n) % n; if (d > n / 2) d -= n;
      var th = d * passo, x = Math.sin(th) * Rx, z = Math.cos(th), y = z * Ry; // frente da órbita passa por baixo da Terra; o fundo, por cima e atrás
      var prof = (z + 1) / 2, esc = 0.42 + 0.68 * prof * prof, op = Math.abs(th) > Math.PI * 0.92 ? 0 : Math.max(0.06, Math.min(1, prof * 1.6 - 0.35)), atras = z < 0.15;
      c.el.style.transform = 'translate(-50%,-50%) perspective(1000px) translate3d(' + x.toFixed(1) + 'px,' + y.toFixed(1) + 'px,0) scale(' + esc.toFixed(3) + ') rotateY(' + (-Math.sin(th) * 22).toFixed(2) + 'deg)';
      c.el.style.opacity = op.toFixed(3); c.el.style.visibility = op < 0.02 ? 'hidden' : ''; c.el.style.zIndex = String(Math.round(prof * 100) + (atras ? 0 : 200));
      c.el.style.filter = prof < 0.55 ? 'blur(' + ((0.55 - prof) * 3).toFixed(2) + 'px) saturate(.7)' : '';
      var naFrente = Math.abs(d) < 0.5; c.el.classList.toggle('pp-frente', naFrente); c.el.setAttribute('aria-hidden', naFrente ? 'false' : 'true');
    }
    if (terra && !reduzido()) { /* a Terra acompanha o giro do anel */ }
  }

  function atualizarFoco() {
    var m = mods[modIdx(alvo)]; if (!m) return;
    focoNome.textContent = m.nome; focoDesc.textContent = m.desc; focoNome.style.setProperty('--cor', rgb(m.cor));
    var c = cartoes[modIdx(alvo)]; focoInd.textContent = c && c.ind.textContent ? c.ind.textContent : '';
    btnAbrirFoco.textContent = m.travado ? 'Bloqueado para criança' : 'Abrir ' + m.nome; btnAbrirFoco.disabled = !!m.travado;
    vozEl.textContent = m.nome + ', ' + (modIdx(alvo) + 1) + ' de ' + mods.length + '. ' + m.desc;
    rz.style.setProperty('--cor-foco', rgb(m.cor));
  }

  var ultimoQuadro = 0, fpsAmostras = [], fpsMedido = false;
  function iniciarLoop() { if (!rodando && aberto) { rodando = true; requestAnimationFrame(passo); } }
  function passo(t) {
    if (!aberto) { rodando = false; return; }
    var dt = ultimoQuadro ? Math.min(0.05, (t - ultimoQuadro) / 1000) : 0.016; ultimoQuadro = t;
    if (!fpsMedido && modo === 'completo' && dt > 0) { fpsAmostras.push(dt); if (fpsAmostras.length > 90) { fpsMedido = true; var med = fpsAmostras.slice(30).reduce(function (a, b) { return a + b; }, 0) / (fpsAmostras.length - 30); if (med > 1 / 32) definirModo('leve'); } }
    var antes = pos;
    if (!arrasta) { var f = (alvo - pos) * 120 - vel * 20; vel += f * dt; pos += vel * dt; if (Math.abs(alvo - pos) < 0.001 && Math.abs(vel) < 0.001) { pos = alvo; vel = 0; } }
    if (pos !== antes || arrasta) { desenharAnel(); var ai = modIdx(pos); if (ai !== modIdx(antes)) { } }
    if (modIdx(Math.round(pos)) !== ultimoFoco) { ultimoFoco = modIdx(Math.round(pos)); atualizarFoco(); }
    var anima = !reduzido() && modo !== 'reduzido';
    if (terra && modo === 'completo') terra.quadro(t, anima);
    if (ceu && anima) ceu.quadro(t, px, py);
    rz.style.setProperty('--px', px.toFixed(3)); rz.style.setProperty('--py', py.toFixed(3));
    if (anima || pos !== alvo || arrasta) requestAnimationFrame(passo); else rodando = false;
  }
  var ultimoFoco = -1;

  function definirModo(m) {
    modo = m; rz.classList.remove('pp-modo-completo', 'pp-modo-leve', 'pp-modo-reduzido'); rz.classList.add('pp-modo-' + m);
    if (m !== 'completo' && terra) { terra.parar(); terra = null; }
  }
  function escolherModo() {
    var con = navigator.connection || {}, fraco = (navigator.deviceMemory && navigator.deviceMemory <= 2) || (navigator.hardwareConcurrency && navigator.hardwareConcurrency <= 2) || con.saveData;
    if (reduzido()) return 'reduzido'; if (fraco) return 'leve'; return 'completo';
  }

  /* ---------- 7) painel, cartões e rodapé com dados reais ---------- */
  var tAtual = 0; function agendarAtualizacao() { if (!aberto) return; clearTimeout(tAtual); tAtual = setTimeout(atualizarDados, 120); }
  function linha(rotulo, valor, extra) { var d = el('div', 'pp-linha'); d.appendChild(el('span', 'pp-rot', null, rotulo)); var v = el('span', 'pp-val' + (extra ? ' ' + extra : ''), null, valor); d.appendChild(v); return d; }
  function bloco(titulo, cls) { var b = el('section', 'pp-bloco' + (cls ? ' ' + cls : '')); b.appendChild(el('h3', null, null, titulo)); return b; }
  function nivel() {
    var u = dados.usuarios || {}, pl = dados.meu_plano || {};
    if (u.master) return { t: 'Master Admin', c: 'pp-n-master' }; if (u.admin) return { t: 'Admin', c: 'pp-n-admin' };
    if (souCrianca()) return { t: 'Conta de criança', c: 'pp-n-crianca' };
    var p = (pl.plano || u.plano || '').toString(); var nomes = { free: 'Grátis', plus: 'Assinante Plus', pro: 'Assinante Pro', premium: 'Premium' };
    return { t: nomes[p] || (p ? 'Plano ' + p : 'Assinante'), c: 'pp-n-assinante' };
  }
  function atualizarDados() {
    revisarEmBreve();
    if (!rz) return;
    var u = dados.usuarios || {}, n = nivel(), nome = u.meu_nome || '';
    perfilEl.innerHTML = ''; var av = avatarEl('pp-avatar', u.meu_avatar_url, nome || 'Você');
    var pt = el('span', 'pp-perfil-txt'); pt.appendChild(el('b', null, null, nome || 'Você')); pt.appendChild(el('span', 'pp-nivel ' + n.c, null, n.t));
    perfilEl.appendChild(av); perfilEl.appendChild(pt);
    var nt = dados.ver_notificacoes, cont = sino.querySelector('.pp-contagem');
    var nl = nt && typeof nt.nao_lidas === 'number' ? nt.nao_lidas : 0; cont.hidden = !nl; cont.textContent = nl > 99 ? '99+' : String(nl); sino.setAttribute('aria-label', 'Notificações' + (nt ? ': ' + plural(nl, 'não lida', 'não lidas') : ''));

    painel.textContent = ''; painel.appendChild(el('h2', 'pp-painel-tit', null, 'Seu ecossistema agora'));
    var hora = new Date(); var saud = hora.getHours() < 12 ? 'Bom dia' : hora.getHours() < 18 ? 'Boa tarde' : 'Boa noite';
    painel.appendChild(el('p', 'pp-saudacao', null, saud + (nome ? ', ' + nome.split(' ')[0] : '') + '.'));
    var pl = dados.meu_plano;
    var b1 = bloco('Seu uso hoje');
    if (pl && !pl.__erro && pl.__http !== 403) {
      if (pl.limite_diario_usd == null) b1.appendChild(linha('Limite diário', 'sem limite'));
      else { var pc = Math.min(100, Math.round((pl.percentual_usado || 0) * 100)); b1.appendChild(linha('Usado hoje', pc + '% do limite')); var barra = el('div', 'pp-barra-uso', { role: 'progressbar', 'aria-valuemin': '0', 'aria-valuemax': '100', 'aria-valuenow': String(pc), 'aria-label': 'Uso do limite diário' }); var f = el('i'); f.style.width = pc + '%'; barra.appendChild(f); b1.appendChild(barra); }
      if (pl.saldo_extra_brl) b1.appendChild(linha('Saldo extra', fmtBRL(pl.saldo_extra_brl)));
    } else b1.appendChild(el('p', 'pp-sem', null, pl ? 'Sem informação agora.' : 'Carregando…'));
    painel.appendChild(b1);
    var at = dados.meu_resumo_atividade; var b2 = bloco('Sua atividade');
    if (at && !at.__erro && typeof at.total_conversas === 'number') { b2.appendChild(linha('Conversas', String(at.total_conversas))); b2.appendChild(linha('Dias seguidos', String(at.dias_consecutivos || 0))); }
    else b2.appendChild(el('p', 'pp-sem', null, at ? 'Sem informação agora.' : 'Carregando…'));
    painel.appendChild(b2);
    var b3 = bloco('Notificações', 'pp-bloco-notif');
    if (nt && Array.isArray(nt.notificacoes)) { if (!nt.notificacoes.length) b3.appendChild(el('p', 'pp-sem', null, 'Nenhum aviso novo.')); else nt.notificacoes.slice(0, 3).forEach(function (x) { b3.appendChild(el('p', 'pp-notif', null, x.titulo || x.mensagem || x.texto || 'Aviso')); }); }
    else b3.appendChild(el('p', 'pp-sem', null, 'Carregando…'));
    painel.appendChild(b3);
    if (souAdmin()) {
      var on = dados.ver_quem_esta_online, b4 = bloco('Pessoas agora');
      if (on && Array.isArray(on.pessoas)) { var onl = on.pessoas.filter(function (p) { return p.online; }); b4.appendChild(linha('Online agora', String(onl.length), 'pp-destaque')); b4.appendChild(linha('Total de pessoas', String(on.pessoas.length)));
        var fila = el('div', 'pp-rostos'); onl.slice(0, 6).forEach(function (p) { fila.appendChild(avatarEl('pp-avatar pp-mini', p.avatar_url, p.nome || '?', { title: p.nome })); }); b4.appendChild(fila); }
      else b4.appendChild(el('p', 'pp-sem', null, on ? 'Sem informação agora.' : 'Carregando…'));
      painel.appendChild(b4);
    }
    if (souMaster()) {
      var b5 = bloco('Comando do sistema', 'pp-bloco-master');
      var ks = dados.master_kill_switch_status, md = dados.master_modo_status, al = dados.ver_alertas_seguranca;
      b5.appendChild(linha('Botão de emergência', ks && typeof ks.ativo === 'boolean' ? (ks.ativo ? 'LIGADO — app parado' : 'desligado') : 'sem informação', ks && ks.ativo ? 'pp-ruim' : 'pp-bom'));
      b5.appendChild(linha('Modo', md && md.modo ? (md.modo === 'live' ? 'produção' : md.modo) : 'sem informação'));
      b5.appendChild(linha('Alertas de segurança', al && Array.isArray(al.alertas) ? String(al.alertas.length) : 'sem informação', al && al.alertas && al.alertas.length ? 'pp-atencao' : ''));
      painel.appendChild(b5);
    }
    var p = pi();
    if (p && p.pode_alterar) {
      var b6 = bloco('Proteção infantil', 'pp-bloco-pi');
      b6.appendChild(el('p', 'pp-explica', null, 'Conta de criança nunca abre Bank, Mart, Play, Live Location e Chamadas — o servidor recusa. Aqui você escolhe só o que ela vê no menu.'));
      var g = el('div', 'pp-escolha', { role: 'radiogroup', 'aria-label': 'O que a criança vê' });
      [['restrito', 'Só o que é para ela'], ['visivel', 'Tudo, com cadeado']].forEach(function (o) {
        var b = el('button', 'pp-op' + (p.modo === o[0] ? ' pp-on' : ''), { type: 'button', role: 'radio', 'aria-checked': String(p.modo === o[0]) }, o[1]);
        b.addEventListener('click', function () { if (p.modo === o[0]) return; b.disabled = true; pedir('protecao_infantil_salvar', { modo: o[0] }).then(function (r) { if (r && r.ok) { dados.protecao_infantil_ver = Object.assign({}, p, { modo: r.modo }); try { sessionStorage.removeItem('pp:protecao_infantil_ver'); } catch (e) { } aviso('Proteção infantil: ' + o[1].toLowerCase() + '. Vale para todas as contas de criança.'); } else aviso((r && r.error) || 'Não consegui salvar agora.'); atualizarDados(); }); });
        g.appendChild(b);
      });
      b6.appendChild(g); painel.appendChild(b6);
    } else if (p && p.sou_crianca) {
      var b7 = bloco('Sua área', 'pp-bloco-pi'); b7.appendChild(el('p', 'pp-explica', null, 'Aqui ficam os módulos feitos para você. Se precisar de algo, fale com o Polaris ou com seu responsável.')); painel.appendChild(b7);
    }

    // rodapé
    rodape.textContent = '';
    var v = dados.versao, srv = v && v.versao ? { t: 'Servidor online · ' + v.__ms + ' ms', c: 'pp-bom' } : v ? { t: 'Servidor sem resposta', c: 'pp-ruim' } : { t: 'Servidor…', c: '' };
    var rede = navigator.onLine === false ? { t: 'Sem internet', c: 'pp-ruim' } : { t: 'Rede conectada' + (navigator.connection && navigator.connection.effectiveType ? ' · ' + navigator.connection.effectiveType.toUpperCase() : ''), c: 'pp-bom' };
    var seg = location.protocol === 'https:' ? { t: 'Conexão segura (HTTPS)', c: 'pp-bom' } : { t: 'Conexão sem HTTPS', c: 'pp-atencao' };
    if (souMaster() && dados.master_kill_switch_status && dados.master_kill_switch_status.ativo) seg = { t: 'Botão de emergência LIGADO', c: 'pp-ruim' };
    [srv, rede, seg, { t: v && v.versao ? 'Versão ' + v.versao.replace(/^v/, '') + (v.build ? ' · ' + v.build.split('-').reverse().join('/') : '') : 'Versão…', c: '' }].forEach(function (x) { var s = el('span', 'pp-status ' + x.c); s.appendChild(el('i', 'pp-ponto')); s.appendChild(el('span', null, null, x.t)); rodape.appendChild(s); });

    montarModulos();
  }
  function atualizarIndicadoresCartoes() {
    var on = dados.ver_quem_esta_online, pl = dados.meu_plano, at = dados.meu_resumo_atividade, nt = dados.ver_notificacoes, gd = dados.guias_disponiveis, ks = dados.master_kill_switch_status, cw = dados.meu_saldo_extra;
    cartoes.forEach(function (c) {
      var s = c.m.slug, t = '';
      if (c.m.travado) t = 'Bloqueado para criança';
      else if (s === 'painel') t = on && Array.isArray(on.pessoas) ? plural(on.pessoas.filter(function (p) { return p.online; }).length, 'pessoa online', 'pessoas online') : pl && pl.limite_diario_usd != null ? Math.round((pl.percentual_usado || 0) * 100) + '% do limite hoje' : '';
      else if (s === 'nucleo') t = at && typeof at.total_conversas === 'number' ? plural(at.total_conversas, 'conversa', 'conversas') : '';
      else if (s === 'polaris-bank') t = cw && cw.ok ? (saldoVisivel ? 'Saldo ' + fmtBRL(cw.saldo_brl || cw.balance_brl || 0) : 'Saldo protegido · toque no olho') : '';
      else if (s === 'area-de-jogos') t = dados.jogos_disponiveis ? (dados.jogos_disponiveis.liberado ? 'Liberado para você' : 'Não liberado') : '';
      else if (s === 'chamadas') t = dados.chamadas_disponivel ? (dados.chamadas_disponivel.liberado ? 'Liberado para você' : 'Não liberado') : '';
      else if (s === 'live-location') t = dados.live_location_disponivel ? (dados.live_location_disponivel.liberado ? 'Liberado para você' : 'Não liberado') : '';
      else if (s === 'polaris-community') t = nt && typeof nt.nao_lidas === 'number' ? plural(nt.nao_lidas, 'aviso novo', 'avisos novos') : '';
      else if (s === 'guias') t = gd && Array.isArray(gd.guias) ? plural(gd.guias.length, 'guia', 'guias') : '';
      else if (s === 'saldo') t = pl && pl.plano ? 'Plano ' + pl.plano : '';
      else if (s === 'sistema' || s === 'central-master') t = ks && typeof ks.ativo === 'boolean' ? (ks.ativo ? 'Emergência LIGADA' : 'Sistema operando') : '';
      c.ind.textContent = t; c.el.classList.toggle('pp-com-ind', !!t);
    });
    atualizarFoco();
  }
  var saldoVisivel = false;

  function entraPorFicha(x) { return !portalLocal() && !!x.ficha && souAdmin(); }
  function entrarPorFicha(x) {
    // A aba abre já no clique (senão o navegador bloqueia como pop-up) e só recebe o endereço quando a ficha chega.
    var w = window.open('', '_blank'); if (w) { try { w.opener = null; } catch (e) { } }
    aviso('Entrando no ' + x.nome + '…');
    pedir(x.ficha, {}).then(function (d) {
      if (d && d.ok && d.url) { if (w) w.location.href = d.url; else window.location.href = d.url; return; }
      if (w) w.close();
      aviso((d && d.erro) ? d.erro : (x.nome + ' não respondeu. Tente de novo em instantes.'));
    });
  }
  function montarEmBreve() {
    emBreveEl.textContent = ''; if (!cfg.emBreve) { emBreveEl.hidden = true; return; }
    emBreveEl.appendChild(el('h3', null, null, 'Chegando ao ecossistema'));
    var l = el('ul'); EM_BREVE.forEach(function (x) {
      var destino = (portalLocal() && x.local) ? x.local : x.url;
      var porFicha = entraPorFicha(x);
      var abre = !!destino || porFicha;
      var li = el('li', 'pp-eb', { tabindex: '0', 'aria-label': x.nome + ': ' + x.estado.toLowerCase() + (abre ? '. Abrir agora.' : '. Ainda não está no ar.') }); li.style.setProperty('--cor', rgb(x.cor));
      li.appendChild(el('b', null, null, x.nome)); li.appendChild(el('span', null, null, x.frase)); li.appendChild(el('em', null, null, abre ? x.estado + ' · abrir' : x.estado));
      li.addEventListener('click', function () {
        if (destino) { window.open(destino, '_blank', 'noopener'); return; }
        if (porFicha) { entrarPorFicha(x); return; }
        aviso(x.nome + ' ainda não está no ar (' + x.estado.toLowerCase() + ').');
      });
      if (abre) li.addEventListener('keydown', function (e) { if (e.key === 'Enter') li.click(); });
      l.appendChild(li);
    });
    emBreveEl.appendChild(l);
  }
  // Quem é admin só se sabe depois que 'usuarios' chega; o cartão se redesenha quando isso muda.
  var adminDesenhado = null;
  function revisarEmBreve() { var a = souAdmin(); if (rz && a !== adminDesenhado) { adminDesenhado = a; montarEmBreve(); } }

  var tAviso = 0; function aviso(t) { if (!avisoEl) { construir(); } avisoEl.textContent = t; avisoEl.classList.add('pp-on'); clearTimeout(tAviso); tAviso = setTimeout(function () { avisoEl.classList.remove('pp-on'); }, 3600);
    if (!aberto) { var fl = doc.querySelector('.pp-aviso-solto') || doc.body.appendChild(el('div', 'pp-aviso pp-aviso-solto', { role: 'status' })); fl.textContent = t; fl.classList.add('pp-on'); setTimeout(function () { fl.classList.remove('pp-on'); }, 3600); } }

  /* ---------- 8) abrir / fechar ---------- */
  var aba = null;
  function abrir() {
    if (aberto || !cfg.ligado) return false;
    if (!rz) { construir(); montarEmBreve(); }
    focoAntes = doc.activeElement; aberto = true; rz.hidden = false; raiz.classList.add('pp-portal-aberto');
    var root = doc.getElementById('root'); if (root) root.setAttribute('inert', '');
    if (aba) aba.hidden = true;
    definirModo(escolherModo());
    if (modo === 'completo' && !terra) { terra = Terra(terraCv, function () { rz.classList.add('pp-terra-pronta'); }); if (!terra) definirModo('leve'); }
    if (!ceu) ceu = Ceu(ceuCv); else ceu.gerar(); ceu.quadro(0, 0, 0);
    rz.classList.add('pp-entra'); void rz.offsetWidth; requestAnimationFrame(function () { rz.classList.remove('pp-entra'); rz.classList.add('pp-aberto'); });
    pedirDados(); atualizarDados(); desenharAnel();
    if (terra && modo === 'completo') terra.desenhar();
    setTimeout(function () { var c = rz.querySelector('.pp-cena'); if (c) c.focus({ preventScroll: true }); }, 60);
    iniciarLoop(); return true;
  }
  function fechar(semFoco) {
    if (!aberto) return; aberto = false; rz.classList.remove('pp-aberto'); raiz.classList.remove('pp-portal-aberto');
    var root = doc.getElementById('root'); if (root) root.removeAttribute('inert');
    setTimeout(function () { if (!aberto) rz.hidden = true; }, reduzido() ? 0 : 260);
    if (aba) aba.hidden = false;
    if (!semFoco && focoAntes && focoAntes.focus && doc.contains(focoAntes)) { try { focoAntes.focus({ preventScroll: true }); } catch (x) { } }
  }
  function pedirDados() {
    var lista = ['versao', 'protecao_infantil_ver', 'meu_plano', 'meu_resumo_atividade'];
    if (souAdmin()) lista.push('ver_quem_esta_online');
    if (souMaster()) lista.push('master_modo_status', 'ver_alertas_seguranca');
    lista.forEach(function (a) { pedir(a).then(function () { agendarAtualizacao(); if (a === 'protecao_infantil_ver') aplicarPIMenu(); }); });
    if (!souCrianca() && !dados.meu_saldo_extra) pedir('meu_saldo_extra').then(agendarAtualizacao);
  }

  function montarAba() {
    aba = el('button', 'pp-aba', { type: 'button', 'aria-label': 'Abrir o Portal Stars Polaris', title: 'Portal' }); aba.innerHTML = SVG.estrela + '<span>Portal</span>'; aba.hidden = true;
    aba.addEventListener('click', function () { abrir(); }); doc.body.appendChild(aba);
  }
  function appPronto() {
    if (/[?&]master=1/.test(location.search)) return false;
    var b = doc.querySelector('[aria-label="Abrir menu"]'); return !!(b && b.offsetParent !== null && token());
  }
  function iniciar() {
    montarAba();
    var tentativas = 0, mostrou = false;
    var t = setInterval(function () {
      tentativas++;
      if (appPronto()) {
        clearInterval(t);
        if (!mostrou) { mostrou = true; if (!dados.usuarios) pedir('usuarios'); pedir('protecao_infantil_ver').then(aplicarPIMenu);
          if (cfg.ligado && lsUser(CHAVE_DIRETO) !== '1') esperar(dados.usuarios ? 0 : 700).then(function () { abrir(); }); }
        if (aba && !aberto) aba.hidden = !cfg.ligado;
        aplicarPIMenu();
      } else if (aba) aba.hidden = true;
      if (tentativas > 6000) clearInterval(t);
    }, 400);
    doc.addEventListener('keydown', function (e) { if (e.altKey && (e.key === 'p' || e.key === 'P') && appPronto()) { e.preventDefault(); aberto ? fechar() : abrir(); } });
    // Esc fecha o portal de qualquer foco (antes só funcionava com o foco dentro do portal)
    doc.addEventListener('keydown', function (e) { if (e.key === 'Escape' && aberto) { e.preventDefault(); fechar(); } });
    doc.addEventListener('click', function (e) { var o = e.target && e.target.closest && e.target.closest('.pp-cartao.pp-frente .pp-c-ind'); if (o && /Saldo/.test(o.textContent)) { e.stopPropagation(); e.preventDefault(); saldoVisivel = !saldoVisivel; atualizarIndicadoresCartoes(); } }, true);
  }

  window.PolarisPortal = { abrir: abrir, fechar: function (semFoco) { fechar(semFoco); }, modulos: function () { return modulos().map(function (m) { return { nome: m.nome, travado: !!m.travado, tipo: m.tipo }; }); }, estado: function () { return { aberto: aberto, modo: modo, crianca: souCrianca(), pi: pi() }; }, versao: '1.0' };
  if (doc.body) iniciar(); else doc.addEventListener('DOMContentLoaded', iniciar);
})();
