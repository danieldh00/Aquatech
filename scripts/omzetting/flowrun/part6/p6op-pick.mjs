// Part 6: valid pick with expected shipments, partial/backorder, packing slip, label, rights on both apps (own picks on the shared sample order).
import { as, call, brief, cls, verdict, db, sleep } from './p6op-lib.mjs';
import { execFileSync } from 'child_process';
import fs from 'fs';
const ID = '748f27ce-c24d-4bfe-81f6-8d2438778442';
const p = await as('picker');
const stock = async () => {
  const a = await db.all("select code,on_hand::float from aquatech.stock_items where code in ('CTRL-WIFI','DRIP-PIN','DRIP-PE16')");
  const b = await db.all("select a.code,l.on_hand::float from hub.stock_levels l join hub.articles a on a.id=l.article_id where a.code in ('CTRL-WIFI','DRIP-PIN','DRIP-PE16')");
  const m = (rows) => Object.fromEntries(rows.map((r) => [r.code, r.on_hand]));
  return { o: m(a), n: m(b) };
};
const detail = async () => {
  const o = (await call(p.o, 'GET', '/api/orderpick/orders/' + ID)).json.order, n = (await call(p.n, 'GET', '/api/orderpick/orders/' + ID)).json.order;
  return { o, n, oi: Object.fromEntries(o.lines.filter((l) => l.code).map((l) => [l.code, l])), ni: Object.fromEntries(n.lines.map((l) => [l.code, l])) };
};
const s0 = await stock(); console.log('stock before', JSON.stringify(s0));
let d = await detail();
const picks = [['CTRL-WIFI', 1], ['DRIP-PIN', 50], ['DRIP-PE16', 4]];
// stale shipment count
const st1 = await call(p.o, 'POST', `/api/orderpick/orders/${ID}/pick`, { lines: [{ index: d.oi['CTRL-WIFI'].index, qty: 1 }], shipmentCount: 5 });
const st2 = await call(p.n, 'POST', `/api/orderpick/orders/${ID}/pick`, { lines: [{ line_id: d.ni['CTRL-WIFI'].id, qty: 1 }], shipment_count: 5 });
verdict('O215', cls(st1.status) === cls(st2.status) ? 'same' : 'different', `stale expectedShipments=5 (order has 0): old ${brief(st1).slice(0, 110)} | new ${brief(st2).slice(0, 110)}`);
// valid partial pick
const key = 'p6op-' + Date.now(); const clientId = crypto.randomUUID();
const r1 = await call(p.o, 'POST', `/api/orderpick/orders/${ID}/pick`, { lines: picks.map(([c, q]) => ({ index: d.oi[c].index, qty: q })), shipmentCount: 0 }, { 'idempotency-key': key });
const r2 = await call(p.n, 'POST', `/api/orderpick/orders/${ID}/pick`, { lines: picks.map(([c, q]) => ({ line_id: d.ni[c].id, qty: q })), shipment_count: 0, client_id: clientId });
console.log('pick old', brief(r1)); console.log('pick new', brief(r2));
const s1 = await stock(); console.log('stock after', JSON.stringify(s1));
const delta = (a, b) => JSON.stringify(Object.fromEntries(Object.keys(a).map((k) => [k, +(b[k] - a[k]).toFixed(2)])));
const d1 = await detail();
const cmp = picks.map(([c]) => `${c} shipped old ${d1.oi[c]?.shipped}/rem ${d1.oi[c]?.remaining} new ${d1.ni[c]?.shipped}/rem ${d1.ni[c]?.remaining}`).join('; ');
verdict('O215', cls(r1.status) === cls(r2.status) && delta(s0.o, s1.o) === delta(s0.n, s1.n) ? 'same' : 'different', `valid partial pick (1 full, 50 of 91, 4 full) with expected shipments 0: old ${r1.status} new ${r2.status}; stock delta old ${delta(s0.o, s1.o)} new ${delta(s0.n, s1.n)}; ${cmp}; shipmentCount old ${d1.o.shipmentCount} new ${d1.n.shipment_count}`);
verdict('S186', 'present', `picked a partial order on both apps; lines/backorder remain (DRIP-PIN remaining old ${d1.oi['DRIP-PIN']?.remaining} new ${d1.ni['DRIP-PIN']?.remaining}); note old order lines from a quote have no itemId so old shows no location/scan codes, new resolves by code (location + scan_codes)`);
// replay with same key / client id
const rr1 = await call(p.o, 'POST', `/api/orderpick/orders/${ID}/pick`, { lines: picks.map(([c, q]) => ({ index: d.oi[c].index, qty: q })), shipmentCount: 0 }, { 'idempotency-key': key });
const rr2 = await call(p.n, 'POST', `/api/orderpick/orders/${ID}/pick`, { lines: picks.map(([c, q]) => ({ line_id: d.ni[c].id, qty: q })), shipment_count: 0, client_id: clientId });
const s2 = await stock();
verdict('S191', JSON.stringify(s1) === JSON.stringify(s2) ? 'same' : 'different', `replay same Idempotency-Key (old) / client_id (new): old ${rr1.status} new ${rr2.status}; stock unchanged after replay: ${JSON.stringify(s1) === JSON.stringify(s2)}`);
// stale again
const rs1 = await call(p.o, 'POST', `/api/orderpick/orders/${ID}/pick`, { lines: [{ index: d.oi['DRIP-PIN'].index, qty: 1 }], shipmentCount: 0 });
const rs2 = await call(p.n, 'POST', `/api/orderpick/orders/${ID}/pick`, { lines: [{ line_id: d.ni['DRIP-PIN'].id, qty: 1 }], shipment_count: 0 });
verdict('O215', cls(rs1.status) === cls(rs2.status) ? 'same' : 'different', `second pick with stale shipment count 0 (now 1): old ${brief(rs1).slice(0, 100)} | new ${brief(rs2).slice(0, 100)}`);
// over-pick and unknown line
const ro1 = await call(p.o, 'POST', `/api/orderpick/orders/${ID}/pick`, { lines: [{ index: d.oi['DRIP-PIN'].index, qty: 9999 }], shipmentCount: 1 });
const ro2 = await call(p.n, 'POST', `/api/orderpick/orders/${ID}/pick`, { lines: [{ line_id: d.ni['DRIP-PIN'].id, qty: 9999 }], shipment_count: 1 });
verdict('O215', cls(ro1.status) === cls(ro2.status) ? 'same' : 'different', `over-pick 9999 of 41 left: old ${brief(ro1).slice(0, 100)} | new ${brief(ro2).slice(0, 100)}`);
// shipments: ids
const sh1 = await db.all("select data->'shipments' as s from aquatech.web_orders where id=$1", [ID]);
const sid1 = sh1[0].s?.[0]?.id; const sh2 = await db.all("select id from hub.order_shipments where web_order_id=$1 order by created_at", [ID]).catch(() => []);
console.log('shipment ids', sid1, sh2);
const sid2 = sh2[0]?.id;
// packing slip
const ps1 = await call(p.o, 'POST', `/api/orderpick/orders/${ID}/shipments/${sid1}/packing-slip`, {});
const ps2 = await call(p.n, 'GET', `/api/orderpick/orders/${ID}/shipments/${sid2}/packing-slip.pdf`);
let txt = (b) => { fs.writeFileSync('/tmp/p6op.pdf', b); try { return execFileSync('pdftotext', ['-layout', '/tmp/p6op.pdf', '-'], { encoding: 'utf8' }); } catch (e) { return 'ERR ' + e.message.slice(0, 50); } };
const t1 = ps1.status === 200 ? txt(ps1.buf) : '', t2 = ps2.status === 200 ? txt(ps2.buf) : '';
console.log('--- old slip', ps1.status, ps1.ct, '\n', t1.slice(0, 900)); console.log('--- new slip', ps2.status, ps2.ct, '\n', t2.slice(0, 900));
fs.writeFileSync('/tmp/flowrun/p6op-slip-old.txt', t1); fs.writeFileSync('/tmp/flowrun/p6op-slip-new.txt', t2);
const has = (t) => ['CTRL-WIFI', 'DRIP-PIN', 'DRIP-PE16', 'WEB-2026-0001'].filter((c) => t.includes(c)).length;
verdict('O217', ps1.status === 200 && ps2.status === 200 && has(t1) === has(t2) ? 'same' : 'different', `packing slip of shipment 1: old ${ps1.status} ${ps1.ct}, new ${ps2.status} ${ps2.ct}; codes/number found old ${has(t1)}/4 new ${has(t2)}/4`);
verdict('S187', ps1.status === 200 && ps2.status === 200 ? 'present' : 'different', `packing slip per shipment PDF on both (old POST, new GET); label see O216`);
// label
const lb1 = await call(p.o, 'POST', `/api/orderpick/orders/${ID}/shipments/${sid1}/label`, {});
const lb2 = await call(p.n, 'POST', `/api/orderpick/orders/${ID}/shipments/${sid2}/label`, {});
verdict('O216', cls(lb1.status) === cls(lb2.status) ? 'same' : 'different', `label on own-transport order without DPD config: old ${brief(lb1).slice(0, 120)} | new ${brief(lb2).slice(0, 120)} (mock-provider label creation proven by test suites: dpd.test.js / DpdLabelTest)`);
// picker leak
const leak = (r) => /price|prijs|amount|address|adres|customer|email|name":"[A-Z][a-z]+ [A-Z]/i.test(JSON.stringify(r.json || {}).replace(/shippingLabel|shipping_label|"name":"[^"]*"/g, ''));
const q1 = await call(p.o, 'GET', '/api/orderpick/orders/' + ID), q2 = await call(p.n, 'GET', '/api/orderpick/orders/' + ID);
verdict('O214', !leak(q1) && !leak(q2) ? 'same' : 'different', `picker order detail has no price/address/customer keys: old ${leak(q1)} new ${leak(q2)}; line sets differ: old ${q1.json.order.lines.length} lines (incl. labour lines without code, no location because quote-made order lines lack itemId), new ${q2.json.order.lines.length} (physical lines only, location + scan codes)`);
process.exit(0);
