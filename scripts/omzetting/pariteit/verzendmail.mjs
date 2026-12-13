#!/usr/bin/env node
// Golden outputs of the shipping mail of the old shop (hub/backend/src/webshop/web-orders-mail.js `sendShipment`):
// subject and paragraphs for a whole order in one shipment, the last shipment of an order in parts, and a partial
// shipment with the rest on backorder; DPD with and without track & trace code, and pickup. For the parity test of
// the new stack (ShipmentText). The old mailer runs with fake settings and a fake mail server that only records.
// Output: backend/tests/Fixtures/Pariteit/verzendmail.json (committed). Regenerate after a change in hub/:
//   node scripts/omzetting/pariteit/verzendmail.mjs
// Check mode: node scripts/omzetting/pariteit/verzendmail.mjs --check  (fails when the committed file is stale)
// Needs the hub/backend dependencies (cd hub/backend && npm install).
import { createRequire } from 'node:module';
import { readFileSync, writeFileSync } from 'node:fs';
import { fileURLToPath } from 'node:url';
import path from 'node:path';

const require = createRequire(import.meta.url);
const root = path.resolve(path.dirname(fileURLToPath(import.meta.url)), '../../..');
const { createOrderMailer } = require(path.join(root, 'hub/backend/src/webshop/web-orders-mail.js'));

const OUTPUT = path.join(root, 'backend/tests/Fixtures/Pariteit/verzendmail.json');
const CASES = 90;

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

const random = seededRandom(20261216);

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

const PICKUP_ADDRESS = 'Industrieweg 5\n8071 AB Nunspeet';

/**
 * One random shipment with its order, in the shape of the new stack and of the old shop.
 * @param {number} index Case number.
 * @returns {{ input: object, order: object, options: object, link: string }} New input, old order, old options, guest link.
 */
function makeCase(index) {
  const business = random() < 0.4;
  const lines = Array.from({ length: between(1, 4) }, (_, lineIndex) => {
    const qty = between(1, 9);
    const excl = qty * between(100, 20000);
    return { code: `ART-${index}-${lineIndex}`, name: pick(['Sproeier', 'Druppelslang 16 mm', 'Koppelstuk ½"']), qty, line_excl_cents: excl, line_incl_cents: excl + Math.round(excl * 0.21) };
  });
  const kind = pick(['whole', 'last', 'partial']);
  const carrier = pick(['dpd', 'dpd', 'ophalen']);
  const tracking = carrier === 'dpd' && random() < 0.6 ? { code: `0${between(1000000, 9999999)}`, url: '' } : null;
  if (tracking) tracking.url = `https://tracking.dpd.de/status/nl_NL/parcel/${tracking.code}`;
  // What this shipment holds and what stays open.
  const shipped = kind === 'whole' ? lines.map((line, lineIndex) => ({ index: lineIndex, qty: line.qty }))
    : lines.map((line, lineIndex) => ({ index: lineIndex, qty: kind === 'partial' ? between(0, line.qty - 1) : between(1, line.qty) })).filter((entry) => entry.qty > 0);
  if (!shipped.length) shipped.push({ index: 0, qty: kind === 'partial' ? Math.max(1, lines[0].qty - 1) : lines[0].qty });
  const backorder = kind === 'partial'
    ? lines.map((line, lineIndex) => ({ index: lineIndex, backorder: line.qty - (shipped.find((entry) => entry.index === lineIndex)?.qty || 0), expected: random() < 0.5 ? `2027-0${between(1, 9)}-${String(between(1, 28)).padStart(2, '0')}` : null })).filter((entry) => entry.backorder > 0)
    : [];
  const guest = random() < 0.4;
  const link = guest ? `https://shop.test/bestelling/o${index}/?k=t${index}` : '';
  const number = `W2026-${String(index + 1).padStart(4, '0')}`;
  const shipment = { id: `s${index}`, lines: shipped };
  const order = {
    id: `o${index}`, number, email: 'klant@example.com', customerGroup: business ? 'zakelijk' : 'particulier', customer: { name: 'Jan Tuin' }, guest,
    lines: lines.map((line) => ({ qty: line.qty, name: line.name, code: line.code, lineTotal: line.line_incl_cents / 100, lineExcl: line.line_excl_cents / 100 })),
    shipping: { method: carrier, label: carrier === 'dpd' ? 'DPD' : 'Afhalen in Nunspeet', ...(tracking ? { tracking } : {}) },
    shipments: kind === 'last' ? [{ id: 'earlier', lines: [] }, shipment] : [shipment],
    fulfilment: { lines: backorder },
  };
  const input = {
    number, name: 'Jan Tuin', carrier, tracking_code: tracking ? tracking.code : null, tracking_url: tracking ? tracking.url : null,
    partial: kind === 'partial', only_shipment: kind === 'whole', business,
    order_lines: lines,
    shipped: shipped.map((entry) => ({ qty: entry.qty, name: lines[entry.index].name, code: lines[entry.index].code })),
    backorder: backorder.map((entry) => ({ qty: entry.backorder, name: lines[entry.index].name, code: lines[entry.index].code, expected: entry.expected })),
    pickup_address: PICKUP_ADDRESS, link: link || null,
  };
  return { input, order, options: kind === 'partial' ? { shipment } : {}, link };
}

const cases = [];
for (let index = 0; index < CASES; index += 1) {
  const { input, order, options, link } = makeCase(index);
  const sent = [];
  const profile = { companyName: 'AquaTech Service', email: 'info@aquatech.test', address: PICKUP_ADDRESS };
  const settings = { get: (key) => (key === 'quoteProfile' ? profile : key === 'shopPayment' ? { publicUrl: 'https://shop.test/' } : undefined) };
  const mailer = createOrderMailer({
    orders: { updateData: () => {}, get: () => order },
    settingsFor: () => settings,
    mailerFor: () => ({ configured: () => true, send: async (mail) => { sent.push(mail); } }),
    mailBody: (_profile, paragraphs) => ({ text: JSON.stringify(paragraphs), html: '' }),
    guestLinkOf: () => link,
  });
  await mailer.sendShipment('tenant', order, options);
  cases.push({ input, expected: { subject: sent[0].subject, paragraphs: JSON.parse(sent[0].text) } });
}

const json = `{"cases": [\n${cases.map((entry) => JSON.stringify(entry)).join(',\n')}\n]}\n`;
if (process.argv.includes('--check')) {
  if (readFileSync(OUTPUT, 'utf8') !== json) {
    console.error('verzendmail.json is stale: run node scripts/omzetting/pariteit/verzendmail.mjs');
    process.exit(1);
  }
} else {
  writeFileSync(OUTPUT, json);
  console.log(`${cases.length} cases -> ${path.relative(root, OUTPUT)}`);
}
