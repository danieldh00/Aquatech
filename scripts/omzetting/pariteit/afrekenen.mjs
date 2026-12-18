#!/usr/bin/env node
// Golden outputs of the checkout money of the old storefront (hub/backend/src/webshop), for the parity test of the PHP
// port (Melding: TAK-0181): the shipping options per country (shipping.js optionsFor, delivery-times.js, web-orders.js
// shippingQuote, the shipping classes over them as api-web-orders.js withShippingClass) and the totals per option
// (web-orders.js orderTotals and totalsOf, vat.js). web-orders.js and api-web-orders.js need the database and npm
// packages, so their functions are read from the source text and run here as they are, next to the pure modules.
// A seeded random generator makes the same cases on every run.
// Output: backend/tests/Fixtures/Pariteit/afrekenen.json (committed). Regenerate after a change in the old storefront:
//   node scripts/omzetting/pariteit/afrekenen.mjs
// Check mode: node scripts/omzetting/pariteit/afrekenen.mjs --check  (fails when the committed file is stale)
import { createRequire } from 'node:module';
import { readFileSync, writeFileSync } from 'node:fs';
import { fileURLToPath } from 'node:url';
import path from 'node:path';
import vm from 'node:vm';

const require = createRequire(import.meta.url);
const root = path.resolve(path.dirname(fileURLToPath(import.meta.url)), '../../..');
const shop = path.join(root, 'hub/backend/src/webshop');
const Shipping = require(path.join(shop, 'shipping.js'));
const DeliveryTimes = require(path.join(shop, 'delivery-times.js'));
const Vat = require(path.join(shop, 'vat.js'));

const OUTPUT = path.join(root, 'backend/tests/Fixtures/Pariteit/afrekenen.json');
const CASES = 200;

/**
 * The source text of one top-level or nested function of a file, from `function name(` to its closing brace.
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

const webOrders = readFileSync(path.join(shop, 'web-orders.js'), 'utf8');
const apiOrders = readFileSync(path.join(shop, 'api-web-orders.js'), 'utf8');
const sandbox = { Shipping, DeliveryTimes, Vat, Math, Number, Boolean, String, Map, Object, Array };
vm.createContext(sandbox);
vm.runInContext([
  // round2 as both files define it.
  'const round2 = (value) => Math.round((Number(value) || 0) * 100) / 100;',
  "const CLASS_COUNTRY = 'NL';",
  functionText(webOrders, 'totalsOf'),
  functionText(webOrders, 'shippingQuote'),
  functionText(webOrders, 'orderTotals'),
  functionText(apiOrders, 'classBlockedReason'),
  functionText(apiOrders, 'withShippingClass'),
  'this.api = { totalsOf, shippingQuote, orderTotals, withShippingClass };',
].join('\n'), sandbox);
const Old = sandbox.api;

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
 * A lead time or null (unknown).
 * @returns {?{ min: number, max: number }} The range.
 */
function randomLead() {
  if (random() < 0.15) return null;
  const min = between(0, 6);
  return { min, max: min + between(0, 6) };
}

/**
 * A country zone of a carrier in the PHP shape (cents).
 * @param {string} country The country.
 * @param {boolean} withQty Whether the carrier knows a quantity scale.
 * @returns {object} The zone.
 */
function randomZone(country, withQty) {
  const tiers = [];
  let grams = 0;
  for (let index = between(0, 4); index > 0; index--) {
    grams += between(1, 15) * 1000;
    tiers.push({ up_to_grams: grams, price_cents: between(300, 6000) });
  }
  const qtyTiers = [];
  let quantity = 0;
  if (withQty && random() < 0.4) {
    for (let index = between(1, 3); index > 0; index--) {
      quantity += between(1, 30);
      qtyTiers.push({ up_to_qty: quantity, price_cents: between(2000, 20000) });
    }
  }
  return { country, name: `Land ${country}`, free_from_cents: random() < 0.5 ? pick([5000, 10000, 15000, 25000]) : 0, tiers, qty_tiers: qtyTiers };
}

/**
 * A shipping setting in the PHP shape (ShippingSettings).
 * @returns {object} The setting.
 */
