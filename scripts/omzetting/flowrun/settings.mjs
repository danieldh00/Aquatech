// Settings round-trip on the sandbox (parity run part 3). Per settings screen of the new app: GET, save the same
// values back with PUT, GET again (must be unchanged), and check that the old app's value came over in the takeover
// (value recall of the old setting in the new answer). Secrets are only checked for "set", never printed.
// Usage: node scripts/omzetting/flowrun/settings.mjs   Output: $FLOWRUN_WORK/settings.json
import fs from 'fs';
import { oldAs, newAs } from './lib/login.mjs';
import { valueSet } from './lib/compare.mjs';
import { WORK } from './lib/env.mjs';
import { close } from './lib/db.mjs';

/** [inventory ids, new GET path, old settings key(s) or old GET path, new PUT path when it differs (null = read only)]. */
const SCREENS = [
  [['I007'], '/api/webshop/shipping', ['shopShipping']],
  [['I011'], '/api/webshop/seo', ['shopSeo']],
  [['I012', 'I013'], '/api/admin/captcha', ['captcha']],
  [['I014', 'I015'], '/api/admin/dpd', '/api/admin/dpd'],
  [['I039', 'I040', 'I041', 'I042', 'I038'], '/api/admin/backups/drive', '/api/admin/backups/drive'],
  [['I043'], '/api/admin/backups', '/api/admin/restore-test-drive', '/api/admin/backups/check'],
  [['I044'], '/api/admin/monitoring', '/api/admin/monitoring', '/api/admin/monitoring/config'],
  [['I046', 'I056'], '/api/invoices/settings', ['invoicing', 'quoteProfile']],
  [['I047'], '/api/quotes/templates', ['quoteTemplates'], null],
  [['I048', 'I050'], '/api/admin/mail', '/api/admin/mail', null],
  [['I057'], '/api/admin/season-reminders', ['seasonReminders']],
  [['I058'], '/api/invoices/reminders/settings', ['paymentReminders']],
  [['I059'], '/api/admin/quote-follow-up', ['quoteFollowUp']],
  [['I060'], '/api/articles/label-templates', '/api/stock/label-templates'],
  [['I061'], '/api/admin/mail-layout', ['mailLayout']],
  [['I062'], '/api/admin/document-layout', '/api/admin/document-layout'],
  [['I063'], '/api/webshop/category-discounts', '/api/admin/category-discounts'],
  [['I064'], '/api/webshop/delivery-rules', '/api/admin/delivery-rules'],
  [['I065'], '/api/admin/dashboard-kpis', ['dashboardKpis']],
  [['I069'], '/api/articles/price-settings', '/api/stock/price-factors'],
  [['I070'], '/api/stock/freight/settings', ['freightSettings']],
  [['I071'], '/api/admin/theme', '/api/admin/theme'],
  [['I073', 'I074', 'I075', 'I076'], '/api/visma', '/api/visma', '/api/visma/settings'],
  [['I017', 'I018', 'I019', 'I020', 'I021', 'I022', 'I023', 'I024', 'I025', 'I026', 'I027', 'I030', 'I034', 'I035', 'I036', 'I037', 'I051', 'I016', 'I008'], '/api/admin/settings', ['anthropicApiKey', 'aiEnabled', 'aiDailyLimit', 'aiHourlyPerIp', 'planCorpus', 'aiModel', 'aiEurCentsPerUsd', 'relatedAiModel', 'descriptionAiModel', 'descriptionBulkDailyItems', 'relatedAiDailyItems', 'debugMode', 'ipRetentionDays', 'auditRetentionDays', 'logRetentionDays', 'logErrorRetentionDays', 'appPublicUrl', 'mollieApiKey', 'shopPayment']],
];

/**
 * The settings object inside an answer (envelope `data` or `settings`, or the answer itself).
 * @param {any} json Answer.
 * @returns {any} The settings.
 */
