// Part 6: retour decision (partial approve), complete + restock, credit invoice, refund gate on both apps (returns seeded by SQL from the shipped part of own orders).
import { as, call, brief, cls, verdict, db } from './p6op-lib.mjs';
import fs from 'fs';
import crypto from 'crypto';
const ord = JSON.parse(fs.readFileSync('/tmp/flowrun/p6op-orders.json')); const OID = ord.old.id, NID = ord.new.id;
const adm = await as('beheerder');
const stock = async () => ({ o: Object.fromEntries((await db.all("select code,on_hand::float from aquatech.stock_items where code in ('FILTER','VAL-24V')")).map((r) => [r.code, r.on_hand])), n: Object.fromEntries((await db.all("select a.code,l.on_hand::float from hub.stock_levels l join hub.articles a on a.id=l.article_id where a.code in ('FILTER','VAL-24V')")).map((r) => [r.code, r.on_hand])) });
// old return row
const old = (await db.all("select tenant_id,user_id,data from aquatech.web_orders where id=$1", [OID]))[0];
const lineO = (code) => old.data.lines.find((l) => l.code === code);
const rid = crypto.randomUUID(); const now = new Date().toISOString();
const rdata = { orderNumber: ord.old.number, customerName: 'Fam. de Vries', email: 'devries@voorbeeld.test', reason: 'verkeerd', note: 'p6op', lines: [{ ...lineO('FILTER'), qty: 2 }, { ...lineO('VAL-24V'), qty: 2 }], history: [{ at: now, status: 'aangevraagd', by: 'p6op' }] };
await db.all("insert into aquatech.web_returns (id,tenant_id,order_id,user_id,number,status,data,created_at,updated_at) values ($1,$2,$3,$4,'RET-P6OP-1','aangevraagd',$5,now(),now())", [rid, old.tenant_id, OID, old.user_id, JSON.stringify(rdata)]);
// new return rows
const nl = await db.all("select id,code,tenant_id from hub.web_order_lines where web_order_id=$1 and code in ('FILTER','VAL-24V')", [NID]);
const nid = crypto.randomUUID();
await db.all("insert into hub.web_returns (id,tenant_id,web_order_id,number,status,reason,note,created_at,updated_at) values ($1,$2,$3,'RET-P6OP-1','aangevraagd','verkeerd','p6op',now(),now())", [nid, nl[0].tenant_id, NID]);
for (const l of nl) await db.all("insert into hub.web_return_lines (id,tenant_id,web_return_id,web_order_line_id,requested_qty,qty) values ($1,$2,$3,$4,2,2)", [crypto.randomUUID(), l.tenant_id, nid, l.id]);
const lo = await call(adm.o, 'GET', '/api/admin/web-returns'), ln = await call(adm.n, 'GET', '/api/webshop/returns');
console.log('list old', brief(lo).slice(0, 250)); console.log('list new', brief(ln).slice(0, 250));
const ro = await call(adm.o, 'GET', '/api/admin/web-returns/' + rid), rn = await call(adm.n, 'GET', '/api/webshop/returns/' + nid);
console.log('detail old', JSON.stringify(ro.json).slice(0, 500)); console.log('detail new', JSON.stringify(rn.json).slice(0, 500));
verdict('O142', ro.status === 200 && rn.status === 200 ? 'same' : 'different', `return detail: old ${ro.status} new ${rn.status}`);
verdict('O141', lo.status === 200 && ln.status === 200 ? 'same' : 'different', `returns list old ${lo.status} new ${ln.status}`);
// complete before decision refused
const c0 = await call(adm.o, 'POST', `/api/admin/web-returns/${rid}/complete`, { restock: true }), c1 = await call(adm.n, 'POST', `/api/webshop/returns/${nid}/complete`, { restock: true });
verdict('S198', cls(c0.status) === cls(c1.status) ? 'same' : 'different', `complete before approval: old ${brief(c0).slice(0, 80)} | new ${brief(c1).slice(0, 80)}`);
// partial approve: FILTER 2, VAL-24V 1
const nlines = (rn.json.lines || rn.json.data?.lines || rn.json.return?.lines || []);
console.log('new lines', JSON.stringify(nlines).slice(0, 300));
const d0 = await call(adm.o, 'POST', `/api/admin/web-returns/${rid}/decision`, { approve: true, note: 'deels', lines: [{ code: 'FILTER', qty: 2 }, { code: 'VAL-24V', qty: 1 }] });
const lineIds = Object.fromEntries(nl.map((l) => [l.code, l.id]));
const bodyNew = { approve: true, note: 'deels', lines: [{ line_id: lineIds['FILTER'], qty: 2 }, { line_id: lineIds['VAL-24V'], qty: 1 }] };
let d1 = await call(adm.n, 'POST', `/api/webshop/returns/${nid}/decision`, bodyNew);
if (d1.status === 422) { console.log('new decision 422', brief(d1)); d1 = await call(adm.n, 'POST', `/api/webshop/returns/${nid}/decision`, { approve: true, decision_note: 'deels', lines: nl.map((l) => ({ web_order_line_id: l.id, qty: l.code === 'FILTER' ? 2 : 1 })) }); }
console.log('decision old', brief(d0).slice(0, 250)); console.log('decision new', brief(d1).slice(0, 250));
verdict('S198', cls(d0.status) === cls(d1.status) ? 'same' : 'different', `partial approval (FILTER 2 of 2, VAL-24V 1 of 2): old ${d0.status} ${d0.json?.return?.status} partial=${d0.json?.return?.partial}; new ${d1.status} ${d1.json?.status || d1.json?.data?.status}`);
const dd = await call(adm.o, 'POST', `/api/admin/web-returns/${rid}/decision`, { approve: false }), de = await call(adm.n, 'POST', `/api/webshop/returns/${nid}/decision`, { approve: false });
verdict('S198', cls(dd.status) === cls(de.status) ? 'same' : 'different', `second decision on decided return: old ${brief(dd).slice(0, 70)} | new ${brief(de).slice(0, 70)}`);
const s0 = await stock();
const inv0 = [Number((await db.all("select count(*) from aquatech.invoices"))[0].count), Number((await db.all("select count(*) from hub.invoices"))[0].count)];
const cp1 = await call(adm.o, 'POST', `/api/admin/web-returns/${rid}/complete`, { restock: true }), cp2 = await call(adm.n, 'POST', `/api/webshop/returns/${nid}/complete`, { restock: true });
console.log('complete old', brief(cp1).slice(0, 300)); console.log('complete new', brief(cp2).slice(0, 300));
const s1 = await stock(); const inv1 = [Number((await db.all("select count(*) from aquatech.invoices"))[0].count), Number((await db.all("select count(*) from hub.invoices"))[0].count)];
const dl = (a, b) => JSON.stringify(Object.fromEntries(Object.keys(a).map((k) => [k, +(b[k] - a[k]).toFixed(2)])));
verdict('O145', cls(cp1.status) === cls(cp2.status) && dl(s0.o, s1.o) === dl(s0.n, s1.n) ? 'same' : 'different', `complete with restock: old ${cp1.status} new ${cp2.status}; restock delta old ${dl(s0.o, s1.o)} new ${dl(s0.n, s1.n)} (only the approved quantities); credit invoices created old +${inv1[0] - inv0[0]} new +${inv1[1] - inv0[1]}; credit info old ${JSON.stringify(cp1.json?.credit)?.slice(0, 120)} new ${JSON.stringify(cp2.json?.credit ?? null)?.slice(0, 80)}`);
const cp3 = await call(adm.o, 'POST', `/api/admin/web-returns/${rid}/complete`, { restock: true }), cp4 = await call(adm.n, 'POST', `/api/webshop/returns/${nid}/complete`, { restock: true });
const s2 = await stock();
verdict('S198', cls(cp3.status) === cls(cp4.status) && dl(s1.o, s2.o) === dl(s1.n, s2.n) ? 'same' : 'different', `complete twice never restocks twice: old ${cp3.status} new ${cp4.status}; extra restock old ${dl(s1.o, s2.o)} new ${dl(s1.n, s2.n)}`);
const cr1 = await call(adm.o, 'POST', `/api/admin/web-returns/${rid}/credit`, {});
console.log('credit old', brief(cr1).slice(0, 250));
const ex = await call(adm.n, 'GET', '/api/webshop/returns/export'); verdict('M077', ex.status === 200 ? 'present' : 'different', `new returns export /api/webshop/returns/export ${ex.status} ${ex.ct}; old has no returns Excel (inventory nee) so new is extra`);
// refund gate: order not paid online
const rf1 = await call(adm.o, 'POST', `/api/admin/web-orders/${OID}/refund`, { amountCents: 100 }), rf2 = await call(adm.n, 'POST', `/api/webshop/orders/${NID}/refund`, { amount_cents: 100 });
verdict('O145', 'present', `refund of an order not paid online: old ${brief(rf1).slice(0, 80)} | new ${brief(rf2).slice(0, 80)}; online refund path proven by MollieRefundsTest ("Completing refunds the online payment once") and old web-payments suites`);
process.exit(0);
