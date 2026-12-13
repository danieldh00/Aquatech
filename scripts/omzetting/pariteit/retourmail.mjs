#!/usr/bin/env node
// Golden outputs of the return mails of the old shop (hub/backend/src/webshop/web-returns-mail.js): the confirmation
// of a request (and the notice to the company), the decision (approved, partly approved, refused) and the completion
// (with or without a credit note), for the parity test of the new stack (ReturnText). The old mailer runs with fake
// settings and a fake mail server that only records what it would send.
// Output: backend/tests/Fixtures/Pariteit/retourmail.json (committed). Regenerate after a change in hub/:
//   node scripts/omzetting/pariteit/retourmail.mjs
// Check mode: node scripts/omzetting/pariteit/retourmail.mjs --check  (fails when the committed file is stale)
// Needs the hub/backend dependencies (cd hub/backend && npm install).
import { createRequire } from 'node:module';
import { readFileSync, writeFileSync } from 'node:fs';
import { fileURLToPath } from 'node:url';
import path from 'node:path';

const require = createRequire(import.meta.url);
const root = path.resolve(path.dirname(fileURLToPath(import.meta.url)), '../../..');
const { createReturnMailer } = require(path.join(root, 'hub/backend/src/webshop/web-returns-mail.js'));
const { REASONS } = require(path.join(root, 'hub/backend/src/webshop/web-returns.js'));

const OUTPUT = path.join(root, 'backend/tests/Fixtures/Pariteit/retourmail.json');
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

const random = seededRandom(20261217);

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

const cases = [];
for (let index = 0; index < CASES; index += 1) {
  const status = pick(['aangevraagd', 'goedgekeurd', 'afgewezen', 'afgerond']);
  const requested = Array.from({ length: between(1, 3) }, (_, lineIndex) => ({ code: `ART-${index}-${lineIndex}`, name: pick(['Sproeier', 'Druppelslang 16 mm']), requested: between(1, 6) }));
  const partial = (status === 'goedgekeurd' || status === 'afgerond') && random() < 0.4;
  const lines = requested.map((line) => ({ ...line, qty: partial ? between(0, line.requested) : line.requested }));
  if (!lines.some((line) => line.qty > 0)) lines[0].qty = 1;
  const reason = pick(Object.keys(REASONS));
  const note = random() < 0.5 ? 'Verkeerde maat besteld.' : '';
  const decisionNote = status !== 'aangevraagd' && random() < 0.5 ? (status === 'afgewezen' ? 'Buiten de retourtermijn.' : 'Graag in de originele doos.') : '';
  const address = random() < 0.7 ? 'Industrieweg 5\n8071 AB Nunspeet' : '';
  const credit = status === 'afgerond' && random() < 0.7 ? { number: `C2026-${String(index + 1).padStart(4, '0')}`, status: pick(['concept', 'definitief']) } : null;
  const number = `R2026-${String(index + 1).padStart(4, '0')}`;
  const approvedLines = lines.filter((line) => line.qty > 0).map((line) => ({ code: line.code, name: line.name, qty: line.qty }));
  const record = {
    id: `r${index}`, number, status, orderNumber: `W2026-${String(index + 1).padStart(4, '0')}`, customerName: 'Jan Tuin', email: 'klant@example.com',
    lines: approvedLines, reasonLabel: REASONS[reason], note, decisionNote, credit,
    declined: partial ? lines.filter((line) => line.requested > line.qty).map((line) => ({ code: line.code, name: line.name, qty: line.requested - line.qty })) : [],
  };
  const sent = [];
  const profile = { companyName: 'AquaTech Service', email: 'info@aquatech.test', address };
  const settings = { get: (key) => (key === 'quoteProfile' ? profile : undefined) };
  const mailer = createReturnMailer({
    returns: { updateData: () => {} },
    settingsFor: () => settings,
    mailerFor: () => ({ configured: () => true, send: async (mail) => { sent.push(mail); } }),
    mailBody: (_profile, paragraphs) => ({ text: JSON.stringify(paragraphs), html: '' }),
  });
  if (status === 'aangevraagd') await mailer.sendRequested('tenant', record);
  else if (status === 'afgerond') await mailer.sendCompleted('tenant', record);
  else await mailer.sendDecision('tenant', record);
  cases.push({
    input: {
      number, status, order_number: record.orderNumber, name: 'Jan Tuin', email: 'klant@example.com', reason, note: note || null, decision_note: decisionNote || null,
      lines: lines.map((line) => ({ code: line.code, name: line.name, requested_qty: line.requested, qty: line.qty })),
      return_address: address, credit,
    },
    customer: { subject: sent[0].subject, paragraphs: JSON.parse(sent[0].text) },
    company: sent[1] ? { subject: sent[1].subject, paragraphs: JSON.parse(sent[1].text) } : null,
  });
}

const json = `{"cases": [\n${cases.map((entry) => JSON.stringify(entry)).join(',\n')}\n]}\n`;
if (process.argv.includes('--check')) {
  if (readFileSync(OUTPUT, 'utf8') !== json) {
    console.error('retourmail.json is stale: run node scripts/omzetting/pariteit/retourmail.mjs');
    process.exit(1);
  }
} else {
  writeFileSync(OUTPUT, json);
  console.log(`${cases.length} cases -> ${path.relative(root, OUTPUT)}`);
}
