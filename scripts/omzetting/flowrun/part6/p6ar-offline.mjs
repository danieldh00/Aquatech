// S121: offline queue replay. Hours/materials sent twice with the same client_id and Idempotency-Key must book once; conflicts via X-Aquatech-Owner.
import { as, call, snip, cls, verdict, one, all, close, tag } from './p6ar-lib.mjs';
const { o, n } = await as('beheerder');
const oq = (await call(o, 'POST', '/api/quotes', { status: 'concept', data: { title: 'P6 offline', customer: { name: 'P6 Klant' }, lines: [{ section: 'arbeid', description: 'Uur', qty: 1, unit: 'uur', price: 50, vat: 21 }] } })).json.id;
const nqj = (await call(n, 'POST', '/api/quotes', { title: 'P6 offline', customer: { name: 'P6 Klant' }, lines: [{ section: 'arbeid', description: 'Uur', quantity: '1', unit: 'uur', unit_price_cents: 5000, vat_rate: 21 }] })).json;
const nq = nqj.id ?? nqj.data?.id;
await call(o, 'PUT', `/api/quotes/${oq}`, { status: 'akkoord' }); await call(n, 'POST', `/api/quotes/${nq}/status`, { status: 'akkoord' });
const ow = await one('select id::text from aquatech.work_orders where quote_id=$1', [oq]), nw = await one('select id::text from hub.work_orders where quote_id=$1', [nq]);
const today = new Date().toISOString().slice(0, 10);
const rows = async () => ({ o: await one('select count(*) from aquatech.work_order_hours where work_order_id=$1', [ow]), n: await one('select count(*) from hub.work_order_hours where work_order_id=$1', [nw]) });
const key = 'p6-' + tag;
const ob = { workDate: today, startTime: '08:00', endTime: '10:00', kind: 'werk', clientId: key }, nb = { work_date: today, start_time: '08:00', end_time: '10:00', kind: 'werk', client_id: key };
const a1 = await call(o, 'POST', `/api/workorders/${ow}/hours`, ob), b1 = await call(n, 'POST', `/api/workorders/${nw}/hours`, nb);
const a2 = await call(o, 'POST', `/api/workorders/${ow}/hours`, ob), b2 = await call(n, 'POST', `/api/workorders/${nw}/hours`, nb);
let r = await rows(); console.log('client_id replay', a1.status, a2.status, b1.status, b2.status, JSON.stringify(r));
verdict('S121', a1.status === 201 && b1.status === 201 && r.o === r.n && r.n === '1' ? 'same' : 'different', `hours replay with same client id: old ${a1.status}/${a2.status} new ${b1.status}/${b2.status}; rows ${r.o}/${r.n}`);
// Idempotency-Key header on a body without client id
const ob2 = { workDate: today, startTime: '11:00', endTime: '12:00', kind: 'werk' }, nb2 = { work_date: today, start_time: '11:00', end_time: '12:00', kind: 'werk' };
const k1 = await call(o, 'POST', `/api/workorders/${ow}/hours`, ob2, { 'Idempotency-Key': 'ik-' + tag }), l1 = await call(n, 'POST', `/api/workorders/${nw}/hours`, nb2, { 'Idempotency-Key': 'ik-' + tag });
const k2 = await call(o, 'POST', `/api/workorders/${ow}/hours`, ob2, { 'Idempotency-Key': 'ik-' + tag }), l2 = await call(n, 'POST', `/api/workorders/${nw}/hours`, nb2, { 'Idempotency-Key': 'ik-' + tag });
r = await rows(); console.log('idem header', k1.status, k2.status, l1.status, l2.status, JSON.stringify(r));
verdict('S121', r.o === r.n ? 'same' : 'different', `Idempotency-Key header replay: old ${k1.status}/${k2.status} new ${l1.status}/${l2.status}; rows old ${r.o} new ${r.n} (expected 2 each)`);
// owner mismatch (queued item sent by another session)
const x1 = await call(o, 'POST', `/api/workorders/${ow}/hours`, { ...ob2, startTime: '13:00', endTime: '14:00' }, { 'X-Aquatech-Owner': 'someone@other' }), y1 = await call(n, 'POST', `/api/workorders/${nw}/hours`, { ...nb2, start_time: '13:00', end_time: '14:00' }, { 'X-Aquatech-Owner': 'someone@other' });
console.log('owner mismatch', x1.status, snip(x1).slice(0, 100), y1.status, snip(y1).slice(0, 100));
verdict('S121', cls(x1.status) === cls(y1.status) ? 'same' : 'different', `queued item with foreign X-Aquatech-Owner: old ${x1.status} ${snip(x1).slice(0, 50)} new ${y1.status} ${snip(y1).slice(0, 50)}`);
// material replay
const om = { usedOn: today, code: '', description: 'Koppeling', unit: 'st', qty: 1, clientId: 'm-' + key }, nm = { used_on: today, code: '', description: 'Koppeling', unit: 'st', quantity_hundredths: 100, client_id: 'm-' + key };
await call(o, 'POST', `/api/workorders/${ow}/materials`, om); await call(o, 'POST', `/api/workorders/${ow}/materials`, om); await call(n, 'POST', `/api/workorders/${nw}/materials`, nm); await call(n, 'POST', `/api/workorders/${nw}/materials`, nm);
const mr = { o: await one('select count(*) from aquatech.work_order_materials where work_order_id=$1', [ow]), n: await one('select count(*) from hub.work_order_materials where work_order_id=$1', [nw]) };
verdict('S121', mr.o === mr.n ? 'same' : 'different', `material replay with same client id: rows old ${mr.o} new ${mr.n}`);
await close();
