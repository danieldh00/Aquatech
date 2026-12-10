// Voorraadweergave per artikel in de webshop (TAK-0011): de vaste statussen, de controle in de API en de tekst op de productpagina.
const test = require('node:test');
const assert = require('node:assert');
const StockDisplay = require('../src/webshop/stock-display');
const { createApp } = require('../src/server');
const { openDb } = require('../src/database/db');
const { createStore } = require('../src/platform/store');
const { createLogin, createClient, listen } = require('./helpers/http-client');

const PW = 'Tuin-Plan-2026!';

test('stock-display: sanitize kent de vaste statussen en weigert onbekende waarden', () => {
  assert.deepStrictEqual(StockDisplay.sanitize(undefined, undefined), { status: 'auto', days: null });
  assert.deepStrictEqual(StockDisplay.sanitize('voorraad', 7), { status: 'voorraad', days: null });
  assert.deepStrictEqual(StockDisplay.sanitize('nalevering', '10'), { status: 'nalevering', days: 10 });
  assert.deepStrictEqual(StockDisplay.sanitize('nalevering', ''), { status: 'nalevering', days: null });
  assert.strictEqual(StockDisplay.sanitize('nalevering', -1).field, 'stockDisplayDays');
  assert.strictEqual(StockDisplay.sanitize('nalevering', 1.5).field, 'stockDisplayDays');
  assert.strictEqual(StockDisplay.sanitize('nalevering', 366).field, 'stockDisplayDays');
  assert.strictEqual(StockDisplay.sanitize('zomaar', null).field, 'stockDisplay');
});

test('stock-display: displayOf geeft de tekst per status en niets bij automatisch', () => {
  assert.strictEqual(StockDisplay.displayOf('auto', null), null);
  assert.strictEqual(StockDisplay.displayOf('voorraad', null).text, 'Op voorraad');
  assert.strictEqual(StockDisplay.displayOf('aantal', null, 12).text, '12 op voorraad');
  assert.strictEqual(StockDisplay.displayOf('aantal', null, 0).text, 'Op voorraad');
  assert.strictEqual(StockDisplay.displayOf('nalevering', 10).text, 'In nalevering, levertijd ca. 10 dagen');
  assert.strictEqual(StockDisplay.displayOf('nalevering', 1).text, 'In nalevering, levertijd ca. 1 dag');
  assert.strictEqual(StockDisplay.displayOf('niet_leverbaar', null).available, false);
  assert.strictEqual(StockDisplay.displayOf('samengesteld', null).text, 'Wordt samengesteld');
});

test('webshop: een gekozen voorraadweergave vervangt de standaardtekst op de productpagina', async () => {
  const db = openDb();
  const store = createStore(db);
  const main = store.ensureTenant().id;
  await store.createAccount(main, { username: 'baas', displayName: 'Baas', role: 'beheerder', password: PW }, { platformAdmin: true });
  const { server, base } = await listen(createApp({ env: { MULTITENANCY: '1', AUTO_WORK_ORDER: '0' }, secret: 'g'.repeat(64), db }));
  try {
    const admin = await createLogin(base, { password: PW })('baas');
    const anonymous = createClient(base);
    const created = (await admin.post('/app/api/stock/items', { code: 'VD-1', name: 'Pomp nalevering', onHand: 5, salePrice: 50, stockDisplay: 'nalevering', stockDisplayDays: 10 })).body;
    assert.ok(created.id, JSON.stringify(created));
    await admin.post('/app/api/stock/items', { code: 'VD-3', name: 'Pomp niet leverbaar', onHand: 5, salePrice: 50, stockDisplay: 'niet_leverbaar' });
    await admin.post('/app/api/stock/items', { code: 'VD-2', name: 'Pomp gewoon', onHand: 5, salePrice: 50 });
    assert.strictEqual((await admin.put('/app/api/admin/settings', { storefront: true, shopClarity: { enabled: false } })).status, 200);
    const fetched = (await admin.get(`/app/api/stock/items/${created.id}`)).body;
    assert.strictEqual(fetched.stockDisplay, 'nalevering');
    assert.strictEqual(fetched.stockDisplayDays, 10);
    const page = await anonymous.get('/product/pomp-nalevering-vd-1/');
    assert.strictEqual(page.status, 200);
    assert.match(page.text, /In nalevering, levertijd ca\. 10 dagen/);
    assert.ok(!page.text.includes('class="lead-time"'));
    const plain = await anonymous.get('/product/pomp-gewoon-vd-2/');
    assert.strictEqual(plain.status, 200);
    assert.match(plain.text, /class="stock in"/);
    assert.ok(!plain.text.includes('In nalevering'));
    // Een vaste weergave telt ook als beschikbaarheid: niet leverbaar met voorraad staat als niet op voorraad (pagina, feed en gestructureerde gegevens).
    const unavailable = await anonymous.get('/product/pomp-niet-leverbaar-vd-3/');
    assert.strictEqual(unavailable.status, 200);
    assert.match(unavailable.text, /Niet leverbaar/);
    assert.match(unavailable.text, /class="stock out"/);
    const bad = await admin.put(`/app/api/stock/items/${created.id}`, { stockDisplay: 'nalevering', stockDisplayDays: -3 });
    assert.strictEqual(bad.status, 400);
    const cleared = await admin.put(`/app/api/stock/items/${created.id}`, { stockDisplay: 'auto' });
    assert.strictEqual(cleared.status, 200);
    assert.strictEqual((await admin.get(`/app/api/stock/items/${created.id}`)).body.stockDisplay, 'auto');
  } finally {
    server.close();
  }
});
