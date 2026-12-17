// De bestaande webshop op de webshop-API van de nieuwe stack (ADR 0061): met SHOP_API_URL en een shopsleutel komen catalogus,
// prijzen, bestellingen, betalen, accounts, foto's en PDF's uit de API (hier nagebootst), met de juiste koppen per bezoeker.
const test = require('node:test');
const { after } = test;
const assert = require('node:assert');
const { createApp } = require('../src/server');
const { openDb } = require('../src/database/db');
const { createStore } = require('../src/platform/store');
const { shopApiConfig } = require('../src/webshop/shop-api');
const { splitStreet } = require('../src/webshop/api-web-orders');
const { createLogin, createClient, listen, postForm, postCheckout } = require('./helpers/http-client');
const { createPdokFake } = require('./helpers/pdok-fake');
const { createShopApiFake, SHOP_KEY, SHOP_API_URL, ARTICLE_ID, IMAGE_HASH, DOCUMENT_ID, CONTENT_IMAGE_ID } = require('./helpers/shop-api-fake');
const { PERSON, PW } = require('./helpers/webshop-world');

const servers = [];
after(() => { for (const server of servers) server.close(); });

/**
 * Start de app met de shop op de nagebootste API (bestellen aan, DPD en afhalen, op rekening voor iedereen).
 * @param {{ online?: boolean }} [options] online = online betalen werkt in de API.
 * @returns {Promise<{ base: string, api: object, admin: object }>} Het adres van de app, de nagebootste API en de ingelogde beheerder.
 */
async function setup({ online = true } = {}) {
  const db = openDb();
  const store = createStore(db);
  const main = store.ensureTenant().id;
  await store.createAccount(main, { username: 'baas', displayName: 'Baas', role: 'beheerder', password: PW }, { platformAdmin: true });
  const api = createShopApiFake({ online });
  const app = createApp({ env: { SHOP_API_URL, SHOP_API_KEY: SHOP_KEY }, secret: 'f'.repeat(64), db, shopApiFetch: api.fetchImpl, addressFetch: createPdokFake().fetchImpl });
  const { server, base } = await listen(app);
  servers.push(server);
  const admin = await createLogin(base, { password: PW })('baas');
  const saved = await admin.put('/app/api/admin/settings', { storefront: true, shopOrdering: true, shopPayment: { online: false, onAccount: 'iedereen', publicUrl: 'https://winkel.example/' }, shopShipping: {
    pickup: { enabled: true }, dpd: { enabled: true, defaultWeightGrams: 1000, zones: [{ country: 'NL', tiers: [{ upToGrams: 2000, price: 6.95 }] }] },
  } });
  assert.strictEqual(saved.status, 200, JSON.stringify(saved.body));
  return { base, api, admin };
}

/**
 * Het adres van de productpagina uit de zoekresultaten.
 * @param {object} client De client.
 * @returns {Promise<string>} Het pad (/product/…/).
 */
async function productPath(client) {
  const found = (await client.get('/zoeken/?q=Sproeier')).text.match(/href="(?:\.\.\/)+(product\/[^"]+\/)"/);
  assert.ok(found, 'product staat in de zoekresultaten');
  return `/${found[1]}`;
}

test('shop-API: schakelaar vraagt adres en geldige shopsleutel', () => {
  assert.strictEqual(shopApiConfig({}), null);
  assert.deepStrictEqual(shopApiConfig({ SHOP_API_URL: 'https://api.example/api', SHOP_API_KEY: SHOP_KEY }), { url: 'https://api.example/api/', key: SHOP_KEY });
  assert.throws(() => shopApiConfig({ SHOP_API_URL: 'https://api.example/api', SHOP_API_KEY: 'fout' }), /shopsleutel/);
  assert.throws(() => shopApiConfig({ SHOP_API_URL: 'ftp://api.example', SHOP_API_KEY: SHOP_KEY }), /http/);
  assert.deepStrictEqual(splitStreet('Tuinstraat 1 A'), { street: 'Tuinstraat', house_number: '1 A' });
  assert.deepStrictEqual(splitStreet('Kerkplein'), { street: 'Kerkplein', house_number: '' });
});

test('shop-API: catalogus, prijzen en winkelwagen komen uit de API met shopsleutel en bezoekerskop', async () => {
  const { base, api } = await setup();
  const visitor = createClient(base);
  const product = await visitor.get(await productPath(visitor));
  assert.strictEqual(product.status, 200);
  assert.match(product.text, /Sproeier Pro/);
  assert.match(product.text, /12,10/, 'prijs incl. btw uit de API');
  assert.ok(product.text.includes(`artikelfoto/${ARTICLE_ID}.${IMAGE_HASH.slice(0, 16)}`), 'foto via de shop met hash in het adres');
  const added = await postForm(base, visitor, '/winkelwagen/', { action: 'add', code: 'SPR.1', qty: '2' });
  assert.strictEqual(added.status, 303);
  const cart = await visitor.get('/winkelwagen/');
  assert.match(cart.text, /24,20/, 'regeltotaal uit POST shop/prices');
  const priceCall = api.calls.find((call) => call.path === 'shop/prices');
  assert.ok(priceCall, 'de winkelwagen rekent bij de API');
  assert.match(priceCall.headers.get('x-shop-visitor') || '', /^[0-9a-f]{32}$/, 'elke aanroep draagt X-Shop-Visitor');
  assert.ok(api.calls.every((call) => call.headers.get('authorization') === `Bearer ${SHOP_KEY}`));
  assert.ok(!api.calls.some((call) => call.headers.has('x-shop-session')), 'zonder inlog geen sessiekop');
});

test('shop-API: foto en PDF via de shop; een oude hash geeft 404', async () => {
  const { base } = await setup();
  const visitor = createClient(base);
  const image = await visitor.get(`/artikelfoto/${ARTICLE_ID}.${IMAGE_HASH.slice(0, 16)}`);
  assert.strictEqual(image.status, 200);
  assert.match(image.type, /image\/png/);
  assert.match(image.headers.get('cache-control') || '', /immutable/);
  assert.strictEqual((await visitor.get(`/artikelfoto/${ARTICLE_ID}.0000000000000000`)).status, 404);
  assert.strictEqual((await visitor.get('/artikelfoto/niet-goed')).status, 404);
  const pdf = await visitor.get(`/artikel-pdf/${ARTICLE_ID}.${DOCUMENT_ID}/Handleiding.pdf`);
  assert.strictEqual(pdf.status, 200);
  assert.match(pdf.headers.get('content-disposition') || '', /Handleiding\.pdf/);
});

test('shop-API: een btw-nummer bij het afrekenen gaat als vat_number mee naar de API (TAK-0095), niet bij andere verzoeken', async () => {
  const { base, api } = await setup();
  const shopper = createClient(base);
  await postForm(base, shopper, '/registreren/', { displayName: 'Els Bakker', email: 'els@bakker.example', password: PW, password2: PW, website: '' });
  await postForm(base, shopper, '/winkelwagen/', { action: 'add', code: 'SPR.1', qty: '1' });
  const placed = await postCheckout(base, shopper, { ...PERSON, email: 'els@bakker.example', paymentMethod: 'rekening', vatNumber: 'DE123456789' });
  assert.strictEqual(placed.status, 303, placed.text.slice(0, 500));
  const post = api.calls.find((call) => call.method === 'POST' && call.path === 'shop/orders');
  assert.strictEqual(post.body.vat_number, 'DE123456789');
  assert.ok(api.calls.filter((call) => call.path !== 'shop/orders').every((call) => !call.body || call.body.vat_number === undefined), 'alleen het plaatsen krijgt het nummer');
});

