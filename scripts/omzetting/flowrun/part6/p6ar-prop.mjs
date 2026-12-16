// O319/O366: proposals refresh picks up an article below minimum with a preferred supplier; stock count rights gate.
import { as, call, snip, cls, verdict, one, all, close, makeArticle, tag } from './p6ar-lib.mjs';
const { o, n } = await as('beheerder');
const a = await makeArticle(o, n, 'PP');
const sup = (await all("select s.id::text id from aquatech.suppliers s join hub.suppliers h on h.id=s.id where s.archived=0 and s.name not like 'P%' order by s.name limit 1"))[0].id;
await call(o, 'PUT', `/api/stock/items/${a.oid}/suppliers`, { suppliers: [{ supplierId: sup, supplierSku: 'PP1', costPrice: 4, preferred: true }] });
await call(n, 'PUT', `/api/articles/${a.nid}/suppliers`, { suppliers: [{ supplier_id: sup, supplier_sku: 'PP1', cost_price_cents: 400, preferred: true }] });
await call(o, 'PUT', `/api/stock/items/${a.oid}`, { code: a.code, name: 'P6AR PP', unit: 'st', vatRate: 21, categoryId: (await one('select category_id::text from aquatech.stock_items where id=$1', [a.oid])), minQty: 10, reorderQty: 25 });
await call(n, 'PUT', `/api/stock/articles/${a.nid}/settings`, { min_qty: '10', reorder_qty: '25' });
const r1 = await call(o, 'POST', '/api/purchase-orders/proposals/refresh'), r2 = await call(n, 'POST', '/api/purchasing/proposals/refresh');
const g1 = await call(o, 'GET', '/api/purchase-orders/proposals'), g2 = await call(n, 'GET', '/api/purchasing/proposals');
const find1 = (g1.json?.orders || []).flatMap((x) => x.lines.map((l) => ({ s: x.supplierName, c: l.code, q: l.qty }))).find((l) => l.c === a.code);
const find2 = (g2.json?.orders || []).flatMap((x) => (x.lines || []).map((l) => ({ s: x.supplier_name || x.supplier?.name, c: l.code, q: l.quantity }))).find((l) => l.c === a.code);
console.log('refresh', r1.status, r2.status, JSON.stringify(find1), JSON.stringify(find2));
verdict('O319', r1.status === 200 && r2.status < 300 && find1 && find2 && String(find1.q) === String(find2.q) ? 'same' : 'different', `refresh with article min 10/reorder 25, stock 0, preferred supplier: old ${r1.status} line ${JSON.stringify(find1)} new ${r2.status} line ${JSON.stringify(find2)}`);
const k = await as('klant1'); const x = await call(k.o, 'GET', '/api/stock-counts'), y = await call(k.n, 'GET', '/api/stock-counts'); const i = await as('installateur'); const x2 = await call(i.o, 'GET', '/api/stock-counts'), y2 = await call(i.n, 'GET', '/api/stock-counts'); const p = await as('picker'); const x3 = await call(p.o, 'GET', '/api/stock-counts'), y3 = await call(p.n, 'GET', '/api/stock-counts');
verdict('O366', cls(x.status) === cls(y.status) && cls(x2.status) === cls(y2.status) && cls(x3.status) === cls(y3.status) ? 'same' : 'different', `GET /api/stock-counts by role: klant ${x.status}/${y.status}, installateur ${x2.status}/${y2.status}, picker ${x3.status}/${y3.status}`);
await close();
