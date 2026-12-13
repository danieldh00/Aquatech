#!/usr/bin/env node
// Golden outputs of the invoice mail of the old app (hub/backend/src/verkoop/invoice-mail.js): recipient, subject and
// text that the send form proposes, for the parity test of the new stack (InvoiceSender::draft). The same placeholders
// feed the payment reminders, so this also covers {datum}, {vervaldatum}, {bedrag} and {betaling} there.
// The old sender runs here with fake settings (no database, no mail server, no pay link). A seeded random generator
// makes the same cases on every run.
// Output: backend/tests/Fixtures/Pariteit/factuurmail.json (committed). Regenerate after a change in hub/:
//   node scripts/omzetting/pariteit/factuurmail.mjs
// Check mode: node scripts/omzetting/pariteit/factuurmail.mjs --check  (fails when the committed file is stale)
// Needs the hub/backend dependencies (cd hub/backend && npm install).
import { createRequire } from 'node:module';
import { readFileSync, writeFileSync } from 'node:fs';
import { fileURLToPath } from 'node:url';
import path from 'node:path';

const require = createRequire(import.meta.url);
const root = path.resolve(path.dirname(fileURLToPath(import.meta.url)), '../../..');
const InvoiceCore = require(path.join(root, 'hub/frontend/facturen/invoice-core.js'));
const { createInvoiceSender } = require(path.join(root, 'hub/backend/src/verkoop/invoice-mail.js'));

const OUTPUT = path.join(root, 'backend/tests/Fixtures/Pariteit/factuurmail.json');
const CASES = 120;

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

const random = seededRandom(20261214);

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
 * An ISO date plus a number of days.
 * @param {string} iso The start date (YYYY-MM-DD).
 * @param {number} days Days to add.
 * @returns {string} The new ISO date.
 */
const addDays = (iso, days) => new Date(Date.parse(`${iso}T12:00:00Z`) + days * 86400000).toISOString().slice(0, 10);

const CUSTOM_PAYMENT_TEXT = 'Graag binnen {dagen} dagen (uiterlijk {vervaldatum}) betalen op {iban} o.v.v. {nummer}.';
const CUSTOM_SUBJECT = '{soort} {nummer} – {bedrijf} ({datum})';
const CUSTOM_MAIL = 'Hallo {klant},\n\nHierbij {soort_klein} {nummer} van {datum}, te voldoen vóór {vervaldatum}: {bedrag}.\n\n{betaling}\n\nIBAN {iban}\n{bedrijf}';

/**
 * One random invoice with the settings and profile of its organisation.
 * @param {number} index Case number (for the invoice number).
 * @returns {object} { invoicing, profile, invoice } in the shapes of the old app.
 */
function makeCase(index) {
  const credit = random() < 0.3;
  const date = addDays('2026-01-01', between(0, 364));
  const settingsDays = pick([14, 30]);
  const ownDays = random() < 0.4 ? pick([7, 21, 60]) : null;
  const sign = credit ? -1 : 1;
  const lines = Array.from({ length: between(1, 4) }, () => ({
    description: 'Regel', qty: sign * between(1, 20), price: between(100, 250000) / 100, vat: pick([21, 9]), group: 'producten',
  }));
  return {
    invoicing: {
      paymentDays: settingsDays,
      paymentText: random() < 0.5 ? CUSTOM_PAYMENT_TEXT : undefined,
      mailSubject: random() < 0.5 ? CUSTOM_SUBJECT : undefined,
      mailText: random() < 0.5 ? CUSTOM_MAIL : undefined,
    },
    profile: { companyName: pick(['AquaTech Service', 'Tuinwater B.V.']), iban: pick(['', 'NL91ABNA0417164300']) },
    invoice: {
      kind: credit ? 'credit' : 'factuur',
      status: credit ? 'definitief' : pick(['definitief', 'definitief', 'betaald']),
      number: `F2026-${String(index + 1).padStart(4, '0')}`,
      data: {
        date,
        dueDate: addDays(date, ownDays ?? settingsDays),
        paymentDays: ownDays,
        language: random() < 0.3 ? 'en' : 'nl',
        customer: pick([
          { contact: 'Piet Water', name: 'Tuin B.V.', email: 'piet@example.com' },
          { contact: '', name: 'Jan Tuin', email: 'jan@example.com' },
          { contact: '', name: '', email: '' },
        ]),
        lines,
      },
    },
  };
}

const cases = [];
for (let index = 0; index < CASES; index += 1) {
  const { invoicing, profile, invoice } = makeCase(index);
  const settingsFor = () => ({ get: (key) => (key === 'invoicing' ? invoicing : key === 'quoteProfile' ? profile : {}) });
  const sender = createInvoiceSender({ invoices: { get: () => invoice }, settingsFor, mailerFor: () => ({}), mailBody: () => ({}) });
  const totals = InvoiceCore.totals(invoice.data, InvoiceCore.sanitizeSettings(invoicing));
  const draft = sender.draft('tenant', invoice);
  cases.push({
    settings: {
      payment_days: invoicing.paymentDays,
      payment_text: invoicing.paymentText ?? null,
      mail_subject: invoicing.mailSubject ?? null,
      mail_text: invoicing.mailText ?? null,
    },
    profile: { company_name: profile.companyName, iban: profile.iban },
    invoice: {
      kind: invoice.kind,
      status: invoice.status,
      number: invoice.number,
      invoice_date: invoice.data.date,
      due_date: invoice.data.dueDate,
      payment_days: invoice.data.paymentDays,
      language: invoice.data.language,
      customer: invoice.data.customer,
      total_cents: Math.round(totals.total * 100),
    },
    expected: draft,
  });
}

const json = `{"cases": [\n${cases.map((entry) => JSON.stringify(entry)).join(',\n')}\n]}\n`;
if (process.argv.includes('--check')) {
  if (readFileSync(OUTPUT, 'utf8') !== json) {
    console.error('factuurmail.json is stale: run node scripts/omzetting/pariteit/factuurmail.mjs');
    process.exit(1);
  }
} else {
  writeFileSync(OUTPUT, json);
  console.log(`${cases.length} cases -> ${path.relative(root, OUTPUT)}`);
}