test('shop-API: registreren, inloggen met eigen sessiecookie, bestellen op rekening en bestelhistorie', async () => {
  const { base, api } = await setup();
  const shopper = createClient(base);
  const registered = await postForm(base, shopper, '/registreren/', { displayName: 'Els Bakker', email: 'els@bakker.example', password: PW, password2: PW, website: '' });
  assert.strictEqual(registered.status, 303, registered.text.slice(0, 300));
  assert.ok([...shopper.jar.keys()].includes('aquatech_shopsessie'), 'eigen sessiecookie');
  const account = await shopper.get('/account/');
  assert.match(account.text, /Els Bakker/);
  await postForm(base, shopper, '/winkelwagen/', { action: 'add', code: 'SPR.1', qty: '1' });
  const placed = await postCheckout(base, shopper, { ...PERSON, email: 'els@bakker.example', paymentMethod: 'rekening' });
  assert.strictEqual(placed.status, 303, placed.text.slice(0, 500));
  const [order] = [...api.orders.values()];
  assert.strictEqual(order.customer_id, [...api.accounts.values()][0].customerId, 'klant-id uit het account');
  assert.deepStrictEqual({ street: order.address.street, number: order.address.house_number }, { street: 'Tuinstraat', number: '1' });
  assert.strictEqual(order.shipping_excl_cents, Math.round((6.95 / 1.21) * 100), 'verzendkosten uit shipping.js, excl. btw');
  const page = await shopper.get(placed.location.replace(/^\.\./, ''));
  assert.strictEqual(page.status, 200);
  assert.match(page.text, new RegExp(order.number));
  const history = await shopper.get('/bestellingen/');
  assert.match(history.text, new RegExp(order.number));
  // Een andere bezoeker ziet de bestelling niet (neutrale pagina zonder gegevens).
  const stranger = await createClient(base, { followRedirects: false }).get(`/bestelling/${order.id}/`);
  assert.doesNotMatch(stranger.text, new RegExp(order.number));
  assert.doesNotMatch(stranger.text, /Tuinstraat/);
  await postForm(base, shopper, '/uitloggen/', {});
  assert.ok(api.calls.some((call) => call.path === 'shop/account/logout' && /^sps_/.test(call.headers.get('x-shop-session') || '')), 'sessiekop naar de API');
  assert.ok(!(await shopper.get('/account/')).text.includes('Els Bakker'), 'uitgelogd');
});

test('shop-API: Mijn bestellingen toont openstaande backorders en de bestelling de leverstatus per regel (TAK-0087)', async () => {
  const { base, api } = await setup();
  const shopper = createClient(base);
  await postForm(base, shopper, '/registreren/', { displayName: 'Els Bakker', email: 'els@bakker.example', password: PW, password2: PW, website: '' });
  await postForm(base, shopper, '/winkelwagen/', { action: 'add', code: 'SPR.1', qty: '1' });
  const placed = await postCheckout(base, shopper, { ...PERSON, email: 'els@bakker.example', paymentMethod: 'rekening' });
  assert.strictEqual(placed.status, 303, placed.text.slice(0, 300));
  const [order] = [...api.orders.values()];
  order.fulfilment = {
    has_backorder: true,
    lines: [{ position: 1, code: 'SPR.1', name: 'Sproeier Pro', unit: 'st', ordered: 5, delivered: 2, backorder: 3, status: 'deels_geleverd', expected_on: null }],
    shipments: [{ number: 'Z-1', carrier: 'dpd', tracking_code: 'TRACK123', shipped_at: '2026-12-10T10:00:00Z' }],
  };
  api.state.backorders = [{ order_id: order.id, order_number: order.number, ordered_at: '2026-12-09T10:00:00Z', code: 'SPR.1', name: 'Sproeier Pro', unit: 'st', ordered: 5, delivered: 2, backorder: 3, status: 'deels_geleverd', expected_on: null }];

  const history = (await shopper.get('/bestellingen/')).text;
  assert.match(history, /Openstaande backorders/);
  assert.match(history, /Levertijd volgt/);
  assert.match(history, /Sproeier Pro/);

  api.state.backorders[0].expected_on = '2026-12-24';
  assert.match((await shopper.get('/bestellingen/')).text, /Verwacht/);

  const detail = (await shopper.get(`/bestelling/${order.id}/`)).text;
  assert.match(detail, /<h2>Levering<\/h2>/);
  assert.match(detail, /Deels in backorder/);
  assert.match(detail, /TRACK123/);

  api.state.backorders = [];
  assert.doesNotMatch((await shopper.get('/bestellingen/')).text, /Openstaande backorders/);
});

test('shop-API: levermethoderegels en levertijd komen uit de API (ADR 0093), niet uit de eigen database', async () => {
  const { base, api, admin } = await setup();
  // Een artikel met dezelfde code in de oude database mag niets meer uitmaken: daar mag alles, in de API alleen pallet.
  const made = await admin.post('/app/api/stock/items', { code: 'SPR.1', name: 'Sproeier Pro', onHand: 5, salePrice: 10, deliveryRules: [{ method: 'dpd', minQty: 1 }] });
  assert.strictEqual(made.status, 201, JSON.stringify(made.body));
  api.state.deliveryRules = [{ method: 'pallet', min_qty: 1, max_qty: null }];
  api.state.leadDays = { min: 4, max: 6 };
  const shopper = createClient(base);
  const product = await shopper.get(await productPath(shopper));
  assert.match(product.text, /Levertijd ca\. 4-6/, 'eigen levertijd van het artikel uit de catalogus van de API');
  await postForm(base, shopper, '/winkelwagen/', { action: 'add', code: 'SPR.1', qty: '1' });
  const placed = await postCheckout(base, shopper, { ...PERSON, guest: 'ja', paymentMethod: 'online', shippingMethod: 'dpd' });
  assert.strictEqual(placed.status, 400, 'DPD mag niet voor een pallet-artikel');
  assert.match(placed.text, /niet met deze methode worden bezorgd/, 'de melding komt van de levermethoderegel uit de prijsregel');
  assert.strictEqual(api.orders.size, 0, 'geen bestelling bij de API');
});

test('shop-API: zonder regels in de API mag DPD, ook als de oude database het artikel beperkt', async () => {
  const { base, api, admin } = await setup();
  await admin.post('/app/api/stock/items', { code: 'SPR.1', name: 'Sproeier Pro', onHand: 5, salePrice: 10, deliveryRules: [{ method: 'pallet', minQty: 1 }] });
  const shopper = createClient(base);
  await postForm(base, shopper, '/winkelwagen/', { action: 'add', code: 'SPR.1', qty: '1' });
  const placed = await postCheckout(base, shopper, { ...PERSON, guest: 'ja', paymentMethod: 'online', shippingMethod: 'dpd' });
  assert.strictEqual(placed.status, 303, placed.text.slice(0, 500));
  assert.strictEqual(api.orders.size, 1);
});

test('shop-API: verzendmethodes en vrijgave voor zoekmachines komen uit Beheer van de nieuwe stack (ADR 0123)', async () => {
  const { base, api } = await setup();
  api.state.shipping = {
    pickup: { enabled: false, label: 'Afhalen', note: '', lead_days: { min: 0, max: 0 }, day_type: 'calendar' },
    default_weight_grams: 1000,
    carriers: {
      dpd: { enabled: true, label: 'Bezorging door DPD', lead_days: { min: 1, max: 2 }, day_type: 'calendar', zones: [{ country: 'NL', name: 'Nederland', free_from_cents: 0, tiers: [{ up_to_grams: 5000, price_cents: 1210 }], qty_tiers: [] }] },
      pallet: { enabled: false, label: 'Bezorging per pallet', lead_days: null, day_type: 'working', zones: [] },
      eigen: { enabled: false, label: 'Eigen transport', lead_days: null, day_type: 'working', zones: [] },
    },
  };
  api.state.seo = { indexing: true };
  const shopper = createClient(base);
  const robots = await shopper.get('/robots.txt');
  assert.doesNotMatch(robots.text, /Disallow: \/\s*$/m, 'vrijgegeven in de API: robots.txt blokkeert niet alles');
  await postForm(base, shopper, '/winkelwagen/', { action: 'add', code: 'SPR.1', qty: '1' });
  const pickup = await postCheckout(base, shopper, { ...PERSON, guest: 'ja', paymentMethod: 'online', shippingMethod: 'ophalen' });
  assert.strictEqual(pickup.status, 400, 'afhalen staat in de API uit');
  assert.strictEqual(api.orders.size, 0);
  const placed = await postCheckout(base, shopper, { ...PERSON, guest: 'ja', paymentMethod: 'online', shippingMethod: 'dpd' });
  assert.strictEqual(placed.status, 303, placed.text.slice(0, 500));
  assert.strictEqual([...api.orders.values()][0].shipping_excl_cents, 1000, 'tarief uit de API: 12,10 incl. btw');
  assert.deepStrictEqual([...api.orders.values()][0].eta, { text: '1-2 dagen', min: 1, max: 2, day_type: 'calendar' }, 'de getoonde levertijd gaat mee naar de API');
  const orderPage = await shopper.get(placed.location.replace(/^\.\./, ''));
  assert.match(orderPage.text, /Ca\. 1-2 dagen/, 'de bestelpagina toont de levertijd uit de API');

  api.state.seo = { indexing: false };
  api.state.shipping = null;
});

