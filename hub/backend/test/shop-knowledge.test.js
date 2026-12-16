// Kennisbank, landingspagina's en voetkolommen van de webshop (TAK-0048): zichtbaarheid, adressen, voet, overzicht, artikel en landing.
const test = require('node:test');
const assert = require('node:assert');
const Knowledge = require('../src/webshop/storefront-knowledge-core');
const KnowledgePages = require('../src/webshop/storefront-knowledge');
const { layout, renderWith, productPage } = require('../src/webshop/storefront-pages');
const { DEFAULT_SITE, normalizePage } = require('../src/webshop/shop-content');
const { createApp } = require('../src/server');
const { openDb } = require('../src/database/db');
const { createStore } = require('../src/platform/store');
const { createClient, createLogin, listen } = require('./helpers/http-client');

const PW = 'Tuin-Plan-2026!';
const servers = [];
test.after(() => { for (const server of servers) server.close(); });

const TODAY = '2026-12-16';
/** Een shop die voor zoekmachines is vrijgegeven (anders geen canonical of gegevens voor zoekmachines). */
const OPEN = { indexing: true, ordering: false, cartCount: 0, baseUrl: 'https://shop.example/', footerMethods: null };

/**
 * Een gesaneerde pagina zoals de shop hem uit de API krijgt.
 * @param {string} slug De naam in het adres.
 * @param {object} fields De velden.
 * @returns {object} De pagina.
 */
function page(slug, fields) {
  const checked = normalizePage(slug, { title: slug, blocks: [{ type: 'text', html: '<p>woorden </p>'.repeat(5) }], ...fields });
  assert.ifError(checked.error);
  return checked.page;
}

const PAGES = [
  page('druppelslang', { type: 'artikel', rubriek: 'installatiegidsen', publishedOn: '2026-12-10', title: 'Druppelslang aanleggen', intro: 'In 6 stappen', codes: ['AB.1'], categories: ['slangen'] }),
  page('winter', { type: 'artikel', rubriek: 'blog', publishedOn: '2026-12-12', title: 'Winterklaar maken' }),
  page('later', { type: 'artikel', rubriek: 'tips', publishedOn: '2027-01-01', title: 'Straks' }),
  page('hoveniers', { type: 'landing', title: 'Beregening voor hoveniers', intro: 'Alles voor de vakman', codes: ['AB.1'] }),
  page('verzenden', { title: 'Verzenden', column: 'klantenservice', order: 5 }),
  page('zakelijk', { title: 'Zakelijk bestellen', column: 'over-ons' }),
  page('verborgen', { title: 'Verborgen', column: 'niet' }),
];
const CATALOG = { groups: [], categories: [], products: [{ code: 'AB.1', slug: 'druppelslang-16', name: 'Druppelslang 16 mm', price: 10, priceIncl: 12.1, inStock: true, stock: 5, unit: 'stuk', image: '', categorySlug: 'slangen' }] };

test('zichtbaarheid en adressen: een toekomstige datum verbergt het artikel', () => {
  assert.deepStrictEqual(Knowledge.articlesOf(PAGES, TODAY).map((entry) => entry.slug), ['winter', 'druppelslang']);
  assert.deepStrictEqual(Knowledge.landingsOf(PAGES, TODAY).map((entry) => entry.slug), ['hoveniers']);
  assert.deepStrictEqual(PAGES.slice(0, 4).map(Knowledge.pagePathOf), ['kennisbank/installatiegidsen/druppelslang/', 'kennisbank/blog/winter/', 'kennisbank/tips/later/', 'advies/hoveniers/']);
  assert.strictEqual(Knowledge.pagePathOf(PAGES[4]), 'pagina/verzenden/');
  assert.strictEqual(Knowledge.readingMinutes(PAGES[0]), 1);
  assert.deepStrictEqual(Knowledge.articlesAbout(PAGES, 'ab.1', TODAY).map((entry) => entry.slug), ['druppelslang']);
});

