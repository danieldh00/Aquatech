// Vracht van inkomende zendingen in de kostprijs (TAK-0018): de verdeling van een vrachtfactuur, de rangorde van de regels, de FIFO-lagen met vracht
// (kostprijs bij uitgifte en voorraadwaarde), de schatting van de vorige levering en de routes met rechten en scheiding tussen organisaties.
const test = require('node:test');
const { after } = test;
const assert = require('node:assert');
const { createApp } = require('../src/server');
const { openDb } = require('../src/database/db');
const { createStore } = require('../src/platform/store');
const { createStockStore } = require('../src/artikelen/stock');
const Freight = require('../src/artikelen/freight');
const { createLogin, listen } = require('./helpers/http-client');

const PW = 'Tuin-Plan-2026!';
const SECRET = 'v'.repeat(64);
const servers = [];
after(() => { for (const server of servers) server.close(); });

const SETTINGS = Freight.sanitizeFreightSettings({});
const PERCENTAGE = { mode: 'percentage', pct: 3, perQty: null, ldm: null };
/**
 * Een verdeelregel per eenheid in trailers (13,6 laadmeter).
 * @param {number} perQty Stuks per trailer.
 * @returns {object} De regel.
 */
const TRAILER = (perQty) => ({ mode: 'per_eenheid', pct: 3, perQty, ldm: 13.6 });

test('verdeling: het rekenvoorbeeld van de melding (900 euro over vier regels)', () => {
  const { amounts, basis } = Freight.allocate(900, [
    { id: 'koppelingen', qty: 100, unitCost: 20, rule: PERCENTAGE },
    { id: 'tyleen-50', qty: 20, unitCost: 100, rule: TRAILER(60) },
    { id: 'tyleen-25', qty: 60, unitCost: 40, rule: TRAILER(240) },
    { id: 'druppel', qty: 40, unitCost: 60, rule: TRAILER(160) },
  ]);
  assert.strictEqual(basis, 'regels');
  assert.deepStrictEqual([...amounts.values()], [60, 336, 252, 252]);
});

test('verdeling: zonder regels per eenheid of met een te groot percentagedeel gaat alles naar inkoopwaarde', () => {
  const onlyPercentage = Freight.allocate(100, [
    { id: 'a', qty: 1, unitCost: 100, rule: PERCENTAGE },
    { id: 'b', qty: 1, unitCost: 300, rule: PERCENTAGE },
  ]);
  assert.strictEqual(onlyPercentage.basis, 'inkoopwaarde');
  assert.deepStrictEqual([...onlyPercentage.amounts.values()], [25, 75]);
  // 3% van 10.000 is 300, meer dan de factuur van 50.
  const tooMuch = Freight.allocate(50, [
    { id: 'a', qty: 1, unitCost: 10000, rule: PERCENTAGE },
    { id: 'b', qty: 10, unitCost: 1, rule: TRAILER(10) },
  ]);
  assert.strictEqual(tooMuch.basis, 'inkoopwaarde');
  assert.strictEqual([...tooMuch.amounts.values()].reduce((sum, amount) => sum + amount, 0), 50);
});

test('verdeling: het totaal is altijd exact het factuurbedrag, ook bij afrondingsverschil en onbekende prijzen', () => {
  const lines = ['a', 'b', 'c'].map((id) => ({ id, qty: 1, unitCost: 10, rule: PERCENTAGE }));
  const { amounts } = Freight.allocate(100, lines);
  const total = Math.round([...amounts.values()].reduce((sum, amount) => sum + amount, 0) * 100);
  assert.strictEqual(total, 10000);
  const unknown = Freight.allocate(10, [{ id: 'a', qty: 2, unitCost: null, rule: PERCENTAGE }, { id: 'b', qty: 3, unitCost: null, rule: PERCENTAGE }]);
  assert.deepStrictEqual([...unknown.amounts.values()], [4, 6], 'zonder prijzen telt het aantal');
});

