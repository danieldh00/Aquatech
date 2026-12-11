// Leveranciersbestelling bij een klantorder (TAK-0022): een artikel met "Laten leveren door leverancier" geeft bij een klantorder per leverancier
// een concept, dat pas na goedkeuring met PDF naar de leverancier gaat (kopie naar ons), met het gekozen afleveradres; de volgcode van de
// leverancier gaat naar de klant. Rechten, andere organisatie en een ontbrekende mailserver.
const test = require('node:test');
const assert = require('node:assert');
const { setup, order, until, mailsWith } = require('./helpers/webshop-world');
const { sanitizeDelivery, deliveryLines, warehouseDelivery } = require('../src/artikelen/delivery-address');
const { createClient, postForm, postCheckout } = require('./helpers/http-client');

/**
 * Wereld met een leverancier (bestel-e-mailadres) bij het artikel BUS en de markering aan.
 * @returns {Promise<object>} De wereld, het artikel en de leverancier.
 */
async function world() {
  const wereld = await setup();
  const supplier = (await wereld.admin.post('/app/api/suppliers', { name: 'Pedrollo', email: 'info@pedrollo.example', orderEmail: 'orders@pedrollo.example', customerNo: 'K-77' })).body;
  const item = (await wereld.admin.get('/app/api/stock')).body.items.find((entry) => entry.code === 'BUS');
  assert.strictEqual((await wereld.admin.put(`/app/api/stock/items/${item.id}/suppliers`, { suppliers: [{ supplierId: supplier.id, supplierSku: '41PNK60A1EU', costPrice: 4, preferred: true }] })).status, 200);
  return { ...wereld, item, supplier };
}

test('delivery-address: soorten, verplichte velden en regels voor de PDF', () => {
  assert.ok(sanitizeDelivery({ kind: 'onzin', street: 'x', city: 'y' }).error);
  assert.ok(sanitizeDelivery({ kind: 'anders', street: '', city: 'Milaan' }).error, 'straat en plaats verplicht');
  assert.ok(sanitizeDelivery({ kind: 'anders', street: 'Via Roma 1', city: 'Milaan', country: 'ITALIE' }).error);
  assert.strictEqual(sanitizeDelivery({ kind: 'magazijn' }).value.kind, 'magazijn', 'het magazijn komt uit het profiel');
  assert.deepStrictEqual(deliveryLines({ name: 'Doorstuur', street: 'Via Roma 1', postcode: '20100', city: 'Milaan', country: 'IT' }), ['Doorstuur', 'Via Roma 1', '20100 Milaan', 'IT']);
  assert.deepStrictEqual(warehouseDelivery({ companyName: 'AquaTech', address: 'Industrieweg 1\n8071 AB Nunspeet' }).city, 'Nunspeet');
});

test('de markering staat aan en uit, en vraagt het recht voorraad', async () => {
  const { admin, base, item } = await world();
  assert.strictEqual((await admin.put(`/app/api/stock/items/${item.id}/supplier-delivers`, { on: 'ja' })).status, 400);
  const on = await admin.put(`/app/api/stock/items/${item.id}/supplier-delivers`, { on: true });
  assert.strictEqual(on.status, 200);
  assert.strictEqual(on.body.supplierDelivers, true);
  assert.strictEqual((await admin.put('/app/api/stock/items/00000000-0000-4000-8000-000000000999/supplier-delivers', { on: true })).status, 404);
  assert.strictEqual((await createClient(base).put(`/app/api/stock/items/${item.id}/supplier-delivers`, { on: true })).status, 401);
});

test('een klantorder met een gemarkeerd artikel geeft een concept bij de leverancier, zonder iets te versturen', async () => {
  const wereld = await world();
  const { admin, shoppers, sent, item, supplier } = wereld;
  await admin.put(`/app/api/stock/items/${item.id}/supplier-delivers`, { on: true });
  const orderId = await order(wereld, shoppers[0], { shippingMethod: 'dpd' });
  const list = (await admin.get(`/app/api/purchase-orders/customer-orders?webOrderId=${orderId}`)).body.items;
  assert.strictEqual(list.length, 1);
  const concept = list[0];
  assert.strictEqual(concept.status, 'concept');
  assert.strictEqual(concept.supplierId, supplier.id);
  assert.strictEqual(concept.delivery.kind, 'klant');
  assert.strictEqual(concept.delivery.city, 'Nunspeet');
  assert.deepStrictEqual(concept.lines.map((line) => [line.code, line.qty, line.supplierSku]), [['BUS', 2, '41PNK60A1EU']]);
  assert.strictEqual(mailsWith(sent, /Inkooporder|IO20/).length, 0, 'er is niets verstuurd');
  // Overzicht voor het tabblad Backorders: met klantorder en klant.
  const overview = (await admin.get('/app/api/purchase-orders/customer-orders')).body.items;
  assert.strictEqual(overview[0].lineCount, 1);
  assert.ok(overview[0].webOrderNumber && overview[0].customerName);
  // Opnieuw klaarzetten maakt er geen tweede bij.
  const again = await admin.post('/app/api/purchase-orders/customer-orders/generate', { webOrderId: orderId });
  assert.strictEqual(again.status, 200);
  assert.strictEqual(again.body.created.length, 0);
  assert.strictEqual(again.body.existing.length, 1);
  // Een artikel dat de leverancier voorraadvoorraad aanvult (afleveradres klant) telt niet als voorraad onderweg.
  const incoming = (await admin.get('/app/api/purchase-orders/incoming')).body.items;
  assert.ok(!incoming.some((entry) => entry.itemId === item.id));
});

