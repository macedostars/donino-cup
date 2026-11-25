// Barra de baixo da Community no celular (25/11/2026): com mais de 5 atalhos, mostra 4 e o botão "Mais", que abre o
// resto. Antes o resto sumia e o admin no celular não chegava a Pedidos (admin), Fornecedores nem Moderação.
// Chamado por tests/dropshipping_test.sh quando o Playwright existe.
// Uso: BANK_BASE=http://127.0.0.1:PORTA GROWTH_SEC=<polaris-secrets> node tests/community_barra_mais_ui.js
const { chromium } = require('playwright'); const fs = require('fs'); const path = require('path');
const BASE = process.env.BANK_BASE; const SEC = process.env.GROWTH_SEC; const FOTOS = process.env.BANK_FOTOS || null;
let ok = 0, falhas = 0; const confere = (n, c, d) => { if (c) { ok++; console.log('  ok   ' + n); } else { falhas++; console.log('  FALHA ' + n + (d ? ' — ' + String(d).slice(0, 200) : '')); } };
const zera = () => { for (const f of ['rate-limit.json', 'rate-limiter.json']) try { fs.unlinkSync(path.join(SEC, f)); } catch (e) {} };
async function abrir(nav, tok, vp) {
  const ctx = await nav.newContext({ viewport: vp, locale: 'pt-BR', deviceScaleFactor: FOTOS ? 2 : 1 });
  await ctx.addInitScript((t) => { try { localStorage.setItem('polaris_access_token', t); localStorage.setItem('polaris_cookies_consentimento', JSON.stringify({ escolha: 'todos', versao: '2026-09-10', em: '2026-11-19T00:00:00Z' })); } catch (e) {} }, tok);
  await ctx.route('**/api/**', (r) => r.continue({ headers: { ...r.request().headers(), 'x-forwarded-proto': 'https' } }));
  const p = await ctx.newPage(); p.erros = []; p.on('pageerror', (e) => p.erros.push(e.message));
  zera(); await p.goto(BASE + '/community/index.html#/'); await p.locator('nav.barra').waitFor({ state: 'attached', timeout: 15000 });
  return { p, ctx };
}
(async () => {
  const nav = await chromium.launch();
  try {
    const cel = { width: 390, height: 844 };
    console.log('== Admin no celular');
    let { p, ctx } = await abrir(nav, 'tok-admin', cel);
    const barra = p.locator('nav.barra');
    confere('a barra mostra 4 atalhos e o botão Mais', (await barra.locator(':scope > a').count()) === 4 && (await barra.getByRole('button', { name: 'Mais' }).count()) === 1);
    const mais = barra.getByRole('button', { name: 'Mais' });
    confere('a lista começa fechada', (await mais.getAttribute('aria-expanded')) === 'false' && !(await p.locator('#barra-mais-lista').isVisible()));
    await mais.click();
    const lista = p.locator('#barra-mais-lista');
    confere('Mais abre a lista', (await mais.getAttribute('aria-expanded')) === 'true' && await lista.isVisible());
    const nomes = (await lista.locator('a').allInnerTexts()).map((t) => t.trim());
    confere('a lista tem as telas do admin', ['Pedidos (admin)', 'Fornecedores', 'Moderação'].every((n) => nomes.includes(n)), nomes.join(', '));
    if (FOTOS) await p.screenshot({ path: path.join(FOTOS, 'community-barra-mais.png') });
    await p.keyboard.press('Escape');
    confere('Esc fecha e devolve o foco ao Mais', !(await lista.isVisible()) && await mais.evaluate((b) => document.activeElement === b));
    await mais.click(); await p.locator('h1, .titulo').first().click({ position: { x: 5, y: 5 } }).catch(() => {});
    confere('toque fora fecha', !(await lista.isVisible()));
    await mais.click(); zera(); await lista.getByRole('link', { name: 'Fornecedores' }).click();
    await p.waitForURL(/#\/dropshipping$/, { timeout: 8000 }).catch(() => {});
    confere('Fornecedores abre a tela de dropshipping', /#\/dropshipping$/.test(p.url()), p.url());
    await p.getByRole('heading', { name: 'Fornecedores / Dropshipping' }).waitFor({ timeout: 10000 }).catch(() => {});
    confere('...e a tela carrega', (await p.getByRole('heading', { name: 'Fornecedores / Dropshipping' }).count()) === 1);
    confere('com a tela atual dentro do Mais, o Mais fica destacado', await p.locator('nav.barra .barra-mais.ativo').count() === 1);
    confere('sem erro de página (admin)', p.erros.length === 0, p.erros.join(' | '));
    await ctx.close();

    console.log('== Cliente comum no celular');
    ({ p, ctx } = await abrir(nav, 'tok-bruno', cel));
    const nomesC = [...(await p.locator('nav.barra > a').allInnerTexts()), ...(await p.locator('#barra-mais-lista a').allInnerTexts())].map((t) => t.trim());
    confere('cliente não vê telas de admin', !nomesC.some((n) => /admin|Fornecedores|Moderação/.test(n)), nomesC.join(', '));
    confere('cliente chega a "Meus pedidos" pela barra ou pelo Mais', nomesC.includes('Meus pedidos'), nomesC.join(', '));
    // 25/11/2026: ícones de traço no lugar dos emoji (curtir, comentar, foto, evento)
    await p.locator('.cartao').first().waitFor({ timeout: 10000 }).catch(() => {});
    const textoFeed = await p.locator('main, #app, body').first().innerText();
    confere('a Community não usa emoji como ícone', !/[\u{1F300}-\u{1FAFF}\u{2600}-\u{27BF}]/u.test(textoFeed), textoFeed.match(/[\u{1F300}-\u{1FAFF}\u{2600}-\u{27BF}]/gu));
    confere('curtir e comentar têm ícone desenhado e nome para leitor de tela', (await p.locator('.acao svg.ic path').count()) > 0 && (await p.locator('.acao[aria-label^="Curtir ("]').count()) > 0);
    // 25/11/2026: o seletor de tema saiu do topo e foi para o botão "Aparência"
    confere('o topo não mostra mais o seletor de tema aberto', !(await p.locator('header.topo .tema-seletor').isVisible()));
    const bAp = p.getByRole('button', { name: 'Aparência' });
    await bAp.click();
    const caixaAp = p.locator('#aparencia-caixa');
    confere('Aparência abre a caixa com tema e Claro/Escuro', await caixaAp.isVisible() && (await caixaAp.locator('select').count()) === 1 && (await caixaAp.getByRole('button', { name: 'Claro' }).count()) === 1);
    await caixaAp.getByRole('button', { name: 'Claro' }).click();
    confere('escolher Claro muda o modo e a caixa continua aberta', (await p.evaluate(() => document.documentElement.getAttribute('data-modo'))) === 'sol' && await caixaAp.isVisible());
    if (FOTOS) await p.screenshot({ path: path.join(FOTOS, 'community-aparencia.png') });
    await caixaAp.getByRole('button', { name: 'Escuro' }).click();
    await p.keyboard.press('Escape');
    confere('Esc fecha e devolve o foco ao botão', !(await caixaAp.isVisible()) && await bAp.evaluate((b) => document.activeElement === b));
    await ctx.close();

    console.log('== Computador');
    ({ p, ctx } = await abrir(nav, 'tok-admin', { width: 1280, height: 900 }));
    confere('no computador a barra de baixo fica escondida', !(await p.locator('nav.barra').isVisible()));
    confere('e a coluna da esquerda mostra Fornecedores', await p.locator('nav.nav a', { hasText: 'Fornecedores' }).isVisible());
    await ctx.close();
  } finally { await nav.close(); }
  console.log(`\nRESULTADO: ${ok} ok, ${falhas} falhas`);
  process.exit(falhas ? 1 : 0);
})().catch((e) => { console.error(e); process.exit(1); });
