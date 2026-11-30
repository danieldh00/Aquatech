// Leveranciersdocument inlezen (artikelen/order-read-route.js, order-matching.js): koppelen, route, limieten,
// rechten, een order direct inboeken (alles of niets) en artikelnummers van de leverancier onthouden.
const test = require('node:test');
const assert = require('node:assert');
const { createApp } = require('../src/server');
const { createPdokFake } = require('./helpers/pdok-fake');
const { openDb } = require('../src/database/db');
const { createStore } = require('../src/platform/store');
const { matchSupplier, matchLines, similarity } = require('../src/artikelen/order-matching');
const { validate } = require('../src/artikelen/order-reader');
const { createLogin, listen } = require('./helpers/http-client');

const SECRET = 's'.repeat(64);
const PW = 'Tuin-Plan-2026!';
const FILE = `data:application/pdf;base64,${Buffer.from('%PDF-1.4 test').toString('base64')}`;

/**
 * Testserver met nep-lezer die het vaste document teruggeeft.
 * @param {object} document Wat de nep-lezer teruggeeft.
 * @returns {Promise<object>} server, as, calls (aantal leesopdrachten).
 */
async function setup(document) {
  const db = openDb();
  const store = createStore(db);
  const main = store.ensureTenant().id;
  await store.createAccount(main, { username: 'baas', displayName: 'Baas', role: 'beheerder', password: PW }, { platformAdmin: true });
  await store.createAccount(main, { username: 'klant', displayName: 'Klant', role: 'klant', password: PW });
  const calls = { count: 0 };
  /**
   * Nep-lezer: geeft het vaste document.
   * @returns {object} De lezer.
   */
  const createOrderReader = () => ({
    available: true, model: 'test-model',
    /**
     * Leest "het document".
     * @returns {Promise<object>} Het gelezen document met verbruik.
     */
    async read() { calls.count += 1; return { ...validate(document), model: 'test-model', usage: { input_tokens: 100, output_tokens: 50 } }; },
  });
  const { server, base } = await listen(createApp({ env: { MULTITENANCY: '1' }, addressFetch: createPdokFake().fetchImpl, secret: SECRET, db, anthropicApiKey: 'sk-ant-test-test-test-test', createOrderReader }));
  return { server, calls, store, db, as: createLogin(base, { password: PW }) };
}

const DOCUMENT = {
  supplierName: 'Tuintechniek B.V.', documentNumber: 'OB-77', documentDate: '2026-11-10', documentType: 'orderbevestiging',
  lines: [
    { supplierSku: 'TT-PIJP', description: 'Pijp', qty: 50, unit: 'm', unitPrice: 1.4 },
    { supplierSku: 'X-1', description: 'Klep 3/4 inch', qty: 4, unit: 'st', unitPrice: 9 },
    { supplierSku: 'ZZ', description: 'Onbekend ding', qty: 2, unit: 'st', unitPrice: null },
  ],
};

test('inlezen: koppelen van leverancier en regels', () => {
  assert.strictEqual(matchSupplier('Tuintechniek B.V.', [{ id: 'a', name: 'Tuintechniek' }]).id, 'a');
  assert.strictEqual(matchSupplier('Iets anders', [{ id: 'a', name: 'Tuintechniek' }]), null);
  assert.strictEqual(matchSupplier('', [{ id: 'a', name: 'Tuintechniek' }]), null);
  assert.ok(similarity('klep 3/4 inch', 'Klep 3 4 inch') > 0.9);
  const items = [{ id: 'p', code: 'PIJP', name: 'Pijp 25 mm' }, { id: 'k', code: 'KLEP', name: 'Klep 3/4 inch' }];
  const result = matchLines([{ supplierSku: 'tt-pijp', description: 'x' }, { supplierSku: '', description: 'Klep 3/4 inch' }, { supplierSku: 'Q', description: 'Niets' }], items, new Map([['tt pijp', 'p']]));
  assert.deepStrictEqual(result.map((entry) => [entry.itemId, entry.matchedBy]), [['p', 'leveranciersnummer'], ['k', 'omschrijving'], [null, null]]);
});

test('inlezen: korte leveranciersnaam kiest niemand en gekoppelde regels krijgen geen voorstellen', () => {
  assert.strictEqual(matchSupplier('BV', [{ id: 'a', name: 'Tuintechniek BV' }]), null);
  const items = [{ id: 'p', code: 'PIJP', name: 'Pijp 25 mm' }, { id: 'q', code: 'PIJP2', name: 'Pijp 25 mm lang' }];
  const [linked] = matchLines([{ supplierSku: 'PIJP', description: 'Pijp 25 mm' }], items, new Map());
  assert.deepStrictEqual([linked.itemId, linked.suggestions.length], ['p', 0]);
});

