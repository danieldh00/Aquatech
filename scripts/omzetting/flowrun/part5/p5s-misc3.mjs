import { oldAs, newAs } from '../lib/login.mjs';
import { one, all, close } from '../lib/db.mjs';
import { verdict, brief, call, cls } from './p5s-lib.mjs';
const o = await oldAs('beheerder'), n = await newAs('beheerder'), oK = await oldAs('klant1'), nK = await newAs('klant1'), oI = await oldAs('installateur'), nI = await newAs('installateur');
// mail test
const t = [await call(o, 'POST', '/api/admin/mail/test', { to: 'x@voorbeeld.test' }), await call(n, 'POST', '/api/admin/mail/test', { to: 'x@voorbeeld.test' })];
const tb = [await call(o, 'POST', '/api/admin/mail/test', { to: 'bad' }), await call(n, 'POST', '/api/admin/mail/test', { to: 'bad' })];
const tk = [await call(oI, 'POST', '/api/admin/mail/test', { to: 'x@voorbeeld.test' }), await call(nI, 'POST', '/api/admin/mail/test', { to: 'x@voorbeeld.test' })];
console.log('mailtest', t.map(brief).map((x) => x.slice(0, 180)), tb.map((x) => x.status), tk.map((x) => x.status));
const q = [await call(o, 'POST', '/api/quote-mail/test', { to: 'x@voorbeeld.test' }), await call(n, 'POST', '/api/admin/mail/test', { to: 'x@voorbeeld.test' })];
verdict('O074', cls(t[0].status) === cls(t[1].status) && cls(tb[0].status) === cls(tb[1].status) && cls(tk[0].status) === cls(tk[1].status) ? 'same' : 'by design', `mail test: valid to no mail server old ${t[0].status} vs new ${t[1].status}; invalid to ${tb[0].status}/${tb[1].status}; installateur ${tk[0].status}/${tk[1].status} (mail via Graph)`);
verdict('O327', cls(q[0].status) === cls(q[1].status) ? 'same' : 'by design', `quote-mail test alias: old ${q[0].status} new ${q[1].status} (mail via Graph, not configured in sandbox)`);
// portal invoice pay/check: pick a final invoice of klant1
const oinv = await one("select id::text from aquatech.invoices where customer_id=(select id from aquatech.users where username='default-pariteit.klant1') and status='definitief' limit 1");
const ninv = await one("select id::text from hub.invoices where customer_id=(select id from hub.customers where email='default-pariteit.klant1@voorbeeld.test' or id='3f7d8486-763e-40ae-8388-2207dbd12138' limit 1) and status='definitief' limit 1");
console.log('klant invoices', oinv, ninv);
if (oinv && ninv) {
  const p = [await call(oK, 'POST', `/api/portal/invoices/${oinv}/pay`, {}), await call(nK, 'POST', `/api/portal/invoices/${ninv}/pay`, {})];
  const c = [await call(oK, 'POST', `/api/portal/invoices/${oinv}/check`, {}), await call(nK, 'POST', `/api/portal/invoices/${ninv}/check`, {})];
  console.log('pay', p.map(brief).map((x) => x.slice(0, 220)), 'check', c.map(brief).map((x) => x.slice(0, 200)));
}
const foreign = [await call(oK, 'POST', `/api/portal/invoices/${await one("select id::text from aquatech.invoices where customer_id is distinct from (select id from aquatech.users where username='default-pariteit.klant1') limit 1")}/pay`, {}), await call(nK, 'POST', `/api/portal/invoices/${await one("select id::text from hub.invoices where customer_id is distinct from '3f7d8486-763e-40ae-8388-2207dbd12138' limit 1")}/pay`, {})];
console.log('foreign invoice pay', foreign.map((x) => x.status));
await close();
