import crypto from 'crypto';
import { apps, retry, put, save, cls, snip } from './p5w-lib.mjs';
import { one, all, exec, close } from '../lib/db.mjs';
import { seed } from '../lib/env.mjs';
const { o, n } = await apps();
const tenant = seed().envId;
const O = (m, p, b) => o.call(m, p, b), N = (m, p, b) => retry(n, m, p, b);
const customerId = await one('select id::text from hub.customers limit 1');
const CODES = ['CAB-7', 'CAB-CON'];
const oldItems = Object.fromEntries((await all('select id::text,code,name,unit from aquatech.stock_items where tenant_id=$1 and code=any($2)', [tenant, CODES])).map((r) => [r.code, r]));
let seq = 0;
async function oldOrder() {
  const lines = CODES.map((code) => ({ qty: 3, code, name: oldItems[code].name, unit: oldItems[code].unit || 'stuk', itemId: oldItems[code].id, vatRate: 21, lineExcl: 30, unitExcl: 10, unitIncl: 12.1, lineTotal: 36.3 }));
  const data = { vat: null, note: '', lines, totals: { total: 72.6, byRate: [{ vat: 12.6, excl: 60, incl: 72.6, rate: 21 }] }, address: { city: 'Nunspeet', street: 'Test 1', country: 'NL', postcode: '8072GP' }, history: [{ at: new Date().toISOString(), by: 'p5', status: 'nieuw' }], payment: 'op rekening', customer: { name: 'P5 Klant', email: 'p5@voorbeeld.test', phone: '', company: '' }, language: 'nl', shipping: null, paymentDays: 14, deliverySame: true, customerGroup: '' };
  const id = crypto.randomUUID(); const number = 'WEB-2026-9' + String(Date.now() % 100000).padStart(5, '0') + (seq++);
  await exec('insert into aquatech.web_orders (id,tenant_id,number,user_id,status,customer_name,email,total,data,created_at,updated_at) values ($1,$2,$3,null,$4,$5,$6,$7,$8,now(),now())', [id, tenant, number, 'nieuw', 'P5 Klant', 'p5@voorbeeld.test', 72.6, JSON.stringify(data)]);
  return id;
}
async function newOrder() {
  const r = await N('POST', '/api/webshop/manual-orders', { customer_id: customerId, source: 'telefoon', shipping_method: 'dpd', shipping_excl_cents: 0, lines: CODES.map((code) => ({ code, qty: 3 })), send_confirmation: false });
  if (r.status >= 300) console.log('manual order failed', r.status, snip(r, 400));
  return r.json?.order?.id || r.json?.data?.id || r.json?.id;
}
const onHand = async () => ({ o: await one("select sum(on_hand)::float from aquatech.stock_items where tenant_id=$1 and code=any($2)", [tenant, CODES]), n: await one('select sum(l.on_hand)::float from hub.stock_levels l join hub.articles a on a.id=l.article_id where a.code=any($1)', [CODES]) });
const oStatus = (id) => one('select status from aquatech.web_orders where id=$1', [id]);
const nStatus = (id) => one('select status from hub.web_orders where id=$1', [id]);

