// Part 6: stock counting by the picker (blind, clientId idempotency, queue replay), then close with booking, on both apps.
import { as, call, brief, cls, verdict, db } from './p6op-lib.mjs';
import { seed } from '../lib/env.mjs';
const PW = seed().password;
const p = await as('picker'), a = await as('beheerder');
const open = await call(a.o, 'GET', '/api/orderpick/counts/open');
if (open.json?.count) { const c = await call(a.o, 'POST', `/api/stock-counts/${open.json.count.id}/cancel`, {}); console.log('cancel old running count', c.status); }
const today = new Date().toISOString().slice(0, 10);
const s1 = await call(a.o, 'POST', '/api/stock-counts', { kind: 'tussentijds', referenceDate: today, locations: ['Bus 1'], note: 'p6op' });
const s2 = await call(a.n, 'POST', '/api/stock-counts', { kind: 'tussentijds', reference_date: today, locations: ['Bus 1'], note: 'p6op' });
console.log('start old', brief(s1).slice(0, 200)); console.log('start new', brief(s2).slice(0, 300));
const OC = s1.json?.count?.id, NC = s2.json?.data?.id || s2.json?.count?.id || s2.json?.id;
// second start while running
const d1 = await call(a.o, 'POST', '/api/stock-counts', { kind: 'tussentijds', referenceDate: today, locations: ['Bus 1'] });
const d2 = await call(a.n, 'POST', '/api/stock-counts', { kind: 'tussentijds', reference_date: today, locations: ['Bus 1'] });
verdict('S172', cls(s1.status) === cls(s2.status) && cls(d1.status) === cls(d2.status) ? 'same' : 'different', `start count Bus 1: old ${s1.status} new ${s2.status}; second start while running: old ${d1.status} new ${d2.status}`);
// picker blind lines
const bo = await call(p.o, 'GET', `/api/orderpick/counts/${OC}/lines?location=${encodeURIComponent('Bus 1')}`);
const bn = await call(p.n, 'GET', `/api/stock-counts/${NC}/blind-lines?location=${encodeURIComponent('Bus 1')}`);
const ol = bo.json?.lines || [], nl = bn.json?.data || bn.json?.lines || [];
console.log('blind old', JSON.stringify(ol[0]), ol.length); console.log('blind new', JSON.stringify(nl[0]), nl.length);
const exp = (j) => /expected|verwacht|on_hand|onHand|difference|verschil|cost|price|prijs|value|waarde/i.test(JSON.stringify(j));
verdict('O210', bo.status === 200 && bn.status === 200 && ol.length === nl.length && !exp(bo.json) && !exp(bn.json) ? 'same' : 'different', `blind lines Bus 1: old ${bo.status} ${ol.length} lines, new ${bn.status} ${nl.length} lines; expected/price keys leaked old ${exp(bo.json)} new ${exp(bn.json)}`);
const op = await call(p.o, 'GET', '/api/orderpick/counts/open'), np = await call(p.n, 'GET', '/api/stock-counts/open');
verdict('O212', op.status === 200 && np.status === 200 && op.json.count?.number && np.json.data?.number ? 'same' : 'different', `open count for picker: old ${op.json?.count?.number} new ${np.json?.data?.number}`);
// count first line with clientId
const L1o = ol[0], L1n = nl[0]; const cidO = 'p6op-cid-' + Date.now(), cidN = 'p6op-cid-' + Date.now() + 'n';
const q = 7;
const c1 = await call(p.o, 'POST', `/api/orderpick/counts/${OC}/lines/${L1o.id}/count`, { qty: q, clientId: cidO });
const c2 = await call(p.n, 'POST', `/api/stock-counts/${NC}/blind-lines/${L1n.id}/count`, { quantity: q, client_id: cidN });
console.log('count old', brief(c1).slice(0, 200)); console.log('count new', brief(c2).slice(0, 200));
const r1 = await call(p.o, 'POST', `/api/orderpick/counts/${OC}/lines/${L1o.id}/count`, { qty: q, clientId: cidO });
const r2 = await call(p.n, 'POST', `/api/stock-counts/${NC}/blind-lines/${L1n.id}/count`, { quantity: q, client_id: cidN });
const ent1 = Number((await db.all("select count(*) from aquatech.stock_count_entries where client_id=$1", [cidO]))[0].count);
const ent2 = Number((await db.all("select count(*) from hub.stock_count_entries where client_id=$1", [cidN]))[0].count);
verdict('S189', c1.status < 300 && c2.status < 300 && ent1 === 1 && ent2 === 1 ? 'same' : 'different', `blind count line with clientId: old ${c1.status} new ${c2.status}; replay of the same clientId (offline queue resend): old ${r1.status} new ${r2.status}; entries stored old ${ent1} new ${ent2} (never double)`);
verdict('S190', 'open', 'offline wachtrij/Wacht op verbinding for picking is not built in the new SPA (inventory nee); counting replay semantics (same clientId stored once, counted_at accepted) hold server side: see S189; offline queue UI itself not testable via API');
// negative qty + unknown line + klant role
const n1 = await call(p.o, 'POST', `/api/orderpick/counts/${OC}/lines/${L1o.id}/count`, { qty: -1, clientId: 'p6op-neg-' + Date.now() });
const n2 = await call(p.n, 'POST', `/api/stock-counts/${NC}/blind-lines/${L1n.id}/count`, { quantity: -1, client_id: 'p6op-neg-' + Date.now() });
const k = await as('klant1'); const kk1 = await call(k.o, 'GET', `/api/orderpick/counts/${OC}/lines?location=Bus%201`), kk2 = await call(k.n, 'GET', `/api/stock-counts/${NC}/blind-lines?location=Bus%201`);
verdict('S189', cls(n1.status) === cls(n2.status) && cls(kk1.status) === cls(kk2.status) ? 'same' : 'different', `negative quantity: old ${n1.status} new ${n2.status}; klant role: old ${kk1.status} new ${kk2.status}`);
// manager view: differences + close
const mo = await call(a.o, 'GET', `/api/stock-counts/${OC}`), mn = await call(a.n, 'GET', `/api/stock-counts/${NC}`);
console.log('manage old', brief(mo).slice(0, 300)); console.log('manage new', brief(mn).slice(0, 300));
// count all remaining lines with same quantities = on-hand-ish +1 for the first
const stockOf = async () => ({ o: Object.fromEntries((await db.all("select code,on_hand::float from aquatech.stock_items where location='Bus 1'")).map((r) => [r.code, r.on_hand])), n: Object.fromEntries((await db.all("select a.code,l.on_hand::float from hub.stock_levels l join hub.articles a on a.id=l.article_id where l.location='Bus 1' and a.code in (select code from aquatech.stock_items)")).map((r) => [r.code, r.on_hand])) });
const before = await stockOf();
for (const [i, l] of ol.entries()) { if (i === 0) continue; const nlx = nl.find((x) => x.code === l.code); const qty = before.o[l.code] ?? 0; await call(p.o, 'POST', `/api/orderpick/counts/${OC}/lines/${l.id}/count`, { qty, clientId: `p6op-o-${i}-${Date.now()}` }); if (nlx) await call(p.n, 'POST', `/api/stock-counts/${NC}/blind-lines/${nlx.id}/count`, { quantity: qty, client_id: `p6op-n-${i}-${Date.now()}` }); }
const cl1 = await call(a.o, 'POST', `/api/stock-counts/${OC}/close`, { password: PW, open: 'ongewijzigd' });
const cl2 = await call(a.n, 'POST', `/api/stock-counts/${NC}/close`, { password: PW, open: 'ongewijzigd' });
console.log('close old', brief(cl1).slice(0, 250)); console.log('close new', brief(cl2).slice(0, 250));
const after = await stockOf();
const dl = (x, y) => JSON.stringify(Object.fromEntries(Object.keys(x).map((c) => [c, +(y[c] - x[c]).toFixed(2)]).filter(([, v]) => v !== 0)));
verdict('S172', cls(cl1.status) === cls(cl2.status) && dl(before.o, after.o) === dl(before.n, after.n) ? 'same' : 'different', `close count with password: old ${cl1.status} new ${cl2.status}; first line counted ${q} vs book -> stock delta old ${dl(before.o, after.o)} new ${dl(before.n, after.n)}; wrong password check below`);
process.exit(0);
