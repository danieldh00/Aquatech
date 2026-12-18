#!/usr/bin/env node
// Golden outputs of three webshop mails of the old app, for the parity test of the new stack:
//  - the stock alert (hub/backend/src/webshop/web-orders-mail.js `sendStockAlert`, type `weer_op_voorraad`) -> StockAlertText;
//  - the payment reminder of an unpaid online order (`sendPaymentReminder`, types `betalingsherinnering` and
//    `betalingsherinnering_mislukt`) -> OrderPaymentReminderText;
//  - the late or double payment mail (`sendLatePayment`) -> LatePaymentText;
//  - the account mails (hub/backend/src/webshop/shop-accounts.js `sendLink`: `account_bevestigen`, `account_wachtwoord`,
//    `account_uitnodiging`) -> AccountMailText. sendLink needs the token store, so its one line
//    `composeFor(settings, type, { klant, bedrijf, link })` runs here with the same values.
// The old mailer runs with fake settings and a fake mail server that only records what it would send. A seeded random
// generator makes the same cases on every run.
// Output: backend/tests/Fixtures/Pariteit/winkelmails.json (committed). Regenerate after a change in hub/:
//   node scripts/omzetting/pariteit/winkelmails.mjs
// Check mode: node scripts/omzetting/pariteit/winkelmails.mjs --check  (fails when the committed file is stale)
// Needs the hub/backend dependencies (cd hub/backend && npm install).
import { createRequire } from 'node:module';
import { readFileSync, writeFileSync } from 'node:fs';
import { fileURLToPath } from 'node:url';
import path from 'node:path';

const require = createRequire(import.meta.url);
const root = path.resolve(path.dirname(fileURLToPath(import.meta.url)), '../../..');
const { createOrderMailer } = require(path.join(root, 'hub/backend/src/webshop/web-orders-mail.js'));
const { composeFor } = require(path.join(root, 'hub/backend/src/platform/mail-layout.js'));

const OUTPUT = path.join(root, 'backend/tests/Fixtures/Pariteit/winkelmails.json');
const CASES = 40;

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

const NAMES = ['Jan Tuin', 'Piet de Vries', '', '  Anna\nBakker ', 'Kijk op https://spam.test nu', 'mail mij@spam.test aub', 'Ä'.repeat(70), 'Tuin & Zo'];
const ARTICLES = [['Sproeier MP2000', 'UD.MP.20'], ['Druppelslang 16 mm', 'KBI.16'], ['Koppelstuk ½"', 'UD.KBI.20.12'], ['Klep & spoel', 'KL-9']];
const BASE = 'https://shop.test/';

/**
 * Fake settings with the company profile and the web address of the shop.
 * @param {string} companyName Name of the company ('' = none).
 * @returns {{ get: Function }} The settings.
 */
const settingsWith = (companyName) => {
  const profile = { companyName, email: 'info@aquatech.test' };
  return { get: (key) => (key === 'quoteProfile' ? profile : key === 'shopPayment' ? { publicUrl: BASE } : undefined) };
};

/**
 * A mailer whose sends are recorded as subject and paragraphs.
 * @param {object[]} sent Receives every mail.
 * @param {string} link The guest link.
 * @param {string} companyName Name of the company.
 * @returns {object} The old order mailer.
 */
const mailerOf = (sent, link, companyName) => createOrderMailer({
  orders: { updateData: () => {}, get: () => null },
  settingsFor: () => settingsWith(companyName),
  mailerFor: () => ({ configured: () => true, send: async (mail) => { sent.push(mail); } }),
  mailBody: (_profile, paragraphs) => ({ text: JSON.stringify(paragraphs), html: '' }),
  guestLinkOf: () => link,
});

/**
 * Subject and paragraphs of the one recorded mail.
 * @param {object[]} sent The recorded mails.
 * @returns {{ subject: string, paragraphs: string[] }} The mail.
 */
const only = (sent) => ({ subject: sent[0].subject, paragraphs: JSON.parse(sent[0].text) });

