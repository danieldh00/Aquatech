// Recheck of the part 5 sales differences: O515 visma settings 500, O346/O189 send without mail server, O524 WO delete with hours.
import { as, call, snip, cls, verdict, one, all, close, tag } from './p6ar-lib.mjs';
const { o, n } = await as('beheerder');
const v1 = await call(o, 'PUT', '/api/visma/settings', { articles: {}, terms_of_payment_id: null, auto_sync: false, since: null }), v2 = await call(n, 'PUT', '/api/visma/settings', { articles: {}, terms_of_payment_id: null, auto_sync: false, since: null });
console.log('O515', v1.status, v2.status, snip(v2).slice(0, 120));
const oq = (await call(o, 'POST', '/api/quotes', { status: 'concept', data: { title: 'P6 send', customer: { name: 'P6', email: 'p6@voorbeeld.test' }, lines: [{ section: 'arbeid', description: 'Uur', qty: 1, unit: 'uur', price: 50, vat: 21 }] } })).json.id;
const nqj = (await call(n, 'POST', '/api/quotes', { title: 'P6 send', customer: { name: 'P6', email: 'p6@voorbeeld.test' }, lines: [{ section: 'arbeid', description: 'Uur', quantity: '1', unit: 'uur', unit_price_cents: 5000, vat_rate: 21 }] })).json; const nq = nqj.id ?? nqj.data?.id;
const s1 = await call(o, 'POST', `/api/quotes/${oq}/send`, { to: 'p6@voorbeeld.test' }), s2 = await call(n, 'POST', `/api/quotes/${nq}/send`, { to: 'p6@voorbeeld.test' });
const st = { o: await one('select status from aquatech.quotes where id=$1', [oq]), n: await one('select status from hub.quotes where id=$1', [nq]) };
console.log('O346', s1.status, snip(s1).slice(0, 80), s2.status, snip(s2).slice(0, 80), st);
await close();