test('regel: artikel gaat voor artikelgroep, tweede categorie, hoofdcategorie en standaard; Per eenheid zonder aantal valt terug', () => {
  const unitRule = { mode: 'per_eenheid', pct: null, perQty: 60, unit: 'trailer' };
  assert.strictEqual(Freight.resolveRule({}, SETTINGS).source, 'standaard');
  assert.strictEqual(Freight.resolveRule({ parent: { mode: 'percentage', pct: 5 } }, SETTINGS).pct, 5);
  const category = Freight.resolveRule({ category: { mode: 'percentage', pct: null }, parent: { mode: 'percentage', pct: 9 } }, SETTINGS);
  assert.deepStrictEqual([category.source, category.pct], ['categorie', 3], 'leeg percentage = standaard, de tweede categorie wint');
  const item = Freight.resolveRule({ item: unitRule, category: { mode: 'percentage', pct: 1 } }, SETTINGS);
  assert.deepStrictEqual([item.source, item.mode, item.ldm], ['artikel', 'per_eenheid', 13.6]);
  const missing = Freight.resolveRule({ item: { mode: 'per_eenheid', pct: null, perQty: null, unit: 'trailer' } }, SETTINGS);
  assert.deepStrictEqual([missing.mode, missing.pct], ['percentage', 3]);
  assert.match(missing.warning, /standaardpercentage/);
});

test('instelling en regel opschonen', () => {
  assert.deepStrictEqual(Freight.sanitizeFreightSettings({ defaultPct: 500 }).defaultPct, 3);
  assert.deepStrictEqual(Freight.sanitizeFreightSettings({ defaultPct: '4,5' }).defaultPct, 3, 'een tekst met komma is geen getal');
  const custom = Freight.sanitizeFreightSettings({ defaultPct: 2.5, units: [{ label: 'Bestelbus', ldm: 3 }, { label: 'Bestelbus', ldm: 4 }, { label: 'Kapot', ldm: 0 }] });
  assert.deepStrictEqual(custom, { defaultPct: 2.5, units: [{ key: 'bestelbus', label: 'Bestelbus', ldm: 3 }] });
  assert.strictEqual(Freight.sanitizeRule({ mode: 'raar' }, ['trailer']).field, 'mode');
  assert.strictEqual(Freight.sanitizeRule({ mode: 'percentage', pct: 101 }, ['trailer']).field, 'pct');
  assert.strictEqual(Freight.sanitizeRule({ mode: 'per_eenheid', perQty: 0, unit: 'trailer' }, ['trailer']).field, 'perQty');
  assert.strictEqual(Freight.sanitizeRule({ mode: 'per_eenheid', perQty: 5, unit: 'boot' }, ['trailer']).field, 'unit');
});

/**
 * Een lege omgeving met voorraad en vrachtopslag (instelling standaard).
 * @returns {{ db: object, stock: object, freight: object, tenantId: string }} De opslag.
 */
function fresh() {
  const db = openDb();
  const tenantId = createStore(db).ensureTenant().id;
  const stock = createStockStore(db);
  const settings = { get: () => ({}), update: () => {} };
  return { db, stock, freight: Freight.createFreightStore(db, { stock, settingsOf: () => settings }), tenantId };
}

/**
 * Boekt een ontvangst en geeft de laag terug.
 * @param {object} ctx De opslag uit fresh().
 * @param {object} item Het artikel.
 * @param {number} qty Het aantal.
 * @param {number} unitCost De inkoopprijs.
 * @returns {object} De laagrij.
 */
function receive({ db, stock, tenantId }, item, qty, unitCost) {
  stock.move(tenantId, null, item.id, { kind: 'ontvangst', qty, unitCost, note: 'Pakbon' });
  return db.prepare("SELECT id, freight_unit_cost, freight_source FROM stock_layers WHERE tenant_id = ? AND item_id = ? AND source = 'ontvangst' ORDER BY created_at DESC, id LIMIT 1").get(tenantId, item.id);
}

