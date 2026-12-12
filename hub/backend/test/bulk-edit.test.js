// Bulk bewerken van artikelen (TAK-0014): voorbeeld zonder te schrijven, "geen verandering" laat artikelen ongemoeid, inkoopprijs +4%
// met en zonder ingangsdatum (verkoopprijs op factor volgt), afwijkende factoren, rechten en andere organisatie.
const test = require('node:test');
const { after } = test;
const assert = require('node:assert');
const { createApp } = require('../src/server');
const { openDb } = require('../src/database/db');
const { createStore } = require('../src/platform/store');
const { createLogin, listen } = require('./helpers/http-client');
const { adjusted, sanitizeChanges } = require('../src/artikelen/bulk-edit');

const PW = 'Tuin-Plan-2026!';
const servers = [];
after(() => { for (const server of servers) server.close(); });

/**
 * Hoofdtenant met installateur en klant, een andere organisatie, een leverancier en drie artikelen op factor 1,8 (één met factor 2).
 * @returns {Promise<object>} installer, klant, other, supplier en de artikelen.
 */
async function setup() {
  const db = openDb();
  const store = createStore(db);
  const main = store.ensureTenant().id;
  await store.createAccount(main, { username: 'monteur', displayName: 'Monteur', role: 'installateur', password: PW }, { mustChangePassword: false });
  await store.createAccount(main, { username: 'klant1', displayName: 'Klant Eén', role: 'klant', password: PW }, { mustChangePassword: false });
  const other = store.createTenant({ slug: 'ander', name: 'Ander BV' }).tenant;
  await store.createAccount(other.id, { username: 'vreemd', displayName: 'Vreemd', role: 'beheerder', password: PW, mustChangePassword: false });
  const { server, base } = await listen(createApp({ env: { MULTITENANCY: '1' }, secret: 'c'.repeat(64), db, loginDelayMs: 0 }));
  servers.push(server);
  const as = createLogin(base, { password: PW });
  const installer = await as('monteur');
  const supplier = (await installer.post('/app/api/suppliers', { name: 'Unidelta' })).body;
  /**
   * Maakt een artikel op factor en koppelt het aan de leverancier.
   * @param {string} code De artikelcode.
   * @param {number} cost De inkoopprijs.
   * @param {object} [extra] Extra velden.
   * @returns {Promise<object>} Het artikel.
   */
  const make = async (code, cost, extra = {}) => {
    const made = await installer.post('/app/api/stock/items', { code, name: `Artikel ${code}`, costPrice: cost, salePrice: cost * 1.8, priceMode: 'factor', priceFactor: 1.8, ...extra });
    assert.ok(made.status < 300, JSON.stringify(made.body));
    const item = made.body;
    await installer.put(`/app/api/stock/items/${item.id}/suppliers`, { suppliers: [{ supplierId: supplier.id, supplierSku: `U-${code}`, costPrice: cost }] });
    return (await installer.get(`/app/api/stock/items/${item.id}`)).body;
  };
  const itemA = await make('A-1', 10);
  const itemB = await make('B-1', 20);
  const itemC = await make('C-1', 5, { priceFactor: 2, salePrice: 10 });
  return { installer, klant: await as('klant1'), other: await as('vreemd', 'ander'), supplier, itemA, itemB, itemC };
}

test('rekenhulp en invoercontrole', () => {
  assert.strictEqual(adjusted(100, { mode: 'raise', unit: 'pct', value: 4 }, 4), 104);
  assert.strictEqual(adjusted(100, { mode: 'lower', unit: 'amount', value: 2.5 }, 2), 97.5);
  assert.strictEqual(adjusted(100, { mode: 'set', unit: 'amount', value: 7 }, 2), 7);
  assert.ok(sanitizeChanges({ costPrice: { mode: 'raise', unit: 'amount', value: 1, effectiveOn: '2999-01-01' } }).error, 'datum alleen bij verhogen met %');
  assert.ok(sanitizeChanges({ salePrice: { mode: 'set', value: 5 }, factor: { mode: 'set', value: 2 } }).error);
  assert.deepStrictEqual(sanitizeChanges({ salePrice: { mode: '' }, unit: '' }), { changes: {} });
});

test('voorbeeld schrijft niets; inkoopprijs +4% direct zet de verkoopprijs op factor mee', async () => {
  const { installer, itemA, itemB } = await setup();
  const body = { ids: [itemA.id, itemB.id], changes: { costPrice: { mode: 'raise', unit: 'pct', value: 4 } } };
  const preview = await installer.post('/app/api/stock/bulk-edit/preview', body);
  assert.strictEqual(preview.status, 200, JSON.stringify(preview.body));
  assert.strictEqual(preview.body.count, 2);
  assert.strictEqual(preview.body.rows[0].costPrice.to, 10.4);
  assert.strictEqual(preview.body.rows[0].salePrice.to, 18.72);
  assert.strictEqual((await installer.get(`/app/api/stock/items/${itemA.id}`)).body.costPrice, 10, 'voorbeeld schrijft niets');
  const wrong = await installer.post('/app/api/stock/bulk-edit/apply', { ...body, expectedCount: 5 });
  assert.strictEqual(wrong.status, 409);
  const applied = await installer.post('/app/api/stock/bulk-edit/apply', { ...body, expectedCount: 2 });
  assert.strictEqual(applied.status, 200, JSON.stringify(applied.body));
  assert.strictEqual(applied.body.applied, 2);
  assert.deepStrictEqual(applied.body.failed, []);
  const after = (await installer.get(`/app/api/stock/items/${itemA.id}`)).body;
  assert.strictEqual(after.costPrice, 10.4);
  assert.strictEqual(after.salePrice, 18.72);
  const links = (await installer.get(`/app/api/stock/items/${itemA.id}/suppliers`)).body.items;
  assert.strictEqual(links[0].costPrice, 10.4);
});

