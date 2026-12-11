// Document bij een ontvangstbon (TAK-0021): inlezen met koppeling op code, EAN of oud nummer (een omschrijving is alleen een voorstel), vracht uit het
// document, het document bewaren bij de bon, een latere factuur vergelijken en na bevestigen de prijzen bijwerken, en een vrachtfactuur inlezen.
const test = require('node:test');
const { after } = test;
const assert = require('node:assert');
const { PDFDocument } = require('pdf-lib');
const { createApp } = require('../src/server');
const { openDb } = require('../src/database/db');
const { createStore } = require('../src/platform/store');
const { matchLines } = require('../src/artikelen/order-matching');
const { validate, validateFreight } = require('../src/artikelen/order-reader');
const { createLogin, listen } = require('./helpers/http-client');

const PW = 'Tuin-Plan-2026!';
const SECRET = 'w'.repeat(64);
const FILE = `data:application/pdf;base64,${Buffer.from('%PDF-1.4 test').toString('base64')}`;
const servers = [];
after(() => { for (const server of servers) server.close(); });

/**
 * Maakt een echte PDF voor het bewaren bij een bon.
 * @param {string} title Tekst op de pagina (verschillende titels geven verschillende bestanden).
 * @returns {Promise<Buffer>} De PDF.
 */
async function makePdf(title) {
  const doc = await PDFDocument.create();
  doc.addPage([595, 842]).drawText(title, { x: 50, y: 700, size: 12 });
  return Buffer.from(await doc.save());
}

/**
 * Maakt een app met een nep-lezer die het ingestelde document of de ingestelde vrachtfactuur teruggeeft.
 * @returns {Promise<object>} base, de documenten die de lezer geeft (`next`) en de ingelogde gebruikers.
 */
async function setup() {
  const db = openDb();
  const store = createStore(db);
  const main = store.ensureTenant().id;
  await store.createAccount(main, { username: 'baas', displayName: 'Baas', role: 'beheerder', password: PW }, { platformAdmin: true });
  await store.createAccount(main, { username: 'klant', displayName: 'Klant', role: 'klant', password: PW });
  const other = store.createTenant({ slug: 'ander', name: 'Ander BV' }).tenant;
  await store.createAccount(other.id, { username: 'vreemd', displayName: 'Vreemd', role: 'beheerder', password: PW, mustChangePassword: false });
  const next = { document: null, freight: null };
  /**
   * Nep-lezer: geeft het ingestelde document of de ingestelde vrachtfactuur.
   * @returns {object} De lezer.
   */
  const createOrderReader = () => ({
    available: true, model: 'test-model',
    /**
     * Leest "het document".
     * @param {{ kind?: string }} input Het soort document.
     * @returns {Promise<object>} Het gelezen document met verbruik.
     */
    async read({ kind }) {
      const parsed = kind === 'freight' ? validateFreight(next.freight) : validate(next.document);
      return { ...parsed, model: 'test-model', usage: { input_tokens: 10, output_tokens: 5 } };
    },
  });
  const { server, base } = await listen(createApp({ env: { MULTITENANCY: '1' }, secret: SECRET, db, anthropicApiKey: 'sk-ant-test-test-test-test', createOrderReader }));
  servers.push(server);
  const as = createLogin(base, { password: PW });
  return { base, next, admin: await as('baas'), klant: await as('klant'), vreemd: await as('vreemd', 'ander') };
}

/**
 * Uploadt een PDF zoals de browser: de bytes als body met type application/pdf.
 * @param {string} base Adres van de server.
 * @param {object} client De ingelogde client (cookies).
 * @param {string} orderId De order.
 * @param {Buffer} body De bytes.
 * @returns {Promise<{ status: number, body: object }>} Het antwoord.
 */
async function upload(base, client, orderId, body) {
  const cookie = [...client.jar].map(([key, value]) => `${key}=${value}`).join('; ');
  const response = await fetch(`${base}/app/api/purchase-orders/${orderId}/documents`, { method: 'POST', headers: { 'content-type': 'application/pdf', 'x-bestandsnaam': encodeURIComponent('Orderbevestiging.pdf'), 'x-documentsoort': 'orderbevestiging', cookie }, body });
  const text = await response.text();
  return { status: response.status, body: text ? JSON.parse(text) : null };
}

