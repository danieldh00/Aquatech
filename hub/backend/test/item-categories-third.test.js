// Derde categorieniveau (TAK-0017): aanmaken, verplaatsen binnen het niveau, hoogstens drie niveaus, een artikel in een derde categorie
// (opslaan, erven door subartikelen, bulk indelen), vrachtregel en de plek in het webshopmenu.
const test = require('node:test');
const assert = require('node:assert');
const { createApp } = require('../src/server');
const { openDb } = require('../src/database/db');
const { createStore } = require('../src/platform/store');
const { createLogin, createClient, listen } = require('./helpers/http-client');

const PW = 'Tuin-Plan-2026!';

/**
 * Hoofdtenant met een beheerder en een testserver.
 * @returns {Promise<{ db: object, server: object, admin: object, anonymous: object }>} De database, server en ingelogde clients.
 */
async function setup() {
  const db = openDb();
  const store = createStore(db);
  const main = store.ensureTenant().id;
  await store.createAccount(main, { username: 'baas', displayName: 'Baas', role: 'beheerder', password: PW }, { platformAdmin: true });
  const { server, base } = await listen(createApp({ env: { MULTITENANCY: '1' }, secret: 'h'.repeat(64), db }));
  return { db, server, admin: await createLogin(base, { password: PW })('baas'), anonymous: createClient(base) };
}

test('derde categorie: aanmaken, niveau, tellen, verplaatsen en hoogstens drie niveaus', async () => {
  const { server, admin } = await setup();
  try {
    const root = (await admin.post('/app/api/stock/categories', { name: 'Beregening' })).body;
    const sub = (await admin.post('/app/api/stock/categories', { name: 'Computers', parentId: root.id })).body;
    const subTwo = (await admin.post('/app/api/stock/categories', { name: 'Pompen', parentId: root.id })).body;
    const third = await admin.post('/app/api/stock/categories', { name: 'Regensensoren', parentId: sub.id });
    assert.strictEqual(third.status, 201, JSON.stringify(third.body));
    assert.strictEqual(third.body.level, 3);
    assert.strictEqual(third.body.selectable, true);
    assert.strictEqual((await admin.post('/app/api/stock/categories', { name: 'Vierde', parentId: third.body.id })).status, 400);
    // Dezelfde naam onder dezelfde tweede categorie mag niet, onder een andere wel.
    assert.strictEqual((await admin.post('/app/api/stock/categories', { name: 'regensensoren', parentId: sub.id })).status, 409);
    assert.strictEqual((await admin.post('/app/api/stock/categories', { name: 'Regensensoren', parentId: subTwo.id })).status, 201);
    // Een derde verhuist alleen naar een tweede categorie, een tweede alleen naar een hoofdcategorie.
    assert.strictEqual((await admin.patch(`/app/api/stock/categories/${third.body.id}`, { parentId: root.id })).status, 400);
    assert.strictEqual((await admin.patch(`/app/api/stock/categories/${sub.id}`, { parentId: subTwo.id })).status, 400);
    assert.strictEqual((await admin.patch(`/app/api/stock/categories/${third.body.id}`, { parentId: subTwo.id })).status, 409);
    const lone = (await admin.post('/app/api/stock/categories', { name: 'Timers', parentId: sub.id })).body;
    assert.strictEqual((await admin.patch(`/app/api/stock/categories/${lone.id}`, { parentId: subTwo.id })).body.parentId, subTwo.id);
    // Volgorde in de lijst: hoofd, tweede, derde.
    const listed = (await admin.get('/app/api/stock/categories')).body.categories;
    assert.deepStrictEqual(listed.map((row) => `${row.level}:${row.name}`).slice(0, 3), ['1:Beregening', '2:Computers', '3:Regensensoren']);
    assert.strictEqual(listed.find((row) => row.id === sub.id).childCount, 1);
    // Een tweede categorie met een derde eronder wordt niet verwijderd.
    assert.strictEqual((await admin.del(`/app/api/stock/categories/${sub.id}`)).status, 409);
  } finally {
    server.close();
  }
});

