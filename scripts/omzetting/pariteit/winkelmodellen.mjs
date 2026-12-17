#!/usr/bin/env node
// Golden outputs of the shop page view models of the old storefront (hub/backend/src/webshop), for the parity test of the
// PHP port (Melding: TAK-0183): the catalogue built from the API feed (api-storefront-data.js catalogFromFeed with
// storefront-data.js buildCatalog and category-tree.js placeIn), the published content (api-shop-content.js contentFrom),
// and the contact page model with its layout and head (storefront-vue-model.js layoutModelOf/headModelOf,
// storefront-vue-contact-model.js). The clock is frozen, so the footer year and the published pages are the same on
// every run; a seeded random generator makes the same cases on every run.
// Output: backend/tests/Fixtures/Pariteit/winkelmodellen.json (committed). Regenerate after a change in the old storefront:
//   node scripts/omzetting/pariteit/winkelmodellen.mjs
// Check mode: node scripts/omzetting/pariteit/winkelmodellen.mjs --check  (fails when the committed file is stale)
import { createRequire } from 'node:module';
import { readFileSync, writeFileSync } from 'node:fs';
import { fileURLToPath } from 'node:url';
import path from 'node:path';
import vm from 'node:vm';

/** The frozen moment of every case (a summer morning in Amsterdam). */
const NOW = Date.parse('2026-06-15T08:00:00Z');
const RealDate = Date;
/** A Date whose "now" is NOW; every other use is the real Date. */
class FrozenDate extends RealDate {
  /**
   * A date; without arguments the frozen moment.
   * @param {...any} args The arguments of Date.
   */
  constructor(...args) {
    if (args.length === 0) super(NOW);
    else super(...args);
  }

  /**
   * The frozen moment in milliseconds.
   * @returns {number} NOW.
   */
  static now() {
    return NOW;
  }
}
globalThis.Date = /** @type {DateConstructor} */ (/** @type {unknown} */ (FrozenDate));

const require = createRequire(import.meta.url);
const root = path.resolve(path.dirname(fileURLToPath(import.meta.url)), '../../..');
const shop = path.join(root, 'hub/backend/src/webshop');
const { catalogFromFeed } = require(path.join(shop, 'api-storefront-data.js'));
const { contentFrom } = require(path.join(shop, 'api-shop-content.js'));
const { contactPageModel } = require(path.join(shop, 'storefront-vue-contact-model.js'));
const CmsModels = require(path.join(shop, 'storefront-vue-cms-model.js'));
const { homePageModel } = require(path.join(shop, 'storefront-vue-home-model.js'));
const Knowledge = require(path.join(shop, 'storefront-knowledge-core.js'));
const { DEFAULT_SITE } = require(path.join(shop, 'shop-content.js'));
const { legalDefaults, LEGAL_SLUGS } = require(path.join(shop, 'legal-pages.js'));
const DEFAULT_TREE = require(path.join(shop, 'category-tree.json'));
const { version: VERSION } = require(path.join(root, 'hub/backend/package.json'));
const { createApiStorefrontData } = require(path.join(shop, 'api-storefront-data.js'));
const { browsePageModel, productPageModel, searchPageModel } = require(path.join(shop, 'storefront-vue-model.js'));
const { searchProducts } = require(path.join(shop, 'search.js'));
const Shipping = require(path.join(shop, 'shipping.js'));
const DeliveryTimes = require(path.join(shop, 'delivery-times.js'));
const DeliveryRules = require(path.join(shop, 'delivery-rules.js'));
const { applySpecFilters } = require(path.join(shop, 'storefront-spec-filters.js'));
const { visibleFor: packagingVisibleFor } = require(path.join(root, 'hub/backend/src/artikelen/packagings.js'));
const VatDisplay = require(path.join(shop, 'vat-display.js'));
const qs = require(path.join(root, 'hub/backend/node_modules/qs'));
const { createApiOrders } = require(path.join(shop, 'api-web-orders.js'));
const { shippingHint } = require(path.join(shop, 'storefront-order-pages.js'));
const { cartPageModel } = require(path.join(shop, 'storefront-vue-cart-model.js'));
const { lastListPath } = require(path.join(shop, 'storefront-cart.js'));
const { wholesalePageModel } = require(path.join(shop, 'storefront-vue-wholesale-model.js'));
const AccountModels = require(path.join(shop, 'storefront-vue-account-model.js'));
const { STATUSES: ORDER_STATUSES } = require(path.join(shop, 'web-orders.js'));
const OrderModels = require(path.join(shop, 'storefront-vue-order-model.js'));
const Vat = require(path.join(shop, 'vat.js'));
const { orderFromApi } = require(path.join(shop, 'api-web-orders.js'));
const { createApiReturns } = require(path.join(shop, 'api-returns.js'));
const { createApiOrderInvoices } = require(path.join(shop, 'api-order-invoices.js'));
const { createOrderEdit } = require(path.join(shop, 'storefront-order-edit.js'));
/** The viewer of a guest checkout (GUEST_VIEWER in storefront.js). */
const GUEST = Object.freeze({ id: null, displayName: '', email: '', customerGroup: '', wholesale: false, wholesaleDiscount: 0, profile: null, isGuest: true });

/** What the shop version is written as. */
const VERSION_MARK = '9.9.9';
const OUTPUT = path.join(root, 'backend/tests/Fixtures/Pariteit/winkelmodellen.json');
const CATALOGUES = 30;
const PAGES = 30;
/** Feeds shared by the CMS and home cases, and the number of those cases. */
const CMS_FEEDS = 6;
const CMS_CASES = 160;
/** How many published menus the cases share (the menu is large, so it is written once per variant). */
const MENUS = 4;
/** Feeds of the category pages (with packagings and specifications) and the number of those cases. */
const BROWSE_FEEDS = 8;
const BROWSE_CASES = 220;
/** The category page cases are written to their own file, so the main fixture stays readable. */
const BROWSE_OUTPUT = path.join(root, 'backend/tests/Fixtures/Pariteit/winkelmodellen-lijsten.json');
/** Product feeds and product page cases (a third file: the product pages read much more of the feed). */
const PRODUCT_FEEDS = 8;
const PRODUCT_CASES = 260;
const PRODUCT_OUTPUT = path.join(root, 'backend/tests/Fixtures/Pariteit/winkelmodellen-producten.json');
/** Cart page cases (a fourth file: each case carries its priced cart and shipping setting). */
const CART_CASES = 240;
const CART_OUTPUT = path.join(root, 'backend/tests/Fixtures/Pariteit/winkelmodellen-winkelwagen.json');
const WHOLESALE_CASES = 120;
const WHOLESALE_FEEDS = 4;
const WHOLESALE_OUTPUT = path.join(root, 'backend/tests/Fixtures/Pariteit/winkelmodellen-groothandel.json');
const ACCOUNT_CASES = 240;
const SEARCH_CASES = 200;
const SEARCH_OUTPUT = path.join(root, 'backend/tests/Fixtures/Pariteit/winkelmodellen-zoeken.json');
const ACCOUNT_OUTPUT = path.join(root, 'backend/tests/Fixtures/Pariteit/winkelmodellen-account.json');

/**
 * Seeded pseudo-random generator (mulberry32), so every run makes the same cases.
 * @param {number} seed The start value.
 * @returns {() => number} A function that returns a number from 0 (inclusive) to 1 (exclusive).
 */
function seededRandom(seed) {
  let state = seed >>> 0;
  return () => {
    state = (state + 0x6d2b79f5) >>> 0;
    let mixed = Math.imul(state ^ (state >>> 15), 1 | state);
    mixed = (mixed + Math.imul(mixed ^ (mixed >>> 7), 61 | mixed)) ^ mixed;
    return ((mixed ^ (mixed >>> 14)) >>> 0) / 4294967296;
  };
}
const random = seededRandom(20261217);

/**
 * A whole number from min to max (both inclusive).
 * @param {number} min The lowest.
 * @param {number} max The highest.
 * @returns {number} The number.
 */
const between = (min, max) => min + Math.floor(random() * (max - min + 1));

/**
 * One element of a list.
 * @param {any[]} list The list.
 * @returns {any} The element.
 */
const pick = (list) => list[Math.floor(random() * list.length)];

/**
 * True with the given chance.
 * @param {number} chance From 0 to 1.
 * @returns {boolean} The outcome.
 */
const chance = (chance) => random() < chance;

/**
 * A uuid made from the random generator.
 * @returns {string} The uuid.
 */
function uuid() {
  const hex = Array.from({ length: 32 }, () => between(0, 15).toString(16)).join('');
  return `${hex.slice(0, 8)}-${hex.slice(8, 12)}-4${hex.slice(13, 16)}-a${hex.slice(17, 20)}-${hex.slice(20, 32)}`;
}

/**
 * Every node name of a tree (the category names the feed can carry, so products land in the menu).
 * @param {object[]} nodes The nodes.
 * @returns {string[]} The names.
 */
const namesOf = (nodes) => nodes.flatMap((node) => [node.name, ...(node.match || []), ...namesOf(node.children || [])]);
const TREE_NAMES = namesOf(DEFAULT_TREE);
/** Names outside the tree, with odd characters, so loose categories and slugs are covered too. */
const LOOSE_NAMES = ['Overig spul', 'Gereedschap & meer', 'PE – tyleenleidingen', 'Fittingen 1/2"', 'Ëxtra’s', 'pompen', 'Pompen', 'Aanbiedingen!', '  Spaties  ', 'Café-artikelen'];
const WORDS = ['Druppelslang', 'Sproeier', 'Pomp', 'Koppeling', 'Knelfitting', 'Kogelkraan', 'Filter', 'Ventiel', 'Slang', 'Verdeler', 'Timer', 'Regensensor', 'T-stuk', 'Bocht', 'Klem'];
const UNITS = ['st', 'm', 'rol', 'doos', ''];

/**
 * A price block as CatalogueFeed gives it.
 * @returns {object} The price, business price and VAT rate of an article.
 */
function priceOf() {
  const vat = pick([21, 21, 9, 0]);
  const excl = pick([0, 95, 1250, between(1, 250000)]);
  const incl = Math.round(excl * (100 + vat) / 100);
  const promo = chance(0.2) ? between(5, 40) : null;
  const regularExcl = promo === null ? null : Math.round(excl * 100 / (100 - promo));
  const businessExcl = Math.round(excl * (1 - between(0, 30) / 100));
  return {
    vat_rate: vat,
    price: { excl_cents: excl, incl_cents: incl, regular_excl_cents: regularExcl, regular_incl_cents: regularExcl === null ? null : Math.round(regularExcl * (100 + vat) / 100), promo_percent: promo },
    business: { excl_cents: businessExcl, incl_cents: Math.round(businessExcl * (100 + vat) / 100), list_excl_cents: excl, category_discount_bp: pick([0, 0, 500, 1250]) },
  };
}

/**
 * A random catalogue feed in the shape of GET /api/shop/catalogue (CatalogueFeed::build).
 * @returns {object} The feed.
 */
function randomFeed() {
  const names = [...TREE_NAMES, ...LOOSE_NAMES];
  const categories = [];
  for (let index = 0; index < between(0, 12); index++) {
    categories.push({ id: uuid(), name: pick(names), parent_id: categories.length && chance(0.5) ? pick(categories).id : null });
  }
  const categoryId = () => (categories.length && chance(0.85) ? pick(categories).id : null);
  const codes = new Set();
  const code = () => {
    let value;
    do value = `${pick(['UD', 'RB', 'KBI', 'PE'])}.${between(1, 999)}${chance(0.3) ? `.${between(10, 99)}` : ''}`; while (codes.has(value));
    codes.add(value);
    return value;
  };
  const groups = [];
  const articles = [];
  for (let index = 0; index < between(0, 4); index++) {
    const options = [{ name: pick(['Diameter', 'Draad', 'Lengte']), values: [...new Set(Array.from({ length: between(1, 4) }, () => pick(['16', '20', '25', '32', '1/2"', '3/4"', '10 m', '25 m'])))] }];
    const group = { id: uuid(), code: code(), name: `${pick(WORDS)} ${pick(['set', 'serie', 'PRO', ''])}`.trim(), unit: pick(UNITS), options, category_id: categoryId(), aliases: chance(0.3) ? ['OUD-1'] : [], image: chance(0.5) ? 'a'.repeat(64) : null };
    groups.push(group);
    for (const value of options[0].values) {
      articles.push({ id: uuid(), code: code(), name: `${group.name} ${value}`, unit: group.unit, group_id: group.id, sub_values: { [options[0].name]: value }, sub_sort: between(0, 5), ...articleRest(), category_id: group.category_id });
    }
  }
  for (let index = 0; index < between(0, 25); index++) {
    articles.push({ id: uuid(), code: code(), name: `${pick(WORDS)} ${between(1, 99)} ${pick(['mm', 'cm', 'bar', '&amp; meer', ''])}`.trim(), unit: pick(UNITS), group_id: null, ...articleRest(), category_id: categoryId(), legacy_category_names: chance(0.2) ? [pick(names)] : [] });
  }
  return { categories, groups, articles };
}

/**
 * The rest of an article: prices, stock, wholesale terms, picture and aliases.
 * @returns {object} The fields.
 */
function articleRest() {
  return {
    ...priceOf(),
    stock: { managed: chance(0.7), available: between(-3, 40), display: pick(['auto', 'auto', 'altijd', 'nooit']), display_days: chance(0.2) ? between(1, 10) : null },
    wholesale: chance(0.3) ? { pack_size: pick([1, 5, 10]), minimum: pick([1, 10, 20]), tiers: chance(0.5) ? [{ min_qty: 10, discount_bp: 500 }, { min_qty: 50, discount_bp: 1000 }] : [] } : null,
    image: chance(0.5) ? 'b'.repeat(64) : null,
    aliases: chance(0.2) ? ['EAN-1', 'OUD-2'] : [],
  };
}

