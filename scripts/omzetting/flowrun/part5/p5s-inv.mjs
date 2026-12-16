import { oldAs, newAs } from '../lib/login.mjs';
import { all, one, close } from '../lib/db.mjs';
import { verdict, brief, call, cls } from './p5s-lib.mjs';
const o = await oldAs('beheerder'), n = await newAs('beheerder'), oI = await oldAs('installateur'), nI = await newAs('installateur'), oK = await oldAs('klant1'), nK = await newAs('klant1');
const od = { customer: { name: 'P5 Debiteur', email: 'deb@voorbeeld.test' }, reference: 'REF-P5', intro: 'Intro', notes: 'Notitie', discountType: 'pct', discountPct: 10, discountNote: 'Actie', paymentDays: 14, lines: [{ code: 'X1', description: 'Pijp', qty: 2.5, unit: 'm', price: 10.5, vat: 21, group: 'producten' }, { description: 'Werk', qty: 3, unit: 'uur', price: 55, vat: 21, group: 'arbeid' }, { description: 'Laag btw', qty: 1, price: 100, vat: 9, group: 'overig' }] };
const nd = { customer: { name: 'P5 Debiteur', email: 'deb@voorbeeld.test' }, reference: 'REF-P5', intro: 'Intro', notes: 'Notitie', discount_type: 'pct', discount_bp: 1000, discount_note: 'Actie', payment_days: 14, lines: [{ code: 'X1', description: 'Pijp', quantity: '2.5', unit: 'm', unit_price_cents: 1050, vat_rate: 21, revenue_group: 'producten' }, { description: 'Werk', quantity: '3', unit: 'uur', unit_price_cents: 5500, vat_rate: 21, revenue_group: 'arbeid' }, { description: 'Laag btw', quantity: '1', unit_price_cents: 10000, vat_rate: 9, revenue_group: 'overig' }] };
const oc = await call(o, 'POST', '/api/invoices', { data: od }), nc = await call(n, 'POST', '/api/invoices', nd);
console.log(brief(oc).slice(0, 200), '\n', brief(nc).slice(0, 300));
const oid = oc.json?.id, nid = nc.json?.id ?? nc.json?.data?.id;
const ot = await one("select round(total*100)::text||'|'||status from aquatech.invoices where id=$1", [oid]), nt = await one("select total_cents::text||'|'||status from hub.invoices where id=$1", [nid]);
const bad = [await call(o, 'POST', '/api/invoices', { data: 'x' }), await call(n, 'POST', '/api/invoices', { lines: [{ description: '', quantity: 'a', unit_price_cents: 1, vat_rate: 7 }] })];
const kk = [await call(oK, 'POST', '/api/invoices', { data: od }), await call(nK, 'POST', '/api/invoices', nd)];
const ik = [await call(oI, 'POST', '/api/invoices', { data: od }), await call(nI, 'POST', '/api/invoices', nd)];
verdict('O179', oc.status === 201 && nc.status === 201 && ot === nt && cls(bad[0].status) === cls(bad[1].status) && cls(kk[0].status) === cls(kk[1].status) ? 'same' : 'different', `create concept ${oc.status}/${nc.status} total|status ${ot} vs ${nt}; invalid ${bad[0].status}/${bad[1].status}; klant ${kk[0].status}/${kk[1].status}; installateur ${ik[0].status}/${ik[1].status}`);
// update
const od2 = { ...od, reference: 'REF2', lines: od.lines.slice(0, 2).map((l) => ({ ...l, qty: l.qty + 1 })) }, nd2 = { ...nd, reference: 'REF2', lines: nd.lines.slice(0, 2).map((l) => ({ ...l, quantity: String(Number(l.quantity) + 1) })) };
const ou = await call(o, 'PUT', `/api/invoices/${oid}`, { data: od2 }), nu = await call(n, 'PUT', `/api/invoices/${nid}`, nd2);
const ot2 = await one("select round(total*100)::text from aquatech.invoices where id=$1", [oid]), nt2 = await one("select total_cents::text from hub.invoices where id=$1", [nid]);
const ub = [await call(o, 'PUT', `/api/invoices/${oid}`, { data: 5 }), await call(n, 'PUT', `/api/invoices/${nid}`, { lines: 5 })];
verdict('O183', ou.status === 200 && nu.status === 200 && ot2 === nt2 && cls(ub[0].status) === cls(ub[1].status) ? 'same' : 'different', `PUT concept ${ou.status}/${nu.status} total cents ${ot2} vs ${nt2}; invalid ${ub[0].status}/${ub[1].status}`);
// finalize
const f = [await call(o, 'POST', `/api/invoices/${oid}/finalize`, {}), await call(n, 'POST', `/api/invoices/${nid}/finalize`, {})];
const fr = [await one("select number||'|'||status||'|'||round(total*100) from aquatech.invoices where id=$1", [oid]), await one("select number||'|'||status||'|'||total_cents from hub.invoices where id=$1", [nid])];
const fl = [await call(o, 'PUT', `/api/invoices/${oid}`, { data: od }), await call(n, 'PUT', `/api/invoices/${nid}`, nd)];
const f2 = [await call(o, 'POST', `/api/invoices/${oid}/finalize`, {}), await call(n, 'POST', `/api/invoices/${nid}/finalize`, {})];
const fk = [await call(oK, 'POST', `/api/invoices/${oid}/finalize`, {}), await call(nK, 'POST', `/api/invoices/${nid}/finalize`, {})];
console.log('finalize', f.map((x) => x.status), fr, 'locked edit', fl.map((x) => x.status), 'again', f2.map((x) => x.status));
verdict('O185', f[0].status === 200 && f[1].status === 200 && fr[0].split('|').slice(1).join() === fr[1].split('|').slice(1).join() && cls(fl[0].status) === cls(fl[1].status) && cls(fk[0].status) === cls(fk[1].status) ? 'same' : 'different', `finalize ${f[0].status}/${f[1].status} ${fr}; edit locked ${fl[0].status}/${fl[1].status}; finalize again ${f2[0].status}/${f2[1].status}; klant ${fk[0].status}/${fk[1].status}`);
// paid
const p = [await call(o, 'POST', `/api/invoices/${oid}/paid`, { paid: true, date: '2026-12-15' }), await call(n, 'POST', `/api/invoices/${nid}/paid`, { paid: true, date: '2026-12-15' })];
const pr = [await one("select status||'|'||coalesce(paid_at::text,'') from aquatech.invoices where id=$1", [oid]), await one("select status||'|'||coalesce(paid_at::text,'') from hub.invoices where id=$1", [nid])];
const pu = [await call(o, 'POST', `/api/invoices/${oid}/paid`, { paid: false }), await call(n, 'POST', `/api/invoices/${nid}/paid`, { paid: false })];
const pd = [await call(o, 'POST', `/api/invoices/${oid}/paid`, { paid: true, date: 'bad' }), await call(n, 'POST', `/api/invoices/${nid}/paid`, { paid: true, date: 'bad' })];
console.log('paid', p.map((x) => x.status), pr, 'unpaid', pu.map((x) => x.status), 'bad date', pd.map((x) => x.status));
verdict('O187', p[0].status === 200 && p[1].status < 300 && pr[0].split('|')[0] === pr[1].split('|')[0] && pu[0].status === pu[1].status && cls(pd[0].status) === cls(pd[1].status) ? 'same' : 'different', `paid ${p[0].status}/${p[1].status} stored ${pr}; unpaid ${pu[0].status}/${pu[1].status}; bad date ${pd[0].status}/${pd[1].status}`);
// credit
const c = [await call(o, 'POST', `/api/invoices/${oid}/credit`, {}), await call(n, 'POST', `/api/invoices/${nid}/credit`, {})];
const c2 = [await call(o, 'POST', `/api/invoices/${oid}/credit`, {}), await call(n, 'POST', `/api/invoices/${nid}/credit`, {})];
console.log('credit', c.map((x) => brief(x).slice(0, 150)), c2.map((x) => x.status));
const cid = [c[0].json?.id, c[1].json?.id ?? c[1].json?.invoice_id];
const cr = [await one("select status||'|'||round(total*100) from aquatech.invoices where id=$1", [cid[0]]), await one("select status||'|'||total_cents from hub.invoices where id=$1", [cid[1]])];
const ck = [await call(oK, 'POST', `/api/invoices/${oid}/credit`, {}), await call(nK, 'POST', `/api/invoices/${nid}/credit`, {})];
verdict('O184', c[0].status < 300 && c[1].status < 300 && cr[0].split('|')[1] === cr[1].split('|')[1] && cls(ck[0].status) === cls(ck[1].status) ? 'same' : 'different', `credit ${c[0].status}/${c[1].status} credit concept ${cr}; second credit ${c2[0].status}/${c2[1].status}; klant ${ck[0].status}/${ck[1].status}`);
console.log(JSON.stringify({ oid, nid, cid }));
await close();