const stock = [];
const reminders = [];
const accounts = [];
const latePayments = [];
for (let index = 0; index < CASES; index += 1) {
  const [name, code] = pick(ARTICLES);
  const withBase = random() < 0.7;
  const sentStock = [];
  const stockMailer = createOrderMailer({
    orders: {}, settingsFor: () => ({ get: (key) => (key === 'quoteProfile' ? {} : key === 'shopPayment' ? { publicUrl: withBase ? BASE : '' } : undefined) }),
    mailerFor: () => ({ configured: () => true, send: async (mail) => { sentStock.push(mail); } }),
    mailBody: (_profile, paragraphs) => ({ text: JSON.stringify(paragraphs), html: '' }),
  });
  await stockMailer.sendStockAlert('tenant', { email: 'klant@example.com', name, code });
  stock.push({ input: { name, code, link: withBase ? `${BASE}zoeken/?q=${encodeURIComponent(code)}` : null }, mail: only(sentStock) });

  const guest = random() < 0.5;
  const failed = random() < 0.4;
  const held = random() < 0.8;
  const released = held && random() < 0.4;
  const reservedUntil = held ? new Date(Date.UTC(2026, between(0, 11), between(1, 28), between(0, 23), between(0, 59))).toISOString() : null;
  const total = between(100, 250000);
  const id = `o${index}`;
  const link = guest ? `${BASE}bestelling/${id}/?k=token${index}` : `${BASE}bestelling/${id}/`;
  const customerName = pick(NAMES);
  const order = {
    id, number: `W2026-${String(index + 1).padStart(4, '0')}`, email: 'klant@example.com', guest, customer: { name: customerName },
    totals: { total: total / 100 }, pay: { status: failed ? 'mislukt' : 'open' }, reservedUntil, reservationReleasedAt: released ? reservedUntil : null,
  };
  const sentReminder = [];
  await mailerOf(sentReminder, guest ? link : '', 'AquaTech Service').sendPaymentReminder('tenant', order);
  reminders.push({
    input: { number: order.number, name: customerName, total_incl_cents: total, failed, reserved_until: reservedUntil, released, link },
    mail: only(sentReminder),
  });

  const reason = pick(['dubbel', 'geannuleerd']);
  const refunded = random() < 0.5;
  const sentLate = [];
  await mailerOf(sentLate, '', 'AquaTech Service').sendLatePayment('tenant', order, { reason, amount: total / 100, refunded });
  latePayments.push({ input: { number: order.number, name: customerName, amount_cents: total, reason, refunded }, mail: only(sentLate) });

  const kind = pick(['verify', 'reset', 'invite']);
  const type = { verify: 'account_bevestigen', reset: 'account_wachtwoord', invite: 'account_uitnodiging' }[kind];
  const company = pick(['AquaTech Service', '', 'Tuin & Co B.V.']);
  const accountName = pick(NAMES);
  const accountLink = `${BASE}account/${kind}/#t=token${index}`;
  const composed = composeFor(settingsWith(company), type, { klant: accountName, bedrijf: company || 'ons bedrijf', link: accountLink });
  accounts.push({ input: { kind, name: accountName, company, link: accountLink }, mail: { subject: composed.subject, paragraphs: composed.paragraphs } });
}

/**
 * One section of the golden file, one case per line.
 * @param {object[]} list The cases.
 * @returns {string} JSON text.
 */
const section = (list) => `[\n${list.map((entry) => JSON.stringify(entry)).join(',\n')}\n]`;
const json = `{"stock_alert": ${section(stock)},\n"payment_reminder": ${section(reminders)},\n"late_payment": ${section(latePayments)},\n"account": ${section(accounts)}}\n`;
if (process.argv.includes('--check')) {
  if (readFileSync(OUTPUT, 'utf8') !== json) {
    console.error('winkelmails.json is stale: run node scripts/omzetting/pariteit/winkelmails.mjs');
    process.exit(1);
  }
} else {
  writeFileSync(OUTPUT, json);
  console.log(`${CASES * 4} cases -> ${path.relative(root, OUTPUT)}`);
}
