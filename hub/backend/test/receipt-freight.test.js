// Ontvangstbon met vracht (TAK-0020): een ontvangst zonder inkooporder wordt een bon met de vracht van de zending, verdeeld over de ontvangen lagen
// (bron handmatig), later vervangen door een vrachtfactuur; de lijst filtert op leverancier en datum; rechten en scheiding tussen organisaties.
const test = require('node:test');
const { after } = test;
const assert = require('node:assert');
const { createApp } = require('../src/server');
const { openDb } = require('../src/database/db');
const { createStore } = require('../src/platform/store');
const { createLogin, listen } = require('./helpers/http-client');

const PW = 'Tuin-Plan-2026!';
const SECRET = 'v'.repeat(64);
const servers = [];
after(() => { for (const server of servers) server.close(); });

/**
 * Maakt een app met een beheerder, een medewerker, een klant en een vreemde organisatie.
 * @returns {Promise<object>} De ingelogde gebruikers.
 */
async function setup() {
  const db = openDb();
  const store = createStore(db);
  const main = store.ensureTenant().id;
  await store.createAccount(main, { username: 'baas', displayName: 'Baas', role: 'beheerder', password: PW }, { platformAdmin: true });
  await store.createAccount(main, { username: 'kees', displayName: 'Kees', role: 'installateur', password: PW });
  await store.createAccount(main, { username: 'klant', displayName: 'Klant', role: 'klant', password: PW });
  const other = store.createTenant({ slug: 'ander', name: 'Ander BV' }).tenant;
  await store.createAccount(other.id, { username: 'vreemd', displayName: 'Vreemd', role: 'beheerder', password: PW, mustChangePassword: false });
  const { server, base } = await listen(createApp({ env: { MULTITENANCY: '1' }, secret: SECRET, db }));
  servers.push(server);
  const as = createLogin(base, { password: PW });
  return { db, admin: await as('baas'), staff: await as('kees'), klant: await as('klant'), vreemd: await as('vreemd', 'ander') };
}

test('ontvangstbon: vracht op de bon wordt verdeeld, een vrachtfactuur vervangt hem, lijst filtert, rechten en tenant', async () => {
  const { admin, staff, klant, vreemd } = await setup();
  const supplier = (await admin.post('/app/api/suppliers', { name: 'Leverancier A' })).body;
  const other = (await admin.post('/app/api/suppliers', { name: 'Leverancier B' })).body;
  const first = (await admin.post('/app/api/stock/items', { code: 'KOP-1', name: 'Koppeling', onHand: 0, costPrice: 2 })).body;
  const second = (await admin.post('/app/api/stock/items', { code: 'KOP-2', name: 'Knie', onHand: 0, costPrice: 3 })).body;
  const firstId = (first.item || first).id;
  const secondId = (second.item || second).id;
  const lines = [{ itemId: firstId, qty: 100, unitCost: 2 }, { itemId: secondId, qty: 100, unitCost: 3 }];
  assert.strictEqual((await klant.post('/app/api/purchase-orders', { supplierId: supplier.id, receiveNow: true, lines })).status, 403);
  const bad = await staff.post('/app/api/purchase-orders', { supplierId: supplier.id, receiveNow: true, lines, freight: { amount: -5 } });
  assert.strictEqual(bad.status, 400);
  const made = await staff.post('/app/api/purchase-orders', { supplierId: supplier.id, supplierReference: 'PB-1', receiveNow: true, lines, freight: { amount: 50, note: 'Pakbon-vracht' } });
  assert.strictEqual(made.status, 201, JSON.stringify(made.body));
  assert.strictEqual(made.body.origin, 'ontvangst');
  assert.deepStrictEqual([made.body.freight.amount, made.body.freight.declared, made.body.freight.source], [50, 50, 'handmatig']);
  // De vracht zit in de kostprijs: 500 inkoopwaarde, 50 vracht, dus 10% over de regels (standaard 3% weegt niet bij een verdeling naar inkoopwaarde).
  const layers = (await staff.get('/app/api/stock/freight/layers')).body.items;
  const total = layers.reduce((sum, layer) => sum + layer.freightUnitCost * layer.qty, 0);
  assert.ok(Math.abs(total - 50) < 0.02, `vracht ${total}`);
  // Zonder vracht blijft de schatting (geen bedrag op de bon).
  const plain = await staff.post('/app/api/purchase-orders', { supplierId: other.id, supplierReference: 'PB-2', receiveNow: true, lines: [{ itemId: firstId, qty: 10, unitCost: 2 }] });
  assert.strictEqual(plain.body.freight.declared, null);
  // Een vrachtfactuur op de bon vervangt het bedrag van de bon.
  assert.strictEqual((await klant.post(`/app/api/purchase-orders/${made.body.id}/freight-invoices`, { amount: 80, invoiceNumber: 'V-1' })).status, 403);
  assert.strictEqual((await vreemd.post(`/app/api/purchase-orders/${made.body.id}/freight-invoices`, { amount: 80, invoiceNumber: 'V-1' })).status, 404);
  const invoice = await staff.post(`/app/api/purchase-orders/${made.body.id}/freight-invoices`, { amount: 80, invoiceNumber: 'V-1', carrier: 'DSV', invoiceDate: '2026-12-01' });
  assert.strictEqual(invoice.status, 201, JSON.stringify(invoice.body));
  assert.deepStrictEqual([invoice.body.order.freight.amount, invoice.body.order.freight.source, invoice.body.order.freight.invoices], [80, 'factuur', ['V-1']]);
  const second2 = await staff.post(`/app/api/purchase-orders/${made.body.id}/freight-invoices`, { amount: 20, invoiceNumber: 'V-2', carrier: 'DSV' });
  assert.strictEqual(second2.body.order.freight.amount, 100);
  // Lijst: alleen bonnen, per leverancier en per datum.
  const bons = (await staff.get('/app/api/purchase-orders?origin=ontvangst')).body.items;
  assert.strictEqual(bons.length, 2);
  assert.strictEqual((await staff.get(`/app/api/purchase-orders?origin=ontvangst&supplierId=${supplier.id}`)).body.items.length, 1);
  assert.strictEqual((await staff.get('/app/api/purchase-orders?origin=ontvangst&from=2999-01-01')).body.items.length, 0);
  assert.strictEqual((await staff.get('/app/api/purchase-orders?origin=ontvangst&to=2999-01-01')).body.items.length, 2);
  assert.strictEqual((await vreemd.get('/app/api/purchase-orders?origin=ontvangst')).body.items.length, 0);
  // Een bestelde order zonder ontvangst heeft geen vracht om te verdelen.
  const ordered = (await staff.post('/app/api/purchase-orders', { supplierId: supplier.id, lines: [{ itemId: firstId, qty: 5, unitCost: 2 }] })).body;
  assert.strictEqual((await staff.post(`/app/api/purchase-orders/${ordered.id}/freight-invoices`, { amount: 10, invoiceNumber: 'V-9' })).status, 409);
});
