// Part 6: goods receipt in the orderpick app: list, lookup, detail, seen conflict, over-receive, valid receive, stock + backorder release.
import { as, call, brief, cls, verdict, db } from './p6op-lib.mjs';
const OID = '48681a15-30c5-40b7-932e-c920ee9785e4';
const p = await as('picker');
const lo = await call(p.o, 'GET', '/api/orderpick/receipts'), ln = await call(p.n, 'GET', '/api/orderpick/receipts');
const li = (r) => (r.json?.orders || r.json?.items || r.json?.data || []);
console.log('list old', brief(lo).slice(0, 300)); console.log('list new', brief(ln).slice(0, 300));
verdict('O218', lo.status === 200 && ln.status === 200 && li(lo).length === li(ln).length ? 'same' : 'different', `receipt list: old ${lo.status} ${li(lo).length} orders, new ${ln.status} ${li(ln).length} orders (besteld/deels ontvangen only)`);
const lk = async (q) => [await call(p.o, 'GET', '/api/orderpick/receipts/lookup?code=' + encodeURIComponent(q)), await call(p.n, 'GET', '/api/orderpick/receipts/lookup?code=' + encodeURIComponent(q))];
const [k1, k2] = await lk('IO2026-0002');
verdict('O221', k1.status === 200 && k2.status === 200 && k1.json.kind === k2.json.kind && k1.json.orders.length === (k2.json.orders || k2.json.data || []).length ? 'same' : 'different', `lookup by order number: old kind ${k1.json?.kind} ${k1.json?.orders?.length} new ${brief(k2).slice(0, 120)}`);
const ln0 = (await call(p.n, 'GET', '/api/orderpick/receipts/' + OID)); const lo0 = await call(p.o, 'GET', '/api/orderpick/receipts/' + OID);
console.log('detail old', brief(lo0).slice(0, 500)); console.log('detail new', brief(ln0).slice(0, 500));
const oo = lo0.json.order || lo0.json, nn = ln0.json.order || ln0.json.data || ln0.json;
const ol = oo.lines, nl = nn.lines;
console.log(Object.keys(oo), Object.keys(nn));
const priceLeak = (j) => /unit_?cost|price|prijs|amount|cost/i.test(JSON.stringify(j));
verdict('O219', lo0.status === 200 && ln0.status === 200 && !priceLeak(lo0.json) && !priceLeak(ln0.json) && ol.length === nl.length ? 'same' : 'different', `receipt detail without prices: old ${lo0.status} ${ol.length} lines, new ${ln0.status} ${nl.length} lines; price keys old ${priceLeak(lo0.json)} new ${priceLeak(ln0.json)}`);
// pick first line of both
const sel = (ls) => ls.find((l) => (l.openQty ?? l.open_qty ?? l.open) > 0) || ls[0];
const a = sel(ol), b = sel(nl); console.log('line old', JSON.stringify(a)); console.log('line new', JSON.stringify(b));
const rcv = async (who, seen, qty, extra = {}) => who === 'o'
  ? call(p.o, 'POST', `/api/orderpick/receipts/${OID}/receive`, { lines: [{ lineId: a.id, qty, seen }], ...extra })
  : call(p.n, 'POST', `/api/orderpick/receipts/${OID}/receive`, { lines: [{ line_id: b.id, quantity: String(qty), seen: String(seen) }], ...(extra.allowOver ? { allow_over: true } : {}) });
const onhand = async () => ({ o: Number((await db.all("select i.on_hand from aquatech.stock_items i join aquatech.purchase_order_lines l on l.item_id=i.id where l.id=$1", [a.id]))[0]?.on_hand), n: Number((await db.all("select s.on_hand from hub.stock_levels s join hub.purchase_order_lines l on l.article_id=s.article_id where l.id=$1", [b.id]))[0]?.on_hand) });
const s0 = await onhand();
// seen conflict
const c1 = await rcv('o', 99, 1), c2 = await rcv('n', 99, 1);
verdict('S188', cls(c1.status) === cls(c2.status) ? 'same' : 'different', `seen mismatch (seen=99): old ${brief(c1).slice(0, 90)} | new ${brief(c2).slice(0, 90)}`);
const openq = a.openQty ?? a.open_qty ?? a.open, seen0 = a.receivedQty ?? a.received_qty ?? a.received ?? 0;
const ov1 = await rcv('o', seen0, openq + 5), ov2 = await rcv('n', b.receivedQty ?? b.received_qty ?? b.received ?? 0, (b.openQty ?? b.open_qty ?? b.open) + 5);
verdict('S188', cls(ov1.status) === cls(ov2.status) ? 'same' : 'different', `over-receive without confirmation (open+5): old ${brief(ov1).slice(0, 90)} | new ${brief(ov2).slice(0, 90)}`);
const v1 = await rcv('o', seen0, 1), v2 = await rcv('n', b.receivedQty ?? b.received_qty ?? b.received ?? 0, 1);
const s1 = await onhand();
verdict('S188', cls(v1.status) === cls(v2.status) && s1.o - s0.o === s1.n - s0.n ? 'same' : 'different', `valid receive of 1 piece: old ${v1.status} new ${v2.status}; on_hand delta old ${s1.o - s0.o} new ${s1.n - s0.n}; statuses old ${v1.json?.result?.status ?? brief(v1).slice(0, 80)} new ${brief(v2).slice(0, 120)}`);
const rp1 = await rcv('o', seen0, 1), rp2 = await rcv('n', b.receivedQty ?? b.received_qty ?? b.received ?? 0, 1);
verdict('S188', cls(rp1.status) === cls(rp2.status) ? 'same' : 'different', `repeat tap with stale seen: old ${brief(rp1).slice(0, 80)} | new ${brief(rp2).slice(0, 80)}; nothing double booked: ${JSON.stringify(await onhand()) === JSON.stringify(s1)}`);
// role gate
const k = await as('klant1'); const kk1 = await call(k.o, 'GET', '/api/orderpick/receipts'), kk2 = await call(k.n, 'GET', '/api/orderpick/receipts');
verdict('O218', cls(kk1.status) === cls(kk2.status) ? 'same' : 'different', `klant role on receipts list: old ${kk1.status} new ${kk2.status}`);
process.exit(0);
