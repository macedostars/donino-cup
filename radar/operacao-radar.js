/*
 * Operação Radar — primeira versão (missão de treino).
 *
 * Dados SINTÉTICOS apenas: nenhum alvo corresponde a pessoa, conta ou aparelho real.
 * Este módulo não lê a API do radar (/api/radar_telemetria.php). O ranking fica no
 * navegador (localStorage) e serve só para comparar operadores neste aparelho.
 *
 * Uso no navegador:  OperacaoRadar.montar(elemento, { nomeOperador: 'Operador' })
 * Testes (Node):     node --test docs/auditoria/operacao-radar/operacao-radar.test.js
 */
(function (raiz) {
  'use strict';

  var CHAVE_PLACAR = 'operacaoRadar.placar';
  var PONTOS_CLASSE = 100;      // classificou certo
  var PONTOS_PROVA = 50;        // e apontou a prova certa
  var BONUS_MAX = 50;           // resposta rápida (só com classe e prova certas)
  var PENALIDADE_ERRO = 50;     // classe errada: alarme falso

  // Missão 1. Cada alvo tem a classe certa, a prova certa (uma das três camadas do radar)
  // e um motivo que aparece depois da missão.
  var MISSAO = {
    id: 'm1-perimetro-centro-sul',
    titulo: 'Perímetro Centro-Sul',
    tempoLimiteSeg: 90,
    janelaBonusSeg: 30,
    provas: {
      perimetro: 'Zona de Segurança / Perímetro',
      vetor: 'Trilha de Vetores de Deslocamento',
      trafego: 'Sensor de Tráfego e Radar Fixo'
    },
    alvos: [
      {
        id: 'A1', codigo: 'Alfa-1', tipo: 'Viatura tática',
        dados: ['Transponder ativo', 'Dentro do perímetro', 'Rota de patrulha registrada'],
        classe: 'aliado', prova: 'perimetro',
        motivo: 'Transponder ativo e rota de patrulha dentro do perímetro: é da equipe.'
      },
      {
        id: 'A2', codigo: 'Bravo-2', tipo: 'Veículo sem identificação',
        dados: ['Sem transponder', 'Entrou no perímetro há 4 min', 'Parado há 20 min'],
        classe: 'ameaca', prova: 'perimetro',
        motivo: 'Entrou no perímetro sem transponder e ficou parado: comportamento de ameaça.'
      },
      {
        id: 'A3', codigo: 'Charlie-3', tipo: 'Drone de inspeção',
        dados: ['Plano de voo autorizado', 'Trajetória constante', 'Fora do perímetro'],
        classe: 'aliado', prova: 'vetor',
        motivo: 'A trajetória segue o plano de voo autorizado: a prova está no vetor de deslocamento.'
      },
      {
        id: 'A4', codigo: 'Delta-4', tipo: 'Caminhão de entrega',
        dados: ['Transponder ativo', 'Fora do perímetro', 'Rota comercial no sensor de tráfego'],
        classe: 'neutro', prova: 'trafego',
        motivo: 'Rota comercial registrada pelo sensor de tráfego, fora do perímetro: neutro.'
      },
      {
        id: 'A5', codigo: 'Echo-5', tipo: 'Sinal móvel',
        dados: ['Velocidade acima do normal', 'Desvio de rota', 'Rumo ao heliponto'],
        classe: 'ameaca', prova: 'vetor',
        motivo: 'O vetor mostra desvio de rota e rumo ao heliponto em alta velocidade: ameaça.'
      }
    ]
  };

  var CLASSES = { aliado: 'Aliado', neutro: 'Neutro', ameaca: 'Ameaça' };

  // Pontuação de uma resposta. Função pura: sem relógio, sem DOM.
  function pontuar(alvo, classe, prova, segundos, janelaSeg) {
    if (classe !== alvo.classe) {
      return { pontos: -PENALIDADE_ERRO, classeOk: false, provaOk: false, bonus: 0 };
    }
    var provaOk = prova === alvo.prova;
    if (!provaOk) {
      return { pontos: PONTOS_CLASSE, classeOk: true, provaOk: false, bonus: 0 };
    }
    var fator = Math.max(0, 1 - segundos / janelaSeg);
    var bonus = Math.round(BONUS_MAX * fator);
    return { pontos: PONTOS_CLASSE + PONTOS_PROVA + bonus, classeOk: true, provaOk: true, bonus: bonus };
  }

  // Sessão de uma missão. O relógio é injetado para o teste poder controlar o tempo.
  function criarSessao(missao, agora) {
    var inicio = null;
    var respostas = {};
    function decorrido() { return inicio === null ? 0 : (agora() - inicio) / 1000; }
    function restante() { return Math.max(0, missao.tempoLimiteSeg - decorrido()); }
    return {
      iniciar: function () { inicio = agora(); respostas = {}; },
      decorrido: decorrido,
      iniciada: function () { return inicio !== null; },
      restante: restante,
      respostas: function () { return respostas; },
      responder: function (id, classe, prova) {
        if (inicio === null || restante() <= 0) return null;
        if (respostas[id]) return respostas[id];
        var alvo = missao.alvos.filter(function (a) { return a.id === id; })[0];
        if (!alvo) return null;
        var seg = decorrido();
        var r = pontuar(alvo, classe, prova, seg, missao.janelaBonusSeg);
        respostas[id] = { id: id, classe: classe, prova: prova, segundos: Math.round(seg * 10) / 10, pontos: r.pontos, classeOk: r.classeOk, provaOk: r.provaOk, bonus: r.bonus };
        return respostas[id];
      },
      encerrada: function () {
        return inicio !== null && (restante() <= 0 || Object.keys(respostas).length === missao.alvos.length);
      },
      resumo: function () {
        var ids = Object.keys(respostas);
        var soma = ids.reduce(function (t, k) { return t + respostas[k].pontos; }, 0);
        var acertos = ids.filter(function (k) { return respostas[k].classeOk && respostas[k].provaOk; }).length;
        return {
          pontos: Math.max(0, soma),
          acertos: acertos,
          total: missao.alvos.length,
          semResposta: missao.alvos.length - ids.length
        };
      }
    };
  }

  // Ranking local (este navegador). Falha silenciosa se o armazenamento estiver bloqueado.
  function lerPlacar(armazenamento) {
    try {
      var bruto = armazenamento && armazenamento.getItem(CHAVE_PLACAR);
      var lista = bruto ? JSON.parse(bruto) : [];
      return Array.isArray(lista) ? lista : [];
    } catch (e) { return []; }
  }
  function salvarPlacar(armazenamento, entrada) {
    var lista = lerPlacar(armazenamento);
    lista.push(entrada);
    lista.sort(function (a, b) { return b.pontos - a.pontos; });
    lista = lista.slice(0, 5);
    try { armazenamento && armazenamento.setItem(CHAVE_PLACAR, JSON.stringify(lista)); } catch (e) {}
    return lista;
  }

  function esc(s) {
    return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) {
      return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
    });
  }

  var ESTILO = [
    '.opr{font-family:"Share Tech Mono",monospace;color:#d7fff0;background:rgba(3,10,18,.96);border:1px solid rgba(0,255,136,.35);border-radius:8px;padding:14px;max-width:440px;width:100%;box-sizing:border-box;}',
    '.opr h2{margin:0 0 4px;font-size:15px;color:#00ff88;letter-spacing:.04em;}',
    '.opr .opr-tag{display:inline-block;font-size:10px;color:#fbbf24;border:1px solid #fbbf24;border-radius:4px;padding:1px 6px;margin-bottom:8px;}',
    '.opr .opr-barra{display:flex;justify-content:space-between;font-size:12px;margin:6px 0 10px;}',
    '.opr .opr-alvo{border:1px solid rgba(255,255,255,.12);border-radius:6px;padding:8px;margin-bottom:8px;}',
    '.opr .opr-alvo b{color:#fff;}',
    '.opr .opr-dados{font-size:11px;color:#93c5b0;margin:4px 0;}',
    '.opr button{font:inherit;font-size:12px;color:#fff;background:rgba(255,255,255,.06);border:1px solid rgba(255,255,255,.22);border-radius:5px;padding:5px 9px;margin:3px 3px 0 0;cursor:pointer;}',
    '.opr button:focus-visible{outline:2px solid #00ff88;outline-offset:2px;}',
    '.opr button[disabled]{opacity:.45;cursor:default;}',
    '.opr .opr-principal{background:#00ff88;color:#031a10;border-color:#00ff88;font-weight:700;}',
    '.opr .opr-escolhido{border-color:#00ff88;background:rgba(0,255,136,.18);}',
    '.opr .opr-ok{color:#00ff88;}.opr .opr-erro{color:#f87171;}',
    '.opr input{font:inherit;background:#06121c;color:#fff;border:1px solid rgba(255,255,255,.25);border-radius:4px;padding:4px 6px;width:150px;}',
    '.opr ol{padding-left:18px;font-size:12px;}',
    '@media (pointer:coarse){.opr button{min-height:44px;padding:8px 12px;}}'
  ].join('');

  function injetarEstilo(doc) {
    if (doc.getElementById('opr-estilo')) return;
    var s = doc.createElement('style');
    s.id = 'opr-estilo';
    s.textContent = ESTILO;
    doc.head.appendChild(s);
  }

  // Monta a missão dentro de um elemento. Retorna um controle com destruir().
  function montar(elemento, opcoes) {
    opcoes = opcoes || {};
    var doc = elemento.ownerDocument;
    var agora = opcoes.agora || function () { return Date.now(); };
    var armazenamento = opcoes.armazenamento === undefined ? (raiz.localStorage || null) : opcoes.armazenamento;
    var missao = opcoes.missao || MISSAO;
    var sessao = criarSessao(missao, agora);
    var escolhaClasse = {};   // id -> classe escolhida, antes de escolher a prova
    var relogio = null;
    var nomeOperador = opcoes.nomeOperador || 'Operador';
    var resultadoSalvo = false;

    injetarEstilo(doc);
    elemento.classList.add('opr');

    function parar() { if (relogio) { clearInterval(relogio); relogio = null; } }

    function finalizar() {
      parar();
      desenhar();
    }

    function tick() {
      if (sessao.encerrada()) { finalizar(); return; }
      var t = elemento.querySelector('[data-opr="tempo"]');
      if (t) t.textContent = Math.ceil(sessao.restante()) + ' s';
    }

    function iniciar() {
      sessao.iniciar();
      escolhaClasse = {};
      resultadoSalvo = false;
      parar();
      if (opcoes.intervalo !== false) relogio = setInterval(tick, 250);
      desenhar();
    }

    function responderProva(id, prova) {
      var classe = escolhaClasse[id];
      if (!classe) return;
      sessao.responder(id, classe, prova);
      delete escolhaClasse[id];
      if (sessao.encerrada()) finalizar(); else desenhar();
    }

    function escolherClasse(id, classe) {
      escolhaClasse[id] = classe;
      desenhar();
    }

    function desenhar() {
      var r = sessao.resumo();
      var iniciada = sessao.iniciada();
      var emCurso = iniciada && !sessao.encerrada();
      var html = '<h2>OPERAÇÃO RADAR · ' + esc(missao.titulo) + '</h2>' +
        '<span class="opr-tag">TREINO · DADOS SINTÉTICOS</span>';

      if (!iniciada) {
        html += '<p style="font-size:12px;margin:6px 0 10px;">Classifique cinco alvos em ' + missao.tempoLimiteSeg +
          ' s. Para cada alvo, escolha <b>Aliado, Neutro ou Ameaça</b> e depois a prova que sustenta a decisão. Resposta rápida rende bônus; alarme falso desconta.</p>' +
          '<button class="opr-principal" data-opr="iniciar">Iniciar missão</button>';
      } else if (emCurso) {
        html += '<div class="opr-barra"><span>Respondidos: ' + Object.keys(sessao.respostas()).length + '/' + missao.alvos.length +
          '</span><span>Tempo: <b data-opr="tempo">' + Math.ceil(sessao.restante()) + ' s</b></span><span>Pontos: ' + r.pontos + '</span></div>';
        missao.alvos.forEach(function (a) {
          var resp = sessao.respostas()[a.id];
          html += '<div class="opr-alvo"><b>' + esc(a.codigo) + '</b> · ' + esc(a.tipo) + '<div class="opr-dados">' + a.dados.map(esc).join(' · ') + '</div>';
          if (resp) {
            html += '<div class="' + (resp.classeOk ? 'opr-ok' : 'opr-erro') + '">Respondido: ' + CLASSES[resp.classe] + ' · ' + (resp.pontos >= 0 ? '+' : '') + resp.pontos + ' pts</div>';
          } else {
            var classeAtual = escolhaClasse[a.id];
            html += '<div>Classe: ' + Object.keys(CLASSES).map(function (k) {
              return '<button data-opr="classe" data-id="' + a.id + '" data-classe="' + k + '"' + (classeAtual === k ? ' class="opr-escolhido"' : '') + '>' + CLASSES[k] + '</button>';
            }).join('') + '</div>';
            if (classeAtual) {
              html += '<div>Prova: ' + Object.keys(missao.provas).map(function (p) {
                return '<button data-opr="prova" data-id="' + a.id + '" data-prova="' + p + '">' + esc(missao.provas[p]) + '</button>';
              }).join('') + '</div>';
            }
          }
          html += '</div>';
        });
      } else {
        html += '<div class="opr-barra"><span>Pontos: <b>' + r.pontos + '</b></span><span>Acertos: ' + r.acertos + '/' + r.total +
          '</span><span>Sem resposta: ' + r.semResposta + '</span></div><ol>';
        missao.alvos.forEach(function (a) {
          var resp = sessao.respostas()[a.id];
          var status = !resp ? 'sem resposta' : (resp.classeOk && resp.provaOk ? 'acertou' : (resp.classeOk ? 'classe certa, prova errada' : 'erro'));
          html += '<li><b>' + esc(a.codigo) + '</b> (' + CLASSES[a.classe] + ', prova: ' + esc(missao.provas[a.prova]) + ') — ' + status + '. ' + esc(a.motivo) + '</li>';
        });
        html += '</ol>';
        if (!resultadoSalvo) {
          html += '<p style="font-size:12px;margin:8px 0 4px;">Nome no ranking deste aparelho: <input data-opr="nome" maxlength="20" value="' + esc(nomeOperador) + '"> ' +
            '<button data-opr="salvar">Salvar</button></p>';
        }
        html += '<div style="font-size:12px;margin:6px 0;"><b>Ranking neste aparelho</b><ol>' +
          lerPlacar(armazenamento).map(function (e) { return '<li>' + esc(e.nome) + ' — ' + e.pontos + ' pts (' + e.acertos + '/' + e.total + ')</li>'; }).join('') +
          '</ol></div><button class="opr-principal" data-opr="iniciar">Jogar de novo</button>';
      }
      elemento.innerHTML = html;
    }

    elemento.addEventListener('click', function (ev) {
      var b = ev.target.closest('button[data-opr]');
      if (!b) return;
      var acao = b.getAttribute('data-opr');
      if (acao === 'iniciar') iniciar();
      else if (acao === 'classe') escolherClasse(b.getAttribute('data-id'), b.getAttribute('data-classe'));
      else if (acao === 'prova') responderProva(b.getAttribute('data-id'), b.getAttribute('data-prova'));
      else if (acao === 'salvar') {
        var campo = elemento.querySelector('input[data-opr="nome"]');
        var nome = (campo && campo.value.trim()) || nomeOperador;
        var r = sessao.resumo();
        salvarPlacar(armazenamento, { nome: nome.slice(0, 20), pontos: r.pontos, acertos: r.acertos, total: r.total, data: new Date(agora()).toISOString() });
        resultadoSalvo = true;
        desenhar();
      }
    });

    desenhar();

    return {
      destruir: function () { parar(); elemento.innerHTML = ''; elemento.classList.remove('opr'); },
      estado: function () { return { respostas: sessao.respostas(), resumo: sessao.resumo(), encerrada: sessao.encerrada() }; },
      _sessao: sessao
    };
  }

  var API = { MISSAO: MISSAO, CLASSES: CLASSES, pontuar: pontuar, criarSessao: criarSessao, lerPlacar: lerPlacar, salvarPlacar: salvarPlacar, montar: montar };
  if (typeof module !== 'undefined' && module.exports) module.exports = API;
  raiz.OperacaoRadar = API;
})(typeof window !== 'undefined' ? window : globalThis);
