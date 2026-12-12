// Artikelcategorieën (artikelen/item-categories.js, migratie 114, TAK-0005): twee niveaus, beheer, uitzetten, startinrichting uit het webshopmenu,
// rechten en scheiding tussen organisaties.
const test = require('node:test');
const assert = require('node:assert');
const { createApp } = require('../src/server');
const { createPdokFake } = require('./helpers/pdok-fake');
const { openDb } = require('../src/database/db');
const { createStore } = require('../src/platform/store');
const { sanitizeCategory } = require('../src/artikelen/item-categories');
const { createLogin, listen } = require('./helpers/http-client');

const SECRET = 's'.repeat(64);
const PW = 'Tuin-Plan-2026!';

/**
 * Hoofdtenant met beheerder, installateur en klant, plus een testserver.
 * @returns {Promise<object>} db, tenantId, server en as (inloggen).
 */
async function setup() {
  const db = openDb();
  const store = createStore(db);
  const main = store.ensureTenant().id;
  await store.createAccount(main, { username: 'baas', displayName: 'Baas', role: 'beheerder', password: PW }, { platformAdmin: true });
  await store.createAccount(main, { username: 'kees', displayName: 'Kees', role: 'installateur', password: PW });
  await store.createAccount(main, { username: 'klant', displayName: 'Klant', role: 'klant', password: PW });
  const { server, base } = await listen(createApp({ env: { MULTITENANCY: '1' }, addressFetch: createPdokFake().fetchImpl, secret: SECRET, db }));
  return { db, tenantId: main, server, as: createLogin(base, { password: PW }) };
}

test('categorie: invoer opschonen en controleren', () => {
  assert.deepStrictEqual(sanitizeCategory({ name: '  Sproeiers ' }).value, { name: 'Sproeiers' });
  assert.strictEqual(sanitizeCategory({ name: ' ' }).field, 'name');
  assert.strictEqual(sanitizeCategory({ name: 'X', sort: 1.5 }).field, 'sort');
  assert.strictEqual(sanitizeCategory({ archived: 'ja' }, { partial: true }).field, 'archived');
});

test('categorieën: aanmaken, twee niveaus, unieke namen, verplaatsen, uitzetten en verwijderen', async () => {
  const { db, tenantId, server, as } = await setup();
  try {
    const kees = await as('kees');
    const main = await kees.post('/app/api/stock/categories', { name: 'Beregening' });
    assert.strictEqual(main.status, 201, JSON.stringify(main.body));
    const other = (await kees.post('/app/api/stock/categories', { name: 'Pompen' })).body;
    const sub = (await kees.post('/app/api/stock/categories', { name: 'Sproeiers', parentId: main.body.id })).body;
    assert.strictEqual((await kees.post('/app/api/stock/categories', { name: 'beregening' })).status, 409);
    assert.strictEqual((await kees.post('/app/api/stock/categories', { name: 'SPROEIERS', parentId: main.body.id })).status, 409);
    assert.strictEqual((await kees.post('/app/api/stock/categories', { name: 'Sproeiers', parentId: other.id })).status, 201);
    // Een derde niveau kan (TAK-0017), een vierde niet; en geen onbekende bovenliggende categorie.
    const third = await kees.post('/app/api/stock/categories', { name: 'Diep', parentId: sub.id });
    assert.strictEqual(third.status, 201, JSON.stringify(third.body));
    assert.strictEqual((await kees.post('/app/api/stock/categories', { name: 'Dieper', parentId: third.body.id })).status, 400);
    assert.deepStrictEqual((await kees.del(`/app/api/stock/categories/${third.body.id}`)).body, { deleted: true });
    assert.strictEqual((await kees.post('/app/api/stock/categories', { name: 'X', parentId: 'bestaat-niet' })).status, 400);

    // Verplaatsen van een tweede categorie; een hoofdcategorie verplaats je niet.
    assert.strictEqual((await kees.patch(`/app/api/stock/categories/${sub.id}`, { parentId: other.id })).status, 409);
    const spare = (await kees.post('/app/api/stock/categories', { name: 'Slangen', parentId: main.body.id })).body;
    assert.strictEqual((await kees.patch(`/app/api/stock/categories/${spare.id}`, { parentId: other.id })).body.parentId, other.id);
    assert.strictEqual((await kees.patch(`/app/api/stock/categories/${main.body.id}`, { parentId: other.id })).status, 400);
    assert.strictEqual((await kees.patch(`/app/api/stock/categories/${sub.id}`, { name: 'Sproeiers en nevelaars' })).body.name, 'Sproeiers en nevelaars');

    // Een artikel in de categorie: verwijderen kan niet, uitzetten wel.
    const item = (await kees.post('/app/api/stock/items', { code: 'CAT-1', name: 'Sproeier' })).body;
    db.prepare('UPDATE stock_items SET category_id = ? WHERE tenant_id = ? AND id = ?').run(sub.id, tenantId, (item.item || item).id);
    const listed = (await kees.get('/app/api/stock/categories')).body;
    assert.strictEqual(listed.categories.find((row) => row.id === sub.id).itemCount, 1);
    assert.strictEqual(listed.categories.find((row) => row.id === main.body.id).itemCount, 1);
    assert.strictEqual(listed.withoutCategory, 0);
    assert.strictEqual((await kees.del(`/app/api/stock/categories/${sub.id}`)).status, 409);
    assert.strictEqual((await kees.del(`/app/api/stock/categories/${main.body.id}`)).status, 409);
    const off = (await kees.patch(`/app/api/stock/categories/${main.body.id}`, { archived: true })).body;
    assert.strictEqual(off.archived, true);
    assert.strictEqual((await kees.get('/app/api/stock/categories')).body.categories.find((row) => row.id === sub.id).selectable, false);
    assert.strictEqual((await kees.patch(`/app/api/stock/categories/${main.body.id}`, { archived: false })).body.archived, false);
    // Een lege categorie is echt weg.
    assert.strictEqual((await kees.del(`/app/api/stock/categories/${other.id}`)).status, 409);
    const empty = (await kees.post('/app/api/stock/categories', { name: 'Leeg' })).body;
    assert.deepStrictEqual((await kees.del(`/app/api/stock/categories/${empty.id}`)).body, { deleted: true });
    assert.strictEqual((await kees.del(`/app/api/stock/categories/${empty.id}`)).status, 404);
  } finally {
    server.close();
  }
});