test('vrachtfactuur boeken: verdeling, vracht per eenheid in de laag, kostprijs bij uitgifte en voorraadwaarde', () => {
  const ctx = fresh();
  const { stock, freight, tenantId } = ctx;
  const coupling = stock.create(tenantId, null, { code: 'A', name: 'Koppeling', costPrice: 20 }).item;
  const hose = stock.create(tenantId, null, { code: 'B', name: 'Tyleenslang', costPrice: 100 }).item;
  freight.setRule(tenantId, 'item', hose.id, { mode: 'per_eenheid', perQty: 60, unit: 'trailer' });
  const layerA = receive(ctx, coupling, 100, 20);
  const layerB = receive(ctx, hose, 20, 100);
  const body = { amount: 900, carrier: 'DSV', invoiceNumber: 'F-1', invoiceDate: '2026-12-01', layerIds: [layerA.id, layerB.id] };
  const preview = freight.preview(tenantId, body).result;
  assert.deepStrictEqual(preview.lines.map((line) => line.amount), [60, 840]);
  const booked = freight.book(tenantId, body, null);
  assert.ifError(booked.error);
  const layers = Object.fromEntries(stock.get(tenantId, coupling.id).layers.concat(stock.get(tenantId, hose.id).layers).map((layer) => [layer.qty, layer]));
  assert.strictEqual(layers[100].freightUnitCost, 0.6);
  assert.strictEqual(layers[100].freightSource, 'factuur');
  assert.deepStrictEqual(layers[100].invoices, ['F-1']);
  assert.strictEqual(layers[20].freightUnitCost, 42);
  assert.strictEqual(layers[20].totalUnitCost, 142);
  // Het artikel toont de vracht van de laatste levering.
  assert.strictEqual(stock.get(tenantId, hose.id).transportCost, 42);
  // Voorraadwaarde = inkoop plus vracht van wat er nog in de lagen zit.
  assert.strictEqual(stock.stockValue(tenantId).value, 100 * 20.6 + 20 * 142);
  // Uitgifte: kostprijs van de laag = inkoopprijs + vracht per eenheid.
  stock.book(tenantId, hose.id, -5, { kind: 'afboeking', source: 'test' });
  const entry = ctx.db.prepare('SELECT unit_cost FROM stock_cost_entries WHERE tenant_id = ? AND item_id = ? AND qty < 0').get(tenantId, hose.id);
  assert.strictEqual(Number(entry.unit_cost), 142);
  // Dezelfde factuur kan niet nog een keer.
  assert.strictEqual(freight.book(tenantId, body, null).code, 'duplicate_invoice');
});

test('vracht: een latere factuur werkt alleen het resterende deel bij, verkochte stuks houden hun kostprijs; een nieuwe ontvangst krijgt een schatting', () => {
  const ctx = fresh();
  const { stock, freight, tenantId, db } = ctx;
  const item = stock.create(tenantId, null, { code: 'T', name: 'Slang', costPrice: 10 }).item;
  const first = receive(ctx, item, 10, 10);
  stock.book(tenantId, item.id, -4, { kind: 'afboeking', source: 'test' });
  assert.strictEqual(freight.book(tenantId, { amount: 50, carrier: 'DSV', invoiceNumber: 'F-1', layerIds: [first.id] }, null).invoice.lines[0].amount, 50);
  const sold = db.prepare('SELECT unit_cost FROM stock_cost_entries WHERE tenant_id = ? AND item_id = ? AND qty < 0').get(tenantId, item.id);
  assert.strictEqual(Number(sold.unit_cost), 10, 'wat vóór de factuur is verkocht, blijft zoals het was');
  assert.strictEqual(stock.stockValue(tenantId).value, 6 * 15, 'de resterende 6 stuks kosten 10 + 5');
  // De volgende ontvangst krijgt de vracht per eenheid van de vorige, als schatting.
  const second = receive(ctx, item, 5, 11);
  assert.strictEqual(Number(second.freight_unit_cost), 5);
  assert.strictEqual(second.freight_source, 'geschat');
  // Eigen factuur voor die ontvangst vervangt de schatting.
  freight.book(tenantId, { amount: 10, carrier: 'DSV', invoiceNumber: 'F-2', layerIds: [second.id] }, null);
  const row = db.prepare('SELECT freight_unit_cost, freight_source FROM stock_layers WHERE tenant_id = ? AND id = ?').get(tenantId, second.id);
  assert.deepStrictEqual([Number(row.freight_unit_cost), row.freight_source], [2, 'factuur']);
  // Een tweede factuur op dezelfde ontvangst telt erbij op.
  freight.book(tenantId, { amount: 5, carrier: 'Post', invoiceNumber: 'P-1', layerIds: [second.id] }, null);
  assert.strictEqual(Number(db.prepare('SELECT freight_unit_cost FROM stock_layers WHERE tenant_id = ? AND id = ?').get(tenantId, second.id).freight_unit_cost), 3);
});

