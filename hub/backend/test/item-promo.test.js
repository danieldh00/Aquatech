// Tijdelijke prijsaanpassing per artikel (TAK-0013): de regels, de catalogus, de beheer-API en de winkelwagenprijs voor
// particulier en zakelijk (korting over de brutoprijs, vangnet op de actieprijs).
const test = require('node:test');
const { after } = test;
const assert = require('node:assert');
const { createApp } = require('../src/server');
const { openDb } = require('../src/database/db');
const { createStore } = require('../src/platform/store');
const ItemPromo = require('../src/artikelen/item-promo');
const { buildCatalog } = require('../src/webshop/storefront-data');
const { DEFAULT_TREE } = require('../src/webshop/category-tree');
const { createLogin, createClient, listen, postForm, postCheckout } = require('./helpers/http-client');

const SECRET = 'f'.repeat(64);
const PW = 'Tuin-Plan-2026!';
const servers = [];
after(() => { for (const server of servers) server.close(); });

const COMPANY = { companyName: 'Bouwbedrijf Vos BV', kvkNumber: '12345678', vatNumber: 'NL123456789B01' };
const PICKUP = { name: 'Pieter', company: '', email: 'pieter@voorbeeld.nl', phone: '', street: '', postcode: '', city: '', note: '', shippingMethod: 'ophalen', country: 'NL', action: 'place', paymentMethod: 'rekening' };
const CHILD = { slug: 'driptape-koppelingen', name: 'Driptape koppelingen' };

test('regels: opschonen, datums, stand en prijs', () => {
  assert.deepStrictEqual(ItemPromo.sanitizePromo(null), { promo: null });
  assert.deepStrictEqual(ItemPromo.sanitizePromo({ direction: 'omlaag', kind: 'pct', value: '' }), { promo: null });
  assert.deepStrictEqual(ItemPromo.sanitizePromo({ direction: 'omlaag', kind: 'pct', value: '20', from: '2026-12-01', until: '2026-12-31' }).promo, { kind: 'pct', value: -20, from: '2026-12-01', until: '2026-12-31' });
  assert.deepStrictEqual(ItemPromo.sanitizePromo({ direction: 'omhoog', kind: 'amount', value: 2.5 }).promo, { kind: 'amount', value: 2.5, from: null, until: null });
  assert.strictEqual(ItemPromo.sanitizePromo({ direction: 'omlaag', kind: 'pct', value: 100 }).field, 'promoValue');
  assert.strictEqual(ItemPromo.sanitizePromo({ direction: 'omlaag', kind: 'pct', value: 0 }).field, 'promoValue');
  assert.strictEqual(ItemPromo.sanitizePromo({ direction: 'weg', kind: 'pct', value: 5 }).field, 'promoDirection');
  assert.strictEqual(ItemPromo.sanitizePromo({ direction: 'omlaag', kind: 'x', value: 5 }).field, 'promoKind');
  assert.strictEqual(ItemPromo.sanitizePromo({ direction: 'omlaag', kind: 'pct', value: 5, from: '2026-02-30' }).field, 'promoFrom');
  assert.strictEqual(ItemPromo.sanitizePromo({ direction: 'omlaag', kind: 'pct', value: 5, from: '2026-02-01', until: '2026-01-01' }).field, 'promoUntil');
  const promo = { kind: 'pct', value: -20, from: '2026-12-10', until: '2026-12-20' };
  assert.deepStrictEqual(['2026-12-09', '2026-12-10', '2026-12-20', '2026-12-21'].map((day) => ItemPromo.statusOf(promo, day)), ['gepland', 'actief', 'actief', 'verlopen']);
  assert.strictEqual(ItemPromo.statusOf({ kind: 'pct', value: 5, from: null, until: null }, '2030-01-01'), 'actief');
  assert.deepStrictEqual(ItemPromo.applyTo(100, promo, '2026-12-15'), { priceExcl: 80, active: true, lowered: true, percent: 20 });
  assert.deepStrictEqual(ItemPromo.applyTo(100, promo, '2026-12-25'), { priceExcl: 100, active: false, lowered: false, percent: 0 });
  assert.deepStrictEqual(ItemPromo.applyTo(100, { kind: 'amount', value: 10, from: null, until: null }, '2026-12-15'), { priceExcl: 110, active: true, lowered: false, percent: 0 });
  assert.strictEqual(ItemPromo.applyTo(5, { kind: 'amount', value: -50, from: null, until: null }, '2026-12-15').priceExcl, 0.01, 'nooit nul of negatief');
  assert.strictEqual(ItemPromo.capBusiness(90, { priceExcl: 80, lowered: true }), 80);
  assert.strictEqual(ItemPromo.capBusiness(70, { priceExcl: 80, lowered: true }), 70);
  assert.strictEqual(ItemPromo.capBusiness(90, { priceExcl: 120, lowered: false }), 90, 'een verhoging raakt zakelijk niet');
});