// ---- A: cancel / status ----
let oi = await oldOrder(), ni = await newOrder();
console.log('A orders', oi, ni);
let a = await O('POST', `/api/admin/web-orders/${oi}/status`, { status: 'bogus' });
put('O133', a.status === 400 ? 'same' : 'different', `old invalid status ${a.status}`);
a = await O('POST', `/api/admin/web-orders/${oi}/status`, { status: 'geannuleerd' });
let b = await N('POST', `/api/webshop/orders/${ni}/cancel`, {});
let st = [await oStatus(oi), await nStatus(ni)];
put('O133', a.status === 200 && b.status === 200 && st[0] === st[1] ? 'same' : 'different', `cancel nieuw order ${a.status}/${b.status} status ${st}`);
a = await O('POST', `/api/admin/web-orders/${oi}/status`, { status: 'nieuw' }); b = await N('POST', `/api/webshop/orders/${ni}/cancel`, {});
put('O133', cls(a.status) === cls(b.status) ? 'same' : 'different', `re-open/re-cancel cancelled order old ${a.status} new ${b.status}`);
// refund of cancelled unpaid order
a = await O('POST', `/api/admin/web-orders/${oi}/refund`, {}); b = await N('POST', `/api/webshop/orders/${ni}/refunds`, { amount_cents: 1000 });
put('O131', cls(a.status) === cls(b.status) ? 'same' : 'different', `refund unpaid cancelled order old ${a.status} ${snip(a, 80)} new ${b.status} ${snip(b, 100)}`);
b = await N('POST', `/api/webshop/orders/${ni}/refunds`, { amount_cents: 0 }); a = await O('POST', `/api/admin/web-orders/${crypto.randomUUID()}/refund`, {});
put('O131', cls(b.status) === 'refuse' ? 'same' : 'different', `invalid amount new ${b.status}; old unknown order ${a.status}`);

