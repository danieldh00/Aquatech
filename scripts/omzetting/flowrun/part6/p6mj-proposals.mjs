// Part 6 I066/O319: automatic purchase proposals. Refresh on both apps (same seeded stock), compare the concept orders
// (per supplier: lines code + qty), then the new hourly job once more (idempotent). Sandbox only.
import { oldAs, newAs } from '../lib/login.mjs';
import { all, close } from '../lib/db.mjs';
const [oldA, newA] = [await oldAs('beheerder'), await newAs('beheerder')];
const o1 = await oldA.call('POST', '/api/purchase-orders/proposals/refresh', {});
const n1 = await newA.call('POST', '/api/purchasing/proposals/refresh', {});
console.log('refresh', o1.status, JSON.stringify(o1.json).slice(0, 300), n1.status, JSON.stringify(n1.json).slice(0, 300));
const oldRows = await all("select po.number, po.origin, s.name supplier, string_agg(l.code||'x'||l.qty, ',' order by l.code) lines from aquatech.purchase_orders po join aquatech.suppliers s on s.id=po.supplier_id left join aquatech.purchase_order_lines l on l.order_id=po.id where po.origin='voorstel' group by 1,2,3 order by 3").catch((e) => [String(e)]);
console.log('old', JSON.stringify(oldRows));
await close();
