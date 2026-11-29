// Tweerichtingssynchronisatie voorraad <-> WooCommerce tegen een nagebootste
// webshop: koppelen op code/sku, prijs en voorraad terugschrijven, verkopen
// in de webshop afboeken, prijswijziging in de webshop overnemen.
process.env.SHOP_ALLOW_INSECURE = '1';
const test = require('node:test');
const assert = require('node:assert');
const { openDb } = require('../src/database/db');
const { createStore } = require('../src/platform/store');
const { createStockStore } = require('../src/artikelen/stock');
const { createShopStore } = require('../src/webshop/shop');
const { createShopSync, fullSyncDue } = require('../src/webshop/shop-sync');
const { sanitizeShop } = require('../src/webshop/woocommerce');

/**
 * Nagebootste WooCommerce REST API v3: producten in een map, prijzen incl. btw.
 * @param {Map<string, object>} products Producten op id.
 * @returns {{ fetchImpl: Function, calls: object[], products: Map }} Nagebootste fetch, gedane verzoeken en de producten.
 */
function fakeShop(products) {
  const calls = [];
  /**
   * Beantwoordt één verzoek: batch-wijziging of productenlijst (met include).
   * @param {string} url Adres van het verzoek.
   * @param {object} [options] Fetch-opties (method, headers, body).
   * @returns {Promise<object>} Antwoord zoals fetch het geeft.
   */
  const fetchImpl = async (url, options = {}) => {
    const requestUrl = new URL(url);
    calls.push({ method: options.method || 'GET', path: requestUrl.pathname, body: options.body ? JSON.parse(options.body) : null });
    /**
     * Een geslaagd JSON-antwoord.
     * @param {*} body De inhoud.
     * @returns {object} Antwoord zoals fetch het geeft.
     */
    const json = (body) => ({ ok: true, status: 200, headers: new Headers({ 'x-wp-totalpages': '1' }), text: async () => JSON.stringify(body) });
    if (!options.headers || !String(options.headers.Authorization || '').startsWith('Basic ')) return { ok: false, status: 401, headers: new Headers(), text: async () => '{}' };
    if (requestUrl.pathname.endsWith('/products/batch')) {
      const body = JSON.parse(options.body);
      return json({ update: body.update.map((update) => {
        const current = products.get(String(update.id));
        if (!current) return { id: update.id, error: { message: 'Onbekend product' } };
        if (update.regular_price !== undefined) current.regular_price = update.regular_price;
        if (update.stock_quantity !== undefined) { current.stock_quantity = update.stock_quantity; current.manage_stock = true; }
        return current;
      }) });
    }
    const include = requestUrl.searchParams.get('include');
    const list = [...products.values()].filter((product) => !include || include.split(',').includes(String(product.id)));
    return json(list.map((product) => ({ ...product, price: product.regular_price })));
  };
  return { fetchImpl, calls, products };
}

/**
 * Database met voorraad, webshopkoppeling en synchronisatie tegen de nagebootste webshop.
 * @param {Map<string, object>} products Producten in de webshop.
 * @param {object} source Instelling shopSource.
 * @returns {object} db, tid, stock, sync, fake (webshop) en settings.
 */
function setup(products, source) {
  const db = openDb();
  const store = createStore(db);
  const tid = store.ensureTenant().id;
  const settings = new Map(Object.entries({ shopSource: sanitizeShop(source), shopConsumerKey: 'ck_test_1234567890', shopConsumerSecret: 'cs_test_1234567890' }));
  const stock = createStockStore(db);
  const shop = createShopStore(db);
  const fake = fakeShop(products);
  const sync = createShopSync({ db, shop, stock, settingsFor: () => ({ get: (key) => settings.get(key) }), fetchImpl: fake.fetchImpl, log: { warn() {} } });
  return { db, tid, stock, sync, fake, settings };
}

/**
 * Een WooCommerce-product als [id, product] voor een Map.
 * @param {number} id Product-id.
 * @param {string} sku Sku (= artikelcode).
 * @param {string} regular Prijs incl. btw.
 * @param {number|null} stockQty Voorraad in de webshop (null = niet bijgehouden).
 * @returns {Array} [id als tekst, product].
 */