// ---- B: partial ship, then rest ----
oi = await oldOrder(); ni = await newOrder();
console.log('B orders', oi, ni);
let stock0 = await onHand();
const nView = await N('GET', `/api/orderpick/orders/${ni}`);
const nLines = nView.json?.order?.lines || nView.json?.data?.lines || [];
console.log('pick view', nView.status, nLines.length, snip(nView, 200));
a = await O('POST', `/api/admin/web-orders/${oi}/ship`, { lines: [{ index: 0, qty: 1 }], trackingCode: 'P5TRK001' });
b = await N('POST', `/api/orderpick/orders/${ni}/pick`, { lines: nLines.slice(0, 1).map((line) => ({ line_id: line.id, qty: 1 })), shipment_count: nView.json?.order?.shipment_count ?? 0 });
console.log('partial ship', a.status, snip(a, 150), b.status, snip(b, 200));
let stock1 = await onHand();
st = [await oStatus(oi), await nStatus(ni)];
const partRows = [await one("select jsonb_array_length(data->'shipments')::text from aquatech.web_orders where id=$1", [oi]), await one('select count(*)::text from hub.web_order_shipments where web_order_id=$1', [ni])];
put('O132', a.status === 200 && b.status < 300 && st[0] === st[1] && stock0.o - stock1.o === 1 && stock0.n - stock1.n === 1 ? 'same' : 'different', `partial ship 1 of 3: ${a.status}/${b.status}; status ${st}; stock delta old ${stock0.o - stock1.o} new ${stock0.n - stock1.n}; shipments ${partRows}`);
// too many
a = await O('POST', `/api/admin/web-orders/${oi}/ship`, { lines: [{ index: 0, qty: 99 }] });
const nView2 = await N('GET', `/api/orderpick/orders/${ni}`); const nLines2 = nView2.json?.order?.lines || [];
b = await N('POST', `/api/orderpick/orders/${ni}/pick`, { lines: nLines2.slice(0, 1).map((line) => ({ line_id: line.id, qty: 99 })), shipment_count: nView2.json?.order?.shipment_count ?? 1 });
put('O132', cls(a.status) === cls(b.status) ? 'same' : 'different', `over-ship old ${a.status} ${snip(a, 80)} new ${b.status} ${snip(b, 80)}`);
// rest
a = await O('POST', `/api/admin/web-orders/${oi}/ship`, { lines: null });
b = await N('POST', `/api/orderpick/orders/${ni}/pick`, { lines: nLines2.map((line) => ({ line_id: line.id, qty: Math.round(Number(line.ready ?? line.qty_open ?? line.qty)) })), shipment_count: nView2.json?.order?.shipment_count ?? 1 });
console.log('rest ship', a.status, snip(a, 150), b.status, snip(b, 250));
let stock2 = await onHand();
st = [await oStatus(oi), await nStatus(ni)];
put('O132', a.status === 200 && b.status < 300 && st[0] === 'verzonden' && st[1] === 'verzonden' && stock0.o - stock2.o === 6 && stock0.n - stock2.n === 6 ? 'same' : 'different', `ship rest ${a.status}/${b.status}; status ${st}; stock delta old ${stock0.o - stock2.o} new ${stock0.n - stock2.n}`);
// tracking
const shipmentId = await one('select id::text from hub.web_order_shipments where web_order_id=$1 order by created_at limit 1', [ni]);
a = await O('POST', `/api/admin/web-orders/${oi}/tracking`, { trackingCode: 'P5TRACK123' });
b = shipmentId ? await N('PUT', `/api/orderpick/orders/${ni}/shipments/${shipmentId}/tracking`, { tracking_code: 'P5TRACK123' }) : { status: 0 };
const tr = [await one("select data->'shipping'->>'tracking' from aquatech.web_orders where id=$1", [oi]), await one('select tracking_code from hub.web_order_shipments where id=$1', [shipmentId])];
put('O134', a.status === 200 && b.status < 300 && tr[0] === tr[1] ? 'same' : 'different', `tracking old order-level ${a.status}->${tr[0]}; new per-shipment PUT ${b.status}->${tr[1]} (no order-level route; by shipment is design)`);
// invoice on shipped on-account order
a = await O('POST', `/api/admin/web-orders/${oi}/invoice`); b = await N('POST', `/api/webshop/orders/${ni}/invoice`);
const inv = [await all('select status from aquatech.invoices where tenant_id=$1 and shop_order_id=$2', [tenant, 'web:' + oi]), await all('select status from hub.invoices where web_order_id=$1', [ni])];
put('O129', a.status === b.status ? 'same' : 'different', `invoice after ship old ${a.status} ${snip(a, 60)} new ${b.status} ${snip(b, 100)}; invoices old ${JSON.stringify(inv[0])} new ${JSON.stringify(inv[1])}`);
// afgerond
a = await O('POST', `/api/admin/web-orders/${oi}/status`, { status: 'afgerond' });
put('O133', 'open', `old verzonden->afgerond ${a.status} -> ${await oStatus(oi)}; new: no manual afgerond route (grep)`);
// ---- C: ship order without lines / double ship ----
a = await O('POST', `/api/admin/web-orders/${oi}/ship`, { lines: null }); b = await N('POST', `/api/orderpick/orders/${ni}/pick`, { lines: nLines2.map((line) => ({ line_id: line.id, qty: 1 })), shipment_count: 2 });
put('O132', cls(a.status) === cls(b.status) ? 'same' : 'different', `ship already shipped old ${a.status} new ${b.status}`);
// rights
const { oldAs, newAs } = await import('../lib/login.mjs');
const ki = await oldAs('klant1'), kn = await newAs('klant1');
a = await ki.call('POST', `/api/admin/web-orders/${oi}/ship`, {}); b = await kn.call('POST', `/api/orderpick/orders/${ni}/pick`, { lines: [], shipment_count: 0 });
put('O132', cls(a.status) === cls(b.status) ? 'same' : 'different', `klant ship old ${a.status} new ${b.status}`);
a = await ki.call('POST', `/api/admin/web-orders/${oi}/status`, { status: 'afgerond' }); b = await kn.call('POST', `/api/webshop/orders/${ni}/cancel`, {});
put('O133', cls(a.status) === cls(b.status) ? 'same' : 'different', `klant status/cancel old ${a.status} new ${b.status}`);
a = await ki.call('POST', `/api/admin/web-orders/${oi}/allow-partial`, { allow: true }); b = await kn.call('PUT', `/api/webshop/orders/${ni}/allow-partial`, { allow: true });
put('O128', cls(a.status) === cls(b.status) ? 'same' : 'different', `klant allow-partial old ${a.status} new ${b.status}`);
save('webshop-kern');
await close();