test('shop-API: dropshipping gaat mee naar de API, de pakbon wordt herbouwd en in de API opgeslagen en weer opgehaald', async () => {
  const { base, api } = await setup();
  api.state.customerGroup = 'zakelijk';
  const shopper = createClient(base);
  await postForm(base, shopper, '/registreren/', { displayName: 'Els Bakker', email: 'els@bakker.example', password: PW, password2: PW, website: '' });
  await postForm(base, shopper, '/winkelwagen/', { action: 'add', code: 'SPR.1', qty: '1' });
  const form = await shopper.get('/afrekenen/');
  assert.match(form.text, /name="dropshipping"/, 'een zakelijke klant uit de API ziet dropshipping');
  const pickup = await postCheckout(base, shopper, { ...PERSON, company: 'Reseller BV', email: 'els@bakker.example', paymentMethod: 'rekening', shippingMethod: 'ophalen', dropshipping: 'ja', dropshipProofEmail: 'bewijs@reseller.example' });
  assert.strictEqual(pickup.status, 400);
  assert.match(pickup.text, /Dropshipping kan alleen met bezorgen/);
  const placed = await postCheckout(base, shopper, { ...PERSON, company: 'Reseller BV', email: 'els@bakker.example', paymentMethod: 'rekening', dropshipping: 'ja', dropshipProofEmail: 'Bewijs@Reseller.example' });
  assert.strictEqual(placed.status, 303, placed.text.slice(0, 500));
  const [order] = [...api.orders.values()];
  const post = api.calls.find((call) => call.method === 'POST' && call.path === 'shop/orders');
  assert.strictEqual(post.body.dropshipping, true);
  assert.strictEqual(post.body.website, '');
  assert.strictEqual(typeof post.body.form_ms, 'number', 'de invultijd gaat mee naar de API');
  assert.strictEqual(post.body.dropship_proof_email, 'bewijs@reseller.example');
  const page = await shopper.get(`/bestelling/${order.id}/`);
  assert.match(page.text, /Upload je pakbon/);

  const { PDFDocument, PDFName, PDFString } = require('pdf-lib');
  const doc = await PDFDocument.create();
  doc.addPage([595, 842]);
  doc.addPage([595, 842]);
  doc.catalog.set(PDFName.of('OpenAction'), doc.context.obj({ S: 'JavaScript', JS: PDFString.of('app.alert(1)') }));
  const pdf = Buffer.from(await doc.save());
  const cookie = [...shopper.jar].map(([name, value]) => `${name}=${value}`).join('; ');
  const upload = await fetch(`${base}/bestelling/${order.id}/pakbon`, { method: 'POST', headers: { 'content-type': 'application/pdf', cookie }, body: pdf });
  assert.strictEqual(upload.status, 200, await upload.clone().text());
  assert.deepStrictEqual(await upload.json(), { ok: true, pages: 2 });
  const put = api.calls.find((call) => call.method === 'PUT' && call.path === `shop/orders/${order.id}/packing-slip`);
  assert.ok(put, 'de pakbon gaat naar de API');
  assert.match(put.query, new RegExp(`customer_id=${order.customer_id}`));
  assert.match(put.query, /pages=2/);
  assert.strictEqual(put.headers.get('content-type'), 'application/pdf');
  assert.ok(put.bytes.toString('latin1').startsWith('%PDF'), 'een PDF');
  assert.doesNotMatch(put.bytes.toString('latin1'), /JavaScript/, 'de shop herbouwde de PDF zonder acties');
  const read = await shopper.get(`/bestelling/${order.id}/pakbon.pdf`);
  assert.strictEqual(read.status, 200);
  assert.match(read.type, /application\/pdf/);
  // Een andere klant komt er niet bij.
  const other = createClient(base);
  await postForm(base, other, '/registreren/', { displayName: 'Piet Ander', email: 'piet@ander.example', password: PW, password2: PW, website: '' });
  const otherCookie = [...other.jar].map(([name, value]) => `${name}=${value}`).join('; ');
  const refused = await fetch(`${base}/bestelling/${order.id}/pakbon`, { method: 'POST', headers: { 'content-type': 'application/pdf', cookie: otherCookie }, body: pdf });
  assert.strictEqual(refused.status, 404);
  assert.strictEqual((await other.get(`/bestelling/${order.id}/pakbon.pdf`)).status, 404);
});

test('shop-API: een onbevestigd adres krijgt nooit een sessiecookie, ook niet als de API er een meestuurt', async () => {
  const { base, api } = await setup();
  api.state.pendingWithSession = true;
  const shopper = createClient(base);
  const registered = await postForm(base, shopper, '/registreren/', { displayName: 'Piet Onbevestigd', email: 'piet@voorbeeld.example', password: PW, password2: PW, website: '' });
  assert.ok([200, 303].includes(registered.status), registered.text.slice(0, 300));
  assert.ok(![...shopper.jar.keys()].includes('aquatech_shopsessie'), 'geen sessiecookie');
  assert.ok(!(await shopper.get('/account/')).text.includes('Piet Onbevestigd'), 'niet ingelogd');
});

test('shop-API: gast bestelt online, krijgt toegang via eigen cookie en de link uit de mail, betalen gaat via de API', async () => {
  const { base, api } = await setup();
  const guest = createClient(base, { followRedirects: false });
  await postForm(base, guest, '/winkelwagen/', { action: 'add', code: 'SPR.1', qty: '1' });
  const placed = await postCheckout(base, guest, { ...PERSON, guest: 'ja', paymentMethod: 'online' });
  assert.strictEqual(placed.status, 303, placed.text.slice(0, 500));
  const [order] = [...api.orders.values()];
  assert.strictEqual(order.customer_id, null);
  assert.strictEqual(order.payment_method, 'online');
  assert.ok([...guest.jar.keys()].includes('aquatech_shopgast'), 'gasttoken in eigen cookie');
  const page = await guest.get(`/bestelling/${order.id}/`);
  assert.strictEqual(page.status, 200);
  assert.match(page.text, new RegExp(order.number));
  const pay = await guest.get(`/bestelling/${order.id}/betalen/`);
  assert.strictEqual(pay.status, 302);
  assert.strictEqual(pay.location, `https://pay.example/${order.id}`);
  assert.ok(api.calls.some((call) => call.path === `shop/orders/${order.id}/payment` && call.headers.get('x-guest-token') === order.guestToken));
  // De link uit de mail in een andere browser: token tegen cookie, daarna zonder token in het adres.
  const other = createClient(base, { followRedirects: false });
  const link = await other.get(`/bestelling/${order.id}/?k=${order.guestToken}`);
  assert.strictEqual(link.status, 302);
  assert.strictEqual(link.location, './');
  assert.strictEqual((await other.get(`/bestelling/${order.id}/`)).status, 200);
  assert.strictEqual((await createClient(base).get(`/bestelling/${order.id}/?k=gst_${'c'.repeat(40)}`)).status, 404);
});

test('shop-API: zonder online betalen in de API geen gastbestelling', async () => {
  const { base } = await setup({ online: false });
  const guest = createClient(base);
  await postForm(base, guest, '/winkelwagen/', { action: 'add', code: 'SPR.1', qty: '1' });
  const checkout = await guest.get('/afrekenen/?gast=1');
  assert.doesNotMatch(checkout.text, /name="guest" value="ja"/);
});

