// Btw-nummer controleren bij VIES (TAK-0024): opzoeken met naam en adres, de uitslag bewaren bij klant en leverancier,
// en het veld Btw-nummer bij afrekenen in de webshop (de btw blijft 21%, een storing houdt de bestelling niet tegen).
const test = require('node:test');
const { after } = test;
const assert = require('node:assert');
const { createApp } = require('../src/server');
const { openDb } = require('../src/database/db');
const { createStore } = require('../src/platform/store');
const { parseViesAddress } = require('../src/verkoop/vat-checks');
const { createLogin, createClient, listen, postForm, postCheckout } = require('./helpers/http-client');
const { createViesFake } = require('./helpers/vies-fake');
const { createPdokFake } = require('./helpers/pdok-fake');

const SECRET = 'e'.repeat(64);
const PW = 'Tuin-Plan-2026!';
const servers = [];
after(() => { for (const server of servers) server.close(); });

/**
 * Hoofdtenant met beheerder, installateur en klant, een artikel en de webshop met bestellen aan.
 * @param {object} [vies] De nep-VIES.
 * @returns {Promise<object>} base, admin, installer, as, db en shopper() om een shopklant te registreren.
 */
async function setup(vies = createViesFake({ valid: ['NL123456789B01', 'BE0123456789', 'NL111111111B01'] })) {
  const db = openDb();
  const store = createStore(db);
  const main = store.ensureTenant().id;
  await store.createAccount(main, { username: 'baas', displayName: 'Baas', role: 'beheerder', password: PW }, { platformAdmin: true });
  await store.createAccount(main, { username: 'monteur', displayName: 'Monteur', role: 'installateur', password: PW }, { mustChangePassword: false });
  await store.createAccount(main, { username: 'klant1', displayName: 'Klant Eén', role: 'klant', password: PW }, { mustChangePassword: false });
  const { server, base } = await listen(createApp({ env: { MULTITENANCY: '1' }, secret: SECRET, db, viesFetch: vies.fetchImpl, addressFetch: createPdokFake().fetchImpl, loginDelayMs: 0 }));
  servers.push(server);
  const as = createLogin(base, { password: PW });
  const admin = await as('baas');
  const put = await admin.put('/app/api/admin/settings', { storefront: true, shopOrdering: true }); assert.strictEqual(put.status, 200, JSON.stringify(put.body));
  assert.strictEqual((await admin.post('/app/api/stock/items', { code: 'SPR-1', name: 'Sproeier', onHand: 20, salePrice: 10 })).status, 201);
  let counter = 0;
  /**
   * Registreert een klant in de shop.
   * @returns {Promise<object>} De client.
   */
  const shopper = async () => {
    counter += 1;
    const client = createClient(base);
    assert.strictEqual((await postForm(base, client, '/registreren/', { displayName: `Klant ${counter}`, email: `k${counter}@voorbeeld.nl`, password: PW, password2: PW, website: '' })).status, 303);
    return client;
  };
  return { base, db, admin, installer: await as('monteur'), as, shopper, vies };
}

const CHECKOUT = { name: 'Piet Tuin', company: '', email: 'piet@voorbeeld.nl', street: 'Tuinstraat 1', postcode: '8071AB', city: 'Nunspeet', shippingMethod: 'dpd', country: 'NL', addressManual: 'ja' };

test('parseViesAddress: straat, postcode en plaats uit het adres van VIES', () => {
  assert.deepStrictEqual(parseViesAddress('KERKSTRAAT 1\n8071 AB NUNSPEET'), { street: 'KERKSTRAAT 1', postalCode: '8071 AB', city: 'NUNSPEET' });
  assert.deepStrictEqual(parseViesAddress('RUE DU PARC 5\nB-1000 BRUXELLES'), { street: 'RUE DU PARC 5', postalCode: 'B-1000', city: 'BRUXELLES' });
  assert.deepStrictEqual(parseViesAddress('onleesbaar'), { street: '', postalCode: '', city: '' });
  assert.deepStrictEqual(parseViesAddress('---'), { street: '', postalCode: '', city: '' });
});

