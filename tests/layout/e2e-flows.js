/**
 * End-to-end-flows: start de app in dit proces (PostgreSQL via TEST_DATABASE_URL, nagebootste Mollie, PDOK en mailserver) en
 * loopt met Playwright in een echte browser de belangrijkste klantreizen door; elke reis eindigt met controles op wat de server
 * heeft vastgelegd (bestelling, betaling, mail). Gebruik: `node e2e-flows.js [--flow=gast]`; exitcode 1 bij een mislukte reis.
 * Flows: gast (bestelt als gast en betaalt online) en offerte (klant keurt een openbare offerte goed, de beheerder maakt er een factuur van).
 */
const path = require('path');
const assert = require('node:assert');
const { chromium } = require('playwright');

const BACKEND = path.join(__dirname, '..', '..', 'hub', 'backend');
const { createApp } = require(path.join(BACKEND, 'src', 'server'));
const { openDb } = require(path.join(BACKEND, 'src', 'database', 'db'));
const { createStore } = require(path.join(BACKEND, 'src', 'platform', 'store'));
const { createClient, listen } = require(path.join(BACKEND, 'test', 'helpers', 'http-client'));
const { createMollieFake } = require(path.join(BACKEND, 'test', 'helpers', 'mollie-fake'));
const { createPdokFake } = require(path.join(BACKEND, 'test', 'helpers', 'pdok-fake'));

const PASSWORD = 'Tuin-Plan-2026!';
const flows = [];

/**
 * Registreert een flow.
 * @param {string} name Korte naam (voor --flow=).
 * @param {function(object): Promise<void>} run De flow; krijgt de wereld ({ base, admin, page, mails, mollie, app }).
 * @returns {void}
 */
const flow = (name, run) => flows.push({ name, run });

/**
 * Wacht tot een voorwaarde waar is.
 * @param {function(): *} check Geeft iets waars zodra het klaar is.
 * @param {string} what Waar we op wachten (voor de foutmelding).
 * @returns {Promise<*>} De waarde van check.
 */
async function until(check, what) {
  for (let attempt = 0; attempt < 100; attempt += 1) {
    const value = await check();
    if (value) return value;
    await new Promise((resolve) => setTimeout(resolve, 100));
  }
  throw new Error(`Niet bereikt: ${what}`);
}

/**
 * Bouwt de wereld: hoofdtenant met beheerder, webshop met online betalen (nagebootste Mollie), een artikel en een mailsink.
 * @returns {Promise<object>} base, server, admin (client), mails, mollie, app, db.
 */
async function buildWorld() {
  const db = openDb();
  const store = createStore(db);
  const main = store.ensureTenant().id;
  await store.createAccount(main, { username: 'baas', displayName: 'Baas', role: 'beheerder', password: PASSWORD, mustChangePassword: false }, { platformAdmin: true });
  const mails = [];
  const mollie = createMollieFake();
  const app = createApp({
    env: { ADMIN_TOTP_REQUIRED: '0', SHOP_EMAIL_VERIFICATION: '0' }, secret: 'e'.repeat(64), db, loginDelayMs: 0, mollieFetch: mollie.fetchImpl, addressFetch: createPdokFake().fetchImpl,
    mailerFor: () => ({ configured: () => true, send: async (message) => { mails.push(message); return {}; } }),
  });
  const { server, base } = await listen(app);
  const admin = createClient(base);
  assert.strictEqual((await admin.login('baas', PASSWORD)).status, 200);
  const saved = await admin.put('/app/api/admin/settings', {
    storefront: true, shopOrdering: true, shopClarity: { enabled: false },
    shopShipping: { pickup: { enabled: true }, dpd: { enabled: true, defaultWeightGrams: 1000, zones: [{ country: 'NL', tiers: [{ upToGrams: 2000, price: 6.95 }] }] } },
    shopPayment: { online: true, publicUrl: `${base}/`, onAccount: 'iedereen', holdHours: 24 }, mollieApiKey: 'test_abcdefghij1234567',
  });
  assert.strictEqual(saved.status, 200, JSON.stringify(saved.body));
  assert.strictEqual((await admin.post('/app/api/stock/items', { code: 'BUS', name: 'Sproeier Hunter', onHand: 50, salePrice: 10, weightGrams: 400 })).status, 201);
  return { base, server, admin, mails, mollie, app, db };
}