test('derde categorie: artikel, subartikelen, bulk indelen, uitzetten', async () => {
  const { db, server, admin } = await setup();
  try {
    const root = (await admin.post('/app/api/stock/categories', { name: 'Beregening' })).body;
    const sub = (await admin.post('/app/api/stock/categories', { name: 'Computers', parentId: root.id })).body;
    const third = (await admin.post('/app/api/stock/categories', { name: 'Regensensoren', parentId: sub.id })).body;
    const made = await admin.post('/app/api/stock/items', { code: 'T3-1', name: 'Regensensor', categoryId: third.id });
    assert.strictEqual(made.status, 201, JSON.stringify(made.body));
    assert.strictEqual((made.body.item || made.body).categoryId, third.id);
    const other = (await admin.post('/app/api/stock/items', { code: 'T3-2', name: 'Computer', categoryId: sub.id })).body;
    const bulk = await admin.post('/app/api/stock/categories/assign', { ids: [(other.item || other).id], categoryId: third.id });
    assert.strictEqual(bulk.status, 200, JSON.stringify(bulk.body));
    const listed = (await admin.get('/app/api/stock/categories')).body.categories;
    assert.strictEqual(listed.find((row) => row.id === third.id).itemCount, 2);
    assert.strictEqual(listed.find((row) => row.id === sub.id).itemCount, 2, 'tweede categorie telt de artikelen eronder mee');
    assert.strictEqual(listed.find((row) => row.id === root.id).itemCount, 2);
    // Een uitgezette derde categorie kan niet meer gekozen worden; een uitgezette hoofdcategorie ook niet voor een derde.
    await admin.patch(`/app/api/stock/categories/${third.id}`, { archived: true });
    assert.strictEqual((await admin.post('/app/api/stock/items', { code: 'T3-3', name: 'Nog een', categoryId: third.id })).status, 400);
    await admin.patch(`/app/api/stock/categories/${third.id}`, { archived: false });
    await admin.patch(`/app/api/stock/categories/${root.id}`, { archived: true });
    assert.strictEqual((await admin.post('/app/api/stock/items', { code: 'T3-4', name: 'Nog een', categoryId: third.id })).status, 400);
    assert.strictEqual((await admin.get('/app/api/stock/categories')).body.categories.find((row) => row.id === third.id).selectable, false);
    await admin.patch(`/app/api/stock/categories/${root.id}`, { archived: false });
    // Een subartikel erft de (derde) categorie van de artikelgroep.
    const row = db.prepare('SELECT category_id FROM stock_items WHERE code = ?').get('T3-1');
    assert.strictEqual(row.category_id, third.id);
  } finally {
    server.close();
  }
});

test('derde categorie: webshopmenu en vracht', async () => {
  const { server, admin, anonymous } = await setup();
  try {
    const root = (await admin.post('/app/api/stock/categories', { name: 'Druppelslangen & toebehoren' })).body;
    const sub = (await admin.post('/app/api/stock/categories', { name: 'Driptape koppelingen', parentId: root.id })).body;
    // Een derde categorie die (nog) niet in het webshopmenu staat: het artikel blijft zichtbaar onder de tweede categorie.
    const third = (await admin.post('/app/api/stock/categories', { name: 'Eindstukken', parentId: sub.id })).body;
    await admin.post('/app/api/stock/items', { code: 'T3-W1', name: 'Eindstuk driptape', onHand: 3, salePrice: 5, categoryId: third.id });
    assert.strictEqual((await admin.put('/app/api/admin/settings', { storefront: true, shopClarity: { enabled: false } })).status, 200);
    const page = await anonymous.get('/categorie/driptape-koppelingen/');
    assert.strictEqual(page.status, 200);
    assert.match(page.text, /Eindstuk driptape/);
    // De vrachtregel van de tweede categorie geldt ook voor de derde, tenzij die een eigen regel heeft.
    await admin.put(`/app/api/stock/categories/${sub.id}/freight`, { mode: 'percentage', pct: 7 });
    const inherited = (await admin.get(`/app/api/stock/categories/${third.id}/freight`)).body;
    assert.strictEqual(inherited.resolved.pct, 7);
    assert.strictEqual(inherited.resolved.source, 'categorie');
  } finally {
    server.close();
  }
});