/**
 * A menu as Beheer may publish it: the default tree, sometimes with a renamed, hidden or extra node.
 * @returns {?object} The menu ({ roots }), or null (nothing published).
 */
function randomMenu() {
  const roots = JSON.parse(JSON.stringify(DEFAULT_TREE));
  const all = (nodes) => nodes.flatMap((node) => [node, ...all(node.children || [])]);
  const nodes = all(roots).filter((node) => !node.group);
  for (let index = 0; index < between(0, 4); index++) {
    const node = pick(nodes);
    const change = between(0, 3);
    if (change === 0) { node.match = [node.name]; node.name = `${node.name} (nieuw)`; }
    if (change === 1) node.hidden = true;
    if (change === 2) (node.children ||= []).push({ name: pick(LOOSE_NAMES), slug: 'x' });
    if (change === 3) node.slug = 'Ongeldige Slug!';
  }
  return { roots };
}

/**
 * Random content in the shape of GET /api/shop/content: the site (contact, footer, notice), the menu and pages.
 * @returns {object} The content.
 */
function randomContent() {
  const site = chance(0.3) ? null : {
    notice: { enabled: chance(0.5), color: pick(['purple', 'green', 'rood', 'blue']), text: pick(['', 'Gesloten op 2e Pinksterdag', 'Let op: <b>actie</b>']) },
    contact: { phone: pick(['', '06 47212019', '0341-123 456', '+31 6 1234 5678', '0031 341 123456', 'bel ons']), email: pick(['', 'info@aquatechshop.nl', 'geen-mail']), kvk: pick(['', '88438252']), address: pick(['', 'Oenenburgweg 218, 8072 GP Nunspeet']) },
    footer: { about: pick(['', 'Beregening voor tuin en bedrijf.', 'Tekst met & teken']) },
  };
  const pages = [];
  const slugs = ['over-ons', 'retourbeleid', 'veelgestelde-vragen', 'druppelslang-aanleggen', 'gazon-sproeien', 'advies-pompen', 'x', 'Fout'];
  for (let index = 0; index < between(0, 7); index++) {
    const type = pick(['informatie', 'artikel', 'landing', 'onbekend']);
    pages.push({
      slug: pick(slugs), title: pick(['Over ons', 'Retourbeleid', 'Tips voor je gazon', '', 'Pompen kiezen']), type, rubriek: pick(['tips', 'blog', 'nieuws', 'onbekend']),
      body: '<p>Tekst</p>', footer: chance(0.7), column: pick([undefined, 'over-ons', 'klantenservice', 'kennisbank', 'account', 'niet']), menu: chance(0.3),
      order: between(0, 200), publishedOn: pick(['', '2026-01-01', '2026-06-15', '2026-06-16', '2027-01-01', 'gisteren']),
    });
  }
  return { site, pages };
}

/**
 * Random shop flags of a visitor (pageStateOf in storefront.js).
 * @returns {object} The flags.
 */
function randomFlags() {
  const ordering = chance(0.8);
  const business = chance(0.3);
  return {
    indexing: chance(0.3), baseUrl: pick(['', 'https://aquatechshop.nl/', 'https://shop.example.nl']), analytics: pick(['', 'G-ABC123']), clarity: pick(['', 'abc123def']),
    captcha: pick(['', 'site-key-1']), footerMethods: pick([['ideal', 'creditcard', 'bancontact', 'paypal', 'applepay', 'banktransfer'], ['ideal'], []]), ordering,
    cartCount: ordering ? between(0, 30) : 0, business, exclVat: chance(0.5) ? business : !business, staff: chance(0.2), canStock: false, wholesale: ordering && business && chance(0.5),
    businessForm: false, businessSent: pick(['', '', 'ja', 'fout']),
  };
}

/**
 * The catalogue as plain JSON (the Map of discounts as an object).
 * @param {object} catalog The catalogue of catalogFromFeed.
 * @returns {object} The catalogue.
 */
const catalogueJson = (catalog) => ({ ...catalog, discountByCode: Object.fromEntries(catalog.discountByCode) });

// Menu 0 is "nothing published" (the default tree); the others are changed copies.
const menus = Array.from({ length: MENUS }, (_, index) => (index === 0 ? null : randomMenu()));
const trees = menus.map((menu) => contentFrom({ menu }).tree);

const catalogues = Array.from({ length: CATALOGUES }, () => {
  const feed = randomFeed();
  const menu = between(0, MENUS - 1);
  return { feed, menu, catalogue: catalogueJson(catalogFromFeed(feed, trees[menu])) };
});

const pages = Array.from({ length: PAGES }, () => {
  const menu = between(0, MENUS - 1);
  const api = randomContent();
  const content = contentFrom({ ...api, menu: menus[menu] });
  const groups = catalogFromFeed(randomFeed(), content.tree).groups;
  const shop = randomFlags();
  const plannerOn = chance(0.5);
  const sent = chance(0.3);
  const model = contactPageModel({ groups, formOn: true, sent, openedAt: NOW, content, shop, plannerOn });
  return { api, menu, content: { site: content.site, pages: content.pages }, groups, shop, plannerOn, sent, model };
});


const ASSETS = ['asset:hero-tuin.jpg', 'asset:banner-pomp.jpg', 'asset:banner-druppelslang.jpg', 'asset:zakelijk-achtergrond.jpg', 'asset:usp-bezorgd.png', 'asset:merk-dab.webp', 'asset:over-ons-hero.webp', 'asset:bestaat-niet.jpg'];
const LINKS = ['', 'groep/beregening/', 'https://example.nl/x', 'kennisbank/tips/', 'fout link', 'registreren/'];
/**
 * An image reference: a default file, an uploaded image or nothing.
 * @returns {string} The reference.
 */
const imageRef = () => pick([...ASSETS, `media:${uuid()}`, '', 'iets']);
/**
 * Random HTML of a text block, with headings (for "In dit artikel" and the FAQ page) and words for the reading time.
 * @returns {string} The HTML.
 */
function randomHtml() {
  const parts = [];
  for (let index = 0; index < between(0, 4); index++) {
    if (chance(0.5)) parts.push(pick(['<h2>Hoe werkt het?</h2>', '<h2>Kies <em>de juiste</em> slang</h2>', '<h3>Onderhoud &amp; zorg</h3>', '<h2></h2>']));
    parts.push(`<p>${Array.from({ length: pick([3, 40, 150, 260]) }, () => pick(WORDS).toLowerCase()).join(' ')}</p>`);
  }
  return parts.join('') || '<p>Tekst</p>';
}
/**
 * Random blocks of a page, with product blocks on codes and categories of the feed.
 * @param {string[]} codes Article codes of the feed (and some unknown ones).
 * @param {string[]} categories Category slugs of the catalogue.
 * @returns {object[]} The blocks.
 */
function randomBlocks(codes, categories) {
  const blocks = [];
  for (let index = 0; index < between(0, 6); index++) {
    const type = pick(['text', 'text', 'image', 'products', 'products', 'faq', 'cta', 'onbekend']);
    if (type === 'text') blocks.push({ type, html: randomHtml() });
    if (type === 'image') blocks.push({ type, image: imageRef(), alt: pick(['', 'Een tuin']), caption: pick(['', 'Onderschrift']), link: pick(LINKS) });
    if (type === 'products') blocks.push(chance(0.5) ? { type, title: pick(['', 'Producten']), mode: 'codes', codes: Array.from({ length: between(0, 5) }, () => pick([...codes, 'ONBEKEND.1'])) } : { type, title: pick(['', 'Uit de categorie']), mode: 'category', category: pick([...categories, 'onbekend']), limit: pick([3, 6, 12, 20]) });
    if (type === 'faq') blocks.push({ type, title: pick(['', 'Vragen']), items: Array.from({ length: between(0, 3) }, () => ({ question: pick(['Hoe lang?', 'Wat kost het?', '']), answer: pick(['Kort.', 'Regel een\nregel twee\n\nAlinea twee', '  ']) })) });
    if (type === 'cta') blocks.push({ type, title: pick(['', 'Hulp nodig?']), text: pick(['', 'Bel ons']), button: pick(['', 'Contact']), link: pick(LINKS) });
    if (type === 'onbekend') blocks.push({ type });
  }
  return blocks;
}
/**
 * Rich random content for the CMS and home pages: the whole site (hero, banners, columns, benefits, brands, quote,
 * business) and pages of every kind with blocks, covers, dates, codes and categories.
 * @param {string[]} codes Article codes of the feed.
 * @param {string[]} categories Category slugs of the catalogue.
 * @param {string[]} groupSlugs Main category slugs.
 * @returns {object} The content in the shape of GET /api/shop/content.
 */
function richContent(codes, categories, groupSlugs) {
  const base = JSON.parse(JSON.stringify(DEFAULT_SITE));
  const site = chance(0.15) ? null : {
    ...base,
    hero: { image: pick([...ASSETS, `media:${uuid()}`]), title: pick(['', 'Alles voor je tuin']), text: pick(['', 'Snel geleverd']), button: pick(['', 'Bekijk het']), link: pick(LINKS) },
    banners: { enabled: chance(0.7), items: chance(0.2) ? [] : base.banners.items.map((item) => ({ ...item, image: imageRef(), link: pick(LINKS), title: pick([item.title, '']), button: pick([item.button, '']) })) },
    columns: { enabled: chance(0.8), items: Array.from({ length: between(0, 3) }, () => ({ title: pick(['Beregening', 'Speciaal', 'Uitverkoop']), group: pick([...groupSlugs, '', 'onbekend']), codes: chance(0.5) ? Array.from({ length: between(0, 4) }, () => pick([...codes, 'X.1'])) : [] })) },
    benefits: { enabled: chance(0.7), items: chance(0.2) ? [] : base.benefits.items.map((item) => ({ ...item, image: pick([item.image, '', imageRef()]) })) },
    brands: { enabled: chance(0.7), title: pick(['', 'Merken']), items: chance(0.2) ? [] : base.brands.items },
    quote: { enabled: chance(0.7), text: pick(['', 'Duurzaamheid door kwaliteit!', 'Een', '   ', 'twee  woorden ']) },
    business: { ...base.business, enabled: chance(0.7), image: imageRef(), link: pick(LINKS), form: chance(0.5), text: pick(['', 'Tekst']), button: pick(['', 'Aanvragen']) },
    contact: { phone: pick(['', '06 47212019', '0031 341 123456']), email: pick(['', 'info@aquatechshop.nl']), kvk: pick(['', '88438252']), address: pick(['', 'Oenenburgweg 218, 8072 GP Nunspeet', 'Ergens 1']) },
    footer: { about: pick(['', 'Beregening voor tuin en bedrijf.']) },
    notice: { enabled: chance(0.5), color: 'purple', text: 'Let op' },
  };
  const slugs = ['over-ons', 'retourbeleid', 'veelgestelde-vragen', 'algemene-voorwaarden', 'druppelslang-aanleggen', 'gazon-sproeien', 'pompen-kiezen', 'waterdruk-meten', 'nieuws-2026'];
  const pages = [];
  for (let index = 0; index < between(0, 9); index++) {
    const type = pick(['informatie', 'artikel', 'artikel', 'landing', 'onbekend']);
    pages.push({
      slug: pick(slugs), title: pick(['Over ons', 'Retourbeleid', 'Tips voor je gazon', 'Ärger & zo', 'Pompen kiezen', 'Zebra', 'appel']), type, rubriek: pick(['tips', 'blog', 'installatiegidsen', 'onbekend']),
      blocks: chance(0.15) ? undefined : randomBlocks(codes, categories), body: '<h2>Vraag?</h2><p>Antwoord hier.</p>', description: pick(['', 'Korte omschrijving']), seoTitle: pick(['', ' Eigen titel ']),
      intro: pick(['', 'Een inleiding over water']), cover: chance(0.5) ? imageRef() : '', publishedOn: pick(['', '2026-01-01', '2026-06-15', '2026-06-16', '2025-12-31']),
      codes: chance(0.5) ? Array.from({ length: between(0, 3) }, () => pick([...codes, 'X.1'])) : [], categories: chance(0.4) ? [pick([...categories, 'onbekend'])] : [],
      footer: chance(0.7), column: pick([undefined, 'over-ons', 'kennisbank']), menu: chance(0.3), order: between(0, 200),
    });
  }
  return { site, pages };
}

/**
 * The model the old CMS routes of storefront.js give for a path, or null where they answer 404 (or a default legal page).
 * @param {string} route The path below the shop root, with trailing slash ('' = home).
 * @param {string} query The ?q= of the knowledge base.
 * @param {{ content: object, catalog: object, shop: object, plannerOn: boolean }} context The inputs.
 * @returns {?object} The model.
 */
function oldCmsModel(route, query, { content, catalog, shop, plannerOn }) {
  const state = { content, shop, plannerOn };
  const today = Knowledge.todayOf();
  const groups = catalog.groups;
  const segments = route.replace(/\/$/, '').split('/');
  const pages = content.pages;
  if (route === '') return homePageModel({ catalog, ...state });
  if (segments[0] === 'over-ons' && segments.length === 1) {
    const own = pages.find((page) => page.slug === 'over-ons');
    return own ? CmsModels.contentPageModel({ page: own, groups, catalog, ...state }) : CmsModels.aboutPageModel({ groups, ...state });
  }
  if (segments[0] === 'kennisbank' && segments.length === 1) return CmsModels.knowledgeIndexModel({ pages, groups, query, today, ...state });
  if (segments[0] === 'kennisbank' && segments.length === 2) return Object.hasOwn(Knowledge.RUBRIEK_TITLES, segments[1]) ? CmsModels.knowledgeIndexModel({ pages, groups, rubriek: segments[1], query, today, ...state }) : null;
  if (segments[0] === 'kennisbank' && segments.length === 3) {
    const page = pages.find((candidate) => candidate.slug === segments[2] && Knowledge.typeOf(candidate) === 'artikel' && candidate.rubriek === segments[1] && Knowledge.isShown(candidate, today));
    return page ? CmsModels.articleModel({ page, groups, catalog, ...state }) : null;
  }
  if (segments[0] === 'advies' && segments.length === 1) return CmsModels.adviceIndexModel({ pages, groups, today, ...state });
  if (segments[0] === 'advies' && segments.length === 2) {
    const page = pages.find((candidate) => candidate.slug === segments[1] && Knowledge.typeOf(candidate) === 'landing' && Knowledge.isShown(candidate, today));
    return page ? CmsModels.landingModel({ page, pages, groups, catalog, today, ...state }) : null;
  }
  if (segments[0] === 'pagina' && segments.length === 2) {
    const page = pages.find((candidate) => candidate.slug === segments[1] && Knowledge.typeOf(candidate) === 'informatie');
    return page ? CmsModels.contentPageModel({ page, groups, catalog, ...state }) : null;
  }
  return null;
}

