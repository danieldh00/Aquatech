// Eigen webshop (alleen lezen): openbare pagina's op winkel/ voor artikelen uit
// de voorraad, uit tot de instelling aan staat, zonder interne gegevens.
const test = require('node:test');
const { after } = test;
const assert = require('node:assert');
const { createApp } = require('../src/server');
const { openDb } = require('../src/database/db');
const { createStore } = require('../src/platform/store');
const StockDisplay = require('../src/webshop/stock-display');
const { buildCatalog, slugify, groupOf, createStorefrontData } = require('../src/webshop/storefront-data');
const { decodeHtmlEntities } = require('../src/webshop/html-entities');
const { stockLabelOf } = require('../src/webshop/storefront-pages');
const { createLogin, createClient, listen } = require('./helpers/http-client');

const SECRET = 'f'.repeat(64);
const PW = 'Tuin-Plan-2026!';
const servers = [];
after(() => { for (const server of servers) server.close(); });

/**
 * Hoofdtenant met beheerder, testserver en een paar artikelen in de voorraad.
 * @returns {Promise<object>} db, base (adres), admin (ingelogd), anonymous (niet ingelogd), main (tenant-id).
 */
async function setup() {
  const db = openDb();
  const store = createStore(db);
  const main = store.ensureTenant().id;
  await store.createAccount(main, { username: 'baas', displayName: 'Baas', role: 'beheerder', password: PW }, { platformAdmin: true });
  const { server, base } = await listen(createApp({ env: { MULTITENANCY: '1' }, secret: SECRET, db }));
  servers.push(server);
  const admin = await createLogin(base, { password: PW })('baas');
  const anonymous = createClient(base);
  const created = [];
  for (const item of [
    { code: 'SPR-1', name: 'Sproeier <b>Pro</b>', onHand: 5, costPrice: 4.5, salePrice: 10, location: 'Magazijn A', notes: 'GEHEIM' },
    { code: 'SPR-2', name: 'Sproeier Pro', onHand: 0, salePrice: 20 },
    { code: 'BUIS-25', name: 'PE buis 25 mm', onHand: 100, salePrice: 1.5 },
    { code: 'INTERN', name: 'Alleen intern', onHand: 1 },
    { code: 'NIETSHOP', name: 'Niet naar de shop', onHand: 1, salePrice: 5, shopSync: false },
  ]) created.push((await admin.post('/app/api/stock/items', item)).body);
  return { db, base, admin, anonymous, main, created };
}

test('slugify: accenten, tekens en lengte', () => {
  assert.strictEqual(slugify('Sproeier Pro & Co – 25 mm'), 'sproeier-pro-en-co-25-mm');
  assert.strictEqual(slugify('Café'), 'cafe');
  assert.strictEqual(slugify('***'), '');
  assert.ok(slugify('a'.repeat(200)).length <= 80);
});

test('catalogus: unieke slugs, categorieën en prijs incl. btw', () => {
  const catalog = buildCatalog([
    { code: 'A', name: 'Sproeier', unit: 'st', on_hand: 1, sale_price: 10, vat_rate: 21, categories: '["Sproeiers"]', image: 'https://x.nl/a.jpg' },
    { code: 'B', name: 'Sproeier', unit: 'st', on_hand: 0, sale_price: 20, vat_rate: 9, categories: 'kapot', image: 'javascript:alert(1)' },
  ]);
  assert.deepStrictEqual(catalog.products.map((product) => product.slug), ['sproeier-a', 'sproeier-b']);
  const longName = 'A'.repeat(76);
  const longSlugs = buildCatalog([
    { code: 'SPR-1', name: longName, unit: 'st', on_hand: 1, sale_price: 10, vat_rate: 21, categories: '[]', image: '' },
    { code: 'SPR-2', name: longName, unit: 'st', on_hand: 1, sale_price: 10, vat_rate: 21, categories: '[]', image: '' },
  ]).products.map((product) => product.slug);
  assert.ok(longSlugs[0].endsWith('-spr-1') && longSlugs[1].endsWith('-spr-2'), 'code blijft buiten de afkapping');
  assert.ok(longSlugs.every((slug) => slug.length <= 80));
  assert.strictEqual(catalog.products[0].priceIncl, 12.1);
  assert.strictEqual(catalog.products[1].priceIncl, 21.8);
  assert.strictEqual(catalog.products[1].categoryName, 'Overig');
  assert.strictEqual(catalog.products[1].image, '');
  assert.strictEqual(catalog.products[0].image, 'https://x.nl/a.jpg');
  assert.strictEqual(catalog.categories.length, 2);
  catalog.categories.forEach((category, index) => assert.match(category.slug, [/^overig-[0-9a-f]{6}$/, /^sproeiers-[0-9a-f]{6}$/][index]));
  const clash = buildCatalog([
    { code: 'C', name: 'x', on_hand: 1, reserved: 1, sale_price: 1, vat_rate: 21, categories: '["Tuin & huis"]' },
    { code: 'D', name: 'y', on_hand: 3, reserved: 1, sale_price: 1, vat_rate: 21, categories: '["Tuin en huis"]' },
  ]);
  assert.strictEqual(new Set(clash.categories.map((category) => category.slug)).size, 2);
  assert.ok(clash.categories.every((category) => /^tuin-en-huis-[0-9a-f]{6}$/.test(category.slug)));
  const reversed = buildCatalog([
    { code: 'D', name: 'y', on_hand: 3, reserved: 1, sale_price: 1, vat_rate: 21, categories: '["Tuin en huis"]' },
    { code: 'C', name: 'x', on_hand: 1, reserved: 1, sale_price: 1, vat_rate: 21, categories: '["Tuin & huis"]' },
  ]);
  /**
   * De slug van een categorie op naam.
   * @param {object} catalog De catalogus.
   * @param {string} name De categorienaam.
   * @returns {string} De slug.
   */
  const slugOf = (catalog, name) => catalog.categories.find((category) => category.name === name).slug;
  assert.strictEqual(slugOf(clash, 'Tuin & huis'), slugOf(reversed, 'Tuin & huis'), 'slug onafhankelijk van volgorde');
  const single = buildCatalog([{ code: 'C', name: 'x', on_hand: 1, sale_price: 1, vat_rate: 21, categories: '["Tuin & huis"]' }]);
  assert.strictEqual(slugOf(single, 'Tuin & huis'), slugOf(clash, 'Tuin & huis'), 'slug blijft gelijk na catalogusgroei');
  assert.strictEqual(buildCatalog([{ code: 'E', name: 'z', on_hand: 0.8, reserved: 0.8000000001, sale_price: 1, vat_rate: 21, categories: '[]' }]).products[0].inStock, false);
  assert.deepStrictEqual(clash.products.map((product) => product.inStock), [false, true], 'beschikbaar = stand min reserveringen');
});

