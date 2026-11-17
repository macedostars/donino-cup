/* STARS POLARIS — TEMAS DOS SATÉLITES (Studio, Revenue, Community, Comando).
   Define html[data-tema] e html[data-modo] com a mesma regra do app: padrão Gelo Polar em lua (escuro),
   escolha guardada por conta (polaris_tema_<token>, polaris_modo_<token>). Sem token, vale o padrão.
   Carregar no <head>, sem defer, depois de temas-tokens.css, para a primeira pintura já sair no tema certo.
   Não depende de nenhum framework. Expõe window.PolarisTemasSat. */
(function () {
  'use strict';
  if (window.PolarisTemasSat) return;

  var TEMAS = ['claro', 'gelo_polar', 'estelar_dourada', 'aurora', 'neon_synth', 'holograma', 'vermelho_igneo'];
  var NOMES = {
    claro: 'Claro', gelo_polar: 'Gelo Polar', estelar_dourada: 'Estelar Dourada', aurora: 'Aurora',
    neon_synth: 'Neon Synth', holograma: 'Holograma', vermelho_igneo: 'Vermelho Ígneo'
  };
  var PADRAO = { tema: 'gelo_polar', modo: 'lua' };
  var raiz = document.documentElement;

  function token() {
    try { return localStorage.getItem('polaris_access_token') || ''; } catch (e) { return ''; }
  }

  // mesma regra do app: sem tema salvo, quem tinha o "dark"/"light" antigo cai no Claro; sem modo, "light" = sol
  function ler() {
    try {
      var tk = token();
      var tema = localStorage.getItem('polaris_tema_' + tk);
      var modo = localStorage.getItem('polaris_modo_' + tk);
      var antigo = localStorage.getItem('polaris_theme');
      if (TEMAS.indexOf(tema) < 0) tema = antigo ? 'claro' : PADRAO.tema;
      if (modo !== 'sol' && modo !== 'lua') modo = antigo === 'light' ? 'sol' : PADRAO.modo;
      return { tema: tema, modo: modo };
    } catch (e) {
      return { tema: PADRAO.tema, modo: PADRAO.modo };
    }
  }

  function aplicar(k) {
    raiz.setAttribute('data-tema', k.tema);
    raiz.setAttribute('data-modo', k.modo);
  }

  function definir(tema, modo) {
    if (TEMAS.indexOf(tema) < 0) return false;
    if (modo !== 'sol' && modo !== 'lua') modo = PADRAO.modo;
    try {
      var tk = token();
      localStorage.setItem('polaris_tema_' + tk, tema);
      localStorage.setItem('polaris_modo_' + tk, modo);
    } catch (e) { /* aba privada: a escolha vale só nesta aba */ }
    aplicar({ tema: tema, modo: modo });
    document.dispatchEvent(new CustomEvent('polaris:tema', { detail: { tema: tema, modo: modo } }));
    return true;
  }

  // conteúdo compartilhado (guias, PDF, link público) fica sempre em Gelo Polar, como no app
  function fixar(tema, modo) {
    aplicar({ tema: tema || PADRAO.tema, modo: modo || PADRAO.modo });
  }

  // monta o seletor: escolha de tema (7 opções) + modo claro/escuro
  function montarSeletor(alvo) {
    if (!alvo) return null;
    var atual = ler();
    var wrap = document.createElement('div');
    wrap.className = 'tema-seletor';

    var rotulo = document.createElement('label');
    rotulo.textContent = 'Tema';
    var sel = document.createElement('select');
    TEMAS.forEach(function (t) {
      var o = document.createElement('option');
      o.value = t;
      o.textContent = NOMES[t];
      if (t === atual.tema) o.selected = true;
      sel.appendChild(o);
    });
    rotulo.appendChild(sel);

    var grupo = document.createElement('div');
    grupo.setAttribute('role', 'group');
    grupo.setAttribute('aria-label', 'Modo');
    var botoes = {};
    [['sol', 'Claro'], ['lua', 'Escuro']].forEach(function (par) {
      var b = document.createElement('button');
      b.type = 'button';
      b.textContent = par[1];
      b.addEventListener('click', function () { definir(sel.value, par[0]); marcar(); });
      botoes[par[0]] = b;
      grupo.appendChild(b);
    });

    function marcar() {
      var m = raiz.getAttribute('data-modo') || PADRAO.modo;
      Object.keys(botoes).forEach(function (k) { botoes[k].setAttribute('aria-pressed', k === m ? 'true' : 'false'); });
    }
    sel.addEventListener('change', function () { definir(sel.value, raiz.getAttribute('data-modo') || PADRAO.modo); });
    document.addEventListener('polaris:tema', marcar);

    wrap.appendChild(rotulo);
    wrap.appendChild(grupo);
    alvo.appendChild(wrap);
    marcar();
    return wrap;
  }

  aplicar(ler());
  window.addEventListener('storage', function () { aplicar(ler()); });

  window.PolarisTemasSat = {
    TEMAS: TEMAS, NOMES: NOMES, PADRAO: PADRAO,
    ler: ler, definir: definir, fixar: fixar, montarSeletor: montarSeletor
  };
})();