test('shop-API: wachtwoord herstellen en e-mail bevestigen met de link uit de API-mail', async () => {
  const { base, api } = await setup();
  const visitor = createClient(base);
  const resetForm = await visitor.get('/wachtwoord-herstellen/?token=goed&email=els%40bakker.example');
  assert.match(resetForm.text, /name="token" value="goed"/);
  assert.match(resetForm.text, /name="email" value="els@bakker.example"/);
  assert.doesNotMatch(resetForm.text, /account-link\.js/, 'geen script nodig');
  const reset = await postForm(base, visitor, '/wachtwoord-herstellen/', { token: 'goed', email: 'els@bakker.example', password: PW, password2: PW });
  assert.strictEqual(reset.status, 200);
  assert.match(reset.text, /wachtwoord is gewijzigd/);
  assert.deepStrictEqual(api.resets[0], { token: 'goed', email: 'els@bakker.example', password: PW, password_confirmation: PW });
  const expired = await postForm(base, visitor, '/wachtwoord-herstellen/', { token: 'fout', email: 'els@bakker.example', password: PW, password2: PW });
  assert.match(expired.text, /Nieuwe link aanvragen/);
  const verifyForm = await visitor.get('/e-mail-bevestigen/?id=1&exp=99&sig=goed');
  assert.match(verifyForm.text, /name="sig" value="goed"/);
  const verified = await postForm(base, visitor, '/e-mail-bevestigen/', { id: '1', exp: '99', sig: 'goed' });
  assert.match(verified.text, /e-mailadres is bevestigd/);
  const refused = await postForm(base, visitor, '/e-mail-bevestigen/', { id: '1', exp: '99', sig: 'fout' });
  assert.match(refused.text, /ongeldig of verlopen/);
});

test('shop-API: een time-out na plaatsen geeft met dezelfde sleutel geen tweede bestelling; historie gepagineerd in de API', async () => {
  const { base, api } = await setup();
  const shopper = createClient(base);
  await postForm(base, shopper, '/registreren/', { displayName: 'Els Bakker', email: 'els@bakker.example', password: PW, password2: PW, website: '' });
  await postForm(base, shopper, '/winkelwagen/', { action: 'add', code: 'SPR.1', qty: '1' });
  const overview = await postForm(base, shopper, '/afrekenen/', { ...PERSON, email: 'els@bakker.example', paymentMethod: 'rekening', action: 'update' });
  const orderKey = (overview.text.match(/name="orderKey" value="([^"]+)"/) || [])[1];
  assert.match(String(orderKey), /^[0-9a-f-]{36}$/, 'afrekenformulier draagt een sleutel per poging');
  api.state.timeoutAfterPlace = true;
  const placed = await postCheckout(base, shopper, { ...PERSON, email: 'els@bakker.example', paymentMethod: 'rekening', orderKey });
  assert.strictEqual(placed.status, 303, placed.text.slice(0, 500));
  assert.strictEqual(api.orders.size, 1, 'de herhaling na de time-out gaf dezelfde bestelling');
  const posts = api.calls.filter((call) => call.method === 'POST' && call.path === 'shop/orders');
  assert.strictEqual(posts.length, 2);
  assert.ok(posts.every((call) => call.headers.get('idempotency-key') === orderKey), 'beide pogingen met dezelfde Idempotency-Key');
  const again = await postCheckout(base, shopper, { ...PERSON, email: 'els@bakker.example', paymentMethod: 'rekening', orderKey });
  assert.strictEqual(again.status, 303);
  assert.strictEqual(api.orders.size, 1, 'nog een klik met dezelfde sleutel: geen tweede bestelling');
  await shopper.get('/bestellingen/');
  const list = api.calls.filter((call) => call.method === 'GET' && /^shop\/customers\/[0-9a-f-]{36}\/orders$/.test(call.path)).pop();
  assert.ok(list && /page=1/.test(list.query) && /per_page=\d+/.test(list.query), 'de shop vraagt één pagina aan de API');
});

/**
 * Plaatst een gastbestelling (online) via de shop en geeft de bestelling in de nagebootste API.
 * @param {string} base Het adres van de app.
 * @param {object} api De nagebootste API.
 * @returns {Promise<{ guest: object, order: object }>} De client van de gast en de bestelling.
 */
async function guestOrder(base, api) {
  const guest = createClient(base, { followRedirects: false });
  await postForm(base, guest, '/winkelwagen/', { action: 'add', code: 'SPR.1', qty: '2' });
  const placed = await postCheckout(base, guest, { ...PERSON, guest: 'ja', paymentMethod: 'online' });
  assert.strictEqual(placed.status, 303, placed.text.slice(0, 500));
  return { guest, order: [...api.orders.values()].pop() };
}

test('shop-API: retour aanvragen en intrekken via de API, met de meldingen van de oude shop', async () => {
  const { base, api } = await setup();
  const { guest, order } = await guestOrder(base, api);
  assert.doesNotMatch((await guest.get(`/bestelling/${order.id}/`)).text, /Retour aanvragen/, 'niet verzonden: geen formulier');
  order.shipped = true;
  const page = await guest.get(`/bestelling/${order.id}/`);
  assert.match(page.text, /name="qty:SPR\.1"/);
  assert.ok(api.calls.some((call) => call.path === `shop/orders/${order.id}/returns` && call.headers.get('x-guest-token') === order.guestToken), 'met het gasttoken');
  const tooMany = await postForm(base, guest, `/bestelling/${order.id}/retour`, { 'qty:SPR.1': '5', reason: 'verkeerd' });
  assert.strictEqual(tooMany.status, 409);
  assert.match(tooMany.text, /Van Sproeier Pro kunnen nog 2 terug/);
  assert.match((await postForm(base, guest, `/bestelling/${order.id}/retour`, { 'qty:SPR.1': '1', reason: '' })).text, /Kies een reden/);
  const asked = await postForm(base, guest, `/bestelling/${order.id}/retour`, { 'qty:SPR.1': '1', reason: 'defect', note: 'Lekt' });
  assert.strictEqual(asked.status, 303, asked.text.slice(0, 300));
  const [record] = order.returns;
  assert.deepStrictEqual({ reason: record.reason, note: record.note, qty: record.lines[0].qty, line: record.lines[0].line_id }, { reason: 'defect', note: 'Lekt', qty: 1, line: order.lines[0].id });
  const after = await guest.get(`/bestelling/${order.id}/`);
  assert.match(after.text, new RegExp(`${order.number}-R1`));
  assert.match(after.text, /Retour intrekken/);
  // Een andere bezoeker trekt niets in.
  const stranger = createClient(base, { followRedirects: false });
  await postForm(base, stranger, `/bestelling/${order.id}/retour/${record.id}/intrekken`, {});
  assert.strictEqual(record.status, 'aangevraagd');
  const withdrawn = await postForm(base, guest, `/bestelling/${order.id}/retour/${record.id}/intrekken`, {});
  assert.strictEqual(withdrawn.status, 303);
  assert.strictEqual(record.status, 'ingetrokken');
});

test('shop-API: de definitieve factuur bij de bestelling komt als PDF uit de API, alleen met toegang', async () => {
  const { base, api } = await setup();
  const { guest, order } = await guestOrder(base, api);
  assert.doesNotMatch((await guest.get(`/bestelling/${order.id}/`)).text, /factuur\.pdf/, 'nog geen factuur');
  assert.strictEqual((await guest.get(`/bestelling/${order.id}/factuur.pdf`)).status, 404);
  order.invoice = { number: 'F2026-0007', date: '2026-12-12', status: 'betaald', total_cents: 3000 };
  const page = await guest.get(`/bestelling/${order.id}/`);
  assert.match(page.text, /Factuur <strong>F2026-0007<\/strong>/);
  const pdf = await guest.get(`/bestelling/${order.id}/factuur.pdf`);
  assert.strictEqual(pdf.status, 200);
  assert.match(pdf.type, /application\/pdf/);
  assert.match(pdf.headers.get('content-disposition') || '', /factuur-F2026-0007\.pdf/);
  assert.ok(api.calls.some((call) => call.path === `shop/orders/${order.id}/invoice.pdf` && call.headers.get('x-guest-token') === order.guestToken));
  const stranger = await createClient(base, { followRedirects: false }).get(`/bestelling/${order.id}/factuur.pdf`);
  assert.notStrictEqual(stranger.status, 200);
});

