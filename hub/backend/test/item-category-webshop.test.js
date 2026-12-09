// Artikelcategorieën en de webshop (TAK-0005, deel 4): de eigen categorie van een artikel bepaalt zijn plek in het webshopmenu;
// zonder eigen categorie blijft de categorie uit het webshopproduct gelden. De menu-instellingen blijven los.
const test = require('node:test');
const assert = require('node:assert');
const { createApp } = require('../src/server');
const { openDb } = require('../src/database/db');
const { createStore } = require('../src/platform/store');
const { createLogin, createClient, listen } = require('./helpers/http-client');

const PW = 'Tuin-Plan-2026!';
/** De hoofdcategorie en haar subcategorie in de standaardboom van de webshop. */
const PARENT = 'Druppelslangen & toebehoren';
const CHILD = 'Driptape koppelingen';

test('webshop: een artikel staat in het menu onder zijn eigen categorie', async () => {
  const db = openDb();
  const store = createStore(db);
  const main = store.ensureTenant().id;
  await store.createAccount(main, { username: 'baas', displayName: 'Baas', role: 'beheerder', password: PW }, { platformAdmin: true });
  const { server, base } = await listen(createApp({ env: { MULTITENANCY: '1' }, secret: 'g'.repeat(64), db }));
  try {
    const admin = await createLogin(base, { password: PW })('baas');
    const anonymous = createClient(base);
    const parent = (await admin.post('/app/api/stock/categories', { name: PARENT })).body;
    const child = (await admin.post('/app/api/stock/categories', { name: CHILD, parentId: parent.id })).body;
    const own = (await admin.post('/app/api/stock/items', { code: 'CAT-W1', name: 'Koppeling eigen categorie', onHand: 3, salePrice: 5, categoryId: child.id })).body;
    assert.ok(own.id);
    await admin.post('/app/api/stock/items', { code: 'CAT-W2', name: 'Artikel zonder categorie', onHand: 3, salePrice: 5 });
    assert.strictEqual((await admin.put('/app/api/admin/settings', { storefront: true, shopClarity: { enabled: false } })).status, 200);
    const page = await anonymous.get('/categorie/driptape-koppelingen/');
    assert.strictEqual(page.status, 200);
    assert.match(page.text, /Koppeling eigen categorie/);
    assert.ok(!page.text.includes('Artikel zonder categorie'));
  } finally {
    server.close();
  }
});
