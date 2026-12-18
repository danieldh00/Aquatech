// Part 5: settings WITH EFFECT. Part A: scalar settings of Beheer > Instellingen (change to another valid value on both apps, read back,
// bad input refused, secrets hidden). Further parts are appended below (behaviour checks). Sandbox only.
import { both, verdict, save, short } from './p5.mjs';
const { o, n } = await both();

const scalar = [
  // [row, key, newValue, badValue]
  ['I030', 'debugMode', true, 'ja'],
  ['I035', 'auditRetentionDays', 400, 5],
  ['I036', 'logRetentionDays', 20, 500],
  ['I037', 'logErrorRetentionDays', 45, 999],
  ['I034', 'ipRetentionDays', 60, 0],
  ['I018', 'aiEnabled', false, 'nee'],
  ['I022', 'aiModel', 'claude-sonnet-5-5', 'gpt-4'],
  ['I019', 'aiDailyLimit', 12, 9999],
  ['I020', 'aiHourlyPerIp', 7, 0],
  ['I023', 'aiEurCentsPerUsd', 90, 10],
  ['I024', 'relatedAiModel', 'claude-haiku-5-5', 'x'],
  ['I025', 'descriptionAiModel', 'claude-opus-5-5', 'x'],
  ['I026', 'descriptionBulkDailyItems', 500, 5],
  ['I027', 'relatedAiDailyItems', 300, 5],
  ['I021', 'planCorpus', true, 'ja'],
];
const oldBefore = (await o('GET', '/api/admin/settings')).json.settings;
const newBefore = (await n('GET', '/api/admin/settings')).json.data;
const oldVal = (k) => oldBefore[k]?.value;
const newVal = (k) => newBefore[k]?.value;
const patch = Object.fromEntries(scalar.map(([, k, v]) => [k, v]));
const ro = await o('PUT', '/api/admin/settings', patch);
const rn = await n('PUT', '/api/admin/settings', patch);
console.log('PUT all', ro.status, rn.status, short(ro.json?.message), short(rn.json));
const oldAfter = (await o('GET', '/api/admin/settings')).json.settings;
const newAfter = (await n('GET', '/api/admin/settings')).json.data;
for (const [row, key, value, bad] of scalar) {
  const oRead = oldAfter[key]?.value, nRead = newAfter[key]?.value;
  const okRead = JSON.stringify(oRead) === JSON.stringify(value) && JSON.stringify(nRead) === JSON.stringify(value);
  const bo = await o('PUT', '/api/admin/settings', { [key]: bad });
  const bn = await n('PUT', '/api/admin/settings', { [key]: bad });
  const refused = bo.status >= 400 && bo.status < 500 && bn.status >= 400 && bn.status < 500;
  console.log(row, key, 'old', short(oRead), 'new', short(nRead), 'bad', bo.status, bn.status);
  verdict(row, okRead && refused ? 'same' : 'open', `${key}: set ${short(value)} -> read old ${short(oRead)} new ${short(nRead)}; bad ${short(bad)} old ${bo.status} new ${bn.status}`);
}
// Secrets: set, never returned
for (const [row, key, val] of [['I017', 'anthropicApiKey', 'sk-ant-api03-' + 'x'.repeat(40)], ['I016', 'mollieApiKey', 'live_' + 'a'.repeat(32)]]) {
  const so = await o('PUT', '/api/admin/settings', { [key]: val });
  const sn = await n('PUT', '/api/admin/settings', { [key]: val });
  const go = JSON.stringify((await o('GET', '/api/admin/settings')).json), gn = JSON.stringify((await n('GET', '/api/admin/settings')).json);
  const leakO = go.includes(val), leakN = gn.includes(val);
  const bo = await o('PUT', '/api/admin/settings', { [key]: 'kort' }), bn = await n('PUT', '/api/admin/settings', { [key]: 'kort' });
  console.log(row, key, 'put', so.status, sn.status, 'leak', leakO, leakN, 'bad', bo.status, bn.status, 'oldEntry', short((await o('GET', '/api/admin/settings')).json.settings[key]), 'newEntry', short((await n('GET', '/api/admin/settings')).json.data[key]));
  verdict(row, !leakO && !leakN && bo.status >= 400 && bn.status >= 400 && so.status < 300 && sn.status < 300 ? 'same' : 'open', `${key}: set old ${so.status} new ${sn.status}; value never returned; too short refused old ${bo.status} new ${bn.status}`);
}
// appPublicUrl
const urlO = await o('PUT', '/api/admin/settings', { appPublicUrl: { url: 'https://hub.voorbeeld.test' } });
const urlN = await n('PUT', '/api/admin/settings', { appPublicUrl: 'https://hub.voorbeeld.test' });
console.log('appPublicUrl', urlO.status, short(urlO.json), urlN.status, short(urlN.json));
save('settings.json');
process.exit(0);
