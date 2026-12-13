#!/usr/bin/env node
// Golden outputs of the webshop order confirmation of the old app (hub/backend/src/webshop/web-orders-mail.js
// `sendPlaced`): the mail to the customer (subject and paragraphs, including the legal withdrawal text) and the notice
// to the company, for the parity test of the new stack (OrderConfirmationText). The old mailer runs here with fake
// settings and a fake mail server that only records what it would send. A seeded random generator makes the same
// cases on every run. The delivery time snapshot (data.shipping.eta, web_orders.eta) gives {levertijd} and the line
// "Aan de klant doorgegeven" in the company notice.
// Output: backend/tests/Fixtures/Pariteit/bestelmail.json (committed). Regenerate after a change in hub/:
//   node scripts/omzetting/pariteit/bestelmail.mjs
// Check mode: node scripts/omzetting/pariteit/bestelmail.mjs --check  (fails when the committed file is stale)
// Needs the hub/backend dependencies (cd hub/backend && npm install).
import { createRequire } from 'node:module';
import { readFileSync, writeFileSync } from 'node:fs';
import { fileURLToPath } from 'node:url';
import path from 'node:path';

const require = createRequire(import.meta.url);
const root = path.resolve(path.dirname(fileURLToPath(import.meta.url)), '../../..');
const { createOrderMailer } = require(path.join(root, 'hub/backend/src/webshop/web-orders-mail.js'));

const OUTPUT = path.join(root, 'backend/tests/Fixtures/Pariteit/bestelmail.json');
const CASES = 80;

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

const random = seededRandom(20261215);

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

const SHIPPING = [
  { method: 'dpd', label: 'DPD' },
  { method: 'pallet', label: 'Palletvervoer' },
  { method: 'eigen', label: 'Eigen bezorging' },
  { method: 'ophalen', label: 'Afhalen in Nunspeet' },
];

const ETAS = [
  { text: '1-2 dagen', min: 1, max: 2, dayType: 'calendar' },
  { text: '3-5 werkdagen', min: 3, max: 5, dayType: 'working' },
  { text: '1 dag', min: 1, max: 1, dayType: 'calendar' },
  { text: 'Direct', min: 0, max: 0, dayType: 'calendar' },
  { text: 'Levertijd op aanvraag', min: null, max: null, dayType: null },
];

/**
 * One random order in the shape of the new stack (cents) and of the old app (euros).
 * @param {number} index Case number (for the order number).
 * @returns {{ input: object, order: object }} The new input and the old order.
 */
