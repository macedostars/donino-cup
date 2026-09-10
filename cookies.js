// Barra de consentimento de cookies — planos.html, cadastro.php e landing.html.
//
// A barra é montada aqui, em JavaScript, e não copiada no HTML de cada
// página. É de propósito: o texto do aviso é uma declaração de privacidade,
// e três cópias de uma declaração de privacidade divergem — basta uma ficar
// pra trás numa mudança de termo. Uma fonte só, para as três.
//
// Sem JavaScript não há barra. Também de propósito: sem JavaScript não há
// como registrar a escolha, e uma barra que não registra nada é enfeite.
//
// Uso: <link rel="stylesheet" href="/cookies.css">
//      <script src="/cookies.js" defer></script>
(function () {
  'use strict';

  // Guarda a ESCOLHA e a VERSÃO do termo em que ela foi dada. Guardar só um
  // "true" parece suficiente até o termo mudar: aí não há como saber a que
  // texto a pessoa disse sim, e o consentimento vira afirmação sem
  // referência. Mudou a versão, pergunta de novo — mesmo princípio do
  // aceite do cadastro, que grava termo_versao junto.
  var CHAVE = 'polaris_cookies_consentimento';
  var TERMO_VERSAO = '2026-09-10';

  function ler() {
    // localStorage pode simplesmente LANÇAR: janela anônima, dados de site
    // bloqueados, webview restrita. Nesses casos a barra aparece e a escolha
    // não persiste — melhor que a página de venda quebrar por causa de um aviso.
    try { return JSON.parse(localStorage.getItem(CHAVE) || 'null'); }
    catch (e) { return null; }
  }

  function gravar(escolha) {
    try {
      localStorage.setItem(CHAVE, JSON.stringify({
        escolha: escolha,               // 'todos' | 'essenciais'
        versao: TERMO_VERSAO,
        em: new Date().toISOString()
      }));
    } catch (e) { /* sem persistência: a barra volta na próxima visita */ }
  }

  function montar() {
    var barra = document.createElement('div');
    barra.className = 'polaris-cookies';
    barra.id = 'polarisCookies';
    barra.setAttribute('role', 'region');
    barra.setAttribute('aria-label', 'Aviso de cookies');
    barra.innerHTML =
      '<div class="ck-inner">' +
        '<p>Usamos cookies para manter você conectado, lembrar suas preferências e ' +
        'processar a assinatura com segurança. Não usamos cookies de publicidade ' +
        'nem de rastreamento entre sites. ' +
        '<a href="/termos">Ler os termos e a política de privacidade</a>.</p>' +
        '<div class="ck-botoes">' +
          '<button type="button" class="ck-essenciais">Só os essenciais</button>' +
          '<button type="button" class="ck-aceitar">Aceitar Todos</button>' +
        '</div>' +
      '</div>';
    return barra;
  }

  // A barra é fixa no rodapé: sem isto ela cobre o fim da página — no
  // planos.html, justamente o último botão de comprar.
  function ajustarEspaco(barra) {
    var aberta = barra && barra.classList.contains('aberta');
    document.body.style.paddingBottom = aberta ? (barra.offsetHeight + 24) + 'px' : '';
  }

  function iniciar() {
    var salvo = ler();
    if (salvo && salvo.versao === TERMO_VERSAO) return;   // já respondeu ESTA versão

    var barra = montar();
    document.body.appendChild(barra);

    function responder(escolha) {
      gravar(escolha);
      barra.classList.remove('aberta');
      ajustarEspaco(barra);
    }
    barra.querySelector('.ck-aceitar').addEventListener('click', function () { responder('todos'); });
    barra.querySelector('.ck-essenciais').addEventListener('click', function () { responder('essenciais'); });

    barra.classList.add('aberta');
    ajustarEspaco(barra);
    window.addEventListener('resize', function () { ajustarEspaco(barra); });
  }

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', iniciar);
  } else {
    iniciar();
  }
})();