const product = (id, sku, regular, stockQty) => [String(id), { id, sku, name: sku, regular_price: String(regular), manage_stock: stockQty != null, stock_quantity: stockQty, status: 'publish', meta_data: [] }];

test('webshop: Aquatech is de bron voor prijs en voorraad, verkopen in de webshop komen terug', async () => {
  const products = new Map([product(11, 'PE-25', '2.42', 7), product(12, 'VAL-24V', '48.40', null), product(13, 'ANDER', '1.00', 3)]);
  const { tid, stock, sync, fake } = setup(products, { url: 'http://shop.test', mode: 'rest', push: true, pricesIncludeTax: true, vatRate: 21 });
  const user = { id: null, display_name: 'Test' };
  // PE-25 is nieuw (stand 0): neemt de webshopvoorraad en -prijs over.
  const pe = stock.create(tid, user, { code: 'PE-25', name: 'PE-buis', unit: 'm' }).item;
  // VAL-24V heeft een eigen prijs en stand: die gaan naar de webshop.
  const val = stock.create(tid, user, { code: 'VAL-24V', name: 'Ventiel', salePrice: 45, vatRate: 21, onHand: 6 }).item;
  // Niet meesturen.
  stock.create(tid, user, { code: 'ANDER', name: 'Ander', salePrice: 9, shopSync: false });

  const s1 = await sync.run(tid);
  assert.strictEqual(s1.linked, 2);
  let item = stock.get(tid, pe.id);
  assert.strictEqual(item.onHand, 7);
  assert.strictEqual(item.salePrice, 2);
  assert.strictEqual(item.shop.productId, '11');
  assert.strictEqual(stock.get(tid, val.id).shop.pending, false);
  assert.strictEqual(products.get('12').regular_price, '54.45');
  assert.strictEqual(products.get('12').stock_quantity, 6);
  assert.strictEqual(products.get('13').regular_price, '1.00');

  // Verkocht in de webshop: 2 PE-25. Prijs in Aquatech gewijzigd voor het ventiel.
  products.get('11').stock_quantity = 5;
  stock.update(tid, val.id, { salePrice: 50 });
  assert.strictEqual(stock.get(tid, val.id).shop.pending, true);
  const s2 = await sync.run(tid);
  assert.strictEqual(s2.soldInShop, 2);
  item = stock.get(tid, pe.id);
  assert.strictEqual(item.onHand, 5);
  assert.ok(item.movements.some((movement) => movement.source === 'webshop' && movement.qty === -2));
  assert.strictEqual(products.get('12').regular_price, '60.50');

  // Snelle ronde: alleen gewijzigde artikelen, eerst hun stand opvragen.
  products.get('11').stock_quantity = 4; // nog een verkoop
  stock.move(tid, user, pe.id, { kind: 'ontvangst', qty: 20 });
  fake.calls.length = 0;
  await sync.run(tid, { full: false });
  assert.ok(fake.calls[0].path.endsWith('/products'));
  assert.strictEqual(stock.get(tid, pe.id).onHand, 24);
  assert.strictEqual(products.get('11').stock_quantity, 24);

  // Prijs in de webshop aangepast, in Aquatech niet: Aquatech neemt hem over.
  products.get('12').regular_price = '72.60';
  await sync.run(tid);
  assert.strictEqual(stock.get(tid, val.id).salePrice, 60);

  // Gereserveerd voor een werkorder telt niet als beschikbaar in de webshop.
  assert.strictEqual(products.get('12').stock_quantity, 6);
});

