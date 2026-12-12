// Prijslijst met inkoopkorting (TAK-0015): bruto x (1 - korting), uitzonderingen per artikel en categorie, ingangsdatum (klaargezet en doorgevoerd),
// handmatig aangepast, onbekende codes (nooit automatisch koppelen), vervallen artikelen, onthouden kolomkeuze, historie, rechten en andere organisatie.
const test = require('node:test');
const { after } = test;
const assert = require('node:assert');
const { createApp } = require('../src/server');
const { openDb } = require('../src/database/db');
const { createStore } = require('../src/platform/store');
const { createLogin, listen } = require('./helpers/http-client');
const { createSupplierStore } = require('../src/artikelen/suppliers');
const { createStockStore } = require('../src/artikelen/stock');
const { applyDueChanges } = require('../src/artikelen/supplier-price-list');

const PW = 'Tuin-Plan-2026!';
const servers = [];
after(() => { for (const server of servers) server.close(); });
const HEADERS = ['Tipo', 'Codice', 'Prezzo'];

/**
 * Hoofdtenant met een installateur, een klant en een andere organisatie, een leverancier met 40% korting en drie artikelen (factor 1,8 op de leverancier-voorkeur).
 * @returns {Promise<object>} De clients, de database, de tenant en de artikelen.
 */
async function setup() {
  const db = openDb();
  const store = createStore(db);
  const main = store.ensureTenant().id;
  await store.createAccount(main, { username: 'monteur', displayName: 'Monteur', role: 'installateur', password: PW }, { mustChangePassword: false });
  await store.createAccount(main, { username: 'klant1', displayName: 'Klant Eén', role: 'klant', password: PW }, { mustChangePassword: false });
  const other = store.createTenant({ slug: 'ander', name: 'Ander BV' }).tenant;
  await store.createAccount(other.id, { username: 'vreemd', displayName: 'Vreemd', role: 'beheerder', password: PW, mustChangePassword: false });
  const { server, base } = await listen(createApp({ env: { MULTITENANCY: '1' }, secret: 'd'.repeat(64), db, loginDelayMs: 0 }));
  servers.push(server);
  const as = createLogin(base, { password: PW });
  const installer = await as('monteur');
  const supplier = (await installer.post('/app/api/suppliers', { name: 'Pedrollo', defaultDiscountPct: 40, discountNote: '40% op alles' })).body;
  /**
   * Maakt een artikel met factor 1,8 aan.
   * @param {string} code De code.
   * @param {string} name De naam.
   * @param {object} [extra] Extra velden.
   * @returns {Promise<object>} Het artikel.
   */
  const make = async (code, name, extra = {}) => (await installer.post('/app/api/stock/items', { code, name, costPrice: 50, salePrice: 90, priceMode: 'factor', priceFactor: 1.8, ...extra })).body;
  const pkm60 = await make('PKM-60', 'Pomp PKm 60');
  const pkm65 = await make('PKM-65', 'Pomp PKm 65');
  const pkm80 = await make('PKM-80', 'Pomp PKm 80');
  await installer.put(`/app/api/stock/items/${pkm60.id}/suppliers`, { suppliers: [{ supplierId: supplier.id, supplierSku: '41PNK60A1EU', costPrice: 50 }] });
  await installer.put(`/app/api/stock/items/${pkm65.id}/suppliers`, { suppliers: [{ supplierId: supplier.id, supplierSku: '41PNK67A1', costPrice: 50 }] });
  return { installer, klant: await as('klant1'), other: await as('vreemd', 'ander'), db, main, supplier, pkm60, pkm65, pkm80, make };
}