function randomConfig() {
  const carriers = {};
  for (const carrier of Shipping.CARRIERS) {
    const countries = ['NL', 'BE', 'DE'].filter(() => random() < 0.6);
    carriers[carrier] = {
      enabled: carrier === 'dpd' ? random() < 0.9 : random() < 0.5,
      label: { dpd: 'Bezorging door DPD', pallet: 'Bezorging per pallet', eigen: 'Eigen transport' }[carrier],
      lead_days: randomLead(), day_type: pick(['calendar', 'working']),
      zones: countries.map((country) => randomZone(country, carrier !== 'dpd')),
    };
  }
  return {
    pickup: { enabled: random() < 0.8, label: 'Afhalen in Nunspeet', note: pick(['', 'Op werkdagen van 8 tot 17 uur.']), lead_days: randomLead(), day_type: pick(['calendar', 'working']) },
    default_weight_grams: pick([0, 500, 1000, 2500]),
    carriers,
  };
}

/**
 * The PHP setting as the old storefront kept it (shipping.js, euros and camelCase).
 * @param {object} config The PHP setting.
 * @returns {object} The old setting.
 */
function oldConfig(config) {
  const lead = (value) => (value === null ? null : { min: value.min, max: value.max });
  const old = {
    pickup: { enabled: config.pickup.enabled, label: config.pickup.label, note: config.pickup.note, leadDays: lead(config.pickup.lead_days), dayType: config.pickup.day_type },
    defaultWeightGrams: config.default_weight_grams,
  };
  for (const carrier of Shipping.CARRIERS) {
    const part = config.carriers[carrier];
    old[carrier] = {
      enabled: part.enabled, label: part.label, leadDays: lead(part.lead_days), dayType: part.day_type,
      zones: part.zones.map((zone) => ({
        country: zone.country, name: zone.name, freeFrom: zone.free_from_cents / 100,
        tiers: zone.tiers.map((tier) => ({ upToGrams: tier.up_to_grams, price: tier.price_cents / 100 })),
        // The old storefront knows a quantity scale only for pallet and own transport.
        ...(carrier === 'dpd' ? {} : { qtyTiers: zone.qty_tiers.map((tier) => ({ upToQty: tier.up_to_qty, price: tier.price_cents / 100 })) }),
      })),
    };
  }
  return old;
}

/**
 * A priced cart in the PHP shape (CheckoutCarts) with its old shape; the totals come from the old totalsOf, as the API
 * returned them to the storefront.
 * @param {boolean} business Whether the prices are business prices (excl. VAT).
 * @returns {{ cart: object, old: object }} Both shapes.
 */
function randomCart(business) {
  const lines = [];
  const oldLines = [];
  const overrides = [];
  for (let index = between(1, 4); index > 0; index--) {
    const qty = between(1, 25);
    const rate = pick([21, 21, 9]);
    const unitExclCents = between(50, 40000);
    const unitInclCents = Math.round(unitExclCents * (100 + rate) / 100);
    const lineExcl = Math.round(unitExclCents * qty) / 100;
    const lineTotal = business ? Math.round(lineExcl * (100 + rate)) / 100 : Math.round(unitInclCents * qty) / 100;
    const weight = random() < 0.25 ? null : between(0, 8000);
    const stockPer = random() < 0.2 ? between(2, 12) : 1;
    const override = random() < 0.2 ? { min: between(0, 10), max: 0 } : null;
    if (override) override.max = override.min + between(0, 10);
    lines.push({ article_id: `a${index}`, code: `ART-${index}`, name: `Artikel ${index}`, qty, stock_per: stockPer, weight_grams: weight, vat_rate: rate, unit_excl: unitExclCents / 100, unit_incl: unitInclCents / 100, line_total: lineTotal, line_excl: business ? lineExcl : null, enough: true, pack_problem: null, lead_override: override });
    oldLines.push({ code: `ART-${index}`, name: `Artikel ${index}`, qty, stockPer, weightGrams: weight, vatRate: rate, unitExcl: unitExclCents / 100, unitIncl: unitInclCents / 100, lineTotal, ...(business ? { lineExcl } : {}) });
    overrides.push(override);
  }
  const totals = Old.totalsOf(oldLines);
  const blocked = {};
  for (const carrier of Shipping.CARRIERS) {
    if (random() < 0.12) blocked[carrier] = `Artikel 1 kan niet met ${carrier}.`;
  }
  let shippingClass = null;
  if (random() < 0.3) {
    const free = random() < 0.3;
    shippingClass = {
      name: pick(['Pakket', 'Groot pakket', 'Pallet']), total_excl: between(0, 9000) / 100, free_from: random() < 0.7 ? between(5000, 50000) / 100 : null,
      free, remaining: random() < 0.6 ? between(100, 30000) / 100 : null, delivery_possible: random() < 0.8,
      blocked_reason: pick(['', 'eiland', 'afhalen']), blocked_articles: random() < 0.5 ? ['Artikel 1', 'Artikel 2'] : [],
    };
  }
  const cart = {
    lines, missing: [], ok: true, prices_excl: business, total: totals.total,
    by_rate: totals.byRate.map((row) => ({ rate: row.rate, excl: row.excl, vat: row.vat, incl: row.incl })), blocked, shipping_class: shippingClass,
  };
  const old = {
    lines: oldLines, totals, delivery: { blocked, overrides },
    shippingClass: shippingClass && { name: shippingClass.name, totalExcl: shippingClass.total_excl, freeFrom: shippingClass.free_from, free: shippingClass.free, remaining: shippingClass.remaining, deliveryPossible: shippingClass.delivery_possible, blockedReason: shippingClass.blocked_reason, blockedArticles: shippingClass.blocked_articles },
  };
  return { cart, old };
}