test('webshop: zonder terugschrijven blijft de webshop leidend; fouten blijven zichtbaar', async () => {
  const products = new Map([product(21, 'PE-25', '2.42', 7)]);
  const { tid, stock, sync, settings } = setup(products, { url: 'http://shop.test', mode: 'rest', push: false, pricesIncludeTax: true, vatRate: 21 });
  const it = stock.create(tid, null, { code: 'PE-25', name: 'PE-buis', salePrice: 9, onHand: 1 }).item;
  await sync.run(tid);
  assert.strictEqual(stock.get(tid, it.id).salePrice, 2);
  assert.strictEqual(products.get('21').stock_quantity, 7);
  assert.deepStrictEqual(await sync.run(tid, { full: false }), { skipped: 'no_push' });

  // Terugschrijven aan met verkeerde sleutels: artikel blijft 'nog te versturen' met de fout.
  settings.set('shopSource', sanitizeShop({ url: 'http://shop.test', mode: 'rest', push: true }));
  stock.update(tid, it.id, { salePrice: 3 });
  settings.set('shopConsumerKey', '');
  await assert.rejects(sync.run(tid), /consumer key/);
  settings.set('shopConsumerKey', 'ck_test_1234567890');
  await sync.run(tid);
  assert.strictEqual(products.get('21').regular_price, '3.63');
  assert.strictEqual(stock.get(tid, it.id).shop.error, '');
});

test('webshop: een artikel in de modus factor neemt de prijs nooit over uit de webshop', async () => {
  const products = new Map([product(22, 'FAC-1', '2.42', 7)]);
  const { tid, stock, sync } = setup(products, { url: 'http://shop.test', mode: 'rest', push: false, pricesIncludeTax: true, vatRate: 21 });
  const factorItem = stock.create(tid, null, { code: 'FAC-1', name: 'Factorartikel', salePrice: 9, onHand: 1, priceMode: 'factor' }).item;
  const fixedItem = stock.create(tid, null, { code: 'VAST-1', name: 'Vast artikel', salePrice: 9, onHand: 1 }).item;
  products.set('23', { ...products.get('22'), id: 23, sku: 'VAST-1' });
  await sync.run(tid);
  assert.strictEqual(stock.get(tid, factorItem.id).salePrice, 9, 'de berekende prijs blijft staan');
  assert.strictEqual(stock.get(tid, fixedItem.id).salePrice, 2, 'een vast artikel volgt de webshop zoals altijd');
});

test('webshop: spiegelen staat standaard uit (FU-15)', () => {
  assert.strictEqual(sanitizeShop({ url: 'http://shop.test', mode: 'rest' }).mirror, false);
  assert.strictEqual(sanitizeShop({ url: 'http://shop.test', mode: 'rest', mirror: true }).mirror, true);
});

test('webshop: alles uit de webshop wordt voorraad, rest gearchiveerd en weer teruggezet', async () => {
  const products = new Map([product(21, 'PE-25', '2.42', 4), product(22, '', '10.00', null)]);
  const { tid, stock, sync } = setup(products, { url: 'http://shop.test', mode: 'rest', push: false, mirror: true, pricesIncludeTax: true, vatRate: 21 });
  const user = { id: null, display_name: 'Test' };
  const oud = stock.create(tid, user, { code: 'OUD-1', name: 'Oud artikel' }).item;

  const first = await sync.run(tid);
  assert.strictEqual(first.created, 2);
  // FU-15: een artikel dat in de Hub is aangemaakt hing nooit aan een webshopproduct en blijft staan.
  assert.strictEqual(first.archived, 0);
  assert.strictEqual(stock.get(tid, oud.id).archived, false);
  const codes = stock.list(tid).map((item) => item.code).sort();
  assert.deepStrictEqual(codes, ['OUD-1', 'PE-25', 'WC-22']);

  // Tweede ronde: niets nieuw, product zonder sku blijft op dezelfde regel.
  const second = await sync.run(tid);
  assert.strictEqual(second.created, 0);
  assert.strictEqual(second.archived, 0);

  // Product verdwijnt uit de webshop: gearchiveerd; komt terug: hersteld.
  const gone = products.get('21');
  products.delete('21');
  assert.strictEqual((await sync.run(tid)).archived, 1);
  products.set('21', gone);
  assert.strictEqual((await sync.run(tid)).restored, 1);
  assert.deepStrictEqual(stock.list(tid).map((item) => item.code).sort(), ['OUD-1', 'PE-25', 'WC-22']);
});

