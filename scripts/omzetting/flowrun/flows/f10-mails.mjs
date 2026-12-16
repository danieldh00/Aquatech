// F10: every Mail row of the inventory (M001..M030) not proven by earlier flows. The same action runs on both apps
// on the same record; mails are captured (old: fake SMTP on :2525 behind a second old-app process on :3302 with
// ALLOW_PRIVATE_HOSTS and a self-signed CA; new: the Laravel mail log) and compared on subject, recipients,
// attachments and token recall of the body (>= 0.8 = same). Usage: node f10-mails.mjs [M001 M004 ...] (default all).
// Needs fake-smtp.mjs running and the old app on :3302 (see README, part F10). Sandbox only.
import fs from 'fs';
import { client } from '../lib/client.mjs';
import { oldAs, newAs } from '../lib/login.mjs';
import { all, one, close, exec } from '../lib/db.mjs';
import { seed, WORK } from '../lib/env.mjs';
import { mark, since, compareMails } from '../lib/mailcap.mjs';
import { record } from './record.mjs';

const OLD3302 = 'http://localhost:3302/app';
const tenantId = seed().envId;
const wait = (ms) => new Promise((resolve) => setTimeout(resolve, ms));
const SUMMARY = `${WORK}/f10-results.json`;
const results = fs.existsSync(SUMMARY) ? JSON.parse(fs.readFileSync(SUMMARY, 'utf8')) : {};

/** Old app client on the :3302 process (the one that has the fake SMTP configured). */
async function old3302(role = 'beheerder') {
  const http = client(OLD3302);
  const answer = await http.call('POST', '/api/auth/login', { username: `default-pariteit.${role}`, password: seed().password, tenant: 'default-pariteit' });
  if (answer.status !== 200) throw new Error(`old3302 login ${role} ${answer.status}`);
  return http;
}
/** Points the old app (:3302) at the fake SMTP server. */
async function configureOldMail(http) {
  await http.call('PUT', '/api/admin/mail', { config: { mode: 'smtp', host: 'localhost', port: 2525, secure: false, user: 'u', from: 'Aquatech Oud <oud@voorbeeld.test>', replyTo: '' }, password: 'x' });
}
/**
 * Records a row verdict from the compared mails.
 * @param {string} row Inventory id.
 * @param {string} what What was triggered.
 * @param {string} result same | different | present | not run.
 * @param {string} evidence Evidence text.
 */
function verdict(row, what, result, evidence) {
  results[row] = { what, result, evidence };
  fs.writeFileSync(SUMMARY, JSON.stringify(results, null, 1));
  record(`F10:${row}`, what, result, evidence);
}
/**
 * Compares captured mails pairwise (by subject-independent order) and scores them.
 * @param {{ old: object[], fresh: object[] }} mails Captured mails.
 * @returns {object[]} One comparison per pair.
 */
function pairs(mails) {
  return mails.old.map((oldMail, index) => (mails.fresh[index] ? compareMails(oldMail, mails.fresh[index]) : { subjectOld: oldMail.subject, missingNew: true }));
}
const brief = (comparison) => JSON.stringify(comparison);
/** Waits until at least `count` mails exist on each side (or a timeout). */
async function settle(from, count = 1, ms = 6000) {
  const until = Date.now() + ms;
  let mails;
  do { await wait(500); mails = since(from); } while (Date.now() < until && (mails.old.length < count || mails.fresh.length < count));
  return mails;
}
const sections = {};
export { sections, old3302, configureOldMail, verdict, pairs, brief, settle, tenantId, wait, results, one, all, oldAs, newAs, mark, since, client };

const wanted = process.argv.slice(2);
const oldHttp = await old3302();
await configureOldMail(oldHttp);
const newHttp = await newAs('beheerder');
const ctx = { oldHttp, newHttp };
const modules = fs.readdirSync(new URL('./f10', import.meta.url)).filter((file) => file.endsWith('.mjs')).sort();
for (const file of modules) {
  const section = await import(`./f10/${file}`);
  for (const [row, run] of Object.entries(section.rows)) {
    if (wanted.length && !wanted.includes(row)) continue;
    try { await run(ctx, { exec, verdict, pairs, brief, settle, tenantId, wait, one, all, oldAs, newAs, mark, since, old3302, client }); } catch (error) { verdict(row, 'run error', 'not run', String(error.stack || error).slice(0, 400)); }
  }
}
await close();