flow('gast', async ({ base, admin, page, mails, mollie }) => {
  // De doorverwijzing naar Mollie (extern) onderscheppen we: het antwoord van de server blijft het bewijs, de browser gaat niet naar buiten.
  let mollieUrl = '';
  await page.context().route(/\/betalen\/$/, async (route) => {
    const response = await route.fetch({ maxRedirects: 0 });
    mollieUrl = response.headers().location || '';
    await route.fulfill({ status: 200, contentType: 'text/html', body: '<html><body>Doorverwezen naar de betaalpagina</body></html>' });
  });
  await page.goto(`${base}/zoeken/?q=Sproeier`);
  await page.locator('a[href*="product/"]').first().click();
  await page.getByRole('button', { name: 'In winkelwagen' }).first().click();
  await page.goto(`${base}/afrekenen/?gast=1`);
  await page.fill('input[name="name"]', 'Gea Gast');
  await page.fill('input[name="email"]', 'gea@voorbeeld.nl');
  await page.check('input[name="addressManual"]');
  await page.fill('input[name="postcode"]', '8071 AB');
  await page.fill('input[name="street"]', 'Tuinstraat 1');
  await page.fill('input[name="city"]', 'Nunspeet');
  await page.check('input[name="terms"]');
  await page.click('button[name="action"][value="place"]');
  await until(() => mollieUrl, 'doorverwijzing naar de betaalpagina');
  assert.match(mollieUrl, /mollie\.com\/checkout\/select-method\/tr_/);
  const paymentId = /(tr_[A-Za-z0-9]+)/.exec(mollieUrl)[1];
  mollie.set(paymentId, 'paid');
  await page.goto(`${base}/`);
  const order = (await admin.get('/app/api/admin/web-orders')).body.items[0];
  await page.goto(`${base}/bestelling/${order.id}/?betaald=1`);
  const paid = await until(async () => { const current = (await admin.get(`/app/api/admin/web-orders/${order.id}`)).body.order; return current.pay && current.pay.status === 'betaald' ? current : null; }, 'betaling op betaald');
  assert.strictEqual(paid.pay.status, 'betaald');
  await until(() => mails.find((mail) => mail.to === 'gea@voorbeeld.nl'), 'bevestigingsmail aan de gast');
});

flow('offerte', async ({ base, admin, page }) => {
  const quote = (await admin.post('/app/api/quotes', { data: {
    title: 'Beregening', customer: { name: 'Fam. Jansen', email: 'jansen@klant.test' },
    lines: [{ id: 'r1', section: 'arbeid', description: 'Leggen', qty: 2, unit: 'uur', price: 55, vat: 21 }],
  } })).body;
  const shared = await admin.post(`/app/api/quotes/${quote.id}/share`, { url: `${base}/app/openbaar/offerte.html` });
  assert.strictEqual(shared.status, 200, JSON.stringify(shared.body));
  await page.goto(shared.body.share.url);
  await page.fill('[data-name]', 'Klaas Jansen');
  const pad = page.locator('[data-pad]');
  await pad.scrollIntoViewIfNeeded();
  const box = await pad.boundingBox();
  await page.mouse.move(box.x + 20, box.y + 20);
  await page.mouse.down();
  await page.mouse.move(box.x + box.width / 2, box.y + box.height / 2, { steps: 8 });
  await page.mouse.move(box.x + box.width - 20, box.y + 20, { steps: 8 });
  await page.mouse.up();
  const terms = page.locator('input[type="checkbox"]');
  for (let index = 0; index < await terms.count(); index += 1) await terms.nth(index).check();
  await page.locator('[data-accept]').click();
  const accepted = await until(async () => { const current = (await admin.get(`/app/api/quotes/${quote.id}`)).body; return current.status === 'akkoord' ? current : null; }, 'offerte op akkoord');
  assert.strictEqual(accepted.status, 'akkoord');
  const order = await until(async () => (await admin.get('/app/api/workorders')).body.items.find((item) => item.quoteId === quote.id), 'werkorder bij de offerte');
  const invoice = await admin.post('/app/api/invoices', { workOrderId: order.id });
  assert.ok([200, 201].includes(invoice.status), JSON.stringify(invoice.body));
});

/**
 * Voert de gekozen flows uit.
 * @returns {Promise<void>}
 */
async function main() {
  const only = (process.argv.find((arg) => arg.startsWith('--flow=')) || '').slice(7);
  const selected = flows.filter((entry) => !only || entry.name === only);
  if (!selected.length) {
    console.log(`Onbekende flow: ${only}`);
    process.exit(1);
  }
  let world = null;
  let browser = null;
  let failed = 0;
  try {
    world = await buildWorld();
    browser = await chromium.launch(process.env.CHROMIUM_PATH ? { executablePath: process.env.CHROMIUM_PATH, args: ['--no-sandbox'] } : {});
    for (const entry of selected) {
      const context = await browser.newContext({ viewport: { width: 1440, height: 900 } });
      const page = await context.newPage();
      try {
        await entry.run({ ...world, page, context });
        console.log(`OK    ${entry.name}`);
      } catch (error) {
        failed += 1;
        console.log(`FOUT  ${entry.name}: ${String(error && error.message || error).split('\n')[0]}`);
        console.log(`      adres: ${page.url()}`);
      }
      await context.close();
    }
  } catch (error) {
    failed += 1;
    console.log(`FOUT  voorbereiding: ${String(error && error.message || error).split('\n')[0]}`);
  } finally {
    if (browser) await browser.close();
    if (world) {
      world.server.close();
      if (typeof world.db.close === 'function') world.db.close();
    }
  }
  process.exit(failed ? 1 : 0);
}

main();