test('inlezen: gelezen document opschonen', () => {
  const out = validate({ supplierName: ' X ', documentDate: 'gisteren', documentType: 'raar', lines: [{ description: 'a', qty: 0 }, { description: 'b', qty: '3', unitPrice: -1 }, { qty: 2 }] });
  assert.deepStrictEqual([out.supplierName, out.documentDate, out.documentType, out.lines.length, out.lines[0].qty], ['X', '', 'overig', 1, 3]);
});

test('inlezen: route koppelt aan artikelen, schrijft niets en kent limieten en rechten', async () => {
  const { server, calls, store, db, as } = await setup(DOCUMENT);
  try {
    const baas = await as('baas');
    const supplier = (await baas.post('/app/api/suppliers', { name: 'Tuintechniek' })).body;
    const pipe = (await baas.post('/app/api/stock/items', { code: 'PIJP', name: 'Pijp 25 mm', costPrice: 2 })).body;
    await baas.post('/app/api/stock/items', { code: 'KLEP', name: 'Klep 3/4 inch', costPrice: 10 });
    await baas.put(`/app/api/stock/items/${pipe.id}/suppliers`, { suppliers: [{ supplierId: supplier.id, supplierSku: 'TT-PIJP' }] });
    const read = await baas.post('/app/api/purchase-orders/read', { file: FILE });
    assert.strictEqual(read.status, 200, JSON.stringify(read.body));
    assert.strictEqual(read.body.supplier.id, supplier.id);
    assert.deepStrictEqual(read.body.lines.map((line) => line.match.matchedBy), ['leveranciersnummer', 'omschrijving', null]);
    assert.strictEqual(read.body.documentNumber, 'OB-77');
    assert.strictEqual((await baas.get('/app/api/purchase-orders')).body.items.length, 0);
    assert.strictEqual((await baas.post('/app/api/purchase-orders/read', { file: 'data:text/html;base64,AAAA' })).status, 400);
    assert.strictEqual((await baas.post('/app/api/purchase-orders/read', {})).status, 400);
    // Type PDF maar andere inhoud: geweigerd vóór de betaalde AI-aanroep.
    assert.strictEqual((await baas.post('/app/api/purchase-orders/read', { file: `data:application/pdf;base64,${Buffer.from('<html>').toString('base64')}` })).status, 400);
    // Een leverancier die niet bij deze organisatie hoort (ook die van een andere) wordt nooit gekozen.
    const other = store.createTenant({ name: 'Groen BV', slug: 'groen' }).tenant;
    db.prepare("INSERT INTO suppliers (id, tenant_id, name, contact_name, email, phone, address, notes, archived, created_at, updated_at) VALUES ('00000000-0000-4000-8000-0000000000f1', ?, 'Tuintechniek', '', '', '', '', '', 0, '2026-01-01', '2026-01-01')").run(other.id);
    const foreign = await baas.post('/app/api/purchase-orders/read', { file: FILE, supplierId: '00000000-0000-4000-8000-0000000000f1' });
    assert.strictEqual(foreign.status, 200);
    assert.strictEqual(foreign.body.supplier, null);
    // Het formulier mag de leverancier van een andere organisatie ook niet gebruiken.
    assert.strictEqual((await baas.post('/app/api/purchase-orders', { supplierId: '00000000-0000-4000-8000-0000000000f1', lines: [] })).status, 404);
    assert.strictEqual(calls.count, 2);
    const klant = await as('klant');
    assert.strictEqual((await klant.post('/app/api/purchase-orders/read', { file: FILE })).status, 403);
    const usage = await baas.get('/app/api/admin/ai-usage');
    assert.ok(JSON.stringify(usage.body).includes('inkoop_inlezen'));
  } finally { server.close(); }
});

