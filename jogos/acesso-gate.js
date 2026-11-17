// Gate de acesso da Área de Jogos — compartilhado por todas as páginas de /jogos/
// Autenticação fail-closed integrada ao ecossistema Stars Polaris (sem tokens hardcoded).
(function () {
  'use strict';

  var LOGIN_URL = '/';

  function extrairToken() {
    var hashParams = new URLSearchParams((window.location.hash || '').replace(/^#/, ''));
    var searchParams = new URLSearchParams(window.location.search || '');
    var t = hashParams.get('token') || searchParams.get('token') || '';
    if (t) {
      try { sessionStorage.setItem('polaris_token', t); } catch (e) {}
      try {
        hashParams.delete('token');
        searchParams.delete('token');
        var novoSearch = searchParams.toString();
        var novoHash = hashParams.toString();
        var novaUrl = window.location.pathname
          + (novoSearch ? '?' + novoSearch : '')
          + (novoHash ? '#' + novoHash : '');
        window.history.replaceState(null, '', novaUrl);
      } catch (e) {}
      return t;
    }
    try {
      if (window.parent && window.parent !== window && window.parent.PolarisAuth && window.parent.PolarisAuth.token) {
        return String(window.parent.PolarisAuth.token);
      }
    } catch (e) {}
    try {
      var st = sessionStorage.getItem('polaris_token');
      if (st) return st;
    } catch (e) {}
    try {
      var lt = localStorage.getItem('polaris_token') || localStorage.getItem('stars_token');
      if (lt) return lt;
    } catch (e) {}
    return '';
  }

  function irParaLogin() {
    window.location.replace(LOGIN_URL);
  }

  var token = extrairToken();
  if (!token) {
    irParaLogin();
    window.PolarisAcesso = { token: '', pronto: Promise.reject(new Error('Token ausente')) };
    return;
  }

  function validarViaPolarisPhp() {
    return fetch('/api/polaris.php', {
      method: 'POST',
      headers: {
        'Content-Type': 'application/json',
        'Accept': 'application/json',
        'X-Polaris-Token': token
      },
      body: JSON.stringify({ action: 'jogo_verificar_acesso', jogo: 'mundo-simulado' })
    }).then(function (resp) {
      if (!resp.ok) throw new Error('HTTP ' + resp.status);
      return resp.json();
    });
  }

  function validarViaTelemetria(url) {
    return fetch(url, {
      headers: {
        'Accept': 'application/json',
        'X-Polaris-Token': token
      }
    }).then(function (resp) {
      if (!resp.ok) throw new Error('HTTP ' + resp.status);
      return resp.json();
    });
  }

  var pronto = validarViaPolarisPhp()
    .catch(function () {
      return validarViaTelemetria('/api/radar_telemetria.php');
    })
    .then(function (dados) {
      if (!dados || (!dados.ok && !dados.permitido && !dados.allowed && !dados.aparelhos)) {
        irParaLogin();
        return Promise.reject(new Error('Acesso negado'));
      }
      if (dados.permitido === false) {
        irParaLogin();
        return Promise.reject(new Error(dados.motivo || 'Acesso bloqueado para este perfil'));
      }
      return {
        token: token,
        nome: dados.nome || dados.usuario || dados.solicitante || 'Operador Polaris',
        slug: dados.slug || dados.usuario || 'operador',
        is_master: Boolean(dados.is_master || dados.admin)
      };
    })
    .catch(function (erro) {
      irParaLogin();
      throw erro;
    });

  window.PolarisAcesso = { token: token, pronto: pronto };
})();
