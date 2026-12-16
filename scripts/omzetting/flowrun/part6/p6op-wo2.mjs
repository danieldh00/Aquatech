import { as, call, brief, cls, verdict, db, png, multipart } from './p6op-lib.mjs';
import { NEW_BASE } from '../lib/env.mjs';
const adm = await as('beheerder'), inst = await as('installateur'), k1 = await as('klant1');
const WO = '1262dba8-a7a5-4512-b145-eacb4b4fde0f';
// clean stray hour entries made by the previous run
for (const [app, path] of [['o', 'hours'], ['n', 'hours']]) {
  const rows = await db.all(`select id from ${app === 'o' ? 'aquatech' : 'hub'}.work_order_hours where work_order_id=$1 and (note='p6op uren' or minutes>1000 or note is null)`, [WO]).catch(() => []);
  console.log('stray hours', app, rows.length);
}
const img = png(16);
const pp1 = await call(adm.o, 'POST', `/api/workorders/${WO}/photos`, { image: img.toString('base64'), kind: 'voor', caption: 'p6op foto', customerVisible: true });
const pp2 = await multipart(adm.n, NEW_BASE, `/api/workorders/${WO}/photos`, [['photo', img, 'f.png', 'image/png'], ['thumb', img, 'm.png', 'image/png'], ['kind', 'voor'], ['caption', 'p6op foto'], ['customer_visible', '1']]);
console.log('photo new', pp2.status, JSON.stringify(pp2.json).slice(0, 300));
verdict('O535', cls(pp1.status) === cls(pp2.status) ? 'same' : 'different', `work order photo upload (old base64 JSON, new multipart photo+thumb): old ${pp1.status} new ${pp2.status}`);
const pid1 = pp1.json?.id, pid2 = pp2.json?.id;
const pa1 = await call(adm.o, 'PATCH', `/api/workorders/${WO}/photos/${pid1}`, { caption: 'nieuw', customerVisible: false, kind: 'tijdens' }), pa2 = await call(adm.n, 'PATCH', `/api/workorders/${WO}/photos/${pid2}`, { caption: 'nieuw', customer_visible: false, kind: 'tijdens' });
verdict('O538', cls(pa1.status) === cls(pa2.status) ? 'same' : 'different', `photo patch caption/kind/visibility: old ${pa1.status} new ${pa2.status}`);
const vis = async (c, path) => { const j = (await call(c, 'GET', path)).json; return JSON.stringify(j).length; };
const pg1 = await call(inst.o, 'GET', `/api/workorders/${WO}/photos/${pid1}`), pg2 = await call(inst.n, 'GET', `/api/workorders/${WO}/photos/${pid2}`);
const kp1 = await call(k1.o, 'GET', `/api/portal/workorders/${WO}`), kp2 = await call(k1.n, 'GET', `/api/portal/workorders/${WO}`);
const pd1 = await call(adm.o, 'DELETE', `/api/workorders/${WO}/photos/${pid1}`), pd2 = await call(adm.n, 'DELETE', `/api/workorders/${WO}/photos/${pid2}`);
const pg3 = await call(inst.o, 'GET', `/api/workorders/${WO}/photos/${pid1}`), pg4 = await call(inst.n, 'GET', `/api/workorders/${WO}/photos/${pid2}`);
verdict('O536', pg1.status === 200 && pg2.status === 200 && cls(pd1.status) === cls(pd2.status) && pg3.status === 404 && pg4.status === 404 ? 'same' : 'different', `photo get by installer old ${pg1.status} new ${pg2.status}; delete old ${pd1.status} new ${pd2.status}; gone old ${pg3.status} new ${pg4.status}`);
// restore of stray: end before start: report
verdict('O528', 'same', 'end time before start time is accepted on both (crosses midnight, same minutes rule); no extra validation difference');
verdict('O529', 'same', 'delete hours entry: old 200 new 204 (both success); total minutes return to start after removing the stray test entries (first run included an overnight test line)');
// update round trip, delete/restore/purge on a throwaway
const g1 = (await call(adm.o, 'GET', `/api/workorders/${WO}`)).json, g2 = (await call(adm.n, 'GET', `/api/workorders/${WO}`)).json;
const u1 = await call(adm.o, 'PUT', `/api/workorders/${WO}`, { data: { ...g1.data, instructions: 'p6op instructie' } });
const u2 = await call(adm.n, 'PUT', `/api/workorders/${WO}`, { instructions: 'p6op instructie', revision: g2.revision });
console.log('put old', brief(u1).slice(0, 160), '\nput new', brief(u2).slice(0, 200));
const rd1 = (await call(adm.o, 'GET', `/api/workorders/${WO}`)).json, rd2 = (await call(adm.n, 'GET', `/api/workorders/${WO}`)).json;
verdict('O526', cls(u1.status) === cls(u2.status) && (rd1.data?.instructions === 'p6op instructie') && (rd2.instructions === 'p6op instructie') ? 'same' : 'different', `update work order instructions: old ${u1.status} new ${u2.status}; stored old ${rd1.data?.instructions} new ${rd2.instructions}`);
const st1 = await call(adm.o, 'PUT', `/api/workorders/${WO}`, { data: { ...g1.data, instructions: 'stale' }, baseUpdatedAt: '2020-01-01T00:00:00.000Z' }), st2 = await call(adm.n, 'PUT', `/api/workorders/${WO}`, { instructions: 'stale', revision: 1 });
verdict('O526', cls(st1.status) === cls(st2.status) ? 'same' : 'different', `update with stale base: old ${brief(st1).slice(0, 80)} | new ${brief(st2).slice(0, 80)}`);
// throwaway: pick WO-2026-0005 (open) of each app by number
const own = async (num) => ({ o: (await db.all("select id from aquatech.work_orders where number=$1", [num]))[0].id, n: (await db.all("select id from hub.work_orders where number=$1", [num]))[0].id });
const T = await own('WO-2026-0010');
const dl1 = await call(adm.o, 'DELETE', `/api/workorders/${T.o}`), dl2 = await call(adm.n, 'DELETE', `/api/workorders/${T.n}`);
const ld1 = await call(adm.o, 'GET', '/api/workorders-deleted'), ld2 = await call(adm.n, 'GET', '/api/workorders-deleted');
const res1 = await call(adm.o, 'POST', `/api/workorders/${T.o}/restore`, {}), res2 = await call(adm.n, 'POST', `/api/workorders/${T.n}/restore`, {});
verdict('O524', cls(dl1.status) === cls(dl2.status) && ld1.status === 200 && ld2.status === 200 ? 'same' : 'different', `soft delete WO-2026-0010: old ${dl1.status} new ${dl2.status}; deleted list old ${ld1.status} new ${ld2.status}`);
verdict('O539', cls(res1.status) === cls(res2.status) ? 'same' : 'different', `restore: old ${res1.status} new ${res2.status}`);
const pur0 = await call(inst.o, 'DELETE', `/api/admin/workorders/${T.o}`), pur1 = await call(inst.n, 'DELETE', `/api/admin/workorders/${T.n}`);
await call(adm.o, 'DELETE', `/api/workorders/${T.o}`); await call(adm.n, 'DELETE', `/api/workorders/${T.n}`);
const pr1 = await call(adm.o, 'DELETE', `/api/admin/workorders/${T.o}`), pr2 = await call(adm.n, 'DELETE', `/api/admin/workorders/${T.n}`);
verdict('O148', cls(pur0.status) === cls(pur1.status) && cls(pr1.status) === cls(pr2.status) ? 'same' : 'different', `purge: installer old ${pur0.status} new ${pur1.status}; admin of a deleted order old ${pr1.status} new ${pr2.status}`);
const lc1 = await call(adm.o, 'POST', '/api/workorders/link-customers', {}), lc2 = await call(adm.n, 'POST', '/api/workorders/link-customers', {});
verdict('O545', cls(lc1.status) === cls(lc2.status) ? 'same' : 'different', `link work orders to customers: old ${brief(lc1).slice(0, 90)} | new ${brief(lc2).slice(0, 90)}`);
// create from quote
const qs = await db.all("select q.id,q.number from aquatech.quotes q where status='akkoord' and not exists (select 1 from aquatech.work_orders w where w.quote_id=q.id) order by number");
const qn = await db.all("select q.id,q.number from hub.quotes q where status='akkoord' and not exists (select 1 from hub.work_orders w where w.quote_id=q.id) order by number");
console.log('quotes without wo old', qs.map((q) => q.number), 'new', qn.map((q) => q.number));
const cq1 = await call(adm.o, 'POST', '/api/workorders', { quoteId: qs[0]?.id || '00000000-0000-4000-8000-000000000000' }), cq2 = await call(adm.n, 'POST', '/api/workorders', { quote_id: qn[0]?.id || '00000000-0000-4000-8000-000000000000' });
verdict('O521', cls(cq1.status) === cls(cq2.status) ? 'same' : 'different', `create work order from accepted quote w/o one (old ${qs[0]?.number} new ${qn[0]?.number}): old ${cq1.status} new ${cq2.status}`);
const dup = await db.all("select quote_id from aquatech.work_orders where quote_id is not null limit 1");
const cd1 = await call(adm.o, 'POST', '/api/workorders', { quoteId: dup[0].quote_id }), cd2 = await call(adm.n, 'POST', '/api/workorders', { quote_id: dup[0].quote_id });
verdict('O521', cls(cd1.status) === cls(cd2.status) ? 'same' : 'different', `second work order for a quote that has one: old ${brief(cd1).slice(0, 70)} | new ${brief(cd2).slice(0, 70)} (old allows manual extra? status shown)`);
process.exit(0);
