// Fotos e vídeo do produto no Mart do app (25/11/2026), no navegador, contra o pacote real. Antes só a Community
// mostrava imagens; o Mart do app e o portal mostravam só texto. Chamado por tests/dropshipping_test.sh quando o
// Playwright existe. Cria um produto de teste com 2 fotos e 1 vídeo guardados no site e devolve tudo como estava.
// Uso: BANK_BASE=http://127.0.0.1:PORTA GROWTH_SEC=<polaris-secrets> MART_WEB=<raiz do site> node tests/mart_midia_ui.js
const { chromium } = require('playwright'); const fs = require('fs'); const path = require('path');
const BASE = process.env.BANK_BASE; const SEC = process.env.GROWTH_SEC; const WEB = process.env.MART_WEB; const FOTOS = process.env.BANK_FOTOS || null;
let ok = 0, falhas = 0; const confere = (n, c, d) => { if (c) { ok++; console.log('  ok   ' + n); } else { falhas++; console.log('  FALHA ' + n + (d ? ' — ' + String(d).slice(0, 200) : '')); } };
const zera = () => { for (const f of ['rate-limit.json', 'rate-limiter.json']) try { fs.unlinkSync(path.join(SEC, f)); } catch (e) {} };
const PNG = Buffer.from('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg==', 'base64');
const ID = 'ui-midia-mart', NOME = 'Garrafa Pet de Teste';
(async () => {
  const arqCat = path.join(SEC, 'produtos.json'), arqExt = path.join(SEC, 'growth-mart-extensao.json');
  const catOrig = fs.existsSync(arqCat) ? fs.readFileSync(arqCat) : null, extOrig = fs.existsSync(arqExt) ? fs.readFileSync(arqExt) : null;
  const pasta = path.join(WEB, 'midias-community', 'drop'); fs.mkdirSync(pasta, { recursive: true });
  for (const n of ['ui-1.png', 'ui-2.png', 'ui-capa.png']) fs.writeFileSync(path.join(pasta, n), PNG);
  fs.writeFileSync(path.join(pasta, 'ui-video.mp4'), Buffer.concat([Buffer.from('000000186674797070', 'hex'), Buffer.from('mp42\0\0\0\0mp42isom'), Buffer.alloc(64)]));
  const cat = catOrig ? JSON.parse(catOrig) : {}; cat[ID] = { nome: NOME, descricao: 'Produto do teste de mídia', preco_dolar: 10, estoque: 5, ativo: true, tipo: 'interno' };
  const ext = extOrig ? JSON.parse(extOrig) : {}; ext[ID] = { modelo_entrega: 'estoque', galeria: ['midias-community/drop/ui-1.png', 'midias-community/drop/ui-2.png'],
    videos: [{ url: 'midias-community/drop/ui-video.mp4', capa: 'midias-community/drop/ui-capa.png', duracao: 12.5 }] };
  fs.writeFileSync(arqCat, JSON.stringify(cat)); fs.writeFileSync(arqExt, JSON.stringify(ext));
  const nav = await chromium.launch(); const erros = [];
  try {
    const ctx = await nav.newContext({ viewport: { width: 390, height: 844 }, locale: 'pt-BR', deviceScaleFactor: FOTOS ? 2 : 1 });
    await ctx.addInitScript(() => { function k(base, tok) { let h = 2166136261; for (let i = 0; i < tok.length; i++) { h ^= tok.charCodeAt(i); h = Math.imul(h, 16777619); } return base + '_' + (h >>> 0).toString(16); } try { localStorage.setItem('polaris_access_token', 'tok-bruno'); localStorage.setItem('polaris_cookies_consentimento', JSON.stringify({ escolha: 'todos', versao: '2026-09-10', em: '2026-11-19T00:00:00Z' })); sessionStorage.setItem('polaris_abertura_nucleo_vista', '1'); localStorage.setItem(k('polaris_tour_visto', 'tok-bruno'), 'true'); } catch (e) {} });
    await ctx.route('**/api/**', (r) => r.continue({ headers: { ...r.request().headers(), 'x-forwarded-proto': 'https' } }));
    const p = await ctx.newPage(); p.on('pageerror', (e) => erros.push(e.message));
    zera(); await p.goto(BASE + '/');
    const abrir = p.locator('button.pp-abrir'); await abrir.waitFor({ timeout: 20000 });
    for (let i = 0; i < 25 && !/Mart/.test(await abrir.textContent()); i++) { await p.getByRole('button', { name: 'Próximo módulo' }).click(); await p.waitForTimeout(300); }
    confere('o portal chega ao Mart', /Mart/.test(await abrir.textContent()), await abrir.textContent());
    zera(); await abrir.click();

    console.log('== Tela do Mart que o portal abre');
    const bloco = p.locator('section.pt-bloco[data-bloco-id="Mart-catalogo"]');
    await bloco.waitFor({ timeout: 15000 }); await bloco.scrollIntoViewIfNeeded();
    zera(); await bloco.getByRole('button', { name: 'Carregar dados' }).click();
    const linha = bloco.locator('.pt-feed-item', { hasText: NOME }); await linha.waitFor({ timeout: 15000 });
    const mini = linha.locator('.pt-feed-thumb img');
    confere('a lista mostra a miniatura do produto (capa do vídeo)', (await mini.count()) === 1 && /ui-capa\.png$/.test(await mini.getAttribute('src')), await linha.innerHTML());
    confere('...com o selo de vídeo', (await linha.locator('.pt-feed-thumb-video').count()) === 1);
    confere('a lista não despeja "galeria: [object Object]"', !/galeria|videos|object Object/.test(await linha.innerText()), await linha.innerText());
    confere('a miniatura carrega de verdade', await mini.evaluate((i) => i.complete && i.naturalWidth > 0));
    if (FOTOS) await bloco.screenshot({ path: path.join(FOTOS, 'mart-telas-midia.png') });

    console.log('== Loja do app (Abrir tela no App)');
    zera(); await bloco.getByRole('button', { name: 'Abrir tela no App' }).dispatchEvent('click');
    await p.waitForTimeout(800);
    for (let i = 0; i < 3 && await p.locator('.pp-raiz.pp-aberto').count(); i++) { await p.keyboard.press('Escape'); await p.waitForTimeout(400); }
    const fecharMenu = p.getByLabel('Fechar menu').first(); if (await fecharMenu.count()) { await fecharMenu.dispatchEvent('click'); await p.waitForTimeout(500); }
    const cartao = p.locator('.pb-glass-card', { hasText: NOME }).first();
    await cartao.waitFor({ timeout: 20000 }).catch(async (e) => { if (FOTOS) await p.screenshot({ path: path.join(FOTOS, 'falha-mart.png'), fullPage: true }); throw e; });
    // 25/11/2026: o módulo abre em tela cheia (antes, uma gaveta de 480px e 80% da altura)
    const folha = await p.locator('.polaris-folha').first().boundingBox();
    confere('o módulo ocupa a tela toda do celular', folha && folha.width >= 389 && folha.height >= 843 && folha.y <= 1, JSON.stringify(folha));
    if (FOTOS) await p.screenshot({ path: path.join(FOTOS, 'mart-tela-cheia.png') });
    await cartao.scrollIntoViewIfNeeded();
    const video = cartao.locator('.mart-midia video');
    confere('o cartão abre no vídeo do produto, com controles e capa', (await video.count()) === 1 && /ui-video\.mp4$/.test(await video.getAttribute('src')) && /ui-capa\.png$/.test(await video.getAttribute('poster') || '') && (await video.getAttribute('controls')) !== null);
    confere('miniaturas: vídeo + 2 fotos', (await cartao.getByRole('button', { name: /Ver (o vídeo|a foto \d)/ }).count()) === 3);
    await cartao.getByRole('button', { name: 'Ver a foto 2' }).click();
    const foto = cartao.locator('.mart-midia img[alt$="foto 2"]');
    confere('tocar na foto 2 mostra a foto 2 grande', (await foto.count()) === 1 && /ui-2\.png$/.test(await foto.getAttribute('src')) && (await cartao.getByRole('button', { name: 'Ver a foto 2' }).getAttribute('aria-pressed')) === 'true');
    confere('a foto grande carrega de verdade', await foto.evaluate((i) => i.complete && i.naturalWidth > 0));
    if (FOTOS) await cartao.screenshot({ path: path.join(FOTOS, 'mart-app-midia.png') });
    await cartao.getByRole('button', { name: 'Ver o vídeo' }).click();
    confere('voltar ao vídeo', (await cartao.locator('.mart-midia video').count()) === 1);
    await p.locator('.polaris-folha').first().evaluate((f) => f.scrollTo(0, f.scrollHeight));
    const cab = await p.locator('.polaris-folha-cabeca').first().boundingBox();
    confere('rolando a tela, a barra com Voltar continua no topo', cab && cab.y >= -1 && cab.y <= 2 && await p.getByRole('button', { name: 'VOLTAR' }).first().isVisible(), JSON.stringify(cab));
    confere('produto sem foto continua como antes (sem caixa vazia)', (await p.locator('.mart-midia').count()) === 1);
    confere('sem erro de página', erros.length === 0, erros.join(' | '));
  } finally {
    await nav.close();
    if (catOrig) fs.writeFileSync(arqCat, catOrig); else fs.rmSync(arqCat, { force: true });
    if (extOrig) fs.writeFileSync(arqExt, extOrig); else fs.rmSync(arqExt, { force: true });
  }
  console.log(`\nRESULTADO: ${ok} ok, ${falhas} falhas`);
  process.exit(falhas ? 1 : 0);
})().catch((e) => { console.error(e); process.exit(1); });
