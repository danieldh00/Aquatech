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
const DEFAULT_TREE = require(path.join(shop, 'category-tree.json'));
const { version: VERSION } = require(path.join(root, 'hub/backend/package.json'));

/** What the shop version is written as. */
const VERSION_MARK = '9.9.9';
const OUTPUT = path.join(root, 'backend/tests/Fixtures/Pariteit/winkelmodellen.json');
const CATALOGUES = 30;
const PAGES = 30;
/** How many published menus the cases share (the menu is large, so it is written once per variant). */
const MENUS = 4;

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

const golden = {
  note: 'Generated by scripts/omzetting/pariteit/winkelmodellen.mjs from the old storefront. Do not edit by hand.',
  now: NOW,
  today: '2026-06-15',
  menus,
  trees,
  catalogues,
  pages,
};
// One case per line: a diff shows which case changed.
const lines = (list) => list.map((entry) => JSON.stringify(entry).replaceAll(VERSION, VERSION_MARK)).join(',\n');
// The shop version changes with every release: it is written as a fixed marker, so the file does not go stale on a release.
const text = `{\n"note": ${JSON.stringify(golden.note)},\n"now": ${NOW},\n"today": "${golden.today}",\n"version": "${VERSION_MARK}",\n"menus": [\n${lines(menus)}\n],\n"trees": [\n${lines(trees)}\n],\n"catalogues": [\n${lines(catalogues)}\n],\n"pages": [\n${lines(pages)}\n]\n}\n`;
if (process.argv.includes('--check')) {
  if (readFileSync(OUTPUT, 'utf8') !== text) {
    console.error('winkelmodellen.json is stale: run node scripts/omzetting/pariteit/winkelmodellen.mjs');
    process.exit(1);
  }
  console.log('winkelmodellen.json up to date');
} else {
  writeFileSync(OUTPUT, text);
  console.log(`written ${OUTPUT}`);
}