test('shop-API: account na een betaalde gastbestelling koppelt alleen die bestelling', async () => {
  const { base, api } = await setup();
  const { guest, order } = await guestOrder(base, api);
  assert.doesNotMatch((await guest.get(`/bestelling/${order.id}/`)).text, /Account maken\?/, 'onbetaald: geen aanbod');
  const early = await postForm(base, guest, `/bestelling/${order.id}/account`, { password: PW, password2: PW });
  assert.strictEqual(early.status, 303);
  assert.ok(!api.calls.some((call) => call.path === `shop/orders/${order.id}/account`), 'onbetaald: niets naar de API');
  Object.assign(order, { pay_status: 'betaald', paid_at: new Date().toISOString() });
  assert.match((await guest.get(`/bestelling/${order.id}/`)).text, /Account maken\?/);
  const mismatch = await postForm(base, guest, `/bestelling/${order.id}/account`, { password: PW, password2: 'anders' });
  assert.match(mismatch.text, /wachtwoorden zijn niet gelijk/);
  const made = await postForm(base, guest, `/bestelling/${order.id}/account`, { password: PW, password2: PW });
  assert.strictEqual(made.status, 303, made.text.slice(0, 300));
  assert.strictEqual(made.location, './?account=1');
  const call = api.calls.find((item) => item.path === `shop/orders/${order.id}/account`);
  assert.deepStrictEqual(call.body, { password: PW, password_confirmation: PW }, 'alleen het wachtwoord, naam en e-mail komen van de bestelling');
  assert.strictEqual(order.customer_id, [...api.accounts.values()][0].customerId, 'de bestelling hangt aan het nieuwe account');
  assert.ok([...guest.jar.keys()].includes('aquatech_shopsessie'), 'zonder te bevestigen adres meteen ingelogd');
  assert.match((await guest.get('/bestellingen/')).text, new RegExp(order.number));
});

test('shop-API: account na gastbestelling met te bevestigen adres of een bestaand adres', async () => {
  const { base, api } = await setup();
  api.state.pendingWithSession = true;
  const { guest, order } = await guestOrder(base, api);
  Object.assign(order, { pay_status: 'betaald', paid_at: new Date().toISOString() });
  const made = await postForm(base, guest, `/bestelling/${order.id}/account`, { password: PW, password2: PW });
  assert.strictEqual(made.status, 200);
  assert.match(made.text, /Je account is aangemaakt/);
  assert.ok(![...guest.jar.keys()].includes('aquatech_shopsessie'), 'onbevestigd: geen sessie');
  const second = await guestOrder(base, api);
  Object.assign(second.order, { pay_status: 'betaald', paid_at: new Date().toISOString() });
  const taken = await postForm(base, second.guest, `/bestelling/${second.order.id}/account`, { password: PW, password2: PW });
  assert.strictEqual(taken.status, 409);
  assert.match(taken.text, /al een account met dit e-mailadres/);
  assert.strictEqual(second.order.customer_id, null, 'nooit gekoppeld op e-mailadres');
});

/**
 * Maakt via de shop een account, maakt het in de nagebootste API zakelijk (met de gegeven velden) en logt opnieuw in met een
 * nieuwe browser, zodat de shop het account vers bij de API ophaalt.
 * @param {string} base Het adres van de app.
 * @param {object} api De nagebootste API.
 * @param {object} fields De velden van het account in de API (group, vatNumber, wholesale, wholesaleDiscountBp).
 * @returns {Promise<object>} De ingelogde client.
 */
async function businessShopper(base, api, fields) {
  await postForm(base, createClient(base), '/registreren/', { displayName: 'Jean Jardin', email: 'jean@jardin.example', password: PW, password2: PW, website: '' });
  Object.assign(api.accounts.get('jean@jardin.example'), { group: 'zakelijk', ...fields });
  const shopper = createClient(base);
  const login = await postForm(base, shopper, '/inloggen/', { login: 'jean@jardin.example', password: PW });
  assert.strictEqual(login.status, 303, login.text.slice(0, 300));
  return shopper;
}

test('shop-API: btw verlegd voor een zakelijke klant met goedgekeurd nummer in het buitenland; de API beslist en VIES ongeldig weigert', async () => {
  const { base, api, admin } = await setup();
  const zones = ['NL', 'BE'].map((country) => ({ country, tiers: [{ upToGrams: 2000, price: 12.1 }] }));
  const saved = await admin.put('/app/api/admin/settings', { shopShipping: { pickup: { enabled: true }, dpd: { enabled: true, defaultWeightGrams: 1000, zones } } });
  assert.strictEqual(saved.status, 200, JSON.stringify(saved.body));
  const shopper = await businessShopper(base, api, { vatNumber: 'BE0123456789' });
  await postForm(base, shopper, '/winkelwagen/', { action: 'add', code: 'SPR.1', qty: '2' });
  const belgian = { ...PERSON, email: 'jean@jardin.example', company: 'Jardin SA', street: 'Rue Haute 1', postcode: '1000', city: 'Brussel', country: 'BE', vatNumber: 'BE0123456789', paymentMethod: 'rekening' };

  const page = await shopper.get('/afrekenen/?country=BE');
  assert.match(page.text, /btw verlegd/i, 'het afrekenscherm toont btw verlegd');
  const placed = await postCheckout(base, shopper, belgian);
  assert.strictEqual(placed.status, 303, placed.text.slice(0, 500));
  const sent = api.calls.filter((call) => call.method === 'POST' && call.path === 'shop/orders').pop();
  assert.strictEqual(sent.body.vat_shift, true, 'de shop vraagt verleggen aan de API');
  const [order] = [...api.orders.values()];
  assert.strictEqual(order.vat_shifted, true);
  // 2 x 10,00 + 10,00 verzending, zonder btw.
  assert.strictEqual(order.total_incl_cents, 3000);
  const detail = await shopper.get(placed.location.replace(/^\.\./, ''));
  assert.match(detail.text, /Btw verlegd naar de afnemer \(btw-nummer BE0123456789\)/);

  // In Nederland nooit verlegd.
  await postForm(base, shopper, '/winkelwagen/', { action: 'add', code: 'SPR.1', qty: '1' });
  const dutch = await postCheckout(base, shopper, { ...PERSON, email: 'jean@jardin.example', company: 'Jardin SA', vatNumber: 'BE0123456789', paymentMethod: 'rekening' });
  assert.strictEqual(dutch.status, 303, dutch.text.slice(0, 500));
  assert.strictEqual(api.calls.filter((call) => call.method === 'POST' && call.path === 'shop/orders').pop().body.vat_shift, undefined);

  // VIES noemt het nummer ongeldig: de API weigert en de klant krijgt een melding, er komt geen bestelling.
  api.state.vies = 'ongeldig';
  await postForm(base, shopper, '/winkelwagen/', { action: 'add', code: 'SPR.1', qty: '1' });
  const refused = await postCheckout(base, shopper, belgian);
  assert.strictEqual(refused.status, 409);
  assert.match(refused.text, /niet geldig/);
  assert.strictEqual(api.orders.size, 2);
});

test('shop-API: groothandelsvenster met vlag en korting uit de API; opnieuw bestellen haalt de regels uit de API', async () => {
  const { base, api } = await setup();
  const plain = await businessShopper(base, api, {});
  assert.strictEqual((await plain.get('/groothandel/')).status, 404, 'zonder groothandelsvlag geen venster');
  Object.assign(api.accounts.get('jean@jardin.example'), { wholesale: true, wholesaleDiscountBp: 1000 });
  const shopper = createClient(base);
  await postForm(base, shopper, '/inloggen/', { login: 'jean@jardin.example', password: PW });

  const window = await shopper.get('/groothandel/');
  assert.strictEqual(window.status, 200);
  assert.match(window.text, /Sproeier Pro/);
  // Vaste korting 10% op 10,00 en de staffel uit de API (15% vanaf 20).
  assert.match(window.text, /9,00/);
  assert.match(window.text, /vanaf 20/);
  const ordered = await postForm(base, shopper, '/groothandel/', { action: 'bestellen', 'q:SPR.1': '5' });
  assert.strictEqual(ordered.status, 303);
  assert.match(ordered.location, /winkelwagen/);
  const placed = await postCheckout(base, shopper, { ...PERSON, email: 'jean@jardin.example', company: 'Jardin SA', paymentMethod: 'rekening' });
  assert.strictEqual(placed.status, 303, placed.text.slice(0, 500));
  const [order] = [...api.orders.values()];
  assert.strictEqual(order.lines[0].unit_excl_cents, 900, 'de API rekent de groothandelsprijs');

  const again = await postForm(base, shopper, '/groothandel/', { action: 'opnieuw', orderId: order.id });
  assert.strictEqual(again.status, 303, again.text.slice(0, 300));
  assert.match((await shopper.get('/winkelwagen/')).text, /Sproeier Pro/);
  assert.match((await shopper.get('/groothandel/')).text, new RegExp(order.number), 'recente bestellingen uit de API');
});

