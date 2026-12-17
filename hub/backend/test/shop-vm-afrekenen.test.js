// Checkout and the order page in the new shop (ADR 0154, Melding: TAK-0179). Laravel fetches the view model of these pages from
// the internal address /__shop-vm/ and hands the forms (checkout, account after a guest order) unchanged to that address.
// The same rules as on the public addresses: only with the header X-Shop-View-Model, a form from another site is refused,
// a guest sees only their own order, and an error shows the form again (as model, or as the old page with the switch off).
const test = require('node:test');
const assert = require('node:assert');
const { setup, PERSON } = require('./helpers/webshop-world');
const { createClient, postForm } = require('./helpers/http-client');

const MODEL = { 'X-Shop-View-Model': '1' };
const HTML = { 'X-Shop-View-Model': 'html' };

/**
 * A new anonymous browser with two sprinklers in the cart.
 * @param {object} world The test setup.
 * @returns {Promise<object>} The client.
 */
async function visitor(world) {
  const client = createClient(world.base, { followRedirects: false });
  await postForm(world.base, client, '/winkelwagen/', { action: 'add', code: 'BUS', qty: '2' });
  return client;
}

/**
 * Checks out as a guest through the internal address, as Laravel hands the form on: first the total, then place.
 * @param {object} world The test setup.
 * @param {object} client The visitor.
 * @returns {Promise<{ status: number, location: string, text: string }>} The answer to placing.
 */
async function placeInternally(world, client) {
  const fields = { ...PERSON, guest: 'ja', paymentMethod: 'online' };
  const overview = await postForm(world.base, client, '/__shop-vm/afrekenen/', { ...fields, action: 'update' }, MODEL);
  assert.strictEqual(overview.status, 200, overview.text);
  const total = /"expectedTotal":"([^"]+)"/.exec(overview.text);
  assert.ok(total, 'the model holds the shown total');
  return postForm(world.base, client, '/__shop-vm/afrekenen/', { terms: 'ja', ...fields, expectedTotal: total[1] }, MODEL);
}

test('intern afrekenadres: alleen met de kop, en dezelfde pagina als het gewone adres', async () => {
  const world = await setup({ mollie: true });
  const client = await visitor(world);
  assert.strictEqual((await client.get('/__shop-vm/afrekenen/')).status, 404);
  assert.strictEqual((await postForm(world.base, client, '/__shop-vm/afrekenen/', { ...PERSON, guest: 'ja' })).status, 404);

  const wall = await client.get('/__shop-vm/afrekenen/', MODEL);
  assert.strictEqual(wall.status, 200);
  assert.strictEqual(wall.headers.get('x-shop-view-model'), '1');
  assert.strictEqual(wall.body.page.kind, 'checkout-login');
  assert.strictEqual(wall.body.page.guestAllowed, true);
  assert.strictEqual(wall.body.head.noindex, true);
  const form = await client.get('/__shop-vm/afrekenen/?gast=1', MODEL);
  assert.strictEqual(form.body.page.kind, 'checkout');
  assert.deepStrictEqual(form.body.scripts, ['adres.js', 'afrekenen.js']);
  assert.match(form.headers.get('cache-control') || '', /no-store|private/);
  // Without a cart the internal address also sends back to the cart (relative: the visitor is on /afrekenen/).
  const empty = await createClient(world.base, { followRedirects: false }).get('/__shop-vm/afrekenen/?gast=1', MODEL);
  assert.strictEqual(empty.status, 302);
  assert.strictEqual(empty.location, '../winkelwagen/');
});