test('inkoopprijs +4% met ingangsdatum in de toekomst wordt klaargezet en wijzigt nu niets', async () => {
  const { installer, itemA } = await setup();
  const body = { ids: [itemA.id], changes: { costPrice: { mode: 'raise', unit: 'pct', value: 4, effectiveOn: '2999-01-01' } } };
  const preview = await installer.post('/app/api/stock/bulk-edit/preview', body);
  assert.strictEqual(preview.body.scheduled, 1);
  assert.strictEqual(preview.body.rows[0].costPrice.on, '2999-01-01');
  const applied = await installer.post('/app/api/stock/bulk-edit/apply', { ...body, expectedCount: 1 });
  assert.strictEqual(applied.status, 200, JSON.stringify(applied.body));
  assert.strictEqual(applied.body.scheduled, 1);
  const item = (await installer.get(`/app/api/stock/items/${itemA.id}`)).body;
  assert.strictEqual(item.costPrice, 10);
  assert.strictEqual(item.salePrice, 18);
});

test('"geen verandering" wijzigt niets en een lege keuze wordt geweigerd', async () => {
  const { installer, itemA } = await setup();
  const none = await installer.post('/app/api/stock/bulk-edit/preview', { ids: [itemA.id], changes: { salePrice: { mode: '' }, costPrice: { mode: '' } } });
  assert.strictEqual(none.status, 400);
  const same = await installer.post('/app/api/stock/bulk-edit/preview', { ids: [itemA.id], changes: { unit: 'st' } });
  assert.strictEqual(same.body.count, 0);
});

test('verkoopprijs wijzigen zet vast; factor, aanbieding en afwijkende factoren in het voorbeeld', async () => {
  const { installer, itemA, itemB, itemC } = await setup();
  const ids = [itemA.id, itemB.id, itemC.id];
  const factorPreview = await installer.post('/app/api/stock/bulk-edit/preview', { ids, changes: { factor: { mode: 'raise', unit: 'pct', value: 10 } } });
  assert.strictEqual(factorPreview.body.deviating.common, 1.8);
  assert.strictEqual(factorPreview.body.deviating.count, 1);
  assert.strictEqual(factorPreview.body.deviating.items[0].code, 'C-1');
  const priced = await installer.post('/app/api/stock/bulk-edit/apply', { ids: [itemA.id], changes: { salePrice: { mode: 'set', value: 25 }, promo: { pct: 10, from: '2999-01-01', until: '2999-02-01' } }, expectedCount: 1 });
  assert.strictEqual(priced.status, 200, JSON.stringify(priced.body));
  const after = (await installer.get(`/app/api/stock/items/${itemA.id}`)).body;
  assert.strictEqual(after.salePrice, 25);
  assert.strictEqual(after.priceMode, 'vast');
  assert.strictEqual(after.promo.value, 10);
  const factored = await installer.post('/app/api/stock/bulk-edit/apply', { ids: [itemB.id], changes: { factor: { mode: 'set', value: 2 } }, expectedCount: 1 });
  assert.strictEqual(factored.status, 200, JSON.stringify(factored.body));
  assert.strictEqual((await installer.get(`/app/api/stock/items/${itemB.id}`)).body.salePrice, 40);
});

test('archiveren en filter op leverancier', async () => {
  const { installer, itemC, supplier } = await setup();
  const links = (await installer.get('/app/api/stock/supplier-links')).body.links;
  assert.strictEqual(links.filter((link) => link.supplierId === supplier.id).length, 3);
  const archived = await installer.post('/app/api/stock/bulk-edit/apply', { ids: [itemC.id], changes: { archive: true }, expectedCount: 1 });
  assert.strictEqual(archived.body.applied, 1);
  assert.strictEqual((await installer.get(`/app/api/stock/items/${itemC.id}`)).body.archived, true);
});

test('rechten en andere organisatie', async () => {
  const { installer, klant, other, itemA } = await setup();
  const body = { ids: [itemA.id], changes: { costPrice: { mode: 'raise', unit: 'pct', value: 4 } } };
  assert.strictEqual((await klant.post('/app/api/stock/bulk-edit/preview', body)).status, 403);
  assert.strictEqual((await klant.get('/app/api/stock/supplier-links')).status, 403);
  const foreign = await other.post('/app/api/stock/bulk-edit/preview', body);
  assert.strictEqual(foreign.status, 200);
  assert.strictEqual(foreign.body.count, 0, 'artikelen van een andere organisatie tellen niet mee');
  assert.strictEqual((await installer.get(`/app/api/stock/items/${itemA.id}`)).body.costPrice, 10);
});