function body(json) {
  if (json && typeof json === 'object' && !Array.isArray(json)) return json.data ?? json.settings ?? json;
  return json;
}

/**
 * Bodies to try for saving what a GET returned, in order: the answer as is, the single wrapped object, and for the
 * general settings screen the plain values ({ key: { value } } -> { key: value }; secrets left out).
 * @param {any} json GET answer.
 * @returns {object[]} Candidate PUT bodies.
 */
function putBodies(json) {
  const out = [json];
  const keys = json && typeof json === 'object' ? Object.keys(json) : [];
  for (const key of keys) if (json[key] && typeof json[key] === 'object' && !Array.isArray(json[key])) out.push(json[key]);
  const inner = json?.data;
  if (inner && typeof inner === 'object' && Object.values(inner).every((entry) => entry && typeof entry === 'object' && 'type' in entry)) {
    out.push(Object.fromEntries(Object.entries(inner).filter(([, entry]) => entry.type !== 'secret' && 'value' in entry).map(([key, entry]) => [key, entry.value])));
  }
  return out;
}

/**
 * Plain values of old settings (the old GET /api/admin/settings gives { key: { value, set, source } }).
 * @param {object} all Old settings answer.
 * @param {string[]} keys Keys.
 * @returns {object} key -> value (secrets as "set").
 */
function oldValues(all, keys) {
  const out = {};
  for (const key of keys) {
    const entry = all?.[key];
    if (!entry) continue;
    out[key] = 'value' in entry ? entry.value : { set: entry.set };
  }
  return out;
}

const oldAdmin = await oldAs('beheerder');
const newAdmin = await newAs('beheerder');
const oldAll = (await oldAdmin.call('GET', '/api/admin/settings')).json?.settings || {};
const results = [];
for (const [ids, path, oldSource, putPath = path] of SCREENS) {
  const first = await newAdmin.call('GET', path);
  const entry = { ids, path, get: first.status };
  if (first.status === 200) {
    let saved = { status: 0, json: null, buf: Buffer.from('read only') };
    for (const candidate of putPath ? putBodies(first.json) : []) {
      saved = await newAdmin.call('PUT', putPath, candidate);
      if (saved.status !== 422) break;
    }
    entry.put = putPath ? saved.status : 'read only';
    if (putPath && saved.status >= 300) entry.putMessage = (saved.json?.message || saved.buf.toString()).slice(0, 200) + ' ' + JSON.stringify(saved.json?.errors || {}).slice(0, 300);
    const second = await newAdmin.call('GET', path);
    // Saving a default stores it explicitly, so the "set" flag may flip: compare without it.
    const withoutSetFlags = (json) => JSON.stringify(body(json), (key, value) => (key === 'set' ? undefined : value));
    entry.unchanged = withoutSetFlags(first.json) === withoutSetFlags(second.json);
    const oldData = Array.isArray(oldSource) ? oldValues(oldAll, oldSource) : body((await oldAdmin.call('GET', oldSource)).json);
    const oldSet = valueSet(oldData, false);
    const newSet = valueSet(body(first.json), true);
    entry.oldValues = oldSet.size;
    entry.recall = oldSet.size ? [...oldSet].filter((value) => newSet.has(value)).length / oldSet.size : 1;
    entry.missing = [...oldSet].filter((value) => !newSet.has(value)).slice(0, 8);
  }
  entry.result = entry.get === 200 && (entry.put === 'read only' || entry.put < 300) && entry.unchanged && entry.recall >= 0.8 ? 'same' : 'review';
  results.push(entry);
  console.log(`${ids.join(',')} ${path} get ${entry.get} put ${entry.put} unchanged ${entry.unchanged} recall ${entry.recall?.toFixed(2)} ${entry.result} ${entry.putMessage || ''} ${entry.missing?.join(' | ') || ''}`);
}
fs.writeFileSync(`${WORK}/settings.json`, JSON.stringify(results, null, 1));
await close();