const cmsFeeds = Array.from({ length: CMS_FEEDS }, () => randomFeed());
// One feed without articles: the home page then shows only its hero.
cmsFeeds[0] = { categories: [], groups: [], articles: [] };
const cmsCases = Array.from({ length: CMS_CASES }, () => {
  const menu = between(0, MENUS - 1);
  const feedIndex = between(0, CMS_FEEDS - 1);
  const feed = cmsFeeds[feedIndex];
  const codes = [...feed.articles.map((article) => article.code), ...feed.groups.map((group) => group.code)];
  const probe = catalogFromFeed(feed, trees[menu]);
  const api = richContent(codes, probe.categories.map((category) => category.slug), probe.groups.map((group) => group.slug));
  const content = contentFrom({ ...api, menu: menus[menu] });
  const catalog = catalogFromFeed(feed, content.tree);
  const shop = randomFlags();
  shop.businessForm = chance(0.5);
  const plannerOn = chance(0.5);
  const routes = ['', 'over-ons/', 'kennisbank/', 'kennisbank/tips/', 'kennisbank/blog/', 'kennisbank/onbekend/', 'advies/', 'pagina/retourbeleid/', 'pagina/veelgestelde-vragen/', 'pagina/bestaat-niet/',
    ...content.pages.map((page) => Knowledge.pagePathOf(page))];
  const own = content.pages.map((page) => Knowledge.pagePathOf(page));
  const route = chance(0.25) ? '' : own.length && chance(0.6) ? pick(own) : pick(routes);
  const query = route.startsWith('kennisbank/') && chance(0.4) ? pick(['water', ' GAZON ', 'zzz', 'Tips']) : '';
  const model = oldCmsModel(route, query, { content, catalog, shop, plannerOn });
  return { api, menu, feed: feedIndex, shop, plannerOn, route, query, model };
});


/** Specification attributes the browse feeds draw from (shape of CatalogueFeed specs.attributes). */
const ATTRIBUTES = [
  { key: 'debiet', name: 'Debiet', type: 'getal', unit: 'l/u', choices: [] },
  { key: 'druk', name: 'Druk', type: 'getal', unit: 'bar', choices: [] },
  { key: 'vermogen', name: 'Vermogen', type: 'getal', unit: '', choices: [] },
  { key: 'rvs', name: 'RVS', type: 'janee', unit: '', choices: [] },
  { key: 'kleur', name: 'Kleur', type: 'keuze', unit: '', choices: ['Zwart', 'Groen', 'Blauw'] },
  { key: 'merk', name: 'Merk', type: 'tekst', unit: '', choices: [] },
  { key: 'aansluiting', name: 'Äansluiting', type: 'keuze', unit: '', choices: ['1/2"', '3/4"'] },
];

/**
 * A stored value of an attribute, sometimes one the filters cannot read.
 * @param {object} attribute The attribute.
 * @returns {string} The value.
 */
function specValue(attribute) {
  if (attribute.type === 'getal') return pick(['0.37', '0.5', '1', '1.25', '2', '7200', '12', '0', '-1', 'abc', '3,5', '0.00001']);
  if (attribute.type === 'janee') return pick(['ja', 'nee', 'ja', 'misschien']);
  if (attribute.type === 'keuze') return pick([...attribute.choices, 'Rood', 'zwart']);
  return pick(['Rain Bird', 'Hunter', 'Gardena', 'Écht']);
}

/**
 * A feed for the category pages: a random feed with packagings, specification values and filter settings.
 * @param {boolean} big Whether to add many articles to one category.
 * @returns {object} The feed.
 */
function browseFeed(big) {
  const feed = randomFeed();
  // A big feed puts many articles in one category, so the page gets more than one page of results.
  if (big && feed.categories.length) {
    const category = pick(feed.categories);
    for (let index = 0; index < between(30, 60); index++) feed.articles.push({ id: uuid(), code: `GROOT.${index}`, name: `${pick(WORDS)} groot ${index}`, unit: pick(UNITS), group_id: null, ...articleRest(), category_id: category.id, legacy_category_names: [] });
  }
  const attributes = ATTRIBUTES.filter(() => chance(0.6));
  for (const article of feed.articles) {
    article.packagings = [];
    for (let index = 0; index < (chance(0.5) ? between(1, 3) : 0); index++) {
      const factor = pick([2, 5, 10, 12, 25, 100]);
      const price = (cents) => (chance(0.1) ? null : { excl_cents: cents, incl_cents: Math.round(cents * 1.21) });
      const base = article.price.excl_cents * factor;
      article.packagings.push({ code: pick(['DOOS', 'PAL', 'ROL', 'doos', 'BAAL']) + (index ? index : ''), name: pick(['Doos', 'Pallet', 'Rol', 'Baal 12 st']), factor, audience: pick(['iedereen', 'iedereen', 'zakelijk', 'groothandel']), price: price(Math.round(base * 0.9)), business: price(Math.round(base * 0.8)) });
    }
    article.spec_values = {};
    for (const attribute of attributes) if (chance(0.7)) article.spec_values[attribute.key] = Array.from({ length: between(1, 2) }, () => specValue(attribute));
    const group = feed.groups.find((candidate) => candidate.id === article.group_id);
    article.spec_category_id = (group ? group.category_id : null) ?? article.category_id;
  }
  const filters = {};
  for (const category of feed.categories) {
    if (!chance(0.7)) continue;
    filters[category.id] = attributes.filter(() => chance(0.7)).map((attribute) => ({ key: attribute.key, mode: pick(['range', 'steps', 'list']), step: pick([0, 0.5, 2, 1000, -1]), position: between(0, 3) }));
  }
  feed.specs = { attributes: chance(0.15) ? [] : attributes, filters };
  return feed;
}

/**
 * A random raw query string of a category page, also with odd forms (repeats, brackets, bad encodings).
 * @param {object} feed The feed (for the specification values).
 * @returns {string} The query string without the question mark.
 */
function browseQuery(feed) {
  const parts = [];
  const add = (key, value) => parts.push(value === null ? key : `${key}=${value}`);
  if (chance(0.3)) add(pick(['voorraad', 'voorraad', 'voorraad[]']), pick(['1', '0', '', '1']));
  if (chance(0.3)) add(pick(['min', 'min', 'min[]', 'min[a]']), pick(['5', '5,5', '0', 'abc', '-1', '0x10', '1e3', '%207%20', '', 'Infinity', '12.345', '1e21', '0.0000001', '+3']));
  if (chance(0.3)) add('max', pick(['50', '10,25', '1000000', 'x', '-0', '25', '.5']));
  if (chance(0.3)) add(pick(['sorteer', 'sorteer', 'sorteer[]']), pick(['prijs-laag', 'prijs-hoog', 'naam', '']));
  if (chance(0.3)) add('pagina', pick(['2', '0', '-3', 'abc', '99', '2abc', ' 3', '1.9']));
  const keys = [...new Set((feed.specs.attributes || []).map((attribute) => attribute.key))];
  for (let index = 0; index < (keys.length && chance(0.6) ? between(1, 3) : 0); index++) {
    const key = pick(keys);
    const attribute = feed.specs.attributes.find((candidate) => candidate.key === key);
    const form = between(0, 5);
    if (form <= 2) add(`f-${key}${chance(0.15) ? '[]' : ''}`, encodeURIComponent(pick([specValue(attribute), '0.5', '2', '0', '1000', 'ja', 'Zwart'])).replace(/%20/g, pick(['%20', '+'])));
    if (form === 3) add(`f-${key}-van`, pick(['0,3', '1', 'x', '', '-2']));
    if (form === 4) add(`f-${key}-tot`, pick(['2', '7200', '0,4', '']));
    if (form === 5) add(`f-${key}[x]`, '1');
  }
  if (chance(0.1)) add(pick(['%ZZ', 'f-%E2%82%AC', 'pagina']), pick(['%ZZ', '%E2%82%AC', null]));
  for (let index = parts.length - 1; index > 0; index--) {
    const other = Math.floor(random() * (index + 1));
    [parts[index], parts[other]] = [parts[other], parts[index]];
  }
  return parts.join('&');
}

/**
 * packagingsForMany of storefront.js in API mode for one visitor.
 * @param {object} data The data layer.
 * @param {object} shop The shop flags.
 * @param {object} req The request (cookie for the VAT choice).
 * @returns {Function} codes -> Map of choices.
 */
function packagingsForManyOf(data, shop, req) {
  const tenantId = 't';
  return (itemCodes) => {
    const result = new Map();
    if (!shop.ordering || !itemCodes.length) return result;
    const group = shop.business ? 'zakelijk' : '';
    const wholesale = shop.wholesale ? { discountPct: 0 } : null;
    const all = data.packagingsOf(tenantId, itemCodes);
    const staff = group !== 'zakelijk' && shop.staff;
    const visibleOf = new Map();
    const staffOnlyOf = new Map();
    for (const itemCode of itemCodes) {
      const packagings = all.get(itemCode) || [];
      const visible = packagings.filter((packaging) => packagingVisibleFor(packaging.audience, { group, wholesale: Boolean(wholesale) }));
      if (visible.length) visibleOf.set(itemCode, visible);
      const staffOnly = staff ? packagings.filter((packaging) => !visible.includes(packaging) && packagingVisibleFor(packaging.audience, { group: 'zakelijk' })) : [];
      if (staffOnly.length) staffOnlyOf.set(itemCode, staffOnly);
    }
    if (!visibleOf.size && !staffOnlyOf.size) return result;
    const priceSet = (packagingsByCode, priceGroup) => {
      const wanted = [];
      for (const [itemCode, packagings] of packagingsByCode) wanted.push({ code: itemCode, qty: 1 }, ...packagings.map((packaging) => ({ code: `${itemCode}@${packaging.code}`, qty: 1 })));
      return data.packagingPricesOf(tenantId, wanted, { group: priceGroup });
    };
    const addChoices = (packagingsByCode, priced, label) => {
      const lineOf = new Map(priced.lines.map((line) => [line.code.toUpperCase(), line]));
      const priceOf = (line) => (VatDisplay.showsExcl(req, Boolean(priced.pricesExcl)) ? line.unitExcl : line.unitIncl);
      for (const [itemCode, packagings] of packagingsByCode) {
        const baseLine = lineOf.get(itemCode.toUpperCase());
        const choices = packagings.filter((packaging) => lineOf.has(`${itemCode}@${packaging.code}`.toUpperCase())).map((packaging) => {
          const line = lineOf.get(`${itemCode}@${packaging.code}`.toUpperCase());
          return { packCode: packaging.code, cartCode: line.code, name: label ? `${packaging.name} ${label}` : packaging.name, factor: packaging.factor, price: priceOf(line), priceIncl: line.unitIncl, unitPrice: baseLine ? priceOf(baseLine) : null, inStock: line.available >= 1, staffOnly: Boolean(label) };
        });
        if (choices.length) result.set(itemCode, [...(result.get(itemCode) || []), ...choices].sort((left, right) => left.factor - right.factor));
      }
    };
    if (visibleOf.size) addChoices(visibleOf, priceSet(visibleOf, group), '');
    if (staffOnlyOf.size) addChoices(staffOnlyOf, priceSet(staffOnlyOf, 'zakelijk'), '(alleen zakelijk)');
    return result;
  };
}

/**
 * The browse route of the old storefront for one request (groupRoute/categoryRoute, sendBrowse, specFilterOf and
 * packagingsForMany in storefront.js, API mode), with the real data layer, spec filters and model.
 * @param {{ kind: string, slug: string, raw: string, data: object, catalog: object, content: object, shop: object, plannerOn: boolean, vatCookie: string }} input The request.
 * @returns {?object} The model, or null where the storefront answers 404.
 */
function oldBrowseModel({ kind, slug, raw, data, catalog, content, shop, plannerOn, vatCookie }) {
  const tenantId = 't';
  const query = qs.parse(raw, { allowPrototypes: true });
  const req = { query, headers: { cookie: vatCookie ? `aquatech_shop_btw=${vatCookie}` : '' } };
  const specs = data.specsOf(tenantId);
  const specFilter = specs.attributes.length ? (products) => applySpecFilters({ products, specs, articleOf: (code) => data.articleOf(tenantId, code), query: req.query }) : null;
  const packagingsForMany = packagingsForManyOf(data, shop, req);
  const state = { groups: catalog.groups, content, shop, plannerOn };
  if (kind === 'groep') {
    const group = catalog.groups.find((candidate) => candidate.slug === slug);
    if (!group) return null;
    return browsePageModel({ group, ...state, options: { specFilter } });
  }
  const category = catalog.categories.find((candidate) => candidate.slug === slug);
  if (!category) return null;
  const priceLimit = (value) => {
    const amount = typeof value === 'string' && value.trim() ? Number(value.replace(',', '.')) : NaN;
    return Number.isFinite(amount) && amount >= 0 ? amount : null;
  };
  const options = {
    onlyInStock: req.query.voorraad === '1', min: priceLimit(req.query.min), max: priceLimit(req.query.max),
    sort: ['prijs-laag', 'prijs-hoog'].includes(req.query.sorteer) ? req.query.sorteer : '', page: Number.parseInt(req.query.pagina, 10) || 1, preview: false,
  };
  const inCategory = catalog.products.filter((product) => product.categorySlug === category.slug);
  const group = catalog.groups.find((candidate) => candidate.slug === category.groupSlug) || { slug: category.groupSlug, name: category.name, categories: [category], count: category.count };
  return browsePageModel({ group, category, products: inCategory, ...state, options: { ...options, packagingsForMany, specFilter } });
}

