// Nieuwe artikelen importeren met het compacte sjabloon (Melding: TAK-0019): controle zonder te schrijven, nieuw = verborgen in de
// webshop, bestaande code = alleen inkoopprijs, fouten met rijnummer en reden, niets nieuws aanmaken, rechten.
const test = require('node:test');
const { after } = test;
const assert = require('node:assert');
const { createApp } = require('../src/server');
const { openDb } = require('../src/database/db');
const { createStore } = require('../src/platform/store');
const { createLogin, listen } = require('./helpers/http-client');

const PW = 'Tuin-Plan-2026!';
const servers = [];
after(() => { for (const server of servers) server.close(); });

const HEADERS = ['Artikelcode intern', 'Omschrijving', 'Leveranciersnummer', 'Artikelcode leverancier', 'Inkoopprijs excl btw', 'Eenheid', 'Hoofdcategorie', 'Categorie', 'Merk', 'Voorraadstatus', 'Prijsbepaling', 'Waarde'];

/**
 * Omgeving met beheerder, klant, categorie, merk en leverancier.
 * @returns {Promise<{ admin: object, klant: object, supplier: object }>} De ingelogde gebruikers en de leverancier.
 */
async function setup() {
  const db = openDb();
  const store = createStore(db);
  const main = store.ensureTenant().id;
  await store.createAccount(main, { username: 'baas', displayName: 'Baas', role: 'beheerder', password: PW }, { platformAdmin: true });
  await store.createAccount(main, { username: 'klant1', displayName: 'Klant', role: 'klant', password: PW }, { mustChangePassword: false });
  const { server, base } = await listen(createApp({ secret: 'd'.repeat(64), db, loginDelayMs: 0 }));
  servers.push(server);
  const as = createLogin(base, { password: PW });
  const admin = await as('baas');
  const mainCategory = (await admin.post('/app/api/stock/categories', { name: 'Pompen' })).body;
  await admin.post('/app/api/stock/categories', { name: 'Perifere pompen', parentId: mainCategory.id });
  await admin.post('/app/api/stock/main-groups', { code: 'PED', name: 'Pedrollo' });
  const supplier = (await admin.post('/app/api/suppliers', { name: 'Pompgroothandel' })).body;
  return { admin, klant: await as('klant1'), supplier };
}

test('controle schrijft niets; verwerken maakt verborgen artikelen met leverancier en werkt bij een bestaande code alleen de inkoopprijs bij', async () => {
  const { admin, supplier } = await setup();
  await admin.post('/app/api/stock/items', { code: 'OUD', name: 'Bestaand', unit: 'st', costPrice: 10, salePrice: 20 });
  const rows = [
    ['PKM60', 'Pedrollo PKm 60', supplier.code, '41PNK60A1EU', '125.40', 'st', 'Pompen', 'Perifere pompen', 'Pedrollo', 'Op voorraad', 'Factor', '1,6'],
    ['PKM70', 'Pedrollo PKm 70', '', '', '130,00', 'st', 'Pompen', 'Perifere pompen', '', '', 'Vaste prijs', '249,95'],
    ['OUD', 'Andere naam', '', '', '12,50', '', '', '', '', '', '', ''],
  ];
  const preview = await admin.post('/app/api/stock/import-new', { headers: HEADERS, rows });
  assert.strictEqual(preview.status, 200, JSON.stringify(preview.body));
  assert.deepStrictEqual(preview.body.counts, { nieuw: 2, wijzigt: 1, ongewijzigd: 0, fout: 0 });
  assert.deepStrictEqual(preview.body.rows[2].changes.map((change) => [change.field, change.from, change.to]), [['costPrice', '10', '12.5']]);
  assert.strictEqual(((await admin.get('/app/api/stock')).body.items || []).length, 1, 'controle schrijft niets');
  const applied = await admin.post('/app/api/stock/import-new', { headers: HEADERS, rows, apply: true });
  assert.strictEqual(applied.status, 200, JSON.stringify(applied.body));
  assert.deepStrictEqual([applied.body.created, applied.body.updated, applied.body.failed.length], [2, 1, 0]);
  const items = Object.fromEntries((await admin.get('/app/api/stock')).body.items.map((item) => [item.code, item]));
  assert.strictEqual(items.PKM60.costPrice, 125.4);
  assert.strictEqual(items.PKM60.priceMode, 'factor');
  assert.strictEqual((await admin.get(`/app/api/stock/items/${items.PKM60.id}`)).body.brand, 'Pedrollo');
  assert.strictEqual((await admin.get(`/app/api/stock/items/${items.PKM60.id}`)).body.stockDisplay, 'voorraad');
  assert.ok(!items.PKM60.shopSync, 'nieuw artikel staat verborgen in de webshop');
  assert.strictEqual(items.PKM70.salePrice, 249.95);
  assert.strictEqual(items.OUD.costPrice, 12.5);
  assert.strictEqual(items.OUD.name, 'Bestaand', 'naam van een bestaand artikel blijft');
  assert.strictEqual(items.OUD.salePrice, 20);
  const links = (await admin.get(`/app/api/stock/items/${items.PKM60.id}/suppliers`)).body;
  assert.strictEqual(links.items[0].supplierSku, '41PNK60A1EU');
});

