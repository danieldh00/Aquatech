import { oldAs, newAs } from '../lib/login.mjs';
import { one, close } from '../lib/db.mjs';
import { call, brief } from './p5s-lib.mjs';
const o = await oldAs('beheerder'), n = await newAs('beheerder');
const mk = (t) => ({
  old: { status: 'concept', data: { title: t, customer: { name: 'P5 Klant', email: 'p5@voorbeeld.test' }, lines: [{ section: 'materiaal', description: 'Pijp', qty: 2, unit: 'm', price: 10, vat: 21 }, { section: 'arbeid', description: 'Leidingwerk', qty: 4, unit: 'uur', price: 50, vat: 21 }] } },
  neu: { title: t, customer: { name: 'P5 Klant', email: 'p5@voorbeeld.test' }, lines: [{ section: 'materiaal', description: 'Pijp', quantity: '2', unit: 'm', unit_price_cents: 1000, vat_rate: 21 }, { section: 'arbeid', description: 'Leidingwerk', quantity: '4', unit: 'uur', unit_price_cents: 5000, vat_rate: 21 }] },
});
const m = mk('P5 WO');
const oq = (await call(o, 'POST', '/api/quotes', m.old)).json.id, nq = (await call(n, 'POST', '/api/quotes', m.neu)).json.id;
await call(o, 'PUT', `/api/quotes/${oq}`, { status: 'akkoord' }); await call(n, 'POST', `/api/quotes/${nq}/status`, { status: 'akkoord' });
const ow = await one('select id::text from aquatech.work_orders where quote_id=$1', [oq]), nw = await one('select id::text from hub.work_orders where quote_id=$1', [nq]);
console.log(JSON.stringify({ oq, nq, ow, nw }));
console.log('OLD', brief(await o.call('GET', `/api/workorders/${ow}`)).slice(0, 1500));
console.log('NEW', brief(await n.call('GET', `/api/workorders/${nw}`)).slice(0, 1500));
await close();