/**
 * A random raw query string in odd forms, for the parity of the query parser itself (qs as Express 4 uses it).
 * @returns {string} The query string.
 */
function oddQuery() {
  const keys = ['a', 'f-x', 'min', 'b', '1', '0', '__proto__', 'toString', ''];
  const suffixes = ['', '', '', '[]', '[0]', '[1]', '[3]', '[19]', '[20]', '[25]', '[x]', '[x][y]', '[][]', '[0][x]', '[', ']', '[a[b]]', '[1][2][3][4][5][6]', '%5B%5D', '%5bq%5d'];
  const values = ['1', '', 'x y', 'a+b', '%20', '%E2%82%AC', '%ZZ', '%', '%C0%80', '=', 'p=q', '%5B'];
  const parts = [];
  for (let index = 0; index < between(1, chance(0.1) ? 30 : 6); index++) {
    const key = pick(keys) + pick(suffixes);
    parts.push(chance(0.1) ? key : `${key}=${pick(values)}`);
  }
  if (chance(0.1)) parts.push('');
  return parts.join('&');
}
const queryCases = Array.from({ length: 1500 }, () => {
  const raw = oddQuery();
  return { raw, parsed: qs.parse(raw, { allowPrototypes: true }) };
});

const browseFeeds = Array.from({ length: BROWSE_FEEDS }, (_, index) => browseFeed(index < 3));
const browseCases = [];
for (let index = 0; index < BROWSE_CASES; index++) {
  const menu = between(0, MENUS - 1);
  const feedIndex = between(0, BROWSE_FEEDS - 1);
  const feed = browseFeeds[feedIndex];
  const api = randomContent();
  const content = contentFrom({ ...api, menu: menus[menu] });
  const data = createApiStorefrontData({ api: { request: async () => ({ status: 200, data: feed }) }, treeOf: () => content.tree });
  await data.warm('t');
  const catalog = data.catalogOf('t');
  const shop = randomFlags();
  const vatCookie = pick(['', '', 'incl', 'excl', 'raar']);
  shop.exclVat = vatCookie === 'incl' || vatCookie === 'excl' ? vatCookie === 'excl' : shop.business;
  if (shop.business) shop.staff = false;
  const plannerOn = chance(0.5);
  const kind = chance(0.3) ? 'groep' : 'categorie';
  const slugs = kind === 'groep' ? catalog.groups.map((group) => group.slug) : catalog.categories.map((category) => category.slug);
  const slug = slugs.length && chance(0.92) ? pick(slugs) : pick(['bestaat-niet', 'Beregening']);
  const raw = browseQuery(feed);
  browseCases.push({ api, menu, feed: feedIndex, shop, vatCookie, plannerOn, kind, slug, query: raw, model: oldBrowseModel({ kind, slug, raw, data, catalog, content, shop, plannerOn, vatCookie }) });
}

/**
 * A feed for the product pages: a category feed with descriptions, specifications, EAN, documents, delivery terms,
 * related articles, shipping settings and online payment.
 * @returns {object} The feed.
 */
function productFeed() {
  const feed = browseFeed(false);
  const ids = [...feed.articles.map((article) => article.id), ...feed.groups.map((group) => group.id), uuid()];
  const description = () => pick(['', '', 'Korte tekst.', '## Kenmerken\n* Sterk\n- Licht\n**Vet** en *schuin* en ** los**', 'Regel 1\r\n\r\n\r\nRegel  2\u0007 met \t spaties', 'Tekst\nmet ### geen kop\n###Geen kop\n#### Vier', 'x'.repeat(620), '### Kop\nTekst met <b>tag</b> & teken', 'é'.repeat(5100)]);
  const specifications = () => (chance(0.5) ? [] : Array.from({ length: between(1, 4) }, () => pick([{ name: 'Materiaal', value: 'PE' }, { name: 'Lengte', value: '25 m' }, { name: '', value: 'x' }, { name: 'Druk', value: '' }, { name: ' Kleur ', value: '  Zwart  groen ' }, { name: 'Gewicht', value: 3 }, { name: 'N'.repeat(70), value: 'v'.repeat(210) }])));
  const documents = () => (chance(0.7) ? [] : [{ id: uuid(), name: pick(['handleiding.pdf', 'Datablad.pdf']), size_bytes: pick([12345, 0, '2048']) }]);
  const related = () => (chance(0.5) ? [] : Array.from({ length: between(1, 5) }, () => pick(ids)));
  for (const owner of [...feed.articles, ...feed.groups]) {
    owner.description = description();
    owner.specifications = specifications();
    owner.ean = pick(['', '', '12345678', '8712345678901', '123', 'abc12345']);
    owner.documents = documents();
    owner.related = related();
    owner.fitted_by = related();
    owner.bought_together = related();
  }
  for (const article of feed.articles) {
    article.delivery = chance(0.2) ? null : {
      rules: chance(0.6) ? [] : Array.from({ length: between(1, 3) }, () => ({ method: pick(['dpd', 'pallet', 'eigen', 'raket']), min_qty: pick([1, 5, 100, null]), max_qty: pick([null, null, 50, 2]) })),
      lead_days: chance(0.2) ? { min: pick([0, 1, 3]), max: pick([0, 2, 5]) } : null,
      supplier_lead_days: pick([null, null, 0, 3, 10]),
      expected_on: pick(['', '', '2026-06-20', '2026-06-01', 'morgen']),
    };
  }
  const zone = (withQty) => ({ country: pick(['NL', 'BE']), name: pick(['Nederland', 'België']), free_from_cents: pick([0, 15000, 9999]), tiers: chance(0.8) ? [{ up_to_grams: 2000, price_cents: 695 }] : [], qty_tiers: withQty && chance(0.3) ? [{ up_to_qty: 10, price_cents: 5000 }] : [] });
  const lead = () => (chance(0.15) ? null : pick([{ min: 1, max: 2 }, { min: 3, max: 5 }, { min: 0, max: 0 }, { min: 2, max: 2 }]));
  const carriers = {};
  for (const carrier of ['dpd', 'pallet', 'eigen']) {
    carriers[carrier] = { enabled: chance(carrier === 'dpd' ? 0.8 : 0.3), label: pick(['', CARRIER_NAMES[carrier], 'Snel']), lead_days: lead(), day_type: pick(['calendar', 'working']), zones: chance(0.85) ? [zone(carrier !== 'dpd')] : [] };
  }
  feed.shipping = { pickup: { enabled: chance(0.6), label: pick(['', 'Afhalen in Nunspeet']), note: '', lead_days: lead(), day_type: pick(['calendar', 'working']) }, default_weight_grams: 1000, carriers };
  feed.payments = { online: chance(0.6) };
  return feed;
}
const CARRIER_NAMES = { dpd: 'Bezorging door DPD', pallet: 'Bezorging per pallet', eigen: 'Eigen transport' };

/**
 * The product route of the old storefront for one request (productRoute in storefront.js, API mode) with the real data
 * layer and model.
 * @param {object} input The request.
 * @returns {?object} The model, or null where the storefront answers 404.
 */
function oldProductModel({ slug, pack, raw, data, catalog, content, shop, plannerOn, vatCookie, relatedOn, alertsFeature }) {
  const tenantId = 't';
  const query = qs.parse(raw, { allowPrototypes: true });
  const req = { query, headers: { cookie: vatCookie ? `aquatech_shop_btw=${vatCookie}` : '' } };
  const packagingsForMany = packagingsForManyOf(data, shop, req);
  const subItem = catalog.subItemProducts.find((candidate) => candidate.slug === slug);
  const articleGroup = subItem && catalog.products.find((candidate) => candidate.slug === subItem.articleGroupSlug);
  const product = catalog.products.find((candidate) => candidate.slug === slug)
    || (articleGroup ? { ...subItem, subItems: articleGroup.subItems, attributeName: articleGroup.attributeName } : subItem);
  const packPage = typeof pack === 'string';
  if (!product) return null;
  const chosenCode = typeof req.query.v === 'string' ? req.query.v.slice(0, 80) : (subItem ? subItem.code : '');
  const details = data.detailsOf(tenantId, [product.code, ...(product.subItems || []).map((entry) => entry.code)]);
  const packagingsFor = (itemCode) => packagingsForMany([itemCode]).get(itemCode) || [];
  const packCode = packPage ? pack.slice(0, 40) : (typeof req.query.p === 'string' ? req.query.p.slice(0, 40) : '');
  if (packPage) {
    const subItems = product.subItems || [];
    const shownCode = subItems.length ? (subItems.find((entry) => entry.code === chosenCode) || subItems.find((entry) => entry.inStock) || subItems[0]).code : product.code;
    if (!packagingsFor(shownCode).some((packaging) => !packaging.staffOnly && packaging.packCode.toUpperCase() === packCode.toUpperCase())) return null;
  }
  const leadInfo = data.leadInfoOf(tenantId, [product.code, ...(product.subItems || []).map((entry) => entry.code)]);
  const shipping = Shipping.sanitizeShipping(data.shippingSetting(tenantId));
  const leadMethod = Shipping.CARRIERS.map((carrier) => shipping[carrier]).find((carrier) => carrier.enabled && carrier.zones.some((zone) => zone.tiers.length || (zone.qtyTiers || []).length)) || (shipping.pickup.enabled ? shipping.pickup : null);
  const leadTextFor = (itemCode, inStock) => {
    if (!leadMethod) return '';
    const info = leadInfo.get(itemCode) || { override: null, supplierLeadDays: null, expectedDate: '' };
    const lead = DeliveryTimes.leadFor({ override: info.override, inStock, methodLead: leadMethod.leadDays, dayType: leadMethod.dayType, expectedDate: info.expectedDate, supplierLeadDays: info.supplierLeadDays });
    return lead ? (lead.max === 0 ? 'Direct beschikbaar' : `Levertijd ca. ${DeliveryTimes.leadText(lead)}`) : DeliveryTimes.UNKNOWN_TEXT;
  };
  const deliveryNoteFor = (itemCode) => {
    const info = leadInfo.get(itemCode);
    if (!info) return '';
    const rules = DeliveryRules.effectiveRules(info.itemRules, info.groupRules, new Map().get(itemCode));
    return DeliveryRules.describeRules(rules, (method) => (shipping[method] ? shipping[method].label : method), product.unit);
  };
  const firstZone = leadMethod && leadMethod.zones ? leadMethod.zones.find((zone) => zone.tiers.length || (zone.qtyTiers || []).length) : null;
  const trust = { freeFrom: firstZone ? firstZone.freeFrom : 0, online: data.onlinePayment(tenantId) };
  const mainCode = articleGroup ? articleGroup.code : product.code;
  const relatedAll = relatedOn ? data.relatedFor(tenantId) : null;
  const relatedParts = relatedAll ? [...new Set([mainCode, product.code, subItem ? subItem.code : ''])].map((code) => relatedAll.get(code)).filter(Boolean) : [];
  const relatedEntry = relatedParts.length ? { fits: [...new Set(relatedParts.flatMap((part) => part.fits))], together: [...new Set(relatedParts.flatMap((part) => part.together))] } : null;
  const related = relatedEntry && (relatedEntry.fits.length || relatedEntry.together.length) ? { catalog, fits: relatedEntry.fits, together: relatedEntry.together, mainCode } : null;
  const pageChosenCode = chosenCode || (subItem ? subItem.code : '');
  const alertsOn = alertsFeature && shop.ordering;
  const options = { related, packagingsFor, packCode, packPage, leadTextFor, deliveryNoteFor, trust, stockAlert: alertsOn ? { status: ['ja', 'fout'].includes(req.query.melding) ? req.query.melding : '' } : null };
  return productPageModel({ product, groups: catalog.groups, chosenCode: pageChosenCode, details, options, content, shop, plannerOn });
}

const productFeeds = Array.from({ length: PRODUCT_FEEDS }, () => productFeed());
const productCases = [];
for (let index = 0; index < PRODUCT_CASES; index++) {
  const menu = between(0, MENUS - 1);
  const feedIndex = between(0, PRODUCT_FEEDS - 1);
  const feed = productFeeds[feedIndex];
  const api = randomContent();
  for (const page of api.pages || []) if (chance(0.3)) page.codes = [pick(feed.articles.length ? feed.articles : [{ code: 'X' }]).code.toLowerCase(), 'X.1'];
  const content = contentFrom({ ...api, menu: menus[menu] });
  const data = createApiStorefrontData({ api: { request: async () => ({ status: 200, data: feed }) }, treeOf: () => content.tree });
  await data.warm('t');
  const catalog = data.catalogOf('t');
  const shop = randomFlags();
  const vatCookie = pick(['', '', 'incl', 'excl', 'raar']);
  shop.exclVat = vatCookie === 'incl' || vatCookie === 'excl' ? vatCookie === 'excl' : shop.business;
  if (shop.business) shop.staff = false;
  const plannerOn = chance(0.5);
  const slugs = [...catalog.products.map((product) => product.slug), ...catalog.subItemProducts.map((product) => product.slug)];
  const slug = slugs.length && chance(0.94) ? pick(slugs) : 'bestaat-niet';
  const product = catalog.products.find((candidate) => candidate.slug === slug) || catalog.subItemProducts.find((candidate) => candidate.slug === slug);
  const article = product ? feed.articles.find((candidate) => candidate.code === product.code) : null;
  const packCodes = article ? article.packagings.map((packaging) => packaging.code) : [];
  const pack = chance(0.25) ? (packCodes.length && chance(0.8) ? pick(packCodes).toLowerCase() : pick(['onbekend', 'DOOS'])) : null;
  const parts = [];
  if (chance(0.3)) parts.push(`v=${encodeURIComponent(chance(0.7) && product && product.subItems && product.subItems.length ? pick(product.subItems).code : pick(['X', 'onbekend']))}`);
  if (chance(0.2) && pack === null) parts.push(`p=${packCodes.length ? pick(packCodes) : 'DOOS'}`);
  if (chance(0.15)) parts.push(`melding=${pick(['ja', 'fout', 'x'])}`);
  if (chance(0.05)) parts.push(pick(['v[]=X', 'p[a]=1', '%ZZ']));
  const raw = parts.join('&');
  const relatedOn = chance(0.8);
  const alertsFeature = chance(0.7);
  productCases.push({ api, menu, feed: feedIndex, shop, vatCookie, plannerOn, relatedOn, alertsFeature, slug, pack, query: raw, model: oldProductModel({ slug, pack, raw, data, catalog, content, shop, plannerOn, vatCookie, relatedOn, alertsFeature }) });
}