test('onbekende eenheid, categorie, merk, leverancier, status en prijsbepaling zijn fouten met rijnummer; niets wordt aangemaakt', async () => {
  const { admin } = await setup();
  const good = ['OK1', 'Goed', '', '', '5', 'st', 'Pompen', 'Perifere pompen', '', '', 'Factor', '1,5'];
  const rows = [
    good,
    ['F1', 'Eenheid fout', '', '', '5', 'doos9', 'Pompen', 'Perifere pompen', '', '', 'Factor', '1,5'],
    ['F2', 'Categorie fout', '', '', '5', 'st', 'Pompen', 'Bestaat niet', '', '', 'Factor', '1,5'],
    ['F3', 'Merk fout', '', '', '5', 'st', 'Pompen', 'Perifere pompen', 'Onbekend', '', 'Factor', '1,5'],
    ['F4', 'Leverancier fout', 'L9999', '', '5', 'st', 'Pompen', 'Perifere pompen', '', '', 'Factor', '1,5'],
    ['F5', 'Status fout', '', '', '5', 'st', 'Pompen', 'Perifere pompen', '', 'Weg', 'Factor', '1,5'],
    ['F6', 'Prijs fout', '', '', '5', 'st', 'Pompen', 'Perifere pompen', '', '', 'Gratis', '1,5'],
    ['F7', '', '', '', '', 'st', 'Pompen', 'Perifere pompen', '', '', 'Factor', '1,5'],
  ];
  const preview = (await admin.post('/app/api/stock/import-new', { headers: HEADERS, rows })).body;
  assert.deepStrictEqual(preview.counts, { nieuw: 1, wijzigt: 0, ongewijzigd: 0, fout: 7 });
  assert.deepStrictEqual(preview.rows.filter((row) => row.status === 'fout').map((row) => row.line), [3, 4, 5, 6, 7, 8, 9]);
  assert.ok(preview.rows.every((row) => row.status === 'nieuw' || row.problems.length));
  const blocked = await admin.post('/app/api/stock/import-new', { headers: HEADERS, rows, apply: true });
  assert.strictEqual(blocked.status, 409);
  const skipped = await admin.post('/app/api/stock/import-new', { headers: HEADERS, rows, apply: true, skipErrors: true });
  assert.strictEqual(skipped.body.created, 1);
  assert.deepStrictEqual((await admin.get('/app/api/stock/units')).body.items.map((unit) => unit.name).includes('doos9'), false);
});

test('velden geven de toegestane waarden; een klant heeft geen toegang', async () => {
  const { admin, klant } = await setup();
  const fields = (await admin.get('/app/api/stock/import-new/fields')).body;
  assert.strictEqual(fields.fields.length, 12);
  assert.deepStrictEqual(fields.lists.Prijsbepaling, ['Factor', 'Vaste prijs']);
  assert.ok(fields.lists.Merk.includes('Pedrollo') && fields.lists.Hoofdcategorie.includes('Pompen'));
  assert.strictEqual((await klant.get('/app/api/stock/import-new/fields')).status, 403);
  assert.strictEqual((await klant.post('/app/api/stock/import-new', { headers: HEADERS, rows: [] })).status, 403);
});
