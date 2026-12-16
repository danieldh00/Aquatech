// Part 5: orderpick refusals and rights on both apps (no real pick, to leave the shared orders alone).
import { as, call, cls, snip, verdict, all, close, raw } from './p5-lib.mjs';
const { o: po, n: pn } = await as('picker');
const oid = '221db8ab-0529-4b71-8fcc-e9f7aca0933e';
const d1 = await call(po, 'GET', `/api/orderpick/orders/${oid}`), d2 = await call(pn, 'GET', `/api/orderpick/orders/${oid}`);
const leak = (r) => /price|prijs|amount|address|adres|customer|email/i.test(JSON.stringify(r.json || {}).replace(/shippingLabel|shipping_label/g, ''));
verdict('O209', d1.status === 200 && d2.status === 200 && !leak(d1) && !leak(d2) ? 'same' : 'different', `picker order detail old ${d1.status} new ${d2.status}; price/address keys old ${leak(d1)} new ${leak(d2)}`);
const lines2 = d2.json?.lines || d2.json?.data?.lines || [];
const p1 = await call(po, 'POST', `/api/orderpick/orders/${oid}/pick`, { lines: [], shipmentCount: 1 }), p2 = await call(pn, 'POST', `/api/orderpick/orders/${oid}/pick`, { lines: [], shipment_count: 1 });
verdict('O215', cls(p1.status) === cls(p2.status) ? 'same' : 'different', `pick with no lines old ${p1.status} ${snip(p1).slice(0,60)} new ${p2.status}`);
const p3 = await call(po, 'POST', `/api/orderpick/orders/${oid}/pick`, { lines: [{ index: 0, qty: 99999 }], shipmentCount: 1 }), p4 = await call(pn, 'POST', `/api/orderpick/orders/${oid}/pick`, { lines: [{ line_id: lines2[0]?.id, qty: 99999 }], shipment_count: 1 });
verdict('O215', cls(p3.status) === cls(p4.status) ? 'same' : 'different', `pick more than deliverable old ${p3.status} ${snip(p3).slice(0,70)} new ${p4.status} ${snip(p4).slice(0,70)}`);
for (const role of ['klant1', 'installateur']) { const r = await as(role); const a = await call(r.o, 'POST', `/api/orderpick/orders/${oid}/pick`, { lines: [{ index: 0, qty: 1 }], shipmentCount: 1 }), b = await call(r.n, 'POST', `/api/orderpick/orders/${oid}/pick`, { lines: [{ line_id: lines2[0]?.id || '00000000-0000-4000-8000-000000000000', qty: 1 }], shipment_count: 1 }); verdict('O215', cls(a.status) === cls(b.status) ? 'same' : 'different', `role ${role} pick old ${a.status} new ${b.status}`); }
const sid = '00000000-0000-4000-8000-000000000001';
const l1 = await call(po, 'POST', `/api/orderpick/orders/${oid}/shipments/${sid}/label`, {}), l2 = await call(pn, 'POST', `/api/orderpick/orders/${oid}/shipments/${sid}/label`, {});
verdict('O216', cls(l1.status) === cls(l2.status) ? 'same' : 'different', `label unknown shipment old ${l1.status} ${snip(l1).slice(0,60)} new ${l2.status} ${snip(l2).slice(0,60)}`);
const s1 = await call(po, 'POST', `/api/orderpick/orders/${oid}/shipments/${sid}/packing-slip`, {}), s2 = await call(pn, 'GET', `/api/orderpick/orders/${oid}/shipments/${sid}/packing-slip.pdf`);
verdict('O217', cls(s1.status) === cls(s2.status) ? 'same' : 'different', `packing slip unknown shipment old ${s1.status} new ${s2.status}`);
const k = await as('klant1'); const kl1 = await call(k.o, 'GET', '/api/orderpick/orders'), kl2 = await call(k.n, 'GET', '/api/orderpick/orders');
verdict('O208', cls(kl1.status) === cls(kl2.status) ? 'same' : 'different', `klant list orders old ${kl1.status} new ${kl2.status}`);
verdict('O215', 'present', 'valid pick not run: no spare web order (shared with webshop agent, WEB-2026-0001 already shipped); old body {lines:[{index,qty}],shipmentCount}, new {lines:[{line_id,qty}],shipment_count}: refusals/rights equal');
await close();
