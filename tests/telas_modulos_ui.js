// Telas dos módulos do portal (25/11/2026), no navegador, contra o pacote real: o molde comum (polaris-telas.js)
// não repete o nome do módulo, não põe "Ao vivo" em tudo, não mostra "Carregar dados" nem botão com nome de função
// ("Play Marcar", "Maps Chave Publica"), não põe campo técnico no resumo (Administrador, Texto, Plano admin) e tem um
// "Abrir no app" só. Bank, Mart, Community e Play abrem direto a tela do app.
// Chamado por tests/dropshipping_test.sh quando o Playwright existe.
// Uso: BANK_BASE=http://127.0.0.1:PORTA GROWTH_SEC=<polaris-secrets> node tests/telas_modulos_ui.js
const { chromium } = require('playwright'); const fs = require('fs'); const path = require('path');
const BASE = process.env.BANK_BASE; const SEC = process.env.GROWTH_SEC; const FOTOS = process.env.BANK_FOTOS || null;
let ok = 0, falhas = 0; const confere = (n, c, d) => { if (c) { ok++; console.log('  ok   ' + n); } else { falhas++; console.log('  FALHA ' + n + (d ? ' — ' + String(d).slice(0, 300) : '')); } };
const zera = () => { for (const f of ['rate-limit.json', 'rate-limiter.json']) try { fs.unlinkSync(path.join(SEC, f)); } catch (e) {} };
(async () => {
  const nav = await chromium.launch(); const erros = [];
  try {
    const ctx = await nav.newContext({ viewport: { width: 390, height: 844 }, locale: 'pt-BR' });
    await ctx.addInitScript(() => { function k(b, t) { let h = 2166136261; for (let i = 0; i < t.length; i++) { h ^= t.charCodeAt(i); h = Math.imul(h, 16777619); } return b + '_' + (h >>> 0).toString(16); } try { localStorage.setItem('polaris_access_token', 'tok-master'); localStorage.setItem('polaris_cookies_consentimento', JSON.stringify({ escolha: 'todos', versao: '2026-09-10', em: '2026-11-19T00:00:00Z' })); sessionStorage.setItem('polaris_abertura_nucleo_vista', '1'); localStorage.setItem(k('polaris_tour_visto', 'tok-master'), 'true'); } catch (e) {} });
    await ctx.route('**/api/**', (r) => r.continue({ headers: { ...r.request().headers(), 'x-forwarded-proto': 'https' } }));
    const p = await ctx.newPage(); p.on('pageerror', (e) => erros.push(e.message));
    zera(); await p.goto(BASE + '/'); await p.locator('button.pp-abrir').waitFor({ timeout: 20000 });
    const nomes = await p.evaluate(() => (window.PolarisTelas && window.PolarisTelas.cartoes ? window.PolarisTelas.cartoes() : []));
    confere('o portal lista os módulos', nomes.length >= 15, nomes.join(', '));
    const diretos = ['Polaris Bank', 'Polaris Mart', 'Polaris Community', 'Polaris Play'];
    const problemas = [];
    for (const nome of nomes.filter((n) => !diretos.includes(n))) {
      zera();
      await p.evaluate((n) => window.PolarisTelas.abrir(n), nome);
      await p.waitForTimeout(1200);
      const r = await p.evaluate(() => {
        const t = document.querySelector('.pt-tela'); if (!t || t.hidden) return null;
        return { texto: t.innerText, botoes: [...t.querySelectorAll('button')].map((b) => b.textContent.trim()), kpis: [...t.querySelectorAll('.pt-kpi-lbl')].map((x) => x.textContent.trim()),
          titulo: (t.querySelector('.pt-titulo') || {}).textContent, topo: ((t.querySelector('.pt-topo') || {}).innerText || '') + ' ' + ((t.querySelector('.pt-hero-top') || {}).innerText || ''), appBtns: [...t.querySelectorAll('button')].filter((b) => /^Abrir (no|tela no) [Aa]pp$/.test(b.textContent.trim())).length,
          topoApp: !!t.querySelector('.pt-app-btn'), cartoesApp: !!t.querySelector('.pt-bloco .pt-btn-sec') };
      });
      if (!r) { problemas.push(nome + ': não abriu'); continue; }
      const nomeRepetido = (r.topo.split(nome).length - 1);
      if (/Ao vivo/.test(r.texto)) problemas.push(nome + ': "Ao vivo"');
      if (/Carregar dados/.test(r.texto)) problemas.push(nome + ': "Carregar dados"');
      if (/Polaris · |Resumo ao vivo/.test(r.texto)) problemas.push(nome + ': nome repetido no topo');
      if (nomeRepetido > 1) problemas.push(nome + ': nome aparece ' + nomeRepetido + ' vezes no topo');
      const codigo = r.botoes.filter((b) => /^(Ver|Meu|Minha|Play|Maps|Mp|Jogo|Guia|Chamada|Live|Master|Ge|Rewards) [A-Z][a-z]+( [A-Z][a-z]+)*$/.test(b) && /[A-Z][a-z]+ [A-Z]/.test(b));
      if (codigo.length) problemas.push(nome + ': botão com nome de função ' + JSON.stringify(codigo));
      const tecnico = r.kpis.filter((k) => /^(Administrador|Master|Texto|Plano|Modo|Liberado)$/.test(k));
      if (tecnico.length) problemas.push(nome + ': resumo com campo técnico ' + JSON.stringify(tecnico));
      if (r.topoApp && r.cartoesApp && r.appBtns > 1 && r.botoes.includes('Abrir no app') && r.texto.includes('Abrir no app')) {
        const topo = await p.evaluate(() => !!document.querySelector('.pt-tela .pt-app-btn'));
        if (topo && await p.evaluate(() => [...document.querySelectorAll('.pt-tela .pt-bloco button')].some((b) => b.textContent.trim() === 'Abrir no app'))) problemas.push(nome + ': dois "Abrir no app" (topo e cartão)');
      }
      if (FOTOS && /Painel|Chamadas|Ajustes/.test(nome)) await p.screenshot({ path: path.join(FOTOS, 'telas-' + nome.replace(/\W+/g, '_') + '.png') });
      await p.evaluate(() => { const t = document.querySelector('.pt-tela'); if (t) t.hidden = true; });
    }
    confere('nenhum módulo com nome repetido, "Ao vivo", "Carregar dados", botão com nome de função ou campo técnico', problemas.length === 0, problemas.join(' | '));
    zera();
    const abriuApp = await p.evaluate(() => window.PolarisTelas.abrir('Polaris Bank'));
    await p.waitForTimeout(1500);
    confere('Polaris Bank abre direto o Bank do app (não a tela genérica)', abriuApp === true && (await p.locator('.pbk').count()) > 0 && !(await p.locator('.pt-tela').isVisible()));
    confere('sem erro de página', erros.length === 0, erros.join(' | '));
  } finally { await nav.close(); }
  console.log(`\nRESULTADO: ${ok} ok, ${falhas} falhas`);
  process.exit(falhas ? 1 : 0);
})().catch((e) => { console.error(e); process.exit(1); });
