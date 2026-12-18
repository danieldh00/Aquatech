// O488/O489/O480/S123: stock block of a work order. Reservation, manual issue, return, reserve button, resync, materials booking.
import { as, call, snip, cls, verdict, one, all, close, makeArticle } from './p6ar-lib.mjs';
const { o, n } = await as('beheerder');
const a = await makeArticle(o, n, 'WS');
await call(o, 'POST', `/api/stock/items/${a.oid}/movements`, { kind: 'ontvangst', qty: 10, unitCost: 4 }); await call(n, 'POST', `/api/stock/articles/${a.nid}/movements`, { kind: 'ontvangst', quantity: '10', unit_cost_cents: 400 });
const oq = (await call(o, 'POST', '/api/quotes', { status: 'concept', data: { title: 'P6 stock', customer: { name: 'P6 Klant' }, lines: [{ section: 'materiaal', code: a.code, description: 'P6AR WS', qty: 4, unit: 'st', price: 10, vat: 21 }] } })).json.id;
const nq = (await call(n, 'POST', '/api/quotes', { title: 'P6 stock', customer: { name: 'P6 Klant' }, lines: [{ section: 'materiaal', code: a.code, description: 'P6AR WS', quantity: '4', unit: 'st', unit_price_cents: 1000, vat_rate: 21 }] })).json;
const nqid = nq.id ?? nq.data?.id;
await call(o, 'PUT', `/api/quotes/${oq}`, { status: 'akkoord' }); await call(n, 'POST', `/api/quotes/${nqid}/status`, { status: 'akkoord' });
const ow = await one('select id::text from aquatech.work_orders where quote_id=$1', [oq]), nw = await one('select id::text from hub.work_orders where quote_id=$1', [nqid]);
console.log('WO', ow, nw);
const res = async () => ({ o: await all("select r.qty::float q from aquatech.stock_reservations r where r.work_order_id=$1", [ow]), n: await all("select r.quantity::float q from hub.stock_reservations r where r.work_order_id=$1", [nw]).catch((e) => String(e.message).slice(0, 60)) });
const oh = async () => ({ o: await one('select on_hand::float from aquatech.stock_items where id=$1', [a.oid]), n: await one('select on_hand::float from hub.stock_levels where article_id=$1', [a.nid]) });
let r = await res(); console.log('reservation', JSON.stringify(r));
const g1 = await call(o, 'GET', `/api/stock/workorders/${ow}`), g2 = await call(n, 'GET', `/api/workorders/${nw}/stock`);
console.log('block old', snip(g1), '\nblock new', snip(g2));
// O489: reserve button
const rs1 = await call(o, 'POST', `/api/stock/workorders/${ow}/reserve`, {}); const rs2 = await call(n, 'POST', `/api/workorders/${nw}/reserve`, {});
console.log('reserve', rs1.status, rs2.status);
// O488: manual issue (old) vs materials booking (new)
const i1 = await call(o, 'POST', `/api/stock/workorders/${ow}/issue`, { lines: [{ code: a.code, qty: 2 }], note: 'p6 afboeken' });
console.log('old issue', i1.status, snip(i1));
const m2 = await call(n, 'POST', `/api/workorders/${nw}/materials`, { used_on: new Date().toISOString().slice(0,10), code: a.code, description: 'P6AR WS', quantity_hundredths: 200, unit: 'st', note: 'p6 afboeken' });
console.log('new materials', m2.status, snip(m2));
let h = await oh(); r = await res(); console.log('after issue on_hand', JSON.stringify(h), 'reservations', JSON.stringify(r));
const mv = { o: await all("select kind,qty::float q,source from aquatech.stock_movements where item_id=$1 order by created_at", [a.oid]), n: await all("select kind,quantity::float q,source from hub.stock_movements where article_id=$1 order by created_at", [a.nid]) };
console.log(JSON.stringify(mv));
// return (retour)
const i2 = await call(o, 'POST', `/api/stock/workorders/${ow}/issue`, { lines: [{ code: a.code, qty: -1 }] });
const m3 = await call(n, 'POST', `/api/workorders/${nw}/materials`, { used_on: new Date().toISOString().slice(0,10), code: a.code, description: 'P6AR WS', quantity_hundredths: -100, unit: 'st' });
h = await oh(); console.log('return', i2.status, m3.status, JSON.stringify(h));
// O480 resync
const sy1 = await call(o, 'POST', '/api/stock/resync', {}); const sy2 = await call(n, 'POST', '/api/stock/resync', {}); console.log('resync', sy1.status, snip(sy1), sy2.status, snip(sy2));
// rights
for (const role of ['klant1']) { const k = await as(role); const x = await call(k.o, 'POST', `/api/stock/workorders/${ow}/issue`, { lines: [{ code: a.code, qty: 1 }] }); const y = await call(k.n, 'POST', `/api/workorders/${nw}/materials`, { code: a.code, description: 'x', quantity: '1', unit: 'st' }); console.log('klant', x.status, y.status); }
// complete (Gereed) books off remaining reservation?
const c1 = await call(o, 'PUT', `/api/workorders/${ow}`, { status: 'gereed' }); const c2 = await call(n, 'PUT', `/api/workorders/${nw}`, { status: 'gereed' });
h = await oh(); r = await res(); console.log('gereed', c1.status, c2.status, snip(c1).slice(0, 80), snip(c2).slice(0, 120), JSON.stringify(h), JSON.stringify(r));
await close();