test('bruto x (1 - korting): inkoop 61,20 en verkoop 110,16 bij factor 1,8; controle schrijft niets', async () => {
  const { installer, supplier, pkm60 } = await setup();
  const path = `/app/api/stock/price-lists/${supplier.id}`;
  const preview = await installer.post(path, { headers: HEADERS, rows: [['PKm 60', '41PNK60A1EU', '102,00']] });
  assert.strictEqual(preview.status, 200, JSON.stringify(preview.body));
  const row = preview.body.rows[0];
  assert.strictEqual(row.status, 'wijzigt');
  assert.deepStrictEqual([row.grossPrice, row.discountPct, row.price, row.newCostPrice], [102, 40, 61.2, 61.2]);
  assert.strictEqual(row.newSalePrice, 110.16);
  assert.strictEqual(row.oldSalePrice, 90);
  assert.strictEqual((await installer.get(`/app/api/stock/items/${pkm60.id}`)).body.costPrice, 50, 'controle schrijft niets');
  const applied = await installer.post(path, { headers: HEADERS, rows: [['PKm 60', '41PNK60A1EU', '102,00']], apply: true, fileName: 'listino59.xlsx' });
  assert.strictEqual(applied.status, 200, JSON.stringify(applied.body));
  assert.deepStrictEqual([applied.body.updated, applied.body.itemPrices, applied.body.failed.length], [1, 1, 0]);
  const item = (await installer.get(`/app/api/stock/items/${pkm60.id}`)).body;
  assert.strictEqual(item.costPrice, 61.2);
  assert.strictEqual(item.salePrice, 110.16, 'de verkoopprijs volgt de factor');
  const link = (await installer.get(`/app/api/stock/items/${pkm60.id}/suppliers`)).body.items[0];
  assert.deepStrictEqual([link.grossPrice, link.discountPct, link.costPrice], [102, 40, 61.2]);
  assert.ok(link.priceListAt);
  // Het scherm van het artikel bewaart de koppeling zonder de prijslijstgegevens kwijt te raken.
  await installer.put(`/app/api/stock/items/${pkm60.id}/suppliers`, { suppliers: [{ supplierId: supplier.id, supplierSku: '41PNK60A1EU', costPrice: 61.2 }] });
  assert.strictEqual((await installer.get(`/app/api/stock/items/${pkm60.id}/suppliers`)).body.items[0].grossPrice, 102);
  const history = (await installer.get(`/app/api/suppliers/${supplier.id}/price-lists`)).body.history;
  assert.deepStrictEqual([history.length, history[0].changed, history[0].fileName], [1, 1, 'listino59.xlsx']);
});

test('uitzonderingen: artikel gaat voor categorie en voor de standaardkorting; een nettokolom krijgt geen korting', async () => {
  const { installer, supplier, pkm60, pkm65 } = await setup();
  const rules = await installer.put(`/app/api/suppliers/${supplier.id}/discount-rules`, { rules: [{ itemId: pkm65.id, discountPct: 25 }] });
  assert.strictEqual(rules.status, 200, JSON.stringify(rules.body));
  const path = `/app/api/stock/price-lists/${supplier.id}`;
  const preview = await installer.post(path, { headers: HEADERS, rows: [['a', '41PNK60A1EU', '100'], ['b', '41PNK67A1', '100']] });
  assert.deepStrictEqual(preview.body.rows.map((row) => [row.discountPct, row.price]), [[40, 60], [25, 75]]);
  const net = await installer.post(path, { headers: ['Tipo', 'Codice', 'Netto'], rows: [['a', '41PNK60A1EU', '70']] });
  assert.strictEqual(net.body.rows[0].price, 70);
  assert.strictEqual((await installer.put(`/app/api/suppliers/${supplier.id}/discount-rules`, { rules: [{ itemId: pkm60.id, categoryId: pkm60.id, discountPct: 5 }] })).status, 400);
  assert.strictEqual((await installer.put(`/app/api/suppliers/${supplier.id}/discount-rules`, { rules: [{ itemId: pkm60.id, discountPct: 100 }] })).status, 400);
});

test('ingangsdatum in de toekomst zet klaar en gaat op die dag in; vandaag gaat meteen in', async () => {
  const { installer, supplier, pkm60, db, main } = await setup();
  const path = `/app/api/stock/price-lists/${supplier.id}`;
  const applied = await installer.post(path, { headers: HEADERS, rows: [['a', '41PNK60A1EU', '100']], apply: true, effectiveOn: '2027-06-01' });
  assert.strictEqual(applied.status, 200, JSON.stringify(applied.body));
  assert.deepStrictEqual([applied.body.scheduled, applied.body.updated], [1, 0]);
  assert.strictEqual((await installer.get(`/app/api/stock/items/${pkm60.id}`)).body.costPrice, 50, 'nog niet ingegaan');
  const planned = (await installer.get(`/app/api/suppliers/${supplier.id}/price-lists`)).body.planned;
  assert.deepStrictEqual([planned.length, planned[0].costPrice, planned[0].effectiveOn], [1, 60, '2027-06-01']);
  const suppliers = createSupplierStore(db);
  const stock = createStockStore(db);
  assert.strictEqual(applyDueChanges({ stock, suppliers, tenantId: main, today: '2027-05-31' }), 0);
  assert.strictEqual(applyDueChanges({ stock, suppliers, tenantId: main, today: '2027-06-01' }), 1);
  assert.strictEqual(suppliers.plannedChanges(main).length, 0);
  assert.strictEqual(stock.get(main, pkm60.id).costPrice, 60);
  assert.strictEqual(suppliers.forItem(main, pkm60.id)[0].grossPrice, 100);
  assert.strictEqual((await installer.post(path, { headers: HEADERS, rows: [['a', '41PNK60A1EU', '100']], effectiveOn: '2026-13-45' })).status, 400);
});

