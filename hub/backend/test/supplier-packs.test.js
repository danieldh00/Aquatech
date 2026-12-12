// Leveranciersblok per artikel (TAK-0030): productnaam en notitie voor de fabrikant, inkoopverpakkingen met de goedkoopste combinatie in het
// bestelvoorstel, en de inkooporder (PDF en mail) in de taal van de leverancier.
const test = require('node:test');
const assert = require('node:assert');
const zlib = require('node:zlib');
const { createApp } = require('../src/server');
const { createPdokFake } = require('./helpers/pdok-fake');
const { openDb } = require('../src/database/db');
const { createStore } = require('../src/platform/store');
const { planPacks } = require('../src/artikelen/pack-plan');
const { orderLanguage, unitText } = require('../src/artikelen/purchase-order-text');
const { purchaseOrderPdf, purchaseOrderFileName } = require('../src/artikelen/purchase-order-pdf');
const { sanitizeOrder } = require('../src/artikelen/purchase-orders');
const { sanitizeItemSuppliers } = require('../src/artikelen/suppliers');
const { createLogin, listen } = require('./helpers/http-client');

const SECRET = 's'.repeat(64);
const PW = 'Tuin-Plan-2026!';
const ZAK = { name: 'zak', qty: 10, price: 10 };
const DOOS = { name: 'doos', qty: 40, price: 36 };

/**
 * De tekst van een PDF: alle gecomprimeerde streams uitgepakt, achter elkaar.
 * @param {Buffer} pdf De PDF.
 * @returns {string} De uitgepakte inhoud.
 */
function pdfText(pdf) {
  const raw = pdf.toString('latin1');
  const parts = [raw];
  for (const match of raw.matchAll(/stream\r?\n([\s\S]*?)\r?\nendstream/g)) {
    try { parts.push(zlib.inflateSync(Buffer.from(match[1], 'latin1')).toString('latin1')); } catch { /* geen gecomprimeerde stream */ }
  }
  return parts.join('\n');
}

/**
 * Hoofdtenant met een installateur en een testserver.
 * @returns {Promise<object>} db, server en as (inloggen).
 */
async function setup() {
  const db = openDb();
  const store = createStore(db);
  const main = store.ensureTenant().id;
  await store.createAccount(main, { username: 'baas', displayName: 'Baas', role: 'beheerder', password: PW }, { platformAdmin: true });
  await store.createAccount(main, { username: 'kees', displayName: 'Kees', role: 'installateur', password: PW });
  const { server, base } = await listen(createApp({ env: { MULTITENANCY: '1' }, addressFetch: createPdokFake().fetchImpl, secret: SECRET, db }));
  return { db, server, as: createLogin(base, { password: PW }) };
}

test('inkoopverpakkingen: de goedkoopste combinatie die het aantal dekt', () => {
  assert.deepStrictEqual(planPacks(60, [ZAK, DOOS]), [{ name: 'doos', qty: 40, count: 1 }, { name: 'zak', qty: 10, count: 2 }]);
  // 35 stuks: een doos (€ 36) is goedkoper dan vier zakken (€ 40).
  assert.deepStrictEqual(planPacks(35, [ZAK, DOOS]), [{ name: 'doos', qty: 40, count: 1 }]);
  // 8 stuks: naar boven afronden op één zak.
  assert.deepStrictEqual(planPacks(8, [ZAK, DOOS]), [{ name: 'zak', qty: 10, count: 1 }]);
  assert.deepStrictEqual(planPacks(0, [ZAK, DOOS]), []);
  assert.deepStrictEqual(planPacks(10, []), []);
});