function makeCase(index) {
  const business = random() < 0.4;
  const shifted = business && random() < 0.3;
  const lines = Array.from({ length: between(1, 4) }, (_, lineIndex) => {
    const qty = between(1, 12);
    const rate = shifted ? 0 : pick([21, 21, 9]);
    const unitExcl = between(50, 40000);
    const lineExcl = qty * unitExcl;
    const lineIncl = lineExcl + Math.round((lineExcl * rate) / 100);
    return { code: `ART-${index}-${lineIndex}`, name: pick(['Sproeier', 'Druppelslang 16 mm', 'Koppelstuk ½"', 'Klep & spoel']), qty, rate, lineExcl, lineIncl };
  });
  const ship = random() < 0.2 ? null : pick(SHIPPING);
  const eta = ship && random() < 0.8 ? pick(ETAS) : null;
  const shipExcl = ship && ship.method !== 'ophalen' && random() < 0.7 ? between(495, 9500) : 0;
  const shipIncl = shifted ? shipExcl : shipExcl + Math.round(shipExcl * 0.21);
  const byRate = new Map();
  for (const line of lines) {
    const row = byRate.get(line.rate) || { rate: line.rate, excl: 0, vat: 0 };
    row.excl += line.lineExcl;
    row.vat += line.lineIncl - line.lineExcl;
    byRate.set(line.rate, row);
  }
  if (shipExcl) {
    const rate = shifted ? 0 : 21;
    const row = byRate.get(rate) || { rate, excl: 0, vat: 0 };
    row.excl += shipExcl;
    row.vat += shipIncl - shipExcl;
    byRate.set(rate, row);
  }
  const rows = [...byRate.values()].sort((left, right) => right.rate - left.rate);
  const total = lines.reduce((sum, line) => sum + line.lineIncl, 0) + shipIncl;
  const address = { street: pick(['Dorpsstraat 1', 'Kerkweg 12a']), postcode: pick(['8071 AB', '3811 CD']), city: pick(['Nunspeet', 'Amersfoort']) };
  const billing = random() < 0.25 ? { street: 'Postbus 99', postcode: '1000 AA', city: 'Amsterdam' } : null;
  const company = business ? pick(['Tuin B.V.', '']) : '';
  const name = pick(['Jan Tuin', 'Piet de Vries']);
  const note = random() < 0.3 ? 'Graag achterom leveren.' : '';
  const paid = random() < 0.5;
  const guest = !business && random() < 0.4;
  const link = guest ? `https://shop.test/bestelling/o${index}/?k=token${index}` : '';
  const number = `W2026-${String(index + 1).padStart(4, '0')}`;
  const euro = (cents) => cents / 100;
  const order = {
    id: `o${index}`, number, email: 'klant@example.com', customerGroup: business ? 'zakelijk' : 'particulier',
    customer: { name, company }, guest,
    lines: lines.map((line) => ({ qty: line.qty, name: line.name, code: line.code, lineTotal: euro(line.lineIncl), lineExcl: euro(line.lineExcl) })),
    totals: { total: euro(total), byRate: rows.map((row) => ({ rate: row.rate, excl: euro(row.excl), vat: euro(row.vat) })) },
    vat: shifted ? { shifted: true, number: 'BE0123456789' } : null,
    shipping: ship ? { method: ship.method, label: ship.label, price: euro(shipIncl), priceExcl: euro(shipExcl), eta: eta ? { text: eta.text, min: eta.min, max: eta.max, dayType: eta.dayType, indicative: true } : null } : null,
    address, deliverySame: billing === null, billingAddress: billing, note, pay: paid ? { status: 'betaald' } : null,
  };
  const input = {
    number, name, company, email: 'klant@example.com', paid, business, vat_shifted: shifted, vat_number: shifted ? 'BE0123456789' : null,
    lines: lines.map((line) => ({ code: line.code, name: line.name, qty: line.qty, line_excl_cents: line.lineExcl, line_incl_cents: line.lineIncl })),
    total_incl_cents: total,
    by_rate: rows.map((row) => ({ rate: row.rate, excl_cents: row.excl, vat_cents: row.vat })),
    shipping: ship ? { method: ship.method, label: ship.label, excl_cents: shipExcl, incl_cents: shipIncl } : null,
    address, billing_address: billing, note: note || null, link: link || null,
    eta: eta ? { text: eta.text, min: eta.min, max: eta.max, day_type: eta.dayType } : null,
  };
  return { input, order, link };
}

const cases = [];
for (let index = 0; index < CASES; index += 1) {
  const { input, order, link } = makeCase(index);
  const sent = [];
  const profile = { companyName: 'AquaTech Service', email: 'info@aquatech.test' };
  const settings = { get: (key) => (key === 'quoteProfile' ? profile : key === 'shopPayment' ? { publicUrl: 'https://shop.test/' } : undefined) };
  const mailer = createOrderMailer({
    orders: { updateData: () => {}, get: () => order },
    settingsFor: () => settings,
    mailerFor: () => ({ configured: () => true, send: async (mail) => { sent.push(mail); } }),
    mailBody: (_profile, paragraphs) => ({ text: JSON.stringify(paragraphs), html: '' }),
    guestLinkOf: () => link,
  });
  await mailer.sendPlaced('tenant', order);
  const [customer, company] = sent;
  cases.push({
    input,
    customer: { subject: customer.subject, paragraphs: JSON.parse(customer.text) },
    company: { subject: company.subject, paragraphs: JSON.parse(company.text) },
  });
}

const json = `{"cases": [\n${cases.map((entry) => JSON.stringify(entry)).join(',\n')}\n]}\n`;
if (process.argv.includes('--check')) {
  if (readFileSync(OUTPUT, 'utf8') !== json) {
    console.error('bestelmail.json is stale: run node scripts/omzetting/pariteit/bestelmail.mjs');
    process.exit(1);
  }
} else {
  writeFileSync(OUTPUT, json);
  console.log(`${cases.length} cases -> ${path.relative(root, OUTPUT)}`);
}