test('shop-API: een particuliere klant vraagt een zakelijk account aan via de API', async () => {
  const { base, api } = await setup();
  const shopper = createClient(base);
  await postForm(base, shopper, '/registreren/', { displayName: 'Els Bakker', email: 'els@bakker.example', password: PW, password2: PW, website: '' });
  const wrong = await postForm(base, shopper, '/account/zakelijk/', { companyName: 'Bakker BV', kvkNumber: '12', vatNumber: '', viesChoice: 'keep' });
  assert.strictEqual(wrong.status, 422);
  const asked = await postForm(base, shopper, '/account/zakelijk/', { companyName: 'Bakker BV', kvkNumber: '12345678', vatNumber: '', viesChoice: 'keep' });
  assert.strictEqual(asked.status, 303, asked.text.slice(0, 300));
  assert.strictEqual(api.accounts.get('els@bakker.example').businessRequested, true);
  assert.ok(api.calls.some((call) => call.path === 'shop/account/business-request' && /^sps_/.test(call.headers.get('x-shop-session') || '')), 'met de sessie van de klant');
  assert.match((await shopper.get('/account/')).text, /aanvraag voor een zakelijk account wordt beoordeeld/i);
});

test('shop-API: een zakelijke klant vraagt vanuit de winkelwagen een offerte aan via de API', async () => {
  const { base, api } = await setup();
  const shopper = await businessShopper(base, api, {});
  await postForm(base, shopper, '/winkelwagen/', { action: 'add', code: 'SPR.1', qty: '2' });
  assert.doesNotMatch((await shopper.get('/winkelwagen/')).text, /Offerte aanvragen/, 'onder het drempelbedrag geen knop');
  await postForm(base, shopper, '/winkelwagen/', { action: 'add', code: 'SPR.1', qty: '48' });
  assert.match((await shopper.get('/winkelwagen/')).text, /Offerte aanvragen/, 'de API zegt dat de wagen in aanmerking komt');

  const asked = await postForm(base, shopper, '/winkelwagen/offerte/', {});
  assert.strictEqual(asked.status, 303, asked.text.slice(0, 300));
  assert.match(asked.location, /offerte=ja/);
  assert.strictEqual(api.quoteRequests.length, 1);
  assert.deepStrictEqual(api.quoteRequests[0].lines, [{ code: 'SPR.1', qty: 50 }], 'alleen codes en aantallen, nooit prijzen');
  const sent = api.calls.filter((call) => call.path === 'shop/account/quote-requests').pop();
  assert.ok(!('customer_id' in sent.body), 'de klant komt uit de sessie, niet uit het formulier');
  // Nog een keer dezelfde wagen: de API geeft de eerdere offerte terug, er komt er geen tweede.
  await postForm(base, shopper, '/winkelwagen/offerte/', {});
  assert.strictEqual(api.quoteRequests.length, 1);
  assert.match((await shopper.get('/winkelwagen/?offerte=ja')).text, /offerteaanvraag is ontvangen/);
});

test('shop-API: het offerteformulier stuurt de projectgegevens mee en weigert een lege of verkeerde aanvraag niet', async () => {
  const { base, api } = await setup();
  const shopper = await businessShopper(base, api, {});
  await postForm(base, shopper, '/winkelwagen/', { action: 'add', code: 'SPR.1', qty: '50' });
  const cart = await shopper.get('/winkelwagen/');
  assert.match(cart.text, /href="offerte\/">Offerte aanvragen</, 'zakelijk: de knop opent het formulier');
  const form = await shopper.get('/winkelwagen/offerte/');
  assert.strictEqual(form.status, 200);
  assert.match(form.text, /name="wish_date"/);
  assert.match(form.text, /name="ofa_number"/);

  const asked = await postForm(base, shopper, '/winkelwagen/offerte/', { name: 'Villa Nunspeet', wish_date: '2099-01-01', address: 'Tuinweg 1', remark: 'Graag snel', ofa_number: 'OFA-1', unknown: 'x' });
  assert.strictEqual(asked.status, 303, asked.text.slice(0, 300));
  assert.match(asked.location, /offerte=ja/);
  assert.deepStrictEqual(api.quoteRequests[0].project, { name: 'Villa Nunspeet', wish_date: '2099-01-01', address: 'Tuinweg 1', remark: 'Graag snel', ofa_number: 'OFA-1' }, 'alleen bekende velden');
  assert.deepStrictEqual(api.quoteRequests[0].lines, [{ code: 'SPR.1', qty: 50 }]);
});

test('shop-API: een mislukte offerteaanvraag geeft een duidelijke melding op de winkelwagen', async () => {
  const { base, api } = await setup();
  const shopper = await businessShopper(base, api, {});
  await postForm(base, shopper, '/winkelwagen/', { action: 'add', code: 'SPR.1', qty: '50' });
  api.state.quoteRequestDown = 429;
  const limited = await postForm(base, shopper, '/winkelwagen/offerte/', {});
  assert.match(limited.location, /offerte=limiet/);
  assert.match((await shopper.get('/winkelwagen/?offerte=limiet')).text, /vandaag al veel offertes aangevraagd/);
  api.state.quoteRequestDown = 500;
  const failed = await postForm(base, shopper, '/winkelwagen/offerte/', {});
  assert.match(failed.location, /offerte=fout/);
  assert.match((await shopper.get('/winkelwagen/?offerte=fout')).text, /offerteaanvraag is niet gelukt/);
  assert.doesNotMatch((await shopper.get('/winkelwagen/?offerte=%3Cscript%3E')).text, /offerteaanvraag is niet gelukt|&lt;script/);
  assert.strictEqual(api.quoteRequests.length, 0);
});

test('shop-API: artikel zonder eigen categorie staat onder zijn oude webshopcategorie (alleen weergave, TAK-0005)', () => {
  const { catalogFromFeed } = require('../src/webshop/api-storefront-data');
  const { DEFAULT_TREE } = require('../src/webshop/category-tree');
  const product = {
    id: ARTICLE_ID, code: 'DR.1', name: 'Druppelaar', unit: 'st', group_id: null, sub_values: {}, vat_rate: 21, aliases: [], ean: '',
    stock: { managed: false, available: null }, image: null, description: '', specifications: [], packagings: [], documents: [],
    price: { excl_cents: 100, incl_cents: 121, regular_incl_cents: null }, business: { excl_cents: 100, incl_cents: 121, list_excl_cents: 100, category_discount_bp: 0 },
    wholesale: { pack_size: 1, minimum: 1, tiers: [] }, delivery: { rules: [], lead_days: null, supplier_lead_days: null, expected_on: null },
  };
  const catalog = catalogFromFeed({ categories: [], groups: [], payments: { online: false },
    articles: [{ ...product, category_id: null, legacy_category_names: ['Druppelaars & toebehoren'] }] }, DEFAULT_TREE);
  assert.strictEqual(catalog.products[0].categoryName, 'Druppelaars & toebehoren');
  const without = catalogFromFeed({ categories: [], groups: [], payments: { online: false }, articles: [{ ...product, category_id: null }] }, DEFAULT_TREE);
  assert.notStrictEqual(without.products[0].categoryName, 'Druppelaars & toebehoren', 'zonder oude namen blijft het Overig');
});