test('inkoopverpakkingen: invoer controleren', () => {
  const ok = sanitizeItemSuppliers([{ supplierId: 's', supplierProductName: ' Pressure switch ', supplierNote: 'Regel 1\r\nRegel 2', packs: [{ name: 'zak', qty: 10, supplierSku: 'X-10', costPrice: '10' }] }]).value[0];
  assert.deepStrictEqual([ok.supplierProductName, ok.supplierNote, ok.packs[0].qty, ok.packs[0].costPrice], ['Pressure switch', 'Regel 1\nRegel 2', 10, 10]);
  assert.strictEqual(sanitizeItemSuppliers([{ supplierId: 's', packs: [{ name: '', qty: 10 }] }]).field, 'packName');
  assert.strictEqual(sanitizeItemSuppliers([{ supplierId: 's', packs: [{ name: 'zak', qty: 1 }] }]).field, 'packQty');
  assert.strictEqual(sanitizeItemSuppliers([{ supplierId: 's', packs: [{ name: 'zak', qty: 10 }, { name: 'ZAK', qty: 20 }] }]).field, 'packName');
  // Zonder de velden blijven ze buiten de schone regel (en dus staan bij het opslaan).
  assert.strictEqual('packs' in sanitizeItemSuppliers([{ supplierId: 's' }]).value[0], false);
  // Een artikel mag twee keer op de order in verschillende verpakkingen, niet twee keer in dezelfde.
  const lines = [{ itemId: 'i', qty: 40, packName: 'doos', packQty: 40 }, { itemId: 'i', qty: 20, packName: 'zak', packQty: 10 }];
  assert.strictEqual(sanitizeOrder({ supplierId: 'a', lines }).value.lines.length, 2);
  assert.strictEqual(sanitizeOrder({ supplierId: 'a', lines: [lines[0], lines[0]] }).field, 'itemId');
  assert.strictEqual(sanitizeOrder({ supplierId: 'a', lines: [{ itemId: 'i', qty: 4, packName: 'zak', packQty: 1 }] }).field, 'packQty');
});

test('inkooporder: taal volgt de leverancier, buiten Nederland Engels, eenheden vertaald', () => {
  assert.strictEqual(orderLanguage({ language: 'nl', country: 'Nederland' }), 'nl');
  assert.strictEqual(orderLanguage({ language: 'nl', country: 'China' }), 'en');
  assert.strictEqual(orderLanguage({ language: 'de', country: 'Nederland' }), 'de');
  assert.strictEqual(orderLanguage({ language: 'en', country: 'Nederland' }), 'en');
  assert.deepStrictEqual(['st.', 'doos', 'zak', 'rol', 'pallet', 'm'].map((unit) => unitText(unit, 'en')), ['pcs', 'box', 'bag', 'roll', 'pallet', 'm']);
  assert.strictEqual(unitText('st.', 'nl'), 'st.');
  assert.strictEqual(unitText('onbekend', 'en'), 'onbekend');
});

test('inkooporder: PDF in het Engels bij een buitenlandse leverancier, Nederlands bij een Nederlandse', () => {
  const order = {
    number: 'IO2026-0001', supplierName: 'Jilin', createdAt: '2026-12-01T10:00:00Z', notes: '',
    lines: [
      { code: 'APS', name: 'Drukschakelaar', unit: 'st.', supplierSku: 'APS2.1', supplierProductName: 'Automatic pressure switch 2.1', supplierNote: 'Pack per 12 pcs\nEnglish manual', qty: 60, unitCost: 0.9, packName: 'doos', packQty: 40 },
      { code: 'X', name: 'Ander', unit: 'st.', supplierSku: '', supplierProductName: '', supplierNote: '', qty: 3, unitCost: 2, packName: '', packQty: null },
    ],
  };
  const english = pdfText(purchaseOrderPdf(order, { supplier: { name: 'Jilin', language: 'nl', country: 'China' } }));
  assert.ok(english.includes('Purchase order IO2026-0001') && english.includes('Total excl. VAT') && english.includes('Automatic pressure switch 2.1'));
  assert.ok(english.includes('pcs') && english.includes('box'));
  const dutch = pdfText(purchaseOrderPdf(order, { supplier: { name: 'Tuin BV', language: 'nl', country: 'Nederland' } }));
  assert.ok(dutch.includes('Inkooporder IO2026-0001') && dutch.includes('Totaal excl. btw'));
  assert.strictEqual(purchaseOrderFileName(order, { language: 'en' }), 'Purchase order IO2026-0001.pdf');
  assert.strictEqual(purchaseOrderFileName(order), 'Inkooporder IO2026-0001.pdf');
});