test('handmatig aangepast sinds de vorige import wordt apart getoond en alleen met keuze overschreven', async () => {
  const { installer, supplier, pkm60 } = await setup();
  const path = `/app/api/stock/price-lists/${supplier.id}`;
  await installer.post(path, { headers: HEADERS, rows: [['a', '41PNK60A1EU', '100']], apply: true });
  await installer.post(`/app/api/stock/items/${pkm60.id}/cost-prices`, { price: 58 });
  const rows = [['a', '41PNK60A1EU', '110']];
  const preview = (await installer.post(path, { headers: HEADERS, rows })).body;
  assert.strictEqual(preview.rows[0].manual, true);
  const skipped = (await installer.post(path, { headers: HEADERS, rows, apply: true })).body;
  assert.deepStrictEqual([skipped.updated, skipped.itemPrices], [0, 0]);
  assert.strictEqual((await installer.get(`/app/api/stock/items/${pkm60.id}`)).body.costPrice, 58);
  const overwritten = (await installer.post(path, { headers: HEADERS, rows, apply: true, overwrite: [2] })).body;
  assert.strictEqual(overwritten.updated, 1);
  assert.strictEqual((await installer.get(`/app/api/stock/items/${pkm60.id}`)).body.costPrice, 66);
});

test('onbekende code: voorstel op omschrijving, nooit automatisch; koppelen of nieuw artikel zonder webshop; geen dubbele koppeling', async () => {
  const { installer, supplier, pkm80, pkm60 } = await setup();
  const path = `/app/api/stock/price-lists/${supplier.id}`;
  const rows = [['Pomp PKm 80', '41PNK80A1EU', '200'], ['Nieuwe pomp XYZ', 'NEW-1', '10']];
  const preview = (await installer.post(path, { headers: HEADERS, rows })).body;
  assert.deepStrictEqual(preview.rows.map((row) => row.status), ['onbekend', 'onbekend']);
  assert.strictEqual(preview.rows[0].suggestions[0].itemId, pkm80.id);
  const skipOnly = (await installer.post(path, { headers: HEADERS, rows, apply: true })).body;
  assert.deepStrictEqual([skipOnly.linked, skipOnly.createdItems], [0, 0]);
  assert.strictEqual((await installer.get(`/app/api/stock/items/${pkm80.id}/suppliers`)).body.items.length, 0, 'nooit automatisch koppelen');
  const done = (await installer.post(path, { headers: HEADERS, rows, apply: true, links: [{ line: 2, itemCode: 'pkm-80' }], creates: [3] })).body;
  assert.deepStrictEqual([done.linked, done.createdItems, done.failed.length], [1, 1, 0], JSON.stringify(done));
  const linked = (await installer.get(`/app/api/stock/items/${pkm80.id}/suppliers`)).body.items[0];
  assert.deepStrictEqual([linked.supplierSku, linked.costPrice], ['41PNK80A1EU', 120]);
  const created = (await installer.get('/app/api/stock?q=NEW-1')).body;
  const newItem = (created.items || created).find((item) => item.code === 'NEW-1');
  assert.ok(newItem && newItem.shopSync === false, 'een nieuw artikel staat niet in de webshop');
  assert.strictEqual(newItem.costPrice, 6);
  const again = (await installer.post(path, { headers: HEADERS, rows: [['Pomp', 'ANDERE', '5']], apply: true, links: [{ line: 2, itemId: pkm60.id }] })).body;
  assert.strictEqual(again.failed.length, 1, 'dit artikel hangt al aan de leverancier');
});

test('vervallen artikelen worden gemeld en alleen op keuze gearchiveerd', async () => {
  const { installer, supplier, pkm60, pkm65 } = await setup();
  const path = `/app/api/stock/price-lists/${supplier.id}`;
  await installer.post(path, { headers: HEADERS, rows: [['a', '41PNK60A1EU', '100'], ['b', '41PNK67A1', '100']], apply: true });
  const rows = [['a', '41PNK60A1EU', '100']];
  const preview = (await installer.post(path, { headers: HEADERS, rows })).body;
  assert.deepStrictEqual(preview.vanished.map((entry) => [entry.itemId, entry.canArchive]), [[pkm65.id, true]]);
  const kept = (await installer.post(path, { headers: HEADERS, rows, apply: true })).body;
  assert.strictEqual(kept.archived, 0);
  assert.strictEqual((await installer.get(`/app/api/stock/items/${pkm65.id}`)).body.archived, false);
  const done = (await installer.post(path, { headers: HEADERS, rows, apply: true, archive: [pkm65.id, pkm60.id] })).body;
  assert.strictEqual(done.archived, 1, 'alleen wat vervallen is');
  assert.strictEqual((await installer.get(`/app/api/stock/items/${pkm65.id}`)).body.archived, true);
});

