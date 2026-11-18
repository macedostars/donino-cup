// Comércio autônomo no navegador (Chromium/Playwright), contra o pacote REAL do site servido na bancada.
// Uso: GROWTH_BASE=http://127.0.0.1:8966 GROWTH_SEC=<polaris-secrets do pacote> node tests/growth/teste_comercio_ui.js
// Fluxo: Ana compra pela tela, paga com o saldo, admin envia, Ana confirma o recebimento; segundo pedido reembolsado pelo
// admin volta ao saldo; com a trava do dinheiro real desligada a tela não oferece pagar com saldo. Fotos em GROWTH_FOTOS.
const { chromium } = require('playwright');
const fs = require('fs'); const path = require('path'); const { execFileSync } = require('child_process');
const BASE = process.env.GROWTH_BASE || 'http://127.0.0.1:8966'; const SEC = process.env.GROWTH_SEC;
const FOTOS = process.env.GROWTH_FOTOS || '/tmp/comercio-ui'; fs.mkdirSync(FOTOS, { recursive: true });
const DB = ['--no-defaults', '-h', process.env.GROWTH_DB_HOST || '127.0.0.1', '-P', process.env.GROWTH_DB_PORT || '3307', '-u', process.env.GROWTH_DB_USER || 'polaris_teste',
  `-p${process.env.GROWTH_DB_PASS || 'senha-de-teste'}`, process.env.GROWTH_DB_NAME || 'polaris_teste', '-N', '-e'];
const CLIENTE = (() => { for (const c of ['mariadb', 'mysql']) { try { execFileSync('sh', ['-c', `command -v ${c}`]); return c; } catch (e) {} } return 'mysql'; })();
const sql = (q) => execFileSync(CLIENTE, [...DB, q]).toString().trim();
const PROD = 'loja-camiseta-ui';
let ok = 0, falhas = 0; const errosConsole = [];
const confere = (nome, cond, det) => { if (cond) { ok++; console.log('  ok   ' + nome); } else { falhas++; console.log('  FALHA ' + nome + (det ? ' — ' + String(det).slice(0, 200) : '')); } };
const saldo = (s) => JSON.parse(fs.readFileSync(path.join(SEC, 'saldos-extra.json'), 'utf8'))[s];
async function api(tok, acao, corpo = {}) {
  const r = await fetch(BASE + '/api/polaris.php', { method: 'POST', headers: { 'Content-Type': 'application/json', 'X-Polaris-Token': tok, 'X-Forwarded-Proto': 'https' }, body: JSON.stringify({ acao, ...corpo }) });
  return r.json();
}
async function pagina(nav, tok, vp = { width: 1280, height: 860 }) {
  const ctx = await nav.newContext({ viewport: vp, locale: 'pt-BR', colorScheme: 'dark' });
  await ctx.addInitScript((t) => { try { localStorage.setItem('polaris_access_token', t); localStorage.setItem('polaris_cookies_consent', '1'); } catch (e) {} }, tok);
  await ctx.route('**/api/polaris.php', (r) => r.continue({ headers: { ...r.request().headers(), 'x-forwarded-proto': 'https' } }));   // o que o proxy da hospedagem faz
  const p = await ctx.newPage();
  p.on('pageerror', (e) => errosConsole.push(e.message)); p.on('console', (m) => { if (m.type() === 'error' && !/favicon|\.mp4|404/.test(m.text())) errosConsole.push(m.text()); });
  p.on('dialog', (d) => d.accept(d.type() === 'prompt' ? (d.message().includes('Motivo') ? 'Cliente desistiu' : 'pix-teste-123') : undefined));
  return p;
}
const foto = (p, n) => p.screenshot({ path: path.join(FOTOS, n + '.png'), fullPage: true });
// o polaris.php limita 20 chamadas/min por pessoa; o robô navega mais rápido que gente, então zera o contador a cada tela
const zerarLimites = () => { for (const f of ['rate-limit.json', 'rate-limiter.json']) try { fs.unlinkSync(path.join(SEC, f)); } catch (e) {} };
const ir = async (p, hash) => { zerarLimites(); await p.goto(BASE + '/community/index.html' + hash); await p.reload(); };   // mesmo endereço não recarrega sozinho

