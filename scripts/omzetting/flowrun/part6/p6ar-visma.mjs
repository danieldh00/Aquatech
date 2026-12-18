// O512: push one finalized invoice to Visma while not connected (sandbox has no Visma): same refusal class, nothing written.
import { as, call, snip, cls, verdict, one, close } from './p6ar-lib.mjs';
const { o, n } = await as('beheerder');
const oid = await one("select id::text from aquatech.invoices where status='definitief' order by created_at desc limit 1");
const nid = await one("select id::text from hub.invoices where status='definitief' order by created_at desc limit 1");
const a = await call(o, 'POST', `/api/visma/invoices/${oid}`, {}), b = await call(n, 'POST', `/api/visma/invoices/${nid}`, {});
console.log(a.status, snip(a), b.status, snip(b));
const k = await as('klant1'); const x = await call(k.o, 'POST', `/api/visma/invoices/${oid}`, {}), y = await call(k.n, 'POST', `/api/visma/invoices/${nid}`, {});
const rnd = '00000000-0000-4000-8000-000000000001'; const u = await call(o, 'POST', `/api/visma/invoices/${rnd}`, {}), v = await call(n, 'POST', `/api/visma/invoices/${rnd}`, {});
verdict('O512', cls(a.status) === cls(b.status) ? 'present' : 'different', `push finalized invoice, not connected: old ${a.status} ${snip(a).slice(0, 60)} new ${b.status} ${snip(b).slice(0, 60)}; klant ${x.status}/${y.status}; unknown id ${u.status}/${v.status}. Real push needs Visma sandbox (unavailable)`);
await close();