// ---- Cart page (Melding: TAK-0183) ----------------------------------------------------------------------------------
// web-orders.js needs the database: its shippingQuote is read from the source text and run here as it is (as in
// afrekenen.mjs), and the API mode wraps it (createApiOrders with a fake API that answers the random priced cart).

/**
 * The source text of one nested function of a file, from `function name(` to its closing brace.
 * @param {string} source The file.
 * @param {string} name The function name.
 * @returns {string} The function.
 */
function functionText(source, name) {
  const start = source.search(new RegExp(`\\n\\s*function ${name}\\(`));
  if (start < 0) throw new Error(`function ${name} not found`);
  const open = source.indexOf('{', source.indexOf(')', start));
  let depth = 0;
  for (let index = open; index < source.length; index++) {
    if (source[index] === '{') depth++;
    if (source[index] === '}' && --depth === 0) return source.slice(start, index + 1).trim();
  }
  throw new Error(`function ${name} not closed`);
}
const cartSandbox = { Shipping, DeliveryTimes, Math, Number, Boolean, String, Map, Object, Array };
vm.createContext(cartSandbox);
vm.runInContext(`${functionText(readFileSync(path.join(shop, 'web-orders.js'), 'utf8'), 'shippingQuote')}\nthis.shippingQuote = shippingQuote;`, cartSandbox);

/**
 * A lead time or null (unknown).
 * @returns {?{ min: number, max: number }} The range.
 */
function cartLead() {
  if (chance(0.15)) return null;
  const min = between(0, 6);
  return { min, max: min + between(0, 6) };
}

/**
 * A shipping setting in the PHP shape (ShippingSettings), as afrekenen.mjs makes it.
 * @returns {object} The setting.
 */
function cartShippingConfig() {
  const carriers = {};
  for (const carrier of Shipping.CARRIERS) {
    const countries = ['NL', 'BE', 'DE'].filter(() => chance(0.6));
    carriers[carrier] = {
      enabled: carrier === 'dpd' ? chance(0.85) : chance(0.4), label: CARRIER_NAMES[carrier], lead_days: cartLead(), day_type: pick(['calendar', 'working']),
      zones: countries.map((country) => {
        const tiers = [];
        let grams = 0;
        for (let index = between(0, 4); index > 0; index--) {
          grams += between(1, 15) * 1000;
          tiers.push({ up_to_grams: grams, price_cents: between(300, 6000) });
        }
        const qtyTiers = [];
        let quantity = 0;
        if (carrier !== 'dpd' && chance(0.4)) {
          for (let index = between(1, 3); index > 0; index--) {
            quantity += between(1, 30);
            qtyTiers.push({ up_to_qty: quantity, price_cents: between(2000, 20000) });
          }
        }
        return { country, name: `Land ${country}`, free_from_cents: chance(0.5) ? pick([5000, 10000, 15000, 25000]) : 0, tiers, qty_tiers: qtyTiers };
      }),
    };
  }
  return { pickup: { enabled: chance(0.8), label: 'Afhalen in Nunspeet', note: '', lead_days: cartLead(), day_type: pick(['calendar', 'working']) }, default_weight_grams: pick([0, 500, 1000]), carriers };
}

/**
 * The PHP shipping setting as the old storefront kept it (shipping.js, euros and camelCase).
 * @param {object} config The PHP setting.
 * @returns {object} The old setting.
 */
function oldShippingConfig(config) {
  const lead = (value) => (value === null ? null : { min: value.min, max: value.max });
  const old = { pickup: { enabled: config.pickup.enabled, label: config.pickup.label, note: config.pickup.note, leadDays: lead(config.pickup.lead_days), dayType: config.pickup.day_type }, defaultWeightGrams: config.default_weight_grams };
  for (const carrier of Shipping.CARRIERS) {
    const part = config.carriers[carrier];
    old[carrier] = {
      enabled: part.enabled, label: part.label, leadDays: lead(part.lead_days), dayType: part.day_type,
      zones: part.zones.map((zone) => ({
        country: zone.country, name: zone.name, freeFrom: zone.free_from_cents / 100, tiers: zone.tiers.map((tier) => ({ upToGrams: tier.up_to_grams, price: tier.price_cents / 100 })),
        ...(carrier === 'dpd' ? {} : { qtyTiers: zone.qty_tiers.map((tier) => ({ upToQty: tier.up_to_qty, price: tier.price_cents / 100 })) }),
      })),
    };
  }
  return old;
}

/**
 * A random answer of the price API (CartPrices::answer): lines, missing codes, totals, quote offer and shipping class.
 * @returns {object} The body.
 */
function cartPrices() {
  const business = chance(0.35);
  const wholesale = business && chance(0.5);
  const lines = [];
  const missing = chance(0.15) ? ['ONBEKEND-1', 'OUD.2'].slice(0, between(1, 2)) : [];
  const count = chance(0.12) ? 0 : between(1, 6);
  for (let index = 0; index < count; index++) {
    const qty = between(1, 40);
    const rate = pick([21, 21, 9, 0]);
    const unitExcl = between(5, 60000);
    const unitIncl = Math.round(unitExcl * (100 + rate) / 100);
    const available = chance(0.3) ? null : between(0, 60);
    const enough = available === null || available >= qty ? chance(0.95) : false;
    const pack = chance(0.2) ? { code: pick(['DOOS', 'PAL']), name: pick(['Doos', 'Pallet']), factor: between(2, 50) } : null;
    const discountBp = wholesale && chance(0.6) ? pick([500, 1000, 1250, 333, 0]) : 0;
    lines.push({
      article_id: uuid(), code: `${pick(['ART', 'UD.KBI', 'X'])}-${index}${pack ? `@${pack.code}` : ''}`, base_code: `ART-${index}`, name: `${pick(WORDS)} ${pick(['<b>', '&', '20 mm', 'Ëxtra', ''])}`.trim(),
      unit: pick(UNITS), qty, vat_rate: rate, unit_excl_cents: unitExcl, unit_incl_cents: unitIncl, line_excl_cents: unitExcl * qty, line_incl_cents: business ? Math.round(unitExcl * qty * (100 + rate) / 100) : unitIncl * qty,
      list_excl_cents: unitExcl, discount_bp: discountBp, discount_source: discountBp ? pick(['staffel', 'klant', 'categorie', 'raar']) : null, promo: null, packaging: pack, available, enough,
      weight_grams: between(0, 9000),
      wholesale: wholesale ? { pack_size: pick([1, 5, 10]), minimum: pick([0, 10]), problem: chance(0.2) ? 'Bestel per 5 stuks.' : null } : null,
      delivery_rules: chance(0.2) ? [{ method: pick(['dpd', 'pallet', 'eigen']), min_qty: between(1, 5), max_qty: chance(0.5) ? between(5, 30) : null }] : [],
    });
  }
  const rates = new Map();
  for (const line of lines) {
    const row = rates.get(line.vat_rate) || { rate: line.vat_rate, excl_cents: 0, vat_cents: 0, incl_cents: 0 };
    row.excl_cents += line.line_excl_cents;
    row.incl_cents += line.line_incl_cents;
    row.vat_cents = row.incl_cents - row.excl_cents;
    rates.set(line.vat_rate, row);
  }
  const byRate = [...rates.values()].sort((left, right) => right.rate - left.rate);
  const sum = (key) => byRate.reduce((total, row) => total + row[key], 0);
  const ok = lines.length > 0 && lines.every((line) => line.enough && !(line.wholesale && line.wholesale.problem));
  const active = chance(0.3);
  const freeFrom = chance(0.6) ? between(5000, 40000) : null;
  return {
    lines, missing, totals: { prices_excl: business, by_rate: byRate, excl_cents: sum('excl_cents'), vat_cents: sum('vat_cents'), incl_cents: sum('incl_cents') }, ok,
    customer_group: business ? 'zakelijk' : 'particulier', wholesale, quote_request: business && ok && chance(0.6),
    shipping_class: {
      active, class: active ? { id: uuid(), name: pick(['Pakket', 'Pallet']) } : null, rate_cents: between(0, 5000), free_from_cents: freeFrom, free: active && chance(0.3),
      remaining_cents: freeFrom === null ? null : between(0, 20000), shipping_excl_cents: between(0, 5000), island: null, island_surcharge_cents: 0, total_excl_cents: between(0, 9000),
      delivery_possible: chance(0.85), blocked_reason: pick([null, 'eiland', 'afhalen']), blocked_articles: chance(0.5) ? ['Pomp', 'Slang'] : [],
    },
  };
}

/** An empty answer, as the API gives it for an empty cart. */
const EMPTY_PRICES = { lines: [], missing: [], totals: { prices_excl: false, by_rate: [], excl_cents: 0, vat_cents: 0, incl_cents: 0 }, ok: true, customer_group: 'particulier', wholesale: false, quote_request: false, shipping_class: { active: false, class: null, rate_cents: 0, free_from_cents: null, free: false, remaining_cents: null, shipping_excl_cents: 0, island: null, island_surcharge_cents: 0, total_excl_cents: 0, delivery_possible: true, blocked_reason: null, blocked_articles: [] } };

/**
 * A random query of the cart address: the planner, reorder, project list and quote notices, the full-cart notice.
 * @returns {string} The query string.
 */
function cartQuery() {
  const parts = [];
  const codes = () => pick(['A1,B-2', 'X<y>,  ,Z.3', encodeURIComponent('ÄB,C D'), 'Q'.repeat(70), Array.from({ length: 65 }, (_, index) => `C${index}`).join(','), '']);
  if (chance(0.3)) parts.push(`plan=${pick(['3', '0', '-2', '2.7', 'abc', '', '1e3', '12'])}`);
  if (chance(0.05)) parts.push(pick(['plan[]=4', 'plan[]=4&plan[]=5', 'plan[a]=1', 'plan']));
  if (chance(0.3)) parts.push(`niet=${codes()}`);
  if (chance(0.05)) parts.push(pick(['niet[]=A&niet[]=B', 'niet[x]=A']));
  if (chance(0.2)) parts.push(`eenheid=${codes()}`);
  if (chance(0.2)) parts.push(`opnieuw=${pick(['2', '0', 'x', ''])}`);
  if (chance(0.2)) parts.push(`vol=${pick(['1', '0', ''])}`);
  if (chance(0.05)) parts.push('vol[]=1');
  if (chance(0.25)) parts.push(`projectlijst=${pick(['opgeslagen', 'verwijderd', 'limiet', 'ongeldig', 'leeg', 'fout', 'toegevoegd', 'x', ''])}`);
  if (chance(0.25)) parts.push(`offerte=${pick(['ja', 'niet', 'limiet', 'fout', 'x'])}`);
  if (chance(0.03)) parts.push('offerte[]=ja');
  return parts.join('&');
}

/**
 * A random value of the cookie with the last list page.
 * @returns {string} The cookie value ('' = none).
 */
function lastListCookie() {
  const encode = (value) => Buffer.from(JSON.stringify(value), 'utf8').toString('base64url');
  return pick(['', '', encode(['categorie', 'pompen']), encode(['groep', 'beregening']), encode(['groep', 'Beregening']), encode(['x', 'pompen']), encode(['categorie', '']),
    encode(['categorie', 'a'.repeat(81)]), encode('categorie'), 'nietbase64!!', encode(['categorie', 'druppel-slang', 'extra']), encode(['categorie', 5]), 'a'.repeat(201)]);
}

