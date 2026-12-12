// Prijzen incl. of excl. btw in de webshop (TAK-0028): schakelaar in de kop, keuze in een cookie, alleen weergave.
const test = require('node:test');
const { after } = test;
const assert = require('node:assert');
const { createApp } = require('../src/server');
const { openDb } = require('../src/database/db');
const { createStore } = require('../src/platform/store');
const { showsExcl, returnPathOf } = require('../src/webshop/vat-display');
const { createLogin, createClient, listen, postForm } = require('./helpers/http-client');

const SECRET = 'f'.repeat(64);
const PW = 'Tuin-Plan-2026!';
const servers = [];
after(() => { for (const server of servers) server.close(); });

test('standaard: zakelijk excl., de rest incl.; een eigen keuze gaat voor', () => {
  assert.strictEqual(showsExcl({ headers: {} }, false), false);
  assert.strictEqual(showsExcl({ headers: {} }, true), true);
  assert.strictEqual(showsExcl({ headers: { cookie: 'aquatech_shop_btw=excl' } }, false), true);
  assert.strictEqual(showsExcl({ headers: { cookie: 'aquatech_shop_btw=incl' } }, true), false);
  assert.strictEqual(showsExcl({ headers: { cookie: 'aquatech_shop_btw=onzin' } }, true), true, 'een onbekende waarde telt niet');
});

test('terugkeeradres: alleen pad en zoekopdracht van de herkomst, nooit een ander domein of een dubbele slash', () => {
  assert.strictEqual(returnPathOf('https://shop.example/product/pomp/?v=A1'), '/product/pomp/?v=A1');
  assert.strictEqual(returnPathOf(''), '/');
  assert.strictEqual(returnPathOf('geen url'), '/');
  assert.strictEqual(returnPathOf('https://shop.example//evil.example/pad'), '/');
  assert.strictEqual(returnPathOf('https://shop.example/btw/excl/'), '/');
});

/**
 * Winkel met één artikel: € 10,00 excl. (€ 12,10 incl.) en zakelijk € 9,00 excl. (€ 10,89 incl.).
 * @returns {Promise<{ base: string, admin: object }>} Adres en beheerder.
 */
async function setup() {
  const db = openDb();
  const store = createStore(db);
  const main = store.ensureTenant().id;
  await store.createAccount(main, { username: 'baas', displayName: 'Baas', role: 'beheerder', password: PW }, { platformAdmin: true });
  const { server, base } = await listen(createApp({ secret: SECRET, db }));
  servers.push(server);
  const admin = await createLogin(base, { password: PW })('baas');
  await admin.put('/app/api/admin/settings', { storefront: true, shopOrdering: true });
  await admin.post('/app/api/stock/items', { code: 'BTW.PROEF', name: 'Btwproef', unit: 'st', onHand: 50, salePrice: 10, businessPrice: 9, vatRate: 21 });
  db.prepare('UPDATE stock_items SET shop_sync = 1 WHERE tenant_id = ?').run(main);
  return { base, admin };
}

/**
 * De productpagina-link van het artikel.
 * @param {object} client De client.
 * @returns {Promise<string>} Pad zonder voorloopslash.
 */
async function productLink(client) {
  return /href="((?:\.\.\/)*product\/[^"/]+\/)"/.exec((await client.get('/zoeken/?q=Btwproef')).text)[1].replace(/^(\.\.\/)+/, '');
}

