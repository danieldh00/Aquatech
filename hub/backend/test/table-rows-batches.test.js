// Tabellen met grote versleutelde bestanden in een kolom lezen de back-up in kleine porties (TE-02).
const test = require('node:test');
const assert = require('node:assert');
const { openDb } = require('../src/database/db');
const { describe, BATCH_OF } = require('../src/database/table-rows');

const BIG_COLUMNS = ['image', 'thumb', 'data'];
// Tabellen waarvan de kolom `data` gewoon JSON is en geen bestand.
const SMALL_DATA = new Set(['plans', 'history', 'quotes', 'work_orders', 'invoices', 'web_orders', 'news', 'service_requests', 'news_seen', 'settings']);

test('een tabel met een grote beeld- of bestandskolom staat in BATCH_OF', () => {
  const tables = describe(openDb());
  const missing = Object.entries(tables)
    .filter(([name, table]) => table.columns.some((column) => BIG_COLUMNS.includes(column)))
    .map(([name]) => name)
    .filter((name) => !BATCH_OF[name] && !SMALL_DATA.has(name) && /photo|image|slip|document|file|attachment|blob/.test(name));
  assert.deepStrictEqual(missing, []);
  for (const name of ['item_documents', 'web_order_slips', 'service_request_photos', 'item_images', 'shop_images', 'work_order_photos']) assert.ok(BATCH_OF[name] && BATCH_OF[name] <= 25, name);
});
