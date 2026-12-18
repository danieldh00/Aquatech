import { oldAs, newAs } from '../lib/login.mjs';
import { all, one, close } from '../lib/db.mjs';
import { verdict, brief, call, cls } from './p5s-lib.mjs';
import { pngBytes } from './p5s-png.mjs';
const o = await oldAs('beheerder'), n = await newAs('beheerder'), oK = await oldAs('klant1'), nK = await newAs('klant1'), oK2 = await oldAs('klant2').catch(() => null), nK2 = await newAs('klant2').catch(() => null);
const kid = await one("select id::text from aquatech.users where username='default-pariteit.klant1'");
const sig = 'data:image/png;base64,' + pngBytes().toString('base64');
console.log('klant id', kid, await one("select id::text from hub.customers where id=$1", [kid]));
const mk = (t) => ({ old: { status: 'concept', customerId: kid, data: { title: t, customer: { name: 'Klant' }, lines: [{ section: 'arbeid', description: 'Uur', qty: 1, unit: 'uur', price: 50, vat: 21 }, { section: 'overig', id: 'optx', description: 'Optie', qty: 1, price: 40, vat: 21, optional: true }] } },
  neu: { title: t, customer_id: kid, customer: { name: 'Klant' }, lines: [{ section: 'arbeid', description: 'Uur', quantity: '1', unit: 'uur', unit_price_cents: 5000, vat_rate: 21 }, { key: 'optx', section: 'overig', description: 'Optie', quantity: '1', unit_price_cents: 4000, vat_rate: 21, optional: true }] } });
async function one_(kind) {
  const m = mk('P5 portal ' + kind);
  const oc = await call(o, 'POST', '/api/quotes', m.old), nc = await call(n, 'POST', '/api/quotes', m.neu);
  const oid = oc.json.id, nid = nc.json.id;
  // concept: customer must not see it
  const g0 = [await call(oK, 'GET', `/api/quotes/${oid}`), await call(nK, 'GET', `/api/portal/quotes/${nid}`)];
  await call(o, 'PUT', `/api/quotes/${oid}`, { status: 'verzonden' }); await call(n, 'POST', `/api/quotes/${nid}/status`, { status: 'verzonden' });
  const g1 = [await call(oK, 'GET', `/api/quotes/${oid}`), await call(nK, 'GET', `/api/portal/quotes/${nid}`)];
  const ver = [g1[0].json?.version, g1[1].json?.version ?? g1[1].json?.quote?.version];
  const body = kind === 'akkoord' ? { answer: 'akkoord', name: 'Klant Een', terms: true, signature: sig } : { answer: 'afgewezen', reason: 'Te duur' };
  const inv = [await call(oK, 'POST', `/api/quotes/${oid}/respond`, { answer: 'akkoord' }), await call(nK, 'POST', `/api/portal/quotes/${nid}/respond`, { answer: 'akkoord' })];
  const r = [await call(oK, 'POST', `/api/quotes/${oid}/respond`, { ...body, ...(kind === 'akkoord' ? { version: ver[0], options: ['optx'] } : {}) }), await call(nK, 'POST', `/api/portal/quotes/${nid}/respond`, { ...body, ...(kind === 'akkoord' ? { version: ver[1], options: ['optx'] } : {}) })];
  const r2 = [await call(oK, 'POST', `/api/quotes/${oid}/respond`, body), await call(nK, 'POST', `/api/portal/quotes/${nid}/respond`, body)];
  const other = kind === 'akkoord' && oK2 ? [await call(oK2, 'GET', `/api/quotes/${oid}`), await call(nK2, 'GET', `/api/portal/quotes/${nid}`)] : [{ status: '-' }, { status: '-' }];
  const st = [await one("select status||'|'||total_incl from aquatech.quotes where id=$1", [oid]), await one("select status||'|'||total_cents from hub.quotes where id=$1", [nid])];
  console.log(kind, 'concept view', g0.map((x) => x.status), 'sent view', g1.map((x) => x.status), 'invalid', inv.map((x) => x.status), 'respond', r.map((x) => brief(x).slice(0, 110)), 'again', r2.map((x) => x.status), 'other klant', other.map((x) => x.status), st);
  return { g0, g1, inv, r, r2, st, other };
}
const a = await one_('akkoord'), b = await one_('afgewezen');
const ok = (x) => x.g0[0].status === 404 && x.g0[1].status === 404 && x.g1[0].status === 200 && x.g1[1].status === 200 && x.r[0].status === 200 && x.r[1].status === 200 && x.r2[0].status === x.r2[1].status && cls(x.inv[0].status) === cls(x.inv[1].status);
verdict('O345', ok(a) && ok(b) && a.st[0].split('|')[0] === a.st[1].split('|')[0] && Math.round(a.st[0].split('|')[1] * 100) == a.st[1].split('|')[1] ? 'same' : 'different', `klant portal respond: concept hidden 404/404; akkoord ${a.r[0].status}/${a.r[1].status} state ${a.st}; afgewezen ${b.r[0].status}/${b.r[1].status}; invalid ${a.inv[0].status}/${a.inv[1].status}; again ${a.r2[0].status}/${a.r2[1].status}; other klant ${a.other[0].status}/${a.other[1].status}`);
await close();
