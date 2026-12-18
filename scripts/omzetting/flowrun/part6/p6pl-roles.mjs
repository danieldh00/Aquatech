// Part 6: allowed/denied matrix per role on both apps for planner, profile, audit and security reads/writes.
import fs from 'fs';
import { oldAs, newAs } from '../lib/login.mjs';
import { call, cls, snip, OUT } from './p6pl-lib.mjs';
const ROLES = ['beheerder', 'installateur', 'planner', 'picker', 'klant1'];
// [label, old method+path, new method+path, body]
const PAIRS = [
  ['plans own', 'GET /api/plans', 'GET /api/plans'],
  ['plans all', 'GET /api/plans?all=1', 'GET /api/plans?all=1'],
  ['plans admin list', 'GET /api/admin/plans', 'GET /api/plans?all=1&deleted=1'],
  ['plan-requests', 'GET /api/admin/plans', 'GET /api/admin/plan-requests'],
  ['catalog', 'GET /api/catalog', 'GET /api/catalog'],
  ['sprinkler lib read', 'GET /api/sprinkler-library', 'GET /api/sprinkler-library'],
  ['sprinkler lib write', 'PUT /api/sprinkler-library', 'PUT /api/sprinkler-library', { parts: [] }],
  ['sprinkler lib reset', 'DELETE /api/sprinkler-library', 'DELETE /api/sprinkler-library'],
  ['plan status', 'GET /api/plan/status', 'GET /api/plan/status'],
  ['plan learned', 'GET /api/plan/learned', 'GET /api/plan/learned'],
  ['plan learn', 'POST /api/plan/learn', 'POST /api/plan/learn', { cells: [] }],
  ['plan corpus', 'POST /api/plan/corpus', 'POST /api/plan/corpus', {}],
  ['plan analyze', 'POST /api/plan/analyze', 'POST /api/plan/analyze', {}],
  ['plan create', 'POST /api/plans', 'POST /api/plans', { data: { title: 'p6pl rol', areas: [], elements: [], sprinklers: [], zones: [] } }],
  ['audit', 'GET /api/admin/audit', 'GET /api/admin/audit'],
  ['profile read', 'GET /api/account/profile', 'GET /api/account/profile'],
  ['me', 'GET /api/me', 'GET /api/me'],
  ['quote-profile', 'GET /api/quote-profile', 'GET /api/quotes/settings'],
  ['quote from plan', 'POST /api/quotes/from-plan', 'POST /api/quotes/from-plan', {}],
  ['connections', 'GET /api/account/connections', 'GET /api/ai-connector/connections'],
  ['users list', 'GET /api/admin/users', 'GET /api/team/users'],
  ['roles list', 'GET /api/admin/roles', 'GET /api/team/roles'],
  ['modules', 'GET /api/admin/modules', 'GET /api/settings/modules'],
  ['end-others', 'POST /api/account/logout-others', 'POST /api/account/sessions/end-others'],
];
const rows = [];
for (const role of ROLES) {
  const o = await oldAs(role), n = await newAs(role);
  for (const [label, op, np, body] of PAIRS) {
    const [om, ou] = op.split(' '), [nm, nu] = np.split(' ');
    const a = await call(o, om, ou, body), b = await call(n, nm, nu, body);
    rows.push({ role, label, old: a.status, new: b.status, same: cls(a.status) === cls(b.status), oldBody: snip(a, 70), newBody: snip(b, 70) });
    process.stderr.write(`${role} ${label} ${a.status}/${b.status}\n`);
  }
}
fs.writeFileSync(`${OUT}/roles.json`, JSON.stringify(rows, null, 1));
for (const r of rows.filter((x) => !x.same)) console.log('DIFF', r.role, r.label, r.old, r.new, '|', r.oldBody, '|', r.newBody);
console.log('total', rows.length, 'diff', rows.filter((x) => !x.same).length);
