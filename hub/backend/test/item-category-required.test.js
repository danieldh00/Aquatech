// Categorie bij een artikel (TAK-0005, deel 2): verplicht bij nieuw en bij wijzigen, subartikelen erven van de artikelgroep,
// uitgezette en vreemde categorieën worden geweigerd. De verplichting staat in de tests normaal uit (fast-scrypt.js); hier expres aan.
process.env.ITEM_CATEGORY_REQUIRED = '1';
const test = require('node:test');
const assert = require('node:assert');
const { createApp } = require('../src/server');
const { createPdokFake } = require('./helpers/pdok-fake');
const { openDb } = require('../src/database/db');
const { createStore } = require('../src/platform/store');
const { createLogin, listen } = require('./helpers/http-client');

const SECRET = 's'.repeat(64);
const PW = 'Tuin-Plan-2026!';

/**
 * Hoofdtenant met beheerder en installateur, plus een testserver.
 * @returns {Promise<object>} server en as (inloggen).
 */
async function setup() {
  const db = openDb();
  const store = createStore(db);
  const main = store.ensureTenant().id;
  await store.createAccount(main, { username: 'baas', displayName: 'Baas', role: 'beheerder', password: PW }, { platformAdmin: true });
  await store.createAccount(main, { username: 'kees', displayName: 'Kees', role: 'installateur', password: PW });
  const { server, base } = await listen(createApp({ env: { MULTITENANCY: '1', AUTO_WORK_ORDER: '0' }, addressFetch: createPdokFake().fetchImpl, secret: SECRET, db }));
  return { server, as: createLogin(base, { password: PW }) };
}

/**
 * Maakt een hoofdcategorie met twee tweede categorieën.
 * @param {object} client Ingelogde client.
 * @returns {Promise<{ main: object, one: object, two: object }>} De categorieën.
 */
async function makeCategories(client) {
  const main = (await client.post('/app/api/stock/categories', { name: 'Beregening' })).body;
  const one = (await client.post('/app/api/stock/categories', { name: 'Sproeiers', parentId: main.id })).body;
  const two = (await client.post('/app/api/stock/categories', { name: 'Slangen', parentId: main.id })).body;
  return { main, one, two };
}

test('artikel zonder categorie: nieuw en wijzigen geweigerd, archiveren niet', async () => {
  const { server, as } = await setup();
  try {
    const kees = await as('kees');
    const { main, one, two } = await makeCategories(kees);
    const missing = await kees.post('/app/api/stock/items', { code: 'C-1', name: 'Zonder' });
    assert.strictEqual(missing.status, 400);
    assert.strictEqual(missing.body.field, 'categoryId');
    // Een hoofdcategorie is geen keuze: het artikel hoort in een tweede categorie.
    assert.strictEqual((await kees.post('/app/api/stock/items', { code: 'C-1', name: 'Hoofd', categoryId: main.id })).status, 400);
    assert.strictEqual((await kees.post('/app/api/stock/items', { code: 'C-1', name: 'Onbekend', categoryId: 'bestaat-niet' })).status, 400);
    const made = await kees.post('/app/api/stock/items', { code: 'C-1', name: 'Met', categoryId: one.id });
    assert.strictEqual(made.status, 201, JSON.stringify(made.body));
    const item = made.body.item || made.body;
    assert.strictEqual(item.categoryId, one.id);
    assert.strictEqual((await kees.put(`/app/api/stock/items/${item.id}`, { name: 'Nieuwe naam' })).status, 200);
    assert.strictEqual((await kees.put(`/app/api/stock/items/${item.id}`, { name: 'Nog een', categoryId: '' })).status, 400);
    assert.strictEqual((await kees.put(`/app/api/stock/items/${item.id}`, { categoryId: two.id })).body.categoryId, two.id);
    // Uitgezette categorie kan niet gekozen worden; archiveren van een artikel zonder categorie kan wel.
    await kees.patch(`/app/api/stock/categories/${one.id}`, { archived: true });
    assert.strictEqual((await kees.put(`/app/api/stock/items/${item.id}`, { categoryId: one.id })).status, 400);
    assert.strictEqual((await kees.put(`/app/api/stock/items/${item.id}`, { archived: true })).status, 200);
    assert.strictEqual((await kees.put(`/app/api/stock/items/${item.id}`, { archived: false })).status, 200);
  } finally {
    server.close();
  }
});