test('klant: opzoeken geeft naam en adres, opslaan bewaart geldig + datum, opnieuw controleren werkt na een storing', async () => {
  const { installer, admin, vies, as } = await setup();
  const found = await installer.get('/app/api/customers/vat-lookup?vatNumber=NL123456789B01');
  assert.strictEqual(found.body.address, 'KERKSTRAAT 1\n8071 AB NUNSPEET');
  assert.deepStrictEqual(found.body.parsed, { street: 'KERKSTRAAT 1', postalCode: '8071 AB', city: 'NUNSPEET' });
  const created = await admin.post('/app/api/customers', { displayName: 'Bakker', customerGroup: 'zakelijk', companyName: 'Bakker Tuinen BV', vatNumber: 'NL123456789B01' });
  assert.strictEqual(created.status, 201, JSON.stringify(created.body));
  assert.strictEqual(created.body.customer.vatStatus, 'geldig');
  assert.ok(created.body.customer.vatCheckedAt);
  const id = created.body.customer.id;
  // Een ander nummer dat VIES niet kent: ongeldig. Daarna een storing: nog controleren.
  const wrong = await admin.patch(`/app/api/customers/${id}`, { vatNumber: 'NL999999999B01' });
  assert.strictEqual(wrong.body.customer.vatStatus, 'ongeldig');
  vies.state.down = true;
  const down = await admin.patch(`/app/api/customers/${id}`, { vatNumber: 'NL111111111B01' });
  assert.strictEqual(down.status, 200, 'een storing bij VIES houdt het opslaan niet tegen');
  assert.strictEqual(down.body.customer.vatStatus, 'onbereikbaar');
  vies.state.down = false;
  const again = await admin.post(`/app/api/customers/${id}/vat-check`, {});
  assert.strictEqual(again.body.customer.vatStatus, 'geldig');
  assert.strictEqual((await (await as('klant1')).post(`/app/api/customers/${id}/vat-check`, {})).status, 403);
  const particulier = await admin.post('/app/api/customers', { displayName: 'Zonder nummer' });
  assert.strictEqual((await admin.post(`/app/api/customers/${particulier.body.customer.id}/vat-check`, {})).status, 400);
});

test('leverancier: opzoeken, uitslag bewaren bij opslaan en opnieuw controleren; zonder recht 403', async () => {
  const { admin, as, vies } = await setup();
  const lookup = await admin.get('/app/api/suppliers/vat-lookup?vatNumber=BE0123456789');
  assert.strictEqual(lookup.status, 200, JSON.stringify(lookup.body));
  assert.strictEqual(lookup.body.status, 'geldig');
  assert.strictEqual((await admin.get('/app/api/suppliers/vat-lookup?vatNumber=abc')).status, 400);
  const created = await admin.post('/app/api/suppliers', { name: 'Leverancier BE', orderEmail: 'bestel@lev.be', country: 'België', currency: 'EUR', vatNo: 'BE0123456789' });
  assert.strictEqual(created.status, 201, JSON.stringify(created.body));
  assert.strictEqual(created.body.vatStatus, 'geldig');
  const changed = await admin.patch(`/app/api/suppliers/${created.body.id}`, { vatNo: 'BE0999999999' });
  assert.strictEqual(changed.body.vatStatus, 'ongeldig');
  const untouched = await admin.patch(`/app/api/suppliers/${created.body.id}`, { notes: 'x' });
  assert.strictEqual(untouched.body.vatStatus, 'ongeldig', 'zonder wijziging van het nummer blijft de uitslag staan');
  // Volledig formulier met ongewijzigd nummer tijdens een storing: uitslag blijft staan.
  vies.state.down = true;
  const fullForm = await admin.patch(`/app/api/suppliers/${created.body.id}`, { name: 'Leverancier BE', vatNo: 'BE0999999999', notes: 'y' });
  assert.strictEqual(fullForm.body.vatStatus, 'ongeldig', 'ongewijzigd nummer in volledig formulier wordt niet opnieuw gecontroleerd');
  vies.state.down = false;
  const fixed = await admin.patch(`/app/api/suppliers/${created.body.id}`, { vatNo: 'BE0123456789' });
  assert.strictEqual(fixed.body.vatStatus, 'geldig');
  assert.strictEqual((await admin.post(`/app/api/suppliers/${created.body.id}/vat-check`, {})).body.vatStatus, 'geldig');
  assert.strictEqual((await (await as('klant1')).get('/app/api/suppliers/vat-lookup?vatNumber=BE0123456789')).status, 403);
  assert.strictEqual((await (await as('klant1')).post(`/app/api/suppliers/${created.body.id}/vat-check`, {})).status, 403);
  assert.strictEqual((await admin.post('/app/api/suppliers/00000000-0000-4000-8000-000000000000/vat-check', {})).status, 404);
});

