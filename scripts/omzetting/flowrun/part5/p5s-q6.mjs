import { oldAs, newAs } from '../lib/login.mjs';
import { all, one, close } from '../lib/db.mjs';
import { verdict, brief, call, cls } from './p5s-lib.mjs';
const o = await oldAs('beheerder'), n = await newAs('beheerder');
const oI = await oldAs('installateur'), nI = await newAs('installateur');
const mk = (t, dep) => ({
  old: { status: 'concept', data: { title: t, customer: { name: 'P5 Klant', email: 'p5@voorbeeld.test' }, lines: [{ section: 'materiaal', description: 'Pijp', qty: 2, unit: 'm', price: 10, vat: 21 }], ...(dep ? { deposit: { on: true, type: 'pct', pct: 30 } } : {}) } },
  neu: { title: t, customer: { name: 'P5 Klant', email: 'p5@voorbeeld.test' }, lines: [{ section: 'materiaal', description: 'Pijp', quantity: '2', unit: 'm', unit_price_cents: 1000, vat_rate: 21 }], ...(dep ? { deposit: { on: true, type: 'pct', bp: 3000 } } : {}) },
});
async function pair(t, dep) { const m = mk(t, dep); return { m, oid: (await call(o, 'POST', '/api/quotes', m.old)).json.id, nid: (await call(n, 'POST', '/api/quotes', m.neu)).json.id }; }
// deposit-invoice before acceptance, no deposit, after accept
const a = await pair('P5 dep', true), b = await pair('P5 nodep', false);
const d0 = [await call(o, 'POST', `/api/quotes/${a.oid}/deposit-invoice`, {}), await call(n, 'POST', `/api/quotes/${a.nid}/deposit-invoice`, {})];
await call(o, 'PUT', `/api/quotes/${a.oid}`, { status: 'akkoord' }); await call(n, 'POST', `/api/quotes/${a.nid}/status`, { status: 'akkoord' });
const d1 = [await call(o, 'POST', `/api/quotes/${a.oid}/deposit-invoice`, {}), await call(n, 'POST', `/api/quotes/${a.nid}/deposit-invoice`, {})];
await call(o, 'PUT', `/api/quotes/${b.oid}`, { status: 'akkoord' }); await call(n, 'POST', `/api/quotes/${b.nid}/status`, { status: 'akkoord' });
const d2 = [await call(o, 'POST', `/api/quotes/${b.oid}/deposit-invoice`, {}), await call(n, 'POST', `/api/quotes/${b.nid}/deposit-invoice`, {})];
const oinv = await one("select count(*)||'/'||coalesce(sum(total),0) from aquatech.invoices where (data->'deposit'->>'quoteId')=$1", [a.oid]), ninv = await one("select count(*)||'/'||coalesce(sum(total_cents),0) from hub.invoices where quote_id=$1", [a.nid]);
console.log('dep', d0.map(brief), d1.map(brief), d2.map(brief), oinv, ninv);
verdict('O344', d0.map((r) => r.status).join() && cls(d0[0].status) === cls(d0[1].status) && cls(d1[0].status) === cls(d1[1].status) && cls(d2[0].status) === cls(d2[1].status) && oinv.split('/')[1] * 100 == ninv.split('/')[1] ? 'same' : 'different', `deposit-invoice before akkoord ${d0[0].status}/${d0[1].status}; after (auto exists) ${d1[0].status}/${d1[1].status}; no deposit ${d2[0].status}/${d2[1].status}; auto invoice ${oinv} vs ${ninv} cents`);
// convert
const c0 = [await call(o, 'POST', `/api/quotes/${b.oid}/convert`, {}), await call(n, 'POST', `/api/quotes/${b.nid}/order`, {})];
const cx = await pair('P5 conv concept', false);
const c1 = [await call(o, 'POST', `/api/quotes/${cx.oid}/convert`, {}), await call(n, 'POST', `/api/quotes/${cx.nid}/order`, {})];
const c2 = [await call(oI, 'POST', `/api/quotes/${b.oid}/convert`, {}), await call(nI, 'POST', `/api/quotes/${b.nid}/order`, {})];
console.log('convert', c0.map(brief), c1.map(brief), c2.map((r) => r.status));
const oo = await one("select o.status||'|'||o.total from aquatech.web_orders o where o.id::text=(select order_id::text from aquatech.quotes where id=$1)", [b.oid]).catch(() => null);
const no = await one("select status||'|'||total_incl_cents from hub.web_orders where quote_id=$1", [b.nid]);
console.log('order rows', oo, no);
// send mail (no mail server)
const s = [await call(o, 'POST', `/api/quotes/${cx.oid}/send`, { to: 'x@voorbeeld.test', subject: 's', message: 'm', url: 'http://localhost:3300/app/openbaar/offerte.html' }), await call(n, 'POST', `/api/quotes/${cx.nid}/send`, { to: 'x@voorbeeld.test', subject: 's', message: 'm' })];
const s2 = [await call(o, 'POST', `/api/quotes/${cx.oid}/send`, { to: 'bad' }), await call(n, 'POST', `/api/quotes/${cx.nid}/send`, { to: 'bad' })];
console.log('send', s.map(brief), s2.map(brief));
// share + unshare
const sh = await call(o, 'DELETE', `/api/quotes/${cx.oid}/share`), nsh = await call(n, 'DELETE', `/api/quotes/${cx.nid}/share`);
console.log('unshare', brief(sh), brief(nsh));
await close();