test('vrachtfactuur: onbekende of niet-ontvangen laag en ongeldige invoer worden geweigerd, zonder iets te schrijven', () => {
  const ctx = fresh();
  const { stock, freight, tenantId, db } = ctx;
  const item = stock.create(tenantId, null, { code: 'X', name: 'X', costPrice: 1 }).item;
  const layer = receive(ctx, item, 1, 1);
  const unknown = '00000000-0000-4000-8000-0000000000ff';
  assert.strictEqual(freight.book(tenantId, { amount: 10, invoiceNumber: 'F', layerIds: [layer.id, unknown] }, null).status, 404);
  assert.strictEqual(freight.book(tenantId, { amount: 0, invoiceNumber: 'F', layerIds: [layer.id] }, null).field, 'amount');
  assert.strictEqual(freight.book(tenantId, { amount: 10, layerIds: [layer.id] }, null).field, 'invoiceNumber');
  assert.strictEqual(freight.book(tenantId, { amount: 10, invoiceNumber: 'F', invoiceDate: '2026-02-30', layerIds: [layer.id] }, null).field, 'invoiceDate');
  assert.strictEqual(freight.book(tenantId, { amount: 10, invoiceNumber: 'F', layerIds: [] }, null).field, 'layerIds');
  const beginLayer = db.prepare("SELECT id FROM stock_layers WHERE tenant_id = ? AND source = 'ontvangst'").get(tenantId);
  db.prepare("UPDATE stock_layers SET source = 'telling' WHERE tenant_id = ? AND id = ?").run(tenantId, beginLayer.id);
  assert.strictEqual(freight.book(tenantId, { amount: 10, invoiceNumber: 'F', layerIds: [layer.id] }, null).status, 400);
  assert.strictEqual(freight.invoices(tenantId).length, 0);
});

/**
 * Twee organisaties met een beheerder, een installateur en een klant, plus een testserver.
 * @returns {Promise<object>} db, admin, staff, klant en vreemd (clients).
 */
async function setup() {
  const db = openDb();
  const store = createStore(db);
  const main = store.ensureTenant().id;
  await store.createAccount(main, { username: 'baas', displayName: 'Baas', role: 'beheerder', password: PW }, { platformAdmin: true });
  await store.createAccount(main, { username: 'kees', displayName: 'Kees', role: 'installateur', password: PW });
  await store.createAccount(main, { username: 'klant', displayName: 'Klant', role: 'klant', password: PW });
  const other = store.createTenant({ slug: 'ander', name: 'Ander BV' }).tenant;
  await store.createAccount(other.id, { username: 'vreemd', displayName: 'Vreemd', role: 'beheerder', password: PW, mustChangePassword: false });
  const { server, base } = await listen(createApp({ env: { MULTITENANCY: '1' }, secret: SECRET, db }));
  servers.push(server);
  const as = createLogin(base, { password: PW });
  return { db, admin: await as('baas'), staff: await as('kees'), klant: await as('klant'), vreemd: await as('vreemd', 'ander') };
}