const cartFeed = browseFeeds[0];
const cartCases = [];
for (let index = 0; index < CART_CASES; index++) {
  const menu = between(0, MENUS - 1);
  const api = randomContent();
  const content = contentFrom({ ...api, menu: menus[menu] });
  const data = createApiStorefrontData({ api: { request: async () => ({ status: 200, data: cartFeed }) }, treeOf: () => content.tree });
  await data.warm('t');
  const catalog = data.catalogOf('t');
  const shop = randomFlags();
  shop.ordering = true;
  const plannerOn = chance(0.5);
  const body = chance(0.1) ? EMPTY_PRICES : cartPrices();
  const wanted = [...body.lines.map((line) => ({ code: line.code, qty: line.qty })), ...body.missing.map((code) => ({ code, qty: 1 }))];
  const config = cartShippingConfig();
  const paymentOptions = pick([['rekening'], ['online'], ['rekening', 'online'], []]);
  const businessCustomer = body.customer_group === 'zakelijk' && chance(0.8);
  const raw = cartQuery();
  const cookie = lastListCookie();
  const orders = createApiOrders({ api: { request: async () => ({ status: 200, data: body }) }, local: { shippingQuote: cartSandbox.shippingQuote } });
  const cart = await orders.priceCart('t', wanted, {});
  const oldConfig = oldShippingConfig(config);
  const countries = Shipping.countriesOf(oldConfig);
  const first = countries.length ? countries[0] : { code: 'NL', name: 'Nederland' };
  const query = qs.parse(raw, { allowPrototypes: true });
  const req = { query, headers: { cookie: cookie ? `aquatech_laatste_lijst=${cookie}` : '' } };
  // cartHandler in storefront.js, API mode.
  const codesOf = (value) => String(value || '').split(',').map((code) => code.replace(/[^A-Za-z0-9._\- ]/g, '').trim().slice(0, 60)).filter(Boolean).slice(0, 60);
  const fromPlan = query.plan === undefined ? null : { added: Math.max(0, Math.floor(Number(query.plan)) || 0), notOrderable: codesOf(query.niet), otherUnit: codesOf(query.eenheid) };
  const continuePath = lastListPath(req);
  const shipping = cart.lines.length ? shippingHint(orders.shippingQuote(cart, oldConfig, first.code), cart, first.name) : null;
  const notice = query.vol === '1' ? 'Je winkelwagen is vol: deze wijziging paste er niet meer bij. Plaats eerst deze bestelling en bestel de rest daarna.' : '';
  const extras = {
    shipping, paymentOptions, continueHref: continuePath ? `../${continuePath}` : '../', quoteRequest: businessCustomer && cart.quoteRequest, projectList: businessCustomer,
    projectListNotice: String(query.projectlijst || ''), quoteSent: query.offerte === 'ja', quoteError: ['niet', 'limiet', 'fout'].includes(query.offerte) ? query.offerte : '', quoteForm: businessCustomer,
    reordered: query.opnieuw === undefined ? null : { added: Math.max(0, Math.floor(Number(query.opnieuw)) || 0), notOrderable: codesOf(query.niet) },
  };
  const model = JSON.parse(JSON.stringify(cartPageModel({ cart, groups: catalog.groups, notice, fromPlan, extras, continuePath: continuePath || '', content, shop, plannerOn })));
  cartCases.push({ api, menu, shop, plannerOn, body, config, paymentOptions, businessCustomer, query: raw, cookie, model });
}

/**
 * A feed for the wholesale window: a random feed where most articles have wholesale terms, some with several tiers.
 * @returns {object} The feed.
 */
function wholesaleFeed() {
  const feed = randomFeed();
  for (const article of feed.articles) {
    if (!chance(0.7)) continue;
    const tiers = Array.from({ length: between(0, 4) }, () => ({ min_qty: pick([2, 5, 10, 20, 25, 50, 100]), discount_bp: pick([100, 500, 750, 1250, 2500, 9000]) }));
    article.wholesale = { pack_size: pick([1, 1, 2, 5, 10, 25]), minimum: pick([1, 1, 3, 10, 20, 50]), tiers };
  }
  return feed;
}

/**
 * The outcome of an action of the window as the form handler adds it to the page (notice and pasted text), or null.
 * @returns {?{ notice: object, pasted: string }} The extra page fields.
 */
function wholesaleNotice() {
  if (!chance(0.3)) return null;
  return {
    notice: { added: between(0, 5), adjusted: chance(0.5) ? [{ code: 'UD.1', from: 3, to: 10, unit: 'stuk' }] : [], problems: chance(0.5) ? [{ text: 'ONBEKEND', message: 'Onbekende artikelcode.' }] : [], skipped: chance(0.3) ? ['RB.2'] : [] },
    pasted: pick(['', 'ONBEKEND 5', 'RB.2;10\nONBEKEND x 3']),
  };
}

const wholesaleFeeds = Array.from({ length: WHOLESALE_FEEDS }, () => wholesaleFeed());
const wholesaleCases = [];
for (let index = 0; index < WHOLESALE_CASES; index++) {
  const menu = between(0, MENUS - 1);
  const api = randomContent();
  const content = contentFrom({ ...api, menu: menus[menu] });
  const feed = between(0, WHOLESALE_FEEDS - 1);
  const data = createApiStorefrontData({ api: { request: async () => ({ status: 200, data: wholesaleFeeds[feed] }) }, treeOf: () => content.tree });
  await data.warm('t');
  const catalog = data.catalogOf('t');
  const shop = randomFlags();
  shop.ordering = true;
  const plannerOn = chance(0.5);
  const discountBp = pick([0, 0, 500, 1250, 1, 5000, 333]);
  const recent = Array.from({ length: between(0, 5) }, () => ({ id: uuid(), number: `W2026-${String(between(1, 9999)).padStart(4, '0')}`, createdAt: `2026-0${between(1, 9)}-1${between(0, 9)}T0${between(0, 9)}:15:00+00:00`, total: pick([0, 12.5, 1234.56, 99, 0.01]) }));
  const extra = wholesaleNotice();
  const built = wholesalePageModel({ catalog, viewer: { wholesaleDiscount: discountBp / 100 }, recent, groups: catalog.groups, content, shop, plannerOn });
  // The form handler adds the outcome of an action to the page (ShopWholesaleFormController::window).
  if (extra) Object.assign(built.page, extra);
  const model = JSON.parse(JSON.stringify(built));
  wholesaleCases.push({ api, menu, feed, shop, plannerOn, discountBp, recent, extra, model });
}

/**
 * A random text field from the webshop API: text, empty, missing or a number.
 * @param {string[]} texts The texts to pick from.
 * @returns {any} The value.
 */
const apiText = (texts) => pick([...texts, '', undefined, null, 0, 12]);

/**
 * A random amount in cents from the webshop API.
 * @returns {any} The amount.
 */
const apiCents = () => pick([0, 1, 1250, 99999, 123456789, null, undefined, '450', -300]);

/**
 * The inputs of one random account page: which page and what the handler passes to its model.
 * @returns {{ kind: string, args: Record<string, any> }} The page kind and its arguments.
 */
function accountCase() {
  const kind = pick(['login', 'register', 'forgot', 'reset', 'verify', 'account', 'orders', 'projectLists', 'projectList', 'quotes', 'quote', 'quoteForm']);
  const link = () => (chance(0.5) ? null : chance(0.5) ? { token: pick(['abc', 'x'.repeat(40)]), email: pick(['a@b.nl', '']) } : { id: uuid(), exp: '1781000000', sig: 'f00d' });
  const result = (key, item) => {
    const roll = random();
    if (roll < 0.15) return { error: 'business_only' };
    if (roll < 0.25) return { error: pick(['not_found', 'fout']) };
    if (roll < 0.35) return {};
    return { [key]: Array.from({ length: between(0, 4) }, item) };
  };
  const notice = () => pick(['', 'opgeslagen', 'verwijderd', 'limiet', 'ongeldig', 'leeg', 'fout', 'toegevoegd', 'akkoord', 'changed', 'expired', 'answered', 'invalid', 'onzin', 'constructor']);
  const quoteStatus = () => pick(['aangevraagd', 'ontvangen', 'geaccepteerd', 'verlopen', 'afgewezen', 'raar', undefined]);
  switch (kind) {
    case 'login': return { kind, args: { next: pick(['', 'afrekenen', 'account']) } };
    case 'register': return { kind, args: { next: pick(['', 'afrekenen']) } };
    case 'forgot': return { kind, args: {} };
    case 'reset': return { kind, args: { link: link() } };
    case 'verify': return { kind, args: { link: link() } };
    case 'account': {
      const customer = chance(0.8);
      const group = pick(['particulier', 'zakelijk']);
      return {
        kind, args: {
          viewer: { displayName: pick(['Jan', 'Ünïcode & Co', '']), username: pick(['jan@x.nl', '']), email: pick(['jan@x.nl', '', 'a@b.c']), emailVerified: chance(0.5), isCustomer: customer },
          ordering: chance(0.8), projectLists: chance(0.5), shopQuotes: chance(0.5),
          profile: { customerGroup: group, companyName: pick(['', 'Tuin BV']), kvkNumber: pick(['', '12345678']), vatNumber: group === 'zakelijk' ? pick(['', 'NL001234567B01']) : '', businessRequest: chance(0.3) ? 'aangevraagd' : '' },
          requested: chance(0.3), verification: { available: true, sent: pick(['', 'ja', 'nee', 'limiet', 'raar']) },
        },
      };
    }
    case 'orders': {
      const total = between(0, 80);
      const page = pick([1, 1, 2, 4]);
      const items = Array.from({ length: Math.min(25, total) }, () => {
        const status = pick(['nieuw', 'verzonden', 'afgerond', 'geannuleerd', 'onbekend']);
        return { id: uuid(), number: `W2026-${between(1, 9999)}`, createdAt: pick(['2026-03-31T22:30:00.000Z', '2026-10-25T00:59:00Z', '2026-01-01T00:00:00+00:00', null]), status, statusLabel: ORDER_STATUSES[status] || status, total: pick([0, 12.5, 1234.56, 0.005, 99]) };
      });
      const backorders = Array.from({ length: between(0, 3) }, () => ({ orderId: uuid(), orderNumber: `W2026-${between(1, 99)}`, name: 'Sproeier', code: 'UD.1', unit: pick(['', 'stuk', 'm']), backorder: pick([1, 2.5, 10]), expectedOn: pick([null, '', '2026-07-01']) }));
      return { kind, args: { list: { items, total }, page, pageSize: 25, backorders } };
    }
    case 'projectLists':
      return { kind, args: { notice: notice(), result: result('lists', () => ({ id: uuid(), name: pick(['Tuin', 'Project <b>']), note: apiText(['notitie']), line_count: pick([0, 3, '7']), value_excl_cents: apiCents() })) } };
    case 'projectList':
      return {
        kind, args: {
          notice: notice(),
          list: { name: pick(['Tuin', 'Achtertuin']), note: apiText(['n']), total_excl_cents: apiCents(), lines: Array.from({ length: between(0, 4) }, () => ({ name: 'Sproeier', code: 'UD.1', available: pick([true, false, 1, 0]), qty: pick([1, 2.5, '3']), unit_excl_cents: apiCents(), line_excl_cents: apiCents() })) },
        },
      };
    case 'quotes':
      return { kind, args: { notice: notice(), result: result('quotes', () => ({ id: uuid(), number: `OF2026-${between(1, 99)}`, status: quoteStatus(), title: apiText(['Tuin']), valid_until: pick(['2026-07-01', '2026-07-01T00:00:00Z', '', null, 'x']), excl_cents: apiCents() })) } };
    case 'quote':
      return {
        kind, args: {
          notice: notice(),
          quote: {
            number: `OF2026-${between(1, 99)}`, shop_status: quoteStatus(), valid_until: pick(['2026-07-01', '', null, 'x']), reference: apiText(['REF-1']), title: apiText(['Tuin']), delivery_address: apiText(['Dorpsstraat 1']), intro: apiText(['Hallo']),
            lines: chance(0.1) ? undefined : Array.from({ length: between(0, 4) }, () => ({ description: 'Sproeier', code: apiText(['UD.1']), quantity: pick([1, 2.5, '3']), unit: apiText(['stuk']), unit_price_cents: apiCents(), amount_cents: apiCents() })),
            excl_cents: apiCents(), vat_cents: apiCents(), total_cents: apiCents(), can_respond: pick([true, false, 1, 0, undefined]), version: apiText(['v3']),
          },
        },
      };
    default: {
      const lists = Array.from({ length: between(0, 3) }, () => ({ id: uuid(), name: pick(['Tuin', 'Achtertuin']) }));
      const values = chance(0.5) ? {} : { name: 'Project', wish_date: '2026-07-01', address: '', contact_name: 'Jan', contact_phone: '', ofa_number: 'OFA-1', remark: '' };
      if (lists.length && chance(0.5)) values.project_list_id = lists[0].id;
      else if (chance(0.2)) values.project_list_id = 'onbekend';
      return { kind, args: { lists, values, error: pick(['', 'ongeldig', 'lijst', 'niet', 'limiet', 'fout', 'onzin']) } };
    }
  }
}

const ACCOUNT_MODELS = {
  login: AccountModels.loginModel, register: AccountModels.registerModel, forgot: AccountModels.forgotModel, reset: AccountModels.resetModel, verify: AccountModels.verifyModel,
  account: AccountModels.accountModel, orders: AccountModels.ordersModel, projectLists: AccountModels.projectListsModel, projectList: AccountModels.projectListModel,
  quotes: AccountModels.shopQuotesModel, quote: AccountModels.shopQuoteModel, quoteForm: AccountModels.quoteFormModel,
};
const accountCases = [];
for (let index = 0; index < ACCOUNT_CASES; index++) {
  const menu = between(0, MENUS - 1);
  const api = randomContent();
  const content = contentFrom({ ...api, menu: menus[menu] });
  const shop = randomFlags();
  const plannerOn = chance(0.5);
  const { kind, args } = accountCase();
  const catalogue = between(0, catalogues.length - 1);
  const { groups } = catalogues[catalogue].catalogue;
  const model = JSON.parse(JSON.stringify(ACCOUNT_MODELS[kind]({ ...args, content, shop, groups, plannerOn })));
  // JSON drops undefined: the case stores what the PHP side receives from the API (missing keys stay missing).
  accountCases.push({ api, menu, catalogue, shop, plannerOn, kind, args: JSON.parse(JSON.stringify(args)), model });
}

/**
 * The search route of the old storefront for one request (searchRoute in storefront.js, API mode): the query, the
 * matches, the stock filter, the specification filters and the packagings, with the real data layer and model.
 * @param {{ raw: string, data: object, catalog: object, content: object, shop: object, plannerOn: boolean, vatCookie: string }} input The request.
 * @returns {object} The model.
 */