test('de voet: kennisbank-links alleen met inhoud, pagina\'s in hun kolom, copyright', () => {
  const columns = Knowledge.footerColumns(PAGES, TODAY);
  assert.deepStrictEqual(columns.kennisbank.map((link) => link.label), ['Advies', 'Installatiegidsen', 'Blog']);
  assert.deepStrictEqual(columns.klantenservice.map((link) => link.path), ['pagina/verzenden/']);
  assert.deepStrictEqual(columns['over-ons'].map((link) => link.label), ['Zakelijk bestellen']);
  assert.deepStrictEqual(Knowledge.footerColumns([], TODAY).kennisbank, []);

  const html = renderWith({ site: DEFAULT_SITE, pages: PAGES }, () => layout({ root: './', title: 'T', description: '', body: '', groups: [] }));
  assert.match(html, /<strong>Kennisbank<\/strong>/);
  assert.match(html, /href=".\/kennisbank\/blog\/"/);
  assert.match(html, /href=".\/pagina\/verzenden\/"/);
  assert.doesNotMatch(html, /Verborgen/);
  assert.match(html, new RegExp(`© ${new Date().getFullYear()} AquaTech · Alle rechten voorbehouden`));
  const empty = renderWith({ site: DEFAULT_SITE, pages: [] }, () => layout({ root: './', title: 'T', description: '', body: '', groups: [] }));
  assert.doesNotMatch(empty, /<strong>Kennisbank<\/strong>/);
});

