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
const { createShopApiFake, SHOP_KEY, SHOP_API_URL, ARTICLE_ID, IMAGE_HASH, DOCUMENT_ID } = require('./helpers/shop-api-fake');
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

test('shop-API: levermethoderegels en levertijd komen uit de API (ADR 0083), niet uit de eigen database', async () => {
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
