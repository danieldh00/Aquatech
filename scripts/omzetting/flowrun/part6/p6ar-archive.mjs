// Central archive: which kinds does the old Archief screen have and which does the new one have; behavior of archiving an invoice / web order.
import { as, call, snip, cls, verdict, one, all, close } from './p6ar-lib.mjs';
const { o, n } = await as('beheerder');
const a = await call(o, 'GET', '/api/admin/archive'), b = await call(n, 'GET', '/api/admin/archive');
console.log('old kinds', JSON.stringify(a.json?.counts)); console.log('new', snip(b));
const bl = await call(n, 'GET', '/api/admin/archive/list?kind=facturen'); const ol = await call(o, 'GET', '/api/admin/archive/list?kind=facturen&limit=1');
console.log('list facturen old', ol.status, snip(ol).slice(0, 100), 'new', bl.status, snip(bl).slice(0, 160));
const bl2 = await call(n, 'GET', '/api/admin/archive/list?kind=bestellingen'); console.log('list bestellingen new', bl2.status, snip(bl2).slice(0, 160));
// archive a paid invoice on old; apply on new
const inv = await one("select id::text from aquatech.invoices where status='betaald' and not archived limit 1").catch(() => null);
console.log('old column check', await all("select column_name from information_schema.columns where table_schema='aquatech' and table_name in ('invoices','web_orders') and column_name like '%archiv%'"), await all("select column_name from information_schema.columns where table_schema='hub' and table_name in ('invoices','web_orders') and column_name like '%archiv%'"));
console.log('old archived counts', await all("select 'invoices' t,count(*) filter (where archived) a,count(*) n from aquatech.invoices union all select 'web_orders',count(*) filter (where archived),count(*) from aquatech.web_orders").catch((e) => String(e.message)));
const pv = await call(n, 'POST', '/api/admin/archive/preview', { kinds: ['facturen', 'bestellingen'] }); console.log('new preview with facturen/bestellingen', pv.status, snip(pv));
const pvo = await call(o, 'POST', '/api/admin/archive/preview', { kinds: ['facturen', 'bestellingen'], state: 'actief' }); console.log('old preview', pvo.status, snip(pvo).slice(0, 300));
await close();
