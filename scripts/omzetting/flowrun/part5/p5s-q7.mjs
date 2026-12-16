import { oldAs, newAs } from '../lib/login.mjs';
import { all, one, close } from '../lib/db.mjs';
import { verdict, brief, call, cls } from './p5s-lib.mjs';
const o = await oldAs('beheerder'), n = await newAs('beheerder');
const mk = (t) => ({
  old: { status: 'concept', data: { title: t, customer: { name: 'P5 Klant', email: 'p5@voorbeeld.test' }, lines: [{ section: 'materiaal', description: 'Pijp', qty: 2, unit: 'm', price: 10, vat: 21 }, { section: 'arbeid', description: 'Uur', qty: 2, unit: 'uur', price: 50, vat: 21 }] } },
  neu: { title: t, customer: { name: 'P5 Klant', email: 'p5@voorbeeld.test' }, lines: [{ section: 'materiaal', description: 'Pijp', quantity: '2', unit: 'm', unit_price_cents: 1000, vat_rate: 21 }, { section: 'arbeid', description: 'Uur', quantity: '2', unit: 'uur', unit_price_cents: 5000, vat_rate: 21 }] },
});
const m = mk('P5 convert');
const oid = (await call(o, 'POST', '/api/quotes', m.old)).json.id, nid = (await call(n, 'POST', '/api/quotes', m.neu)).json.id;
await call(o, 'PUT', `/api/quotes/${oid}`, { status: 'akkoord' }); await call(n, 'POST', `/api/quotes/${nid}/status`, { status: 'akkoord' });
const owo = await one('select id::text from aquatech.work_orders where quote_id=$1', [oid]), nwo = await one('select id::text from hub.work_orders where quote_id=$1', [nid]);
console.log('wo', owo, nwo);
console.log('delete wo', brief(await call(o, 'DELETE', `/api/workorders/${owo}`)), brief(await call(n, 'DELETE', `/api/workorders/${nwo}`)));
console.log('purge wo', brief(await call(o, 'DELETE', `/api/admin/workorders/${owo}`)), brief(await call(n, 'DELETE', `/api/admin/workorders/${nwo}`)));
const c = [await call(o, 'POST', `/api/quotes/${oid}/convert`, {}), await call(n, 'POST', `/api/quotes/${nid}/order`, {})];
console.log('convert', c.map(brief));
const oo = await all("select o.number,o.status,o.total from aquatech.web_orders o join aquatech.quotes q on q.order_id=o.id where q.id=$1", [oid]).catch((e) => e.message);
const no = await all("select number,status,total_incl_cents from hub.web_orders where quote_id=$1", [nid]);
console.log(JSON.stringify(oo), JSON.stringify(no));
await close();
