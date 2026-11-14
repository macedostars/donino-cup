/* Funções estatísticas puras (sem DOM) usadas pelo globo. Testadas em tests/estatistica.test.js.
   Quantis pelo método 7 (padrão do R e do NumPy linear). Classes calculadas sobre log10, porque
   população e densidade têm distribuição muito assimétrica (poucos países gigantes, muitos pequenos). */
(function (global) {
  'use strict';

  function finitos(valores) {
    return valores.filter(function (x) { return typeof x === 'number' && isFinite(x); });
  }

  /* quantis (método 7) de valores numéricos; probs entre 0 e 1 */
  function quantis(valores, probs) {
    var v = finitos(valores).sort(function (a, b) { return a - b; });
    var n = v.length;
    if (!n) return [];
    return probs.map(function (p) {
      var h = (n - 1) * p, lo = Math.floor(h), hi = Math.ceil(h);
      return v[lo] + (h - lo) * (v[hi] - v[lo]);
    });
  }

  /* índice da classe de x dado os cortes (ordenados): 0 .. cortes.length */
  function classeDe(x, cortes) {
    var k = 0;
    while (k < cortes.length && x > cortes[k]) k++;
    return k;
  }

  /* posição de alvo num ranking decrescente (1 = maior). Ignora valores não finitos. */
  function ranking(valores, alvo) {
    var v = finitos(valores);
    var maiores = v.filter(function (x) { return x > alvo; }).length;
    return { posicao: maiores + 1, total: v.length };
  }

  /* densidade populacional (habitantes por km²); null quando não há dado confiável */
  function densidade(populacao, area) {
    return (populacao > 0 && area > 0) ? populacao / area : null;
  }

  /* resumo descritivo: n, média, mediana, quartis, mín, máx */
  function resumo(valores) {
    var v = finitos(valores).sort(function (a, b) { return a - b; });
    var n = v.length;
    if (!n) return null;
    var soma = v.reduce(function (s, x) { return s + x; }, 0);
    var q = quantis(v, [0.25, 0.5, 0.75]);
    return { n: n, media: soma / n, mediana: q[1], q1: q[0], q3: q[2], min: v[0], max: v[n - 1] };
  }

  var api = { quantis: quantis, classeDe: classeDe, ranking: ranking, densidade: densidade, resumo: resumo };
  global.PolarisEstatistica = api;
  if (typeof module !== 'undefined' && module.exports) module.exports = api;
})(typeof window !== 'undefined' ? window : globalThis);
