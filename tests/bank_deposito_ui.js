// Depositar no Polaris Bank pela tela (23/11/2026), no navegador, contra o pacote real, o MariaDB e o Mercado Pago
// de mentira (tests/mp_falso_bank.php). Chamado por tests/dropshipping_test.sh quando o Playwright existe.
// Prova: "Depositar" gera a cobrança Pix do Mercado Pago no valor digitado (com o dono na referência), mostra o QR e
// o copia e cola, e a tela avisa sozinha quando o pagamento aprovado chega pelo webhook assinado e o saldo sobe.
// Uso: BANK_BASE=http://127.0.0.1:PORTA GROWTH_SEC=<polaris-secrets> MP_FALSO_DIR=<dir> node tests/bank_deposito_ui.js
const { chromium } = require('playwright'); const fs = require('fs'); const path = require('path'); const crypto = require('crypto');
const BASE = process.env.BANK_BASE; const SEC = process.env.GROWTH_SEC; const MP = process.env.MP_FALSO_DIR;
const FOTOS = process.env.BANK_FOTOS || null;
let ok = 0, falhas = 0; const confere = (n, c, d) => { if (c) { ok++; console.log('  ok   ' + n); } else { falhas++; console.log('  FALHA ' + n + (d ? ' — ' + String(d).slice(0, 200) : '')); } };
const zera = () => { for (const f of ['rate-limit.json', 'rate-limiter.json']) try { fs.unlinkSync(path.join(SEC, f)); } catch (e) {} };
const mp = () => JSON.parse(fs.readFileSync(path.join(MP, 'estado.json'), 'utf8'));
async function webhook(id) {
  const ts = String(Math.floor(Date.now() / 1000));
  const v1 = crypto.createHmac('sha256', 'segredo-do-webhook-de-teste').update(`id:${id};request-id:req-ui;ts:${ts};`).digest('hex');
  const r = await fetch(`${BASE}/api/conectores.php?type=payment&data.id=${id}`, { method: 'POST',
    headers: { 'Content-Type': 'application/json', 'x-signature': `ts=${ts},v1=${v1}`, 'x-request-id': 'req-ui', 'X-Forwarded-Proto': 'https' },
    body: JSON.stringify({ type: 'payment', data: { id } }) });
  return r.status;
}
(async () => {
  const nav = await chromium.launch(); const erros = [];
  try {
    const ctx = await nav.newContext({ viewport: { width: 390, height: 844 }, locale: 'pt-BR', deviceScaleFactor: FOTOS ? 2 : 1 });
    await ctx.addInitScript(() => { function polarisPrefKey(base, tok) { let h = 2166136261; for (let i = 0; i < tok.length; i++) { h ^= tok.charCodeAt(i); h = Math.imul(h, 16777619); } return base + '_' + (h >>> 0).toString(16); } try { localStorage.setItem('polaris_access_token', 'tok-bruno'); localStorage.setItem('polaris_cookies_consentimento', JSON.stringify({ escolha: 'todos', versao: '2026-09-10', em: '2026-11-19T00:00:00Z' })); sessionStorage.setItem('polaris_abertura_nucleo_vista', '1'); localStorage.setItem(polarisPrefKey('polaris_tour_visto', 'tok-bruno'), 'true'); } catch (e) {} });
    await ctx.route('**/api/**', (r) => r.continue({ headers: { ...r.request().headers(), 'x-forwarded-proto': 'https' } }));
    const p = await ctx.newPage();
    p.on('pageerror', (e) => erros.push(e.message));
    const aprovarUltimo = async () => {
      const pg = Object.values(mp().pagamentos).filter((x) => String(x.external_reference).startsWith('pbank:bruno:')).pop();
      const e = mp(); e.pagamentos[String(pg.id)].status = 'approved'; fs.writeFileSync(path.join(MP, 'estado.json'), JSON.stringify(e));
      return { pg, wh: await webhook(pg.id) };
    };
    zera(); await p.goto(BASE + '/');
    // como o cliente faz: gira o carrossel do portal até o Bank e toca em "Abrir Polaris Bank"
    const abrir = p.locator('button.pp-abrir'); await abrir.waitFor({ timeout: 20000 });
    for (let i = 0; i < 20 && !/Bank/.test(await abrir.textContent()); i++) { await p.getByRole('button', { name: 'Próximo módulo' }).click(); await p.waitForTimeout(350); }
    confere('o portal chega ao Bank', /Abrir .*Bank/.test(await abrir.textContent()), await abrir.textContent());
    zera(); await abrir.click();

    console.log('== Tela do Bank que o portal abre (telas novas)');
    const bloco = p.locator('section.pt-bloco[data-bloco-id="Depositar via Pix"]');
    await bloco.waitFor({ timeout: 15000 }).catch(async (e) => { if (FOTOS) await p.screenshot({ path: path.join(FOTOS, 'falha-telas.png'), fullPage: true }); throw e; });
    await bloco.scrollIntoViewIfNeeded();
    confere('bloco "Depositar com Pix" para qualquer cliente (sem selo de admin)', (await bloco.locator('.pt-badge-admin').count()) === 0);
    await bloco.getByLabel('Valor do depósito (R$)').fill('25');
    zera(); await bloco.getByRole('button', { name: 'Gerar Pix para depositar' }).click();
    const cod1 = bloco.locator('input.pt-pix-codigo'); await cod1.waitFor({ timeout: 15000 });
    const pg1 = Object.values(mp().pagamentos).filter((x) => String(x.external_reference).startsWith('pbank:bruno:')).pop();
    confere('cobrança de R$ 25,00 no nome do cliente', pg1 && pg1.transaction_amount === 25 && pg1.status === 'pending', JSON.stringify(pg1));
    confere('mostra o QR e o copia e cola do Mercado Pago', (await bloco.locator('img.pt-pix-qr').count()) === 1 && (await cod1.inputValue()).includes(String(pg1.id)));
    if (FOTOS) { await bloco.screenshot({ path: path.join(FOTOS, 'bank-telas-pix.png') }); }
    const a1 = await aprovarUltimo(); confere('webhook assinado aceito', a1.wh === 200);
    zera();
    confere('a tela avisa sozinha que o pagamento chegou', await bloco.getByText('Pagamento recebido. O saldo já está na carteira.').waitFor({ timeout: 25000 }).then(() => true).catch(() => false));
    if (FOTOS) { await bloco.screenshot({ path: path.join(FOTOS, 'bank-telas-recebido.png') }); }

    console.log('== Tela do Bank do app (Abrir tela no App)');
    const bApp = p.locator('section.pt-bloco[data-bloco-id="Polaris Bank — Carteira"]').getByRole('button', { name: 'Abrir tela no App' });
    await bApp.scrollIntoViewIfNeeded();
    // o portal continua por cima da tela nesta largura; o clique vai direto ao botão (mesmo código do toque)
    zera(); await bApp.dispatchEvent('click');
    await p.waitForTimeout(800);
    for (let i = 0; i < 3 && await p.locator('.pp-raiz.pp-aberto').count(); i++) { await p.keyboard.press('Escape'); await p.waitForTimeout(400); }
    const fecharMenu = p.getByLabel('Fechar menu').first();
    if (await fecharMenu.count()) { await fecharMenu.dispatchEvent('click'); await p.waitForTimeout(500); }
    if (FOTOS) await p.screenshot({ path: path.join(FOTOS, 'app-aberto.png') });
    // 25/11/2026: tela do Bank refeita (ícones de traço, sem emoji, sem cartão VISA inventado, sem títulos repetidos)
    const raizBank = p.locator('.pbk').first(); await raizBank.waitFor({ timeout: 20000 });
    const textoBank = await raizBank.innerText();
    confere('o Bank não usa emoji como ícone', !/[\u{1F300}-\u{1FAFF}\u{2600}-\u{27BF}]/u.test(textoBank), textoBank.match(/[\u{1F300}-\u{1FAFF}\u{2600}-\u{27BF}]/gu));
    confere('sem cartão de crédito inventado (VISA, número, validade)', !/VISA|BLACK INFINITE|4829|10\/32/.test(textoBank));
    confere('sem os títulos repetidos de antes', !/Custódia Digital|MÓDULO FINANCEIRO|Ledger Online|Ledger Imutável/.test(textoBank));
    confere('atalhos Depositar, Transferir e Extrato com ícone desenhado', (await raizBank.locator('.pbk-acao svg').count()) === 3);
    const depositar = p.getByRole('button', { name: 'Depositar', exact: true }).first();
    await depositar.waitFor({ timeout: 20000 }).catch(async (e) => { if (FOTOS) await p.screenshot({ path: path.join(FOTOS, 'falha-app.png'), fullPage: true }); throw e; });
    zera(); await depositar.dispatchEvent('click');
    const campo = p.locator('#pb-dep-valor'); await campo.waitFor({ timeout: 8000 }).catch(async (e) => { if (FOTOS) await p.screenshot({ path: path.join(FOTOS, 'falha-depositar.png'), fullPage: true }); throw e; });
    confere('"Depositar" abre o formulário de valor (não manda mais para Planos)', (await p.getByText('Abrir Planos & Checkout').count()) === 0);
    confere('o QR fixo antigo não aparece', (await p.locator('img[src*="pix-qrcode"]').count()) === 0);
    await campo.fill('0,50'); zera(); await p.locator('button.pb-btn-primary', { hasText: 'Gerar Pix para depositar' }).dispatchEvent('click');
    await p.waitForTimeout(800);
    confere('valor abaixo de R$ 1,00 é recusado na tela', (await p.getByText(/a partir de R\$ 1,00/).count()) > 0);
    await campo.fill('30,00'); zera(); await p.locator('button.pb-btn-primary', { hasText: 'Gerar Pix para depositar' }).dispatchEvent('click');
    const codigo = p.locator('span.polaris-mono', { hasText: '00020126PIXFALSO' });
    await codigo.waitFor({ timeout: 15000 });
    const pg = Object.values(mp().pagamentos).filter((x) => String(x.external_reference).startsWith('pbank:bruno:')).pop();
    confere('cobrança de R$ 30,00 com o dono na referência', pg && pg.transaction_amount === 30 && pg.status === 'pending', JSON.stringify(pg));
    confere('mostra o QR do Mercado Pago e o copia e cola', (await p.locator('img[alt^="QR code do Pix"]').count()) === 1 && (await codigo.textContent()).includes(String(pg.id)));
    if (FOTOS) await p.screenshot({ path: path.join(FOTOS, 'bank-app-pix.png'), fullPage: true });
    const a2 = await aprovarUltimo(); confere('webhook assinado aceito (2)', a2.wh === 200);
    zera();
    confere('a tela do app avisa sozinha que o pagamento chegou', await p.getByText('Pagamento recebido. O saldo já está na carteira.').first().waitFor({ timeout: 25000 }).then(() => true).catch(() => false));
    confere('sem erro de página', erros.length === 0, erros.join(' | '));
  } finally { await nav.close(); }
  console.log(`\nRESULTADO: ${ok} ok, ${falhas} falhas`);
  process.exit(falhas ? 1 : 0);
})().catch((e) => { console.error(e); process.exit(1); });