function oldSearchModel({ raw, data, catalog, content, shop, plannerOn, vatCookie }) {
  const tenantId = 't';
  const query = qs.parse(raw, { allowPrototypes: true });
  const req = { query, headers: { cookie: vatCookie ? `aquatech_shop_btw=${vatCookie}` : '' } };
  const specs = data.specsOf(tenantId);
  const specFilter = specs.attributes.length ? (products) => applySpecFilters({ products, specs, articleOf: (code) => data.articleOf(tenantId, code), query: req.query }) : null;
  const text = typeof req.query.q === 'string' ? Array.from(req.query.q.trim()).slice(0, 80).join('') : '';
  const onlyInStock = req.query.voorraad === '1';
  const { products: found, widened } = searchProducts(catalog.products, text, { onlyInStock });
  return searchPageModel({ query: text, products: found, groups: catalog.groups, onlyInStock, preview: false, widened, packagingsForMany: packagingsForManyOf(data, shop, req), specFilter, content, shop, plannerOn });
}

/**
 * A random search address: words from the feed (whole, partial, misspelt), codes, odd text, the stock filter and specification filters.
 * @param {object} feed The feed.
 * @returns {string} The raw query string.
 */
function searchQuery(feed) {
  const names = feed.articles.map((article) => String(article.name || ''));
  const words = names.join(' ').split(/\s+/).filter(Boolean);
  const codes = feed.articles.map((article) => String(article.code || ''));
  const misspelt = (word) => (word.length > 3 ? word.slice(0, 1) + word.slice(2) : word);
  const term = pick([
    () => pick(words), () => pick(words).slice(0, 4), () => misspelt(pick(words)), () => `${pick(words)} ${pick(words)}`, () => pick(codes), () => pick(codes).toLowerCase(),
    () => '', () => '   ', () => 'xyzzy', () => 'Ünïcode €', () => 'a'.repeat(90), () => `  ${pick(words)}  `, () => '😀 sproeier',
  ])();
  const parts = [];
  if (chance(0.95)) parts.push(`${pick(['q', 'q', 'q', 'q[]'])}=${encodeURIComponent(term).replace(/%20/g, pick(['%20', '+']))}`);
  if (chance(0.3)) parts.push(`voorraad=${pick(['1', '0', ''])}`);
  const keys = [...new Set((feed.specs.attributes || []).map((attribute) => attribute.key))];
  for (let index = 0; index < (keys.length && chance(0.5) ? between(1, 2) : 0); index++) {
    const key = pick(keys);
    const attribute = feed.specs.attributes.find((candidate) => candidate.key === key);
    parts.push(chance(0.7) ? `f-${key}=${encodeURIComponent(pick([specValue(attribute), '2', 'ja']))}` : `f-${key}-van=${pick(['0,3', '1', 'x'])}`);
  }
  return parts.join('&');
}

const searchCases = [];
for (let index = 0; index < SEARCH_CASES; index++) {
  const menu = between(0, MENUS - 1);
  const feedIndex = between(0, BROWSE_FEEDS - 1);
  const feed = browseFeeds[feedIndex];
  const api = randomContent();
  const content = contentFrom({ ...api, menu: menus[menu] });
  const data = createApiStorefrontData({ api: { request: async () => ({ status: 200, data: feed }) }, treeOf: () => content.tree });
  await data.warm('t');
  const catalog = data.catalogOf('t');
  const shop = randomFlags();
  const vatCookie = pick(['', '', 'incl', 'excl', 'raar']);
  shop.exclVat = vatCookie === 'incl' || vatCookie === 'excl' ? vatCookie === 'excl' : shop.business;
  if (shop.business) shop.staff = false;
  const plannerOn = chance(0.5);
  const raw = searchQuery(feed);
  searchCases.push({ api, menu, feed: feedIndex, shop, vatCookie, plannerOn, query: raw, model: JSON.parse(JSON.stringify(oldSearchModel({ raw, data, catalog, content, shop, plannerOn, vatCookie }))) });
}

// Checkout and order pages (TAK-0183, part 4): the money of the checkout is CheckoutView's (AfrekenenTest), here the
// whole page model, from the price API's answer to the model, and the order page from the order API's answers.
const checkoutSandbox = { Shipping, DeliveryTimes, Vat, Math, Number, Boolean, String, Map, Object, Array };
vm.createContext(checkoutSandbox);
{
  const webOrdersSource = readFileSync(path.join(shop, 'web-orders.js'), 'utf8');
  vm.runInContext([
    'const round2 = (value) => Math.round((Number(value) || 0) * 100) / 100;',
    functionText(webOrdersSource, 'totalsOf'),
    functionText(webOrdersSource, 'shippingQuote'),
    functionText(webOrdersSource, 'orderTotals'),
    'this.local = { shippingQuote, orderTotals };',
  ].join('\n'), checkoutSandbox);
}
const OldLocal = checkoutSandbox.local;
const nodeCrypto = require('crypto');
const realRandomUuid = nodeCrypto.randomUUID;

/**
 * checkoutChoice in storefront.js: the country, method and totals the checkout page shows.
 * @param {object} orders The API orders (createApiOrders).
 * @param {object} cart The priced cart.
 * @param {object} config The old shipping setting.
 * @param {Record<string, any>} input The country, method and VAT number (query or form).
 * @param {string} approvedVatNumber The approved VAT number of a business account.
 * @returns {object} The choice.
 */
function oldCheckoutChoice(orders, cart, config, input, approvedVatNumber) {
  const countries = Shipping.countriesOf(config);
  const asked = String(input.country || input.land || '').toUpperCase();
  const country = countries.some((entry) => entry.code === asked) ? asked : countries.length ? countries[0].code : 'NL';
  const quote = orders.shippingQuote(cart, config, country);
  const asking = String(input.shippingMethod || '');
  const available = quote.options.filter((option) => option.available);
  const method = Shipping.defaultMethod(quote.options, asking);
  const chosen = available.find((option) => option.method === method);
  const group = cart.pricesExcl ? 'zakelijk' : '';
  const vatNumber = Vat.normalizeVatNumber(input.vatNumber);
  const summaries = {};
  for (const option of available) summaries[option.method] = orders.orderTotals(cart, option, { group, country, vatNumber, approvedVatNumber });
  return { quote, country, method, summary: chosen ? summaries[method] : null, summaries };
}

/**
 * Random values of a checkout form as the browser posts them (all text).
 * @param {boolean} business Whether the cart is business.
 * @returns {Record<string, string>} The values.
 */
function checkoutValues(business) {
  const values = {};
  const maybe = (key, options) => { if (chance(0.6)) values[key] = pick(options); };
  maybe('name', ['Jan', '', 'Ünïcode <b>']);
  maybe('company', ['', 'Tuin BV']);
  maybe('email', ['jan@x.nl', '']);
  maybe('phone', ['0612345678', '']);
  maybe('vatNumber', ['', 'NL001234567B01', 'BE0123456789', 'DE123456789', 'xx']);
  maybe('country', ['NL', 'BE', 'DE', 'nl', 'FR', '']);
  maybe('shippingMethod', ['dpd', 'pallet', 'eigen', 'ophalen', 'raar', '']);
  maybe('postcode', ['1234 AB', '']);
  maybe('street', ['Dorpsstraat 1', '']);
  maybe('city', ['Nunspeet', '']);
  maybe('addressManual', ['ja', '', 'nee']);
  maybe('billingCountry', ['NL', 'BE', '']);
  maybe('deliveryForm', ['1', '']);
  maybe('deliverySame', ['ja', '', 'nee']);
  maybe('deliveryPostcode', ['8071 AA', '']);
  maybe('deliveryStreet', ['Kerkweg 2', '']);
  maybe('deliveryCity', ['Elspeet', '']);
  maybe('deliveryAddressManual', ['ja', '']);
  maybe('note', ['Achterom', '']);
  if (business) maybe('dropshipping', ['ja', '']);
  maybe('dropshipProofEmail', ['bewijs@x.nl', '']);
  maybe('paymentMethod', ['online', 'rekening', 'raar', '']);
  maybe('terms', ['ja', '']);
  maybe('orderKey', ['5f2b8c1e-1234-4abc-9def-0123456789ab', 'geen-sleutel', '']);
  maybe('guest', ['ja', '']);
  return values;
}

const CHECKOUT_CASES = 200;
const ORDER_CASES = 240;
const ORDER_OUTPUT = path.join(root, 'backend/tests/Fixtures/Pariteit/winkelmodellen-bestelling.json');
const checkoutCases = [];
for (let index = 0; index < CHECKOUT_CASES; index++) {
  const menu = between(0, MENUS - 1);
  const api = randomContent();
  const content = contentFrom({ ...api, menu: menus[menu] });
  const catalogue = between(0, catalogues.length - 1);
  const { groups } = catalogues[catalogue].catalogue;
  const shop = randomFlags();
  shop.ordering = true;
  const plannerOn = chance(0.5);
  let body = cartPrices();
  while (!body.ok || !body.lines.length) body = cartPrices();
  const config = cartShippingConfig();
  const oldConfig = oldShippingConfig(config);
  const wanted = body.lines.map((line) => ({ code: line.code, qty: line.qty }));
  const orders = createApiOrders({ api: { request: async () => ({ status: 200, data: body }) }, local: OldLocal });
  const cart = await orders.priceCart('t', wanted, {});
  const kind = pick(['login', 'guest', 'account', 'account', 'form']);
  const business = Boolean(cart.pricesExcl);
  const viewer = kind === 'account' || (kind === 'form' && chance(0.7))
    ? { displayName: pick(['Jan', 'Ünïcode & Co', '']), email: pick(['jan@x.nl', '']), profile: business ? { companyName: pick(['', 'Tuin BV']), vatNumber: pick(['', 'NL001234567B01', 'BE0123456789']) } : null }
    : null;
  const guest = viewer === null && kind !== 'login';
  const paymentOptions = guest ? ['online'] : pick([['rekening'], ['online'], ['rekening', 'online'], ['online', 'rekening']]);
  const query = chance(0.5) ? {} : { country: pick(['BE', 'DE', 'NL', 'fr']), ...(chance(0.5) ? { shippingMethod: pick(['pallet', 'eigen', 'ophalen', 'dpd']) } : {}) };
  const approved = viewer && viewer.profile ? viewer.profile.vatNumber : '';
  const form = kind === 'form' ? { values: checkoutValues(business), error: pick(['', 'Je adres is niet gevonden.', 'Niet genoeg voorraad.', 'Het totaal is bijgewerkt.', 'Btw-nummer ongeldig.', 'Accepteer de voorwaarden.', 'Iets anders']) } : null;
  const input = form ? form.values : { vatNumber: approved, ...query };
  const orderKey = uuid();
  nodeCrypto.randomUUID = () => orderKey;
  const state = { content, shop, groups, plannerOn };
  let model;
  if (kind === 'login') {
    model = OrderModels.checkoutLoginModel({ ...state, cart, guestAllowed: chance(0.5) });
  } else {
    const choice = oldCheckoutChoice(orders, cart, oldConfig, input, approved);
    model = OrderModels.checkoutModel({ ...state, cart, viewer: viewer || GUEST, guest, paymentOptions, ...(form ? { values: form.values, error: form.error } : {}), ...choice });
  }
  nodeCrypto.randomUUID = realRandomUuid;
  checkoutCases.push({
    api, menu, catalogue, shop, plannerOn, body, config, kind, guestAllowed: kind === 'login' ? model.page.guestAllowed : false,
    viewer: viewer ? { displayName: viewer.displayName, email: viewer.email, companyName: viewer.profile ? viewer.profile.companyName : '', vatNumber: approved } : null,
    paymentOptions, input, form, orderKey, model: JSON.parse(JSON.stringify(model)),
  });
}

/**
 * A random order as the order API answers it (OrderData::full with fulfilment and edit).
 * @returns {object} The order.
 */
function apiOrder() {
  const business = chance(0.4);
  const online = chance(0.5);
  const lines = Array.from({ length: between(0, 5) }, (_, index) => {
    const qty = pick([1, 2, 3, 12, '4', 2.5]);
    const rate = pick([21, 21, 9, 0]);
    const unitExcl = between(5, 60000);
    return {
      id: chance(0.9) ? uuid() : null, article_id: uuid(), code: `ART-${index}`, name: `${pick(WORDS)} ${pick(['<b>', '&', '20 mm', ''])}`.trim(), unit: pick(UNITS), qty, vat_rate: rate,
      unit_excl_cents: unitExcl, unit_incl_cents: Math.round(unitExcl * (100 + rate) / 100), line_excl_cents: apiCents(), line_incl_cents: pick([apiCents(), unitExcl * 2]),
    };
  });
  const address = () => ({ street: apiText(['Dorpsstraat']), house_number: apiText(['1', '12a']), postcode: apiText(['1234 AB']), city: apiText(['Nunspeet']), country: apiText(['NL', 'BE']), company: apiText(['Tuin BV']) });
  const own = address();
  const status = pick(['nieuw', 'nieuw', 'verzonden', 'afgerond', 'geannuleerd', 'raar']);
  return {
    id: uuid(), number: `W2026-${between(1, 9999)}`, customer_id: chance(0.6) ? uuid() : null, status, name: apiText(['Jan Jansen']), email: pick(['jan@x.nl', 'a&b@c.nl']), phone: apiText(['0612']),
    created_at: pick(['2026-03-31T22:30:00.000Z', '2026-10-25T00:59:00Z', '2026-06-15T08:00:00+00:00', null, 'geen datum']), lines,
    customer_group: business ? 'zakelijk' : pick(['particulier', '', null]), address: chance(0.9) ? own : null,
    billing_address: chance(0.5) ? null : chance(0.3) ? { ...own } : address(),
    shipping_method: pick(['dpd', 'pallet', 'eigen', 'ophalen']), shipping_excl_cents: pick([0, 595, 1250, '700', null]), shipping_vat_cents: pick([0, 125, 263, null]), total_incl_cents: apiCents(),
    vat_shifted: business ? pick([true, false, 1, 0]) : false, vat_number: business ? apiText(['NL001234567B01']) : null,
    payment_method: online ? 'online' : 'rekening', pay_status: online ? pick(['open', 'betaald', 'mislukt', 'verlopen', null]) : null, paid_at: pick([null, '2026-06-14T10:00:00Z']),
    guest: chance(0.3),
    dropshipping: chance(0.2) ? { proof_email: apiText(['bewijs@x.nl']), slip: chance(0.5) ? null : { name: apiText(['pakbon.pdf']), pages: pick([1, 3, 0, null, '2']), printed_at: pick([null, '', '2026-06-14T10:00:00Z']) } } : null,
    eta: chance(0.3) ? null : { text: pick(['1-2 dagen', ' 3-5 werkdagen ', '']), min: pick([0, 1, null]), max: pick([0, 2, 5, null]), day_type: 'calendar' },
    fulfilment: chance(0.4) ? null : {
      has_backorder: chance(0.4),
      lines: Array.from({ length: between(0, 3) }, () => ({ code: 'UD.1', name: 'Sproeier', unit: apiText(['stuk']), ordered: pick([1, 4, '3']), delivered: pick([0, 1, 4]), backorder: pick([0, 0, 2, 3]), status: pick(['geleverd', 'open', '']), expected_on: pick([null, '', '2026-07-01']) })),
      shipments: Array.from({ length: between(0, 2) }, () => ({ number: pick([1, 2, 'Z-1']), carrier: 'dpd', tracking_code: apiText(['0534']), shipped_at: pick([null, '2026-06-10T09:00:00Z']) })),
    },
    edit: chance(0.4) ? null : { allowed: pick([true, false]), paid: pick([true, false]), full: pick([true, false]) },
  };
}

