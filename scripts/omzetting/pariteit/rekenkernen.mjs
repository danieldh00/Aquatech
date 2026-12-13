#!/usr/bin/env node
// Golden outputs of the money cores of the old app (hub/), for the parity tests of the new stack.
// The old cores are pure functions (UMD), so they run here without a database. A seeded random generator makes the
// same cases on every run; every input is in whole cents / hundredths, so the PHP side can read it without floats.
// Output: backend/tests/Fixtures/Pariteit/rekenkernen.json (committed). Regenerate after a change in a hub/ core:
//   node scripts/omzetting/pariteit/rekenkernen.mjs
// Check mode (CI): node scripts/omzetting/pariteit/rekenkernen.mjs --check  (fails when the committed file is stale)
import { createRequire } from 'node:module';
import { readFileSync, writeFileSync } from 'node:fs';
import { fileURLToPath } from 'node:url';
import path from 'node:path';

const require = createRequire(import.meta.url);
const root = path.resolve(path.dirname(fileURLToPath(import.meta.url)), '../../..');
const InvoiceCore = require(path.join(root, 'hub/frontend/facturen/invoice-core.js'));
const QuoteCore = require(path.join(root, 'hub/frontend/offertes/quote-core.js'));
const PriceFactor = require(path.join(root, 'hub/backend/src/artikelen/price-factor.js'));
const ItemPromo = require(path.join(root, 'hub/backend/src/artikelen/item-promo.js'));
const Wholesale = require(path.join(root, 'hub/backend/src/webshop/wholesale.js'));

const OUTPUT = path.join(root, 'backend/tests/Fixtures/Pariteit/rekenkernen.json');
const CASES = 250;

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

const random = seededRandom(20261213);

/**
 * A whole number from min to max (both inclusive).
 * @param {number} min Lowest value.
 * @param {number} max Highest value.
 * @returns {number} The number.
 */
const between = (min, max) => min + Math.floor(random() * (max - min + 1));

/**
 * One element of a list.
 * @param {Array} list The list.
 * @returns {*} A random element.
 */
const pick = (list) => list[between(0, list.length - 1)];

/**
 * Euros (as the old cores return them) to whole cents.
 * @param {number} euros The amount.
 * @returns {number} The amount in cents.
 */
const cents = (euros) => Math.round(Number((euros * 100).toPrecision(12)));

/**
 * A random line in cents and hundredths, the shape both sides share.
 * @param {boolean} credit Whether quantities may be negative (credit invoice).
 * @returns {{ quantity_hundredths: number, unit_price_cents: number, vat_rate: number, revenue_group: string }} The line.
 */
function randomLine(credit) {
  const wholeQuantity = random() < 0.7;
  const quantity = wholeQuantity ? between(1, 40) * 100 : between(1, 2500);
  return {
    quantity_hundredths: credit && random() < 0.8 ? -quantity : quantity,
    unit_price_cents: random() < 0.15 ? between(1, 99) : between(100, 250000),
    vat_rate: pick([21, 21, 21, 9, 0]),
    revenue_group: pick(['producten', 'arbeid', 'overig']),
  };
}

/**
 * A random discount: none, a percentage in basis points (old: two decimals) or a fixed amount in cents.
 * @returns {{ type: string, bp: number, cents: number }} The discount.
 */
function randomDiscount() {
  const roll = random();
  if (roll < 0.35) return { type: 'pct', bp: 0, cents: 0 };
  if (roll < 0.75) return { type: 'pct', bp: pick([500, 1000, 250, 1250, 333, 1, 9999, between(1, 5000)]), cents: 0 };
  return { type: 'amount', bp: 0, cents: pick([between(1, 5000), between(100, 200000), 99999999]) };
}

/**
 * Old-format discount fields from the shared discount.
 * @param {{ type: string, bp: number, cents: number }} discount The discount.
 * @returns {object} discountType, discountPct and discountAmount in euros.
 */
const oldDiscount = (discount) => ({ discountType: discount.type, discountPct: discount.bp / 100, discountAmount: discount.cents / 100 });

/**
 * Invoice totals: lines with deposit lines and credits.
 * @returns {object[]} The cases with input and old output in cents.
 */
