// Part 6 webshop: refund of a paid online guest order (ids from p6web-pay) + stock hold release of the failed/open orders.
import fs from 'fs';
import { oldMain, new8010, db, mollieState, wait } from './p6web-lib.mjs';
import { execFileSync } from 'child_process';
const ids = JSON.parse(fs.readFileSync(process.argv[2], 'utf8'));
const dbs = { old: await db('old'), new: await db('new') };
const out = {};
// old
const old = await oldMain();
const oid = ids.old.ids.a;
out.oldStatus = (await old.call('POST', `/api/admin/web-orders/${oid}/status`, { status: 'geannuleerd' })).status;
let r = await old.call('POST', `/api/admin/web-orders/${oid}/refund`, {});
out.oldRefund = [r.status, r.buf.toString().slice(0, 300)];
out.oldOrder = (await dbs.old.all("select status, data->'refunds' as refunds, data->'refundedTotal' as total from aquatech.web_orders where id=$1", [oid]))[0];
// new
const n = await new8010();
const nid = ids.new.ids.a;
const total = Number(await dbs.new.one('select total_incl_cents from hub.web_orders where id=$1', [nid]));
out.newCancel = [(await n.call('POST', `/api/webshop/orders/${nid}/cancel`, {})).status];
r = await n.call('POST', `/api/webshop/orders/${nid}/refunds`, { amount_cents: total, note: 'p6web' });
out.newRefund = [r.status, r.buf.toString().slice(0, 300)];
out.newRefundOver = (await n.call('POST', `/api/webshop/orders/${nid}/refunds`, { amount_cents: 100, note: 'p6web over' })).status;
await wait(1000);
out.newOrder = (await dbs.new.all('select status, pay_status from hub.web_orders where id=$1', [nid]))[0];
out.newRefunds = await dbs.new.all('select status, amount_cents, provider_id from hub.web_order_refunds where web_order_id=$1', [nid]).catch((e) => String(e.message));
const state = await mollieState();
out.mollieRefunds = state.payments.filter((p) => p.refunds).map((p) => ({ id: p.id, amount: p.amount.value, refunded: p.amountRefunded?.value, n: p.refunds.length }));
console.log(JSON.stringify(out, null, 1));
await dbs.old.close(); await dbs.new.close();