test('zonder markering geen concept; de knop in de bestelling maakt hem alsnog aan', async () => {
  const wereld = await world();
  const { admin, shoppers, item } = wereld;
  const orderId = await order(wereld, shoppers[0], { shippingMethod: 'ophalen' });
  assert.strictEqual((await admin.get(`/app/api/purchase-orders/customer-orders?webOrderId=${orderId}`)).body.items.length, 0);
  const none = await admin.post('/app/api/purchase-orders/customer-orders/generate', { webOrderId: orderId });
  assert.strictEqual(none.body.created.length, 0, 'artikel niet gemarkeerd');
  await admin.put(`/app/api/stock/items/${item.id}/supplier-delivers`, { on: true });
  const made = await admin.post('/app/api/purchase-orders/customer-orders/generate', { webOrderId: orderId });
  assert.strictEqual(made.status, 201);
  assert.strictEqual(made.body.created[0].delivery.kind, 'magazijn', 'bij ophalen levert de leverancier aan ons magazijn');
  assert.strictEqual((await admin.post('/app/api/purchase-orders/customer-orders/generate', { webOrderId: '00000000-0000-4000-8000-000000000999' })).status, 404);
});

test('goedkeuren en versturen: PDF naar het bestel-e-mailadres met kopie naar ons, daarna volgcode naar de klant', async () => {
  const wereld = await world();
  const { admin, shoppers, sent, item } = wereld;
  assert.strictEqual((await admin.put('/app/api/admin/settings', { quoteProfile: { companyName: 'AquaTech', email: 'info@aquatech.example' } })).status, 200);
  await admin.put(`/app/api/stock/items/${item.id}/supplier-delivers`, { on: true });
  const orderId = await order(wereld, shoppers[0], { shippingMethod: 'dpd' });
  const concept = (await admin.get(`/app/api/purchase-orders/customer-orders?webOrderId=${orderId}`)).body.items[0];
  // Het afleveradres is in het concept te wijzigen: een doorstuurpartij in Italië.
  const changed = await admin.put(`/app/api/purchase-orders/${concept.id}`, {
    supplierId: concept.supplierId, notes: 'Graag levering voor vrijdag', lines: [{ itemId: item.id, qty: 3, unitCost: 4 }],
    delivery: { kind: 'anders', name: 'Doorstuurpartij', street: 'Via Roma 1', postcode: '20100', city: 'Milaan', country: 'IT' },
  });
  assert.strictEqual(changed.status, 200, JSON.stringify(changed.body));
  assert.strictEqual(changed.body.delivery.country, 'IT');
  assert.strictEqual((await admin.put(`/app/api/purchase-orders/${concept.id}`, { supplierId: concept.supplierId, lines: [{ itemId: item.id, qty: 3 }], delivery: { kind: 'anders', street: '', city: '' } })).status, 400);
  // Toch naar de klant: terugzetten naar het adres van de klant (alleen dan gaat de volgcode naar de klant).
  const back = await admin.put(`/app/api/purchase-orders/${concept.id}`, { supplierId: concept.supplierId, notes: 'Graag levering voor vrijdag', lines: [{ itemId: item.id, qty: 3, unitCost: 4 }], delivery: concept.delivery });
  assert.strictEqual(back.body.delivery.kind, 'klant');
  const sentOrder = await admin.post(`/app/api/purchase-orders/${concept.id}/approve-send`, {});
  assert.strictEqual(sentOrder.status, 200, JSON.stringify(sentOrder.body));
  assert.strictEqual(sentOrder.body.status, 'besteld');
  const mail = sent.find((message) => message.attachments && message.attachments.length);
  assert.ok(mail, 'mail met PDF');
  assert.deepStrictEqual([].concat(mail.to), ['orders@pedrollo.example']);
  assert.strictEqual(mail.attachments[0].content.subarray(0, 4).toString(), '%PDF');
  assert.strictEqual(mail.bcc, 'info@aquatech.example', 'kopie naar onze eigen mailbox');
  // Een tweede goedkeuring kan niet meer.
  assert.strictEqual((await admin.post(`/app/api/purchase-orders/${concept.id}/approve-send`, {})).status, 409);
  // Volgcode: ongeldig, dan goed; de klant krijgt een mail, één keer.
  assert.strictEqual((await admin.post(`/app/api/purchase-orders/${concept.id}/tracking`, { trackingCode: 'x' })).status, 400);
  const tracked = await admin.post(`/app/api/purchase-orders/${concept.id}/tracking`, { trackingCode: 'IT1234567890' });
  assert.strictEqual(tracked.status, 200, JSON.stringify(tracked.body));
  assert.strictEqual(tracked.body.order.trackingCode, 'IT1234567890');
  assert.strictEqual(tracked.body.trackingMail.sent, true);
  const customerMail = await until(() => mailsWith(sent, /onderweg \(volgcode IT1234567890\)/)[0]);
  assert.strictEqual(customerMail.to, 'k1@voorbeeld.nl', 'het adres van het account van de klant');
  assert.ok(tracked.body.order.trackingMailedAt);
  await admin.post(`/app/api/purchase-orders/${concept.id}/tracking`, { trackingCode: 'IT1234567890' });
  assert.strictEqual(mailsWith(sent, /onderweg \(volgcode IT1234567890\)/).length, 1, 'dezelfde code mailt niet opnieuw');
});

