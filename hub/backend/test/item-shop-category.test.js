// Eigen webshopcategorie per artikel: een artikel dat in Aquatech is aangemaakt komt onder de gekozen categorie in de webshop in plaats van onder Overig.
const test = require('node:test');
const assert = require('node:assert');
const { createApp } = require('../src/server');
const { openDb } = require('../src/database/db');
const { createStore } = require('../src/platform/store');
const { createClient, createLogin, listen } = require('./helpers/http-client');

const PW = 'Tuin-Plan-2026!';
const { suggestCategory, categoryProblem } = require('../src/artikelen/shop-category');

const CATEGORIES = [
  { slug: 'sproeiers', name: 'Sproeiers & toebehoren', depth: 1 }, { slug: 'popup', name: 'Pop-up sproeiers', depth: 2 },
  { slug: 'pomp', name: 'Pompen', depth: 0 }, { slug: 'overig', name: 'Overig', depth: 0 },
];

test('categorie voorstellen uit de omschrijving: diepste overeenkomst, anders geen voorstel', () => {
  assert.strictEqual(suggestCategory('Hunter pop-up sproeier 10 cm', CATEGORIES), 'Pop-up sproeiers');
  assert.strictEqual(suggestCategory('Tuinpomp 230V', CATEGORIES), 'Pompen');
  assert.strictEqual(suggestCategory('Aquatech Pressflow 230V', CATEGORIES), '');
  assert.strictEqual(categoryProblem('Pompen', CATEGORIES), '');
  assert.match(categoryProblem('Bestaat niet', CATEGORIES), /menu/);
  assert.strictEqual(categoryProblem('', CATEGORIES), '', 'geen categorie mag');
});

test('een gekozen categorie bepaalt de plek in de webshop; een onbekende categorie wordt geweigerd', async () => {
  const db = openDb();
  const store = createStore(db);
  const main = store.ensureTenant().id;
  await store.createAccount(main, { username: 'klant', displayName: 'Klant', role: 'klant', password: PW });
  await store.createAccount(main, { username: 'baas', displayName: 'Baas', role: 'beheerder', password: PW }, { platformAdmin: true });
  const { server, base } = await listen(createApp({ env: { MULTITENANCY: '1' }, secret: 'f'.repeat(64), db }));
  try {
  const admin = await createLogin(base, { password: PW })('baas');
  await admin.put('/app/api/admin/settings', { storefront: true, shopClarity: { enabled: false } });
  const list = await admin.get('/app/api/stock/shop-categories?name=Pop-up%20sproeier%20Hunter');
  assert.strictEqual(list.status, 200);
  assert.ok(list.body.categories.some((category) => category.name === 'Pop-up sproeiers'));
  assert.strictEqual(list.body.suggestion, 'Pop-up sproeiers');
  assert.strictEqual((await createClient(base).get('/app/api/stock/shop-categories')).status, 401, 'zonder inlog');
  assert.strictEqual((await (await createLogin(base, { password: PW })('klant')).get('/app/api/stock/shop-categories')).status, 403, 'zonder recht voorraad');

  const bad = await admin.post('/app/api/stock/items', { code: 'PU-1', name: 'Pop-up sproeier', salePrice: 5, onHand: 3, shopCategory: 'Bestaat niet' });
  assert.strictEqual(bad.status, 400);
  assert.strictEqual(bad.body.field, 'shopCategory');

  const created = await admin.post('/app/api/stock/items', { code: 'PU-1', name: 'Pop-up sproeier', salePrice: 5, onHand: 3, shopCategory: 'Pop-up sproeiers' });
  assert.strictEqual(created.status, 201, JSON.stringify(created.body));
  assert.strictEqual(created.body.shopCategory, 'Pop-up sproeiers');
  const anonymous = createClient(base);
  const category = await anonymous.get('/categorie/pop-up-sproeiers/');
  assert.strictEqual(category.status, 200);
  assert.match(category.text, /Pop-up sproeier/);

  // Wijzigen en weer leeg maken.
  const moved = await admin.put(`/app/api/stock/items/${created.body.id}`, { shopCategory: 'Elektra' });
  assert.strictEqual(moved.status, 200, JSON.stringify(moved.body));
  assert.strictEqual(moved.body.shopCategory, 'Elektra');
  const cleared = await admin.put(`/app/api/stock/items/${created.body.id}`, { shopCategory: '' });
  assert.strictEqual(cleared.body.shopCategory, '');
  } finally { server.close(); }
});