/**
 * A random returns overview of the order API (eligibility and returns).
 * @returns {object} The overview.
 */
function apiReturns() {
  const line = () => ({ line_id: uuid(), code: 'UD.1', name: pick(['Sproeier', 'Pomp']), unit: apiText(['stuk']), returnable: pick([1, 2, '3', 0]) });
  return {
    eligibility: chance(0.2) ? {} : { shipped: pick([true, false]), open: pick([true, false]), until: pick([null, '2026-06-29T10:00:00Z', '']), lines: Array.from({ length: between(0, 3) }, line) },
    returns: Array.from({ length: between(0, 3) }, () => ({
      id: uuid(), order_id: uuid(), number: `R2026-${between(1, 99)}`, status: pick(['aangevraagd', 'goedgekeurd', 'afgewezen', 'ingetrokken', 'afgerond', 'raar']), created_at: pick(['2026-06-12T10:00:00Z', null]),
      reason: pick(['niet_nodig', 'defect', null]), note: apiText(['n']), decision_note: apiText(['Akkoord']),
      lines: Array.from({ length: between(1, 3) }, (_, index) => ({ code: `UD.${index}`, name: 'Sproeier', unit: apiText(['stuk']), requested_qty: pick([1, 2, 4, '3']), qty: pick([null, undefined, 0, 1, 2, 4]) })),
    })),
  };
}

const ORDER_QUERIES = ['', 'bedankt=1', 'betaald=1', 'bedankt=1&betalen=1', 'betalen=1', 'betaalfout=1', 'betaalfout=2&betalen=1', 'account=1', 'wijziging=ok', 'wijziging=lines_locked', 'wijziging=Order_Paid!', 'wijziging=onzin'];
const orderCases = [];
for (let index = 0; index < ORDER_CASES; index++) {
  const menu = between(0, MENUS - 1);
  const api = randomContent();
  const content = contentFrom({ ...api, menu: menus[menu] });
  const catalogue = between(0, catalogues.length - 1);
  const { groups } = catalogues[catalogue].catalogue;
  const shop = randomFlags();
  const plannerOn = chance(0.5);
  const state = { content, shop, groups, plannerOn };
  const kind = pick(['order', 'order', 'order', 'order', 'noAccess', 'linkInvalid']);
  if (kind !== 'order') {
    const model = kind === 'noAccess' ? OrderModels.guestNoAccessModel(state) : OrderModels.guestLinkInvalidModel(state);
    orderCases.push({ api, menu, catalogue, shop, plannerOn, kind, model: JSON.parse(JSON.stringify(model)) });
    continue;
  }
  const apiAnswer = apiOrder();
  const overview = chance(0.15) ? null : apiReturns();
  const invoice = chance(0.4) ? null : { number: `F2026-${between(1, 99)}`, date: '2026-06-14', status: pick(['definitief', 'betaald', 'concept']), total_cents: apiCents() };
  const viewerSignedIn = chance(0.6);
  const guestAccess = !viewerSignedIn;
  const raw = pick(ORDER_QUERIES);
  const query = qs.parse(raw);
  // orderHandler in storefront.js, API mode: the order with access, the invoice, the returns and the edit block.
  let order = { ...orderFromApi(apiAnswer), apiAccess: guestAccess ? { guestToken: 'x' } : { customerId: apiAnswer.customer_id || 'c' } };
  const returns = createApiReturns({ api: { request: async () => (overview === null ? { status: 500, data: {} } : { status: 200, data: overview }) } });
  const invoices = createApiOrderInvoices({ api: { request: async () => (invoice === null ? { status: 404, data: {} } : { status: 200, data: { invoice } }) } });
  const edit = createOrderEdit({ api: { request: async () => ({ status: 200, data: { order: apiAnswer } }) } });
  const oldInvoice = await invoices.invoiceFor('t', order.id, order);
  const payError = query.betaalfout === '1' ? 'De betaalpagina is nu niet bereikbaar. Probeer het zo opnieuw met de knop hieronder.'
    : query.betaalfout === '2' ? 'Je bestelling stond te lang open en een of meer artikelen zijn intussen niet meer op voorraad. Betalen kan daarom nu niet. Plaats een nieuwe bestelling of neem contact met ons op.' : '';
  const paidOrder = order.payment === 'online' && order.pay && order.pay.status === 'betaald';
  const accountOffer = guestAccess && !order.userId && order.status !== 'geannuleerd' && paidOrder ? {} : null;
  const returnsView = { items: await returns.listForOrder('t', order.id, order), eligibility: await returns.eligibility('t', order) };
  const editDetails = !guestAccess ? await edit.details({}, order.id, { id: 'c' }) : null;
  if (editDetails) order = { ...order, edit: editDetails.edit, lines: order.lines.map((line, lineIndex) => ({ ...line, lineId: editDetails.lineIds[lineIndex] })) };
  const options = {
    thanks: query.bedankt === '1' || Boolean(query.betaald === '1' && order.pay && order.pay.status === 'betaald'), invoice: oldInvoice && oldInvoice.status !== 'concept' ? oldInvoice : null, payError, autoPay: query.betalen === '1',
    guest: guestAccess && !order.userId, accountOffer, accountCreated: query.account === '1', editNotice: String(query.wijziging || '').replace(/[^a-z_]/g, '').slice(0, 40),
  };
  const model = OrderModels.orderModel({ ...state, order, ...options, returns: returnsView });
  orderCases.push({ api, menu, catalogue, shop, plannerOn, kind, order: apiAnswer, overview, invoice, guestAccess, query: raw, model: JSON.parse(JSON.stringify(model)) });
}

// --- Default legal pages (Melding: TAK-0183): /pagina/<legal slug>/ without an own page shows the default text, with the
// company facts and only the services the shop uses (cookieServicesOf in storefront.js). An own page with the slug wins.
const LEGAL_OUTPUT = path.join(root, 'backend/tests/Fixtures/Pariteit/winkelmodellen-juridisch.json');
const LEGAL_CASES = 120;
const legalCases = [];
for (let index = 0; index < LEGAL_CASES; index += 1) {
  const menu = between(0, MENUS - 1);
  const feedIndex = between(0, CMS_FEEDS - 1);
  const feed = cmsFeeds[feedIndex];
  const codes = [...feed.articles.map((article) => article.code), ...feed.groups.map((group) => group.code)];
  const probe = catalogFromFeed(feed, trees[menu]);
  const api = richContent(codes, probe.categories.map((category) => category.slug), probe.groups.map((group) => group.slug));
  api.site = { ...api.site, contact: { phone: pick(['', '06 47212019', 'bel <ons> & "snel"']), email: pick(['', 'info@aquatechshop.nl', "o'brien@example.nl"]), kvk: pick(['', '88438252']), address: pick(['', 'Oenenburgweg 218, 8072 GP Nunspeet', 'Straat 1 <b>']) } };
  // Sometimes Beheer has an own page with a legal slug: that one goes first.
  if (chance(0.2) && Array.isArray(api.pages)) api.pages = [...api.pages, { slug: pick(LEGAL_SLUGS), title: 'Eigen tekst', type: 'informatie', status: 'gepubliceerd', blocks: [{ type: 'tekst', html: '<p>Eigen</p>' }] }];
  const content = contentFrom({ ...api, menu: menus[menu] });
  const catalog = catalogFromFeed(feed, content.tree);
  const shop = randomFlags();
  const plannerOn = chance(0.5);
  const services = { analytics: Boolean(shop.analytics), clarity: Boolean(shop.clarity), captcha: Boolean(shop.captcha), guestOrders: chance(0.5), onlinePayment: chance(0.5) };
  const slug = chance(0.9) ? pick(LEGAL_SLUGS) : pick(['bestaat-niet', 'privacy']);
  const route = `pagina/${slug}/`;
  const own = content.pages.find((candidate) => candidate.slug === slug && Knowledge.typeOf(candidate) === 'informatie');
  const page = own || legalDefaults(content.site.contact, services)[slug];
  const state = { content, shop, plannerOn };
  const model = page ? CmsModels.contentPageModel({ page, groups: catalog.groups, catalog, ...state }) : null;
  legalCases.push({ api, menu, feed: feedIndex, shop, plannerOn, services, route, model: model && JSON.parse(JSON.stringify(model)) });
}

const golden = {
  note: 'Generated by scripts/omzetting/pariteit/winkelmodellen.mjs from the old storefront. Do not edit by hand.',
  now: NOW,
  today: '2026-06-15',
  menus,
  trees,
  catalogues,
  pages,
  cmsFeeds,
  cmsCases,
};
// One case per line: a diff shows which case changed.
const lines = (list) => list.map((entry) => JSON.stringify(entry).replaceAll(VERSION, VERSION_MARK)).join(',\n');
// The shop version changes with every release: it is written as a fixed marker, so the file does not go stale on a release.
const text = `{\n"note": ${JSON.stringify(golden.note)},\n"now": ${NOW},\n"today": "${golden.today}",\n"version": "${VERSION_MARK}",\n"menus": [\n${lines(menus)}\n],\n"trees": [\n${lines(trees)}\n],\n"catalogues": [\n${lines(catalogues)}\n],\n"pages": [\n${lines(pages)}\n],\n"cmsFeeds": [\n${lines(cmsFeeds)}\n],\n"cmsCases": [\n${lines(cmsCases)}\n]\n}\n`;
const browseText = `{\n"note": ${JSON.stringify(golden.note)},\n"today": "${golden.today}",\n"version": "${VERSION_MARK}",\n"feeds": [\n${lines(browseFeeds)}\n],\n"cases": [\n${lines(browseCases)}\n],\n"queries": [\n${lines(queryCases)}\n]\n}\n`;
const productText = `{\n"note": ${JSON.stringify(golden.note)},\n"today": "${golden.today}",\n"version": "${VERSION_MARK}",\n"feeds": [\n${lines(productFeeds)}\n],\n"cases": [\n${lines(productCases)}\n]\n}\n`;
const cartText = `{\n"note": ${JSON.stringify(golden.note)},\n"today": "${golden.today}",\n"version": "${VERSION_MARK}",\n"feed": ${JSON.stringify(cartFeed)},\n"cases": [\n${lines(cartCases)}\n]\n}\n`;
const wholesaleText = `{\n"note": ${JSON.stringify(golden.note)},\n"today": "${golden.today}",\n"version": "${VERSION_MARK}",\n"feeds": [\n${lines(wholesaleFeeds)}\n],\n"cases": [\n${lines(wholesaleCases)}\n]\n}\n`;
const accountText = `{\n"note": ${JSON.stringify(golden.note)},\n"now": ${NOW},\n"today": "${golden.today}",\n"version": "${VERSION_MARK}",\n"cases": [\n${lines(accountCases)}\n]\n}\n`;
const searchText = `{\n"note": ${JSON.stringify(golden.note)},\n"today": "${golden.today}",\n"version": "${VERSION_MARK}",\n"cases": [\n${lines(searchCases)}\n]\n}\n`;
const orderText = `{\n"note": ${JSON.stringify(golden.note)},\n"today": "${golden.today}",\n"version": "${VERSION_MARK}",\n"checkoutCases": [\n${lines(checkoutCases)}\n],\n"orderCases": [\n${lines(orderCases)}\n]\n}\n`;
const legalText = `{\n"note": ${JSON.stringify(golden.note)},\n"today": "${golden.today}",\n"version": "${VERSION_MARK}",\n"cases": [\n${lines(legalCases)}\n]\n}\n`;
const outputs = [[OUTPUT, text], [BROWSE_OUTPUT, browseText], [PRODUCT_OUTPUT, productText], [CART_OUTPUT, cartText], [WHOLESALE_OUTPUT, wholesaleText], [ACCOUNT_OUTPUT, accountText], [SEARCH_OUTPUT, searchText], [ORDER_OUTPUT, orderText], [LEGAL_OUTPUT, legalText]];
if (process.argv.includes('--check')) {
  let stale = false;
  for (const [file, content] of outputs) {
    let current = '';
    try { current = readFileSync(file, 'utf8'); } catch { current = ''; }
    if (current !== content) stale = true;
  }
  if (stale) {
    console.error('a winkelmodellen fixture is stale: run node scripts/omzetting/pariteit/winkelmodellen.mjs');
    process.exit(1);
  }
  console.log('winkelmodellen fixtures up to date');
} else {
  for (const [file, content] of outputs) writeFileSync(file, content);
  console.log(`written ${outputs.map(([file]) => path.basename(file)).join(', ')}`);
}
