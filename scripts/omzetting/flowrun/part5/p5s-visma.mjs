import { oldAs, newAs } from '../lib/login.mjs';
import { close } from '../lib/db.mjs';
import { verdict, brief, call, cls } from './p5s-lib.mjs';
const o = await oldAs('beheerder'), n = await newAs('beheerder'), oK = await oldAs('klant1'), nK = await newAs('klant1');
const rows = [
  ['O507', 'PUT', '/api/visma/app', { clientId: 'p5-client', clientSecret: 'p5-secret' }, { client_id: 'p5-client', client_secret: 'p5-secret' }, { clientId: 5 }, { client_id: 5 }],
  ['O510', 'PUT', '/api/visma/controls', { paused: true, parts: { invoices: true, credits: true, customers: false } }, { paused: true, parts: { invoices: true, credits: true, customers: false } }, { paused: 'x' }, { paused: 'x' }],
  ['O515', 'PUT', '/api/visma/settings', { autoSync: false }, { auto_sync: false }, { autoSync: 'x' }, { auto_sync: 'x' }],
  ['O509', 'POST', '/api/visma/connect', {}, {}, null, null],
  ['O511', 'POST', '/api/visma/disconnect', {}, {}, null, null],
  ['O516', 'POST', '/api/visma/sync', {}, {}, null, null],
];
for (const [id, m, p, ob, nb, obad, nbad] of rows) {
  const a = [await call(o, m, p, ob), await call(n, m, p, nb)];
  const b = obad ? [await call(o, m, p, obad), await call(n, m, p, nbad)] : [{ status: '-' }, { status: '-' }];
  const k = [await call(oK, m, p, ob), await call(nK, m, p, nb)];
  console.log(id, p, a.map(brief).map((x) => x.slice(0, 170)), 'bad', b.map((x) => x.status), 'klant', k.map((x) => x.status));
  verdict(id, cls(a[0].status) === cls(a[1].status) && cls(k[0].status) === cls(k[1].status) ? 'present' : 'different', `${m} ${p}: valid-ish ${a[0].status}/${a[1].status}; invalid ${b[0].status}/${b[1].status}; klant ${k[0].status}/${k[1].status} (Visma sandbox unavailable: only class-level proof)`);
}
await close();
