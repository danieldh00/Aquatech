// Artikelcategorieën in bulk (TAK-0005, deel 3): in één keer indelen en categorieën in de Excel-import.
const test = require('node:test');
const assert = require('node:assert');
const { createApp } = require('../src/server');
const { createPdokFake } = require('./helpers/pdok-fake');
const { openDb } = require('../src/database/db');
const { createStore } = require('../src/platform/store');
const { createLogin, listen } = require('./helpers/http-client');

const PW = 'Tuin-Plan-2026!';

/**
 * Hoofdtenant met een installateur, een klant en een andere organisatie, plus een testserver.
 * @returns {Promise<object>} server, kees, klant en other.
 */
async function setup() {
  const db = openDb();
  const store = createStore(db);
  const main = store.ensureTenant().id;
  await store.createAccount(main, { username: 'kees', displayName: 'Kees', role: 'installateur', password: PW }, { mustChangePassword: false });
  await store.createAccount(main, { username: 'klant', displayName: 'Klant', role: 'klant', password: PW }, { mustChangePassword: false });
  await store.createAccount(main, { username: 'baas', displayName: 'Baas', role: 'beheerder', password: PW }, { platformAdmin: true });
  const other = store.createTenant({ slug: 'ander', name: 'Ander BV' }).tenant;
  await store.createAccount(other.id, { username: 'vreemd', displayName: 'Vreemd', role: 'beheerder', password: PW, mustChangePassword: false });
  const { server, base } = await listen(createApp({ env: { MULTITENANCY: '1' }, addressFetch: createPdokFake().fetchImpl, secret: 's'.repeat(64), db, loginDelayMs: 0 }));
  const as = createLogin(base, { password: PW });
  return { server, kees: await as('kees'), klant: await as('klant'), other: await as('vreemd', 'ander') };
}

test('categorieën bulk: indelen, groepen nemen subartikelen mee, validatie en rechten', async () => {
  const { server, kees, klant, other } = await setup();
  try {
    const main = (await kees.post('/app/api/stock/categories', { name: 'Beregening' })).body;
    const sub = (await kees.post('/app/api/stock/categories', { name: 'Sproeiers', parentId: main.id })).body;
    const off = (await kees.post('/app/api/stock/categories', { name: 'Slangen', parentId: main.id })).body;
    await kees.patch(`/app/api/stock/categories/${off.id}`, { archived: true });
    const one = (await kees.post('/app/api/stock/items', { code: 'B-1', name: 'Een', categoryId: sub.id })).body;
    const two = (await kees.post('/app/api/stock/items', { code: 'B-2', name: 'Twee', categoryId: sub.id })).body;
    const foreignMain = (await other.post('/app/api/stock/categories', { name: 'Vreemd' })).body;
    const another = (await other.post('/app/api/stock/categories', { name: 'Vreemd sub', parentId: foreignMain.id })).body;

    assert.strictEqual((await klant.post('/app/api/stock/categories/assign', { ids: [one.id], categoryId: sub.id })).status, 403);
    assert.strictEqual((await kees.post('/app/api/stock/categories/assign', { ids: [], categoryId: sub.id })).status, 400);
    assert.strictEqual((await kees.post('/app/api/stock/categories/assign', { ids: [one.id], categoryId: main.id })).status, 400, 'hoofdcategorie is niet kiesbaar');
    assert.strictEqual((await kees.post('/app/api/stock/categories/assign', { ids: [one.id], categoryId: off.id })).status, 400, 'uitgezet');
    assert.strictEqual((await kees.post('/app/api/stock/categories/assign', { ids: ['geen-uuid'], categoryId: sub.id })).status, 400);
    assert.strictEqual((await kees.post('/app/api/stock/categories/assign', { ids: [one.id], categoryId: another.id })).status, 400, 'categorie van andere organisatie');
    assert.strictEqual((await other.post('/app/api/stock/categories/assign', { ids: [one.id], categoryId: another.id })).status, 404, 'artikel van andere organisatie');

    const second = (await kees.post('/app/api/stock/categories', { name: 'Slangen2', parentId: main.id })).body;
    const done = await kees.post('/app/api/stock/categories/assign', { ids: [one.id, two.id], categoryId: second.id });
    assert.strictEqual(done.status, 200, JSON.stringify(done.body));
    assert.strictEqual(done.body.updated, 2);
    const list = (await kees.get('/app/api/stock')).body.items;
    assert.ok(['B-1', 'B-2'].every((code) => list.find((item) => item.code === code).categoryId === second.id));

    // Alles of niets: één onbekend artikel laat de rest ongemoeid.
    const failed = await kees.post('/app/api/stock/categories/assign', { ids: [one.id, '00000000-0000-4000-8000-000000000000'], categoryId: sub.id });
    assert.strictEqual(failed.status, 404);
    assert.strictEqual((await kees.get('/app/api/stock')).body.items.find((item) => item.code === 'B-1').categoryId, second.id);
  } finally {
    server.close();
  }
});