function invoiceCases() {
  const cases = [];
  for (let index = 0; index < CASES; index += 1) {
    const credit = random() < 0.15;
    const lines = Array.from({ length: between(1, 8) }, () => randomLine(credit));
    if (!credit && random() < 0.2) {
      lines.push({ quantity_hundredths: 100, unit_price_cents: -between(100, 50000), vat_rate: pick([21, 9]), revenue_group: 'producten', is_deposit: true });
    }
    const discount = randomDiscount();
    const old = InvoiceCore.totals({
      ...oldDiscount(discount),
      lines: lines.map((line) => ({ qty: line.quantity_hundredths / 100, price: line.unit_price_cents / 100, vat: line.vat_rate, group: line.revenue_group, ...(line.is_deposit ? { deposit: true } : {}) })),
    });
    cases.push({
      input: { lines, discount },
      old: {
        subtotal_cents: cents(old.subtotal),
        discount_total_cents: cents(old.discount),
        excl_cents: cents(old.net),
        vat_cents: cents(old.vatTotal),
        total_cents: cents(old.total),
        vat: old.vat.map((row) => ({ rate: row.rate, excl_cents: cents(row.base), vat_cents: cents(row.amount) })),
        categories: old.categories.map((row) => ({ group: row.group, rate: row.rate, excl_cents: cents(row.base), vat_cents: cents(row.vatAmount) })),
      },
    });
  }
  return cases;
}

/**
 * Quote totals and deposit: optional lines, reverse-charged VAT and a deposit split over the VAT rates.
 * @returns {object[]} The cases with input and old output in cents.
 */
function quoteCases() {
  const sectionOf = { producten: 'materiaal', arbeid: 'arbeid', overig: 'overig' };
  const cases = [];
  for (let index = 0; index < CASES; index += 1) {
    const lines = Array.from({ length: between(1, 8) }, () => {
      const line = randomLine(false);
      const optional = random() < 0.2;
      return { section: sectionOf[line.revenue_group], quantity_hundredths: line.quantity_hundredths, unit_price_cents: line.unit_price_cents, vat_rate: line.vat_rate, optional, selected: optional && random() < 0.5 };
    });
    const discount = randomDiscount();
    const reverseCharge = random() < 0.1;
    const deposit = random() < 0.5
      ? (random() < 0.6 ? { on: true, type: 'pct', bp: pick([1000, 2500, 3000, 5000, 3333, 9000]), cents: 0 } : { on: true, type: 'amount', bp: 0, cents: pick([between(100, 100000), 99999999]) })
      : { on: false, type: 'pct', bp: 3000, cents: 0 };
    const quote = {
      ...oldDiscount(discount),
      vatShift: reverseCharge ? { on: true, number: 'DE123456789', status: 'geldig' } : undefined,
      deposit: { on: deposit.on, type: deposit.type, pct: deposit.bp / 100, amount: deposit.cents / 100 },
      lines: lines.map((line, position) => ({ id: `r${position}`, section: line.section, qty: line.quantity_hundredths / 100, price: line.unit_price_cents / 100, vat: line.vat_rate, optional: line.optional, selected: line.selected })),
    };
    const old = QuoteCore.totals(quote);
    const oldDeposit = QuoteCore.depositOf(quote, old.total);
    const split = QuoteCore.depositSplit(quote);
    cases.push({
      input: { lines, discount, reverse_charge: reverseCharge, deposit },
      old: {
        subtotal_cents: cents(old.subtotal),
        discount_total_cents: cents(old.discount),
        excl_cents: cents(old.net),
        vat_cents: cents(old.vatTotal),
        total_cents: cents(old.total),
        vat: old.vat.map((row) => ({ rate: row.rate, excl_cents: cents(row.base), vat_cents: cents(row.amount) })),
        sections: Object.entries(old.bySection).map(([section, amount]) => ({ section, amount_cents: cents(amount) })),
        deposit_cents: cents(oldDeposit.amount),
        deposit_split: split ? split.groups.map((group) => ({ rate: group.rate, net_cents: cents(group.net), gross_cents: cents(group.gross) })) : [],
      },
    });
  }
  return cases;
}

/**
 * Sale price from cost price x factor with every rounding rule.
 * @returns {object[]} The cases.
 */