test('particulier: standaard incl.; schakelaar zet excl. en onthoudt de keuze; totaal in de winkelwagen blijft gelijk', async () => {
  const { base } = await setup();
  const client = createClient(base);
  const link = await productLink(client);
  const before = (await client.get(`/${link}`)).text;
  assert.match(before, /<nav class="vat-switch"[^>]*>.*?href="[^"]*btw\/incl\/" aria-current="true"/s, 'incl. is de gekozen stand');
  assert.match(before, /€ 12,10[^<]*(<[^>]+>)*\s*<small>incl\. 21% btw · per st/);
  await postForm(base, client, '/winkelwagen/', { action: 'add', code: 'BTW.PROEF', qty: '2' });
  const cartIncl = (await client.get('/winkelwagen/')).text;
  assert.match(cartIncl, /Totaal incl\. btw<\/th><td class="num">€ 24,20/);

  const switched = await postForm(base, client, '/btw/excl/', {}, { referer: `${base}/${link}` });
  assert.ok(switched.status === 404 || switched.status === 303 || switched.status === 405, 'POST is niet de bedoeling');
  const response = await fetch(`${base}/btw/excl/`, { redirect: 'manual', headers: { referer: `${base}/${link}`, cookie: [...client.jar].map(([name, value]) => `${name}=${value}`).join('; ') } });
  assert.strictEqual(response.status, 303);
  assert.strictEqual(response.headers.get('location'), `/${link}`, 'terug naar de pagina waar de bezoeker vandaan kwam');
  const cookie = response.headers.getSetCookie().find((header) => header.startsWith('aquatech_shop_btw='));
  assert.match(cookie, /aquatech_shop_btw=excl; Path=\/; Max-Age=31536000; SameSite=Lax/);
  client.jar.set('aquatech_shop_btw', 'excl');

  const after = (await client.get(`/${link}`)).text;
  assert.match(after, /€ 10,00[^<]*(<[^>]+>)*\s*<small>excl\. 21% btw · per st/);
  assert.match(after, /btw\/excl\/" aria-current="true"/);
  assert.match((await client.get('/zoeken/?q=Btwproef')).text, /<strong data-sub-item-price data-pack-price>€ 10,00<\/strong> <small>excl\. btw<\/small>/, 'kaart in de lijst');
  const cartExcl = (await client.get('/winkelwagen/')).text;
  assert.match(cartExcl, /Prijs excl\. btw/);
  assert.match(cartExcl, /data-label="Totaal">€ 20,00/, 'regel excl. btw');
  assert.match(cartExcl, /Totaal incl\. btw<\/th><td class="num">€ 24,20/, 'het te betalen totaal verandert nooit');
});

test('zakelijke klant: standaard excl.; kiest incl. en ziet de zakelijke prijs incl. btw', async () => {
  const { base, admin } = await setup();
  const client = createClient(base);
  await postForm(base, client, '/registreren/', { displayName: 'Klant Zakelijk', email: 'zakelijk@voorbeeld.nl', password: PW, password2: PW, website: '' });
  const user = (await admin.get('/app/api/admin/users')).body.items.find((candidate) => candidate.email === 'zakelijk@voorbeeld.nl');
  await admin.patch(`/app/api/admin/users/${user.id}`, { customerGroup: 'zakelijk', companyName: 'Bouwbedrijf Vos BV', kvkNumber: '12345678', vatNumber: 'NL123456789B01' });
  const link = await productLink(client);
  const standard = (await client.get(`/${link}`)).text;
  assert.match(standard, /€ 9,00[^<]*(<[^>]+>)*\s*<small>excl\. 21% btw · per st<br><span class="price-incl">incl\. btw € 10,89/);
  client.jar.set('aquatech_shop_btw', 'incl');
  const chosen = (await client.get(`/${link}`)).text;
  assert.match(chosen, /€ 10,89[^<]*(<[^>]+>)*\s*<small>incl\. 21% btw · per st<\/small>/);
  assert.match(chosen, /btw\/incl\/" aria-current="true"/);
});

test('een onbekende keuze zet niets en een vreemde herkomst keert terug naar de startpagina', async () => {
  const { base } = await setup();
  const odd = await fetch(`${base}/btw/onzin/`, { redirect: 'manual', headers: { referer: 'https://evil.example//x' } });
  assert.strictEqual(odd.status, 303);
  assert.strictEqual(odd.headers.get('location'), '/');
  assert.deepStrictEqual(odd.headers.getSetCookie().filter((header) => header.startsWith('aquatech_shop_btw=')), []);
});
