// Write-route probe (parity run part 4): every unprobed write route pair gets a harmless call on both apps as admin and as customer.
// Path ids are random uuids (nothing exists, so nothing is changed) and the body is empty. Proves: route answers (no 5xx), same auth gate
// (allow/deny per role), same refusal class for the invalid call. Routes whose name suggests a side effect without an id are skipped.
// Output: $FLOWRUN_WORK/write-probe.json. Usage: node write-probe.mjs [role ...]
import fs from 'fs';
import crypto from 'crypto';
import { oldAs, newAs } from './lib/login.mjs';
import { WORK } from './lib/env.mjs';
import { close } from './lib/db.mjs';

const ROLES = process.argv.slice(2).length ? process.argv.slice(2) : ['beheerder', 'klant1'];
const SIDE_EFFECT = /logout|run-now|\/run$|send-all|purge|wipe|restore|testdata|\/import|sync|refresh|recalc|reprice|backup|lock-all|expire|release/i;
const rows = JSON.parse(fs.readFileSync(`${WORK}/map.json`));
const verdicts = JSON.parse(fs.readFileSync(process.argv[2 + ROLES.length] || '/mnt/project-files/pariteit-flowrun/scripts/deel3/verdicts-part3.json'));
const earlier = JSON.parse(fs.readFileSync('/mnt/project-files/pariteit-flowrun/scripts/deel3/functions-part2.json'));
const status = Object.fromEntries(earlier.map((row) => [row.Id, row.Result]));
const pairs = [];
for (const row of rows) {
  if (row.categorie !== 'API route' || !row.old_route || row.old_route[0] === 'GET' || row.status === 'bewust weg') continue;
  if (!String(status[row.id]).startsWith('not probed') || verdicts[row.id]) continue;
  const [method, oldPath] = row.old_route;
  if (!oldPath.startsWith('/api')) continue;
  const newRoute = row.new_routes.find((route) => route[0] === method) || row.new_routes[0];
  if (!newRoute) { pairs.push({ id: row.id, method, oldPath, none: true }); continue; }
  if (SIDE_EFFECT.test(oldPath) && !/:id|:[a-z]/i.test(oldPath)) { pairs.push({ id: row.id, method, oldPath, skipped: 'side effect without id' }); continue; }
  pairs.push({ id: row.id, method, oldPath, newMethod: newRoute[0], newPath: newRoute[1] });
}
const fill = (path, style) => path.replace(/:[A-Za-z]+/g, () => crypto.randomUUID()).replace(/\{[^}]+\}/g, () => crypto.randomUUID());
const klass = (code) => (code >= 200 && code < 300 ? 'allow' : code === 401 || code === 403 ? 'deny' : code >= 500 ? `error:${code}` : 'refuse');
const sleep = (ms) => new Promise((resolve) => setTimeout(resolve, ms));
const out = fs.existsSync(`${WORK}/write-probe.json`) ? JSON.parse(fs.readFileSync(`${WORK}/write-probe.json`)) : [];
const done = new Set(out.map((entry) => entry.id));
const clients = {};
for (const role of ROLES) clients[role] = { old: await oldAs(role), new: await newAs(role) };
for (const pair of pairs) {
  if (done.has(pair.id)) continue;
  if (pair.none || pair.skipped) { out.push(pair); continue; }
  const entry = { ...pair, roles: {} };
  for (const role of ROLES) {
    const oldBody = pair.method === 'DELETE' || pair.method === 'GET' ? undefined : {};
    const body = pair.newMethod === 'DELETE' || pair.newMethod === 'GET' ? undefined : {};
    const oldResponse = await clients[role].old.call(pair.method, fill(pair.oldPath), oldBody);
    await sleep(1100);
    let newResponse = await clients[role].new.call(pair.newMethod, fill(pair.newPath), body);
    if (newResponse.status === 429) { await sleep(61000); newResponse = await clients[role].new.call(pair.newMethod, fill(pair.newPath), body); }
    await sleep(300);
    entry.roles[role] = { old: oldResponse.status, new: newResponse.status, oldClass: klass(oldResponse.status), newClass: klass(newResponse.status), newBody: newResponse.status >= 500 ? newResponse.buf.toString().slice(0, 200) : undefined };
  }
  out.push(entry);
  fs.writeFileSync(`${WORK}/write-probe.json`, JSON.stringify(out, null, 1));
}
await close();
console.log(out.length, 'pairs');
