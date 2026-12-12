// Voorraadtelling via Excel (Melding: TAK-0029): de voorraad-export met Geteld aantal, Inkoopprijs en Inkoopdatum wordt teruggelezen.
// Eén regel zet de stand, meerdere regels van dezelfde code worden FIFO-lagen, fouten houden het hele artikel tegen, lege cellen
// slaan over en wissen nooit een prijs, rechten en andere omgeving.
const test = require('node:test');
const { after } = test;
const assert = require('node:assert');
const { createApp } = require('../src/server');
const { openDb } = require('../src/database/db');
const { createStore } = require('../src/platform/store');
const { createLogin, listen } = require('./helpers/http-client');
const { parseDate } = require('../src/artikelen/stock-count-excel');

const PW = 'Tuin-Plan-2026!';
const servers = [];
after(() => { for (const server of servers) server.close(); });

const HEADERS = ['Artikelcode', 'Omschrijving', 'Inkoopprijs', 'Geteld aantal', 'Inkoopdatum', 'Opmerking telling'];

/**
 * Omgeving met beheerder, klant en een tweede organisatie.
 * @returns {Promise<{ admin: object, klant: object }>} De ingelogde gebruikers.
 */
async function setup() {
  const db = openDb();
  const store = createStore(db);
  const main = store.ensureTenant().id;
  await store.createAccount(main, { username: 'baas', displayName: 'Baas', role: 'beheerder', password: PW }, { platformAdmin: true });
  await store.createAccount(main, { username: 'klant1', displayName: 'Klant', role: 'klant', password: PW }, { mustChangePassword: false });
  const { server, base } = await listen(createApp({ secret: 'e'.repeat(64), db, loginDelayMs: 0 }));
  servers.push(server);
  const as = createLogin(base, { password: PW });
  return { admin: await as('baas'), klant: await as('klant1') };
}

/**
 * Haalt een artikel op via de code.
 * @param {object} admin De ingelogde beheerder.
 * @param {string} code De artikelcode.
 * @returns {Promise<object>} Het artikel.
 */
async function itemOf(admin, code) {
  return (await admin.get('/app/api/stock')).body.items.find((item) => item.code === code);
}

test('datums: dd-mm-jjjj, jjjj-mm-dd en onzin', () => {
  assert.strictEqual(parseDate('01-03-2026'), '2026-03-01');
  assert.strictEqual(parseDate('2026-09-01'), '2026-09-01');
  assert.strictEqual(parseDate(''), null);
  assert.strictEqual(parseDate('31-02-2026'), undefined);
  assert.strictEqual(parseDate('morgen'), undefined);
});

test('één regel zet de stand (meer = nieuwe laag, minder = FIFO eraf); twee regels vervangen de lagen', async () => {
  const { admin } = await setup();
  await admin.post('/app/api/stock/items', { code: 'WC-1', name: 'Knie', unit: 'st', costPrice: 0.62, onHand: 100 });
  await admin.post('/app/api/stock/items', { code: 'WC-5674', name: 'Muffen', unit: 'st', costPrice: 1, onHand: 10 });
  const rows = [
    ['WC-1', 'Knie', '0,70', '120', '', 'Stelling A'],
    ['WC-5674', 'Muffen', '1,10', '40', '01-03-2026', ''],
    ['WC-5674', 'Muffen', '1,25', '25', '01-09-2026', ''],
  ];
  const preview = await admin.post('/app/api/stock/import-count', { headers: HEADERS, rows });
  assert.strictEqual(preview.status, 200, JSON.stringify(preview.body));
  assert.deepStrictEqual([preview.body.counts.wijzigt, preview.body.counts.fout], [2, 0]);
  assert.strictEqual((await itemOf(admin, 'WC-1')).onHand, 100, 'controle schrijft niets');
  const applied = await admin.post('/app/api/stock/import-count', { headers: HEADERS, rows, apply: true });
  assert.strictEqual(applied.status, 200, JSON.stringify(applied.body));
  assert.strictEqual(applied.body.updated, 2);
  const single = await itemOf(admin, 'WC-1');
  assert.strictEqual(single.onHand, 120);
  assert.strictEqual(single.costPrice, 0.7, 'inkoopprijs bijgewerkt');
  const layered = await itemOf(admin, 'WC-5674');
  assert.strictEqual(layered.onHand, 65);
  assert.strictEqual(layered.costPrice, 1.25, 'prijs van de nieuwste laag');
  /**
   * De lagen met voorraad van een artikel.
   * @param {string} id Id van het artikel.
   * @returns {Promise<object[]>} De lagen, oudste eerst.
   */
  const layersOf = async (id) => (await admin.get(`/app/api/stock/items/${id}`)).body.layers.filter((layer) => layer.remaining > 0);
  const fifo = await layersOf(layered.id);
  assert.deepStrictEqual(fifo.map((layer) => [layer.remaining, layer.unitCost]), [[40, 1.1], [25, 1.25]], 'twee FIFO-lagen, oudste eerst');
  assert.ok(Math.abs(fifo.reduce((sum, layer) => sum + layer.value, 0) - 75.25) < 0.01, 'voorraadwaarde 75,25');
  const moves = (await admin.get('/app/api/stock/movements')).body.items.filter((movement) => movement.code === 'WC-5674');
  assert.strictEqual(moves[0].kind, 'telling');
  assert.match(moves[0].note, /Telling via Excel/);
  // Bij verkoop gaat eerst de laag à 1,10 eraf.
  await admin.post(`/app/api/stock/items/${layered.id}/movements`, { kind: 'correctie', qty: -40, note: 'test afboeken' });
  assert.deepStrictEqual((await layersOf(layered.id)).map((layer) => [layer.remaining, layer.unitCost]), [[25, 1.25]]);
  // Minder geteld: FIFO eraf.
  const fewer = await admin.post('/app/api/stock/import-count', { headers: HEADERS, rows: [['WC-1', '', '', '20', '', '']], apply: true });
  assert.strictEqual(fewer.status, 200);
  assert.strictEqual((await itemOf(admin, 'WC-1')).onHand, 20);
});