test('categorieën in de Excel-import: namen worden herkend, fouten per regel, wijziging zichtbaar', async () => {
  const { server, kees } = await setup();
  try {
    const main = (await kees.post('/app/api/stock/categories', { name: 'Beregening' })).body;
    const sub = (await kees.post('/app/api/stock/categories', { name: 'Sproeiers', parentId: main.id })).body;
    const other = (await kees.post('/app/api/stock/categories', { name: 'Slangen', parentId: main.id })).body;
    await kees.post('/app/api/stock/items', { code: 'IMP-1', name: 'Oud', categoryId: other.id });
    const headers = ['Artikelcode', 'Omschrijving', 'Hoofdcategorie', 'Tweede categorie'];
    const rows = [['IMP-1', '', 'beregening', 'sproeiers'], ['IMP-2', 'Nieuw', 'Beregening', 'Sproeiers'], ['IMP-3', 'Fout', 'Beregening', 'Bestaat niet'], ['IMP-4', 'Half', 'Beregening', '']];
    const preview = (await kees.post('/app/api/stock/import-excel', { headers, rows })).body;
    assert.deepStrictEqual(preview.counts, { nieuw: 1, wijzigt: 1, ongewijzigd: 0, fout: 2 });
    assert.deepStrictEqual(preview.rows[0].changes, [{ field: 'categoryId', label: 'Categorie', from: 'Beregening / Slangen', to: 'Beregening / Sproeiers' }]);
    assert.ok(preview.rows[2].problems[0].includes('Bestaat niet'));
    assert.ok(preview.rows[3].problems[0].includes('beide leeg'));
    // Een subartikel erft de categorie van zijn artikelgroep: een andere categorie is een fout in de controle.
    const group = (await kees.post('/app/api/stock/items', { code: 'IMP-G', name: 'Groep', categoryId: other.id, isGroup: true })).body;
    assert.strictEqual((await kees.put(`/app/api/stock/items/${group.id}/sub-items`, { attributes: [{ name: 'Maat', values: ['S'] }] })).status, 200);
    const subs = (await kees.get('/app/api/stock')).body.items.filter((item) => item.groupId === group.id);
    assert.strictEqual(subs.length, 1);
    const subCheck = (await kees.post('/app/api/stock/import-excel', { headers, rows: [[subs[0].code, '', 'Beregening', 'Sproeiers']] })).body;
    assert.strictEqual(subCheck.rows[0].status, 'fout');
    assert.ok(subCheck.rows[0].problems[0].includes('subartikel'));
    const applied = await kees.post('/app/api/stock/import-excel', { headers, rows, apply: true, skipErrors: true });
    assert.strictEqual(applied.status, 200, JSON.stringify(applied.body));
    const items = (await kees.get('/app/api/stock')).body.items;
    assert.strictEqual(items.find((item) => item.code === 'IMP-1').categoryId, sub.id);
    assert.strictEqual(items.find((item) => item.code === 'IMP-2').categoryId, sub.id);
  } finally {
    server.close();
  }
});
