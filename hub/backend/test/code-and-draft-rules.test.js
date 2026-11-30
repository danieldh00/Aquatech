// De server dwingt de sprekende artikelcode af bij een gekozen soort (audit FU-21) en artikelen uit de Excel-import komen als concept binnen (FU-20).
const test = require('node:test');
const assert = require('node:assert');
const crypto = require('node:crypto');
const { openDb } = require('../src/database/db');
const { createStore } = require('../src/platform/store');
const { createStockStore } = require('../src/artikelen/stock');
const { applyItemImport } = require('../src/artikelen/item-import');

const USER = { id: null, display_name: 'Test' };

/**
 * Een omgeving met het merk UD, de soort KBI onder dat merk en de soort ZON zonder merk.
 * @returns {{ stock: object, tenantId: string, branded: string, plain: string }} Opslag, omgeving en de twee soort-id's.
 */
function scene() {
  const db = openDb();
  const tenantId = createStore(db).ensureTenant().id;
  const stock = createStockStore(db);
  const now = '2026-11-30T10:00:00Z';
  const brandId = crypto.randomUUID();
  db.prepare("INSERT INTO main_groups (id, tenant_id, code, name, created_at) VALUES (?, ?, 'UD', 'Merk', ?)").run(brandId, tenantId, now);
  const branded = crypto.randomUUID();
  db.prepare("INSERT INTO sub_groups (id, tenant_id, main_group_id, code, name, created_at) VALUES (?, ?, ?, 'KBI', 'Koppeling', ?)").run(branded, tenantId, brandId, now);
  const plain = crypto.randomUUID();
  db.prepare("INSERT INTO sub_groups (id, tenant_id, code, name, created_at) VALUES (?, ?, 'ZON', 'Zonder merk', ?)").run(plain, tenantId, now);
  return { stock, tenantId, branded, plain };
}

test('een code bij een gekozen soort moet met merk en soort beginnen (nieuw en bij het kiezen van een soort)', () => {
  const { stock, tenantId, branded, plain } = scene();
  const wrong = stock.create(tenantId, USER, { code: 'IETS-1', name: 'Eigen code', subGroupId: branded });
  assert.strictEqual(wrong.status, 409);
  assert.strictEqual(wrong.field, 'code');
  assert.strictEqual(stock.create(tenantId, USER, { code: 'KBI.20.12', name: 'Merk ontbreekt', subGroupId: branded }).status, 409);
  assert.ok(stock.create(tenantId, USER, { code: 'UD.KBI.20.12', name: 'Goed', subGroupId: branded }).item);
  assert.ok(stock.create(tenantId, USER, { code: 'ZON.20', name: 'Zonder merk', subGroupId: plain }).item);
  assert.ok(stock.create(tenantId, USER, { code: 'UD.KBI-2', name: 'Tweede groep', subGroupId: branded }).item);
  const loose = stock.create(tenantId, USER, { code: 'OUD-9', name: 'Los artikel' }).item;
  const refused = stock.update(tenantId, loose.id, { subGroupId: branded });
  assert.strictEqual(refused.status, 409);
  assert.strictEqual(stock.get(tenantId, loose.id).subGroupId || null, null);
});

test('artikelen uit de Excel-import zijn concept (niet voor de webshop), tenzij de invoer anders zegt', async () => {
  const { stock, tenantId } = scene();
  const results = [{ status: 'nieuw', line: 2, code: 'IMP-1', plan: { existing: null, raw: { code: 'IMP-1', name: 'Import', salePrice: 5 } }, changes: [] }];
  const done = await applyItemImport({ stock, tenantId, user: USER, results });
  assert.strictEqual(done.created, 1);
  assert.strictEqual(stock.get(tenantId, stock.findCode(tenantId, 'IMP-1').id).shopSync, false);
});