test('inboeken: order direct ontvangen, alles of niets, en leveranciersnummers onthouden', async () => {
  const { server, as } = await setup(DOCUMENT);
  try {
    const baas = await as('baas');
    const supplier = (await baas.post('/app/api/suppliers', { name: 'Tuintechniek' })).body;
    const valve = (await baas.post('/app/api/stock/items', { code: 'KLEP', name: 'Klep', costPrice: 10 })).body;
    const pipe = (await baas.post('/app/api/stock/items', { code: 'PIJP', name: 'Pijp', costPrice: 2 })).body;
    const bad = await baas.post('/app/api/purchase-orders', { supplierId: supplier.id, receiveNow: true, lines: [{ itemId: valve.id, qty: 4, unitCost: 9 }, { itemId: 'bestaat-niet', qty: 1 }] });
    assert.ok(bad.status >= 400 && bad.status < 500, JSON.stringify(bad.body));
    assert.strictEqual((await baas.get('/app/api/purchase-orders')).body.items.length, 0);
    assert.strictEqual((await baas.get(`/app/api/stock/items/${valve.id}`)).body.onHand, 0);
    // Zonder regels mislukt het inboeken pas nadat de order is geschreven: die moet dan weer weg zijn.
    const empty = await baas.post('/app/api/purchase-orders', { supplierId: supplier.id, receiveNow: true, lines: [] });
    assert.strictEqual(empty.status, 409, JSON.stringify(empty.body));
    assert.strictEqual((await baas.get('/app/api/purchase-orders?status=')).body.items.length, 0);
    // Zonder prijs op een regel wordt niets ingeboekt en komt er ook geen order.
    const noPrice = await baas.post('/app/api/purchase-orders', { supplierId: supplier.id, receiveNow: true, lines: [{ itemId: valve.id, qty: 4 }] });
    assert.deepStrictEqual([noPrice.status, noPrice.body.field], [400, 'unitCost']);
    assert.strictEqual((await baas.get('/app/api/purchase-orders?status=')).body.items.length, 0);
    const ok = await baas.post('/app/api/purchase-orders', { supplierId: supplier.id, receiveNow: true, rememberSkus: true, supplierReference: 'OB-77',
      lines: [{ itemId: valve.id, qty: 4, unitCost: 9, supplierSku: 'X-1' }, { itemId: pipe.id, qty: 50, unitCost: 1.4, supplierSku: 'TT-PIJP' }] });
    assert.strictEqual(ok.status, 201, JSON.stringify(ok.body));
    assert.strictEqual(ok.body.status, 'ontvangen');
    assert.strictEqual(ok.body.supplierReference, 'OB-77');
    assert.strictEqual((await baas.get(`/app/api/stock/items/${valve.id}`)).body.onHand, 4);
    const links = await baas.get(`/app/api/stock/items/${valve.id}/suppliers`);
    assert.strictEqual(links.body.items[0].supplierSku, 'X-1');
    assert.strictEqual(links.body.items[0].preferred, true);
    // Hetzelfde documentnummer van dezelfde leverancier boekt niet nog eens in, tenzij dat bevestigd is (TE-09).
    const repeat = { supplierId: supplier.id, receiveNow: true, supplierReference: 'ob-77', lines: [{ itemId: valve.id, qty: 1, unitCost: 9 }] };
    const duplicate = await baas.post('/app/api/purchase-orders', repeat);
    assert.deepStrictEqual([duplicate.status, duplicate.body.error], [409, 'duplicate_document']);
    assert.strictEqual((await baas.get(`/app/api/stock/items/${valve.id}`)).body.onHand, 4, 'niets bijgeboekt');
    assert.strictEqual((await baas.post('/app/api/purchase-orders', { ...repeat, allowDuplicate: true })).status, 201);
    assert.strictEqual((await baas.get(`/app/api/stock/items/${valve.id}`)).body.onHand, 5);
    // Een herhaling met dezelfde Idempotency-Key geeft het eerste antwoord terug en boekt niet opnieuw.
    const keyed = { supplierId: supplier.id, receiveNow: true, lines: [{ itemId: valve.id, qty: 2, unitCost: 9 }] };
    const first = await baas.post('/app/api/purchase-orders', keyed, { 'Idempotency-Key': 'inboeken-1' });
    const second = await baas.post('/app/api/purchase-orders', keyed, { 'Idempotency-Key': 'inboeken-1' });
    assert.deepStrictEqual([first.status, second.body.number], [201, first.body.number]);
    assert.strictEqual((await baas.get(`/app/api/stock/items/${valve.id}`)).body.onHand, 7);
    // Een bestaande koppeling met nummer blijft ongemoeid; een leeg nummer wordt wel gevuld.
    const again = await baas.post('/app/api/purchase-orders', { supplierId: supplier.id, rememberSkus: true, lines: [{ itemId: valve.id, qty: 1, supplierSku: 'ANDERS' }] });
    assert.strictEqual(again.status, 201);
    assert.strictEqual((await baas.get(`/app/api/stock/items/${valve.id}/suppliers`)).body.items[0].supplierSku, 'X-1');
  } finally { server.close(); }
});