test('catalogus: verlaging toont aanbieding, verhoging niet; zakelijk over brutoprijs met vangnet', () => {
  const base = { unit: 'st', on_hand: 5, vat_rate: 21, categories: JSON.stringify([CHILD.name]), promo_from: null, promo_until: null };
  const rows = [
    { ...base, id: 'a', code: 'A', name: 'Actie', sale_price: 41.281, promo_kind: 'pct', promo_value: -20 },
    { ...base, id: 'b', code: 'B', name: 'Hoger', sale_price: 10, promo_kind: 'pct', promo_value: 10 },
    { ...base, id: 'c', code: 'C', name: 'Gepland', sale_price: 10, promo_kind: 'pct', promo_value: -50, promo_from: '2999-01-01' },
    { ...base, id: 'd', code: 'D', name: 'Zonder', sale_price: 10, promo_kind: '', promo_value: null },
  ];
  const catalog = buildCatalog(rows, new Map(), DEFAULT_TREE, { rules: [{ categorySlug: CHILD.slug, discountPct: 25 }] });
  const byCode = new Map(catalog.products.map((product) => [product.code, product]));
  const actie = byCode.get('A');
  assert.strictEqual(actie.priceIncl, 39.96);
  assert.deepStrictEqual(actie.promo, { percent: 20, regularIncl: 49.95, saveIncl: 9.99, regularExcl: 41.28, saveExcl: 8.26 });
  assert.strictEqual(actie.priceBusiness, 30.96, '25% over de brutoprijs 41,28 is lager dan de actieprijs 33,02');
  assert.strictEqual(byCode.get('B').priceIncl, 13.31);
  assert.strictEqual(byCode.get('B').promo, null);
  assert.strictEqual(byCode.get('B').priceBusiness, 7.5, 'zakelijk rekent over 10, niet over 11');
  assert.strictEqual(byCode.get('C').priceIncl, 12.1);
  assert.strictEqual(byCode.get('C').promo, null);
  const small = buildCatalog([{ ...base, id: 'e', code: 'E', name: 'Kleine korting', sale_price: 41.281, promo_kind: 'pct', promo_value: -20 }], new Map(), DEFAULT_TREE, { rules: [{ categorySlug: CHILD.slug, discountPct: 5 }] });
  assert.strictEqual(small.products[0].priceBusiness, 33.02, 'vangnet: nooit meer dan de actieprijs (5% geeft 39,22)');
});

/**
 * Zet een wereld op met een beheerder en één artikel.
 * @returns {Promise<object>} base, admin, shopper en het artikel-id.
 */
