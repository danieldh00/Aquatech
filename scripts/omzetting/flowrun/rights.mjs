// Rights matrix on the sandbox (parity run part 3): every GET pair of map.json as each non-admin role, on both apps.
// Compares allowed (2xx) against refused (401/403, or 404 that hides a record) per role; the admin view is run-get.mjs.
// Usage: node scripts/omzetting/flowrun/rights.mjs [role ...]   (default: installateur planner picker klant1)
// Output: $FLOWRUN_WORK/rights.json with one entry per row + role, and a count of same/different on stdout.
import fs from 'fs';
import { oldAs, newAs } from './lib/login.mjs';
import { fillOld, fillNew } from './lib/params.mjs';
import { WORK } from './lib/env.mjs';
import { close } from './lib/db.mjs';

const PACE_MS = Number(process.env.FLOWRUN_RIGHTS_PACE_MS || 1100);
const ROLES = process.argv.slice(2).length ? process.argv.slice(2) : ['installateur', 'planner', 'picker', 'klant1'];
const rows = JSON.parse(fs.readFileSync(`${WORK}/map.json`));

/**
 * Access class of a response.
 * @param {number} status HTTP status.
 * @returns {string} allow | deny | other:<status>.
 */
function access(status) {
  if (status >= 200 && status < 300) return 'allow';
  if (status === 401 || status === 403 || status === 404) return 'deny';
  return `other:${status}`;
}

const pairs = [];
for (const row of rows) {
  if (row.status === 'bewust weg' || !row.old_route || row.old_route[0] !== 'GET' || !row.old_route[1].startsWith('/api')) continue;
  const newRoute = row.new_routes.find((route) => route[0] === 'GET' && route[1].startsWith('/api'));
  if (!newRoute) continue;
  const oldPath = fillOld(row.old_route[1]);
  const newPath = fillNew(newRoute[1]);
  if (oldPath && newPath) pairs.push({ id: row.id, right: row.oud_recht, oldPath, newPath });
}

const results = [];
for (const role of ROLES) {
  const oldClient = await oldAs(role);
  const newClient = await newAs(role);
  for (const pair of pairs) {
    // The new API allows 60 requests per minute per user: pace, and retry once after a 429.
    await new Promise((resolve) => setTimeout(resolve, PACE_MS));
    const oldResponse = await oldClient.call('GET', pair.oldPath);
    let newResponse = await newClient.call('GET', pair.newPath);
    if (newResponse.status === 429) {
      await new Promise((resolve) => setTimeout(resolve, 61000));
      newResponse = await newClient.call('GET', pair.newPath);
    }
    const oldAccess = access(oldResponse.status);
    const newAccess = access(newResponse.status);
    results.push({ ...pair, role, old: oldResponse.status, new: newResponse.status, result: oldAccess === newAccess ? 'same' : `${oldAccess}->${newAccess}` });
  }
  process.stderr.write(`${role} done\n`);
}
fs.writeFileSync(`${WORK}/rights.json`, JSON.stringify(results, null, 1));
const counts = {};
for (const result of results) counts[result.result] = (counts[result.result] || 0) + 1;
console.log(pairs.length, 'pairs', counts);
await close();