test('vracht-routes: rechten, instelling, regel per artikel en categorie, scheiding tussen organisaties', async () => {
  const { admin, staff, klant, vreemd } = await setup();
  assert.strictEqual((await klant.get('/app/api/stock/freight/settings')).status, 403);
  assert.strictEqual((await staff.get('/app/api/stock/freight/settings')).body.defaultPct, 3);
  assert.strictEqual((await staff.put('/app/api/stock/freight/settings', { defaultPct: 4 })).status, 403);
  const saved = await admin.put('/app/api/stock/freight/settings', { defaultPct: 4, units: [{ label: 'Trailer', ldm: 13.6 }] });
  assert.deepStrictEqual([saved.body.defaultPct, saved.body.units.length], [4, 1]);
  const item = (await admin.post('/app/api/stock/items', { code: 'SL', name: 'Slang', onHand: 0, costPrice: 5 })).body.item || (await admin.get('/app/api/stock')).body.items[0];
  const rule = await staff.put(`/app/api/stock/items/${item.id}/freight`, { mode: 'per_eenheid', perQty: 60, unit: 'trailer' });
  assert.strictEqual(rule.status, 200, JSON.stringify(rule.body));
  assert.strictEqual(rule.body.resolved.ldm, 13.6);
  assert.strictEqual((await staff.put(`/app/api/stock/items/${item.id}/freight`, { mode: 'per_eenheid', perQty: 60, unit: 'boot' })).status, 400);
  assert.strictEqual((await klant.put(`/app/api/stock/items/${item.id}/freight`, { mode: 'percentage' })).status, 403);
  assert.strictEqual((await vreemd.get(`/app/api/stock/items/${item.id}/freight`)).status, 404);
  assert.strictEqual((await vreemd.put(`/app/api/stock/items/${item.id}/freight`, { mode: 'percentage' })).status, 404);
  // Categorie: hoofd- en tweede categorie, de regel van de tweede wint.
  const main = (await admin.post('/app/api/stock/categories', { name: 'Slang' })).body;
  const child = (await admin.post('/app/api/stock/categories', { name: 'Tyleen', parentId: main.id })).body;
  assert.strictEqual((await admin.put(`/app/api/stock/categories/${main.id}/freight`, { mode: 'percentage', pct: 8 })).status, 200);
  const childView = await admin.put(`/app/api/stock/categories/${child.id}/freight`, { mode: 'percentage', pct: 2 });
  assert.strictEqual(childView.body.resolved.pct, 2);
  const list = (await admin.get('/app/api/stock/categories')).body.categories;
  assert.strictEqual(list.find((category) => category.id === main.id).freight.pct, 8);
  assert.strictEqual((await vreemd.put(`/app/api/stock/categories/${child.id}/freight`, { mode: 'percentage' })).status, 404);
  // Een vrachtfactuur boeken: ontvangst, voorbeeld en boeken; een andere organisatie ziet niets.
  await admin.post(`/app/api/stock/items/${item.id}/movements`, { kind: 'ontvangst', qty: 10, unitCost: 5, note: 'Pakbon 1' });
  const layers = (await staff.get('/app/api/stock/freight/layers')).body.items;
  assert.strictEqual(layers.length, 1);
  assert.strictEqual((await vreemd.get('/app/api/stock/freight/layers')).body.items.length, 0);
  const body = { amount: 25, carrier: 'DSV', invoiceNumber: 'F-9', layerIds: [layers[0].layerId] };
  assert.strictEqual((await klant.post('/app/api/stock/freight/invoices', body)).status, 403);
  assert.strictEqual((await vreemd.post('/app/api/stock/freight/invoices', body)).status, 404);
  assert.strictEqual((await staff.post('/app/api/stock/freight/preview', body)).body.lines[0].amount, 25);
  const booked = await staff.post('/app/api/stock/freight/invoices', body);
  assert.strictEqual(booked.status, 201, JSON.stringify(booked.body));
  assert.strictEqual((await staff.post('/app/api/stock/freight/invoices', body)).status, 409);
  const invoiceId = (await staff.get('/app/api/stock/freight/invoices')).body.items[0].id;
  assert.strictEqual((await staff.get(`/app/api/stock/freight/invoices/${invoiceId}`)).body.invoice.lines[0].perUnit, 2.5);
  assert.strictEqual((await vreemd.get(`/app/api/stock/freight/invoices/${invoiceId}`)).status, 404);
  assert.strictEqual((await vreemd.get('/app/api/stock/freight/invoices')).body.items.length, 0);
  assert.strictEqual((await staff.get('/app/api/stock/freight/layers')).body.items.length, 0, 'met een factuur staat de ontvangst niet meer open');
  assert.strictEqual((await staff.get('/app/api/stock/freight/layers?all=1')).body.items.length, 1);
});
