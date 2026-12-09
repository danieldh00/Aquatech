// Maatnotatie van subartikelen: een × tussen de maten (diameter × wanddikte, diameter × draadmaat, draad × draad), geen losse "x x" in
// de naam van de artikelgroep, en het herstel van bestaande namen en waarden door de migratie.
const test = require('node:test');
const assert = require('node:assert');
const { randomUUID } = require('node:crypto');
const { splitName, formatMeasure } = require('../src/artikelen/group-suggestions');
const { PG_BASE_VERSION, PG_MIGRATIONS } = require('../src/database/pgschema');
const { openDb } = require('../src/database/db');
const { createStore } = require('../src/platform/store');

test('een losse x tussen maten hoort bij de maat, niet bij de naam', () => {
  const split = splitName('Unidelta PE verloop t-stuk 50 x 25 x 50 mm tyleen koppeling');
  assert.strictEqual(split.base, 'Unidelta PE verloop t-stuk tyleen koppeling');
  assert.strictEqual(split.value, '50 × 25 × 50 mm');
  assert.strictEqual(splitName('PE verloop 50x25x50 tyleen').value, '50 × 25 × 50');
  assert.strictEqual(splitName('Nippel 20 x 1/2" draad').value, '20 × 1/2"');
  assert.strictEqual(splitName('Kraan x tyleen 20 mm').base, 'Kraan x tyleen', 'een x zonder maten ernaast blijft staan');
  assert.strictEqual(formatMeasure('63×32'), '63 × 32');
});

test('migratie: "50 25 50 mm" wordt "50 × 25 × 50 mm" en "x x" verdwijnt uit de naam; de code blijft', async () => {
  const db = openDb();
  const tenantId = createStore(db).ensureTenant().id;
  const groupId = randomUUID();
  const subId = randomUUID();
  const plainId = randomUUID();
  const insert = db.prepare(`INSERT INTO stock_items (id, tenant_id, code, name, unit, location, min_qty, on_hand, notes, archived, created_at, updated_at, is_group, attributes, group_id, sub_values)
    VALUES (?, ?, ?, ?, 'st', '', 0, 0, '', 0, ?, ?, ?, ?, ?, ?)`);
  const now = new Date().toISOString();
  insert.run(groupId, tenantId, 'UD.TST', 'Unidelta PE verloop t-stuk x x tyleen koppeling', now, now, 1, JSON.stringify([{ name: 'Maat', values: ['50 25 50 mm', '16', '1 1/2"'] }]), null, '');
  insert.run(subId, tenantId, 'UD.TST.50', 'Unidelta PE verloop t-stuk x x tyleen koppeling 50 25 50 mm', now, now, 0, '', groupId, JSON.stringify({ Maat: '50 25 50 mm' }));
  insert.run(plainId, tenantId, 'KLEP-1', 'Klep 24 V', now, now, 0, '', null, '');
  const sql = PG_MIGRATIONS.find((migration) => migration.includes('fixed_values'));
  assert.match(sql, /50 × 25|× /);
  for (let run = 0; run < 2; run++) {
    db.exec(sql);
    const group = db.prepare('SELECT code, name, attributes FROM stock_items WHERE id = ?').get(groupId);
    const sub = db.prepare('SELECT code, name, sub_values FROM stock_items WHERE id = ?').get(subId);
    assert.strictEqual(group.name, 'Unidelta PE verloop t-stuk tyleen koppeling');
    assert.deepStrictEqual(JSON.parse(group.attributes)[0].values, ['50 × 25 × 50 mm', '16', '1 1/2"']);
    assert.strictEqual(sub.name, 'Unidelta PE verloop t-stuk tyleen koppeling 50 × 25 × 50 mm');
    assert.deepStrictEqual(JSON.parse(sub.sub_values), { Maat: '50 × 25 × 50 mm' });
    assert.strictEqual(sub.code, 'UD.TST.50', 'een uitgegeven code verandert nooit');
    assert.strictEqual(db.prepare('SELECT name FROM stock_items WHERE id = ?').get(plainId).name, 'Klep 24 V');
  }
  assert.ok(PG_BASE_VERSION > 0);
});