test('artikelgroep: subartikelen erven de categorie en volgen een wijziging', async () => {
  const { server, as } = await setup();
  try {
    const kees = await as('kees');
    const { one, two } = await makeCategories(kees);
    const made = (await kees.post('/app/api/stock/items', { code: 'G-1', name: 'Groep', categoryId: one.id })).body;
    const group = made.item || made;
    assert.strictEqual((await kees.put(`/app/api/stock/items/${group.id}/sub-items`, { attributes: [{ name: 'Maat', values: ['S', 'M'] }] })).status, 200);
    const listed = (await kees.get('/app/api/stock/articles')).body;
    const subItems = (await kees.get('/app/api/stock')).body.items.filter((row) => row.groupId === group.id);
    assert.strictEqual(subItems.length, 2, JSON.stringify(listed).slice(0, 200));
    assert.ok(subItems.every((row) => row.categoryId === one.id), 'nieuwe subartikelen erven');
    // Categorie van de groep wijzigen: alle subartikelen gaan mee.
    assert.strictEqual((await kees.put(`/app/api/stock/items/${group.id}`, { categoryId: two.id })).status, 200);
    const after = (await kees.get('/app/api/stock')).body.items.filter((row) => row.groupId === group.id);
    assert.ok(after.every((row) => row.categoryId === two.id), 'subartikelen volgen de groep');
    // Een subartikel zelf: wijzigen zonder categorie mag, een andere categorie kiezen niet.
    assert.strictEqual((await kees.put(`/app/api/stock/items/${after[0].id}`, { name: 'Sub nieuw' })).status, 200);
    assert.strictEqual((await kees.put(`/app/api/stock/items/${after[0].id}`, { categoryId: one.id })).status, 409);
    // Een nieuw subartikel erft ook.
    assert.strictEqual((await kees.put(`/app/api/stock/items/${group.id}/sub-items`, { attributes: [{ name: 'Maat', values: ['S', 'M', 'L'] }] })).status, 200);
    const grown = (await kees.get('/app/api/stock')).body.items.filter((row) => row.groupId === group.id);
    assert.strictEqual(grown.length, 3);
    assert.ok(grown.every((row) => row.categoryId === two.id));
  } finally {
    server.close();
  }
});

test('samenvoegen: de artikelgroep krijgt de categorie van het eerste artikel dat er een heeft', async () => {
  const { server, as } = await setup();
  try {
    const kees = await as('kees');
    const { one } = await makeCategories(kees);
    const first = (await kees.post('/app/api/stock/items', { code: 'M-1', name: 'Eerste', categoryId: one.id })).body;
    const second = (await kees.post('/app/api/stock/items', { code: 'M-2', name: 'Tweede', categoryId: one.id })).body;
    const ids = [first, second].map((entry) => (entry.item || entry).id);
    const merged = await kees.post('/app/api/stock/merge', { ids, code: 'M', name: 'Samen', attributeName: 'Maat', values: { [ids[0]]: '16', [ids[1]]: '20' } });
    assert.strictEqual(merged.status, 201, JSON.stringify(merged.body));
    const rows = (await kees.get('/app/api/stock')).body.items.filter((row) => row.code === 'M' || row.code.startsWith('M-'));
    assert.strictEqual(rows.length, 3);
    assert.ok(rows.every((row) => row.categoryId === one.id));
  } finally {
    server.close();
  }
});

test('categorie van een andere organisatie kan niet gekozen worden', async () => {
  const { server, as } = await setup();
  try {
    const baas = await as('baas');
    const kees = await as('kees');
    const { one } = await makeCategories(kees);
    const created = await baas.post('/app/api/platform/tenants', { name: 'Groen BV', slug: 'groen', admin: { username: 'piet', displayName: 'Piet', password: PW, mustChangePassword: false } });
    assert.strictEqual(created.status, 201, JSON.stringify(created.body));
    const piet = await as('piet', 'groen');
    assert.strictEqual((await piet.post('/app/api/stock/items', { code: 'P-1', name: 'Vreemd', categoryId: one.id })).status, 400);
  } finally {
    server.close();
  }
});
