// O433 promo, O493 supplier delete, O296 apply invoice prices on a received purchase order.
import { as, call, snip, cls, verdict, one, all, close, makeArticle, tag, CAT } from './p6ar-lib.mjs';
const { o, n } = await as('beheerder');
// ---- promo (old: item PUT promo; new: webshop terms)
const a = await makeArticle(o, n, 'PR');
const today = new Date().toISOString().slice(0, 10), until = new Date(Date.now() + 9 * 864e5).toISOString().slice(0, 10);
const op = await call(o, 'PUT', `/api/stock/items/${a.oid}`, { code: a.code, name: 'P6AR PR', unit: 'st', vatRate: 21, salePrice: 10, costPrice: 4, categoryId: CAT, promo: { direction: 'omlaag', kind: 'pct', value: 10, from: today, until } });
const nt0 = await call(n, 'GET', `/api/webshop/articles/${a.nid}/terms`);
console.log('terms get', nt0.status, snip(nt0));
const np = await call(n, 'PUT', `/api/webshop/articles/${a.nid}/terms`, { ...(nt0.json?.data || nt0.json || {}), published: true, pack_size: 1, min_qty: 1, price_tiers: [], promo: { kind: 'pct', value: -1000, from: today, until } });
console.log('promo', op.status, snip(op), np.status, snip(np));
const pr = { o: await all("select promo_kind,promo_value::float v,promo_from::text f,promo_until::text u from aquatech.stock_items where id=$1", [a.oid]), n: await all("select promo_kind,promo_value v,promo_from::text f,promo_until::text u from hub.shop_article_terms where article_id=$1", [a.nid]).catch(async () => all("select * from hub.article_shop_terms where article_id=$1", [a.nid])) };
console.log(JSON.stringify(pr));
verdict('O433', op.status === 200 && np.status === 200 ? 'same' : 'different', `temporary price promo -10% ${today}..${until}: old item PUT ${op.status} new webshop terms PUT ${np.status}; stored old ${JSON.stringify(pr.o[0])} new ${JSON.stringify(pr.n[0])}`);
const ob = await call(o, 'PUT', `/api/stock/items/${a.oid}`, { code: a.code, name: 'P6AR PR', unit: 'st', vatRate: 21, salePrice: 10, costPrice: 4, categoryId: CAT, promo: { direction: 'omlaag', kind: 'pct', value: 150, from: today, until } });
const nb = await call(n, 'PUT', `/api/webshop/articles/${a.nid}/terms`, { published: true, pack_size: 1, min_qty: 1, price_tiers: [], promo: { kind: 'pct', value: -15000, from: today, until } });
verdict('O433', cls(ob.status) === cls(nb.status) ? 'same' : 'different', `promo -150% refused: old ${ob.status} new ${nb.status}`);
// ---- supplier delete
const mk = async (name, link) => {
  const ob = { name, orderEmail: 'p6@example.test' }; const nb = { name, order_email: 'p6@example.test', country: 'Nederland', currency: 'EUR' };
  const x = await call(o, 'POST', '/api/suppliers', ob), y = await call(n, 'POST', '/api/suppliers', nb);
  if (link) {
    await call(o, 'PUT', `/api/stock/items/${a.oid}/suppliers`, { suppliers: [{ supplierId: x.json.id, supplierSku: 'S1', costPrice: 3 }] });
    await call(n, 'PUT', `/api/articles/${a.nid}/suppliers`, { suppliers: [{ supplier_id: y.json.id ?? y.json.data?.id, supplier_sku: 'S1', cost_price_cents: 300 }] });
  }
  console.log('sup create', x.status, y.status, snip(y).slice(0,80)); return { oid: x.json.id, nid: y.json.id ?? y.json.data?.id };
};
let s = await mk('P6 Lev leeg ' + tag, false);
let d1 = await call(o, 'DELETE', `/api/suppliers/${s.oid}`), d2 = await call(n, 'DELETE', `/api/suppliers/${s.nid}`);
let rows = { o: await one('select count(*) from aquatech.suppliers where id=$1', [s.oid]), n: await one('select count(*) from hub.suppliers where id=$1', [s.nid]) };
verdict('O493', d1.status === 200 && d2.status < 300 && rows.o === rows.n ? 'same' : 'different', `delete unused supplier: old ${d1.status} ${snip(d1).slice(0, 40)} new ${d2.status}; rows ${rows.o}/${rows.n}`);
s = await mk('P6 Lev gelinkt ' + tag, true);
d1 = await call(o, 'DELETE', `/api/suppliers/${s.oid}`); d2 = await call(n, 'DELETE', `/api/suppliers/${s.nid}`);
rows = { o: await one('select archived::int from aquatech.suppliers where id=$1', [s.oid]), n: await one('select (archived_at is not null)::int from hub.suppliers where id=$1', [s.nid]) };
console.log('del linked', d1.status, snip(d1), d2.status, snip(d2), rows);
verdict('O493', 'present', `delete supplier with linked article: old ${d1.status} ${snip(d1).slice(0, 50)} (auto-archive, archived=${rows.o}); new ${d2.status} ${snip(d2).slice(0, 80)} (archived=${rows.n}; explicit archive route)`);
// ---- apply invoice prices
const x1 = await makeArticle(o, n, 'AI1');
const sup = (await all("select s.id::text id from aquatech.suppliers s join hub.suppliers h on h.id=s.id where s.archived=0 and s.name not like 'P%' order by s.name limit 1"))[0].id;
const ocr = await call(o, 'POST', '/api/purchase-orders', { supplierId: sup, lines: [{ itemId: x1.oid, qty: 10, unitCost: 3.2 }] });
const ncr = await call(n, 'POST', '/api/purchasing/orders', { supplier_id: sup, lines: [{ article_id: x1.nid, quantity: '10', unit_cost_cents: 320 }] });
await call(o, 'POST', `/api/purchase-orders/${ocr.json.id}/place`); await call(n, 'POST', `/api/purchasing/orders/${ncr.json.id}/place`);
const lo = (await all('select id::text from aquatech.purchase_order_lines where order_id=$1', [ocr.json.id]))[0].id, ln = (await all('select id::text from hub.purchase_order_lines where order_id=$1', [ncr.json.id]))[0].id;
// apply before receive -> refused
const e1 = await call(o, 'POST', `/api/purchase-orders/${ocr.json.id}/apply-invoice`, { lines: [{ lineId: lo, unitCost: 3.5 }] }), e2 = await call(n, 'POST', `/api/purchasing/orders/${ncr.json.id}/invoice/apply`, { lines: [{ line_id: ln, unit_cost_cents: 350 }] });
verdict('O296', cls(e1.status) === cls(e2.status) ? 'same' : 'different', `apply before receipt: old ${e1.status} ${snip(e1).slice(0, 60)} new ${e2.status} ${snip(e2).slice(0, 60)}`);
await call(o, 'POST', `/api/purchase-orders/${ocr.json.id}/receive`, { lines: [{ lineId: lo, qty: 10, seen: 0 }] }); await call(n, 'POST', `/api/purchasing/orders/${ncr.json.id}/receive`, { lines: [{ line_id: ln, quantity: '10', seen: '0' }] });
const a1 = await call(o, 'POST', `/api/purchase-orders/${ocr.json.id}/apply-invoice`, { lines: [{ lineId: lo, unitCost: 3.5 }], documentNumber: 'FAC-' + tag });
const a2 = await call(n, 'POST', `/api/purchasing/orders/${ncr.json.id}/invoice/apply`, { lines: [{ line_id: ln, unit_cost_cents: 350 }], document_number: 'FAC-' + tag });
console.log('apply', a1.status, snip(a1), a2.status, snip(a2));
const st = {
  o: await all("select round(l.unit_cost*100) lc, i.cost_price*100 ac, p.supplier_reference ref, (select round(sum(y.unit_cost*100)) from aquatech.stock_layers y where y.item_id=i.id) ly from aquatech.purchase_order_lines l join aquatech.purchase_orders p on p.id=l.order_id join aquatech.stock_items i on i.id=l.item_id where l.id=$1", [lo]),
  n: await all("select l.unit_cost_cents lc, a.cost_price_cents ac, p.supplier_reference ref from hub.purchase_order_lines l join hub.purchase_orders p on p.id=l.order_id join hub.articles a on a.id=l.article_id where l.id=$1", [ln]),
};
console.log(JSON.stringify(st));
verdict('O296', a1.status === 200 && a2.status < 300 && String(st.o[0].lc) === String(st.n[0].lc) && String(Math.round(st.o[0].ac)) === String(st.n[0].ac) ? 'same' : 'different', `apply invoice price 3.50 on received order: old ${a1.status} new ${a2.status}; line cost ${st.o[0].lc}/${st.n[0].lc}, article cost ${Math.round(st.o[0].ac)}/${st.n[0].ac}, ref ${st.o[0].ref}/${st.n[0].ref}`);
const k = await as('klant1'); const k1 = await call(k.o, 'POST', `/api/purchase-orders/${ocr.json.id}/apply-invoice`, { lines: [{ lineId: lo, unitCost: 1 }] }), k2 = await call(k.n, 'POST', `/api/purchasing/orders/${ncr.json.id}/invoice/apply`, { lines: [{ line_id: ln, unit_cost_cents: 100 }] });
verdict('O296', cls(k1.status) === cls(k2.status) ? 'same' : 'different', `klant apply: old ${k1.status} new ${k2.status}`);
await close();
