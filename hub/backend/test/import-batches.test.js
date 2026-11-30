// TE-06: een grote import verwerkt in porties, geeft de eventloop tussendoor vrij en werkt de open werkorders één keer bij.

const test = require('node:test');
const assert = require('node:assert');
const { applyItemImport } = require('../src/artikelen/item-import');
const { BATCH_SIZE } = require('../src/platform/excel-import');

test('artikelimport: één resync voor alle nieuwe codes en andere verzoeken komen tussendoor aan de beurt', async () => {
  const created = [];
  const resyncs = [];
  /**
   * Nagebootste voorraadopslag die alleen bijhoudt wat de import aanroept.
   * @returns {object} create, update en resyncOpen.
   */
  const fakeStock = () => ({
    /** Legt het aangemaakte artikel en de opties vast. */
    create: (tenantId, user, raw, options) => { created.push({ code: raw.code, options }); return { code: raw.code }; },
    /** Wijzigt niets. */
    update: () => ({}),
    /** Legt de codes van de resync vast. */
    resyncOpen: (tenantId, codes) => { resyncs.push(codes); },
  });
  const stock = fakeStock();
  const total = BATCH_SIZE * 3 + 5;
  const results = Array.from({ length: total }, (_, index) => ({ line: index + 2, code: `ART-${index}`, status: 'nieuw', changes: [], plan: { existing: null, raw: { code: `ART-${index}`, name: 'Artikel' } } }));
  let otherRequests = 0;
  const interleaved = setInterval(() => { otherRequests += 1; }, 0);
  const done = await applyItemImport({ stock, tenantId: 't', user: {}, results });
  clearInterval(interleaved);
  assert.strictEqual(done.created, total);
  assert.ok(created.every((entry) => entry.options && entry.options.resync === false), 'create resynct niet per artikel');
  assert.strictEqual(resyncs.length, 1, 'één resync aan het eind');
  assert.strictEqual(resyncs[0].length, total);
  assert.ok(otherRequests > 0, 'de eventloop kwam tussendoor vrij');
});