test('intern afrekenformulier: plaatst de bestelling, weigert een andere site en toont fouten opnieuw', async () => {
  const world = await setup({ mollie: true });
  const client = await visitor(world);

  const foreign = await postForm(world.base, client, '/__shop-vm/afrekenen/', { ...PERSON, guest: 'ja', terms: 'ja' }, { ...MODEL, 'sec-fetch-site': 'cross-site' });
  assert.strictEqual(foreign.status, 403);

  // Not placeable (no shown total): the form again, as model with the page's status, everything still filled in.
  const refused = await postForm(world.base, client, '/__shop-vm/afrekenen/', { ...PERSON, guest: 'ja', paymentMethod: 'online' }, MODEL);
  assert.ok(refused.status < 500, refused.text);
  const model = JSON.parse(refused.text);
  assert.strictEqual(model.page.kind, 'checkout');
  assert.ok(model.page.error, 'the model holds the error');
  assert.match(refused.text, /els@bakker\.example/);
  // With the switch off Laravel asks for the old page: the same error as HTML.
  const old = await postForm(world.base, client, '/__shop-vm/afrekenen/', { ...PERSON, guest: 'ja', paymentMethod: 'online' }, HTML);
  assert.strictEqual(old.status, refused.status);
  assert.match(old.text, /<!doctype html>/i);
  assert.match(old.text, /name="expectedTotal"/);

  const placed = await placeInternally(world, client);
  assert.strictEqual(placed.status, 303, placed.text);
  const match = /^\.\.\/bestelling\/([0-9a-f-]{36})\/\?bedankt=1&betalen=1$/.exec(placed.location);
  assert.ok(match, placed.location);
  assert.ok([...client.jar.keys()].some((name) => /gastbestelling/.test(name)), 'the guest gets the cookie of the order');

  // The thank-you page: only this guest sees the order, another visitor gets a neutral page without data.
  const own = await client.get(`/__shop-vm/bestelling/${match[1]}/?bedankt=1`, MODEL);
  assert.strictEqual(own.status, 200);
  assert.strictEqual(own.body.page.kind, 'order');
  assert.strictEqual(own.body.page.id, match[1]);
  // With ?betalen=1 (just ordered, not paid yet) the page moves on to the payment page by itself, like the old one.
  const pay = await client.get(`/__shop-vm/bestelling/${match[1]}/?bedankt=1&betalen=1`, MODEL);
  assert.strictEqual(pay.body.refresh, 'betalen/');
  const other = await (await visitor(world)).get(`/__shop-vm/bestelling/${match[1]}/`, MODEL);
  assert.strictEqual(other.body.page.kind, 'guest-no-access');
  assert.doesNotMatch(other.text, /Els Bakker|els@bakker|Tuinstraat/);
  assert.strictEqual((await client.get(`/__shop-vm/bestelling/${match[1]}/`)).status, 404);

  // The account form after a guest order: internal only with the header, and only once the order is paid (here it is not).
  assert.strictEqual((await postForm(world.base, client, `/__shop-vm/bestelling/${match[1]}/account/`, { password: 'Tuin-Plan-2026!' })).status, 404);
  const early = await postForm(world.base, client, `/__shop-vm/bestelling/${match[1]}/account/`, { password: 'Tuin-Plan-2026!' }, MODEL);
  assert.strictEqual(early.status, 303);
  assert.strictEqual(early.location, './');
});

test('planner sign-up: internal address answers the account view model, the form re-renders as model or old page', async () => {
  const world = await setup();
  const client = createClient(world.base, { followRedirects: false });
  assert.strictEqual((await client.get('/__shop-vm/planner/?account=1')).status, 404);
  const page = await client.get('/__shop-vm/planner/?account=1', MODEL);
  assert.strictEqual(page.status, 200);
  assert.strictEqual(page.body.page.kind, 'planner');
  assert.strictEqual(page.body.head.noindex, true);
  // Without ?account=1 the storefront still goes straight into the planner (relative to /planner/ of the visitor).
  const straight = await client.get('/__shop-vm/planner/', MODEL);
  assert.strictEqual(straight.status, 302);
  assert.strictEqual(straight.location, '../app/beregening/?tekenen');

  assert.strictEqual((await postForm(world.base, client, '/__shop-vm/planner/', { displayName: 'Jan' })).status, 404);
  assert.strictEqual((await postForm(world.base, client, '/__shop-vm/planner/', { displayName: 'Jan' }, { ...MODEL, 'sec-fetch-site': 'cross-site' })).status, 403);
  const refused = await postForm(world.base, client, '/__shop-vm/planner/', { displayName: 'Jan "de" Vries', email: 'geen-adres', password: 'kort', website: '' }, MODEL);
  assert.ok(refused.status >= 400 && refused.status < 500, refused.text);
  const model = JSON.parse(refused.text);
  assert.strictEqual(model.page.kind, 'planner');
  assert.ok(model.page.error);
  assert.strictEqual(model.page.displayName, 'Jan "de" Vries');
  const old = await postForm(world.base, client, '/__shop-vm/planner/', { displayName: 'Jan', email: 'geen-adres', password: 'kort', website: '' }, HTML);
  assert.strictEqual(old.status, refused.status);
  assert.match(old.text, /Account maken en naar de planner/);
});
