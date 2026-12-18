// S126: appointment link on a scheduled work order: create, public GET, send mail, revoke; with and without public URL.
import { as, call, snip, cls, verdict, one, all, close, tag, raw } from './p6ar-lib.mjs';
import { OLD_BASE } from '../lib/env.mjs';
const { o, n } = await as('beheerder');
const oq = (await call(o, 'POST', '/api/quotes', { status: 'concept', data: { title: 'P6 afspraak', customer: { name: 'P6 Klant', email: 'p6@voorbeeld.test' }, lines: [{ section: 'arbeid', description: 'Uur', qty: 1, unit: 'uur', price: 50, vat: 21 }] } })).json.id;
const nq = (await call(n, 'POST', '/api/quotes', { title: 'P6 afspraak', customer: { name: 'P6 Klant', email: 'p6@voorbeeld.test' }, lines: [{ section: 'arbeid', description: 'Uur', quantity: '1', unit: 'uur', unit_price_cents: 5000, vat_rate: 21 }] })).json;
const nqid = nq.id ?? nq.data?.id;
await call(o, 'PUT', `/api/quotes/${oq}`, { status: 'akkoord' }); await call(n, 'POST', `/api/quotes/${nqid}/status`, { status: 'akkoord' });
const ow = await one('select id::text from aquatech.work_orders where quote_id=$1', [oq]), nw = await one('select id::text from hub.work_orders where quote_id=$1', [nqid]);
await call(o, 'POST', `/api/workorders/${ow}/schedule`, { plannedDate: '2027-01-12', startTime: '09:00', endTime: '11:00' }); await call(n, 'POST', `/api/workorders/${nw}/schedule`, { planned_date: '2027-01-12', start_time: '09:00', end_time: '11:00' });
// settings: public URL
const ns0 = await call(n, 'GET', '/api/admin/settings'); const prev = JSON.stringify(ns0.json).match(/appPublicUrl[^}]*\}/)?.[0]; console.log('prev', prev);
const put = await call(n, 'PUT', '/api/admin/settings', { settings: { appPublicUrl: 'http://localhost:5173/app/' } }); console.log('put setting', put.status, snip(put).slice(0, 120));
const s1 = await call(o, 'POST', `/api/workorders/${ow}/share`, { url: 'http://localhost:3300/app/openbaar/afspraak.html' }), s2 = await call(n, 'POST', `/api/workorders/${nw}/share`, {});
console.log('share', s1.status, snip(s1).slice(0, 200), '|', s2.status, snip(s2).slice(0, 200));
const sn1 = await call(o, 'POST', `/api/workorders/${ow}/send`, { to: 'p6@voorbeeld.test', url: 'http://localhost:3300/app/openbaar/afspraak.html' }), sn2 = await call(n, 'POST', `/api/workorders/${nw}/send`, { to: 'p6@voorbeeld.test' });
console.log('send', sn1.status, snip(sn1).slice(0, 160), '|', sn2.status, snip(sn2).slice(0, 160));
const rv1 = await call(o, 'DELETE', `/api/workorders/${ow}/share`), rv2 = await call(n, 'DELETE', `/api/workorders/${nw}/share`);
console.log('revoke', rv1.status, rv2.status);
const k = await as('klant1'); const k1 = await call(k.o, 'POST', `/api/workorders/${ow}/share`, {}), k2 = await call(k.n, 'POST', `/api/workorders/${nw}/share`, {}); console.log('klant', k1.status, k2.status);
await call(n, 'PUT', '/api/admin/settings', { settings: { appPublicUrl: '' } });
await close();