test('categorieën: startinrichting uit het webshopmenu, één keer en zonder verborgen onderdelen', async () => {
  const { server, as } = await setup();
  try {
    const kees = await as('kees');
    const seeded = await kees.post('/app/api/stock/categories/seed', {});
    assert.strictEqual(seeded.status, 201, JSON.stringify(seeded.body));
    assert.ok(seeded.body.main >= 4 && seeded.body.sub > 10);
    const names = seeded.body.categories.map((row) => row.name);
    assert.ok(names.includes('Beregening') && names.includes('Sproeiers & toebehoren'));
    assert.ok(!names.includes('Beregening oud'), 'verborgen onderdeel blijft weg');
    assert.ok(!names.includes('Pop-up sproeiers'), 'de startinrichting neemt alleen de bovenste twee niveaus over');
    assert.strictEqual((await kees.post('/app/api/stock/categories/seed', {})).status, 409);
  } finally {
    server.close();
  }
});

test('categorieën: rechten en andere organisatie', async () => {
  const { server, as } = await setup();
  try {
    const baas = await as('baas');
    const kees = await as('kees');
    const klant = await as('klant');
    const made = (await kees.post('/app/api/stock/categories', { name: 'Beregening' })).body;
    assert.strictEqual((await klant.get('/app/api/stock/categories')).status, 403);
    assert.strictEqual((await klant.post('/app/api/stock/categories', { name: 'X' })).status, 403);
    assert.strictEqual((await klant.post('/app/api/stock/categories/seed', {})).status, 403);
    const created = await baas.post('/app/api/platform/tenants', { name: 'Groen BV', slug: 'groen', admin: { username: 'piet', displayName: 'Piet', password: PW, mustChangePassword: false } });
    assert.strictEqual(created.status, 201, JSON.stringify(created.body));
    const piet = await as('piet', 'groen');
    assert.deepStrictEqual((await piet.get('/app/api/stock/categories')).body, { categories: [], withoutCategory: 0 });
    assert.strictEqual((await piet.patch(`/app/api/stock/categories/${made.id}`, { name: 'Gekaapt' })).status, 404);
    assert.strictEqual((await piet.del(`/app/api/stock/categories/${made.id}`)).status, 404);
    assert.strictEqual((await piet.post('/app/api/stock/categories', { name: 'Sproeiers', parentId: made.id })).status, 400);
    assert.strictEqual((await piet.post('/app/api/stock/categories', { name: 'Beregening' })).status, 201);
  } finally {
    server.close();
  }
});
