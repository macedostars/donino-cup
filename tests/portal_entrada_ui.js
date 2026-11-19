// Prova no navegador os cartões "Stars Polaris Studio" e "Revenue Engine" do portal (19/11/2026).
// Uso: PORTAL_BASE=http://127.0.0.1:8966 PORTAL_SEC=<polaris-secrets do pacote> node tests/portal_entrada_ui.js
// O portal é aberto por um nome que não é 127.0.0.1/localhost (polaris.teste), porque no endereço local o cartão
// continua abrindo a tela local, como antes. O config.php da bancada é restaurado no fim.
const { chromium } = require('playwright'); const fs = require('fs'); const path = require('path'); const { execFileSync } = require('child_process');
const BASE = process.env.PORTAL_BASE || 'http://127.0.0.1:8966'; const SEC = process.env.PORTAL_SEC;
const porta = new URL(BASE).port; const URL_APP = `http://polaris.teste:${porta}/`;
let ok = 0, falhas = 0; const confere = (n, c, d) => { if (c) { ok++; console.log('  ok   ' + n); } else { falhas++; console.log('  FALHA ' + n + (d ? ' — ' + String(d).slice(0, 200) : '')); } };
const zera = () => { for (const f of ['rate-limit.json', 'rate-limiter.json']) try { fs.unlinkSync(path.join(SEC, f)); } catch (e) {} };
async function portal(nav, tok) {
  const ctx = await nav.newContext({ viewport: { width: 390, height: 844 }, locale: 'pt-BR' });
  await ctx.addInitScript((t) => { try { localStorage.setItem('polaris_access_token', t); localStorage.setItem('polaris_cookies_consentimento', JSON.stringify({ escolha: 'todos', versao: '2026-09-10', em: '2026-11-19T00:00:00Z' })); localStorage.setItem('polaris_abertura_nucleo_vista', '1'); } catch (e) {} }, tok);
  await ctx.route('**/api/**', (r) => r.continue({ headers: { ...r.request().headers(), 'x-forwarded-proto': 'https' } }));
  await ctx.route('https://studio.exemplo.test/**', (r) => r.fulfill({ status: 200, contentType: 'text/html', body: '<title>studio</title>ok' }));
  await ctx.route('https://revenue.exemplo.test/**', (r) => r.fulfill({ status: 200, contentType: 'text/html', body: '<title>revenue</title>ok' }));
  const p = await ctx.newPage(); p.erros = []; p.on('pageerror', (e) => p.erros.push(e.message));
  zera(); await p.goto(URL_APP); await p.waitForTimeout(2500);
  try { await p.mouse.click(195, 300); } catch (e) {} await p.waitForTimeout(3500);
  const cartao = (nome) => p.locator('li.pp-eb', { has: p.locator('b', { hasText: nome }) });
  await cartao('Revenue Engine').waitFor({ timeout: 15000 });
  return { p, ctx, cartao };
}
const rotulo = async (c) => (await c.locator('em').textContent()).trim();   // textContent: o CSS põe em maiúsculas
const aviso = async (p) => (await p.locator('.pp-aviso.pp-on').first().innerText({ timeout: 6000 }).catch(() => '')).trim();
(async () => {
  const cfg = path.join(SEC, 'config.php'); const original = fs.readFileSync(cfg, 'utf8');
  const nav = await chromium.launch({ args: ['--host-resolver-rules=MAP polaris.teste 127.0.0.1'] });
  try {
    console.log('== Sem configuração');
    let { p, ctx, cartao } = await portal(nav, 'tok-master');
    await p.waitForTimeout(1500);
    confere('admin vê "Em homologação · abrir" no Studio', (await rotulo(cartao('Stars Polaris Studio'))) === 'Em homologação · abrir', await rotulo(cartao('Stars Polaris Studio')));
    zera(); const [aba] = await Promise.all([p.waitForEvent('popup', { timeout: 5000 }).catch(() => null), cartao('Stars Polaris Studio').click()]);
    const msg = await aviso(p);
    confere('sem config: avisa "não configurado"', /Visual Studio não configurado/.test(msg), msg);
    await p.waitForTimeout(500); confere('e fecha a aba vazia', !aba || aba.isClosed());
    await ctx.close();

    console.log('== Conta comum');
    ({ p, ctx, cartao } = await portal(nav, 'tok-ana')); await p.waitForTimeout(1500);
    confere('não admin vê só "Em homologação"', (await rotulo(cartao('Revenue Engine'))) === 'Em homologação', await rotulo(cartao('Revenue Engine')));
    await cartao('Revenue Engine').click(); const m2 = await aviso(p);
    confere('e o toque diz que ainda não está no ar', /ainda não está no ar/.test(m2), m2);
    await ctx.close();

    console.log('== Configurado');
    const [vs, rv] = execFileSync('php', ['-r', 'foreach([1,2] as $_){$k=sodium_crypto_sign_keypair();echo base64_encode(sodium_crypto_sign_secretkey($k)),"\\n";}']).toString().trim().split('\n');
    fs.writeFileSync(cfg, original.replace(/\?>\s*$/, '') + `\ndefine('VS_STUDIO_URL', 'https://studio.exemplo.test/');\ndefine('VS_STUDIO_CHAVE_PRIVADA', '${vs}');\ndefine('POLARIS_REVENUE_URL', 'https://revenue.exemplo.test');\ndefine('POLARIS_REVENUE_CHAVE_PRIVADA', '${rv}');\n`);
    ({ p, ctx, cartao } = await portal(nav, 'tok-master')); await p.waitForTimeout(1500);
    for (const [nome, host] of [['Stars Polaris Studio', 'studio'], ['Revenue Engine', 'revenue']]) {
      zera(); const [aba2] = await Promise.all([p.waitForEvent('popup', { timeout: 5000 }), cartao(nome).click()]);
      await aba2.waitForURL(new RegExp(`https://${host}\\.exemplo\\.test/entrar#ficha=`), { timeout: 10000 }).catch(() => {});
      const u = aba2.url();
      confere(`${nome}: abre /entrar com a ficha assinada`, new RegExp(`^https://${host}\\.exemplo\\.test/entrar#ficha=[\\w-]+\\.[\\w-]+\\.[\\w-]+$`).test(u), u);
      confere(`${nome}: a aba nova não tem acesso ao app (opener)`, await aba2.evaluate(() => window.opener === null));
      await aba2.close();
    }
    confere('sem erro de página', p.erros.length === 0, p.erros.join(' | '));
    await ctx.close();
  } finally { fs.writeFileSync(cfg, original); await nav.close(); }
  console.log(`\nRESULTADO: ${ok} ok, ${falhas} falhas`); process.exit(falhas ? 1 : 0);
})();