test('twee leveranciers geven twee aparte concepten', async () => {
  const wereld = await world();
  const { admin, shoppers } = wereld;
  const second = (await admin.post('/app/api/suppliers', { name: 'Rain Bird', orderEmail: 'orders@rainbird.example', email: 'o@rainbird.example' })).body;
  const other = (await admin.post('/app/api/stock/items', { code: 'KOP', name: 'Sproeierkop', onHand: 20, salePrice: 5 })).body;
  await admin.put(`/app/api/stock/items/${other.id}/suppliers`, { suppliers: [{ supplierId: second.id, preferred: true }] });
  const items = (await admin.get('/app/api/stock')).body.items;
  for (const entry of items.filter((row) => ['BUS', 'KOP'].includes(row.code))) await admin.put(`/app/api/stock/items/${entry.id}/supplier-delivers`, { on: true });
  await postForm(wereld.base, shoppers[0].client, '/winkelwagen/', { action: 'add', code: 'BUS', qty: '2' });
  await postForm(wereld.base, shoppers[0].client, '/winkelwagen/', { action: 'add', code: 'KOP', qty: '1' });
  const placed = await postCheckout(wereld.base, shoppers[0].client, { name: 'Els Bakker', company: '', email: 'els@bakker.example', phone: '', street: 'Tuinstraat 1', postcode: '8071 AB', city: 'Nunspeet', note: '', shippingMethod: 'dpd', country: 'NL', action: 'place' });
  assert.strictEqual(placed.status, 303, placed.text);
  const orderId = (await admin.get('/app/api/admin/web-orders')).body.items[0].id;
  const concepts = (await admin.get(`/app/api/purchase-orders/customer-orders?webOrderId=${orderId}`)).body.items;
  assert.deepStrictEqual(concepts.map((entry) => entry.supplierName).sort(), ['Pedrollo', 'Rain Bird']);
  for (const concept of concepts) assert.strictEqual((await admin.post(`/app/api/purchase-orders/${concept.id}/approve-send`, {})).status, 200);
  const toSuppliers = wereld.sent.filter((message) => message.attachments && message.attachments.length).map((message) => [].concat(message.to)[0]).sort();
  assert.deepStrictEqual(toSuppliers, ['orders@pedrollo.example', 'orders@rainbird.example']);
});

test('rechten en organisaties: zonder login 401, andere organisatie 404, een gewone inkooporder heeft geen goedkeur-route', async () => {
  const wereld = await world();
  const { admin, vreemd, base, shoppers, item } = wereld;
  await admin.put(`/app/api/stock/items/${item.id}/supplier-delivers`, { on: true });
  const orderId = await order(wereld, shoppers[0]);
  const concept = (await admin.get(`/app/api/purchase-orders/customer-orders?webOrderId=${orderId}`)).body.items[0];
  const anonymous = createClient(base);
  assert.strictEqual((await anonymous.get('/app/api/purchase-orders/customer-orders')).status, 401);
  assert.strictEqual((await anonymous.post(`/app/api/purchase-orders/${concept.id}/approve-send`, {})).status, 401);
  assert.strictEqual((await shoppers[0].client.get('/app/api/purchase-orders/customer-orders')).status === 200, false, 'een klant heeft geen toegang');
  assert.strictEqual((await vreemd.post(`/app/api/purchase-orders/${concept.id}/approve-send`, {})).status, 404);
  assert.strictEqual((await vreemd.post(`/app/api/purchase-orders/${concept.id}/tracking`, { trackingCode: 'IT1234567890' })).status, 404);
  assert.strictEqual((await vreemd.post('/app/api/purchase-orders/customer-orders/generate', { webOrderId: orderId })).status, 404);
  assert.strictEqual((await vreemd.get('/app/api/purchase-orders/customer-orders')).body.items.length, 0);
  const plain = (await admin.post('/app/api/purchase-orders', { supplierId: concept.supplierId, lines: [{ itemId: item.id, qty: 1 }] })).body;
  assert.strictEqual((await admin.post(`/app/api/purchase-orders/${plain.id}/approve-send`, {})).status, 404);
  assert.strictEqual((await admin.post(`/app/api/purchase-orders/${plain.id}/tracking`, { trackingCode: 'IT1234567890' })).status, 404);
});