test('webshop: /btw/ vraagt inloggen; afrekenen met btw-nummer legt de uitslag vast en houdt 21% btw', async () => {
  const { base, admin, shopper } = await setup();
  assert.strictEqual((await createClient(base).get('/btw/?nummer=NL123456789B01')).status, 401);
  const client = await shopper();
  const known = await client.get('/btw/?nummer=nl 1234.56.789 b01');
  assert.deepStrictEqual({ status: known.body.status, name: known.body.name, postcode: known.body.address.postcode }, { status: 'geldig', name: 'BAKKER TUINEN BV', postcode: '8071AB' });
  assert.strictEqual((await client.get('/btw/?nummer=abc')).body.status, 'ongeldig');
  assert.strictEqual((await postForm(base, client, '/winkelwagen/', { action: 'add', code: 'SPR-1', qty: '2' })).status, 303);
  assert.match((await client.get('/afrekenen/')).text, /name="vatNumber"/, 'het veld staat op de afrekenpagina');
  const placed = await postCheckout(base, client, { ...CHECKOUT, vatNumber: 'NL123456789B01' });
  assert.strictEqual(placed.status, 303, placed.text);
  const orders = (await admin.get('/app/api/admin/web-orders')).body.items;
  const detail = (await admin.get(`/app/api/admin/web-orders/${orders[0].id}`)).body.order;
  assert.strictEqual(detail.vatCheck.status, 'geldig');
  assert.strictEqual(detail.vatCheck.number, 'NL123456789B01');
  assert.ok(detail.totals.byRate.every((row) => row.rate === 21), 'de btw blijft 21%');
});

test('webshop: ongeldig nummer of een storing houdt de bestelling niet tegen; beheer controleert opnieuw', async () => {
  const { base, admin, shopper, vies } = await setup();
  const client = await shopper();
  await postForm(base, client, '/winkelwagen/', { action: 'add', code: 'SPR-1', qty: '1' });
  vies.state.down = true;
  assert.strictEqual((await postCheckout(base, client, { ...CHECKOUT, vatNumber: 'NL123456789B01' })).status, 303);
  const first = (await admin.get('/app/api/admin/web-orders')).body.items[0];
  const detail = (await admin.get(`/app/api/admin/web-orders/${first.id}`)).body.order;
  assert.strictEqual(detail.vatCheck.status, 'onbereikbaar');
  vies.state.down = false;
  const again = await admin.post(`/app/api/admin/web-orders/${first.id}/vat-check`, {});
  assert.strictEqual(again.status, 200, JSON.stringify(again.body));
  assert.strictEqual(again.body.order.vatCheck.status, 'geldig');
  await postForm(base, client, '/winkelwagen/', { action: 'add', code: 'SPR-1', qty: '1' });
  assert.strictEqual((await postCheckout(base, client, { ...CHECKOUT, vatNumber: 'NL999999999B01' })).status, 303);
  const orders = (await admin.get('/app/api/admin/web-orders')).body.items;
  const wrong = (await admin.get(`/app/api/admin/web-orders/${orders.find((order) => order.id !== first.id).id}`)).body.order;
  assert.strictEqual(wrong.vatCheck.status, 'ongeldig');
  // Zonder btw-nummer (particulier) verandert er niets.
  await postForm(base, client, '/winkelwagen/', { action: 'add', code: 'SPR-1', qty: '1' });
  assert.strictEqual((await postCheckout(base, client, CHECKOUT)).status, 303);
  const all = (await admin.get('/app/api/admin/web-orders')).body.items;
  const plain = (await admin.get(`/app/api/admin/web-orders/${all.find((order) => ![first.id, orders.find((entry) => entry.id !== first.id).id].includes(order.id)).id}`)).body.order;
  assert.strictEqual(plain.vatCheck, null);
  assert.strictEqual((await admin.post(`/app/api/admin/web-orders/${plain.id}/vat-check`, {})).status, 409);
  assert.strictEqual((await admin.post('/app/api/admin/web-orders/00000000-0000-4000-8000-000000000000/vat-check', {})).status, 404);
});
