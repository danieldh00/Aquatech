// O297: send a purchase order (old approve-send/send, new /send) with no mail server: refusal class and state.
import { as, call, snip, cls, verdict, one, all, close, makeArticle, tag } from './p6ar-lib.mjs';
const { o, n } = await as('beheerder');
const a = await makeArticle(o, n, 'SN');
const sup = (await all("select s.id::text id from aquatech.suppliers s join hub.suppliers h on h.id=s.id where s.archived=0 and s.name not like 'P%' order by s.name limit 1"))[0].id;
const oc = await call(o, 'POST', '/api/purchase-orders', { supplierId: sup, lines: [{ itemId: a.oid, qty: 3, unitCost: 4 }] }), nc = await call(n, 'POST', '/api/purchasing/orders', { supplier_id: sup, lines: [{ article_id: a.nid, quantity: '3', unit_cost_cents: 400 }] });
const a1 = await call(o, 'POST', `/api/purchase-orders/${oc.json.id}/approve-send`, {}), b1 = await call(n, 'POST', `/api/purchasing/orders/${nc.json.id}/send`, {});
const a2 = await call(o, 'POST', `/api/purchase-orders/${oc.json.id}/send`, {}), b2 = b1;
const st = { o: await one('select status from aquatech.purchase_orders where id=$1', [oc.json.id]), n: await one('select status from hub.purchase_orders where id=$1', [nc.json.id]) };
console.log('approve-send old', a1.status, snip(a1), '| old send', a2.status, snip(a2), '| new send', b1.status, snip(b1), st);
const k = await as('klant1'); const x = await call(k.o, 'POST', `/api/purchase-orders/${oc.json.id}/approve-send`, {}), y = await call(k.n, 'POST', `/api/purchasing/orders/${nc.json.id}/send`, {});
verdict('O297', cls(a2.status) === cls(b1.status) && st.o === st.n ? 'present' : 'different', `send PO without mail server: old send ${a2.status} ${snip(a2).slice(0, 50)} (approve-send ${a1.status}, customer-order only) new send ${b1.status} ${snip(b1).slice(0, 60)}; PO status after old ${st.o} new ${st.n}; klant ${x.status}/${y.status}. Customer-order PO path needs a web order with a supplier-delivers article (not built here)`);
await close();