test('webshop: nieuwe artikelen krijgen normale prijs en btw van de koppeling; product zonder voorraadbeheer blijft zo', async () => {
  const products = new Map([product(31, 'ACT-1', '12.10', null)]);
  products.get('31').sale_price = '9.99';
  const { tid, stock, sync, fake } = setup(products, { url: 'http://shop.test', mode: 'rest', push: true, mirror: true, pricesIncludeTax: true, vatRate: 9 });
  const first = await sync.run(tid);
  assert.strictEqual(first.created, 1);
  assert.strictEqual(first.skippedProducts, 0);
  const item = stock.list(tid).find((entry) => entry.code === 'ACT-1');
  assert.strictEqual(item.vatRate, 9);
  assert.strictEqual(item.salePrice, 11.1);
  assert.strictEqual(products.get('31').manage_stock, false, 'voorraadbeheer in de webshop blijft uit');
  assert.ok(!fake.calls.some((call) => call.method === 'POST'), 'niets teruggeschreven');
});

test('webshop zonder voorraadbeheer: overgenomen artikelen volgen de webshopstatus tot Aquatech de voorraad bijhoudt', async () => {
  const { createStorefrontData } = require('../src/webshop/storefront-data');
  const products = new Map();
  const { db, tid, stock } = setup(products, { url: 'http://shop.test', mode: 'rest', push: true, pricesIncludeTax: true, vatRate: 21 });
  const user = { id: null, display_name: 'Test' };
  const shop = createShopStore(db);
  const base = { currency: 'EUR', url: '', image: '', categories: [], code: '', parentId: null, attributes: [], type: 'simple', price: 10, stockQty: null };
  shop.replaceProducts(tid, [{ ...base, id: '31', sku: 'GEEN-AANTAL', name: 'Geen aantal', inStock: true }, { ...base, id: '32', sku: 'UIT', name: 'Uit', inStock: false }], new Date().toISOString());
  const imported = stock.importShop(tid, shop.products(tid), ['31', '32']);
  assert.strictEqual(imported.created, 2);
  const inShop = stock.findCode(tid, 'GEEN-AANTAL');
  assert.strictEqual(stock.get(tid, inShop.id).stockManaged, false);

  const data = createStorefrontData(db);
  /**
   * Leest de producten van de shop opnieuw (zonder cache).
   * @returns {object[]} De producten.
   */
  const catalog = () => { data.clearCache(); return data.catalogOf(tid).products; };
  assert.strictEqual(catalog().find((entry) => entry.code === 'GEEN-AANTAL').inStock, true, 'op voorraad volgens de webshop');
  assert.strictEqual(catalog().find((entry) => entry.code === 'UIT').inStock, false, 'uitverkocht volgens de webshop');

  // Een verkoop (afboeking) zet het beheer niet aan; een ontvangst wel, daarna telt de stand.
  stock.book(tid, inShop.id, -1, { kind: 'afboeking', source: 'webshop', user });
  assert.strictEqual(stock.get(tid, inShop.id).stockManaged, false);
  stock.book(tid, inShop.id, 5, { kind: 'ontvangst', source: 'handmatig', user });
  assert.strictEqual(stock.get(tid, inShop.id).stockManaged, true);
  assert.strictEqual(catalog().find((entry) => entry.code === 'GEEN-AANTAL').inStock, true);
  stock.book(tid, inShop.id, -4, { kind: 'afboeking', source: 'handmatig', user });
  assert.strictEqual(catalog().find((entry) => entry.code === 'GEEN-AANTAL').inStock, false, 'met voorraadbeheer telt de stand');
});

