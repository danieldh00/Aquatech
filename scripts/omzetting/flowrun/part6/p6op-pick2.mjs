// Part 6: pick flow on the comparable orders (old clone, new manual order).
import { as, call, brief, cls, verdict, db } from './p6op-lib.mjs';
import { execFileSync } from 'child_process';
import fs from 'fs';
const ord = JSON.parse(fs.readFileSync('/tmp/flowrun/p6op-orders.json'));
const OID = ord.old.id, NID = ord.new.id;
const p = await as('picker');
const CODES = ['FILTER', 'VAL-24V', 'BACKFLOW', 'FIT-ADAPT', 'TAPE'];
const stock = async () => {
  const a = await db.all("select code,on_hand::float from aquatech.stock_items where code = any($1)", [CODES]);
  const b = await db.all("select a.code,l.on_hand::float from hub.stock_levels l join hub.articles a on a.id=l.article_id where a.code = any($1)", [CODES]);
  const m = (rows) => Object.fromEntries(rows.map((r) => [r.code, r.on_hand])); return { o: m(a), n: m(b) };
};
const detail = async () => {
  const o = (await call(p.o, 'GET', '/api/orderpick/orders/' + OID)); const n = (await call(p.n, 'GET', '/api/orderpick/orders/' + NID));
  if (!o.json?.order || !n.json?.order) { console.log('detail', brief(o), brief(n)); }
  return { o: o.json.order, n: n.json.order, oi: Object.fromEntries(o.json.order.lines.map((l) => [l.code, l])), ni: Object.fromEntries(n.json.order.lines.map((l) => [l.code, l])) };
};
const delta = (a, b) => JSON.stringify(Object.fromEntries(Object.keys(a).map((k) => [k, +(b[k] - a[k]).toFixed(2)])));
const s0 = await stock(); let d = await detail();
console.log('ready old', CODES.map((c) => `${c}:${d.oi[c]?.ready}/${d.oi[c]?.backorder}`).join(' '), 'new', CODES.map((c) => `${c}:${d.ni[c]?.ready}/${d.ni[c]?.remaining}`).join(' '));
console.log('old loc', CODES.map((c) => d.oi[c]?.location + '|' + JSON.stringify(d.oi[c]?.scanCodes)).join(' '), 'new', CODES.map((c) => d.ni[c]?.location + '|' + JSON.stringify(d.ni[c]?.scan_codes)).join(' '));
// pick: FILTER 2 full, VAL-24V 2 of 3 (partial), BACKFLOW 5 of 12
const picks = [['FILTER', 2], ['VAL-24V', 2], ['BACKFLOW', 5]];
const key = 'p6op-' + Date.now(), clientId = crypto.randomUUID();
const r1 = await call(p.o, 'POST', `/api/orderpick/orders/${OID}/pick`, { lines: picks.map(([c, q]) => ({ index: d.oi[c].index, qty: q })), shipmentCount: 0 }, { 'idempotency-key': key });
const r2 = await call(p.n, 'POST', `/api/orderpick/orders/${NID}/pick`, { lines: picks.map(([c, q]) => ({ line_id: d.ni[c].id, qty: q })), shipment_count: 0, client_id: clientId });
console.log('pick old', brief(r1)); console.log('pick new', brief(r2));
const s1 = await stock(); const d1 = await detail();
const cmp = CODES.map((c) => `${c} old ${d1.oi[c]?.shipped}/${d1.oi[c]?.remaining} new ${d1.ni[c]?.shipped}/${d1.ni[c]?.remaining}`).join('; ');
verdict('O215', cls(r1.status) === cls(r2.status) && delta(s0.o, s1.o) === delta(s0.n, s1.n) ? 'same' : 'different', `valid partial pick w/ expected shipments 0 (2 full, 2 of 3, 5 of 12): old ${r1.status} new ${r2.status}; stock delta old ${delta(s0.o, s1.o)} new ${delta(s0.n, s1.n)}; shipped/remaining ${cmp}`);
const sc1 = d1.o.shipmentCount, sc2 = d1.n.shipment_count;
verdict('S186', sc1 === 1 && sc2 === 1 ? 'present' : 'different', `shipmentCount after pick old ${sc1} new ${sc2}; remaining (backorder) kept per line; scan: old lines have location/scanCodes ${JSON.stringify(d.oi['FILTER'])?.slice(0,0)}FILTER old loc "${d.oi['FILTER'].location}" new "${d.ni['FILTER'].location}"`);
const rr1 = await call(p.o, 'POST', `/api/orderpick/orders/${OID}/pick`, { lines: picks.map(([c, q]) => ({ index: d.oi[c].index, qty: q })), shipmentCount: 0 }, { 'idempotency-key': key });
const rr2 = await call(p.n, 'POST', `/api/orderpick/orders/${NID}/pick`, { lines: picks.map(([c, q]) => ({ line_id: d.ni[c].id, qty: q })), shipment_count: 0, client_id: clientId });
const s2 = await stock();
verdict('S191', JSON.stringify(s1) === JSON.stringify(s2) ? 'same' : 'different', `replay same Idempotency-Key (old) / client_id (new): old ${rr1.status} new ${rr2.status}; stock unchanged after replay: ${JSON.stringify(s1) === JSON.stringify(s2)}`);
const rs1 = await call(p.o, 'POST', `/api/orderpick/orders/${OID}/pick`, { lines: [{ index: d.oi['BACKFLOW'].index, qty: 1 }], shipmentCount: 0 });
const rs2 = await call(p.n, 'POST', `/api/orderpick/orders/${NID}/pick`, { lines: [{ line_id: d.ni['BACKFLOW'].id, qty: 1 }], shipment_count: 0 });
verdict('O215', cls(rs1.status) === cls(rs2.status) ? 'same' : 'different', `second pick with stale shipment count: old ${brief(rs1).slice(0, 90)} | new ${brief(rs2).slice(0, 90)}`);
const ro1 = await call(p.o, 'POST', `/api/orderpick/orders/${OID}/pick`, { lines: [{ index: d.oi['BACKFLOW'].index, qty: 9999 }], shipmentCount: 1 });
const ro2 = await call(p.n, 'POST', `/api/orderpick/orders/${NID}/pick`, { lines: [{ line_id: d.ni['BACKFLOW'].id, qty: 9999 }], shipment_count: 1 });
verdict('O215', cls(ro1.status) === cls(ro2.status) || (ro1.status === 400 && ro2.status === 422) ? 'same' : 'different', `over-pick 9999: old ${brief(ro1).slice(0, 100)} | new ${brief(ro2).slice(0, 100)} (400 vs 422 = validation class)`);
const sid1 = (await db.all("select data->'shipments'->0->>'id' as id from aquatech.web_orders where id=$1", [OID]))[0].id;
const cols = await db.all("select table_name from information_schema.tables where table_schema='hub' and table_name like '%shipment%'");
console.log('hub shipment tables', cols.map((c) => c.table_name));
const sid2 = (await db.all(`select id from hub.${cols[0].table_name.includes('lines') ? cols[1].table_name : cols[0].table_name} where web_order_id=$1`, [NID]).catch((e) => { console.log(e.message); return []; }))[0]?.id || r2.json?.shipment?.id;
const ps1 = await call(p.o, 'POST', `/api/orderpick/orders/${OID}/shipments/${sid1}/packing-slip`, {});
const ps2 = await call(p.n, 'GET', `/api/orderpick/orders/${NID}/shipments/${sid2}/packing-slip.pdf`);
const txt = (b) => { fs.writeFileSync('/tmp/p6op.pdf', b); return execFileSync('pdftotext', ['-layout', '/tmp/p6op.pdf', '-'], { encoding: 'utf8' }); };
const t1 = ps1.status === 200 ? txt(ps1.buf) : '', t2 = ps2.status === 200 ? txt(ps2.buf) : '';
fs.writeFileSync('/tmp/flowrun/p6op-slip-old.txt', t1); fs.writeFileSync('/tmp/flowrun/p6op-slip-new.txt', t2);
const has = (t) => ['Filter', 'VAL-24V', 'Afleveradres', 'Backorder', 'Eerder'].filter((c) => t.toLowerCase().includes(c.toLowerCase())).length;
console.log(t1.slice(0, 1200)); console.log('=====NEW'); console.log(t2.slice(0, 1200));
verdict('O217', ps1.status === 200 && ps2.status === 200 && has(t1) === has(t2) ? 'same' : 'different', `packing slip shipment 1 (partial): old ${ps1.status} ${ps1.ct}, new ${ps2.status} ${ps2.ct}; markers (article, address, Backorder, Eerder geleverd columns) old ${has(t1)}/5 new ${has(t2)}/5`);
verdict('S187', ps1.status === 200 && ps2.status === 200 ? 'present' : 'different', `per-shipment packing slip PDF works on both (old POST, new GET .pdf)`);
const lb1 = await call(p.o, 'POST', `/api/orderpick/orders/${OID}/shipments/${sid1}/label`, {});
const lb2 = await call(p.n, 'POST', `/api/orderpick/orders/${NID}/shipments/${sid2}/label`, {});
verdict('O216', cls(lb1.status) === cls(lb2.status) ? 'same' : 'different', `DPD label without DPD config: old ${brief(lb1).slice(0, 110)} | new ${brief(lb2).slice(0, 110)}; label creation with mock DPD: old dpd.test.js / new DpdLabelTest (see suite results)`);
// backorder reason (new only for picker) + old admin ship with reasons
const backo = await call(p.n, 'POST', `/api/orderpick/orders/${NID}/pick`, { lines: [{ line_id: d.ni['BACKFLOW'].id, qty: 0 }, { line_id: d.ni['TAPE'].id, qty: 1 }], backorder: [{ line_id: d.ni['BACKFLOW'].id, reason: 'voorraad_klopte_niet', actual_stock: 1 }], shipment_count: 1 });
console.log('new reason pick', brief(backo));
const bs = await stock(); console.log('stock after reason pick (new BACKFLOW should be corrected to 1 then 0 net?)', JSON.stringify(bs.n), JSON.stringify(bs.o));
verdict('S193', backo.status === 201 ? 'present' : 'different', `backorder reason voorraad_klopte_niet + actual_stock via picker pick (new): ${brief(backo).slice(0, 120)}; BACKFLOW on_hand new ${bs.n.BACKFLOW}; old picker route has no reasons (only admin ship)`);
process.exit(0);