test('fouten houden het hele artikel tegen; leeg aantal slaat over; prijs zonder aantal; lege prijs wist niets', async () => {
  const { admin } = await setup();
  await admin.post('/app/api/stock/items', { code: 'A1', name: 'Eén', unit: 'st', costPrice: 2, onHand: 5 });
  await admin.post('/app/api/stock/items', { code: 'A2', name: 'Twee', unit: 'st', costPrice: 3, onHand: 6 });
  await admin.post('/app/api/stock/items', { code: 'A3', name: 'Drie', unit: 'st', costPrice: 4, onHand: 7 });
  const rows = [
    ['A1', '', '', '8', '', ''],
    ['A1', '', '2', 'veel', '', ''],
    ['A2', '', '', '', '', ''],
    ['A3', '', '5,5', '', '', ''],
    ['NOPE', '', '', '3', '', ''],
    ['A1', '', '', '-1', '', ''],
  ];
  const preview = await admin.post('/app/api/stock/import-count', { headers: HEADERS, rows });
  assert.strictEqual(preview.status, 200);
  const byCode = Object.fromEntries(preview.body.rows.map((row) => [row.code, row]));
  assert.strictEqual(byCode.A1.status, 'fout');
  assert.match(byCode.A1.problems.join(' '), /geen getal/);
  assert.match(byCode.NOPE.problems[0], /Artikelcode NOPE bestaat niet/);
  assert.strictEqual(byCode.A2.status, 'overgeslagen');
  assert.strictEqual(byCode.A3.status, 'wijzigt', 'alleen prijs');
  const blocked = await admin.post('/app/api/stock/import-count', { headers: HEADERS, rows, apply: true });
  assert.strictEqual(blocked.status, 409);
  const done = await admin.post('/app/api/stock/import-count', { headers: HEADERS, rows, apply: true, skipErrors: true });
  assert.strictEqual(done.status, 200, JSON.stringify(done.body));
  assert.strictEqual((await itemOf(admin, 'A1')).onHand, 5, 'artikel met fout niet geboekt');
  const priceOnly = await itemOf(admin, 'A3');
  assert.strictEqual(priceOnly.onHand, 7, 'geen voorraadmutatie');
  assert.strictEqual(priceOnly.costPrice, 5.5);
  assert.strictEqual((await itemOf(admin, 'A2')).costPrice, 3, 'lege prijs wist niets');
  // 0 = voorraad op 0.
  assert.strictEqual((await admin.post('/app/api/stock/import-count', { headers: HEADERS, rows: [['A2', '', '', '0', '', '']], apply: true })).status, 200);
  assert.strictEqual((await itemOf(admin, 'A2')).onHand, 0);
});

test('kolommen op kopnaam (ook de oude kop met eenheid), codes met voorloopnullen, rechten', async () => {
  const { admin, klant } = await setup();
  await admin.post('/app/api/stock/items', { code: '0730182', name: 'Nul', unit: 'st', costPrice: 1, onHand: 1 });
  const body = { headers: ['Omschrijving', 'Inkoopprijs per eenheid (excl. btw)', 'Artikelcode', 'Geteld aantal'], rows: [['x', '€ 1,50', '0730182', '4,5']], apply: true };
  const out = await admin.post('/app/api/stock/import-count', body);
  assert.strictEqual(out.status, 200, JSON.stringify(out.body));
  const item = await itemOf(admin, '0730182');
  assert.strictEqual(item.onHand, 4.5);
  assert.strictEqual(item.costPrice, 1.5);
  assert.strictEqual((await klant.post('/app/api/stock/import-count', body)).status, 403);
  assert.strictEqual((await admin.post('/app/api/stock/import-count', { headers: ['Iets'], rows: [['a']] })).status, 400);
});