test('shop-API: inhoud van de startpagina, pagina\'s en geüploade afbeeldingen komen uit de API (ADR 0138)', async () => {
  const { base, api } = await setup();
  api.state.content = {
    site: { hero: { image: `media:${CONTENT_IMAGE_ID}`, title: 'Voorjaarsactie beregening', text: '', button: '', link: '' } },
    menu: null,
    pages: [{ slug: 'over-ons-test', title: 'Over ons test', order: 0, blocks: [{ type: 'text', html: '<p>Welkom<script>alert(1)</script></p>' }] }],
  };
  const visitor = createClient(base);
  const home = await visitor.get('/');
  assert.strictEqual(home.status, 200);
  assert.match(home.text, /Voorjaarsactie beregening/, 'hero-titel uit de API');
  assert.match(home.text, new RegExp(`media/${CONTENT_IMAGE_ID}`), 'afbeelding verwijst naar de eigen media-route');
  assert.ok(api.calls.some((call) => call.path === 'shop/content'), 'inhoud opgevraagd');
  const image = await fetch(`${base}/media/${CONTENT_IMAGE_ID}`);
  assert.strictEqual(image.status, 200);
  assert.strictEqual(image.headers.get('content-type'), 'image/webp');
  assert.strictEqual(Buffer.from(await image.arrayBuffer()).toString(), 'webp-bytes');
  assert.strictEqual((await fetch(`${base}/media/44444444-4444-4444-8444-444444444444`)).status, 404, 'onbekende afbeelding');
});

test('shop-API: een pagina uit de API wordt opnieuw gesaneerd', async () => {
  const { base, api } = await setup();
  api.state.content = { site: null, menu: null, pages: [{ slug: 'over-ons-test', title: 'Over ons test', blocks: [{ type: 'text', html: '<p>Welkom<script>alert(1)</script><img src=x onerror=alert(2)></p>' }] }] };
  const page = await createClient(base).get('/pagina/over-ons-test/');
  assert.strictEqual(page.status, 200);
  assert.match(page.text, /Welkom/);
  assert.doesNotMatch(page.text, /alert\(1\)|onerror/);
});

test('shop-API: lijst- en productpagina tonen de keuzelijst Verpakking uit de feed van de API (TAK-0010)', async () => {
  const { base, api } = await setup();
  api.state.packagings = [{
    code: 'DOOS', name: 'Doos', factor: 10, audience: 'iedereen', ean: null, sale_price_cents: null, business_price_cents: null,
    price: { excl_cents: 9000, incl_cents: 10890 }, business: { excl_cents: 9000, incl_cents: 10890 },
  }];
  const visitor = createClient(base);
  const list = await visitor.get('/zoeken/?q=Sproeier');
  assert.match(list.text, /<label>Verpakking<select name="p" data-pack-select>/, 'kaart in de lijst heeft de keuzelijst');
  const product = await visitor.get(await productPath(visitor));
  assert.match(product.text, /<label>Verpakking<select/, 'productpagina heeft de keuzelijst');
});

test('shop-API: a business-only packaging is hidden for a guest but shown to staff, labelled (TAK-0135)', async () => {
  const { base, api } = await setup();
  api.state.packagings = [{
    code: 'DOOS', name: 'Doos', factor: 12, audience: 'zakelijk', ean: null, sale_price_cents: null, business_price_cents: null,
    price: null, business: { excl_cents: 9000, incl_cents: 10890 },
  }];
  const guest = await fetch(`${base}/zoeken/?q=Sproeier`).then((response) => response.text());
  assert.doesNotMatch(guest, /data-pack-select/, 'a guest does not see a business-only packaging');
  const staff = await fetch(`${base}/zoeken/?q=Sproeier`, { headers: { cookie: 'XSRF-TOKEN=abc; app-sessie=medewerker' } }).then((response) => response.text());
  assert.match(staff, /<label>Verpakking<select name="p" data-pack-select>/, 'staff sees the picker');
  assert.match(staff, /data-stock="in" disabled>Doos \(alleen zakelijk\) \(12 st\)/, 'the choice says it is for business customers only and cannot be picked');
  const path = (staff.match(/href="(?:\.\.\/)+(product\/[^"]+\/)"/) || [])[1];
  assert.ok(path, 'product link on the search page');
  const product = await fetch(`${base}/${path}`, { headers: { cookie: 'XSRF-TOKEN=abc; app-sessie=medewerker' } }).then((response) => response.text());
  assert.match(product, /disabled>Doos \(alleen zakelijk\)/, 'the product page shows it as display-only');
  const packPage = await fetch(`${base}/${path}doos/`, { headers: { cookie: 'XSRF-TOKEN=abc; app-sessie=medewerker' } });
  assert.strictEqual(packPage.status, 404, 'a staff-only packaging has no own page to order from');
});

test('shop-API: medewerker die in de app is ingelogd ziet de knop Beheer in de shop, zonder shopaccount', async () => {
  const { base, api } = await setup();
  const adminLink = /<a class="shop-action shop-admin" href="app\/" title="Naar het beheer">/;
  /**
   * De startpagina van de shop met de opgegeven cookies.
   * @param {string} cookie De cookiekop, of leeg.
   * @returns {Promise<string>} De html.
   */
  const visit = (cookie) => fetch(`${base}/`, { headers: cookie ? { cookie } : {} }).then((response) => response.text());
  assert.doesNotMatch(await visit(''), adminLink, 'bezoeker zonder cookies: geen knop');
  assert.ok(!api.calls.some((call) => call.path === 'shop/staff'), 'zonder cookie van de app wordt de API niet gevraagd');
  assert.match(await visit('XSRF-TOKEN=abc; app-sessie=medewerker'), adminLink, 'ingelogd in de app als medewerker: knop');
  const asked = api.calls.filter((call) => call.path === 'shop/staff').pop();
  assert.ok(asked.headers.get('cookie').includes('app-sessie=medewerker'), 'de cookies van de app gaan mee');
  assert.doesNotMatch(await visit('XSRF-TOKEN=abc; app-sessie=klant'), adminLink, 'ingelogd als klant: geen knop');
  const shopCookie = await visit('XSRF-TOKEN=abc; aquatech_shopsessie=sps_abcdefghijklmnopqrstuvwxyz; app-sessie=geen');
  assert.doesNotMatch(shopCookie, adminLink);
  const last = api.calls.filter((call) => call.path === 'shop/staff').pop();
  assert.ok(!/aquatech_/.test(last.headers.get('cookie')), 'de cookies van de shop zelf gaan niet mee');
});

test('shop-API: een klant die in de shop is ingelogd krijgt de knop Beheer niet, ook niet met een medewerkerssessie van de app in dezelfde browser (TAK-0170)', async () => {
  const { base } = await setup();
  const adminLink = /<a class="shop-action shop-admin" href="app\/" title="Naar het beheer">/;
  const shopper = createClient(base);
  await postForm(base, shopper, '/registreren/', { displayName: 'Els Bakker', email: 'els@bakker.example', password: PW, password2: PW, website: '' });
  const shopCookie = [...shopper.jar.entries()].map(([name, value]) => `${name}=${value}`).join('; ');
  assert.ok(shopCookie.includes('aquatech_shopsessie'), 'de klant is ingelogd in de shop');
  const html = await fetch(`${base}/`, { headers: { cookie: `${shopCookie}; XSRF-TOKEN=abc; app-sessie=medewerker` } }).then((response) => response.text());
  assert.doesNotMatch(html, adminLink, 'shopklant met een medewerkerssessie in dezelfde browser: geen knop');
});