async function setup() {
  const db = openDb();
  const store = createStore(db);
  const main = store.ensureTenant().id;
  await store.createAccount(main, { username: 'baas', displayName: 'Baas', role: 'beheerder', password: PW }, { platformAdmin: true });
  const { server, base } = await listen(createApp({ env: { MULTITENANCY: '1' }, secret: SECRET, db }));
  servers.push(server);
  const admin = await createLogin(base, { password: PW })('baas');
  assert.strictEqual((await admin.put('/app/api/admin/settings', { storefront: true, shopOrdering: true })).status, 200);
  const made = await admin.post('/app/api/stock/items', { code: 'ACT1', name: 'Actie-artikel', unit: 'st', onHand: 100, salePrice: 100, vatRate: 21 });
  assert.strictEqual(made.status, 201, JSON.stringify(made.body));
  db.prepare('INSERT INTO shop_products (tenant_id, id, name, image, categories) VALUES (?, ?, ?, ?, ?)').run(main, '1', 'ACT1', '', JSON.stringify([CHILD.name]));
  db.prepare('UPDATE stock_items SET shop_product_id = ? WHERE tenant_id = ? AND code = ?').run('1', main, 'ACT1');
  let counter = 0;
  /**
   * Registreert een klant in de shop.
   * @param {boolean} business true = zakelijke klantgroep.
   * @returns {Promise<object>} De client van de klant.
   */
  const shopper = async (business) => {
    counter += 1;
    const client = createClient(base);
    await postForm(base, client, '/registreren/', { displayName: `Klant ${counter}`, email: `k${counter}@voorbeeld.nl`, password: PW, password2: PW, website: '' });
    const user = (await admin.get('/app/api/admin/users')).body.items.find((candidate) => candidate.email === `k${counter}@voorbeeld.nl`);
    if (business) assert.strictEqual((await admin.patch(`/app/api/admin/users/${user.id}`, { customerGroup: 'zakelijk', ...COMPANY })).status, 200);
    return client;
  };
  return { base, admin, shopper, id: made.body.id };
}

/**
 * Bestelt één stuk en geeft de orderregel terug.
 * @param {object} world De wereld.
 * @param {object} client De klant.
 * @returns {Promise<object>} De regel.
 */
async function orderOne(world, client) {
  await postForm(world.base, client, '/winkelwagen/', { action: 'add', code: 'ACT1', qty: '1' });
  const placed = await postCheckout(world.base, client, { ...PICKUP, company: COMPANY.companyName, vatNumber: COMPANY.vatNumber });
  assert.strictEqual(placed.status, 303, placed.text.slice(0, 300));
  const orderId = (await world.admin.get('/app/api/admin/web-orders')).body.items[0].id;
  return (await world.admin.get(`/app/api/admin/web-orders/${orderId}`)).body.order.lines[0];
}

test('beheer en winkelwagen: opslaan, wissen, ongeldig; particulier betaalt actieprijs, zakelijk niet meer dan dat', async () => {
  const world = await setup();
  const bad = await world.admin.put(`/app/api/stock/items/${world.id}`, { promo: { direction: 'omlaag', kind: 'pct', value: 120 } });
  assert.strictEqual(bad.status, 400);
  assert.strictEqual(bad.body.field, 'promoValue');
  const saved = await world.admin.put(`/app/api/stock/items/${world.id}`, { promo: { direction: 'omlaag', kind: 'pct', value: 20, from: '2020-01-01', until: '' } });
  assert.strictEqual(saved.status, 200, JSON.stringify(saved.body));
  assert.deepStrictEqual([saved.body.salePrice, saved.body.promo, saved.body.promoStatus], [100, { direction: 'omlaag', kind: 'pct', value: 20, from: '2020-01-01', until: null }, 'actief']);
  assert.strictEqual((await world.admin.put(`/app/api/stock/items/${world.id}`, { name: 'Andere naam' })).body.promo.value, 20, 'een gewone wijziging laat de aanpassing staan');
  const privateLine = await orderOne(world, await world.shopper(false));
  assert.strictEqual(privateLine.unitExcl, 80);
  const businessLine = await orderOne(world, await world.shopper(true));
  assert.strictEqual(businessLine.unitExcl, 80, 'zakelijk zonder korting betaalt de brutoprijs 100, begrensd op de actieprijs 80');
  const cleared = await world.admin.put(`/app/api/stock/items/${world.id}`, { promo: { direction: 'omlaag', kind: 'pct', value: '' } });
  assert.strictEqual(cleared.body.promo, null);
  assert.strictEqual(cleared.body.salePrice, 100);
  const hike = await world.admin.put(`/app/api/stock/items/${world.id}`, { promo: { direction: 'omhoog', kind: 'amount', value: 10 } });
  assert.strictEqual(hike.body.promo.direction, 'omhoog');
  assert.strictEqual((await orderOne(world, await world.shopper(false))).unitExcl, 110);
  assert.strictEqual((await orderOne(world, await world.shopper(true))).unitExcl, 100, 'een verhoging raakt zakelijk niet');
});