test('overzicht: kaartjes, rubrieken en zoeken', () => {
  const all = renderWith({ site: DEFAULT_SITE, pages: PAGES }, () => KnowledgePages.knowledgeIndexPage({ pages: PAGES, groups: [], today: TODAY }));
  assert.match(all, /Druppelslang aanleggen/);
  assert.match(all, /Installatiegids · 1 min/);
  assert.match(all, /Blog · 12-12-2026/);
  assert.doesNotMatch(all, /Straks/);
  assert.match(all, /<meta name="robots" content="noindex/);
  const open = renderWith({ site: DEFAULT_SITE, pages: PAGES }, () => KnowledgePages.knowledgeIndexPage({ pages: PAGES, groups: [], rubriek: 'blog', today: TODAY }), OPEN);
  assert.match(open, /rel="canonical" href="https:\/\/shop.example\/kennisbank\/blog\/"/);
  const blog = renderWith({ site: DEFAULT_SITE, pages: PAGES }, () => KnowledgePages.knowledgeIndexPage({ pages: PAGES, groups: [], rubriek: 'blog', today: TODAY }));
  assert.match(blog, /Winterklaar/);
  assert.doesNotMatch(blog, /Druppelslang aanleggen/);
  const found = renderWith({ site: DEFAULT_SITE, pages: PAGES }, () => KnowledgePages.knowledgeIndexPage({ pages: PAGES, groups: [], query: 'zesstappen', today: TODAY }));
  assert.match(found, /Geen artikelen gevonden/);
  assert.match(found, /noindex/);
});

test('artikel en landingspagina tonen de gekoppelde producten', () => {
  const article = renderWith({ site: DEFAULT_SITE, pages: PAGES }, () => KnowledgePages.articlePage({ page: PAGES[0], groups: [], catalog: CATALOG }), OPEN);
  assert.match(article, /Benodigde producten/);
  assert.match(article, /Druppelslang 16 mm/);
  assert.match(article, /"@type":"Article"/);
  assert.doesNotMatch(article, /In dit artikel/, 'één kop is geen inhoudsopgave');
  const long = page('lang', { type: 'artikel', rubriek: 'tips', blocks: [{ type: 'text', html: '<h2>Lengte</h2><p>a</p><h2>Drukregelaar</h2><p>b</p>' }] });
  const toc = renderWith({ site: DEFAULT_SITE, pages: PAGES }, () => KnowledgePages.articlePage({ page: long, groups: [], catalog: CATALOG }));
  assert.match(toc, /<h2 id="kop-2">Drukregelaar<\/h2>/);
  assert.match(toc, /href="#kop-1">Lengte/);
  const landing = renderWith({ site: DEFAULT_SITE, pages: PAGES }, () => KnowledgePages.landingPage({ page: PAGES[3], pages: PAGES, groups: [], catalog: CATALOG, today: TODAY }));
  assert.match(landing, /Populaire producten/);
  assert.match(landing, /Lees ook/);
  assert.match(landing, /Druppelslang aanleggen/);
  const advice = renderWith({ site: DEFAULT_SITE, pages: PAGES }, () => KnowledgePages.adviceIndexPage({ pages: PAGES, groups: [], today: TODAY }));
  assert.match(advice, /Beregening voor hoveniers/);
});

test('productpagina: Handig om te lezen alleen met een gekoppeld artikel', () => {
  const product = CATALOG.products[0];
  const withArticle = renderWith({ site: DEFAULT_SITE, pages: PAGES }, () => productPage(product, []));
  assert.match(withArticle, /Handig om te lezen/);
  assert.match(withArticle, /kennisbank\/installatiegidsen\/druppelslang\//);
  const without = renderWith({ site: DEFAULT_SITE, pages: [] }, () => productPage(product, []));
  assert.doesNotMatch(without, /Handig om te lezen/);
});

test('adressen: een gepubliceerd artikel staat op /kennisbank/, een concept en een toekomstig artikel geven 404', async () => {
  const db = openDb();
  const store = createStore(db);
  const main = store.ensureTenant().id;
  await store.createAccount(main, { username: 'baas', displayName: 'Baas', role: 'beheerder', password: PW }, { platformAdmin: true });
  const { server, base } = await listen(createApp({ env: { MULTITENANCY: '1' }, secret: 'f'.repeat(64), db }));
  servers.push(server);
  const admin = await createLogin(base, { password: PW })('baas');
  const anonymous = createClient(base);
  assert.strictEqual((await admin.put('/app/api/admin/settings', { storefront: true })).status, 200);
  assert.strictEqual((await admin.post('/app/api/stock/items', { code: 'AB.1', name: 'Druppelslang', onHand: 5, salePrice: 10 })).status, 201);
  const block = [{ type: 'text', html: '<p>Begin met de lengte.</p>' }];
  /**
   * Slaat een pagina op als concept en publiceert hem.
   * @param {string} slug De naam in het adres.
   * @param {object} fields De velden.
   * @param {boolean} [publish] Publiceren (standaard) of alleen concept.
   * @returns {Promise<void>}
   */
  const save = async (slug, fields, publish = true) => {
    assert.strictEqual((await admin.put(`/app/api/admin/shop-content/pages/${slug}`, { title: slug, blocks: block, ...fields })).status, 200);
    if (publish) assert.strictEqual((await admin.post(`/app/api/admin/shop-content/pages/${slug}/publish`, {})).status, 200);
  };
  await save('gids', { title: 'Gids', type: 'artikel', rubriek: 'installatiegidsen', publishedOn: '2020-01-01', codes: ['AB.1'] });
  await save('concept', { type: 'artikel', rubriek: 'tips' }, false);
  await save('toekomst', { type: 'artikel', rubriek: 'tips', publishedOn: '2999-01-01' });
  await save('hoveniers', { title: 'Voor hoveniers', type: 'landing', codes: ['AB.1'] });

  assert.match((await anonymous.get('/kennisbank/')).text, /Gids/);
  assert.match((await anonymous.get('/kennisbank/installatiegidsen/gids/')).text, /Begin met de lengte/);
  assert.strictEqual((await anonymous.get('/kennisbank/tips/gids/')).status, 404, 'verkeerde rubriek');
  assert.strictEqual((await anonymous.get('/kennisbank/tips/concept/')).status, 404, 'concept is niet openbaar');
  assert.strictEqual((await anonymous.get('/kennisbank/tips/toekomst/')).status, 404, 'toekomstige datum is nog verborgen');
  assert.strictEqual((await anonymous.get('/kennisbank/onzin/')).status, 404);
  assert.strictEqual((await anonymous.get('/kennisbank/constructor/')).status, 404, 'geen eigenschap van Object als rubriek');
  assert.strictEqual((await anonymous.get('/pagina/gids/')).status, 404, 'een artikel staat niet onder /pagina/');
  assert.match((await anonymous.get('/advies/hoveniers/')).text, /Voor hoveniers/);
  assert.match((await anonymous.get('/advies/')).text, /Voor hoveniers/);
  assert.strictEqual((await anonymous.get('/advies/gids/')).status, 404);
  assert.match((await admin.get('/kennisbank/tips/concept/?voorbeeld=1')).text, /concept/);
});