test('shop-API: registreren, wachtwoord vergeten en gastafrekenen sturen lokveld en invultijd naar de API (TAK-0063)', async () => {
  const { base, api } = await setup();
  const shopper = createClient(base);
  /**
   * Het moment uit het verborgen veld `opened` van een pagina.
   * @param {string} html De pagina.
   * @returns {string} Het moment in milliseconden.
   */
  const stampOf = (html) => {
    const found = html.match(/name="opened" value="(\d+)"/);
    assert.ok(found, 'het formulier heeft een verborgen veld met het moment van maken');
    return found[1];
  };
  /**
   * Een moment van vijf seconden geleden: het formulier is dan rustig ingevuld.
   * @returns {string} Het moment in milliseconden.
   */
  const fiveSecondsAgo = () => String(Date.now() - 5000);

  stampOf((await shopper.get('/registreren/')).text);
  stampOf((await shopper.get('/wachtwoord-vergeten/')).text);

  const registered = await postForm(base, shopper, '/registreren/', { displayName: 'Els Bakker', email: 'els@bakker.example', password: PW, password2: PW, website: '', opened: fiveSecondsAgo() });
  assert.strictEqual(registered.status, 303, registered.text.slice(0, 300));
  const register = api.calls.find((call) => call.method === 'POST' && call.path === 'shop/account/register');
  assert.strictEqual(register.body.website, '');
  assert.ok(register.body.form_ms >= 5000 && register.body.form_ms < 60000, `invultijd ${register.body.form_ms}`);

  await postForm(base, createClient(base), '/wachtwoord-vergeten/', { email: 'els@bakker.example', opened: fiveSecondsAgo() });
  const forgot = api.calls.find((call) => call.method === 'POST' && call.path === 'shop/account/password/forgot');
  assert.strictEqual(forgot.body.website, '');
  assert.ok(forgot.body.form_ms >= 5000 && forgot.body.form_ms < 60000);

  // Zonder veld (bijvoorbeeld een bot die de pagina niet opende) gaat invultijd 0 naar de API, die het formulier weigert.
  await postForm(base, createClient(base), '/wachtwoord-vergeten/', { email: 'els@bakker.example' });
  const without = api.calls.filter((call) => call.path === 'shop/account/password/forgot').pop();
  assert.strictEqual(without.body.form_ms, 0);
});

test('shop-API: zoektermen zonder resultaat, funnelstappen en voorraadmeldingen gaan naar de API, niet naar de oude database (TAK-0130)', async () => {
  const { base, api } = await setup();
  const client = createClient(base);
  await client.get('/zoeken/?q=bestaatniet123');
  const path = await productPath(client);
  await client.get(path);
  await postForm(base, client, '/winkelwagen/', { action: 'add', code: 'SPR.1', qty: '1' });
  await client.get('/winkelwagen/');
  // De tellers gaan zonder wachten weg: even laten lopen.
  await new Promise((resolve) => setTimeout(resolve, 50));
  assert.deepStrictEqual(api.insights.searchMisses, ['bestaatniet123']);
  assert.ok(api.insights.events.includes('product'), 'productpagina geteld in de API');
  assert.ok(api.insights.events.includes('cart'), 'winkelwagen geteld in de API');
  assert.ok(api.insights.events.every((step) => ['product', 'cart_add', 'cart', 'checkout', 'checkout_login'].includes(step)), 'alleen stappen die de shop zelf telt');
});

test('shop-API: een voorraadmelding bij een uitverkocht artikel gaat naar de API (TAK-0130)', async () => {
  const { base, api } = await setup();
  api.state.soldOut = true;
  const client = createClient(base);
  const path = await productPath(client);
  const sold = await client.get(path);
  assert.match(sold.text, /class="stock-alert"/);
  const posted = await postForm(base, client, '/voorraadmelding/', { code: 'SPR.1', email: 'wacht@voorbeeld.nl', website: '' });
  assert.strictEqual(posted.status, 303);
  assert.match(posted.location, /melding=ja/);
  assert.deepStrictEqual(api.insights.stockAlerts, [{ code: 'SPR.1', email: 'wacht@voorbeeld.nl' }]);
});

/**
 * Een verzendklasse zoals de API hem geeft (TAK-0080): tarief 15,00 excl. btw, gratis vanaf 100,00 excl. btw, toeslag
 * Waddeneilanden 5,00 op Texel (postcode 1791-1797).
 * @param {{ blocked?: boolean }} [options] blocked = de klasse is Alleen afhalen.
 * @returns {Function} De functie voor state.shippingClass.
 */
const classOf = ({ blocked = false } = {}) => (body) => {
  const island = /^179[1-7]/.test(String(body.postcode || '').replace(/\s/g, ''));
  const subtotal = (body.lines || []).reduce((sum, line) => sum + line.qty * 1000, 0);
  const free = subtotal >= 10000;
  const surcharge = island ? 500 : 0;
  return {
    active: (body.country || 'NL') === 'NL', class: { id: 'k1', name: blocked ? 'Alleen afhalen' : 'Doos/rol' }, rate_cents: 1500, free_from_cents: 10000, free,
    remaining_cents: free ? 0 : 10000 - subtotal, shipping_excl_cents: free ? 0 : 1500, island: island ? 'texel' : null, island_surcharge_cents: surcharge,
    total_excl_cents: (free ? 0 : 1500) + surcharge, delivery_possible: !blocked, blocked_reason: blocked ? 'alleen_afhalen' : null, blocked_articles: blocked ? ['Sproeier Pro'] : [],
  };
};

test('shop-API: verzendklassen uit de API bepalen de bezorgkosten, met postcode voor de Waddeneilanden (TAK-0080)', async () => {
  const { base, api } = await setup();
  api.state.shippingClass = classOf();
  const shopper = createClient(base);
  await postForm(base, shopper, '/winkelwagen/', { action: 'add', code: 'SPR.1', qty: '2' });
  const cart = await shopper.get('/winkelwagen/');
  assert.match(cart.text, /Nog <strong>€\s?96,80<\/strong> tot gratis bezorging/, 'resterend bedrag uit de klasse (80,00 excl. = 96,80 incl.)');
  const placed = await postCheckout(base, shopper, { ...PERSON, guest: 'ja', paymentMethod: 'online' });
  assert.strictEqual(placed.status, 303, placed.text.slice(0, 500));
  const [order] = [...api.orders.values()];
  assert.strictEqual(order.shipping_excl_cents, 1500, 'tarief van de klasse, niet uit shipping.js');
  const priced = api.calls.filter((call) => call.path === 'shop/prices').pop();
  assert.deepStrictEqual({ country: priced.body.country, postcode: priced.body.postcode }, { country: 'NL', postcode: '8071 AB' }, 'land en postcode van de aflevering naar de API');

  const islander = createClient(base);
  await postForm(base, islander, '/winkelwagen/', { action: 'add', code: 'SPR.1', qty: '2' });
  const texel = await postCheckout(base, islander, { ...PERSON, postcode: '1791 AB', city: 'Den Burg', addressManual: 'ja', guest: 'ja', paymentMethod: 'online' });
  assert.strictEqual(texel.status, 303, texel.text.slice(0, 500));
  assert.strictEqual([...api.orders.values()].pop().shipping_excl_cents, 2000, 'toeslag Waddeneilanden erbij');

  const abroad = createClient(base);
  await postForm(base, abroad, '/winkelwagen/', { action: 'add', code: 'SPR.1', qty: '2' });
  const overview = await postForm(base, abroad, '/afrekenen/', { ...PERSON, country: 'BE', guest: 'ja', paymentMethod: 'online', action: 'update' });
  assert.doesNotMatch(overview.text, /18,15/, 'buiten Nederland geen klassentarief');
  api.state.shippingClass = null;
});

test('shop-API: een verzendklasse Alleen afhalen sluit bezorgen uit; afhalen kan wel (TAK-0080)', async () => {
  const { base, api } = await setup();
  api.state.shippingClass = classOf({ blocked: true });
  const shopper = createClient(base);
  await postForm(base, shopper, '/winkelwagen/', { action: 'add', code: 'SPR.1', qty: '1' });
  const page = await postForm(base, shopper, '/afrekenen/', { ...PERSON, guest: 'ja', paymentMethod: 'online', action: 'update' });
  assert.match(page.text, /Sproeier Pro kun je alleen afhalen/);
  const delivery = await postCheckout(base, shopper, { ...PERSON, guest: 'ja', paymentMethod: 'online' });
  assert.strictEqual(delivery.status, 400, 'bezorgen geweigerd');
  assert.strictEqual(api.orders.size, 0);
  const pickup = await postCheckout(base, shopper, { ...PERSON, guest: 'ja', paymentMethod: 'online', shippingMethod: 'ophalen' });
  assert.strictEqual(pickup.status, 303, pickup.text.slice(0, 500));
  assert.strictEqual([...api.orders.values()][0].shipping_excl_cents, 0);
  api.state.shippingClass = null;
});
