/* POLARIS COMMUNITY — cliente web independente (Fase 1: Community Core)
   Usa o MESMO login e o MESMO servidor do Stars Polaris (api/polaris.php): ações originais da Community para o que já
   existia (publicações de amigos, curtidas/comentários originais, chat) e ações cg_* para o que é novo.
   Sem bibliotecas: tudo é texto escapado (nada de innerHTML com dado de usuário). */
(function () {
  'use strict';
  var API = '../api/polaris.php', CHAVE_TOKEN = 'polaris_access_token';
  var app = document.getElementById('app');
  var estado = { eu: null, admin: false, naoLidas: 0 };

  /* ---------- utilidades ---------- */
  function token() {
    try {
      var hp = new URLSearchParams((window.location.hash || '').replace(/^#/, ''));
      var sp = new URLSearchParams(window.location.search || '');
      var urlTok = hp.get('token') || sp.get('token') || '';
      if (urlTok) {
        try { localStorage.setItem(CHAVE_TOKEN, urlTok); sessionStorage.setItem('polaris_token', urlTok); } catch (e) {}
        return urlTok;
      }
      var t = localStorage.getItem(CHAVE_TOKEN) || sessionStorage.getItem('polaris_token') || localStorage.getItem('polaris_token') || '';
      if (t && !localStorage.getItem(CHAVE_TOKEN)) {
        try { localStorage.setItem(CHAVE_TOKEN, t); } catch (e) {}
      }
      return t;
    } catch (e) { return ''; }
  }
  function ativarEspelho(nodo) {
    if (!nodo || nodo.__espelho) return;
    nodo.__espelho = true;
    nodo.addEventListener('pointermove', function (ev) {
      var r = nodo.getBoundingClientRect();
      if (!r.width || !r.height) return;
      nodo.style.setProperty('--mx', ((ev.clientX - r.left) / r.width * 100).toFixed(1) + '%');
      nodo.style.setProperty('--my', ((ev.clientY - r.top) / r.height * 100).toFixed(1) + '%');
    });
  }
  // Ícones de traço (25/11/2026): substituem os emoji (♥ 💬 🖼 📅 📷 🎬), que mudavam de desenho em cada aparelho.
  var ICONES_ACAO = {
    coracao: ['M12 20s-7-4.4-7-10a4 4 0 0 1 7-2.6A4 4 0 0 1 19 10c0 5.6-7 10-7 10z'],
    balao: ['M21 12a8 8 0 0 1-11.6 7.1L4 20l1-4.6A8 8 0 1 1 21 12z'],
    compartilhar: ['M7 17L17 7', 'M8 7h9v9'],
    imagem: ['M4 5h16v14H4z', 'M4 15l4-4 4 4 3-3 5 5', 'M15 9h.01'],
    calendario: ['M4 6h16v14H4z', 'M4 10h16', 'M8 3v4', 'M16 3v4'],
    camera: ['M4 8h3l2-3h6l2 3h3v11H4z', 'M12 16.5a3.5 3.5 0 1 0 0-7 3.5 3.5 0 0 0 0 7z'],
    video: ['M4 6h11v12H4z', 'M15 10l5-3v10l-5-3'],
    paleta: ['M12 3a9 9 0 0 0 0 18c1.1 0 2-.9 2-2 0-.5-.2-1-.5-1.3-.3-.4-.5-.8-.5-1.3 0-1.1.9-2 2-2h2.3A4.7 4.7 0 0 0 21 9.7C21 6 17 3 12 3z', 'M7.5 11.5h.01', 'M10 7.5h.01', 'M14.5 7.5h.01'],
    ok: ['M20 6L9 17l-5-5']
  };
  function ic(nome, t) {
    var ns = 'http://www.w3.org/2000/svg', s = document.createElementNS(ns, 'svg');
    t = t || 16;
    [['width', t], ['height', t], ['viewBox', '0 0 24 24'], ['fill', 'none'], ['stroke', 'currentColor'], ['stroke-width', '1.8'], ['stroke-linecap', 'round'], ['stroke-linejoin', 'round'], ['aria-hidden', 'true'], ['focusable', 'false'], ['class', 'ic']]
      .forEach(function (a) { s.setAttribute(a[0], a[1]); });
    (ICONES_ACAO[nome] || []).forEach(function (d) { var pth = document.createElementNS(ns, 'path'); pth.setAttribute('d', d); s.appendChild(pth); });
    return s;
  }
  // botão com ícone + número; o rótulo vai no aria-label para o leitor de tela
  function rotularIc(b, nome, num, rotulo) { b.textContent = ''; b.appendChild(ic(nome)); b.appendChild(document.createTextNode(' ' + num)); b.setAttribute('aria-label', rotulo + ' (' + num + ')'); return b; }

  function el(tag, attrs, filhos) {
    var e = document.createElement(tag);
    if (attrs) for (var k in attrs) {
      var v = attrs[k]; if (v === null || v === undefined || v === false) continue;
      if (k === 'class') e.className = v; else if (k === 'text') e.textContent = v; else if (k.slice(0, 2) === 'on') e.addEventListener(k.slice(2), v);
      else e.setAttribute(k, v === true ? '' : v);
    }
    if (e.className && typeof e.className === 'string' && e.className.indexOf('vidro') !== -1) ativarEspelho(e);
    (filhos || []).forEach(function (f) { if (f === null || f === undefined || f === false) return; e.appendChild(typeof f === 'string' ? document.createTextNode(f) : f); });
    return e;
  }
  var PERFIS_REAIS = ['perfil-1.webp', 'perfil-2.webp', 'perfil-3.webp', 'perfil-4.webp', 'perfil-5.webp', 'perfil-6.webp'];
  function midiaUrl(u) { return /^(https?:\/\/|data:|\/)/.test(u) ? u : '../' + u; }
  function quando(iso) {
    if (!iso) return ''; var d = new Date(iso.replace(' ', 'T') + (iso.length <= 19 ? 'Z' : '')), s = (Date.now() - d.getTime()) / 1000;
    if (s < 60) return 'agora'; if (s < 3600) return Math.floor(s / 60) + ' min'; if (s < 86400) return Math.floor(s / 3600) + ' h';
    return d.toLocaleDateString('pt-BR', { day: '2-digit', month: 'short' });
  }
  function dataHora(iso) { var d = new Date(iso.replace(' ', 'T') + 'Z'); return d.toLocaleString('pt-BR', { weekday: 'short', day: '2-digit', month: 'short', hour: '2-digit', minute: '2-digit' }); }
  function iniciais(n) { return (n || '?').trim().split(/\s+/).slice(0, 2).map(function (x) { return x.charAt(0).toUpperCase(); }).join(''); }
  function avatar(nome, url, cls) {
    var classe = 'avatar ' + (cls || '');
    var sigla = function () { return el('span', { class: classe, 'aria-hidden': 'true', text: iniciais(nome) }); };
    if (!url) return sigla();
    var img = el('img', { class: classe, src: midiaUrl(url), alt: '' });
    img.addEventListener('error', function () { if (img.parentNode) img.parentNode.replaceChild(sigla(), img); }); // foto que não carrega: volta para as iniciais
    return img;
  }
  function pluraliza(n, um, muitos) { return n === 1 ? um : muitos; }
  var tAviso; function aviso(t, erro) { var a = document.querySelector('.aviso') || document.body.appendChild(el('div', { class: 'aviso', role: 'status' })); a.textContent = t; a.classList.toggle('erro', !!erro); a.classList.add('on'); clearTimeout(tAviso); tAviso = setTimeout(function () { a.classList.remove('on'); }, 3800); }
  function arquivoParaDataUri(f) { return new Promise(function (ok, falha) { var r = new FileReader(); r.onload = function () { ok(r.result); }; r.onerror = falha; r.readAsDataURL(f); }); }

  function requisicaoApi(url, payload, timeoutMs) {
    var ctrl = typeof AbortController === 'function' ? new AbortController() : null;
    var timer = ctrl ? setTimeout(function () { ctrl.abort(); }, timeoutMs) : null;
    return fetch(url, {
      method: 'POST',
      headers: { 'Content-Type': 'application/json', 'X-Polaris-Token': token() },
      body: payload,
      signal: ctrl ? ctrl.signal : undefined
    }).then(function (r) {
      if (timer) clearTimeout(timer);
      return r;
    }, function (err) {
      if (timer) clearTimeout(timer);
      throw err;
    });
  }

  function api(acao, corpo) {
    var payload = JSON.stringify(Object.assign({ acao: acao }, corpo || {}));
    return requisicaoApi(API, payload, 15000).then(function (r) {
      if (r.status === 404 && API === '../api/polaris.php') {
        return requisicaoApi('../polaris.php', payload, 15000).then(function (r2) {
          if (r2.status !== 404) API = '../polaris.php';
          return r2;
        });
      }
      return r;
    }).then(function (r) {
      return r.json().catch(function () { return { ok: false, erro: 'Resposta inválida do servidor.' }; }).then(function (d) { d.__http = r.status; return d; });
    }).then(function (d) {
      if (d.__http === 401 && acao !== 'login_por_email') { telaEntrar(); throw new Error('sem sessão'); }
      if (d.ok === false || d.error) { var m = d.erro || d.error || 'Não consegui concluir agora.'; var e = new Error(m); e.dados = d; throw e; }
      return d;
    }).catch(function (err) {
      if (err && err.name === 'AbortError') {
        var e = new Error('A requisição demorou demais. Tente novamente.');
        e.dados = { ok: false, codigo: 'timeout' };
        throw e;
      }
      throw err;
    });
  }
  function falhou(e) { if (e && e.message !== 'sem sessão') aviso(e.message || 'Não consegui concluir agora.', true); }

  /* ---------- entrada ---------- */
  function telaEntrar() {
    app.textContent = '';
    var email = el('input', { id: 'en-email', type: 'email', placeholder: 'Seu e-mail', autocomplete: 'username', required: true });
    var senha = el('input', { id: 'en-senha', type: 'password', placeholder: 'Sua senha de acesso', autocomplete: 'current-password', required: true });
    var botao;
    var brand = el('section', { class: 'sp-brand' }, [
      el('div', { class: 'sp-kicker' }, [el('span', { class: 'sp-dot' }), ' Ecossistema Stars Polaris · Rede Social']),
      el('h2', { text: 'Conecte pessoas, empresas, creators e comunidades em um só lugar.' }),
      el('p', { text: 'Explore publicações, grupos, vitrines do Polaris Mart, eventos e o Mapa 3D Global com a mesma conta do Stars Polaris.' }),
      el('div', { class: 'sp-preview-grid' }, [
        el('div', { class: 'sp-mini' }, [el('img', { src: '/polaris-portal/polaris-community.webp', alt: 'Polaris Community' }), el('span', { text: 'Community' })]),
        el('div', { class: 'sp-mini' }, [el('img', { src: '/polaris-portal/live-location.webp', alt: 'Globo 3D' }), el('span', { text: 'Globo 3D' })]),
        el('div', { class: 'sp-mini' }, [el('img', { src: '/polaris-portal/polaris-mart.webp', alt: 'Polaris Mart' }), el('span', { text: 'Vitrines Mart' })])
      ])
    ]);
    var form = el('form', { class: 'entrar vidro', onsubmit: function (ev) {
      ev.preventDefault(); botao.disabled = true;
      api('login_por_email', { email: email.value.trim(), senha: senha.value }).then(function (d) {
        try { localStorage.setItem(CHAVE_TOKEN, d.token); localStorage.setItem('polaris_token', d.token); sessionStorage.setItem('polaris_token', d.token); } catch (e) {}
        iniciar();
      }).catch(function (e) { botao.disabled = false; falhou(e); });
    } }, [
      el('div', { class: 'marca' }, [el('span', { class: 'estrela', 'aria-hidden': 'true' }), el('span', { class: 'cromo', text: 'POLARIS' }), el('span', { class: 'sub', text: 'COMMUNITY' })]),
      el('p', { class: 'fraco', text: 'Entre com o seu e-mail e a senha do Stars Polaris.' }),
      el('label', { for: 'en-email', text: 'E-mail' }), email,
      el('label', { for: 'en-senha', text: 'Senha' }), senha,
      (botao = el('button', { class: 'primario', type: 'submit', text: 'Entrar na Community' })),
      el('div', { class: 'sp-foot' }, [
        el('span', null, ['Ainda não tem conta? ', el('a', { href: '/cadastro.php', text: 'Criar cadastro gratuito →' })]),
        el('span', null, [el('a', { href: '/', text: '← Voltar ao Portal Stars Polaris' })])
      ])
    ]);
    app.appendChild(el('main', { class: 'tela-entrar', id: 'conteudo' }, [brand, form]));
    email.focus();
  }

  /* ---------- estrutura ---------- */
  var NAV = [['#/', 'Início', 'casa'], ['#/explorar', 'Explorar', 'lupa'], ['#/grupos', 'Grupos', 'grupo'], ['#/paginas', 'Páginas', 'loja'], ['#/eventos', 'Eventos', 'agenda'], ['#/notificacoes', 'Avisos', 'sino']];
  var ICONES = {
    pin: 'M12 2a7 7 0 0 0-7 7c0 5 7 13 7 13s7-8 7-13a7 7 0 0 0-7-7zm0 9.5A2.5 2.5 0 1 1 12 6.5a2.5 2.5 0 0 1 0 5z',
    casa: 'M3 11 12 4l9 7v9a1 1 0 0 1-1 1h-5v-6H9v6H4a1 1 0 0 1-1-1z', lupa: 'M11 4a7 7 0 1 0 0 14 7 7 0 0 0 0-14zm9 16-4.3-4.3',
    grupo: 'M8 11a3 3 0 1 0 0-6 3 3 0 0 0 0 6zm8 0a3 3 0 1 0 0-6 3 3 0 0 0 0 6zM2 20c0-3 3-5 6-5s6 2 6 5M14 15c3 0 8 1 8 5', loja: 'M4 9h16l-1-5H5zm1 0v11h14V9M9 20v-6h6v6',
    agenda: 'M5 5h14v15H5zM5 10h14M9 3v4M15 3v4', sacola: 'M5 8h14l-1 12H6zM9 8V6a3 3 0 0 1 6 0v2', sino: 'M6 9a6 6 0 1 1 12 0c0 6 3 8 3 8H3s3-2 3-8m4 11a2 2 0 0 0 4 0', escudo: 'M12 3 20 6v6c0 5-3.5 8-8 9-4.5-1-8-4-8-9V6z',
    mais: 'M5 12h.01M12 12h.01M19 12h.01'
  };
  function icone(n) { var s = document.createElementNS('http://www.w3.org/2000/svg', 'svg'); s.setAttribute('viewBox', '0 0 24 24'); s.setAttribute('aria-hidden', 'true'); var p = document.createElementNS('http://www.w3.org/2000/svg', 'path'); p.setAttribute('d', ICONES[n] || ''); s.appendChild(p); return s; }

  function moldura(conteudo, lateral) {
    app.textContent = '';
    var rota = location.hash || '#/';
    var links = NAV.concat([['#/pedidos', 'Meus pedidos', 'sacola'], ['#/prova', 'Meu local', 'pin']]).concat(estado.admin ? [['#/pedidos/admin', 'Pedidos (admin)', 'sacola'], ['#/dropshipping', 'Fornecedores', 'sacola'], ['#/moderacao', 'Moderação', 'escudo'], ['#/revisao-prova', 'Revisar local', 'pin']] : []).map(function (n) {
      var ativo = n[0] === '#/' ? rota === '#/' || rota === '' : n[0] === '#/pedidos' ? rota === '#/pedidos' || rota.indexOf('#/pedido/') === 0 : rota.indexOf(n[0]) === 0;
      var a = el('a', { href: n[0], class: ativo ? 'ativo' : '', 'aria-current': ativo ? 'page' : null }, [icone(n[2]), el('span', { text: n[1] })]);
      if (n[2] === 'sino' && estado.naoLidas) a.appendChild(el('b', { class: 'contagem', text: String(Math.min(99, estado.naoLidas)) }));
      return a;
    });
    var topo = el('header', { class: 'topo' }, [
      el('a', { href: '#/', class: 'marca' }, [el('span', { class: 'estrela', 'aria-hidden': 'true' }), el('span', { class: 'cromo', text: 'POLARIS' }), el('span', { class: 'sub', text: 'COMMUNITY' })]),
      el('form', { class: 'busca-topo', role: 'search', onsubmit: function (ev) { ev.preventDefault(); location.hash = '#/explorar?q=' + encodeURIComponent(this.q.value); } }, [el('input', { name: 'q', type: 'search', placeholder: 'Buscar pessoas, empresas, grupos, produtos', 'aria-label': 'Buscar' })]),
      el('a', { href: '/', class: 'chip', title: 'Voltar ao Portal Stars Polaris', text: '← Portal' }),
      aparencia(),
      el('a', { href: '#/perfil/' + (estado.eu ? estado.eu.slug : ''), class: 'eu','aria-label': 'Meu perfil' }, [avatar(estado.eu && estado.eu.nome, estado.eu && estado.eu.avatar_url), el('span', { text: estado.eu ? estado.eu.nome.split(' ')[0] : '' })])
    ]);
    app.appendChild(topo);
    if (window.PolarisTemasSat) PolarisTemasSat.montarSeletor(topo.querySelector('.tema-slot'));
    else { var bAp = topo.querySelector('.aparencia'); if (bAp) bAp.hidden = true; }
    app.appendChild(el('div', { class: 'grade' }, [el('nav', { class: 'nav', 'aria-label': 'Seções' }, links), el('main', { class: 'centro', id: 'conteudo' }, [conteudo]), lateral ? el('aside', { class: 'lateral' }, [lateral]) : null]));
    app.appendChild(barraCelular(links));
  }

  /* Aparência (25/11/2026): o seletor de tema ocupava o topo inteiro no celular ("Tema / Gelo Polar / Claro / Escuro").
     Agora fica atrás de um botão; abre uma caixinha com o mesmo seletor. Esc ou toque fora fecha. */
  function aparencia() {
    var caixa = el('div', { id: 'aparencia-caixa', class: 'aparencia-caixa', role: 'dialog', 'aria-modal': 'false', 'aria-label': 'Aparência', hidden: true },
      [el('p', { class: 'aparencia-titulo', text: 'Aparência' }), el('span', { class: 'tema-slot' })]);
    var botao = el('button', { type: 'button', class: 'aparencia-botao', 'aria-label': 'Aparência', 'aria-expanded': 'false', 'aria-controls': 'aparencia-caixa', title: 'Aparência' }, [ic('paleta', 20)]);
    function fechar(foco) {
      if (caixa.hidden) return;
      caixa.hidden = true; botao.setAttribute('aria-expanded', 'false');
      document.removeEventListener('keydown', teclas); document.removeEventListener('click', fora, true);
      if (foco) botao.focus();
    }
    function teclas(ev) { if (ev.key === 'Escape') fechar(true); }
    function fora(ev) { if (!caixa.contains(ev.target) && !botao.contains(ev.target)) fechar(false); }
    botao.addEventListener('click', function () {
      if (!caixa.hidden) { fechar(false); return; }
      caixa.hidden = false; botao.setAttribute('aria-expanded', 'true');
      document.addEventListener('keydown', teclas); document.addEventListener('click', fora, true);
      var primeiro = caixa.querySelector('select, button'); if (primeiro) primeiro.focus();
    });
    return el('span', { class: 'aparencia' }, [botao, caixa]);
  }

  /* Barra de baixo do celular: até 5 atalhos cabem; com mais, ficam 4 e o botão "Mais" abre a lista do resto
     (antes o resto sumia — o admin no celular não chegava a Pedidos (admin), Fornecedores nem Moderação). */
  function barraCelular(links) {
    var copias = links.map(function (a) { return a.cloneNode(true); });
    if (copias.length <= 5) return el('nav', { class: 'barra', 'aria-label': 'Seções' }, copias);
    var visiveis = copias.slice(0, 4), resto = copias.slice(4);
    var lista = el('div', { id: 'barra-mais-lista', class: 'barra-mais-lista', role: 'dialog', 'aria-modal': 'false', 'aria-label': 'Mais seções', hidden: true },
      [el('ul', null, resto.map(function (a) { return el('li', null, [a]); }))]);
    var ativoNoResto = resto.some(function (a) { return a.classList.contains('ativo'); });
    var botao = el('button', { type: 'button', class: 'barra-mais' + (ativoNoResto ? ' ativo' : ''), 'aria-expanded': 'false', 'aria-controls': 'barra-mais-lista' },
      [icone('mais'), el('span', { text: 'Mais' })]);
    function fechar(devolverFoco) {
      if (lista.hidden) return;
      lista.hidden = true; botao.setAttribute('aria-expanded', 'false');
      document.removeEventListener('keydown', teclas); document.removeEventListener('click', fora, true);
      if (devolverFoco) botao.focus();
    }
    function teclas(ev) { if (ev.key === 'Escape') fechar(true); }
    function fora(ev) { if (!lista.contains(ev.target) && !botao.contains(ev.target)) fechar(false); }
    botao.addEventListener('click', function () {
      if (!lista.hidden) { fechar(false); return; }
      lista.hidden = false; botao.setAttribute('aria-expanded', 'true');
      document.addEventListener('keydown', teclas); document.addEventListener('click', fora, true);
      var primeiro = lista.querySelector('a'); if (primeiro) primeiro.focus();
    });
    lista.addEventListener('click', function (ev) { if (ev.target.closest && ev.target.closest('a')) fechar(false); });
    return el('nav', { class: 'barra', 'aria-label': 'Seções' }, visiveis.concat([botao, lista]));
  }

  /* ---------- cartão de publicação ---------- */
  function cartao(it, opcoes) {
    opcoes = opcoes || {};
    if (it.indisponivel) return el('div', { class: 'cartao indisponivel', text: it.aviso || 'Conteúdo indisponível.' });
    var autorNome = it.pagina ? it.pagina.nome : it.autor.nome;
    var cab = el('div', { class: 'cab' }, [
      avatar(autorNome, it.pagina ? it.pagina.avatar_url : (it.autor && it.autor.avatar_url)),
      el('div', { class: 'quem' }, [
        el('span', { class: 'linha-nome' }, [el('a', { href: it.pagina ? '#/pagina/' + it.pagina.slug : '#/perfil/' + it.autor.slug, class: 'nome', text: autorNome }),
          it.pagina && it.pagina.verificada ? el('span', { class: 'selo-ok', title: 'Página verificada', 'aria-label': 'Página verificada', text: '✓' }) : null]),
        el('span', { class: 'meta', text: [it.pagina ? 'por ' + it.autor.nome : null, it.grupo ? 'em ' + it.grupo.nome : null, quando(it.criado_em)].filter(Boolean).join(' · ') })
      ]),
      it.patrocinado ? el('span', { class: 'selo patro', text: 'Patrocinado' }) : (it.motivo ? el('span', { class: 'selo', text: it.motivo }) : null)
    ]);
    var corpo = el('div', { class: 'corpo' });
    if (it.texto) corpo.appendChild(el('p', { class: 'texto', text: it.texto }));
    if (it.midias && it.midias.length) {
      var g = el('div', { class: 'midias n' + Math.min(4, it.midias.length) });
      it.midias.slice(0, 10).forEach(function (m) {
        g.appendChild(m.tipo === 'video' ? el('video', { src: midiaUrl(m.url), controls: true, preload: 'metadata', playsinline: true }) : el('img', { src: midiaUrl(m.url), alt: '', loading: 'lazy' }));
      });
      if (it.midias.some(function (m) { return m.origem === 'ia'; })) g.appendChild(el('span', { class: 'selo-ia', text: 'Gerada por IA' }));
      corpo.appendChild(g);
    }
    if (it.evento) {
      var e = it.evento;
      corpo.appendChild(el('div', { class: 'evento vidro' }, [
        el('div', { class: 'ev-data', text: dataHora(e.inicio) }), el('strong', { text: e.titulo }), e.local ? el('div', { class: 'fraco', text: e.local }) : null,
        el('div', { class: 'fraco', text: e.presencas.vou + ' vão · ' + e.presencas.talvez + ' talvez' }),
        el('div', { class: 'acoes-ev' }, ['vou', 'talvez', 'nao'].map(function (r) {
          return el('button', { class: 'chip' + (e.minha_resposta === r ? ' on' : ''), type: 'button', 'aria-pressed': String(e.minha_resposta === r), text: { vou: 'Vou', talvez: 'Talvez', nao: 'Não vou' }[r],
            onclick: function () { api('cg_evento_responder', { id: it.id, resposta: r }).then(function (d) { trocar(d.conteudo); }).catch(falhou); } });
        }))
      ]));
    }
    if (it.produtos && it.produtos.length) {
      corpo.appendChild(el('div', { class: 'vitrine' }, it.produtos.map(function (p) {
        return p.indisponivel ? el('div', { class: 'produto fora', text: 'Produto indisponível' }) : el('div', { class: 'produto vidro' }, [
          el('strong', { text: p.nome }), el('span', { class: 'preco', text: 'US$ ' + p.preco_dolar.toFixed(2).replace('.', ',') }),
          el('span', { class: 'fraco', text: p.tipo === 'afiliado' ? 'Loja parceira' : (p.disponivel ? 'Polaris Mart' : 'Sem estoque') }),
          p.tipo === 'afiliado' ? el('a', { class: 'chip', href: '../index.html', title: 'Comprar no Polaris Mart', text: 'Ver no Mart' })
            : el('a', { class: 'chip', href: '#/comprar/' + encodeURIComponent(p.produto_id), text: p.disponivel ? 'Comprar' : 'Ver produto' })
        ]);
      })));
    }
    if (it.compartilhado) corpo.appendChild(el('div', { class: 'compartilhado' }, [cartao(it.compartilhado, { aninhado: true })]));
    var c = el('article', { class: 'cartao vidro' + (opcoes.aninhado ? ' aninhado' : ''), 'data-id': it.id }, [cab, corpo]);
    if (opcoes.aninhado) return c;
    var curtir = el('button', { class: 'acao' + (it.eu_curti ? ' on' : ''), type: 'button', 'aria-pressed': String(it.eu_curti),
      onclick: function () {
        var p = it.origem === 'original' ? api('curtida_alternar', { publicacao_id: it.id }) : api('cg_curtir', { id: it.id });
        p.then(function (d) { if (it.origem === 'cg') { it.eu_curti = d.eu_curti; it.curtidas = d.curtidas; } else { it.eu_curti = !!d.curtido; it.curtidas = d.curtidas_total; } rotularIc(curtir, 'coracao', it.curtidas, 'Curtir'); curtir.classList.toggle('on', it.eu_curti); curtir.setAttribute('aria-pressed', String(it.eu_curti)); }).catch(falhou);
      } });
    rotularIc(curtir, 'coracao', it.curtidas, 'Curtir');
    var area = el('div', { class: 'comentarios', hidden: true });
    var comentar = el('button', { class: 'acao', type: 'button', 'aria-expanded': 'false', onclick: function () { var ab = area.hidden; area.hidden = !ab; comentar.setAttribute('aria-expanded', String(ab)); if (ab) carregarComentarios(it, area); } });
    rotularIc(comentar, 'balao', it.comentarios, 'Comentários');
    it.__botaoComentar = comentar;
    var barra = el('div', { class: 'acoes' }, [curtir, comentar]);
    if (it.origem === 'cg') {
      barra.appendChild(rotularIc(el('button', { class: 'acao', type: 'button', onclick: function () {
        var t = prompt('Comentário opcional para o compartilhamento:') ; if (t === null) return;
        api('cg_compartilhar', { origem: 'cg', id: it.id, texto: t }).then(function () { aviso('Compartilhado no seu perfil.'); }).catch(falhou);
      } }), 'compartilhar', it.compartilhamentos || 0, 'Compartilhar'));
      barra.appendChild(el('button', { class: 'acao discreto', type: 'button', text: 'Denunciar', onclick: function () {
        var m = prompt('Por que você está denunciando?'); if (!m) return; api('cg_denunciar', { alvo_tipo: 'conteudo', alvo_id: it.id, motivo: m }).then(function () { aviso('Denúncia enviada à moderação.'); }).catch(falhou);
      } }));
      if (it.pode_apagar) barra.appendChild(el('button', { class: 'acao discreto', type: 'button', text: 'Apagar', onclick: function () { if (!confirm('Apagar esta publicação?')) return; api('cg_conteudo_apagar', { id: it.id }).then(function () { c.remove(); aviso('Publicação apagada.'); }).catch(falhou); } }));
    }
    c.appendChild(barra); c.appendChild(area);
    function trocar(novo) { var n = cartao(Object.assign(novo, { motivo: it.motivo })); c.replaceWith(n); }
    return c;
  }

  function carregarComentarios(it, area) {
    area.textContent = 'Carregando…';
    var p = it.origem === 'original' ? Promise.resolve({ comentarios: it.lista_comentarios || [] }) : api('cg_conteudo_ver', { id: it.id });
    p.then(function (d) {
      area.textContent = '';
      (d.comentarios || []).forEach(function (cm) { area.appendChild(el('div', { class: 'comentario' }, [el('strong', { text: (cm.autor && cm.autor.nome) || cm.autor_nome || cm.autor_slug || '' }), ' ', el('span', { text: cm.texto })])); });
      var campo = el('input', { type: 'text', 'aria-label': 'Escrever comentário', placeholder: 'Escreva um comentário', maxlength: '2000' });
      area.appendChild(el('form', { class: 'comentar', onsubmit: function (ev) {
        ev.preventDefault(); if (!campo.value.trim()) return;
        var q = it.origem === 'original' ? api('comentario_criar', { publicacao_id: it.id, texto: campo.value }) : api('cg_comentar', { id: it.id, texto: campo.value });
        q.then(function () {
          if (it.origem === 'original') { (it.lista_comentarios = it.lista_comentarios || []).push({ autor: { nome: estado.eu.nome }, texto: campo.value }); }
          it.comentarios++; campo.value = ''; if (it.__botaoComentar) rotularIc(it.__botaoComentar, 'balao', it.comentarios, 'Comentários'); carregarComentarios(it, area);
        }).catch(falhou);
      } }, [campo, el('button', { class: 'primario pequeno', type: 'submit', text: 'Enviar' })]));
    }).catch(falhou);
  }

  /* ---------- compositor ---------- */
  function compositor(destino, destinoId, aoPublicar) {
    var arquivos = [];
    var texto = el('textarea', { id: 'cp-texto', rows: '3', maxlength: '5000', placeholder: destino === 'grupo' ? 'Escreva para o grupo…' : 'Compartilhe uma novidade, um produto ou um evento…', 'aria-label': 'Texto da publicação' });
    var vis = destino === 'perfil' ? el('select', { id: 'cp-vis', 'aria-label': 'Quem pode ver' }, [el('option', { value: 'publico', text: 'Público' }), el('option', { value: 'seguidores', text: 'Seguidores' }), el('option', { value: 'amigos', text: 'Amigos' })]) : null;
    var arq = el('input', { type: 'file', id: 'cp-arq', accept: 'image/jpeg,image/png,image/webp,image/gif,video/mp4,video/webm', multiple: true, class: 'sr' });
    var previa = el('div', { class: 'previa' });
    arq.addEventListener('change', function () { arquivos = Array.prototype.slice.call(arq.files, 0, 10); previa.textContent = ''; arquivos.forEach(function (f) { previa.appendChild(el('span', { class: 'chip' }, [ic(f.type.indexOf('video') === 0 ? 'video' : 'imagem'), ' ' + f.name])); }); });
    var evento = el('div', { class: 'evento-campos', hidden: true }, [
      el('input', { id: 'cp-ev-titulo', placeholder: 'Título do evento', 'aria-label': 'Título do evento' }), el('input', { id: 'cp-ev-inicio', type: 'datetime-local', 'aria-label': 'Início' }), el('input', { id: 'cp-ev-local', placeholder: 'Local ou link', 'aria-label': 'Local' })]);
    var botao = el('button', { class: 'primario', type: 'submit', text: 'Publicar' });
    var form = el('form', { class: 'compositor vidro', onsubmit: function (ev) {
      ev.preventDefault(); botao.disabled = true;
      Promise.all(arquivos.map(arquivoParaDataUri)).then(function (midias) {
        var temVideo = arquivos.some(function (f) { return f.type.indexOf('video') === 0; });
        var corpo = { destino: destino, destino_id: destinoId, texto: texto.value, midias: midias,
          tipo: !evento.hidden ? 'evento' : temVideo ? 'video' : midias.length > 1 ? 'galeria' : midias.length === 1 ? 'imagem' : 'texto' };
        if (vis) corpo.visibilidade = vis.value;
        if (!evento.hidden) { var ini = document.getElementById('cp-ev-inicio').value; corpo.evento = { titulo: document.getElementById('cp-ev-titulo').value, inicio: ini ? new Date(ini).toISOString() : '', local: document.getElementById('cp-ev-local').value }; }
        return api('cg_publicar', corpo);
      }).then(function (d) { texto.value = ''; arquivos = []; arq.value = ''; previa.textContent = ''; evento.hidden = true; botao.disabled = false; aviso('Publicado.'); if (aoPublicar) aoPublicar(d.conteudo); })
        .catch(function (e) { botao.disabled = false; falhou(e); });
    } }, [texto, previa, evento, el('div', { class: 'linha' }, [
      el('label', { class: 'chip', for: 'cp-arq' }, [ic('imagem'), ' Foto ou vídeo']), arq,
      el('button', { class: 'chip', type: 'button', onclick: function () { evento.hidden = !evento.hidden; } }, [ic('calendario'), ' Evento']),
      vis, el('span', { class: 'espaco' }), botao])]);
    return form;
  }

  /* ---------- telas ---------- */
  function lista(itens, vazio) { var l = el('div', { class: 'lista' }); if (!itens.length) l.appendChild(el('p', { class: 'vazio', text: vazio })); itens.forEach(function (it) { l.appendChild(cartao(it)); }); return l; }

  function telaFeed() {
    var cont = el('div', null, [el('h1', { class: 'titulo', text: 'Para você' }), compositor('perfil', null, function (c) { l.insertBefore(cartao(Object.assign(c, { motivo: 'Sua publicação' })), l.firstChild); })]);
    var l = el('div', { class: 'lista' }); cont.appendChild(l);
    var pagina = 0, mais = el('button', { class: 'secundario', type: 'button', text: 'Ver mais', hidden: true, onclick: function () { pagina++; carregar(); } });
    cont.appendChild(mais);
    function carregar() { api('cg_feed', { pagina: pagina }).then(function (d) { if (!d.itens.length && pagina === 0) l.appendChild(el('p', { class: 'vazio', text: 'Seu feed está vazio. Siga pessoas, páginas e grupos em Explorar.' })); d.itens.forEach(function (it) { l.appendChild(cartao(it)); }); mais.hidden = !d.tem_mais; }).catch(falhou); }
    var lat = el('div', null, [el('h2', { text: 'Sugestões' })]);
    Promise.all([api('cg_paginas_listar', {}).catch(function () { return { paginas: [] }; }), api('cg_grupos_listar', {}).catch(function () { return { grupos: [] }; })]).then(function (rs) {
      var pg = rs[0].paginas.filter(function (p) { return !p.eu_sigo && !p.meu_papel; }).slice(0, 4), gr = rs[1].grupos.filter(function (g) { return !g.minha_situacao; }).slice(0, 4);
      pg.forEach(function (p) { lat.appendChild(linhaPagina(p)); }); gr.forEach(function (g) { lat.appendChild(linhaGrupo(g)); });
      if (!pg.length && !gr.length) lat.appendChild(el('p', { class: 'fraco', text: 'Você já segue todas as páginas e participa dos grupos abertos. Crie um grupo ou uma página para a sua comunidade.' }));
    });
    moldura(cont, lat); carregar();
  }

  function linhaPagina(p) {
    var b = el('button', { class: 'chip' + (p.eu_sigo ? ' on' : ''), type: 'button', text: p.eu_sigo ? 'Seguindo' : 'Seguir', onclick: function () {
      api(p.eu_sigo ? 'cg_deixar_de_seguir' : 'cg_seguir', { alvo_tipo: 'pagina', alvo_id: p.pagina_id }).then(function () { p.eu_sigo = !p.eu_sigo; b.textContent = p.eu_sigo ? 'Seguindo' : 'Seguir'; b.classList.toggle('on', p.eu_sigo); }).catch(falhou);
    } });
    return el('div', { class: 'linha-item' }, [avatar(p.nome, p.avatar_url), el('div', { class: 'quem' }, [el('span', { class: 'linha-nome' }, [el('a', { href: '#/pagina/' + p.slug, class: 'nome', text: p.nome }), p.verificada ? el('span', { class: 'selo-ok', title: 'Página verificada', 'aria-label': 'Página verificada', text: '✓' }) : null]), el('span', { class: 'meta', text: (p.categoria || p.tipo) + ' · ' + p.seguidores + ' ' + pluraliza(p.seguidores, 'seguidor', 'seguidores') })]), p.meu_papel ? el('span', { class: 'selo', text: p.meu_papel }) : b]);
  }
  function linhaGrupo(g) {
    var b = el('button', { class: 'chip', type: 'button', text: g.minha_situacao === 'ativo' ? 'Membro' : g.minha_situacao === 'pendente' ? 'Pedido enviado' : 'Participar', disabled: !!g.minha_situacao, onclick: function () {
      api('cg_grupo_entrar', { grupo: g.grupo_id }).then(function (d) { b.textContent = d.situacao === 'ativo' ? 'Membro' : 'Pedido enviado'; b.disabled = true; }).catch(falhou);
    } });
    return el('div', { class: 'linha-item' }, [el('span', { class: 'avatar grupo', 'aria-hidden': 'true', text: iniciais(g.nome) }), el('div', { class: 'quem' }, [el('a', { href: '#/grupo/' + g.slug, class: 'nome', text: g.nome }), el('span', { class: 'meta', text: (g.tema || 'Comunidade') + ' · ' + g.membros + ' ' + pluraliza(g.membros, 'membro', 'membros') + ' · ' + (g.privacidade === 'privado' ? 'privado' : 'público') })]), b]);
  }

  /* Abas da Explorar: a busca por pessoas e páginas e o mapa do mundo (protótipo do globo, em mapa/). */
  function abasExplorar(atual) {
    function aba(id, rotulo, href) { return el('a', { href: href, class: atual === id ? 'ativo' : '', 'aria-current': atual === id ? 'page' : null, text: rotulo }); }
    return el('nav', { class: 'abas-explorar', 'aria-label': 'Modo de exploração' }, [aba('pessoas', 'Pessoas e páginas', '#/explorar'), aba('mapa', 'Mapa', '#/explorar/mapa')]);
  }
  /* O mapa só é carregado quando a aba abre. Dentro da Community o GPS fica de fora (?comunidade=1). */
  function telaMapa() {
    var quadro = el('iframe', { src: 'mapa/index.html?comunidade=1', title: 'Mapa do mundo: países, capitais e municípios do Brasil', class: 'mapa-quadro' });
    moldura(el('div', null, [el('h1', { class: 'titulo', text: 'Explorar' }), abasExplorar('mapa'), quadro, el('p', { class: 'fraco', text: 'Toque num ponto para abrir o lugar.' })]));
  }
  function telaExplorar(q) {
    var campo = el('input', { type: 'search', id: 'ex-q', value: q || '', placeholder: 'O que você procura?', 'aria-label': 'Buscar' });
    var res = el('div', { class: 'resultados' });
    var cont = el('div', null, [el('h1', { class: 'titulo', text: 'Explorar' }), abasExplorar('pessoas'), el('form', { class: 'busca vidro', role: 'search', onsubmit: function (ev) { ev.preventDefault(); buscar(); } }, [campo, el('button', { class: 'primario', type: 'submit', text: 'Buscar' })]), res]);
    function secao(t, itens, f) { if (!itens || !itens.length) return; res.appendChild(el('h2', { text: t })); itens.forEach(function (x) { res.appendChild(f(x)); }); }
    function buscar() {
      if (campo.value.trim().length < 2) return; res.textContent = 'Buscando…';
      api('cg_buscar', { q: campo.value.trim() }).then(function (d) {
        res.textContent = '';
        secao('Pessoas', d.pessoas, function (p) { return el('div', { class: 'linha-item' }, [avatar(p.nome, p.avatar_url), el('div', { class: 'quem' }, [el('a', { href: '#/perfil/' + p.slug, class: 'nome', text: p.nome })])]); });
        secao('Empresas e creators', d.paginas, linhaPagina); secao('Grupos', d.grupos, linhaGrupo);
        secao('Produtos do Polaris Mart', d.produtos, function (p) { return el('div', { class: 'linha-item' }, [p.tipo === 'afiliado' ? null : el('a', { class: 'chip', href: '#/comprar/' + encodeURIComponent(p.produto_id), text: 'Comprar' }), el('div', { class: 'quem' }, [el('strong', { text: p.nome }), el('span', { class: 'meta', text: 'US$ ' + p.preco_dolar.toFixed(2).replace('.', ',') + ' · ' + (p.tipo === 'afiliado' ? 'parceiro' : 'Mart') })])]); });
        secao('Publicações', d.publicacoes, cartao);
        if (!res.childNodes.length) res.appendChild(el('p', { class: 'vazio', text: 'Nada encontrado para "' + d.q + '".' }));
      }).catch(falhou);
    }
    moldura(cont); if (q) buscar(); else campo.focus();
  }

  function telaGrupos() {
    var cont = el('div', null, [el('h1', { class: 'titulo', text: 'Grupos e comunidades' })]);
    var nome = el('input', { id: 'gr-nome', placeholder: 'Nome do grupo', required: true, 'aria-label': 'Nome do grupo' }), tema = el('input', { id: 'gr-tema', placeholder: 'Tema (ex.: Gastronomia)', 'aria-label': 'Tema' });
    var priv = el('select', { id: 'gr-priv', 'aria-label': 'Privacidade' }, [el('option', { value: 'publico', text: 'Público' }), el('option', { value: 'privado', text: 'Privado (com aprovação)' })]);
    cont.appendChild(el('details', { class: 'vidro criar' }, [el('summary', { text: '+ Criar grupo' }), el('form', { onsubmit: function (ev) { ev.preventDefault(); api('cg_grupo_criar', { nome: nome.value, tema: tema.value, privacidade: priv.value }).then(function (d) { location.hash = '#/grupo/' + d.grupo.slug; }).catch(falhou); } }, [nome, tema, priv, el('button', { class: 'primario', type: 'submit', text: 'Criar' })])]));
    var meus = el('div'), todos = el('div');
    cont.appendChild(el('h2', { text: 'Meus grupos' })); cont.appendChild(meus); cont.appendChild(el('h2', { text: 'Descobrir' })); cont.appendChild(todos);
    api('cg_grupos_listar', { meus: true }).then(function (d) { if (!d.grupos.length) meus.appendChild(el('p', { class: 'vazio', text: 'Você ainda não participa de nenhum grupo.' })); d.grupos.forEach(function (g) { meus.appendChild(linhaGrupo(g)); }); }).catch(falhou);
    api('cg_grupos_listar', {}).then(function (d) { d.grupos.forEach(function (g) { todos.appendChild(linhaGrupo(g)); }); }).catch(falhou);
    moldura(cont);
  }

  function telaGrupo(id) {
    api('cg_grupo_ver', { grupo: id }).then(function (d) {
      var g = d.grupo, cont = el('div', null, [el('div', { class: 'capa vidro' }, [el('h1', { class: 'titulo', text: g.nome }), el('p', { class: 'fraco', text: (g.tema || 'Comunidade') + ' · ' + g.membros + ' ' + pluraliza(g.membros, 'membro', 'membros') + ' · ' + (g.privacidade === 'privado' ? 'grupo privado' : 'grupo público') }), g.descricao ? el('p', { text: g.descricao }) : null, linhaGrupo(g).lastChild])]);
      if (g.pedidos_pendentes && g.pedidos_pendentes.length) cont.appendChild(el('div', { class: 'vidro pedidos' }, [el('h2', { text: 'Pedidos para entrar' })].concat(g.pedidos_pendentes.map(function (p) {
        return el('div', { class: 'linha-item' }, [avatar(p.nome, p.avatar_url), el('span', { class: 'quem', text: p.nome }), el('button', { class: 'chip', type: 'button', text: 'Aprovar', onclick: function () { api('cg_grupo_membro', { grupo: g.grupo_id, pessoa: p.slug, operacao: 'aprovar' }).then(function () { telaGrupo(id); }).catch(falhou); } }), el('button', { class: 'chip', type: 'button', text: 'Recusar', onclick: function () { api('cg_grupo_membro', { grupo: g.grupo_id, pessoa: p.slug, operacao: 'recusar' }).then(function () { telaGrupo(id); }).catch(falhou); } })]);
      }))));
      if (g.minha_situacao === 'ativo') cont.appendChild(compositor('grupo', g.grupo_id, function () { telaGrupo(id); }));
      cont.appendChild(d.conteudo_visivel ? lista(d.publicacoes, 'Nenhuma publicação ainda.') : el('p', { class: 'vazio', text: 'Este grupo é privado. Peça para participar para ver as publicações.' }));
      moldura(cont);
    }).catch(function (e) { falhou(e); moldura(el('p', { class: 'vazio', text: 'Grupo não encontrado.' })); });
  }

  function telaPaginas() {
    var cont = el('div', null, [el('h1', { class: 'titulo', text: 'Empresas, marcas e creators' })]);
    var nome = el('input', { id: 'pg-nome', placeholder: 'Nome da página', required: true, 'aria-label': 'Nome da página' }), cat = el('input', { id: 'pg-cat', placeholder: 'Categoria (ex.: Confeitaria)', 'aria-label': 'Categoria' });
    var tipo = el('select', { id: 'pg-tipo', 'aria-label': 'Tipo' }, [['empresa', 'Empresa'], ['creator', 'Creator'], ['marca', 'Marca'], ['instituicao', 'Instituição']].map(function (o) { return el('option', { value: o[0], text: o[1] }); }));
    var pgFotoInput = el('input', { type: 'file', id: 'pg-avatar', accept: 'image/*', class: 'oculto' });
    var pgFotoNome = el('span', { class: 'meta', text: 'Foto de perfil da página (opcional)' });
    pgFotoInput.addEventListener('change', function () {
      pgFotoNome.textContent = (pgFotoInput.files && pgFotoInput.files[0]) ? 'Foto selecionada: ' + pgFotoInput.files[0].name : 'Foto de perfil da página (opcional)';
    });
    cont.appendChild(el('details', { class: 'vidro criar' }, [el('summary', { text: '+ Criar página' }), el('form', { onsubmit: function (ev) {
      ev.preventDefault();
      var enviarPg = function (avatarData) {
        var payload = { nome: nome.value, tipo: tipo.value, categoria: cat.value };
        if (avatarData) payload.avatar = avatarData;
        api('cg_pagina_criar', payload).then(function (d) { location.hash = '#/pagina/' + d.pagina.slug; }).catch(falhou);
      };
      if (pgFotoInput.files && pgFotoInput.files[0]) arquivoParaDataUri(pgFotoInput.files[0]).then(enviarPg).catch(falhou);
      else enviarPg(null);
    } }, [nome, tipo, cat, el('div', { class: 'linha' }, [el('label', { class: 'chip', for: 'pg-avatar' }, [ic('imagem'), ' Foto da página']), pgFotoNome, pgFotoInput]), el('button', { class: 'primario', type: 'submit', text: 'Criar' })])]));
    var minhas = el('div'), todas = el('div'); cont.appendChild(el('h2', { text: 'Minhas páginas' })); cont.appendChild(minhas); cont.appendChild(el('h2', { text: 'Descobrir' })); cont.appendChild(todas);
    api('cg_paginas_listar', { minhas: true }).then(function (d) { if (!d.paginas.length) minhas.appendChild(el('p', { class: 'vazio', text: 'Você ainda não tem páginas.' })); d.paginas.forEach(function (p) { minhas.appendChild(linhaPagina(p)); }); }).catch(falhou);
    api('cg_paginas_listar', {}).then(function (d) { d.paginas.forEach(function (p) { todas.appendChild(linhaPagina(p)); }); }).catch(falhou);
    moldura(cont);
  }

  function telaPagina(id) {
    api('cg_pagina_ver', { pagina: id }).then(function (d) {
      var p = d.pagina;
      var trocarFotoPg = null;
      if (p.meu_papel === 'dono' || p.meu_papel === 'admin') {
        var inpPg = el('input', { type: 'file', id: 'pg-edit-av', accept: 'image/*', class: 'oculto' });
        inpPg.addEventListener('change', function () {
          var f = inpPg.files && inpPg.files[0]; if (!f) return;
          arquivoParaDataUri(f).then(function (uri) { return api('cg_pagina_editar', { pagina: p.pagina_id, avatar: uri }); })
            .then(function () { aviso('Foto da página atualizada.'); telaPagina(id); }).catch(falhou);
        });
        trocarFotoPg = el('div', { class: 'linha' }, [el('label', { class: 'chip', for: 'pg-edit-av' }, [ic('imagem'), ' Trocar foto da página']), inpPg]);
      }
      var cont = el('div', null, [el('div', { class: 'capa vidro' + (p.capa_url ? ' com-capa' : ''), style: p.capa_url ? '--capa:url("' + midiaUrl(p.capa_url).replace(/"/g, '') + '")' : null }, [
        avatar(p.nome, p.avatar_url, 'grande'), el('h1', { class: 'titulo' }, [p.nome, p.verificada ? el('span', { class: 'selo-ok', title: 'Página verificada', text: ' ✓' }) : null]),
        el('p', { class: 'fraco', text: (p.categoria || p.tipo) + ' · ' + p.seguidores + ' ' + pluraliza(p.seguidores, 'seguidor', 'seguidores') }), p.descricao ? el('p', { text: p.descricao }) : null,
        p.site ? el('a', { href: p.site, rel: 'noopener nofollow', target: '_blank', text: p.site }) : null, trocarFotoPg, linhaPagina(p).lastChild])]);
      if (p.meu_papel) cont.appendChild(compositor('pagina', p.pagina_id, function () { telaPagina(id); }));
      cont.appendChild(lista(d.publicacoes, 'Nenhuma publicação desta página ainda.'));
      moldura(cont);
    }).catch(function (e) { falhou(e); moldura(el('p', { class: 'vazio', text: 'Página não encontrada.' })); });
  }

  function telaEventos() { api('cg_eventos_listar', {}).then(function (d) { moldura(el('div', null, [el('h1', { class: 'titulo', text: 'Próximos eventos' }), lista(d.eventos, 'Nenhum evento marcado.')])); }).catch(falhou); }

  function telaPerfil(slug) {
    api('cg_perfil_ver', { slug: slug }).then(function (d) {
      var p = d.perfil;
      var seguir = p.sou_eu ? null : el('button', { class: p.eu_sigo ? 'secundario' : 'primario', type: 'button', text: p.eu_sigo ? 'Seguindo' : 'Seguir', onclick: function () {
        api(p.eu_sigo ? 'cg_deixar_de_seguir' : 'cg_seguir', { alvo_tipo: 'pessoa', alvo_id: p.slug }).then(function () { telaPerfil(slug); }).catch(falhou); } });
      var cont = el('div', null, [el('div', { class: 'capa vidro' }, [avatar(p.nome, p.avatar_url, 'grande'), el('h1', { class: 'titulo', text: p.nome }),
        el('p', { class: 'numeros' }, [el('b', { text: String(p.publicacoes) }), ' ' + pluraliza(p.publicacoes, 'publicação', 'publicações') + ' · ', el('b', { text: String(p.seguidores) }), ' ' + pluraliza(p.seguidores, 'seguidor', 'seguidores') + ' · ', el('b', { text: String(p.seguindo) }), ' seguindo · ', el('b', { text: String(p.amigos) }), ' ' + pluraliza(p.amigos, 'amigo', 'amigos')]), seguir])]);
      if (p.sou_eu) {
        var inpMeu = el('input', { type: 'file', id: 'meu-av-up', accept: 'image/*', class: 'oculto' });
        var aplicarFoto = function (corpo) {
          api('salvar_meu_perfil', corpo).then(function (res) {
            if (estado.eu) estado.eu.avatar_url = res.avatar_url || null;
            aviso(corpo.remover_foto ? 'Foto removida.' : 'Foto de perfil atualizada.');
            telaPerfil(slug);
          }).catch(falhou);
        };
        inpMeu.addEventListener('change', function () {
          var f = inpMeu.files && inpMeu.files[0]; if (!f) return;
          arquivoParaDataUri(f).then(function (uri) { aplicarFoto({ foto_base64: uri }); }).catch(falhou);
        });
        var grade = el('div', { class: 'perfil-foto-grade' }, PERFIS_REAIS.map(function (arq, idx) {
          return el('button', { type: 'button', class: 'perfil-foto-op', title: 'Escolher foto real ' + (idx + 1), onclick: function () { aplicarFoto({ avatar_preset: arq }); } }, [
            el('img', { src: '../perfis-reais/' + arq, alt: 'Foto real ' + (idx + 1) })
          ]);
        }));
        cont.appendChild(el('div', { class: 'vidro perfil-foto-painel' }, [
          el('h2', { text: 'Sua foto de perfil real' }),
          el('p', { class: 'meta', text: 'Escolha uma foto real abaixo ou envie sua própria foto do dispositivo.' }),
          el('div', { class: 'linha' }, [
            el('label', { class: 'chip', for: 'meu-av-up' }, [ic('camera'), ' Enviar minha foto']),
            inpMeu,
            p.avatar_url ? el('button', { class: 'chip', type: 'button', text: 'Remover foto', onclick: function () { aplicarFoto({ remover_foto: true }); } }) : null
          ]),
          grade
        ]));
      }
      if (p.paginas.length) { cont.appendChild(el('h2', { text: 'Páginas' })); p.paginas.forEach(function (pg) { cont.appendChild(linhaPagina(pg)); }); }
      if (p.sou_eu) cont.appendChild(el('p', { class: 'fraco', text: 'Suas publicações aparecem no seu feed. Amizades e mensagens continuam no app Stars Polaris (Polaris Community).' }));
      moldura(cont);
    }).catch(function (e) { falhou(e); moldura(el('p', { class: 'vazio', text: 'Perfil não encontrado.' })); });
  }

  var ROTULOS = { novo_seguidor: 'começou a seguir você', novo_seguidor_pagina: 'seguiu a sua página', compartilhamento: 'compartilhou a sua publicação', curtida_cg: 'curtiu a sua publicação', comentario_cg: 'comentou a sua publicação',
    pedido_grupo: 'pediu para entrar no seu grupo', grupo_aprovado: 'aprovou você no grupo', presenca_evento: 'vai ao seu evento', equipe_pagina: 'adicionou você à equipe de uma página', pagina_verificada: 'verificou a sua página',
    patrocinio_aprovado: 'aprovou o seu patrocínio', patrocinio_recusado: 'recusou o seu patrocínio', pedido_amizade: 'pediu amizade', pedido_aceito: 'aceitou a sua amizade', curtida: 'curtiu a sua publicação', comentario: 'comentou a sua publicação', mensagem: 'mandou uma mensagem' };
  function telaNotificacoes() {
    api('cg_notificacoes', {}).then(function (d) {
      var l = el('div', { class: 'lista' }); if (!d.notificacoes.length) l.appendChild(el('p', { class: 'vazio', text: 'Nenhum aviso.' }));
      d.notificacoes.forEach(function (n) { l.appendChild(el('div', { class: 'linha-item' + (n.lida ? '' : ' nova') }, [avatar(n.ator.nome, n.ator && n.ator.avatar_url), el('div', { class: 'quem' }, [el('span', null, [el('strong', { text: n.ator.nome }), ' ' + (ROTULOS[n.tipo] || n.tipo)]), el('span', { class: 'meta', text: quando(n.criado_em) })])])); });
      moldura(el('div', null, [el('h1', { class: 'titulo', text: 'Avisos' }), l]));
      api('cg_notificacoes_lidas', {}).then(function () { estado.naoLidas = 0; }).catch(function () {});
    }).catch(falhou);
  }

  function telaModeracao() {
    if (!estado.admin) { location.hash = '#/'; return; }
    api('cg_moderacao_listar', {}).then(function (d) {
      var cont = el('div', null, [el('h1', { class: 'titulo', text: 'Moderação' }), el('h2', { text: 'Denúncias (' + d.denuncias.length + ')' })]);
      d.denuncias.forEach(function (x) { cont.appendChild(el('div', { class: 'vidro linha-item' }, [el('div', { class: 'quem' }, [el('strong', { text: x.alvo_tipo + ' ' + x.alvo_id }), el('span', { class: 'meta', text: x.motivo + ' — por ' + x.denunciante.nome })]),
        el('button', { class: 'chip', type: 'button', text: 'Procede (remover)', onclick: function () { api('cg_moderacao_decidir', { denuncia_id: x.denuncia_id, procedente: true }).then(telaModeracao).catch(falhou); } }),
        el('button', { class: 'chip', type: 'button', text: 'Não procede', onclick: function () { api('cg_moderacao_decidir', { denuncia_id: x.denuncia_id, procedente: false }).then(telaModeracao).catch(falhou); } })])); });
      cont.appendChild(el('h2', { text: 'Pedidos de patrocínio (' + d.patrocinios.length + ')' }));
      d.patrocinios.forEach(function (c) { cont.appendChild(cartao(c)); cont.appendChild(el('div', { class: 'linha' }, [
        el('button', { class: 'primario pequeno', type: 'button', text: 'Aprovar patrocínio', onclick: function () { api('cg_moderacao_decidir', { patrocinio_id: c.id, aprovar: true }).then(telaModeracao).catch(falhou); } }),
        el('button', { class: 'secundario pequeno', type: 'button', text: 'Recusar', onclick: function () { api('cg_moderacao_decidir', { patrocinio_id: c.id, aprovar: false }).then(telaModeracao).catch(falhou); } })])); });
      moldura(cont);
    }).catch(function (e) {
      if (ehProvaIndisponivel(e)) {
        moldura(el('div', null, [el('h1', { class: 'titulo', text: 'Revisão de provas' }), el('p', { class: 'vazio', text: MSG_PROVA.acao_desconhecida })]));
        return;
      }
      falhou(e);
    });
  }

  /* ---------- prova de localização (fase 2) ---------- */
  var MSG_PROVA = {
    idade_nao_declarada: 'Informe sua data de nascimento para usar esta parte.',
    idade_restrita: 'Esta parte da Community não está disponível para a sua idade.',
    sem_consentimento: 'Aceite o termo de localização para continuar.',
    codigo_expirado: 'Esse código venceu. Gere outro.',
    codigo_usado: 'Esse código já foi usado. Gere outro.',
    codigo_invalido: 'Código inválido. Gere outro.',
    precisao_baixa: 'Ative a localização precisa do aparelho e tente de novo.',
    captura_antiga: 'A foto precisa ser tirada agora, na hora do envio.',
    prova_pendente: 'Você já tem uma prova em revisão. Aguarde a decisão.',
    acao_desconhecida: 'A verificação por Prova de Localização ainda não está ativada neste servidor.'
  };
  function ehProvaIndisponivel(e) {
    var c = e && e.dados && e.dados.codigo;
    return c === 'acao_desconhecida' || (e && e.dados && e.dados.__http === 404);
  }
  function msgProva(e) { var c = e && e.dados && e.dados.codigo; return MSG_PROVA[c] || (e && e.message) || 'Não consegui concluir agora.'; }
  function pararCamera() { if (estado.stream) { estado.stream.getTracks().forEach(function (t) { t.stop(); }); estado.stream = null; } }
  function posicaoAgora() {
    return new Promise(function (ok, falha) {
      if (!navigator.geolocation) return falha(new Error('Este aparelho não informa a posição.'));
      navigator.geolocation.getCurrentPosition(ok, function () { falha(new Error('Permita a localização do navegador para enviar a prova.')); },
        { enableHighAccuracy: true, timeout: 15000, maximumAge: 0 });
    });
  }

  function telaProva() {
    api('cg_prova_minha', {}).then(mostraProva).catch(function (e) {
      if (e && e.dados && e.dados.codigo === 'sem_consentimento') return mostraTermoProva();
      moldura(el('div', null, [el('h1', { class: 'titulo', text: 'Prova de localização' }), el('p', { class: 'vazio', text: ehProvaIndisponivel(e) ? MSG_PROVA.acao_desconhecida : msgProva(e) })]));
    });
  }

  function mostraTermoProva() {
    var aceito = el('input', { type: 'checkbox', id: 'aceito-prova' });
    moldura(el('div', { class: 'vidro' }, [
      el('h1', { class: 'titulo', text: 'Prova de localização' }),
      el('p', { text: 'Com a sua foto e a sua posição, confirmamos que você está na área que informa. A foto e a posição ficam privadas: só a equipe de revisão vê. A comunidade vê apenas o nome do município mais próximo.' }),
      el('p', { text: 'Você pode revogar quando quiser. Ao revogar, a foto e a posição são apagadas e o selo sai do seu perfil.' }),
      el('label', { class: 'linha' }, [aceito, el('span', { text: ' Li e concordo com o termo de localização.' })]),
      el('button', { class: 'primario', type: 'button', text: 'Continuar', onclick: function () {
        if (!aceito.checked) return aviso('Marque que concorda para continuar.', true);
        api('cg_prova_consentir', { aceito: true }).then(telaProva).catch(function (e) { aviso(msgProva(e), true); });
      } })
    ]));
  }

  function mostraProva(d) {
    var provas = d.provas || [];
    var ultima = provas[0];
    var cont = el('div', null, [el('h1', { class: 'titulo', text: 'Prova de localização' })]);
    if (ultima && ultima.estado === 'aprovada') cont.appendChild(el('p', { class: 'vidro', text: 'Local comprovado · ' + ultima.area }));
    else cont.appendChild(el('p', { class: 'vazio', text: 'Você ainda não tem local comprovado.' }));
    if (ultima && ultima.estado === 'em_revisao') cont.appendChild(el('p', { text: 'Sua última prova está em revisão. Enquanto isso, não dá para enviar outra.' }));
    if (ultima && ultima.estado === 'reprovada') cont.appendChild(el('p', { class: 'vazio', text: 'Sua última prova não foi aceita' + (ultima.motivo ? ': ' + ultima.motivo : '.') }));
    if (!ultima || ultima.estado !== 'em_revisao') cont.appendChild(el('button', { class: 'primario', type: 'button', text: 'Enviar foto agora', onclick: function () { location.hash = '#/prova/captura'; } }));
    cont.appendChild(el('button', { class: 'secundario', type: 'button', text: 'Revogar consentimento', onclick: function () {
      if (!confirm('Revogar? A foto e a posição serão apagadas e o selo sai do seu perfil.')) return;
      api('cg_prova_revogar', {}).then(telaProva).catch(function (e) { aviso(msgProva(e), true); });
    } }));
    moldura(cont);
  }

  function telaCapturaProva() {
    api('cg_prova_desafio', {}).then(function (d) {
      var video = el('video', { autoplay: true, playsinline: true, muted: true, 'aria-label': 'Visualização da câmera', style: 'width:100%;border-radius:12px;background:#000' });
      var botao = el('button', { class: 'primario', type: 'button', text: 'Tirar foto e enviar' });
      moldura(el('div', null, [
        el('h1', { class: 'titulo', text: 'Foto do local' }),
        el('p', { class: 'titulo', text: d.codigo, 'aria-label': 'Código do desafio: ' + d.codigo.split('').join(' ') }),
        el('p', { class: 'meta', text: 'Escreva o código num papel e mostre-o na frente da câmera, junto do local. A foto só é aceita tirada agora, pela câmera do app.' }),
        video, botao
      ]));
      navigator.mediaDevices.getUserMedia({ video: { facingMode: { ideal: 'environment' } }, audio: false })
        .then(function (stream) { pararCamera(); estado.stream = stream; video.srcObject = stream; video.play().catch(function () {}); })
        .catch(function () { aviso('Não consegui acessar a câmera. Confira a permissão do navegador.', true); botao.disabled = true; });
      botao.onclick = function () {
        if (!estado.stream || !video.videoWidth) return aviso('A câmera ainda não está pronta.', true);
        botao.disabled = true; botao.textContent = 'Enviando…';
        posicaoAgora().then(function (pos) {
          var f = Math.min(1, 1600 / Math.max(video.videoWidth, video.videoHeight));
          var c = document.createElement('canvas');
          c.width = Math.round(video.videoWidth * f); c.height = Math.round(video.videoHeight * f);
          c.getContext('2d').drawImage(video, 0, 0, c.width, c.height);
          return api('cg_prova_enviar', { codigo: d.codigo, foto: c.toDataURL('image/jpeg', 0.85),
            latitude: pos.coords.latitude, longitude: pos.coords.longitude,
            precisao_m: Math.round(pos.coords.accuracy), capturada_em: Math.floor(Date.now() / 1000) });
        }).then(function () { pararCamera(); aviso('Prova enviada. A equipe vai revisar.'); location.hash = '#/prova'; })
          .catch(function (e) {
            botao.disabled = false; botao.textContent = 'Tirar foto e enviar';
            aviso(msgProva(e), true);
            if (e && e.dados && /^codigo_/.test(e.dados.codigo || '')) telaCapturaProva();
          });
      };
    }).catch(function (e) {
      moldura(el('div', null, [el('h1', { class: 'titulo', text: 'Foto do local' }), el('p', { class: 'vazio', text: ehProvaIndisponivel(e) ? MSG_PROVA.acao_desconhecida : msgProva(e) })]));
      if (e && e.dados && e.dados.codigo === 'sem_consentimento') mostraTermoProva();
    });
  }

  function telaRevisaoProva() {
    if (!estado.admin) { location.hash = '#/'; return; }
    api('cg_prova_fila', {}).then(function (d) {
      var cont = el('div', null, [el('h1', { class: 'titulo', text: 'Revisão de provas' }),
        el('p', { class: 'meta', text: 'Só a revisão vê a foto e a posição. Quem revisa não decide a própria prova.' })]);
      if (!d.provas.length) cont.appendChild(el('p', { class: 'vazio', text: 'Nenhuma prova aguardando revisão.' }));
      d.provas.forEach(function (p) {
        var fotoArea = el('div', null);
        var lugar = p.cidade_proxima ? 'perto de ' + p.cidade_proxima + ' (a ' + Math.round(p.distancia_cidade_m) + ' m da sede)' : 'sem município a até 15 km';
        cont.appendChild(el('div', { class: 'vidro linha-item' }, [
          el('div', { class: 'quem' }, [el('strong', { text: 'Prova ' + p.prova_id.slice(-6) + ' · ' + p.pessoa_slug }),
            el('span', { class: 'meta', text: lugar + ' · precisão ' + p.precisao_m + ' m · enviada ' + quando(p.enviada_em) })]),
          el('button', { class: 'chip', type: 'button', text: 'Ver foto', onclick: function () {
            api('cg_prova_foto', { prova_id: p.prova_id }).then(function (f) {
              fotoArea.textContent = '';
              fotoArea.appendChild(el('img', { src: f.foto, alt: 'Foto enviada para a prova', style: 'max-width:100%;border-radius:12px' }));
            }).catch(falhou);
          } }),
          el('button', { class: 'primario pequeno', type: 'button', text: 'Aprovar', onclick: function () {
            api('cg_prova_decidir', { prova_id: p.prova_id, decisao: 'aprovar' }).then(telaRevisaoProva).catch(falhou); } }),
          el('button', { class: 'secundario pequeno', type: 'button', text: 'Reprovar', onclick: function () {
            var m = prompt('Motivo da reprovação:'); if (!m) return;
            api('cg_prova_decidir', { prova_id: p.prova_id, decisao: 'reprovar', motivo: m }).then(telaRevisaoProva).catch(falhou); } }),
          fotoArea
        ]));
      });
      moldura(cont);
    }).catch(function (e) {
      if (ehProvaIndisponivel(e)) {
        moldura(el('div', null, [el('h1', { class: 'titulo', text: 'Revisão de provas' }), el('p', { class: 'vazio', text: MSG_PROVA.acao_desconhecida })]));
        return;
      }
      falhou(e);
    });
  }

  /* ---------- comércio: comprar, pedidos, admin (Growth fase 6) ---------- */
  var ESTADO_PEDIDO = { aguardando_pagamento: 'Aguardando pagamento', pago: 'Pago', enviado: 'Enviado', concluido: 'Entregue', cancelado: 'Cancelado', reembolsado: 'Reembolsado' };
  function usd(v) { return 'US$ ' + Number(v).toFixed(2).replace('.', ','); }
  function brl(v) { return 'R$ ' + Number(v).toFixed(2).replace('.', ',').replace(/\B(?=(\d{3})+(?!\d))/g, '.'); }
  function chavePedido() { var a = new Uint8Array(12); (window.crypto || window.msCrypto).getRandomValues(a); return 'web-' + Array.prototype.map.call(a, function (x) { return ('0' + x.toString(16)).slice(-2); }).join(''); }
  function seloEstado(e) { return el('span', { class: 'selo estado-' + e, text: ESTADO_PEDIDO[e] || e }); }

  // Vídeo (guardado no site) e fotos do produto, para quem vai comprar.
  function midiasProduto(pr) {
    var vids = pr.videos || [], fotos = pr.galeria || [];
    if (!vids.length && !fotos.length) return null;
    var box = el('div', { class: 'produto-midias' });
    vids.slice(0, 1).forEach(function (v) {
      box.appendChild(el('video', { class: 'produto-video', src: midiaUrl(v.url), poster: v.capa ? midiaUrl(v.capa) : null, controls: true, playsinline: true, preload: 'metadata', 'aria-label': 'Vídeo do produto ' + pr.nome }));
    });
    if (fotos.length) box.appendChild(el('div', { class: 'produto-fotos', role: 'list', 'aria-label': 'Fotos do produto' }, fotos.slice(0, 8).map(function (u, i) {
      return el('img', { role: 'listitem', src: midiaUrl(u), alt: pr.nome + ' — foto ' + (i + 1), loading: 'lazy', referrerpolicy: 'no-referrer' });
    })));
    return box;
  }

  function telaComprar(id) {
    Promise.all([api('cg_mart_ext_ver', { produto_id: id }), api('cg_estoque_livre', { produto_id: id })]).then(function (r) {
      var pr = r[0].produto, livres = {}; r[1].livre.forEach(function (x) { livres[x.variacao_id || ''] = x.livre; });
      var temVar = pr.variacoes && pr.variacoes.length, drop = pr.modelo_entrega === 'dropshipping';
      var sel = temVar ? el('select', { id: 'cp-var', 'aria-describedby': 'cp-disp' }, [el('option', { value: '', text: 'Escolha…' })].concat(pr.variacoes.map(function (v) {
        return el('option', { value: v.id, text: v.nome + (v.preco_adicional_usd ? ' (+' + brl(v.preco_adicional_usd * (Number(pr.cotacao) || 5.1)) + ')' : '') + ' · ' + (livres[v.id] || 0) + ' disponível(is)' }); }))) : null;
      var qtd = el('input', { id: 'cp-qtd', type: 'number', min: '1', max: '10', value: '1', inputmode: 'numeric' });
      var total = el('strong', { class: 'preco', 'aria-live': 'polite' }), disp = el('span', { id: 'cp-disp', class: 'fraco' });
      var botao = el('button', { class: 'primario', type: 'submit', text: 'Fazer pedido' });
      var endereco = pr.precisa_endereco ? formEndereco() : null, cot = Number(pr.cotacao) || 5.1;
      function atualizar() {
        var v = temVar ? pr.variacoes.filter(function (x) { return x.id === sel.value; })[0] : null, n = Math.max(1, Math.min(10, parseInt(qtd.value, 10) || 1));
        var unit = pr.preco_dolar + (v ? Number(v.preco_adicional_usd || 0) : 0), livre = drop ? null : (temVar ? (v ? livres[v.id] || 0 : null) : (livres[''] || 0));
        total.textContent = 'Total: ' + brl(unit * n * cot) + ' (' + usd(unit * n) + ')';
        disp.textContent = drop ? (pr.fornecedor && pr.fornecedor.internacional
            ? 'Enviado do exterior pelo fornecedor em até ' + pr.fornecedor.prazo_dias + ' dias. Compras internacionais podem ter cobrança de impostos de importação na entrega.'
            : 'Enviado pelo fornecedor' + (pr.fornecedor ? ' em até ' + pr.fornecedor.prazo_dias + ' dias' : '')) : livre === null ? 'Escolha uma variação' : livre > 0 ? livre + ' disponível(is)' : 'Sem estoque agora';
        botao.disabled = (temVar && !v) || (!drop && livre !== null && livre < n);
      }
      var form = el('form', { class: 'vidro compra', onsubmit: function (ev) {
        ev.preventDefault(); botao.disabled = true; botao.textContent = 'Enviando…';
        api('cg_pedido_criar', { produto_id: id, variacao_id: temVar ? sel.value : undefined, quantidade: parseInt(qtd.value, 10) || 1, chave: chavePedido(), entrega: endereco ? endereco.valor() : undefined })
          .then(function (d) { location.hash = '#/pedido/' + d.pedido.pedido_id; })
          .catch(function (e) { falhou(e); botao.textContent = 'Fazer pedido'; atualizar(); });
      } }, [
        el('h1', { class: 'titulo', text: pr.nome }),
        midiasProduto(pr),
        pr.descricao ? el('p', { text: pr.descricao }) : null,
        el('p', { class: 'preco', text: brl(pr.preco_dolar * cot) + (temVar ? ' (base)' : '') }),
        temVar ? el('label', { for: 'cp-var', text: 'Variação' }) : null, sel,
        el('label', { for: 'cp-qtd', text: 'Quantidade' }), qtd, disp, total,
        endereco ? endereco.nodo : null,
        el('p', { class: 'fraco', text: (endereco ? 'O fornecedor envia direto para este endereço depois que o pagamento for confirmado. O endereço serve só para esta entrega e é apagado depois. ' : 'O pedido reserva as unidades para você. ')
          + (pr.pix_ligado ? 'Na próxima tela você paga com Pix.' : 'Depois você paga com o saldo do Polaris Bank, quando disponível, ou a equipe confirma o pagamento.') }),
        botao
      ]);
      if (sel) sel.addEventListener('change', atualizar); qtd.addEventListener('input', atualizar); atualizar();
      moldura(form);
    }).catch(falhou);
  }

  function telaPedido(id) {
    api('cg_pedido_ver', { pedido_id: id }).then(function (d) {
      var pe = d.pedido, cont = el('div', { class: 'vidro compra' }, [
        el('h1', { class: 'titulo', text: 'Pedido' }), seloEstado(pe.estado),
        el('p', { text: pe.quantidade + ' × ' + (pe.produto_nome || pe.produto_id) + (pe.variacao_id ? ' (' + pe.variacao_id + ')' : '') }),
        el('p', { class: 'preco', text: brl(pe.valor_brl) }),
        el('p', { class: 'fraco', text: 'Feito ' + quando(pe.criado_em) + (pe.pago_com === 'saldo' ? ' · pago com o saldo do Polaris Bank' : pe.pago_com === 'pix' ? ' · pago com Pix' : pe.pago_com ? ' · pagamento confirmado pela equipe' : '') }),
        pe.motivo ? el('p', { class: 'fraco', text: 'Motivo: ' + pe.motivo }) : null,
        pe.envio ? blocoEnvio(pe) : null
      ]);
      var acoes = el('div', { class: 'linha' });
      if (pe.pode_pagar_pix || (pe.pix && pe.pix.estado === 'pendente' && pe.estado === 'aguardando_pagamento')) cont.appendChild(blocoPix(pe));
      if (pe.pode_pagar_saldo) {
        var pagar = el('button', { class: pe.pode_pagar_pix ? 'secundario' : 'primario', type: 'button', text: 'Pagar com o saldo do Polaris Bank (' + usd(pe.valor_usd) + ')', onclick: function () {
          pagar.disabled = true; pagar.textContent = 'Pagando…';
          api('cg_pedido_pagar_saldo', { pedido_id: id }).then(function () { aviso('Pagamento feito com o seu saldo.'); telaPedido(id); }).catch(function (e) { falhou(e); telaPedido(id); });
        } });
        acoes.appendChild(pagar);
        api('mart_catalogo', {}).then(function (m) { cont.insertBefore(el('p', { class: 'fraco', text: 'Seu saldo: ' + usd(m.saldo_usd || 0) }), acoes); }).catch(function () {});
      } else if (pe.estado === 'aguardando_pagamento' && !pe.pode_pagar_pix) {
        cont.appendChild(el('p', { text: 'As unidades estão reservadas. A equipe confirma o pagamento e você recebe o aviso aqui.' }));
      }
      if (pe.pode_cancelar) acoes.appendChild(el('button', { class: 'secundario', type: 'button', text: 'Cancelar pedido', onclick: function () {
        if (!confirm('Cancelar este pedido? As unidades voltam para a loja.')) return;
        api('cg_pedido_cancelar', { pedido_id: id }).then(function () { aviso('Pedido cancelado.'); telaPedido(id); }).catch(falhou); } }));
      if (pe.estado === 'enviado' && estado.eu && pe.comprador.slug === estado.eu.slug) acoes.appendChild(el('button', { class: 'primario', type: 'button', text: 'Recebi o pedido', onclick: function () {
        api('cg_pedido_concluir', { pedido_id: id }).then(function () { aviso('Obrigado! Pedido concluído.'); telaPedido(id); }).catch(falhou); } }));
      cont.appendChild(acoes);
      cont.appendChild(el('a', { href: estado.admin && pe.comprador.slug !== (estado.eu && estado.eu.slug) ? '#/pedidos/admin' : '#/pedidos', class: 'chip', text: '← Pedidos' }));
      moldura(cont);
    }).catch(falhou);
  }

  function linhaPedido(pe, admin) {
    var acoes = admin ? acoesAdminPedido(pe) : null;
    return el('div', { class: 'vidro linha-item pedido' }, [
      el('div', { class: 'quem' }, [el('a', { href: '#/pedido/' + pe.pedido_id, class: 'nome', text: pe.quantidade + ' × ' + (pe.produto_nome || pe.produto_id) + (pe.variacao_id ? ' (' + pe.variacao_id + ')' : '') }),
        el('span', { class: 'meta', text: brl(pe.valor_brl) + ' · ' + quando(pe.criado_em) + (admin ? ' · ' + pe.comprador.nome : '') + (pe.pago_com === 'pix' ? ' · Pix' : '') })]),
      seloEstado(pe.estado), acoes]);
  }
  function telaPedidos() {
    api('cg_pedidos_listar', {}).then(function (d) {
      var cont = el('div', null, [el('h1', { class: 'titulo', text: 'Meus pedidos' })]);
      if (!d.pedidos.length) cont.appendChild(el('p', { class: 'vazio', text: 'Você ainda não fez pedidos. Os produtos aparecem nas vitrines das publicações e na busca.' }));
      d.pedidos.forEach(function (pe) { cont.appendChild(linhaPedido(pe, false)); });
      moldura(cont);
    }).catch(falhou);
  }
  function acoesAdminPedido(pe) {
    var box = el('div', { class: 'linha' });
    function feito(msg) { return function () { aviso(msg); telaPedidosAdmin(); }; }
    if (pe.estado === 'aguardando_pagamento') box.appendChild(el('button', { class: 'chip', type: 'button', text: 'Confirmar pagamento', onclick: function () {
      var ref = prompt('Referência do pagamento recebido (ex.: id do Pix ou do comprovante):'); if (!ref) return;
      api('cg_pedido_confirmar_pagamento', { pedido_id: pe.pedido_id, pagamento_ref: ref }).then(feito('Pagamento confirmado.')).catch(falhou); } }));
    if (pe.estado === 'pago') box.appendChild(el('button', { class: 'chip', type: 'button', text: 'Marcar enviado', onclick: function () {
      api('cg_pedido_enviar', { pedido_id: pe.pedido_id }).then(feito('Pedido marcado como enviado.')).catch(falhou); } }));
    if (pe.pode_reembolsar) box.appendChild(el('button', { class: 'chip', type: 'button', text: 'Reembolsar', onclick: function () {
      var m = prompt('Motivo do reembolso' + (pe.pago_com === 'saldo' ? ' (o valor volta para o saldo do comprador)' : '') + ':'); if (!m) return;
      api('cg_pedido_reembolsar', { pedido_id: pe.pedido_id, motivo: m }).then(feito('Pedido reembolsado.')).catch(falhou); } }));
    return box;
  }
  function telaPedidosAdmin() {
    if (!estado.admin) { location.hash = '#/pedidos'; return; }
    api('cg_pedidos_listar', { todos: true }).then(function (d) {
      var cont = el('div', null, [el('h1', { class: 'titulo', text: 'Pedidos (admin)' })]);
      var revisao = el('div'); cont.appendChild(revisao);
      api('cg_pedido_pix_revisao', {}).then(function (r) {
        if (!r.itens || !r.itens.length) return;
        revisao.appendChild(el('h2', { text: 'Pix para devolver (' + r.itens.length + ')' }));
        r.itens.forEach(function (x) {
          revisao.appendChild(el('div', { class: 'vidro linha-item pedido' }, [
            el('div', { class: 'quem' }, [el('a', { href: '#/pedido/' + x.pedido_id, class: 'nome', text: brl(x.valor_brl) + ' · pagamento ' + x.payment_id }),
              el('span', { class: 'meta', text: x.motivo + ' · devolva pelo painel do Mercado Pago' })]),
            el('button', { class: 'chip', type: 'button', text: 'Já devolvi', onclick: function () {
              if (!confirm('Confirma que este Pix já foi devolvido pelo Mercado Pago?')) return;
              api('cg_pedido_pix_revisao', { resolver_id: x.id }).then(function () { aviso('Marcado como devolvido.'); telaPedidosAdmin(); }).catch(falhou);
            } })]));
        });
      }).catch(function () {});
      var grupos = [['Aguardando pagamento', ['aguardando_pagamento']], ['A enviar', ['pago']], ['Enviados', ['enviado']], ['Encerrados', ['concluido', 'cancelado', 'reembolsado']]];
      grupos.forEach(function (g) {
        var lista = d.pedidos.filter(function (pe) { return g[1].indexOf(pe.estado) !== -1; });
        cont.appendChild(el('h2', { text: g[0] + ' (' + lista.length + ')' }));
        lista.forEach(function (pe) { cont.appendChild(linhaPedido(pe, true)); });
      });
      moldura(cont);
    }).catch(falhou);
  }

  /* ---------- dropshipping: endereço, envio e painel de fornecedores (Growth fase 6b) ---------- */
  var UFS = 'AC AL AP AM BA CE DF ES GO MA MT MS MG PA PB PR PE PI RJ RN RS RO RR SC SP SE TO'.split(' ');
  var ESTADO_ENVIO = { sem_endereco: 'Falta o endereço', aguardando_aprovacao: 'Aguardando aprovação', pronto: 'Indo ao fornecedor', enviado_ao_fornecedor: 'Com o fornecedor',
    em_transito: 'A caminho', entregue: 'Entregue', falhou: 'Falhou', cancelado: 'Cancelado', cancelamento_pendente: 'Cancelar no fornecedor' };

  function formEndereco() {
    var campos = {}, linhas = [['nome', 'Nome de quem recebe', 'name', 80], ['cpf', 'CPF', 'off', 14], ['telefone', 'Telefone com DDD', 'tel', 15], ['cep', 'CEP', 'postal-code', 9],
      ['logradouro', 'Rua', 'address-line1', 120], ['numero', 'Número', 'off', 20], ['complemento', 'Complemento (opcional)', 'address-line2', 80],
      ['bairro', 'Bairro', 'off', 80], ['cidade', 'Cidade', 'address-level2', 80]];
    var nodo = el('fieldset', { class: 'endereco' }, [el('legend', { text: 'Endereço de entrega' })]);
    linhas.forEach(function (l) {
      campos[l[0]] = el('input', { id: 'en-' + l[0], name: l[0], autocomplete: l[2], maxlength: String(l[3]), required: l[0] !== 'complemento' ? 'required' : null, inputmode: /cpf|cep|telefone/.test(l[0]) ? 'numeric' : null });
      nodo.appendChild(el('label', { for: 'en-' + l[0], text: l[1] })); nodo.appendChild(campos[l[0]]);
    });
    campos.uf = el('select', { id: 'en-uf', name: 'uf', autocomplete: 'address-level1', required: 'required' }, [el('option', { value: '', text: 'Escolha…' })].concat(UFS.map(function (u) { return el('option', { value: u, text: u }); })));
    nodo.appendChild(el('label', { for: 'en-uf', text: 'Estado' })); nodo.appendChild(campos.uf);
    return { nodo: nodo, valor: function () { var v = {}; Object.keys(campos).forEach(function (k) { v[k] = campos[k].value.trim(); }); return v; } };
  }

  function blocoPix(pe) {
    var box = el('div', { class: 'pix' }, [el('h2', { text: 'Pagar com Pix' })]), parar = false, vezes = 0;
    function mostrar(px) {
      box.textContent = ''; box.appendChild(el('h2', { text: 'Pagar com Pix' }));
      box.appendChild(el('p', { class: 'preco', text: brl(px.valor_brl) }));
      if (px.qr_base64) box.appendChild(el('img', { class: 'pix-qr', src: 'data:image/png;base64,' + px.qr_base64, alt: 'QR code do Pix de ' + brl(px.valor_brl), width: '220', height: '220' }));
      var campo = el('input', { class: 'pix-codigo', readonly: 'readonly', value: px.copia_e_cola || '', 'aria-label': 'Pix copia e cola' });
      box.appendChild(campo);
      box.appendChild(el('button', { class: 'primario', type: 'button', text: 'Copiar código Pix', onclick: function () {
        var b = this; campo.select();
        (navigator.clipboard ? navigator.clipboard.writeText(campo.value) : Promise.reject()).then(function () { b.textContent = 'Copiado'; }, function () { document.execCommand('copy'); b.textContent = 'Copiado'; });
      } }));
      var st = el('p', { class: 'fraco', 'aria-live': 'polite', text: 'Abra o app do seu banco, pague e espere aqui: a confirmação chega sozinha.' });
      box.appendChild(st);
      function conferir() {
        if (parar || !document.body.contains(box)) return;
        api('cg_pedido_pix_status', { pedido_id: pe.pedido_id }).then(function (d) {
          if (d.estado_pedido === 'pago' || (d.pix && d.pix.estado === 'pago')) { parar = true; aviso('Pagamento recebido!'); telaPedido(pe.pedido_id); return; }
          if (d.pix && d.pix.estado !== 'pendente') { parar = true; st.textContent = 'Este Pix não vale mais. Gere outro.'; return; }
          if (++vezes < 120) setTimeout(conferir, 5000);
        }).catch(function () { if (++vezes < 120) setTimeout(conferir, 8000); });
      }
      setTimeout(conferir, 4000);
    }
    if (pe.pix && pe.pix.estado === 'pendente') mostrar(pe.pix);
    else {
      box.appendChild(el('p', { class: 'fraco', text: 'Valor em reais pela cotação de hoje. O QR vale por 24 horas.' }));
      var gerar = el('button', { class: 'primario', type: 'button', text: 'Pagar ' + brl(pe.valor_brl) + ' com Pix', onclick: function () {
        gerar.disabled = true; gerar.textContent = 'Gerando o Pix…';
        api('cg_pedido_pix', { pedido_id: pe.pedido_id }).then(function (d) { mostrar(d.pix); }).catch(function (e) { falhou(e); gerar.disabled = false; gerar.textContent = 'Pagar ' + brl(pe.valor_brl) + ' com Pix'; });
      } });
      box.appendChild(gerar);
    }
    return box;
  }

  function blocoEnvio(pe) {
    var e = pe.envio, box = el('div', { class: 'envio' }, [el('h2', { text: 'Entrega' })]);
    if (e.estado) box.appendChild(el('p', null, [el('span', { class: 'selo', text: ESTADO_ENVIO[e.estado] || e.estado })]));
    if (e.destino) box.appendChild(el('p', { class: 'fraco', text: 'Para ' + e.destino }));
    if (e.rastreio) box.appendChild(el('p', { text: 'Rastreio: ' + e.rastreio + (e.transportadora ? ' (' + e.transportadora + ')' : '') }));
    var meu = estado.eu && pe.comprador.slug === estado.eu.slug;
    if (meu && ['aguardando_pagamento', 'pago'].indexOf(pe.estado) !== -1 && (!e.estado || ['sem_endereco', 'aguardando_aprovacao', 'pronto'].indexOf(e.estado) !== -1)) {
      var f = formEndereco(), aberto = !!e.precisa_endereco;
      var form = el('form', { class: 'compra', hidden: !aberto, onsubmit: function (ev) {
        ev.preventDefault();
        api('cg_pedido_entrega_salvar', { pedido_id: pe.pedido_id, entrega: f.valor() }).then(function () { aviso('Endereço salvo.'); telaPedido(pe.pedido_id); }).catch(falhou);
      } }, [f.nodo, el('button', { class: 'primario', type: 'submit', text: 'Salvar endereço' })]);
      if (!aberto) box.appendChild(el('button', { class: 'chip', type: 'button', text: 'Mudar endereço', onclick: function () { form.hidden = false; this.remove(); } }));
      box.appendChild(form);
    }
    return box;
  }

  function telaDropshipping() {
    if (!estado.admin) { location.hash = '#/'; return; }
    var cont = el('div', null, [el('h1', { class: 'titulo', text: 'Fornecedores / Dropshipping' })]);
    var topo = el('div', { class: 'vidro drop-topo' }), fila = el('div'), vitrine = el('div', { class: 'drop-grade' });
    var busca = el('input', { type: 'search', placeholder: 'Buscar no hub (ex.: pet, cozinha)', 'aria-label': 'Buscar produtos do fornecedor' });
    var soVideo = el('input', { type: 'checkbox', id: 'drop-so-video' });
    var ordem = el('select', { 'aria-label': 'Ordenar' }, [['trend', 'Melhores para vender'], ['lucro', 'Maior lucro'], ['margem', 'Maior margem'], ['preco', 'Menor preço']].map(function (o) { return el('option', { value: o[0], text: o[1] }); }));
    var pagina = 1, mais = el('button', { class: 'secundario', type: 'button', text: 'Ver mais', hidden: true, onclick: function () { pagina++; carregarHub(false); } });
    cont.appendChild(topo);
    cont.appendChild(el('h2', { text: 'Fila de envio ao fornecedor' })); cont.appendChild(fila);
    cont.appendChild(el('h2', { text: 'Produtos do hub (Brasil primeiro)' }));
    cont.appendChild(el('form', { class: 'linha drop-filtro', role: 'search', onsubmit: function (ev) { ev.preventDefault(); pagina = 1; carregarHub(true); } }, [busca, ordem, el('label', { for: 'drop-so-video', class: 'drop-check' }, [soVideo, ' Só com vídeo']), el('button', { class: 'chip', type: 'submit', text: 'Filtrar' })]));
    soVideo.addEventListener('change', function () { pagina = 1; carregarHub(true); });
    ordem.addEventListener('change', function () { pagina = 1; carregarHub(true); });
    cont.appendChild(vitrine); cont.appendChild(mais);
    moldura(cont);

    function carregarStatus() {
      api('cg_drop_status', {}).then(function (d) {
        topo.textContent = '';
        var travas = [d.cj_configurada ? (d.cj_sandbox ? 'CJ ligada em SANDBOX (nada é cobrado nem enviado)' : 'CJ ligada') : 'CJ sem chave no config.php',
          d.envio_automatico ? 'envio automático LIGADO' : 'cada envio espera sua aprovação', d.internacional ? 'produtos internacionais LIGADOS' : 'só estoque no Brasil', d.pagar_com_saldo_cj ? 'paga a CJ com o saldo de lá' : 'pedido criado na CJ; você paga no painel dela',
          'margem mínima ' + String(d.margem_minima).replace('.', ',') + '×'];
        topo.appendChild(el('p', { class: 'fraco', text: travas.join(' · ') }));
        d.fornecedores.forEach(function (s) { topo.appendChild(el('p', { text: s.nome + ' (' + s.tipo.replace('_', ' ') + ', ' + s.status + ') · ' + (s.ultima_sincronizacao ? 'última sincronização ' + quando(s.ultima_sincronizacao) + ': ' + (s.ultimo_resultado || '') : 'ainda não sincronizado') })); });
        var sinc = el('button', { class: 'primario', type: 'button', text: 'Sincronizar agora', onclick: function () {
          sinc.disabled = true; sinc.textContent = 'Buscando produtos…';
          api('cg_drop_sincronizar', {}).then(function (d) { aviso((d.resumo && d.resumo.length) ? d.resumo.join(' | ') : 'Sincronização concluída.'); carregarStatus(); pagina = 1; carregarHub(true); }).catch(function (e) { falhou(e); sinc.disabled = false; sinc.textContent = 'Sincronizar agora'; });
        } });
        var novo = el('button', { class: 'secundario', type: 'button', text: 'Adicionar fornecedor nacional (feed)', onclick: function () { formFeed.hidden = !formFeed.hidden; } });
        var diag = el('div', { class: 'drop-diag', 'aria-live': 'polite' });
        var bDiag = el('button', { class: 'secundario', type: 'button', text: 'Diagnóstico da CJ', onclick: function () {
          bDiag.disabled = true; bDiag.textContent = 'Perguntando à CJ…'; diag.textContent = '';
          api('cg_drop_diagnostico', {}).then(function (d) {
            bDiag.disabled = false; bDiag.textContent = 'Diagnóstico da CJ';
            diag.appendChild(el('dl', { class: 'drop-numeros' }, [].concat.apply([], d.linhas.map(function (l) { return [el('dt', { text: l.pergunta }), el('dd', { text: l.resposta })]; }))));
          }).catch(function (e) { falhou(e); bDiag.disabled = false; bDiag.textContent = 'Diagnóstico da CJ'; });
        } });
        var formFeed = formFornecedor();
        topo.appendChild(el('div', { class: 'linha' }, [sinc, bDiag, novo])); topo.appendChild(diag); topo.appendChild(formFeed);
      }).catch(falhou);
    }

    function formFornecedor() {
      var nome = el('input', { id: 'ff-nome', maxlength: '80', required: 'required' }), url = el('input', { id: 'ff-url', type: 'url', placeholder: 'https://…', required: 'required' });
      var tipo = el('select', { id: 'ff-tipo' }, [el('option', { value: 'xml_feed', text: 'XML (padrão Google Merchant)' }), el('option', { value: 'json_feed', text: 'JSON' })]);
      var frete = el('input', { id: 'ff-frete', type: 'number', min: '0', max: '100', step: '0.01', value: '3' }), prazo = el('input', { id: 'ff-prazo', type: 'number', min: '1', max: '60', value: '7' });
      return el('form', { class: 'compra', hidden: true, onsubmit: function (ev) {
        ev.preventDefault();
        api('cg_drop_fornecedor_salvar', { nome: nome.value.trim(), url: url.value.trim(), tipo: tipo.value, frete_padrao_usd: parseFloat(frete.value) || 0, prazo_dias: parseInt(prazo.value, 10) || 7 })
          .then(function () { aviso('Fornecedor salvo. Clique em Sincronizar agora.'); carregarStatus(); }).catch(falhou);
      } }, [el('label', { for: 'ff-nome', text: 'Nome' }), nome, el('label', { for: 'ff-url', text: 'Endereço do feed' }), url, el('label', { for: 'ff-tipo', text: 'Formato' }), tipo,
        el('label', { for: 'ff-frete', text: 'Frete médio por unidade (US$)' }), frete, el('label', { for: 'ff-prazo', text: 'Prazo de entrega (dias)' }), prazo, el('button', { class: 'primario', type: 'submit', text: 'Salvar fornecedor' })]);
    }

    function carregarFila() {
      api('cg_drop_fila_listar', {}).then(function (d) {
        fila.textContent = '';
        if (!d.fila.length) { fila.appendChild(el('p', { class: 'vazio', text: 'Nenhum pedido de dropshipping pago ainda.' })); return; }
        d.fila.forEach(function (f) {
          var acoes = el('div', { class: 'linha' });
          if (f.estado === 'aguardando_aprovacao' || f.estado === 'falhou') acoes.appendChild(el('button', { class: 'chip', type: 'button', text: f.estado === 'falhou' ? 'Tentar de novo' : 'Aprovar envio', onclick: function () {
            this.disabled = true;
            api('cg_drop_fila_aprovar', { id: f.id }).then(function (r) { aviso(r.ordem.estado === 'enviado_ao_fornecedor' ? 'Pedido enviado ao fornecedor.' : 'Aprovado. ' + (r.ordem.ultimo_erro || 'Vai na próxima rodada.')); carregarFila(); }).catch(falhou);
          } }));
          if (f.estado === 'pronto' || (f.estado === 'enviado_ao_fornecedor' && !f.rastreio)) acoes.appendChild(el('button', { class: 'chip', type: 'button', text: 'Informar pedido e rastreio', onclick: function () {
            var n = prompt('Número do pedido no fornecedor:', f.external_order_id || ''); if (!n) return;
            var t = prompt('Código de rastreio (deixe vazio se ainda não tem):', '') || '';
            api('cg_drop_fila_marcar_enviado', { id: f.id, numero_pedido_fornecedor: n, rastreio: t || undefined }).then(function () { aviso('Envio registrado.'); carregarFila(); }).catch(falhou);
          } }));
          fila.appendChild(el('div', { class: 'vidro linha-item pedido' }, [
            el('div', { class: 'quem' }, [el('a', { href: '#/pedido/' + f.pedido_id, class: 'nome', text: f.quantidade + ' × ' + (f.produto || '') }),
              el('span', { class: 'meta', text: [f.fornecedor, f.valor_usd !== null ? 'venda ' + usd(f.valor_usd) : null, f.custo_real_usd !== null ? 'custo ' + usd(f.custo_real_usd) : null, f.destino, f.rastreio ? 'rastreio ' + f.rastreio : null, f.ultimo_erro].filter(Boolean).join(' · ') })]),
            el('span', { class: 'selo', text: ESTADO_ENVIO[f.estado] || f.estado }), acoes]));
        });
      }).catch(falhou);
    }

    function carregarHub(limpar) {
      api('cg_drop_hub_listar', { ordem: ordem.value, busca: busca.value.trim() || undefined, pagina: pagina, so_video: soVideo.checked || undefined }).then(function (d) {
        if (limpar) vitrine.textContent = '';
        if (!d.itens.length && pagina === 1) vitrine.appendChild(el('p', { class: 'vazio', text: 'Nenhum produto no hub ainda. Coloque a chave da CJ no config.php e clique em Sincronizar agora.' }));
        if (d.itens.some(function (h) { return h.internacional; }) && pagina === 1 && !vitrine.querySelector('.drop-aviso-int')) vitrine.parentNode.insertBefore(el('p', { class: 'fraco drop-aviso-int', text: 'Produtos "Internacional" saem do exterior: prazo maior e o cliente pode pagar imposto de importação na entrega. Os do Brasil aparecem primeiro.' }), vitrine);
        d.itens.forEach(function (h) { vitrine.appendChild(cartaoHub(h, d.margem_minima)); });
        mais.hidden = d.itens.length < 30;
      }).catch(falhou);
    }

    function cartaoHub(h, margemMin) {
      var c = el('article', { class: 'vidro drop-item' });
      function montar() {
        c.textContent = '';
        if (h.imagem) c.appendChild(el('img', { src: h.imagem, alt: '', loading: 'lazy', referrerpolicy: 'no-referrer' }));
        c.appendChild(el('span', { class: 'selo ' + (h.internacional ? 'selo-int' : 'selo-br'), text: h.selo }));
        if (h.tem_video) c.appendChild(el('span', { class: 'selo selo-video' }, [ic('video', 14), ' Vídeo']));
        c.appendChild(el('h3', { text: h.titulo }));
        c.appendChild(el('dl', { class: 'drop-numeros' }, [
          el('dt', { text: 'Custo + frete' }), el('dd', { text: usd(h.custo_usd + h.frete_usd) }),
          el('dt', { text: 'Preço sugerido' }), el('dd', { class: 'preco', text: usd(h.preco_sugerido_usd) + (h.preco_sugerido_brl ? ' · ' + brl(h.preco_sugerido_brl) : '') }),
          el('dt', { text: 'Lucro estimado' }), el('dd', { class: 'lucro', text: usd(h.lucro_estimado_usd) + (h.margem_x ? ' (' + String(h.margem_x).replace('.', ',') + '×)' : '') })]));
        c.appendChild(el('p', { class: 'fraco', text: [h.estoque + ' em estoque', h.prazo_dias ? 'entrega ' + h.prazo_dias + ' dias' : null, h.nota !== null ? 'nota ' + String(h.nota).replace('.', ',') + ' (' + h.avaliacoes + ')' : null, h.categoria].filter(Boolean).join(' · ') }));
        if (!h.importado_como) {
          c.appendChild(el('button', { class: 'primario', type: 'button', text: 'Importar para meu Mart', onclick: function () {
            this.disabled = true; this.textContent = 'Importando…';
            api('cg_drop_importar', { hub_product_id: h.id }).then(function (d) { h.importado_como = d.produto_id; h.preco_minimo_usd = d.preco_minimo_usd; aviso('Importado como rascunho' + (d.video ? ' · ' + d.video.texto : '') + '. Ajuste o preço e publique.'); montar(); editor(); }).catch(function (e) { falhou(e); montar(); });
          } }));
        } else {
          c.appendChild(el('p', { class: 'fraco', text: h.publicado ? 'À venda no seu Mart' : 'Rascunho no seu Mart' }));
          c.appendChild(el('button', { class: 'chip', type: 'button', text: h.publicado ? 'Mudar preço ou tirar da venda' : 'Ajustar preço e publicar', onclick: editor }));
          c.appendChild(el('button', { class: 'chip', type: 'button', text: 'Buscar vídeo', onclick: function () {
            var b = this; b.disabled = true; b.textContent = 'Buscando vídeo…';
            api('cg_drop_video_buscar', { produto_id: h.importado_como }).then(function (d) { aviso(d.texto); b.textContent = d.video ? 'Vídeo no produto' : 'Buscar vídeo'; b.disabled = !!d.video; })
              .catch(function (e) { falhou(e); b.disabled = false; b.textContent = 'Buscar vídeo'; });
          } }));
        }
      }
      function editor() {
        var minimo = h.preco_minimo_usd || Math.ceil((h.custo_usd + h.frete_usd) * margemMin * 100) / 100;
        var preco = el('input', { type: 'number', step: '0.01', min: String(minimo), value: String(h.preco_sugerido_usd), 'aria-label': 'Preço de venda em dólar' });
        var lucro = el('p', { class: 'lucro', 'aria-live': 'polite' });
        function calc() { var v = parseFloat(preco.value) || 0; lucro.textContent = 'O cliente paga ' + brl(v * (h.cotacao || 5.1)) + ' · lucro por unidade: ' + usd(v - h.custo_usd - h.frete_usd) + (v < minimo ? ' · abaixo do mínimo (' + usd(minimo) + ')' : ''); }
        preco.addEventListener('input', calc); calc();
        var box = el('div', { class: 'drop-editor' }, [el('label', { text: 'Preço de venda (US$)' }), preco, lucro,
          el('div', { class: 'linha' }, [
            el('button', { class: 'primario', type: 'button', text: h.publicado ? 'Salvar preço' : 'Publicar no Mart', onclick: function () {
              api('cg_drop_publicar', { produto_id: h.importado_como, preco_usd: parseFloat(preco.value), publicar: true }).then(function (d) { h.publicado = true; h.preco_sugerido_usd = d.preco_usd; aviso('Publicado por ' + usd(d.preco_usd) + '.'); montar(); }).catch(falhou);
            } }),
            h.publicado ? el('button', { class: 'secundario', type: 'button', text: 'Tirar da venda', onclick: function () {
              api('cg_drop_publicar', { produto_id: h.importado_como, publicar: false }).then(function () { h.publicado = false; aviso('Fora da venda.'); montar(); }).catch(falhou);
            } }) : null])]);
        var antigo = c.querySelector('.drop-editor'); if (antigo) antigo.remove();
        c.appendChild(box); preco.focus();
      }
      montar();
      return c;
    }

    carregarStatus(); carregarFila(); carregarHub(true);
  }

  /* ---------- rotas ---------- */
  function rotear() {
    var h = location.hash || '#/', m;
    pararCamera();
    window.scrollTo(0, 0);
    if (h === '#/explorar/mapa') return telaMapa();
    if ((m = h.match(/^#\/explorar(?:\?q=(.*))?$/))) return telaExplorar(m[1] ? decodeURIComponent(m[1]) : '');
    if ((m = h.match(/^#\/grupo\/(.+)$/))) return telaGrupo(decodeURIComponent(m[1]));
    if ((m = h.match(/^#\/pagina\/(.+)$/))) return telaPagina(decodeURIComponent(m[1]));
    if ((m = h.match(/^#\/perfil\/(.+)$/))) return telaPerfil(decodeURIComponent(m[1]));
    if (h === '#/grupos') return telaGrupos(); if (h === '#/paginas') return telaPaginas(); if (h === '#/eventos') return telaEventos();
    if (h === '#/notificacoes') return telaNotificacoes(); if (h === '#/moderacao') return telaModeracao();
    if (h === '#/prova') return telaProva(); if (h === '#/prova/captura') return telaCapturaProva();
    if (h === '#/revisao-prova') return telaRevisaoProva();
    if ((m = h.match(/^#\/comprar\/(.+)$/))) return telaComprar(decodeURIComponent(m[1]));
    if ((m = h.match(/^#\/pedido\/(.+)$/))) return telaPedido(decodeURIComponent(m[1]));
    if (h === '#/pedidos/admin') return telaPedidosAdmin();
    if (h === '#/dropshipping') return telaDropshipping();
    if (h === '#/pedidos') return telaPedidos();
    return telaFeed();
  }

  function iniciar() {
    if (!token()) return telaEntrar();
    api('usuarios', {}).then(function (u) {
      estado.admin = !!(u.admin || u.master);
      return api('cg_perfil_ver', {}).then(function (d) { estado.eu = d.perfil; });
    }).then(function () { return api('cg_notificacoes', {}).then(function (d) { estado.naoLidas = d.nao_lidas; }).catch(function () {}); })
      .then(function () { window.addEventListener('hashchange', rotear); rotear(); })
      .catch(function (e) {
        if (e && e.dados && e.dados.codigo === 'crianca') { app.textContent = ''; app.appendChild(el('main', { class: 'tela-entrar', id: 'conteudo' }, [el('div', { class: 'vidro entrar' }, [el('h1', { class: 'titulo', text: 'Polaris Community' }), el('p', { text: 'A rede social não está disponível nesta conta.' })])])); return; }
        falhou(e);
      });
  }
  iniciar();
})();