test('kolomkeuze: eigen keuze, onthouden per leverancier, en een regel uitvinken', async () => {
  const { installer, supplier, pkm60, pkm65 } = await setup();
  const path = `/app/api/stock/price-lists/${supplier.id}`;
  const headers = ['Naam', 'Fabrikant', 'Lijstprijs EUR'];
  const rows = [['a', '41PNK60A1EU', '100'], ['b', '41PNK67A1', '100']];
  const columns = (await installer.post(path, { headers, rows, mode: 'columns' })).body;
  assert.strictEqual(columns.ready, false);
  const mapping = { supplierSku: 'Fabrikant', grossPrice: 'Lijstprijs EUR', name: 'Naam' };
  const applied = (await installer.post(path, { headers, rows, mapping, apply: true, exclude: [3] })).body;
  assert.deepStrictEqual([applied.updated, applied.skipped], [1, 0], JSON.stringify(applied));
  assert.strictEqual((await installer.get(`/app/api/stock/items/${pkm65.id}`)).body.costPrice, 50, 'uitgevinkte regel blijft staan');
  assert.strictEqual((await installer.get(`/app/api/stock/items/${pkm60.id}`)).body.costPrice, 60);
  const again = (await installer.post(path, { headers, rows, mode: 'columns' })).body;
  assert.deepStrictEqual([again.ready, again.mapping.supplierSku, again.mapping.grossPrice], [true, 'Fabrikant', 'Lijstprijs EUR'], 'onthouden');
});

test('rechten en andere organisatie voor kortingen en historie', async () => {
  const { installer, klant, other, supplier } = await setup();
  assert.strictEqual((await klant.get(`/app/api/suppliers/${supplier.id}/discount-rules`)).status, 403);
  assert.strictEqual((await klant.put(`/app/api/suppliers/${supplier.id}/discount-rules`, { rules: [] })).status, 403);
  assert.strictEqual((await klant.get(`/app/api/suppliers/${supplier.id}/price-lists`)).status, 403);
  assert.strictEqual((await other.get(`/app/api/suppliers/${supplier.id}/discount-rules`)).status, 404);
  assert.strictEqual((await other.put(`/app/api/suppliers/${supplier.id}/discount-rules`, { rules: [] })).status, 404);
  assert.strictEqual((await other.get(`/app/api/suppliers/${supplier.id}/price-lists`)).status, 404);
  assert.strictEqual((await installer.patch(`/app/api/suppliers/${supplier.id}`, { defaultDiscountPct: 100 })).status, 400);
  assert.strictEqual((await installer.patch(`/app/api/suppliers/${supplier.id}`, { defaultDiscountPct: 35.5 })).body.defaultDiscountPct, 35.5);
});

test('een categorie met een kortingsuitzondering kan verwijderd worden en een directe import gaat voor een klaargezette prijs', async () => {
  const { installer, supplier, pkm60, db, main } = await setup();
  const parent = (await installer.post('/app/api/stock/categories', { name: 'Pompen' })).body;
  const child = (await installer.post('/app/api/stock/categories', { name: 'Huis', parentId: parent.id })).body;
  assert.strictEqual((await installer.put(`/app/api/suppliers/${supplier.id}/discount-rules`, { rules: [{ categoryId: child.id, discountPct: 10 }] })).status, 200);
  assert.strictEqual((await installer.del(`/app/api/stock/categories/${child.id}`)).status, 200);
  const path = `/app/api/stock/price-lists/${supplier.id}`;
  await installer.post(path, { headers: HEADERS, rows: [['a', '41PNK60A1EU', '100']], apply: true, effectiveOn: '2027-06-01' });
  const suppliers = createSupplierStore(db);
  assert.strictEqual(suppliers.plannedChanges(main).length, 1);
  await installer.post(path, { headers: HEADERS, rows: [['a', '41PNK60A1EU', '120']], apply: true });
  assert.strictEqual(suppliers.plannedChanges(main).length, 0, 'de directe import gaat voor');
  assert.strictEqual((await installer.get(`/app/api/stock/items/${pkm60.id}`)).body.costPrice, 72);
});