test('koppelen: code, EAN en oud nummer zijn zeker, een omschrijving nooit', () => {
  const items = [{ id: 'p', code: 'PIJP', name: 'Pijp 25 mm', ean: '8712345678906' }, { id: 'k', code: 'KLEP', name: 'Klep 3/4 inch', ean: null }, { id: 'v', code: 'VENT', name: 'Ventiel', ean: null }];
  const aliases = new Map([['v', ['FJ1A-400']]]);
  const result = matchLines([
    { supplierSku: '', ean: '8712345678906', description: 'Iets anders' },
    { supplierSku: 'fj1a 400', ean: '', description: 'Pedrollo' },
    { supplierSku: '', ean: '', description: 'Klep 3/4 inch' },
    { supplierSku: 'KLEP', ean: '', description: 'x' },
  ], items, new Map(), aliases);
  assert.deepStrictEqual(result.map((entry) => [entry.itemId, entry.matchedBy, entry.sure]), [['p', 'ean', true], ['v', 'oud nummer', true], ['k', 'omschrijving', false], ['k', 'code', true]]);
  // Hoort een EAN bij twee artikelen, dan is hij niet eenduidig.
  const twice = matchLines([{ supplierSku: '', ean: '111111111111', description: '' }], [{ id: 'a', code: 'A', name: 'A', ean: '111111111111' }, { id: 'b', code: 'B', name: 'B', ean: '111111111111' }], new Map());
  assert.strictEqual(twice[0].itemId, null);
});