function priceFactorCases() {
  const modes = ['cent', '0.05', '0.10', '0.50', '1.00', 'x.95', 'x.99'];
  const cases = [];
  for (let index = 0; index < CASES * 2; index += 1) {
    const costCents = random() < 0.1 ? between(1, 120) : between(50, 500000);
    const factor = pick([1, 1.15, 1.25, 1.3333, 1.5, 1.65, 1.8, 2, 2.35, 0.95, 3.1415, between(1000, 40000) / 10000]);
    const rounding = { mode: pick(modes), direction: pick(['dichtstbij', 'omhoog']) };
    const price = PriceFactor.priceFrom(costCents / 100, factor, rounding);
    cases.push({ input: { cost_cents: costCents, factor: factor.toFixed(4), mode: rounding.mode, direction: rounding.direction }, old: { price_cents: price === null ? null : cents(price) } });
  }
  return cases;
}

/**
 * Temporary price change (promo) on the private price.
 * @returns {object[]} The cases.
 */
function promoCases() {
  const cases = [];
  for (let index = 0; index < CASES; index += 1) {
    const regularCents = between(1, 300000);
    const kind = pick(['pct', 'amount']);
    const lowering = random() < 0.75;
    const magnitude = kind === 'pct' ? (lowering ? pick([500, 1000, 1500, 2000, 2500, 3333, 5000, 9999, between(1, 9999)]) : pick([500, 1000, 50000, between(1, 50000)])) : between(1, 100000);
    const value = lowering ? -magnitude : magnitude;
    const promo = { kind, value: kind === 'pct' ? value / 100 : value / 100, from: null, until: null };
    const old = ItemPromo.applyTo(regularCents / 100, promo, '2026-12-13');
    cases.push({ input: { regular_cents: regularCents, kind, value }, old: { price_cents: cents(old.priceExcl), lowered: old.lowered, percent: old.percent } });
  }
  return cases;
}

/**
 * Wholesale unit price: highest of tier, customer and category discount.
 * @returns {object[]} The cases.
 */
function wholesaleCases() {
  const cases = [];
  for (let index = 0; index < CASES; index += 1) {
    const baseCents = between(1, 200000);
    const qty = between(1, 500);
    const tiers = Array.from({ length: between(0, 4) }, () => ({ min_qty: between(2, 200), discount_bp: between(1, 40) * 100 }));
    const customerBp = pick([0, 0, 500, 1000, 1500, between(0, 50) * 100]);
    const categoryBp = pick([0, 0, 750, 1000, between(0, 40) * 100]);
    const old = Wholesale.wholesalePrice(baseCents / 100, qty, tiers.map((tier) => ({ minQty: tier.min_qty, discountPct: tier.discount_bp / 100 })), customerBp / 100, categoryBp / 100);
    cases.push({ input: { base_cents: baseCents, qty, tiers, customer_bp: customerBp, category_bp: categoryBp }, old: { unit_cents: cents(old.unitExcl), discount_bp: Math.round(old.discountPct * 100), source: old.source } });
  }
  return cases;
}

const golden = {
  note: 'Generated by scripts/omzetting/pariteit/rekenkernen.mjs from the old hub/ cores. Do not edit by hand.',
  invoice_totals: invoiceCases(),
  quote_totals: quoteCases(),
  price_factor: priceFactorCases(),
  promo: promoCases(),
  wholesale: wholesaleCases(),
};
// One case per line: small enough to commit, and a diff shows which case changed.
const text = `{\n${Object.entries(golden).map(([key, value]) => (Array.isArray(value)
  ? `${JSON.stringify(key)}: [\n${value.map((entry) => JSON.stringify(entry)).join(',\n')}\n]`
  : `${JSON.stringify(key)}: ${JSON.stringify(value)}`)).join(',\n')}\n}\n`;
if (process.argv.includes('--check')) {
  const current = readFileSync(OUTPUT, 'utf8');
  if (current !== text) {
    console.error('rekenkernen.json is stale: run node scripts/omzetting/pariteit/rekenkernen.mjs');
    process.exit(1);
  }
  console.log('rekenkernen.json up to date');
} else {
  writeFileSync(OUTPUT, text);
  console.log(`written ${OUTPUT}`);
}
