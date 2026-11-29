// Een omgezet artikel (Bestaande omzetten) houdt zijn oude code in werkorders en offertes: reserveren, afboeken, prijzen en facturen
// vinden het artikel via het oude nummer (audit 1.47.8 FU-01).
const test = require('node:test');
const assert = require('node:assert');
const crypto = require('node:crypto');
const { openDb } = require('../src/database/db');
const { createStore } = require('../src/platform/store');
const { createStockStore } = require('../src/artikelen/stock');
const { createCodeConversion } = require('../src/artikelen/code-conversion');
const InvoiceCore = require('../../frontend/facturen/invoice-core');

/**
 * Een omgeving met artikel OUD-1 (voorraad 10), een soort en een open werkorder met 3 stuks OUD-1.
 * @returns {object} db, stock, tenantId, itemId, workOrderId, subGroupId.
 */
function scene() {
  const db = openDb();
  const tenantId = createStore(db).ensureTenant().id;
  const owner = createStore(db).createCustomer(tenantId, { displayName: 'Eigenaar' }).user;
  const stock = createStockStore(db);
  const item = stock.create(tenantId, { id: null, display_name: 'Test' }, { code: 'OUD-1', name: 'Koppeling 20 mm', salePrice: 5, vatRate: 21 }).item;
  stock.move(tenantId, { id: null, display_name: 'Test' }, { code: 'OUD-1', qty: 10, kind: 'ontvangst' });
  const now = '2026-11-29T10:00:00Z';
  const workOrderId = crypto.randomUUID();
  const data = JSON.stringify({ materials: [{ code: 'OUD-1', qty: 3, description: 'Koppeling' }] });
  db.prepare("INSERT INTO work_orders (id, tenant_id, owner_id, number, status, data, created_at, updated_at) VALUES (?, ?, ?, 'W-1', 'open', ?, ?, ?)").run(workOrderId, tenantId, owner.id, data, now, now);
  stock.syncWorkOrder(tenantId, workOrderId);
  const subGroupId = crypto.randomUUID();
  db.prepare("INSERT INTO sub_groups (id, tenant_id, code, name, created_at) VALUES (?, ?, 'KBI', 'Koppeling', ?)").run(subGroupId, tenantId, now);
  return { db, stock, tenantId, itemId: item.id, workOrderId, subGroupId };
}

/**
 * Zet OUD-1 om naar KBI.20 via de echte omzetting.
 * @param {object} world De opzet.
 * @returns {object} De uitkomst van apply.
 */
function convertItem(world) {
  const conversion = createCodeConversion(world.db, { resync: (tenantId) => world.stock.resyncOpen(tenantId) });
  return conversion.apply(world.tenantId, [{ id: world.itemId, subGroupId: world.subGroupId, diameter: '20' }]);
}

test('na het omzetten houdt een open werkorder met de oude code zijn reservering, ook na een wijziging', () => {
  const world = scene();
  const out = convertItem(world);
  assert.strictEqual(out.converted, 1, JSON.stringify(out));
  const newCode = out.results[0].code;
  /**
   * De reserveringen van de werkorder.
   * @returns {object[]} De rijen.
   */
  const reserved = () => world.db.prepare('SELECT qty FROM stock_reservations WHERE tenant_id = ? AND work_order_id = ?').all(world.tenantId, world.workOrderId);
  assert.deepStrictEqual(reserved().map((row) => Number(row.qty)), [3], 'reservering blijft na het omzetten');
  world.stock.syncWorkOrder(world.tenantId, world.workOrderId);
  assert.deepStrictEqual(reserved().map((row) => Number(row.qty)), [3], 'en na een wijziging van de werkorder');
  const panel = world.stock.forWorkOrder(world.tenantId, world.workOrderId);
  assert.strictEqual(panel.lines.find((line) => line.code === newCode).needed, 3);
});

test('na het omzetten boekt Gereed af en kan handmatig met het oude nummer worden afgeboekt', () => {
  const world = scene();
  convertItem(world);
  const workOrder = world.db.prepare('SELECT id, number, status, data, deleted_at FROM work_orders WHERE id = ?').get(world.workOrderId);
  assert.strictEqual(world.stock.complete(world.tenantId, workOrder, { id: null, display_name: 'Test' }).booked, 1);
  const issued = world.stock.issue(world.tenantId, { id: null, display_name: 'Test' }, world.workOrderId, [{ code: 'OUD-1', qty: 1 }]);
  assert.ok(!issued.error, JSON.stringify(issued));
});

test('verkoopgegevens zijn onder de oude én de nieuwe code te vinden, en de factuur telt offerteregel en verbruik niet dubbel', () => {
  const world = scene();
  const newCode = convertItem(world).results[0].code;
  const articles = world.stock.saleInfo(world.tenantId, ['OUD-1']);
  assert.strictEqual(articles['OUD-1'].salePrice, 5);
  assert.strictEqual(articles['OUD-1'].code, newCode);
  assert.ok(world.stock.saleInfo(world.tenantId)['OUD-1'], 'ook zonder lijst met codes');
  const quote = { data: { lines: [{ code: 'OUD-1', description: 'Koppeling', qty: 3, unit: 'st', price: 5, vat: 21, section: 'materiaal' }] } };
  const built = InvoiceCore.fromWorkOrder({ data: {} }, { quote, logged: { materials: [{ code: newCode, qty: 3, description: 'Koppeling', unit: 'st' }], hours: [] }, articles: world.stock.saleInfo(world.tenantId), settings: {} });
  assert.strictEqual(built.data.lines.filter((line) => /Meerwerk/.test(line.description)).length, 0, 'geen meerwerkregel naast de offerteregel');
});