test('fullSyncDue: standaard één keer per nacht, na 04:00 Nederlandse tijd', () => {
  const syncedAt = '2026-11-19T03:10:00.000Z'; // 04:10 Nederlandse tijd
  assert.equal(sanitizeShop({ url: 'https://shop.example' }).syncSchedule, 'night');
  assert.equal(fullSyncDue('night', null, new Date('2026-11-19T12:00:00Z')), true);
  assert.equal(fullSyncDue('night', { syncedAt }, new Date('2026-11-19T12:00:00Z')), false);
  assert.equal(fullSyncDue('night', { syncedAt }, new Date('2026-11-20T02:00:00Z')), false); // 03:00 lokaal
  assert.equal(fullSyncDue('night', { syncedAt }, new Date('2026-11-20T03:30:00Z')), true); // 04:30 lokaal
  assert.equal(fullSyncDue('hourly', { syncedAt }, new Date('2026-11-19T03:40:00Z')), false);
  assert.equal(fullSyncDue('hourly', { syncedAt }, new Date('2026-11-19T04:20:00Z')), true);
  assert.equal(fullSyncDue('tenmin', { syncedAt }, new Date('2026-11-19T03:20:00Z')), true);
  // Mislukte poging: een uur wachten.
  const failed = { syncedAt, lastAttemptAt: '2026-11-20T03:30:00.000Z', lastError: 'De webshop is niet bereikbaar.' };
  assert.equal(fullSyncDue('night', failed, new Date('2026-11-20T03:50:00Z')), false);
  assert.equal(fullSyncDue('night', failed, new Date('2026-11-20T04:40:00Z')), true);
  // Geslaagde ronde (lastError leeg, poging iets later dan het ophalen): geen extra wachttijd.
  const ok = { syncedAt: '2026-11-19T12:00:00.000Z', lastAttemptAt: '2026-11-19T12:00:05.000Z', lastError: null };
  assert.equal(fullSyncDue('tenmin', ok, new Date('2026-11-19T12:10:00Z')), true);
});

test('webshop: een ronde zonder verschillen kost een vast aantal queries, ook bij veel artikelen', async () => {
  const entries = [];
  for (let number = 1; number <= 60; number++) entries.push(product(100 + number, `ART-${number}`, '12.10', 5));
  const products = new Map(entries);
  const { db, tid, stock, sync } = setup(products, { url: 'http://shop.test', mode: 'rest', push: true, pricesIncludeTax: true, vatRate: 21 });
  for (let number = 1; number <= 60; number++) stock.create(tid, null, { code: `ART-${number}`, name: `Artikel ${number}`, salePrice: 10, vatRate: 21, onHand: 5 });
  await sync.run(tid);
  await sync.run(tid);

  let queries = 0;
  const prepare = db.prepare.bind(db);
  /**
   * Een getelde versie van db.prepare.
   * @param {string} sql De SQL.
   * @returns {object} Het statement, met getelde get/all/run.
   */
  db.prepare = (sql) => {
    const statement = prepare(sql);
    return new Proxy(statement, { get: (target, property) => (['get', 'all', 'run'].includes(property)
      ? (...args) => { queries++; return target[property](...args); }
      : typeof target[property] === 'function' ? target[property].bind(target) : target[property]) });
  };
  const summary = await sync.run(tid);
  db.prepare = prepare;
  assert.strictEqual(summary.updated, 0);
  assert.strictEqual(summary.failed, 0);
  assert.ok(queries < 25, `een ronde zonder verschillen deed ${queries} queries (60 artikelen)`);

  // Een product dat uit de webshop verdwijnt, verdwijnt ook uit de opgeslagen lijst; de rest blijft staan.
  products.delete('101');
  await sync.run(tid);
  const stored = db.prepare('SELECT COUNT(*) AS n FROM shop_products WHERE tenant_id = ?').get(tid).n;
  assert.strictEqual(Number(stored), 59);
});

