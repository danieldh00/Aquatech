import { oldAs, newAs } from '../lib/login.mjs';
import { one, close } from '../lib/db.mjs';
import { verdict, brief, call, cls } from './p5s-lib.mjs';
const [ow, nw] = process.argv.slice(2);
const o = await oldAs('beheerder'), n = await newAs('beheerder'), oI = await oldAs('installateur'), nI = await newAs('installateur'), oK = await oldAs('klant1'), nK = await newAs('klant1');
const today = new Date().toISOString().slice(0, 10);
// plain WO: delete + restore
const plain = async () => { const m = { title: 'P5 plain', customer: { name: 'P5 Klant' }, lines: [{ section: 'arbeid', description: 'Uur', quantity: '1', unit: 'uur', unit_price_cents: 5000, vat_rate: 21 }] };
  const oq = (await call(o, 'POST', '/api/quotes', { status: 'concept', data: { title: 'P5 plain', customer: { name: 'P5 Klant' }, lines: [{ section: 'arbeid', description: 'Uur', qty: 1, unit: 'uur', price: 50, vat: 21 }] } })).json.id; const nq = (await call(n, 'POST', '/api/quotes', m)).json.id;
  await call(o, 'PUT', `/api/quotes/${oq}`, { status: 'akkoord' }); await call(n, 'POST', `/api/quotes/${nq}/status`, { status: 'akkoord' });
  return [await one('select id::text from aquatech.work_orders where quote_id=$1', [oq]), await one('select id::text from hub.work_orders where quote_id=$1', [nq])]; };
const [ow1, nw1] = await plain();
const d = [await call(o, 'DELETE', `/api/workorders/${ow1}`), await call(n, 'DELETE', `/api/workorders/${nw1}`)];
const g = [await call(o, 'GET', `/api/workorders/${ow1}`), await call(n, 'GET', `/api/workorders/${nw1}`)];
const r = [await call(o, 'POST', `/api/workorders/${ow1}/restore`, {}), await call(n, 'POST', `/api/workorders/${nw1}/restore`, {})];
const g2 = [await call(o, 'GET', `/api/workorders/${ow1}`), await call(n, 'GET', `/api/workorders/${nw1}`)];
const rI = [await call(oI, 'POST', `/api/workorders/${ow1}/restore`, {}), await call(nI, 'POST', `/api/workorders/${nw1}/restore`, {})];
const dk = [await call(oK, 'DELETE', `/api/workorders/${ow1}`), await call(nK, 'DELETE', `/api/workorders/${nw1}`)];
console.log('plain delete', d.map((x) => x.status), g.map((x) => x.status), 'restore', r.map((x) => x.status), g2.map((x) => x.status), 'klant', dk.map((x) => x.status), 'inst restore', rI.map((x) => x.status));
// with hours
const [ow2, nw2] = await plain();
await call(o, 'POST', `/api/workorders/${ow2}/hours`, { workDate: today, minutes: 60 }); await call(n, 'POST', `/api/workorders/${nw2}/hours`, { work_date: today, minutes: 60 });
const d2 = [await call(o, 'DELETE', `/api/workorders/${ow2}`), await call(n, 'DELETE', `/api/workorders/${nw2}`)];
console.log('with hours delete no confirm', d2.map(brief).map((x) => x.slice(0, 160)));
const d3 = [await call(o, 'DELETE', `/api/workorders/${ow2}?confirm=WO-X`), await call(n, 'DELETE', `/api/workorders/${nw2}?confirm=WO-X`)];
console.log('wrong confirm', d3.map((x) => x.status));
verdict('O524', d[0].status === 200 && d[1].status < 300 && g[0].status === 404 && g[1].status === 404 && cls(dk[0].status) === cls(dk[1].status) ? (d2[0].status === 409 && d2[1].status < 300 ? 'different' : 'same') : 'different', `WO delete ${d[0].status}/${d[1].status}, GET after ${g[0].status}/${g[1].status}, klant ${dk[0].status}/${dk[1].status}; WO WITH booked hours as planning user: old ${d2[0].status} confirm_required (number as confirmation), new ${d2[1].status} deleted at once`, d2[0].status === 409 && d2[1].status < 300 ? 'GAP-WODEL' : '');
verdict('O539', r[0].status === 200 && r[1].status < 300 && g2[0].status === 200 && g2[1].status === 200 ? 'same' : 'different', `restore ${r[0].status}/${r[1].status}; GET after ${g2[0].status}/${g2[1].status}; installateur restore(not deleted) ${rI[0].status}/${rI[1].status}`);
await close();
