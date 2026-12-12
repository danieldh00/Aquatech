// FU-22: alles wat bij het echt verwijderen van een artikel wordt gewist, komt bij het terugzetten weer mee
// (behalve de bewust vergeten tabellen), zodat de twee lijsten niet uit elkaar lopen.

const test = require('node:test');
const assert = require('node:assert');
const fs = require('node:fs');
const path = require('node:path');
const { ENTITIES } = require('../src/platform/backup-restore');

/** Tabellen die bij het verwijderen wel worden gewist, maar bewust niet terugkomen (afgeleide of tijdelijke gegevens). */
const NOT_RESTORED = new Set(['stock_reservations', 'purchase_proposal_dismissals', 'item_text_drafts', 'supplier_price_changes', 'supplier_discount_rules']);

test('het register van terug te zetten onderdelen van een artikel dekt wat stock.removeRow wist', () => {
  const source = fs.readFileSync(path.join(__dirname, '..', 'src', 'artikelen', 'stock.js'), 'utf8');
  const body = source.slice(source.indexOf('function removeRow('));
  const end = body.indexOf("DELETE FROM stock_items WHERE");
  const deleted = [...body.slice(0, end).matchAll(/DELETE FROM (\w+) WHERE tenant_id = \? AND item_id = \?/g)].map((match) => match[1]);
  assert.ok(deleted.includes('item_aliases') && deleted.includes('item_documents'), 'de regex vindt de deletes');
  const restored = new Set(ENTITIES.stock_item.children.map((child) => child.table));
  for (const table of deleted) {
    if (NOT_RESTORED.has(table)) continue;
    assert.ok(restored.has(table), `${table} wordt bij verwijderen gewist maar niet teruggezet`);
  }
});
