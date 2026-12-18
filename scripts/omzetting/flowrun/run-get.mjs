// Probe every inventory row that has an old GET API route and a new GET route on both apps.
import fs from 'fs';
import { oldAs, newAs } from './lib/login.mjs';
import { client } from './lib/client.mjs';
import { fillOld, fillNew } from './lib/params.mjs';
import { compare } from './lib/compare.mjs';
import { WORK, OLD_BASE, NEW_BASE, SPA_ORIGIN } from './lib/env.mjs';
import { close } from './lib/db.mjs';
const rows = JSON.parse(fs.readFileSync(`${WORK}/map.json`));
const roleOf = (r) => (/^portaal/.test(r.oud_recht) || (r.old_route||[])[1]?.startsWith('/api/portal')) ? 'klant1' : /^orderpick/.test(r.oud_recht) ? 'picker' : /^openbaar/.test(r.oud_recht) ? 'anon' : 'beheerder';
const sessions = {};
async function sess(app, role) {
  const k = app + role;
  if (!sessions[k]) sessions[k] = role === 'anon' ? (app === 'old' ? client(OLD_BASE) : client(NEW_BASE, { origin: SPA_ORIGIN, referer: SPA_ORIGIN + '/' })) : await (app === 'old' ? oldAs(role) : newAs(role));
  return sessions[k];
}
const results = [];
for (const r of rows) {
  if (r.status === 'bewust weg') continue;
  const o = r.old_route; if (!o || o[0] !== 'GET' || !o[1].startsWith('/api')) continue;
  const n = r.new_routes.find((x) => x[0] === 'GET' && x[1].startsWith('/api'));
  if (!n) continue;
  const role = roleOf(r);
  const op = fillOld(o[1]), np = fillNew(n[1]);
  const base = { id: r.id, role, oldPath: o[1], newPath: n[1] };
  if (!op || !np) { results.push({ ...base, result: 'not run', note: 'no test record for parameter' }); continue; }
  try {
    const so = await sess('old', role), sn = await sess('new', role);
    const [ro, rn] = [await so.call('GET', op), await sn.call('GET', np)];
    results.push({ ...base, ...compare(ro, rn) });
  } catch (e) { results.push({ ...base, result: 'error', note: String(e.message).slice(0, 200) }); }
}
fs.writeFileSync(`${WORK}/res-get.json`, JSON.stringify(results, null, 1));
const c = {}; for (const x of results) c[x.result] = (c[x.result] || 0) + 1; console.log(results.length, c);
await close();