/**
 * An old option in the PHP shape (ShippingQuote Option).
 * @param {object} option The old option.
 * @returns {object} The option.
 */
const optionOf = (option) => ({
  method: option.method, label: option.label, price: option.price, free: option.free, free_from: option.freeFrom, available: option.available,
  reason: option.reason, note: option.note, lead: option.lead ? { min: option.lead.min, max: option.lead.max, day_type: option.lead.dayType } : null,
  lead_text: option.leadText, shipping_class: option.shippingClass === undefined ? null : option.shippingClass,
});

const VAT_NUMBERS = ['', 'BE0123456789', 'DE123456789', 'NL123456789B01', 'BE12345'];

/**
 * One case: a setting, a cart, a country and VAT numbers, with the old options and the totals per available option.
 * @returns {object} The case.
 */
function randomCase() {
  const config = randomConfig();
  const business = random() < 0.4;
  const { cart, old } = randomCart(business);
  const country = pick(['NL', 'NL', 'BE', 'DE', 'FR']);
  const vatNumber = business ? pick(VAT_NUMBERS) : '';
  const approved = business ? pick([vatNumber, vatNumber, '', 'DE123456789']) : '';
  const quote = Old.withShippingClass(Old.shippingQuote(old, oldConfig(config), country), old, country);
  const totals = {};
  for (const option of quote.options.filter((entry) => entry.available)) {
    const result = Old.orderTotals(old, option, { group: business ? 'zakelijk' : '', country, vatNumber, approvedVatNumber: approved });
    totals[option.method] = {
      shipping: { price: result.shipping.price, price_excl: result.shipping.priceExcl, vat_rate: result.shipping.vatRate },
      shifted: result.shifted, other_number: result.otherNumber, total: result.totals.total,
      by_rate: result.totals.byRate.map((row) => ({ rate: row.rate, excl: row.excl, vat: row.vat, incl: row.incl })),
    };
  }
  return {
    input: { config, cart, country, business, vat_number: vatNumber, approved_vat_number: approved },
    quote: { weight_grams: quote.weightGrams, countries: quote.countries, options: quote.options.map(optionOf), default_method: Shipping.defaultMethod(quote.options, '') },
    totals,
  };
}

const golden = {
  note: 'Generated by scripts/omzetting/pariteit/afrekenen.mjs from the old storefront. Do not edit by hand.',
  cases: Array.from({ length: CASES }, randomCase),
};
// One case per line: small enough to commit, and a diff shows which case changed.
const text = `{\n"note": ${JSON.stringify(golden.note)},\n"cases": [\n${golden.cases.map((entry) => JSON.stringify(entry)).join(',\n')}\n]\n}\n`;
if (process.argv.includes('--check')) {
  if (readFileSync(OUTPUT, 'utf8') !== text) {
    console.error('afrekenen.json is stale: run node scripts/omzetting/pariteit/afrekenen.mjs');
    process.exit(1);
  }
  console.log('afrekenen.json up to date');
} else {
  writeFileSync(OUTPUT, text);
  console.log(`written ${OUTPUT}`);
}