test('webshop: ontbrekende producten toevoegen schrijft niets terug, archiveert niets en wijzigt niets', async () => {
  const products = new Map([product(21, 'BESTAAT', '12.10', 4), product(22, '', '24.20', null), product(23, '110-12', '99.96', 2), product(24, '10,62', '1.00', 1)]);
  const source = { url: 'http://shop.test', mode: 'rest', push: true, pushStock: true, mirror: false, pricesIncludeTax: true, vatRate: 21 };
  const { tid, stock, sync, db, fake, settings } = setup(products, source);
  const user = { id: null, display_name: 'Test' };
  const existing = stock.create(tid, user, { code: 'BESTAAT', name: 'Bestaand artikel', salePrice: 5, onHand: 9 }).item;
  // Een eerder overgenomen product zonder sku (code WC-<id>) waarvan de koppeling weg is.
  const wooCoded = stock.create(tid, user, { code: 'WC-22', name: 'Zonder sku', salePrice: 7 }).item;
  // Een eigen artikel dat niet in de webshop staat: mag niet gearchiveerd worden.
  const own = stock.create(tid, user, { code: 'EIGEN', name: 'Eigen artikel', salePrice: 3 }).item;

  const out = await sync.run(tid, { addMissing: true });
  assert.strictEqual(out.created, 1, '110-12 is nieuw');
  assert.strictEqual(out.skippedProducts, 1, 'de sku met een komma kan geen artikelcode zijn');
  assert.strictEqual(out.skippedList.length, 1);
  assert.match(out.skippedList[0].reason, /tekens die niet mogen/, 'de reden staat per product');
  assert.strictEqual(out.skippedList[0].sku, '10,62');
  assert.ok(fake.calls.every((call) => call.method === 'GET'), 'er wordt niets naar de webshop geschreven, ook niet met terugschrijven aan');
  assert.strictEqual(products.get('21').regular_price, '12.10');
  assert.strictEqual(products.get('21').stock_quantity, 4);
  assert.strictEqual(stock.get(tid, existing.id).salePrice, 5, 'bestaande prijs blijft');
  assert.strictEqual(stock.get(tid, existing.id).onHand, 9, 'bestaande voorraad blijft');
  assert.strictEqual(stock.get(tid, own.id).archived, false);
  const added = db.prepare('SELECT code, archived, shop_product_id FROM stock_items WHERE tenant_id = ? AND code = ?').get(tid, '110-12');
  assert.ok(added);
  assert.strictEqual(String(added.shop_product_id), '23');
  assert.strictEqual(db.prepare('SELECT COUNT(*) AS n FROM stock_items WHERE tenant_id = ?').get(tid).n, 4, 'WC-22 is niet dubbel aangemaakt');

  // Opnieuw draaien maakt niets dubbel.
  assert.strictEqual((await sync.run(tid, { addMissing: true })).created, 0);

  // Een gewone ronde (zonder terugschrijven) koppelt het WC-<id>-artikel weer aan zijn product.
  settings.set('shopSource', sanitizeShop({ ...source, push: false }));
  await sync.run(tid);
  assert.strictEqual(stock.get(tid, wooCoded.id).shop.productId, '22');
});

test('webshop: een overgeslagen product krijgt de reden, ook als de code al bij een ander artikel hoort', () => {
  const { tid, stock } = setup(new Map(), { url: 'http://shop.test', mode: 'rest', mirror: false });
  const user = { id: null, display_name: 'Test' };
  stock.create(tid, user, { code: 'DUBBEL', name: 'Eigen artikel', salePrice: 1 });
  const products = [
    { id: '70', type: 'simple', sku: 'DUBBEL', code: '', name: 'Zelfde sku', price: 1, attributes: [], parentId: null },
    { id: '71', type: 'simple', sku: 'X'.repeat(41), code: '', name: 'Te lange sku', price: 1, attributes: [], parentId: null },
    { id: '72', type: 'variation', sku: 'LOS-1', code: '', name: 'Wees', price: 1, attributes: [], parentId: '999' },
  ];
  const events = [];
  const out = stock.addMissingShop(tid, products, () => null, { onProgress: (event) => events.push(event) });
  assert.strictEqual(out.created, 0);
  assert.strictEqual(out.skippedProducts, 3);
  const reasons = Object.fromEntries(out.skippedList.map((entry) => [entry.productId, entry.reason]));
  assert.match(reasons['70'], /bestaat al als artikel «Eigen artikel»/);
  assert.match(reasons['71'], /langer dan 40/);
  assert.match(reasons['72'], /hoofdproduct/);
  assert.ok(events.some((event) => event.step === 'overgeslagen' && event.items.length === 3), 'de lijst komt ook als voortgangsmelding');
});

