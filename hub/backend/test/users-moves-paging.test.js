// Gebruikerslijst en mutatielogboek in porties: filteren, tellen en doorbladeren op de server.
const test = require('node:test');
const assert = require('node:assert');
const { openDb } = require('../src/database/db');
const { createStore } = require('../src/platform/store');
const { createApp } = require('../src/server');
const { listen, createLogin } = require('./helpers/http-client');

const PW = 'Tuin-Plan-2026!';

test('gebruikers: zoeken, groep en pagina worden op de server toegepast', async () => {
  const db = openDb();
  const store = createStore(db);
  const tenantId = store.ensureTenant().id;
  await store.createAccount(tenantId, { username: 'baas', displayName: 'Baas', role: 'beheerder', password: PW });
  for (const name of ['anna', 'bert', 'cor']) await store.createAccount(tenantId, { username: name, displayName: name, role: 'installateur', password: PW });
  await store.createAccount(tenantId, { username: 'klaas', displayName: 'Klaas', role: 'klant', password: PW });
  const { server, base } = await listen(createApp({ env: {}, secret: 'x'.repeat(64), db }));
  try {
    const admin = await createLogin(base, { password: PW })('baas');
    const all = (await admin.get('/app/api/admin/users')).body;
    assert.strictEqual(all.items.length, 5, 'zonder limiet komt alles, zoals voorheen');
    assert.strictEqual(all.total, undefined);
    const staff = (await admin.get('/app/api/admin/users?groep=personeel&limit=2')).body;
    assert.strictEqual(staff.items.length, 2);
    assert.strictEqual(staff.total, 4, 'personeel zonder de klant');
    const next = (await admin.get('/app/api/admin/users?groep=personeel&limit=2&offset=2')).body;
    assert.strictEqual(next.items.length, 2);
    assert.ok(!staff.items.some((user) => next.items.some((other) => other.id === user.id)), 'geen overlap tussen porties');
    const customers = (await admin.get('/app/api/admin/users?groep=klanten&limit=10')).body;
    assert.deepStrictEqual(customers.items.map((user) => user.username), ['klaas']);
    const found = (await admin.get('/app/api/admin/users?q=BER&limit=10')).body;
    assert.deepStrictEqual(found.items.map((user) => user.username), ['bert']);
    assert.strictEqual((await admin.get('/app/api/admin/users?q=%25&limit=10')).body.total, 0, 'een procentteken is geen jokerteken');
  } finally { server.close(); }
});

test('mutaties: limit, offset en totaal', async () => {
  const db = openDb();
  const store = createStore(db);
  const tenantId = store.ensureTenant().id;
  await store.createAccount(tenantId, { username: 'baas', displayName: 'Baas', role: 'beheerder', password: PW });
  const { server, base } = await listen(createApp({ env: {}, secret: 'x'.repeat(64), db }));
  try {
    const admin = await createLogin(base, { password: PW })('baas');
    const item = (await admin.post('/app/api/stock/items', { code: 'T-1', name: 'Testartikel', unit: 'stuk', stockManaged: true })).body;
    const itemId = (item.item || item).id;
    for (let index = 1; index <= 5; index += 1) assert.strictEqual((await admin.post(`/app/api/stock/items/${itemId}/movements`, { kind: 'ontvangst', qty: index })).status, 201);
    const first = (await admin.get('/app/api/stock/movements?limit=2')).body;
    assert.strictEqual(first.items.length, 2);
    assert.strictEqual(first.total, 5);
    const rest = (await admin.get('/app/api/stock/movements?limit=2&offset=4')).body;
    assert.strictEqual(rest.items.length, 1);
    assert.ok(!first.items.some((move) => move.id === rest.items[0].id));
  } finally { server.close(); }
});