test('webshop staat standaard uit en dan is niets bereikbaar', async () => {
  const { anonymous } = await setup();
  for (const urlPath of ['/product/pe-buis-25-mm-buis-25/', '/assets/winkel.css']) {
    assert.strictEqual((await anonymous.get(urlPath)).status, 404, urlPath);
  }
  // Uit: de hoofdpagina is de app (zonder inlog dus de inlogpagina).
  const { base } = await setup();
  const root = await createClient(base, { followRedirects: false }).get('/');
  assert.strictEqual(root.status, 302);
  assert.strictEqual(root.location, 'app/');
});

test('webshop aan: start, categorie en product zonder inloggen, zonder interne gegevens', async () => {
  const { db, anonymous, admin, main } = await setup();
  assert.strictEqual((await admin.put('/app/api/admin/settings', { storefront: true, shopClarity: { enabled: false } })).status, 200);
  db.prepare('INSERT INTO shop_products (tenant_id, id, name, image, categories) VALUES (?, ?, ?, ?, ?)').run(main, '77', 'x', 'https://shop.test/buis.jpg', '["Leidingen"]');
  db.prepare("UPDATE stock_items SET shop_product_id = '77' WHERE tenant_id = ? AND code = 'BUIS-25'").run(main);

  const home = await anonymous.get('/');
  assert.strictEqual(home.status, 200);
  assert.match(home.type, /text\/html/);
  assert.match(home.text, /Leidingen/);
  assert.match(home.text, /product\/pe-buis-25-mm-buis-25\//);
  assert.ok(!home.text.includes('Alleen intern') && !home.text.includes('Niet naar de shop'));
  assert.match(home.headers.get('content-security-policy'), /default-src 'none'/);
  assert.ok(!/<script(?![^>]*(?:assets\/(?:menu|zoeksuggesties|kaartaantal)\.js|application\/ld\+json))/i.test(home.text), 'alleen het menu-, zoeksuggestie- en kaartaantalscript');

  const categorySlug = home.text.match(/href="categorie\/(leidingen-[0-9a-f]{6})\//)[1];
  const category = await anonymous.get(`/categorie/${categorySlug}/`);
  assert.strictEqual(category.status, 200);
  assert.match(category.text, /PE buis 25 mm/);

  const product = await anonymous.get('/product/pe-buis-25-mm-buis-25/');
  assert.strictEqual(product.status, 200);
  assert.match(product.text, /€ 1,82/);
  assert.match(product.text, /100 op voorraad/);
  assert.match(product.text, /https:\/\/shop\.test\/buis\.jpg/);
  assert.match(product.text, /Artikelnummer: BUIS-25/);

  const spr = await anonymous.get('/product/sproeier-b-pro-b-spr-1/');
  assert.strictEqual(spr.status, 200);
  assert.ok(!/GEHEIM|Magazijn A|4,5/.test(spr.text), 'geen interne gegevens');
  assert.match(spr.text, /&lt;b&gt;Pro&lt;\/b&gt;|Sproeier/);
  assert.ok(!spr.text.includes('<b>Pro</b>'), 'HTML in namen wordt ontsnapt');
});

test('productpagina: knop Bewerken in beheer alleen voor medewerkers, direct naar de artikelkaart', async () => {
  const { base, admin, anonymous, created } = await setup();
  await admin.put('/app/api/admin/settings', { storefront: true, shopClarity: { enabled: false } });
  const buis = created[2];
  const asAdmin = await admin.get('/product/pe-buis-25-mm-buis-25/');
  assert.strictEqual(asAdmin.status, 200);
  assert.ok(asAdmin.text.includes(`href="../../app/artikelen/?id=${encodeURIComponent(buis.id)}"`), 'beheerder krijgt de directe link naar de artikelkaart');
  // Een medewerker zonder recht voorraad (planner) ziet de knop niet.
  await admin.post('/app/api/admin/users', { username: 'pia.planner', displayName: 'Pia', role: 'planner', password: PW, mustChangePassword: false });
  const planner = await createLogin(base, { password: PW })('pia.planner');
  assert.ok(!(await planner.get('/product/pe-buis-25-mm-buis-25/')).text.includes('app/artikelen'), 'planner zonder voorraadrecht ziet de knop niet');
  const asVisitor = await anonymous.get('/product/pe-buis-25-mm-buis-25/');
  assert.ok(!asVisitor.text.includes('app/artikelen') && !asVisitor.text.includes(buis.id), 'bezoeker ziet de knop en het artikel-id niet');
});

test('webshop: assets, doorverwijzing, 404 en alleen lezen', async () => {
  const { base, admin, anonymous } = await setup();
  await admin.put('/app/api/admin/settings', { storefront: true, shopClarity: { enabled: false } });
  const noSlash = await createClient(base, { followRedirects: false }).get('/product/pe-buis-25-mm-buis-25');
  assert.strictEqual(noSlash.status, 302);
  assert.strictEqual(noSlash.location, 'pe-buis-25-mm-buis-25/');
  const root = await createClient(base, { followRedirects: false }).get('/');
  assert.strictEqual(root.status, 200, 'met de winkel aan is / de winkel');

  assert.strictEqual((await anonymous.get('/assets/winkel.css')).status, 200);
  assert.strictEqual((await anonymous.get('/assets/brand.css')).status, 200);
  assert.strictEqual((await anonymous.get('/assets/aquatechshop-logo.png')).status, 200);
  assert.strictEqual((await anonymous.get('/assets/favicon.png')).status, 200);
  assert.strictEqual((await anonymous.get('/assets/fonts/montserrat-latin-400-normal.woff2')).status, 200);
  assert.strictEqual((await anonymous.get('/assets/fonts/..%2F..%2Fserver.js')).status, 404);
  assert.strictEqual((await anonymous.get('/assets/constructor')).status, 404);

  const missing = await anonymous.get('/product/bestaat-niet/');
  assert.strictEqual(missing.status, 404);
  assert.match(missing.text, /Pagina niet gevonden/);
  assert.strictEqual((await anonymous.get('/categorie/bestaat-niet/')).status, 404);
  assert.strictEqual((await anonymous.get('/onzin/pad')).status, 404);

  assert.strictEqual((await anonymous.post('/', {})).status, 405);
});

test('webshop-instelling alleen in de hoofdtenant', async () => {
  const { base, db, admin } = await setup();
  assert.strictEqual((await admin.get('/app/api/admin/settings')).body.storefrontAllowed, true);
  const store = createStore(db);
  const groen = store.createTenant({ name: 'Groen', slug: 'groen' }).tenant.id;
  await store.createAccount(groen, { username: 'tuinman', displayName: 'Tuinman', role: 'beheerder', password: PW });
  const other = await createLogin(base, { password: PW })('tuinman', 'groen');
  const view = await other.get('/app/api/admin/settings');
  assert.strictEqual(view.body.storefrontAllowed, false);
  assert.ok(!('storefront' in view.body.settings), 'veld niet in de response van andere tenants');
  const refused = await other.put('/app/api/admin/settings', { storefront: true });
  assert.strictEqual(refused.status, 400);
  assert.strictEqual(refused.body.field, 'storefront');
  const saved = await other.put('/app/api/admin/settings', { drawingRequests: false });
  assert.strictEqual(saved.status, 200);
  assert.ok(!('storefront' in saved.body.settings), 'veld ook niet in de PUT-response');
  assert.strictEqual((await admin.put('/app/api/admin/settings', { storefront: true, shopClarity: { enabled: false } })).status, 200);
});

test('HTML-tekens in namen worden gelezen, niet dubbel getoond', () => {
  assert.strictEqual(decodeHtmlEntities('Leidingen &amp; Slangen'), 'Leidingen & Slangen');
  assert.strictEqual(decodeHtmlEntities('4&#8243; pomp &#x2013; DAB &eacute;'), '4″ pomp – DAB é');
  assert.strictEqual(decodeHtmlEntities('Rain Bird&reg; &AMP; Co &Eacute;'), 'Rain Bird® & Co É');
  assert.strictEqual(decodeHtmlEntities('&LT;b&GT; &Lt; &Gt;'), '<b> ≪ ≫', '&Lt; en &Gt; zijn andere tekens dan &lt; en &gt;');
  assert.strictEqual(decodeHtmlEntities('&onbekend; &#99999999; 5 &lt; 6'), '&onbekend; &#99999999; 5 < 6');
  const catalog = buildCatalog([{ code: 'K', name: 'Kraan &amp; koppeling', unit: 'st', on_hand: 1, sale_price: 1, vat_rate: 21, categories: '["(kogel) kranen &amp; toebehoren"]' }]);
  assert.strictEqual(catalog.categories[0].name, '(kogel) kranen & toebehoren');
  assert.strictEqual(catalog.products[0].name, 'Kraan & koppeling');
});

test('categorieën worden in hoofdcategorieën gegroepeerd', () => {
  const expected = {
    'Pop-up sproeiers': 'beregening', 'Druppelslang insteek koppelingen': 'beregening', 'Beregeningscomputers & regensensors': 'beregening',
    'Elektra': 'elektra', '4" Franklin Electric bronpomp motoren': 'pomp-techniek', 'Expansievaten & toebehoren': 'pomp-techniek',
    'Unidelta knie binnendraad tyleen koppeling': 'leidingen-toebehoren', '(kogel) kranen & toebehoren': 'leidingen-toebehoren',
    'Leidingen & Slangen': 'leidingen-toebehoren', 'Iets anders': 'overig',
  };
  for (const [name, slug] of Object.entries(expected)) assert.strictEqual(groupOf(name).slug, slug, name);
  const catalog = buildCatalog([
    { code: 'A', name: 'Sproeier', on_hand: 1, sale_price: 1, vat_rate: 21, categories: '["Pop-up sproeiers"]', image: 'https://x.nl/a.jpg' },
    { code: 'B', name: 'Pomp', on_hand: 1, sale_price: 1, vat_rate: 21, categories: '["Dompelpompen"]', image: 'https://x.nl/b.jpg' },
    { code: 'C', name: 'Zonder foto', on_hand: 1, sale_price: 1, vat_rate: 21, categories: '["Dompelpompen"]' },
    { code: 'D', name: 'Leeg', on_hand: 0, sale_price: 1, vat_rate: 21, categories: '["Elektra"]', image: 'https://x.nl/d.jpg' },
  ]);
  assert.deepStrictEqual(catalog.groups.map((group) => group.slug), ['beregening', 'elektra', 'pomp-techniek']);
  assert.strictEqual(catalog.groups.find((group) => group.slug === 'pomp-techniek').count, 2);
  assert.deepStrictEqual(catalog.featured.map((product) => product.code), ['B', 'A', 'D'], 'met foto, eerst op voorraad en om en om per groep; zonder voorraad als aanvulling');
  const crowded = buildCatalog([
    ...Array.from({ length: 9 }, (_, index) => ({ code: `S${index}`, name: `Op voorraad ${index}`, on_hand: 1, sale_price: 1, vat_rate: 21, categories: '["Dompelpompen"]', image: `https://x.nl/s${index}.jpg` })),
    { code: 'U', name: 'Uitverkocht', on_hand: 0, sale_price: 1, vat_rate: 21, categories: '["Elektra"]', image: 'https://x.nl/u.jpg' },
  ]);
  assert.strictEqual(crowded.featured.length, 8);
  assert.ok(crowded.featured.every((product) => product.inStock), 'bij genoeg voorraad komt een uitverkocht product er niet tussen');
  const soldOut = buildCatalog([{ code: 'E', name: 'Op', on_hand: 0, sale_price: 1, vat_rate: 21, categories: '["Dompelpompen"]', image: 'https://x.nl/e.jpg' }]);
  assert.deepStrictEqual(soldOut.featured.map((product) => product.code), ['E'], 'de startpagina blijft gevuld als alles uitverkocht is');
});

test('webshop: hoofdcategorie, zoeken, kop en voet', async () => {
  const { db, anonymous, admin, main } = await setup();
  await admin.put('/app/api/admin/settings', { storefront: true, shopClarity: { enabled: false } });
  db.prepare('INSERT INTO shop_products (tenant_id, id, name, image, categories) VALUES (?, ?, ?, ?, ?)').run(main, '77', 'x', 'https://shop.test/buis.jpg', '["Tyleen &amp; koppelingen"]');
  db.prepare("UPDATE stock_items SET shop_product_id = '77' WHERE tenant_id = ? AND code = 'BUIS-25'").run(main);

  const home = await anonymous.get('/');
  assert.match(home.text, /assets\/aquatechshop-logo\.png/);
  assert.match(home.text, /rel="icon"/);
  assert.match(home.text, /action="zoeken\/"/);
  assert.match(home.text, /Tyleen &amp; koppelingen/);
  assert.ok(!home.text.includes('&amp;amp;'), 'geen dubbel gecodeerde tekens');
  assert.match(home.text, /Populaire producten/);
  assert.match(home.text, /https:\/\/shop\.test\/buis\.jpg/);

  const group = await anonymous.get('/groep/leidingen-toebehoren/');
  assert.strictEqual(group.status, 200);
  assert.match(group.text, /Leidingen &amp; toebehoren/);
  assert.match(group.text, /Tyleen &amp; koppelingen/);
  assert.strictEqual((await anonymous.get('/groep/bestaat-niet/')).status, 404);

  const found = await anonymous.get('/zoeken/?q=buis%2025');
  assert.strictEqual(found.status, 200);
  assert.match(found.text, /PE buis 25 mm/);
  assert.ok(!found.text.includes('Sproeier'), 'alleen producten die passen');
  const byCode = await anonymous.get('/zoeken/?q=spr-1');
  assert.match(byCode.text, /Sproeier/);
  assert.ok(!byCode.text.includes('Alleen intern'));
  const scripted = await anonymous.get('/zoeken/?q=%3Cscript%3Ealert(1)%3C/script%3E');
  assert.ok(!scripted.text.includes('<script>'), 'zoekterm wordt ontsnapt');
  assert.strictEqual((await anonymous.get('/zoeken/')).status, 200);
});

test('webshop: assets met versie in het adres, startpagina in de opzet van aquatechshop.nl', async () => {
  const { admin, anonymous } = await setup();
  await admin.put('/app/api/admin/settings', { storefront: true, shopClarity: { enabled: false } });
  const { version } = require('../package.json');
  const home = await anonymous.get('/');
  for (const name of ['winkel.css', 'brand.css', 'aquatechshop-logo.png', 'hero-tuin.jpg', 'merk-dab.webp', 'usp-bezorgd.png']) {
    assert.ok(home.text.includes(`assets/${name}?v=${version}`), `${name} linkt met de versie`);
  }
  assert.match(home.text, /class="foot-pay"/, 'de voet toont de betaalmethoden (standaard zonder Bitcoin)');
  assert.doesNotMatch(home.text, />Bitcoin</);
  const versioned = await anonymous.get(`/assets/winkel.css?v=${version}`);
  assert.match(versioned.headers.get('cache-control'), /max-age=31536000, immutable/);
  const unversioned = await anonymous.get('/assets/winkel.css');
  assert.match(unversioned.headers.get('cache-control'), /max-age=300$/, 'zonder versie maar kort cachen');
  const font = 'montserrat-latin-400-normal.woff2';
  assert.doesNotMatch((await anonymous.get(`/assets/fonts/${font}`)).headers.get('cache-control'), /immutable/, 'lettertype zonder versie niet immutable');
  assert.match((await anonymous.get(`/assets/fonts/${font}?v=${version}`)).headers.get('cache-control'), /immutable/);
  for (const name of ['hero-tuin.jpg', 'merk-rainbird.png', 'usp-prijzen.png', 'zakelijk-achtergrond.jpg', 'betaalmethoden.png']) {
    assert.strictEqual((await anonymous.get(`/assets/${name}?v=${version}`)).status, 200, name);
  }
  for (const text of ['shop-notice', '06 47212019', 'Over ons', 'Assortiment', 'Onze merken', 'Scherpe zakelijke prijzen', 'zakelijk account aan', 'K.v.k.: 88438252']) {
    assert.ok(home.text.includes(text), text);
  }
  const product = await anonymous.get('/product/pe-buis-25-mm-buis-25/');
  assert.match(product.text, /<button class="button" type="button" disabled>In winkelwagen<\/button>/);
});

test('webshop: eigen pagina Over ons, vaste kaarthoogte en telefoonlink met naam', async () => {
  const { admin, anonymous } = await setup();
  await admin.put('/app/api/admin/settings', { storefront: true, shopClarity: { enabled: false } });
  const { version } = require('../package.json');
  const home = await anonymous.get('/');
  assert.match(home.text, /href="over-ons\/"/, 'menu verwijst naar de eigen pagina');
  const footer = home.text.match(/<footer class="shop-foot">[\s\S]*?<\/footer>/);
  assert.ok(footer, 'footer aanwezig');
  assert.match(footer[0], /<a href="over-ons\/">Lees ons verhaal<\/a>/, 'footer verwijst naar de eigen pagina');
  assert.ok(!home.text.includes('aquatechservice.nl'), 'geen verwijzing meer naar aquatechservice.nl');
  assert.match(home.text, /class="shop-phone" href="tel:\+31647212019" aria-label="Klantenservice 06 47212019"/);
  const about = await anonymous.get('/over-ons/');
  assert.strictEqual(about.status, 200);
  for (const text of ['HVT Beregening', 'Scherpe tarieven', 'Eigen technische dienst', 'Waarom Aquatechshop?', 'Levering op locatie', `over-ons-hero.webp?v=${version}`]) {
    assert.ok(about.text.includes(text), text);
  }
  assert.match((await anonymous.get('/over-ons')).text, /Waarom Aquatechshop\?/, 'ook zonder slash bereikbaar');
  for (const name of ['over-ons-hero.webp', 'over-ons-verhaal.png', 'over-ons-tarieven.png', 'over-ons-technische-dienst.png']) {
    assert.strictEqual((await anonymous.get(`/assets/${name}?v=${version}`)).status, 200, name);
  }
  const css = await anonymous.get(`/assets/winkel.css?v=${version}`);
  assert.ok(!/\.shop-head \{[^}]*border-bottom/.test(css.text), 'geen streep onder de kopbalk');
  assert.match(css.text, /\.product-name \{[^}]*min-height: 4\.5em/, 'titel van een kaart heeft een vaste hoogte');
  assert.match(css.text, /\.product-row \{[^}]*min-height: 112px/, 'rij groeit mee met grotere tekst');
  assert.match(css.text, /\.product-card:focus-within \.product-name[^{]*\{[^}]*overflow: visible/, 'volledige naam bij focus of aanraking');
});

test('catalogus: subartikelen van een artikelgroep worden één regel met keuzes, los bereikbaar', () => {
  const catalog = buildCatalog([
    { id: 'P', code: 'KOP', name: 'Koppeling', unit: 'st', on_hand: 0, is_group: 1, attributes: '[{"name":"Maat","values":["25 mm","110 mm"]}]', categories: '["Koppelingen"]', image: 'https://x.nl/k.jpg' },
    { id: 'V1', group_id: 'P', code: 'KOP-110', name: 'Koppeling 110 mm', unit: 'st', on_hand: 0, sale_price: 30, vat_rate: 21, sub_values: '{"Maat":"110 mm"}' },
    { id: 'V2', group_id: 'P', code: 'KOP-25', name: 'Koppeling 25 mm', unit: 'st', on_hand: 4, sale_price: 5, vat_rate: 21, sub_values: '{"Maat":"25 mm"}' },
    { id: 'S', code: 'LOS', name: 'Los artikel', unit: 'st', on_hand: 1, sale_price: 2, vat_rate: 21, categories: '["Koppelingen"]' },
  ]);
  assert.deepStrictEqual(catalog.products.map((product) => product.name), ['Koppeling', 'Los artikel']);
  const group = catalog.products[0];
  assert.deepStrictEqual(group.subItems.map((subItem) => subItem.code), ['KOP-25', 'KOP-110'], 'subartikelen op maat gesorteerd');
  assert.strictEqual(group.attributeName, 'Variant');
  assert.strictEqual(group.priceIncl, 6.05, 'laagste prijs incl. btw');
  assert.strictEqual(group.inStock, true);
  assert.strictEqual(group.image, 'https://x.nl/k.jpg');
  assert.strictEqual(catalog.categories[0].count, 2, 'een regel per artikelgroep in de telling');
  assert.deepStrictEqual(catalog.subItemProducts.map((product) => product.articleGroupSlug), [group.slug, group.slug]);
});

test('webshop: artikelgroep met subartikelen als regel met keuzelijst en eigen script', async () => {
  const { db, admin, anonymous, main } = await setup();
  assert.strictEqual((await admin.put('/app/api/admin/settings', { storefront: true, shopClarity: { enabled: false } })).status, 200);
  const parent = (await admin.post('/app/api/stock/items', { code: 'KOP', name: 'Koppeling pp', salePrice: 5 })).body;
  const made = await admin.put(`/app/api/stock/items/${parent.id}/sub-items`, { attributes: [{ name: 'Maat', values: ['25 mm', '32 mm'] }] });
  assert.strictEqual(made.status, 200, JSON.stringify(made.body));
  db.prepare("UPDATE stock_items SET sale_price = 7, shop_sync = 1, on_hand = 3 WHERE tenant_id = ? AND group_id IS NOT NULL").run(main);
  db.prepare("UPDATE stock_items SET shop_sync = 1 WHERE tenant_id = ? AND id = ?").run(main, parent.id);

  const home = await anonymous.get('/');
  const categorySlug = home.text.match(/href="categorie\/(overig-[0-9a-f]{6})\//)[1];
  const list = await anonymous.get(`/categorie/${categorySlug}/`);
  assert.strictEqual(list.text.match(/data-sub-item-row/g).length, 1, 'één regel voor de artikelgroep');
  assert.match(list.text, /2 subartikelen/);
  assert.match(list.text, /<option value="[^"]+" data-code="[^"]+"[^>]*>25 mm<\/option>/);
  assert.match(list.text, /<script src="\.\.\/\.\.\/assets\/subartikelen\.js\?v=[^"]+" defer><\/script>/);
  assert.match(list.headers.get('content-security-policy'), /script-src 'self'/);
  assert.ok(!list.text.includes('onclick'), 'geen inline script');
  const script = await anonymous.get('/assets/subartikelen.js');
  assert.strictEqual(script.status, 200);
  assert.match(script.type, /javascript/);

  const slug = list.text.match(/href="\.\.\/\.\.\/product\/([^/"]+)\/\?v=/)[1];
  const code32 = list.text.match(/data-code="([^"]+)"[^>]*>32 mm<\/option>/)[1];
  const chosen = await anonymous.get(`/product/${slug}/?v=${encodeURIComponent(code32)}`);
  assert.strictEqual(chosen.status, 200);
  assert.match(chosen.text, /<h1>Koppeling pp 32 mm<\/h1>/, "titel toont de gekozen uitvoering (TAK-0026)");
  assert.ok(chosen.text.includes(`Artikelnummer: ${code32} | Variant: 32 mm`), 'artikelnummer en kenmerk van de gekozen subartikel');
  const byCode = await anonymous.get(`/zoeken/?q=${encodeURIComponent(code32)}`);
  assert.strictEqual((byCode.text.match(/data-sub-item-row/g) || []).length, 1, 'zoeken op subartikelcode vindt de artikelgroep');
  const subItemProduct = createStorefrontData(db).catalogOf(main).subItemProducts.find((candidate) => candidate.code === code32);
  const subItemPage = await anonymous.get(`/product/${subItemProduct.slug}/`);
  assert.strictEqual(subItemPage.status, 200);
  assert.match(subItemPage.text, new RegExp(`<option value="${code32}" selected>32 mm</option>`), 'subItem staat geselecteerd');
  assert.match(subItemPage.text, /2 subartikelen/, 'subartikelpagina toont de keuzelijst van de artikelgroep');
  const redirected = await anonymous.get(`/product/${slug}?v=${encodeURIComponent(code32)}`);
  assert.ok(redirected.text.includes(`Artikelnummer: ${code32}`), 'omleiding behoudt de gekozen subartikel');
  assert.match(subItemPage.text, /\?v=[^"]*32[^"]*">Alle uitvoeringen/, 'link naar de artikelgroep wijst naar de getoonde subartikel');
  const mixed = await anonymous.get('/zoeken/?q=koppeling+25+mm+32+mm');
  assert.ok(!mixed.text.includes('data-sub-item-row'), 'woorden uit verschillende subartikelen tellen niet samen');
  const found = await anonymous.get('/zoeken/?q=koppeling');
  assert.strictEqual(found.text.match(/data-sub-item-row/g).length, 1);
  assert.ok(!/<script(?![^>]*(?:assets\/(?:menu|zoeksuggesties|kaartaantal)\.js|application\/ld\+json))/i.test((await anonymous.get('/')).text), 'startpagina laadt alleen het menu- en zoeksuggestiescript');
});

test('webshop: voorraadstand uit het systeem en filter alleen op voorraad', async () => {
  const { admin, anonymous } = await setup();
  assert.strictEqual((await admin.put('/app/api/admin/settings', { storefront: true, shopClarity: { enabled: false } })).status, 200);
  const home = await anonymous.get('/');
  const categorySlug = home.text.match(/href="categorie\/(overig-[0-9a-f]{6})\//)[1];
  const all = await anonymous.get(`/categorie/${categorySlug}/`);
  assert.match(all.text, /Sproeier Pro/);
  assert.match(all.text, /stock in/, 'SPR-1 heeft voorraad');
  assert.match(all.text, /stock out/, 'SPR-2 heeft geen voorraad');
  const only = await anonymous.get(`/categorie/${categorySlug}?voorraad=1`);
  assert.ok(!only.text.includes('stock out'), 'alleen producten op voorraad (omleiding behoudt de keuze)');
  assert.match(only.text, /stock in/);
  assert.match(only.text, /aria-current="true">Alleen op voorraad/);
  // Gereserveerd telt mee: voorraad uit het systeem min wat voor werkorders is gereserveerd.
  const catalog = buildCatalog([
    { id: 'A', code: 'A', name: 'Vrij', unit: 'st', on_hand: 5, reserved: 2, sale_price: 1, vat_rate: 21 },
    { id: 'B', code: 'B', name: 'Gereserveerd', unit: 'st', on_hand: 5, reserved: 5, sale_price: 1, vat_rate: 21 },
  ]);
  assert.deepStrictEqual(catalog.products.map((product) => [product.code, product.inStock]), [['B', false], ['A', true]]);
});

test('de voorraadweergave uit de nieuwe app (met_aantal) toont het aantal in de winkel (TAK-0139)', () => {
  const catalog = buildCatalog([
    { code: 'A', name: 'Pressflow', on_hand: 12, sale_price: 1, vat_rate: 21, categories: '[]', stock_display: 'met_aantal' },
    { code: 'B', name: 'Buis', on_hand: 3, sale_price: 1, vat_rate: 21, categories: '[]', stock_display: 'op_voorraad' },
    { code: 'C', name: 'Kabel', on_hand: 3, sale_price: 1, vat_rate: 21, categories: '[]', stock_display: 'nalevering', stock_display_days: 10 },
    { code: 'D', name: 'Auto', on_hand: 3, sale_price: 1, vat_rate: 21, categories: '[]' },
  ]);
  /**
   * Returns the stock display the shop shows for one product code.
   * @param {string} code Article code in the test catalogue.
   * @returns {object|null} The display text object, or null for the automatic rule.
   */
  const shown = (code) => {
    const product = catalog.products.find((item) => item.code === code);
    return StockDisplay.displayOf(product.stockDisplay, product.stockDisplayDays, product.stockQty);
  };
  assert.strictEqual(shown('A'), null, 'met_aantal bestaat niet meer: automatisch');
  assert.strictEqual(stockLabelOf(catalog.products.find((item) => item.code === 'A')).text, '12 op voorraad');
  assert.strictEqual(shown('B').text, 'Op voorraad');
  assert.strictEqual(shown('C').text, 'In nalevering, levertijd ca. 10 dagen');
  assert.strictEqual(shown('D'), null, 'auto volgt de standaardregel');
});

test('maten van diameter en draadmaat staan als "<diameter> x <draadmaat>" in de winkel (TAK-0141)', () => {
  const { sizeFormat } = require('../src/webshop/storefront-data');
  assert.strictEqual(sizeFormat('16 mm 1/2'), '16 x 1/2');
  assert.strictEqual(sizeFormat('PE t stuk binnendraad 16 mm * 1/2 " tyleen koppeling'), 'PE t stuk binnendraad 16 x 1/2 tyleen koppeling');
  assert.strictEqual(sizeFormat('63 × 32 × 63 mm'), '63 × 32 × 63 mm', 'drie maten blijven staan');
  const catalog = buildCatalog([
    { id: 'g', code: 'G', name: 'Koppeling 16 mm * 1/2 "', is_group: 1, attributes: '[{"name":"Diameter","values":["20 mm"]},{"name":"Draadmaat","values":["3/4"]}]', categories: '[]' },
    { id: 's', code: 'S', name: 'Koppeling', group_id: 'g', sub_values: '{"Diameter":"20 mm","Draadmaat":"3/4"}', on_hand: 1, sale_price: 1, vat_rate: 21, categories: '[]' },
    { id: 't', code: 'T', name: 'Koppeling', group_id: 'g', sub_values: '{"Maat":"25 mm 1/2"}', on_hand: 1, sale_price: 1, vat_rate: 21, categories: '[]' },
  ]);
  const product = catalog.products[0];
  assert.strictEqual(product.name, 'Koppeling 16 x 1/2');
  assert.deepStrictEqual(product.subItems.map((item) => item.label), ['20 x 3/4', '25 x 1/2']);
  assert.strictEqual(product.subItems[1].meta, 'Variant: 25 x 1/2');
});

test('view model van hoofdcategorie en categorie voor de Vue-pagina (TAK-0155): intern, met filters, voorbeeld als HTML', async () => {
  const { db, anonymous, admin, main } = await setup();
  await admin.put('/app/api/admin/settings', { storefront: true, shopClarity: { enabled: false } });
  db.prepare('INSERT INTO shop_products (tenant_id, id, name, image, categories) VALUES (?, ?, ?, ?, ?)').run(main, '77', 'x', 'https://shop.test/buis.jpg', '["Tyleen &amp; koppelingen"]');
  db.prepare("UPDATE stock_items SET shop_product_id = '77' WHERE tenant_id = ? AND code = 'BUIS-25'").run(main);
  const modelHeader = { 'X-Shop-View-Model': '1' };

  // Zonder het interne kenmerk bestaat het adres niet; de gewone pagina's blijven HTML.
  assert.strictEqual((await anonymous.get('/__shop-vm/groep/leidingen-toebehoren/')).status, 404);
  assert.match((await anonymous.get('/groep/leidingen-toebehoren/')).type, /html/);

  const group = await anonymous.get('/__shop-vm/groep/leidingen-toebehoren/', modelHeader);
  assert.strictEqual(group.status, 200);
  assert.strictEqual(group.headers.get('x-shop-view-model'), '1');
  assert.strictEqual(group.body.group.slug, 'leidingen-toebehoren');
  assert.strictEqual(group.body.hasCategory, false);
  assert.ok(group.body.blocks.length > 0, 'blokken van de subcategorieën');
  assert.strictEqual(group.body.list, null);

  const categorySlug = group.body.blocks[0].slug;
  const category = await anonymous.get(`/__shop-vm/categorie/${categorySlug}/?voorraad=1&sorteer=prijs-laag`, modelHeader);
  assert.strictEqual(category.status, 200);
  assert.strictEqual(category.body.hasCategory, true);
  assert.deepStrictEqual(category.body.chain.map((item) => item.slug), [categorySlug]);
  assert.strictEqual(category.body.list.onlyInStock, true);
  assert.match(category.body.list.stockHref, /voorraad=1/);
  assert.ok(category.body.list.cards.some((card) => card.code === 'BUIS-25'));

  // Een voorbeeld en een onbekende categorie komen als gewone pagina terug.
  const preview = await admin.get(`/__shop-vm/categorie/${categorySlug}/?voorbeeld=1`, modelHeader);
  assert.match(preview.type, /html/);
  const missing = await anonymous.get('/__shop-vm/categorie/bestaat-niet/', modelHeader);
  assert.strictEqual(missing.status, 404);
  assert.match(missing.type, /html/);
});

test('view model van de zoekpagina voor de Vue-pagina (TAK-0158): intern, resultaat, geen treffers, test telt niet mee', async () => {
  const { db, anonymous, admin } = await setup();
  await admin.put('/app/api/admin/settings', { storefront: true, shopClarity: { enabled: false } });
  const modelHeader = { 'X-Shop-View-Model': '1' };

  assert.strictEqual((await anonymous.get('/__shop-vm/zoeken/?q=buis')).status, 404, 'zonder het interne kenmerk bestaat het adres niet');
  const found = await anonymous.get('/__shop-vm/zoeken/?q=buis&voorraad=1', modelHeader);
  assert.strictEqual(found.status, 200);
  assert.strictEqual(found.headers.get('x-shop-view-model'), '1');
  assert.strictEqual(found.body.query, 'buis');
  assert.strictEqual(found.body.stockFilter.onlyInStock, true);
  assert.strictEqual(found.body.stockFilter.stockHref, './?q=buis&voorraad=1');
  assert.ok(found.body.cards.some((card) => card.code === 'BUIS-25'));
  assert.strictEqual(found.body.noResults, null);
  assert.strictEqual(found.body.head.noindex, true);

  const empty = await anonymous.get('/__shop-vm/zoeken/', modelHeader);
  assert.strictEqual(empty.body.summary, null, 'zonder zoekterm alleen de uitnodiging');
  assert.strictEqual(empty.body.stockFilter, null);

  const none = await anonymous.get('/__shop-vm/zoeken/?q=zzzzqqqq', modelHeader);
  assert.strictEqual(none.body.cards.length, 0);
  assert.ok(none.body.noResults.groups.length > 0, 'de hoofdcategorieën als hulp');

  const preview = await admin.get('/__shop-vm/zoeken/?q=buis&voorbeeld=1', modelHeader);
  assert.match(preview.type, /html/, 'een voorbeeld komt als gewone pagina terug');
  assert.strictEqual((await anonymous.get('/__shop-vm/zoeken?q=buis', modelHeader)).status, 200, 'zonder slash volgt de redirect van de oude pagina');
  assert.ok(db, 'db beschikbaar');
});

test('view models van de CMS-pagina\'s voor de Vue-pagina (TAK-0161): intern, standaard Over ons, kennisbank, juridische pagina, 404', async () => {
  const { anonymous, admin } = await setup();
  await admin.put('/app/api/admin/settings', { storefront: true, shopClarity: { enabled: false } });
  const modelHeader = { 'X-Shop-View-Model': '1' };

  assert.strictEqual((await anonymous.get('/__shop-vm/over-ons/')).status, 404, 'zonder het interne kenmerk bestaat het adres niet');
  const about = await anonymous.get('/__shop-vm/over-ons/', modelHeader);
  assert.strictEqual(about.status, 200);
  assert.strictEqual(about.headers.get('x-shop-view-model'), '1');
  assert.strictEqual(about.body.page.kind, 'about');
  assert.strictEqual(about.body.head.title, 'Over ons \u2013 Aquatechshop.nl');

  const index = await anonymous.get('/__shop-vm/kennisbank/?q=slang', modelHeader);
  assert.strictEqual(index.body.page.kind, 'knowledge-index');
  assert.strictEqual(index.body.canonical, false, 'een zoekopdracht in de kennisbank heeft geen canonical');
  assert.strictEqual((await anonymous.get('/__shop-vm/advies/', modelHeader)).body.page.kind, 'advice-index');
  assert.strictEqual((await anonymous.get('/__shop-vm/pagina/privacyverklaring/', modelHeader)).body.page.kind, 'content');

  const missing = await anonymous.get('/__shop-vm/kennisbank/tips/bestaat-niet/', modelHeader);
  assert.strictEqual(missing.status, 404);
  assert.match(missing.type, /html/, 'een onbekende pagina komt als de oude 404-pagina terug');
  assert.strictEqual((await anonymous.get('/__shop-vm/kennisbank/onzin/', modelHeader)).status, 404, 'onbekende rubriek');
  const preview = await admin.get('/__shop-vm/over-ons/?voorbeeld=1', modelHeader);
  assert.match(preview.type, /html/, 'een voorbeeld komt als gewone pagina terug');
});

test('view model van de startpagina voor de Vue-pagina (TAK-0163): intern, kenmerk vereist, home-model, voorbeeld als HTML', async () => {
  const { anonymous, admin } = await setup();
  await admin.put('/app/api/admin/settings', { storefront: true, shopClarity: { enabled: false } });
  const modelHeader = { 'X-Shop-View-Model': '1' };

  const plain = await anonymous.get('/');
  assert.strictEqual(plain.status, 200);
  assert.match(plain.type, /html/, 'de gewone startpagina blijft HTML');
  assert.strictEqual((await anonymous.get('/__shop-vm/')).status, 404, 'zonder het interne kenmerk bestaat het adres niet');
  const home = await anonymous.get('/__shop-vm/', modelHeader);
  assert.strictEqual(home.status, 200);
  assert.strictEqual(home.headers.get('x-shop-view-model'), '1');
  assert.strictEqual(home.body.page.kind, 'home');
  assert.strictEqual(home.body.canonical, true);
  const preview = await admin.get('/__shop-vm/?voorbeeld=1', modelHeader);
  assert.match(preview.type, /html/, 'een voorbeeld komt als gewone pagina terug');
});

test('view models van inloggen en Mijn account voor de Vue-pagina (TAK-0168): intern, zelfde redirects, persoonlijk niet in cache', async () => {
  const { base, anonymous, admin } = await setup();
  await admin.put('/app/api/admin/settings', { storefront: true, shopClarity: { enabled: false } });
  const modelHeader = { 'X-Shop-View-Model': '1' };
  const stranger = createClient(base, { followRedirects: false });

  assert.strictEqual((await anonymous.get('/__shop-vm/inloggen/')).status, 404, 'zonder het interne kenmerk bestaat het adres niet');
  assert.match((await anonymous.get('/inloggen/')).type, /html/, 'de gewone pagina blijft HTML');

  const login = await anonymous.get('/__shop-vm/inloggen/?volgende=afrekenen', modelHeader);
  assert.strictEqual(login.status, 200);
  assert.strictEqual(login.headers.get('x-shop-view-model'), '1');
  assert.strictEqual(login.body.page.kind, 'login');
  assert.strictEqual(login.body.canonical, false);
  assert.ok(!login.body.head.canonicalPath, 'geen canonical: persoonlijke pagina');

  const register = await anonymous.get('/__shop-vm/registreren/', modelHeader);
  assert.strictEqual(register.body.page.kind, 'register');
  assert.match(register.body.page.opened, /^\d+$/);

  // Niet ingelogd: dezelfde redirect als de oude pagina, nooit persoonlijke gegevens.
  for (const path of ['account/', 'bestellingen/', 'account/projectlijsten/', 'account/offertes/']) {
    const page = await stranger.get(`/__shop-vm/${path}`, modelHeader);
    const old = await stranger.get(`/${path}`);
    assert.notStrictEqual(page.status, 200, `${path}: geen pagina zonder login`);
    assert.strictEqual(page.status, old.status, `${path}: zelfde status`);
    assert.strictEqual(page.location, old.location, `${path}: zelfde redirect`);
    assert.strictEqual(page.headers.get('x-shop-view-model'), null, `${path}: geen view model zonder login`);
  }

  const account = await admin.get('/__shop-vm/account/', modelHeader);
  assert.strictEqual(account.status, 200);
  assert.strictEqual(account.body.page.kind, 'account');
  assert.strictEqual(account.body.page.username, 'baas');
  assert.strictEqual(account.headers.get('cache-control'), (await admin.get('/account/')).headers.get('cache-control'), 'zelfde cache-regel als de oude pagina');
  assert.match(account.headers.get('cache-control') || '', /no-store/);

  const preview = await admin.get('/__shop-vm/account/?voorbeeld=1', modelHeader);
  assert.match(preview.type, /html/, 'een voorbeeld komt als gewone pagina terug');
});