test('webshop: een gearchiveerd los artikel met de code van een webshopproduct wordt teruggezet en gekoppeld', () => {
  const { tid, stock, db } = setup(new Map(), { url: 'http://shop.test', mode: 'rest', mirror: false });
  const user = { id: null, display_name: 'Test' };
  const archived = stock.create(tid, user, { code: '110-12', name: 'Bronkop 110', salePrice: 5 }).item;
  db.prepare('UPDATE stock_items SET archived = 1 WHERE tenant_id = ? AND id = ?').run(tid, archived.id);
  const product = { id: '6845', type: 'simple', sku: '110-12', code: '', name: 'Bronkop 110 mm', price: 6, attributes: [], parentId: null };
  const out = stock.addMissingShop(tid, [product], () => null, { vatRate: 21, priceOf: (item) => item.price });
  assert.strictEqual(out.created, 0);
  assert.strictEqual(out.restored, 1);
  assert.strictEqual(out.skippedProducts, 0);
  const row = db.prepare('SELECT archived, shop_product_id, sale_price FROM stock_items WHERE tenant_id = ? AND id = ?').get(tid, archived.id);
  assert.strictEqual(Number(row.archived), 0);
  assert.strictEqual(String(row.shop_product_id), '6845');
  assert.strictEqual(Number(row.sale_price), 5, 'de prijs blijft zoals hij was');
});

test('webshop: gearchiveerde en losse subartikelen met de code van een webshopproduct worden teruggezet en gekoppeld zonder naar de webshop te schrijven', () => {
  const { tid, stock, db } = setup(new Map(), { url: 'http://shop.test', mode: 'rest', mirror: false });
  const user = { id: null, display_name: 'Test' };
  const articleGroup = stock.create(tid, user, { code: 'BRONKOP', name: 'Bronkop', salePrice: 5 }).item;
  const hidden = stock.create(tid, user, { code: '110-12', name: 'Bronkop 110', salePrice: 5 }).item;
  const visible = stock.create(tid, user, { code: '110-14', name: 'Bronkop 110 b', salePrice: 5 }).item;
  const linkedElsewhere = stock.create(tid, user, { code: '110-16', name: 'Bronkop 110 c', salePrice: 5 }).item;
  const hiddenByOldVersion = stock.create(tid, user, { code: '110-18', name: 'Bronkop 110 d', salePrice: 5 }).item;
  db.prepare('UPDATE stock_items SET is_group = 1, archived = 1 WHERE tenant_id = ? AND id = ?').run(tid, articleGroup.id);
  for (const item of [hidden, visible, linkedElsewhere, hiddenByOldVersion]) db.prepare('UPDATE stock_items SET group_id = ?, shop_sync = 1 WHERE tenant_id = ? AND id = ?').run(articleGroup.id, tid, item.id);
  db.prepare('UPDATE stock_items SET archived = 1, archived_by_parent = 1 WHERE tenant_id = ? AND id = ?').run(tid, hidden.id);
  db.prepare('UPDATE stock_items SET shop_product_id = ? WHERE tenant_id = ? AND id = ?').run('9001', tid, linkedElsewhere.id);
  db.prepare('UPDATE stock_items SET shop_product_id = ?, shop_sync = 0 WHERE tenant_id = ? AND id = ?').run('6850', tid, hiddenByOldVersion.id);
  const products = [
    { id: '6845', type: 'simple', sku: '110-12', code: '', name: 'Bronkop 110 mm', price: 6, attributes: [], parentId: null },
    { id: '6846', type: 'simple', sku: '110-14', code: '', name: 'Bronkop 110 b', price: 6, attributes: [], parentId: null },
    { id: '9001', type: 'simple', sku: 'ANDERS', code: '', name: 'Ander product', price: 6, attributes: [], parentId: null },
    { id: '6848', type: 'simple', sku: '110-16', code: '', name: 'Bronkop 110 c', price: 6, attributes: [], parentId: null },
    { id: '6850', type: 'simple', sku: '110-18', code: '', name: 'Bronkop 110 d', price: 6, attributes: [], parentId: null },
  ];
  const out = stock.addMissingShop(tid, products, () => null, { vatRate: 21, priceOf: (item) => item.price });
  assert.strictEqual(out.restored, 2);
  /**
   * Leest de koppelingsvelden van een artikel.
   * @param {string} id Id van het artikel.
   * @returns {object} De rij.
   */
  const row = (id) => db.prepare('SELECT archived, archived_by_parent, shop_product_id, shop_sync FROM stock_items WHERE tenant_id = ? AND id = ?').get(tid, id);
  assert.deepStrictEqual([Number(row(hidden.id).archived), Number(row(hidden.id).archived_by_parent), String(row(hidden.id).shop_product_id), Number(row(hidden.id).shop_sync)], [0, 0, '6845', 1], 'een teruggezet subartikel staat in de eigen webshop');
  assert.deepStrictEqual([String(row(visible.id).shop_product_id), Number(row(visible.id).shop_sync)], ['6846', 1], 'een zichtbaar subartikel blijft in de eigen webshop');
  assert.strictEqual(Number(row(hiddenByOldVersion.id).shop_sync), 0, 'een subartikel dat bewust op concept staat blijft op concept (FU-38)');
  assert.strictEqual(Number(db.prepare('SELECT archived FROM stock_items WHERE tenant_id = ? AND id = ?').get(tid, articleGroup.id).archived), 0, 'de artikelgroep gaat mee terug');
  assert.strictEqual(String(row(linkedElsewhere.id).shop_product_id), '9001', 'een artikel dat al aan een ander product hangt blijft zoals het was');
  assert.ok(out.skippedList.some((entry) => entry.productId === '6848'));
});

