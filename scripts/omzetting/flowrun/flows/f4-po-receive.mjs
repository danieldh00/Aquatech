// F4: receives an ordered purchase order partly on both apps (first line half, other lines full) and compares order status,
// stock on hand, FIFO layers and cost price. The sales price is listed but not compared: seed data is not repriced in the old app
// until its hourly job runs, while the takeover reprices at once.
import { oldAs, newAs } from '../lib/login.mjs';
import { one, all, close } from '../lib/db.mjs';
import { seed } from '../lib/env.mjs';
import { record } from './record.mjs';

const tenantId = seed().envId;
const orderId = await one("select id::text from aquatech.purchase_orders where tenant_id=$1 and status='besteld' order by number limit 1", [tenantId]);
if (!orderId) { record('F4', 'Purchase order receive', 'not run', 'no ordered purchase order in seed'); process.exit(0); }
const lines = await all('select id::text as id, code, qty::float as qty from aquatech.purchase_order_lines where order_id=$1 order by code', [orderId]);
const quantities = lines.map((line, index) => (index === 0 ? Math.max(1, Math.floor(line.qty / 2)) : line.qty));
const oldApp = await oldAs('beheerder'), newApp = await newAs('beheerder');
const oldAnswer = await oldApp.call('POST', `/api/purchase-orders/${orderId}/receive`, { lines: lines.map((line, index) => ({ lineId: line.id, qty: quantities[index], seen: 0 })) });
const newAnswer = await newApp.call('POST', `/api/purchasing/orders/${orderId}/receive`, { lines: lines.map((line, index) => ({ line_id: line.id, quantity: String(quantities[index]), seen: '0' })) });
const differences = [];
for (const line of lines) {
  const oldState = await one("select round(on_hand,3)||'|'||round(cost_price*100)||'|'||(select round(coalesce(sum(remaining),0),3) from aquatech.stock_layers l where l.item_id=i.id) from aquatech.stock_items i where tenant_id=$1 and code=$2", [tenantId, line.code]);
  const newState = await one("select round(s.on_hand,3)||'|'||i.cost_price_cents||'|'||(select round(coalesce(sum(remaining),0),3) from hub.stock_layers l where l.article_id=i.id) from hub.articles i left join hub.stock_levels s on s.article_id=i.id where i.code=$1", [line.code]);
  if (oldState !== newState) differences.push(`${line.code} old ${oldState} new ${newState}`);
}
const statuses = `${oldAnswer.json?.status}/${newAnswer.json?.status}`;
record('F4', 'Receive purchase order partly', oldAnswer.status === 200 && newAnswer.status === 200 && !differences.length ? 'same' : 'different', `http ${oldAnswer.status}/${newAnswer.status}, status ${statuses}; on_hand|cost|layers ${differences.length ? differences.join('; ') : 'equal for ' + lines.length + ' articles'}`);
await close();