(async () => {
  sql(`DELETE FROM cg_pedidos WHERE produto_id='${PROD}'; DELETE FROM cg_limites`);
  await api('tok-master', 'mart_salvar_produto', { produto_id: PROD, nome: 'Camiseta Polaris', preco_dolar: 12.5, estoque: 3, tipo: 'interno', descricao: 'Algodão, estampa da estrela.' });
  fs.writeFileSync(path.join(SEC, 'saldos-extra.json'), JSON.stringify({ ana: 50, bruno: 0 }));
  const cfg = path.join(SEC, 'config.php'); const cfgOriginal = fs.readFileSync(cfg, 'utf8');
  const nav = await chromium.launch();
  try {
    console.log('== Ana compra pela tela e paga com o saldo');
    const ana = await pagina(nav, 'tok-ana');
    await ir(ana, '#/comprar/' + PROD);
    await ana.getByRole('heading', { name: 'Camiseta Polaris' }).waitFor({ timeout: 15000 });
    confere('tela de compra mostra o produto e 3 disponíveis', await ana.getByText('3 disponível(is)').isVisible());
    await ana.getByLabel('Quantidade').fill('2');
    confere('total recalculado: US$ 25,00', await ana.getByText('Total: US$ 25,00').isVisible());
    await foto(ana, '01-comprar');
    await ana.getByRole('button', { name: 'Fazer pedido' }).click();
    await ana.waitForURL(/#\/pedido\//);
    await ana.getByText('Aguardando pagamento').first().waitFor();
    await ana.getByText('Seu saldo: US$ 50,00').waitFor();
    confere('pedido criado: aguardando, com botão de pagar com saldo', await ana.getByRole('button', { name: /Pagar US\$ 25,00 com o saldo/ }).isVisible());
    const vitrine = (await api('tok-bruno', 'mart_catalogo')).itens.find((i) => i.id === PROD).estoque;
    confere('vitrine do Mart já desconta as 2 reservadas (mostra 1)', vitrine === 1, vitrine);
    await foto(ana, '02-pedido-aguardando');
    zerarLimites(); await ana.getByRole('button', { name: /Pagar US\$ 25,00 com o saldo/ }).click();
    await ana.getByText('pago com o saldo do Polaris Bank').waitFor({ timeout: 15000 });
    confere('pago na tela; saldo da Ana 50 → 25', saldo('ana') === 25, saldo('ana'));
    await foto(ana, '03-pedido-pago');
    const pid = ana.url().split('#/pedido/')[1];

    console.log('== admin envia; Ana confirma o recebimento');
    const adm = await pagina(nav, 'tok-master');
    await ir(adm, '#/pedidos/admin');
    const linha = (estado) => adm.locator('.pedido', { hasText: 'Camiseta Polaris' }).filter({ has: adm.locator('.selo', { hasText: new RegExp('^' + estado + '$') }) });
    await linha('Pago').waitFor({ timeout: 15000 });
    await foto(adm, '04-admin-a-enviar');
    await linha('Pago').getByRole('button', { name: 'Marcar enviado' }).click();
    await linha('Enviado').waitFor();
    confere('admin marcou enviado pela tela', sql(`SELECT estado FROM cg_pedidos WHERE pedido_id='${pid}'`) === 'enviado');
    await ir(ana, '#/pedido/' + pid);
    await ana.getByRole('button', { name: 'Recebi o pedido' }).click();
    await ana.getByText('Entregue').first().waitFor();
    confere('Ana confirmou o recebimento: concluído', sql(`SELECT estado FROM cg_pedidos WHERE pedido_id='${pid}'`) === 'concluido');

    console.log('== segundo pedido pago e reembolsado pelo admin: volta ao saldo');
    await ir(ana, '#/comprar/' + PROD);
    await ana.getByRole('button', { name: 'Fazer pedido' }).click(); await ana.waitForURL(/#\/pedido\//);
    await ana.getByRole('button', { name: /Pagar US\$ 12,50/ }).click(); await ana.getByText('pago com o saldo do Polaris Bank').waitFor({ timeout: 15000 });
    confere('saldo 25 → 12,50', saldo('ana') === 12.5, saldo('ana'));
    await ir(adm, '#/pedidos/admin'); await linha('Pago').waitFor({ timeout: 15000 });
    await linha('Pago').getByRole('button', { name: 'Reembolsar' }).click();
    await linha('Reembolsado').waitFor({ timeout: 15000 });
    confere('reembolso pela tela devolveu ao saldo (12,50 → 25)', saldo('ana') === 25, saldo('ana'));
    await foto(adm, '05-admin-encerrados');
    await ir(ana, '#/pedidos'); await ana.getByRole('heading', { name: 'Meus pedidos' }).waitFor();
    confere('Meus pedidos lista os 2 (Entregue e Reembolsado)', await ana.getByText('Entregue').isVisible() && await ana.getByText('Reembolsado').isVisible());
    await foto(ana, '06-meus-pedidos');

    console.log('== trava do dinheiro real desligada');
    fs.writeFileSync(cfg, cfgOriginal.replace("define('POLARIS_MART_DINHEIRO_REAL', true);", "define('POLARIS_MART_DINHEIRO_REAL', false);"));
    await ir(ana, '#/comprar/' + PROD); await ana.getByRole('button', { name: 'Fazer pedido' }).click(); await ana.waitForURL(/#\/pedido\//);
    await ana.getByText('A equipe confirma o pagamento').waitFor();
    confere('sem a trava: a tela não oferece pagar com saldo e explica a confirmação', (await ana.getByRole('button', { name: /com o saldo/ }).count()) === 0);
    await foto(ana, '07-trava-desligada');
    fs.writeFileSync(cfg, cfgOriginal);

    console.log('== celular');
    const cel = await pagina(nav, 'tok-ana', { width: 390, height: 844 });
    await ir(cel, '#/comprar/' + PROD); await cel.getByRole('heading', { name: 'Camiseta Polaris' }).waitFor({ timeout: 15000 });
    const largura = await cel.evaluate(() => [document.documentElement.scrollWidth, innerWidth]);
    confere('celular: sem rolagem lateral', largura[0] <= largura[1] + 1, largura);
    await foto(cel, '08-celular-comprar');
    await ir(cel, '#/pedidos'); await cel.getByRole('heading', { name: 'Meus pedidos' }).waitFor();
    await foto(cel, '09-celular-pedidos');
    confere('nenhum erro de JavaScript', errosConsole.length === 0, errosConsole.join(' | '));
  } catch (e) {
    for (const c of nav.contexts()) for (const pg of c.pages()) {
      const n = 'falha-' + Math.random().toString(36).slice(2, 7); await pg.screenshot({ path: path.join(FOTOS, n + '.png'), fullPage: true }).catch(() => {});
      console.log('  tela', n, pg.url(), '· aviso:', await pg.locator('.aviso').textContent().catch(() => '—'));
    }
    throw e;
  } finally {
    fs.writeFileSync(cfg, cfgOriginal); await nav.close();
    sql(`DELETE FROM cg_pedidos WHERE produto_id='${PROD}'`);
  }
  console.log(`\nRESULTADO: ${ok} ok, ${falhas} falhas`); process.exit(falhas ? 1 : 0);
})().catch((e) => { console.error(e); process.exit(1); });