test('document inlezen, bewaren bij de bon, factuur vergelijken en prijzen bijwerken, vrachtfactuur lezen', async () => {
  const { base, next, admin, klant, vreemd } = await setup();
  const supplier = (await admin.post('/app/api/suppliers', { name: 'Pedrollo' })).body;
  const pump = (await admin.post('/app/api/stock/items', { code: 'POMP', name: 'Futurejet', ean: '8712345678906', onHand: 0, costPrice: 100 })).body;
  const valve = (await admin.post('/app/api/stock/items', { code: 'KLEP', name: 'Klep 3/4 inch', onHand: 0, costPrice: 10 })).body;
  next.document = {
    supplierName: 'Pedrollo', documentNumber: '2026-4411', documentDate: '2026-12-01', documentType: 'orderbevestiging', freightAmount: 85,
    lines: [
      { supplierSku: 'FJ1A-400', ean: '8712345678906', description: 'Futurejet 1A', qty: 4, unit: 'st', unitPrice: 119.9 },
      { supplierSku: '', ean: '', description: 'Klep 3/4 inch', qty: 10, unit: 'st', unitPrice: 9 },
      { supplierSku: 'KLEP', ean: '', description: 'Klep', qty: 2, unit: 'st', unitPrice: 9 },
    ],
  };
  assert.strictEqual((await klant.post('/app/api/purchase-orders/read', { file: FILE })).status, 403);
  const read = await admin.post('/app/api/purchase-orders/read', { file: FILE });
  assert.strictEqual(read.status, 200, JSON.stringify(read.body));
  assert.strictEqual(read.body.freightAmount, 85);
  assert.deepStrictEqual(read.body.lines.map((line) => [line.match.matchedBy, line.match.sure]), [['ean', true], ['omschrijving', false], ['code', true]]);
  next.freight = { carrier: 'DSV', invoiceNumber: 'V-77', invoiceDate: '2026-12-03', amount: 91.5 };
  const freight = await admin.post('/app/api/purchase-orders/read', { file: FILE, kind: 'freight' });
  assert.deepStrictEqual([freight.status, freight.body.amount, freight.body.carrier], [200, 91.5, 'DSV']);
  // Na controle boeken als bon met de vracht uit het document.
  const made = await admin.post('/app/api/purchase-orders', { supplierId: supplier.id, supplierReference: '2026-4411', receiveNow: true,
    lines: [{ itemId: pump.id, qty: 4, unitCost: 119.9 }, { itemId: valve.id, qty: 10, unitCost: 9 }], freight: { amount: 85 } });
  assert.strictEqual(made.status, 201, JSON.stringify(made.body));
  assert.strictEqual(made.body.freight.amount, 85);
  // Het document hoort bij de bon: uploaden, lijst, openen, dubbel, geen PDF, rechten en andere organisatie.
  const pdf = await makePdf('Orderbevestiging 2026-4411');
  const stored = await upload(base, admin, made.body.id, pdf);
  assert.strictEqual(stored.status, 201, JSON.stringify(stored.body));
  assert.strictEqual(stored.body.kind, 'orderbevestiging');
  assert.strictEqual((await upload(base, admin, made.body.id, pdf)).status, 409);
  assert.strictEqual((await upload(base, admin, made.body.id, Buffer.from('geen pdf'))).status, 400);
  assert.strictEqual((await upload(base, klant, made.body.id, await makePdf('x'))).status, 403);
  assert.strictEqual((await upload(base, vreemd, made.body.id, await makePdf('y'))).status, 404);
  const listed = (await admin.get(`/app/api/purchase-orders/${made.body.id}/documents`)).body.documents;
  assert.deepStrictEqual(listed.map((entry) => entry.name), ['Orderbevestiging.pdf']);
  const opened = await admin.get(`/app/api/purchase-orders/${made.body.id}/documents/${listed[0].id}`);
  assert.deepStrictEqual([opened.status, opened.raw.subarray(0, 5).toString()], [200, '%PDF-']);
  assert.strictEqual((await vreemd.get(`/app/api/purchase-orders/${made.body.id}/documents/${listed[0].id}`)).status, 404);
  assert.strictEqual((await klant.get(`/app/api/purchase-orders/${made.body.id}/documents`)).status, 403);
  // De echte factuur komt later: een lagere prijs voor de pomp, een andere voor de klep, 2 stuks meer; vracht afwijkend.
  next.document = {
    supplierName: 'Pedrollo', documentNumber: 'F-9001', documentDate: '2026-12-10', documentType: 'factuur', freightAmount: 90,
    lines: [
      { supplierSku: '', ean: '8712345678906', description: 'Futurejet', qty: 4, unit: 'st', unitPrice: 115 },
      { supplierSku: 'KLEP', ean: '', description: 'Klep', qty: 12, unit: 'st', unitPrice: 9 },
      { supplierSku: 'ONBEKEND', ean: '', description: 'Iets nieuws', qty: 1, unit: 'st', unitPrice: 5 },
    ],
  };
  assert.strictEqual((await klant.post(`/app/api/purchase-orders/${made.body.id}/read-invoice`, { file: FILE })).status, 403);
  assert.strictEqual((await vreemd.post(`/app/api/purchase-orders/${made.body.id}/read-invoice`, { file: FILE })).status, 404);
  const compared = await admin.post(`/app/api/purchase-orders/${made.body.id}/read-invoice`, { file: FILE });
  assert.strictEqual(compared.status, 200, JSON.stringify(compared.body));
  const rows = compared.body.rows;
  assert.deepStrictEqual(rows.map((row) => [row.code, row.priceDiff, row.qtyDiff]), [['POMP', -4.9, 0], ['KLEP', 0, 2]]);
  assert.strictEqual(compared.body.unmatched.length, 1);
  assert.deepStrictEqual([compared.body.freightAmount, compared.body.bookedFreight], [90, 85]);
  // Er is nog niets gewijzigd; pas na bevestiging.
  assert.strictEqual((await admin.get(`/app/api/stock/items/${pump.id}`)).body.layers[0].unitCost, 119.9);
  assert.strictEqual((await klant.post(`/app/api/purchase-orders/${made.body.id}/apply-invoice`, { lines: [] })).status, 403);
  assert.strictEqual((await vreemd.post(`/app/api/purchase-orders/${made.body.id}/apply-invoice`, { lines: [{ lineId: rows[0].lineId, unitCost: 115 }] })).status, 404);
  assert.strictEqual((await admin.post(`/app/api/purchase-orders/${made.body.id}/apply-invoice`, { lines: [{ lineId: rows[0].lineId, unitCost: -1 }] })).status, 400);
  const applied = await admin.post(`/app/api/purchase-orders/${made.body.id}/apply-invoice`, { documentNumber: 'F-9001', lines: [{ lineId: rows[0].lineId, unitCost: 115 }] });
  assert.strictEqual(applied.status, 200, JSON.stringify(applied.body));
  assert.strictEqual(applied.body.changed, 1);
  const after = (await admin.get(`/app/api/stock/items/${pump.id}`)).body;
  assert.strictEqual(after.layers[0].unitCost, 115);
  assert.strictEqual(after.costPrice, 115);
  assert.strictEqual(after.onHand, 4, 'het aantal verandert niet');
  assert.strictEqual((await admin.get(`/app/api/stock/items/${valve.id}`)).body.layers[0].unitCost, 9, 'niet bevestigd blijft zoals geboekt');
  // De vrachtfactuur uit het document vervangt het bedrag van de bon.
  const invoice = await admin.post(`/app/api/purchase-orders/${made.body.id}/freight-invoices`, { amount: 91.5, carrier: 'DSV', invoiceNumber: 'V-77', invoiceDate: '2026-12-03' });
  assert.strictEqual(invoice.body.order.freight.amount, 91.5);
});