test('leveranciersblok: productnaam, notitie en verpakkingen bewaren, blijven staan en het bestelvoorstel kiest 1 doos + 2 zakken', async () => {
  const { server, as } = await setup();
  try {
    const kees = await as('kees');
    const supplier = (await kees.post('/app/api/suppliers', { name: 'Jilin Yicheng', country: 'China' })).body;
    const item = (await kees.post('/app/api/stock/items', { code: 'APS', name: 'Drukschakelaar', minQty: 30, onHand: 0, costPrice: 1 })).body;
    const saved = await kees.put(`/app/api/stock/items/${item.id}/suppliers`, { suppliers: [{
      supplierId: supplier.id, supplierSku: 'APS2.1', costPrice: 1, orderQty: 12, supplierProductName: 'Automatic pressure switch 2.1', supplierNote: 'Pack per 12 pcs\nEnglish manual',
      packs: [{ name: 'zak', qty: 10, supplierSku: 'X-10', costPrice: 10 }, { name: 'doos', qty: 40, supplierSku: 'X-40', costPrice: 36 }],
    }] });
    assert.strictEqual(saved.status, 200);
    const line = (await kees.get(`/app/api/stock/items/${item.id}/suppliers`)).body.items[0];
    assert.deepStrictEqual([line.supplierProductName, line.supplierNote, line.orderQty, line.packs.map((pack) => pack.name)], ['Automatic pressure switch 2.1', 'Pack per 12 pcs\nEnglish manual', 12, ['zak', 'doos']]);
    // Een aanroeper die de nieuwe velden niet meestuurt (zoals de prijslijst) laat ze staan.
    await kees.put(`/app/api/stock/items/${item.id}/suppliers`, { suppliers: [{ supplierId: supplier.id, supplierSku: 'APS2.1', costPrice: 1, orderQty: 12 }] });
    const kept = (await kees.get(`/app/api/stock/items/${item.id}/suppliers`)).body.items[0];
    assert.deepStrictEqual([kept.supplierProductName, kept.packs.length], ['Automatic pressure switch 2.1', 2]);

    // Tekort 60 (bestellen tot 2× minimum = 60, voorraad 0): 1 doos van 40 + 2 zakken van 10, elk met eigen artikelnummer en prijs.
    const created = await kees.post('/app/api/purchase-orders/from-proposal', {});
    assert.strictEqual(created.status, 201);
    const order = (await kees.get(`/app/api/purchase-orders/${created.body.orders[0].id}`)).body;
    assert.deepStrictEqual(order.lines.map((entry) => [entry.packName, entry.packQty, entry.qty, entry.supplierSku, entry.unitCost, entry.supplierProductName]),
      [['doos', 40, 40, 'X-40', 0.9, 'Automatic pressure switch 2.1'], ['zak', 10, 20, 'X-10', 1, 'Automatic pressure switch 2.1']]);
    assert.strictEqual(order.lines[0].supplierNote, 'Pack per 12 pcs\nEnglish manual');

    // De PDF van deze order is Engels (leverancier buiten Nederland).
    const pdf = await kees.get(`/app/api/purchase-orders/${order.id}/pdf`);
    assert.strictEqual(pdf.status, 200);
    // Een regel in een inkoopverpakking blijft bij bewerken staan, ook met een tweede regel van hetzelfde artikel.
    const update = await kees.put(`/app/api/purchase-orders/${order.id}`, { supplierId: supplier.id, lines: order.lines.map((entry) => ({ itemId: entry.itemId, qty: entry.qty, unitCost: entry.unitCost, supplierSku: entry.supplierSku, packName: entry.packName, packQty: entry.packQty })) });
    assert.strictEqual(update.status, 200);
    assert.strictEqual(update.body.lines.length, 2);
  } finally {
    server.close();
  }
});