test('webshop: een nieuwe variatie bij een bestaand variabel artikel krijgt de naam hoofdnaam + waarde', () => {
  const { tid, stock, db } = setup(new Map(), { url: 'http://shop.test', mode: 'rest', mirror: false });
  const user = { id: null, display_name: 'Test' };
  const parent = stock.create(tid, user, { code: 'KRAAN', name: 'Kogelkraan', salePrice: 5 }).item;
  db.prepare('UPDATE stock_items SET is_group = 1, shop_product_id = ?, attributes = ? WHERE tenant_id = ? AND id = ?')
    .run('60', JSON.stringify([{ name: 'Maat', values: ['1/2'] }]), tid, parent.id);
  const parentProduct = { id: '60', type: 'variable', sku: 'KRAAN', code: '', name: 'Kogelkraan', price: 5, attributes: [], parentId: null };
  const variation = { id: '61', type: 'variation', parentId: '60', sku: 'KRAAN-34', code: '', name: 'Kogelkraan 3/4', price: 6, attributes: [{ name: 'Maat', option: '3/4' }], stockQty: null };
  /**
   * Koppelt alleen het bestaande artikelgroep aan zijn webshopproduct.
   * @param {{ code: string }} item Het artikel.
   * @returns {object|null} Het webshopproduct of null.
   */
  const match = (item) => (item.code === 'KRAAN' ? parentProduct : null);
  const out = stock.addMissingShop(tid, [parentProduct, variation], match, { vatRate: 21, priceOf: (item) => item.price });
  assert.strictEqual(out.created, 1);
  const added = db.prepare('SELECT name, group_id FROM stock_items WHERE tenant_id = ? AND code = ?').get(tid, 'KRAAN-34');
  assert.ok(added.name.startsWith('Kogelkraan'), `naam: ${added.name}`);
  assert.ok(!added.name.includes('undefined'));
  assert.strictEqual(String(added.group_id), String(parent.id));
});
